<?php
namespace series;

/**
 * Les lignes de la vue Liste de l'assolement.
 *
 * Signalé sur la ferme démo (séries 3233846 et 3233847, saison 2027) : deux séries de
 * l'automne précédent, semées en s39 et récoltées en s49 sur la même planche, se
 * superposaient sur une seule ligne. getWeeksShown() codait la première semaine affichée
 * en « 0 - semaine » alors que positionPlace() code la saison précédente en
 * « semaine - 100 » : les séries de l'automne précédent étaient jugées hors écran, et
 * getTimelineLines() range toutes les séries hors écran sur la première ligne.
 *
 * Le calendrier de la Liste n'est plus un réglage de la structure (décidé le 2026-12-06) :
 * hors axe continu, il couvre les douze mois de la saison, et seul l'axe continu montre
 * l'année précédente. Les séries de l'automne précédent s'éprouvent donc sur lui. La
 * saison 2027 y commence le 1er janvier 2026, un jeudi, en semaine 1 de 2026, codée -99.
 *
 * Le test est pur : les séries sont construites en mémoire.
 *
 * Lancement : dev/test package=series file=PlaceTimeline
 */
class PlaceTimelineTest extends \Test {

	private const SEASON = 2027;

	private \structure\Structure $eStructure;

	public function setUp(): void {

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		// Les vues de l'assolement vivent dans la base de la structure
		\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);

