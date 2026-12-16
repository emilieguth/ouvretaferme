<?php
namespace journal;

/**
 * Au livre des recettes, une saisie à la main ne prend que les comptes du livre (`CashReceiptsBookLib::getClasses()`),
 * seule définition que lisent la saisie, la recherche de compte et le rangement en sections. Un compte de tiers,
 * une dotation ou une variation de stock s'y écrivaient et sortaient du livre sans que rien ne le dise.
 *
 * Depuis une opération bancaire, un versement se rapproche aussi au virement interne et à l'encaissement en cours.
 * Un apport ou un retrait de l'exploitant suit la forme juridique, comme la recherche de compte. La règle de TVA
 * suit le sens de la ligne. Une ligne déjà en base garde son compte et sa règle : un groupe posé avant que la
 * liste se resserre reste modifiable.
 *
 * Décor : F1, celui de `BankFixtureTest`, l'exercice courant posé tour à tour dans chacun des quatre régimes, dans la
 * transaction du test.
 *
 * Lancement : dev/test package=journal file=CashReceiptsEntry
 */
class CashReceiptsEntryTest extends \bank\BankFixtureTest {

	/** Société à responsabilité limitée, au répertoire des entreprises. */
	const LEGAL_CATEGORY_SARL = 5499;

	public function testTheBookReceivesItsAccountsOnly(): void {

		foreach(['60630000', '60221100', '70100000', '74000000', '21540000', '16400000', '46700000', '27500000', '512', '531'] as $account) {
			$this->assertTrue(CashReceiptsBookLib::acceptAccount($account, FALSE, FALSE, FALSE), $account.' est un compte du livre');
		}

		foreach(['40100000', '41100000', '58000000', '68110000', '78100000', '60300000', '71300000', '44571000', '28154000', '51210000', '53110000'] as $account) {
			$this->assertFalse(CashReceiptsBookLib::acceptAccount($account, FALSE, FALSE, FALSE), $account.' n\'est pas un compte du livre');
		}

		$this->assertFalse(CashReceiptsBookLib::acceptAccount('46200000', FALSE, FALSE, FALSE), 'le 462 n\'est pas reçu sur les encaissements');
		$this->assertTrue(CashReceiptsBookLib::acceptAccount('46200000', TRUE, FALSE, FALSE), 'il l\'est sur les débits, contre la cession livrée');

		foreach(['58000000', '51100000'] as $account) {
			$this->assertFalse(CashReceiptsBookLib::acceptAccount($account, FALSE, FALSE, FALSE), $account.' ne se saisit pas au livre journal');
			$this->assertTrue(CashReceiptsBookLib::acceptAccount($account, FALSE, TRUE, FALSE), $account.' se rapproche depuis la banque');
		}

		$this->assertTrue(CashReceiptsBookLib::acceptAccount('10800000', FALSE, FALSE, TRUE), 'une entreprise individuelle apporte au compte de l\'exploitant');

		foreach(['10100000', '45500000'] as $account) {
			$this->assertFalse(CashReceiptsBookLib::acceptAccount($account, FALSE, FALSE, TRUE), $account.' n\'est pas un compte d\'entreprise individuelle');
			$this->assertTrue(CashReceiptsBookLib::acceptAccount($account, FALSE, FALSE, FALSE), $account.' est un compte de société');
		}

		$this->assertFalse(CashReceiptsBookLib::acceptAccount('10800000', FALSE, FALSE, FALSE), 'une société n\'a pas de compte de l\'exploitant');

	}

	public function testTheBookFilesItsNewAccounts(): void {

		$this->assertEquals(CashReceiptsBookLib::OTHERS, CashReceiptsBookLib::getSection('10100000'), 'le capital est hors recettes et dépenses');
		$this->assertEquals(CashReceiptsBookLib::CONTRIBUTIONS, CashReceiptsBookLib::getOtherNature('10100000'), 'c\'est un apport');
		$this->assertEquals(CashReceiptsBookLib::OTHERS, CashReceiptsBookLib::getSection('16400000'), 'un emprunt est hors recettes et dépenses');
		$this->assertEquals(CashReceiptsBookLib::LOANS, CashReceiptsBookLib::getOtherNature('16400000'), 'il est rangé avec les prêts');

		foreach(['68110000', '78100000', '60310000', '71300000'] as $account) {
			$this->assertEquals(NULL, CashReceiptsBookLib::getSection($account), $account.' ne se range dans aucune section');
		}

	}

