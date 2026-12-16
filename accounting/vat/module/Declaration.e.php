<?php
namespace vat;

class Declaration extends DeclarationElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'refundBankAccount' => ['description', 'iban', 'bic', 'aspspName', 'status'],
			'createdBy' => \user\User::getSelection(),
			'declaredBy' => \user\User::getSelection(),
			'accountedBy' => \user\User::getSelection(),
			'financialYear' => \financialYear\FinancialYearElement::getSelection(),
			'hasOperations' => new \Sql(new \journal\OperationModel()->whereVatDeclaration(new \Sql('m1.id'))->existsSql(), 'bool'),
			'hasDeclarationPurchase' => new \Sql(new DeclarationPurchaseModel()->whereDeclaration(new \Sql('m1.id'))->existsSql(), 'bool'),
		] + \company\TeletransmissionLib::getDeclarationSelection();

	}

	public function isAccounted(): bool {

		return $this->notEmpty() and $this['accountedAt'] !== NULL;

	}

	public function isDeclared(): bool {

		return $this->notEmpty() and $this['declaredAt'] !== NULL;

	}

	public function isPaid(): bool {

		return $this->notEmpty() and $this['paidAt'] !== NULL;

	}

	/**
	 * Millésime du formulaire avec lequel cette déclaration doit être lue et recalculée.
	 *
	 * Les déclarations antérieures au versionnage n'en portent pas : on le déduit alors de leur
	 * période, ce qui redonne le formulaire en vigueur à l'époque.
	 */
	public function getCerfaYear(): int {

		$this->expects(['cerfaYear', 'from']);

		return $this['cerfaYear'] ?? CerfaLib::getYearForPeriod($this['from']);

	}

	/**
	 * Classe du formulaire à appliquer à cette déclaration.
	 *
	 * @return class-string<CerfaLib>
	 */
	public function getCerfaClass(): string {

		$this->expects(['cerfa']);

		return CerfaLib::resolve($this['cerfa'], $this->getCerfaYear());

	}

	public function hasData(): bool {

		if($this->empty()) {
			return FALSE;
		}

		$this->expects(['data']);

		return empty($this['data']) === FALSE;

	}

	/**
	 * Au livre des recettes, une déclaration déposée se fige : ses montants sont ceux que les impôts ont reçus, et elle
	 * ne change plus qu'en la rouvrant pour la corriger (acceptReopen()), ce qui laisse une trace dans son historique.
	 * La comptabilité d'engagement garde l'enregistrement qui rouvre (DeclarationLib::saveCerfa()), ses écritures de
	 * liquidation fermant déjà la déclaration une fois passées.
	 */
	public function acceptUpdate(): bool {

		$this->expects(['declaredAt']);

		return (
			$this->isWritable() and
			($this['financialYear']->isCashReceipts() === FALSE or $this->isDeclared() === FALSE)
		);

	}

	/**
	 * Les règles communes à l'édition et à la demande de remboursement. Celle-ci garde au livre des recettes la règle
	 * qu'elle suit en comptabilité d'engagement, où le dépôt de la déclaration ne la ferme pas.
	 */
	private function isWritable(): bool {

		$this->expects(['to', 'accountedWithOperations', 'financialYear', 'declaredAt']);

		// Sur accountedWithOperations et non sur accountedAt : ce dernier est posé par tout passage au
		// statut comptabilisé (DeclarationLib::update()), y compris quand l'utilisateur se contente de
		// dire qu'il a comptabilisé ailleurs. Seul doCreateOperations() a écrit des écritures, et lui
		// seul pose ce drapeau.
		// Une déclaration pas encore enregistrée n'a aucun envoi, chacun citant son identifiant. Une
		// déclaration envoyée reste figée jusqu'au compte rendu : la modifier changerait ce que les
		// impôts sont en train de lire (R-91).
		// La clôture ne ferme que la déclaration déjà déposée : l'annuelle se dépose souvent après elle, et la structure
		// doit pouvoir la remplir puis la dire déposée (décidé le 2026-12-15). Rien ne s'écrit dans l'exercice clos :
		// le dépôt n'y valide aucune écriture (DeclarationLib::deposit()), et la liquidation passe dans l'exercice
		// ouvert, réduite à ce que le virement de clôture n'a pas écrit (VatLib::isLiquidatedByClosing()).
		return (
			$this['to'] < \Clock::date()
			and $this['accountedWithOperations'] !== TRUE
			and ($this['financialYear']->isClosed() === FALSE or $this->isDeclared() === FALSE)
			and ($this->exists() === FALSE or $this['hasTransmissionPending'] === FALSE)
		);

	}

	public function acceptAccount(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['declaredAt', 'status', 'financialYear']);

		// Les écritures de liquidation soldent la TVA collectée contre la déductible : deux comptes de
		// bilan, une partie double, rien que le livre des recettes ne tienne. Aucune déclaration de ce
		// mode n'a jamais été comptabilisée, le chemin n'était simplement gardé nulle part.
		if($this['financialYear']->isCashReceipts()) {
			return FALSE;
		}

		return $this->isDeclared() and $this->isAccounted() === FALSE;

	}

	public function acceptPay(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['paidAt', 'financialYear']);

		// Le livre des recettes ne comptabilise pas la déclaration (acceptAccount()) : elle se paie dès son dépôt
		if($this['financialYear']->isCashReceipts()) {
			return $this->isDeclared() and $this->isPaid() === FALSE;
		}

		return $this->isAccounted() and $this->isPaid() === FALSE;

	}

	/**
	 * Corriger une déclaration déposée au livre des recettes, pour en déposer la rectificative. Un envoi en attente de son
	 * compte rendu la garde figée, comme pour l'édition (R-91). Payée, elle se corrige encore : une rectificative peut
	 * venir après le paiement.
	 */
	public function acceptReopen(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['declaredAt', 'financialYear', 'hasTransmissionPending']);

		return (
			$this['financialYear']->isCashReceipts() and
			$this['financialYear']->isClosed() === FALSE and
			$this->isDeclared() and
			$this['hasTransmissionPending'] === FALSE
		);

	}

	public function acceptDeclare(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['declaredAt', 'hasTransmissionPending']);

		// Un envoi en attente de son compte rendu ferme « J'ai déclaré sur le site des impôts » : la même déclaration serait déposée deux fois (R-91)
		return (
			$this['declaredAt'] === NULL and
			$this['hasTransmissionPending'] === FALSE
		);

	}

	/**
	 * Le mandat et le paiement sont ceux de la structure, mais ils se règlent depuis la page d'envoi d'une déclaration, à
	 * laquelle le geste revient.
	 */
	public function acceptAuthorize(): bool {

		return (
			$this->exists() and
			\company\TeletransmissionLib::isSendOpen() and
			$this->acceptDeclare()
		);

	}

	/**
	 * L'envoi aux impôts suit les règles de l'édition et du dépôt (R-32, R-91) : une période terminée sur un exercice
	 * ouvert, sans écritures de liquidation, ni déposée ni en attente d'un compte rendu. Le mandat et le paiement sont
	 * ceux de la structure, relus au moment de l'envoi : un compte peut avoir été désactivé ou son IBAN changé depuis
	 * l'étape Autoriser. Un remplacement rejeté dont le prélèvement doublerait peut-être celui de l'envoi qu'il visait
	 * laisse le reste à payer inconnu : rien ne repart, la structure régularise dans son espace professionnel (R-100).
	 */
	public function acceptSend(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		return (
			\company\TeletransmissionLib::isSendOpen() and
			$this->acceptUpdate() and
			$this->acceptDeclare() and
			\company\TeletransmissionLib::hasActiveMandate() and
			\structure\Structure::getConnected()->conf(\account\Configuration::class)->acceptVatPayment() and
			\company\TeletransmissionLib::hasPaidUnknown($this) === FALSE
		);

	}

	/**
	 * Réinitialiser supprime la déclaration enregistrée : la règle y est plus stricte que pour
	 * l'édition. Une déclaration dite comptabilisée a des écritures quelque part, chez OTF ou
	 * ailleurs, et effacer ce qui a été déclaré leur retirerait leur pièce. Un statut payé suppose
	 * le statut comptabilisé (acceptPay()), il est donc couvert par la même question.
	 *
	 * Le dépôt ferme aussi la porte, et sa trace survit à la réouverture : il rattache et valide les
	 * écritures qu'il a prises (DeclarationLib::declare()), et effacer la déclaration les laisserait
	 * validées sur un rattachement qu'aucune déclaration ne relirait plus. Une déclaration déposée se
	 * refait en la rouvrant, ce qui garde ses écritures. Ses factures reçues déduites avant leur règlement
	 * (DeclarationPurchase) ferment la porte de la même façon : au livre des recettes, qui n'en écrit aucune
	 * écriture, la trace est seule à dire que la taxe a été déduite, et la perdre la ferait déduire de nouveau
	 * au règlement.
	 *
	 * Une déclaration envoyée ne se supprime jamais, même après un rejet : l'envoi se garde dix ans et la désigne
	 * (R-15, R-98).
	 */
	public function acceptReset(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['declaredAt', 'hasOperations', 'hasDeclarationPurchase', 'hasTransmission']);

		return (
			$this->acceptUpdate() and
			$this->isAccounted() === FALSE and
			$this->isDeclared() === FALSE and
			$this['hasOperations'] === FALSE and
			$this['hasDeclarationPurchase'] === FALSE and
			$this['hasTransmission'] === FALSE
		);

	}

	public function isCredit(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		return $this->getCredit() > 0;

	}

	public function getCredit(): float {

		$this->expects(['data']);

		return (float)($this['data']['0705'] ?? 0);

	}

	public function isDeclarationOpenPeriod(): bool {

		$this->expects(['limit']);

		return \Clock::date() <= date('Y-m-d', strtotime($this['limit']));
	}

	/**
	 * L'échéance est passée sans dépôt. Une déclaration comptabilisée ou payée a été déposée : elle n'est jamais en retard.
	 */
	public function isLate(): bool {

		$this->expects(['limit', 'declaredAt']);

		return (
			$this->isDeclared() === FALSE and
			$this['limit'] < \Clock::date()
		);

	}

	/**
	 * L'échéance tombe dans les prochains jours et la déclaration n'est pas encore déposée.
	 */
	public function isLimitNear(): bool {

		$this->expects(['limit', 'declaredAt']);

		return (
			$this->isDeclared() === FALSE and
			$this['limit'] >= \Clock::date() and
			$this['limit'] <= date('Y-m-d', \Clock::shift(VatSetting::DELAY_REMIND_BEFORE_LIMIT_IN_DAYS.' days'))
		);

	}

	/**
	 * Le montant à payer tel qu'il part, arrondi à l'euro le plus proche comme toute valeur de l'envoi (vol. III 3.2.5.1).
	 * Un formulaire sans total dû, ou une déclaration néant ou créditrice, ne doit rien.
	 */
	public function getDue(): int {

		$this->expects(['data']);

		$field = $this->getCerfaClass()::TOTAL_DUE_FIELD;

		return ($field === '') ? 0 : (int)round((float)($this['data'][$field] ?? 0));

	}

	/**
	 * La demande de remboursement part avec la déclaration, dans un second envoi, quand le formulaire en porte une que
	 * {siteName} sait envoyer (R-34, R-74).
	 */
	public function hasEdiRefund(): bool {

		return (
			$this->getCerfaClass()::EDI_REFUND_FORM !== '' and
			$this->getRefundRequested() > 0
		);

	}

	public function getRefundRequested(): float {

		$this->expects(['data']);

		return (float)($this['data'][$this->getCerfaClass()::REFUND_REQUESTED_FIELD] ?? 0);

	}

	public function getRefundMaximum(): float {

		$this->expects(['data']);

		return (float)($this['data'][$this->getCerfaClass()::REFUND_MAXIMUM_FIELD] ?? 0);

	}

	public function getRefundExcess(): float {

		$this->expects(['data']);

		return (float)($this['data'][$this->getCerfaClass()::REFUND_EXCESS_FIELD] ?? 0);

	}

	/**
	 * Minimum de la part de crédit seule : l'excédent de versement se rembourse sans seuil, le 3517-S
	 * (cadre VII, cases a et b) et le 3517-AGR (lignes 42 et 43) ne posant le minimum que sur le crédit.
	 * Une cession, une cessation, un décès ou l'entrée dans un groupe TVA lèvent le minimum.
	 */
	public function getRefundMinimum(): int {

		$this->expects(['cerfa', 'to', 'refundEvent']);

		if($this['refundEvent'] !== NULL) {
			return 0;
		}

		return VatLib::getRefundMinimum($this['cerfa'], $this['to']);

	}

	/**
	 * Ce qu'une demande porte au-delà de l'excédent de versement est du crédit, soumis au minimum.
	 */
	public function getRefundLowest(): float {

		return $this->getRefundExcess() + $this->getRefundMinimum();

	}

	public function hasRefundableCredit(): bool {

		return $this->getRefundMaximum() - $this->getRefundExcess() >= $this->getRefundMinimum();

	}

	public function isRefundComplete(): bool {

		$this->expects(['refundAt', 'refundApplicant', 'refundQuality', 'refundMethod', 'refundIban']);

		return (
			$this['refundAt'] !== NULL and
			$this['refundApplicant'] !== NULL and
			$this['refundQuality'] !== NULL and
			match($this['refundMethod']) {
				Declaration::BANK => $this['refundIban'] !== NULL,
				Declaration::IMPUTATION => TRUE,
				NULL => FALSE,
			}
		);

	}

	public function acceptRefund(): bool {

		return $this->exists() and $this->isWritable() and $this->getRefundMaximum() > 0;

	}

	/**
	 * La question ne se pose qu'à une déclaration déposée qui a demandé un remboursement, par le formulaire de demande
	 * (refundAt) ou sur la seule déclaration, la demande partant alors par le site des impôts : la frise attend la réponse
	 * dans les deux cas. C'est elle qui décide si les ventes omises d'avant sa période se régularisent encore sur la
	 * déclaration suivante (VatLib::getRectificationRanges()).
	 */
	public function acceptUpdateRefundReceived(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['status']);

		return (
			$this['status'] !== Declaration::DRAFT and
			$this->getRefundRequested() > 0
		);

	}

	public function acceptDownloadRefund(): bool {

		return $this->exists() and $this->isRefundComplete() and $this->getRefundRequested() > 0;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('refundApplicant')
			->addAfterCheck('empty', fn(?string $refundApplicant): bool => $refundApplicant !== NULL);

		$l->property('refundReceived')
			->addAfterCheck('empty', fn(?bool $refundReceived): bool => $refundReceived !== NULL);

		$l->property('refundQuality')
			->addAfterCheck('empty', fn(?string $refundQuality): bool => $refundQuality !== NULL);

		$l->property('refundMethod')
			->addAfterCheck('empty', fn(?string $refundMethod): bool => $refundMethod !== NULL);

		$l->property('refundBankAccount')
			->addAfterCheck('empty', function(\bank\BankAccount &$eBankAccount, \PropertyList $l): bool {

				if($l->isBuilt('refundMethod') and $this['refundMethod'] !== Declaration::BANK) {
					$eBankAccount = new \bank\BankAccount();
					return TRUE;
				}

				$eBankAccount = \bank\BankAccountLib::getById($eBankAccount);

				return $eBankAccount->notEmpty() and $eBankAccount['status'] === \bank\BankAccount::ACTIVE;

			});

		// Deux pseudo-propriétés pour un même montant, qui vit dans data : refundAmount est saisi dans le
		// panneau de la demande, refundRequested dans la case du formulaire, où le message doit tenir.
		$l->property('refundAmount')
			->addAfterCheck('empty', fn(int $value): bool => $value > 0);

		foreach(['refundAmount', 'refundRequested'] as $property) {

			$l->property($property)
				->replaceCast(function(mixed &$value): bool {
					$value = (int)$value;
					return TRUE;
				})
				->replaceCheck(fn(int $value): bool => $value >= 0)
				->addAfterCheck('tooHigh', fn(int $value): bool => $value <= $this->getRefundMaximum())
				->addAfterCheck('tooLow', fn(int $value): bool => $value <= $this->getRefundExcess() or $value >= $this->getRefundLowest())
				->replaceSet(function(int $value) use($property): void {
					$this[$property] = $value;
				});

		}

		$l->property('refundEventDate')
			->addAfterCheck('empty', function(?string &$refundEventDate, \PropertyList $l): bool {

				if($l->isBuilt('refundEvent') and $this['refundEvent'] === NULL) {
					$refundEventDate = NULL;
					return TRUE;
				}

				return $refundEventDate !== NULL;

			});

	}


}
?>
