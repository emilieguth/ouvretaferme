<?php
namespace preaccounting;

class FecWalletLib extends FecLib {

	private \journal\JournalCode $eJournalCode;

	public function __construct(
		protected \structure\Structure $eStructure,
		protected \Collection $cAccount,
		protected bool $forImport,
		private \Collection $cWallet,
		protected int &$nextNumber = 1,
	) {

		$this->eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

	}

	public function generate(): array {

		$fecData = [];
		$nWallet = 0;
		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		foreach($this->cWallet as $eWallet) {

			if($eWallet['source'] === \payment\Wallet::OUT_INVOICE) {
				$eWallet['invoice']['cSale'] = \selling\SaleLib::getByIds($eWallet['invoice']['sales']);
				$eWallet['invoice']['cItem'] = \selling\ItemLib::getBySales($eWallet['invoice']['cSale']);
			} else if($eWallet['source'] === \payment\Wallet::OUT_SALE) {
				$eWallet['sale']['cItem'] = \selling\ItemLib::getBySale($eWallet['sale']);
			}

			$document = $eWallet['id'];
			$description = \payment\WalletUi::getText($eWallet['source']).' - '.encode($eWallet['customer']->getName());
			$referenceDate = $eWallet['payment']['paidAt'] ?? mb_substr($eWallet['createdAt'], 0, 10);
			$compAuxLib = ($eWallet['customer']['name'] ?? '');


			$accountNumber = $this->eStructure->conf(\selling\Configuration::class)['walletCustomerAccountNumber'] ?? '';
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($referenceDate, $cFinancialYear);

			$ratios = match($eWallet['source']) {
				\payment\Wallet::OUT_SALE => new RatioTransactionLib($eWallet['sale'], $this->cAccount)->filter($eWallet['payment'], new \payment\Method()),
				\payment\Wallet::OUT_INVOICE => new RatioTransactionLib($eWallet['invoice'], $this->cAccount)->filter($eWallet['payment'], new \payment\Method()),
				default => new RatioWalletLib($eWallet, $accountNumber),
			};

			$items = $this->generateFecData(
				ratios           : $ratios,
				date             : $referenceDate,
				eJournalCode     : $this->eJournalCode,
				document         : $document,
				documentDate     : $referenceDate,
				compAuxLib       : $compAuxLib,
				counterpart      : NULL,
				description      : $description,
				vatAccount       : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
				origin           : 'wallet',
				counterpartNumber: $eWallet['customer']['document'] ?? NULL,
				elementId        : $eWallet['id'],
				isCashReceipts   : ($eFinancialYear['accountingMode'] ?? NULL) === \financialYear\FinancialYear::CASH_RECEIPTS,
				nextNumber       : $this->nextNumber,
				paymentDate      : $eWallet['payment']['paidAt'] ?? NULL, // certains wallets (don, manuel...) n'ont pas de payment
			);

			$fecData = array_merge($fecData, $items);

			if(count($items) > 0) {
				$nWallet++;
			}

			$this->nextNumber++;

		}

		return [$fecData, $nWallet];

	}


}
