<?php
namespace sequence;

/**
 * Les variétés d'une production enregistrées par Modifier l'itinéraire (SequenceLib::prepareUpdate(), puis
 * SequenceLib::updateWithCrops()).
 *
 * Le bloc de Modifier l'itinéraire montre une ligne de variété vide à une production qui n'en a pas. Postée telle
 * quelle, SliceLib::prepare() en faisait une part de variété inconnue à 100 % : un enregistrement sans aucun changement
 * d'un itinéraire sans variété lui en posait une. Et des variétés
 * inchangées se supprimaient puis se recréaient à chaque enregistrement, sous un nouvel identifiant.
 *
 * Lancement : dev/test package=sequence file=SequenceUpdateVarieties
 */
class SequenceUpdateVarietiesTest extends \series\SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	private function createSequenceFromSeries(): Sequence {

		$eSeries = $this->createSeries();
		$this->createCultivation($eSeries);

		$eSequence = new Sequence(['name' => 'Itinéraire du décor']);

		$fw = new \FailWatch();

		SequenceLib::createFromSeries($eSequence, $eSeries, new \Collection());

		$this->assertTrue($fw->ok(), 'l\'itinéraire du décor se crée');

		return $this->getSequenceUpdated($eSequence);

	}

	private function getSequenceUpdated(Sequence $eSequence): Sequence {

		$eSequence = SequenceLib::getById($eSequence['id']);
		$eSequence['structure'] = $this->eStructure;

		return $eSequence;

	}

	/**
	 * Le formulaire tel que l'écran le poste pour la seule production de l'itinéraire, sans rien y changer
	 * d'autre que ses variétés.
	 */
	private function updateSequence(Sequence $eSequence, array $varieties): \FailWatch {

		$eCrop = $eSequence['cCrop']->first();

		$input = [
			'name' => $eSequence['name'],
			'description' => '',
			'use' => $eSequence['use'],
			'bedWidth' => (string)($eSequence['bedWidth'] ?? ''),
			'alleyWidth' => (string)($eSequence['alleyWidth'] ?? ''),
			'perennialLifetime' => '',
			'mode' => $eSequence['mode'],
			'season' => (string)Flow::getReferenceSeason(),
			'plant' => [(string)$eCrop['plant']['id']],
			'crop' => [(string)$eCrop['id']],
			'varieties' => [$varieties],
			'seedling' => [$eCrop['seedling'] ?? ''],
			'seedlingSeeds' => [(string)($eCrop['seedlingSeeds'] ?? '')],
			'distance' => [$eCrop['distance']],
			'density' => [(string)($eCrop['density'] ?? '')],
			'rows' => [(string)($eCrop['rows'] ?? '')],
			'plantSpacing' => [(string)($eCrop['plantSpacing'] ?? '')],
			'rowSpacing' => [(string)($eCrop['rowSpacing'] ?? '')],
			'mainUnit' => [$eCrop['mainUnit']],
			'yieldExpected' => [(string)($eCrop['yieldExpected'] ?? '')],
			'actions' => [[]],
			'harvestWeeksExpected' => [[]],
		];

		$fw = new \FailWatch();

		$prepare = SequenceLib::prepareUpdate($eSequence, $input);

		if($fw->ok()) {
			SequenceLib::updateWithCrops($eSequence, ...$prepare);
		}

		return $fw;

	}

	private function getSlices(Sequence $eSequence): \Collection {

		return Slice::model()
			->select('id', 'variety', 'partPercent')
			->whereCrop($eSequence['cCrop']->first())
			->getCollection();

	}

	public function testEmptyVarietyRowPosesNoVariety(): void {

		$eSequence = $this->createSequenceFromSeries();

		Slice::model()->whereCrop($eSequence['cCrop']->first())->delete();

		$fw = $this->updateSequence($eSequence, ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]);

		$this->assertTrue($fw->ok(), 'l\'enregistrement sans changement passe');
		$this->assertEquals(0, $this->getSlices($eSequence)->count(), 'la ligne vide du bloc ne pose aucune variété');

	}

	public function testUnchangedVarietiesKeepTheirSlice(): void {

		$eSequence = $this->createSequenceFromSeries();
		$eVariety = $this->createVariety($eSequence['cCrop']->first()['plant']);

		$varieties = ['variety' => [(string)$eVariety['id']], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']];

		$this->assertTrue($this->updateSequence($eSequence, $varieties)->ok());

		$cSlice = $this->getSlices($eSequence);
		$this->assertEquals(1, $cSlice->count(), 'la variété choisie se pose');

		$this->assertTrue($this->updateSequence($this->getSequenceUpdated($eSequence), $varieties)->ok());

		$cSliceAfter = $this->getSlices($eSequence);
		$this->assertEquals($cSlice->first()['id'], $cSliceAfter->first()['id'], 'une variété inchangée garde sa part, sans suppression ni recréation');

		$this->assertTrue($this->updateSequence($this->getSequenceUpdated($eSequence), ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']])->ok());
		$this->assertEquals(0, $this->getSlices($eSequence)->count(), 'la variété retirée du bloc se retire de la production');

	}

}
?>
