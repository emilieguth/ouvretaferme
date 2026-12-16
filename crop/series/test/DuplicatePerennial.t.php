<?php
namespace series;

/**
 * Dupliquer une série pérenne.
 *
 * Une pérenne ne se dupliquait pas (`Series::acceptDuplicate()` rendait `isAnnual()`). Elle se duplique
 * désormais comme une annuelle (décidé le 2026-11-24, forme revue à la recette du 2026-11-26) : la copie
 * reprend le contenu de la série dupliquée, dans l'année de la culture choisie par `perennialSeason[<id>]`,
 * celle de la série dupliquée par défaut. La copie commence sa propre culture (`perennialFirst` =
 * elle-même), garde la durée de vie de la série dupliquée, et la culture d'où elle part n'est pas touchée.
 * « Créer un itinéraire technique » reste aux annuelles. Une pérenne ne se duplique que depuis le menu de sa
 * série, jamais par les cases à cocher du plan de culture (décidé le 2026-11-29).
 *
 * Lancement : dev/test package=series file=DuplicatePerennial
 */
class DuplicatePerennialTest extends \planning\HarvestFixtureTest {

	/**
	 * Une culture pérenne de trois ans, la 1re année en saison S avec une plantation en S-W20, continuée
	 * en S+1 et S+2. Rend les trois séries, de la 1re à la 3e année.
	 */
	private function createChain(int $season, bool $withTask = TRUE): array {

		// build() n'a rien à vérifier ici : le décor ne pose que les valeurs du formulaire de création.
		$eSeriesFirst = new Series([
			'structure' => $this->eStructure,
			'sequence' => new \sequence\Sequence(),
			'name' => 'Pérenne du décor',
			'cycle' => Series::PERENNIAL,
			'perennialLifetime' => 5,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $season,
			'plants' => 1,
			'areaTarget' => 100,
			'duplicateOf' => new Series(),
		]);

		SeriesLib::create($eSeriesFirst);

		if($withTask) {
			$eCultivation = $this->createCultivation($eSeriesFirst);
			$this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, $season.'-W20');
		}

		$cSeries = [1 => SeriesLib::getById($eSeriesFirst['id'])];

		for($perennialSeason = 2; $perennialSeason <= 3; $perennialSeason++) {

			SeriesLib::updatePerennialContinued($cSeries[$perennialSeason - 1]);

			$cSeries[$perennialSeason] = Series::model()
				->select(Series::getSelection())
				->wherePerennialFirst($eSeriesFirst)
				->wherePerennialSeason($perennialSeason)
				->get();

		}

