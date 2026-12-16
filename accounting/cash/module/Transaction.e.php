<?php
namespace cash;

class Transaction extends TransactionElement {

	public static function getSelection(): array {

		// Sélection complète du cahier : le rapprochement crée un règlement, qui a besoin
		// du moyen de paiement résolu (fqn, name) et pas du simple id
		return parent::getSelection() + [
			'register' => Register::getSelection(),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Un versement vers la banque sort aussi de la caisse : c'est le seul autre débit,
	 * et il se distingue du remboursement par sa source. Un remboursement payé par le Compte pro
	 * (`isPaidByAccount()`) a la même source, en crédit : il fait le chemin inverse.
	 */
	public function isPayout(): bool {
		return ($this['source'] === Transaction::BANK_CASHFLOW);
	}

	/**
	 * Un versement daté d'au plus `CashSetting::PAYOUT_BANK_DAYS` jours : son mouvement bancaire peut encore
	 * arriver, et le rattachement automatique le prendra (`TransactionLib::reconciliateWaitingPayouts()`).
	 */
	public function isPayoutRecent(): bool {

		$this->expects(['source', 'date']);

		return (
			$this->isPayout() and
			substr($this['date'], 0, 10) >= date('Y-m-d', \Clock::shift('-'.CashSetting::PAYOUT_BANK_DAYS.' days'))
		);

	}

	/**
	 * Le premier jour où le mouvement bancaire d'un versement se cherche, `CashSetting::PAYOUT_BANK_DAYS` jours avant
	 * sa date : la banque peut le dater du jour où il part.
	 */
	public function getPayoutBankFrom(): string {

		$this->expects(['date']);

		return date('Y-m-d', strtotime(substr($this['date'], 0, 10).' -'.CashSetting::PAYOUT_BANK_DAYS.' days'));

	}

	/**
	 * Un remboursement que SumUp a payé par le Compte pro, et non sur le solde de la caisse : il y revient en
	 * crédit, rapproché comme un versement du mouvement bancaire qui le paie (`\sumup\CashPartnerLib::getRefundsPaidByAccount()`).
	 */
	public function isPaidByAccount(): bool {
		return ($this->isPayout() and $this['type'] === Transaction::CREDIT);
	}

	/**
	 * Le transfert de la plateforme vers un compte Express, ou sa reprise : il sort du solde Stripe
	 * ou y revient sans aucun document de vente derrière lui.
	 */
	public function isTransfer(): bool {
		return ($this['source'] === Transaction::TRANSFER);
	}

	/**
	 * De l'argent qui bouge sur le compte sans règlement à rapprocher : un versement, un transfert, ou un mouvement
	 * du grand livre Stripe qui n'est ni une charge ni un remboursement (frais facturés à part, litige, retour d'un
	 * remboursement échoué, à classer).
	 */
	public function isFundsMovement(): bool {
		return (
			$this->isPayout() or
			$this->isTransfer() or
			in_array($this['source'], [Transaction::FEE, Transaction::DISPUTE, Transaction::REFUND_FAILURE, Transaction::UNCLASSIFIED], TRUE)
		);
	}

	/**
	 * Une transaction dont la ligne supprimée ne se réécrit pas : elle revient en attente d'une saisie. Les frais, le
	 * litige et le retour d'un remboursement échoué, eux, restent rapprochés et l'import suivant réécrit leur ligne.
	 */
	public function isRestoredWaiting(): bool {
		return in_array($this['source'], [Transaction::TRANSFER, Transaction::UNCLASSIFIED], TRUE);
	}

	/**
	 * Stripe distingue les charges des remboursements : seuls les seconds sortent de la caisse.
	 */
	public function isRefund(): bool {
		return ($this['type'] === Transaction::DEBIT and $this->isFundsMovement() === FALSE);
	}

	/**
	 * Un remboursement se rapproche d'un avoir du montant exact ; une transaction SumUp d'une vente de caisse,
	 * dont l'écart tient lieu de paiement partiel.
	 */
	public function acceptPartial(): bool {
		return ($this->isRefund() === FALSE and $this['partner'] !== Transaction::SUMUP);
	}

	public function getSignedAmount(): float {
		return ($this['type'] === Transaction::DEBIT ? -1 : 1) * (float)$this['amount'];
	}


	/**
	 * Une transaction sans document à rapprocher se solde par une écriture saisie à la main : c'est
	 * de l'argent qui a réellement bougé sur le compte, l'écarter ferait dériver le cahier.
	 *
	 * Sauf celle qu'un pointage a promise à un règlement, qui a son document : la page pose `ePaymentMemorized`
	 * depuis `TransactionLib::getPaymentMemorized()`, un `accept*` ne faisant pas de requête.
	 */
	public function acceptCreateCash(): bool {

		$this->expects(['status', 'ePaymentMemorized']);

		return (
			$this['status'] === Transaction::WAITING and
			$this['ePaymentMemorized']->empty()
		);

	}

	/**
	 * Un versement quitte la caisse pour la banque ; tout le reste est une opération libre, dont
	 * l'utilisateur précise le compte et le libellé.
	 */
	public function getCashSource(): string {
		return $this->isPayout() ? Cash::BANK_MANUAL : Cash::OTHER;
	}

	public function getCashType(): string {

		return match($this['type']) {
			Transaction::CREDIT => Cash::CREDIT,
			Transaction::DEBIT => Cash::DEBIT,
		};

	}

	/**
	 * Seul un rapprochement choisi par l'heure, retrouvé en « Carte bancaire », fait par la somme ou fait de plusieurs
	 * transactions s'annule, et tant qu'aucune de ses lignes n'a quitté le brouillard : une ligne validée est entrée dans
	 * la comptabilité. Un rapprochement de plusieurs transactions relit les lignes de toutes à son annulation
	 * (`TransactionLib::cancelGroup()`).
	 */
	public function acceptCancelReconciliation(): bool {

		$this->expects(['status', 'reconciliation', 'cCash']);

		return (
			$this['status'] === Transaction::RECONCILED and
			in_array($this['reconciliation'], CashSetting::RECONCILIATIONS_CANCELABLE, TRUE) and
			$this['cCash']->find(fn($eCash) => $eCash['status'] !== Cash::DRAFT)->empty()
		);

	}

	/**
	 * Une transaction d'un découpage par la somme ne s'annule qu'avec toutes les autres, et le règlement qu'elle
	 * rapproche se supprime : il ne doit être ni passé en comptabilité, ni clos avec son marché, ni figé
	 * (`updatable`). Son verrou et son identifiant SumUp, l'annulation les lève elle-même avant de le remplacer.
	 */
	public function acceptCancelSum(\payment\Payment $ePayment): bool {

		$ePayment->expects(['accountingHash', 'closed', 'updatable']);

		return (
			$this->acceptCancelReconciliation() and
			$ePayment['accountingHash'] === NULL and
			$ePayment['closed'] === FALSE and
			$ePayment['updatable']
		);

	}

	/**
	 * Les lignes que l'import écrit seul, sans document à choisir, se rapprochent aussi automatiquement, mais leur
	 * rapprochement ne s'annule pas : supprimées, l'import suivant les réécrirait. Plusieurs transactions rapprochées
	 * d'un même règlement l'ont été à la main, et s'annulent pourtant.
	 */
	public function isReconciledAutomatically(): bool {

		$this->expects(['status', 'reconciliation', 'source', 'cCash']);

		return (
			$this['status'] === Transaction::RECONCILED and
			(
				(in_array($this['reconciliation'], CashSetting::RECONCILIATIONS_CANCELABLE, TRUE) and $this['reconciliation'] !== Transaction::GROUP) or
				in_array($this['source'], [Transaction::FEE, Transaction::DISPUTE, Transaction::REFUND_FAILURE], TRUE)
			) and
			$this['cCash']->find(fn($eCash) => $eCash['status'] !== Cash::DRAFT)->empty()
		);

	}

	public function acceptReconciliateManually(): bool {
		return ($this['status'] === Transaction::WAITING and $this->isFundsMovement() === FALSE);
	}

	/**
	 * Plusieurs transactions ne paient ensemble qu'une vente : un crédit en attente qui n'est ni un remboursement ni un
	 * mouvement de fonds, dont la source reste à poser.
	 */
	public function acceptReconciliateGroup(): bool {

		$this->expects(['status', 'type', 'source']);

		return (
			$this['status'] === Transaction::WAITING and
			$this['type'] === Transaction::CREDIT and
			$this['source'] === NULL
		);

	}

	/**
	 * Un versement ne se rapproche pas d'un document de vente mais d'un mouvement bancaire.
	 */
	public function acceptReconciliateCashflow(): bool {
		return ($this['status'] === Transaction::WAITING and $this->isPayout());
	}


}
?>
