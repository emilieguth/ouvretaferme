<?php
namespace series;

/**
 * Test bout-en-bout de l'API publique series\Series (crop/series/api/Series_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=series file=SeriesApi
 */
class SeriesApiTest extends SeriesFixtureTest {

	/**
	 * La saison sur laquelle le fichier travaille, lue sur la structure et non écrite en dur.
	 *
	 * `Configuration::checkSeason()` refuse une saison hors de [`seasonFirst`, `seasonLast`], et
	 * `MemberLib::getDynamicSeason()` retombe alors en silence sur `seasonLast` : une année figée
	 * finit par écrire sur une saison et relire sur une autre, sans que rien ne le signale.
	 * `seasonLast` est la seule valeur qu'aucune horloge ne périme.
	 */
	protected int $season;

	public function init(): void {

		parent::init();

		$this->season = $this->eStructure->conf(\map\Configuration::class)['seasonLast'];

	}


	protected function getTransactionModel(): \ModuleModel {
		return new SeriesModel();
	}

	public function testList(): void {

		$response = $this->callApi('GET', 'seriesList', get: ['start' => 1, 'limit' => 20, 'season' => $this->season]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	/**
	 * Une liste demandée sans saison ni début de page, comme le fait un client qui découvre l'API.
	 * Relevé en production le 2026-10-07 : `seriesList?limit=3` rendait une erreur 500.
	 */
	public function testListWithoutSeason(): void {

		$response = $this->callApi('GET', 'seriesList', get: ['limit' => 3]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

	}

	/**
	 * Une culture comme withCultivations la rend, et comme POST /series la reçoit dans `cultivations`.
	 */
	private function getCultivationBody(int $plant, array $more = []): array {

		return $more + [
			'plant' => $plant,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => [],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'mainUnit' => Cultivation::KG,
			'yieldExpected' => NULL,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => [$this->season.'-06', $this->season.'-07'],
			'harvestWeeksExpected' => NULL
		];

	}

	private function getSeriesBody(array $cultivations, array $more = []): array {

		// L'objectif suit l'utilisation du sol : une longueur de planches en planches, une surface en surface libre
		$use = $more['use'] ?? Series::BLOCK;

		return $more + [
			'sequence' => NULL,
			'name' => 'Test API Series',
			'cycle' => Series::ANNUAL,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->season,
			'areaTarget' => ($use === Series::BLOCK) ? 100 : NULL,
			'lengthTarget' => ($use === Series::BED) ? 30 : NULL,
			'bedWidth' => NULL,
			'alleyWidth' => NULL,
			'cultivations' => $cultivations
		];

	}

	/**
	 * Créer une série, c'est créer ce qu'elle met en culture : le corps porte ses cultures sous
	 * `cultivations`, dans la forme où withCultivations les rend, et c'est de leur nombre que vient la
	 * colonne `plants`, qu'aucune propriété ne construit.
	 *
	 * Signalé sur le bac à sable le 25/11 : la documentation ne publiait aucun champ d'espèce, et la
	 * route lisait des listes du formulaire (`plant[0]`, `distance[0]`...) que rien ne décrivait.
	 */
	public function testCreate(): void {

		$cPlant = \plant\Plant::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_DESC])
			->getCollection(0, 2);

		$this->assertEquals(2, $cPlant->count(), 'la structure a au moins deux espèces');

		[$first, $second] = $cPlant->getIds();

		$create = $this->callApi('POST', 'series', body: $this->getSeriesBody([
			$this->getCultivationBody($first, [
				'varieties' => [['variety' => NULL, 'partPercent' => 100]],
				'rows' => 3,
				'plantSpacing' => 30,
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'yieldExpected' => 2.5
			]),
			$this->getCultivationBody($second)
		]));

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);
		$this->assertEquals($this->season, $create['body']['season'] ?? NULL);

		$id = $create['body']['id'];

		$this->assertEquals(2, Series::model()->whereId($id)->getValue('plants'), 'la colonne obligatoire vient du nombre d\'espèces');

		$read = $this->callApi('GET', 'seriesList', get: ['ids' => [$id], 'withCultivations' => TRUE, 'season' => $this->season]);
		$cultivations = array_column($read['body']['list'][0]['cultivations'] ?? [], NULL, 'plant');

		$this->assertEquals(2, count($cultivations), 'une mise en culture par espèce');
		$this->assertEquals(3, $cultivations[$first]['rows'] ?? NULL, 'la conduite de chaque culture est la sienne');
		$this->assertEquals(2.5, $cultivations[$first]['yieldExpected'] ?? NULL);
		$this->assertEquals(100.0, $cultivations[$first]['varieties'][0]['partPercent'] ?? NULL);
		$this->assertEquals(NULL, $cultivations[$second]['rows'] ?? NULL);
		// L'API garde la période et les mois postés, quand le formulaire poste une liste de semaines (SeriesLib::buildHarvestFromForm())
		$this->assertEquals(Cultivation::MONTH, $cultivations[$second]['harvestPeriodExpected'] ?? NULL, 'une récolte postée par mois reste par mois');
		$this->assertEquals([$this->season.'-06', $this->season.'-07'], $cultivations[$second]['harvestMonthsExpected'] ?? NULL);

		// Une culture relue se renvoie telle quelle dans une nouvelle série
		$again = $this->callApi('POST', 'series', body: $this->getSeriesBody([$cultivations[$first]], ['name' => 'Test API Series relue']));

		$this->assertEquals(201, $again['status'], json_encode($again['body']));

	}

