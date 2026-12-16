<?php
namespace sequence;

/**
 * Dupliquer l'itinéraire, comme Dupliquer une série (sequence:doDuplicate, puis SequenceLib::duplicate()) : chaque copie
 * se nomme et se décale en semaines, l'implantation et la récolte toujours copiées. Chaque copie se décale avant la
 * première écriture : une copie impossible n'en laisse écrire aucune.
 *
 * Lancement : dev/test package=sequence file=SequenceDuplicate
 */
class SequenceDuplicateTest extends \series\SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	/**
	 * Un itinéraire d'une production, semée en pépinière semaine 10 et plantée semaine 18, récoltée des semaines 30 à 34,
	 * fertilisée semaine 30 de l'année n-1. Vide sans l'une de ces actions dans la structure.
	 */
	private function createSequenceWithFlows(): Sequence {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION, ACTION_RECOLTE, ACTION_FERTILISATION] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return new Sequence();
			}
		}

		$ePlant = $this->createPlant();
		$season = Flow::getReferenceSeason();

		$eSequence = new Sequence(['id' => NULL, 'structure' => $this->eStructure]);

		$fw = new \FailWatch();

		$eSequence->build(SequenceLib::getPropertiesCreate(), [
			'name' => 'Itinéraire du décor',
			'cycle' => Sequence::ANNUAL,
			'perennialLifetime' => '',
			'mode' => Sequence::OPEN_FIELD,
			'use' => Sequence::BED,
			'bedWidth' => '70',
			'alleyWidth' => '50',
			'description' => '',
			'season' => (string)$season,
			'plant' => [(string)$ePlant['id']],
			'varieties' => [['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]],
			'seedling' => [Crop::YOUNG_PLANT],
			'seedlingSeeds' => ['1'],
			'distance' => [Crop::SPACING],
			'density' => [''],
			'rows' => ['2'],
			'plantSpacing' => ['50'],
			'rowSpacing' => [''],
			'mainUnit' => ['kg'],
			'yieldExpected' => [''],
			'actions' => [[ACTION_SEMIS_PEPINIERE => Flow::toSeasonWeek($season, 10, 0), ACTION_PLANTATION => Flow::toSeasonWeek($season, 18, 0)]],
			'harvestWeeksExpected' => [[]],
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'l\'itinéraire du décor se crée');

		SequenceLib::create($eSequence);

		$eCrop = Crop::model()
			->select('id', 'plant')
			->whereSequence($eSequence)
			->get();

		foreach([
			[ACTION_RECOLTE, ['weekStart' => 30, 'weekStop' => 34, 'yearStart' => 0, 'yearStop' => 0]],
			[ACTION_FERTILISATION, ['weekOnly' => 30, 'yearOnly' => -1]],
		] as [$fqn, $weeks]) {

			$eFlow = new Flow([
				'structure' => $this->eStructure,
				'sequence' => $eSequence,
				'crop' => $eCrop,
				'plant' => $eCrop['plant'],
				'action' => $this->getAction($fqn),
			] + $weeks);

			Flow::model()->insert($eFlow);

		}

		return SequenceLib::getById($eSequence['id']);

	}

	// Les interventions d'une copie, action => [semaine, année] de leur début et de leur fin
	private function getWeeks(Sequence $eSequence): array {

		$weeks = [];

		$cFlow = Flow::model()
			->select(['weekOnly', 'weekStart', 'weekStop', 'yearOnly', 'yearStart', 'yearStop', 'action' => ['fqn']])
			->whereSequence($eSequence)
			->getCollection();

		foreach($cFlow as $eFlow) {
			$weeks[$eFlow['action']['fqn']] = ($eFlow['weekOnly'] !== NULL) ?
				[$eFlow['weekOnly'], $eFlow['yearOnly']] :
				[$eFlow['weekStart'], $eFlow['yearStart'], $eFlow['weekStop'], $eFlow['yearStop']];
		}

		ksort($weeks);

		return $weeks;

	}

	private function countSequences(): int {
		return Sequence::model()->whereStructure($this->eStructure)->count();
	}

	public function testTwoShiftedCopies(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$fw = new \FailWatch();

		// La fertilisation n'est pas cochée ; l'implantation et la récolte, cases verrouillées, ne sont pas postées
		$cSequenceNew = SequenceLib::duplicate($eSequence, [], ['name' => ['Copie plus tard', 'Copie plus tôt'], 'shift' => ['2', '-3']]);

		$this->assertTrue($fw->ok(), 'les deux copies se créent');
		$this->assertEquals(['Copie plus tard', 'Copie plus tôt'], $cSequenceNew->getColumn('name'), 'chaque copie prend son nom');

		$this->assertEquals([
			ACTION_PLANTATION => [20, 0],
			ACTION_RECOLTE => [32, 0, 36, 0],
			ACTION_SEMIS_PEPINIERE => [12, 0],
		], $this->getWeeks($cSequenceNew[0]), 'la première copie a deux semaines de retard, sans la fertilisation');

		$this->assertEquals([
			ACTION_PLANTATION => [15, 0],
			ACTION_RECOLTE => [27, 0, 31, 0],
			ACTION_SEMIS_PEPINIERE => [7, 0],
		], $this->getWeeks($cSequenceNew[1]), 'la seconde copie a trois semaines d\'avance');

		$startWeeks = Crop::model()
			->select('sequence', 'startWeek')
			->whereSequence('IN', $cSequenceNew)
			->getCollection(NULL, NULL, 'sequence')
			->getColumn('startWeek');

		$this->assertEquals([20, 15], array_values($startWeeks), 'chaque production démarre à sa plantation décalée');

		$this->assertEquals(4, count($this->getWeeks($eSequence)), 'l\'original garde ses interventions');

	}

	/**
	 * La fenêtre propose pour chaque copie le nom de l'itinéraire, sans suffixe, la première écrite par le PHP et les
	 * suivantes par seriesDuplicate.js d'après `data-name`. Plusieurs copies du même nom s'écrivent : rien n'oblige deux
	 * itinéraires à porter des noms différents.
	 */
	public function testCopiesKeepTheName(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($this->assertDecorPresent($eSequence->notEmpty(), 'un itinéraire semé, planté et récolté') === FALSE) {
			return;
		}

		// Les données que sequence:duplicate prépare pour la fenêtre
		$season = Flow::getReferenceSeason();
		$cFlow = FlowLib::getBySequence($eSequence, properties: ['plant' => ['name']]);
		$cCultivation = \series\CultivationLib::getForSequenceDuplicate($eSequence, $this->eStructure, $season, $cFlow);
		$ccCultivation = new \Collection([$cCultivation])->setDepth(2);
		$weekMonths = \series\SeriesLib::getDuplicateWeekMonthsOn($season, $ccCultivation, ['min' => -SequenceSetting::SHIFT_MAX, 'max' => SequenceSetting::SHIFT_MAX]);
		$weekWindow = \series\SeriesLib::getDuplicateWindow($ccCultivation, $weekMonths);

		$html = new SequenceUi()->duplicate($eSequence, $season, $cCultivation, new \Collection(), $weekMonths, $weekWindow)->body;
		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

		$row = $document->querySelector('.series-duplicate-copy .series-duplicate-series');
		$field = $document->querySelector('[name="name[0]"]');

		$this->assertEquals('Itinéraire du décor', $field?->tagName === 'TEXTAREA' ? $field->textContent : $field?->getAttribute('value'), 'la première copie propose le nom de l\'itinéraire');
		$this->assertEquals('Itinéraire du décor', $row?->getAttribute('data-name'), 'les copies ajoutées proposent le nom de l\'itinéraire');
		$this->assertEquals(FALSE, $row?->hasAttribute('data-name-first'), 'la première copie ne se nomme plus à part');

		$fw = new \FailWatch();

		$cSequenceNew = SequenceLib::duplicate($eSequence, [], ['name' => [$eSequence['name'], $eSequence['name']], 'shift' => ['0', '0']]);

		$this->assertTrue($fw->ok(), 'deux copies au nom de l\'itinéraire se créent');
		$this->assertEquals(['Itinéraire du décor', 'Itinéraire du décor'], $cSequenceNew->getColumn('name'), 'chaque copie porte le nom de l\'itinéraire');

	}

	public function testCheckedActionIsCopied(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$cSequenceNew = SequenceLib::duplicate($eSequence, [$this->getAction(ACTION_FERTILISATION)['id']], ['name' => ['Copie tel quel'], 'shift' => ['0']]);

		$this->assertEquals($this->getWeeks($eSequence), $this->getWeeks($cSequenceNew->first()), 'une copie sans décalage, fertilisation cochée, reprend chaque intervention');

	}

	public function testShiftTooLargeWritesNothing(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$before = $this->countSequences();

		$fw = new \FailWatch();

		try {
			SequenceLib::duplicate($eSequence, [], ['name' => ['Copie'], 'shift' => [(string)(SequenceSetting::SHIFT_MAX + 1)]]);
			$this->assertTrue(FALSE, 'la duplication s\'arrête sur le refus');
		} catch(\FailAction) {
			// Les refus se lisent dans $fw
		}

		$this->assertTrue($fw->has('Flow::increment.check'), 'un décalage de plus de '.SequenceSetting::SHIFT_MAX.' semaines est refusé');
		$this->assertEquals($before, $this->countSequences(), 'aucune copie ne s\'écrit');

	}

	public function testImpossibleSecondCopyWritesNothing(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$before = $this->countSequences();

		$fw = new \FailWatch();

		// La fertilisation, semaine 30 de l'année n-1, ne peut pas avancer de six semaines
		try {
			SequenceLib::duplicate($eSequence, [$this->getAction(ACTION_FERTILISATION)['id']], ['name' => ['Copie possible', 'Copie impossible'], 'shift' => ['0', '-6']]);
			$this->assertTrue(FALSE, 'la duplication s\'arrête sur le refus');
		} catch(\FailAction) {
			// Les refus se lisent dans $fw
		}

		$this->assertEquals(1, $fw->count(), 'la seconde copie sortirait une intervention de l\'année n-1, le refus ne se dit qu\'une fois');

		[$failName, $message, $wrapper] = $fw->format()[0];

		$this->assertEquals('Sequence::copyShift.check', $failName, 'la copie en cause se signale');
		$this->assertEquals('sequence-copy-1', $wrapper, 'le refus va à sa rangée');
		$this->assertTrue(str_contains($message, (string)SequenceSetting::MIN_WEEK_MINUS_1), 'le refus dit la première semaine possible');
		$this->assertEquals($before, $this->countSequences(), 'la première copie ne s\'écrit pas non plus');

	}

	/**
	 * Une pérenne garde chaque intervention entre les semaines 1 et 52 de sa saison. La frise du panneau ne montre que la
	 * première : le refus nomme l'intervention d'une autre saison qui l'a causé.
	 */
	public function testPerennialLaterSeasonIsNamed(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		// L'itinéraire du décor devient une pérenne de trois ans, sans passer par build() ni par le Lib, qui ne changent pas
		// le cycle d'un itinéraire : ses interventions en première saison, la fertilisation en troisième, semaine 45
		$eSequence['cycle'] = Sequence::PERENNIAL;
		$eSequence['perennialLifetime'] = 3;

		Sequence::model()->select('cycle', 'perennialLifetime')->update($eSequence);

		Flow::model()
			->whereSequence($eSequence)
			->update(['seasonOnly' => 1, 'yearOnly' => NULL, 'yearStart' => NULL, 'yearStop' => NULL]);

		$eActionFertilisation = $this->getAction(ACTION_FERTILISATION);

		Flow::model()
			->whereSequence($eSequence)
			->whereAction($eActionFertilisation)
			->update(['seasonOnly' => 3, 'weekOnly' => 45]);

		$before = $this->countSequences();

		$fw = new \FailWatch();

		// La récolte, semaines 30 à 34 de la première saison, tient avec dix semaines de retard
		try {
			SequenceLib::duplicate($eSequence, [$eActionFertilisation['id']], ['name' => ['Copie'], 'shift' => ['10']]);
			$this->assertTrue(FALSE, 'la duplication s\'arrête sur le refus');
		} catch(\FailAction) {
			// Les refus se lisent dans $fw
		}

		$this->assertEquals($before, $this->countSequences(), 'aucune copie ne s\'écrit');
		$this->assertEquals(1, $fw->count(), 'l\'intervention sortirait de sa saison, le refus ne se dit qu\'une fois');

		[$failName, $message, $wrapper] = $fw->format()[0];

		$this->assertEquals('Sequence::copyShift.check', $failName, 'la copie en cause se signale');
		$this->assertEquals('sequence-copy-0', $wrapper, 'le refus va à la rangée de la copie');

		foreach([encode($eActionFertilisation['name']), '45', '3'] as $expected) {
			$this->assertTrue(str_contains($message, (string)$expected), 'le refus situe l\'intervention en cause ('.$expected.')');
		}

		// Sans la fertilisation, la même copie se crée
		$cSequenceNew = SequenceLib::duplicate($eSequence, [], ['name' => ['Copie'], 'shift' => ['10']]);

		$this->assertEquals([40, NULL, 44, NULL], $this->getWeeks($cSequenceNew->first())[ACTION_RECOLTE], 'la récolte de la copie a dix semaines de retard');

	}

	// Le refus du nom vise le nom, celui du décalage la rangée, et chacun a son message
	public function testEmptyNameIsExplained(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$before = $this->countSequences();

		$fw = new \FailWatch();

		try {
			SequenceLib::duplicate($eSequence, [], ['name' => ['Copie', ''], 'shift' => ['0', (string)(SequenceSetting::SHIFT_MAX + 1)]]);
			$this->assertTrue(FALSE, 'la duplication s\'arrête sur le refus');
		} catch(\FailAction) {
			// Les refus se lisent dans $fw
		}

		$refusals = $fw->format();

		$this->assertEquals([
			['Sequence::name.check', 'sequence-copy-1-name'],
			['Flow::increment.check', 'sequence-copy-1'],
		], array_map(fn(array $fail) => [$fail[0], $fail[2]], $refusals), 'chaque refus vise son champ');

		$this->assertTrue(in_array(NULL, array_column($refusals, 1), TRUE) === FALSE, 'chaque refus a son message');
		$this->assertEquals($before, $this->countSequences(), 'aucune copie ne s\'écrit');

	}

	public function testInvalidCopiesAreRefused(): void {

		$eSequence = $this->createSequenceWithFlows();

		if($eSequence->empty()) {
			return;
		}

		$limit = \series\SeriesSetting::DUPLICATE_LIMIT + 1;

		foreach([
			'aucune copie' => ['name' => [], 'shift' => []],
			'un trou dans les copies' => ['name' => [0 => 'A', 2 => 'B'], 'shift' => [0 => '0', 2 => '1']],
			'un nom manquant' => ['name' => ['A'], 'shift' => ['0', '1']],
			'un décalage en tableau' => ['name' => ['A'], 'shift' => [['1']]],
			'une copie de trop' => ['name' => array_fill(0, $limit, 'A'), 'shift' => array_fill(0, $limit, '0')],
		] as $case => $input) {

			$before = $this->countSequences();

			try {
				SequenceLib::duplicate($eSequence, [], $input);
				$this->assertTrue(FALSE, $case.' est refusé');
			} catch(\NotExpectedAction) {
				$this->assertEquals($before, $this->countSequences(), $case.' n\'écrit rien');
			}

		}

	}

}
?>
