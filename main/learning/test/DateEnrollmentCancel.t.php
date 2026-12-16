<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * L'annulation et la liste d'attente qui avance seule (lot L4 des inscriptions) : sur une formation
 * d'un réseau qui donne les places libérées d'office (`structure\Community::learningAdvanceWaiting`),
 * la place libérée va aux personnes en attente, confirmées sans confirmation du réseau, à confirmer
 * sinon, autant qu'il y a de places libres et toutes sans nombre de places ; sur un réseau qui ne le
 * fait pas, elle reste au réseau, qu'il soit ou non celui des tutoriels. L'état qui décide est celui relu sous le
 * verrou, une annulation déjà faite se dit, et l'annulation avec la date ne donne rien. Puis la
 * section « Mes inscriptions » de Mes formations et son annulation.
 *
 * Le décor est celui de `LearningNetworkFixtureTest`, comme `DateEnrollment.t.php`, dont les
 * personnes fictives et les dates reprennent la forme. Son réseau tient le rôle du réseau des
 * tutoriels, réglage allumé comme la migration du 2026-11-06 l'allume en production, le temps d'une
 * annulation (`asTutorial()`), et seulement là : l'inscription d'une formation datée de ce réseau
 * demanderait sinon une structure qui remplit ses critères.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentCancel
 */
class DateEnrollmentCancelTest extends LearningNetworkFixtureTest {

	private int $people = 0;

