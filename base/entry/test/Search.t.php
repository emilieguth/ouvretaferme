<?php
namespace entry;

/**
 * Le champ vide cherche dans toutes les intentions, et une faute de frappe y trouve son nom parmi les noms
 * proches, qui se proposent sans jamais se choisir seuls (HN-B114, décidé le 2026-11-03). La même tolérance vaut
 * sous un verbe, pour l'intervention faite comme pour les autres.
 */
class SearchTest extends EntryFixtureTest {

	/**
	 * La phrase lue comme le champ la lit, et ce que le champ vide y trouve (`entry.p.php`).
	 */
	private function search(string $text): array {

		$cElement = new \Collection();
		$readings = [];

		$reading = EntryLib::read($this->eStructure, $text, [], $cElement, $readings);

		return [$reading, EntryLib::search($this->eStructure, $text, ['cell' => NULL], $reading, $readings), $cElement];

	}

	/**
	 * Le mot dont une lettre est changée à `$position`, en minuscules comme la frappe le relit.
	 */
	private function misspell(string $word, int $position): string {

		$word = mb_strtolower($word);
		$letter = ($word[$position] === 'z') ? 'y' : 'z';

		return substr_replace($word, $letter, $position, 1);

	}

	private function getFamily(array $search, string $intention): ?array {

		foreach($search['families'] as $family) {
			if($family['intention'] === $intention) {
				return $family;
			}
		}

		return NULL;

	}

	/**
	 * Une lettre de différence à partir de quatre lettres, deux à partir de sept, sur le mot entier ou sur son début :
	 * en deçà, ou au-delà, aucun nom n'est proche, et un nom que la frappe commence n'est pas une faute. Le plus proche
	 * vient en tête, et le tiret sépare les mots de la frappe comme ceux du nom. Deux lettres voisines inversées ne
	 * font qu'une faute (« chuo », « corug »).
	 */
	public function testCloseWords(): void {

		$cElement = new \Collection([
			6 => new \plant\Plant(['id' => 6, 'name' => 'Courge buissonnante']),
			1 => new \plant\Plant(['id' => 1, 'name' => 'Courgette']),
			2 => new \plant\Plant(['id' => 2, 'name' => 'Désherbage carotte']),
			3 => new \plant\Plant(['id' => 3, 'name' => 'Chou']),
			4 => new \plant\Plant(['id' => 4, 'name' => 'Céleri-rave']),
		]);

		foreach([
			'courgete' => [1, 6],
			'courh' => [6, 1],
			'celri-rave' => [4],
			'celri rave' => [4],
			'celeri-rav' => [],
			'corug' => [6, 1],
			'chuo' => [3],
			'cuhx' => [],
			'courgette' => [],
			'cour' => [],
			'chox' => [3],
			'chx' => [],
			'desherbag carote' => [2],
			'desherbaeg' => [2],
			'dzzherbage' => [2],
			'dzzzerbage' => [],
			'zzzz' => [],
		] as $text => $ids) {
			$this->assertEquals($ids, array_values(EntryLib::findClose($cElement, $text)->getIds()), '« '.$text.' »');
		}

		$this->assertTrue(EntryLib::findClose($cElement, NULL)->empty(), 'rien en attente, rien de proche');

	}

	/**
	 * Le nom d'une espèce mal tapé ne devine aucun verbe et ne nomme rien : l'espèce se propose parmi les noms
	 * proches de la récolte, et la phrase attend qu'on la choisisse. Bien tapé, le nom n'a pas de noms proches.
	 */
	public function testHarvestTypoProposed(): void {

		$this->createCultivationInPhase(TRUE);

		$ePlant = $this->getPlant();
		$word = EntryLib::split($ePlant['name'])[1];

		foreach([$this->misspell($word, 4), $this->misspell($word, 4).' '] as $text) {

			[$reading, $search] = $this->search($text);

			$this->assertEquals(NULL, $reading['intention'], '« '.$text.' » ne choisit aucune intention');
			$this->assertTrue($reading['outcome'] !== EntryLib::WRITE, '« '.$text.' » n\'écrit rien');
			$this->assertTrue($search['close'], '« '.$text.' » propose des noms proches');

			$family = $this->getFamily($search, 'harvest');

			$this->assertTrue($family !== NULL and $family['cElement']->offsetExists($ePlant['id']), '« '.$text.' » propose l\'espèce');

		}

		[$reading, $search] = $this->search(mb_substr($word, 0, 6));

		$this->assertEquals('harvest', $reading['intention'], 'le début du nom se lit en récolte');
		$this->assertFalse($search['close'], 'sans faute, pas de noms proches');
		$this->assertEquals(NULL, $this->getFamily($search, 'harvest'), 'l\'intention prise ne revient pas dans la recherche');

	}

