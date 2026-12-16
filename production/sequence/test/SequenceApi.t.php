<?php
namespace sequence;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Test bout-en-bout des trois ressources de l'itinéraire technique : sequence\Sequence,
 * sequence\Crop et sequence\Flow (production/sequence/api/).
 *
 * Le cas central est la création d'un itinéraire, qui n'est pas un create ordinaire : les espèces
 * s'envoient avec lui sous `plantsList`, et SequenceLib::create() en fait autant de cultures.
 *
 * L'itinéraire, ses espèces et ses interventions se posent par le décor de `series`
 * (`\series\SeriesFixtureTest`), dans la transaction de la méthode. Le témoin d'une autre
 * structure est un numéro que la base de la structure ne porte pas, sauf pour l'espèce d'une culture,
 * posée dans la base connectée sous la seconde structure du décor.
 *
 * Lancement : dev/test package=sequence file=SequenceApi
 */
class SequenceApiTest extends \series\SeriesFixtureTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	/**
	 * Un itinéraire du décor qui porte deux espèces, et sur chacune une intervention et une part
	 * variétale : la liste des cultures ne vérifie l'identifiant des parts que s'il y en a. Il est relu
	 * par la sélection que la ressource expose, le compteur `plants` étant celui que
	 * `SequenceLib::create()` a posé.
	 */
	private function getSequenceComplete(): Sequence {

		return $this->once('sequenceComplete', function() {

			$eSequence = $this->createSequence();

			foreach($this->getCrops($eSequence) as $eCrop) {
				$this->createFlow($eSequence, $eCrop);
				$this->createSliceCrop($eCrop, $this->createVariety($eCrop['plant']));
			}

			return Sequence::model()
				->select(Sequence::getSelection())
				->whereId($eSequence['id'])
				->get();

		});

	}

	/** Un itinéraire d'une autre structure vit dans la base de celle-ci : son numéro est absent de la base connectée. */
	private function getSequenceOther(): Sequence {

		return new Sequence(['id' => Sequence::model()
			->select(['id' => new \Sql('MAX(id)', 'int')])
			->get()['id'] + 1000]);

	}

	private function getPlants(int $count): \Collection {

		return \plant\Plant::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_DESC])
			->getCollection(0, $count);

	}

	public function testList(): void {

		$this->getSequenceComplete();

		$response = $this->callApi('GET', 'sequenceList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0, 'la structure de référence a des itinéraires');

	}

	public function testRead(): void {

		$eSequence = $this->getSequenceComplete();

		$response = $this->callApi('GET', 'sequence/{id}', get: ['id' => $eSequence['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eSequence['name'], $response['body']['name'] ?? NULL);
		$this->assertEquals($eSequence['plants'], $response['body']['plants'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('author', $response['body']));

	}

	/** Un itinéraire d'une autre structure ne se lit pas. */
	public function testReadIsScopedToStructure(): void {

		$eSequenceOther = $this->getSequenceOther();

		$response = $this->callApi('GET', 'sequence/{id}', get: ['id' => $eSequenceOther['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/** Les espèces envoyées avec l'itinéraire deviennent ses cultures, et le compteur les compte. */
	public function testCreate(): void {

		$cPlant = $this->getPlants(2);

		$this->assertEquals(2, $cPlant->count(), 'la structure a au moins deux espèces');

		$create = $this->callApi('POST', 'sequence', body: [
			'name' => 'Itinéraire de test API '.uniqid(),
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'description' => NULL,
			'use' => Sequence::BED,
			'bedWidth' => 80,
			'alleyWidth' => 40,
			'plantsList' => $cPlant->getIds()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(2, $create['body']['plants'] ?? NULL, 'le compteur suit les espèces envoyées');

		$id = $create['body']['id'];

		$crops = $this->callApi('GET', 'sequence/{id}/cropsList', get: ['id' => $id]);

		$this->assertEquals(200, $crops['status']);
		$this->assertEquals(2, $crops['body']['count'], 'une culture par espèce');

		// Les cultures sortent triées par nom d'espèce (CropLib::sortByPlant()), pas dans l'ordre envoyé
		$plants = array_column($crops['body']['list'], 'plant');
		sort($plants);

		$expected = $cPlant->getIds();
		sort($expected);

		$this->assertEquals($expected, $plants, 'les cultures portent les espèces envoyées');

	}

	/**
	 * Une espèce d'une autre structure ne fonde pas un itinéraire. Le contrôle est ici et non dans
	 * `plantsList.check`, dont le canRead() ne peut rien dire sans membre connecté.
	 */
	public function testCreateRejectsForeignPlant(): void {

		// Une espèce d'une autre structure vit dans la base de celle-ci : son numéro est absent de la base connectée
		$ePlantOther = new \plant\Plant(['id' => \plant\Plant::model()
			->select(['id' => new \Sql('MAX(id)', 'int')])
			->get()['id'] + 1000]);

		$response = $this->callApi('POST', 'sequence', body: [
			'name' => 'Itinéraire à espèce étrangère',
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'description' => NULL,
			'use' => Sequence::BED,
			'bedWidth' => 80,
			'alleyWidth' => 40,
			'plantsList' => [$ePlantOther['id']]
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_plant', $response['body'][0]['code'] ?? NULL);

	}

	/** Un itinéraire sans espèce n'a rien à dérouler : la construction le refuse. */
	public function testCreateRejectsWithoutPlants(): void {

		$response = $this->callApi('POST', 'sequence', body: [
			'name' => 'Itinéraire sans espèce',
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'description' => NULL,
			'use' => Sequence::BED,
			'bedWidth' => 80,
			'alleyWidth' => 40,
			'plantsList' => []
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	public function testUpdate(): void {

		$eSequence = $this->getSequenceComplete();

		$name = 'Itinéraire modifié '.uniqid();

		$response = $this->callApi('PUT', 'sequence/{id}', body: [
			'properties' => ['name'],
			'name' => $name
		], get: ['id' => $eSequence['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($name, $response['body']['name'] ?? NULL);

	}

	/** Les cultures d'un itinéraire, avec la répartition de leurs variétés. */
	public function testCropsList(): void {

		$eSequence = $this->getSequenceComplete();

		$response = $this->callApi('GET', 'sequence/{id}/cropsList', get: ['id' => $eSequence['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

		$crop = $response['body']['list'][0];

		$this->assertEquals($eSequence['id'], $crop['sequence']);
		$this->assertTrue(array_key_exists('varieties', $crop), 'la répartition des variétés accompagne la culture');

		// Sans identifiant dans la sous-sélection, une collection fille rend NULL et une notice
		foreach($crop['varieties'] as $slice) {
			$this->assertTrue(($slice['id'] ?? NULL) > 0, 'chaque part porte son identifiant');
		}

	}

	/** Une culture naît dans un itinéraire désigné, et pas dans celui d'une autre structure. */
	public function testCropCreateRejectsForeignSequence(): void {

		$eSequenceOther = $this->getSequenceOther();

		$response = $this->callApi('POST', 'sequenceCrop', body: [
			'sequence' => $eSequenceOther['id'],
			'plant' => $this->getPlants(1)->first()['id'],
			'distance' => Crop::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Crop::KG,
			'varieties' => [],
			'actions' => []
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_sequence', $response['body'][0]['code'] ?? NULL);

	}

	private function getCropBody(Sequence $eSequence, \plant\Plant $ePlant): array {

		return [
			'sequence' => $eSequence['id'],
			'plant' => $ePlant['id'],
			'distance' => Crop::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL,
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'yieldExpected' => NULL,
			'mainUnit' => Crop::KG,
			'varieties' => [],
			'actions' => []
		];

	}

	/**
	 * Une conduite ou une implantation refusée ne fait plus lever les étapes qui la lisent. Relevé par le
	 * tour des routes d'écriture (dev\ApiWriteTourTest) : chacune répondait 500, « Property … is not set ».
	 */
	public function testCropCreateRejectsWrongTypes(): void {

		$eSequence = $this->createSequence(1);
		$ePlant = $this->createPlant();

		foreach(['distance', 'seedling'] as $property) {

			$response = $this->callApi('POST', 'sequenceCrop', body: [$property => ['x']] + $this->getCropBody($eSequence, $ePlant));

			$this->assertEquals(400, $response['status'], $property.' '.json_encode($response['body']));
			$this->assertTrue(in_array('Crop::'.$property.'.check', array_column($response['body'], 'code')), $property.' '.json_encode($response['body']));

		}

	}

	/**
	 * L'espèce d'une culture se borne par la structure de l'itinéraire, et non par les adhésions du
	 * compte sous lequel l'API écrit : une espèce de la structure entre dans son itinéraire.
	 */
	public function testCropCreateAcceptsOwnPlant(): void {

		$eSequence = $this->createSequence(1);
		$ePlant = $this->createPlant();

		$response = $this->callApi('POST', 'sequenceCrop', body: $this->getCropBody($eSequence, $ePlant));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals($ePlant['id'], $response['body']['plant'] ?? NULL);
		$this->assertEquals($eSequence['id'], $response['body']['sequence'] ?? NULL);

	}

	/**
	 * Une espèce qui porte une autre structure est refusée, y compris quand le compte sous lequel l'API
	 * écrit est membre de cette structure : le temps de l'appel, ce compte est une personne de la seconde
	 * structure du décor.
	 */
	public function testCropCreateRejectsForeignPlant(): void {

		$eStructureForeign = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$eMember = \structure\Member::model()
			->select(['user'])
			->whereStructure($eStructureForeign)
			->whereStructureStatus(\structure\Member::ACTIVE)
			->whereStatus(\structure\Member::IN)
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eMember->notEmpty(), 'la seconde structure du décor porte un membre actif') === FALSE) {
			return;
		}

		$eSequence = $this->createSequence(1);

		$ePlant = new \plant\Plant([
			'name' => 'Espèce témoin '.uniqid(),
			'structure' => $eStructureForeign,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Écrite sans `PlantLib::create()` ni `build()` : le produit ne range jamais l'espèce d'une structure dans la
		// base d'une autre, et c'est cet état que l'étape doit refuser. `createPlantForeign()` du décor ne convient pas :
		// sa structure témoin est quelconque, quand le cas demande une structure dont le compte de l'appel est membre
		\plant\Plant::model()->insert($ePlant);

		$apiUserId = \user\UserSetting::$apiUserId;
		$eUserOnline = \user\ConnectionLib::getOnline();

		\user\UserSetting::$apiUserId = $eMember['user']['id'];
		\structure\MemberLib::clearCache();

		try {
			$response = $this->callApi('POST', 'sequenceCrop', body: $this->getCropBody($eSequence, $ePlant));
			$isMember = \structure\StructureLib::getById($eStructureForeign['id'])->canWrite();
		} finally {
			\user\UserSetting::$apiUserId = $apiUserId;
			\structure\MemberLib::clearCache();
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		$this->assertTrue($isMember, 'le compte de l\'appel est membre de la structure de l\'espèce');
		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals('Crop::plant.check', $response['body'][0]['code'] ?? NULL);

	}

	/** Les interventions d'un itinéraire, avec leur fenêtre en semaines relatives. */
	public function testFlowsList(): void {

		$eSequence = $this->getSequenceComplete();

		$response = $this->callApi('GET', 'sequence/{id}/flowsList', get: ['id' => $eSequence['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0, 'l\'itinéraire porte des interventions');

		$flow = $response['body']['list'][0];

		$this->assertEquals($eSequence['id'], $flow['sequence']);
		$this->assertTrue(array_key_exists('action', $flow));
		$this->assertTrue(array_key_exists('weekOnly', $flow) and array_key_exists('weekStart', $flow));

	}

	/** Une intervention rattachée à une culture d'un autre itinéraire est refusée. */
	public function testFlowCreateRejectsForeignCrop(): void {

		$eSequence = $this->getSequenceComplete();

		$eCropOther = $this->getCrops($this->createSequence(1, 'Autre itinéraire du décor'))->first();

		$this->assertTrue($eCropOther->notEmpty(), 'une autre culture existe dans la structure');

		$eAction = \work\ActionLib::getByStructure($this->eStructure, fqn: ACTION_RECOLTE);

		$response = $this->callApi('POST', 'sequenceFlow', body: [
			'sequence' => $eSequence['id'],
			'crop' => $eCropOther['id'],
			'action' => $eAction['id'],
			'methods' => [],
			'tools' => [],
			'description' => NULL,
			'fertilizer' => NULL,
			'seasonOnly' => NULL,
			'seasonStart' => NULL,
			'seasonStop' => NULL,
			'weekOnly' => 20,
			'yearOnly' => 0,
			'weekStart' => NULL,
			'yearStart' => NULL,
			'weekStop' => NULL,
			'yearStop' => NULL,
			'frequency' => NULL
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_crop', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * L'espèce que POST /sequence crée avec l'itinéraire, comme l'intégrateur du bac à sable l'a
	 * relue le 25/11.
	 */
	private function getCropCreatedWithSequence(string $use = Sequence::BED): array {

		$create = $this->callApi('POST', 'sequence', body: [
			'name' => 'Itinéraire de test API '.uniqid(),
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'description' => NULL,
			'use' => $use,
			'bedWidth' => ($use === Sequence::BED) ? 80 : NULL,
			'alleyWidth' => ($use === Sequence::BED) ? 40 : NULL,
			'plantsList' => [$this->createPlant()['id']]
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$crops = $this->callApi('GET', 'sequence/{id}/cropsList', get: ['id' => $create['body']['id']]);

		return $crops['body']['list'][0];

	}

	/**
	 * Signalé sur le bac à sable le 25/11 : « PUT /sequenceCrop/{id} → 500 internal_error, quelle que
	 * soit la propriété ». La ressource chargeait l'espèce sans les colonnes de son itinéraire, que
	 * Crop::build() lit (`sequence[use]`). Une propriété seule passe, et une propriété d'un groupe que
	 * CropLib::update() ou la répartition des variétés lient est refusée par son groupe, plus par une
	 * exception.
	 */
	public function testCropUpdateEachProperty(): void {

		$crop = $this->getCropCreatedWithSequence();
		$get = ['id' => $crop['id']];

		$seedling = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['seedling'],
			'seedling' => Crop::YOUNG_PLANT_BOUGHT
		], get: $get);

		$this->assertEquals(200, $seedling['status'], json_encode($seedling['body']));
		$this->assertEquals(Crop::YOUNG_PLANT_BOUGHT, $seedling['body']['seedling'] ?? NULL);

		$yield = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['mainUnit', 'yieldExpected'],
			'mainUnit' => Crop::KG,
			'yieldExpected' => 2.5
		], get: $get);

		$this->assertEquals(200, $yield['status'], json_encode($yield['body']));
		$this->assertEquals(2.5, $yield['body']['yieldExpected'] ?? NULL);

		foreach(['density' => 'distance, density, rows, plantSpacing, rowSpacing', 'varieties' => 'plant, varieties'] as $property => $group) {

			$alone = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
				'properties' => [$property],
				$property => $crop[$property]
			], get: $get);

			$this->assertEquals(400, $alone['status'], $property.' '.json_encode($alone['body']));
			$this->assertEquals('property_together', $alone['body'][0]['code'] ?? NULL);
			$this->assertTrue(str_contains($alone['body'][0]['message'] ?? '', $group), json_encode($alone['body']));

		}

		$density = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing'],
			'distance' => Crop::DENSITY,
			'density' => 12,
			'rows' => NULL,
			'plantSpacing' => NULL,
			'rowSpacing' => NULL
		], get: $get);

		$this->assertEquals(200, $density['status'], json_encode($density['body']));
		$this->assertEquals(12.0, $density['body']['density'] ?? NULL);

		$varieties = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['plant', 'varieties'],
			'plant' => $crop['plant'],
			'varieties' => [['variety' => NULL, 'partPercent' => 100]]
		], get: $get);

		$this->assertEquals(200, $varieties['status'], json_encode($varieties['body']));
		$this->assertEquals(1, count($varieties['body']['varieties'] ?? []));
		$this->assertEquals(100.0, $varieties['body']['varieties'][0]['partPercent'] ?? NULL);

	}

	/**
	 * Une répartition ou des implantations qui ne sont pas un tableau sont refusées, et les implantations
	 * se modifient seules. Relevé par le tour des routes d'écriture (dev\ApiWriteTourTest) : les
	 * étapes de ces deux champs déclaraient un tableau, et une chaîne faisait lever PHP ; CropLib::update()
	 * écrivait ensuite une requête sans colonne.
	 */
	public function testCropRejectsWrongShapes(): void {

		$crop = $this->getCropCreatedWithSequence();

		$varieties = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['plant', 'varieties'],
			'plant' => $crop['plant'],
			'varieties' => 'x'
		], get: ['id' => $crop['id']]);

		$this->assertEquals(400, $varieties['status'], json_encode($varieties['body']));
		$this->assertEquals('Crop::varieties.type', $varieties['body'][0]['code'] ?? NULL);

		// Une variété d'un autre type était convertie en chaîne, avec l'avertissement « Array to string »
		$warnings = \dev\ErrorPhpLib::countErrors();

		$variety = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['plant', 'varieties'],
			'plant' => $crop['plant'],
			'varieties' => [['variety' => ['x'], 'partPercent' => 100]]
		], get: ['id' => $crop['id']]);

		$this->assertEquals(400, $variety['status'], json_encode($variety['body']));
		$this->assertEquals('Crop::varieties.type', $variety['body'][0]['code'] ?? NULL);
		$this->assertEquals(0, \dev\ErrorPhpLib::countErrors() - $warnings, 'aucun avertissement PHP');

		$actions = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['actions'],
			'actions' => 'x'
		], get: ['id' => $crop['id']]);

		$this->assertEquals(400, $actions['status'], json_encode($actions['body']));
		$this->assertEquals('Crop::actions.check', $actions['body'][0]['code'] ?? NULL);

		// Les implantations seules ne laissent aucune colonne à écrire, ce qui faisait une requête vide
		$alone = $this->callApi('PUT', 'sequenceCrop/{id}', body: [
			'properties' => ['actions'],
			'actions' => [ACTION_PLANTATION => ['week' => '2026-W10', 'year' => 0]]
		], get: ['id' => $crop['id']]);

		$this->assertEquals(200, $alone['status'], json_encode($alone['body']));

	}

	/** Le corps complet, relu par GET puis renvoyé tel quel, est accepté. */
	public function testCropUpdateWithReadBody(): void {

		$crop = $this->getCropCreatedWithSequence();

		$body = $crop;
		unset($body['id'], $body['sequence']);
		$body['varieties'] = [['variety' => NULL, 'partPercent' => 100]];
		$body['actions'] = [];

		$update = $this->callApi('PUT', 'sequenceCrop/{id}', body: $body, get: ['id' => $crop['id']]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));

		$read = $this->callApi('GET', 'sequenceCrop/{id}', get: ['id' => $crop['id']]);
		$body = array_intersect_key($read['body'], $body) + ['actions' => []];

		$again = $this->callApi('PUT', 'sequenceCrop/{id}', body: $body, get: ['id' => $crop['id']]);

		$this->assertEquals(200, $again['status'], json_encode($again['body']));
		$withoutId = fn(array $slices) => array_map(fn(array $slice) => array_diff_key($slice, ['id' => TRUE]), $slices);

		$this->assertEquals($withoutId($read['body']['varieties']), $withoutId($again['body']['varieties'] ?? []), 'la répartition relue se renvoie telle quelle');

	}

	/** Une récolte sur la première espèce de l'itinéraire : une récolte sans espèce est refusée (`Flow::action.check`). */
	private function getFlowBody(Sequence $eSequence, array $period): array {

		return $period + [
			'sequence' => $eSequence['id'],
			'crop' => $this->getCrops($eSequence)->first()['id'],
			'action' => \work\ActionLib::getByStructure($this->eStructure, fqn: ACTION_RECOLTE)['id'],
			'methods' => [],
			'tools' => [],
			'products' => [],
			'description' => NULL,
			'fertilizer' => NULL,
			'seasonOnly' => NULL,
			'seasonStart' => NULL,
			'seasonStop' => NULL,
			'weekOnly' => NULL,
			'yearOnly' => NULL,
			'weekStart' => NULL,
			'yearStart' => NULL,
			'weekStop' => NULL,
			'yearStop' => NULL,
			'frequency' => NULL
		];

	}

	/**
	 * Signalé sur le bac à sable le 25/11 : POST /sequenceFlow rendait toujours « Merci d'indiquer une
	 * semaine de début », la construction lisant la semaine sous `weekOnlyWeek` et la fenêtre sous
	 * `period`, deux noms du formulaire. La fenêtre se déduit du champ qui porte une valeur.
	 */
	public function testFlowCreateReadsWeeks(): void {

		$eSequence = $this->getSequenceComplete();

		$only = $this->callApi('POST', 'sequenceFlow', body: $this->getFlowBody($eSequence, [
			'weekOnly' => 8,
			'yearOnly' => 0
		]));

		$this->assertEquals(201, $only['status'], json_encode($only['body']));
		$this->assertEquals(8, $only['body']['weekOnly'] ?? NULL);
		$this->assertEquals(0, $only['body']['yearOnly'] ?? NULL);

		$interval = $this->callApi('POST', 'sequenceFlow', body: $this->getFlowBody($eSequence, [
			'weekStart' => 10,
			'yearStart' => 0,
			'weekStop' => 32,
			'yearStop' => 0,
			'frequency' => Flow::W1
		]));

		$this->assertEquals(201, $interval['status'], json_encode($interval['body']));
		$this->assertEquals([NULL, 10, 32, Flow::W1], [$interval['body']['weekOnly'], $interval['body']['weekStart'], $interval['body']['weekStop'], $interval['body']['frequency']]);

		$empty = $this->callApi('POST', 'sequenceFlow', body: $this->getFlowBody($eSequence, []));

		$this->assertEquals(400, $empty['status']);
		$this->assertEquals('Flow::weekOnly.empty', $empty['body'][0]['code'] ?? NULL);

		$missing = $this->getFlowBody($eSequence, ['weekOnly' => 8, 'yearOnly' => 0]);
		unset($missing['sequence']);

		$response = $this->callApi('POST', 'sequenceFlow', body: $missing);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_sequence', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * La modification d'une intervention lisait aussi le cycle de l'itinéraire sans le charger, et un
	 * champ seul de la fenêtre levait `Inseparable properties` : la fenêtre se modifie en entier.
	 */
	public function testFlowUpdate(): void {

		$eSequence = $this->getSequenceComplete();

		$create = $this->callApi('POST', 'sequenceFlow', body: $this->getFlowBody($eSequence, [
			'weekOnly' => 8,
			'yearOnly' => 0
		]));

		$get = ['id' => $create['body']['id']];

		$alone = $this->callApi('PUT', 'sequenceFlow/{id}', body: [
			'properties' => ['weekOnly'],
			'weekOnly' => 9
		], get: $get);

		$this->assertEquals(400, $alone['status'], json_encode($alone['body']));
		$this->assertEquals('property_together', $alone['body'][0]['code'] ?? NULL);

		$period = $this->callApi('PUT', 'sequenceFlow/{id}', body: [
			'properties' => ['weekOnly', 'yearOnly', 'weekStart', 'yearStart', 'weekStop', 'yearStop', 'frequency'],
			'weekOnly' => NULL,
			'yearOnly' => NULL,
			'weekStart' => 12,
			'yearStart' => 0,
			'weekStop' => 20,
			'yearStop' => 0,
			'frequency' => Flow::W2
		], get: $get);

		$this->assertEquals(200, $period['status'], json_encode($period['body']));
		$this->assertEquals([NULL, 12, 20], [$period['body']['weekOnly'], $period['body']['weekStart'], $period['body']['weekStop']]);

		$description = $this->callApi('PUT', 'sequenceFlow/{id}', body: [
			'properties' => ['description'],
			'description' => 'Récolte au couteau'
		], get: $get);

		$this->assertEquals(200, $description['status'], json_encode($description['body']));

		$read = $this->callApi('GET', 'sequenceFlow/{id}', get: $get);
		$body = $read['body'];
		unset($body['id'], $body['sequence'], $body['plant']);

		$full = $this->callApi('PUT', 'sequenceFlow/{id}', body: $body, get: $get);

		$this->assertEquals(200, $full['status'], json_encode($full['body']));

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'sequence/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
