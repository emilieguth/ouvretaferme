<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les formations à la comptabilité dans Ouvretaferme mises en avant au Bureau (lot L2 des
 * inscriptions) : les formations publiées et datées du réseau des tutoriels qui ont une date à partir
 * du surlendemain, que la personne et l'une de ses structures n'ont pas déjà suivies, et dont la
 * structure remplit les conditions.
 *
 * Le réseau des tutoriels est ici le réseau G3 du décor, posé le temps de chaque méthode : il porte la
 * ferme F3 rattachée et les helpers des dates. F3 n'a pas de comptabilité : les conditions de la
 * comptabilité y manquent toutes, sans que la comptabilité soit lue.
 *
 * Lancement : dev/test package=learning file=CourseHighlight
 */
class CourseHighlightTest extends LearningDateFixtureTest {

	private ?int $structureTutorialInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureTutorialInitial = LearningSetting::$structureTutorial;

		LearningSetting::$structureTutorial = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureTutorial = $this->structureTutorialInitial;

		parent::tearDown();

	}

	/**
	 * La formation du décor et une date à venir, la ferme du décor seule en `$cStructure`.
	 *
	 * @return array{0: Course, 1: \Collection}
	 */
	private function seedHighlighted(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->writeCatalog($eCourse, Course::ACCEPTED);

		return [$this->getCourse($eCourse['id']), new \Collection([$this->eStructureFarm['id'] => $this->eStructureFarm])];

	}

	/**
	 * La place au catalogue posée d'un geste : le produit passe par la demande du réseau, qui exige une
	 * date à venir (`Course::catalog.offer`) que le décor n'a pas encore semée, puis par l'acceptation
	 * de l'équipe. `build()` garde l'étape `draft`, la seule que l'état d'arrivée doive passer.
	 */
	private function writeCatalog(Course $eCourse, string $catalog): void {

		$eCourse = $this->getCourse($eCourse['id']);

		$fw = new \FailWatch();

		$eCourse->build(['catalog'], ['catalog' => $catalog]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

		CourseLib::updateCatalog($eCourse);

	}

	/**
	 * Une ligne au nom de la ferme, comme le panneau du membre la prépare.
	 */
	private function enrollStructure(Date $eDate, \user\User $eUser): DateEnrollment {

		$this->writeBefore($eDate, function() use($eDate, $eUser) {

			$e = DateEnrollmentLib::getCreateElement($eDate, $eUser);
			$e['structure'] = $this->eStructureFarm;
			$e['trainee'] = DateEnrollment::FARMER;
			$e['committedAt'] = \Clock::datetime();

			DateEnrollmentLib::create($e);

		});

		return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

	}

	public function testUpcomingDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $cStructure] = $this->seedHighlighted();
		$eUser = $this->createPerson();

		$this->createDate($eCourse, 1);

		$this->assertEquals([], CourseLib::getForStructures($cStructure, $eUser), 'une date demain ne se propose pas');

		$eDate = $this->createDate($eCourse, 10);
		$this->createDate($eCourse, 11);
		$this->createDate($eCourse, 12);
		$this->createDate($eCourse, 13);

		$courses = CourseLib::getForStructures($cStructure, $eUser);

		$this->assertEquals([$eCourse['id']], array_keys($courses), 'la formation se propose');
		$this->assertEquals(LearningSetting::HIGHLIGHT_DATES, count($courses[$eCourse['id']]['dates']), 'avec ses trois prochaines dates');
		$this->assertEquals($eDate['startAt'], $courses[$eCourse['id']]['dates'][0]['startAt'], 'la plus proche en premier');

		$this->assertEquals([], CourseLib::getForStructures(new \Collection(), $eUser), 'sans structure, rien');

		$this->writeCatalog($eCourse, Course::PRIVATE);

		$this->assertEquals([], CourseLib::getForStructures($cStructure, $eUser), 'hors du catalogue, sa fiche ne s\'ouvre pas : rien');

	}

	/**
	 * Les cartes du Bureau suivent l'ordre de `getUpcomingByCommunity()`, leur
	 * prochaine date d'abord.
	 */
	public function testOrderByNextDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFirst, $cStructure] = $this->seedHighlighted();

		[$eCourseSecond] = $this->seedCourse(quiz: FALSE, first: FALSE);
		$this->writeCatalog($eCourseSecond, Course::ACCEPTED);

		$this->createDate($eCourseFirst, 20);
		$this->createDate($eCourseSecond, 10);

		$eUser = $this->createPerson();

		$this->assertEquals([$eCourseSecond['id'], $eCourseFirst['id']], array_keys(CourseLib::getForStructures($cStructure, $eUser)), 'la plus proche en premier');

	}

	/**
	 * Seule une inscription confirmée à une date passée écarte la formation (décidé le 2026-10-31), et
	 * seulement pour la personne qui l'a suivie : chacun s'inscrit pour lui-même, l'inscription d'un
	 * autre membre de la ferme n'écarte rien (décidé le 2026-11-01).
	 */
	public function testFollowed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $cStructure] = $this->seedHighlighted();

		$eDatePast = $this->createDate($eCourse, -20);
		$eDateUpcoming = $this->createDate($eCourse, 10);

		$eUserRequested = $this->createPerson();
		$this->enrollStructure($eDatePast, $eUserRequested);
		$this->enrollStructure($eDateUpcoming, $this->createPerson());

		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUserRequested)), 'une demande passée et une demande à venir n\'écartent rien');

		$eUserConfirmedUpcoming = $this->createPerson();
		DateEnrollmentLib::confirm($this->enrollStructure($eDateUpcoming, $eUserConfirmedUpcoming));

		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUserConfirmedUpcoming)), 'une confirmation à venir n\'écarte rien');

		$eUserCanceled = $this->createPerson();
		$eDateEnrollmentCanceled = $this->enrollStructure($eDatePast, $eUserCanceled);
		DateEnrollmentLib::confirm($eDateEnrollmentCanceled);
		DateEnrollmentLib::cancel(DateEnrollmentLib::getByDateAndUser($eDatePast, $eUserCanceled), DateEnrollment::USER);

		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUserCanceled)), 'une ligne annulée n\'écarte jamais');

		$eUserPersonal = $this->createPerson();
		$this->enrollConfirmed($eDatePast, $eUserPersonal);

		$this->assertEquals([], CourseLib::getForStructures($cStructure, $eUserPersonal), 'la personne l\'a suivie elle-même');
		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUserRequested)), 'à titre personnel, la ferme n\'est pas écartée');

		$eUserStructure = $this->createPerson();
		DateEnrollmentLib::confirm($this->enrollStructure($eDatePast, $eUserStructure));

		$this->assertEquals([], CourseLib::getForStructures($cStructure, $eUserStructure), 'au nom de la ferme, la personne l\'a suivie');
		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUserRequested)), 'un autre membre de la ferme l\'a suivie, elle reste proposée');

	}

	/**
	 * Une ferme sans comptabilité manque toutes les conditions de la comptabilité, au Bureau comme
	 * dans la lecture de la base commune (`fillChecksMissingCommon()`).
	 */
	public function testChecksCommon(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $cStructure] = $this->seedHighlighted();
		$eUser = $this->createPerson();

		$this->createDate($eCourse, 10);

		$eCourseFresh = $this->getCourse($eCourse['id']);

		// Les conditions s'écrivent sans `build()` ni la route `doUpdateChecks`, que `CourseChecks.t.php`
		// éprouve : le test pose l'état et ne vérifie que sa lecture.
		foreach([Course::HAS_ACCOUNTING, Course::HAS_SALE, Course::HAS_VAT] as $check) {

			$eCourseFresh['checks'] = new \Set($check);
			CourseLib::update($eCourseFresh, ['checks']);

			$this->assertEquals([], CourseLib::getForStructures($cStructure, $eUser), 'la ferme sans comptabilité manque la condition '.$check);

		}

		$eCourseFresh['checks'] = new \Set(0);
		CourseLib::update($eCourseFresh, ['checks']);

		$this->assertEquals([$eCourse['id']], array_keys(CourseLib::getForStructures($cStructure, $eUser)), 'sans condition, elle se propose');

		$cCourse = new \Collection([$eCourse['id'] => $this->getCourse($eCourse['id'])]);
		$cCourse[$eCourse['id']]['checks'] = new \Set(Course::ACCOUNTANT | Course::HAS_SALE | Course::HAS_VAT);

		CourseLib::fillChecksMissingCommon($cCourse, $cStructure);

		$this->assertEquals(Course::HAS_SALE | Course::HAS_VAT, $cCourse[$eCourse['id']]['checksMissingCommon'][$this->eStructureFarm['id']]->get(), 'il manque les ventes et la TVA ; l\'administrateur a le rôle');

	}

	/**
	 * Une ferme qui a une comptabilité est réputée remplir, dans la lecture de la base commune, les
	 * conditions qui se lisent dans sa comptabilité ; celles de la base commune restent jugées.
	 */
	public function testChecksCommonWithAccounting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		if($this->assertTrue(\structure\StructureSetting::hasAccountingApp(), 'la comptabilité est installée sur ce poste') === FALSE) {
			return;
		}

		[$eCourse, $cStructure] = $this->seedHighlighted();

		// Le réglage s'écrit par le Lib, sans ouvrir de base de comptabilité : la lecture de la base
		// commune n'en lit aucune. Le mémo des réglages survit au `rollBack()`, d'où la remise à FALSE en fin de méthode.
		\structure\FeatureLib::updateFeature($this->eStructureFarm, 'hasAccounting', TRUE);

		try {

			$cCourse = new \Collection([$eCourse['id'] => $this->getCourse($eCourse['id'])]);
			$cCourse[$eCourse['id']]['checks'] = new \Set(Course::HAS_ACCOUNTING | Course::HAS_VAT | Course::CLOSING_DUE);

			CourseLib::fillChecksMissingCommon($cCourse, $cStructure);

			$this->assertEquals(0, $cCourse[$eCourse['id']]['checksMissingCommon'][$this->eStructureFarm['id']]->get(), 'la comptabilité remplit la sienne, la TVA et la clôture sont réputées remplies');

			$cCourse = new \Collection([$eCourse['id'] => $this->getCourse($eCourse['id'])]);
			$cCourse[$eCourse['id']]['checks'] = new \Set(Course::HAS_SALE | Course::HAS_VAT);

			CourseLib::fillChecksMissingCommon($cCourse, $cStructure);

			$this->assertEquals(Course::HAS_SALE, $cCourse[$eCourse['id']]['checksMissingCommon'][$this->eStructureFarm['id']]->get(), 'les ventes se lisent dans la base commune et restent jugées');

		} finally {
			\structure\FeatureLib::updateFeature($this->eStructureFarm, 'hasAccounting', FALSE);
		}

	}

	/**
	 * Le bloc du Bureau ne rend rien pour une structure au nom de laquelle la personne ne s'inscrit
	 * pas, et rend les formations sinon.
	 */
	public function testDashboard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedHighlighted();
		$eUser = $this->createPerson();

		$this->createDate($eCourse, 10);

		$this->actAs($eUser);

		$this->assertEquals([$eCourse['id']], array_keys(DashboardLib::load('learning-training', $this->eStructureFarm)), 'la ferme dont la personne est membre');
		$this->assertEquals(NULL, DashboardLib::load('learning-training', $this->eStructureNetwork), 'un réseau n\'inscrit personne');

	}

}
?>
