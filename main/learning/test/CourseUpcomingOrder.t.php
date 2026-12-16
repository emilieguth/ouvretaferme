<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'ordre des formations d'un réseau qui ont une date à venir (`CourseLib::getUpcomingByCommunity()`),
 * celui de l'encart des formations de l'accueil et du bloc du Bureau : par leur prochaine date, et non
 * par leur création. Le décor crée ses formations dans un ordre qui n'est pas celui de leurs dates. Le
 * réseau G3 du décor peut porter d'autres formations datées : seules celles du test se comparent. L'horloge est figée à midi par `LearningDateFixtureTest::setUp()`.
 *
 * Lancement : dev/test package=learning file=CourseUpcomingOrder
 */
class CourseUpcomingOrderTest extends LearningDateFixtureTest {

	public function testCoursesComeByNextDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFirst] = $this->seedCourse(quiz: FALSE);
		[$eCourseSecond] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseThird] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->createDate($eCourseFirst, 20);
		$this->createDate($eCourseSecond, 10);
		$this->createDate($eCourseSecond, 30);
		$this->createDate($eCourseThird, 15);

		$this->assertEquals(
			[$eCourseSecond['id'], $eCourseThird['id'], $eCourseFirst['id']],
			$this->getOrder([$eCourseFirst, $eCourseSecond, $eCourseThird]),
			'la prochaine date range la formation, sa seconde date n\'y change rien'
		);

	}

	public function testSameDayComesByHourThenId(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFirst] = $this->seedCourse(quiz: FALSE);
		[$eCourseSecond] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseThird] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->createDate($eCourseFirst, 10, '14:00:00');
		$this->createDate($eCourseSecond, 10, '09:00:00');
		$this->createDate($eCourseThird, 10, '09:00:00');

		$this->assertEquals(
			[$eCourseSecond['id'], $eCourseThird['id'], $eCourseFirst['id']],
			$this->getOrder([$eCourseFirst, $eCourseSecond, $eCourseThird]),
			'le même jour, l\'heure range, puis l\'ordre de création'
		);

	}

	/**
	 * La lecture rend les formations par id croissant, et le tri garde l'ordre d'arrivée de deux
	 * formations au même moment : seule une collection reçue dans l'autre ordre éprouve le départage.
	 */
	public function testSameMomentComesById(): void {

		$cCourse = new \Collection([
			new Course(['id' => 30, 'cDate' => new \Collection([new Date(['startAt' => '2026-12-01 09:00:00'])])]),
			new Course(['id' => 20, 'cDate' => new \Collection([new Date(['startAt' => '2026-12-01 09:00:00'])])]),
			new Course(['id' => 10, 'cDate' => new \Collection([new Date(['startAt' => '2026-12-02 09:00:00'])])]),
		]);

		CourseLib::sortByDateNext($cCourse);

		$this->assertEquals([20, 30, 10], array_values($cCourse->getIds()), 'au même moment, l\'id départage');

	}

	/**
	 * Les formations du test dans l'ordre où l'encart les rend.
	 */
	private function getOrder(array $courses): array {

		$ids = array_map(fn(Course $eCourse) => $eCourse['id'], $courses);

		$cCourse = CourseLib::getUpcomingByCommunity($this->eStructureNetwork, '+1 day', 2);

		return array_values(array_intersect($cCourse->getIds(), $ids));

	}

}
?>
