<?php
namespace planning;

/**
 * La rangée des Interventions est une seule barre de gestes (barre-dans-planning, piste B du 10/12) : la période
 * dans son groupe de tête, puis la recherche et les gestes qui la suivent, Affichage, « Sélectionner »,
 * « Terminé » et les « + ». Le socle ne met à sa hauteur et à son habit que ses enfants directs
 * (`component.css`, util-gestures-bar) : un geste rendu dans une enveloppe s'affiche encore, plus petit et
 * teinté, sans que rien ne casse, d'où ce test. La Semaine en Colonnes garde ses « + » à côté du titre de
 * chaque colonne, hors de la barre (décision du 10/12). Le rendu de la période et de la recherche seules est
 * dans `TabToolsTest`, ce qu'on voit à chaque largeur se regarde dans Chrome. Au téléphone, la recherche reste à
 * côté de la période (`$searchWithStart`, décidé le 10/12), ce que la barre porte par sa classe.
 *
 * Le jour du décor est le jeudi de la semaine 39 : « + Fait » y est proposé.
 *
 * Lancement : dev/test package=planning file=TaskToolsBar
 */
class TaskToolsBarTest extends HarvestFixtureTest {

	public function testWeekViews(): void {

		$this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());

		foreach([\structure\Member::CARDS => TRUE, \structure\Member::GRID => FALSE] as $view => $select) {
			$this->assertBar($this->renderWeek($view), '#planning-week', 'la Semaine en '.$view, $select);
		}

		$document = $this->renderWeek(\structure\Member::COLUMNS);

		$this->assertTrue($document->querySelector('#planning-week > .planning-tools > .util-gestures-bar > .util-gestures-bar-start > .planning-period') !== NULL, 'la Semaine en Colonnes ne pose pas la période en tête de la barre');
		$this->assertEquals(0, $document->querySelectorAll('#planning-week > .planning-tools a[href*=":create"]')->length, 'la Semaine en Colonnes pose un « + » dans la barre');
		$this->assertTrue($document->querySelectorAll('#planning-week .planning-week-pile-create a[href*=":create"]')->length > 0, 'la Semaine en Colonnes ne garde pas ses « + » à côté des colonnes');

	}

	public function testDayAndYear(): void {

		$this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());

		[$document] = $this->renderTaskDay();
		$this->assertBar($document, '#planning-day', 'le Jour', TRUE);

		[$document] = $this->renderTaskYear();
		$this->assertBar($document, '#planning-year', 'l\'Année', FALSE);

	}

	/**
	 * La période est enfant direct du groupe de tête, et chaque geste, enfant direct du groupe de la recherche.
	 */
	private function assertBar(\Dom\HTMLDocument $document, string $screen, string $name, bool $select): void {

		$bar = $screen.' > .planning-tools > .util-gestures-bar.util-gestures-bar-search-with-start';

		if($this->assertTrue($document->querySelector($bar) !== NULL, $name.' ne pose pas de barre de gestes qui garde la recherche à côté de la période au téléphone') === FALSE) {
			return;
		}

		$this->assertTrue($document->querySelector($bar.' > .util-gestures-bar-start > .util-filter-options.planning-period') !== NULL, $name.' ne pose pas la période en tête de la barre');
		$this->assertTrue($document->querySelector($bar.' > .util-gestures-bar-search > .planning-search') !== NULL, $name.' ne pose pas la recherche dans la barre');

		$gestures = [
			'Affichage' => '.planning-display',
			'« + »' => 'a[href*=":create"]',
		];

		if($select) {
			$gestures['« Sélectionner »'] = '.planning-select-open';
			$gestures['« Terminé »'] = '.planning-select-close';
		}

		foreach($gestures as $gesture => $selector) {

			$all = $document->querySelectorAll($screen.' > .planning-tools '.$selector)->length;
			$direct = $document->querySelectorAll($bar.' > .util-gestures-bar-search > '.$selector)->length;

			$this->assertTrue($all > 0 and $all === $direct, $name.' rend '.$gesture.' hors des gestes directs de la barre ('.$direct.' sur '.$all.')');

		}

		$this->assertTrue($document->querySelectorAll($bar.' > .util-gestures-bar-search > a[href*=":create"]')->length >= 2, $name.' ne pose pas « + À faire » et « + Fait » dans la barre');

	}

	private function renderWeek(string $view): \Dom\HTMLDocument {

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/semaine/'.\Clock::week(), ['view' => $view], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la Semaine en '.$view.' ne se rend pas') === FALSE) {
			return \Dom\HTMLDocument::createEmpty();
		}

		[, , $html] = $this->runView('taskWeek', $action, 'taskWeek');

		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

	}

}
?>
