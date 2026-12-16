<?php
namespace vat;

/**
 * La comptabilisation d'une déclaration dont l'exercice est clos : le virement de TVA de la clôture
 * (`\financialYear\ReconciliationLib::getVatEntryLines()`) a soldé les comptes de TVA, la liquidation
 * n'est donc pas reproposée. Seule reste la taxe sur le chiffre d'affaires des exploitants agricoles
 * (case 4220, CGI art. 302 bis MB), que la clôture n'écrit pas (décidé le 2026-11-20).
 *
 * Test auto-contenu : écrit ses pièces sur une date isolée, dans la transaction annulée de `AccountingTest`.
 *
 * Lancement : dev/test package=vat file=LiquidationAfterClosing
 */
class LiquidationAfterClosingTest extends \account\AccountingTest {

	const DATE = '2026-08-27'; // fenêtre isolée : aucune autre écriture ce jour-là

	private bool $ready = FALSE;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		$this->ready = (
			$this->findFinancialYearByYear('2026')->notEmpty() and
			\asset\AssetFixtureTest::getUserByStructure($this->eStructure)->notEmpty()
		);

	}

	public function setUp(): void {

		parent::setUp();

		if($this->ready) {
			\user\ConnectionLib::setOnline(\asset\AssetFixtureTest::getUserByStructure($this->eStructure));
		}

	}

	/**
	 * Le parcours des régimes : seule la comptabilité d'engagement assujettie comptabilise une
	 * déclaration (`Declaration::acceptAccount()`), mais la détection ne lit que l'exercice et doit
	 * rendre la même réponse dans les quatre cas.
	 */
	public function testTheClosingTransferReplacesTheLiquidation(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->writeSale($eFinancialYear, 200.0);

		$before = $this->liquidate($eFinancialYear, adar: 0);

		$this->assertEquals(FALSE, $before['isLiquidatedByClosing'], 'sans virement de clôture, la liquidation se propose');
		$this->assertEquals(-200.0, $this->signed($before['cOperation'])[\account\AccountSetting::VAT_DEBIT_CLASS] ?? NULL, 'les 200 € de TVA collectée vont au 44551');

		// Le virement de la clôture, comme l'écran l'enregistre : le 44571 soldé contre le 44551
		\financialYear\ReconciliationLib::writeEntry(
			$eFinancialYear,
			\financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_VAT, '44551000'),
			[
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44571'), 'accountLabel' => '44571000'], \journal\Operation::DEBIT, 200.0),
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44551'), 'accountLabel' => '44551000'], \journal\Operation::CREDIT, 200.0),
			],
			'Solde des comptes de TVA 2026'
		);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eFinancialYearRegime = clone $eFinancialYear;
			$eFinancialYearRegime['accountingMode'] = $accountingMode;

			$this->assertEquals(TRUE, VatLib::isLiquidatedByClosing(new Declaration(['financialYear' => $eFinancialYearRegime, 'accountedAt' => NULL])), $label.'le virement de clôture est reconnu');

		});

		$after = $this->liquidate($eFinancialYear, adar: 0);

		$this->assertEquals(TRUE, $after['isLiquidatedByClosing'], 'avec le virement de clôture, la déclaration le sait');
		$this->assertEquals(0, $after['cOperation']->count(), 'et ne repropose aucune écriture');
		$this->assertEquals([], $after['rateTaxUndeclared'], 'ni de refus sur la ligne du taux, que la clôture a soldée');

		// Le virement de 2026 ne dit rien d'une déclaration de 2025
		$this->assertEquals(FALSE, VatLib::isLiquidatedByClosing(new Declaration(['financialYear' => $this->financialYearByYear('2025'), 'accountedAt' => NULL])), 'le virement d\'un autre exercice ne compte pas');

		// 90 € de forfait et 0,19 % de la base (CGI art. 302 bis MB) : la clôture ne les écrit pas
		$withAdar = $this->liquidate($eFinancialYear, adar: 92);

		$this->assertEquals([
			\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS => 92.0,
			\account\AccountSetting::VAT_DEBIT_CLASS => -92.0,
		], $this->signed($withAdar['cOperation']), 'la taxe reste proposée, seule, charge contre 44551');

	}

	/** La comptabilisation refuse quand la clôture a tout passé et qu'il ne reste rien à écrire. */
	public function testNothingLeftIsRefused(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		\financialYear\ReconciliationLib::writeEntry(
			$eFinancialYear,
			\financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_VAT, '44551000'),
			[
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44571'), 'accountLabel' => '44571000'], \journal\Operation::DEBIT, 10.0),
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44551'), 'accountLabel' => '44551000'], \journal\Operation::CREDIT, 10.0),
			],
			'Solde des comptes de TVA 2026'
		);

		$eDeclaration = $this->declaration($eFinancialYear, adar: 0);

		$fw = new \FailWatch();
		$caught = NULL;

		try {
			VatLib::createOperations($this->eStructure, $eDeclaration, $eFinancialYear);
		} catch(\FailAction $e) {
			$caught = $e;
		}

		$fails = array_column($fw->get(), 1);

		$this->assertTrue($caught !== NULL, 'la comptabilisation est refusée');
		$this->assertTrue(in_array('Vat::createOperations.liquidatedByClosing', $fails), 'par la clôture qui a tout passé : '.implode(', ', $fails));
		$this->assertEquals(Declaration::DECLARED, $eDeclaration['status'], 'la déclaration n\'est pas comptabilisée sans écriture');

	}

	/**
	 * Comptabilisée avant le virement, la déclaration a écrit sa liquidation et la garde, même quand la clôture
	 * réenregistre ensuite son virement, ce qui en recrée les écritures.
	 */
	public function testAccountedBeforeTheTransferKeepsItsLiquidation(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->writeSale($eFinancialYear, 200.0);

		$eDeclaration = $this->accountDeclaration($eFinancialYear, adar: 0);

		$this->writeTransfer($eFinancialYear, 200.0);
		$this->assertEquals(FALSE, VatLib::isLiquidatedByClosing($eDeclaration), 'comptabilisée avant le virement, elle garde sa liquidation');

		$this->writeTransfer($eFinancialYear, 200.0);
		$this->assertEquals(FALSE, VatLib::isLiquidatedByClosing($eDeclaration), 'et la garde quand la clôture réenregistre le virement');
		$this->assertEquals(-200.0, $this->signed(VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'])[\account\AccountSetting::VAT_DEBIT_CLASS] ?? NULL, 'ses écritures proposées restent la liquidation');

	}

	/**
	 * Comptabilisée après le virement, la déclaration n'a écrit que la taxe, et le reste quand la clôture réenregistre
	 * ensuite son virement.
	 */
	public function testAccountedAfterTheTransferKeepsTheTaxOnly(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->writeSale($eFinancialYear, 200.0);
		$this->writeTransfer($eFinancialYear, 200.0);

		$eDeclaration = $this->accountDeclaration($eFinancialYear, adar: 92);

		$this->assertEquals(TRUE, VatLib::isLiquidatedByClosing($eDeclaration), 'comptabilisée après le virement, elle est reprise par la clôture');

		$this->writeTransfer($eFinancialYear, 200.0);
		$this->assertEquals(TRUE, VatLib::isLiquidatedByClosing($eDeclaration), 'et le reste quand la clôture réenregistre le virement');
		$this->assertEquals([
			\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS => 92.0,
			\account\AccountSetting::VAT_DEBIT_CLASS => -92.0,
		], $this->signed(VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation']), 'ses écritures proposées sont la taxe seule');

	}

	/**
	 * Indiquée comptabilisée à la main, la déclaration n'a rien écrit et garde sa liquidation, même quand une pièce
	 * qu'elle a prise ne porte que la taxe et le 44551, comme la taxe que l'utilisateur a saisie lui-même.
	 */
	public function testAccountedByHandKeepsItsLiquidation(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->writeSale($eFinancialYear, 200.0);

		$eDeclaration = $this->declaration($eFinancialYear, adar: 0);
		$eDeclaration['limit'] = self::DATE;
		$eDeclaration['status'] = Declaration::ACCOUNTED;
		$eDeclaration['accountedAt'] = self::DATE.' 12:00:00';
		$eDeclaration['accountedWithOperations'] = FALSE;
		// Sans build() : le décor est une déclaration déjà comptabilisée à la main, statut et date que seule la page pose
		// (DeclarationLib::update()) ; build() n'y vérifierait que la saisie d'un formulaire, que ce décor n'a pas
		Declaration::model()->insert($eDeclaration);

		$values = [
			'financialYear' => $eFinancialYear['id'],
			'date' => self::DATE,
			'description' => 'Taxe ADAR saisie à la main',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
			'vatRate' => 0.0,
			'amount' => 50.0,
		];

		foreach([
			\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS => \journal\Operation::DEBIT,
			\account\AccountSetting::VAT_DEBIT_CLASS => \journal\Operation::CREDIT,
		] as $class => $type) {
			\journal\OperationLib::createFromValues($values + [
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'type' => $type,
			]);
		}

		// Comme le rattachement au dépôt (OperationLib::attachToVatDeclaration()), que createFromValues() ne pose pas ;
		// sans build(), qui ne porte pas vatDeclaration : seul le dépôt rattache, par une écriture de masse comme celle-ci
		\journal\Operation::model()
			->whereHash($values['hash'])
			->update(['vatDeclaration' => $eDeclaration['id']]);

		$this->writeTransfer($eFinancialYear, 200.0);

		$eDeclarationAccounted = DeclarationLib::getById($eDeclaration['id']);
		$eDeclarationAccounted['financialYear'] = $eDeclaration['financialYear'];

		$this->assertEquals(1, \journal\Operation::model()->whereVatDeclaration($eDeclarationAccounted)->whereAccountNumber(\account\AccountSetting::VAT_DEBIT_CLASS)->count(), 'la pièce du 44551 est rattachée à la déclaration');
		$this->assertEquals(FALSE, VatLib::isLiquidatedByClosing($eDeclarationAccounted), 'comptabilisée à la main, elle garde sa liquidation');

	}

	/**
	 * La marque posée par la comptabilisation : elle dit ce qui a été écrit.
	 */
	public function testTheAccountingRecordsWhatItWrote(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->writeSale($eFinancialYear, 200.0);

		$this->assertEquals(FALSE, $this->accountDeclaration($eFinancialYear, adar: 0)['liquidatedByClosing'], 'comptabilisée avant le virement, la liquidation est écrite');

	}

	/** Une déclaration néant, sans clôture : rien à écrire, mais pas le refus de la clôture. */
	public function testNothingWithoutClosingIsNotRefusedByClosing(): void {

		if($this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');
		$eDeclaration = $this->declaration($eFinancialYear, adar: 0);

		$this->assertEquals(0, VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation']->count(), 'une déclaration néant ne propose aucune écriture');

		// Une déclaration en base, que la comptabilisation sans écriture met à jour dans la transaction du test. Sans
		// build() : le décor est une déclaration déjà déposée, dont les cases viennent du calcul et non d'une saisie à valider
		$eDeclaration['limit'] = self::DATE;
		Declaration::model()->insert($eDeclaration);

		$fw = new \FailWatch();

		try {
			VatLib::createOperations($this->eStructure, $eDeclaration, $eFinancialYear);
		} catch(\FailAction) {
		}

		$this->assertFalse(in_array('Vat::createOperations.liquidatedByClosing', array_column($fw->get(), 1)), 'sans clôture, le refus de la clôture ne part pas');

	}

	private function declaration(\financialYear\FinancialYear $eFinancialYear, int $adar): Declaration {

		$eFinancialYear = clone $eFinancialYear;
		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::ACCOUNTING;
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::QUARTERLY;

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => [],
			'status' => Declaration::DECLARED,
			'accountedAt' => NULL,
			'accountedWithOperations' => NULL,
			'financialYear' => $eFinancialYear,
		]);

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);
		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $search, precision: 2, eDeclaration: $eDeclaration);
		$eDeclaration['data']['4220'] = $adar;

		return $eDeclaration;

	}

	/** La déclaration enregistrée puis comptabilisée par ses écritures, relue comme la page la lit. */
	private function accountDeclaration(\financialYear\FinancialYear $eFinancialYear, int $adar): Declaration {

		$eDeclaration = $this->declaration($eFinancialYear, $adar);
		$eDeclaration['limit'] = self::DATE;
		// Sans build() : le décor est une déclaration déjà déposée, dont les cases viennent du calcul et non d'une saisie à valider
		Declaration::model()->insert($eDeclaration);

		VatLib::createOperations($this->eStructure, $eDeclaration, $eFinancialYear);

		$eDeclarationAccounted = DeclarationLib::getById($eDeclaration['id']);
		$eDeclarationAccounted['financialYear'] = $eDeclaration['financialYear'];

		$this->assertEquals(TRUE, $eDeclarationAccounted['accountedWithOperations'], 'la déclaration est comptabilisée par ses écritures');

		return $eDeclarationAccounted;

	}

	/** Le virement de la clôture, comme l'écran l'enregistre : le 44571 soldé contre le 44551. */
	private function writeTransfer(\financialYear\FinancialYear $eFinancialYear, float $amount): void {

		\financialYear\ReconciliationLib::writeEntry(
			$eFinancialYear,
			\financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_VAT, '44551000'),
			[
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44571'), 'accountLabel' => '44571000'], \journal\Operation::DEBIT, $amount),
				\financialYear\ReconciliationLib::line(['eAccount' => $this->account('44551'), 'accountLabel' => '44551000'], \journal\Operation::CREDIT, $amount),
			],
			'Solde des comptes de TVA 2026'
		);

	}

	private function liquidate(\financialYear\FinancialYear $eFinancialYear, int $adar): array {
		return VatLib::generateOperationsFromDeclaration($this->eStructure, $this->declaration($eFinancialYear, $adar));
	}

	/** Une vente de 1 000 € HT à 20 %, réglée au comptant. */
	private function writeSale(\financialYear\FinancialYear $eFinancialYear, float $tax): void {

		$values = [
			'financialYear' => $eFinancialYear['id'],
			'date' => self::DATE,
			'description' => 'Vente à 20 %',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
		];

		$eOperationSale = \journal\OperationLib::createFromValues($values + [
			'accountNumber' => '7011',
			'accountLabel' => \account\AccountLabelLib::pad('7011'),
			'amount' => 1000.0,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			'amount' => $tax,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
			'operation' => $eOperationSale['id'],
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'amount' => round(1000.0 + $tax, 2),
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0.0,
		]);

	}

	private function account(string $class): \account\Account {
		return \account\Account::model()->select(\account\Account::getSelection())->whereClass($class)->get();
	}

	/** Le solde signé de chaque compte de l'écriture, débit positif. */
	private function signed(\Collection $cOperation): array {

		$signed = [];

		foreach($cOperation as $eOperation) {
			$signed[$eOperation['accountNumber']] ??= 0.0;
			$signed[$eOperation['accountNumber']] += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
		}

		return array_map(fn(float $amount) => round($amount, 2), $signed);

	}

}
?>
