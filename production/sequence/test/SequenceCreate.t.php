<?php
namespace sequence;

/**
 * Créer l'itinéraire, en un panneau comme Ajouter une série (`crops` de Sequence::properties(), puis
 * SequenceLib::create()) : l'itinéraire, ses productions et leurs étapes d'implantation s'écrivent ensemble, ou rien ne
 * s'écrit.
 *
 * Lancement : dev/test package=sequence file=SequenceCreate
 */
class SequenceCreateTest extends \series\SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	/**
	 * Le formulaire tel que l'écran le poste, une production par espèce : un plant autoproduit semé en pépinière
	 * semaine 10 et planté semaine 18, ou un semis direct semaine 20.
	 */
	private function getInput(array $productions): array {

		$season = Flow::getReferenceSeason();

		$input = [
			'name' => 'Itinéraire du décor',
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => '',
			'mode' => Sequence::OPEN_FIELD,
			'use' => Sequence::BED,
			'bedWidth' => '70',
			'alleyWidth' => '50',
			'description' => '',
			'season' => (string)$season,
			// Le formulaire ne le poste plus (réserve D3) : un champ ajouté à la main ne doit rien écrire
			'plantsList' => '42',
		];

		foreach($productions as $index => [$ePlant, $seedling]) {

			$input['plant'][$index] = (string)$ePlant['id'];
			$input['varieties'][$index] = ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']];
			$input['seedling'][$index] = $seedling;
			$input['seedlingSeeds'][$index] = '1';
			$input['distance'][$index] = Crop::SPACING;
			$input['density'][$index] = '';
			$input['rows'][$index] = '2';
			$input['plantSpacing'][$index] = '50';
			$input['rowSpacing'][$index] = '';
			$input['mainUnit'][$index] = 'kg';
			$input['yieldExpected'][$index] = '';
			$input['actions'][$index] = match($seedling) {
				Crop::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE => Flow::toSeasonWeek($season, 10, 0), ACTION_PLANTATION => Flow::toSeasonWeek($season, 18, 0)],
				Crop::SOWING => [ACTION_SEMIS_DIRECT => Flow::toSeasonWeek($season, 20, 0)],
			};
			$input['harvestWeeksExpected'][$index] = [];

		}

		return $input;

	}

	// Ce que fait sequence:doCreate (ModulePage::doCreate()) : le build de la création web, puis SequenceLib::create()
	private function create(array $input): array {

		$eSequence = new Sequence(['id' => NULL, 'structure' => $this->eStructure]);

		$fw = new \FailWatch();

		$eSequence->build(SequenceLib::getPropertiesCreate(), $input, new \PropertyList('create'));

		if($fw->ok()) {
			SequenceLib::create($eSequence);
		}

		return [$fw, $eSequence];

	}

	public function testCreateWritesSequenceCropsAndFlows(): void {

		if($this->requireAction(ACTION_SEMIS_PEPINIERE) === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE or $this->requireAction(ACTION_SEMIS_DIRECT) === FALSE) {
			return;
		}

		$ePlantFirst = $this->createPlant();
		$ePlantSecond = $this->createPlant();

		[$fw, $eSequence] = $this->create($this->getInput([[$ePlantFirst, Crop::YOUNG_PLANT], [$ePlantSecond, Crop::SOWING]]));

		$this->assertTrue($fw->ok(), 'l\'itinéraire à deux productions se crée');

		$eSequence = SequenceLib::getById($eSequence['id']);

		$this->assertEquals(2, $eSequence['plants'], 'l\'itinéraire compte ses deux espèces, pas la valeur ajoutée au formulaire');

		$cCrop = Crop::model()
			->select('id', 'plant', 'seedling', 'startWeek', 'startAction')
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'plant');

		$this->assertEquals(2, $cCrop->count(), 'une production par espèce');
		$this->assertEquals(18, $cCrop[$ePlantFirst['id']]['startWeek'], 'le plant démarre à sa plantation');
		$this->assertEquals(20, $cCrop[$ePlantSecond['id']]['startWeek'], 'le semis direct démarre à son semis');

		$flows = Flow::model()
			->select('crop', 'weekOnly', 'yearOnly')
			->whereSequence($eSequence)
			->sort(['crop' => SORT_ASC, 'weekOnly' => SORT_ASC])
			->getCollection()
			->makeArray(fn(Flow $eFlow) => [$eFlow['crop']['id'], $eFlow['weekOnly'], $eFlow['yearOnly']]);

		$this->assertEquals([
			[$cCrop[$ePlantFirst['id']]['id'], 10, 0],
			[$cCrop[$ePlantFirst['id']]['id'], 18, 0],
			[$cCrop[$ePlantSecond['id']]['id'], 20, 0],
		], $flows, 'chaque étape d\'implantation devient une intervention à sa semaine');

	}

	/**
	 * Les bornes où la frise arrête ses étapes (Flow::getSeasonBounds(), SeriesWrite.bounds()) sont celles de
	 * l'enregistrement : un semis direct et une récolte aux deux bouts passent, une semaine de plus est refusée.
	 */
	public function testFriseBoundsAreThoseOfTheCreation(): void {

		if($this->requireAction(ACTION_SEMIS_DIRECT) === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$season = Flow::getReferenceSeason();

		$create = function(string $cycle, string $start, string $harvest): \FailWatch {

			$input = $this->getInput([[$this->createPlant(), Crop::SOWING]]);
			$input['cycle'] = $cycle;
			$input['actions'][0] = [ACTION_SEMIS_DIRECT => $start];
			$input['harvestWeeksExpected'][0] = [$harvest];

			return $this->create($input)[0];

		};

		$shift = fn(string $week, int $weeks): string => date('o-\WW', strtotime($week.' '.($weeks * 7).' DAYS'));

		foreach([Sequence::ANNUAL, Sequence::PERENNIAL] as $cycle) {

			[$first, $last] = Flow::getSeasonBounds($season, $cycle === Sequence::PERENNIAL);

			$fw = $create($cycle, $first, $last);

			$this->assertTrue($fw->ok(), $cycle.' : de '.$first.' à '.$last.', l\'itinéraire se crée : '.$fw);
			$this->assertFalse($create($cycle, $shift($first, -1), $last)->ok(), $cycle.' : un semis avant '.$first.' est refusé');
			$this->assertFalse($create($cycle, $first, $shift($last, 1))->ok(), $cycle.' : une récolte après '.$last.' est refusée');

		}

	}

	public function testDuplicatePlantWritesNothing(): void {

		$ePlant = $this->createPlant();

		$before = Sequence::model()->whereStructure($this->eStructure)->count();

		[$fw] = $this->create($this->getInput([[$ePlant, Crop::SOWING], [$ePlant, Crop::SOWING]]));

		$this->assertTrue($fw->has('Crop::plant.duplicate'), 'deux productions de la même espèce sont refusées');
		$this->assertEquals($before, Sequence::model()->whereStructure($this->eStructure)->count(), 'aucun itinéraire ne s\'écrit');

	}

	public function testMissingImplantationWritesNothing(): void {

		$ePlant = $this->createPlant();

		$input = $this->getInput([[$ePlant, Crop::SOWING]]);
		$input['seedling'][0] = '';
		$input['actions'][0] = [];

		$before = Sequence::model()->whereStructure($this->eStructure)->count();

		[$fw] = $this->create($input);

		$this->assertFalse($fw->ok(), 'une production sans implantation est refusée');
		$this->assertEquals($before, Sequence::model()->whereStructure($this->eStructure)->count(), 'aucun itinéraire ne s\'écrit');

	}

	public function testInvalidCycleIsRefused(): void {

		$ePlant = $this->createPlant();

		foreach([NULL, '', 'foo'] as $cycle) {

			$input = $this->getInput([[$ePlant, Crop::SOWING]]);

			if($cycle === NULL) {
				unset($input['cycle']);
			} else {
				$input['cycle'] = $cycle;
			}

			[$fw] = $this->create($input);

			$this->assertTrue($fw->has('Sequence::cycle.check'), 'un cycle absent ou inconnu est refusé sous son champ : '.var_export($cycle, TRUE));

		}

	}

}
?>
