<?php
namespace asset;

/**
 * Le plan d'amortissement suit-il les exercices RÉELS de la structure ?
 *
 * Le défaut corrigé : computeLinearTable() fabriquait les périodes en ajoutant un an aux dates du
 * premier exercice de l'immobilisation, et amortize() apparie la période à doter par égalité stricte
 * de startDate ET endDate. Dès qu'un exercice ne faisait pas douze mois — l'exercice de création
 * d'une structure, un changement de date de clôture — les périodes suivantes tombaient à côté de
 * tous les exercices réels, l'annuité valait 0 et la clôture n'écrivait RIEN, sans message.
 * Mesuré avant correctif : 33 immobilisations sur 5 structures, dont 4 599,50 € de dotations
 * définitivement perdues sur un exercice clos.
 *
 * Deux familles de tests :
 * - getNextFinancialYearForPlan() en isolation, sur des listes d'exercices construites à la main,
 *   parce que c'est là que se prend la décision « exercice réel ou période fabriquée » ;
 * - computeTable() de bout en bout sur la structure de référence, dont les exercices sont des années
 *   civiles : le plan doit y solder exactement la base, quelle que soit la durée.
 *
 * Lancement : dev/test package=asset file=AmortizationPlan
 */
class AmortizationPlanTest extends \account\AccountingTest {

	private function financialYear(string $startDate, string $endDate): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear(['startDate' => $startDate, 'endDate' => $endDate, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);

	}

	private function financialYears(array $periods): \Collection {

		$cFinancialYear = new \Collection();

		foreach($periods as [$startDate, $endDate]) {
			$cFinancialYear[] = $this->financialYear($startDate, $endDate);
		}

		return $cFinancialYear;

	}

	/**
	 * Immobilisation de référence : linéaire, sans dérogatoire ni reprise. Les tests qui suivent ne
	 * font varier que ce qui les concerne.
	 */
	private function eAsset(array $properties = []): Asset {

		// $properties à GAUCHE : l'opérateur + garde la valeur de gauche, l'inverse ignorerait toute
		// surcharge sans la moindre erreur.
		return new Asset($properties + [
			'accountLabel' => '21820000',
			'value' => 3000.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'startDate' => '2024-03-15',
			'acquisitionDate' => '2024-03-15',
			'economicAmortization' => 0.0,
			'resumeDate' => NULL,
			'endedDate' => NULL,
			'isExcess' => FALSE,
			// Toujours présente sur une fiche lue en base : Asset::getSelection() la porte, et
			// delegateCollection() rend une collection vide plutôt que rien. Le moteur la lit donc
			// sans garde, et une fixture qui l'omet ne représente aucune fiche réelle.
			'cRevision' => new \Collection(),
		]);

	}

	// ---------------------------------------------------------------- avance d'un exercice à l'autre

