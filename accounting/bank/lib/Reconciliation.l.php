<?php
namespace bank;

class ReconciliationLib extends ReconciliationCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		// `paymentMethod` après le document : son étape `known` lit s'il règle un achat
		return ['cashflow', 'payment', 'source', 'sale', 'invoice', 'invoicing', 'paymentMethod', 'creditNotes', 'amount', 'others'];
	}

	public static function delegateByCashflow(): ReconciliationModel {

		return new ReconciliationModel()
			->select(Reconciliation::getSelection())
			->delegateCollection('cashflow');

	}

	public static function setImported(Reconciliation $eReconciliation, string $hash) {

		$eReconciliation->expects(['id', 'accountingHash']);

		if($eReconciliation['accountingHash'] === NULL) {

			Reconciliation::model()->update($eReconciliation, ['accountingHash' => $hash]);

		}

	}

	public static function setImportedByCash(\cash\Cash $eCash, Cashflow $eCashflow, string $hash) {

		\bank\Reconciliation::model()
			->whereCash($eCash)
			->whereCashflow($eCashflow)
			->update(['accountingHash' => $hash]);

	}

	/**
	 * Reconciliation se lit du point de vue de la banque. Donc Cash::CREDIT donne un montant négatif
	 **/
	public static function createForCash(Cashflow $eCashflow, \cash\Cash $eCash): void {

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'cash' => $eCash,
			'cashStatus' => Reconciliation::VALID,
			'amount' => ($eCash['type'] === \cash\Cash::CREDIT ? -1 : 1) * $eCash['amountIncludingVat'],
			'source' => \bank\Reconciliation::CASH,
			'paidAt' => $eCash['date'],
			'paymentMethod' => $eCash['register']['paymentMethod'],
		]);

		\bank\ReconciliationLib::create($eReconciliation);

	}

	public static function createForWallet(Cashflow $eCashflow, \payment\Wallet $eWallet): void {

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'wallet' => $eWallet,
			'amount' => $eWallet['amount'],
			'source' => \bank\Reconciliation::WALLET,
			'paidAt' => $eCashflow['date'],
			'paymentMethod' => \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), 'wallet'),
		]);

		\bank\ReconciliationLib::create($eReconciliation);

	}

	public static function createForSuggestion(\preaccounting\Suggestion $eSuggestion): Reconciliation {

		$eCashflow = CashflowLib::getById($eSuggestion['cashflow']['id']);

		if(
			$eCashflow->acceptReconciliate() === FALSE or
			\cash\SuggestionLib::isStripePayout($eCashflow)
		) {
			return new Reconciliation();
		}

		$values = [];

		if($eSuggestion['source'] === \preaccounting\Suggestion::INVOICE) {

			$e = \selling\InvoiceLib::getById($eSuggestion['invoice']['id']);
			if($e->acceptReconciliate() === FALSE) {
				return new Reconciliation();
			}
			$values['invoice'] = $e;
			$values['source'] = Reconciliation::INVOICE;

		} else if($eSuggestion['source'] === \preaccounting\Suggestion::INVOICING) {

			$e = \invoicing\InvoicingLib::getById($eSuggestion['invoicing']['id']);
			if($e->acceptReconciliate() === FALSE) {
				return new Reconciliation();
			}
			$values['invoicing'] = $e;
			$values['source'] = Reconciliation::INVOICING;

		}

		$ePayment = self::getPaymentForSuggestion($eSuggestion, $e, $eCashflow);

		if($ePayment->notEmpty()) {

			if($ePayment->acceptReconciliateCashflow() === FALSE) {
				return new Reconciliation();
			}

			$amountLeft = $ePayment['amountIncludingVat'];
			$values['payment'] = $ePayment;

		} else {

			$amountLeft = round($e['netPriceIncludingVat'] - ($e['paymentAmount'] ?? 0), 2);
			$values['payment'] = new \payment\Payment(['paymentMethod' => $eSuggestion['paymentMethod']]);

		}

		// Un règlement d'achat déjà enregistré se rapproche avec son propre mode (décidé le 2026-11-24), que
		// la page Rapprocher affiche à la place du choix
		if($eSuggestion->isPurchase() and $ePayment->notEmpty()) {
			$eMethod = $ePayment['method'];
		} else {
			$eMethod = $eSuggestion['paymentMethod'];
		}

		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		if(
			$ePayment->empty() and
			$e instanceof \selling\Invoice and
			self::acceptOverpaid($eCashflow, $e)
		) {
			$amountReconciliated = $eCashflow->getReconciliationMissing();
		} else {
			$amountReconciliated = self::getReconciliatedAmount($eCashflow->getReconciliationMissing(), $amountLeft);
		}

		$eReconciliation = new \bank\Reconciliation($values + [
			'paymentMethod' => $eMethod,
			'cashflow' => $eCashflow,
			'amount' => $amountReconciliated,
			'paidAt' => $eCashflow['date'],
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		return $eReconciliation;

	}

	/**
	 * Rapproche une facture électronique reçue d'une opération déjà écrite à la main, sans toucher à
	 * l'écriture. L'état laissé est celui de l'import des achats (`\preaccounting\ImportLib`) : le
	 * rapprochement et le règlement portent l'empreinte du jeu d'écritures, qui ferme à l'import ce que
	 * l'écriture couvre déjà, et la facture justifie l'opération.
	 *
	 * Tout ce qui refuse passe avant `create()`, qui déclare le règlement à la plateforme.
	 */
	public static function createForAccounted(Reconciliation $e): void {

		$e->expects(['cashflow', 'invoicing', 'paymentMethod']);

		// L'abonnement que règle la facture, lu avant la transaction et verrouillé en première lecture, comme dans
		// `create()` : sous REPEATABLE READ, la première lecture simple fixe l'instantané que liront les règlements
		$ePass = \pass\PassLib::getBySale(\payment\PaymentTransactionLib::getSaleSettled($e['invoicing']));

		Reconciliation::model()->beginTransaction();

			if($ePass->notEmpty()) {
				\pass\PassLib::lock($ePass);
			}

			// L'opération et la facture se relisent sous verrou : deux gestes simultanés rapprocheraient
			// sinon la même facture de deux opérations, ou deux factures de la même
			Cashflow::model()
				->select(['id'])
				->whereId($e['cashflow'])
				->option('for-update')
				->get();

			\invoicing\Invoicing::model()
				->select(['id'])
				->whereId($e['invoicing'])
				->option('for-update')
				->get();

			$eCashflow = CashflowLib::getById($e['cashflow']['id']);
			$eInvoicing = \invoicing\InvoicingLib::getById($e['invoicing']['id']);
			$amount = round(abs($eCashflow['amount']), 2);

			$refusal = self::getAccountedRefusal($eCashflow, $eInvoicing);
			$ePayment = new \payment\Payment();

			if($refusal === NULL) {

				$ePayment = self::getPaymentForAccounted($eInvoicing, $amount);

				if($ePayment->empty() and abs(self::getInvoicingLeft($eInvoicing) - $amount) >= 0.005) {
					$refusal = 'Reconciliation::amount.accounted';
				}

			}

			// Rien n'est encore écrit : la transaction se referme sur les seuls verrous. Un rollBack()
			// remettrait à zéro la transaction de l'appelant.
			if($refusal !== NULL) {

				Reconciliation::model()->commit();

				\Fail::log($refusal);
				return;

			}

			$hash = $eCashflow['cOperationCashflow']->first()['hash'];

			$e['cashflow'] = $eCashflow;
			$e['invoicing'] = $eInvoicing;
			$e['source'] = Reconciliation::INVOICING;
			$e['payment'] = $ePayment;
			$e['amount'] = $eCashflow['amount'];
			$e['accountingHash'] = $hash;

			self::create($e);

			\payment\PaymentAccountingLib::setImported($e['payment'], $hash);

		Reconciliation::model()->commit();

	}

	/**
	 * Ce que l'élément chargé ne dit pas se relit ici, dans la transaction : le jeu d'écritures entier, dont
	 * une ligne peut ne pas être rattachée à l'opération, et le rapprochement déjà fait de la facture.
	 */
	private static function getAccountedRefusal(Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing): ?string {

		if($eCashflow->acceptReconciliateAccounted() === FALSE) {
			return 'Reconciliation::cashflow.accounted';
		}

		if(\cash\SuggestionLib::isStripePayout($eCashflow)) {
			return 'Reconciliation::cashflow.stripe';
		}

		$hash = $eCashflow['cOperationCashflow']->first()['hash'];

		$cOperation = \journal\Operation::model()
			->select(['id', 'number', 'vatDeclaration', 'isOpening', 'accountLabel', 'hash', 'financialYear' => \financialYear\FinancialYearElement::getSelection()])
			->whereHash($hash)
			->getCollection();

		$cOperationRefused = $cOperation->find(fn($eOperation) => (
			$eOperation->acceptWrite() === FALSE or
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES)
		));

		$isShared = \journal\OperationCashflow::model()
			->whereHash($hash)
			->whereCashflow('!=', $eCashflow)
			->exists();

		// Un règlement qui porte déjà l'empreinte a été écrit par ce jeu : il ne peut en porter qu'un
		$isPaid = \payment\Payment::model()
			->whereStructure(\structure\Structure::getConnected())
			->whereAccountingHash($hash)
			->exists();

		if($cOperationRefused->notEmpty() or $isShared or $isPaid) {
			return 'Reconciliation::cashflow.accounted';
		}

		$isReconciliated = Reconciliation::model()
			->whereInvoicing($eInvoicing)
			->whereSource(Reconciliation::INVOICING)
			->exists();

		if(
			$eInvoicing->empty() or
			$isReconciliated or
			$eInvoicing['direction'] !== \invoicing\Invoicing::IN or
			$eInvoicing['status'] !== \invoicing\Invoicing::SYNCHRONIZED or
			$eInvoicing['accountingHash'] !== NULL or
			$eInvoicing->isAccountable() === FALSE or
			$eInvoicing->acceptReconciliate() === FALSE or
			$eInvoicing->isIncomingFlow() !== ($eCashflow['type'] === Cashflow::CREDIT)
		) {
			return 'Reconciliation::invoicing.accounted';
		}

		return NULL;

	}

	/**
	 * Le règlement que la facture porte déjà pour le montant de l'opération, celui que la plateforme a
	 * transmis pour un prélèvement. Le repli de `getPaymentNotReconciliated()` sur un règlement seul vaut
	 * pour un rapprochement partiel : ici, le règlement doit valoir l'opération entière.
	 */
	private static function getPaymentForAccounted(\invoicing\Invoicing $eInvoicing, float $amount): \payment\Payment {

		$ePayment = self::getPaymentNotReconciliated($eInvoicing, $amount);

		if($ePayment->notEmpty() and abs(abs($ePayment['amountIncludingVat']) - $amount) >= 0.005) {
			return new \payment\Payment();
		}

		return $ePayment;

	}

	/**
	 * Ce qui reste à payer sur la facture, nul ou négatif quand elle est soldée ou trop payée : aucune
	 * opération ne la vaut alors.
	 */
	private static function getInvoicingLeft(\invoicing\Invoicing $eInvoicing): float {

		return round(abs($eInvoicing['netPriceIncludingVat']) - abs((float)$eInvoicing['paymentAmount']), 2);

	}

	/**
	 * Les factures reçues qu'une opération déjà écrite peut encore recevoir, la même règle pour le panneau
	 * et pour le geste de la roue (`attachInvoicingAccounted()`). Elle reprend en SQL celle de
	 * `getAccountedRefusal()`, que le geste repose sous verrou.
	 */
	private static function whereAccounted(\invoicing\InvoicingModel $mInvoicing): \invoicing\InvoicingModel {

		return \invoicing\InvoicingLib::whereAccountable($mInvoicing)
			->whereDirection(\invoicing\Invoicing::IN)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->whereAccountingHash(NULL)
			// Un document trop payé ne se rapproche plus (`Invoicing::acceptReconciliate()`)
			->where('ABS(m1.priceIncludingVat) >= ABS(COALESCE(m1.paymentAmount, 0))')
			// Un NOT IN qui rencontre un NULL n'écarte plus rien : seules les lignes qui nomment une facture
			->where('m1.id', 'NOT IN', new ReconciliationModel()
				->select(['invoicing'])
				->whereSource(Reconciliation::INVOICING)
				->whereInvoicing('!=', NULL)
				->getSql());

	}

	/**
	 * Le geste de la roue ne s'offre qu'à une opération qui a une facture à recevoir, la règle du panneau
	 * (`getInvoicingsForAccounted()`) jouée pour la page entière : deux requêtes bornées aux montants des
	 * opérations et à l'union de leurs fenêtres, la fenêtre et le sens de chacune se départageant ensuite
	 * ligne par ligne.
	 */
	public static function attachInvoicingAccounted(\Collection $cCashflow): void {

		foreach($cCashflow as $eCashflow) {
			$eCashflow['hasInvoicingAccounted'] = FALSE;
		}

		// Les opérations retenues sont celles de la page, que la boucle du bas complète : pas de clone
		$cCashflowAccounted = $cCashflow->find(fn($eCashflow) => $eCashflow->acceptReconciliateAccounted(), clone: FALSE);

		if($cCashflowAccounted->empty()) {
			return;
		}

		$amounts = [];
		$froms = [];
		$tos = [];

		// Les bornes de chaque fenêtre, et non celles de la date la plus ancienne et de la plus récente :
		// un mois retranché à une fin de mois déborde sur le suivant (31/08 donne 03/03, 01/09 donne 01/03)
		foreach($cCashflowAccounted as $eCashflow) {
			$amounts[] = round(abs($eCashflow['amount']), 2);
			[$froms[], $tos[]] = self::getWindow($eCashflow['date']);
		}

		$amounts = array_values(array_unique($amounts));
		$from = min($froms);
		$to = max($tos);

		$mPayment = \payment\Payment::model();

		// Les règlements sont en base commune et les factures en base de structure : deux requêtes
		$cPayment = \payment\Payment::model()
			->select(['invoicing', 'amountIncludingVat'])
			->whereStructure(\structure\Structure::getConnected())
			->whereSource(\payment\Payment::INVOICING)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash(NULL)
			->whereCashflow(NULL)
			->whereCash(NULL)
			->whereWallet(NULL)
			->where('ABS(m1.amountIncludingVat) IN ('.implode(', ', array_map(fn($amount) => $mPayment->format($amount), $amounts)).')')
			->getCollection();

		$paymentAmounts = [];

		foreach($cPayment as $ePayment) {
			$paymentAmounts[$ePayment['invoicing']['id']][] = round(abs($ePayment['amountIncludingVat']), 2);
		}

		$mInvoicing = \invoicing\Invoicing::model();
		$leftCondition = 'ABS(m1.netPriceIncludingVat) - ABS(COALESCE(m1.paymentAmount, 0)) IN ('.implode(', ', array_map(fn($amount) => $mInvoicing->format($amount), $amounts)).')';

		$cInvoicing = self::whereAccounted($mInvoicing)
			->select(['id', 'direction', 'type', 'date', 'priceIncludingVat', 'netPriceIncludingVat', 'paymentAmount'])
			->where('m1.date BETWEEN '.$mInvoicing->format($from).' AND '.$mInvoicing->format($to))
			->or(
				fn() => $this->where($leftCondition),
				fn() => $this->whereId('IN', array_keys($paymentAmounts)),
			)
			->getCollection();

		if($cInvoicing->empty()) {
			return;
		}

		foreach($cCashflowAccounted as $eCashflow) {

			$amount = round(abs($eCashflow['amount']), 2);
			[$from, $to] = self::getWindow($eCashflow['date']);

			$eCashflow['hasInvoicingAccounted'] = $cInvoicing->contains(fn($eInvoicing) => (
				$eInvoicing['date'] >= $from and
				$eInvoicing['date'] <= $to and
				$eInvoicing->isIncomingFlow() === ($eCashflow['type'] === Cashflow::CREDIT) and
				(
					abs(self::getInvoicingLeft($eInvoicing) - $amount) < 0.005 or
					in_array($amount, $paymentAmounts[$eInvoicing['id']] ?? [], TRUE)
				)
			));

		}

	}

	/**
	 * Les factures reçues qu'une opération déjà écrite peut recevoir : synchronisées, comptabilisables,
	 * jamais importées ni rapprochées, dans la fenêtre du rapprochement, et qui valent l'opération par un
	 * règlement déjà reçu ou par ce qui leur reste à payer.
	 */
	public static function getInvoicingsForAccounted(Cashflow $eCashflow): \Collection {

		$amount = round(abs($eCashflow['amount']), 2);
		[$from, $to] = self::getWindow($eCashflow['date']);

		$mPayment = \payment\Payment::model();

		// Les règlements sont en base commune et les factures en base de structure : deux requêtes
		$invoicingIds = \payment\Payment::model()
			->select(['invoicing'])
			->whereStructure(\structure\Structure::getConnected())
			->whereSource(\payment\Payment::INVOICING)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash(NULL)
			->whereCashflow(NULL)
			->whereCash(NULL)
			->whereWallet(NULL)
			->where('ABS(m1.amountIncludingVat) = '.$mPayment->format($amount))
			->getCollection()
			->getColumnCollection('invoicing')
			->getIds();

		$mInvoicing = \invoicing\Invoicing::model();
		$leftCondition = 'ABS(m1.netPriceIncludingVat) - ABS(COALESCE(m1.paymentAmount, 0)) = '.$mInvoicing->format($amount);

		return self::whereAccounted($mInvoicing)
			->select(self::getInvoicingSelection())
			->where('m1.date BETWEEN '.$mInvoicing->format($from).' AND '.$mInvoicing->format($to))
			->where(\invoicing\InvoicingLib::getFlowCondition(isIncoming: $eCashflow['type'] === Cashflow::CREDIT))
			->or(
				fn() => $this->where($leftCondition),
				fn() => $this->whereId('IN', $invoicingIds),
			)
			->sort(new \Sql('ABS(DATEDIFF(m1.date, '.$mInvoicing->format($eCashflow['date']).')), m1.id DESC'))
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX, 'id');

	}

	/**
	 * Le plus petit des deux montants, du signe du mouvement : c'est le mouvement qui dit le sens de
	 * l'argent, le reste d'un document pouvant être négatif quand il rembourse au lieu de réclamer.
	 */
	public static function getReconciliatedAmount(float $amountMissing, float $amountLeft): float {

		$amount = min(abs($amountMissing), abs($amountLeft));

		return ($amountMissing < 0) ? -1 * $amount : $amount;

	}

	/**
	 * Le virement règle la vente ou la facture en entier, au-delà de son reste, et la pièce passe en trop-perçu, dont la
	 * structure choisit ensuite l'issue sur sa fiche (`\payment\OverpaidLib`) ; sans choix, l'écart de la pièce va au
	 * même compte que celui du mouvement (`Payment::getAccountingGap()`). Seulement pour un encaissement qui n'a encore
	 * rien rapproché et sans commission, que la pièce reçoit comme premier règlement, et quand ce qu'il a de plus tient
	 * sous le seuil d'écart de la structure, le seuil qui la fait proposer (`getCollectionByAmount()`). Hors de ces cas,
	 * le règlement s'arrête au reste et l'écart reste sur le mouvement.
	 */
	public static function acceptOverpaid(Cashflow $eCashflow, \selling\Sale|\selling\Invoice $eElement): bool {

		$eCashflow->expects(['type', 'cReconciliation', 'eProofCommission']);

		if(
			$eCashflow['type'] !== Cashflow::CREDIT or
			$eCashflow['cReconciliation']->notEmpty() or
			$eCashflow->getCommission() !== 0.0
		) {
			return FALSE;
		}

		$over = round(abs($eCashflow->getReconciliationMissing()) - Reconciliation::getDocumentAmountLeft($eElement), 2);

		return (
			$over > 0.0 and
			$over <= \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'] and
			$eElement->acceptReconciliateOverpaid()
		);

	}

	/**
	 * Pose sur chaque ligne du panneau ce que le rapprochement en fera au-delà de son reste : `reconciliationOverpaid`
	 * quand le virement la règle en entier (`acceptOverpaid()`), et `reconciliationRefundLeft`, ce qu'un virement sortant
	 * rend au client d'une pièce dont la structure a choisi « Rembourser le client », 0 sinon.
	 */
	public static function fillOverpaid(\Collection $cElement, Cashflow $eCashflow): void {

		foreach($cElement as $eElement) {

			$isDocument = ($eElement instanceof \selling\Sale or $eElement instanceof \selling\Invoice);

			$eElement['reconciliationOverpaid'] = ($isDocument and self::acceptOverpaid($eCashflow, $eElement));
			$eElement['reconciliationRefundLeft'] = ($isDocument and $eCashflow['type'] === Cashflow::DEBIT and $eElement->acceptReconciliateRefund()) ?
				\payment\OverpaidLib::getRefundLeft($eElement) :
				0.0;

		}

	}

	/**
	 * Les comptes où s'écrira l'écart automatique d'un rapprochement (`\account\AccountLib::getGapAccountNumber()`), selon
	 * que l'opération bancaire garde un reste (`left`) ou que le règlement la dépasse (`over`). Le panneau ne les cite
	 * que sous le seuil de la structure, où l'écart ne va jamais en compte d'attente : le seuil tient lieu de montant.
	 */
	public static function getGapAccounts(string $cashflowType, string $date, float $gapMax): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($date, new \Collection());

		// Une opération qui reçoit plus que le règlement écrit un produit, celle qui reçoit moins une charge, et
		// inversement pour une opération qui sort de la banque
		[$typeLeft, $typeOver] = match($cashflowType) {
			Cashflow::CREDIT => [\journal\Operation::CREDIT, \journal\Operation::DEBIT],
			Cashflow::DEBIT => [\journal\Operation::DEBIT, \journal\Operation::CREDIT],
		};

		return [
			'left' => \account\AccountLib::getGapAccountNumber($gapMax, $typeLeft, $eFinancialYear),
			'over' => \account\AccountLib::getGapAccountNumber($gapMax, $typeOver, $eFinancialYear),
		];

	}

	/**
	 * Le règlement que rapprocherait une proposition : celui qu'elle porte, ou celui que la structure a
	 * saisi à la main sur le document. Vide quand le rapprochement en créera un.
	 *
	 * @param $cPayment Les règlements du document, quand l'appelant les a déjà lus
	 */
	public static function getPaymentForSuggestion(\preaccounting\Suggestion $eSuggestion, \invoicing\Invoicing|\selling\Invoice $eElement, Cashflow $eCashflow, ?\Collection $cPayment = NULL): \payment\Payment {

		if($eSuggestion['payment']->notEmpty() and $eSuggestion['payment']['status'] !== \payment\Payment::NOT_PAID) {
			return $eSuggestion['payment'];
		}

		return self::getPaymentNotReconciliated($eElement, $eCashflow->getReconciliationMissing(), $cPayment);

	}

	/**
	 * Règlement déjà enregistré sur l'élément (depuis la page de la vente, de la facture...) et pas encore
	 * rattaché à une opération bancaire : il correspond au même encaissement que celui qu'on rapproche.
	 *
	 * @param $cPayment Les règlements du document, quand l'appelant les a déjà lus
	 */
	public static function getPaymentNotReconciliated(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement, ?float $amount = NULL, ?\Collection $cPayment = NULL): \payment\Payment {

		if($eElement->empty()) {
			return new \payment\Payment();
		}

		$cPayment = ($cPayment ?? \payment\PaymentTransactionLib::getAll($eElement))
			->find(fn($ePayment) => (
				$ePayment['status'] === \payment\Payment::PAID and
				$ePayment->acceptReconciliateCashflow()
			));

		if($cPayment->empty()) {
			return new \payment\Payment();
		}

		// Le rattachement recalcule le document du règlement (`PaymentTransactionLib::recalculate()`) : ces
		// règlements sont ceux de l'élément, ils le portent donc tel qu'il a été chargé
		foreach($cPayment as $ePayment) {
			$ePayment->setElement($eElement);
		}

		if($amount !== NULL) {

			// Tolérance au centime : les montants comparés viennent d'un calcul de reste à rapprocher
			$ePayment = $cPayment->find(
				fn($ePayment) => abs(abs($ePayment['amountIncludingVat']) - abs($amount)) < 0.005,
				limit: 1,
				default: new \payment\Payment()
			);

			if($ePayment->notEmpty()) {
				return $ePayment;
			}

		}

		// Aucun règlement du même montant : on ne reprend le règlement en attente que s'il est seul et
		// qu'il ne reste rien à payer, cas où créer un règlement de plus ne pourrait que faire un trop-perçu
		$required = $eElement['netPriceIncludingVat'] ?? $eElement['priceIncludingVat'] ?? NULL;

		if(
			$cPayment->count() === 1 and
			$required !== NULL and
			($eElement['paymentAmount'] ?? 0) >= $required
		) {
			return $cPayment->first();
		}

		return new \payment\Payment();

	}

	public static function create(Reconciliation $e): void {

		$eStructure = \structure\Structure::getConnected();

		$e['cReconciliationCreditNote'] ??= new \Collection();
		$e['cReconciliationOther'] ??= new \Collection();
		$e['accountingHash'] ??= NULL;
		$e['commission'] ??= 0.0;
		$e['invoice'] ??= new \selling\Invoice();
		$e['invoicing'] ??= new \invoicing\Invoicing();

		// Un rapprochement qui naît avec l'empreinte d'un jeu d'écritures vient d'une opération déjà écrite
		// (`createForAccounted()`), que le panneau ordinaire refuse puisqu'elle n'a plus rien à rapprocher
		if($e['accountingHash'] === NULL) {
			$e['cashflow']->validate('acceptReconciliate');
		} else {
			$e['cashflow']->validate('acceptReconciliateAccounted');
		}

		// Une ligne de banque Stripe se rapproche par le cahier de caisse Stripe, jamais d'une pièce, quel que soit le mode
		// du règlement (décidé le 2026-12-04). Les écrans la refusent avant (étape `stripe`, `getAccountedRefusal()`)
		if(
			in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING], TRUE) and
			\cash\SuggestionLib::isStripePayout($e['cashflow'])
		) {
			throw new \NotExpectedAction('Cashflow #'.$e['cashflow']['id'].' is a Stripe payout, reconciliated from the Stripe cash register only');
		}

		if($e['source'] === Reconciliation::INVOICING) {
			$e['invoicing'] = \invoicing\InvoicingLib::getById($e['invoicing']);
		}

		// Un virement sortant qui rend le trop-perçu d'une pièce dont la structure a choisi « Rembourser le client » : la pièce
		// reste trop payée jusqu'à lui, et `acceptReconciliate()` la refuse, comme il doit la refuser à tout encaissement
		$e['isRefund'] = (
			in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE], TRUE) and
			$e['cashflow']['type'] === Cashflow::DEBIT and
			$e[$e['source']]->acceptReconciliateRefund()
		);

		if(isset($e['payment']) === FALSE or $e['payment']->exists() === FALSE) {

			$ePayment = match($e['source']) {
				Reconciliation::SALE => self::getPaymentNotReconciliated($e['sale'], round($e['amount'] + $e['commission'], 2)),
				Reconciliation::INVOICE => self::getPaymentNotReconciliated($e['invoice'], round($e['amount'] + $e['commission'], 2)),
				Reconciliation::INVOICING => self::getPaymentNotReconciliated($e['invoicing'], $e['amount']),
				Reconciliation::CASH, Reconciliation::WALLET => new \payment\Payment(),
			};

			// Seul un remboursement déjà saisi se reprend : le règlement positif d'origine, même en attente, a encaissé ce que
			// le virement sortant rend, et `getPaymentNotReconciliated()` le rendrait par son montant absolu ou par son repli
			if(
				$e['isRefund'] and
				$ePayment->notEmpty() and
				$ePayment['amountIncludingVat'] >= 0.0
			) {
				$ePayment = new \payment\Payment();
			}

			if($ePayment->empty()) {

				$ePayment = new \payment\Payment([
					'structure' => $eStructure,
					'method' => $e['paymentMethod'],
					// Avec la commission retenue par le partenaire, le règlement solde tout le reste du document,
					// l'écart sous le seuil compris (étape `commission` de `others`)
					'amountIncludingVat' => ($e['commission'] === 0.0) ? $e['amount'] : Reconciliation::getAmountLeft($e[$e['source']]),
					'status' => \payment\Payment::PAID,
					'updatable' => FALSE,
					'cashflow' => $e['cashflow'],
					'paidAt' => $e['cashflow']['date'],
				]);

			}

		} else {

			$ePayment = $e['payment'];

		}

		$e['isPaymentCreated'] = ($ePayment->notEmpty() and $ePayment->exists() === FALSE);
		// Le règlement construit ci-dessus naît verrouillé, mais s'il survit à l'annulation (marché) il doit être aussi libre qu'un règlement saisi au marché
		$e['isPaymentUpdatable'] = ($e['isPaymentCreated'] or $ePayment->empty() or $ePayment['updatable']);

		// L'abonnement que règle la pièce, lu avant la transaction et verrouillé en première lecture, avant la pièce : sous
		// REPEATABLE READ, la première lecture simple fixe l'instantané que liront les règlements, et le verrou se prend
		// dans l'ordre de `\pass\PassLib::cancel()` (`\payment\PaymentTransactionLib::lockPassSubscription()`)
		$ePass = in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING], TRUE) ?
			\pass\PassLib::getBySale(\payment\PaymentTransactionLib::getSaleSettled($e[$e['source']])) :
			new \pass\Pass();

		// Une ligne de banque Stripe est un versement, qui ne prouve pas qu'une vente précise a été payée par Stripe : elle se
		// rapproche par le cahier de caisse Stripe (`createForCash()`, source CASH), et ne crée jamais de carte en ligne sur
		// une pièce (décidé le 2026-12-02). Les écrans la refusent avant, un mode d'une suggestion peut être vide
		if(
			$e['isPaymentCreated'] and
			in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING], TRUE) and
			$ePayment['method']->notEmpty() and
			$ePayment['method']->isOnline()
		) {
			throw new \NotExpectedAction('Reconciliation of cashflow #'.$e['cashflow']['id'].' would create an online card payment');
		}

		// L'argent d'un virement est entré au crédit de la cagnotte, qui se rapproche seul (`createForWallet()`) : un
		// règlement « Cagnotte » créé ici débiterait la cagnotte. Les écrans ne proposent pas ce mode (`getMethodsForSale()`)
		if(
			$e['isPaymentCreated'] and
			in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING], TRUE) and
			$ePayment['method']->notEmpty() and
			$ePayment['method']['fqn'] === \payment\MethodLib::WALLET
		) {
			throw new \NotExpectedAction('Reconciliation of cashflow #'.$e['cashflow']['id'].' would create a wallet payment');
		}

		Reconciliation::model()->beginTransaction();

			if($ePass->notEmpty()) {
				\pass\PassLib::lock($ePass);
			}

			// Le règlement créé ici remplacerait la demande de remboursement Stripe d'un avoir. Relue sous verrou avant toute
			// autre lecture de la pièce : `claim()` verrouille l'avoir avant de poser la sienne
			if(
				$e['amount'] < 0 and
				in_array($e['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING], TRUE) and
				\payment\OnlineRefundLib::excludeRequested(new \Collection([$e[$e['source']]]), pendingOnly: FALSE, lock: TRUE)->empty()
			) {
				// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
				Reconciliation::model()->commit();
				throw new \NotExpectedAction($e['source'].' #'.$e[$e['source']]['id'].' carries a refund request');
			}

			if($e['isRefund']) {
				self::lockRefund($e);
			}

			foreach($e['cReconciliationCreditNote'] as $eReconciliationCreditNote) {
				self::create($eReconciliationCreditNote);
			}

			foreach($e['cReconciliationOther'] as $eReconciliationOther) {
				self::create($eReconciliationOther);
			}

			if($e['commission'] !== 0.0) {
				self::associateCommissionThirdParty($e);
			}

			switch($e['source']) {

				case Reconciliation::SALE:

					if($e['isRefund'] === FALSE) {
						$e['sale']->validate('acceptReconciliate');
					}

					if($ePayment->exists()) {
						\payment\PaymentTransactionLib::updateCashflow($ePayment, $e['cashflow']);
					} else {
						\payment\PaymentTransactionLib::addCollection($e['sale'], new \Collection([$ePayment]));
					}

					\payment\LinkLib::deleteOverpaidByElement($e['sale'], Reconciliation::model());
					break;

				case Reconciliation::INVOICE:

					if($e['isRefund'] === FALSE) {
						$e['invoice']->validate('acceptReconciliate');
					}

					if($ePayment->exists()) {
						\payment\PaymentTransactionLib::updateCashflow($ePayment, $e['cashflow']);
					} else {
						\payment\PaymentTransactionLib::addCollection($e['invoice'], new \Collection([$ePayment]));
					}

					\payment\LinkLib::deleteOverpaidByElement($e['invoice'], Reconciliation::model());
					break;

				case Reconciliation::INVOICING:

					$e['invoicing']->validate('acceptReconciliate');

					if($ePayment->exists()) {

						$ePayment['invoicing'] = $e['invoicing'];
						\payment\PaymentTransactionLib::updateCashflow($ePayment, $e['cashflow']);

					} else {

						// Le règlement prend le signe de ce qu'il règle, et non celui du mouvement :
						// PaymentTransactionLib::recalculate() somme les règlements pour les comparer à
						// Invoicing::getRequiredAmount(), qui a le signe de la facture. Sur une facture
						// positive, quel que soit son sens, cela rend exactement le montant absolu, comme
						// avant l'arrivée des avoirs.
						$ePayment['amountIncludingVat'] = ($e['invoicing']['netPriceIncludingVat'] < 0 ? -1 : 1) * abs($e['amount']);
						$ePayment['invoicing'] = $e['invoicing'];
						$ePayment['invoice'] = $e['invoicing']['invoice'];

						\payment\PaymentTransactionLib::addCollection($e['invoicing'], new \Collection([$ePayment]));

					}

					// Ajouter l'événement sur la PA si facture sortante
					if($e['invoicing']->acceptCashed()) {
						\invoicing\EventLib::addCashEventByPayment($ePayment, $e['invoicing']);
					}

					\invoicing\EventLib::addPaymentSentEventByPayment($ePayment, $e['invoicing']);

					break;

				// Un crédit ou un débit de cagnotte saisi depuis la fiche du client : l'opération est l'argent qu'il a reçu ou
				// rendu, qu'elle porte entier. Celui qui naît de l'opération n'a pas de règlement en base ici (`createForWallet()`)
				case Reconciliation::WALLET:

					if($ePayment->exists()) {

						$e['amount'] = ($e['amount'] < 0 ? -1 : 1) * abs($ePayment['amountIncludingVat']);

						\payment\PaymentTransactionLib::updateCashflow($ePayment, $e['cashflow']);
						\payment\WalletLib::updateCashflow($e['wallet'], $e['cashflow']);

					}

					break;
			}

			$e['paidAt'] = $e['cashflow']['date'];
			$e['payment'] = $ePayment;

			parent::create($e);

			self::createHistory($e, 'invoice-bank-reconciled');

			self::recalculateCashflowReconciliationStatus($e['cashflow']);

			// La facture reçue justifie l'opération : elle ne se propose plus à aucun justificatif, et la tâche
			// cherche une autre opération à ceux qui l'attendaient (`\proof\CashflowLib::getReceivedInvoicingSql()`)
			if(
				$e['source'] === Reconciliation::INVOICING and
				$e['invoicing']['direction'] === \invoicing\Invoicing::IN
			) {
				\proof\SuggestionLib::deleteByCashflow(new \Collection([$e['cashflow']]), \proof\Suggestion::PROPOSED);
				\proof\MatchLib::push($eStructure);
			}

			// Le moyen choisi au rapprochement s'apprend comme celui d'une écriture : les mouvements
			// en attente du même libellé le reçoivent sans attendre la comptabilisation.
			if($e['paymentMethod']->notEmpty()) {
				CashflowLib::refreshSuggestedMethod($e['cashflow']);
			}

		Reconciliation::model()->commit();

	}

	/**
	 * Le reste à rendre se relit sous le verrou de la pièce et de ses règlements, première lecture de la pièce dans la
	 * transaction : deux virements sortants rapprochés en même temps rendraient sinon plus que la somme choisie, et ce
	 * qu'ils rendent de plus reviendrait sur la vente (`\payment\OverpaidLib::getRefundedByPayment()`). Une lecture
	 * simple rendrait l'instantané, quand `for-update` rend la dernière version validée.
	 */
	private static function lockRefund(Reconciliation $e): void {

		$eElement = $e[$e['source']];

		$eElementLocked = $eElement->model()
			->select(['overpaidAllocation', 'overpaidAllocationAmount'])
			->whereId($eElement)
			->option('for-update')
			->get();

		$cPaymentLocked = \payment\Payment::model()
			->select(['id', 'status', 'amountIncludingVat'])
			->whereSale($eElement, if: $eElement instanceof \selling\Sale)
			->whereInvoice($eElement, if: $eElement instanceof \selling\Invoice)
			->option('for-update')
			->getCollection();

		if(round(abs($e['amount']), 2) > \payment\OverpaidLib::getRefundLeft($eElementLocked, $cPaymentLocked)) {
			// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
			Reconciliation::model()->commit();
			throw new \NotExpectedAction($e['source'].' #'.$eElement['id'].' has less than '.abs($e['amount']).' left to refund');
		}

	}

	/**
	 * Un client sans tiers prend celui du justificatif de la commission : l'import écrit le règlement à
	 * ce tiers (`ThirdPartyLib::getOrCreateByCustomer()`), et la commission se relit sur lui.
	 */
	private static function associateCommissionThirdParty(Reconciliation $e): void {

		$eCustomer = \proof\CashflowLib::getAccountingCustomer($e[$e['source']]);

		if($eCustomer->notEmpty() and $eCustomer['thirdParty']->empty()) {
			\selling\CustomerLib::associateThirdParty($eCustomer, $e['cashflow']['eProofCommission']['thirdParty']);
		}

	}

	/**
	 * Le règlement d'un rapprochement suit la commission rattachée après coup
	 * (`proof\CashflowLib::synchronizeCommission()`) tant que rien d'autre ne le tient : créé par le
	 * rapprochement, pas encore écrit, ni clos, ni verrouillé, ni transmis à la plateforme agréée, et
	 * sans facture électronique, qui porte ses propres événements d'encaissement.
	 */
	public static function acceptCommissionPayment(Reconciliation $eReconciliation, \payment\Payment $ePayment): bool {

		$eReconciliation->expects(['isPaymentCreated', 'invoicing']);
		$ePayment->expects(['source', 'accountingHash', 'closed', 'locked', 'partnerId', 'invoice']);

		return (
			$eReconciliation['isPaymentCreated'] and
			$eReconciliation['invoicing']->empty() and
			$ePayment['accountingHash'] === NULL and
			$ePayment['closed'] === FALSE and
			$ePayment['locked'] === FALSE and
			$ePayment['partnerId'] === NULL and
			($ePayment['source'] !== \payment\Payment::INVOICE or $ePayment['invoice']['invoicing']->empty())
		);

	}

	public static function resetForCashflow(Cashflow $eCashflow): void {

		Reconciliation::model()->beginTransaction();

			\bank\Cashflow::model()->update($eCashflow, [
				'cashStatus' => \payment\Payment::WAITING,
				'isSuggestionCalculated' => FALSE,
				'reconciliationStatus' => NULL,
			]);

			\preaccounting\Suggestion::model()
				->whereCashflow($eCashflow)
				->delete();

			$eCashflow = CashflowLib::getById($eCashflow['id']);

			\preaccounting\SuggestionLib::calculateForCashflow(\structure\Structure::getConnected(), $eCashflow);

		Reconciliation::model()->commit();

	}

	public static function detachAllForCash(\cash\Cash $eCash): void {

		$cReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereCash($eCash)
			->getCollection();

		if($cReconciliation->empty()) {
			return;
		}

		\bank\Cashflow::model()
			->whereId('IN', $cReconciliation->getColumnCollection('cashflow')->getIds())
			->update([
				'cashStatus' => \payment\Payment::WAITING,
			]);
		foreach($cReconciliation as $eReconciliation) {
			self::delete($eReconciliation);
		}

	}

	/**
	 * Annule les rapprochements portés par des mouvements bancaires sur le point de disparaître
	 * (suppression d'un import ou d'un compte bancaire).
	 *
	 * À appeler avant la suppression des mouvements : delete() remet en attente le règlement, la
	 * facture ou la caisse d'en face, et ce travail lit le mouvement.
	 */
	public static function deleteByCashflow(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		$cReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereCashflow('IN', $cCashflow->getIds())
			->getCollection();

		foreach($cReconciliation as $eReconciliation) {
			self::delete($eReconciliation);
		}

	}

	public static function deleteByPayment(\payment\Payment $ePayment): void {

		if($ePayment->empty()) {
			return;
		}

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->wherePayment($ePayment)
			->get();

		if($eReconciliation->empty()) {
			return;
		}

		self::deleteInternal($eReconciliation);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATION_CANCEL, [
			'cashflow' => $eReconciliation['cashflow'],
			'reconciliation' => $eReconciliation,
		]);

	}

	protected static function deleteInternal(Reconciliation $e): void {

		Reconciliation::model()->beginTransaction();

			parent::delete($e);

			// Le règlement créé par le rapprochement, supprimé par delete(), retire déjà la ligne par
			// deleteByPayment() : le second passage ne retire plus rien et n'écrit pas de seconde ligne
			if(self::getAffected() > 0) {
				self::createHistory($e, 'invoice-bank-unreconciled');
			}

			self::resetForCashflow($e['cashflow']);

			self::recalculateCashflowReconciliationStatus($e['cashflow']);

			// L'opération que sa facture ne justifie plus se propose de nouveau aux justificatifs
			if(
				$e['source'] === Reconciliation::INVOICING and
				$e['invoicing']['direction'] === \invoicing\Invoicing::IN
			) {
				\proof\MatchLib::push(\structure\Structure::getConnected());
			}

		Reconciliation::model()->commit();
	}

	/**
	 * La ligne d'historique de la facture que le rapprochement règle : la sienne, ou celle dont la facture
	 * électronique émise est la copie. Un rapprochement de vente, de cahier ou de cagnotte n'en écrit pas.
	 */
	private static function createHistory(Reconciliation $e, string $fqn): void {

		if($e['invoice']->notEmpty()) {
			$eInvoice = $e['invoice'];
		} else if($e['invoicing']->notEmpty()) {
			$eInvoice = $e['invoicing']['invoice'];
		} else {
			return;
		}

		if($eInvoice->empty()) {
			return;
		}

		\selling\HistoryLib::createByElement(
			new \selling\Invoice(['id' => $eInvoice['id'], 'structure' => \structure\Structure::getConnected()]),
			$fqn,
			ePayment: $e['payment']
		);

	}

	public static function deleteOneByCash(\cash\Cash $eCash): void {

		if($eCash->empty()) {
			return;
		}

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereCash($eCash)
			->get();

		if($eReconciliation->empty()) {
			return;
		}

		self::delete($eReconciliation);

	}

	// NE PAS appeler dans PaymentLib::delete() au risque d'une boucle infinie.
	public static function searchByPaymentAndDelete(\payment\Payment $ePayment): void {

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->wherePayment($ePayment)
			->get();

		if($eReconciliation->notEmpty()) {

			if($eReconciliation->acceptDelete()) {

				self::delete($eReconciliation);

			} else {

				self::deleteByPayment($ePayment);

			}
		}

	}

	public static function delete(Reconciliation $e): void {

		$e->expects(['isPaymentCreated', 'isPaymentUpdatable']);

		Reconciliation::model()->beginTransaction();

			switch($e['source']) {

				case Reconciliation::INVOICE:
					self::releasePayment($e);
					break;

				case Reconciliation::INVOICING:
					// Supprimer le règlement d'une facture émise vivante enverrait un décaissement à la
					// plateforme (EventLib::uncashPayments()) : seul celui d'une facture morte part ici.
					if($e['invoicing']->isDead()) {
						self::releasePayment($e);
					}
					break;

				case Reconciliation::SALE:
					self::releasePayment($e, keep: in_array($e['sale']['profile'], [\selling\Sale::MARKET, \selling\Sale::SALE_MARKET]));
					break;

				case Reconciliation::CASH: // appelé par deleteOneByCash où les traitements spécifiques cash doivent être faits
					break;

				case Reconciliation::WALLET:
					throw new \UnsupportedException();

			}

			self::deleteInternal($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATION_CANCEL, [
				'cashflow' => $e['cashflow'],
				'reconciliation' => $e,
			]);

		Reconciliation::model()->commit();

	}

	private static function releasePayment(Reconciliation $e, bool $keep = FALSE): void {

		// Un règlement verrouillé est tenu par une ligne de cahier, qui l'écrit en comptabilité : le
		// rapprochement qui l'a créé ne lui laisse que son rattachement bancaire à défaire
		if(
			$e['isPaymentCreated'] and
			$keep === FALSE and
			$e['payment']['closed'] === FALSE and
			$e['payment']['locked'] === FALSE
		) {
			\payment\PaymentLib::delete($e['payment']);
			return;
		}

		$ePayment = \payment\PaymentLib::getById($e['payment']);

		// getById ne rend que l'id du document, or le recalcul des règlements attend l'élément complet
		if($ePayment['source'] === \payment\Payment::SALE) {
			$ePayment['sale'] = \selling\SaleLib::getById($ePayment['sale']);
		} else if($ePayment['source'] === \payment\Payment::INVOICE) {
			$ePayment['invoice'] = \selling\InvoiceLib::getById($ePayment['invoice']);
		} else {
			$ePayment['invoicing'] = \invoicing\InvoicingLib::getById($ePayment['invoicing']);
		}

		\payment\PaymentTransactionLib::updateCashflow($ePayment, new Cashflow(), updatable: $e['isPaymentUpdatable']);

	}

	public static function recalculateCashflowReconciliationStatus(Cashflow $eCashflow): void {

		$eCashflow = CashflowLib::getById($eCashflow);

		Cashflow::model()->update($eCashflow, ['reconciliationStatus' => $eCashflow->getReconciliationStatus()]);
	}

	public static function updateByCash(\cash\Cash $eCash): void {

		switch($eCash['status']) {

			case \cash\Cash::VALID:
			case \cash\Cash::DRAFT:

				Reconciliation::model()
					->whereCash($eCash)
					->update(['cashStatus' => $eCash['status']]);
				break;

			case \cash\Cash::DELETED:

				Reconciliation::model()
					->whereCash($eCash)
					->delete();
				break;

		}

	}

	public static function updateAmount(\payment\Payment $ePayment): void {

		$ePayment->expects(['cashflow']);

		Reconciliation::model()
			->wherePayment($ePayment)
			->whereCashflow($ePayment['cashflow'])
			->update(['amount' => $ePayment['amountIncludingVat']]);

			self::recalculateCashflowReconciliationStatus($ePayment['cashflow']);


	}

	/**
	 * Utilisé uniquement dans le cas de la création d'une facture à partir d'une seule vente.
	 *
	 */
	public static function associateInvoice(\selling\Invoice $eInvoice): void {

		// On ne peut pas créer de factures à partir de plusieurs ventes payées
		if(count($eInvoice['sales']) > 1) {
			return;
		}

		// La facture reprend le rapprochement de sa vente sans que son historique le dise : le geste a été fait sur la
		// vente, avant qu'elle soit facturée (décidé le 2026-11-28)
		Reconciliation::model()
			->whereSale('IN', $eInvoice['sales'])
			->update([
				'invoice' => $eInvoice
			]);

	}
	public static function associateInvoicing(\invoicing\Invoicing $eInvoicing): void {

		Reconciliation::model()
			->whereInvoice($eInvoicing['invoice'])
			->update([
				'invoicing' => $eInvoicing
			]);

	}

	private static function getFlowCondition(Reconciliation $eReconciliation): string {

		return \invoicing\InvoicingLib::getFlowCondition(isIncoming: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT);

	}

	/**
	 * Les modes des ventes avec lesquels une opération bancaire se rapproche d'une pièce : ceux dont l'argent arrive
	 * sur le relevé, la remise de chèques et la remise de cartes du terminal de la banque comprises (décidé le
	 * 2026-12-12). La carte en ligne et la carte par SumUp se rapprochent par leur cahier de caisse (décidé le
	 * 2026-12-02, garde de `create()`), les espèces aussi, leur dépôt n'étant qu'un transfert de la caisse à la
	 * banque. La cagnotte n'en est pas : l'argent d'un virement est entré à son crédit, qui se rapproche seul
	 * (`createForWallet()`). Un mode créé par la structure ne dit pas d'où vient l'argent, il n'en est pas non plus.
	 */
	public static function getMethodsForSale(\structure\Structure $eStructure): \Collection {

		return \payment\MethodLib::getByStructure($eStructure, FALSE)
			->find(fn(\payment\Method $eMethod) => self::acceptSaleMethod($eMethod));

	}

	public static function acceptSaleMethod(\payment\Method $eMethod): bool {

		$eMethod->expects(['fqn']);

		return in_array($eMethod['fqn'], [...\payment\MethodLib::BANK, \payment\MethodLib::CHECK, \payment\MethodLib::CARD], TRUE);

	}

	/**
	 * Les modes que propose le panneau d'une opération. Ceux des ventes disent ce que la structure propose
	 * à ses clients, et rien de la façon dont elle paie un fournisseur : un panneau qui porte un achat
	 * propose les modes avec lesquels on paie (`\payment\MethodLib::getForPurchase()`), réunis à ceux des
	 * ventes s'il en porte aussi.
	 */
	public static function getMethodsForElements(\Collection $cElement): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$hasPurchase = FALSE;
		$hasSale = FALSE;

		foreach($cElement as $eElement) {

			if(self::isPurchaseElement($eElement)) {
				$hasPurchase = TRUE;
			} else {
				$hasSale = TRUE;
			}

		}

		if($hasPurchase === FALSE) {
			return self::getMethodsForSale($eStructure);
		}

		if($hasSale === FALSE) {
			return \payment\MethodLib::getForPurchase($eStructure);
		}

		$cMethodSale = self::getMethodsForSale($eStructure);

		return \payment\MethodLib::deferred($eStructure)->find(fn(\payment\Method $eMethod) => (
			$cMethodSale->offsetExists($eMethod['id']) or
			$eMethod->acceptPurchase()
		));

	}

	/**
	 * Les lignes d'un panneau qui porte un achat que garde le mode choisi : un règlement garde le sien, et
	 * un document sans règlement sort quand le mode choisi n'est pas de ceux qu'il reçoit. Sans quoi le
	 * champ nommerait un mode que l'étape `known` ne retiendrait pas pour lui.
	 */
	public static function getElementsForMethod(\Collection $cElement, \payment\Method $eMethod): \Collection {

		$cMethodSale = self::getMethodsForSale(\structure\Structure::getConnected());

		return $cElement->find(fn(\Element $eElement) => (
			$eElement instanceof \payment\Payment or
			(self::isPurchaseElement($eElement) ? $eMethod->acceptPurchase() : $cMethodSale->offsetExists($eMethod['id']))
		));

	}

	public static function hasPurchaseElement(\Collection $cElement): bool {

		foreach($cElement as $eElement) {

			if(self::isPurchaseElement($eElement)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	private static function isPurchaseElement(\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement): bool {

		if($eElement instanceof \invoicing\Invoicing) {
			return $eElement->isBuyer();
		}

		if($eElement instanceof \payment\Payment) {
			return ($eElement['source'] === \payment\Payment::INVOICING and $eElement['invoicing']->isBuyer());
		}

		return FALSE;

	}

	/**
	 * @param $withDead Avec les factures électroniques rejetées ou refusées et leurs règlements : elles
	 *                  ne se proposent que dans une liste où rien n'arrive coché, jamais en suggestion.
	 *                  Rapprochées, elles entrent en comptabilité avec leur règlement.
	 */
	public static function getElementsForReconciliation(\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty, Reconciliation $eReconciliation, bool $withDead = FALSE, \payment\Method $eMethod = new \payment\Method()): \Collection {

		$cElement = self::getCollectionForReconciliation($eCustomer, $eThirdParty, $eReconciliation, $withDead)
			->mergeCollection(self::getPaymentCollectionForReconciliation($eCustomer, $eThirdParty, $eReconciliation, $withDead, $eMethod));

		return self::sortByProximity($cElement, $eReconciliation['cashflow']['date'], abs($eReconciliation['amount']));

	}

	public static function getCollectionForReconciliation(\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty, Reconciliation $eReconciliation, bool $withDead = FALSE): \Collection {

		return self::getDocumentsForReconciliation($eCustomer, $eThirdParty, $eReconciliation, isCompensation: FALSE, withDead: $withDead);

	}

	public static function getCreditNoteCollectionForReconciliation(\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty, Reconciliation $eReconciliation): \Collection {

		$cElementCreditNote = self::getDocumentsForReconciliation($eCustomer, $eThirdParty, $eReconciliation, isCompensation: TRUE);

		return self::sortByProximity($cElementCreditNote, $eReconciliation['cashflow']['date'], abs($eReconciliation['amount']));

	}

	private static function getDocumentsForReconciliation(\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty, Reconciliation $eReconciliation, bool $isCompensation, bool $withDead = FALSE): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$cElement = new \Collection();

		$isDebit = ($eReconciliation['cashflow']['type'] === Cashflow::DEBIT);

		$hasSelling = ($eCustomer->notEmpty() and ($isCompensation === FALSE or $isDebit === FALSE));

		$priceCondition = ($isDebit !== $isCompensation) ? 'COALESCE(m1.priceIncludingVat, 0) < 0' : 'COALESCE(m1.priceIncludingVat, 0) >= 0';

		$flowCondition = self::getFlowCondition($eReconciliation);

		if($isCompensation) {
			$flowCondition = '(NOT '.$flowCondition.' AND '.\invoicing\InvoicingLib::getReversedExpression().')';
		}

		if($hasSelling) {

			$cElement->mergeCollection(\selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->where('m1.customer = '.$eCustomer['id'])
				->where('m1.invoice IS NULL')
				->where($priceCondition)
				->or(
					fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
					fn() => $this->wherePaymentStatus(NULL)
				)
				->whereProfile(\selling\Sale::SALE)
				// Celle d'un abonnement réglé par la cagnotte ne reçoit que ses débits (étape `passWallet` de `Reconciliation`)
				->where('(m1.pass IS NULL OR NOT '.\preaccounting\SaleLib::getPassWalletSql('m1.pass').')')
				->wherePreparationStatus(\selling\Sale::DELIVERED)
				->whereDeliveredAt('>=', new \Sql('SUBDATE("'.$eReconciliation['cashflow']['date'].'", INTERVAL 6 MONTH)'))
				->join(\payment\Payment::model(), 'm1.id = m2.sale AND (m2.structure IS NULL OR m2.structure = '.$eStructure['id'].')', 'LEFT')
				->where('m2.accountingHash IS NULL')
				->where('m2.cashflow IS NULL')
				->or(
					fn() => $this->where('m2.id IS NULL'),
					fn() => $this->where('m1.paymentAmount < m1.priceIncludingVat'),
					fn() => $this->where('m1.paymentAmount IS NULL'),
					fn() => $this->where('m2.cashflow IS NULL'),
				)
				->sort(['m1_id' => SORT_ASC])
				->getCollection()
			);

		}

		if($hasSelling) {

			$cElement->mergeCollection(\selling\Invoice::model()
				->select(\selling\Invoice::getSelection())
				->whereCustomer($eCustomer)
				->or(
					fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
					fn() => $this->wherePaymentStatus(NULL),
				)
				->whereDate('>=', new \Sql('SUBDATE("'.$eReconciliation['cashflow']['date'].'", INTERVAL 6 MONTH)'))
				->whereStatus(\selling\Invoice::GENERATED)
				->whereInvoicing(NULL)
				->where($priceCondition)
				->or(
					fn() => $this->where(new \Sql('ABS(paymentAmount) < ABS(netPriceIncludingVat)')),
					fn() => $this->wherePaymentAmount(NULL),
				)
				->sort(['id' => SORT_ASC])
				->getCollection()
			);

		}

		if($hasSelling and $isDebit and $isCompensation === FALSE) {
			$cElement->mergeCollection(self::getRefundCollection($eCustomer, date('Y-m-d', strtotime($eReconciliation['cashflow']['date'].' -6 month'))));
		}

		if($eThirdParty->notEmpty() or $eCustomer->notEmpty()) {

			// Tiers rattachés à la contrepartie : celui qui a été choisi, et celui du client s'il en a un
			$thirdPartyIds = [];

			if($eThirdParty->notEmpty()) {
				$thirdPartyIds[] = $eThirdParty['id'];
			}

			if($eCustomer->notEmpty() and $eCustomer['thirdParty']->notEmpty()) {
				$thirdPartyIds[] = $eCustomer['thirdParty']['id'];
			}

			// Une branche de or() qui ne pose aucune condition génère "()" : les assembler avant
			$cCounterpart = [];

			// Facture reçue : elle n'existe que dans invoicing, la contrepartie y est forcément un tiers.
			// Nous ne sommes jamais nous-mêmes un tiers, donc le tiers est dans buyer quand nous
			// vendons et dans seller quand nous achetons. Les deux colonnes se lisent : c'est le flux
			// du document, posé plus bas, qui dit lequel correspond au mouvement, un avoir inversant
			// celui de son sens.
			if($thirdPartyIds !== []) {

				$thirdParties = implode(', ', $thirdPartyIds);

				$cCounterpart[] = fn() => $this->where('(m1.buyer IN ('.$thirdParties.') OR m1.seller IN ('.$thirdParties.'))');

			}

			// Facture émise : elle a un pendant selling\Invoice, qui porte le client même sans tiers.
			// La facture de vente vit dans la base commune et la facture électronique dans celle de la
			// structure : les factures électroniques du client se lisent d'abord, bornées par la
			// structure, et se posent ici par liste.
			if($eCustomer->notEmpty()) {

				$cInvoicing = \selling\Invoice::model()
					->whereStructure($eStructure)
					->whereCustomer($eCustomer)
					->whereInvoicing('!=', NULL)
					->getColumn('invoicing');

				if($cInvoicing->notEmpty()) {
					$cCounterpart[] = fn() => $this->whereId('IN', $cInvoicing);
				}

			}

			if(empty($cCounterpart)) {
				return $cElement;
			}

			if($withDead === FALSE) {
				\invoicing\InvoicingLib::whereAlive(\invoicing\Invoicing::model());
			}

			$cElement->mergeCollection(\invoicing\Invoicing::model()
				->select(\invoicing\Invoicing::getSelection())
				->where(new \Sql('m1.date >= SUBDATE("'.$eReconciliation['cashflow']['date'].'", INTERVAL 6 MONTH)'))
				->where('m1.status = '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::SYNCHRONIZED))
				->where('m1.visible = 1')
				->where($flowCondition)
				->or(...$cCounterpart)
				->or(
					fn() => $this->where('m1.paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::PAID)),
					fn() => $this->where('m1.paymentStatus IS NULL'),
				)
				// En valeur absolue, comme Invoicing::acceptReconciliate() : sur un avoir, le document
				// et son règlement sont négatifs tous les deux, et il reste à rapprocher tant que le
				// second n'a pas rejoint le premier.
				->or(
					fn() => $this->where(new \Sql('ABS(m1.paymentAmount) < ABS(m1.netPriceIncludingVat)')),
					fn() => $this->where('m1.paymentAmount IS NULL'),
				)
				->sort(['id' => SORT_ASC])
				->getCollection()
			);

		}

		return $cElement;

	}

	/**
	 * Les ventes et les factures de la structure, du client s'il est donné, dont la structure a choisi de rendre le
	 * trop-perçu et qui en ont encore à rendre (`Sale::acceptReconciliateRefund()`), livrées ou datées depuis `$from`.
	 * Une requête à part : celles des documents écartent une pièce trop payée, et une pièce dont un règlement est déjà
	 * rapproché ou en comptabilité, quand rendre après l'encaissement par banque et après l'import est le cas courant.
	 */
	private static function getRefundCollection(\selling\Customer $eCustomer, string $from, ?string $to = NULL): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$cElement = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($eStructure)
			->whereCustomer($eCustomer, if: $eCustomer->notEmpty())
			->whereOverpaidAllocation(\selling\Sale::REFUND)
			->where('m1.invoice IS NULL')
			->where('m1.priceIncludingVat >= 0')
			->where('m1.paymentAmount > m1.priceIncludingVat')
			->whereDeliveredAt('>=', $from)
			->whereDeliveredAt('<=', $to, if: $to !== NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cElement->mergeCollection(\selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereStructure($eStructure)
			->whereCustomer($eCustomer, if: $eCustomer->notEmpty())
			->whereOverpaidAllocation(\selling\Invoice::REFUND)
			->whereInvoicing(NULL)
			->where('m1.netPriceIncludingVat >= 0')
			->where('m1.paymentAmount > m1.netPriceIncludingVat')
			->whereDate('>=', $from)
			->whereDate('<=', $to, if: $to !== NULL)
			->sort(['id' => SORT_ASC])
			->getCollection()
		);

		return $cElement->find(fn(\selling\Sale|\selling\Invoice $eElement) => $eElement->acceptReconciliateRefund());

	}

	/**
	 * @param $eMethod Le moyen choisi dans le panneau : seuls ses règlements sont proposés, vide pour
	 *                 tous. Les documents sans règlement n'en dépendent pas, ils prendront ce moyen.
	 */
	public static function getPaymentCollectionForReconciliation(\selling\Customer $eCustomer, \thirdParty\ThirdParty $eThirdParty, Reconciliation $eReconciliation, bool $withDead = FALSE, \payment\Method $eMethod = new \payment\Method()): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$mPayment = \payment\Payment::model();

		$cElement = new \Collection();
		if($eThirdParty->empty() and $eCustomer->notEmpty() and $eCustomer['thirdParty']->notEmpty()) {
			$eThirdParty = $eCustomer['thirdParty'];
		}

		$date = $eReconciliation['cashflow']['date'];
		$sort = self::getProximitySort($date, abs($eReconciliation['amount']));

		$paymentMax = $eReconciliation['cashflow']->getReconciliationPaymentMax();

		if($eCustomer->notEmpty()) {

			// Fenêtre de `CashSetting::PARTNER_DELAY_RECONCILIATION`, celle du cahier de caisse
			// (`cash\TransactionLib::getReconciliableElements()`) : le montant seul ne borne rien,
			// un marché porte des dizaines de règlements du même petit montant. La même sert à la
			// liste et au partage des marchés qu'elle lit.
			[$from, $to] = self::getWindow($date);

			// Les groupés que l'éclatement a mis hors jeu : leur marché est déjà pris par ses ventes de
			// caisse, l'étape `reconcilable` les refuserait, et un échec qu'un écran a proposé se lit
			// comme une panne.
			$split = \payment\PaymentMarketLib::getSplit($eStructure, $from, $to);
			$saleMarketCondition = self::getSaleMarketCondition('m3', $split['remaining']);

			$cElement->mergeCollection(\payment\Payment::model()
				->select(self::getPaymentSelection())
				->join(\selling\Sale::model(), 'm1.sale = m2.id')
				->join(\payment\Method::model(), self::getMethodCondition('m3'))
				// Le marché d'une vente de caisse, dont la colonne `customer` porte le point de vente.
				// Modèle neuf, le singleton se joignant ici à lui-même.
				->join(new \selling\SaleModel(), 'm2.marketParent = m4.id', 'LEFT')
				// Le groupé du marché sur le même mode, lorsqu'il est déjà traité : ses ventes de caisse
				// ne se rapprochent alors plus une à une. Inerte hors marché, `m2.marketParent` y étant nul.
				->join(new \payment\PaymentModel(), 'm5.sale = m2.marketParent AND m5.method = m1.method AND '.\payment\PaymentMarketLib::getHandledCondition('m5'), 'LEFT')
				->where('m5.id IS NULL')
				->or(
					fn() => $this
						->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::MARKET))
						->where('m2.closed = 1'),
					// Une vente passée en caisse enregistreuse porte SALE_MARKET, sa caisse porte MARKET :
					// son règlement est déjà encaissé, il se rapproche donc comme celui de la caisse.
					// Le statut de livraison est exigé ici, sans quoi une vente annulée serait proposée
					// puis refusée par Reconciliation::build(), dont l'échec ne porte aucun message.
					fn() => $this
						->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE_MARKET))
						->where('m2.closed = 1')
						->where('m2.preparationStatus = '.\selling\Sale::model()->format(\selling\Sale::DELIVERED))
						->where($saleMarketCondition),
					fn() => $this
						->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
						->where('m2.preparationStatus IN ("'.join('", "', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED]).'")')

				)
				->where('m1.source = '.\payment\Payment::model()->format(\payment\Payment::SALE))
				->where('m1.status = '.\payment\Payment::model()->format(\payment\Payment::PAID))
				// selling\Sale porte aussi accountingHash : sans le préfixe, MySQL refuse la colonne
				->where('m1.accountingHash IS NULL')
				// Colonnes qualifiées : `m5` est un second `payment`, et un nom nu y devient ambigu
				->where('m1.cashflow IS NULL')
				->where('m1.cash IS NULL')
				->where('m1.wallet IS NULL')
				// Une vente de caisse ne porte pas de client, son marché porte le point de vente : sans
				// cette seconde branche, seuls 5,5 % des règlements de caisse du parc seraient trouvables.
				->or(
					fn() => $this->where('m1.customer = '.$eCustomer['id']),
					fn() => $this->where('m4.customer = '.$eCustomer['id']),
				)
				->where('m1.structure', $eStructure)
				->where('m1.method', $eMethod, if: $eMethod->notEmpty())
				->where('m1.id', 'NOT IN', $split['groups'], if: $split['groups'] !== [])
				->where('m1.paidAt BETWEEN '.$mPayment->format($from).' AND '.$mPayment->format($to))
				->where('m1.amountIncludingVat > 0 AND m1.amountIncludingVat <= '.$mPayment->format($paymentMax), if: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT)
				->where('m1.amountIncludingVat < 0 AND m1.amountIncludingVat >= '.$mPayment->format(-1 * $paymentMax), if: $eReconciliation['cashflow']['type'] === Cashflow::DEBIT)
				->sort($sort)
				->getCollection()
			);

		}

		if($eCustomer->notEmpty()) {

			$cElement->mergeCollection(\payment\Payment::model()
				->select(self::getPaymentSelection())
				->join(\payment\Method::model(), self::getMethodCondition('m2'))
				->whereSource(\payment\Payment::INVOICE)
				->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
				->whereAccountingHash(NULL)
				->whereCashflow(NULL)
				->whereCash(NULL)
				->whereWallet(NULL)
				->whereCustomer($eCustomer)
				->where('m1.structure', $eStructure)
				->where('m1.method', $eMethod, if: $eMethod->notEmpty())
				->whereAmountIncludingVat('>', 0, if: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT)
				->whereAmountIncludingVat('<=', $paymentMax, if: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT)
				->whereAmountIncludingVat('<', 0, if: $eReconciliation['cashflow']['type'] === Cashflow::DEBIT)
				->whereAmountIncludingVat('>=', -1 * $paymentMax, if: $eReconciliation['cashflow']['type'] === Cashflow::DEBIT)
				->sort($sort)
				->getCollection()
			);

			// Le crédit ou le débit de cagnotte saisi depuis la fiche du client, dont l'argent est passé par la banque
			// (`\payment\Payment::acceptReconciliateWallet()`), dans la fenêtre d'un règlement de vente
			[$from, $to] = self::getWindow($date);

			$cElement->mergeCollection(\payment\Payment::model()
				->select(self::getPaymentSelection())
				->join(\payment\Method::model(), self::getMethodCondition('m2'))
				->whereSource(\payment\Payment::WALLET)
				->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
				->where('m1.wallet IS NOT NULL')
				->whereCashflow(NULL)
				->whereCash(NULL)
				->whereCustomer($eCustomer)
				->where('m1.structure', $eStructure)
				->where('m1.method', $eMethod, if: $eMethod->notEmpty())
				->where('m1.paidAt BETWEEN '.$mPayment->format($from).' AND '.$mPayment->format($to))
				->whereAmountIncludingVat('>', 0, if: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT)
				->whereAmountIncludingVat('<=', $paymentMax, if: $eReconciliation['cashflow']['type'] === Cashflow::CREDIT)
				->whereAmountIncludingVat('<', 0, if: $eReconciliation['cashflow']['type'] === Cashflow::DEBIT)
				->whereAmountIncludingVat('>=', -1 * $paymentMax, if: $eReconciliation['cashflow']['type'] === Cashflow::DEBIT)
				->sort($sort)
				->getCollection()
			);

		}

		if($eThirdParty->notEmpty()) {

			// La facture électronique vit dans la base de la structure et le règlement dans la base
			// commune : les factures du tiers se lisent d'abord, le règlement se borne ensuite à leur liste.
			// Nous ne sommes jamais nous-mêmes un tiers, donc le tiers loge dans buyer quand nous
			// vendons et dans seller quand nous achetons ; le sens du mouvement se compare au flux du
			// document, qu'un avoir inverse.
			if($withDead === FALSE) {
				\invoicing\InvoicingLib::whereAlive(\invoicing\Invoicing::model());
			}

			$invoicingIds = \invoicing\Invoicing::model()
				->whereVisible(TRUE)
				->or(
					fn() => $this->whereBuyer($eThirdParty),
					fn() => $this->whereSeller($eThirdParty),
				)
				->where(self::getFlowCondition($eReconciliation))
				->getColumn('id');

			$cElement->mergeCollection(\payment\Payment::model()
				->select(self::getPaymentSelection())
				->join(\payment\Method::model(), self::getMethodCondition('m2'))
				->where('m1.invoicing', 'IN', $invoicingIds)
				->whereSource(\payment\Payment::INVOICING)
				->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
				->where('m1.accountingHash IS NULL')
				->whereCashflow(NULL)
				->whereCash(NULL)
				->whereWallet(NULL)
				->where('m1.structure', $eStructure)
				->where('m1.method', $eMethod, if: $eMethod->notEmpty())
				// En valeur absolue : le règlement porte le signe de la facture électronique qu'il
				// règle, donc négatif sur un avoir. Le sens de l'argent est déjà décidé plus haut, par
				// le flux des factures retenues.
				->whereAmountIncludingVat('!=', 0)
				->where(new \Sql('ABS(m1.amountIncludingVat) <= '.$mPayment->format($paymentMax)))
				->sort($sort)
				->getCollection()
			);

		}

		return $cElement;

	}

	// Les moyens SumUp, en ligne (Stripe) et cagnotte s'écartent ici en SQL pour la raison de Payment::acceptReconciliateCashflow()
	private static function getMethodCondition(string $alias): string {

		return 'm1.method = '.$alias.'.id AND '.$alias.'.online = 0 AND ('.$alias.'.fqn IS NULL OR '.$alias.'.fqn NOT IN ('.\payment\Method::model()->format(\payment\MethodLib::SUMUP_CARD).', '.\payment\Method::model()->format(\payment\MethodLib::WALLET).'))';

	}

	/**
	 * Sur le règlement d'une vente de caisse (`m1`, son mode en `$methodAlias`) : proposé à côté du groupé de
	 * son marché, sauf pour un moyen de `BankSetting::RECONCILIATION_MARKET_GROUPED_METHODS`, où les deux lignes
	 * portent le même argent et se liraient comme un doublon. Le groupé d'un mode éclaté n'est plus proposé
	 * (`PaymentMarketLib::getSplit()`), ses ventes de caisse restantes reviennent donc, sans quoi elles
	 * deviendraient introuvables.
	 *
	 * @param int[] $remaining Les règlements de ventes de caisse des modes éclatés, `getSplit()['remaining']`
	 */
	private static function getSaleMarketCondition(string $methodAlias, array $remaining): string {

		$fqns = implode(', ', array_map(fn($fqn) => \payment\Method::model()->format($fqn), BankSetting::RECONCILIATION_MARKET_GROUPED_METHODS));

		$condition = $methodAlias.'.fqn IS NULL OR '.$methodAlias.'.fqn NOT IN ('.$fqns.')';

		if($remaining !== []) {
			$condition .= ' OR m1.id IN ('.implode(', ', $remaining).')';
		}

		return '('.$condition.')';

	}

	/**
	 * La commission qu'un virement encore libre dit retenue par le partenaire, que le document cherché
	 * compte en plus du virement. Nulle dès que l'opération est rapprochée, la commission ne se lisant
	 * que sur un seul rapprochement.
	 */
	private static function getCommissionByAmount(Reconciliation $eReconciliation): float {
		return $eReconciliation['cashflow']['cReconciliation']->empty() ? $eReconciliation['cashflow']->getCommission() : 0.0;
	}

	/**
	 * La commission que l'état de dépôt-vente d'une vente importée dit retenue par le client, par vente :
	 * un virement net de cette commission règle la vente sans la solder, et c'est le rattachement du
	 * justificatif de la commission qui la solde (`proof\CashflowLib::synchronizeCommission()`). Rien
	 * sur une opération débitrice, ni quand l'opération porte déjà une commission rattachée, qui prime :
	 * les deux se compteraient deux fois.
	 *
	 * @return float[] [id de vente => commission]
	 */
	public static function getCommissionsRead(Reconciliation $eReconciliation): array {

		if(
			$eReconciliation['cashflow']['type'] !== Cashflow::CREDIT or
			self::getCommissionByAmount($eReconciliation) !== 0.0 or
			\structure\StructureSetting::hasCommercialisationApp() === FALSE
		) {
			return [];
		}

		return \external\DocumentLib::getCommissionBySale();

	}

	/**
	 * Après le rapprochement d'une vente par un virement net de la commission lue sur elle
	 * (`$commissionsRead`), un justificatif d'achat du client que le panneau des justificatifs propose
	 * (`proof\CashflowLib::getCommissionCandidates()`) vaut-il ce qui reste sur la vente, au seuil près ?
	 * C'est son rattachement qui soldera la vente.
	 */
	public static function hasCommissionCandidate(Reconciliation $eReconciliation, Cashflow $eCashflow, array $commissionsRead, float $gapMax): bool {

		if(
			$eReconciliation['source'] !== Reconciliation::SALE or
			array_key_exists($eReconciliation['sale']['id'], $commissionsRead) === FALSE
		) {
			return FALSE;
		}

		$amountLeft = Reconciliation::getAmountLeft(\selling\SaleLib::getById($eReconciliation['sale']['id']));

		return \proof\CashflowLib::getCommissionCandidates($eCashflow)
			->find(fn(\proof\Proof $eProof) => round(abs($eProof['amount'] - $amountLeft), 2) <= $gapMax)
			->notEmpty();

	}

	public static function getWindow(string $date): array {

		return [
			date('Y-m-d', strtotime($date.' -'.\cash\CashSetting::PARTNER_DELAY_RECONCILIATION.' month')),
			date('Y-m-d', strtotime($date.' +'.\cash\CashSetting::PARTNER_DELAY_RECONCILIATION.' month')),
		];

	}

	private static function getProximitySort(string $date, float $amountMissing): \Sql {

		$mPayment = \payment\Payment::model();

		$gap = 'ABS(ABS(m1.amountIncludingVat) - '.$mPayment->format($amountMissing).')';

		return new \Sql($gap.' >= 0.01, ABS(DATEDIFF(m1.paidAt, '.$mPayment->format($date).')), '.$gap.', m1.id DESC');

	}

	/**
	 * @param $commission La commission retenue par le partenaire, que seules une vente ou une facture
	 *                    comptent en plus du virement, comme la borne de `getCollectionByAmount()`.
	 * @param $commissionsRead La commission lue sur chaque vente importée (`getCommissionsRead()`),
	 *                         que cette vente compte en plus du virement.
	 */
	public static function sortByProximity(\Collection $cElement, string $date, float $amountMissing, float $commission = 0.0, array $commissionsRead = []): \Collection {

		$day = new \DateTime($date);

		$keys = function(\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement) use($day, $amountMissing, $commission, $commissionsRead): array {

			$documentDate = Reconciliation::getDocumentDate($eElement);

			if($eElement instanceof \selling\Sale) {
				$amountExpected = round($amountMissing + $commission + ($commissionsRead[$eElement['id']] ?? 0.0), 2);
			} else if($eElement instanceof \selling\Invoice) {
				$amountExpected = round($amountMissing + $commission, 2);
			} else {
				$amountExpected = $amountMissing;
			}
			$gap = round(abs(Reconciliation::getDocumentAmountLeft($eElement) - $amountExpected), 2);

			return [
				($gap > 0.0) ? 1 : 0,
				($documentDate === NULL) ? 0 : new \DateTime(substr($documentDate, 0, 10))->diff($day)->days,
				$gap,
				-1 * $eElement['id'],
			];

		};

		return $cElement->sort(fn($eElement1, $eElement2) => $keys($eElement1) <=> $keys($eElement2));

	}

	/**
	 * Pose sur chaque ligne proposée par montant l'écart avec ce qui manque à l'opération (`gap`), et la
	 * commission que le virement a retenue sur elle (`commission`), 0 sinon. Comme la liste
	 * (`sortByProximity()`), la commission ne vient qu'en plus d'une vente ou d'une facture, et elle ne
	 * compte que si l'écart qui reste tient sous le seuil, faute de quoi le rapprochement la refuserait
	 * (`Reconciliation::amount`, étape `commission`).
	 *
	 * La commission lue sur une vente importée (`$commissionsRead`) se dit de même, et la ligne porte aussi
	 * `commissionLeft`, ce qui restera sur la vente après le rapprochement : contrairement à la commission
	 * rattachée, elle ne se solde qu'au rattachement de son justificatif.
	 */
	public static function fillGap(\Collection $cElement, Reconciliation $eReconciliation, float $gapMax, array $commissionsRead = []): void {

		$amountMissing = abs($eReconciliation['amount']);
		$commissionAttached = self::getCommissionByAmount($eReconciliation);

		foreach($cElement as $eElement) {

			$commissionRead = ($commissionsRead !== [] and $eElement instanceof \selling\Sale) ? ($commissionsRead[$eElement['id']] ?? 0.0) : 0.0;
			$commission = round($commissionAttached + $commissionRead, 2);

			$amountLeft = Reconciliation::getDocumentAmountLeft($eElement);
			$gapCommission = round(abs($amountLeft - $amountMissing - $commission), 2);

			if(
				$commission > 0.0 and
				($eElement instanceof \selling\Sale or $eElement instanceof \selling\Invoice) and
				$gapCommission <= $gapMax
			) {
				$eElement['commission'] = $commission;
				$eElement['commissionLeft'] = $commissionRead;
				$eElement['gap'] = $gapCommission;
			} else {
				$eElement['commission'] = 0.0;
				$eElement['commissionLeft'] = 0.0;
				$eElement['gap'] = round(abs($amountMissing - $amountLeft), 2);
			}

		}

	}

	/**
	 * @param $eMethod Le moyen choisi dans le panneau, vide pour tous. Un document s'écarte d'après tous
	 *                 ses règlements en attente, et non d'après ceux du moyen choisi : la vente dont le
	 *                 règlement en espèces attend reviendrait sinon sous « Virement » comme une vente
	 *                 sans règlement, et la rapprocher lui en créerait un second.
	 * @param $commissionsRead La commission lue sur chaque vente importée (`getCommissionsRead()`).
	 */
	public static function getElementsByAmount(Reconciliation $eReconciliation, float $gapMax, \Element $eElementPending = new \payment\Payment(), \payment\Method $eMethod = new \payment\Method(), array $commissionsRead = []): \Collection {

		$cPaymentAll = self::getPaymentCollectionByAmount($eReconciliation, $gapMax);
		$cPayment = $eMethod->empty() ? $cPaymentAll : self::getPaymentCollectionByAmount($eReconciliation, $gapMax, $eMethod);

		$cElementByAmount = self::getCollectionByAmount($eReconciliation, $gapMax, $cPaymentAll, $commissionsRead)
			->mergeCollection($cPayment);

		$cElementByAmount = self::sortByProximity($cElementByAmount, $eReconciliation['cashflow']['date'], abs($eReconciliation['amount']), self::getCommissionByAmount($eReconciliation), $commissionsRead);
		$cElementByAmount = $cElementByAmount->slice(0, min($cElementByAmount->count(), BankSetting::RECONCILIATION_BY_AMOUNT_MAX));

		if(
			$eElementPending->empty() or
			($eElementPending instanceof \payment\Payment and $eMethod->notEmpty() and $eElementPending['method']->is($eMethod) === FALSE)
		) {
			return $cElementByAmount;
		}

		// La liste réindexe ses quatre tables par rang : un élément s'y cherche par son type et son id
		$isListed = $cElementByAmount
			->find(fn($eElement) => ($eElement::class === $eElementPending::class and $eElement->is($eElementPending)))
			->notEmpty();

		if($isListed) {
			return $cElementByAmount;
		}

		return new \Collection([$eElementPending])->mergeCollection($cElementByAmount);

	}

	public static function getPaymentCollectionByAmount(Reconciliation $eReconciliation, float $gapMax, \payment\Method $eMethod = new \payment\Method()): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$mPayment = \payment\Payment::model();

		$date = $eReconciliation['cashflow']['date'];
		$amountMissing = abs($eReconciliation['amount']);

		[$from, $to] = self::getWindow($date);

		$split = \payment\PaymentMarketLib::getSplit($eStructure, $from, $to);
		$saleMarketCondition = self::getSaleMarketCondition('m5', $split['remaining']);

		$signCondition = 'm1.amountIncludingVat '.match($eReconciliation['cashflow']['type']) {
			Cashflow::CREDIT => '> 0',
			Cashflow::DEBIT => '< 0',
		};
		$amountCondition = 'ABS(m1.amountIncludingVat) BETWEEN '.$mPayment->format(round($amountMissing - $gapMax, 2)).' AND '.$mPayment->format($eReconciliation['cashflow']->getReconciliationPaymentMax());
		$windowCondition = 'm1.paidAt BETWEEN '.$mPayment->format($from).' AND '.$mPayment->format($to);
		$sort = self::getProximitySort($date, $amountMissing);

		$cPayment = \payment\PaymentMarketLib::joinMarketHandled(
				\payment\Payment::model()
					->select(self::getPaymentSelection())
					->join(\selling\Sale::model(), 'm1.sale = m2.id')
			)
			->join(\payment\Method::model(), self::getMethodCondition('m5'))
			->or(
				fn() => $this
					->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::MARKET))
					->where('m2.closed = 1'),
				fn() => $this
					->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE_MARKET))
					->where('m2.closed = 1')
					->where('m2.preparationStatus = '.\selling\Sale::model()->format(\selling\Sale::DELIVERED))
					->where($saleMarketCondition),
				fn() => $this
					->where('m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
					->where('m2.preparationStatus IN ('.implode(', ', array_map(fn($status) => \selling\Sale::model()->format($status), [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])).')'),
			)
			->where('m1.source = '.$mPayment->format(\payment\Payment::SALE))
			->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
			->where('m1.accountingHash IS NULL')
			->where('m1.cashflow IS NULL')
			->where('m1.cash IS NULL')
			->where('m1.wallet IS NULL')
			->where('m1.structure', $eStructure)
			->where('m1.method', $eMethod, if: $eMethod->notEmpty())
			->where('m1.id', 'NOT IN', $split['groups'], if: $split['groups'] !== [])
			->where($windowCondition)
			->where($signCondition)
			->where($amountCondition)
			->sort($sort)
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX);

		$cPayment->mergeCollection(\payment\Payment::model()
			->select(self::getPaymentSelection())
			->join(\payment\Method::model(), self::getMethodCondition('m2'))
			->whereSource(\payment\Payment::INVOICE)
			->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
			->whereAccountingHash(NULL)
			->whereCashflow(NULL)
			->whereCash(NULL)
			->whereWallet(NULL)
			->where('m1.structure', $eStructure)
			->where('m1.method', $eMethod, if: $eMethod->notEmpty())
			->where($windowCondition)
			->where($signCondition)
			->where($amountCondition)
			->sort($sort)
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX)
		);

		$cPaymentInvoicing = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->join(\payment\Method::model(), self::getMethodCondition('m2'))
			->whereSource(\payment\Payment::INVOICING)
			->where('m1.status = '.$mPayment->format(\payment\Payment::PAID))
			->whereAccountingHash(NULL)
			->whereCashflow(NULL)
			->whereCash(NULL)
			->whereWallet(NULL)
			->where('m1.structure', $eStructure)
			->where('m1.method', $eMethod, if: $eMethod->notEmpty())
			->where($windowCondition)
			->whereAmountIncludingVat('!=', 0)
			->where($amountCondition)
			->sort($sort)
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX);

		if($cPaymentInvoicing->notEmpty()) {

			$invoicingIds = \invoicing\InvoicingLib::whereAlive(\invoicing\Invoicing::model())
				->whereVisible(TRUE)
				->whereId('IN', $cPaymentInvoicing->getColumnCollection('invoicing')->getIds())
				->where(self::getFlowCondition($eReconciliation))
				->getColumn('id');

			$cPayment->mergeCollection($cPaymentInvoicing->find(fn(\payment\Payment $ePayment) => in_array($ePayment['invoicing']['id'], $invoicingIds, TRUE)));

		}

		return $cPayment;

	}

	/**
	 * @param $commissionsRead La commission lue sur chaque vente importée (`getCommissionsRead()`) : une
	 *                         vente dont le reste vaut le virement plus cette commission, au seuil près,
	 *                         est proposée aussi.
	 */
	public static function getCollectionByAmount(Reconciliation $eReconciliation, float $gapMax, \Collection $cPayment, array $commissionsRead = []): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$mSale = \selling\Sale::model();

		$date = $eReconciliation['cashflow']['date'];
		// Un virement net de la commission du partenaire règle une vente ou une facture qui la compte en
		// plus, comme son règlement (`Cashflow::getReconciliationPaymentMax()`), sans écarter celles qui
		// font le virement seul ; une facture électronique ne retient jamais de commission
		$amountNet = abs($eReconciliation['amount']);
		$commission = self::getCommissionByAmount($eReconciliation);
		$amountMissing = round($amountNet + $commission, 2);
		$amountMax = ($commission === 0.0) ? $amountMissing : $eReconciliation['cashflow']->getReconciliationPaymentMax();

		[$from, $to] = self::getWindow($date);

		$excluded = ['sale' => [], 'invoice' => [], 'invoicing' => []];

		foreach($cPayment as $ePayment) {
			foreach(array_keys($excluded) as $property) {
				if($ePayment[$property]->notEmpty()) {
					$excluded[$property][] = $ePayment[$property]['id'];
				}
			}
		}

		$priceCondition = 'COALESCE(m1.priceIncludingVat, 0) '.match($eReconciliation['cashflow']['type']) {
			Cashflow::CREDIT => '>= 0',
			Cashflow::DEBIT => '< 0',
		};
		$between = ' BETWEEN '.$mSale->format(round($amountNet - $gapMax, 2)).' AND '.$mSale->format($amountMax);
		$betweenInvoicing = ' BETWEEN '.$mSale->format(round($amountNet - $gapMax, 2)).' AND '.$mSale->format($amountNet);
		$windowCondition = fn(string $column) => 'm1.'.$column.' BETWEEN '.$mSale->format($from).' AND '.$mSale->format($to);
		$sort = fn(string $column, string $left) => new \Sql('ABS('.$left.' - '.$mSale->format($amountMissing).') >= 0.01, ABS(DATEDIFF(m1.'.$column.', '.$mSale->format($date).')), ABS('.$left.' - '.$mSale->format($amountMissing).'), m1.id DESC');

		$leftSale = 'ABS(m1.priceIncludingVat - COALESCE(m1.paymentAmount, 0))';

		$selectSale = fn() => \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($eStructure)
			->where('m1.invoice IS NULL')
			->where($priceCondition)
			->or(
				fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
				fn() => $this->wherePaymentStatus(NULL)
			)
			->whereProfile(\selling\Sale::SALE)
			// Celle d'un abonnement réglé par la cagnotte ne reçoit que ses débits (étape `passWallet` de `Reconciliation`)
			->where('(m1.pass IS NULL OR NOT '.\preaccounting\SaleLib::getPassWalletSql('m1.pass').')')
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->where($windowCondition('deliveredAt'))
			->where('m1.id', 'NOT IN', $excluded['sale'], if: $excluded['sale'] !== [])
			->where($leftSale.' > 0');

		$cElement = $selectSale()
			->where($leftSale.$between)
			->sort($sort('deliveredAt', $leftSale))
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX);

		// La commission varie d'une vente à l'autre : la borne se compare vente par vente, sur les seules
		// ventes dont l'état de dépôt-vente en imprime une
		if($commissionsRead !== []) {

			$salesListed = $cElement->getIds();

			$cElement->mergeCollection($selectSale()
				->whereId('IN', array_keys($commissionsRead))
				->getCollection()
				->find(fn(\selling\Sale $eSale) => (
					in_array($eSale['id'], $salesListed) === FALSE and
					round(abs(Reconciliation::getDocumentAmountLeft($eSale) - $amountNet - $commissionsRead[$eSale['id']]), 2) <= $gapMax
				))
			);

		}

		$leftInvoice = 'ABS(m1.netPriceIncludingVat - COALESCE(m1.paymentAmount, 0))';

		$cElement->mergeCollection(\selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereStructure($eStructure)
			->or(
				fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
				fn() => $this->wherePaymentStatus(NULL),
			)
			->where($windowCondition('date'))
			->whereStatus(\selling\Invoice::GENERATED)
			->whereInvoicing(NULL)
			->where($priceCondition)
			->where('m1.id', 'NOT IN', $excluded['invoice'], if: $excluded['invoice'] !== [])
			->where($leftInvoice.' > 0')
			->where($leftInvoice.$between)
			->sort($sort('date', $leftInvoice))
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX)
		);

		// Le virement sortant qui rend ce que la structure a choisi de rendre au client : la pièce n'est proposée que si
		// le virement la solde ou en laisse à rendre sous le seuil, l'opération toujours soldée
		if($eReconciliation['cashflow']['type'] === Cashflow::DEBIT) {

			$cElement->mergeCollection(self::getRefundCollection(new \selling\Customer(), $from, $to)
				->find(fn(\selling\Sale|\selling\Invoice $eElement) => (
					in_array($eElement['id'], $excluded[($eElement instanceof \selling\Sale) ? 'sale' : 'invoice']) === FALSE and
					round(\payment\OverpaidLib::getRefundLeft($eElement) - $amountNet, 2) >= 0.0 and
					round(\payment\OverpaidLib::getRefundLeft($eElement) - $amountNet, 2) <= $gapMax
				))
			);

		}

		$leftInvoicing = 'ABS(ABS(m1.netPriceIncludingVat) - ABS(COALESCE(m1.paymentAmount, 0)))';

		$cElement->mergeCollection(\invoicing\InvoicingLib::whereAlive(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->where($windowCondition('date'))
			->where('m1.status = '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::SYNCHRONIZED))
			->where('m1.visible = 1')
			->where(self::getFlowCondition($eReconciliation))
			->or(
				fn() => $this->where('m1.paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::PAID)),
				fn() => $this->where('m1.paymentStatus IS NULL'),
			)
			->where('m1.id', 'NOT IN', $excluded['invoicing'], if: $excluded['invoicing'] !== [])
			->where($leftInvoicing.' > 0')
			->where($leftInvoicing.$betweenInvoicing)
			->sort($sort('date', $leftInvoicing))
			->getCollection(0, BankSetting::RECONCILIATION_BY_AMOUNT_MAX)
		);

		return $cElement;

	}

	protected static function getMatch(string $memo): ?string {

		$keywords = [];

		$query = trim(preg_replace('/[+\-><\(\)~*\"@%]+/', ' ', $memo));

		$words = array_filter(preg_split('/\s+/', $query));

		if(count($words) === 0) {
			return NULL;
		}

		if(count($words) > 0) {

			foreach($words as $word) {
				$keywords[] = '*'.$word.'*';
			}

			return 'MATCH(name) AGAINST ('.\selling\Customer::model()->format(implode(' ', $keywords)).' IN BOOLEAN MODE)';

		}

		return NULL;

	}

	public static function findProbableCustomerByMemo(\structure\Structure $eStructure, string $memo, ?string $type): \selling\Customer {

		$match = self::getMatch($memo);
		if($match === NULL) {
			return new \selling\Customer();
		}

		$cCustomer = \selling\Customer::model()
			->select(['id', 'name', 'thirdParty', 'match' => new \Sql($match)])
			->whereStructure($eStructure)
			->where($match.' > 15')
			->whereType($type, if: $type !== NULL)
			->sort([
				new \Sql($match.' DESC'),
				'name' => SORT_ASC
			])
			->getCollection();

		if($cCustomer->empty()) {
			return new \selling\Customer();
		}

		// On va filtrer aussi avec le scoring des thirdParty pour éviter les faux positifs
		$scores = [];
		foreach($cCustomer as $eCustomer) {
			$score = \thirdParty\ThirdPartyLib::extractWeightByCashflow(
				new \thirdParty\ThirdParty(['name' => $eCustomer['name']]),
				new Cashflow(['memo' => $memo, 'name' => $memo])
			);

			if($score > 0) {
				$scores[$score] = $eCustomer;
			}
		}

		if(empty($scores)) {
			return new \selling\Customer();
		}

		krsort($scores);

		return first($scores);

	}

	// Un rapprochement vit dans la base de sa structure, le client, les ventes, factures et règlements
	// qu'il cite vivent dans la base commune : un identifiant posté y désigne une ligne de n'importe
	// quel parc, et exists() l'accepte. Les relectures ci-dessous bornent donc à la structure connectée.
	public static function getSaleForStructure(mixed $id): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($id)
			->whereStructure(\structure\Structure::getConnected())
			->get();

	}

	public static function getInvoiceForStructure(mixed $id): \selling\Invoice {

		return \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereId($id)
			->whereStructure(\structure\Structure::getConnected())
			->get();

	}

	public static function getPaymentForStructure(mixed $id): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereId($id)
			->whereStructure(\structure\Structure::getConnected())
			->get();

	}

	// Le client porte à lui seul la borne des documents proposés : getDocumentsForReconciliation() suit
	// sa colonne `customer` sans repasser par la structure.
	public static function getCustomerForStructure(mixed $id): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($id)
			->whereStructure(\structure\Structure::getConnected())
			->get();

	}

	/**
	 * Le règlement qu'un écran de précomptabilité désigne pour être rapproché, ou un règlement vide.
	 *
	 * Vide aussi quand il vient d'être rapproché : c'est le cas de l'utilisateur qui revient en arrière
	 * après avoir validé, et l'écran qui l'accueille doit être le sien ordinaire, pas une erreur.
	 *
	 * Lu dans la structure ouverte : le droit de lire le règlement tient au compte, et un compte qui vend
	 * dans deux structures verrait sinon le règlement de l'une, son client et ses documents dans les
	 * écrans de l'autre.
	 */
	public static function getPendingPayment(mixed $id): \payment\Payment {

		if(empty($id)) {
			return new \payment\Payment();
		}

		$ePayment = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereId($id)
			->whereStructure(\structure\Structure::getConnected())
			->get();

		if(
			$ePayment->exists() === FALSE or
			$ePayment->canRead() === FALSE or
			$ePayment->acceptReconciliateCashflow() === FALSE
		) {
			return new \payment\Payment();
		}

		return $ePayment;

	}

	/**
	 * La facture, reçue ou émise, d'où l'on vient rapprocher une opération (`invoicing/invoicing`), que le panneau
	 * présente cochée. Vide quand elle n'existe pas ou ne se rapproche plus d'une opération : le panneau
	 * s'ouvre alors comme depuis l'opération.
	 */
	public static function getPendingInvoicing(mixed $id): \invoicing\Invoicing {

		if(empty($id)) {
			return new \invoicing\Invoicing();
		}

		$selection = self::getInvoicingSelection();
		$selection['cPayment'] = \payment\PaymentTransactionLib::delegateByInvoicing();

		$eInvoicing = \invoicing\Invoicing::model()
			->select($selection)
			->whereId($id)
			->get();

		if(
			$eInvoicing->exists() === FALSE or
			$eInvoicing->acceptReconciliateCashflow() === FALSE
		) {
			return new \invoicing\Invoicing();
		}

		return $eInvoicing;

	}

	/**
	 * Ce que le panneau propose de rapprocher pour le règlement que la précomptabilité a désigné.
	 *
	 * Un règlement annoncé et jamais encaissé ne se rapproche pas lui-même : l'étape `reconcilable` de
	 * `Reconciliation::properties()` n'accepte qu'un règlement payé, et l'annonce n'a pas de montant
	 * (`PaymentTransactionLib::updateNotPaidMethod()`). C'est son document qui se rapproche, et
	 * `PaymentTransactionLib::addCollection()` remplace alors l'annonce par le règlement encaissé.
	 */
	public static function getPendingElement(\payment\Payment $ePaymentPending): \Element {

		if($ePaymentPending->empty() or $ePaymentPending['status'] === \payment\Payment::PAID) {
			return $ePaymentPending;
		}

		return match($ePaymentPending['source']) {
			\payment\Payment::SALE => self::getSaleForStructure($ePaymentPending['sale']['id']),
			\payment\Payment::INVOICE => self::getInvoiceForStructure($ePaymentPending['invoice']['id']),
			\payment\Payment::INVOICING => \invoicing\InvoicingLib::getById($ePaymentPending['invoicing']['id']),
		};

	}

	/**
	 * L'état d'une vente qui laisse rapprocher l'un de ses règlements dans ce mode : un marché ou une vente
	 * de caisse livrés et clos, une autre vente confirmée, préparée ou livrée.
	 */
	public static function isSaleReconcilable(\selling\Sale $eSale, \payment\Method $eMethod): bool {

		if(
			in_array($eSale['profile'], [\selling\Sale::MARKET, \selling\Sale::SALE_MARKET]) and
			($eSale['preparationStatus'] !== \selling\Sale::DELIVERED or $eSale['closed'] === FALSE)
		) {
			return FALSE;
		}

		if(
			$eSale['profile'] === \selling\Sale::SALE and
			in_array($eSale['preparationStatus'],  [\selling\Sale::DELIVERED, \selling\Sale::CONFIRMED, \selling\Sale::PREPARED]) === FALSE
		) {
			return FALSE;
		}

		// Un marché et un mode se traitent d'un seul côté (`PaymentMarketLib::getSplit()`) :
		// rapprocher le groupé quand une de ses ventes de caisse est déjà prise, ou l'inverse,
		// sortirait le même encaissement deux fois à l'export des ventes.
		if(
			$eSale['profile'] === \selling\Sale::MARKET and
			\payment\PaymentMarketLib::isMarketSplit($eSale, $eMethod)
		) {
			return FALSE;
		}

		if(
			$eSale['profile'] === \selling\Sale::SALE_MARKET and
			\payment\PaymentMarketLib::isGroupHandled($eSale['marketParent'], $eMethod)
		) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les opérations créditrices qu'un règlement de vente peut solder à plusieurs : à rapprocher, dans les
	 * trente jours autour du règlement comme le lien qui les cherchait jusque-là
	 * (`PreaccountingUi::getReconciliateLink()`), et dont le manquant ne dépasse pas le règlement de plus que
	 * l'écart toléré. Un virement net de la commission d'un partenaire n'en est pas : la commission se
	 * retient en le rapprochant depuis l'opération, où elle se lit.
	 */
	public static function getCashflowsForPayment(\payment\Payment $ePayment, float $gapMax): \Collection {

		$amountMax = round($ePayment['amountIncludingVat'] + $gapMax, 2);

		$cCashflow = Cashflow::model()
			->select(Cashflow::getSelection())
			->whereType(Cashflow::CREDIT)
			->whereStatus(Cashflow::WAITING)
			->where('m1.reconciliationStatus IS NULL OR m1.reconciliationStatus = '.Cashflow::model()->format(Cashflow::PARTIAL))
			->whereAmount('<=', $amountMax)
			->whereDate('BETWEEN', new \Sql(Cashflow::model()->format(date('Y-m-d', strtotime($ePayment['paidAt'].' - 30 days'))).' AND '.Cashflow::model()->format(date('Y-m-d', strtotime($ePayment['paidAt'].' + 30 days')))))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		\proof\CashflowLib::fillCommission($cCashflow);

		return $cCashflow->find(fn(Cashflow $eCashflow) => (
			$eCashflow->acceptReconciliate() and
			$eCashflow->getCommission() === 0.0 and
			$eCashflow->getReconciliationMissing() > 0.0 and
			round($eCashflow->getReconciliationMissing(), 2) <= $amountMax
		));

	}

	/**
	 * Ce que chaque opération cochée reçoit du règlement, dans l'ordre de leurs dates : tout son manquant
	 * tant que le règlement le couvre, le reste du règlement pour la dernière. Un reste du règlement que
	 * l'écart toléré couvre est absorbé par la dernière opération quand elle peut le recevoir
	 * (`Cashflow::getReconciliationPaymentMax()`), comme au panneau d'une opération ; plus grand, il reste
	 * un règlement en attente. NULL avec un échec posé quand le geste se refuse.
	 *
	 * @return array{parts: list<array{cashflow: Cashflow, payment: float, amount: float}>, left: float}|null
	 */
	public static function getSplitForPayment(\payment\Payment $ePayment, \Collection $cCashflow, float $gapMax): ?array {

		if($cCashflow->empty()) {
			Reconciliation::fail('cashflow.selected');
			return NULL;
		}

		foreach($cCashflow as $eCashflow) {

			if(
				$eCashflow['type'] !== Cashflow::CREDIT or
				$eCashflow->acceptReconciliate() === FALSE or
				$eCashflow->getCommission() !== 0.0
			) {
				Reconciliation::fail('cashflow.reconcilable');
				return NULL;
			}

		}

		$cCashflowSorted = (clone $cCashflow)->sort(['date' => SORT_ASC, 'id' => SORT_ASC]);

		$left = round($ePayment['amountIncludingVat'], 2);
		$total = 0.0;
		$parts = [];

		foreach($cCashflowSorted as $eCashflow) {

			$missing = round($eCashflow->getReconciliationMissing(), 2);
			$total = round($total + $missing, 2);

			// Une opération qui ne recevrait rien du règlement, soldé par les plus anciennes
			if($left <= 0.0) {
				Reconciliation::fail('cashflow.settled');
				return NULL;
			}

			$part = min($left, $missing);
			$left = round($left - $part, 2);

			$parts[] = [
				'cashflow' => $eCashflow,
				'payment' => $part,
				'amount' => $part,
			];

		}

		if(round($total - $ePayment['amountIncludingVat'], 2) > $gapMax) {
			Reconciliation::fail('cashflow.tooHigh');
			return NULL;
		}

		$last = count($parts) - 1;

		if(
			$left > 0.0 and
			$left <= $gapMax and
			round($parts[$last]['payment'] + $left, 2) <= $parts[$last]['cashflow']->getReconciliationPaymentMax()
		) {
			$parts[$last]['payment'] = round($parts[$last]['payment'] + $left, 2);
			$left = 0.0;
		}

		return [
			'parts' => $parts,
			'left' => $left,
		];

	}

	/**
	 * Rapproche un règlement de vente de plusieurs opérations bancaires : le règlement se découpe en un
	 * règlement du même mode par opération (`\payment\PaymentTransactionLib::split()`), plus celui qui reste
	 * en attente quand les opérations ne le soldent pas, et chacun se rapproche de la sienne par le chemin
	 * du panneau d'une opération, `build()` puis `create()`. Une seule opération qui solde le règlement ne
	 * découpe rien.
	 *
	 * @return \Collection Les rapprochements créés, vide avec un échec posé quand le geste se refuse
	 */
	public static function createForPayment(\payment\Payment $ePayment, \Collection $cCashflow): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$gapMax = (float)$eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		if($ePayment->acceptReconciliateSplit() === FALSE) {
			throw new \UnsupportedException();
		}

		$split = self::getSplitForPayment($ePayment, $cCashflow, $gapMax);

		if($split === NULL) {
			return new \Collection();
		}

		$amounts = array_column($split['parts'], 'payment');

		if($split['left'] > 0.0) {
			$amounts[] = $split['left'];
		}

		$cReconciliation = new \Collection();

		Reconciliation::model()->beginTransaction();

			// Relu sous verrou : la répartition vaut pour le montant lu, et un autre geste a pu rattacher,
			// écrire en comptabilité ou transmettre le règlement depuis
			$ePaymentLocked = \payment\Payment::model()
				->select(\payment\Payment::getSelection())
				->whereId($ePayment['id'])
				->whereStructure($eStructure)
				->option('for-update')
				->get();

			if(
				$ePaymentLocked->empty() or
				$ePaymentLocked['status'] !== \payment\Payment::PAID or
				$ePaymentLocked->acceptReconciliateCashflow() === FALSE or
				round($ePaymentLocked['amountIncludingVat'], 2) !== round($ePayment['amountIncludingVat'], 2) or
				(
					count($amounts) > 1 and (
						$ePaymentLocked['closed'] or
						$ePaymentLocked['locked'] or
						$ePaymentLocked['accountingHash'] !== NULL or
						$ePaymentLocked['partnerId'] !== NULL
					)
				)
			) {
				// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
				Reconciliation::model()->commit();
				Reconciliation::fail('payment.split');
				return new \Collection();
			}

			$eSale = self::getSaleForStructure($ePaymentLocked['sale']['id']);

			if(
				$eSale->empty() or
				self::isSaleReconcilable($eSale, $ePaymentLocked['method']) === FALSE
			) {
				Reconciliation::model()->commit();
				Reconciliation::fail('payment.split');
				return new \Collection();
			}

			$cPayment = (count($amounts) > 1) ?
				\payment\PaymentTransactionLib::split($eSale, $ePaymentLocked, $amounts) :
				new \Collection([$ePaymentLocked]);

			foreach($split['parts'] as $position => $part) {

				$ePaymentPart = $cPayment[$position];

				$eReconciliation = new Reconciliation([
					'source' => Reconciliation::SALE,
					'payment' => $ePaymentPart,
				]);

				$fw = new \FailWatch();

				$eReconciliation->build(self::getPropertiesCreate(), [
					'source' => Reconciliation::SALE,
					'cashflow' => $part['cashflow']['id'],
					'payment' => $ePaymentPart['id'],
					'paymentMethod' => $ePaymentPart['method']['id'],
					'amount' => $part['amount'],
				]);

				// Les opérations, le règlement et sa vente ont été vérifiés avant la découpe : un refus ici est
				// une erreur, que le gestionnaire d'exceptions défait avec la découpe (`Route.php`, `rollBackEverything()`)
				$fw->validate(onKo: fn() => throw new \UnsupportedException('Payment #'.$ePaymentPart['id'].' cannot be reconciliated'));

				self::create($eReconciliation);

				$cReconciliation[] = $eReconciliation;

			}

		Reconciliation::model()->commit();

		return $cReconciliation;

	}

	/**
	 * La sélection qu'un règlement doit porter pour qu'un écran de rapprochement puisse le nommer et
	 * en déduire sa contrepartie.
	 *
	 * `paymentPayment.customer` ne suffit pas : sur 225 804 règlements de vente en dev, 133 950 ne le
	 * portent pas, et le client se lit alors sur la vente ou sur la facture
	 * (`SELECT source, COUNT(*), SUM(customer IS NULL) FROM payment GROUP BY source`).
	 */
	private static function getPaymentSelection(): array {

		// getSelection() + [...] garderait les délégations non chargées : l'union conserve la clé de
		// gauche.
		$selection = \payment\Payment::getSelection();

		$selection['sale'] = self::getSaleSelection();
		$selection['invoice'] = self::getInvoiceSelection();
		$selection['wallet'] = ['id', 'customer' => \selling\Customer::getSelection()];
		$selection['invoicing'] = self::getInvoicingSelection();

		return $selection + \payment\PaymentMarketLib::selectSales();

	}

	private static function getSaleSelection(): array {

		return [
			'id', 'document', 'profile', 'deliveredAt', 'preparationStatus', 'compositionEndAt', 'paymentStatus', 'paymentAmount', 'priceExcludingVat', 'priceIncludingVat',
			// L'écart d'un trop-perçu dont la structure a choisi l'issue n'en est pas un (`Payment::getAccountingGap()`)
			'overpaidAllocation',
			'customer' => \selling\Customer::getSelection(),
			'marketParent' => ['document', 'deliveredAt', 'customer' => \selling\Customer::getSelection()],
		];

	}

	private static function getInvoiceSelection(): array {

		return [
			'id', 'number', 'date', 'paymentStatus', 'paymentAmount', 'priceIncludingVat', 'netPriceIncludingVat', 'overpaidAllocation',
			'customer' => \selling\Customer::getSelection(),
		];

	}

	private static function getInvoicingSelection(): array {

		return \invoicing\InvoicingElement::getSelection() + [
			'buyer' => \thirdParty\ThirdParty::getSelection(),
			'seller' => \thirdParty\ThirdParty::getSelection(),
			'cEvent' => \invoicing\EventLib::delegateByInvoicing(),
		];

	}

	/**
	 * La contrepartie d'un règlement, du point de vue du rapprochement : un client pour une vente, une
	 * facture ou une cagnotte, un tiers pour une facture électronique.
	 *
	 * Le tiers d'une facture électronique est le partenaire et jamais la structure elle-même : sur une
	 * facture reçue c'est le vendeur, sur une facture émise c'est l'acheteur.
	 */
	public static function getCounterpartByPayment(\payment\Payment $ePayment): array {

		$ePayment->expects(['source', 'sale', 'invoice', 'wallet', 'invoicing']);

		return match($ePayment['source']) {

			\payment\Payment::SALE => [$ePayment['sale']->getAccountingCustomer(), new \thirdParty\ThirdParty()],
			\payment\Payment::INVOICE => [$ePayment['invoice']['customer'], new \thirdParty\ThirdParty()],
			\payment\Payment::WALLET => [$ePayment['wallet']['customer'], new \thirdParty\ThirdParty()],

			\payment\Payment::INVOICING => [
				new \selling\Customer(),
				match($ePayment['invoicing']['direction']) {
					\invoicing\Invoicing::IN => $ePayment['invoicing']['seller'],
					default => $ePayment['invoicing']['buyer'],
				},
			],

		};

	}

	public static function getByCashflow(Cashflow $eCashflow): \Collection {

		$selection = Reconciliation::getSelection();
		$selection['sale'] = self::getSaleSelection();
		$selection['invoice'] = self::getInvoiceSelection();
		$selection['wallet'] = ['id', 'customer' => \selling\Customer::getSelection()];
		$selection['invoicing'] = self::getInvoicingSelection();

		return Reconciliation::model()
			->select($selection)
			->whereCashflow($eCashflow)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les rapprochements d'une facture électronique avec ses opérations bancaires, chacun avec son
	 * opération, que la fiche de la facture montre comme la liste des opérations.
	 */
	public static function getByInvoicing(\invoicing\Invoicing $eInvoicing): \Collection {

		$selection = Reconciliation::getSelection();
		$selection['cashflow'] = Cashflow::getSelection();
		$selection['invoicing'] = self::getInvoicingSelection();

		return Reconciliation::model()
			->select($selection)
			->whereInvoicing($eInvoicing)
			->whereSource(Reconciliation::INVOICING)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce que la fiche d'une facture électronique montre de la banque, sur sa page comme sur celle de la facture de
	 * vente qui la porte (`\selling\InvoiceUi::view()`) : ses rapprochements (`cReconciliation`), chacun avec son
	 * opération, puis les opérations qui peuvent encore la régler (`cCashflowCandidate`), pour qui peut la modifier
	 * et tant qu'elle en attend une. Rien sans comptabilité.
	 */
	public static function fillForInvoicing(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing): void {

		if($eStructure->hasAccounting() === FALSE) {
			return;
		}

		$eInvoicing['cReconciliation'] = self::getByInvoicing($eInvoicing);

		$cCashflowReconciliated = $eInvoicing['cReconciliation']->getColumnCollection('cashflow');
		CashflowLib::fillForChoice($eStructure, $cCashflowReconciliated);

		if($eStructure->canProof()) {
			\proof\CashflowLib::fillCashflows($cCashflowReconciliated);
		}

		// La fiche est celle de la facture : le repère de la ligne mène à l'opération, plus à la facture où l'on est
		foreach($cCashflowReconciliated as $eCashflow) {
			$eCashflow['cReconciliation'] = $eCashflow['cReconciliation']->find(fn(Reconciliation $eReconciliation) => $eReconciliation['invoicing']->is($eInvoicing) === FALSE);
		}

		if($eInvoicing->canWrite() and $eInvoicing->acceptReconciliateCashflow()) {
			$eInvoicing['cCashflowCandidate'] = self::getCashflowsForInvoicing($eInvoicing, \proof\ProofLib::getSearch(''), (float)$eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']);
		}

	}

	/**
	 * Les opérations bancaires qu'une facture, reçue ou émise, peut encore recevoir, cherchées depuis sa fiche. Sans
	 * recherche, celles des mois qui entourent la facture dont le montant vaut ce qui reste à rapprocher,
	 * à l'écart toléré près ; avec une recherche, toutes celles qui y répondent. Chacune porte le geste
	 * qui la rapproche (`reconciliationGesture`) : le panneau d'une opération à rapprocher, celui d'une
	 * opération déjà écrite qui liste cette facture, ou la proposition de la précomptabilité qui les
	 * réunit déjà. Une opération sans geste n'est pas rendue. Sans recherche, une opération sans proposition ne l'est
	 * pas non plus quand son indice n'atteint pas celui que la fiche d'un justificatif demande
	 * (`\proof\CandidateLib::CONFIDENCE_MIN`, décidé le 2026-12-12). Une proposition en attente se rend quel que soit
	 * son indice, comme la fiche d'un justificatif rend les siennes et comme la page des rapprochements la propose.
	 */
	public static function getCashflowsForInvoicing(\invoicing\Invoicing $eInvoicing, \Search $search, float $gapMax): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$mCashflow = new CashflowModel();

		$ePaymentPending = $eInvoicing->getPaymentPending();
		$amount = $ePaymentPending->notEmpty() ?
			round(abs($ePaymentPending['amountIncludingVat']), 2) :
			round(abs((float)$eInvoicing['netPriceIncludingVat']) - abs((float)$eInvoicing['paymentAmount']), 2);

		$date = $eInvoicing['date'] ?? substr($eInvoicing['createdAt'], 0, 10);

		$mCashflow
			->select(Cashflow::getSelection())
			->whereType($eInvoicing->isIncomingFlow() ? Cashflow::CREDIT : Cashflow::DEBIT)
			->or(
				fn() => $this
					->whereStatus(Cashflow::WAITING)
					->where('(m1.reconciliationStatus IS NULL OR m1.reconciliationStatus = '.$mCashflow->format(Cashflow::PARTIAL).')'),
				fn() => $this->whereStatus(Cashflow::ALLOCATED)
			);

		if($search->get('text') === '') {

			[$from, $to] = self::getWindow($date);

			// La fenêtre ne filtre que la date et le montant, qu'aucun index ne porte : la table est celle d'une seule structure
			$mCashflow
				->whereDate('BETWEEN', [$from, $to])
				->where(new \Sql('ABS(m1.amount)'), 'BETWEEN', [round($amount - $gapMax, 2), round($amount + $gapMax, 2)]);

		} else {

			$wheres = [
				fn() => $this->whereMemo('LIKE', '%'.$search->get('text').'%'),
				fn() => $this->whereName('LIKE', '%'.$search->get('text').'%'),
			];

			$amountSql = \proof\ProofLib::getAmountSearchSql('m1.amount', $search);

			if($amountSql !== NULL) {
				$wheres[] = fn() => $this->where($amountSql);
			}

			if($search->get('date') !== NULL) {
				$wheres[] = fn() => $this->whereDate('LIKE', $search->get('date'));
			}

			$mCashflow->or(...$wheres);

		}

		$cCashflow = $mCashflow
			->sort(new \Sql('ABS(DATEDIFF(m1.date, '.$mCashflow->format($date).')) ASC, m1.id DESC'))
			->getCollection(0, \proof\ProofSetting::CANDIDATES, index: 'id');

		if($cCashflow->empty()) {
			return $cCashflow;
		}

		CashflowLib::fillForChoice($eStructure, $cCashflow);
		\cash\SuggestionLib::attachStripePayout($cCashflow);

		if($eStructure->canProof()) {
			\proof\CashflowLib::fillCashflows($cCashflow);
		}
		\proof\CashflowLib::fillCommission($cCashflow);

		$cSuggestion = \preaccounting\Suggestion::model()
			->select(\preaccounting\Suggestion::getSelection() + [
				'invoicing' => self::getInvoicingSelection(),
			])
			->whereInvoicing($eInvoicing)
			->whereStatus(\preaccounting\Suggestion::WAITING)
			->whereCashflow('IN', $cCashflow->getIds())
			->getCollection(index: 'cashflow');

		// Une opération déjà écrite ne reçoit la facture qu'à un montant exact, celui d'un règlement encaissé sans
		// opération ou ce qui reste à payer (`getInvoicingsForAccounted()`) : les autres s'écartent sans requête
		$amountsAccounted = $eInvoicing['cPayment']
			->find(fn(\payment\Payment $ePayment) => ($ePayment['status'] === \payment\Payment::PAID and $ePayment['accountingHash'] === NULL and $ePayment->acceptReconciliate()))
			->makeArray(fn(\payment\Payment $ePayment) => round(abs($ePayment['amountIncludingVat']), 2));
		$amountsAccounted[] = round(abs((float)$eInvoicing['netPriceIncludingVat']) - abs((float)$eInvoicing['paymentAmount']), 2);

		// La proposition se juge sur l'opération lue ici, qui porte ses rapprochements
		foreach($cSuggestion as $eSuggestion) {
			$eSuggestion['cashflow'] = $cCashflow[$eSuggestion['cashflow']['id']];
		}

		\preaccounting\SuggestionLib::preparePaymentRecorded($cSuggestion);

		foreach($cCashflow as $eCashflow) {

			$eSuggestion = $cSuggestion->offsetExists($eCashflow['id']) ? $cSuggestion[$eCashflow['id']] : new \preaccounting\Suggestion();

			$eCashflow['reconciliationGesture'] = self::getGestureForInvoicing($eCashflow, $eInvoicing, $eSuggestion, $amountsAccounted);
			$eCashflow['eSuggestion'] = ($eCashflow['reconciliationGesture'] === 'suggestion') ? $eSuggestion : new \preaccounting\Suggestion();

		}

		$cCashflowShown = $cCashflow->find(fn(Cashflow $eCashflow) => $eCashflow['reconciliationGesture'] !== NULL);

		self::fillRatingForInvoicing($eInvoicing, $cCashflowShown, $amount);

		// Sans recherche, le seuil de la fiche d'un justificatif écarte les opérations peu sûres, jamais une proposition
		// en attente, que la page des rapprochements propose quel que soit son indice
		if($search->get('text') === '') {
			$cCashflowShown = $cCashflowShown->find(fn(Cashflow $eCashflow) => (
				$eCashflow['reconciliationGesture'] === 'suggestion' or
				$eCashflow['eSuggestionRated']['confidence'] >= \proof\CandidateLib::CONFIDENCE_MIN
			));
		}

		// La proposition de la précomptabilité se lit en premier, comme sur la fiche d'un justificatif, puis l'indice le plus
		// haut, à indice égal l'opération la plus proche en date, ordre de la requête que le tri garde
		return $cCashflowShown
			->find(fn(Cashflow $eCashflow) => $eCashflow['reconciliationGesture'] === 'suggestion')
			->mergeCollection(
				$cCashflowShown
					->find(fn(Cashflow $eCashflow) => $eCashflow['reconciliationGesture'] !== 'suggestion')
					->sort(fn(Cashflow $eCashflow1, Cashflow $eCashflow2) => $eCashflow2['eSuggestionRated']['confidence'] <=> $eCashflow1['eSuggestionRated']['confidence'])
			);

	}

	/**
	 * L'indice de chaque opération et ses critères, par la notation des propositions de la précomptabilité
	 * (`\preaccounting\SuggestionLib::weightCashflow()`), sur ce que la facture attend : le règlement encaissé sans
	 * opération, sinon son reste, comme `calculateForElement()`. Une proposition en attente garde ce qu'elle a
	 * enregistré. L'indice ne s'écrit nulle part : il se lit sur `eSuggestionRated`, avec `amountGap` quand le
	 * montant ne concorde qu'à l'écart toléré (`\preaccounting\ReconciliateLib::hasAmountGap()`).
	 */
	private static function fillRatingForInvoicing(\invoicing\Invoicing $eInvoicing, \Collection $cCashflow, float $amount): void {

		$eInvoicingRated = clone $eInvoicing;
		$eInvoicingRated['amountLeft'] = $amount;

		// Les règlements que `calculateForElement()` lui donne : le moyen se pèse sur le premier, et un règlement
		// annoncé, qui n'a rien encaissé, ne dit pas par quel moyen l'opération a réglé la facture
		$eInvoicingRated['cPayment'] = $eInvoicing['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['status'] === \payment\Payment::PAID and
			$ePayment['cashflow']->empty() and
			$ePayment->acceptReconciliateCashflow()
		));

		// Le nom du client d'une facture de vente ne se pèse que sans tiers sur la facture électronique
		if(
			($eInvoicingRated->isSeller() ? $eInvoicingRated['buyer'] : $eInvoicingRated['seller'])->empty() and
			$eInvoicingRated['invoice']->notEmpty()
		) {
			$eInvoicingRated['invoice'] = \selling\Invoice::model()
				->select(['customer' => ['name', 'legalName']])
				->whereId($eInvoicingRated['invoice'])
				->whereStructure(\structure\Structure::getConnected())
				->get();
		}

		foreach($cCashflow as $eCashflow) {

			if($eCashflow['eSuggestion']->notEmpty()) {
				$eSuggestion = clone $eCashflow['eSuggestion'];
			} else {
				[, $reason, $confidence] = \preaccounting\SuggestionLib::weightCashflow($eCashflow, $eInvoicingRated);
				$eSuggestion = new \preaccounting\Suggestion(['reason' => $reason, 'confidence' => $confidence]);
			}

			$eSuggestion['amountGap'] = (
				($eSuggestion['reason']->get() & \preaccounting\Suggestion::AMOUNT) > 0 and
				round(abs($eCashflow->getReconciliationMissing()), 2) !== round($amount, 2)
			);

			$eCashflow['eSuggestionRated'] = $eSuggestion;

		}

	}

	/**
	 * Ce qui rapproche cette opération de la facture, par le chemin qui le fait déjà sans elle, NULL quand
	 * aucun ne l'accepte : `suggestion` accepte la proposition (`preaccounting/suggestion:doReconciliate`),
	 * `create` ouvre le panneau de l'opération (`bank/reconciliation:create`), `accounted` celui d'une
	 * opération déjà écrite (`bank/reconciliation:accounted`), qui ne propose que ce que
	 * `doAccounted` accepte, et seulement à l'un des montants exacts `$amountsAccounted`.
	 */
	private static function getGestureForInvoicing(Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing, \preaccounting\Suggestion $eSuggestion, array $amountsAccounted): ?string {

		if($eCashflow['isStripePayout']) {
			return NULL;
		}

		if($eCashflow->acceptReconciliate()) {

			if($eSuggestion->notEmpty() and $eSuggestion->acceptReconciliate()) {
				return 'suggestion';
			}

			// Le panneau ne propose un règlement transmis que s'il tient dans l'opération (`getPaymentCollectionForReconciliation()`),
			// et par `invoicing=` il reprendrait ce même règlement, plus gros que l'opération (`getPaymentNotReconciliated()`)
			$ePaymentPending = $eInvoicing->getPaymentPending();

			if(
				$ePaymentPending->notEmpty() and
				round(abs($ePaymentPending['amountIncludingVat']), 2) > $eCashflow->getReconciliationPaymentMax()
			) {
				return NULL;
			}

			return 'create';

		}

		if(
			in_array(round(abs($eCashflow['amount']), 2), $amountsAccounted, TRUE) === FALSE or
			$eCashflow->acceptReconciliateAccounted() === FALSE
		) {
			return NULL;
		}

		$eCashflowFull = CashflowLib::getById($eCashflow['id']);

		if(
			self::getAccountedRefusal($eCashflowFull, $eInvoicing) === NULL and
			self::getInvoicingsForAccounted($eCashflowFull)->find(fn(\invoicing\Invoicing $eInvoicingAccounted) => $eInvoicingAccounted->is($eInvoicing))->notEmpty()
		) {
			return 'accounted';
		}

		return NULL;

	}

	public static function getCounterpartByCashflow(Cashflow $eCashflow, Reconciliation $eReconciliation): array {

		$cReconciliation = self::getByCashflow($eCashflow);

		if($cReconciliation->empty()) {
			return [new \selling\Customer(), new \thirdParty\ThirdParty()];
		}

		[$eCustomer, $eThirdParty] = self::getCounterpartByReconciliation($cReconciliation->last());

		if(
			self::getElementsForReconciliation($eCustomer, $eThirdParty, $eReconciliation)->empty() and
			self::getCreditNoteCollectionForReconciliation($eCustomer, $eThirdParty, $eReconciliation)->empty()
		) {
			return [new \selling\Customer(), new \thirdParty\ThirdParty()];
		}

		return [$eCustomer, $eThirdParty];

	}

	public static function getElementChecked(\Collection $cElement, \Element $eElementPending, bool $isChosen): \Element {

		if($eElementPending->notEmpty()) {
			return $eElementPending;
		}

		if($isChosen === FALSE and $cElement->count() === 1) {
			return $cElement->first();
		}

		return new \payment\Payment();

	}

	public static function getCounterpartByReconciliation(Reconciliation $eReconciliation): array {

		$eReconciliation->expects(['source', 'sale', 'invoice', 'wallet', 'invoicing']);

		return match($eReconciliation['source']) {

			Reconciliation::SALE => [$eReconciliation['sale']->getAccountingCustomer(), new \thirdParty\ThirdParty()],
			Reconciliation::INVOICE => [$eReconciliation['invoice']['customer'], new \thirdParty\ThirdParty()],
			Reconciliation::WALLET => [$eReconciliation['wallet']['customer'], new \thirdParty\ThirdParty()],
			Reconciliation::CASH => [new \selling\Customer(), new \thirdParty\ThirdParty()],

			Reconciliation::INVOICING => [
				new \selling\Customer(),
				match($eReconciliation['invoicing']['direction']) {
					\invoicing\Invoicing::IN => $eReconciliation['invoicing']['seller'],
					default => $eReconciliation['invoicing']['buyer'],
				},
			],

		};

	}

	public static function findProbableThirdPartyByMemo(string $memo): \thirdParty\ThirdParty {

		$match = self::getMatch($memo);
		if($match === NULL) {
			return new \thirdParty\ThirdParty();
		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name', 'match' => new \Sql($match)])
			->where($match.' > 15')
			->sort([
				new \Sql($match.' DESC'),
				'name' => SORT_ASC
			])
			->getCollection();

		if($cThirdParty->empty()) {
			return new \thirdParty\ThirdParty();
		}

		// On va filtrer aussi avec le scoring des thirdParty pour éviter les faux positifs
		$scores = [];
		foreach($cThirdParty as $eThirdParty) {
			$score = \thirdParty\ThirdPartyLib::extractWeightByCashflow(
				$eThirdParty,
				new Cashflow(['memo' => $memo, 'name' => $memo])
			);

			if($score > 0) {
				$scores[$score] = $eThirdParty;
			}
		}

		if(empty($scores)) {
			return new \thirdParty\ThirdParty();
		}

		krsort($scores);

		return first($scores);

	}

}