		PlaceUi::setContinuous(TRUE);

	}

	public function tearDown(): void {

		PlaceUi::setContinuous(FALSE);

	}

	private function place(int $id, int $start, ?int $stop, int $season = self::SEASON): Place {

		return new Place([
			'id' => $id,
			'series' => new Series([
				'id' => $id,
				'season' => $season,
				'cycle' => Series::ANNUAL,
				'perennialSeason' => NULL,
				'perennialLifetime' => NULL,
				'bedStartCalculated' => $start,
				'bedStopCalculated' => $stop,
			]),
			'task' => new Task(),
		]);

	}

	private function lines(Place ...$places): array {
		return $this->linesOf(self::SEASON, ...$places);
	}

	private function linesOf(int $season, Place ...$places): array {

		$cPlace = new \Collection();

		foreach($places as $ePlace) {
			$cPlace[$ePlace['id']] = $ePlace;
		}

		return array_map(
			fn(array $line) => array_map(fn(Place $ePlace) => $ePlace['id'], $line),
			new PlaceUi()->getTimelineLines($this->eStructure, $cPlace, $season)
		);

	}

	public function testFirstWeekShownIsCodedLikeThePreviousSeason(): void {

		[$firstWeekShown] = new PlaceUi()->getWeeksShown($this->eStructure, self::SEASON);

		$week = (int)date('W', strtotime((self::SEASON - 1).'-01-01'));

		$this->assertEquals($week - 100, $firstWeekShown, 'la semaine du 1er janvier de l\'année précédente, codée comme positionPlace() code la saison précédente');

	}

	public function testTwoSeriesOfThePreviousAutumnOnTheSameBedGetTwoLines(): void {

		$lines = $this->lines(
			$this->place(1, -61, -51),
			$this->place(2, -61, -51),
		);

		$this->assertEquals([[1], [2]], $lines, 'deux séries s39 à s49 de l\'année précédente se partagent la planche, chacune sur sa ligne');

	}

	public function testASeriesOfThePreviousSummerStaysOutOfTheLines(): void {

		// s20 à s30 de l'avant-dernière année, avant le 1er janvier de l'année précédente :
		// hors écran, elle ne doit pas pousser une série affichée sur une seconde ligne
		$lines = $this->lines(
			$this->place(1, -180, -170),
			$this->place(2, -61, -51),
		);

		$this->assertEquals([[1, 2]], $lines, 'une série hors écran ne réserve pas de ligne');

	}

	public function testASeriesEndingJustBeforeTheWindowDoesNotPushTheNextOne(): void {

		// Cas d'une structure, planche 53695 : une carotte qui finit la semaine avant
		// l'écran, ici s12 à s52 de l'avant-dernière année, et un chou s45 de cette année-là
		// à s20 de la suivante qui la chevauche. Le chou se comparait à la carotte invisible
		// et partait seul sur une seconde ligne, laissant la première vide.
		$lines = $this->lines(
			$this->place(1, -188, -148),
			$this->place(2, -155, -80),
		);

		$this->assertEquals([[1, 2]], $lines, 'une série hors écran ne décide pas de la ligne de la suivante');

	}

	/**
	 * L'axe continu de la Liste commence le 1er janvier de l'année qui précède la saison. Le 1er janvier 2027 tombe dans
	 * la semaine 53 de 2026 : codée 53 - 100 comme si elle était de 2027, la première semaine affichée sur la saison
	 * 2028 passait après tout le printemps 2027, et ses séries sortaient de l'écran.
	 */
	public function testContinuousAxisStartsInTheLastWeekOfTheYearBefore(): void {

		[$firstWeekShown, $lastWeekShown] = new PlaceUi()->getWeeksShown($this->eStructure, 2028);

		$this->assertEquals(53 - 200, $firstWeekShown, 'le 1er janvier 2027 est dans la semaine 53 de 2026, deux saisons avant 2028');
		$this->assertEquals(100 + (int)date('W', strtotime('2029-12-28')), $lastWeekShown, 'la dernière semaine affichée est celle du 28 décembre 2029');

		$lines = $this->linesOf(2028,
			$this->place(1, 10, 30, 2027),
			$this->place(2, 10, 30, 2027),
		);

		$this->assertEquals([[1], [2]], $lines, 'deux séries du printemps 2027 sur la même planche sont à l\'écran, chacune sur sa ligne');

	}

	public function testOutsideTheContinuousAxisTheTwelveMonthsOfTheSeason(): void {

		PlaceUi::setContinuous(FALSE);

		$eCalendar = PlaceUi::getCalendar($this->eStructure);

		$this->assertEquals([NULL, NULL, 12], [$eCalendar['calendarMonthStart'], $eCalendar['calendarMonthStop'], $eCalendar['calendarMonths']], 'douze mois, pour toute structure');
		$this->assertEquals([strtotime(self::SEASON.'-01-01'), strtotime((self::SEASON + 1).'-01-01')], new PlaceUi()->getBounds($eCalendar, self::SEASON), 'du 1er janvier au 31 décembre de la saison');
		$this->assertEquals([0, 100], new PlaceUi()->getWeeksShown($this->eStructure, self::SEASON), 'les semaines de la saison, ni la précédente ni la suivante');

		$lines = $this->lines(
			$this->place(1, -61, -51),
			$this->place(2, -61, -51),
		);

		$this->assertEquals([[1, 2]], $lines, 'deux séries de l\'automne précédent sont hors écran et ne réservent pas de ligne');

	}

	public function testContinuousAxisOfThirtySixMonths(): void {

		$eCalendar = PlaceUi::getCalendar($this->eStructure);

		$this->assertEquals([1, 12, 36], [$eCalendar['calendarMonthStart'], $eCalendar['calendarMonthStop'], $eCalendar['calendarMonths']], 'trente-six mois de janvier à décembre');

		$this->assertEquals([strtotime((self::SEASON - 1).'-01-01'), strtotime((self::SEASON + 2).'-01-01')], new PlaceUi()->getBounds($eCalendar, self::SEASON), 'les bornes vont du 1er janvier de l\'année précédente au 1er janvier qui suit l\'année suivante');

	}

	/**
	 * Une série sans fin connue s'étire sur huit semaines depuis son début. Vue depuis une autre saison, l'écart entre
	 * les saisons était compté deux fois, et la fin tombait une année avant le début.
	 */
	public function testMissingStopOfASeriesOfThePreviousSeason(): void {

		$ePlace = $this->place(1, 30, NULL, self::SEASON - 1);

		$this->linesOf(self::SEASON, $ePlace);

		$this->assertEquals(30 - 100, $ePlace['positionStart'], 'la semaine 30 de la saison précédente');
		$this->assertEquals(38 - 100, $ePlace['positionStop'], 'huit semaines plus tard, dans la même année');
		$this->assertTrue($ePlace['missing']);

	}

	/**
	 * Huit semaines après la semaine 48 tombent dans l'année suivante : la fin passait de la semaine 4 de cette année à
	 * la position 103, une année plus loin.
	 */
	public function testMissingStopCrossingTheNewYear(): void {

		$ePlace = $this->place(1, 48, NULL, self::SEASON - 1);

		$this->linesOf(self::SEASON, $ePlace);

		$this->assertEquals(48 + 8 - 52, $ePlace['positionStop'], 'la semaine 4 de la saison, l\'année comptée sur 52 semaines comme le reste de positionPlace()');

	}

}
?>