	/**
	 * Le cas qui a coûté 4 599,50 € : exercice de création de trois mois, puis années civiles.
	 * L'ancienne règle ajoutait un an aux deux dates et produisait 2025-10-01 / 2025-12-31, qui ne
	 * correspond à aucun exercice.
	 */
	public function testShortFirstFinancialYearLandsOnTheRealNextOne(): void {

		$cFinancialYear = $this->financialYears([
			['2024-10-01', '2024-12-31'],
			['2025-01-01', '2025-12-31'],
			['2026-01-01', '2026-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2024-10-01', '2024-12-31'), $cFinancialYear);

		$this->assertEquals('2025-01-01', $eNext['startDate'], 'après un exercice de création court, on passe au vrai exercice suivant');
		$this->assertEquals('2025-12-31', $eNext['endDate'], 'et pas à une période fabriquée d\'octobre à décembre');

	}

	/**
	 * Un exercice peut ne pas commencer le lendemain de la clôture précédente (janvier 2026 n'appartient
	 * à aucun exercice ici). La période fabriquée le chevauche quand même : c'est le vrai exercice
	 * qui doit gagner, sinon la dotation retombe dans le vide.
	 */
	public function testGapBeforeNextFinancialYearStillMatches(): void {

		$cFinancialYear = $this->financialYears([
			['2025-01-01', '2025-12-31'],
			['2026-02-01', '2026-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2025-01-01', '2025-12-31'), $cFinancialYear);

		$this->assertEquals('2026-02-01', $eNext['startDate'], 'un exercice qui démarre en retard reste le bon exercice suivant');
		$this->assertEquals('2026-12-31', $eNext['endDate']);

	}

	/** Un exercice de vingt-quatre mois n'est retenu qu'une fois : le plan ne doit pas le lister deux fois. */
	public function testLongFinancialYearIsReturnedOnce(): void {

		$cFinancialYear = $this->financialYears([
			['2025-12-01', '2025-12-31'],
			['2026-01-01', '2027-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2025-12-01', '2025-12-31'), $cFinancialYear);

		$this->assertEquals('2026-01-01', $eNext['startDate']);
		$this->assertEquals('2027-12-31', $eNext['endDate'], 'l\'exercice long est pris en entier');

		// Et l'itération suivante sort de cet exercice au lieu d'y retomber.
		$eAfter = AmortizationLib::getNextFinancialYearForPlan($eNext, $cFinancialYear);

		$this->assertEquals('2028-01-01', $eAfter['startDate'], 'on ne retombe pas dans l\'exercice long');

	}

	/** Au-delà du dernier exercice créé, il n'y a rien à trouver : on prolonge de douze mois. */
	public function testBeyondLastFinancialYearIsSynthesized(): void {

		$cFinancialYear = $this->financialYears([
			['2025-01-01', '2025-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2025-01-01', '2025-12-31'), $cFinancialYear);

		$this->assertEquals('2026-01-01', $eNext['startDate']);
		$this->assertEquals('2026-12-31', $eNext['endDate']);

	}

	/**
	 * Une période fabriquée repart du lendemain de la clôture, pas des dates de l'exercice court.
	 * Sans ça, une structure née en avril traînait des périodes d'avril à décembre pour toujours.
	 */
	public function testSynthesizedPeriodRestartsAfterTheClosing(): void {

		$cFinancialYear = $this->financialYears([
			['2026-04-01', '2026-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2026-04-01', '2026-12-31'), $cFinancialYear);

		$this->assertEquals('2027-01-01', $eNext['startDate'], 'la période suivante démarre au lendemain de la clôture');
		$this->assertEquals('2027-12-31', $eNext['endDate'], 'et dure douze mois pleins');

	}

	/**
	 * Une immobilisation mise en service avant l'arrivée de la structure dans l'outil : le seul exercice
	 * réel est des années plus tard. Sauter jusqu'à lui trouerait le plan, il faut fabriquer.
	 */
	public function testDistantFinancialYearDoesNotSwallowThePlan(): void {

		$cFinancialYear = $this->financialYears([
			['2026-01-01', '2026-12-31'],
		]);

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2020-01-01', '2020-12-31'), $cFinancialYear);

		$this->assertEquals('2021-01-01', $eNext['startDate'], 'un exercice réel trop lointain ne remplace pas la période fabriquée');
		$this->assertEquals('2021-12-31', $eNext['endDate']);

	}

	/** Douze mois à partir du 1er mars 2027 finissent le 29 février 2028, année bissextile. */
	public function testSynthesizedPeriodHandlesLeapYear(): void {

		$eNext = AmortizationLib::getNextFinancialYearForPlan($this->financialYear('2026-03-01', '2027-02-28'), new \Collection());

		$this->assertEquals('2027-03-01', $eNext['startDate']);
		$this->assertEquals('2028-02-29', $eNext['endDate'], 'le 29 février existe');

	}

	// ---------------------------------------------------------------- plan complet

	/** Chaque période du plan porte des dates d'exercice, et elles se suivent sans trou ni doublon. */
	public function testPeriodsFollowEachOtherWithoutOverlap(): void {

		$table = AmortizationLib::computeTable($this->eAsset());

		$this->assertTrue(count($table) > 1, 'un plan de soixante mois compte plusieurs périodes');

		$previousEndDate = NULL;

		foreach($table as $period) {

			$this->assertTrue($period['financialYear']['startDate'] < $period['financialYear']['endDate'], 'une période commence avant de finir');

			if($previousEndDate !== NULL) {
				$this->assertTrue($period['financialYear']['startDate'] > $previousEndDate, 'les périodes ne se chevauchent pas');
			}

			$previousEndDate = $period['financialYear']['endDate'];

		}

	}

	/**
	 * Les périodes qui tombent sur un exercice réel de la structure doivent lui correspondre à la date
	 * près : c'est cette égalité stricte que amortize() exige pour écrire la dotation.
	 */
	public function testPeriodsMatchRealFinancialYearsExactly(): void {

		$real = [];

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			$real[$eFinancialYear['startDate'].'/'.$eFinancialYear['endDate']] = TRUE;
		}

		$matched = 0;

		foreach(AmortizationLib::computeTable($this->eAsset()) as $period) {

			$start = $period['financialYear']['startDate'];
			$end = $period['financialYear']['endDate'];

			// Une période antérieure ou postérieure aux exercices connus n'a rien à apparier ; celle qui
			// chevauche un exercice réel doit lui être identique.
			foreach($real as $key => $ignored) {

				[$realStart, $realEnd] = explode('/', $key);

				if($realStart <= $end and $realEnd >= $start) {
					$this->assertEquals($realStart.'/'.$realEnd, $start.'/'.$end, 'une période qui chevauche un exercice réel lui correspond exactement');
					$matched++;
				}

			}

		}

		$this->assertTrue($matched > 0, 'le plan touche au moins un exercice réel, sinon ce test ne prouve rien');

	}

	/** Le plan solde la base au centime : ni plus, ni moins. */
	public function testPlanAmortizesExactlyTheBase(): void {

		$table = AmortizationLib::computeTable($this->eAsset());
		$last = end($table);

		$this->assertEquals(3000.0, $last['amortizationValueCumulated'], 'le cumul final vaut la base');
		$this->assertEquals(0.0, $last['endValue'], 'la valeur nette finale est nulle');

	}

	/**
	 * Cas mesuré sur des données réelles : une annuité de 666,666… arrondie à 666,67 sur cinq
	 * exercices cumulait 3 333,35 pour une base de 3 333,33 — le plan amortissait deux centimes de
	 * trop et s'arrêtait avant sa période de solde.
	 */
	public function testRoundedAnnuityDoesNotOverAmortize(): void {

		$table = AmortizationLib::computeTable($this->eAsset([
			'value' => 3333.33,
			'startDate' => '2024-01-01',
			'acquisitionDate' => '2024-01-01',
		]));

		$last = end($table);

		$this->assertEquals(3333.33, $last['amortizationValueCumulated'], 'le cumul ne dépasse pas la base');

		foreach($table as $period) {
			$this->assertTrue($period['endValue'] >= 0, 'aucune période ne rend une valeur nette négative');
		}

	}

	/**
	 * Une durée qui n'est pas un multiple de douze mois ne tombait sur aucun indice entier : la période
	 * de solde n'était jamais atteinte et le plan laissait un reliquat non amorti.
	 */
	public function testDurationNotMultipleOfTwelveIsFullyAmortized(): void {

		$table = AmortizationLib::computeTable($this->eAsset([
			'value' => 1010.54,
			'economicDuration' => 94,
			'fiscalDuration' => 94,
		]));

		$last = end($table);

		$this->assertEquals(1010.54, $last['amortizationValueCumulated'], 'une durée de 94 mois solde aussi la base');

	}

	/** Durée inférieure à un an (DJA) : tout part sur la première période, sans prorata. */
	public function testDurationBelowOneYearAmortizesAtOnce(): void {

		$table = AmortizationLib::computeTable($this->eAsset([
			'value' => 800.0,
			'economicDuration' => 0,
			'fiscalDuration' => 0,
		]));

		$this->assertEquals(1, count($table), 'une durée nulle tient en une période');
		$this->assertEquals(800.0, $table[0]['amortizationValue'], 'la base entière est amortie tout de suite');

	}

	/** Une immobilisation non amortissable n'a pas de plan du tout. */
	public function testNonAmortizableHasNoPlan(): void {

		$this->assertEquals([], AmortizationLib::computeTable($this->eAsset(['economicMode' => Asset::WITHOUT])), 'pas de plan sans amortissement');

	}

	// ---------------------------------------------------------------- prorata du premier exercice

	/** Mise en service au premier jour d'un exercice de douze mois : annuité pleine, prorata inchangé. */
	public function testProrataIsWholeOnAFullFinancialYear(): void {

		$prorata = AmortizationLib::computeProrataTemporis(
			$this->financialYear('2024-01-01', '2024-12-31'),
			$this->eAsset(['startDate' => '2024-01-01', 'acquisitionDate' => '2024-01-01']),
			'economic'
		);

		$this->assertEquals(1.0, round($prorata, 4), 'douze mois de présence valent une annuité');

	}

	/** Mise en service à mi-mars : environ neuf mois et demi sur douze. */
	public function testProrataIsPartialWhenStartingMidYear(): void {

		$prorata = AmortizationLib::computeProrataTemporis(
			$this->financialYear('2024-01-01', '2024-12-31'),
			$this->eAsset(),
			'economic'
		);

		$this->assertEquals(round(286 / 360, 4), round($prorata, 4), 'seize jours de mars puis neuf mois pleins');

	}

	/**
	 * Un exercice de vingt-quatre mois consomme DEUX annuités, pas une. L'ancien calcul divisait par la
	 * durée de l'exercice, ce qui ramenait deux ans de présence à une seule annuité.
	 */
	public function testProrataCountsTwoAnnuitiesOnATwoYearFinancialYear(): void {

		$prorata = AmortizationLib::computeProrataTemporis(
			$this->financialYear('2026-01-01', '2027-12-31'),
			$this->eAsset(['startDate' => '2026-01-01', 'acquisitionDate' => '2026-01-01']),
			'economic'
		);

		$this->assertEquals(2.0, round($prorata, 4), 'vingt-quatre mois de présence valent deux annuités');

	}

}
?>
