<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les e-mails de l'inscription écrits pour le réseau des tutoriels (lot L5 des inscriptions), et qui
 * valent pour tous les réseaux depuis le 2026-11-06 : la demande et l'attente d'un membre reçoivent
 * l'accusé de réception, la place libérée qui revient d'office à une demande le dit, et la
 * confirmation qui suit l'envoi du lien de la visio le porte.
 *
 * Le réseau des tutoriels est le réseau G3 du décor, posé le temps de chaque méthode comme dans
 * `DateEnrollmentChecks.t.php`, avant toute inscription : c'est à l'inscription que l'e-mail se
 * décide. Le réseau confirme les inscriptions, comme celui des tutoriels en dev le 2026-11-02.
 *
 * Les e-mails ne partent pas : en dev, l'envoi ne sort que vers les adresses de
 * `MailSetting::$devSendOnly`, sans trace pour les autres. Le test juge donc ce que rend
 * `DateEnrollmentLib::getMails()` pour l'événement du geste, et l'état que le geste écrit ; que le
 * geste appelle bien l'envoi avec cet événement ne se voit pas d'ici.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentTutorialMail
 */
class DateEnrollmentTutorialMailTest extends LearningDateFixtureTest {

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
	 * Une formation à distance du réseau, sans critère, ouverte à ses membres et retenue au catalogue,
	 * et une date dans dix jours, avec ou sans nombre de places. Le réseau confirme les inscriptions
	 * et donne les places libérées d'office, comme la migration du 2026-11-06 le règle pour le réseau
	 * des tutoriels.
	 */
	private function seedDate(?int $seats): Date {

		$this->setConfirm();
		$this->setAdvanceWaiting(TRUE);

		$eCourse = $this->seed(Course::REMOTE);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');

		$eCourse = $this->getCourse($eCourse['id']);

		// La place au catalogue posée sans la demande du réseau, qui exige une date à venir que le
		// décor n'a pas encore semée, comme `DateEnrollmentChecks.t.php`.
		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::update($eCourse, ['catalog']);

		$eDate = $this->createDate($this->getCourse($eCourse['id']), 10);

		$eDate = DateLib::getById($eDate['id']);

		// Sans `build()` : le nombre de places n'a qu'une borne basse, que 1 et NULL respectent.
		$eDate['seats'] = $seats;
		DateLib::update($eDate, ['seats']);

		return DateLib::getById($eDate['id']);

	}