	private ?int $structureTutorialInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureTutorialInitial = LearningSetting::$structureTutorial;

	}

	public function tearDown(): void {

		LearningSetting::$structureTutorial = $this->structureTutorialInitial;

		parent::tearDown();

	}

	private function asTutorial(): void {

		LearningSetting::$structureTutorial = self::COMMUNITY_NETWORK;

		$this->setAdvanceWaiting(TRUE);

	}

	private function createPerson(): \user\User {

		$this->people++;

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Annulation '.$this->people,
			'email' => 'zztest.annulation-date-'.$this->people.'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte refusée : '.json_encode($fw->get())));

		$this->join($eUser, $this->eStructureFarm);

		return $this->getUser($eUser['id']);

	}

	/**
	 * Une formation publiée du réseau, retenue au catalogue public, et une journée dans dix jours,
	 * écrite par le chemin de `doCreate` ; `createDate()` en ajoute une à la même formation.
	 */
	private function seedDate(?int $seats): Date {
		return $this->createDate($this->seed(Course::ONSITE, Course::ACCEPTED), $seats);
	}

	private function createDate(Course $eCourse, ?int $seats): Date {

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), $this->postSequences([
			[$this->day(10), '09:00', '17:00', $eCourse->getDefaultSequence()['mode'], 'Salle des fêtes, Crest'],
		]) + [
			'link' => 'https://visio.example.org/zztest',
			'seats' => ($seats === NULL) ? '' : (string)$seats,
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		return DateLib::getById($eDate['id']);

	}

	/**
	 * Le nombre de places changé après coup, comme le réseau le fait depuis la date.
	 */
	private function setSeats(Date $eDate, ?int $seats): void {

		$eDateSeats = DateLib::getById($eDate['id']);

		// Sans `build()` : le nombre de places n'a qu'une borne basse, que 1 et NULL respectent.
		$eDateSeats['seats'] = $seats;

		DateLib::update($eDateSeats, ['seats']);

	}

	private function enroll(\user\User $eUser, Date $eDate): void {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCreate', [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL);

		$this->actAs($this->eUserAdmin);

		if($result !== [\ReloadAction::class, NULL]) {
			throw new \Exception('inscription refusée : '.json_encode($result));
		}

	}

	/**
	 * L'annulation par la personne, par la route de la fiche, ou de Mes formations avec `$origin`.
	 */
	private function cancelAs(\user\User $eUser, DateEnrollment $eDateEnrollment, ?string $origin = NULL, ?\stdClass &$data = NULL): array {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCancel', ['id' => (string)$eDateEnrollment['id']] + (($origin === NULL) ? [] : ['origin' => $origin]), data: $data);

		$this->actAs($this->eUserAdmin);

		return $result;

	}

	private function getLine(Date $eDate, \user\User $eUser): DateEnrollment {
		return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
	}

	/**
	 * @param \user\User[] $users
	 */
	private function getStatuses(Date $eDate, array $users): array {
		return array_map(fn(\user\User $eUser) => $this->getLine($eDate, $eUser)['status'], $users);
	}

	private function setConfirm(bool $confirm): void {

		$fw = new \FailWatch();

		CommunityLib::updateEnrollment($this->eStructureNetwork, ['learningConfirm' => $confirm ? '1' : '0', 'learningOnlineConfirm' => \structure\Community::FUNDING, 'learningMailContact' => '1']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('réglage refusé : '.json_encode($this->getFails($fw))));

	}

	/**
	 * Sans confirmation du réseau, la place libérée confirme la première personne en attente, qui
	 * reçoit « Une place pour vous » ; la suivante attend toujours, une seule place s'étant libérée.
	 */
	public function testAdvanceConfirmed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		$this->assertEquals([DateEnrollment::CONFIRMED, DateEnrollment::WAITING, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'une place prise, deux en attente');

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule');

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::CONFIRMED, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'B prend la place, C attend');

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);
		$this->assertTrue($eDateEnrollmentB['confirmedAt'] !== NULL, 'B porte sa date de confirmation');
		$this->assertEquals([$eUserB['email']], array_column(DateEnrollmentLib::getMails($eDateEnrollmentB, 'seatGiven'), 'to'), 'B reçoit « Une place pour vous »');

	}

	/**
	 * Avec confirmation du réseau, la personne qui attendait passe à confirmer : une demande tient
	 * sa place (règle 1), et le réseau la confirme comme les autres.
	 */
	public function testAdvanceRequested(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(TRUE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule sa demande');

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);
		$this->assertEquals(DateEnrollment::REQUESTED, $eDateEnrollmentB['status'], 'B passe à confirmer');
		$this->assertEquals(NULL, $eDateEnrollmentB['confirmedAt'], 'sans date de confirmation');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doConfirm', ['id' => (string)$eDateEnrollmentB['id']]), 'le réseau confirme B');

	}

	/**
	 * Une place en attente ne paie pas (`DateEnrollment::acceptPay()`) ; celle qui lui revient d'office
	 * retrouve son lien, confirmée sans confirmation du réseau.
	 */
	public function testAdvancedSeatPaysConfirmed(): void {
		$this->checkAdvancedSeatPays(FALSE, DateEnrollment::CONFIRMED);
	}

	/**
	 * Avec confirmation du réseau, la place qui revient d'office est à confirmer et se paie déjà : une
	 * demande tient sa place (règle 1).
	 */
	public function testAdvancedSeatPaysRequested(): void {
		$this->checkAdvancedSeatPays(TRUE, DateEnrollment::REQUESTED);
	}

	private function checkAdvancedSeatPays(bool $confirm, string $status): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm($confirm);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		// Hors de `build()` : le prix d'une place en attente ne se pose pas au formulaire de l'équipe,
		// il vient de la page publique (`getPriceForNew()`), que ce cas n'éprouve pas.
		DateEnrollment::model()->update($this->getLine($eDate, $eUserB), ['price' => 30.0]);

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);

		$this->assertEquals(DateEnrollment::WAITING, $eDateEnrollmentB['status'], 'B attend');
		$this->assertFalse($eDateEnrollmentB->acceptPay(), 'sa place due ne se paie pas');

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule');

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);

		$this->assertEquals($status, $eDateEnrollmentB['status'], 'la place revient à B');
		$this->assertTrue($eDateEnrollmentB['paymentMailedAt'] !== NULL, 'son lien de paiement part avec la place');
		$this->assertTrue($eDateEnrollmentB->acceptPay(), 'et sa place se paie');

	}

	/**
	 * Sur un réseau dont le réglage est éteint, celui de tout réseau à sa création, la place libérée
	 * reste au réseau (décidé le 2026-11-02, réglage du 2026-11-06) : personne n'avance, il ne reste aucune place, et c'est « Donner une place » qui
	 * sert l'attente.
	 */
	public function testOtherNetworkKeepsSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule');

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB]), 'B attend toujours');

		$eDateCount = DateLib::getById($eDate['id']);
		DateEnrollmentLib::fillCounts(new \Collection([$eDateCount]));
		$this->assertEquals([0, 1, 0], [$eDateCount['taken'], $eDateCount['waiting'], $eDateCount['remaining']], 'la place libérée reste au réseau');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doGiveSeat', ['id' => (string)$this->getLine($eDate, $eUserB)['id']]), 'le réseau donne la place à B');
		$this->assertEquals([DateEnrollment::CONFIRMED], $this->getStatuses($eDate, [$eUserB]), 'B confirmée');

	}

	/**
	 * Quitter la liste d'attente ne libère aucune place : la suivante attend toujours.
	 */
	public function testWaitingLeavesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserB, $this->getLine($eDate, $eUserB)), 'B quitte la liste d\'attente');

		$this->assertEquals([DateEnrollment::CONFIRMED, DateEnrollment::CANCELED, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'C attend toujours');

	}

	/**
	 * L'écran montrait B en attente, le réseau lui a donné une place depuis : l'état relu sous le
	 * verrou dit qu'une place se libère, et C la prend.
	 */
	public function testStaleWaitingGivenSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		$eDateEnrollmentBStale = $this->getLine($eDate, $eUserB);

		$this->setSeats($eDate, 2);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doGiveSeat', ['id' => (string)$eDateEnrollmentBStale['id']]), 'le réseau donne une place à B');

		$this->assertEquals(DateEnrollment::WAITING, $eDateEnrollmentBStale['status'], 'la ligne de l\'écran dit encore « En attente »');

		$this->asTutorial();

		$fw = new \FailWatch();
		DateEnrollmentLib::cancel($eDateEnrollmentBStale, DateEnrollment::USER);
		$this->assertEquals([], $this->getFails($fw), 'B annule');

		$this->assertEquals([DateEnrollment::CONFIRMED, DateEnrollment::CANCELED, DateEnrollment::CONFIRMED], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'la place de B va à C');

	}

	/**
	 * Des places baissées sous le nombre de places prises : l'annulation n'en laisse aucune de
	 * libre, personne n'avance.
	 */
	public function testNoFreeSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(2);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		$this->setSeats($eDate, 1);

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule');

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::CONFIRMED, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'B garde la seule place, C attend');

	}

	/**
	 * Le nombre de places retiré après coup : toutes les personnes en attente avancent.
	 */
	public function testUnlimitedSeats(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		$this->setSeats($eDate, NULL);

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule');

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::CONFIRMED, DateEnrollment::CONFIRMED], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'B et C avancent');

	}

	/**
	 * Une ligne déjà annulée ne s'annule pas une seconde fois : la page le dit avant le Lib, et le
	 * Lib le dit quand deux annulations se croisent, sans rien envoyer ni faire avancer.
	 */
	public function testSecondCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		$eDateEnrollmentAStale = $this->getLine($eDate, $eUserA);

		$this->asTutorial();

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $eDateEnrollmentAStale), 'A annule');
		$this->assertEquals([DateEnrollment::CONFIRMED], $this->getStatuses($eDate, [$eUserB]), 'B prend la place libérée');

		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::changed'], $this->cancelAs($eUserA, $eDateEnrollmentAStale, 'mine'), 'le second onglet le dit');

		$fw = new \FailWatch();
		DateEnrollmentLib::cancel($eDateEnrollmentAStale, DateEnrollment::USER);
		$this->assertEquals([['DateEnrollment::changed', NULL]], $this->getFails($fw), 'deux annulations croisées');

		$eDateEnrollmentA = $this->getLine($eDate, $eUserA);
		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::USER], [$eDateEnrollmentA['status'], $eDateEnrollmentA['canceledBy']], 'la ligne garde sa première annulation');

	}

	/**
	 * La date annulée annule aussi les personnes en attente, sans leur donner les places.
	 */
	public function testDateCancelGivesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		$this->asTutorial();

		DateLib::cancel(DateLib::getById($eDate['id']));

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);
		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::DATE, NULL], [$eDateEnrollmentB['status'], $eDateEnrollmentB['canceledBy'], $eDateEnrollmentB['confirmedAt']], 'B annulée avec la date, jamais confirmée');

		$this->assertEquals('canceled', DateLib::getById($eDate['id'])->getEnrollmentState(), 'la date se dit annulée');

		// Un prix posé ne la fait pas lire « À payer » : une ligne annulée ne doit rien (`isOwing()`).
		$eDateEnrollmentB['price'] = 30.0;
		$this->assertEquals(DateEnrollment::CANCELED, $eDateEnrollmentB->getState(), 'B se dit annulée, même avec un prix');

	}

	/**
	 * Le réglage éteint garde la place au réseau, même sur le réseau des tutoriels : c'est lui qui
	 * décide, pas l'identité du réseau. La personne en attente n'avance pas et ne reçoit pas
	 * « Une place s'est libérée ».
	 */
	public function testSettingOffKeepsSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(TRUE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);

		LearningSetting::$structureTutorial = self::COMMUNITY_NETWORK;
		$this->setAdvanceWaiting(FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule sa demande');

		$eDateEnrollmentB = $this->getLine($eDate, $eUserB);
		$this->assertEquals(DateEnrollment::WAITING, $eDateEnrollmentB['status'], 'B attend toujours, aucune place donnée d\'office');

		$eDateCount = DateLib::getById($eDate['id']);
		DateEnrollmentLib::fillCounts(new \Collection([$eDateCount]));
		$this->assertEquals([0, 1, 0], [$eDateCount['taken'], $eDateCount['waiting'], $eDateCount['remaining']], 'la place libérée reste au réseau');

	}

	/**
	 * Le réglage allumé sur un réseau quelconque, qui n'est pas celui des tutoriels : la place libérée
	 * va à la première personne en attente, en demande puisque le réseau confirme, et elle reçoit
	 * « Une place s'est libérée ».
	 */
	public function testSettingOnAdvances(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(TRUE);

		$eDate = $this->seedDate(1);

		[$eUserA, $eUserB, $eUserC] = [$this->createPerson(), $this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDate);
		$this->enroll($eUserB, $eDate);
		$this->enroll($eUserC, $eDate);

		LearningSetting::$structureTutorial = NULL;
		$this->setAdvanceWaiting(TRUE);

		$this->assertFalse(CourseLib::getById($eDate['course']['id'])->isInTutorialNetwork(), 'la formation n\'est pas du réseau des tutoriels');

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDate, $eUserA)), 'A annule sa demande');

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::REQUESTED, DateEnrollment::WAITING], $this->getStatuses($eDate, [$eUserA, $eUserB, $eUserC]), 'B passe à confirmer, C attend');
		$this->assertEquals([$eUserB['email']], array_column(DateEnrollmentLib::getMails($this->getLine($eDate, $eUserB), 'seatRequested'), 'to'), 'B reçoit « Une place s\'est libérée »');

	}

	/**
	 * Mes formations : les inscriptions de la personne à des dates qui ne sont pas finies, et rien de
	 * celles d'une autre personne. Annuler depuis la section la redessine seule, la ligne annulée y
	 * restant jusqu'à la fin de sa date, la dernière comprise.
	 */
	public function testMine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDateFirst = $this->seedDate(NULL);
		$eDateSecond = $this->createDate($eDateFirst['course'], NULL);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserA, $eDateFirst);
		$this->enroll($eUserA, $eDateSecond);
		$this->enroll($eUserB, $eDateFirst);

		$this->actAs($eUserA);
		$data = $this->executeView('mes-formations', []);
		$this->actAs($this->eUserAdmin);

		if($this->assertDecorPresent($data instanceof \stdClass, 'Mes formations s\'ouvre pour A') === FALSE) {
			return;
		}

		$lines = fn(\Collection $cDateEnrollment) => array_values($cDateEnrollment->getIds());

		$this->assertEquals([$this->getLine($eDateFirst, $eUserA)['id'], $this->getLine($eDateSecond, $eUserA)['id']], $lines($data->cDateEnrollment), 'les deux inscriptions de A, et elles seules');
		$this->assertEquals([FALSE, FALSE], array_values($data->cDateEnrollment->getColumn('losesLessons')), 'la confirmation est connue de chaque ligne');

		$this->assertEquals([\ViewAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDateFirst, $eUserA), 'mine', $dataCancel), 'A annule la première depuis Mes formations');
		$this->assertEquals([$this->getLine($eDateFirst, $eUserA)['id'], $this->getLine($eDateSecond, $eUserA)['id']], $lines($dataCancel->cDateEnrollment), 'la section redessinée garde la première, annulée');

		$this->assertEquals([\ViewAction::class, NULL], $this->cancelAs($eUserA, $this->getLine($eDateSecond, $eUserA), 'mine', $dataCancel), 'la dernière annulée redessine la section');
		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::CANCELED], array_values($dataCancel->cDateEnrollment->getColumn('status')), 'qui garde les deux lignes annulées');

		$this->assertEquals([], $lines(DateEnrollmentLib::getUpcomingByUser($eUserA)), 'A n\'a plus aucune inscription');

		// Une date finie sort de la liste.
		$this->setClock($this->day(11).' 12:00:00');
		$this->assertEquals([], $lines(DateEnrollmentLib::getUpcomingByUser($eUserB)), 'la date de B est finie');

	}

	/**
	 * Le titre d'une inscription de Mes formations mène où la personne la retrouve. Une demande mène à
	 * la page de l'inscription par son jeton, ou à celle de la date quand elle vient du panneau du
	 * membre, qui n'en pose pas. Une place confirmée mène à la fiche, tant que la formation est
	 * publiée.
	 */
	public function testMineUrl(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$structureTutorial = NULL;
		$this->setConfirm(TRUE);

		$eDate = $this->seedDate(NULL);
		$eCourse = $eDate['course'];

		[$eUserPanel, $eUserPublic] = [$this->createPerson(), $this->createPerson()];

		$this->enroll($eUserPanel, $eDate);
		$this->enrollPublic($eUserPublic, $eDate);

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$token = $this->getLine($eDate, $eUserPublic)['token'];

		$this->assertEquals([DateEnrollment::REQUESTED, DateEnrollment::REQUESTED], $this->getStatuses($eDate, [$eUserPanel, $eUserPublic]), 'décor : deux demandes');
		$this->assertEquals(NULL, $this->getLine($eDate, $eUserPanel)['token'], 'décor : le panneau ne pose pas de jeton');

		$this->assertEquals([DatePublicUi::urlDate($eCommunity, $eDate)], $this->getMineUrls($eUserPanel), 'demande sans jeton : la page de la date');
		$this->assertEquals([DatePublicUi::urlEnrollment($eCommunity, $token)], $this->getMineUrls($eUserPublic), 'demande à jeton : la page de l\'inscription, et le jeton de la personne seule');

		DateEnrollmentLib::confirm($this->getLine($eDate, $eUserPublic));

		$this->assertEquals([CourseUi::url($eCourse)], $this->getMineUrls($eUserPublic), 'place confirmée : la fiche');

		$eCourseDraft = CourseLib::getById($eCourse['id']);
		$eCourseDraft['status'] = Course::DRAFT;
		CourseLib::update($eCourseDraft, ['status']);

		$this->assertEquals([DatePublicUi::urlEnrollment($eCommunity, $token)], $this->getMineUrls($eUserPublic), 'formation dépubliée : la page de l\'inscription');

		LearningSetting::$structureTutorial = self::COMMUNITY_NETWORK;

		$this->assertEquals([CourseUi::url($eCourse)], $this->getMineUrls($eUserPanel), 'réseau des tutoriels, sans page publique : la fiche');

	}

	/**
	 * Annuler depuis Mes formations redessine les inscriptions de qui annule : personne d'autre, pas
	 * même l'équipe du réseau, n'en reçoit la liste ni ses jetons.
	 */
	public function testMineOther(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDateFirst = $this->seedDate(NULL);
		$eDateSecond = $this->createDate($eDateFirst['course'], NULL);
		$eUser = $this->createPerson();

		$this->enrollPublic($eUser, $eDateFirst);
		$this->enrollPublic($eUser, $eDateSecond);

		$statuses = [$this->getLine($eDateFirst, $eUser)['status'], $this->getLine($eDateSecond, $eUser)['status']];

		try {
			$result = $this->cancelAs($this->eUserAdmin, $this->getLine($eDateFirst, $eUser), 'mine', $data);
		} catch(\Exception | \Error $e) {
			$result = [get_class($e), NULL];
		}

		$this->assertTrue($result[0] !== \ViewAction::class, 'l\'équipe ne reçoit pas la liste ('.$result[0].')');
		$this->assertEquals($statuses, [$this->getLine($eDateFirst, $eUser)['status'], $this->getLine($eDateSecond, $eUser)['status']], 'et n\'annule rien par cette route');

	}

	/** L'inscription par la page publique du réseau avec un compte, qui pose le jeton de la ligne. */
	private function enrollPublic(\user\User $eUser, Date $eDate): void {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$this->actAs($eUser);

		$fw = new \FailWatch();

		$e = DateEnrollmentLib::getPublicCreateElement($eDate, $eStructureCommunity, $eUser);
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		DateEnrollmentLib::createPublic($e);

		$this->actAs($this->eUserAdmin);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription publique refusée : '.json_encode($this->getFails($fw))));

	}

	/** Les adresses des titres de Mes formations, sur les lignes que la page prépare pour la personne. */
	private function getMineUrls(\user\User $eUser): array {

		$this->actAs($eUser);
		$data = $this->executeView('mes-formations', []);
		$this->actAs($this->eUserAdmin);

		if(is_string($data)) {
			throw new \Exception('Mes formations a levé '.$data);
		}

		$list = new DateEnrollmentUi()->getMineList($data->cDateEnrollment);
		$urls = array_values($data->cDateEnrollment->makeArray(fn(DateEnrollment $eDateEnrollment) => DateEnrollmentUi::urlMine($eDateEnrollment)));

		return array_filter($urls, fn(?string $url) => ($url !== NULL and str_contains($list, 'href="'.$url.'"')));

	}

}
?>