	public function testEachSectionOpensTheEntryInItsDirection(): void {

		$this->assertEquals(Operation::CREDIT, CashReceiptsBookLib::getSectionEntry(CashReceiptsBookLib::RECEIPTS)['type'], 'une recette s\'ouvre au crédit');
		$this->assertEquals(Operation::DEBIT, CashReceiptsBookLib::getSectionEntry(CashReceiptsBookLib::PURCHASES)['type'], 'une dépense au débit');
		$this->assertEquals(Operation::DEBIT, CashReceiptsBookLib::getSectionEntry(CashReceiptsBookLib::ASSETS)['type'], 'un investissement aussi');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSectionEntry(CashReceiptsBookLib::OTHERS)['type'], 'hors recettes et dépenses, le sens se choisit');

		foreach(CashReceiptsBookLib::SECTIONS as $section) {
			foreach(CashReceiptsBookLib::getSectionEntry($section)['prefixes'] as $prefix) {
				$this->assertEquals($section, CashReceiptsBookLib::getSection(\account\AccountLabelLib::pad($prefix)), $section.' : le compte '.$prefix.' proposé à la saisie se range dans la section');
			}
		}

	}

	public function testTheVatRulesFollowTheDirection(): void {

		foreach([Operation::VAT_0_EXPORT, Operation::VAT_0_INTRACOM, Operation::VAT_HCA, Operation::VAT_STD_COLLECTED] as $rule) {
			$this->assertTrue(in_array($rule, CashReceiptsBookLib::VAT_RULES[Operation::CREDIT], TRUE), $rule.' est proposée à une recette');
			$this->assertFalse(in_array($rule, CashReceiptsBookLib::VAT_RULES[Operation::DEBIT], TRUE), $rule.' ne l\'est pas à une dépense');
		}

		foreach([Operation::VAT_AUTO_LIQUIDATION, Operation::VAT_NON_DEDUCTIBLE, Operation::VAT_STD_DEDUCTIBLE] as $rule) {
			$this->assertTrue(in_array($rule, CashReceiptsBookLib::VAT_RULES[Operation::DEBIT], TRUE), $rule.' est proposée à une dépense');
			$this->assertFalse(in_array($rule, CashReceiptsBookLib::VAT_RULES[Operation::CREDIT], TRUE), $rule.' ne l\'est pas à une recette');
		}

	}

	public function testEachRegimeTheManualEntryKeepsToTheBook(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$this->assertEquals($isCashReceipts, $this->isRefused('401', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : un compte fournisseur saisi à la main');
			$this->assertEquals($isCashReceipts, $this->isRefused('6811', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une dotation saisie à la main');
			$this->assertEquals($isCashReceipts, $this->isRefused('58', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : un virement interne saisi au livre journal');

			$this->assertFalse($this->isRefused('58', CashReceiptsBookLib::FROM_BANK), $regime.' : un virement interne rapproché depuis la banque');
			$this->assertFalse($this->isRefused('6063', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : un achat');
			$this->assertFalse($this->isRefused('701', CashReceiptsBookLib::FROM_BANK), $regime.' : une vente');

			$this->assertFalse($this->isRefused('401', NULL), $regime.' : ce que le produit écrit lui-même passe');
			$this->assertFalse($this->isRefused('401', CashReceiptsBookLib::FROM_JOURNAL, '401'), $regime.' : une ligne en base garde son compte');
			$this->assertEquals($isCashReceipts, $this->isRefused('401', CashReceiptsBookLib::FROM_JOURNAL, '6063'), $regime.' : mais n\'en change pas pour un compte hors du livre');

		});

		$this->assertTrue(AlertUi::getError('Operation::accountNumber.cashReceipts', []) !== NULL, 'le refus a son message');

	}

	/**
	 * Par le chemin de la saisie (`OperationLib::prepareOperations()`) : un compte refusé à la création, et un
	 * groupe posé avant que la liste se resserre, qui se réenregistre sur son compte mais n'en prend pas un autre
	 * hors du livre. L'id de la ligne postée est relu dans le groupe, c'est lui qui rend le compte d'avant.
	 */
	public function testEachRegimeTheEntryPathKeepsToTheBook(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$this->assertEquals($isCashReceipts, $this->isRefusedByEntry('401', new Operation()), $regime.' : un compte fournisseur saisi à la création');
			$this->assertFalse($this->isRefusedByEntry('6063', new Operation()), $regime.' : un achat saisi à la création');

			$eOperation = $this->createSupplierLine();

			$this->assertFalse($this->isRefusedByEntry('401', $eOperation), $regime.' : la ligne en 401 se réenregistre sur son compte');

			$eOperation = $this->createSupplierLine();

			$this->assertEquals($isCashReceipts, $this->isRefusedByEntry('6811', $eOperation), $regime.' : elle ne passe pas sur une dotation');

		});

	}

	/** Un apport de l'exploitant s'écrit au compte que porte sa forme, comme le propose la recherche. */
	public function testEachRegimeTheEntryFollowsTheLegalForm(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$this->setLegalCategory(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			$this->assertFalse($this->isRefused('108', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une entreprise individuelle saisit au compte de l\'exploitant');

			foreach(['101', '455'] as $account) {
				$this->assertEquals($isCashReceipts, $this->isRefused($account, CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une entreprise individuelle en '.$account);
			}

			$this->setLegalCategory(self::LEGAL_CATEGORY_SARL);

			$this->assertEquals($isCashReceipts, $this->isRefused('108', CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une société au compte de l\'exploitant');

			foreach(['101', '455'] as $account) {
				$this->assertFalse($this->isRefused($account, CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une société en '.$account);
			}

		});

	}

	/**
	 * La règle de TVA d'une saisie à la main suit le sens de la ligne (`CashReceiptsBookLib::VAT_RULES`), comme
	 * la liste du formulaire.
	 */
	public function testEachRegimeTheEntryVatRuleFollowsTheDirection(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isRefusable = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$this->assertEquals($isRefusable, $this->isVatRuleRefused(Operation::CREDIT, Operation::VAT_STD_DEDUCTIBLE, CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une recette en TVA déductible');
			$this->assertEquals($isRefusable, $this->isVatRuleRefused(Operation::DEBIT, Operation::VAT_HCA, CashReceiptsBookLib::FROM_BANK), $regime.' : une dépense en livraison à soi-même, depuis la banque');

			$this->assertFalse($this->isVatRuleRefused(Operation::CREDIT, Operation::VAT_STD_COLLECTED, CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une recette en TVA collectée');
			$this->assertFalse($this->isVatRuleRefused(Operation::DEBIT, Operation::VAT_STD_DEDUCTIBLE, CashReceiptsBookLib::FROM_JOURNAL), $regime.' : une dépense en TVA déductible');

			$this->assertFalse($this->isVatRuleRefused(Operation::CREDIT, Operation::VAT_STD_DEDUCTIBLE, NULL), $regime.' : ce que le produit écrit lui-même passe');
			$this->assertFalse($this->isVatRuleRefused(Operation::CREDIT, Operation::VAT_STD_DEDUCTIBLE, CashReceiptsBookLib::FROM_JOURNAL, Operation::VAT_STD_DEDUCTIBLE), $regime.' : une ligne en base garde sa règle');

		});

		$this->assertTrue(AlertUi::getError('Operation::vatRule.cashReceipts', []) !== NULL, 'le refus a son message');

	}

	/**
	 * Par le chemin d'une opération bancaire (`doAllocate`, `bank/page/cashflow.p.php`, qui passe l'opération à
	 * `OperationLib::prepareOperations()` depuis la banque) : le virement interne s'y rapproche, un compte
	 * fournisseur non. Le sens de la ligne est celui de l'opération, que le formulaire poste sans le montrer
	 * (`$isTypeFromCashflow`, `OperationWriteUi`) : un sens contraire posté à la main déséquilibre le groupe
	 * contre la banque, qui le refuse.
	 */
	public function testEachRegimeTheBankPathKeepsToTheBook(): void {

		$this->assertEquals(Operation::CREDIT, \bank\Cashflow::CREDIT, 'le sens d\'une opération vaut celui d\'une écriture');
		$this->assertEquals(Operation::DEBIT, \bank\Cashflow::DEBIT, 'au débit aussi');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 30.00, 'Versement du décor bancaire');
			[$isRefused, $cOperation] = $this->allocate($eCashflow, '58');

			$this->assertFalse($isRefused, $regime.' : un virement interne se rapproche depuis la banque');

			$this->assertEquals(2, $cOperation->count(), $regime.' : la ligne s\'écrit avec sa contrepartie de banque');

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 30.00, 'Versement du décor bancaire');
			$fw = new \FailWatch();
			$this->allocate($eCashflow, '58', \bank\Cashflow::DEBIT);

			$this->assertTrue($fw->has('Operation::cashflow.unbalanced'), $regime.' : un sens contraire à celui de l\'opération est refusé');

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, 30.00, 'Paiement du décor bancaire');
			[$isRefused] = $this->allocate($eCashflow, '401');

			$this->assertEquals($isCashReceipts, $isRefused, $regime.' : un compte fournisseur rapproché depuis la banque');

		});

	}

	/**
	 * Alloue l'opération sur une ligne au compte donné, comme le formulaire de la banque la poste, dans le sens
	 * de l'opération sauf sens donné.
	 *
	 * @return array{0: bool, 1: \Collection}
	 */
	private function allocate(\bank\Cashflow $eCashflow, string $accountNumber, ?string $type = NULL): array {

		$eMethod = $this->getMethod();

		$_POST = [
			'journalCode' => $this->getJournalCode(($eCashflow['type'] === \bank\Cashflow::DEBIT) ? -1 : 1)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		$fw = new \FailWatch();
		$cOperation = new \Collection();

		// Un refus de la saisie sort par une FailAction, que la page rend sous le champ
		try {
			$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
				'financialYear' => $this->getFinancialYear()['id'],
				'cashflow' => $eCashflow['id'],
				'paymentMethod' => $eMethod['id'],
				'paymentDate' => $eCashflow['date'],
				'date' => [0 => $eCashflow['date']],
				'accountNumber' => [0 => $accountNumber],
				'accountLabel' => [0 => \account\AccountLabelLib::pad($accountNumber)],
				'description' => [0 => 'Rapprochement au livre (test)'],
				'document' => [0 => ''],
				'thirdParty' => [0 => ''],
				'type' => [0 => $type ?? $eCashflow['type']],
				'amount' => [0 => abs($eCashflow['amount'])],
				'vatRate' => [0 => '0'],
				'vatValue' => [0 => '0'],
			], 'create', $eCashflow, manualFrom: CashReceiptsBookLib::FROM_BANK);
		} catch(\FailAction) {
		}

		$_POST = [];

		return [$fw->has('Operation::accountNumber.cashReceipts'), $cOperation];

	}

	/** Une ligne en 401 comme le produit l'écrit lui-même, sans passer par la saisie. */
	private function createSupplierLine(): Operation {

		$eFinancialYear = $this->getFinancialYear();

		$id = OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '401',
			'accountLabel' => \account\AccountLabelLib::pad('401'),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Ligne fournisseur posée avant la saisie (test)',
			'type' => Operation::CREDIT,
			'amount' => 12.00,
		]);

		return OperationLib::getById($id);

	}

	private function isRefusedByEntry(string $accountNumber, Operation $eOperation): bool {

		$eFinancialYear = $this->getFinancialYear();

		$input = [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => $accountNumber],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($accountNumber)],
			'description' => [0 => 'Saisie au livre (test)'],
			'type' => [0 => Operation::CREDIT],
			'amount' => [0 => 12.00],
		];

		if($eOperation->notEmpty()) {
			$input['hash'] = $eOperation['hash'];
			$input['id'] = [0 => $eOperation['id']];
		}

		$fw = new \FailWatch();

		// Un refus de la saisie sort par une FailAction, que la page rend sous le champ
		try {
			OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, $eOperation->empty() ? 'create' : 'update', manualFrom: CashReceiptsBookLib::FROM_JOURNAL);
		} catch(\FailAction) {
		}

		return $fw->has('Operation::accountNumber.cashReceipts');

	}

	private function isRefused(string $accountNumber, ?string $manualFrom, ?string $accountNumberBefore = NULL): bool {

		$eFinancialYear = $this->getFinancialYear();

		$fw = new \FailWatch();

		$eOperation = new Operation([
			'manualFrom' => $manualFrom,
			'accountNumberBefore' => $accountNumberBefore,
		]);

		$eOperation->build(['financialYear', 'date', 'accountNumber'], [
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => $accountNumber,
		], new \PropertyList(origin: 'entry'));

		$this->assertTrue($fw->has('Operation::accountNumber.notExists') === FALSE, $accountNumber.' est au plan du décor');

		return $fw->has('Operation::accountNumber.cashReceipts');

	}

	private function isVatRuleRefused(string $type, string $vatRule, ?string $manualFrom, ?string $vatRuleBefore = NULL): bool {

		$eFinancialYear = $this->getFinancialYear();

		$fw = new \FailWatch();

		$eOperation = new Operation([
			'manualFrom' => $manualFrom,
			'accountNumberBefore' => NULL,
			'vatRuleBefore' => $vatRuleBefore,
		]);

		$eOperation->build(['financialYear', 'date', 'accountNumber', 'type', 'vatRule'], [
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '6063',
			'type' => $type,
			'vatRule' => $vatRule,
		], new \PropertyList(origin: 'entry'));

		return $fw->has('Operation::vatRule.cashReceipts');

	}

	private function setLegalCategory(int $legalCategory): void {

		// Sans build() : la forme juridique se lit au répertoire des entreprises, le cas ne lit que la saisie
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['legalCategory' => $legalCategory]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		// Sans build() : l'assujettissement se choisit dans la configuration, le cas ne lit que la saisie
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
