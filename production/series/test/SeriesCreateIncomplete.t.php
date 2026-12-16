<?php
namespace series;

/**
 * Une création de série dont le POST ne porte que l'espèce, sans aucun champ de sa culture.
 *
 * Relevé en production le 2026-10-06 (series:doCreate, sur une structure) : le corps posté portait
 * `plant[0]` et les champs de la série, mais aucun champ de la culture. Des étapes de
 * Cultivation::properties() lisent `distance`, `seedling` ou `harvestPeriodExpected` pour savoir
 * si elles s'appliquent, et la culture de référence de SeriesLib::prepareCreate() ne les posait
 * pas : la lecture levait
 * « Property distance of Element series\Cultivation is not set » au lieu de construire. La culture
 * part désormais avec les défauts que CultivationLib pose sur une culture neuve, et le POST
 * incomplet est refusé par un message de formulaire, comme celui qui laisse un champ vide.
 *
 * Lancement : dev/test package=series file=SeriesCreateIncomplete
 */
class SeriesCreateIncompleteTest extends SeriesFixtureTest {

	private function getInput(): array {

		return [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$this->getSeason(),
			'name' => 'Fenouil',
			'cycle' => Series::ANNUAL,
			'mode' => Series::GREENHOUSE,
			'use' => Series::BED,
			'plant' => [0 => (string)$this->getPlant()['id']],
			'bedWidth' => '125',
			'alleyWidth' => '45',
			'lengthTarget' => '25',
			'areaTarget' => '30'
		];

	}

	public function testWithoutCultivationFields(): void {

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($this->getInput(), $this->eStructure);

		$this->assertEquals([], $prepare, 'la création est refusée sans lever');
		$this->assertTrue($fw->has('Cultivation::varietiesUnit.check'), 'le refus passe par un message de formulaire : '.$fw);
		$this->assertTrue(AlertUi::getError('Cultivation::varietiesUnit.check') !== NULL, 'le refus a un message à afficher');

	}

	/**
	 * Deux écritures du même identifiant (`12` et `012`) sont deux chaînes différentes et une seule espèce :
	 * le contrôle des doublons compare les identifiants, pas ce qui a été posté.
	 */
	public function testForgedDuplicatePlantIsRefused(): void {

		$plant = (string)$this->getPlant()['id'];

		$input = $this->getInput();
		$input['plant'] = [0 => $plant, 1 => '0'.$plant];

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($input, $this->eStructure);

		$this->assertEquals([], $prepare, 'la création est refusée');
		$this->assertTrue($fw->has('Series::plantsDuplicate'), 'le refus est celui de l\'espèce posée deux fois : '.$fw);

	}

	/**
	 * Une série tirée d'un itinéraire range chaque espèce dans une production de l'itinéraire : un `crop[0]`
	 * posté vide ne laisse pas une culture sans production, dont prepareFlows() ne saurait lire les
	 * interventions.
	 */
	public function testForgedEmptyCropIsRefused(): void {

		$ePlant = $this->getPlant();

		$eSequence = new \sequence\Sequence([
			'name' => 'Itinéraire du décor',
			'structure' => $this->eStructure,
			'cycle' => \sequence\Sequence::ANNUAL,
			'use' => \sequence\Sequence::BED,
			'bedWidth' => 125,
			'alleyWidth' => 45,
			'mode' => \sequence\Sequence::GREENHOUSE,
			'cPlant' => new \Collection([$ePlant]),
		]);

		\sequence\SequenceLib::create($eSequence);

		$input = $this->getInput();
		$input['sequence'] = (string)$eSequence['id'];
		$input['crop'] = [0 => ''];

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($input, $this->eStructure);

		$this->assertEquals([], $prepare, 'la création est refusée');
		$this->assertTrue($fw->has('Series::cropsCheck'), 'le refus est celui de l\'espèce sans production : '.$fw);

		// Un tableau posté à la place de l'identifiant ne vaut pas plus une production
		$input['crop'] = [0 => ['id' => '']];

		$fw = new \FailWatch();

		$this->assertEquals([], SeriesLib::prepareCreate($input, $this->eStructure), 'la création est refusée sur un tableau');
		$this->assertTrue($fw->has('Series::cropsCheck'), 'le refus est le même : '.$fw);

		// L'API poste l'identifiant en entier : il désigne bien une production
		$eCrop = \sequence\Crop::model()
			->select('id')
			->whereSequence($eSequence)
			->get();

		$input['crop'] = [0 => $eCrop['id']];

		$fw = new \FailWatch();

		SeriesLib::prepareCreate($input, $this->eStructure);

		$this->assertFalse($fw->has('Series::cropsCheck'), 'un identifiant entier passe la garde : '.$fw);

	}

}
