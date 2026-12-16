<?php
namespace cash;

/**
 * La reprise au propre d'un cahier relié (chantier cahier-a-traiter, lot 7, planche 1 section 1 validée le
 * 24/09/2026) : au-delà de `CashSetting::REPRISE_LINES_MIN` lignes en défaut, la file propose de désactiver le
 * cahier et d'en recréer un, à une date et avec un solde qui le font repartir juste.
 *
 * Deux temps, parce que le solde se lit chez le partenaire et que l'écran ne doit rien lui demander (décision
 * de l'architecte, `lots.md`) :
 * - à l'import, `getAtImport()` pose la date et le solde dans `Import.result['reprise']` ;
 * - à l'affichage, `get()` les relit, et ne les montre que si le cahier est encore en défaut.
 *
 * Depuis la décision du 30/10/2026, seul un cahier Stripe voit le message (`Register::acceptRepriseProposal()`) :
 * le solde SumUp à une date passée se reconstitue au lieu de se lire, et un cahier tenu en ventes groupées par jour
 * franchit le seuil sans que son solde soit faux. L'import SumUp pose toujours la reprise, et sa date borne encore
 * les règlements carte que le cahier SumUp retient (`SuggestionLib::getAwaiting()`) : retirer le message ne change
 * rien de ce que les cahiers existants suggèrent.
 *
 * **Une ligne en défaut** est une transaction en attente sans vente proposée en face, ou un versement en attente
 * de son mouvement bancaire : ce que la colonne « Vente Ouvretaferme » de la file montre vide. Le calcul exact
 * rejoue le rapprochement de chaque transaction (`TransactionLib::getWaiting()`), soit 30 s sur les 711 lignes
 * du cahier n°6 d'une structure. On lui substitue les transactions hors du pré-filtre des proposables
 * (`TransactionLib::getProposableIds()`, sur-ensemble exact des transactions qui reçoivent une proposition),
 * en 0,1 s et sans API. C'est un minorant : il peut retarder le message, jamais le faire paraître à tort.
 * Mesuré le 24/09/2026 sur la copie de prod : 33 lignes contre 52 exactes sur le cahier n°6 d'une autre structure, 709 contre 710 sur
 * celui de la première, aucune ligne comptée qui ne soit en défaut, et les deux dates de reprise de la planche retrouvées
 * (17/09 et 22/09). Le sens « sans candidat » (`reconciliable` faux) n'est pas celui du message : les crédits
 * carte de la première ont tous un candidat d'un autre mode (CL-27), et il la daterait du 02/09.
 */
class RepriseLib {

	// Ce que `getRefundRepairable()` dit d'un remboursement mal rapproché
	const REPAIRABLE = 'repairable';
	const VALIDATED = 'validated';
	const BANK = 'bank';

