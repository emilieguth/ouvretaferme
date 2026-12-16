<?php
namespace aggregate;

/**
 * Le calendrier type se sème depuis un fichier figé (`lib/calendarData.php`), et non d'un calcul :
 * ce que la table porte après le semis est ce que le fichier dit, ligne pour ligne.
 *
 * La production ne calcule jamais le calendrier (02/10/2026). Un semis qui sauterait une
 * espèce, en doublerait une ou laisserait derrière lui les lignes d'un calcul précédent ne se
 * verrait nulle part : la table est servie sans relecture, et une espèce sans ligne part au départ
 * des paniers sans saison. Chaque règle est éprouvée avec son pendant :
 *
 * 1. après le semis, la table et le fichier se valent dans les deux sens, et une ligne d'un calcul
 *    précédent que le fichier ne porte pas a disparu ;
 * 2. un second semis ne double rien ;
 * 3. un fqn que le référentiel partagé ne porte pas est nommé, et rien n'est écrit ;
 * 4. `migration/2026-12-13-paniers-calendrier-de-depart.php`, qui sème le calendrier d'une installation tirée de
 *    la copie publique, se dit à jouer sur une table vide, la sème du fichier puis se dit joué, et ne réécrit
 *    pas une table qui porte des lignes, même une de moins que le fichier.
 *
 * Isolation : la transaction de `TransactionTest`, annulée après chaque méthode. Le semis ouvre sa propre
 * transaction, imbriquée dans celle du test : son commit ne part pas.
 *
 * Lancement : dev/test package=aggregate file=CalendarSeed
 */
class CalendarSeedTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Calendar::model();
	}

	public function testSeed(): void {

		$frozen = CalendarLib::getFrozen();

		$this->assertTrue($frozen !== [], 'Le fichier figé porte des espèces');

		// Une ligne que le fichier ne porte pas, comme un calcul précédent en aurait laissé : le
		// semis réécrit la table, il ne la complète pas.
		$ePlantForeign = $this->getPlantForeign($frozen);

		// `build()` aurait vérifié des valeurs postées : la table n'a aucun formulaire, et ce décor
		// passe par l'écriture de lot du module, comme une projection.
		CalendarLib::createCollection(new \Collection([new Calendar([
			'climate' => Calendar::OCEANIC,
			'plant' => $ePlantForeign,
			'harvestWeeks' => [1],
			'weeks' => [1],
			'structures' => 30,
			'fallback' => FALSE,
			'online' => TRUE,
		])]));

		$counts = CalendarLib::seed($frozen);

		$expected = $this->getFlat($frozen);
		$written = $this->getWritten();

		$this->assertEquals([], $counts['missing'], 'Espèces du fichier absentes du référentiel partagé : '.implode(', ', $counts['missing']));
		$this->assertEquals(count($expected), $counts['calendars'], 'Le semis compte une ligne par climat de chaque espèce du fichier');

		$absent = array_diff(array_keys($expected), array_keys($written));
		$surplus = array_diff(array_keys($written), array_keys($expected));

		$this->assertEquals([], $absent, 'Lignes du fichier absentes de la table après le semis : '.implode(', ', $absent));
		$this->assertEquals([], $surplus, 'Lignes de la table que le fichier ne porte pas : '.implode(', ', $surplus));

		$different = [];

		foreach($expected as $key => $calendar) {

			if(array_key_exists($key, $written) and $written[$key] !== $calendar) {
				$different[] = $key;
			}

		}

		$this->assertEquals([], $different, 'Lignes dont la table ne porte pas les valeurs du fichier : '.implode(', ', $different));

		$this->assertEquals(0, Calendar::model()->whereOnline(FALSE)->count(), 'Toute ligne semée est servie');

	}

	public function testSeedTwice(): void {

		$frozen = CalendarLib::getFrozen();

		CalendarLib::seed($frozen);
		$first = $this->getWritten();

		$counts = CalendarLib::seed($frozen);

		$this->assertEquals(count($first), $counts['calendars'], 'Un second semis écrit autant de lignes');
		$this->assertEquals($first, $this->getWritten(), 'Un second semis rend les mêmes lignes, sans en doubler aucune');
		$this->assertEquals(count($first), Calendar::model()->count(), 'La table ne porte que les lignes du fichier');

	}

	public function testMissing(): void {

		$frozen = CalendarLib::getFrozen();

		CalendarLib::seed($frozen);
		$before = $this->getWritten();

		$fqn = 'espece-absente-du-referentiel';

		$this->assertFalse(\reference\Plant::model()->whereFqn($fqn)->exists(), 'Le fqn du test n\'est pas au référentiel');

		// Un fichier réduit à deux espèces, dont une absente : s'il était semé, la table n'en
		// porterait plus qu'une.
		$fqnKnown = array_key_first($frozen);

		$counts = CalendarLib::seed([
			$fqnKnown => $frozen[$fqnKnown],
			$fqn => $frozen[$fqnKnown],
		]);

		$this->assertEquals([$fqn], $counts['missing'], 'Le fqn absent est nommé');
		$this->assertEquals(0, $counts['calendars'], 'Rien n\'est compté comme écrit');
		$this->assertEquals($before, $this->getWritten(), 'La table reste telle qu\'avant le semis refusé');

	}

	public function testScriptSeedsEmptyTable(): void {

		CalendarLib::deleteOffline();
		CalendarLib::deleteOnline();

		$script = $this->getScript();

		$this->assertFalse($script->check(), 'Une table sans calendrier est à semer');

		$script->run();

		$this->assertTrue($script->check(), 'Semée, la table se dit jouée');
		$this->assertEquals($this->getFlat(CalendarLib::getFrozen()), $this->getWritten(), 'Le script sème le fichier, ligne pour ligne');

		$script->run();

		$this->assertEquals(count($this->getFlat(CalendarLib::getFrozen())), Calendar::model()->count(), 'Un second passage n\'ajoute rien');

	}

	public function testScriptLeavesFilledTable(): void {

		CalendarLib::seed(CalendarLib::getFrozen());

		$eCalendar = Calendar::model()
			->select(['id'])
			->sort(['id' => SORT_ASC])
			->get();

		// Une ligne de moins que le fichier : une table que la projection aurait réécrite autrement.
		CalendarLib::delete($eCalendar);

		$before = $this->getWritten();
		$script = $this->getScript();

		$this->assertTrue($script->check(), 'Une table qui porte des lignes se dit jouée, même sans l\'une d\'elles');

		$script->run();

		$this->assertEquals($before, $this->getWritten(), 'La ligne retirée ne revient pas');

	}

	private function getScript(): \data\UpgradeLib {
		return require LIME_DIRECTORY.'/migration/2026-12-13-paniers-calendrier-de-depart.php';
	}

	/**
	 * Le fichier à plat, `['fqn climat' => [harvestWeeks, weeks, structures, fallback]]`.
	 */
	private function getFlat(array $frozen): array {

		$flat = [];

		foreach($frozen as $fqn => $climates) {

			foreach($climates as $climate => $calendar) {
				$flat[$fqn.' '.$climate] = [$calendar['harvestWeeks'], $calendar['weeks'], $calendar['structures'], $calendar['fallback']];
			}

		}

		return $flat;

	}

	/**
	 * La table à plat, dans la même forme que `getFlat()`.
	 */
	private function getWritten(): array {

		$cCalendar = Calendar::model()
			->select(['id', 'climate', 'plant' => ['fqn'], 'harvestWeeks', 'weeks', 'structures', 'fallback'])
			->getCollection();

		$flat = [];

		foreach($cCalendar as $eCalendar) {
			$flat[$eCalendar['plant']['fqn'].' '.$eCalendar['climate']] = [$eCalendar['harvestWeeks'], $eCalendar['weeks'], $eCalendar['structures'], $eCalendar['fallback']];
		}

		return $flat;

	}

	/**
	 * Une espèce du référentiel partagé que le fichier ne porte pas.
	 */
	private function getPlantForeign(array $frozen): \reference\Plant {

		$ePlant = \reference\Plant::model()
			->select(['id', 'fqn'])
			->whereFqn('NOT IN', array_keys($frozen))
			->sort(['id' => SORT_ASC])
			->get();

		$this->assertTrue($ePlant->notEmpty(), 'Le référentiel porte une espèce hors du fichier');

		// La ligne du décor ne doit pas buter sur l'UNIQUE (climate, plant) d'un calcul resté en table.
		Calendar::model()
			->wherePlant($ePlant)
			->delete();

		return $ePlant;

	}

}
?>
