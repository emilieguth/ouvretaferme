<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Ce qu'un e-mail d'inscription remet à la personne selon l'état de sa ligne : le bouton d'une ligne
 * publique mène à sa page par jeton, l'annulation d'une attente parle de liste d'attente, et une date
 * qui n'a plus rien à offrir ne se propose pas.
 *
 * Aucun e-mail n'est écrit : tout se lit par les rendus.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentStateMail
 */
class DateEnrollmentStateMailTest extends LearningDateFixtureTest {

	/**
	 * Le bouton porte l'adresse à jeton et la note dit le geste, dans les trois états d'une ligne
	 * publique reçue.
	 */
	public function testPublicReceivedButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollPublicConfirmed($eDate, 'zztest.bouton@example.org')['id']);

		$url = DatePublicUi::urlEnrollment(\structure\CommunityLib::getByStructure($this->eStructureNetwork), $eDateEnrollment['token']);

		foreach([DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED, DateEnrollment::WAITING] as $status) {

			$eDateEnrollmentStatus = clone $eDateEnrollment;
			$eDateEnrollmentStatus['status'] = $status;

			[, $text, $html] = DateEnrollmentLib::getMails($eDateEnrollmentStatus, 'created')[0]['content'];

			$this->assertTrue(str_contains($html, 'href="'.encode($url).'"'), $status.' : le bouton mène à la page du jeton : '.$html);
			$this->assertEquals(0, preg_match('#href="[^"]*(empêchement|plus attendre)#u', $html), $status.' : aucune adresse ne porte la note');
			$this->assertEquals(1, preg_match('#'.preg_quote($url, '#').'\n(Un empêchement \?|Vous ne souhaitez plus attendre \?)#u', $text), $status.' : l\'adresse, puis la note : '.$text);

		}

	}

	/**
	 * Une personne en attente n'avait pas de demande : quand le réseau la retire, elle ne lit pas
	 * qu'une demande est annulée. Quand elle part elle-même, de la liste ou d'une demande, rien ne part
	 * au réseau, qui la lit dans ses dernières inscriptions.
	 */
	public function testCanceledWaiting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollRequested($eDate, $this->createPerson())['id']);

		// L'e-mail se rend sur l'état relu, avant l'écriture, comme dans `cancel()`.
		$render = function(string $status, string $canceledBy) use($eDateEnrollment): array {

			$eDateEnrollmentStatus = clone $eDateEnrollment;
			$eDateEnrollmentStatus['status'] = $status;
			$eDateEnrollmentStatus['canceledBy'] = $canceledBy;

			return DateEnrollmentLib::getMails($eDateEnrollmentStatus, 'canceled');

		};

		[['content' => [$subject, $text]]] = $render(DateEnrollment::WAITING, DateEnrollment::COMMUNITY);
		$this->assertFalse(str_contains($subject.$text, 'demande'), 'une attente n\'est pas une demande : '.$subject."\n".$text);
		$this->assertTrue(str_contains($subject, 'liste d\'attente'), 'le sujet dit la liste d\'attente : '.$subject);

		$this->assertEquals([], $render(DateEnrollment::WAITING, DateEnrollment::USER), 'aucun envoi au réseau quand le stagiaire quitte la liste d\'attente');
		$this->assertEquals([], $render(DateEnrollment::REQUESTED, DateEnrollment::USER), 'ni quand il annule sa demande');

	}

	/**
	 * Une date complète sort des propositions ; une date pleine avec une liste d'attente y reste, son
	 * lien disant la liste.
	 */
	public function testUpcomingSkipsComplete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);

		$eDateComplete = $this->createFull($eCourse, waitingList: FALSE);
		$eDateWaiting = $this->createFull($eCourse, waitingList: TRUE);

		$cCourse = CourseLib::getUpcomingByCommunity($this->eStructureNetwork, '+1 day', 10);

		$eCourseProposed = $cCourse->find(fn(Course $eCourseUpcoming) => $eCourseUpcoming->is($eCourse))->first();

		if($eCourseProposed === NULL) {
			$this->assertFail('la formation garde une date à proposer');
			return;
		}

		$cDate = $eCourseProposed['cDate'];

		$this->assertFalse($cDate->contains(fn(Date $eDate) => $eDate->is($eDateComplete)), 'la date complète n\'est pas proposée');
		$this->assertTrue($cDate->contains(fn(Date $eDate) => $eDate->is($eDateWaiting)), 'la date pleine avec liste l\'est');

		$eDateProposed = $cDate->find(fn(Date $eDate) => $eDate->is($eDateWaiting))->first();
		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$this->assertTrue($eDateProposed->isWaitingForNew(), 'la personne suivante irait sur la liste, ce que le lien dit');
		$this->assertTrue(str_contains(\main\TrainingUi::getEnroll($eCommunity, $eDateProposed, 'btn'), s("Liste d'attente")), 'le lien est celui de la liste d\'attente');

	}

	private function createRemote(): Date {
		return DateLib::getById($this->createDate($this->seed(Course::REMOTE), 5)['id']);
	}

	/**
	 * Une date VIVEA d'une place, prise par une personne. Hors de `build()`, qui vérifierait que le
	 * financeur est une valeur de l'enum, ce que celle-ci est : le formulaire n'est pas ce que le cas
	 * éprouve.
	 */
	private function createFull(Course $eCourse, bool $waitingList): Date {

		$eDate = $this->customizeDate($this->createDate($eCourse, 5), [
			'funding' => new \Set(Course::VIVEA),
			'seats' => 1,
			'waitingList' => $waitingList
		]);

		$this->enrollConfirmed($eDate, $this->createPerson());

		return $eDate;

	}

}
?>
