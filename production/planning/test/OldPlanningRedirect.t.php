<?php
namespace planning;

/**
 * Les adresses de l'ancien planning, retiré le 2026-11-23, redirigent vers le même écran du nouveau.
 *
 * Quotidien mène au Jour et Hebdomadaire à la Semaine, sur la même semaine. L'Annuel affichait un mois et
 * l'Année attend une semaine : la semaine en cours pour le mois en cours, sinon celle du 4 du mois, qui
 * appartient toujours à l'année affichée. Une période hors des saisons de la structure mène à la semaine
 * en cours, et le panneau d'une action sur une semaine mène à la Semaine.
 *
 * Lancement : dev/test package=planning file=OldPlanningRedirect
 */
class OldPlanningRedirectTest extends HarvestFixtureTest {

	public function testRedirects(): void {

		$season = $this->getSeason();
		$week = $season.'-W36';
		$base = 'ferme/'.$this->eStructure['id'];

		foreach([
			'Quotidien' => [$base.'/planning/daily/'.$week.'/3', TaskDayUi::url($this->eStructure, $week)],
			'Quotidien sans période' => [$base.'/planning/daily', TaskDayUi::url($this->eStructure, \Clock::week())],
			'Hebdomadaire' => [$base.'/planning/weekly/'.$week, TaskWeekUi::url($this->eStructure, $week)],
			'Hebdomadaire hors des saisons' => [$base.'/planning/weekly/1990-W10', TaskWeekUi::url($this->eStructure, \Clock::week())],
			'Annuel, mois en cours' => [$base.'/planning/yearly/'.$season.'/'.(int)\Clock::format('n'), TaskYearUi::url($this->eStructure, \Clock::week())],
			'Annuel, janvier' => [$base.'/planning/yearly/'.$season.'/1', TaskYearUi::url($this->eStructure, $season.'-W01')],
			'Annuel, mars' => [$base.'/planning/yearly/'.$season.'/3', TaskYearUi::url($this->eStructure, toWeek($season.'-03-04'))],
			'Annuel sans période' => [$base.'/planning/yearly', TaskYearUi::url($this->eStructure, \Clock::week())],
			'Annuel hors des saisons' => [$base.'/planning/yearly/1990/1', TaskYearUi::url($this->eStructure, \Clock::week())],
			'Action d\'une semaine' => [$base.'/intervention/'.$week.'/1', TaskWeekUi::url($this->eStructure, $week)],
		] as $case => [$path, $expected]) {

			$action = $this->executePage($path, [], 'GET');

			if($this->assertTrue($action instanceof \RedirectAction, $case.' : l\'ancienne adresse ne redirige pas') === FALSE) {
				continue;
			}

			$this->assertEquals($expected, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), $case.' : la redirection ne mène pas au même écran');

		}

	}

	/**
	 * Les adresses sous `/planning-v2/`, renommé `/planning/` le 2026-12-10 : chaque écran, avec et sans semaine,
	 * mène au même écran en 301, la requête reprise derrière. Un écran ou un segment hors de leurs formes est refusé.
	 */
	public function testPlanningV2Redirects(): void {

		$week = $this->getSeason().'-W36';
		$date = $this->getSeason().'-09-02';
		$base = 'ferme/'.$this->eStructure['id'].'/planning-v2';
		$eTask = new \series\Task(['id' => 123, 'structure' => $this->eStructure]);

		foreach([
			'Semaine' => [$base.'/semaine', TaskWeekUi::url($this->eStructure)],
			'Semaine datée' => [$base.'/semaine/'.$week, TaskWeekUi::url($this->eStructure, $week)],
			'Répartir' => [$base.'/repartir/'.$week, TaskWeekUi::url($this->eStructure, $week)],
			'Personnaliser' => [$base.'/personnaliser', TaskWeekUi::urlCustomize($this->eStructure, \Clock::week())],
			'Personnaliser daté' => [$base.'/personnaliser/'.$week, TaskWeekUi::urlCustomize($this->eStructure, $week)],
			'Jour' => [$base.'/jour/'.$week, TaskDayUi::url($this->eStructure, $week)],
			'Année' => [$base.'/annee/'.$week, TaskYearUi::url($this->eStructure, $week)],
			'Temps' => [$base.'/temps/'.$week, TimeDayUi::url($this->eStructure, $week)],
			'Absences' => [$base.'/absences/'.$week, AbsenceUi::url($this->eStructure, $week)],
			'Récoltes' => [$base.'/recoltes', HarvestWeekUi::url($this->eStructure)],
			'Récoltes datées' => [$base.'/recoltes/'.$week, HarvestWeekUi::url($this->eStructure, $week)],
			'Récoltes d\'un jour' => [$base.'/recoltes/jour', HarvestWeekUi::url($this->eStructure).'/jour'],
			'Récoltes d\'un jour daté' => [$base.'/recoltes/jour/'.$date, HarvestWeekUi::url($this->eStructure).'/jour/'.$date],
			'Intervention' => [$base.'/intervention/123', TaskDetailUi::url($eTask)],
		] as $case => [$path, $expected]) {

			$action = $this->executePage($path, [], 'GET');

			if($this->assertTrue($action instanceof \PermanentRedirectAction, $case.' : l\'adresse sous /planning-v2/ ne redirige pas en 301') === FALSE) {
				continue;
			}

			$url = new \ReflectionProperty(\PermanentRedirectAction::class, 'url')->getValue($action);

			$this->assertTrue(str_contains($expected, '/planning-v2/') === FALSE, $case.' : l\'écran attendu est encore sous /planning-v2/');
			$this->assertEquals($expected.LIME_REQUEST_ARGS, $url, $case.' : la redirection ne mène pas au même écran, la requête derrière');

		}

		foreach([
			'Écran inconnu' => $base.'/inconnu',
			'Semaine illisible' => $base.'/semaine/2026-42',
			'Semaine suivie d\'un segment' => $base.'/semaine/'.$week.'/x',
			'Récoltes d\'un jour illisible' => $base.'/recoltes/jour/2026-13-45',
			'Récoltes, segment inconnu' => $base.'/recoltes/'.$week.'/x',
			'Intervention sans tâche' => $base.'/intervention',
			'Intervention, identifiant illisible' => $base.'/intervention/12a',
			'Chemin recopié' => $base.'/semaine/..',
		] as $case => $path) {

			$action = $this->executePage($path, [], 'GET');

			$this->assertTrue($action instanceof \NotExpectedAction, $case.' : le segment refusé ne rend pas NotExpectedAction');

		}

		$action = $this->executePage($base.'/recoltes', ['b' => 'x'], 'GET');

		$this->assertTrue($action instanceof \NotExpectedAction, 'Segment posé par la requête : le segment refusé ne rend pas NotExpectedAction');

	}

}
?>
