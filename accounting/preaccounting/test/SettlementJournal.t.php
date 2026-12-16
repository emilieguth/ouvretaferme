<?php
namespace preaccounting;

/**
 * Le journal de la pièce de règlement (bout 19 bis de l'étude, option B validée le 19/09/2026).
 *
 * À l'engagement, derrière `FinancialYear::isAccrualEnabled()`, la pièce d'un règlement rapproché entre
 * au journal de banque et celle d'un règlement en caisse au journal de caisse : les journaux de vente et
 * d'achat ne portent plus que les factures. En trésorerie et au livre des recettes rien ne change, la
 * pièce du règlement porte le produit et reste au journal de vente ou d'achat.
 *
 * Le journal de banque n'est pas un journal par défaut de `companyJournalCode` : il naît au premier
 * import qui en a besoin (`JournalCodeLib::askBank()`), masqué des onglets que l'onglet calculé sur le
 * 512 couvre déjà. Un export, qui ne fait que lire, le nomme sans le créer, et un journal BAN qu'une
 * reprise de FEC a déjà posé est repris tel quel.
 *
 * Lancement : dev/test package=preaccounting file=SettlementJournal
 */
class SettlementJournalTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes, et les deux tenues de la comptabilité : la banque à l'engagement seulement. */
	public function testBankSettlementJournalAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);

				[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

				$this->import('invoice', $this->getDocumentMonth());
				$this->import('invoice', $this->getPaymentMonth());

				$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
				$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

				$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

				if($accountingType === \financialYear\FinancialYear::ACCRUAL) {

					$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], $this->getJournalCodes($invoiceHash), $label.' : la facture au journal de vente');
					$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_BANK], $this->getJournalCodes($paymentHash), $label.' : toute la pièce du règlement au journal de banque, TVA comprise');

				} else {

					$this->assertEquals(NULL, $invoiceHash, $label.' : la facture n\'a pas de pièce à elle');
					$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], $this->getJournalCodes($paymentHash), $label.' : la pièce du règlement porte le produit, au journal de vente');

				}

			}

		});

	}

	/** En trésorerie, aucun import ne fait naître le journal de banque. */
	public function testCashAccountingNeverCreatesTheBankJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertEquals(0, $this->countBankJournals(), 'décor : la structure de référence n\'a pas de journal de banque');

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getPaymentMonth());

		$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'trésorerie : le règlement est importé');
		$this->assertEquals(0, $this->countBankJournals(), 'trésorerie : toujours aucun journal de banque');

	}

	/** Le journal naît une fois, masqué et hors des journaux personnalisés, et le second règlement le reprend. */
	public function testBankJournalIsBornOnceAtTheFirstSettlement(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals(0, $this->countBankJournals(), 'décor : la structure de référence n\'a pas de journal de banque');

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());

		$this->assertEquals(0, $this->countBankJournals(), 'la pièce d\'une facture ne le fait pas naître');

		$this->import('invoice', $this->getPaymentMonth());

		$this->assertEquals(1, $this->countBankJournals(), 'le premier règlement le fait naître');

		$eJournalCode = \journal\JournalCode::model()
			->select(\journal\JournalCode::getSelection())
			->whereCode(\journal\JournalSetting::JOURNAL_CODE_BANK)
			->get();

		$this->assertEquals(\journal\JournalCodeUi::getBankName(), $eJournalCode['name'], 'il porte son nom');
		$this->assertFalse($eJournalCode['isCustom'], 'il n\'est pas personnalisé : ni supprimable, ni nature modifiable');
		$this->assertFalse($eJournalCode['isDisplayed'], 'il est masqué, l\'onglet calculé sur le 512 le couvre');
		$this->assertFalse($eJournalCode['isReversable'], 'il n\'est pas extournable');
		$this->assertFalse($eJournalCode['isBilan'], 'ni de bilan, sans quoi l\'onglet calculé l\'écarterait');
		$this->assertFalse($eJournalCode->acceptDelete(), 'et ne se supprime pas');

		[, $ePaymentSecond] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$this->assertEquals(1, $this->countBankJournals(), 'le second règlement reprend le même journal');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_BANK], $this->getJournalCodes(\payment\PaymentLib::getById($ePaymentSecond['id'])['accountingHash']), 'et y entre');

	}

	/** Un journal BAN qu'une reprise de FEC a posé est repris tel quel : ni doublon, ni réécriture. */
	public function testExistingBankJournalIsReused(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$fw = new \FailWatch();

		$eJournalCode = new \journal\JournalCode();
		$eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => \journal\JournalSetting::JOURNAL_CODE_BANK, 'name' => 'Banque du cabinet', 'isDisplayed' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($eJournalCode);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$this->assertEquals(1, $this->countBankJournals(), 'un seul journal de banque');

		$cOperation = \journal\Operation::model()
			->select(['id', 'journalCode'])
			->whereHash(\payment\PaymentLib::getById($ePayment['id'])['accountingHash'])
			->getCollection();

		$this->assertTrue($cOperation->notEmpty(), 'la pièce du règlement est écrite');

		foreach($cOperation as $eOperation) {
			$this->assertEquals($eJournalCode['id'], $eOperation['journalCode']['id'], 'chaque ligne entre au journal déjà posé');
		}

		$eJournalCodeAfter = \journal\JournalCode::model()
			->select(\journal\JournalCode::getSelection())
			->whereId($eJournalCode['id'])
			->get();

		$this->assertEquals('Banque du cabinet', $eJournalCodeAfter['name'], 'son nom n\'est pas réécrit');
		$this->assertTrue($eJournalCodeAfter['isDisplayed'], 'ni son affichage');
		$this->assertTrue($eJournalCodeAfter['isCustom'], 'ni sa nature');

	}

	/** Une facture reçue : la facture au journal d'achat, son règlement au journal de banque. */
	public function testPurchaseSettlementGoesToTheBankJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

		$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoicingHash, 'achat : la facture reçue est importée');
		$this->assertDiffer(NULL, $paymentHash, 'achat : son règlement aussi');

		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_BUY], $this->getJournalCodes($invoicingHash), 'achat : la facture au journal d\'achat');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_BANK], $this->getJournalCodes($paymentHash), 'achat : le règlement au journal de banque');

	}

	/**
	 * L'onglet de banque du livre journal se calcule sur le 512, quel que soit le journal écrit : il
	 * restitue la contrepartie de la pièce entrée au journal de banque comme il restituait celle d'une
	 * pièce entrée au journal de vente.
	 */
	public function testComputedBankTabCoversTheBankJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		[$cOperation] = \journal\OperationLib::getAllForBankJournal(NULL, new \Search(['financialYear' => $this->getFinancialYear()]));

		$cOperationPayment = $cOperation->find(fn($e) => $e['hash'] === $paymentHash);
		$accountLabels = $cOperationPayment->getColumn('accountLabel');

		$this->assertTrue($cOperationPayment->notEmpty(), 'onglet de banque : la pièce du règlement y figure');
		$this->assertEquals([], array_values(array_filter($accountLabels, fn($accountLabel) => str_starts_with($accountLabel, \account\AccountSetting::BANK_ACCOUNT_CLASS))), 'onglet de banque : sans la ligne de banque');
		$this->assertEquals(1, count(array_filter($accountLabels, fn($accountLabel) => str_starts_with($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS))), 'onglet de banque : avec le client en contrepartie');

	}

	/** L'export nomme le journal de banque sur la pièce du règlement, et ne le crée pas : il ne fait que lire. */
	public function testExportNamesTheBankJournalWithoutCreatingIt(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		// Exigible à l'encaissement : la TVA attend dans la pièce de la facture et passe au collecté dans celle du règlement
		$this->setVatChargeability(\structure\Configuration::CASH);

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$fec = $this->generateInvoice($this->getInvoiceForFec($eInvoice['id']));

		$bank = \journal\JournalSetting::JOURNAL_CODE_BANK.' '.\journal\JournalCodeUi::getBankName();

		$this->assertEquals([$bank], $this->getFecJournals($fec, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'export : la banque au journal de banque, code et nom');
		$this->assertEquals([$bank], $this->getFecJournals($fec, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'export : la TVA collectée dans la même pièce, même journal');
		$this->assertEquals(2, count($this->getFecJournals($fec, \account\AccountSetting::VAT_SELL_PENDING_CLASS)), 'export : l\'attente dans les deux pièces, un journal chacune');
		$this->assertEquals(2, count($this->getFecJournals($fec, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)), 'export : le client aussi');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], array_map(fn($journal) => explode(' ', $journal)[0], $this->getFecJournals($fec, self::ACCOUNT_SALE)), 'export : le produit reste au journal de vente');
		$this->assertEquals(0, $this->countBankJournals(), 'export : aucun journal créé');

	}

	/** La caisse : le règlement d'une facture déjà entrée va au journal de caisse à l'engagement, et reste au journal de vente en trésorerie. */
	public function testCashSettlementJournalFollowsTheAccountingType(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([
			\financialYear\FinancialYear::ACCRUAL => \journal\JournalSetting::JOURNAL_CODE_CASH,
			\financialYear\FinancialYear::CASH => \journal\JournalSetting::JOURNAL_CODE_SELL,
		] as $accountingType => $code) {

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setAccountingType($accountingType);

			$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
			\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

			$this->import('invoice', $this->getDocumentMonth());

			$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
			$eCash = $this->createCashSelling($eInvoice, $this->createPayment($eInvoice, 120.00), 120.00, 20.0);

			$this->importCash();

			$cashHash = $this->getCashForFec($eCash['id'])['accountingHash'];

			$this->assertDiffer(NULL, $cashHash, $accountingType.' : la ligne de caisse est importée');
			$this->assertEquals([$code], $this->getJournalCodes($cashHash), $accountingType.' : la pièce de caisse au journal '.$code);

		}

		$this->assertEquals(0, $this->countBankJournals(), 'la caisse ne fait pas naître le journal de banque');

	}

	/** Les codes des journaux que portent les lignes d'un groupe d'écritures, lus en base et non dans le mémo des journaux. */
	private function getJournalCodes(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'journalCode' => ['code']])
			->whereHash($hash)
			->getCollection();

		$codes = [];

		foreach($cOperation as $eOperation) {
			$codes[] = $eOperation['journalCode']->empty() ? '(aucun journal)' : $eOperation['journalCode']['code'];
		}

		$codes = array_values(array_unique($codes));
		sort($codes);

		return $codes;

	}

	/** Les journaux, code et nom, des lignes d'un export dont le compte commence par cette classe. */
	private function getFecJournals(array $fec, string $class): array {

		$journals = [];

		foreach($fec as $line) {

			if(str_starts_with($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], $class)) {
				$journals[] = $line[FecLib::FEC_COLUMN_JOURNAL_CODE].' '.$line[FecLib::FEC_COLUMN_JOURNAL_TEXT];
			}

		}

		$journals = array_values(array_unique($journals));
		sort($journals);

		return $journals;

	}

	private function countBankJournals(): int {

		return \journal\JournalCode::model()
			->whereCode(\journal\JournalSetting::JOURNAL_CODE_BANK)
			->count();

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

}
?>
