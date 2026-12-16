<?php
namespace financialYear;

/**
 * La création silencieuse de l'exercice au livre des recettes :
 * FinancialYearLib::createCashReceiptsYear().
 *
 * Ce que le test protège : au micro, les recettes s'entendent de l'année civile (CGI art. 64 bis),
 * l'onboarding ne demande donc aucune date. Deux exigences en découlent, et ce sont elles qui sont
 * vérifiées ici : les dates posées couvrent exactement l'année civile, et un second appel ne
 * fabrique pas de doublon. Le second point n'est pas théorique : un retour en arrière dans le
 * parcours rejoue l'étape, et `build()` refuserait alors la période pour chevauchement.
 *
 * Période 1900 pour la création, comme FinancialYearApi : elle ne chevauche aucun exercice réel de
 * la structure de référence.
 *
 * Lancement : dev/test package=financialYear file=CashReceiptsYear
 */
class CashReceiptsYearTest extends \account\AccountingTest {

	/** Entrepreneur individuel : la forme juridique que l'onboarding aura recueillie à son étape 1. */
	const LEGAL_CATEGORY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	private function countFinancialYears(): int {

		return FinancialYear::model()->count();

	}

	public function testCreatesCalendarYear(): void {

		$before = $this->countFinancialYears();

		$eFinancialYear = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '1900-06-15');

		$this->assertTrue($eFinancialYear->notEmpty(), 'un exercice est rendu');
		$this->assertEquals('1900-01-01', $eFinancialYear['startDate'], 'démarre au 1er janvier');
		$this->assertEquals('1900-12-31', $eFinancialYear['endDate'], 'finit au 31 décembre');
		$this->assertEquals($before + 1, $this->countFinancialYears(), 'un seul exercice créé');

	}

	/**
	 * Les quatre valeurs que l'utilisateur n'a pas eu à donner. Le type est forcé par
	 * accountingType.cashReceipts dès que le mode est CASH_RECEIPTS : le test le constate plutôt que de le
	 * supposer, la règle vivant ailleurs.
	 */
	public function testPosesCashReceiptsValues(): void {

		$eFinancialYear = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '1901-03-01');

		$this->assertEquals(FinancialYear::CASH_RECEIPTS, $eFinancialYear['accountingMode'], 'livre des recettes');
		$this->assertEquals(FinancialYear::CASH, $eFinancialYear['accountingType'], 'trésorerie');
		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'micro-BA');
		$this->assertEquals(FinancialYear::AGRICULTURAL, $eFinancialYear['plan'], 'plan agricole');
		$this->assertTrue($eFinancialYear->isCashReceipts(), 'reconnu comme livre des recettes');

	}

	/**
	 * L'exercice créé est visible dans la foulée.
	 *
	 * Les trois lectures mémoïsées du Lib rendaient l'état d'avant la création, chacune pour la durée
	 * de la requête : l'onboarding aurait créé l'exercice puis ne l'aurait pas trouvé pour enchaîner
	 * sur l'étape suivante. C'est `create()` qui oublie, donc tous les appelants en profitent.
	 */
	public function testNewYearIsVisibleAfterCreation(): void {

		FinancialYearLib::getAll();
		FinancialYearLib::getLastFinancialYear();

		$eFinancialYear = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '2100-06-15');

		$this->assertTrue(FinancialYearLib::getAll()->offsetExists($eFinancialYear['id']), 'getAll() le voit');
		$this->assertEquals($eFinancialYear['id'], FinancialYearLib::getLastFinancialYear()['id'], 'getLastFinancialYear() le voit');

	}

	/**
	 * Le régime voyage, et le plan comptable le suit : `create()` force le plan général en
	 * micro-entreprise, et il ne se modifie plus une fois l'exercice créé.
	 */
	public function testMicroEntrepriseGetsGeneralPlan(): void {

		$eFinancialYear = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '1903-05-01', FinancialYear::MICRO_ENTREPRISE);

		$this->assertEquals(FinancialYear::MICRO_ENTREPRISE, $eFinancialYear['taxSystem'], 'régime transmis');
		$this->assertEquals(FinancialYear::GENERAL, $eFinancialYear['plan'], 'plan général et non agricole');

	}

	/**
	 * Le second appel rend le premier exercice au lieu d'en créer un autre. Sans cette garantie,
	 * build() refuserait la période et l'onboarding échouerait sur un simple retour en arrière.
	 */
	public function testIsIdempotent(): void {

		$eFirst = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '1902-01-01');

		$between = $this->countFinancialYears();

		$eSecond = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, '1902-11-30');

		$this->assertEquals($eFirst['id'], $eSecond['id'], 'le même exercice est rendu');
		$this->assertEquals($between, $this->countFinancialYears(), 'aucun exercice supplémentaire');

	}

	/**
	 * Un exercice déjà là, quel que soit son mode, occupe son année : la méthode le rend sans rien
	 * créer ni rien modifier. C'est le cas d'une structure qui active la comptabilité alors qu'elle
	 * a déjà un exercice, et il ne doit pas se transformer en livre des recettes au passage.
	 */
	public function testKeepsExistingFinancialYear(): void {

		$eExisting = FinancialYearLib::getAll()->first();

		if($eExisting === NULL) {
			$this->assertFail('la structure de référence doit porter au moins un exercice');
			return;
		}

		$before = $this->countFinancialYears();

		$eFinancialYear = FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY, $eExisting['startDate']);

		$this->assertEquals($eExisting['id'], $eFinancialYear['id'], 'exercice existant rendu');
		$this->assertEquals($eExisting['accountingMode'], $eFinancialYear['accountingMode'], 'son mode est intact');
		$this->assertEquals($before, $this->countFinancialYears(), 'aucune création');

	}

}
