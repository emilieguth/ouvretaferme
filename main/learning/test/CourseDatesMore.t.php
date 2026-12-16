<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le compte des dates qu'une carte de formation annonce sans les montrer (`datesMore`, posé par
 * `CourseLib::getUpcomingByCommunity()`), lu sur l'accueil (`\main\TrainingLib::HOME_DATES` dates par
 * carte). Il ne compte que les dates qui mènent à une inscription, comme celles que la carte montre :
 * ni celle du jour que l'accueil ne propose plus, ni une date en pause, ni une date complète. Une
 * formation externe n'en annonce aucune : la page publique d'une date renvoie chez l'organisme.
 * Le réseau G3 du décor peut porter d'autres formations datées : seule celle du test se lit. L'horloge
 * est figée à midi par `LearningDateFixtureTest::setUp()`.
 *
 * Lancement : dev/test package=learning file=CourseDatesMore
 */
class CourseDatesMoreTest extends LearningDateFixtureTest {

	public function testCountsDatesBeyondTheCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseNone] = $this->seedCourse(quiz: FALSE);
		[$eCourseOne] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseSeveral] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->createDates($eCourseNone, [10, 20]);
		$this->createDates($eCourseOne, [10, 20, 30]);
		$dates = $this->createDates($eCourseSeveral, [50, 10, 40, 20, 30]);

		$this->assertEquals([0, 1, 3], [
			$this->getUpcoming($eCourseNone)['datesMore'],
			$this->getUpcoming($eCourseOne)['datesMore'],
			$this->getUpcoming($eCourseSeveral)['datesMore'],
		], 'deux dates se montrent toutes, la troisième s\'annonce, trois de plus s\'annoncent');

		$this->assertEquals(
			[$dates[1]['id'], $dates[3]['id']],
			array_values($this->getUpcoming($eCourseSeveral)['cDate']->getIds()),
			'la carte montre les deux plus proches, les trois suivantes sont celles qu\'elle annonce'
		);

	}

	public function testSkipsDatesWithoutEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		[, , $eDatePaused, $eDateComplete] = $this->createDates($eCourse, [10, 20, 30, 40, 50]);
		$this->createDate($eCourse, 0);

		$eDatePaused = DateLib::getById($eDatePaused['id']);

		$fw = new \FailWatch();

		$eDatePaused->build(['enrollmentPaused'], ['enrollmentPaused' => '1']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('pause refusée : '.json_encode($fw->get())));

		DateLib::update($eDatePaused, ['enrollmentPaused']);

		$this->complete($eDateComplete);

		$this->assertEquals(1, $this->getUpcoming($eCourse)['datesMore'], 'sur six dates, celle du jour, la date en pause et la date complète ne s\'annoncent pas, deux se montrent');

	}

	public function testExternalCourseAnnouncesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->createDates($eCourse, [10, 20, 30, 40, 50]);

		$this->assertEquals(3, $this->getUpcoming($eCourse)['datesMore'], 'ouverte, la formation annonce ses trois dates de plus');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateExternal', [
			'id' => (string)$eCourse['id'],
			'externalOnly' => '1',
			'externalUrl' => 'https://formations.example.org/zztest-formation',
		]), 'la formation se ferme à l\'inscription, chez l\'organisme');

		$eCourseUpcoming = $this->getUpcoming($eCourse);

		$this->assertEquals([2, 0], [$eCourseUpcoming['cDate']->count(), $eCourseUpcoming['datesMore']], 'externe, la carte montre toujours deux dates et n\'en annonce aucune autre');

	}

	/**
	 * Sans `$preferViveaFundable`, une date que VIVEA ne finance pas reste à côté d'une qui a une place
	 * finançable : les formations mises en avant au Bureau (`CourseLib::getForStructures()`) ne
	 * changent pas. Avec, elle sort, et `datesMore` ne compte que les dates finançables.
	 */
	public function testViveaFundableIsAnOption(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCoursePublic] = $this->seedCourse(quiz: FALSE);
		[$eCourseFunded] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->fundByVivea($eCourseFunded);

		$this->createDate($eCoursePublic, 10);
		$this->createDates($eCourseFunded, [20, 30, 40]);

		$this->assertTrue($this->getUpcoming($eCoursePublic)->notEmpty(), 'sans l\'option, la formation que VIVEA ne finance pas reste');

		$cCourse = CourseLib::getUpcomingByCommunity($this->eStructureNetwork, \main\TrainingLib::HOME_FROM, \main\TrainingLib::HOME_DATES, preferViveaFundable: TRUE);

		$this->assertFalse(in_array($eCoursePublic['id'], $cCourse->getIds()), 'avec l\'option, elle sort');
		$this->assertEquals([1], array_values($cCourse->find(fn(Course $e) => $e->is($eCourseFunded))->getColumn('datesMore')), 'la formation financée reste et annonce sa troisième date');

	}

	/**
	 * Les dates de la formation aux jours `$offsets`, dans l'ordre donné.
	 *
	 * @return Date[]
	 */
	private function createDates(Course $eCourse, array $offsets): array {
		return array_map(fn(int $offset) => $this->createDate($eCourse, $offset), $offsets);
	}

	/**
	 * La formation telle que l'accueil la prépare, que le cas exige proposée.
	 */
	private function getUpcoming(Course $eCourse): Course {

		$cCourse = CourseLib::getUpcomingByCommunity($this->eStructureNetwork, \main\TrainingLib::HOME_FROM, \main\TrainingLib::HOME_DATES);

		$eCourseUpcoming = $cCourse->find(fn(Course $eCourseFound) => $eCourseFound->is($eCourse))->first();

		if($eCourseUpcoming === NULL) {
			throw new \Exception('la formation '.$eCourse['id'].' n\'est pas proposée');
		}

		return $eCourseUpcoming;

	}

}
?>
