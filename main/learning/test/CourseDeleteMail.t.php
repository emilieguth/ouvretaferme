<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La suppression d'une formation écrit aux lignes encore ouvertes de ses dates à venir
 * (`DateEnrollmentLib::getCourseDeletedMails()`, décidé le 2026-11-06) : une demande, une attente,
 * avec ou sans compte. Une date annulée a déjà écrit à ses lignes, une date passée n'attend plus
 * personne, une ligne annulée seule ne reçoit rien de plus.
 *
 * Les e-mails ne partent pas : en dev, l'envoi ne sort que vers les adresses de
 * `MailSetting::$devSendOnly`, sans trace pour les autres. Le test juge donc ce que rend
 * `getCourseDeletedMails()`, qui est exactement ce que `CourseLib::delete()` envoie.
 *
 * Lancement : dev/test package=learning file=CourseDeleteMail
 */
class CourseDeleteMailTest extends LearningDateFixtureTest {

	public function testOpenLinesOfUpcomingDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);

		$eUserRequested = $this->createPerson();
		$this->enrollRequested($eDate, $eUserRequested);

		$eDateEnrollmentPublic = $this->setWaiting($this->enrollPublicConfirmed($eDate, 'zztest.public.'.uniqid().'@example.org'));

		$this->setStatus($this->enrollRequested($eDate, $this->createPerson()), DateEnrollment::CANCELED);

		$eDateCanceled = $this->createDate($eCourse, 20);
		$this->enrollRequested($eDateCanceled, $this->createPerson());
		DateLib::cancel(DateLib::getById($eDateCanceled['id']));

		$eDatePast = $this->createDate($eCourse, 30);
		$this->enrollRequested($eDatePast, $this->createPerson());
		$this->moveDate($eDatePast, -10);

		$mails = DateEnrollmentLib::getCourseDeletedMails($eCourse);

		$recipients = array_column($mails, 'to');
		sort($recipients);
		$expected = [mb_strtolower($eUserRequested['email']), $eDateEnrollmentPublic['email']];
		sort($expected);

		$this->assertEquals($expected, $recipients, 'la demande et l\'attente de la date à venir, rien pour l\'annulée, la date annulée ni la date passée');

		foreach($mails as ['content' => [$subject]]) {
			$this->assertEquals('La formation '.$eCourse['name'].' n\'aura pas lieu', $subject, 'l\'objet dit que la formation n\'aura pas lieu');
		}

		[$mailPublic] = array_values(array_filter($mails, fn(array $mail) => $mail['to'] === $eDateEnrollmentPublic['email']));
		$html = $mailPublic['content'][1];

		$this->assertFalse(str_contains($html, $eDateEnrollmentPublic['token']), 'le jeton, qui part avec la ligne, n\'est pas dans l\'e-mail');
		$this->assertTrue(str_contains($html, DatePublicUi::urlList(\structure\CommunityLib::getByStructure($eCourse['community']))), 'qui mène à la page publique du réseau');
		$this->assertFalse(str_contains($html, CourseUi::url($eCourse)), 'et jamais à la fiche supprimée');

		CourseLib::delete($eCourse);

		$this->assertTrue(Course::model()->whereId($eCourse)->exists() === FALSE, 'la formation est supprimée');
		$this->assertEquals([], DateEnrollmentLib::getCourseDeletedMails($eCourse), 'et n\'a plus rien à écrire');

	}

	/**
	 * Une attente garde `confirmedAt` vide, comme une demande : son texte se lit sur son état, que
	 * l'annulation d'une date rend avant de l'écrire (`DateEnrollmentLib::cancel()`).
	 */
	public function testWaitingHasItsText(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);

		$eDateEnrollmentWaiting = $this->setWaiting($this->enrollRequested($eDate, $this->createPerson()));
		$eDateEnrollmentRequested = $this->enrollRequested($eDate, $this->createPerson());

		$this->assertTrue(str_contains($this->getHero($eDateEnrollmentWaiting, 'courseDeleted'), 'Votre place en liste d\'attente pour la date '), 'suppression : l\'attente lit sa place en liste d\'attente, sa date nommée');
		$this->assertTrue(str_contains($this->getHero($eDateEnrollmentRequested, 'courseDeleted'), 'Votre demande'), 'et la demande sa demande');
		$this->assertTrue(str_contains($this->getHero($eDateEnrollmentWaiting, 'canceled'), 'Votre place en liste d\'attente pour cette date est retirée.'), 'annulation de la date : l\'attente aussi, sur la date que l\'e-mail vient de nommer');
		$this->assertTrue(str_contains($this->getHero($eDateEnrollmentRequested, 'canceled'), 'Votre demande'), 'et la demande');

		DateLib::cancel(DateLib::getById($eDate['id']));

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::DATE], [$this->getLine($eDateEnrollmentWaiting['id'])['status'], $this->getLine($eDateEnrollmentWaiting['id'])['canceledBy']], 'l\'attente est annulée avec sa date');

	}

	/** L'e-mail que rend l'événement sur la ligne relue, annulée avec sa date pour `canceled`. */
	private function getHero(DateEnrollment $e, string $event): string {

		$e = $this->getLine($e['id']);

		if($event === 'canceled') {
			$e['canceledBy'] = DateEnrollment::DATE;
		}

		return DateEnrollmentLib::getMails($e, $event)[0]['content'][1];

	}

	private function setWaiting(DateEnrollment $e): DateEnrollment {

		// Sans `build()`, que le statut ne traverse pas : le décor veut une attente, pas la date pleine
		// qui y mène. Une attente n'a jamais été confirmée.
		$e['status'] = DateEnrollment::WAITING;
		$e['confirmedAt'] = NULL;
		DateEnrollmentLib::update($e, ['status', 'confirmedAt']);

		return $this->getLine($e['id']);

	}

	private function setStatus(DateEnrollment $e, string $status): void {

		// Sans `build()`, que le statut ne traverse pas : le décor veut l'état, pas le geste qui y mène.
		$e['status'] = $status;
		DateEnrollmentLib::update($e, ['status']);

	}

}
?>
