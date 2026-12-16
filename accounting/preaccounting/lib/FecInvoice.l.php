<?php
namespace preaccounting;

class FecInvoiceLib extends FecLib {

	private \Collection $cInvoice;
	private \journal\JournalCode $eJournalCode;

	public function __construct(
		protected \Collection $cAccount,
		protected \structure\Structure $eStructure = new \structure\Structure(),
		protected \Search $search = new \Search(),
		private \selling\Invoice $eInvoice = new \selling\Invoice(),
		protected bool $forImport = FALSE,
		protected int &$nextNumber = 1,
		\Collection $cInvoice = new \Collection(),
	) {

		if($cInvoice->notEmpty()) {

			$this->cInvoice = $cInvoice;

		} else if($eInvoice->notEmpty()) {

			$this->cInvoice = new \Collection([$eInvoice]);

		} else {

			$this->cInvoice = \preaccounting\InvoiceLib::getForExport($eStructure, $search);

		}

		$this->eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);

	}

	/**
	 * Avec $paymentsOnly, seules les pièces de règlement des documents à l'engagement sortent : ces
	 * documents sont datés d'une autre période que celle de leurs règlements (FecLib::generateAll()).
	 */
	public function generate(?string $counterpart = NULL, \payment\Method $eMethod = new \payment\Method(), bool $settleOverpayment = FALSE, bool $paymentsOnly = FALSE): array {

		$fecData = [];
		$nInvoices = 0;

		self::loadAccruedSales($this->cInvoice, $this->getFinancialYears());
		// Un règlement d'avant la facture peut en être l'acompte (FecPaymentLib::isAdvancePayment())
		FecPaymentLib::fillInvoicesDelivery($this->cInvoice);

		$cPaymentCommission = new \Collection();

		foreach($this->cInvoice as $eInvoice) {
			$cPaymentCommission->mergeCollection($eInvoice['cPayment']);
		}

		self::fillCommission($cPaymentCommission);

		foreach($this->cInvoice as $eInvoice) {

			$eFinancialYearInvoice = \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoice['date'], $this->getFinancialYears());

			// Toutes ses ventes constatées à la clôture précédente, la facture n'a pas de pièce à elle, et
			// ses règlements soldent la constatation (FecLib::isAccruedInvoice())
			$isAccrual = (
				self::isAccrual($eFinancialYearInvoice)
				and (self::isAccruedInvoice($eInvoice, $this->getFinancialYears()) or self::acceptAccrualDocument($eInvoice))
			);

			if($paymentsOnly and $isAccrual === FALSE) {
				continue;
			}

			$date = $isAccrual ? $eInvoice['date'] : ($eInvoice['paidAt'] ?? $eInvoice['date']);
			$document = $eInvoice['number'] ?? '';

			$cItems = new \Collection();
			foreach($eInvoice['cSale']->getColumnCollection('cItem') as $itemCollection) {
				$cItems->mergeCollection($itemCollection);
			}
			$eInvoice['cItem'] = $cItems;

			if($eInvoice['profile'] === \selling\Invoice::FINAL and count($eInvoice['deposits']) > 0) {

				$cInvoiceDeposit = InvoiceLib::getDepositsByIds($eInvoice['deposits']);

				$itemsDeposit = self::generateDepositTakeover($cInvoiceDeposit, $date, $document, $eInvoice, isCashReceipts: \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears())->isCashReceipts());

			} else {

				$itemsDeposit = [];

			}

			$eFinancialYear = $isAccrual ? $eFinancialYearInvoice : \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears());
			$vatPendingAccount = $isAccrual ? self::getSaleVatPendingAccount($eInvoice, $this->getVatChargeabilityHistory()) : NULL;
			$customerAccountLabel = $isAccrual ? $this->getCustomerAccountLabel($eInvoice['customer']) : NULL;

			// Les ventes constatées à la clôture précédente ont porté leur produit, et le client les doit
			// encore en à-nouveau : la pièce de la facture ne porte que les autres, et ses règlements soldent
			// le tout (FecLib::getAccruedSales())
			$ccAccrual = $isAccrual ? self::getAccruedSales($eInvoice, $this->getFinancialYears()) : new \Collection();

			if($paymentsOnly or self::isFullyAccrued($eInvoice, $ccAccrual)) {

				$items = [];

			} else {

				$ratios = new RatioTransactionLib(
					$ccAccrual->empty() ? $eInvoice : self::getInvoiceRemaining($eInvoice, $ccAccrual),
					$this->cAccount,
					($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()),
					cPayment: $isAccrual ? new \Collection() : $eInvoice['cPayment'],
					itemsDeposit: $itemsDeposit,
					isAccrual: $isAccrual,
				)->filter(new \payment\Payment(), $eMethod);

				$items = $this->generateFecData(
					ratios           : $ratios,
					date             : $date,
					eJournalCode     : $this->eJournalCode,
					document         : $document,
					documentDate     : $date,
					compAuxLib       : ($eInvoice['customer']['name'] ?? ''),
					counterpart      : $isAccrual ? \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS : $counterpart,
					description      : $document,
					vatAccount       : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
					origin           : 'invoice',
					counterpartNumber: ($eInvoice['customer']['document'] ?? ''),
					elementId        : $eInvoice['id'],
					isCashReceipts   : ($eFinancialYear['accountingMode'] ?? NULL) === \financialYear\FinancialYear::CASH_RECEIPTS,
					isDeposit        : $eInvoice['profile'] === \selling\Invoice::DEPOSIT,
					nextNumber       : $this->nextNumber,
					isAccrual        : $isAccrual,
					vatPendingAccount: $vatPendingAccount,
					counterpartAccountLabel: $customerAccountLabel,
				);

				if($settleOverpayment and $isAccrual === FALSE) {
					$this->mergeOverpaymentLines(
						items              : $items,
						ratios             : $ratios,
						eElement           : $eInvoice,
						isPurchaseDirection: FALSE,
						date               : $date,
						eJournalCode       : $this->eJournalCode,
						description        : $document,
						document           : $document,
						documentDate       : $date,
						paymentDate        : NULL,
						compAuxLib         : ($eInvoice['customer']['name'] ?? ''),
						origin             : 'invoice',
						elementId          : $eInvoice['id'],
					);
				}

			}

			if($paymentsOnly === FALSE and $ccAccrual->notEmpty() and $vatPendingAccount === NULL) {
				$items = array_merge($items, $this->generateAccruedVatLines($ccAccrual, $date, $document, $eInvoice, $items));
			}

			if($isAccrual and $items !== []) {
				$items = array_merge($items, $this->generateAdvanceTakeover(
					cPayment               : $eInvoice['cPayment'],
					items                  : $items,
					date                   : $date,
					eJournalCode           : $this->eJournalCode,
					document               : $document,
					compAuxLib             : ($eInvoice['customer']['name'] ?? ''),
					origin                 : 'invoice',
					eDocument              : $eInvoice,
					isPurchase             : FALSE,
					thirdAccount           : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
					counterpartAccountLabel: $customerAccountLabel,
					vatPendingAccount      : $vatPendingAccount,
					nextNumber             : $this->nextNumber,
				));
			}

			$fecData = array_merge($fecData, $items);

			if(count($items) > 0) { // On a comptabilisé la facture => on comptabilise la reprise sur les acomptes
				$fecData = array_merge($fecData, $itemsDeposit);
			}

			$this->nextNumber++;

			$itemsPayment = [];

			// À l'import les règlements entrent un à un, chacun le mois de son mouvement
			if($isAccrual and $this->forImport === FALSE) {

				$itemsPayment = $this->generateAccrualPaymentsData(
					eDocument        : $eInvoice,
					cPayment         : $eInvoice['cPayment'],
					itemsDeposit     : $itemsDeposit,
					eMethod          : $eMethod,
					eJournalCode     : $this->eJournalCode,
					document         : $document,
					documentDate     : $date,
					compAuxLib       : ($eInvoice['customer']['name'] ?? ''),
					counterpart      : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
					description      : $document,
					vatAccount       : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
					vatPendingAccount: $vatPendingAccount,
					origin           : 'invoice',
					counterpartNumber: ($eInvoice['customer']['document'] ?? ''),
					isPurchase       : FALSE,
					isReversed       : FALSE,
					nextNumber       : $this->nextNumber,
					counterpartAccountLabel: $customerAccountLabel,
				);

				$fecData = array_merge($fecData, $itemsPayment);

			}

			if(count($items) > 0 or count($itemsPayment) > 0) {
				$nInvoices++;
			}

		}

		return [$fecData, $nInvoices];

	}

	/**
	 * La facture réduite à ses ventes que la clôture précédente n'a pas constatées : ses articles, ses
	 * montants et sa ventilation par taux, sommés vente par vente. Ses règlements ne lui comptent que ce
	 * qu'ils versent au-delà des ventes constatées, pour que la ventilation ne voie pas de trop-perçu
	 * là où ils soldent la constatation. La reprise d'un acompte ne se répartit pas entre les deux : elle
	 * se déduit tout entière du net du reste.
	 */
	private static function getInvoiceRemaining(\selling\Invoice $eInvoice, \Collection $ccAccrual): \selling\Invoice {

		$cSale = $eInvoice['cSale']->find(fn(\selling\Sale $eSale) => $ccAccrual->offsetExists($eSale['id']) === FALSE);

		$eInvoiceRemaining = clone $eInvoice;
		$eInvoiceRemaining['cSale'] = $cSale;
		$eInvoiceRemaining['cItem'] = new \Collection();

		$vatByRate = [];
		$priceExcludingVat = 0.0;
		$priceIncludingVat = 0.0;
		$vat = 0.0;

		foreach($cSale as $eSale) {

			$eInvoiceRemaining['cItem']->mergeCollection($eSale['cItem']);

			foreach($eSale['vatByRate'] as $vatByRateSale) {

				$key = (string)$vatByRateSale['vatRate'];

				$vatByRate[$key] ??= ['vatRate' => $vatByRateSale['vatRate'], 'amount' => 0.0, 'amountIncludingVat' => 0.0, 'amountExcludingVat' => 0.0, 'vat' => 0.0];

				foreach(['amount', 'amountIncludingVat', 'amountExcludingVat', 'vat'] as $property) {
					$vatByRate[$key][$property] = round($vatByRate[$key][$property] + $vatByRateSale[$property], 2);
				}

			}

			$priceExcludingVat += $eSale['priceExcludingVat'];
			$priceIncludingVat += $eSale['priceIncludingVat'];
			$vat += $eSale['vat'];

		}

		$eInvoiceRemaining['vatByRate'] = array_values($vatByRate);
		$eInvoiceRemaining['priceExcludingVat'] = round($priceExcludingVat, 2);
		$eInvoiceRemaining['priceIncludingVat'] = round($priceIncludingVat, 2);
		$eInvoiceRemaining['netPriceIncludingVat'] = round($priceIncludingVat - ($eInvoice['priceIncludingVat'] - $eInvoice['netPriceIncludingVat']), 2);
		$eInvoiceRemaining['vat'] = round($vat, 2);
		$eInvoiceRemaining['paymentAmount'] = ($eInvoice['paymentAmount'] === NULL) ? NULL : round($eInvoice['paymentAmount'] - ($eInvoice['priceIncludingVat'] - $priceIncludingVat), 2);

		return $eInvoiceRemaining;

	}

	/**
	 * Exigible aux débits, la TVA des ventes constatées attend au compte à établir (44587) depuis la
	 * clôture (`ClosingAccrualLib::getVatLabels()`) : la facture qui les établit la fait passer au
	 * collecté, que son règlement ne touche pas, la pièce de la facture entrée à l'engagement n'ayant
	 * rien en attente. Exigible au règlement, elle attend en 44588 comme celle du reste de la facture, et
	 * le règlement la fait passer avec elle. Un avoir constaté inverse les deux côtés.
	 */
	private function generateAccruedVatLines(\Collection $ccAccrual, string $date, string $document, \selling\Invoice $eInvoice, array $items): array {

		$vat = self::getAccruedVat($ccAccrual);

		if($vat === 0.0) {
			return [];
		}

		[$typeAccrued, $typeCollected] = ($vat > 0) ? [\journal\Operation::DEBIT, \journal\Operation::CREDIT] : [\journal\Operation::CREDIT, \journal\Operation::DEBIT];

		$number = max([0, ...array_map(fn(array $item) => (int)$item[self::FEC_COLUMN_NUMBER], $items)]);
		$lines = [];

		foreach([
			[\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS, $typeAccrued],
			[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, $typeCollected],
		] as [$account, $type]) {

			$lines[] = self::getFecLine(
				eAccount    : $this->cAccount[$account],
				date        : $date,
				eCode       : $this->eJournalCode,
				ecritureLib : $document,
				document    : $document,
				documentDate: $date,
				paymentDate : NULL,
				amount      : $vat,
				type        : $type,
				payment     : '',
				compAuxNum  : '',
				compAuxLib  : ($eInvoice['customer']['name'] ?? ''),
				number      : $this->forImport ? ++$number : $this->nextNumber,
				isSummed    : FALSE,
				origin      : 'invoice',
				sortDate    : $date,
				elementId   : $eInvoice['id'],
				vatRate     : 0,
			);

		}

		return $lines;

	}
}
