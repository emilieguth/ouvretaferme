<?php
namespace plant;

/**
 * Le prévisionnel financier mois par mois (`ForecastMonthLib`) : l'étalement d'une culture sur les mois où sa
 * récolte se vend, conservation comprise, les saisons voisines à leurs dates, l'axe des mois, les objectifs de vente
 * et les totaux que la tête affiche. La lecture d'une saison et de ses voisines n'écrit rien.
 *
 * L'étalement se teste sans base (`ForecastMonthLib::spread()`), sur des prévisions construites à la main. La lecture
 * se joue sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastMonth
 */
class ForecastMonthTest extends \series\SeriesFixtureTest {

	const PLANT = 1;

	private function getMonthForecast(?int $quantity = NULL): Forecast {

		return new Forecast([
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
			'quantity' => $quantity,
		]);

	}

	private function getMonthCultivation(int $season, ?float $harvest, array $weeks, int $plant = self::PLANT, bool $closed = FALSE): array {

		return [
			'season' => $season,
			'plant' => $plant,
			'unit' => \series\Cultivation::KG,
			'harvest' => $harvest,
			'weeks' => $weeks,
			'withoutYield' => ($harvest === NULL and $closed === FALSE),
		];

	}

	private function getTotals(array $month, array $names = []): array {

		$month['cPlant'] = new \Collection();

		foreach($names as $plantId => $name) {
			$month['cPlant'][$plantId] = new Plant(['id' => $plantId, 'name' => $name]);
		}

		return ForecastMonthLib::getTotals($month);

	}

