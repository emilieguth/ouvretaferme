<?php
namespace financialYear;

/**
 * Au micro-BA sans activité annexe, la carte du seuil ouvre la saisie d'une année absente, recettes agricoles
 * seules (décidé le 2026-11-09) : `Income::acceptWrite()` s'ouvre par `IncomeLib::isAgriculturalWritable()`, et
 * `IncomeLib::getCategories()` reste la seule borne qui écarte une catégorie annexe postée à la main, la route
 * ne parcourant que les catégories qu'elle propose.
 *
 * La page est exécutée pour de vrai (\Page::execute), comme `ReopenRoute.t.php`, sur le décor F1 : tous ses
 * exercices passent au micro-BA dans la transaction, pour qu'aucun autre seuil n'ouvre la saisie à sa place,
 * et sa case « activité annexe » est retirée en mémoire par `setUp()` et rendue par `tearDown()`.
 *
 * Lancement : dev/test package=financialYear file=IncomeMicroBa
 */
class IncomeMicroBaTest extends \account\AccountingTest {

	private const YEAR = 2023;

	private bool $hasAncillaryActivitySaved;

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(\account\Configuration::class);

		$this->hasAncillaryActivitySaved = $eConfiguration['hasAncillaryActivity'];
		$eConfiguration['hasAncillaryActivity'] = FALSE;

		foreach(FinancialYearLib::getAll() as $eFinancialYear) {
			// Sans build() : le régime d'un exercice qui porte des écritures ne se change pas par le formulaire, et le
			// test ne veut que l'état « tout au micro-BA »
			FinancialYear::model()->update($eFinancialYear, ['taxSystem' => FinancialYear::MICRO_BA]);
		}

		FinancialYearLib::deleteCache($this->eStructure);

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()->conf(\account\Configuration::class)['hasAncillaryActivity'] = $this->hasAncillaryActivitySaved;
		FinancialYearLib::deleteCache($this->eStructure);

		parent::tearDown();

	}

	public function testTheFixtureIsMicroBaWithoutAncillary(): void {

		$this->assertFalse(\account\Account::isAncillaryWritable(), 'la porte de l\'activité annexe est fermée');
		$this->assertEquals([FinancialYear::MICRO_BA], array_values(array_unique(FinancialYearLib::getAll()->getColumn('taxSystem'))), 'tous les exercices sont au micro-BA');
		$this->assertTrue(IncomeLib::isAgriculturalWritable(), 'le micro-BA ouvre la saisie agricole');
		$this->assertEquals([Income::AGRICULTURAL], IncomeLib::getCategories(new \Collection()), 'la seule catégorie proposée est agricole');

	}

	public function testAnAncillaryCategoryPostedWritesNothing(): void {

		$action = $this->runUpdate([
			'amountExcludingVat' => [Income::AGRICULTURAL => '40000', Income::COMMERCIAL_SALES => '9000'],
			'amountIncludingVat' => [Income::AGRICULTURAL => '42000', Income::COMMERCIAL_SALES => '10800'],
			'amountSubsidy' => [Income::AGRICULTURAL => ''],
			'amountTaxableIncludingVat' => [Income::COMMERCIAL_SALES => '10800'],
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'la saisie s\'enregistre');

		$cIncome = IncomeLib::getByYear(self::YEAR);

		$this->assertEquals([Income::AGRICULTURAL], $cIncome->getKeys(), 'seule la ligne agricole est écrite');
		$this->assertEquals(40000.0, $cIncome[Income::AGRICULTURAL]['amountExcludingVat'], 'au montant posté');

	}

	public function testAnAncillaryCategoryAloneWritesNothing(): void {

		$action = $this->runUpdate([
			'amountExcludingVat' => [Income::COMMERCIAL_SALES => '9000'],
			'amountIncludingVat' => [Income::COMMERCIAL_SALES => '10800'],
			'amountTaxableIncludingVat' => [Income::COMMERCIAL_SALES => '10800'],
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'la route ne lit pas la catégorie annexe et n\'a rien à refuser');
		$this->assertTrue(IncomeLib::getByYear(self::YEAR)->empty(), 'aucune ligne écrite');

	}

	/** La route `financialYear/income:doUpdate` sous l'administrateur de F1, sur l'année du test. */
	private function runUpdate(array $post): \Action {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		[$postBefore, $requestBefore] = [$_POST, $_REQUEST];
		$_POST = $post + ['year' => (string)self::YEAR];
		$_REQUEST = $_POST + ['structure' => (string)static::STRUCTURE];

		try {
			\Page::execute([['financialYear/income', 'doUpdate', [], NULL]], new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_POST, $_REQUEST] = [$postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		throw new \Exception('financialYear/income:doUpdate n\'a levé aucune action');

	}

}
?>
