<?php
namespace entry;

/**
 * Les saisies à la suite (HN-B104) : après une écriture, le verbe reste en jeton avec le jour et la personne, et une
 * récolte propose « Encore » les séries de l'espèce qu'elle vient d'écrire, tant que rien n'est tapé. Le jour repris
 * se dit tel. Une vente ne garde pas son jour.
 */
class ChainTest extends EntryFixtureTest {

	/**
	 * Les instructions et les valeurs qu'une route du champ rend, comme `Ajax.Query` les reçoit.
	 */
	private function getOutput(string $route, array $input): array {

		$action = $this->executePageAction('entry/entry:'.$route, $input + [
			'structure' => $this->eStructure['id'],
		]);

		$this->assertTrue($action instanceof \ViewAction, $route.' rend sa vue');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('entry/entry', 'view');

		$view = \View::get($route, $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return [$data, $template->export()];

	}

	private function getAgain(int $plant): array {
		return ['intention' => 'harvest', 'object' => $plant];
	}

	/**
	 * Les suggestions « Encore » d'une lecture, par série.
	 */
	private function getAgainResults(array $reading, \Collection $cElement): array {

		$results = [];

		foreach(HarvestIntentionUi::getResults($this->eStructure, $reading, $cElement, new \Collection()) as $result) {

			if(str_starts_with($result['value'], 'again:')) {
				$results[$result['value']] = $result;
			}

		}

		return $results;

	}

	/**
	 * Une espèce de deux séries, dont la première vient d'être récoltée : la lecture du verbe seul propose les deux,
	 * la récoltée cochée, chacune avec l'espèce dont elle prend la place.
	 */
	public function testAgain(): void {

		$eCultivationFirst = $this->createCultivationInPhase(TRUE, 'Série première');
		$eCultivationSecond = $this->createCultivationInPhase(TRUE, 'Série seconde');

		$reading = $this->read($this->getText('2 kg '), ['cultivation' => $eCultivationFirst['id']]);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);

		EntryLib::write($this->eStructure, $reading);

		$plant = $this->getPlant()['id'];

		$cElement = new \Collection();
		$reading = EntryLib::read($this->eStructure, 'récolte ', ['again' => $this->getAgain($plant)], $cElement);

		$this->assertTrue($reading['cAgain']->offsetExists($eCultivationFirst['id']), 'la série récoltée');
		$this->assertTrue($reading['cAgain']->offsetExists($eCultivationSecond['id']), 'l\'autre série');
		$this->assertEquals(2, $reading['cAgain']->count());

		$results = $this->getAgainResults($reading, $cElement);

		$valueFirst = 'again:'.$plant.':'.$eCultivationFirst['id'];
		$valueSecond = 'again:'.$plant.':'.$eCultivationSecond['id'];

		$this->assertEquals(2, count($results));
		$this->assertTrue($results[$valueFirst]['done'] ?? FALSE, 'la série récoltée est cochée');
		$this->assertFalse($results[$valueSecond]['done'] ?? FALSE, 'la série pas encore récoltée ne l\'est pas');
		$this->assertEquals($this->getPlant()['name'], $results[$valueSecond]['token']);

	}

	/**
	 * Rien à proposer à la suite : une espèce d'une seule série en phase, une phrase qui nomme déjà l'espèce, un objet que
	 * la lecture ne connaît pas, ou une lecture sans verbe.
	 */
	public function testAgainNone(): void {

		$this->createCultivationInPhase(TRUE, 'Série seule');

		$plant = $this->getPlant()['id'];

		$this->assertTrue($this->read('récolte ', ['again' => $this->getAgain($plant)])['cAgain']->empty(), 'une seule série');

		$this->createCultivationInPhase(TRUE, 'Série autre');

		$this->createCultivationInPhase(FALSE, 'Série hors phase');

		$this->assertEquals(2, $this->read('récolte ', ['again' => $this->getAgain($plant)])['cAgain']->count(), 'deux séries en phase, sans celle hors phase');
		$this->assertTrue($this->read($this->getText(), ['again' => $this->getAgain($plant)])['cAgain']->empty(), 'l\'espèce nommée');
		$this->assertTrue($this->read('récolte ', ['again' => $this->getAgain(0)])['cAgain']->empty(), 'un objet inconnu');
		$this->assertTrue($this->read('récolte ', ['again' => ['intention' => 'time', 'object' => $plant]])['cAgain']->empty(), 'l\'objet d\'une autre intention');
		$this->assertTrue($this->read('', ['again' => $this->getAgain($plant)])['cAgain']->empty(), 'sans verbe');
		$this->assertTrue($this->read('récolte ')['cAgain']->empty(), 'sans écriture précédente');

	}

	/**
	 * L'écriture rend son verbe, son objet et son jour pour la saisie suivante, qui propose la suite tant que rien
	 * n'est tapé et dit le jour repris tant que son jeton reste.
	 */
	public function testPage(): void {

		$this->setClockInSeason();

		$eCultivationFirst = $this->createCultivationInPhase(TRUE, 'Série première');
		$this->createCultivationInPhase(TRUE, 'Série seconde');

		$plant = $this->getPlant()['id'];
		$yesterday = date('Y-m-d', \Clock::shift('-1 DAY'));

		[, $output] = $this->getOutput('doWrite', [
			'prefix' => 'Récolte hier '.$this->getPlant()['name'],
			'query' => '2 kg ',
			'cultivation' => $eCultivationFirst['id'],
		]);

		$this->assertTrue($output['written']);
		$this->assertEquals('harvest', $output['intention']);
		$this->assertEquals('harvest:'.$plant, $output['again']);
		$this->assertEquals($yesterday, $output['date']['value']);

		$prefix = 'Récolte '.$output['date']['label'];

		[$data] = $this->getOutput('read', ['prefix' => $prefix, 'query' => '', 'again' => 'harvest:'.$plant, 'dateKept' => 1]);

		$this->assertEquals(2, $data->reading['cAgain']->count(), 'la suite proposée');
		$this->assertTrue($data->reading['dateKept'], 'le jour repris');
		$this->assertEquals($yesterday, $data->reading['date']);

		[$data] = $this->getOutput('read', ['prefix' => $prefix, 'query' => 'to', 'again' => 'harvest:'.$plant, 'dateKept' => 1]);

		$this->assertTrue($data->reading['cAgain']->empty(), 'la frappe dit ce qu\'elle cherche');

		[$data] = $this->getOutput('read', ['prefix' => $prefix, 'query' => '', 'again' => 'sale:'.$plant]);

		$this->assertTrue($data->reading['cAgain']->empty(), 'l\'objet d\'une vente sous une récolte');

		[$data] = $this->getOutput('read', ['prefix' => 'Récolte', 'query' => '', 'again' => 'harvest:'.$plant, 'dateKept' => 1]);

		$this->assertFalse($data->reading['dateKept'], 'le jeton du jour retiré');

		[$data] = $this->getOutput('read', ['prefix' => $prefix, 'query' => '']);

		$this->assertFalse($data->reading['dateKept'], 'un jour que la phrase dit');

	}

}
?>
