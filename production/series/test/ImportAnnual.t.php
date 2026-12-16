<?php
namespace series;

/**
 * La reprise des séries annuelles de la saison précédente, en tête du plan de culture (lot L97, 2026-12-11, règle
 * reprise le 2026-12-12).
 *
 * Toutes les séries annuelles de n-1 se proposent à la saison n, sauf celles qu'une série de n cite en `duplicateOf`. La
 * carte se montre du 1er octobre de n-1 au 31 mars de n, et le bouton Ignorer l'écarte pour une saison.
 *
 * Lancement : dev/test package=series file=ImportAnnual
 */
class ImportAnnualTest extends \planning\HarvestFixtureTest {

	public function testCriterion(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION), 'l\'action plantation de la structure du décor') === FALSE) {
			return;
		}

		$previous = $this->getSeason();
		$season = $previous + 1;

		$eSeriesWinter = $this->createSeries('Mâche d\'hiver', $previous);
		$this->createTask($this->createCultivation($eSeriesWinter), ACTION_PLANTATION, Task::TODO, $previous.'-W45');

		$eSeriesSummer = $this->createSeries('Tomate d\'été', $previous);
		$this->createTask($this->createCultivation($eSeriesSummer), ACTION_PLANTATION, Task::TODO, $previous.'-W20');

		$eSeriesEmpty = $this->createSeries('Radis sans intervention', $previous);
		$this->createCultivation($eSeriesEmpty);

		$eSeriesDuplicated = $this->createSeries('Épinard déjà repris', $previous);
		$this->createTask($this->createCultivation($eSeriesDuplicated), ACTION_PLANTATION, Task::TODO, $previous.'-W45');

		$eSeriesCopy = $this->createSeries('Épinard déjà repris', $season);
		// Sans build() : la copie n'a besoin que du lien que SeriesLib::duplicateCollection() poserait
		Series::model()->update($eSeriesCopy, ['duplicateOf' => $eSeriesDuplicated]);

		$series = SeriesLib::getImportAnnualIds($this->eStructure, $season);

		$this->assertTrue(in_array($eSeriesWinter['id'], $series, TRUE), 'une plantation de novembre entre');
		$this->assertTrue(in_array($eSeriesSummer['id'], $series, TRUE), 'une série sans intervention d\'octobre à mars entre');
		$this->assertTrue(in_array($eSeriesEmpty['id'], $series, TRUE), 'une série sans aucune intervention entre');
		$this->assertFalse(in_array($eSeriesDuplicated['id'], $series, TRUE), 'une série déjà dupliquée dans la saison n\'entre plus');
		$this->assertFalse(in_array($eSeriesCopy['id'], $series, TRUE), 'une série de la saison n\'entre pas');

		// La fenêtre relit ses séries sur leurs lignes du plan de culture, et rien d'autre de la saison
		$ccCultivation = CultivationLib::getForArea($this->eStructure, $previous, \structure\Member::PLANT, $series);
		$seriesRead = array_unique(array_map(fn($eCultivation) => $eCultivation['series']['id'], $ccCultivation->linearize()->getArrayCopy()));
		sort($seriesRead);
		$seriesExpected = $series;
		sort($seriesExpected);
		$this->assertEquals($seriesExpected, array_values($seriesRead), 'la fenêtre relit les séries à reprendre, sur leurs lignes du plan');

	}

	/**
	 * La fenêtre de reprise, sur deux saisons et sous un lecteur qui a tout allumé (L97c, 2026-12-12) : la frise va
	 * d'octobre de la saison d'origine à juin de la saison qui suit la destination, et montre la copie que Dupliquer
	 * écrirait, sa plantation un an plus tard et à faire, sa récolte attendue avancée d'autant ; la ligne ne porte que la
	 * série, ni chiffres, ni variétés, ni assolement, et l'en-tête n'a que le libellé « Série ».
	 */
	public function testWindowDestination(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION), 'l\'action plantation de la structure du décor') === FALSE) {
			return;
		}

		$eMember = \structure\MemberLib::getOnline()[$this->eStructure['id']] ?? new \structure\Member();

		if($this->assertDecorPresent($eMember->notEmpty(), 'le compte du décor est membre de la structure du décor') === FALSE) {
			return;
		}

		$columns = $eMember['viewSeriesColumns'];
		$eMember['viewSeriesColumns'] = \structure\Member::SERIES_COLUMNS;

		// Les deux reprises, de la saison en cours vers la suivante et de la suivante vers celle d'après, sur des saisons
		// que la structure ouvre le temps de la transaction
		$origins = [$this->getSeason(), $this->getSeason() + 1];

		\map\Configuration::model()->update($this->eStructure->conf(\map\Configuration::class), [
			'seasonFirst' => min($origins),
			'seasonLast' => max($origins) + 1,
		]);

		\map\ConfigurationLib::forget($this->eStructure);

		try {

			foreach($origins as $origin) {
				$this->checkWindowDestination($origin, $origin + 1);
			}

		} finally {
			$eMember['viewSeriesColumns'] = $columns;
			// La transaction du test s'annule en tearDown(), le réglage gardé en mémoire avec elle
			\map\ConfigurationLib::forget($this->eStructure);
		}

	}

	private function checkWindowDestination(int $origin, int $season): void {

		$eSeries = $this->createSeries('Mâche reprise en '.$season, $origin);
		$eCultivation = $this->createCultivation($eSeries);

		// Le décor pose la culture sur la saison en cours : elle suit sa série, comme le produit l'écrit
		Cultivation::model()->update($eCultivation, [
			'season' => $origin,
			'harvestPeriodExpected' => Cultivation::WEEK,
			'harvestWeeksExpected' => [$season.'-W05', $season.'-W06'],
		]);

		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, $origin.'-W45');
		Task::model()->update($eTask, ['plannedWeek' => $origin.'-W44']);

		$action = $this->executePage('series/series:importAnnual', ['structure' => $this->eStructure['id'], 'season' => $season], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la fenêtre s\'ouvre sur la saison '.$season.', '.get_class($action).' sur la structure '.$this->eStructure['id']) === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(\structure\Member::SERIES_COLUMNS, $data->eStructure->getSeriesColumns(), 'le lecteur a tout allumé, saison '.$season);

		$eCultivationCopy = array_find($data->ccCultivation->linearize()->getArrayCopy(), fn($e) => $e['series']->is($eSeries));

		if($this->assertTrue($eCultivationCopy !== NULL, 'la série de '.$origin.' est à reprendre en '.$season) === FALSE) {
			return;
		}

		// La copie de Dupliquer : la semaine prévue avance d'un an à la date, à faire (SeriesLib::duplicateTasks()), ce qui
		// peut la faire reculer d'une semaine dans la numérotation
		$shift = fn(string $week) => toWeek(strtotime($week.' +1 YEAR'));

		$eTaskCopy = $eCultivationCopy['cTask']->first();
		$this->assertEquals([$shift($origin.'-W44'), NULL, Task::TODO], [$eTaskCopy['plannedWeek'], $eTaskCopy['doneWeek'], $eTaskCopy['status']], 'la plantation de la copie, saison '.$season);
		$this->assertEquals([$shift($season.'-W05'), $shift($season.'-W06')], $eCultivationCopy['harvestWeeksExpected'], 'la récolte attendue de la copie, saison '.$season);
		$this->assertEquals($season, $eCultivationCopy['season'], 'la culture de la copie est sur la saison de destination');

		$eTaskRead = Task::model()->select('plannedWeek', 'doneWeek', 'status')->whereId($eTask['id'])->get();
		$this->assertEquals([$origin.'-W44', $origin.'-W45', Task::DONE], [$eTaskRead['plannedWeek'], $eTaskRead['doneWeek'], $eTaskRead['status']], 'l\'originale ne change pas en base, saison '.$season);

		// La fenêtre s'ouvre aussi sur une saison sans série, dont le plan n'a chargé ni la feuille ni le script de la frise :
		// elle les demande elle-même, ce que la réponse ajax emporte (Asset::importJson())
		\Asset::importJson();

		$body = new SeriesUi()->importAnnual($data->eStructure, $data->season, $data->ccCultivation, $data->eActionHarvest)->body;

		$assets = \Asset::importJson();
		$files = array_map(fn(string $path) => basename(strtok($path, '?')), array_merge($assets['css'], $assets['js']));

		foreach(['seriesPlan.css', 'seriesWrite.css', 'seriesPlan.js', 'brush.js'] as $file) {
			$this->assertTrue(in_array($file, $files, TRUE), 'la réponse emporte '.$file.', saison '.$season);
		}

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$body.'</body>', LIBXML_NOERROR);

		$wrapper = $document->querySelector('#series-wrapper');

		if($this->assertTrue($wrapper !== NULL, 'la fenêtre porte le plan, saison '.$season) === FALSE) {
			return;
		}

		$months = json_decode($wrapper->getAttribute('data-series-plan-months'), TRUE);
		$from = (int)$wrapper->getAttribute('data-series-plan-from');
		$shown = (int)$wrapper->getAttribute('data-series-plan-shown');

		$this->assertEquals([$origin.'-10', ($season + 1).'-07'], [date('Y-m', $months[$from]), date('Y-m', $months[$from + $shown])], 'la frise va d\'octobre '.$origin.' à juin '.($season + 1).' inclus');

		$this->assertEquals('', $wrapper->getAttribute('data-series-plan-settings'), 'aucun réglage du lecteur n\'allume de colonne, saison '.$season);
		$this->assertEquals(0, $document->querySelectorAll('[data-series-plan-setting]')->length, 'ni chiffres, ni variétés, ni assolement, saison '.$season);
		$this->assertEquals(0, $document->querySelectorAll('[data-series-plan-name]')->length, 'rien ne remplace le nom de la série, saison '.$season);
		$this->assertEquals(0, $document->querySelectorAll('.series-plan-dots')->length, 'pas d\'autres interventions, saison '.$season);

		$titles = array_map(fn($node) => trim($node->textContent), iterator_to_array($document->querySelectorAll('[data-series-plan-title]')));
		$this->assertEquals(['Série'], $titles, 'l\'en-tête n\'a qu\'un libellé de série, saison '.$season);

		$row = $document->querySelector('#series-item-'.$eCultivation['id']);

		if($this->assertTrue($row !== NULL, 'la ligne de la série, saison '.$season) === FALSE) {
			return;
		}

		// Le nom ouvre la fiche dans un nouvel onglet : la fenêtre et ses cases cochées restent (décidé le 2026-12-12)
		$this->assertEquals('_blank', $row->querySelector('a.series-item-planning-details-link')?->getAttribute('target'), 'le nom de la série s\'ouvre dans un nouvel onglet, saison '.$season);

		$this->assertEquals(1, $row->querySelectorAll('.series-plan-step.series-plan-todo')->length, 'la frise montre la plantation de la copie, à faire, saison '.$season);
		$this->assertEquals(0, $row->querySelectorAll('.series-item-timeline-event-done')->length, 'rien de fait sur la copie, saison '.$season);
		$this->assertEquals(1, $row->querySelectorAll('.series-plan-bar.series-plan-todo')->length, 'la frise montre la récolte attendue de la copie, saison '.$season);

	}

	public function testAcceptSeason(): void {

		$eConfiguration = new \map\Configuration(['seriesImportIgnored' => []]);

		$this->setClock('2026-09-30 23:59:59');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2027), 'pas la saison suivante le 30 septembre');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2026), 'plus la saison en cours le 30 septembre');

		$this->setClock('2026-10-01 00:00:00');
		$this->assertTrue($eConfiguration->acceptImportAnnual(2027), 'la saison suivante dès le 1er octobre');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2028), 'jamais deux saisons plus loin');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2026), 'jamais la saison en cours en octobre');

		$this->setClock('2028-02-29 12:00:00');
		$this->assertTrue($eConfiguration->acceptImportAnnual(2028), 'la saison en cours, le 29 février d\'une année bissextile');

		$this->setClock('2027-03-31 23:59:59');
		$this->assertTrue($eConfiguration->acceptImportAnnual(2027), 'la saison en cours le 31 mars');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2028), 'pas la saison suivante le 31 mars');

		$this->setClock('2027-04-01 00:00:00');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2027), 'plus la saison en cours le 1er avril');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2028), 'pas encore la saison suivante le 1er avril');
		$this->assertFalse($eConfiguration->acceptImportAnnual(2026), 'jamais une saison passée');

		$this->setClock('2027-01-10 00:00:00');
		$eConfigurationIgnored = new \map\Configuration(['seriesImportIgnored' => [2027]]);
		$this->assertFalse($eConfigurationIgnored->acceptImportAnnual(2027), 'une saison ignorée');
		$this->assertTrue($eConfiguration->acceptImportAnnual(2027), 'la même saison, non ignorée, proposée le même jour');

	}

	public function testIgnore(): void {

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$season = $eConfiguration['seasonLast'];

		if($this->assertDecorPresent(in_array($season, $eConfiguration['seriesImportIgnored'], TRUE) === FALSE, 'une dernière saison que la structure du décor n\'a pas ignorée') === FALSE) {
			return;
		}

		$ignored = $eConfiguration['seriesImportIgnored'];

		foreach([1, 2] as $time) {

			$action = $this->executePage('series/series:doIgnoreImportAnnual', ['structure' => $this->eStructure['id'], 'season' => $season], 'POST');
			$this->assertEquals(\ReloadAction::class, get_class($action), 'Ignorer recharge le plan, appel '.$time);

		}

		\map\ConfigurationLib::forget($this->eStructure);

		$expected = array_merge($ignored, [$season]);
		sort($expected);

		$this->assertEquals($expected, $this->eStructure->conf(\map\Configuration::class)['seriesImportIgnored'], 'la saison s\'ajoute une fois, même ignorée deux fois');
		$this->assertFalse($this->eStructure->conf(\map\Configuration::class)->acceptImportAnnual($season), 'le bloc ne revient plus sur cette saison');

		// La transaction du test s'annule en tearDown(), le réglage gardé en mémoire avec elle.
		\map\ConfigurationLib::forget($this->eStructure);

	}

	/**
	 * Ignorer est réservé à qui gère la structure : l'administrateur d'une autre structure du décor, F2, poste la saison
	 * de F1 sans rien y écrire.
	 */
	public function testIgnoreRefused(): void {

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$season = $eConfiguration['seasonLast'];
		$ignored = $eConfiguration['seriesImportIgnored'];

		$eUserOnline = \user\ConnectionLib::getOnline();

		$eUserStranger = \user\User::model()
			->select('id')
			->whereEmail('decor.f2.admin@example.org')
			->get();

		if($this->assertDecorPresent($eUserStranger->notEmpty(), 'le décor porte le compte decor.f2.admin@example.org') === FALSE) {
			return;
		}

		$this->reconnect($eUserStranger);

		try {
			$action = $this->executePage('series/series:doIgnoreImportAnnual', ['structure' => $this->eStructure['id'], 'season' => $season], 'POST');
			$refused = (($action instanceof \ReloadAction) === FALSE);
		} catch(\Throwable) {
			$refused = TRUE;
		} finally {
			$this->reconnect($eUserOnline);
		}

		$this->assertTrue($refused, 'l\'administrateur d\'une autre structure ignore la saison de F1');

		\map\ConfigurationLib::forget($this->eStructure);
		$this->assertEquals($ignored, $this->eStructure->conf(\map\Configuration::class)['seriesImportIgnored'], 'le refus a écrit dans les saisons ignorées de F1');

	}

	private function reconnect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

	}

	private function getCultivationOf(Series $eSeries): Cultivation {

		return Cultivation::model()
			->select(Cultivation::getSelection())
			->whereSeries($eSeries)
			->get();

	}

}
