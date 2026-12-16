<?php
namespace planning;

/**
 * La saisie d'une récolte sur une structure qui ne suit pas le temps de travail (`Structure::hasTime()`,
 * retour de Camille du 12/10, lot AZ) : ni le pavé, en ajout comme en remplacement, ni « Nouvelle récolte » n'ont de bloc
 * Temps, et un temps posté quand même est refusé par `build()` (`Timesheet::time.untracked`), depuis l'écran
 * des récoltes comme depuis une carte de la Semaine. Avec le suivi, la même saisie écrit son temps.
 *
 * Lancement : dev/test package=planning file=HarvestTimeUntracked
 */
class HarvestTimeUntrackedTest extends HarvestFixtureTest {

	private bool $timeBefore;

	public function setUp(): void {

		parent::setUp();

		$this->timeBefore = $this->getConfiguration()['time'];

	}

	public function tearDown(): void {

		$this->getConfiguration()['time'] = $this->timeBefore;

		parent::tearDown();

	}

	/**
	 * Les fonctionnalités que lit `Structure::hasTime()`, mémorisées par structure (`Structure::conf()`) : la page
	 * exécutée la relit par l'identifiant de la structure, et prend donc celle-ci.
	 */
	private function getConfiguration(): \structure\Feature {

		return \structure\StructureLib::getById($this->eStructure['id'])->conf(\structure\Feature::class);

	}

	/**
	 * Sans `FeatureLib` : le réglage se pose sur la configuration mémorisée seulement, que `tearDown()`
	 * remet, et la ligne de la structure n'est pas touchée, aucun autre test ne la voyant changer.
	 */
	private function setTime(bool $time): void {

		$this->getConfiguration()['time'] = $time;

	}

	public function testHarvestWeekRefusesTime(): void {

		$this->setTime(FALSE);

		$eCultivation = $this->createCultivation();

		[, , $action] = $this->call('doHarvest', [
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'harvestMore' => '3',
			'time' => $this->getTimeInput('0.5'),
		], 'POST');

		$this->assertTrue(in_array('Timesheet::time.untracked', $this->getFails($action)), 'un temps posté sans suivi du temps n\'est pas refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(0, $this->countTime($eCultivation), 'un temps posté sans suivi du temps est écrit');

		[, , $action] = $this->call('doHarvest', [
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'harvestMore' => '3',
		], 'POST');

		$this->assertTrue($action instanceof \ViewAction, 'une récolte sans temps est refusée sans suivi du temps : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(0, $this->countTime($eCultivation), 'une récolte sans suivi du temps écrit un temps');

	}

	public function testTaskWeekRefusesTime(): void {

		$this->setTime(FALSE);

		$eCultivation = $this->createCultivation();
		$eTask = $this->createTask($eCultivation, ACTION_RECOLTE, \series\Task::TODO, \Clock::week());

		[, , $action] = $this->callTask('doHarvest', $eTask, [
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'harvestMore' => '3',
			'panel' => 1,
			'time' => $this->getTimeInput('0.5'),
		]);

		$this->assertTrue(in_array('Timesheet::time.untracked', $this->getFails($action)), 'un temps posté depuis une carte sans suivi du temps n\'est pas refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(0, $this->countTime($eCultivation), 'un temps posté depuis une carte sans suivi du temps est écrit');

	}

	public function testTrackedWritesTime(): void {

		$this->setTime(TRUE);

		$eCultivation = $this->createCultivation();

		[, , $action] = $this->call('doHarvest', [
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'harvestMore' => '3',
			'time' => $this->getTimeInput('0.5'),
		], 'POST');

		$this->assertTrue($action instanceof \ViewAction, 'la saisie avec temps est refusée avec le suivi : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(1, $this->countTime($eCultivation), 'le temps n\'est pas écrit avec le suivi');

	}

	/**
	 * La saisie détaillée du pavé, en ajout comme en remplacement, et « Nouvelle récolte » montrent le bloc Temps avec le
	 * suivi, et aucun sans lui.
	 */
	public function testEntryScreens(): void {

		$eCultivation = $this->createCultivation();
		$this->createHarvest($this->createTaskHarvest($eCultivation, \Clock::week(), \Clock::date()), 2.0, \Clock::date());

		foreach([TRUE, FALSE] as $time) {

			$this->setTime($time);

			$case = $time ? 'avec suivi' : 'sans suivi';

			[, $instructions, $action] = $this->call('open', ['cultivation' => $eCultivation['id'], 'date' => \Clock::date(), 'mode' => 'add'], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, $case.' : la saisie détaillée ne s\'ouvre pas') === FALSE) {
				continue;
			}

			// Un ajout déplie la saisie détaillée du pavé
			$inserted = $this->getInserted($instructions, '#planning-harvest-keypad [data-keypad-detail]');
			$detail = $this->getDocument($inserted);

			$this->assertTrue($inserted !== '', $case.' : la réponse ne pose pas la saisie détaillée');
			$this->assertEquals($time, $detail->querySelector('.planning-harvest-entry-time') !== NULL, $case.' : la saisie détaillée '.($time ? 'ne montre pas' : 'montre').' le bloc Temps');
			$this->assertEquals($time, $detail->querySelector('[name^="time["]') !== NULL, $case.' : la saisie détaillée '.($time ? 'ne poste pas' : 'poste').' un temps');

			[, $instructions, $action] = $this->call('open', ['cultivation' => $eCultivation['id'], 'date' => \Clock::date(), 'mode' => 'replace'], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, $case.' : le remplacement ne s\'ouvre pas') === FALSE) {
				continue;
			}

			// Un remplacement charge la saisie détaillée du pavé dès l'ouverture
			$replace = $this->getDocument($this->getInserted($instructions, '#planning-harvest-keypad [data-keypad-detail]'));

			$this->assertEquals($time, $replace->querySelector('.planning-harvest-entry-time') !== NULL, $case.' : le remplacement '.($time ? 'ne montre pas' : 'montre').' le temps des personnes');
			$this->assertEquals($time, $replace->querySelector('[name^="time["]') !== NULL, $case.' : le remplacement '.($time ? 'ne poste pas' : 'poste').' un temps');

			[, $instructions, $action] = $this->call('opener', ['cultivation' => $eCultivation['id'], 'origin' => 'recoltes', 'screen' => \Clock::week()], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, $case.' : le pavé de « Nouvelle récolte » ne s\'ouvre pas') === FALSE) {
				continue;
			}

			$opener = $this->getDocument($this->getInserted($instructions, 'body'))->querySelector('#planning-harvest-opener > a');

			$this->assertEquals($time, $opener?->hasAttribute('data-keypad-time'), $case.' : le pavé de « Nouvelle récolte » '.($time ? 'ne montre pas' : 'montre').' la case Temps');

		}

	}

	private function countTime(\series\Cultivation $eCultivation): int {

		return \series\Timesheet::model()
			->whereCultivation($eCultivation)
			->count();

	}

	private function getDocument(string $html): \Dom\HTMLDocument {

		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

	}

	/** Le HTML que la réponse insère dans le nœud nommé. */
	private function getInserted(array $instructions, string $selector): string {

		$html = '';

		foreach($instructions as $instruction) {

			if($instruction[0] === 'js' or $instruction[1] !== $selector) {
				continue;
			}

			foreach($instruction[2] as $call) {

				[$method, $arguments] = $call + [1 => []];

				if($method === 'insertAdjacentHtml') {
					$html .= $arguments[1];
				} else if($method === 'innerHtml') {
					$html .= $arguments[0];
				}

			}

		}

		return $html;

	}

}
?>