	/**
	 * `actionsTools` est la frise du formulaire (retour 141) : posé dans une culture de l'API, il ne crée pas de matériel
	 * (Series_0_1betaApi::getCreateInput()). `tasks`, que la frise ne poste plus (décidé le 2026-12-04), ne crée pas
	 * d'intervention.
	 */
	public function testCreateIgnoresFriseFields(): void {

		$eAction = new \work\Action([
			'name' => 'Action de la frise '.uniqid(),
			'structure' => $this->eStructure,
			'categories' => [$this->getCategoryCulture()['id']],
			'series' => TRUE,
		]);

		\work\ActionLib::create($eAction);

		$create = $this->callApi('POST', 'series', body: $this->getSeriesBody([
			$this->getCultivationBody($this->createPlant()['id'], [
				'tasks' => [['action' => $eAction['id'], 'week' => $this->season.'-W20']],
				'actionsTools' => [ACTION_PLANTATION => [1]],
			])
		], ['name' => 'Test API Series sans frise']));

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals(0, Task::model()->whereSeries($create['body']['id'] ?? 0)->whereAction($eAction)->count(), 'aucune intervention de la frise n\'est créée par l\'API');

	}

	/** Un champ que la série rend en lecture sans que sa création l'écrive est refusé, et rien ne se crée. */
	public function testCreateRefusesReadOnly(): void {

		$body = $this->getSeriesBody([$this->getCultivationBody($this->createPlant()['id'])], ['name' => 'Test API Series en lecture seule']);

		$response = $this->callApi('POST', 'series', body: $body + ['status' => Series::CLOSED]);

		$this->assertEquals([400, 'property_not_written'], [$response['status'], $response['body'][0]['code'] ?? NULL]);
		$this->assertEquals(0, Series::model()->whereName('Test API Series en lecture seule')->count(), 'le refus ne crée rien');

		$response = $this->callApi('POST', 'series', body: $body);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

	}

	/**
	 * La semaine d'une étape d'implantation qui n'existe pas est refusée sous `actions`. Avant, elle était écartée
	 * sans rien dire, et la série naissait sans son intervention de plantation (signalé par un intégrateur le 05/12 :
	 * 2027 n'a que 52 semaines).
	 */
	public function testCreateRejectsWeekThatDoesNotExist(): void {

		$create = $this->callApi('POST', 'series', body: $this->getSeriesBody([
			$this->getCultivationBody($this->createPlant()['id'], [
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'actions' => [ACTION_PLANTATION => '2027-W53'],
			])
		], ['name' => 'Test API Series semaine 53']));

		$this->assertEquals(400, $create['status'], json_encode($create['body']));
		$this->assertEquals(['Cultivation::actions.check'], array_column($create['body'], 'code'), 'seul le refus de la semaine sort');
		$this->assertEquals(0, Series::model()->whereStructure($this->eStructure)->whereName('Test API Series semaine 53')->count(), 'aucune série n\'est créée');

	}

	/**
	 * Une période de récolte sans mois ni semaine est l'absence de période : la culture naît sans récolte
	 * prévue. Une liste vide passait jusqu'en base, puis `Cultivation::getHarvestBounds()` y appelait
	 * `min()` au recalcul de la série, et la création rendait une erreur 500 (production, 16/12).
	 */
	public function testCreateWithEmptyHarvestPeriod(): void {

		foreach([Cultivation::MONTH => 'harvestMonthsExpected', Cultivation::WEEK => 'harvestWeeksExpected'] as $period => $property) {

			$name = 'Test API Series période vide '.$period;

			$create = $this->callApi('POST', 'series', body: $this->getSeriesBody([
				$this->getCultivationBody($this->createPlant()['id'], [
					'harvestPeriodExpected' => $period,
					'harvestMonthsExpected' => NULL,
					'harvestWeeksExpected' => NULL,
					$property => []
				])
			], ['name' => $name]));

			$this->assertEquals(201, $create['status'], $period.' : '.json_encode($create['body']));

			$eCultivation = Cultivation::model()
				->select(['harvestMonthsExpected', 'harvestWeeksExpected'])
				->whereSeries($create['body']['id'] ?? 0)
				->get();

			$this->assertEquals([NULL, NULL], [$eCultivation['harvestMonthsExpected'], $eCultivation['harvestWeeksExpected']], $period.' : la culture naît sans période de récolte');

		}

	}

	/**
	 * Une implantation refusée n'atteint pas le matériel des étapes, qui les lit : le refus sort sous seedling,
	 * sans erreur 500.
	 */
	public function testCreateRejectsUnknownSeedling(): void {

		foreach(['xyz', ['xyz']] as $seedling) {

			$create = $this->callApi('POST', 'series', body: $this->getSeriesBody([
				$this->getCultivationBody($this->createPlant()['id'], [
					'seedling' => $seedling,
					'actions' => [ACTION_PLANTATION => $this->season.'-W20'],
				])
			], ['name' => 'Test API Series implantation inconnue']));

			$this->assertEquals(400, $create['status'], json_encode($create['body']));
			$this->assertEquals(['Cultivation::seedling.check'], array_column($create['body'], 'code'));

		}

	}

