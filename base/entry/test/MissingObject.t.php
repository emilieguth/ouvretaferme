<?php
namespace entry;

/**
 * Une phrase qui nomme ce que la saisie connaît sans pouvoir l'écrire dit ce qui manque, avec le geste qui le
 * lève, au lieu d'une liste qui ne s'ouvre pas (HN-B24, 26/10) : une espèce sans série, une série d'une saison
 * à venir, une action hors de Culture sans durée, un mot que rien ne porte.
 */
class MissingObjectTest extends EntryFixtureTest {

	private function getResults(array $reading): array {
		return EntryUi::getResults($this->eStructure, $reading, new \Collection(), EntryLib::findIntentions($this->eStructure, $reading['pending']));
	}

	/**
	 * Une espèce sans série se refuse avec ou sans verbe, et mène à la création de sa série. Tant que son nom
	 * se tape, rien ne se refuse : il peut encore en commencer un autre.
	 */
	public function testWithoutSeries(): void {

		$this->setClockInSeason();

		$ePlant = $this->createPlant('Zzcourge');
		$name = mb_strtolower($ePlant['name']);

		foreach([$name.' 12 kg', 'récolte '.$name.' 12 kg'] as $text) {

			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], '« '.$text.' » se lit en récolte');
			$this->assertEquals('noSeries', $reading['refusal']['reason'] ?? NULL, '« '.$text.' » dit qu\'il n\'y a pas de série');
			$this->assertTrue($reading['refusal']['create'], 'que le membre peut créer');
			$this->assertEquals([$ePlant['id'], $this->getSeason()], [$reading['refusal']['object']['id'], $reading['refusal']['value']], 'sur la saison du jour');

		}

		$urls = array_column($this->getResults($this->read($name.' 12 kg')), 'url');

		$this->assertEquals(['/series/series:createFromPlant?structure='.$this->eStructure['id'].'&season='.$this->getSeason().'&plant='.$ePlant['id']], $urls, 'le refus mène à la création de la série');

		$groups = array_unique(array_column($this->getResults($this->read('récolte '.$name.' 12 kg')), 'group'));

		$this->assertEquals([$ePlant['name']], $groups, 'un état, et non une faute, se range sous le nom de l\'espèce, avec le lien qui le lève');

		$this->assertEquals(NULL, $this->read('zzcourge')['refusal'], 'le premier mot en frappe ne se refuse pas');
		$this->assertEquals(NULL, $this->read('zzcourge ')['refusal'], 'le début d\'un nom connu ne se refuse pas');

		// Les mots qui continuent le nom d'une autre espèce ne nomment pas la plus courte : c'est la plus longue qui
		// manque.
		$ePlantLonger = $this->createPlant($ePlant['name'].' de');

		foreach([$name.' de', $name.' de '] as $text) {
			$refusal = $this->read($text)['refusal'];
			$this->assertEquals(['noSeries', $ePlantLonger['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], '« '.$text.' » nomme '.$ePlantLonger['name']);
		}

		// Quand ils en commencent deux qui divergent, ils ne disent pas laquelle manque : c'est l'espèce courte, dès
		// la frappe, jusqu'à ce que la suite en désigne une.
		$ePlantSibling = $this->createPlant($ePlant['name'].' de');

		foreach(['récolte '.$name.' de', 'récolte '.$name.' de 12 kg'] as $text) {
			$refusal = $this->read($text)['refusal'];
			$this->assertEquals(['noSeries', $ePlant['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], '« '.$text.' » nomme '.$ePlant['name'].', face à '.$ePlantSibling['name']);
		}

		// Suivi d'un autre mot, le nom est fini : « pomme 3 kg » n'est plus le début de Pomme de terre.
		$this->assertEquals([$ePlant['id'], 'noSeries'], [$this->read($name.' 12 kg')['refusal']['object']['id'] ?? NULL, $this->read($name.' 12 kg')['refusal']['reason'] ?? NULL], '« '.$name.' 12 kg » nomme '.$ePlant['name']);

		// Une espèce en récolte dont le nom commence pareil ne prend pas la place du nom fini : « courge 2 kg »
		// n'est pas Courgette.
		$ePlantSeries = $this->createPlant($ePlant['name'].'tte');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantSeries['name']), $ePlantSeries), TRUE);

		$reading = $this->read($name.' 12 kg');

		$this->assertEquals([$ePlant['id'], 'noSeries'], [$reading['refusal']['object']['id'] ?? NULL, $reading['refusal']['reason'] ?? NULL], '« '.$name.' 12 kg » nomme encore '.$ePlant['name']);

	}

	/**
	 * Un mot fini, suivi d'une espace, ne se continue plus que par d'autres mots : « courge␠ » dit que Courge n'a
	 * pas de série plutôt que de proposer Courgette, quand « pomme␠ » attend encore Pomme de terre.
	 */
	public function testFinishedWord(): void {

		$this->setClockInSeason();

		$ePlant = $this->createPlant('Zzpotiron');
		$name = mb_strtolower($ePlant['name']);

		$ePlantSeries = $this->createPlant($ePlant['name'].'ne');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantSeries['name']), $ePlantSeries), TRUE);

		$this->assertEquals(NULL, $this->read($name)['refusal'], 'le mot en frappe peut encore être '.$ePlantSeries['name']);

		$reading = $this->read($name.' ');
		$this->assertEquals([$ePlant['id'], 'noSeries'], [$reading['refusal']['object']['id'] ?? NULL, $reading['refusal']['reason'] ?? NULL], 'le mot fini nomme '.$ePlant['name']);

		$ePlantLonger = $this->createPlant($ePlant['name'].' de');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantLonger['name']), $ePlantLonger), TRUE);

		$this->assertEquals(NULL, $this->read($name.' ')['refusal'], 'le mot fini peut encore continuer '.$ePlantLonger['name']);

		// Le trait d'union sépare les mots d'un nom : « céleri␠ » peut encore être Céleri-rave.
		$ePlantCeleri = $this->createPlant('Zzceleri');
		$ePlantCeleriRave = $this->createPlant($ePlantCeleri['name'].'-rave');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantCeleriRave['name']), $ePlantCeleriRave), TRUE);

		$this->assertEquals(NULL, $this->read(mb_strtolower($ePlantCeleri['name']).' ')['refusal'], 'le mot fini peut encore être '.$ePlantCeleriRave['name']);

	}

	/**
	 * Une espèce dont la seule série est d'une saison à venir, hors de sa récolte, mène à sa série.
	 */
	public function testNotYet(): void {

		$this->setClockInSeason();

		$ePlant = $this->createPlant('Zzfraisier');

		$eCultivation = $this->createCultivation($this->createSeries('Série à venir', $this->getSeason() + 1), $ePlant);

		// Sans `build()` : la saison d'une culture suit celle de sa série et ne se saisit pas.
		$eCultivation['season'] = $this->getSeason() + 1;

		\series\Cultivation::model()
			->select(['season'])
			->update($eCultivation);

		$this->setPhase($eCultivation, FALSE);

		$reading = $this->read(mb_strtolower($ePlant['name']).' 2 kg');

		$this->assertEquals('notYet', $reading['refusal']['reason'] ?? NULL, 'la série ne se récolte pas encore');
		$this->assertEquals($eCultivation['id'], $reading['refusal']['cultivation']['id'], 'le refus nomme sa culture');

		$this->assertEquals([\series\SeriesUi::url($eCultivation['series'])], array_column($this->getResults($reading), 'url'), 'le refus mène à la série');

		// Une saison dite est celle qu'on cherche : la série d'une autre saison n'y répond pas.
		$reading = $this->read(mb_strtolower($ePlant['name']).' 2 kg '.$this->getSeason());

		$this->assertEquals(['noSeries', $this->getSeason()], [$reading['refusal']['reason'] ?? NULL, $reading['refusal']['value'] ?? NULL], 'la saison dite n\'a pas de série');

		// Sans semaine de récolte, une culture de la saison à venir déjà en terre ne se récolte pas encore non plus.
		$ePlantPlanted = $this->createPlant('Zzail');

		$eCultivation = $this->createCultivation($this->createSeries('Série plantée', $this->getSeason() + 1), $ePlantPlanted);

		// Sans `build()` : la saison suit celle de la série, et la semaine de départ de l'année d'avant s'écrit
		// moins cent (`\series\Cultivation::getStartWeek()`), ce qu'un formulaire écrit par sa liste de semaines.
		$eCultivation['season'] = $this->getSeason() + 1;
		$eCultivation['startWeek'] = max(1, week_number(\Clock::week()) - 2) - 100;
		$eCultivation['startAction'] = \series\Cultivation::PLANTING;
		$eCultivation['harvestWeeksExpected'] = NULL;

		\series\Cultivation::model()
			->select(['season', 'startWeek', 'startAction', 'harvestWeeksExpected'])
			->update($eCultivation);

		$reading = $this->read(mb_strtolower($ePlantPlanted['name']).' 1 kg');

		$this->assertEquals(['notYet', $eCultivation['id']], [$reading['refusal']['reason'] ?? NULL, $reading['refusal']['cultivation']['id'] ?? NULL], 'la culture en terre de la saison à venir ne se récolte pas encore');

	}

	/**
	 * Une action hors de Culture nommée seule, sans verbe ni durée, se reprend sous le verbe du temps.
	 */
	public function testActionAlone(): void {

		$this->setClockInSeason();

		$eAction = $this->createActionAdministration('Zzadmin '.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8));

		if($eAction->empty()) {
			return;
		}

		$reading = $this->read(mb_strtolower($eAction['name']));

		$this->assertEquals(['time', 'implicitDuration'], [$reading['intention'], $reading['refusal']['reason'] ?? NULL], 'l\'action seule dit ce qui manque');
		$this->assertEquals(NULL, $reading['pending'], 'le verbe choisi garde la phrase dans le champ');
		$this->assertEquals(['intention:time'], array_column($this->getResults($reading), 'value'), 'le refus propose le verbe du temps');

	}

	/**
	 * Un mot que rien ne porte se refuse une fois fini, et toutes les intentions se proposent pour repartir d'un
	 * verbe. Le début d'un verbe n'est pas inconnu.
	 */
	public function testUnknown(): void {

		$word = 'zz'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 10);

		$reading = $this->read($word.' 3');

		$this->assertEquals([NULL, 'unknown', $word], [$reading['intention'], $reading['refusal']['reason'] ?? NULL, $reading['refusal']['value'] ?? NULL], 'le mot inconnu se refuse');
		$this->assertEquals(array_keys(EntryLib::getAllowed($this->eStructure)), $reading['refusal']['intentions'], 'le refus nomme ce que connaissent les intentions du membre');

		$results = $this->getResults($reading);

		$this->assertTrue($results[0]['notice'] ?? NULL, 'le refus vient en tête, à lire');
		$this->assertEquals(array_map(fn(string $intention) => 'intention:'.$intention, array_keys(EntryLib::getAllowed($this->eStructure))), array_column($results, 'value'), 'toutes les intentions suivent');

		$reading = $this->read('hier ');

		$this->assertEquals([NULL, NULL], [$reading['refusal'], $reading['pending']], 'le jour gardé devant la phrase n\'est pas un mot inconnu');
		$this->assertEquals(array_map(fn(string $intention) => 'intention:'.$intention, array_keys(EntryLib::getAllowed($this->eStructure))), array_column($this->getResults($reading), 'value'), 'seul, il laisse toutes les intentions se proposer');
		$this->assertEquals([NULL, NULL], [$this->read('hier')['refusal'], $this->read('hier')['pending']], 'en frappe non plus, les intentions se proposent');
		$this->assertEquals(NULL, $this->read('12/10 ')['refusal'], 'un jour en chiffres non plus');
		$this->assertEquals($word, $this->read('hier '.$word.' 3')['refusal']['value'] ?? NULL, 'derrière le jour, le mot inconnu se refuse');

		$this->assertEquals(NULL, $this->read($word)['refusal'], 'le mot en frappe ne se refuse pas');
		$this->assertEquals(NULL, $this->read('rec ')['refusal'], 'le début d\'un verbe ne se refuse pas');

		// Fini, le mot se compare aux mots entiers des noms : le début d'une espèce n'est pas son nom.
		$ePlant = $this->createPlant('Zzlaitue');
		[, $letters] = explode(' ', mb_strtolower($ePlant['name']));

		$this->assertEquals('zzlait', $this->read('zzlait 3')['refusal']['value'] ?? NULL, 'le début d\'un nom, fini, se refuse');
		$this->assertEquals(NULL, $this->read('zzlait')['refusal'], 'en frappe, il peut encore commencer le nom');
		$this->assertTrue(($this->read($letters.' 3')['refusal']['reason'] ?? NULL) !== 'unknown', 'un mot entier du nom n\'est pas inconnu');

	}

}
