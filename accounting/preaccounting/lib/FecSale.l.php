<?php
namespace preaccounting;

Class FecSaleLib extends FecLib {

	private \Collection $cSale;
	private array $paymentsRemaining;
	private \journal\JournalCode $eJournalCode;

	public function __construct(
		protected \Collection $cAccount,
		protected \structure\Structure $eStructure = new \structure\Structure(),
		protected \Search $search = new \Search(),
		private \selling\Sale $eSale = new \selling\Sale(),
		protected bool $forImport = FALSE,
		protected int &$nextNumber = 1,
		\Collection $cSale = new \Collection(),
	) {

		if($cSale->notEmpty()) {

			// Des ventes choisies par l'appelant (l'import à l'engagement), jamais de marché : le
			// partage des marchés éclatés ne les concerne pas
			$this->cSale = $cSale;
			$split = ['groups' => [], 'remaining' => []];

		} else if($eSale->notEmpty()) {

			$this->cSale = new \Collection([$eSale]);
			$split = \payment\PaymentMarketLib::getSplit($eStructure, $eSale['deliveredAt'], $eSale['deliveredAt']);

		} else {

			$split = \payment\PaymentMarketLib::getSplit($eStructure, $search->get('from'), $search->get('to'));
			$this->cSale = \preaccounting\SaleLib::getForAccounting($eStructure, $search, $split['remaining']);

		}

		// Un marché éclaté s'exporte vente de caisse par vente de caisse : son groupé est sauté, et chaque
		// vente de caisse n'exporte que son règlement du mode éclaté (`generate()`), les autres restant
		// portés par leur groupé
		$this->paymentsExcluded = $split['groups'];
		$this->paymentsRemaining = $split['remaining'];

		$this->eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);

	}

	/**
	 * Avec $paymentsOnly, seules les pièces de règlement des documents à l'engagement sortent : ces
	 * documents sont datés d'une autre période que celle de leurs règlements (FecLib::generateAll()).
	 */
	public function generate(?string $counterpart = NULL, \payment\Method $eMethod = new \payment\Method(), bool $settleOverpayment = FALSE, bool $paymentsOnly = FALSE): array {

		$fecData = [];
		$nSale = 0;

		$cPaymentCommission = new \Collection();

		foreach($this->cSale as $eSale) {
			$cPaymentCommission->mergeCollection($eSale['cPayment']);
		}

		self::fillCommission($cPaymentCommission);

		\financialYear\ClosingSelfConsumptionLib::fillDeclared($this->cSale, $this->getFinancialYears());

		foreach($this->cSale as $eSale) {

			$eCustomer = $eSale->getAccountingCustomer();

			if(\financialYear\ClosingSelfConsumptionLib::isDeclared($eSale)) {

				if($paymentsOnly === FALSE) {
					$fecData = array_merge($fecData, $this->generateSelfConsumption($eSale, $counterpart, $eMethod, $nSale));
				}

				continue;

			}

			$eFinancialYearSale = \financialYear\FinancialYearLib::getFinancialYearForDate($eSale['deliveredAt'], $this->getFinancialYears());
			$isAccrual = (self::isAccrual($eFinancialYearSale) and self::acceptAccrualDocument($eSale));

			if($paymentsOnly and $isAccrual === FALSE) {
				continue;
			}

			$date = $isAccrual ? $eSale['deliveredAt'] : ($eSale['paidAt'] ?? $eSale['deliveredAt']);
			$document = $eSale['document'] ?? '';

			// Tous les paiements associés à un cash sont captés par FecCash

			$payments = $eSale['cPayment']->getIds();

			if($eSale->isMarketSale() and array_intersect($payments, $this->paymentsRemaining) !== []) {
				$this->paymentsExcluded = array_merge($this->paymentsExcluded, array_diff($payments, $this->paymentsRemaining));
			}

			$eFinancialYear = $isAccrual ? $eFinancialYearSale : \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears());
			$vatPendingAccount = $isAccrual ? self::getSaleVatPendingAccount($eSale, $this->getVatChargeabilityHistory()) : NULL;
			$customerAccountLabel = $isAccrual ? $this->getCustomerAccountLabel($eCustomer) : NULL;

			// À l'engagement la pièce de la vente ne connaît pas ses règlements : le tiers doit tout
			if($isAccrual) {
				$cPayment = $eSale['cPayment']->find(fn($ePayment) => in_array($ePayment['id'], $this->paymentsExcluded, TRUE));
			} else {
				$cPayment = $eSale['cPayment'];
			}

			$ratios = new RatioTransactionLib(
				$eSale,
				$this->cAccount,
				($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()),
				cPayment: $cPayment,
				isAccrual: $isAccrual,
			)->filter(new \payment\Payment(), $eMethod);

			if($paymentsOnly) {
				$items = [];
			} else {
				$items = $this->generateFecData(
					ratios           : $ratios,
					date             : $date,
					eJournalCode     : $this->eJournalCode,
					document         : $document,
					documentDate     : $date,
					compAuxLib       : ($eCustomer['name'] ?? ''),
					counterpart      : $isAccrual ? \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS : $counterpart,
					description      : $document,
					vatAccount       : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
					origin           : 'sale',
					counterpartNumber: $eCustomer['document'] ?? NULL,
					elementId        : $eSale['id'],
					isCashReceipts   : ($eFinancialYear['accountingMode'] ?? NULL) === \financialYear\FinancialYear::CASH_RECEIPTS,
					nextNumber       : $this->nextNumber,
					isAccrual        : $isAccrual,
					vatPendingAccount: $vatPendingAccount,
					counterpartAccountLabel: $customerAccountLabel,
				);
			}

			if($settleOverpayment and $isAccrual === FALSE) {
				$this->mergeOverpaymentLines(
					items              : $items,
					ratios             : $ratios,
					eElement           : $eSale,
					isPurchaseDirection: FALSE,
					date               : $date,
					eJournalCode       : $this->eJournalCode,
					description        : $document,
					document           : $document,
					documentDate       : $date,
					paymentDate        : NULL,
					compAuxLib         : ($eCustomer['name'] ?? ''),
					origin             : 'sale',
					elementId          : $eSale['id'],
				);
			}

			if($isAccrual and $items !== []) {
				$items = array_merge($items, $this->generateAdvanceTakeover(
					cPayment               : $eSale['cPayment'],
					items                  : $items,
					date                   : $date,
					eJournalCode           : $this->eJournalCode,
					document               : $document,
					compAuxLib             : ($eCustomer['name'] ?? ''),
					origin                 : 'sale',
					eDocument              : $eSale,
					isPurchase             : FALSE,
					thirdAccount           : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
					counterpartAccountLabel: $customerAccountLabel,
					vatPendingAccount      : $vatPendingAccount,
					nextNumber             : $this->nextNumber,
				));
			}

			$this->nextNumber++;
			$fecData = array_merge($fecData, $items);

			$itemsPayment = [];

			// À l'import les règlements entrent un à un, chacun le mois de son mouvement
			if($isAccrual and $this->forImport === FALSE) {

				$itemsPayment = $this->generateAccrualPaymentsData(
					eDocument        : $eSale,
					cPayment         : $eSale['cPayment'],
					itemsDeposit     : [],
					eMethod          : $eMethod,
					eJournalCode     : $this->eJournalCode,
					document         : $document,
					documentDate     : $date,
					compAuxLib       : ($eCustomer['name'] ?? ''),
					counterpart      : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
					description      : $document,
					vatAccount       : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
					vatPendingAccount: $vatPendingAccount,
					origin           : 'sale',
					counterpartNumber: $eCustomer['document'] ?? NULL,
					isPurchase       : FALSE,
					isReversed       : FALSE,
					nextNumber       : $this->nextNumber,
					counterpartAccountLabel: $customerAccountLabel,
				);

				$fecData = array_merge($fecData, $itemsPayment);

			}

			if(count($items) > 0 or count($itemsPayment) > 0) {
				$nSale++;
			}

		}

		return [$fecData, $nSale];

	}

	/**
	 * Une pièce par règlement, sur la contrepartie de l'autoconsommation, comme à l'import
	 * (FecPaymentLib::generate()) : la valeur de la vente vient du relevé du point de clôture. Un règlement
	 * sans contrepartie n'écrit rien, l'écran d'import en dit la cause. Le filtre par mode de règlement est
	 * celui des autres ventes (`RatioTransactionLib::filter()`).
	 */
	private function generateSelfConsumption(\selling\Sale $eSale, ?string $counterpart, \payment\Method $eMethod, int &$nSale): array {

		$fecData = [];
		$document = $eSale['document'] ?? '';

		foreach($eSale['cPayment'] as $ePayment) {

			if($this->isCarriedElsewhere($ePayment)) {
				continue;
			}

			if($eMethod->notEmpty() and $ePayment['method']->notEmpty() and $ePayment['method']->is($eMethod) === FALSE) {
				continue;
			}

			[$items, ] = $this->generateSelfConsumptionPaymentData(
				ePayment    : $ePayment,
				eSale       : $eSale,
				date        : $ePayment['paidAt'] ?? $eSale['deliveredAt'],
				eJournalCode: $this->eJournalCode,
				document    : $document,
				description : $document,
				counterpart : $counterpart,
				origin      : 'sale',
				elementId   : $eSale['id'],
				nextNumber  : $this->nextNumber,
			);

			if($items !== []) {
				$fecData = array_merge($fecData, $items);
				$nSale++;
				$this->nextNumber++;
			}

		}

		return $fecData;

	}

}