	/**
	 * Une culture sans l'unité de sa répartition était refusée par le message de l'écran, « Rechargez la
	 * page puis recommencez » (relevé sur le bac à sable le 25/11). Chaque champ absent est maintenant
	 * refusé sous son nom.
	 */
	public function testCreateRejectsIncompleteCultivation(): void {

		$ePlant = \plant\Plant::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		$cultivation = $this->getCultivationBody($ePlant['id']);
		unset($cultivation['varietiesUnit'], $cultivation['varietiesTool']);

		$response = $this->callApi('POST', 'series', body: $this->getSeriesBody([$cultivation]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['Cultivation::varietiesUnit.missing', 'Cultivation::varietiesTool.missing'], array_column($response['body'], 'code'));
		$this->assertEquals('La propriété varietiesUnit manque dans le corps de la requête', $response['body'][0]['message'] ?? NULL);

	}

	/**
	 * Les listes du formulaire posées en tête du corps ne sont plus lues : sans `cultivations`, la série
	 * est refusée comme l'écran refuse une série sans espèce.
	 */
	public function testCreateIgnoresFormLists(): void {

		$ePlant = \plant\Plant::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		$response = $this->callApi('POST', 'series', body: $this->getSeriesBody([], [
			'plant' => [$ePlant['id']],
			'distance' => [Cultivation::SPACING]
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Series::plantsCheck', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Le corps court par espèces : sans `cultivations`, une culture neuve par espèce, comme l'écran la propose, et la
	 * série prend le nom de ses espèces et, en planches, les largeurs du plan de culture.
	 */
	public function testCreateFromPlants(): void {

		$ePlantFirst = $this->createPlant();
		$ePlantSecond = $this->createPlant();

		// Le décor ne règle pas de largeurs par défaut : le test pose celles qu'il relit, dans sa transaction
		\map\ConfigurationLib::updateProperties($this->eStructure, ['defaultBedWidth' => 75, 'defaultAlleyWidth' => 35]);

		$create = $this->callApi('POST', 'series', body: [
			'season' => $this->season,
			'cycle' => Series::ANNUAL,
			'use' => Series::BED,
			'mode' => Series::GREENHOUSE,
			'lengthTarget' => 30,
			'plants' => [$ePlantSecond['id'], $ePlantFirst['id']],
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSeries = Series::model()->select('id', 'name', 'plants', 'use', 'mode', 'bedWidth', 'alleyWidth', 'sequence')->whereId($create['body']['id'])->get();

		$this->assertEquals(2, $eSeries['plants']);
		$this->assertEquals(SeriesLib::buildDefaultName(new \Collection([
			new Cultivation(['plant' => \plant\Plant::model()->select('name')->whereId($ePlantFirst['id'])->get()]),
			new Cultivation(['plant' => \plant\Plant::model()->select('name')->whereId($ePlantSecond['id'])->get()]),
		])), $eSeries['name'], 'le nom de ses espèces');
		$this->assertEquals([Series::BED, Series::GREENHOUSE], [$eSeries['use'], $eSeries['mode']]);
		$this->assertEquals([75, 35], [$eSeries['bedWidth'], $eSeries['alleyWidth']], 'les largeurs du plan de culture');
		$this->assertTrue($eSeries['sequence']->empty());

		$cCultivation = Cultivation::model()
			->select('plant', 'varietiesUnit', 'distance', 'seedling', 'harvestPeriodExpected')
			->whereSeries($eSeries)
			->getCollection(NULL, NULL, 'plant');

		$plants = array_map(intval(...), array_keys($cCultivation->getArrayCopy()));
		sort($plants);

		$this->assertEquals([$ePlantFirst['id'], $ePlantSecond['id']], $plants, 'une culture par espèce');

		foreach($cCultivation as $eCultivation) {
			$this->assertEquals([Cultivation::PERCENT, Cultivation::SPACING, NULL, Cultivation::MONTH], [$eCultivation['varietiesUnit'], $eCultivation['distance'], $eCultivation['seedling'], $eCultivation['harvestPeriodExpected']], 'une culture neuve, comme l\'écran la propose');
		}

	}

	/**
	 * Le corps court par espèces refuse une espèce répétée, une espèce que la structure n'a pas, et des espèces posées
	 * avec un itinéraire, qui donne les siennes.
	 */
	public function testCreateFromPlantsRefused(): void {

		$ePlant = $this->createPlant();
		$ePlantForeign = $this->createPlantForeign();
		$eSequence = $this->createSequence(1);

		$body = ['season' => $this->season, 'cycle' => Series::ANNUAL, 'use' => Series::BLOCK, 'mode' => Series::OPEN_FIELD, 'areaTarget' => 100];

		foreach([
			'Series::plantsDuplicate' => ['plants' => [$ePlant['id'], $ePlant['id']]],
			'Series::plantsUnknown' => ['plants' => [$ePlant['id'], $ePlantForeign['id']]],
			'Series::plantsSequence' => ['plants' => [$ePlant['id']], 'sequence' => $eSequence['id']],
		] as $code => $more) {

			$response = $this->callApi('POST', 'series', body: $body + $more);

			$this->assertEquals(400, $response['status'], $code.' : '.json_encode($response['body']));
			$this->assertEquals([$code], array_column($response['body'], 'code'), $code);

		}

		foreach([['plants' => []], ['plants' => ['1']], ['plants' => 1]] as $more) {

			$response = $this->callApi('POST', 'series', body: $body + $more);
			$this->assertEquals(['Series::plantsCheck'], array_column($response['body'], 'code'), json_encode($more));

		}

		$this->assertEquals(0, Cultivation::model()->wherePlant('IN', [$ePlant['id'], $ePlantForeign['id']])->count(), 'aucune culture écrite');

	}

	/**
	 * Le nom par défaut tient dans la longueur d'un nom de série : dix espèces aux noms longs gardent celles qui y
	 * tiennent entières et finissent par « + … », que l'agent ne peut pas corriger puisqu'il ne nomme pas la série.
	 */
	public function testCreateFromPlantsLongNames(): void {

		$names = [];
		$plants = [];

		for($i = 1; $i <= 10; $i++) {

			$ePlant = $this->createPlant();
			$name = sprintf('Espèce %02d ', $i).uniqid().' '.str_repeat('à', 36);

			// Sans `build()` : le test pose le nom long qu'il relit
			\plant\Plant::model()->update($ePlant, ['name' => $name]);

			$names[] = $name;
			$plants[] = $ePlant['id'];

		}

		$create = $this->callApi('POST', 'series', body: [
			'season' => $this->season,
			'plants' => $plants,
			'cycle' => Series::ANNUAL,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'areaTarget' => 100,
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals(implode(' + ', array_slice($names, 0, 4)).' + …', Series::model()->select('name')->whereId($create['body']['id'])->get()['name'], 'les quatre espèces qui tiennent');

		// Avant « Radis » dans l'ordre alphabétique
		$long = 'A'.str_repeat('é', 299);

		$this->assertEquals(mb_substr($long, 0, \Filter::MAX_TEXT8_SIZE - 1).'…', SeriesLib::buildDefaultName(new \Collection([
			new Cultivation(['plant' => new \plant\Plant(['name' => $long])]),
			new Cultivation(['plant' => new \plant\Plant(['name' => 'Radis'])]),
		])), 'une première espèce trop longue coupée');

		$exact = 'A'.str_repeat('o', \Filter::MAX_TEXT8_SIZE - 9);

		$this->assertEquals($exact.' + Radis', SeriesLib::buildDefaultName(new \Collection([
			new Cultivation(['plant' => new \plant\Plant(['name' => $exact])]),
			new Cultivation(['plant' => new \plant\Plant(['name' => 'Radis'])]),
		])), 'un nom qui tient au caractère près, entier');

	}

	/**
	 * Le corps court par itinéraire : une culture par espèce de l'itinéraire, sa conduite et ses variétés recopiées,
	 * ses interventions déroulées, et la série prend le nom, l'utilisation du sol et les largeurs de l'itinéraire.
	 */
	public function testCreateFromSequenceShort(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSequence = $this->createSequence(2, 'Itinéraire court '.uniqid());
		$cCrop = $this->getCrops($eSequence);

		$eCropFirst = $cCrop->first();

		// Sans `build()`, qui borne l'écartement posté d'une culture d'itinéraire : le test pose la conduite qu'il relit
		\sequence\Crop::model()->update($eCropFirst, ['rows' => 3, 'plantSpacing' => 25, 'seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);

		$eVariety = $this->createVariety($eCropFirst['plant']);
		$this->createSliceCrop($eCropFirst, $eVariety, 100.0);

		foreach($cCrop as $eCrop) {
			$this->createFlow($eSequence, $eCrop);
		}

		$create = $this->callApi('POST', 'series', body: [
			'season' => $this->season,
			'sequence' => $eSequence['id'],
			'lengthTarget' => 25,
			'startWeek' => 12,
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSeries = Series::model()->select('id', 'name', 'plants', 'use', 'mode', 'bedWidth', 'alleyWidth', 'cycle', 'sequence', 'lengthTarget', 'areaTarget')->whereId($create['body']['id'])->get();

		// 25 m de planches de 80 cm et de passe-pieds de 40 cm font 30 m²
		$this->assertEquals([$eSequence['name'], 2, Series::BED, Series::OPEN_FIELD, 80, 40, Series::ANNUAL, 25, 30], [$eSeries['name'], $eSeries['plants'], $eSeries['use'], $eSeries['mode'], $eSeries['bedWidth'], $eSeries['alleyWidth'], $eSeries['cycle'], $eSeries['lengthTarget'], $eSeries['areaTarget']], 'la série de l\'itinéraire');
		$this->assertTrue($eSeries['sequence']->is($eSequence));

		$cCultivation = Cultivation::model()
			->select('id', 'crop', 'plant', 'rows', 'plantSpacing', 'seedling')
			->whereSeries($eSeries)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals($cCrop->getColumnCollection('plant')->getIds(), $cCultivation->getColumnCollection('plant')->getIds(), 'une culture par espèce de l\'itinéraire');

		$eCultivationFirst = $cCultivation->find(fn(Cultivation $eCultivation) => $eCultivation['crop']->is($eCropFirst))->first();

		$this->assertEquals([3, 25.0, Cultivation::YOUNG_PLANT_BOUGHT], [$eCultivationFirst['rows'], $eCultivationFirst['plantSpacing'], $eCultivationFirst['seedling']], 'la conduite de l\'itinéraire');

		$this->assertEquals([[$eVariety['id'], 100.0]], Slice::model()->select('variety', 'partPercent')->whereCultivation($eCultivationFirst)->getCollection()->makeArray(fn(Slice $eSlice) => [$eSlice['variety']['id'], $eSlice['partPercent']]), 'les variétés de l\'itinéraire');

		$this->assertEquals(\sequence\Flow::model()->whereSequence($eSequence)->count(), Task::model()->whereSeries($eSeries)->count(), 'une intervention par intervention de l\'itinéraire');

	}

	/**
	 * Le corps court par itinéraire : le cycle et la durée de vie viennent de l'itinéraire, même quand le corps les
	 * donne, et la saison comme l'itinéraire se passent aussi en chaînes de chiffres ; un itinéraire sans espèce et un
	 * corps sans itinéraire ni espèces n'écrivent aucune série.
	 */
	public function testCreateFromSequenceShortRefused(): void {

		$eSequence = $this->createSequence(1, 'Itinéraire court '.uniqid());

		// Saison et itinéraire en chaînes de chiffres, que la route lit comme des nombres
		$create = $this->callApi('POST', 'series', body: [
			'season' => (string)$this->season,
			'sequence' => (string)$eSequence['id'],
			'cycle' => Series::PERENNIAL,
			'perennialLifetime' => 3,
			'lengthTarget' => 50,
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSeries = Series::model()->select('cycle', 'perennialLifetime')->whereId($create['body']['id'])->get();
		$this->assertEquals([Series::ANNUAL, NULL], [$eSeries['cycle'], $eSeries['perennialLifetime']], 'le cycle de l\'itinéraire');

		$eSequenceEmpty = $this->createSequence(1, 'Itinéraire vide '.uniqid());
		\sequence\Crop::model()->whereSequence($eSequenceEmpty)->delete();

		foreach([
			'itinéraire sans espèce' => ['sequence' => $eSequenceEmpty['id'], 'lengthTarget' => 50],
			'ni itinéraire ni espèces' => ['name' => 'Série sans espèce', 'cycle' => Series::ANNUAL, 'use' => Series::BLOCK, 'mode' => Series::OPEN_FIELD, 'areaTarget' => 50],
		] as $case => $more) {

			$response = $this->callApi('POST', 'series', body: ['season' => $this->season] + $more);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals(['Series::plantsCheck'], array_column($response['body'], 'code'), $case);

		}

		$this->assertEquals(0, Series::model()->whereSequence($eSequenceEmpty)->count(), 'aucune série de l\'itinéraire vide');

	}

	/**
	 * L'objectif d'une série suit son utilisation du sol, comme à l'écran : une longueur de planches en planches,
	 * dont la surface se déduit, une surface en surface libre. Une série en planches créée avec une surface et sans
	 * longueur la perdait au premier enregistrement de l'écran, et son chiffre d'affaires prévisionnel avec (signalé
	 * le 2026-12-13 sur une série créée par le connecteur MCP).
	 */
	public function testTargetFollowsUse(): void {

		$eSequence = $this->createSequence(1, 'Itinéraire en planches '.uniqid());
		$cCrop = $this->getCrops($eSequence);
		$cultivations = array_values($cCrop->makeArray(fn($eCrop) => $this->getCultivationBody($eCrop['plant']['id'], ['crop' => $eCrop['id']])));

		$count = Series::model()->whereStructure($this->eStructure)->count();

		foreach([
			'itinéraire en planches et surface' => [['season' => $this->season, 'sequence' => $eSequence['id'], 'areaTarget' => 60], 'Series::areaTarget.bed'],
			'surface libre et longueur' => [$this->getSeriesBody([$this->getCultivationBody($cCrop->first()['plant']['id'])], ['lengthTarget' => 30]), 'Series::lengthTarget.block'],
		] as $case => [$body, $code]) {

			$response = $this->callApi('POST', 'series', body: $body);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals([$code], array_column($response['body'], 'code'), $case);

		}

		$this->assertEquals($count, Series::model()->whereStructure($this->eStructure)->count(), 'aucune série écrite');

		// Le formulaire de série poste la surface avec la longueur : la surface suit alors la longueur
		$both = $this->callApi('POST', 'series', body: $this->getSeriesBody($cultivations, ['sequence' => $eSequence['id'], 'use' => Series::BED, 'bedWidth' => 80, 'alleyWidth' => 40, 'lengthTarget' => 30, 'areaTarget' => 60]));
		$this->assertEquals(201, $both['status'], 'planches, longueur et surface : '.json_encode($both['body']));
		$this->assertEquals([36, 30], [$both['body']['areaTarget'], $both['body']['lengthTarget']], 'la surface d\'une série en planches suit sa longueur');

		$create = $this->callApi('POST', 'series', body: ['season' => $this->season, 'sequence' => $eSequence['id'], 'lengthTarget' => 25]);
		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSeriesBlock = $this->createSeries('Série en surface libre '.uniqid());

		$response = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['lengthTarget'], 'lengthTarget' => 30], get: ['id' => $eSeriesBlock['id']]);
		$this->assertEquals(400, $response['status'], 'longueur sur une série en surface libre : '.json_encode($response['body']));
		$this->assertEquals(['Series::lengthTarget.block'], array_column($response['body'], 'code'), 'longueur sur une série en surface libre');

		$response = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['areaTarget'], 'areaTarget' => 60], get: ['id' => $create['body']['id']]);
		$this->assertEquals(200, $response['status'], 'surface sur une série en planches qui a sa longueur : '.json_encode($response['body']));

		$eSeriesBed = Series::model()->select('areaTarget', 'lengthTarget')->whereId($create['body']['id'])->get();
		$this->assertEquals([30, 25], [$eSeriesBed['areaTarget'], $eSeriesBed['lengthTarget']], 'la surface de la série en planches reste celle de sa longueur');

		// Une série relue puis renvoyée entière porte encore la surface de la longueur qu'elle efface
		$clear = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['lengthTarget', 'areaTarget'], 'lengthTarget' => NULL, 'areaTarget' => 30], get: ['id' => $create['body']['id']]);
		$this->assertEquals(200, $clear['status'], 'longueur effacée, surface inchangée : '.json_encode($clear['body']));

		$eSeriesBed = Series::model()->select('areaTarget', 'lengthTarget')->whereId($create['body']['id'])->get();
		$this->assertEquals([NULL, NULL], [$eSeriesBed['areaTarget'], $eSeriesBed['lengthTarget']], 'une série en planches sans longueur visée n\'a plus de surface visée');

		$response = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['areaTarget'], 'areaTarget' => 60], get: ['id' => $create['body']['id']]);
		$this->assertEquals(['Series::areaTarget.bed'], array_column($response['body'], 'code'), 'une surface neuve sur une série en planches sans longueur : '.json_encode($response['body']));

		$update = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['areaTarget'], 'areaTarget' => 120], get: ['id' => $eSeriesBlock['id']]);
		$this->assertEquals(200, $update['status'], 'une surface sur une série en surface libre : '.json_encode($update['body']));

	}

	/**
	 * Une clé qui écrit les séries sans lire les itinéraires ne tire pas une série d'un itinéraire, ni par le corps
	 * court ni par le corps long : la série en recopierait la conduite et les interventions, qu'elle lirait ensuite
	 * dans la série. La même clé avec `production.sequence:read` crée les deux séries.
	 */
	public function testCreateFromSequenceRequiresSequenceScope(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSequence = $this->createSequence(1, 'Itinéraire sans droit '.uniqid());
		$cCrop = $this->getCrops($eSequence);

		foreach($cCrop as $eCrop) {
			$this->createFlow($eSequence, $eCrop);
		}

		$bodies = [
			'corps court' => [
				'season' => $this->season,
				'sequence' => $eSequence['id'],
				'lengthTarget' => 50,
			],
			'corps long' => $this->getSeriesBody(
				array_values($cCrop->makeArray(fn($eCrop) => $this->getCultivationBody($eCrop['plant']['id'], ['crop' => $eCrop['id']]))),
				[
					'sequence' => $eSequence['id'],
					'name' => 'Série d\'itinéraire sans droit',
					'use' => $eSequence['use'],
					'bedWidth' => $eSequence['bedWidth'],
					'alleyWidth' => $eSequence['alleyWidth'],
				]
			),
		];

		try {

			\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write'];

			foreach($bodies as $case => $body) {

				$response = $this->callApi('POST', 'series', body: $body);

				$this->assertEquals(403, $response['status'], $case.' : '.json_encode($response['body']));
				$this->assertEquals(['scope_not_allowed'], array_column($response['body'], 'code'), $case);

			}

			$this->assertEquals(0, Series::model()->whereSequence($eSequence)->count(), 'aucune série écrite');

			\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write', 'production.sequence:read'];

			foreach($bodies as $case => $body) {

				$response = $this->callApi('POST', 'series', body: $body);
				$this->assertEquals(201, $response['status'], $case.' avec le droit : '.json_encode($response['body']));

			}

		} finally {
			\api\ApiSetting::$devScopes = NULL;
		}

		$this->assertEquals(2, Series::model()->whereSequence($eSequence)->count(), 'les deux séries avec le droit');

	}

	/**
	 * Relier une série à un itinéraire par `PUT series/{id}`, corps entier ou `properties`, demande aussi de lire les
	 * itinéraires : la réponse dirait sinon si l'identifiant est un itinéraire de la structure. Délier (`sequence`
	 * nul) reste ouvert, et la même clé avec `production.sequence:read` relie la série.
	 */
	public function testUpdateSequenceRequiresSequenceScope(): void {

		$eSeries = $this->createSeries('Série sans droit '.uniqid());
		$eSequence = $this->createSequence(1, 'Itinéraire sans droit '.uniqid());

		$full = [
			'name' => 'Série sans droit',
			'use' => Series::BED,
			'mode' => Series::OPEN_FIELD,
			'sequence' => $eSequence['id'],
			'areaTarget' => NULL,
			'lengthTarget' => 100,
			'bedWidth' => 120,
			'alleyWidth' => 40,
			'season' => $this->season,
		];

		$bodies = [
			'properties' => ['properties' => ['sequence'], 'sequence' => $eSequence['id']],
			'corps entier' => $full,
		];

		try {

			\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write'];

			foreach($bodies as $case => $body) {

				$response = $this->callApi('PUT', 'series/{id}', body: $body, get: ['id' => $eSeries['id']]);

				$this->assertEquals(403, $response['status'], $case.' : '.json_encode($response['body']));
				$this->assertEquals(['scope_not_allowed'], array_column($response['body'], 'code'), $case);

			}

			$this->assertTrue(Series::model()->select('sequence')->whereId($eSeries['id'])->get()['sequence']->empty(), 'la série reste sans itinéraire');

			$unlink = $this->callApi('PUT', 'series/{id}', body: ['properties' => ['sequence'], 'sequence' => NULL], get: ['id' => $eSeries['id']]);
			$this->assertEquals(200, $unlink['status'], 'délier sans le droit : '.json_encode($unlink['body']));

			\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write', 'production.sequence:read'];

			$link = $this->callApi('PUT', 'series/{id}', body: $bodies['properties'], get: ['id' => $eSeries['id']]);
			$this->assertEquals(200, $link['status'], 'relier avec le droit : '.json_encode($link['body']));

		} finally {
			\api\ApiSetting::$devScopes = NULL;
		}

		$this->assertTrue(Series::model()->select('sequence')->whereId($eSeries['id'])->get()['sequence']->is($eSequence), 'la série reliée avec le droit');

	}

	/**
	 * Dérouler un itinéraire technique : c'est ce pour quoi un itinéraire existe. `sequence` le
	 * désigne, `crop` dit à chaque index de quelle espèce de l'itinéraire la mise en culture est
	 * l'exemplaire, et les interventions modèles deviennent des tâches datées.
	 */
	public function testCreateFromSequence(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSequence = $this->createSequence();
		$cCrop = $this->getCrops($eSequence);

		$this->assertTrue($cCrop->notEmpty(), 'l\'itinéraire porte des espèces');

		foreach($cCrop as $eCrop) {
			$this->createFlow($eSequence, $eCrop);
		}

		$flows = \sequence\Flow::model()->whereSequence($eSequence)->count();

		$count = $cCrop->count();

		$create = $this->callApi('POST', 'series', body: $this->getSeriesBody(
			array_values($cCrop->makeArray(fn($eCrop) => $this->getCultivationBody($eCrop['plant']['id'], ['crop' => $eCrop['id']]))),
			[
				'sequence' => $eSequence['id'],
				'name' => 'Test API Series depuis itinéraire',
				'use' => $eSequence['use'],
				'bedWidth' => $eSequence['bedWidth'],
				'alleyWidth' => $eSequence['alleyWidth'],
				'startWeek' => 10,
				'startYear' => 0
			]
		));

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$id = $create['body']['id'];

		$this->assertEquals($eSequence['id'], $create['body']['sequence'] ?? NULL, 'la série garde le lien vers son itinéraire');
		$this->assertEquals($count, Cultivation::model()->whereSeries($id)->count(), 'une mise en culture par espèce de l\'itinéraire');

		// Les interventions modèles de l'itinéraire deviennent des tâches de la série
		$this->assertTrue($flows > 0, 'l\'itinéraire porte des interventions à dérouler');
		$this->assertTrue(Task::model()->whereSeries($id)->count() > 0, 'les interventions sont devenues des tâches');

	}

	/**
	 * Une culture désigne son espèce dans l'itinéraire de la série, et non dans un autre itinéraire de
	 * la structure. Le formulaire ne propose que celles de l'itinéraire, l'API les désigne par leur
	 * référence : la construction le vérifie (Cultivation::properties(), `crop.sequence`).
	 */
	public function testCreateRejectsCropOfAnotherSequence(): void {

		$eSequence = $this->createSequence();
		$eSequenceOther = $this->createSequence();

		$cCropOther = $this->getCrops($eSequenceOther);

		$response = $this->callApi('POST', 'series', body: $this->getSeriesBody(
			array_values($cCropOther->makeArray(fn($eCrop) => $this->getCultivationBody($eCrop['plant']['id'], ['crop' => $eCrop['id']]))),
			[
				'sequence' => $eSequence['id'],
				'use' => $eSequence['use'],
				'bedWidth' => $eSequence['bedWidth'],
				'alleyWidth' => $eSequence['alleyWidth']
			]
		));

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertTrue(in_array('Cultivation::crop.sequence', array_column($response['body'], 'code')), json_encode($response['body']));

	}

	/**
	 * Une espèce d'une autre structure ne se met pas en culture ici. Le contrôle de
	 * Cultivation::plant.check compare les structures depuis le 9 septembre, là où il pesait
	 * Plant::canRead() : il refusait déjà ce cas pour un membre d'une seule structure, il le refuse
	 * maintenant pour tout le monde, API comprise.
	 */
	public function testCreateRejectsForeignPlant(): void {

		// Une espèce d'une autre structure vit dans la base de celle-ci : son numéro est absent de la base connectée
		$ePlantOther = new \plant\Plant(['id' => \plant\Plant::model()
			->select(['id' => new \Sql('MAX(id)', 'int')])
			->get()['id'] + 1000]);

		$response = $this->callApi('POST', 'series', body: $this->getSeriesBody([$this->getCultivationBody($ePlantOther['id'])]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Cultivation::plant.owned', $response['body'][0]['code'] ?? NULL);

	}

	/** Une série sans espèce n'a rien à mettre en terre. */
	public function testCreateRejectsWithoutPlant(): void {

		$response = $this->callApi('POST', 'series', body: $this->getSeriesBody([]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Series::plantsCheck', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Le corps long sans itinéraire : une série sans nom prend le nom de ses espèces, et en planches, sans largeurs,
	 * celles du plan de culture, comme le corps court par espèces. Ce que le corps donne reste.
	 */
	public function testCreateLongComposesNameAndWidths(): void {

		$ePlant = $this->createPlant();

		// Le décor ne règle pas de largeurs par défaut : le test pose celles qu'il relit, dans sa transaction
		\map\ConfigurationLib::updateProperties($this->eStructure, ['defaultBedWidth' => 75, 'defaultAlleyWidth' => 35]);

		$bed = ['use' => Series::BED, 'areaTarget' => NULL, 'lengthTarget' => 30];

		$body = $this->getSeriesBody([$this->getCultivationBody($ePlant['id'])], $bed);
		unset($body['name'], $body['sequence']);

		$create = $this->callApi('POST', 'series', body: $body);
		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSeries = Series::model()->select('name', 'bedWidth', 'alleyWidth')->whereId($create['body']['id'])->get();

		$this->assertEquals(SeriesLib::buildDefaultName(new \Collection([
			new Cultivation(['plant' => \plant\Plant::model()->select('name')->whereId($ePlant['id'])->get()]),
		])), $eSeries['name'], 'le nom de ses espèces');
		$this->assertEquals([75, 35], [$eSeries['bedWidth'], $eSeries['alleyWidth']], 'les largeurs du plan de culture');

		$given = $this->callApi('POST', 'series', body: $this->getSeriesBody([$this->getCultivationBody($ePlant['id'])], $bed + ['name' => 'Série nommée', 'bedWidth' => 90, 'alleyWidth' => 40]));
		$this->assertEquals(201, $given['status'], json_encode($given['body']));

		$eSeries = Series::model()->select('name', 'bedWidth', 'alleyWidth')->whereId($given['body']['id'])->get();
		$this->assertEquals(['Série nommée', 90, 40], [$eSeries['name'], $eSeries['bedWidth'], $eSeries['alleyWidth']], 'ce que le corps donne');

	}

	/**
	 * Une espèce absente de la base connectée, celle d'une autre structure comme un numéro qui n'existe nulle part, ne
	 * nomme pas la série : les deux refus sont les mêmes, et rien ne s'écrit. Un itinéraire absent posé avec les
	 * cultures ne fait pas composer la série, et ses deux refus sont aussi les mêmes.
	 */
	public function testCreateLongRefusesAbsentPlantAndSequenceAlike(): void {

		$maxPlant = (int)\plant\Plant::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
		$maxSequence = (int)\sequence\Sequence::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
		$ePlant = $this->createPlant();

		$bed = ['use' => Series::BED, 'areaTarget' => NULL, 'lengthTarget' => 30, 'name' => NULL];

		foreach([
			// Sans espèce nommée, pas de nom : l'espèce et le nom sont refusés
			'espèce' => [fn(int $offset) => $this->getSeriesBody([$this->getCultivationBody($maxPlant + $offset)], $bed), 'Series::name.check'],
			// Une culture sans itinéraire lu n'a pas d'espèce de l'itinéraire, refus pris avant le nom
			'itinéraire' => [fn(int $offset) => $this->getSeriesBody([$this->getCultivationBody($ePlant['id'])], $bed + ['sequence' => $maxSequence + $offset]), 'Cultivation::crop.missing'],
		] as $case => [$body, $expected]) {

			$series = Series::model()->count();

			$errors = [];

			foreach([1000, 999999] as $offset) {

				$response = $this->callApi('POST', 'series', body: $body($offset));

				$this->assertEquals(400, $response['status'], $case.' '.json_encode($response['body']));
				$errors[] = array_column($response['body'], 'code');

			}

			$this->assertEquals($errors[0], $errors[1], $case.' : les mêmes refus');
			$this->assertTrue(in_array($expected, $errors[0], TRUE), $case.' '.json_encode($errors[0]));
			$this->assertEquals($series, Series::model()->count(), $case.' : aucune série écrite');

		}

	}

	public function testReadUpdateDelete(): void {

		$eSeries = new Series([
			'structure' => $this->eStructure,
			'sequence' => new \sequence\Sequence(),
			'name' => 'Test API Series',
			'cycle' => 'annual',
			'use' => 'block',
			'mode' => 'open-field',
			'season' => $this->season,
			'plants' => 1,
			'areaTarget' => 100,
			'perennialFirst' => new Series(),
			'duplicateOf' => new Series()
		]);

		SeriesLib::create($eSeries);

		$id = $eSeries['id'];

		$read = $this->callApi('GET', 'series/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('Test API Series', $read['body']['name'] ?? NULL);

		$update = $this->callApi('PUT', 'series/{id}', body: [
			'name' => 'Test API Series 2',
			'use' => 'block',
			'mode' => 'open-field',
			'sequence' => NULL,
			'areaTarget' => 200,
			'lengthTarget' => NULL,
			'bedWidth' => NULL,
			'alleyWidth' => NULL,
			'season' => $this->season
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Series 2', $update['body']['name'] ?? NULL);

		$delete = $this->callApi('DELETE', 'series/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'series/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testCloseAndOpen(): void {

		$id = $this->createSeries('Série à clôturer')['id'];

		$close = $this->callApi('PATCH', 'series/{id}/close', body: ['outcome' => Series::SUCCESS, 'comment' => '<p>Bonne saison</p>'], get: ['id' => $id]);

		$this->assertEquals(200, $close['status']);
		$this->assertEquals(Series::CLOSED, $close['body']['status'] ?? NULL);
		$this->assertEquals(Series::SUCCESS, $close['body']['outcome'] ?? NULL);
		$this->assertEquals('<main><p>Bonne saison</p></main>', $close['body']['comment'] ?? NULL);

		$closeAgain = $this->callApi('PATCH', 'series/{id}/close', body: [], get: ['id' => $id]);

		$this->assertEquals(412, $closeAgain['status']);
		$this->assertEquals('accept_close', $closeAgain['body'][0]['code'] ?? NULL);

		$open = $this->callApi('PATCH', 'series/{id}/open', get: ['id' => $id]);

		$this->assertEquals(200, $open['status']);
		$this->assertEquals(Series::OPEN, $open['body']['status'] ?? NULL);
		$this->assertTrue(array_key_exists('outcome', $open['body']));
		$this->assertEquals(NULL, $open['body']['outcome']);

		$openAgain = $this->callApi('PATCH', 'series/{id}/open', get: ['id' => $id]);

		$this->assertEquals(412, $openAgain['status']);
		$this->assertEquals('accept_open', $openAgain['body'][0]['code'] ?? NULL);

		$closeEmpty = $this->callApi('PATCH', 'series/{id}/close', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $closeEmpty['status']);
		$this->assertTrue(array_key_exists('outcome', $closeEmpty['body']));
		$this->assertEquals(NULL, $closeEmpty['body']['outcome']);
		$this->assertEquals('<main><p>Bonne saison</p></main>', $closeEmpty['body']['comment'] ?? NULL);

	}

	public function testCloseRejectsUnknownOutcome(): void {

		$response = $this->callApi('PATCH', 'series/{id}/close', body: ['outcome' => 'perhaps'], get: ['id' => $this->createSeries('Série au dénouement inconnu')['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Series::outcome.check', $response['body'][0]['code'] ?? NULL);

	}

	public function testCloseRejectsPlainTextComment(): void {

		$id = $this->createSeries('Série aux notes en texte brut')['id'];

		$response = $this->callApi('PATCH', 'series/{id}/close', body: ['comment' => 'Bonne saison'], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Series::comment.html', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(str_contains($response['body'][0]['message'] ?? '', 'HTML'));
		$this->assertEquals(Series::OPEN, Series::model()->select('status')->whereId($id)->getValue('status'));

	}

	public function testCloseRejectsPerennial(): void {

		$response = $this->callApi('PATCH', 'series/{id}/close', body: [], get: ['id' => $this->createSeriesPerennial()['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_close', $response['body'][0]['code'] ?? NULL);

	}

	public function testCloseIsScopedToStructure(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		// Insertion directe : createSeries() pose la structure du décor, et le cas veut une série d'une
		// autre structure, dont build() n'aurait aucune valeur à refuser.
		$eSeriesForeign = new Series([
			'structure' => $this->getStructureForeign(),
			'name' => 'Série étrangère',
			'cycle' => Series::ANNUAL,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->season,
			'plants' => 0
		]);

		Series::model()->insert($eSeriesForeign);

		$response = $this->callApi('PATCH', 'series/{id}/close', body: [], get: ['id' => $eSeriesForeign['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(Series::OPEN, Series::model()->select('status')->whereId($eSeriesForeign['id'])->getValue('status'));

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'series/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationError(): void {

		// 'use' => 'bed' requiert 'bedWidth' (cf Series::build(), callback 'bedWidth.prepare')
		$response = $this->callApi('POST', 'series', body: [
			'sequence' => NULL,
			'name' => 'Test API Series',
			'cycle' => 'annual',
			'use' => 'bed',
			'mode' => 'open-field',
			'season' => $this->season,
			'areaTarget' => NULL,
			'lengthTarget' => 100,
			'bedWidth' => NULL,
			'alleyWidth' => NULL
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/**
	 * Une série sans `use` est refusée sur `use`. Relevé en production le 2026-10-06 : les largeurs
	 * de planche et de passe-pied lisaient `use` resté non posé, et la création levait.
	 */
	public function testCreateRejectsWithoutUse(): void {

		$response = $this->callApi('POST', 'series', body: [
			'sequence' => NULL,
			'name' => 'Test API Series',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->season,
			'areaTarget' => NULL,
			'lengthTarget' => 100,
			'bedWidth' => 120,
			'alleyWidth' => 40
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['Series::use.check'], array_column($response['body'], 'code'));
		$this->assertTrue(AlertUi::getError('Series::use.check') !== NULL, 'le refus a un message à afficher');

	}

}
?>
