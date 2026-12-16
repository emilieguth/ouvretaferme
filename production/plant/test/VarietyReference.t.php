<?php
namespace plant;

/**
 * Les modèles de variétés vivent dans `reference\PlantVariety`, à côté de `plant\Variety` où restent
 * les copies des structures et les variétés 1 et 2. Une part variétale qui désigne un modèle part de
 * son id, une saisie part de son nom : chacun doit mener à la bonne table sans prendre l'id de l'une
 * pour celui de l'autre.
 *
 * Lancement : dev/test package=plant file=VarietyReference
 */
class VarietyReferenceTest extends PlantFixtureTest {

	/** Une espèce de la structure copiée de l'espèce du référentiel, comme `PlantLib::duplicateForStructure()` la pose. */
	private function getPlantCopy(\reference\Plant $ePlantReference): Plant {

		$ePlant = $this->getPlant();
		$ePlant['reference'] = $ePlantReference;
		$ePlant['structure'] = $this->eStructure;

		return $ePlant;

	}

	private function getVarietyById(Plant $ePlant, int $varietyId): Variety {

		$eCrop = new \sequence\Crop([
			'plant' => $ePlant,
			'structure' => $this->eStructure,
		]);

		return new \ReflectionMethod(\sequence\SliceLib::class, 'getVarietyById')->invoke(NULL, $eCrop, (string)$varietyId, 'variety');

	}

	public function testModelMakesAnUnsavedCopy(): void {

		$ePlantReference = $this->createPlantGlobal();
		$eVarietyReference = $this->createVarietyGlobal($ePlantReference);

		$eVariety = $this->getVarietyById($this->getPlantCopy($ePlantReference), $eVarietyReference['id']);

		$this->assertFalse($eVariety->offsetExists('id'), 'la copie reste à écrire');
		$this->assertEquals($eVarietyReference['name'], $eVariety['name']);
		$this->assertEquals($eVarietyReference['fqn'], $eVariety['fqn']);
		$this->assertEquals($eVarietyReference['id'], $eVariety['reference']['id']);
		$this->assertTrue($eVariety['reference'] instanceof \reference\PlantVariety);
		$this->assertTrue($eVariety['plant']->is($this->getPlant()));
		$this->assertTrue($eVariety['structure']->is($this->eStructure));

	}

	/**
	 * `getVarietyById()` lit les deux tables sur la même valeur : un modèle neuf part du plancher que la
	 * migration a posé, hors de portée de la séquence des copies, et se reprend donc pour ce qu'il est.
	 */
	public function testNewModelNeverMeetsACopy(): void {

		$ePlantReference = $this->createPlantGlobal();
		$ePlant = $this->getPlantCopy($ePlantReference);

		$this->createVariety($ePlant);

		$eVarietyReference = $this->createVarietyGlobal($ePlantReference);

		$this->assertTrue($eVarietyReference['id'] >= 1000000000);
		$this->assertFalse(Variety::model()->whereId($eVarietyReference['id'])->exists());
		$this->assertTrue($eVarietyReference['id'] < \reference\PlantLib::ID_FLOOR_OWNED, 'un modèle neuf reste sous les variétés créées dans une structure');

		$eVariety = $this->getVarietyById($ePlant, $eVarietyReference['id']);

		$this->assertEquals($eVarietyReference['id'], $eVariety['reference']['id']);

	}

	public function testModelFindsTheExistingCopy(): void {

		$ePlantReference = $this->createPlantGlobal();
		$eVarietyReference = $this->createVarietyGlobal($ePlantReference);

		$ePlant = $this->getPlantCopy($ePlantReference);
		// build() refuserait `fqn` et `reference`, qu'aucun formulaire ne pose : c'est la copie telle que SliceLib la fabrique.
		$eVarietyCopy = new Variety([
			'name' => $eVarietyReference['name'],
			'fqn' => $eVarietyReference['fqn'],
			'reference' => $eVarietyReference,
			'structure' => $this->eStructure,
			'plant' => $ePlant,
			'supplierSeed' => new \work\Supplier(),
			'supplierPlant' => new \work\Supplier(),
		]);

		VarietyLib::create($eVarietyCopy);

		$eVariety = $this->getVarietyById($ePlant, $eVarietyReference['id']);

		$this->assertEquals($eVarietyCopy['id'], $eVariety['id']);

	}

	public function testModelOfAnotherPlantIsRefused(): void {

		$eVarietyReference = $this->createVarietyGlobal($this->createPlantGlobal());

		// `FailException` se charge avec `FailWatch`, que le chemin du produit a toujours ouvert avant d'arriver ici.
		new \FailWatch();

		$refused = FALSE;

		try {
			$this->getVarietyById($this->getPlantCopy($this->createPlantGlobal()), $eVarietyReference['id']);
		} catch(\FailException) {
			$refused = TRUE;
		}

		$this->assertTrue($refused);

	}

	public function testSpecialVarietyStaysInVariety(): void {

		$eVariety = $this->getVarietyById($this->getPlant(), PlantSetting::VARIETY_UNKNOWN);

		$this->assertEquals(PlantSetting::VARIETY_UNKNOWN, $eVariety['id']);
		$this->assertTrue($eVariety instanceof Variety);

	}

