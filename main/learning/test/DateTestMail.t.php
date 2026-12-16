<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'e-mail de test des panneaux qui écrivent aux inscrits d'une date (lot G131-2) : la route ne lit
 * que la date et le type, refuse un type qui n'est pas un e-mail d'une date, et reste à l'équipe
 * qui écrit la formation. Le panneau d'annulation de la date ne montre l'e-mail que d'une personne
 * que l'annulation prévient.
 *
 * Aucun cas ne va jusqu'à l'envoi : l'e-mail part à l'adresse du compte connecté, qui est ici un
 * compte réel. Son contenu est éprouvé par `mail/test/CustomizeDateMails.t.php`.
 *
 * Lancement : dev/test package=learning file=DateTestMail
 */
class DateTestMailTest extends LearningDateFixtureTest {

	public function testTypeRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->actAs($this->eUserAdmin);

		foreach(['shop-open', 'learning-course-announce', ''] as $type) {

			$action = $this->runPage('learning/date:doTestMail', ['id' => (string)$eDate['id'], 'type' => $type]);

			$this->assertTrue($action instanceof \NotExpectedAction, 'type « '.$type.' » refusé, rien ne part : '.get_class($action));

		}

	}

	/**
	 * Chaque e-mail que la route sait envoyer se rend sur la personne d'exemple, dont le prix se redit
	 * dans l'e-mail du déplacement (`DateEnrollment::getPriceChosen()`).
	 */
	public function testExampleRendered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = DateLib::getById($this->createDate($eCourse, 10)['id']);
		$eDate['course'] = CourseLib::getById($eCourse['id']);

		$types = [
			DateEnrollment::CUSTOMIZE_LINKED,
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_MOVED,
			DateEnrollment::CUSTOMIZE_SURVEY,
			DateEnrollment::CUSTOMIZE_CLOSING,
		];

		foreach($types as $type) {

			try {
				[$title] = DateEnrollmentLib::getTestMail($eDate, $type);
				$this->assertTrue(str_starts_with($title, '[test] '), 'e-mail « '.$type.' » rendu');
			} catch(\Throwable $e) {
				$this->assertTrue(FALSE, 'e-mail « '.$type.' » : '.$e->getMessage());
			}

		}

	}

	public function testReaderRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$this->actAs($this->eUserReader);

		$action = $this->runPage('learning/date:doTestMail', ['id' => (string)$eDate['id'], 'type' => DateEnrollment::CUSTOMIZE_DATE_CANCELED]);

		$this->assertFalse($action instanceof \ViewAction, 'un membre d\'une structure rattachée n\'envoie rien : '.get_class($action));

	}

	/**
	 * Le panneau « Annuler la date » montre l'e-mail d'une personne que l'annulation prévient, jamais
	 * celui d'une ligne qu'elle laisse de côté : une place déjà annulée ne reçoit rien, et le panneau
	 * ne montre alors aucun e-mail.
	 */
	public function testCancelPanelTargets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateCanceled = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDateCanceled, 'zztest.g131-annulee@example.org');
		DateEnrollmentLib::cancel($eDateEnrollment, DateEnrollment::COMMUNITY);

		$this->assertEquals([], DateEnrollmentLib::getCancelPreviewMail($eDateCanceled), 'une place déjà annulée : aucun e-mail montré');
		$this->assertEquals(0, DateEnrollmentLib::cancelByDate($eDateCanceled), 'et personne de prévenu');

		$eDateOpen = $this->createDate($eCourse, 12);
		$this->enrollPublicConfirmed($eDateOpen, 'zztest.g131-ouverte@example.org');

		$this->assertTrue(DateEnrollmentLib::getCancelPreviewMail($eDateOpen) !== [], 'une place confirmée : son e-mail montré');
		$this->assertEquals(1, DateEnrollmentLib::cancelByDate($eDateOpen), 'et elle prévenue');

	}

	/**
	 * Une page jouée sous POST, l'action qu'elle lève rendue avant que la requête simulée ne soit
	 * défaite (modèle : `DateEnrollment.t.php`, `runPage()`).
	 */
	private function runPage(string $page, array $input): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
			throw new \Exception($page.' n\'a levé aucune action');
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
