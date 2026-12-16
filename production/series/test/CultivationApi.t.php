<?php
namespace series;

/**
 * Test bout-en-bout de l'API publique series\Cultivation (production/series/api/Cultivation_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=series file=CultivationApi
 */
class CultivationApiTest extends \dev\ApiTest {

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
		return new CultivationModel();
	}

	protected function createPlant(): \plant\Plant {

		$plant = $this->callApi('POST', 'plant', body: [
			'name' => 'Test API Plant for Cultivation '.uniqid(),
			'color' => '#123456',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => 10,
			'seedsSafetyMargin' => 5
		]);

		return \plant\Plant::model()->select(['id'])->whereId($plant['body']['id'])->get();

	}

	protected function createSeries(\structure\Structure $eStructure = new \structure\Structure()): Series {

		$eSeries = new Series([
			'structure' => $eStructure->empty() ? $this->eStructure : $eStructure,
			'sequence' => new \sequence\Sequence(),
			'name' => 'Test API Series for Cultivation',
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

		return $eSeries;

	}

	/**
	 * Une culture posée par CultivationLib::create(), sans passer par l'API, pour les tests qui
	 * éprouvent la lecture, la modification et la suppression.
	 */
	protected function createCultivation(\plant\Plant $ePlant, ?Series $eSeries = NULL): Cultivation {

		$eSeries ??= $this->createSeries();

		$eCultivation = new Cultivation([
			'structure' => $this->eStructure,
			'season' => $this->season,
			'series' => $eSeries,
			'sequence' => new \sequence\Sequence(),
			'crop' => new \sequence\Crop(),
			'plant' => $ePlant,
			'distance' => Cultivation::SPACING,
			'rows' => NULL,
			'rowSpacing' => NULL,
			'plantSpacing' => NULL,
			'density' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => new \work\Tool(),
			'mainUnit' => Cultivation::KG,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'cSlice' => new \Collection()
		]);

		CultivationLib::create($eCultivation);

		return $eCultivation;

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'seriesCultivationList', get: ['start' => 1, 'limit' => 20, 'season' => $this->season]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	/**
	 * La correlation `varieties` ne typait que la sortie (`fn(\ApiData $data, Cultivation $e)`), alors
	 * que convertProperties() l'appelle aussi en entrée avec la valeur du corps : un POST ou un PUT
	 * complet levait une TypeError, rendue en 500. La correlation sert maintenant les deux sens, et la
	 * répartition se poste dans la forme où elle se lit.
	 */
	public function testCreateWithVarieties(): void {

		$ePlant = $this->createPlant();
		$eSeries = $this->createSeries();

		$create = $this->callApi('POST', 'seriesCultivation', body: [
			'series' => $eSeries['id'],
			'plant' => $ePlant['id'],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => NULL,
			'harvestWeeksExpected' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => [['variety' => NULL, 'partPercent' => 100]]
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals(1, count($create['body']['varieties'] ?? []), 'la part postée est enregistrée');
		$this->assertEquals(100.0, $create['body']['varieties'][0]['partPercent'] ?? NULL);

	}

	/**
	 * L'API garde la période et les mois postés, quand le formulaire de série poste une liste de semaines
	 * (SeriesLib::buildHarvestFromForm()).
	 */
	public function testCreateKeepsHarvestMonths(): void {

		$ePlant = $this->createPlant();
		$eSeries = $this->createSeries();

		$create = $this->callApi('POST', 'seriesCultivation', body: [
			'series' => $eSeries['id'],
			'plant' => $ePlant['id'],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => [$this->season.'-05', $this->season.'-06'],
			'harvestWeeksExpected' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => [['variety' => NULL, 'partPercent' => 100]]
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals(Cultivation::MONTH, $create['body']['harvestPeriodExpected'] ?? NULL, 'une récolte postée par mois reste par mois');
		$this->assertEquals([$this->season.'-05', $this->season.'-06'], $create['body']['harvestMonthsExpected'] ?? NULL);

	}

	/**
	 * La série se charge avant la construction, bornée à la structure, et la construction la refuse
	 * encore close (Cultivation::properties(), `series.open`). Une série absente ou inconnue de la
	 * structure est refusée sous les clés de la construction, `series.missing` et `series.check`, et
	 * non comme une série clôturée.
	 */
	public function testCreateRejectsSeries(): void {

		$ePlant = $this->createPlant();

		$missing = $this->callApi('POST', 'seriesCultivation', body: ['plant' => $ePlant['id']]);

		$this->assertEquals(400, $missing['status']);
		$this->assertEquals('Cultivation::series.missing', $missing['body'][0]['code'] ?? NULL);

		$unknown = $this->callApi('POST', 'seriesCultivation', body: ['series' => 999999999, 'plant' => $ePlant['id']]);

		$this->assertEquals(400, $unknown['status']);
		$this->assertEquals('Cultivation::series.check', $unknown['body'][0]['code'] ?? NULL);
		$this->assertTrue(str_contains($unknown['body'][0]['message'] ?? '', 'series'), 'le refus nomme le champ');

		// La série d'une autre structure reçoit le refus d'une série inconnue : rien ne dit qu'elle existe
		$eSeriesOther = $this->createSeries(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		$other = $this->callApi('POST', 'seriesCultivation', body: ['series' => $eSeriesOther['id'], 'plant' => $ePlant['id']]);

		$this->assertEquals([400, 'Cultivation::series.check'], [$other['status'], $other['body'][0]['code'] ?? NULL], json_encode($other['body']));
		$this->assertEquals($unknown['body'], $other['body'], 'le même refus qu\'une série inconnue');
		$this->assertEquals(0, Cultivation::model()->whereSeries($eSeriesOther)->count(), 'aucune culture posée sur la série de l\'autre structure');

		$eSeries = $this->createSeries();
		Series::model()->update($eSeries, ['status' => Series::CLOSED]);

		$closed = $this->callApi('POST', 'seriesCultivation', body: [
			'series' => $eSeries['id'],
			'plant' => $ePlant['id'],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => NULL,
			'harvestWeeksExpected' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => []
		]);

		$this->assertEquals(400, $closed['status'], json_encode($closed['body']));
		$this->assertEquals('Cultivation::series.open', $closed['body'][0]['code'] ?? NULL);
		$this->assertTrue(($closed['body'][0]['message'] ?? '') !== '', 'le refus porte un message');

	}

	public function testUpdateWithVarieties(): void {

		$eCultivation = $this->createCultivation($this->createPlant());

		$update = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'yieldExpected' => 12.5,
			'mainUnit' => Cultivation::KG,
			'unitWeight' => NULL,
			'bunchWeight' => NULL,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => NULL,
			'harvestWeeksExpected' => NULL,
			'plant' => $eCultivation['plant']['id'],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => [['variety' => NULL, 'partPercent' => 100]]
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertEquals(12.5, $update['body']['yieldExpected'] ?? NULL);
		$this->assertEquals(100.0, $update['body']['varieties'][0]['partPercent'] ?? NULL);

		// La répartition relue se renvoie telle quelle
		$again = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['plant', 'varietiesUnit', 'varietiesTool', 'varieties'],
			'plant' => $update['body']['plant'],
			'varietiesUnit' => $update['body']['varietiesUnit'],
			'varietiesTool' => $update['body']['varietiesTool'],
			'varieties' => $update['body']['varieties']
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(200, $again['status'], json_encode($again['body']));
		$this->assertEquals($update['body']['varieties'][0]['variety'] ?? NULL, $again['body']['varieties'][0]['variety'] ?? NULL);

	}

	/**
	 * Une espèce, une conduite, une implantation ou une période de récolte refusée ne fait plus lever les
	 * étapes qui la lisent. Relevé par le tour des routes d'écriture (dev\ApiWriteTourTest) : chacune
	 * répondait 500, « Property … is not set ».
	 */
	public function testCreateRejectsWrongTypes(): void {

		$ePlant = $this->createPlant();
		$eSeries = $this->createSeries();

		$body = [
			'series' => $eSeries['id'],
			'plant' => $ePlant['id'],
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => NULL,
			'harvestWeeksExpected' => NULL,
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => []
		];

		foreach(['plant' => 'x', 'distance' => ['x'], 'seedling' => ['x'], 'harvestPeriodExpected' => ['x']] as $property => $value) {

			$create = $this->callApi('POST', 'seriesCultivation', body: [$property => $value] + $body);

			$this->assertEquals(400, $create['status'], $property.' '.json_encode($create['body']));
			$this->assertTrue(in_array('Cultivation::'.$property.'.check', array_column($create['body'], 'code')), $property.' '.json_encode($create['body']));

		}

	}

	/**
	 * Une répartition qui n'est pas un tableau est refusée. Relevé par le tour des routes d'écriture
	 * (dev\ApiWriteTourTest) : l'étape de varieties déclarait un tableau, et une chaîne faisait
	 * lever PHP. Une variété ou une part d'un autre type reçoit le refus de la forme de la culture,
	 * `Cultivation::varieties.type`, et non celui d'une répartition vide d'un itinéraire.
	 */
	public function testUpdateRejectsWrongShapes(): void {

		$eCultivation = $this->createCultivation($this->createPlant());

		$update = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['plant', 'varietiesUnit', 'varietiesTool', 'varieties'],
			'plant' => $eCultivation['plant']['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => 'x'
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(400, $update['status'], json_encode($update['body']));
		$this->assertEquals('Cultivation::varieties.type', $update['body'][0]['code'] ?? NULL);

		$warnings = \dev\ErrorPhpLib::countErrors();

		$variety = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['plant', 'varietiesUnit', 'varietiesTool', 'varieties'],
			'plant' => $eCultivation['plant']['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => NULL,
			'varieties' => [['variety' => ['x'], 'partPercent' => 100]]
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(400, $variety['status'], json_encode($variety['body']));
		$this->assertEquals('Cultivation::varieties.type', $variety['body'][0]['code'] ?? NULL);
		$this->assertEquals(0, \dev\ErrorPhpLib::countErrors() - $warnings, 'aucun avertissement PHP');

		// Une part qui n'est pas un nombre est refusée sous la même forme, dans l'unité de la culture comme
		// dans une autre, qui n'est pas lue
		foreach([['partPercent' => ['x']], ['partPercent' => 100, 'partArea' => 'x']] as $parts) {

			$part = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
				'properties' => ['plant', 'varietiesUnit', 'varietiesTool', 'varieties'],
				'plant' => $eCultivation['plant']['id'],
				'varietiesUnit' => Cultivation::PERCENT,
				'varietiesTool' => NULL,
				'varieties' => [['variety' => NULL] + $parts]
			], get: ['id' => $eCultivation['id']]);

			$this->assertEquals(400, $part['status'], json_encode($part['body']));
			$this->assertEquals('Cultivation::varieties.type', $part['body'][0]['code'] ?? NULL, json_encode($parts));

		}

	}

	/**
	 * Cultivation_0_1betaApi::getStandalonePropertiesUpdate() déclare 3 groupes, dont
	 * ['plant', 'varietiesUnit', 'varietiesTool', 'varieties'] : un champ hors de ces groupes (ici
	 * 'yieldExpected') se modifie seul.
	 */
	public function testStandaloneUpdateSingleField(): void {

		$eCultivation = $this->createCultivation($this->createPlant());

		$update = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['yieldExpected'],
			'yieldExpected' => 12.5
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(12.5, $update['body']['yieldExpected'] ?? NULL);

	}

	/**
	 * 'harvestPeriodExpected' est groupé avec 'harvestMonthsExpected'/'harvestWeeksExpected' : un PUT
	 * standalone qui n'en cite qu'un seul doit être rejeté, cf ModuleApi::validateStandalonePropertiesUpdate().
	 */
	public function testStandaloneUpdateGroupPartialIsRejected(): void {

		$eCultivation = $this->createCultivation($this->createPlant());

		$response = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['harvestPeriodExpected'],
			'harvestPeriodExpected' => 'week'
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('property_together', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * 'actions' ne fait partie de CultivationLib::getPropertiesUpdate() que pour $origin !== 'api' :
	 * côté API, doit être rejeté en standalone, pas silencieusement accepté. Le module la décrit, elle
	 * est donc refusée comme non modifiable.
	 */
	public function testStandaloneUpdateUnknownPropertyIsRejected(): void {

		$eCultivation = $this->createCultivation($this->createPlant());

		$response = $this->callApi('PUT', 'seriesCultivation/{id}', body: [
			'properties' => ['actions'],
			'actions' => []
		], get: ['id' => $eCultivation['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('property_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	public function testReadDelete(): void {

		// CultivationLib::canDelete() interdit de supprimer la dernière culture d'une série : on en crée
		// une seconde dans la même série pour pouvoir tester une suppression qui aboutit.
		$eSeries = $this->createSeries();
		$eCultivation = $this->createCultivation($this->createPlant(), $eSeries);
		$this->createCultivation($this->createPlant(), $eSeries);
		$id = $eCultivation['id'];

		$read = $this->callApi('GET', 'seriesCultivation/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($eCultivation['plant']['id'], $read['body']['plant'] ?? NULL);
		$this->assertEquals([], $read['body']['varieties'] ?? NULL);

		$delete = $this->callApi('DELETE', 'seriesCultivation/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'seriesCultivation/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'seriesCultivation/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
