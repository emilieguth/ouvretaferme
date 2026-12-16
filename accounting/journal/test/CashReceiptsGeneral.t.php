<?php
namespace journal;

/**
 * Le téléchargement des écritures de l'onglet Général au livre des recettes (`CashReceiptsBookLib::getGeneral()`) :
 * la recherche de l'écran, la contrepartie de trésorerie retirée comme à l'écran, une ligne par écriture avec son
 * compte, et rien à l'engagement.
 *
 * Le décor de la structure porte déjà des écritures : chaque cas pose les siennes sous un libellé qu'il cherche, et
 * ne juge qu'elles. Le test appelle le Lib et l'Ui sans passer par la page : le menu et le PDF se jugent dans Chrome.
 *
 * Lancement : dev/test package=journal file=CashReceiptsGeneral
 */
class CashReceiptsGeneralTest extends \bank\BankFixtureTest {

	const DESCRIPTION = 'Écriture du téléchargement de Général (test)';

	private \financialYear\FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

	}

	private function setRegime(string $accountingMode): void {

		$this->eFinancialYear = $this->getFinancialYear();

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures
		$values = [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		];

		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update($values);

		$this->eFinancialYear['accountingMode'] = $values['accountingMode'];
		$this->eFinancialYear['accountingType'] = $values['accountingType'];

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le journal voulu, créé dans la transaction si la structure du décor ne le porte pas. */
	private function journal(string $code): JournalCode {

		$eJournalCode = JournalCodeLib::askByCode($code);

		if($eJournalCode->notEmpty()) {
			return $eJournalCode;
		}

		JournalCodeLib::create(new JournalCode(['code' => $code, 'name' => 'Journal '.$code]));

		return JournalCodeLib::askByCode($code);

	}

	private function line(?string $journalCode, string $account, string $type, float $amount, string $hash, string $date, string $document = 'F-1', \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): int {

		return OperationLib::createFromValues([
			'financialYear' => $this->eFinancialYear['id'],
			'date' => $date,
			'accountNumber' => $account,
			'accountLabel' => \account\AccountLabelLib::pad($account),
			'journalCode' => ($journalCode === NULL) ? NULL : $this->journal($journalCode)['id'],
			'hash' => $hash,
			'description' => self::DESCRIPTION,
			'document' => $document,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
			'type' => $type,
			'amount' => $amount,
		])['id'];

	}

	/** Une vente au journal de vente, sa banque en contrepartie, et un achat sans journal, à deux dates. */
	private function entries(): array {

		$first = $this->eFinancialYear['startDate'];
		$second = date('Y-m-d', strtotime($first.' + 1 day'));

		$hashSale = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$hashPurchase = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur du téléchargement '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return [
			'purchase' => $this->line(NULL, '606', Operation::DEBIT, 12.00, $hashPurchase, $second, 'T-2', $eThirdParty),
			'sale' => $this->line(JournalSetting::JOURNAL_CODE_SELL, '701', Operation::CREDIT, 57.30, $hashSale, $first),
			'bank' => $this->line(JournalSetting::JOURNAL_CODE_SELL, '512', Operation::DEBIT, 57.30, $hashSale, $first),
		];

	}

	/** Les écritures du cas sous les critères tels que l'omnibox les poste, comme la page et son PDF les lisent. */
	private function general(array $query = []): \Collection {

		[, $filters] = JournalUi::readOmniboxQuery(['description' => self::DESCRIPTION] + $query);

		return CashReceiptsBookLib::getGeneral($this->eFinancialYear, CashReceiptsBookLib::buildGeneralSearch($this->eFinancialYear, $filters));

	}

	public function testOnlyAtCashReceipts(): void {

		$this->assertTrue(CashReceiptsBookLib::acceptGeneral($this->eFinancialYear, FALSE), 'au livre des recettes, l\'onglet Général se télécharge');
		$this->assertFalse(CashReceiptsBookLib::acceptGeneral($this->eFinancialYear, TRUE), 'pas sous le filtre des écritures déséquilibrées');
		$this->assertFalse(CashReceiptsBookLib::acceptGeneral(new \financialYear\FinancialYear(), FALSE), 'ni sans exercice');

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertFalse(CashReceiptsBookLib::acceptGeneral($this->eFinancialYear, FALSE), 'à l\'engagement, rien ne change');

	}

	/** La banque d'une vente ne répète que son montant : l'écran la retire, le téléchargement aussi. */
	public function testTreasuryLineIsLeftOut(): void {

		$ids = $this->entries();

		$cOperation = $this->general();

		$this->assertEquals([$ids['sale'], $ids['purchase']], $cOperation->getIds(), 'la vente puis l\'achat, dans l\'ordre des dates, sans la banque');

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals(3, $this->general()->count(), 'hors livre des recettes, la banque resterait : le retrait suit le régime');

	}

	/** Une écriture saisie en deux temps garde ses lignes ensemble, à la place de sa première ligne. */
	public function testTheLinesOfAnEntryStayTogether(): void {

		$date = $this->eFinancialYear['startDate'];

		$hashFirst = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$hashSecond = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		$first = $this->line(NULL, '606', Operation::DEBIT, 10.00, $hashFirst, $date);
		$second = $this->line(NULL, '701', Operation::CREDIT, 20.00, $hashSecond, $date);
		$firstAgain = $this->line(NULL, '108', Operation::CREDIT, 10.00, $hashFirst, $date);

		$this->assertEquals([$first, $firstAgain, $second], $this->general()->getIds(), 'la seconde ligne de la première écriture la suit');

	}

	/** Chaque critère de l'onglet s'applique, et le taux, qui ne vaut que pour le livre, n'y change rien. */
	public function testTheSearchOfTheScreenApplies(): void {

		$ids = $this->entries();

		$this->assertEquals([$ids['sale']], $this->general(['accountLabel' => '7'])->getIds(), 'le compte');
		$this->assertEquals([$ids['purchase']], $this->general(['type' => Operation::DEBIT])->getIds(), 'le sens');
		$this->assertEquals([$ids['sale']], $this->general(['amount' => '57.3'])->getIds(), 'le montant');
		$this->assertEquals([$ids['purchase']], $this->general(['document' => 'T-2'])->getIds(), 'la pièce');
		$this->assertEquals([$ids['purchase']], $this->general(['periodStart' => date('Y-m-d', strtotime($this->eFinancialYear['startDate'].' + 1 day'))])->getIds(), 'la période');
		$this->assertEquals([$ids['sale'], $ids['purchase']], $this->general(['rate' => '20'])->getIds(), 'le taux ne vaut que pour le livre');

	}

	/** Le tableur : une feuille, une ligne par écriture, le compte et son libellé, le sens dans sa colonne, aucun total. */
	public function testTheSpreadsheetListsTheEntries(): void {

		$ids = $this->entries();

		$cOperation = $this->general();
		$accounts = CashReceiptsBookLib::getGeneralAccounts($this->eStructure, $this->eFinancialYear, $cOperation);

		$sheets = new CashReceiptsBookUi()->getGeneralXlsx($cOperation, $accounts, [], new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), []);

		$this->assertEquals([s("Écritures du livre des recettes")], array_keys($sheets), 'une feuille, au titre du document');

		$rows = $sheets[s("Écritures du livre des recettes")]['rows'];

		$this->assertEquals(3, count($rows), 'l\'en-tête et une ligne par écriture, sans ligne de total');

		[, $sale, $purchase] = $rows;

		$this->assertEquals(\account\AccountLabelLib::pad('701'), $sale[2], 'le numéro de compte');
		$this->assertEquals($accounts[$ids['sale']], $sale[3], 'son libellé');
		$this->assertTrue($sale[3] !== NULL, 'le 701 a un libellé au plan');
		$this->assertEquals([NULL, 57.30], [$sale[6], $sale[7]], 'une recette au crédit');
		$this->assertEquals([12.00, NULL], [$purchase[6], $purchase[7]], 'une dépense au débit');
		$this->assertEquals(NULL, $sale[5], 'sans tiers, la colonne reste vide');
		$this->assertTrue(str_starts_with((string)$purchase[5], 'Fournisseur du téléchargement '), 'le tiers de la dépense');
		$this->assertEquals('T-2', $purchase[1], 'la pièce');

		$empty = new CashReceiptsBookUi()->getGeneralXlsx(new \Collection(), [], [], new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), []);
		$this->assertEquals(2, count(first($empty)['rows']), 'une liste vide le dit en une ligne sous l\'en-tête');

	}

	/**
	 * Le tableur filtré le dit en tête de feuille, comme le PDF : le titre de la recherche, un critère par ligne, une ligne
	 * vide, puis l'en-tête. Sans recherche, la feuille s'ouvre sur l'en-tête.
	 */
	public function testTheSpreadsheetSaysTheSearch(): void {

		$this->entries();

		[, $filters] = JournalUi::readOmniboxQuery(['description' => self::DESCRIPTION, 'type' => Operation::DEBIT]);

		$search = CashReceiptsBookLib::buildGeneralSearch($this->eFinancialYear, $filters);
		$cOperation = CashReceiptsBookLib::getGeneral($this->eFinancialYear, $search);
		$accounts = CashReceiptsBookLib::getGeneralAccounts($this->eStructure, $this->eFinancialYear, $cOperation);

		$sheet = first(new CashReceiptsBookUi()->getGeneralXlsx($cOperation, $accounts, $filters, new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), []));
		$rows = $sheet['rows'];

		$this->assertEquals([s("Écritures retenues par la recherche")], $rows[0], 'le titre de la recherche ouvre la feuille');

		$criteria = array_slice($rows, 1, 2);
		$this->assertEquals(self::DESCRIPTION, array_column($criteria, 1, 0)[s("Libellé")] ?? NULL, 'le libellé cherché, tel qu\'il a été tapé');
		$this->assertEquals(2, count($criteria), 'un critère par ligne, le libellé et le sens');
		$this->assertEquals([], $rows[3], 'une ligne vide sépare la recherche des écritures');
		$this->assertEquals(s("Date"), $rows[4][0], 'puis l\'en-tête');
		$this->assertEquals(5 + $cOperation->count(), count($rows), 'puis une ligne par écriture');
		$this->assertEquals([0, 4], $sheet['bold'], 'le titre et l\'en-tête en gras');

		$sheet = first(new CashReceiptsBookUi()->getGeneralXlsx($cOperation, $accounts, [], new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), []));
		$this->assertEquals(s("Date"), $sheet['rows'][0][0], 'sans recherche, la feuille s\'ouvre sur l\'en-tête');

		$sheet = first(new CashReceiptsBookUi()->getGeneralXlsx($cOperation, $accounts, ['thirdParty' => '1', 'cashflow' => '1', 'paymentMethod' => '1'], new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), []));
		$this->assertEquals(s("Date"), $sheet['rows'][0][0], 'un tiers, une opération bancaire ou un règlement que la recherche ne retrouve pas ne s\'annoncent pas');

	}

	/** Le PDF : le titre, la recherche quand elle filtre, une ligne par écriture, ni solde ni total. */
	public function testThePdfListsTheEntries(): void {

		$this->entries();

		[, $filters] = JournalUi::readOmniboxQuery(['description' => self::DESCRIPTION]);

		$cOperation = $this->general();
		$accounts = CashReceiptsBookLib::getGeneralAccounts($this->eStructure, $this->eFinancialYear, $cOperation);

		$pdf = new CashReceiptsBookUi()->getGeneralPdf($this->eStructure, $this->eFinancialYear, $filters, new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), [], $cOperation, $accounts);

		$this->assertTrue(str_contains($pdf, s("Écritures du livre des recettes")), 'le titre');
		$this->assertTrue(str_contains($pdf, s("Écritures retenues par la recherche")), 'la recherche qui filtre est dite');
		$this->assertTrue(str_contains($pdf, encode(self::DESCRIPTION)), 'le libellé cherché');
		$this->assertTrue(str_contains($pdf, encode('Fournisseur du téléchargement ')), 'le tiers de la dépense');
		$this->assertEquals(3, substr_count($pdf, encode(self::DESCRIPTION)), 'le libellé cherché, puis une ligne par écriture');

		foreach([s("Total"), s("Sous-total"), s("Solde")] as $word) {
			$this->assertFalse(str_contains($pdf, $word), 'ni total, ni sous-total, ni solde : '.$word);
		}

		$pdf = new CashReceiptsBookUi()->getGeneralPdf($this->eStructure, $this->eFinancialYear, [], new \thirdParty\ThirdParty(), new \bank\Cashflow(), new \Collection(), [], $cOperation, $accounts);
		$this->assertFalse(str_contains($pdf, s("Écritures retenues par la recherche")), 'sans recherche, pas de mention');

	}

	/** Le menu de l'onglet Général mène aux téléchargements des écritures, celui des onglets du livre au livre. */
	public function testTheMenuLeadsToTheEntries(): void {

		$ui = new CashReceiptsBookUi();

		$general = $ui->getDownload($this->eStructure, $this->eFinancialYear, [], ['accountLabel' => '7'], general: TRUE);
		$this->assertTrue(str_contains($general, 'cashReceiptsBook:downloadPdf') and str_contains($general, 'general=1'), 'le PDF des écritures');
		$this->assertTrue(str_contains($general, 'cashReceiptsBook:downloadGeneralXlsx'), 'le tableur des écritures');
		$this->assertTrue(str_contains($general, 'accountLabel=7'), 'la recherche de l\'écran suit');

		$book = $ui->getDownload($this->eStructure, $this->eFinancialYear, [], []);
		$this->assertFalse(str_contains($book, 'downloadGeneral') or str_contains($book, 'general=1'), 'les onglets du livre gardent le livre');

	}

}
?>
