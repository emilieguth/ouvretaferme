<?php
namespace financialYear;

/**
 * Au livre des recettes, l'exercice se termine le 31 décembre de l'année où il commence : au micro,
 * les recettes s'entendent des sommes encaissées au cours de l'année civile (CGI art. 64 bis, I,
 * deuxième alinéa), et seule l'année de création peut commencer en cours d'année.
 *
 * `DatesUpdate` couvre le panneau quand il construit les dates. Ce test couvre les autres chemins
 * qui mènent au livre des recettes, fermés par la décision du 07/10/2026 (« ok pour tes
 * recommandations ») :
 * - la création, par le panneau, l'API ou le parcours ;
 * - le passage au livre des recettes quand les dates ne se construisent pas : un verrou (TVA,
 *   clôture, immobilisations, import FEC) les sort de la liste, l'étape 2 du parcours et l'API ne
 *   les envoient jamais. L'étape lit alors les dates enregistrées, et refuse sous
 *   `accountingMode.civilYear` quand elles restent modifiables, `accountingMode.civilYearLocked`
 *   quand un verrou les fige, pour ne conseiller que le geste possible.
 *
 * Un exercice déjà tenu au livre des recettes hors de l'année civile reste tel quel tant que ses
 * dates ne se construisent pas : on ne lui refuse pas une modification qui ne touche pas sa période.
 *
 * Les exercices du test sont posés à partir de 2051, loin de tout exercice réel de la structure de
 * référence, et la transaction du harnais les annule.
 *
 * Lancement : dev/test package=financialYear file=CashReceiptsCivilYear
 */
class CashReceiptsCivilYearTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		\structure\Structure::setConnected(\structure\StructureLib::getById(self::STRUCTURE));
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	public function tearDown(): void {

		parent::tearDown();

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un micro-BA sans écriture, dans la tenue voulue.
	 *
	 * Sans build() : le décor pose aussi des exercices que la règle refuse aujourd'hui (un livre des
	 * recettes décalé, tel que la base en porte encore), et c'est leur cas que le test éprouve.
	 */
	private function createFinancialYear(string $startDate, string $endDate, string $accountingMode = FinancialYear::ACCOUNTING): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => FinancialYear::OPEN,
			'taxSystem' => FinancialYear::MICRO_BA,
			'plan' => FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		FinancialYearLib::create($eFinancialYear);

		return $this->reload($eFinancialYear);

	}

	private function reload(FinancialYear $eFinancialYear): FinancialYear {

		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);
		$eFinancialYear['nOperation'] = 0;
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		return $eFinancialYear;

	}

	/** Le panneau sans les dates : la liste de getPropertiesUpdate(), qu'un verrou a privée des dates. */
	private function buildAccountingMode(FinancialYear $eFinancialYear, string $accountingMode): \FailWatch {

		$properties = (FinancialYearLib::getPropertiesUpdate())($eFinancialYear);

		$this->assertEquals(FALSE, in_array('startDate', $properties, TRUE), 'décor : les dates ne se construisent pas');
		$this->assertEquals(TRUE, in_array('accountingMode', $properties, TRUE), 'décor : la tenue se construit');

		$fw = new \FailWatch();

		$eFinancialYear->build($properties, [
			'taxSystem' => $eFinancialYear['taxSystem'],
			'incomeTax' => NULL,
			'legalCategory' => $eFinancialYear['legalCategory'],
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'plan' => $eFinancialYear['plan'],
		], new \PropertyList('update'));

		return $fw;

	}

	/** Le chemin du panneau de création, du parcours et de l'API : build() sur la liste de création. */
	private function initializeFirst(string $startDate, string $endDate, string $accountingMode): \FailWatch {

		$fw = new \FailWatch();

		try {

			FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $startDate,
				'endDate' => $endDate,
				'taxSystem' => FinancialYear::MICRO_BA,
				'accountingMode' => $accountingMode,
				'accountingType' => FinancialYear::CASH,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			], origin: 'onboarding');

		} catch(\FailAction) {
		}

		return $fw;

	}

	public function testCreationIsBounded(): void {

		$fw = $this->initializeFirst('2051-04-01', '2052-03-31', FinancialYear::CASH_RECEIPTS);
		$this->assertEquals(TRUE, $fw->has('FinancialYear::endDate.civilYear'), 'un livre des recettes à cheval sur deux années ne se crée pas, sous la date de fin');
		$this->assertTrue(FinancialYearLib::getByDate('2051-06-01')->empty(), 'rien n\'est créé');

		$fw = $this->initializeFirst('2053-01-01', '2053-06-30', FinancialYear::CASH_RECEIPTS);
		$this->assertEquals(TRUE, $fw->has('FinancialYear::endDate.civilYear'), 'ni un livre des recettes qui finit en cours d\'année');

		$fw = $this->initializeFirst('2055-03-01', '2055-12-31', FinancialYear::CASH_RECEIPTS);
		$this->assertEquals(TRUE, $fw->ok(), 'l\'année de création peut commencer en cours d\'année et finir le 31 décembre');
		$this->assertEquals(FinancialYear::CASH_RECEIPTS, FinancialYearLib::getByDate('2055-06-01')['accountingMode'] ?? NULL, 'et se crée au livre des recettes');

		$fw = $this->initializeFirst('2057-04-01', '2058-03-31', FinancialYear::ACCOUNTING);
		$this->assertEquals(TRUE, $fw->ok(), 'en comptabilité complète, l\'exercice décalé reste permis');

	}

	/** Chaque verrou sort les dates de la liste : la tenue, elle, se construit encore. */
	public function testLocksDoNotLetCashReceiptsIn(): void {

		$eFinancialYear = $this->createFinancialYear('2051-04-01', '2052-03-31');

		$eFinancialYear['vatOptionDate'] = '2051-04-01';
		$this->assertEquals(FinancialYear::DATES_LOCK_VAT, FinancialYearLib::getDatesLock($eFinancialYear), 'décor : verrou de la TVA');
		$this->assertEquals(['FinancialYear::accountingMode.civilYearLocked'], array_column($this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->get(), 1), 'verrou de la TVA : un seul refus, qui ne propose pas de modifier les dates');
		$eFinancialYear = $this->reload($eFinancialYear);

		$eFinancialYear['closeDate'] = '2052-05-15';
		$this->assertEquals(FinancialYear::DATES_LOCK_CLOSING, FinancialYearLib::getDatesLock($eFinancialYear), 'décor : verrou de la clôture');
		$this->assertEquals(['FinancialYear::accountingMode.civilYearLocked'], array_column($this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->get(), 1), 'verrou de la clôture : un seul refus, qui ne propose pas de modifier les dates');
		$eFinancialYear = $this->reload($eFinancialYear);

		// Décor sans build() ni AmortizationLib : getDatesLock() ne lit que l'existence d'une dotation sur l'exercice, la fiche qu'elle amortit n'y entre pas
		$eAmortization = new \asset\Amortization([
			'asset' => new \asset\Asset(['id' => 1]),
			'amount' => 100.0,
			'type' => \asset\Amortization::ECONOMIC,
			'date' => '2052-03-31',
			'financialYear' => $eFinancialYear,
		]);
		\asset\Amortization::model()->insert($eAmortization);

		$this->assertEquals(FinancialYear::DATES_LOCK_ASSET, FinancialYearLib::getDatesLock($eFinancialYear), 'décor : verrou des immobilisations');
		$this->assertEquals(['FinancialYear::accountingMode.civilYearLocked'], array_column($this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->get(), 1), 'verrou des immobilisations : un seul refus, qui ne propose pas de modifier les dates');
		\asset\Amortization::model()->delete($eAmortization);
		$eFinancialYear = $this->reload($eFinancialYear);

		// Décor sans build() : build() refuserait un import sans fichier analysé, le test ne pose que le statut que getDatesLock() lit
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'test.txt',
			'status' => Import::WAITING,
			'content' => '',
		]);
		Import::model()->insert($eImport);

		$this->assertEquals(FinancialYear::DATES_LOCK_IMPORT, FinancialYearLib::getDatesLock($eFinancialYear), 'décor : verrou de l\'import FEC');
		$this->assertEquals(['FinancialYear::accountingMode.civilYearLocked'], array_column($this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->get(), 1), 'verrou de l\'import FEC : un seul refus, qui ne propose pas de modifier les dates');

		$this->assertEquals(FinancialYear::ACCOUNTING, FinancialYearLib::getById($eFinancialYear['id'])['accountingMode'], 'la tenue enregistrée n\'a pas bougé');

	}

	/** Le verrou laisse passer ce qui ne mène pas au livre des recettes, et un exercice civil. */
	public function testLockedCivilYearCanSwitch(): void {

		$eFinancialYear = $this->createFinancialYear('2053-01-01', '2053-12-31');
		$eFinancialYear['closeDate'] = '2054-02-15';

		$this->assertEquals(TRUE, $this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->ok(), 'un exercice civil verrouillé passe au livre des recettes');

	}

	/** L'étape 2 du parcours ne construit jamais les dates (OnboardingLib::updateFinancialYear()). */
	public function testOnboardingStepTwoDoesNotLetCashReceiptsIn(): void {

		$eFinancialYear = $this->createFinancialYear('2051-04-01', '2052-03-31');

		$fw = new \FailWatch();

		// Le formulaire de l'étape 2 désactive le choix de la comptabilité au livre des recettes : accountingType n'est pas posté
		try {
			\company\OnboardingLib::updateFinancialYear($eFinancialYear, [
				'accountingMode' => FinancialYear::CASH_RECEIPTS,
			]);
		} catch(\FailAction) {
		}

		$this->assertEquals(TRUE, $fw->has('FinancialYear::accountingMode.civilYear'), 'l\'étape 2 refuse le livre des recettes sur un exercice décalé');
		$this->assertEquals(FALSE, $fw->has('FinancialYear::accountingType.check'), 'le refus de la tenue n\'entraîne pas celui de la comptabilité, masquée à l\'écran');
		$this->assertEquals(1, $fw->count(), 'un seul message pour un seul refus');
		$this->assertEquals(FinancialYear::ACCOUNTING, FinancialYearLib::getById($eFinancialYear['id'])['accountingMode'], 'la tenue enregistrée n\'a pas bougé');

		$eFinancialYearLocked = $this->createFinancialYear('2055-04-01', '2056-03-31');
		$eFinancialYearLocked['vatOptionDate'] = '2055-04-01';

		$fw = new \FailWatch();

		try {
			\company\OnboardingLib::updateFinancialYear($eFinancialYearLocked, [
				'accountingMode' => FinancialYear::CASH_RECEIPTS,
			]);
		} catch(\FailAction) {
		}

		$this->assertEquals(['FinancialYear::accountingMode.civilYearLocked'], array_column($fw->get(), 1), 'dates figées par la TVA : un seul refus, qui ne propose pas de modifier les dates');

		$eFinancialYear = $this->createFinancialYear('2053-01-01', '2053-12-31');

		\company\OnboardingLib::updateFinancialYear($eFinancialYear, [
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
		]);

		$this->assertEquals(FinancialYear::CASH_RECEIPTS, FinancialYearLib::getById($eFinancialYear['id'])['accountingMode'], 'sur une année civile, l\'étape 2 passe au livre des recettes');

	}

	/** Un livre des recettes décalé déjà en base n'est pas pris en otage d'une modification qui ne touche pas sa période. */
	public function testOffCalendarCashReceiptsStaysAsIs(): void {

		$eFinancialYear = $this->createFinancialYear('2051-04-01', '2052-03-31', FinancialYear::CASH_RECEIPTS);
		$eFinancialYear['closeDate'] = '2052-05-15';

		$this->assertEquals(TRUE, $this->buildAccountingMode($eFinancialYear, FinancialYear::CASH_RECEIPTS)->ok(), 'il garde sa tenue quand ses dates ne se construisent pas');

	}

}