	public function testStorage(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 100.0, ['2026-W12']),
		], [
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
		], [self::PLANT => 4]);

		$planned = $month['plants'][self::PLANT][\series\Cultivation::KG]['planned'];

		// 100 kg à 2 € sur cinq jeudis : le 19 et le 26 mars, puis le 2, le 9 et le 16 avril
		$this->assertEquals(['2026-03' => 80.0, '2026-04' => 120.0], $planned, 'deux semaines sur cinq en mars, trois semaines de conservation en avril');

	}

	/** Le prix aux particuliers, saisi TVA comprise, se ramène hors taxes par le taux passé, plan comme objectif. */
	public function testPrivateVatRate(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 120.0, ['2026-W20']),
		], [
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(60)]],
		], [], privateVatRate: 20.0);

		$values = $month['plants'][self::PLANT][\series\Cultivation::KG];

		$this->assertEquals(['2026-05' => 200.0], $values['planned'], '120 kg à 2 € TTC, 200 € HT');
		$this->assertEquals(100.0, $values['forecast'], '60 kg à 2 € TTC, 100 € HT');

	}

	public function testThursday(): void {

		// La semaine 2025-W01 commence le lundi 30 décembre 2024, son jeudi est le 2 janvier 2025
		$month = ForecastMonthLib::spread(2025, [
			$this->getMonthCultivation(2025, 100.0, ['2025-W01']),
		], [
			2025 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
		], []);

		$this->assertEquals(['2025-01' => 200.0], $month['plants'][self::PLANT][\series\Cultivation::KG]['planned'], 'la semaine compte en janvier, le mois de son jeudi');

	}

	/**
	 * Une saison qui déborde sur l'année suivante garde ses mois de l'année suivante, et l'axe s'arrête au dernier
	 * mois qui porte des euros : une espèce récoltée plus tard sans prix ne l'allonge pas.
	 */
	public function testAcrossYears(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 100.0, ['2026-W14', '2027-W02']),
			['plant' => 2] + $this->getMonthCultivation(2026, 100.0, ['2027-W20']),
		], [
			2026 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()],
				2 => [\series\Cultivation::KG => new Forecast(['privatePrice' => NULL, 'privatePart' => 100, 'proPrice' => NULL, 'proPart' => 0, 'quantity' => NULL])],
			],
		], []);

		$totals = $this->getTotals($month, [self::PLANT => 'Poireau', 2 => 'Courge']);

		$this->assertEquals(['2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01'], $totals['months'], 'd\'avril, le premier mois de vente, à janvier 2027, sans trou ; la courge sans prix de mai 2027 n\'allonge rien');
		$this->assertEquals(100.0, $totals['planned']['2027-01'], 'janvier 2027 porte la moitié de la récolte');
		$this->assertEquals(0.0, $totals['planned']['2026-08'], 'un mois sans vente au milieu de l\'axe vaut 0');
		$this->assertEquals(200.0, $totals['plannedTotal'], 'le total compte la saison entière');

	}

	/**
	 * L'axe commence en janvier quand la saison précédente a un objectif de vente, au premier mois de vente sinon ;
	 * une ligne de la saison précédente sans objectif n'en est pas un.
	 */
	public function testAxisJanuary(): void {

		$cultivations = [
			$this->getMonthCultivation(2026, 100.0, ['2026-W14']),
		];

		$current = [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]];

		$withObjective = ForecastMonthLib::spread(2026, $cultivations, [2025 => [3 => [\series\Cultivation::KG => $this->getMonthForecast(10)]], 2026 => $current], []);
		$withoutObjective = ForecastMonthLib::spread(2026, $cultivations, [2025 => [3 => [\series\Cultivation::KG => $this->getMonthForecast()]], 2026 => $current], []);

		$this->assertTrue($withObjective['previousForecast'], 'un objectif en 2025');
		$this->assertEquals(['2026-01', '2026-02', '2026-03', '2026-04'], $this->getTotals($withObjective, [self::PLANT => 'Poireau'])['months'], 'l\'axe part de janvier 2026');

		$this->assertFalse($withoutObjective['previousForecast'], 'une ligne sans objectif en 2025');
		$this->assertEquals(['2026-04'], $this->getTotals($withoutObjective, [self::PLANT => 'Poireau'])['months'], 'l\'axe part d\'avril, le premier mois de vente');

		$this->assertEquals([], ForecastMonthLib::getAxis(2026, ['2026-04' => 0.4], TRUE), 'aucun mois quand rien ne porte un euro');

	}

	/**
	 * Les saisons voisines se lisent à leurs dates, sur les seuls mois de l'axe, et ne comptent ni dans le total ni dans
	 * les espèces de la saison.
	 */
	public function testNeighbours(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2025, 100.0, ['2025-W40', '2026-W02']),
			$this->getMonthCultivation(2026, 100.0, ['2026-W14']),
			$this->getMonthCultivation(2027, 100.0, ['2027-W14']),
		], [
			2025 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)]],
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
			2027 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
		], []);

		$this->assertEquals(['2025-10' => 100.0, '2026-01' => 100.0], $month['previous'], 'la saison 2025 à ses dates');
		$this->assertEquals(['2027-04' => 200.0], $month['next'], 'la saison 2027 à ses dates');

		$totals = $this->getTotals($month, [self::PLANT => 'Poireau']);

		$this->assertEquals(['2026-01' => 100.0, '2026-02' => 0.0, '2026-03' => 0.0, '2026-04' => 0.0], $totals['previous'], 'sur l\'axe, 2025 ne garde que janvier 2026 ; octobre 2025 sort de l\'axe');
		$this->assertEquals(0.0, array_sum($totals['next']), 'avril 2027 sort de l\'axe');
		$this->assertEquals(200.0, $totals['plannedTotal'], 'le total ne compte que la saison');
		$this->assertEquals(0.0, $totals['forecastTotal'], 'et ses seuls objectifs, pas ceux de 2025');

		$season = new ForecastMonthUi()->getSeason($this->eStructure, 2026, $month, $totals);

		$this->assertTrue(str_contains($season, encode('{"label":"'.s("Saison {value}", 2025).'","values":[100,null,null,null]}')), 'la ligne de 2025 s\'interrompt sur les mois à 0 €');
		$this->assertTrue(str_contains($season, encode(', null)')), 'et 2027, sans rien sur l\'axe, n\'a ni ligne ni légende');

	}

	/**
	 * Les saisons voisines par espèce disent la même chose que `previous` et `next`, espèce par espèce, avec leurs
	 * objectifs, et `spread()` ne les porte pas.
	 */
	public function testSpreadNeighbours(): void {

		$cultivations = [
			$this->getMonthCultivation(2025, 100.0, ['2025-W40', '2026-W02']),
			$this->getMonthCultivation(2026, 100.0, ['2026-W14']),
			$this->getMonthCultivation(2027, 100.0, ['2027-W14']),
			$this->getMonthCultivation(2027, 50.0, ['2027-W18'], plant: 2),
		];

		$forecasts = [
			2025 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)]],
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
			2027 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()],
				2 => [\series\Cultivation::KG => $this->getMonthForecast()],
			],
		];

		$month = ForecastMonthLib::spread(2026, $cultivations, $forecasts, []);
		$neighbours = ForecastMonthLib::spreadNeighbours(2026, $cultivations, $forecasts, []);

		$this->assertEquals([2025, 2027], array_keys($neighbours));
		$this->assertEquals(['2025-10' => 100.0, '2026-01' => 100.0], $neighbours[2025][self::PLANT][\series\Cultivation::KG]['planned'], '2025 à ses dates, pour son espèce');
		$this->assertEquals(100.0, $neighbours[2025][self::PLANT][\series\Cultivation::KG]['forecast'], 'avec son objectif');
		$this->assertEquals([self::PLANT, 2], array_keys($neighbours[2027]), 'une espèce de 2027 que 2026 n\'a pas y est aussi');

		foreach([2025 => 'previous', 2027 => 'next'] as $season => $key) {

			$planned = [];

			foreach($neighbours[$season] as $byUnit) {
				foreach($byUnit as $values) {
					foreach($values['planned'] as $monthKey => $value) {
						$planned[$monthKey] = ($planned[$monthKey] ?? 0.0) + $value;
					}
				}
			}

			ksort($planned);

			$this->assertEquals($month[$key], $planned, 'les espèces de '.$season.' font le total que la Saisie dessine');

		}

		$this->assertEquals(['season', 'plants', 'previous', 'next', 'previousForecast', 'withoutYield', 'mostlyUncultivated'], array_keys($month), 'spread() rend ce que la Saisie lit, sans les voisines par espèce');

	}

	public function testWithoutYield(): void {

		$cultivations = [
			$this->getMonthCultivation(2026, NULL, []),
			$this->getMonthCultivation(2026, NULL, ['2027-W02']),
			$this->getMonthCultivation(2025, NULL, ['2026-W02']),
			$this->getMonthCultivation(2026, NULL, ['2026-W02'], closed: TRUE),
		];

		$this->assertEquals(2, ForecastMonthLib::spread(2026, $cultivations, [], [])['withoutYield'], 'les cultures de la saison, même récoltées l\'année suivante ; celle de 2025 ne compte pas, ni celle d\'une série clôturée');

	}

	/**
	 * Un plan de culture vide faute de rendement ne montre aucun bloc de saison, la tuile le dit déjà, mais le bloc reste
	 * dans la page par son id, que la réponse d'une saisie rapide remplace : une fois le rendement saisi, les graphiques
	 * y prennent place.
	 */
	public function testSeasonWithoutYield(): void {

		$forecasts = [2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)]]];

		$month = ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, NULL, [])], $forecasts, []);
		$totals = $this->getTotals($month, [self::PLANT => 'Poireau']);

		$this->assertEquals([0.0, 1], [$totals['plannedTotal'], $month['withoutYield']], 'le décor pose un plan de culture vide et une culture sans rendement');
		$this->assertEquals('<div id="forecast-month-season"></div>', new ForecastMonthUi()->getSeason($this->eStructure, 2026, $month, $totals), 'le bloc garde son id, sans rien dedans');

		$month = ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, 100.0, ['2026-W12'])], $forecasts, []);
		$season = new ForecastMonthUi()->getSeason($this->eStructure, 2026, $month, $this->getTotals($month, [self::PLANT => 'Poireau']));

		$this->assertTrue(str_starts_with($season, '<div id="forecast-month-season" ') and $season !== '<div id="forecast-month-season"></div>', 'le rendement saisi, la réponse remplace le bloc par celui des graphiques');

	}

	/**
	 * Trop peu d'espèces à objectif mises en culture : aucune phrase n'invite à ajouter des séries, ni seule dans le bloc
	 * quand le plan de culture est vide, ni sur des graphiques qui se dessinent comme les autres (décidé le 2026-12-03).
	 */
	public function testSeasonWithoutSeriesSaysNothing(): void {

		$phrase = s("Ajoutez d'abord vos séries pour voir les graphiques.");

		$forecasts = [2026 => [
			self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)],
			2 => [\series\Cultivation::KG => $this->getMonthForecast(30)],
		]];

		$month = ForecastMonthLib::spread(2026, [], $forecasts, []);
		$totals = $this->getTotals($month, [self::PLANT => 'Poireau', 2 => 'Carotte']);

		$this->assertTrue($month['mostlyUncultivated'], 'le décor : aucune espèce à objectif n\'est mise en culture');
		$this->assertEquals('<div id="forecast-month-season"></div>', new ForecastMonthUi()->getSeason($this->eStructure, 2026, $month, $totals), 'sans série, le bloc garde son id et ne dit rien');

		$forecasts[2026][3] = [\series\Cultivation::KG => $this->getMonthForecast()];

		$month = ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, 100.0, ['2026-W12'], plant: 3)], $forecasts, []);
		$totals = $this->getTotals($month, [self::PLANT => 'Poireau', 2 => 'Carotte', 3 => 'Navet']);
		$season = new ForecastMonthUi()->getSeason($this->eStructure, 2026, $month, $totals);

		$this->assertTrue($month['mostlyUncultivated'] and $totals['plannedTotal'] > 0.0, 'le décor : un plan de culture chiffré, sur trop peu d\'espèces à objectif');
		$this->assertTrue(str_contains($season, 'UtilChart.createSeason'), 'les graphiques se dessinent');
		$this->assertFalse(str_contains($season, $phrase) or str_contains($season, 'forecast-month-unavailable'), 'ni phrase ni voile sur les graphiques');

	}

	/**
	 * Une ligne retirée de la saison (`hidden`) sort du plan de culture, l'autre unité de son espèce y reste, et ses
	 * cultures sans rendement restent comptées : la tuile mène aux séries, où elles restent.
	 */
	public function testHidden(): void {

		$bunch = ['unit' => \series\Cultivation::BUNCH];

		$cultivations = [
			$this->getMonthCultivation(2026, 100.0, ['2026-W12']),
			$this->getMonthCultivation(2026, NULL, []),
			$bunch + $this->getMonthCultivation(2026, 30.0, ['2026-W12']),
			$this->getMonthCultivation(2026, 100.0, ['2026-W12'], plant: 2),
		];

		// La prévision de la ligne retirée est donnée à l'étalement, qui ne doit pas la lire : sans elle, la ligne
		// sortirait du plan faute de prix, quoi que dise `$hidden`
		$forecasts = [
			2026 => [
				self::PLANT => [
					\series\Cultivation::KG => $this->getMonthForecast(50),
					\series\Cultivation::BUNCH => $this->getMonthForecast(50),
				],
				2 => [\series\Cultivation::KG => $this->getMonthForecast(50)],
			],
		];

		$month = ForecastMonthLib::spread(2026, $cultivations, $forecasts, [], [self::PLANT => [\series\Cultivation::KG => TRUE]]);

		$this->assertEquals([\series\Cultivation::BUNCH], array_keys(array_filter($month['plants'][self::PLANT] ?? [], fn(array $values) => $values['planned'] !== [])), 'la ligne retirée n\'a pas de plan de culture, l\'autre unité de l\'espèce garde le sien');
		$this->assertTrue(isset($month['plants'][2]), 'l\'espèce voisine garde le sien');
		$this->assertEquals(1, $month['withoutYield'], 'la culture sans rendement de la ligne retirée reste comptée');

		$month = ForecastMonthLib::spread(2026, $cultivations, $forecasts, []);

		$this->assertEquals(200.0, array_sum($month['plants'][self::PLANT][\series\Cultivation::KG]['planned']), 'sans retrait, la ligne au kg a son plan de culture');

	}

	public function testObjectives(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, NULL, []),
			$this->getMonthCultivation(2025, 100.0, ['2025-W12'], plant: 2),
		], [
			2026 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)],
				2 => [\series\Cultivation::KG => $this->getMonthForecast(30)],
				3 => [\series\Cultivation::KG => $this->getMonthForecast(30), \series\Cultivation::BUNCH => $this->getMonthForecast(10)],
				4 => [\series\Cultivation::KG => $this->getMonthForecast()],
			],
		], []);

		$this->assertTrue($month['mostlyUncultivated'], 'une espèce sur trois à objectif est mise en culture : une série de la saison compte même sans rendement, une série de 2025 ne compte pas, une espèce à deux unités compte une fois');

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, NULL, []),
		], [
			2026 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)],
				3 => [\series\Cultivation::KG => $this->getMonthForecast(30), \series\Cultivation::BUNCH => $this->getMonthForecast(10)],
			],
		], []);

		$this->assertFalse($month['mostlyUncultivated'], 'une espèce sur deux à objectif est mise en culture, même quand l\'autre a deux unités');

	}

	public function testWithoutForecast(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 100.0, ['2026-W12']),
		], [], []);

		$this->assertEquals([], $month['plants'], 'une culture sans prévisionnel pour sa saison compte 0 €');
		$this->assertEquals(0, $month['withoutYield'], 'et ne manque pas de rendement');

	}

	public function testForecast(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 100.0, ['2026-W12']),
		], [
			2026 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)],
				2 => [\series\Cultivation::KG => $this->getMonthForecast(30)],
			],
			2025 => [
				3 => [\series\Cultivation::KG => $this->getMonthForecast(30)],
			],
		], [self::PLANT => 4]);

		$this->assertEquals(100.0, $month['plants'][self::PLANT][\series\Cultivation::KG]['forecast'], 'l\'objectif de 100 €');
		$this->assertEquals(60.0, $month['plants'][2][\series\Cultivation::KG]['forecast'], 'un objectif sans culture compte');
		$this->assertEquals([], $month['plants'][2][\series\Cultivation::KG]['planned'], 'et n\'a pas de mois');
		$this->assertFalse(isset($month['plants'][3]), 'un objectif de 2025 ne compte pas en 2026');

		$totals = $this->getTotals($month, [self::PLANT => 'Courge', 2 => 'Carotte']);

		$this->assertEquals(160.0, $totals['forecastTotal'], 'la tuile compte l\'objectif sans mois');
		$this->assertFalse(array_key_exists('forecastUndated', $totals), 'sans redire à part la part sans mois (retirée le 2026-12-02)');

	}

	public function testTotals(): void {

		$month = ForecastMonthLib::spread(2026, [
			$this->getMonthCultivation(2026, 100.0, ['2026-W12']),
			['plant' => 2] + $this->getMonthCultivation(2026, 33.0, ['2026-W14', '2026-W15', '2026-W16']),
		], [
			2026 => [
				self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(50)],
				2 => [\series\Cultivation::KG => $this->getMonthForecast(30)],
			],
		], [self::PLANT => 4]);

		$month['cPlant'] = new \Collection([
			self::PLANT => new Plant(['id' => self::PLANT, 'name' => 'Courge']),
			2 => new Plant(['id' => 2, 'name' => 'Carotte']),
			3 => new Plant(['id' => 3, 'name' => 'Navet']),
		]);

		$totals = ForecastMonthLib::getTotals($month);

		$this->assertEquals(266.0, $totals['plannedTotal'], '200 € de courge et 66 € de carotte');
		$this->assertEquals(160.0, $totals['forecastTotal'], '100 € et 60 € d\'objectifs');
		$this->assertEquals(66, $totals['gap'], 'le plan de culture à 66 % au-dessus des objectifs');
		$this->assertEquals([self::PLANT, 2], $totals['cPlant']->getIds(), 'les espèces mises en culture, de la plus grosse à la plus petite');
		$this->assertFalse(isset($month['cPlant'][self::PLANT]['planned']), 'les totaux ne touchent pas aux espèces lues');

		$ui = new ForecastMonthUi();

		$figures = $ui->getFigures($this->eStructure, 2, 2026, $month, $totals);
		$season = $ui->getSeason($this->eStructure, 2026, $month, $totals);

		$money = \util\TextUi::money(266.0, precision: 0);

		$this->assertTrue(str_contains($figures, '<div class="util-figure-value">'.$money.'</div>'), 'la tuile du plan de culture');
		$this->assertTrue(str_contains($season, encode(', null, null)')), 'une voisine sans rien sur l\'axe n\'a ni ligne ni légende');

	}

	public function testHarvestKept(): void {

		$this->setClock('2026-06-15 12:00:00');

		$eCultivation = new \series\Cultivation([
			'series' => new \series\Series(['area' => NULL, 'areaTarget' => 100, 'status' => \series\Series::OPEN]),
			'yieldExpected' => 2.0,
			'harvestWeeksExpected' => ['2026-W20', '2026-W30'],
		]);

		$this->assertEquals(['weeks' => ['2026-W20', '2026-W30'], 'harvest' => 200.0], $eCultivation->getHarvestKept(), 'une série ouverte garde toute sa récolte');

		$eCultivation['series']['status'] = \series\Series::CLOSED;

		$this->assertEquals(['weeks' => ['2026-W20'], 'harvest' => 100.0], $eCultivation->getHarvestKept(), 'une série clôturée garde ses semaines passées et leur part');

		$eCultivation['harvestWeeksExpected'] = ['2026-W30'];

		$this->assertEquals(NULL, $eCultivation->getHarvestKept(), 'une série clôturée avant ses récoltes ne compte plus');

	}

	/**
	 * Une série clôturée à mi-récolte compte pour la même récolte dans la ligne de son espèce et dans la tête : la
	 * somme des lignes est le total du plan de culture (signalé le 2026-12-01, 4 964 € au tableau pour 4 705 € en tête).
	 */
	public function testClosedSeriesSameTotal(): void {

		// Les montants du cas sont ceux d'une structure qui n'est pas redevable de la TVA (`ForecastVatTest` pour l'autre)
		$this->setHasVat(FALSE);

		$season = $this->getSeason();

		$this->setClock($season.'-06-15 12:00:00');

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];

		// 2 kg/m² sur les 100 m² visés par la série : 200 kg, dont la moitié sur la semaine passée
		\series\Cultivation::model()->update($eCultivation, [
			'yieldExpected' => 2.0,
			'harvestWeeksExpected' => [$season.'-W20', $season.'-W30'],
		]);

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $ePlant,
			'unit' => Forecast::KG,
			'quantity' => NULL,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		Forecast::model()->insert($eForecast);

		$read = function() use($season, $ePlant): array {

			[$ccForecast, , $monthTotals] = ForecastLib::getRefresh($this->eStructure, $season);

			return [
				'line' => $ccForecast[$ePlant['id']][Forecast::KG],
				'lines' => ForecastLib::getTotals($ccForecast)['salesSeries'],
				'head' => $monthTotals['plannedTotal'],
			];

		};

		$open = $read();

		$this->assertEquals(200.0, $open['line']['harvestKept'], 'une série ouverte garde toute sa récolte dans sa ligne');
		$this->assertEquals(400.0, $open['line']['salesSeries'], '200 kg à 2 €');
		$this->assertEquals(round($open['head'], 2), round($open['lines'], 2), 'série ouverte, la somme des lignes est le total de la tête');

		$this->closeSeries($eCultivation['series']);

		$closed = $read();

		$this->assertEquals(100.0, $closed['line']['harvestKept'], 'clôturée à mi-récolte, la ligne ne garde que la semaine passée');
		$this->assertEquals(100.0, $closed['line']['cCultivation']->first()['harvestKept'], 'la culture porte la récolte gardée, que la fenêtre des séries affiche');
		$this->assertEquals(200.0, $closed['line']['salesSeries'], '100 kg à 2 €');
		$this->assertEquals(round($closed['head'], 2), round($closed['lines'], 2), 'série clôturée, la somme des lignes est le total de la tête');
		$this->assertEquals(round($open['head'] - 200.0, 2), round($closed['head'], 2), 'la tête perd la moitié non récoltée');

	}

	/**
	 * Une récolte sans semaine de récolte prévue entre dans le total du plan de culture, hors des mois : ni l'axe ni
	 * les barres ne changent, et une voisine sans semaine ne compte nulle part.
	 */
	public function testUndated(): void {

		$forecasts = [
			2025 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]],
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(100)]],
		];

		$dated = [$this->getMonthCultivation(2026, 100.0, ['2026-W20'])];

		$before = $this->getTotals(ForecastMonthLib::spread(2026, $dated, $forecasts, []), [self::PLANT => 'Carotte']);

		$month = ForecastMonthLib::spread(2026, array_merge($dated, [
			$this->getMonthCultivation(2026, 30.0, []),
			$this->getMonthCultivation(2025, 50.0, []),
		]), $forecasts, []);

		$after = $this->getTotals($month, [self::PLANT => 'Carotte']);

		$this->assertEquals(60.0, $month['plants'][self::PLANT][\series\Cultivation::KG]['plannedUndated'], '30 kg à 2 € sans mois');
		$this->assertEquals(260.0, $after['plannedTotal'], 'le total compte la récolte sans semaine');
		$this->assertEquals($before['months'], $after['months'], 'l\'axe ne bouge pas');
		$this->assertEquals($before['planned'], $after['planned'], 'les barres ne bougent pas');
		$this->assertEquals($before['previous'], $after['previous'], 'une voisine sans semaine ne se dessine pas');
		$this->assertEquals(260.0, $after['cPlant'][self::PLANT]['planned'], 'l\'anneau partage le total, part sans mois comprise');
		$this->assertEquals(30, $after['gap'], 'l\'écart aux objectifs se lit sur le total');

		$only = $this->getTotals(ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, 30.0, [])], $forecasts, []), [self::PLANT => 'Carotte']);

		$this->assertEquals(60.0, $only['plannedTotal'], 'sans aucune récolte datée, le total reste');
		$this->assertEquals([], $only['months'], 'et aucun mois ne se dessine');

	}

	/**
	 * Une culture de série ouverte, avec rendement et surface mais sans semaine de récolte prévue : la somme des lignes
	 * est le total de la tête, et les mois sont ceux d'avant la saisie du rendement.
	 */
	public function testUndatedSameTotal(): void {

		$this->setHasVat(FALSE);

		$season = $this->getSeason();

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $ePlant,
			'unit' => Forecast::KG,
			'quantity' => NULL,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		Forecast::model()->insert($eForecast);

		$read = function() use($season, $ePlant): array {

			[$ccForecast, , $monthTotals] = ForecastLib::getRefresh($this->eStructure, $season);

			return [
				'line' => $ccForecast[$ePlant['id']][Forecast::KG],
				'lines' => ForecastLib::getTotals($ccForecast)['salesSeries'],
				'head' => $monthTotals,
			];

		};

		$before = $read();

		// 2 kg/m² sur les 100 m² visés par la série, sans semaine de récolte
		\series\Cultivation::model()->update($eCultivation, [
			'yieldExpected' => 2.0,
			'harvestWeeksExpected' => NULL,
		]);

		$after = $read();

		$this->assertEquals(400.0, $after['line']['salesSeries'], '200 kg à 2 € dans la ligne');
		$this->assertEquals(round($after['lines'], 2), round($after['head']['plannedTotal'], 2), 'la somme des lignes est le total de la tête');
		$this->assertEquals(round($before['head']['plannedTotal'] + 400.0, 2), round($after['head']['plannedTotal'], 2), 'la tête compte ces 400 €, hors de ses mois');
		$this->assertEquals($before['head']['months'], $after['head']['months'], 'l\'axe des mois ne change pas');
		$this->assertEquals($before['head']['planned'], $after['head']['planned'], 'les barres ne changent pas');

	}

	/**
	 * Un objectif dont la seule récolte est sans semaine reste sans mois, à côté de la vente de cette récolte.
	 */
	public function testUndatedBoth(): void {

		$forecasts = [
			2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(100)]],
		];

		$totals = $this->getTotals(ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, 30.0, [])], $forecasts, []), [self::PLANT => 'Carotte']);

		$this->assertEquals(200.0, $totals['forecastTotal'], 'l\'objectif n\'a aucun mois et compte au total');
		$this->assertEquals(60.0, $totals['plannedTotal'], 'la récolte sans semaine aussi');
		$this->assertEquals([], $totals['months'], 'aucun mois à l\'axe');
		$this->assertEquals(-70, $totals['gap'], 'l\'écart compare les deux totaux');

	}

	/**
	 * Des objectifs sans plan de culture n'ont pas d'écart : le plan à zéro écrit le tiret, et le « -100 % » qu'on en
	 * tirerait ne dirait rien de plus. Sans objectif non plus.
	 */
	public function testGapWithoutPlan(): void {

		$forecasts = [2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast(100)]]];

		$totals = $this->getTotals(ForecastMonthLib::spread(2026, [], $forecasts, []), [self::PLANT => 'Carotte']);

		$this->assertEquals(200.0, $totals['forecastTotal'], 'l\'objectif compte');
		$this->assertEquals(0.0, $totals['plannedTotal'], 'aucun plan de culture');
		$this->assertEquals(NULL, $totals['gap'], 'pas d\'écart à un plan de culture à zéro');

		$forecasts = [2026 => [self::PLANT => [\series\Cultivation::KG => $this->getMonthForecast()]]];
		$totals = $this->getTotals(ForecastMonthLib::spread(2026, [$this->getMonthCultivation(2026, 30.0, ['2026-W12'])], $forecasts, []), [self::PLANT => 'Carotte']);

		$this->assertEquals(0.0, $totals['forecastTotal'], 'un objectif sans quantité ne compte pas');
		$this->assertTrue($totals['plannedTotal'] > 0.0, 'le plan de culture est chiffré');
		$this->assertEquals(NULL, $totals['gap'], 'pas d\'écart à un objectif nul');

	}

	/**
	 * Une culture attend sa récolte tant que sa série ouverte n'a ni surface ni rendement : c'est elle qui fait dire
	 * « au moins » à la part de l'objectif. Une série clôturée sans rendement n'attend plus de saisie.
	 */
	public function testHarvestMissingIgnoresClosed(): void {

		$season = $this->getSeason();

		$eCultivation = $this->createCultivation();

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $eCultivation['plant'],
			'unit' => Forecast::KG,
			'quantity' => 400,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		Forecast::model()->insert($eForecast);

		$read = fn() => ForecastLib::getRefresh($this->eStructure, $season)[0][$eCultivation['plant']['id']][Forecast::KG]['cCultivation']->first()['harvestMissing'];

		$this->assertTrue($read(), 'une série ouverte sans rendement attend sa récolte');

		$this->closeSeries($eCultivation['series']);

		$this->assertFalse($read(), 'une série clôturée sans rendement ne l\'attend plus');

	}

	/**
	 * La tête lit la saison et ses deux voisines sans semer leur prévisionnel, comme le ferait
	 * `ForecastLib::getByStructure()` pour une espèce cultivée sans prévision.
	 */
	public function testSeasonWritesNothing(): void {

		$this->createCultivation();

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();

		$before = $count();

		$month = ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason());
		ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason() + 1);

		$this->assertEquals($before, $count(), 'sans créer de prévision pour les saisons lues');
		$this->assertEquals($this->getSeason(), $month['season'], 'la saison lue');

	}

	/**
	 * Les cultures de la saison qu'une page a déjà lues ne se relisent pas, et rendent la même tête.
	 */
	public function testSeasonReusesCultivations(): void {

		$this->createCultivation();

		$cccCultivation = \series\CultivationLib::getForForecast($this->eStructure, $this->getSeason());

		$queriesRead = $this->countQueries(fn() => ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason()));
		$queriesReused = $this->countQueries(fn() => ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason(), $cccCultivation));

		$this->assertTrue($queriesReused < $queriesRead, 'moins de requêtes avec les cultures déjà lues');
		$read = ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason());
		$reused = ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason(), $cccCultivation);

		$this->assertEquals($read['plants'], $reused['plants'], 'les mêmes espèces');
		$this->assertEquals(ForecastMonthLib::getTotals($read)['plannedTotal'], ForecastMonthLib::getTotals($reused)['plannedTotal'], 'le même total du plan de culture');

	}

	/**
	 * Les saisons voisines par espèce sortent des lectures déjà faites : aucune requête de plus, et le reste est le même.
	 */
	public function testSeasonNeighboursWithoutQuery(): void {

		$this->createCultivation();

		$read = ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason());
		$withNeighbours = ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason(), withNeighbours: TRUE);

		$queriesRead = $this->countQueries(fn() => ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason()));
		$queriesNeighbours = $this->countQueries(fn() => ForecastMonthLib::getBySeason($this->eStructure, $this->getSeason(), withNeighbours: TRUE));

		$this->assertEquals($queriesRead, $queriesNeighbours, 'autant de requêtes avec les voisines');
		$this->assertFalse(array_key_exists('neighbours', $read), 'sans les demander, la Saisie ne les reçoit pas');
		$this->assertEquals([$this->getSeason() - 1, $this->getSeason() + 1], array_keys($withNeighbours['neighbours']));
		$this->assertEquals($read['plants'], $withNeighbours['plants'], 'le prévisionnel de la saison est le même');
		$this->assertEquals($read['previous'], $withNeighbours['previous']);
		$this->assertEquals($read['next'], $withNeighbours['next']);

	}

}
?>