	/**
	 * Sous le verbe de la coche, l'intervention mal tapée se propose parmi ses noms proches, sans être cochée. Sans
	 * verbe, elle se propose en intervention faite comme en temps de travail.
	 */
	public function testDoneTypoProposed(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$eTask = $this->createTask($eCultivation, ACTION_FERTILISATION, \series\Task::TODO, \Clock::week());

		$typo = $this->misspell(EntryLib::split($this->getAction(ACTION_FERTILISATION)['name'])[0], 5);

		$cElement = new \Collection();
		$reading = EntryLib::read($this->eStructure, 'fait '.$typo, cElement: $cElement);

		$this->assertEquals('done', $reading['intention']);
		$this->assertTrue($reading['object']->empty(), 'aucune intervention n\'est choisie');
		$this->assertTrue(EntryLib::findObjects($cElement, $reading['pending'])->empty(), 'la faute ne commence aucun nom');

		$cElementClose = EntryLib::findClose($cElement, $reading['pending']);

		$names = array_map(fn(string $name) => EntryLib::split($name), $cElementClose->getColumn('name'));

		$this->assertTrue(in_array(EntryLib::split($eTask['action']['name'].' '.$this->getPlant()['name']), $names, TRUE), 'l\'intervention est proposée parmi les noms proches');

		[$reading, $search] = $this->search($typo);

		$this->assertEquals(NULL, $reading['intention'], 'sans verbe, rien n\'est choisi');
		$this->assertTrue($search['close']);
		$this->assertTrue($this->getFamily($search, 'done') !== NULL, 'proposée en intervention faite');
		$this->assertTrue($this->getFamily($search, 'time') !== NULL, 'et en temps de travail');

	}

	/**
	 * Une action seule, sans intervention de la semaine, ne se montre que lorsque la frappe commence son nom
	 * (`TimeIntentionLib::getShown()`), ce qu'une faute ne fait jamais : parmi les noms proches, elle se propose quand
	 * même, sous le verbe comme depuis le champ vide.
	 */
	public function testActionAloneTypoProposed(): void {

		$this->createCultivationInPhase(TRUE);

		$name = $this->getAction(ACTION_FERTILISATION)['name'];
		$typo = $this->misspell(EntryLib::split($name)[0], 5);

		$cElement = new \Collection();
		$reading = EntryLib::read($this->eStructure, 'fait '.$typo, cElement: $cElement);

		$cElementClose = EntryLib::getShownClose(DoneIntentionLib::class, $this->eStructure, $reading, EntryLib::findClose($cElement, $reading['pending']));

		$this->assertTrue(in_array($name, $cElementClose->getColumn('name'), TRUE), 'sous le verbe, l\'action seule est proposée');

		[, $search] = $this->search($typo);

		// Une famille absente ne propose rien : l'assertion échoue, plutôt qu'une erreur n'interrompe le test.
		$this->assertTrue(in_array($name, ($this->getFamily($search, 'done')['cElement'] ?? new \Collection())->getColumn('name'), TRUE), 'depuis le champ vide, en intervention faite');
		$this->assertTrue(in_array($name, ($this->getFamily($search, 'time')['cElement'] ?? new \Collection())->getColumn('name'), TRUE), 'et en temps de travail');

	}

	/**
	 * Les suggestions des noms proches portent devant leur valeur l'intention que leur choix pose, et aucune ne
	 * s'écrit : le champ attend le geste.
	 */
	public function testResultsCarryIntention(): void {

		$this->createCultivationInPhase(TRUE);

		$ePlant = $this->getPlant();
		$text = $this->misspell(EntryLib::split($ePlant['name'])[1], 4);

		[$reading, $search, $cElement] = $this->search($text);

		$results = EntryUi::getResults($this->eStructure, $reading, EntryLib::findObjects($cElement, $reading['pending']), EntryLib::findIntentions($this->eStructure, $reading['pending']), search: $search);
		$values = array_column($results, 'value');

		$this->assertTrue(in_array('search:harvest:plant:'.$ePlant['id'], $values, TRUE), 'l\'espèce se choisit en récolte');
		$this->assertFalse(in_array('write', $values, TRUE), 'rien ne s\'écrit');

		$this->assertEquals([], EntryUi::getEntry($this->read(''))['searched'], 'le champ vide ne cherche rien');
		$this->assertEquals(['harvest' => $text], EntryUi::getEntry($reading, search: $search)['searched'], 'le choix retire les mots qui ont cherché');

	}

}
?>
