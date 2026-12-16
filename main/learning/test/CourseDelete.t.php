<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Une place confirmée sur une date retient la formation de la suppression (`Course::acceptDelete()`),
 * pointée ou non ; une demande, une attente ou une annulation ne la retient pas. Le compte se pose
 * comme la page le pose (`DateEnrollmentLib::fillCountByCourse()`).
 *
 * Lancement : dev/test package=learning file=CourseDelete
 */
class CourseDeleteTest extends LearningDateFixtureTest {

	public function testWithoutEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->createDate($eCourse, 10);

		$eCourse = $this->getCounted($eCourse);

		$this->assertEquals([0, 0, 0], [$eCourse['enrollmentsConfirmed'], $eCourse['enrollmentsRequested'], $eCourse['enrollmentsWaiting']], 'aucune ligne');
		$this->assertTrue($eCourse->acceptDelete(), 'une formation sans inscrit se supprime');
		$this->assertTrue($eCourse->assertDelete(), 'et l\'écran propose la suppression');

	}

	public function testOpenLinesDoNotHold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->enrollRequested($eDate, $this->createPerson());
		$this->setStatus($this->enrollRequested($eDate, $this->createPerson()), DateEnrollment::WAITING);
		$this->setStatus($this->enrollRequested($eDate, $this->createPerson()), DateEnrollment::WAITING);
		$this->setStatus($this->enrollConfirmed($eDate, $this->createPerson()), DateEnrollment::CANCELED);

		$eCourse = $this->getCounted($eCourse);

		$this->assertEquals([0, 1, 2], [$eCourse['enrollmentsConfirmed'], $eCourse['enrollmentsRequested'], $eCourse['enrollmentsWaiting']], 'une demande, deux attentes, l\'annulée ne compte pas');
		$this->assertTrue($eCourse->acceptDelete(), 'demandes, attentes et annulations partent avec la formation');

	}

	public function testConfirmedHolds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->enrollConfirmed($eDate, $this->createPerson());

		$eCourse = $this->getCounted($eCourse);

		$this->assertEquals(1, $eCourse['enrollmentsConfirmed'], 'une place confirmée');
		$this->assertFalse($eCourse->acceptDelete(), 'une place confirmée retient la formation');
		$this->assertFalse($eCourse->assertDelete(), 'et l\'écran ne propose pas la suppression');

	}

	public function testAttendedHolds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDatePast = $this->createDate($eCourse, -10);

		$e = $this->enrollConfirmed($eDatePast, $this->createPerson());

		// Sans `build()`, qui n'a rien à vérifier sur une date : le décor veut une place pointée, pas le geste.
		$e['attendedAt'] = \Clock::datetime();
		DateEnrollmentLib::update($e, ['attendedAt']);

		$this->assertFalse($this->getCounted($eCourse)->acceptDelete(), 'une place pointée sur une date passée retient la formation');

	}

	private function setStatus(DateEnrollment $e, string $status): void {

		// Sans `build()`, que le statut ne traverse pas : le décor veut l'état, pas le geste qui y mène.
		$e['status'] = $status;
		DateEnrollmentLib::update($e, ['status']);

	}

	private function getCounted(Course $eCourse): Course {

		$eCourse = $this->getCourse($eCourse['id']);
		DateEnrollmentLib::fillCountByCourse(new \Collection([$eCourse]));

		return $eCourse;

	}

}
?>
