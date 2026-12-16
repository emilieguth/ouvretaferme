<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Une formation dépubliée quitte la page publique du réseau, mais une inscription lui survit : le
 * compte inscrit garde la page de sa date et la fiche (décidé le 2026-11-06), un autre compte
 * reçoit la 404 de la date et le refus de la fiche.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentUnpublished
 */
class DateEnrollmentUnpublishedTest extends LearningDateFixtureTest {

	public function testPublishedOpensToEveryone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->actAs($this->createPerson());

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], []);

		$this->assertTrue($data instanceof \stdClass and isset($data->e), 'publiée, la date s\'ouvre à l\'inscription d\'un autre compte');
		$this->assertTrue(is_string($this->getFiche($eCourse)), 'la fiche d\'une formation sur place ne s\'ouvre qu\'à une place confirmée, publiée ou non');

	}

	public function testUnpublishedKeepsItsTrainee(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);
		$this->createDate($eCourse, 20);

		$eUser = $this->createPerson();
		$eDateEnrollment = $this->enrollConfirmed($eDate, $eUser);

		$this->unpublish($eCourse);

		$this->actAs($eUser);

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], []);

		$this->assertTrue($data instanceof \stdClass and isset($data->eDateEnrollment), 'dépubliée, l\'inscrit lit sa ligne');
		$this->assertEquals($eDateEnrollment['id'], $data->eDateEnrollment['id'], 'la sienne');

		$data = $this->getFiche($eCourse);

		$this->assertTrue($data instanceof \stdClass, 'et la fiche');
		$this->assertEquals([$eDate['id']], $data->cDate->getIds(), 'qui garde sa date et ne propose plus l\'autre');

	}

	public function testUnpublishedClosesToOthers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->enrollConfirmed($eDate, $this->createPerson());

		$this->unpublish($eCourse);

		$eDatePaused = DateLib::getById($eDate['id']);
		$eDatePaused['enrollmentPaused'] = TRUE;
		$this->assertEquals('draft', $eDatePaused->getEnrollmentState(), 'la formation en brouillon passe devant la pause');

		$this->actAs($this->createPerson());

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], []);

		$this->assertTrue($data instanceof \stdClass and isset($data->e) === FALSE and isset($data->eDateEnrollment) === FALSE, 'un autre compte reçoit la 404 de la date');
		$this->assertTrue(is_string($this->getFiche($eCourse)), 'et la fiche lui est refusée');

	}

	private function unpublish(Course $eCourse): void {

		// Sans `build()`, qui ne vérifierait que l'énumération : le décor veut l'état que pose « Dépublier ».
		$eCourse['status'] = Course::DRAFT;
		CourseLib::update($eCourse, ['status']);

	}

	private function getFiche(Course $eCourse): \stdClass|string {
		return $this->executeView('formation/'.$eCourse['id'], []);
	}

	private function getPath(): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'];
	}

}
?>