	public function testStructureVarietyIsReadFromVariety(): void {

		$eVarietyStructure = $this->createVariety();

		$eVariety = $this->getVarietyById($this->getPlant(), $eVarietyStructure['id']);

		$this->assertEquals($eVarietyStructure['id'], $eVariety['id']);

	}

	public function testNamesLeadToTheModel(): void {

		$ePlantReference = $this->createPlantGlobal();
		$eVarietyReference = $this->createVarietyGlobal($ePlantReference);

		$name = 'Graphie du décor '.uniqid();

		// build() validerait une saisie, et les graphies n'en ont aucune : elles viennent des scripts de révision.
		$ePlantVarietyName = new \reference\PlantVarietyName([
			'variety' => $eVarietyReference,
			'plant' => $ePlantReference,
			'name' => $name,
			'searchKey' => \reference\PlantVarietyNameLib::getSearchKey($name),
			'sortKey' => \reference\PlantVarietyNameLib::getSortKey($name),
		]);

		\reference\PlantVarietyNameLib::create($ePlantVarietyName);

		$ePlant = $this->getPlantCopy($ePlantReference);

		$eVariety = \reference\PlantVarietyNameLib::getVarietyByName($ePlant, $name);

		$this->assertEquals($eVarietyReference['id'], $eVariety['id']);
		$this->assertEquals($eVarietyReference['fqn'], $eVariety['fqn']);

		$cVariety = \reference\PlantVarietyNameLib::query($ePlant, $name, 5);

		$this->assertEquals([$eVarietyReference['id']], $cVariety->getIds());
		$this->assertEquals($eVarietyReference['name'], $cVariety->first()['name']);

	}

	/**
	 * Le classement lit le compte de nuit (`reference\PlantVariety.structures`) : les plus tenues
	 * d'abord pour choisir, l'alphabet pour lire, et une référence que personne ne tient n'y est pas.
	 */
	public function testPopularReadsTheCount(): void {

		$ePlantReference = $this->createPlantGlobal();

		$eVarietyFirst = $this->createVarietyGlobal($ePlantReference);
		$eVarietySecond = $this->createVarietyGlobal($ePlantReference);
		$eVarietyNobody = $this->createVarietyGlobal($ePlantReference);

		// Des identifiants de structure seulement : le compte ne lit rien d'autre de la structure.
		\reference\PlantVarietyLib::updateStructures([
			1 => [$eVarietyFirst['id'], $eVarietySecond['id']],
			2 => [$eVarietyFirst['id']],
			3 => [$eVarietyFirst['id'], $eVarietySecond['id']],
		]);

		$this->assertEquals(3, \reference\PlantVarietyLib::getById($eVarietyFirst['id'], ['structures'])['structures']);
		$this->assertEquals(2, \reference\PlantVarietyLib::getById($eVarietySecond['id'], ['structures'])['structures']);
		$this->assertEquals(0, \reference\PlantVarietyLib::getById($eVarietyNobody['id'], ['structures'])['structures']);

		$ids = \reference\PlantVarietyNameLib::getPopular($ePlantReference, 10)->getIds();

		sort($ids);

		$this->assertEquals([$eVarietyFirst['id'], $eVarietySecond['id']], $ids, 'une référence que personne ne tient n\'est pas proposée');
		$this->assertEquals([$eVarietyFirst['id']], \reference\PlantVarietyNameLib::getPopular($ePlantReference, 1)->getIds(), 'la limite garde la plus tenue');

		\reference\PlantVarietyLib::updateStructures([]);

		$this->assertEquals([], \reference\PlantVarietyNameLib::getPopular($ePlantReference, 10)->getIds(), 'une référence que plus personne ne tient sort du classement');

	}

	/** Une structure qui rattache deux variétés à la même référence ne la tient qu'une fois. */
	public function testReferencesByStructures(): void {

		$eVarietyReference = $this->createVarietyGlobal();

		foreach([$this->createVariety(), $this->createVariety()] as $eVariety) {

			$eVariety['reference'] = $eVarietyReference;

			// Hors de build() : le rattachement à une référence se pose à la création, d'après un nom que le décor ne connaît pas.
			Variety::model()
				->select(['reference'])
				->update($eVariety);

		}

		$referencesByStructure = VarietyLib::getReferencesByStructures(new \Collection([$this->eStructure['id'] => $this->eStructure]));

		$this->assertTrue(in_array($eVarietyReference['id'], $referencesByStructure[$this->eStructure['id']], TRUE));
		$this->assertEquals(1, count(array_keys($referencesByStructure[$this->eStructure['id']], $eVarietyReference['id'], TRUE)));

	}

	public function testNoModelLeftInVariety(): void {

		$this->assertEquals(
			[PlantSetting::VARIETY_MIX, PlantSetting::VARIETY_UNKNOWN],
			Variety::model()
				->select(['id'])
				->whereStructure(NULL)
				->sort(['id' => SORT_ASC])
				->getCollection()
				->getIds()
		);

	}

}
?>
