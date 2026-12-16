<?php
namespace vat;

/**
 * Les périodes de TVA face à un changement de personne (VatLib::getPeriods()) : une frontière est le premier jour d'un
 * exercice tenu sous un autre SIREN que l'exercice qui le précède, les deux connus (FinancialYearLib::getPersonSiren()).
 * Aucune période ne la traverse. La dernière période de la personne qui cesse, coupée à la veille, se dépose dans les
 * trente jours au simplifié agricole (CGI 298 bis, IV) et au réel normal (CGI 287, 4), dans les soixante jours au réel
 * simplifié (CGI 287, 4), à compter de la date d'effet. Les périodes d'avant et celles de la nouvelle personne gardent
 * leur échéance ordinaire, et le jour limite d'une période se lit sur la personne qui la déclare.
 *
 * Les exercices sont montés en mémoire, comme dans AnnualCivilYear : les périodes d'un exercice dépendent de ses
 * voisins. La structure est celle du décor, son identité du jour posée en mémoire : un SIREN fictif, une initiale et un
 * code postal contraires à ceux de l'identité figée de la personne qui cesse, pour que le jour limite dise laquelle il
 * a lue. L'assujettissement se pose par le réglage du jour, l'historique étant vidé par AccountingTest.
 *
 * Lancement : dev/test package=vat file=DeclarantPeriods
 */
class DeclarantPeriodsTest extends \account\AccountingTest {

	/* SIREN fictifs, clé de Luhn juste : la personne qui cesse, la structure du jour, et un autre établissement du jour */
	const string SIRET_BEFORE = '00000002600017';
	const string SIRET_TODAY = '00000001800010';
	const string SIRET_TODAY_OTHER_NIC = '00000001800028';

