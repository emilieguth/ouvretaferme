<?php
namespace entry;

/**
 * Le jour se choisit de la même façon dans les quatre intentions (HN-B108) : aujourd'hui, hier, avant-hier ou un
 * autre jour, en puces sous la ligne qui écrit. La récolte et la coche les ont comme la vente. Le temps garde les
 * jours de sa semaine, qu'il écrit à plusieurs, mais les nomme pareil et mène aussi à un autre jour. Une case de
 * récolte dit son jour, et n'en propose pas.
 *
 * L'horloge est un jeudi de la saison du décor : hier et avant-hier sont dans sa semaine.
 */
class DayChoiceTest extends EntryFixtureTest {

	private string $thursday;
	private string $wednesday;
	private string $tuesday;

	private function setClockThursday(): void {

		$this->thursday = date('Y-m-d', strtotime('thursday this week', strtotime($this->getSeason().'-07-15')));
		$this->wednesday = date('Y-m-d', strtotime($this->thursday.' -1 DAY'));
		$this->tuesday = date('Y-m-d', strtotime($this->thursday.' -2 DAYS'));

		$this->setClock($this->thursday.' 10:00:00');

	}

	/**
	 * Les puces d'un groupe, par valeur, avec celle qui est choisie.
	 */
	private function getChips(array $results, string $group): array {

		$chips = [];

		foreach($results as $result) {

			if($result['group'] === $group) {
				$chips[$result['value']] = [$result['label'], $result['selected']];
			}

		}

		return $chips;

	}

	private function getExpected(string $selected): array {

		$other = in_array($selected, [$this->thursday, $this->wednesday, $this->tuesday], TRUE) === FALSE;

		return [
			'date:' => [DateComplementUi::getRelative($this->thursday), $selected === $this->thursday],
			'date:'.DateComplementUi::getToken($this->wednesday) => [DateComplementUi::getRelative($this->wednesday), $selected === $this->wednesday],
			'date:'.DateComplementUi::getToken($this->tuesday) => [DateComplementUi::getRelative($this->tuesday), $selected === $this->tuesday],
			'dateOther' => [$other ? DateComplementUi::getDate($selected) : DateComplementUi::getOther(), $other],
		];

	}

	/**
	 * Une fertilisation à faire cette semaine, sur une culture en phase.
	 */
	private function createTaskFertilisation(): \series\Task {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$eTask = new \series\Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'action' => $this->getAction(ACTION_FERTILISATION),
			'category' => $this->getCategoryCulture(),
			'description' => NULL,
			'status' => \series\Task::TODO,
			'plannedWeek' => \Clock::week(),
			'plannedDate' => \Clock::date(),
			'variety' => new \plant\Variety(),
			'harvestSize' => new \plant\Size(),
			'repeatMaster' => new \series\Repeat(),
		]);

		// Sans `build()` : le décor fixe telles quelles la semaine et le jour prévus, le statut et la catégorie,
		// que `build()` ne prend que d'un formulaire posté (`planned`, comme `TimeIntentionLib::buildTask()`).
		\series\TaskLib::create($eTask);

		return $eTask;

	}

	private function getTaskText(string $rest): string {
		return $this->getAction(ACTION_FERTILISATION)['name'].' '.$this->getPlant()['name'].' '.$rest;
	}

	/**
	 * La récolte propose les quatre puces sous sa ligne qui écrit, celle du jour dit choisie, comme la vente.
	 */
	public function testHarvest(): void {

		$this->setClockThursday();

		$eCultivation = $this->createCultivationInPhase(TRUE);

		foreach(['' => $this->thursday, 'hier ' => $this->wednesday, 'avant-hier ' => $this->tuesday, 'lundi ' => date('Y-m-d', strtotime($this->thursday.' -3 DAYS'))] as $said => $date) {

			$reading = $this->read($this->getText('2 kg '.$said), ['cultivation' => $eCultivation['id']]);

			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], '« '.$said.' »');

			$results = HarvestIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection());

			$this->assertEquals($this->getExpected($date), $this->getChips($results, 'Date'), 'les puces du jour, « '.$said.' » choisi');
			$this->assertEquals('Date', end($results)['group'], 'le jour en dernier');

		}

		// Sans quantité, la ligne n'écrit pas encore, et le jour se choisit déjà.
		$reading = $this->read($this->getText(), ['cultivation' => $eCultivation['id']]);
		$results = HarvestIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection());

		$this->assertEquals($this->getExpected($this->thursday), $this->getChips($results, 'Date'), 'avant la quantité');

	}

	/**
	 * Une case de récolte a son jour : aucune puce ne le change.
	 */
	public function testCell(): void {

		$this->setClockThursday();

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$cell = EntryLib::getCell($this->eStructure, [
			'cultivation' => (string)$eCultivation['id'],
			'date' => $this->wednesday,
			'variety' => '',
			'harvestSize' => '',
		]);

		$reading = $this->read('2 kg ', ['cell' => $cell]);

		$this->assertTrue($reading['dateFixed'], 'le jour est celui de la case');
		$this->assertEquals([], $this->getChips(HarvestIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection()), 'Date'), 'aucune puce du jour');

		$this->assertFalse($this->read($this->getText('2 kg '), ['cultivation' => $eCultivation['id']])['dateFixed'], 'hors d\'une case, le jour se choisit');

	}

	/**
	 * La coche propose les mêmes puces, sous « Date », comme l'intervention.
	 */
	public function testDone(): void {

		if($this->requireAction(ACTION_FERTILISATION) === FALSE) {
			return;
		}

		$this->setClockThursday();
		$this->createTaskFertilisation();

		foreach(['' => $this->thursday, 'hier ' => $this->wednesday] as $said => $date) {

			$reading = $this->read($this->getTaskText($said));

			$this->assertEquals('done', $reading['intention'], '« '.$said.' » coche');
			$this->assertEquals(EntryLib::WRITE, $reading['outcome']);

			$results = DoneIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection());

			$this->assertEquals($this->getExpected($date), $this->getChips($results, 'Date'), 'les puces du jour de la coche, « '.$said.' » choisi');

		}

	}

	/**
	 * Le temps garde ses jours de la semaine, nommés comme les puces des autres intentions, et « Autre jour ».
	 */
	public function testTime(): void {

		if($this->requireAction(ACTION_FERTILISATION) === FALSE) {
			return;
		}

		$this->setClockThursday();
		$this->createTaskFertilisation();

		$reading = $this->read('temps '.$this->getTaskText('1 h '));

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);

		$chips = $this->getChips(TimeIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection()), 'Jours');
		$monday = date('Y-m-d', strtotime($this->thursday.' -3 DAYS'));

		$this->assertEquals([
			'day:'.$monday => [DateComplementUi::getChip($monday), FALSE],
			'day:'.$this->tuesday => [DateComplementUi::getRelative($this->tuesday), FALSE],
			'day:'.$this->wednesday => [DateComplementUi::getRelative($this->wednesday), FALSE],
			'day:'.$this->thursday => [DateComplementUi::getRelative($this->thursday), TRUE],
			'dateOther' => [DateComplementUi::getOther(), FALSE],
		], $chips, 'les jours de la semaine, les trois derniers nommés, puis un autre jour');

	}

}
?>