		return $cSeries;

	}

	/** La durée de vie de la série seule, sans toucher au reste de la culture : le formulaire la change de même année par année. */
	private function setLifetime(Series $eSeries, ?int $lifetime): Series {

		$eSeries['perennialLifetime'] = $lifetime;
		SeriesLib::update($eSeries, ['perennialLifetime']);

		return SeriesLib::getById($eSeries['id']);

	}

	private function duplicate(Series $eSeries, int $season, mixed $perennialSeason = NULL): Series {

		$input = [
			'name' => [$eSeries['id'] => ['Copie']],
			'taskInterval' => [$eSeries['id'] => [0]],
		];

		if($perennialSeason !== NULL) {
			$input['perennialSeason'] = [$eSeries['id'] => $perennialSeason];
		}

		$cAction = \work\ActionLib::getByStructure($this->eStructure, fqn: ACTION_PLANTATION);

		$cSeriesNew = SeriesLib::duplicateCollection(
			Series::model()->select(Series::getSelection())->whereId($eSeries)->getCollection(),
			$season,
			$cAction->empty() ? new \Collection() : new \Collection([$cAction]),
			1,
			$input,
			FALSE
		);

		return $cSeriesNew->empty() ? new Series() : SeriesLib::getById($cSeriesNew->first()['id']);

	}

	private function getPlannedWeeks(Series $eSeries): array {

		return Task::model()
			->whereSeries($eSeries)
			->getColumn('plannedWeek');

	}

	/** La semaine d'une intervention copiée sur une autre saison, décalée d'autant d'années comme pour une annuelle (SeriesLib::duplicateTasks()). */
	private function shiftWeek(string $week, int $years): string {

		return toWeek(strtotime($week.' +'.$years.' YEAR'));

	}

	public function testFirstYearCopiesAsAFirstYear(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION), 'une action de plantation pour la culture du décor') === FALSE) {
			return;
		}

		$season = $this->getSeason();
		[1 => $eSeriesFirst] = $this->createChain($season);

		$eSeriesNew = $this->duplicate($eSeriesFirst, $season + 1);

		$this->assertTrue($eSeriesNew->notEmpty(), 'la 1re année se duplique');
		$this->assertEquals(Series::PERENNIAL, $eSeriesNew['cycle']);
		$this->assertEquals(1, $eSeriesNew['perennialSeason']);
		$this->assertEquals($eSeriesNew['id'], $eSeriesNew['perennialFirst']['id'], 'la copie commence sa propre culture');
		$this->assertEquals(Series::GROWING, $eSeriesNew['perennialStatus']);
		$this->assertEquals(5, $eSeriesNew['perennialLifetime']);
		$this->assertEquals([$this->shiftWeek($season.'-W20', 1)], $this->getPlannedWeeks($eSeriesNew), 'la plantation est décalée d\'un an et repassée à faire');

	}

	public function testLaterYearKeepsItsYearByDefault(): void {

		$season = $this->getSeason();
		[1 => $eSeriesFirst, 3 => $eSeriesThird] = $this->createChain($season, withTask: FALSE);

		$eSeriesThird = $this->setLifetime($eSeriesThird, 4);

		$eSeriesNew = $this->duplicate($eSeriesThird, $season + 2);

		$this->assertTrue($eSeriesNew->notEmpty(), 'la 3e année se duplique');
		$this->assertEquals(3, $eSeriesNew['perennialSeason'], 'sans choix, la copie garde l\'année de la série dupliquée');
		$this->assertEquals($eSeriesNew['id'], $eSeriesNew['perennialFirst']['id'], 'la copie commence sa propre culture, sans années 1 et 2');
		$this->assertEquals($eSeriesThird['id'], $eSeriesNew['duplicateOf']['id']);
		$this->assertEquals(4, $eSeriesNew['perennialLifetime'], 'la durée de vie vient de la série dupliquée, pas de sa 1re année');
		$this->assertEquals(Series::GROWING, $eSeriesNew['perennialStatus']);

		// La culture d'où part la copie n'est pas touchée
		$cSeriesChain = Series::model()
			->select('perennialSeason', 'perennialStatus')
			->wherePerennialFirst($eSeriesFirst)
			->getCollection(NULL, NULL, 'perennialSeason');

		$this->assertEquals([1, 2, 3], $cSeriesChain->getKeys());
		$this->assertEquals([Series::CONTINUED, Series::CONTINUED, Series::GROWING], array_values($cSeriesChain->getColumn('perennialStatus')));

	}

	public function testLaterYearCopiesItsContentIntoTheChosenYear(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION), 'une action de plantation pour la culture du décor') === FALSE) {
			return;
		}

		$season = $this->getSeason();
		[3 => $eSeriesThird] = $this->createChain($season, withTask: FALSE);

		$eCultivation = $this->createCultivation($eSeriesThird);
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, ($season + 2).'-W30');

		// Le formulaire poste la valeur telle que l'utilisateur l'a tapée
		$eSeriesNew = $this->duplicate($eSeriesThird, $season + 3, '1');

		$this->assertTrue($eSeriesNew->notEmpty(), 'la 3e année se duplique en 1re année');
		$this->assertEquals(1, $eSeriesNew['perennialSeason']);
		$this->assertEquals($eSeriesThird['id'], $eSeriesNew['duplicateOf']['id'], 'le contenu vient de la série dupliquée');
		$this->assertEquals([$this->shiftWeek(($season + 2).'-W30', 1)], $this->getPlannedWeeks($eSeriesNew), 'la plantation de la 3e année est décalée d\'un an');
		$this->assertEquals(1, Cultivation::model()->whereSeries($eSeriesNew)->count());

	}

	public function testChosenYearWithinLifetime(): void {

		$season = $this->getSeason();
		[3 => $eSeriesThird] = $this->createChain($season, withTask: FALSE);

		foreach(['6' => 'lifetime', '0' => 'check', '' => 'lifetime'] as $perennialSeason => $fail) {

			$fw = new \FailWatch();

			$this->assertTrue($this->duplicate($eSeriesThird, $season + 2, (string)$perennialSeason)->empty(), 'l\'année '.var_export((string)$perennialSeason, TRUE).' est refusée');
			$this->assertTrue($fw->has('Series::perennialSeason.'.$fail), 'refus sous Series::perennialSeason.'.$fail);

			unset($fw);

		}

		$this->assertEquals(5, $this->duplicate($eSeriesThird, $season + 2, '5')['perennialSeason'], 'la dernière année de la durée de vie est acceptée');

		$eSeriesThird = $this->setLifetime($eSeriesThird, NULL);

		$this->assertEquals(12, $this->duplicate($eSeriesThird, $season + 2, '12')['perennialSeason'], 'sans durée de vie, aucune borne haute');

	}

	public function testChosenYearAtItsLifetimeIsFinished(): void {

		$season = $this->getSeason();
		[3 => $eSeriesThird] = $this->createChain($season, withTask: FALSE);

		$this->assertEquals(Series::FINISHED, $this->duplicate($eSeriesThird, $season + 2, '5')['perennialStatus'], 'une copie dans la dernière année de sa durée de vie est arrivée à son terme');
		$this->assertEquals(Series::GROWING, $this->duplicate($eSeriesThird, $season + 2, '1')['perennialStatus'], 'une copie en 1re année a sa vie devant elle');

	}

	public function testDeletedFirstYearStillCopies(): void {

		$season = $this->getSeason();
		[1 => $eSeriesFirst, 3 => $eSeriesThird] = $this->createChain($season, withTask: FALSE);

		SeriesLib::delete($eSeriesFirst);

		$eSeriesNew = $this->duplicate(SeriesLib::getById($eSeriesThird['id']), $season + 2, '1');

		$this->assertEquals(1, $eSeriesNew['perennialSeason'], 'la copie ne lit pas la 1re année de la culture dupliquée');

	}

	public function testCreateSequenceStaysAnnual(): void {

		$this->assertTrue($this->createSeries()->acceptCreateSequence(), 'une annuelle crée un itinéraire technique');
		$this->assertFalse($this->createSeriesPerennial()->acceptCreateSequence(), 'une pérenne ne crée pas d\'itinéraire technique');
		$this->assertTrue($this->createSeriesPerennial()->acceptDuplicate(), 'une pérenne se duplique');

	}

	/** Les champs que le formulaire de duplication poste pour une copie de chaque série. */
	private function getDuplicateInput(array $cSeries, int $season, ?string $origin): array {

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => array_map(fn(Series $eSeries) => $eSeries['id'], $cSeries),
			'season' => $season,
			'name' => [],
			'taskInterval' => [],
			'copyPlaces' => 0,
		];

		foreach($cSeries as $name => $eSeries) {
			$input['name'][$eSeries['id']] = [$name];
			$input['taskInterval'][$eSeries['id']] = [0];
		}

		if($origin !== NULL) {
			$input['origin'] = $origin;
		}

		return $input;

	}

	private function getCopies(array $cSeries): \Collection {

		return Series::model()
			->select('name', 'cycle', 'perennialSeason')
			->whereDuplicateOf('IN', array_values($cSeries))
			->getCollection(NULL, NULL, 'name');

	}

	/** Le refus attendu sur le formulaire (GET) comme sur son envoi (POST), sans aucune copie. */
	private function assertCollectionRefused(array $cSeries, int $season, ?string $origin, string $case): void {

		foreach(['series/series:duplicate' => 'GET', 'series/series:doDuplicate' => 'POST'] as $path => $method) {

			$action = $this->executePage($path, $this->getDuplicateInput($cSeries, $season, $origin), $method);

			$this->assertTrue(
				$action instanceof \FailAction and $action->getFailWatch()->has('Series::duplicatePerennial'),
				$case.' : '.$path.' refuse la pérenne'
			);

		}

		$this->assertEquals(0, $this->getCopies($cSeries)->count(), $case.' : aucune copie');

	}

	/**
	 * Par les cases à cocher du plan de culture, une pérenne serait copiée d'une saison sur l'autre au lieu
	 * d'être continuée : la sélection la refuse, seule ou avec une annuelle (décidé le 2026-11-29).
	 */
	public function testBatchRefusesPerennial(): void {

		$season = $this->getSeason();

		$eSeriesAnnual = $this->createSeries('Annuelle du décor');
		[2 => $eSeriesSecond] = $this->createChain($season - 1, withTask: FALSE);

		$this->assertTrue($eSeriesAnnual->acceptDuplicateCollection(), 'une annuelle se coche pour être dupliquée');
		$this->assertFalse($eSeriesSecond->acceptDuplicateCollection(), 'une pérenne ne se coche pas pour être dupliquée');

		$this->assertCollectionRefused(['Copie pérenne' => $eSeriesSecond], $season, 'plan', 'une pérenne seule cochée');
		$this->assertCollectionRefused(['Copie annuelle' => $eSeriesAnnual, 'Copie pérenne' => $eSeriesSecond], $season, 'plan', 'une pérenne cochée avec une annuelle');
		$this->assertCollectionRefused(['Copie annuelle' => $eSeriesAnnual, 'Copie pérenne' => $eSeriesSecond], $season, NULL, 'deux séries dont une pérenne, sans origine');

		// Les annuelles cochées ne changent pas
		$action = $this->executePage('series/series:doDuplicate', $this->getDuplicateInput(['Copie annuelle' => $eSeriesAnnual], $season, 'plan'), 'POST');

		$this->assertFalse($action instanceof \FailAction, 'une annuelle cochée se duplique');
		$this->assertEquals(['Copie annuelle'], $this->getCopies(['Copie annuelle' => $eSeriesAnnual])->getKeys());

	}

	public function testPageDuplicatesPerennialAlone(): void {

		$season = $this->getSeason();

		[2 => $eSeriesSecond] = $this->createChain($season - 1, withTask: FALSE);

		// Le lien du menu de la série : une seule série, sans origine
		$this->assertTrue($this->executePage('series/series:duplicate', $this->getDuplicateInput(['Copie pérenne' => $eSeriesSecond], $season, NULL), 'GET') instanceof \ViewAction, 'le formulaire s\'ouvre depuis la page de la série');

		$input = $this->getDuplicateInput(['Copie pérenne' => $eSeriesSecond], $season, NULL);
		$input['perennialSeason'] = [$eSeriesSecond['id'] => '4'];

		$action = $this->executePage('series/series:doDuplicate', $input, 'POST');

		$this->assertTrue($action instanceof \RedirectAction, 'la page rend la main vers la copie');

		$cSeriesNew = $this->getCopies(['Copie pérenne' => $eSeriesSecond]);

		// Sans la copie, la suite lirait une clé absente : le cas s'arrête sur l'échec nommé
		if($this->assertEquals(['Copie pérenne'], $cSeriesNew->getKeys()) === FALSE) {
			return;
		}

		$this->assertEquals(Series::PERENNIAL, $cSeriesNew['Copie pérenne']['cycle']);
		$this->assertEquals(4, $cSeriesNew['Copie pérenne']['perennialSeason']);

	}

}
?>
