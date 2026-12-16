<?php
namespace sequence;

/**
 * Modifier l'itinéraire (SequenceLib::updateWithCrops()) : une production refusée en base annule toute la transaction
 * (Module::rollBack()), l'itinéraire compris. La production suivante ne doit pas s'écrire seule, hors de la transaction
 * annulée.
 *
 * `rollBack()` remet la pile du cadriciel à zéro quel que soit l'étage : la transaction de `setUp()` est annulée avec
 * celle d'`updateWithCrops()`, c'est ce que la classe éprouve (`CLOSED_BY_TEST`). Le cas ne fait plus que lire ensuite.
 *
 * Lancement : dev/test package=sequence file=SequenceUpdateRollBack
 */
class SequenceUpdateRollBackTest extends \series\SeriesFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	/**
	 * Le formulaire de Modifier l'itinéraire, une production semée en direct semaine 20 par espèce, la première étant
	 * la production `$eCrop` de l'itinéraire.
	 */
	private function getInput(Crop $eCrop, array $cPlant): array {

		$season = Flow::getReferenceSeason();

		$input = [
			'name' => 'Itinéraire du décor',
			'perennialLifetime' => '',
			'mode' => Sequence::OPEN_FIELD,
			'use' => Sequence::BED,
			'bedWidth' => '70',
			'alleyWidth' => '50',
			'description' => '',
			'season' => (string)$season,
			'crop' => [(string)$eCrop['id']],
		];

		foreach($cPlant as $index => $ePlant) {

			$input['plant'][$index] = (string)$ePlant['id'];
			$input['varieties'][$index] = ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']];
			$input['seedling'][$index] = Crop::SOWING;
			$input['seedlingSeeds'][$index] = '1';
			$input['distance'][$index] = Crop::SPACING;
			$input['density'][$index] = '';
			$input['rows'][$index] = '2';
			$input['plantSpacing'][$index] = '50';
			$input['rowSpacing'][$index] = '';
			$input['mainUnit'][$index] = 'kg';
			$input['yieldExpected'][$index] = '';
			$input['actions'][$index] = [ACTION_SEMIS_DIRECT => Flow::toSeasonWeek($season, 20, 0)];
			$input['harvestWeeksExpected'][$index] = [];

		}

		return $input;

	}

	/**
	 * Le refus vient d'une espèce que l'itinéraire porte déjà, que prepareCrops() aurait refusée plus tôt : c'est le cas
	 * d'un enregistrement concurrent, que seule la clé unique de la base voit.
	 */
	public function testRefusedProductionStopsUpdate(): void {

		$ePlantFirst = $this->createPlant();
		$ePlantSecond = $this->createPlant();
		$ePlantThird = $this->createPlant();

		$eSequence = new Sequence([
			'structure' => $this->eStructure,
			'name' => 'Itinéraire du décor',
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'mode' => Sequence::OPEN_FIELD,
			'use' => Sequence::BED,
			'bedWidth' => 70,
			'alleyWidth' => 50,
			'cPlant' => new \Collection([$ePlantFirst]),
		]);

		SequenceLib::create($eSequence);

		$eSequence = SequenceLib::getById($eSequence['id']);
		$eSequence['structure'] = $this->eStructure;

		$fw = new \FailWatch();

		[$properties, $cCropUpdate, $cCropCreate, $cCropDelete] = SequenceLib::prepareUpdate($eSequence, $this->getInput($eSequence['cCrop']->first(), [$ePlantFirst, $ePlantSecond, $ePlantThird]));

		$this->assertTrue($fw->ok(), 'les deux productions ajoutées passent le formulaire');

		$cCropCreate->first()['plant'] = $ePlantFirst;

		try {
			SequenceLib::updateWithCrops($eSequence, $properties, $cCropUpdate, $cCropCreate, $cCropDelete);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Crop::plant.duplicate'), 'la production d\'une espèce déjà présente est refusée');
		$this->assertEquals(0, Crop::model()->whereSequence($eSequence)->count(), 'la production suivante ne s\'écrit pas hors de la transaction annulée');
		$this->assertFalse($this->getTransactionModel()->inTransaction(), 'le refus a défait sa transaction, rien ne reste ouvert');

	}

}
?>
