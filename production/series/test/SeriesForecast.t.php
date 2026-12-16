<?php
namespace series;

/**
 * La section « Prix de vente » du formulaire d'une série remplit la ligne du prévisionnel de l'espèce et de l'unité de
 * récolte de chaque production : les prix par canal, jamais l'objectif de vente, volume et répartition. Une ligne absente
 * se crée sans volume, une ligne retirée de la saison revient au prévisionnel avec son volume, et les séries qui
 * partagent la ligne se comptent sans celle qu'on modifie. Seul qui gère la structure écrit le prévisionnel.
 *
 * Les lignes et les séries se posent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=series file=SeriesForecast
 */
class SeriesForecastTest extends SeriesFixtureTest {

	private function insertForecast(\plant\Plant $ePlant, string $unit, bool $hidden = FALSE): \plant\Forecast {

		$eForecast = new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => 300,
			'privatePrice' => 3.5,
			'privatePart' => 50,
			'proPrice' => 2.0,
			'proPart' => 50,
			'hidden' => $hidden,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une ligne valide, dont il veut exactement les valeurs
		\plant\Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	/** Ce que la section poste pour une production : la ligne, puis ses prix. */
	private function getPosted(\plant\Plant $ePlant, string $unit, ?float $privatePrice, ?float $proPrice): \plant\Forecast {

		return new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'privatePrice' => $privatePrice,
			'proPrice' => $proPrice,
		]);

	}

	private function read(\plant\Plant $ePlant, string $unit): \plant\Forecast {

		return \plant\Forecast::model()
			->select(['id', 'quantity', 'privatePrice', 'privatePart', 'proPrice', 'proPart', 'hidden'])
			->whereStructure($this->eStructure)
			->whereSeason($this->getSeason())
			->wherePlant($ePlant)
			->whereUnit($unit)
			->get();

	}

	/**
	 * Le formulaire lit la ligne de chaque unité : celle qui existe avec ses prix, celle qui manque vide, celle qui est
	 * retirée sans ses prix mais avec sa répartition.
	 */
	public function testReadForSeries(): void {

		$ePlant = $this->getPlant();

		$this->insertForecast($ePlant, \plant\Forecast::KG);
		$this->insertForecast($ePlant, \plant\Forecast::BUNCH, hidden: TRUE);

		$eCultivation = $this->createCultivation();

		$ccForecast = \plant\ForecastLib::getForSeries($eCultivation['series'], [$ePlant['id']]);
		$cForecast = $ccForecast[$ePlant['id']];

		$this->assertEquals([\plant\Forecast::KG, \plant\Forecast::BUNCH, \plant\Forecast::UNIT], array_keys($cForecast->getArrayCopy()), 'une ligne par unité de vente');

		$this->assertEquals(3.5, $cForecast[\plant\Forecast::KG]['privatePrice'], 'la ligne existante garde ses prix');
		$this->assertEquals(300, $cForecast[\plant\Forecast::KG]['quantity'], 'et son volume, que la section affiche');

		$this->assertTrue($cForecast[\plant\Forecast::BUNCH]['hidden'], 'la ligne retirée se lit comme telle');
		$this->assertEquals(NULL, $cForecast[\plant\Forecast::BUNCH]['privatePrice'], 'sans les prix d\'avant son retrait');
		$this->assertEquals(50, $cForecast[\plant\Forecast::BUNCH]['privatePart'], 'mais avec sa répartition, qui compte ses ventes');

		$this->assertEquals(NULL, $cForecast[\plant\Forecast::UNIT]['id'], 'la ligne absente n\'existe pas encore');
		$this->assertEquals(NULL, $cForecast[\plant\Forecast::UNIT]['quantity']);

	}

	/** Une ligne existante prend les prix de la série, et garde son volume et sa répartition. */
	public function testUpdateKeepsQuantity(): void {

		$ePlant = $this->getPlant();
		$eForecast = $this->insertForecast($ePlant, \plant\Forecast::KG);

		\plant\ForecastLib::updateFromSeries($this->getPosted($ePlant, \plant\Forecast::KG, 3.8, 2.2));

		$eForecastAfter = $this->read($ePlant, \plant\Forecast::KG);

		$this->assertEquals($eForecast['id'], $eForecastAfter['id'], 'la même ligne');
		$this->assertEquals(300, $eForecastAfter['quantity'], 'le volume ne change pas');
		$this->assertEquals([3.8, 50, 2.2, 50], [$eForecastAfter['privatePrice'], $eForecastAfter['privatePart'], $eForecastAfter['proPrice'], $eForecastAfter['proPart']], 'les prix sont ceux de la série, la répartition reste celle de la ligne');

	}

	/** Une ligne absente se crée sans volume, à la répartition par défaut. */
	public function testCreateWithoutQuantity(): void {

		$ePlant = $this->getPlant();

		\plant\ForecastLib::updateFromSeries($this->getPosted($ePlant, \plant\Forecast::UNIT, 1.5, NULL));

		$eForecast = $this->read($ePlant, \plant\Forecast::UNIT);

		$this->assertTrue($eForecast->notEmpty(), 'la ligne est créée');
		$this->assertEquals(NULL, $eForecast['quantity'], 'sans volume');
		$this->assertEquals([1.5, 100, 0], [$eForecast['privatePrice'], $eForecast['privatePart'], $eForecast['proPart']]);

	}

	/** Une ligne retirée revient au prévisionnel avec son volume, et les prix de la série. */
	public function testHiddenComesBack(): void {

		$ePlant = $this->getPlant();
		$eForecast = $this->insertForecast($ePlant, \plant\Forecast::BUNCH, hidden: TRUE);

		\plant\ForecastLib::updateFromSeries($this->getPosted($ePlant, \plant\Forecast::BUNCH, 1.9, 1.1));

		$eForecastAfter = $this->read($ePlant, \plant\Forecast::BUNCH);

		$this->assertEquals($eForecast['id'], $eForecastAfter['id'], 'la ligne retirée est reprise, pas doublée');
		$this->assertFalse($eForecastAfter['hidden'], 'elle revient au prévisionnel');
		$this->assertEquals(300, $eForecastAfter['quantity'], 'avec son volume');
		$this->assertEquals([1.9, 50, 1.1], [$eForecastAfter['privatePrice'], $eForecastAfter['privatePart'], $eForecastAfter['proPrice']], 'et sa répartition');

	}

	/** La série et la ligne s'écrivent dans la même transaction, et une série sans prix laisse le prévisionnel tel quel. */
	public function testSeriesWritesItsLines(): void {

		$ePlant = $this->getPlant();
		$eCultivation = $this->createCultivation();
		$eSeries = $eCultivation['series'];

		SeriesLib::updateWithCultivations($eSeries, ['name'], new \Collection(), new \Collection(), new \Collection());

		$this->assertTrue($this->read($ePlant, \plant\Forecast::KG)->empty(), 'rien posté, rien écrit');

		$cForecast = new \Collection([$this->getPosted($ePlant, \plant\Forecast::KG, 4.0, 2.5)]);

		SeriesLib::updateWithCultivations($eSeries, ['name'], new \Collection(), new \Collection(), new \Collection(), cForecast: $cForecast);

		$eForecast = $this->read($ePlant, \plant\Forecast::KG);

		$this->assertTrue($eForecast->notEmpty(), 'la modification de la série écrit la ligne');
		$this->assertEquals([4.0, 2.5], [$eForecast['privatePrice'], $eForecast['proPrice']]);

	}

	/**
	 * Le prévisionnel s'écrit au droit de qui gère la structure (`Forecast::canWrite()`), plus étroit que celui de
	 * créer une série : le planning complet crée la série, sa section de prix ne passe pas.
	 */
	public function testRightIsTheForecastOne(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$eForecast = $this->getPosted($this->getPlant(), \plant\Forecast::KG, 3.0, 100, NULL);

		try {

			$this->connectAs(admin: FALSE);

			$this->assertTrue(new Series(['structure' => $this->eStructure])->canCreate(), 'le planning complet crée la série');
			$this->assertFalse($eForecast->canWrite(), 'mais n\'écrit pas le prévisionnel');

			$this->connectAs(admin: TRUE);

			$this->assertTrue($eForecast->canWrite(), 'qui gère la structure l\'écrit');

		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * La page refuse un prix posté par qui ne gère pas la structure, que la carte soit marquée saisie ou non : le
	 * formulaire ne lui montre pas la section, et le refus tombe avant que la série s'écrive.
	 */
	public function testForgedPriceIsRefused(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$ePlant = $this->getPlant();

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$this->getSeason(),
			'name' => 'Série forgée',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'use' => Series::BLOCK,
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		] + $this->getProductionInput($ePlant) + [
			'privatePrice' => [0 => '9'],
		];

		$series = fn() => Series::model()
			->whereStructure($this->eStructure)
			->whereName('Série forgée')
			->count();

		try {

			$this->connectAs(admin: FALSE);

			$this->assertEquals(\NotAllowedAction::class, $this->callRoute('series/series:doCreate', $input), 'un prix posté sans la carte est refusé');
			$this->assertEquals(\NotAllowedAction::class, $this->callRoute('series/series:doCreate', $input + ['forecastWrite' => [0 => (string)$this->getSeason()]]), 'une carte marquée saisie aussi');

			$this->assertEquals(0, $series(), 'aucune série ne s\'écrit');
			$this->assertTrue($this->read($ePlant, \plant\Forecast::KG)->empty(), 'ni aucune ligne du prévisionnel');

		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * La modification d'une série passe par la page : les cultures modifiées et ajoutées se réunissent pour désigner les
	 * lignes, et la carte saisie écrit la sienne.
	 */
	public function testUpdateRouteWritesTheLine(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$ePlant = $this->getPlant();
		$eCultivation = $this->createCultivation();
		$eSeries = $eCultivation['series'];

		$input = [
			'id' => (string)$eSeries['id'],
			'structure' => (string)$this->eStructure['id'],
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
			'cultivation' => [0 => (string)$eCultivation['id']],
		] + $this->getProductionInput($ePlant) + [
			'privatePrice' => [0 => '4'],
			// Une part postée par un ancien formulaire ne s'écrit plus
			'privatePart' => [0 => '60'],
			'proPrice' => [0 => ''],
		];

		try {

			$this->connectAs(admin: TRUE);

			$this->assertEquals(\ReloadAction::class, $this->callRoute('series/series:doUpdate', $input), 'une carte non saisie laisse passer la modification');
			$this->assertTrue($this->read($ePlant, \plant\Forecast::KG)->empty(), 'sans rien écrire au prévisionnel');

			$this->assertEquals(\ReloadAction::class, $this->callRoute('series/series:doUpdate', $input + ['forecastWrite' => [0 => (string)($eSeries['season'] + 1)]]), 'une carte lue sur une autre saison');
			$this->assertTrue($this->read($ePlant, \plant\Forecast::KG)->empty(), 'n\'écrit pas sur celle de la série');

			$this->assertEquals(\ReloadAction::class, $this->callRoute('series/series:doUpdate', $input + ['forecastWrite' => [0 => (string)$eSeries['season']]]), 'la carte saisie passe');

			$eForecast = $this->read($ePlant, \plant\Forecast::KG);

			$this->assertTrue($eForecast->notEmpty(), 'et écrit la ligne de l\'unité de récolte');
			$this->assertEquals([4.0, 100, NULL], [$eForecast['privatePrice'], $eForecast['privatePart'], $eForecast['quantity']], 'à ses prix, sans la part postée');

		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Une production ajoutée à la modification écrit la ligne de son espèce, à côté de la production existante. */
	public function testUpdateRouteWritesAnAddedProduction(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$ePlant = $this->getPlant();
		$ePlantAdded = $this->createPlant();
		$eCultivation = $this->createCultivation();
		$eSeries = $eCultivation['series'];

		$input = [
			'id' => (string)$eSeries['id'],
			'structure' => (string)$this->eStructure['id'],
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
			'cultivation' => [0 => (string)$eCultivation['id']],
		];

		foreach([0 => $ePlant, 1 => $ePlantAdded] as $index => $eProductionPlant) {
			foreach($this->getProductionInput($eProductionPlant) as $field => $values) {
				$input[$field][$index] = $values[0];
			}
		}

		$input['mainUnit'][1] = Cultivation::BUNCH;
		$input['privatePrice'] = [1 => '2,5'];
		$input['proPrice'] = [1 => ''];
		$input['forecastWrite'] = [1 => (string)$eSeries['season']];

		try {

			$this->connectAs(admin: TRUE);

			$this->assertEquals(\ReloadAction::class, $this->callRoute('series/series:doUpdate', $input), 'la série enregistre sa production ajoutée');

			$this->assertEquals(2, Cultivation::model()->whereSeries($eSeries)->count(), 'la production est ajoutée');

			$eForecast = $this->read($ePlantAdded, \plant\Forecast::BUNCH);

			$this->assertTrue($eForecast->notEmpty(), 'sa ligne est écrite, dans son unité de récolte');
			$this->assertEquals([2.5, 100, NULL], [$eForecast['privatePrice'], $eForecast['privatePart'], $eForecast['quantity']]);
			$this->assertTrue($this->read($ePlant, \plant\Forecast::KG)->empty(), 'la production existante, sans carte saisie, n\'écrit rien');

		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Une série sans aucun prix ne crée pas de ligne vide et ne remet pas une ligne retirée. */
	public function testNoPriceWritesNothingNew(): void {

		$ePlant = $this->getPlant();
		$this->insertForecast($ePlant, \plant\Forecast::BUNCH, hidden: TRUE);

		\plant\ForecastLib::updateFromSeries($this->getPosted($ePlant, \plant\Forecast::UNIT, NULL, NULL));
		\plant\ForecastLib::updateFromSeries($this->getPosted($ePlant, \plant\Forecast::BUNCH, NULL, NULL));

		$this->assertTrue($this->read($ePlant, \plant\Forecast::UNIT)->empty(), 'aucune ligne vide');

		$eForecast = $this->read($ePlant, \plant\Forecast::BUNCH);

		$this->assertTrue($eForecast['hidden'], 'la ligne retirée le reste');
		$this->assertEquals([3.5, 50], [$eForecast['privatePrice'], $eForecast['privatePart']], 'avec ses prix');

	}

	/** Les champs d'une production comme le formulaire les poste, au rang 0. */
	private function getProductionInput(\plant\Plant $ePlant): array {

		return [
			'plant' => [0 => (string)$ePlant['id']],
			'varietiesUnit' => [0 => Cultivation::PERCENT],
			'varietiesTool' => [0 => ''],
			'varieties' => [0 => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]],
			'distance' => [0 => Cultivation::SPACING],
			'density' => [0 => ''],
			'rows' => [0 => ''],
			'plantSpacing' => [0 => ''],
			'rowSpacing' => [0 => ''],
			'seedling' => [0 => Cultivation::YOUNG_PLANT_BOUGHT],
			'seedlingSeeds' => [0 => ''],
			'yieldExpected' => [0 => ''],
			'mainUnit' => [0 => Cultivation::KG],
			'actions' => [0 => [ACTION_PLANTATION => $this->getSeason().'-W15']],
			'actionsTools' => [0 => []],
			'harvestWeeksExpected' => [0 => []],
		];

	}

	/** Comme `SeriesCreateRightTest::callRoute()`, en POST. */
	private function callRoute(string $path, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		// Une requête qui arrive n'a aucune base de structure ouverte : la route ouvre elle-même la sienne
		$packages = \Database::getPackages();
		\structure\StructureLib::disconnectDatabase(array_diff_key($packages, array_flip(\structure\StructureSetting::getPackages())));

		try {
			$pages = \Route::getCompatiblePages($path);
			$pages[201] = new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, $path);
			ksort($pages);

			\Page::execute($pages, new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\structure\StructureLib::disconnectDatabase($packages);
		}

	}

	/** Comme `SeriesCreateRightTest::connectAs()` : le membre connecté est injecté dans le cache de `MemberLib`. */
	private function connectAs(bool $admin): void {

		static $userId = 941000;

		$eUser = new \user\User(['id' => $userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'viewSellingSales' => \structure\Member::SALE,
			'viewToolboxFavorites' => NULL,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisation' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$property->setValue(NULL, ($property->getValue() ?? []) + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		]);

	}

}
?>