	/**
	 * Les lignes en défaut et la date de reprise, NULL sous le seuil ou sans date possible.
	 *
	 * La date est le lendemain du dernier versement : ce versement solde tout ce qui était encaissé avant lui, et
	 * un cahier ouvert le jour même l'importerait sans les encaissements qu'il solde (planche, cette autre structure au 16/09
	 * demanderait 95,00 €). Les lignes en défaut postérieures au jour de ce versement passent dans le nouveau cahier, où
	 * elles restent à traiter. On ne prend pas le premier versement qui suit la dernière ligne en défaut : sur un
	 * cahier où une ligne en défaut arrive presque chaque jour, ce versement n'existe pas encore, et le message
	 * s'éteindrait jusqu'au suivant (décidé le 24/09/2026 : « le message toujours affiché », qui remplace l'écart 2
	 * accordé par le maquetteur le même jour). Sans aucun versement, il n'y a pas de date, donc pas de message.
	 *
	 * Le seuil se juge sur les seules lignes en défaut antérieures à la date, celles que la reprise fait
	 * disparaître : un cahier dont les lignes en défaut suivent toutes le dernier versement les retrouverait
	 * dans le nouveau, et le message ne réglerait rien (décidé le 25/09/2026, sur la proposition du
	 * relecteur). `lines` les compte.
	 *
	 * @return array{lines: int, date: string}|null
	 */
	public static function getDate(Register $eRegister): ?array {

		$cTransaction = Transaction::model()
			->select(['id', 'date', 'source'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->getCollection();

		if($cTransaction->count() <= CashSetting::REPRISE_LINES_MIN) {
			return NULL;
		}

		$proposable = TransactionLib::getProposableIds($eRegister);

		$cTransactionDefault = $cTransaction->find(fn($eTransaction) => (
			$eTransaction->isPayout() or
			in_array($eTransaction['id'], $proposable, TRUE) === FALSE
		));

		if($cTransactionDefault->count() <= CashSetting::REPRISE_LINES_MIN) {
			return NULL;
		}

		$eTransactionPayout = Transaction::model()
			->select(['date'])
			->whereRegister($eRegister)
			->whereSource(Transaction::BANK_CASHFLOW)
			->sort(['date' => SORT_DESC])
			->get();

		if($eTransactionPayout->empty()) {
			return NULL;
		}

		$date = date('Y-m-d', strtotime(substr($eTransactionPayout['date'], 0, 10).' + 1 day'));

		$cTransactionCleared = $cTransactionDefault->find(fn($eTransaction) => substr($eTransaction['date'], 0, 10) < $date);

		if($cTransactionCleared->count() <= CashSetting::REPRISE_LINES_MIN) {
			return NULL;
		}

		return [
			'lines' => $cTransactionCleared->count(),
			'date' => $date,
		];

	}

	/**
	 * Ce que l'import garde pour l'écran, NULL s'il n'y a rien à proposer.
	 *
	 * `$balanceAt` lit le solde du partenaire au début d'une journée (`\sumup\AccountLib::getBalanceAt()`,
	 * `StripeLib::getBalanceAt()`). Le solde passe par `RegisterLib::getLinkInitialAmount()`, celui que la
	 * liaison donnerait à un cahier neuf, et non par `RegisterLib::getPartnerReprise()`, qui y ajoute les opérations du cahier
	 * courant (écart 1 accordé par le maquetteur le 24/09/2026). Un partenaire qui ne répond pas, ou un solde qui
	 * ne fait pas foi, ne donne pas de solde, donc pas de message : la lecture chez le partenaire ne fait jamais
	 * échouer l'import. `getDate()` n'appelle que la base, comme le reste de l'import.
	 *
	 * @param \Closure(string): array{balance: float, isReliable: bool} $balanceAt
	 * @return array{lines: int, date: string, balance: float}|null
	 */
	public static function getAtImport(Register $eRegister, \Closure $balanceAt): ?array {

		$reprise = self::getDate($eRegister);

		if($reprise === NULL) {
			return NULL;
		}

		try {
			['balance' => $balance, 'isReliable' => $isReliable] = $balanceAt($reprise['date']);
		} catch(\Exception) {
			return NULL;
		}

		$balance = RegisterLib::getLinkInitialAmount([
			'isOpen' => FALSE,
			'balance' => $balance,
			'isReliable' => $isReliable,
		]);

		if($balance === NULL) {
			return NULL;
		}

		return $reprise + ['balance' => $balance];

	}

	/**
	 * La reprise à montrer, NULL sinon, et toujours NULL pour un cahier qui ne reçoit pas le message
	 * (`Register::acceptRepriseProposal()`), quelle que soit la reprise que son import a posée.
	 *
	 * Relue sur le dernier import, elle est aussi confrontée à la file du moment : un cahier remis d'aplomb depuis
	 * perd le message sans attendre l'import suivant. Le compte du moment prend toutes les transactions en
	 * attente, déjà chargées par la page, et majore donc les lignes en défaut : il ne peut éteindre le message
	 * qu'à raison.
	 *
	 * La phrase nomme ce avec quoi le compte ne concorde (règle de la planche) : le relevé bancaire si la structure
	 * en a importé un, les ventes si elle en a réglé par un moyen que la file rapproche du cahier : le sien, et la
	 * carte bancaire générique (`TransactionLib::getReconciliableMethods()`), sans quoi un cahier relié dont les
	 * ventes sont saisies en carte ne parlerait que du relevé. Sans l'un ni l'autre, la planche n'a pas de phrase,
	 * et rien ne s'affiche.
	 *
	 * @return array{lines: int, date: string, balance: float, bank: bool, sales: bool}|null
	 */
	public static function get(Register $eRegister, Import $eImportLast, int $transactionsWaiting): ?array {

		if($eRegister->acceptRepriseProposal() === FALSE) {
			return NULL;
		}

		$reprise = $eImportLast->empty() ? NULL : ($eImportLast['result']['reprise'] ?? NULL);

		if(
			$reprise === NULL or
			$transactionsWaiting <= CashSetting::REPRISE_LINES_MIN
		) {
			return NULL;
		}

		$reprise['bank'] = \bank\Cashflow::model()->exists();

		$reprise['sales'] = \payment\Payment::model()
			->whereStructure(\structure\Structure::getConnected())
			->whereMethod('IN', TransactionLib::getReconciliableMethods($eRegister['paymentMethod'], $eRegister->getPartner()))
			->exists();

		if($reprise['bank'] === FALSE and $reprise['sales'] === FALSE) {
			return NULL;
		}

		return $reprise;

	}

	/**
	 * Libère de leur rapprochement les transactions d'un cahier désactivé, datées de D ou après lors d'une
	 * reprise, toutes à la désactivation (`RegisterLib::update()`), et les rend.
	 *
	 * La désactivation supprime le brouillard, mais `TransactionLib::restore()` ne remet en attente qu'une
	 * transaction soldée à la main : celle qu'une vente a rapprochée garde son règlement, parce que pour une ligne
	 * supprimée seule, l'import suivant la réécrit. Un cahier désactivé n'importe plus, et son règlement reste
	 * tenu : `TransactionLib::excludeReconciliated()` l'écarte de toute transaction d'un autre cahier, dont celle
	 * que le nouveau cahier importe pour le même paiement. Mesuré en prod le 27/09/2026 sur une structure : 25 paiements
	 * au lecteur du 26/09 en attente dans le nouveau cahier, tous tenus par les transactions de l'ancien, que le
	 * cron du matin avait rapprochées avant la reprise.
	 *
	 * Un versement garde de même son mouvement bancaire : `TransactionLib::getCashflowsToReconciliate()` écarte
	 * tout mouvement tenu par une transaction, quel que soit son cahier. Mesuré en dev le 08/10/2026 sur une autre structure :
	 * 36 versements du nouveau cahier en attente, leurs mouvements tenus par le cahier désactivé le même jour, et
	 * le nouveau cahier invité à repartir au propre (`RepriseLib::get()`) alors que son solde était juste.
	 *
	 * Une transaction dont une ligne vit encore n'est pas touchée : son rapprochement est réel, et sa ligne reste
	 * au cahier avec sa signature, hors de la comptabilité si elle n'y est pas encore (`CashLib::whereForAccounting()`).
	 * Elle reste rapprochée, et son règlement reste tenu par l'ancien cahier.
	 * Une transaction libérée ne porte aucune trace d'annulation (`canceledPayment`) : elle ne recevra plus de
	 * proposition, son cahier est délié.
	 * Un cahier réactivé retrouve ses rapprochements par les passes de son import suivant, qui réécrivent aussi
	 * ses lignes, comme pour un cahier neuf.
	 */
	public static function releaseTransactions(Register $eRegister, ?string $date = NULL): \Collection {

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::RECONCILED)
			->whereDate('>=', $date.' 00:00:00', if: $date !== NULL)
			->getCollection();

		if($cTransaction->empty()) {
			return new \Collection();
		}

		$transactionsKept = Cash::model()
			->whereRegister($eRegister)
			->whereTransaction('IN', $cTransaction)
			->whereStatus('!=', Cash::DELETED)
			->getColumn('transaction')
			->getIds();

		$cTransactionReleased = $cTransaction->find(fn($eTransaction) => in_array($eTransaction['id'], $transactionsKept, TRUE) === FALSE);

		foreach($cTransactionReleased as $eTransaction) {
			self::releaseTransaction($eTransaction);
		}

		return $cTransactionReleased;

	}

	/**
	 * Remet une transaction rapprochée en attente, sans son règlement, sa vente ni son mouvement bancaire.
	 */
	public static function releaseTransaction(Transaction $eTransaction): void {

		$eTransaction['status'] = Transaction::WAITING;
		$eTransaction['reconciliation'] = NULL;
		// Un versement ou un transfert garde sa nature : seul le rapprochement sur pièce se défait,
		// et une source effacée ferait lire un débit comme un remboursement, un crédit comme une vente
		if($eTransaction->isFundsMovement() === FALSE) {
			$eTransaction['source'] = NULL;
		}
		$eTransaction['payment'] = new \payment\Payment();
		$eTransaction['sale'] = new \selling\Sale();
		$eTransaction['invoice'] = new \selling\Invoice();
		$eTransaction['invoicing'] = new \invoicing\Invoicing();
		$eTransaction['wallet'] = new \payment\Wallet();
		$eTransaction['cashflow'] = new \bank\Cashflow();

		TransactionLib::update($eTransaction, ['status', 'reconciliation', 'source', 'payment', 'sale', 'invoice', 'invoicing', 'wallet', 'cashflow']);

	}

	/**
	 * Les remboursements que l'import a rapprochés du règlement d'un avoir qui ne pouvait pas être le leur, avant que le
	 * rapprochement n'écarte les avoirs annulés et les règlements d'un moyen que le cahier ne rapproche pas
	 * (`TransactionLib::getRefundElement()`, `migration/2026-11-27-remboursements-avoir-rapprochement.md`).
	 *
	 * Chaque transaction porte son règlement (`ePayment`), ses lignes de cahier (`cCash`) et son motif (`motive`) :
	 * - `canceled` : l'avoir est annulé, le rapprochement se défait (`releaseRefund()`) et la ligne réclame son avoir ;
	 * - `method` : l'avoir non annulé rembourse bien ce montant, son règlement d'un moyen que le cahier ne rapproche pas
	 *   (ni le sien ni la carte bancaire générique, qui garde son moyen, décidé le 2026-11-27) passe au moyen du cahier
	 *   (`requalifyRefundPayment()`). Défait, le remboursement ne se résoudrait plus : l'avoir existe, la ligne n'en
	 *   réclamerait aucun et aucune proposition ne viendrait d'un autre moyen.
	 *
	 * Seul l'import rapproche sans motif (`reconciliation` NULL) : un rapprochement à la main ou par une passe de la
	 * structure a été choisi, il reste.
	 */
	public static function getRefundsMisreconciled(Register $eRegister): \Collection {

		$eRegister->expects(['paymentMethod', 'stripe', 'sumup']);

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereType(Transaction::DEBIT)
			->whereStatus(Transaction::RECONCILED)
			->whereReconciliation(NULL)
			->whereSource(Transaction::SELL_SALE)
			->whereParent('!=', NULL)
			->wherePayment('!=', NULL)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cTransaction->empty()) {
			return new \Collection();
		}

		// Le règlement vit dans la base commune, la transaction dans celle de la structure : deux requêtes
		$cPayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection() + [
				'sale' => ['preparationStatus', 'priceIncludingVat', 'duplicateOf'],
			])
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $cTransaction->getColumnCollection('payment')->getIds())
			->getCollection(index: 'id');

		$cTransactionMisreconciled = new \Collection();

		foreach($cTransaction as $eTransaction) {

			// Un règlement que la base commune ne rend plus pour la structure (supprimé depuis le rapprochement) n'a rien à reprendre
			$ePayment = $cPayment->offsetExists($eTransaction['payment']['id']) ? $cPayment[$eTransaction['payment']['id']] : new \payment\Payment();

			if(
				$ePayment->empty() or
				$ePayment['sale']->empty() or
				$ePayment['sale']['priceIncludingVat'] >= 0 or
				$ePayment['sale']['duplicateOf']->empty()
			) {
				continue;
			}

			if($ePayment['sale']['preparationStatus'] === \selling\Sale::CANCELED) {
				$motive = 'canceled';
			} else if(TransactionLib::getReconciliableMethods($eRegister['paymentMethod'], $eRegister->getPartner())->find(fn(\payment\Method $eMethod) => $eMethod->is($ePayment['method']))->empty()) {
				$motive = 'method';
			} else {
				continue;
			}

			$eTransaction['motive'] = $motive;
			$eTransaction['ePayment'] = $ePayment;
			$eTransaction['cCash'] = self::getRefundCashes($eTransaction);

			$cTransactionMisreconciled[] = $eTransaction;

		}

		return $cTransactionMisreconciled;

	}

	// Les lignes de cahier d'un remboursement rapproché, ligne de frais comprise
	private static function getRefundCashes(Transaction $eTransaction, bool $forUpdate = FALSE): \Collection {

		$mCash = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($eTransaction['register'])
			->whereTransaction($eTransaction)
			->whereStatus('!=', Cash::DELETED);

		if($forUpdate) {
			$mCash->option('for-update');
		}

		return $mCash->getCollection();

	}

	/**
	 * Un remboursement de `getRefundsMisreconciled()` se reprend seulement quand toutes ses lignes sont en brouillon : une
	 * ligne validée appartient à une période figée (`VALIDATED`). Un règlement d'un autre moyen déjà rapproché d'une
	 * opération bancaire reste aussi (`BANK`) : passé au moyen du cahier, il dirait l'argent sorti par Stripe ou SumUp
	 * tout en restant sur son virement.
	 */
	public static function getRefundRepairable(Transaction $eTransaction): string {

		$eTransaction->expects(['cCash', 'motive', 'ePayment']);

		if(self::hasOnlyDraftCashes($eTransaction['cCash']) === FALSE) {
			return self::VALIDATED;
		}

		if(
			$eTransaction['motive'] === 'method' and
			$eTransaction['ePayment']['cashflow']->notEmpty()
		) {
			return self::BANK;
		}

		return self::REPAIRABLE;

	}

	private static function hasOnlyDraftCashes(\Collection $cCash): bool {
		return $cCash->find(fn(Cash $eCash) => $eCash['status'] !== Cash::DRAFT)->empty();
	}

	/**
	 * Défait le rapprochement d'un remboursement avec le règlement d'un avoir annulé (motif `canceled` de
	 * `getRefundsMisreconciled()`) : ses lignes de cahier sont supprimées et la transaction attend de nouveau son avoir,
	 * sans `canceledPayment` ni `reconciliation` à CANCELED, que l'annulation par l'utilisateur pose
	 * (`TransactionLib::cancelReconciliation()`) et qui l'écarteraient des passes suivantes. Le règlement de l'avoir reste
	 * payé : sa vente est annulée.
	 *
	 * Rend FALSE sans rien écrire quand le rapprochement a changé depuis la lecture, ou qu'une ligne n'est plus en
	 * brouillon. Un refus ferme la transaction par commit(), rien n'y étant écrit : un rollBack() défairait aussi celle
	 * de l'appelant.
	 */
	public static function releaseRefund(Transaction $eTransaction): bool {

		Transaction::model()->beginTransaction();

			$eTransactionLocked = self::getRefundLocked($eTransaction);

			if($eTransactionLocked->empty()) {
				Transaction::model()->commit();
				return FALSE;
			}

			if($eTransactionLocked['cCash']->notEmpty()) {
				CashLib::delete($eTransactionLocked['cCash']->first());
			}

			self::releaseTransaction($eTransactionLocked);

		Transaction::model()->commit();

		return TRUE;

	}

	/**
	 * Passe au moyen du cahier le règlement de l'avoir non annulé qu'un remboursement a rapproché (motif `method` de
	 * `getRefundsMisreconciled()`) : l'argent est sorti par Stripe ou SumUp, et le règlement le dit désormais. Le
	 * rapprochement et les lignes de cahier restent, une ligne ne portant aucun moyen.
	 *
	 * Le règlement est verrouillé par sa ligne de cahier (`SuggestionLib::import()`), et `PaymentLib::update()` n'écrit
	 * rien sur un règlement verrouillé : il se déverrouille le temps de l'écriture. Rend FALSE sans rien écrire quand le
	 * rapprochement a changé depuis la lecture, qu'une ligne n'est plus en brouillon, que le règlement est clos ou qu'il
	 * est rapproché d'une opération bancaire (`getRefundRepairable()`), par commit() comme `releaseRefund()`.
	 */
	public static function requalifyRefundPayment(Transaction $eTransaction): bool {

		Transaction::model()->beginTransaction();

			$eTransactionLocked = self::getRefundLocked($eTransaction);

			if($eTransactionLocked->empty()) {
				Transaction::model()->commit();
				return FALSE;
			}

			$ePayment = \payment\Payment::model()
				->select(\payment\Payment::getSelection())
				->whereStructure(\structure\Structure::getConnected())
				->whereId($eTransactionLocked['payment'])
				->getForUpdate();

			if(
				$ePayment->empty() or
				$ePayment['closed'] or
				$ePayment['cashflow']->notEmpty()
			) {
				Transaction::model()->commit();
				return FALSE;
			}

			$locked = $ePayment['locked'];

			if($locked) {
				\payment\PaymentLib::unlock($ePayment);
			}

			$ePayment['method'] = $eTransactionLocked['register']['paymentMethod'];

			\payment\PaymentLib::update($ePayment, ['method']);

			if($locked) {
				\payment\PaymentLib::lock($ePayment);
			}

		Transaction::model()->commit();

		return TRUE;

	}

	/**
	 * Le remboursement relu sous verrou, avec ses lignes de cahier, s'il est encore rapproché par l'import du même
	 * règlement et que toutes ses lignes sont en brouillon ; un élément vide sinon. Une lecture d'avant la transaction
	 * ne garde pas l'écriture : une validation du brouillard peut passer entre les deux.
	 */
	private static function getRefundLocked(Transaction $eTransaction): Transaction {

		$eTransaction->expects(['payment']);

		$eTransactionLocked = Transaction::model()
			->select(Transaction::getSelection())
			->whereId($eTransaction)
			->getForUpdate();

		if(
			$eTransactionLocked->empty() or
			$eTransactionLocked['status'] !== Transaction::RECONCILED or
			$eTransactionLocked['reconciliation'] !== NULL or
			$eTransactionLocked['payment']->is($eTransaction['payment']) === FALSE
		) {
			return new Transaction();
		}

		$eTransactionLocked['cCash'] = self::getRefundCashes($eTransactionLocked, forUpdate: TRUE);

		if(self::hasOnlyDraftCashes($eTransactionLocked['cCash']) === FALSE) {
			return new Transaction();
		}

		return $eTransactionLocked;

	}

	/**
	 * Les passes de l'import sur les transactions déjà en base, sans rien demander au partenaire : celles que
	 * `TransactionLib::importFamilies()` enchaîne après la récupération, dans le même ordre. Pour un cahier dont
	 * les règlements viennent d'être libérés, et en dev, où l'API n'est pas appelable.
	 *
	 * @return array{reconciled: int, refunded: int, payoutReconciled: int, attached: int, cashed: int}
	 */
	public static function reconciliateWaiting(Register $eRegister): array {

		return [
			'reconciled' => TransactionLib::reconciliateWaitingByPayment($eRegister) + TransactionLib::reconciliateWaitingBySameDay($eRegister) + TransactionLib::reconciliateWaitingBySum($eRegister),
			'refunded' => TransactionLib::reconciliateWaitingRefunds($eRegister),
			'payoutReconciled' => TransactionLib::reconciliateWaitingPayouts($eRegister) + TransactionLib::reconciliateManualPayouts($eRegister),
			'attached' => TransactionLib::attachExistingCash($eRegister),
			'cashed' => TransactionLib::importReconciledInCash($eRegister),
		];

	}

}
?>