	private bool $hasVatSaved;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		$this->hasVatSaved = $this->eStructure->conf()['hasVat'];

	}

	public function tearDown(): void {

		// Le réglage vit dans la mémoïsation de ConfigurationLib, que le rollback ne défait pas
		$this->eStructure->conf()['hasVat'] = $this->hasVatSaved;

		parent::tearDown();

	}

	/**
	 * La structure du jour : hors de Paris, initiale « A ». L'identité figée de la personne qui cesse est à Paris,
	 * initiale « Z » : le jour limite de la CA3 d'une entreprise individuelle passe du 16 au 17.
	 */
	private function structure(?string $siret = self::SIRET_TODAY): \structure\Structure {

		$eStructure = clone $this->eStructure;
		$eStructure['siret'] = $siret;
		$eStructure['legalName'] = 'Abeille du Val';
		$eStructure['legalPostcode'] = '63450';

		return $eStructure;

	}

	private function financialYear(int $id, string $startDate, string $endDate, string $vatSystem, string $vatFrequency, ?string $siret, int $legalCategory, string $accountingMode, ?bool $vatOptionFinancialYear = NULL, ?string $vatOptionDate = NULL): \financialYear\FinancialYear {

		$isFrozen = ($siret !== NULL);

		return new \financialYear\FinancialYear([
			'id' => $id,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => $isFrozen ? \financialYear\FinancialYear::CLOSE : \financialYear\FinancialYear::OPEN,
			'closeDate' => $isFrozen ? $endDate : NULL,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'vatSystem' => $vatSystem,
			'vatFrequency' => $vatFrequency,
			'vatOptionDate' => $vatOptionDate,
			'vatOptionFinancialYear' => $vatOptionFinancialYear,
			'legalCategory' => $legalCategory,
			// L'identité figée à la clôture, ou vide pour un exercice qui lit la structure du jour
			'siret' => $siret,
			'legalName' => $isFrozen ? 'Zébu des Prés' : NULL,
			'vatNumber' => NULL,
			'legalStreet1' => $isFrozen ? '1 rue des Prés' : NULL,
			'legalStreet2' => NULL,
			'legalPostcode' => $isFrozen ? '75011' : NULL,
			'legalCity' => $isFrozen ? 'Paris' : NULL,
			'legalCountry' => NULL,
			'legalEmail' => NULL,
		]);

	}

	private function collection(\financialYear\FinancialYear ...$financialYears): \Collection {

		$cFinancialYear = new \Collection();

		foreach($financialYears as $eFinancialYear) {
			$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;
		}

		return $cFinancialYear;

	}

	/**
	 * Les périodes de la structure, « from>to limite nature exercice » : la nature dit civile, exercice ou
	 * l'intercalaire, l'exercice celui auquel la période se rattache.
	 */
	private function periods(\structure\Structure $eStructure, \Collection $cFinancialYear): array {

		return array_map(
			fn(array $period) => $period['from'].'>'.$period['to'].' '.$period['limit'].' '.($period['intercalaire'] ?? ($period['isVatFinancialYear'] ? 'exercice' : 'civile')).' #'.$period['financialYear']['id'],
			VatLib::getAllPeriodForStructure($eStructure, $cFinancialYear)
		);

	}

	private function bounds(\structure\Structure $eStructure, \Collection $cFinancialYear): array {

		return array_map(
			fn(array $period) => $period['from'].'>'.$period['to'],
			VatLib::getAllPeriodForStructure($eStructure, $cFinancialYear)
		);

	}

	private function assertContainsAll(array $expected, array $actual, string $label): void {

		foreach($expected as $value) {
			$this->assertTrue(in_array($value, $actual, TRUE), $label.' : '.$value.' parmi '.implode(', ', $actual));
		}

	}

	private function assertContainsNone(array $unexpected, array $actual, string $label): void {

		foreach($unexpected as $value) {
			$this->assertFalse(in_array($value, $actual, TRUE), $label.' : jamais '.$value);
		}

	}

	/**
	 * Chaque cas se joue sous les quatre régimes : la tenue ne change rien aux périodes, et une structure non assujettie
	 * n'en a aucune, frontière ou pas.
	 */
	private function eachRegimeWithVat(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			$this->eStructure->conf()['hasVat'] = $hasVat;

			$scenario($accountingMode, $hasVat, $accountingMode.($hasVat ? ' assujettie' : ' non assujettie'));

		});

	}

	/**
	 * CA3 mensuelle au réel normal, frontière au 1er avril : les mois restent entiers, mars se dépose trente jours après
	 * la date d'effet, et le jour limite d'un mois de l'entreprise individuelle se lit sur son identité figée.
	 */
	public function testMonthlyBoundaryOnTheFirstOfAMonth(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-01-01', '2026-03-31', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::MONTHLY, self::SIRET_BEFORE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
				$this->financialYear(2, '2026-04-01', '2026-12-31', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::MONTHLY, NULL, \structure\StructureSetting::CATEGORIE_GAEC, $accountingMode),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période');
				return;
			}

			$this->assertContainsAll([
				'2026-02-01>2026-02-28 2026-03-17 civile #1',
				'2026-03-01>2026-03-31 2026-05-01 civile #1',
				'2026-04-01>2026-04-30 2026-05-21 civile #2',
			], $periods, $label);

			$this->assertContainsNone([
				'2026-02-01>2026-02-28 2026-03-16 civile #1',
				'2026-03-01>2026-03-31 2026-04-17 civile #1',
			], $periods, $label.' : ni le jour de la structure du jour, ni l\'échéance ordinaire de la dernière période');

		});

	}

	/**
	 * CA3 trimestrielle au réel normal, frontière au 15 février : le premier trimestre se coupe à la veille, chaque
	 * morceau rattaché à l'exercice de sa personne.
	 */
	public function testQuarterCutInTheMiddle(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-01-01', '2026-02-14', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY, self::SIRET_BEFORE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
				$this->financialYear(2, '2026-02-15', '2026-12-31', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY, NULL, \structure\StructureSetting::CATEGORIE_GAEC, $accountingMode),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période');
				return;
			}

			$this->assertContainsAll([
				'2025-10-01>2025-12-31 2026-01-17 civile #1',
				'2026-01-01>2026-02-14 2026-03-17 civile #1',
				'2026-02-15>2026-03-31 2026-04-21 civile #2',
				'2026-04-01>2026-06-30 2026-07-21 civile #2',
			], $periods, $label);

			$this->assertContainsNone(['2026-01-01>2026-03-31'], $this->bounds($this->structure(), $cFinancialYear), $label.' : le trimestre ne traverse pas la frontière');

			$eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($this->structure(), $cFinancialYear[1]);
			$this->assertEquals(self::SIRET_BEFORE, $eStructureDeclarant['siret'], $label.' : le morceau d\'avant se déclare sous le SIRET figé');
			$this->assertTrue(\financialYear\FinancialYearLib::getDeclarant($this->structure(), $cFinancialYear[2])['siret'] === self::SIRET_TODAY, $label.' : le morceau d\'après sous celui du jour');

		});

	}

	/**
	 * Au simplifié agricole, CA12 sur l'année civile : l'année se coupe à la frontière, la part de l'entreprise
	 * individuelle se dépose dans les trente jours, celle du GAEC en mai. Vers un GAEC sous option, la part de
	 * l'entreprise individuelle n'est pas une intercalaire, et depuis une entreprise individuelle sous option, la part
	 * du GAEC non plus.
	 */
	public function testAgriculturalAnnualWithoutIntercalary(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$agricultural = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
			$annually = \financialYear\FinancialYear::ANNUALLY;
			$ei = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
			$gaec = \structure\StructureSetting::CATEGORIE_GAEC;

			// Civile des deux côtés
			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-07-01', '2026-06-30', $agricultural, $annually, self::SIRET_BEFORE, $ei, $accountingMode, vatOptionFinancialYear: FALSE),
				$this->financialYear(2, '2026-07-01', '2027-06-30', $agricultural, $annually, NULL, $gaec, $accountingMode, vatOptionFinancialYear: FALSE),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période');
				return;
			}

			$this->assertContainsAll([
				'2026-01-01>2026-06-30 2026-07-31 civile #1',
				'2026-07-01>2026-12-31 2027-05-04 civile #2',
			], $periods, $label.', civile');

			// Vers un GAEC sous option
			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-01-01', '2025-12-31', $agricultural, $annually, self::SIRET_BEFORE, $ei, $accountingMode, vatOptionFinancialYear: FALSE),
				$this->financialYear(2, '2026-01-01', '2026-06-30', $agricultural, $annually, self::SIRET_BEFORE, $ei, $accountingMode, vatOptionFinancialYear: FALSE),
				$this->financialYear(3, '2026-07-01', '2027-06-30', $agricultural, $annually, NULL, $gaec, $accountingMode, vatOptionFinancialYear: TRUE),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			$this->assertContainsAll([
				'2025-01-01>2025-12-31 2026-05-05 civile #1',
				'2026-01-01>2026-06-30 2026-07-31 civile #2',
				'2026-07-01>2027-06-30 2027-11-05 exercice #3',
			], $periods, $label.', vers un GAEC sous option');

			$this->assertContainsNone(['2026-01-01>2026-06-30 2026-11-05 before #2'], $periods, $label.', vers un GAEC sous option : pas d\'intercalaire');

			// Depuis une entreprise individuelle sous option : sa CA 12 AE porte la cessation
			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-07-01', '2026-06-30', $agricultural, $annually, self::SIRET_BEFORE, $ei, $accountingMode, vatOptionFinancialYear: TRUE),
				$this->financialYear(2, '2026-07-01', '2027-06-30', $agricultural, $annually, NULL, $gaec, $accountingMode, vatOptionFinancialYear: FALSE),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			$this->assertContainsAll([
				'2025-07-01>2026-06-30 2026-07-31 exercice #1',
				'2026-07-01>2026-12-31 2027-05-04 civile #2',
			], $periods, $label.', depuis une entreprise individuelle sous option');

			$this->assertContainsNone([
				'2025-07-01>2026-06-30 2026-11-05 exercice #1',
				'2026-07-01>2026-12-31 2027-05-04 after #2',
			], $periods, $label.', depuis une entreprise individuelle sous option : ni l\'échéance ordinaire, ni d\'intercalaire');

		});

	}

	/**
	 * Au réel simplifié, le 3517-S suit l'exercice : celui de l'entreprise individuelle qui cesse se dépose dans les
	 * soixante jours, et non dans les trois mois de la clôture. Celui d'avant et celui du GAEC gardent les trois mois.
	 */
	public function testSimplifiedOnTheFinancialYear(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$simplified = \financialYear\FinancialYear::REEL_SIMPLIFIE;
			$annually = \financialYear\FinancialYear::ANNUALLY;

			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2024-07-01', '2025-06-30', $simplified, $annually, self::SIRET_BEFORE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
				$this->financialYear(2, '2025-07-01', '2026-06-30', $simplified, $annually, self::SIRET_BEFORE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
				$this->financialYear(3, '2026-07-01', '2027-06-30', $simplified, $annually, NULL, \structure\StructureSetting::CATEGORIE_GAEC, $accountingMode),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période');
				return;
			}

			$this->assertContainsAll([
				'2024-07-01>2025-06-30 2025-09-30 civile #1',
				'2025-07-01>2026-06-30 2026-08-30 civile #2',
				'2026-07-01>2027-06-30 2027-09-30 civile #3',
			], $periods, $label);

		});

	}

	/**
	 * Un GAEC au mensuel agricole qui opte dans l'année de la frontière : sa récapitulative part de la frontière, jamais
	 * du 1er janvier, et la part de l'entreprise individuelle reste une annuelle coupée à la veille.
	 */
	public function testMonthlyAgriculturalRecapStartsAtTheBoundary(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$cFinancialYear = $this->collection(
				$this->financialYear(1, '2025-01-01', '2026-03-31', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY, self::SIRET_BEFORE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode, vatOptionFinancialYear: FALSE),
				$this->financialYear(2, '2026-04-01', '2026-12-31', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::MONTHLY, NULL, \structure\StructureSetting::CATEGORIE_GAEC, $accountingMode, vatOptionDate: '2026-04-20'),
			);

			$periods = $this->periods($this->structure(), $cFinancialYear);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période');
				return;
			}

			$this->assertContainsAll([
				'2025-01-01>2025-12-31 2026-05-05 civile #1',
				'2026-01-01>2026-03-31 2026-05-01 civile #1',
				'2026-04-01>2026-04-30 2026-05-21 civile #2',
				'2026-05-01>2026-05-31 2026-06-21 civile #2',
			], $periods, $label);

			$this->assertContainsNone(['2026-01-01>2026-04-30'], $this->bounds($this->structure(), $cFinancialYear), $label.' : la récapitulative ne remonte pas avant la frontière');

		});

	}

	/**
	 * Sans deux SIREN connus et différents, pas de frontière : la structure du jour sans SIRET, deux exercices qui lisent
	 * la structure du jour, un autre établissement du même SIREN. Le trimestre reste entier.
	 */
	public function testNoBoundaryWithoutTwoKnownSirens(): void {

		$this->eachRegimeWithVat(function(string $accountingMode, bool $hasVat, string $label) {

			$cases = [
				'structure du jour sans SIRET' => [self::SIRET_BEFORE, NULL, NULL],
				'aucune identité figée' => [NULL, NULL, self::SIRET_TODAY],
				'même SIREN, autre établissement' => [self::SIRET_TODAY_OTHER_NIC, NULL, self::SIRET_TODAY],
			];

			foreach($cases as $case => [$siretBefore, $siretAfter, $siretToday]) {

				$cFinancialYear = $this->collection(
					$this->financialYear(1, '2025-01-01', '2026-02-14', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY, $siretBefore, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
					$this->financialYear(2, '2026-02-15', '2026-12-31', \financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY, $siretAfter, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $accountingMode),
				);

				$bounds = $this->bounds($this->structure($siretToday), $cFinancialYear);

				if($hasVat === FALSE) {
					$this->assertEquals([], $bounds, $label.', '.$case.' : aucune période');
					continue;
				}

				$this->assertContainsAll(['2026-01-01>2026-03-31'], $bounds, $label.', '.$case);
				$this->assertContainsNone(['2026-01-01>2026-02-14'], $bounds, $label.', '.$case.' : pas de coupe');

			}

		});

	}

}
?>
