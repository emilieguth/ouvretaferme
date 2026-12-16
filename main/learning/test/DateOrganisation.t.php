<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Ce que l'onglet Dates prépare pour la carte de chaque date, qui mène à la page de la date :
 * l'adresse d'inscription que sa roue copie, posée comme l'éditeur la pose quand la pause de la
 * formation redessine les dates, et l'ancienne adresse de la page, qui redirige vers la nouvelle.
 * L'écran se juge dans Chrome, ce test juge la donnée que la page prépare.
 *
 * Lancement : dev/test package=learning file=DateOrganisation
 */
class DateOrganisationTest extends LearningDateFixtureTest {

	/**
	 * L'adresse d'inscription est posée sur chaque date à venir, et vide sur une date annulée ou
	 * passée, comme quand la formation inscrit sur le site de l'organisme.
	 */
	public function testPublicUrl(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);
		$eDateCanceled = $this->createDate($eCourse, 15);
		$eDatePast = $this->createDate($eCourse, 12);

		DateLib::cancel(DateLib::getById($eDateCanceled['id']));
		$this->moveDate($eDatePast, -10);

		$data = $this->getEdition($eCourse);

		$this->assertTrue($this->getDate($data, $eDate)['publicUrl'] !== '', 'la formation inscrit : l\'adresse est là');
		$this->assertEquals('', $this->getDate($data, $eDateCanceled)['publicUrl'], 'une annulée n\'a pas d\'adresse');
		$this->assertEquals('', $this->getDate($data, $eDatePast)['publicUrl'], 'une passée non plus');

		// Le décor ne passe pas par `build()` : l'étape du réglage demande une adresse d'organisme, sans
		// objet ici, seul `externalOnly` étant lu.
		Course::model()
			->whereId($eCourse['id'])
			->update(['externalOnly' => TRUE]);

		$data = $this->getEdition($eCourse);

		$this->assertEquals('', $this->getDate($data, $eDate)['publicUrl'], 'inscription sur le site de l\'organisme : pas d\'adresse');

	}

	/**
	 * Sans date, l'éditeur s'ouvre quand même : il sert aussi une formation en ligne, ou de l'équipe,
	 * qui n'a pas de structure.
	 */
	public function testWithoutDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le décor connecte l'administratrice du réseau, que `createCourse()` prend pour autrice.
		$this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);

		$this->assertTrue($this->getEdition($eCourseOnline)->cDate->empty(), 'une formation en ligne s\'ouvre sans date');

		$eCourseTeam = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::PRIVATE);

		$this->assertTrue($this->getEdition($eCourseTeam)->cDate->empty(), 'une formation de l\'équipe s\'ouvre sans lire de structure');

	}

	/**
	 * L'ancienne adresse de la page de la date redirige en 301 vers la nouvelle, avec l'origine de
	 * l'éditeur quand elle en est une (`CourseUi::ORIGINS`). Qui n'ouvre pas la page n'est pas
	 * redirigé : la garde de la page passe avant.
	 */
	public function testOldAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);
		$old = 'formation/date/'.$eDate['id'].'/inscrits';

		$this->assertTrue($this->executeView('formation/date/'.$eDate['id'], []) instanceof \stdClass, 'la page répond à sa nouvelle adresse');
		$this->assertEquals(DateEnrollmentUi::urlList($eDate), $this->getRedirect($old, []), 'l\'ancienne adresse y redirige');
		$this->assertEquals(DateEnrollmentUi::urlList($eDate, 'dates'), $this->getRedirect($old, ['origin' => 'dates']), 'avec son origine');
		$this->assertEquals(DateEnrollmentUi::urlList($eDate), $this->getRedirect($old, ['origin' => 'inscrits']), 'sans une origine d\'un autre écran');

		$this->actAs($this->eUserReader);

		$this->assertEquals(NULL, $this->getRedirect($old, []), 'un membre n\'est pas redirigé');

	}

	/**
	 * La naissance et le code postal arrivent ici sur la route de l'éditeur : un membre du réseau ne
	 * l'ouvre pas, pas plus que la liste des inscrits.
	 */
	public function testMemberIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);
		$this->enrollRequested($eDate, $this->createPerson());

		$this->actAs($this->eUserReader);

		$this->assertEquals(\NotAllowedAction::class, $this->executeView('formation/'.$eCourse['id'].'/edition', []), 'l\'éditeur refuse le membre');

		$input = ['id' => (string)$eCourse['id'], 'enrollmentPaused' => '1'];

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/course:doUpdateEnrollmentPaused', $input)[0], 'la bascule aussi');

	}

	private function getDate(\stdClass $data, Date $eDate): Date {
		return $data->cDate->find(fn(Date $e) => $e->is($eDate), limit: 1);
	}

	/**
	 * La pause de la formation redessine chacune de ses dates, préparées comme l'éditeur les prépare,
	 * l'adresse que leur roue copie comprise.
	 */
	public function testPauseRedraws(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);

		foreach([TRUE, FALSE] as $paused) {

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/course:doUpdateEnrollmentPaused', [
				'id' => (string)$eCourse['id'],
				'enrollmentPaused' => $paused ? '1' : '0',
			], data: $data), $paused ? 'la formation se met en pause' : 'la formation reprend');

			$this->assertTrue($this->getDate($data, $eDate)['publicUrl'] !== '', 'la roue redessinée a l\'adresse à copier');
			$this->assertEquals($this->getDate($this->getEdition($eCourse), $eDate)['publicUrl'], $this->getDate($data, $eDate)['publicUrl'], 'celle de l\'éditeur rechargé');

		}

	}

	private function getEdition(Course $eCourse): \stdClass {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', []);

		$this->assertTrue($data instanceof \stdClass, 'l\'éditeur s\'ouvre : '.(is_string($data) ? $data : 'vue'));

		return $data;

	}

}
?>