	private function setConfirm(): void {

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$fw = new \FailWatch();

		CommunityLib::updateEnrollment($this->eStructureNetwork, [
			'learningConfirm' => '1',
			'learningOnlineConfirm' => $eCommunity['learningOnlineConfirm'],
			'learningConditions' => $eCommunity['learningConditions'],
			'learningMailContact' => $eCommunity['learningMailContact'] ? '1' : '0',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('réglage refusé : '.json_encode($this->getFails($fw))));

	}

	/**
	 * L'inscription par la route du panneau, au nom de la ferme, toutes les cases cochées et les
	 * champs personnels remplis.
	 */
	private function enroll(\user\User $eUser, Date $eDate): DateEnrollment {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCreate', [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => (string)$this->eStructureFarm['id'],
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'inscription envoyée');

		return $this->getLine(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)['id']);

	}

	private function cancelAs(\user\User $eUser, DateEnrollment $eDateEnrollment): array {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCancel', ['id' => (string)$eDateEnrollment['id']]);

		$this->actAs($this->eUserAdmin);

		return $result;

	}

	/**
	 * @return string[]
	 */
	private function getRecipients(DateEnrollment $eDateEnrollment, string $event): array {
		return array_column(DateEnrollmentLib::getMails($eDateEnrollment, $event), 'to');
	}

	/**
	 * La demande et l'attente d'un membre reçoivent l'accusé de réception sur tout réseau (décidé le
	 * 2026-11-06), hors du réseau des tutoriels compris. L'accusé de l'attente et la place donnée
	 * disent ce que fera le réseau d'une place libérée, d'après son réglage et non d'après son nom.
	 */
	public function testReceived(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$structureTutorial = NULL;

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$eDateEnrollmentA = $this->enroll($eUserA, $eDate);
		$eDateEnrollmentB = $this->enroll($eUserB, $eDate);

		$this->assertEquals([DateEnrollment::REQUESTED, DateEnrollment::WAITING], [$eDateEnrollmentA['status'], $eDateEnrollmentB['status']], 'une demande, puis une attente');

		$this->assertEquals([$eUserA['email']], $this->getRecipients($eDateEnrollmentA, 'created'), 'hors des tutoriels, la demande reçoit l\'accusé de réception');
		$this->assertEquals([$eUserB['email']], $this->getRecipients($eDateEnrollmentB, 'created'), 'l\'attente aussi');

		$this->assertTrue(str_contains($this->getText($eDateEnrollmentB, 'created'), 'revient à la première personne de la liste'), 'réglage allumé : l\'attente dit que la place lui reviendra d\'office');
		$this->assertTrue(str_contains($this->getText($eDateEnrollmentB, 'seatGiven'), 'Une place s\'est libérée et vous revient'), 'et la place donnée le redit');

		$this->setAdvanceWaiting(FALSE);

		$this->assertTrue(str_contains($this->getText($eDateEnrollmentB, 'created'), 'peut vous la donner'), 'réglage éteint : le réseau peut lui donner la place');
		$this->assertTrue(str_contains($this->getText($eDateEnrollmentB, 'seatGiven'), 'vous donne une place qui s\'est libérée'), 'et c\'est lui qui la donne');

	}

	/**
	 * La place donnée dit qui donne la place d'après le réglage du réseau, que `getMails()` pose sur
	 * la ligne avec son réseau (`eCommunity`), allumé comme éteint. Une ligne rendue sans son réseau
	 * lève au lieu de dire que le réseau donne la place, ce qui serait faux sur un réseau qui les
	 * donne d'office.
	 */
	public function testSeatGivenCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(1);

		$this->enroll($this->createPerson(), $eDate);
		$eDateEnrollment = $this->enroll($this->createPerson(), $eDate);

		$this->assertEquals(DateEnrollment::WAITING, $eDateEnrollment['status'], 'la seconde personne attend');

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		foreach([TRUE, FALSE] as $advance) {

			$this->setAdvanceWaiting($advance);

			$eDateEnrollmentMailed = $this->getLine($eDateEnrollment['id']);

			DateEnrollmentLib::getMails($eDateEnrollmentMailed, 'seatGiven');

			$this->assertTrue($eDateEnrollmentMailed['eCommunity']->is($eCommunity), 'réglage '.($advance ? 'allumé' : 'éteint').' : la ligne porte le réseau de la formation');
			$this->assertEquals($advance, $eDateEnrollmentMailed['eCommunity']['learningAdvanceWaiting'], 'réglage '.($advance ? 'allumé' : 'éteint').' : et son réglage du moment');

		}

		$eDateEnrollmentBare = $this->getLine($eDateEnrollment['id']);

		$this->assertFalse($eDateEnrollmentBare->offsetExists('eCommunity'), 'témoin : la ligne relue ne porte pas le réseau');

		try {
			new DateEnrollmentUi()->getSeatGivenMail($eDateEnrollmentBare);
			$message = 'aucune exception';
		} catch(\ElementException $exception) {
			$message = $exception->getMessage();
		}

		$this->assertTrue(str_contains($message, 'eCommunity'), 'sans eCommunity, la place donnée refuse de se rendre : '.$message);

	}

	/**
	 * Le texte de l'e-mail d'un événement, sur la ligne relue.
	 */
	private function getText(DateEnrollment $eDateEnrollment, string $event): string {
		return implode("\n", DateEnrollmentLib::getMails($this->getLine($eDateEnrollment['id']), $event)[0]['content']);
	}

	/**
	 * La place libérée revient à la personne qui attendait, en demande : elle reçoit l'e-mail qui le
	 * dit. Une seconde annulation de la même ligne est refusée et ne fait rien avancer.
	 */
	public function testSeatRequested(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$eDateEnrollmentA = $this->enroll($eUserA, $eDate);
		$eDateEnrollmentB = $this->enroll($eUserB, $eDate);
		$eDateEnrollmentC = $this->enroll($eUserC, $eDate);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $eDateEnrollmentA), 'A annule');

		$eDateEnrollmentB = $this->getLine($eDateEnrollmentB['id']);

		$this->assertEquals(DateEnrollment::REQUESTED, $eDateEnrollmentB['status'], 'B prend la place, en demande');
		$this->assertEquals([$eUserB['email']], $this->getRecipients($eDateEnrollmentB, 'seatRequested'), 'B reçoit « Une place s\'est libérée »');

		$this->assertTrue($this->cancelAs($eUserA, $eDateEnrollmentA) !== [\ReloadAction::class, NULL], 'la seconde annulation est refusée');
		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentC['id'])['status'], 'et C attend toujours');

	}

	/**
	 * Le lien de la visio envoyé, la demande qui suit ne le reçoit pas et sa confirmation le porte.
	 */
	public function testLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		DateEnrollmentLib::confirm($this->enroll($eUserA, $eDate));

		$this->assertEquals(1, DateLib::sendLink(DateLib::getById($eDate['id'])), 'le lien part à A');

		$eDateEnrollmentB = $this->enroll($eUserB, $eDate);

		$this->assertFalse($this->hasLink($eDateEnrollmentB, 'created'), 'la demande de B ne porte pas le lien');

		DateEnrollmentLib::confirm($eDateEnrollmentB);

		$this->assertTrue($this->hasLink($this->getLine($eDateEnrollmentB['id']), 'confirmed'), 'sa confirmation le porte');

	}

	/**
	 * Le lien de la visio dans le corps de l'e-mail : c'est par l'e-mail seul qu'il arrive à la
	 * personne, la fiche ne le montrant qu'après.
	 */
	private function hasLink(DateEnrollment $eDateEnrollment, string $event): bool {

		$mails = DateEnrollmentLib::getMails($eDateEnrollment, $event);

		$this->assertEquals(1, count($mails), 'un e-mail pour '.$event);

		return str_contains(implode(' ', array_filter($mails[0]['content'], is_string(...))), 'https://visio.example.org/zztest');

	}

}
?>
