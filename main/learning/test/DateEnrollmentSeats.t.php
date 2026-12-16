<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les places finançables et la liste d'attente d'une date : ce que devient l'inscription qui arrive,
 * ce que refuse la dernière place, et ce que l'équipe peut encore changer.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentSeats
 */
class DateEnrollmentSeatsTest extends LearningDateFixtureTest {

	private Course $eCourse;

	/**
	 * Seul un réseau qui donne les places libérées d'office fait avancer sa file à l'annulation
	 * (`DateEnrollmentLib::cancel()`).
	 */
	private function promoteOnCancel(): void {
		$this->setAdvanceWaiting(TRUE);
	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		$this->eCourse = $this->seed(Course::REMOTE);

		return TRUE;

	}

	/**
	 * Une date réglée pour le cas. Hors de `build()` : il vérifierait que les financeurs sont des
	 * valeurs de l'enum et que `seatsVivea` ne dépasse pas `seats`, ce que ces valeurs écrites
	 * respectent ; le formulaire n'est pas ce que ces cas éprouvent, `testAboveSeats()` le tient.
	 */
	private function createSeats(?int $seats, ?int $seatsVivea, bool $waitingList, bool $vivea = TRUE): Date {

		$eDate = $this->createDate($this->eCourse, 5);

		Date::model()->update($eDate, [
			'priceCustom' => TRUE,
			'funding' => $vivea ? new \Set(Course::VIVEA) : NULL,
			'seats' => $seats,
			'seatsVivea' => $seatsVivea,
			'waitingList' => $waitingList,
		]);

		return DateLib::getById($eDate['id']);

	}

	private function getCounted(Date $eDate): Date {

		$eDate = DateLib::getById($eDate['id']);

		DateEnrollmentLib::fillCounts(new \Collection([$eDate]));

		return $eDate;

	}

	private function buildLine(Date $eDate, ?string $vivea): DateEnrollment {

		$e = DateEnrollmentLib::getCreateElement($eDate, $this->createPerson());
		$e['structure'] = new \structure\Structure();
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();
		$e['vivea'] = $vivea;

		return $e;

	}

	private function buildPublicLine(Date $eDate, ?string $vivea, string $email): DateEnrollment {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e = DateEnrollmentLib::getPublicCreateElement($eDate, $eStructureCommunity, new \user\User());
		$e['firstName'] = 'Zztest';
		$e['lastName'] = 'Public';
		$e['email'] = $email;
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();
		$e['vivea'] = $vivea;

		return $e;

	}

	/**
	 * Une ligne à l'état voulu. Hors de `build()` : elle pose d'un coup l'état d'une personne déjà
	 * passée par les étapes, sans les questions du formulaire, que ce fichier n'éprouve pas.
	 */
	private function createLine(Date $eDate, string $vivea, string $status = DateEnrollment::CONFIRMED): DateEnrollment {

		$e = $this->buildLine($eDate, NULL);

		DateEnrollmentLib::create($e);

		$e = DateEnrollmentLib::getByDateAndUser($eDate, $e['user']);

		DateEnrollment::model()->update($e, ['vivea' => $vivea, 'status' => $status]);

		return $this->getLine($e['id']);

	}

	private function fillDate(Date $eDate, int $farmer, int $public): void {

		for($i = 0; $i < $farmer; $i++) {
			$this->createLine($eDate, DateEnrollment::FARMER);
		}

		for($i = 0; $i < $public; $i++) {
			$this->createLine($eDate, DateEnrollment::PUBLIC);
		}

	}

	/**
	 * Au-delà des places, une place de plus que la date n'en compte, jamais sur une date sans limite.
	 */
	public function testOverbooked(): void {

		$this->assertFalse(new Date(['seats' => NULL, 'taken' => 40])->isOverbooked(), 'sans limite de places, jamais au-delà');
		$this->assertFalse(new Date(['seats' => 12, 'taken' => 12])->isOverbooked(), 'pleine, pas au-delà');
		$this->assertTrue(new Date(['seats' => 12, 'taken' => 13])->isOverbooked(), 'une place de plus, au-delà');

	}

	/**
	 * Le compte exact de la matrice : places, finançables, liste, pris finançables, pris non
	 * finançables, statut posté, puis l'état rendu ou le refus.
	 */
	public function testNewEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cases = [
			'il reste des finançables' => [20, 2, FALSE, 1, 0, DateEnrollment::FARMER, DateEnrollment::REQUESTED],
			'finançables prises, finançable, sans liste' => [20, 2, FALSE, 2, 0, DateEnrollment::FARMER, 'vivea.full'],
			'finançables prises, non finançable, sans liste' => [20, 2, FALSE, 2, 0, DateEnrollment::PUBLIC, DateEnrollment::REQUESTED],
			'complète, finançable, sans liste' => [3, 2, FALSE, 2, 1, DateEnrollment::FARMER, 'full'],
			'complète, non finançable, sans liste' => [3, 2, FALSE, 2, 1, DateEnrollment::PUBLIC, 'full'],
			'finançables libres, complète, sans liste' => [2, NULL, FALSE, 1, 1, DateEnrollment::PUBLIC, 'full'],
			'il reste des finançables, avec liste' => [20, 2, TRUE, 1, 0, DateEnrollment::FARMER, DateEnrollment::REQUESTED],
			'finançables prises, finançable, avec liste' => [20, 2, TRUE, 2, 0, DateEnrollment::FARMER, DateEnrollment::WAITING],
			'finançables prises, non finançable, avec liste' => [20, 2, TRUE, 2, 0, DateEnrollment::PUBLIC, DateEnrollment::WAITING],
			'pleine, avec liste' => [3, 2, TRUE, 2, 1, DateEnrollment::PUBLIC, DateEnrollment::WAITING],
			'sans limite totale, finançables prises, avec liste' => [NULL, 2, TRUE, 2, 0, DateEnrollment::PUBLIC, DateEnrollment::WAITING],
			'sans limite totale, finançables prises, sans liste' => [NULL, 2, FALSE, 2, 0, DateEnrollment::FARMER, 'vivea.full'],
			'sans limite, non finançable' => [NULL, NULL, FALSE, 0, 3, DateEnrollment::PUBLIC, DateEnrollment::REQUESTED],
			'limite finançable sous le compte' => [20, 1, FALSE, 3, 0, DateEnrollment::FARMER, 'vivea.full'],
		];

		foreach($cases as $name => [$seats, $seatsVivea, $waitingList, $farmer, $public, $vivea, $expected]) {

			$eDate = $this->createSeats($seats, $seatsVivea, $waitingList);
			$this->fillDate($eDate, $farmer, $public);

			$e = $this->buildLine($this->getCounted($eDate), $vivea);

			$fw = new \FailWatch();
			DateEnrollmentLib::create($e);

			if(in_array($expected, ['full', 'vivea.full'], TRUE)) {
				$this->assertTrue($fw->has('DateEnrollment::'.$expected), $name);
				$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $e['user'])->empty(), $name.', rien n\'est écrit');
			} else {
				$this->assertTrue($fw->ok(), $name);
				$this->assertEquals($expected, DateEnrollmentLib::getByDateAndUser($eDate, $e['user'])['status'], $name);
			}

		}

	}

	/**
	 * Sans VIVEA, les deux réglages ne se lisent pas : la liste existe toujours, quelle que soit la
	 * valeur restée en base après que VIVEA a été retiré des financeurs.
	 */
	public function testWithoutVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(2, 1, FALSE, vivea: FALSE);
		$this->fillDate($eDate, 1, 0);

		$eDateCounted = $this->getCounted($eDate);
		$this->assertFalse($eDateCounted->isViveaFull(), 'la limite finançable ne se lit pas');
		$this->assertFalse($eDateCounted->isViveaForcedPublic(), 'la question ne disparait pas');
		$this->assertFalse($eDateCounted->isWaitingForNew(), 'il reste une place');
		$this->assertEquals('open', $eDateCounted->getEnrollmentState(), 'une place libre, les inscriptions sont ouvertes');

		$this->fillDate($eDate, 0, 1);

		$eDateCounted = $this->getCounted($eDate);
		$this->assertFalse($eDateCounted->isComplete(), 'la liste existe toujours');
		$this->assertTrue($eDateCounted->isWaitingForNew(), 'la suivante attend');
		$this->assertEquals('completeWaiting', $eDateCounted->getEnrollmentState(), 'pleine, la liste d\'attente ouverte');

		$e = $this->buildLine($eDateCounted, NULL);
		DateEnrollmentLib::create($e);
		$this->assertEquals(DateEnrollment::WAITING, DateEnrollmentLib::getByDateAndUser($eDate, $e['user'])['status'], 'même chemin qu\'avant');

	}

	/**
	 * Décocher la liste laisse les lignes qui attendaient : la date n'est pas complète pour autant
	 * tant que des places restent, alors que `remaining` y vaut 0.
	 */
	public function testListUncheckedWithWaitingLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(5, NULL, TRUE);
		$this->fillDate($eDate, 1, 0);
		$this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		// Hors de `build()` : seul le réglage change, le formulaire entier n'est pas ce qui est éprouvé.
		Date::model()->update($eDate, ['waitingList' => FALSE]);

		$eDateCounted = $this->getCounted($eDate);

		$this->assertEquals(0, $eDateCounted['remaining'], 'le compte des restantes est à 0');
		$this->assertFalse($eDateCounted->isComplete(), 'pas complète');
		$this->assertFalse($eDateCounted->isWaitingForNew(), 'plus personne ne va sur une liste retirée');
		$this->assertEquals('open', $eDateCounted->getEnrollmentState(), 'des places restent, les inscriptions sont ouvertes');

	}

	/**
	 * Sans limite totale, `remaining` reste NULL : une ligne en attente passe quand même avant la
	 * suivante, une fois la finançable partie.
	 */
	public function testNoTotalLimitWithWaitingLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(NULL, 1, TRUE);
		$eLineFirst = $this->createLine($eDate, DateEnrollment::FARMER);
		$eLineWaiting = $this->createLine($eDate, DateEnrollment::FARMER, DateEnrollment::WAITING);

		$eDateCounted = $this->getCounted($eDate);
		$this->assertTrue($eDateCounted->isViveaFull(), 'la seule finançable est prise');
		$this->assertTrue($eDateCounted->isWaitingForNew(), 'la suivante attend');
		$this->assertEquals('waiting', $eDateCounted->getEnrollmentState(), 'sans limite totale, la liste d\'attente ouverte sans être pleine');

		$this->promoteOnCancel();

		DateEnrollmentLib::cancel($eLineFirst, DateEnrollment::COMMUNITY);

		$this->assertTrue($this->getLine($eLineWaiting['id'])['status'] !== DateEnrollment::WAITING, 'la place revient à la file');

		$this->createLine($eDate, DateEnrollment::FARMER, DateEnrollment::WAITING);

		$this->assertTrue($this->getCounted($eDate)->isWaitingForNew(), 'une ligne attend encore');

	}

	/**
	 * Une date pleine sans liste d'attente est complète, et le reste quand la pause ou le délai
	 * passent devant (`Date::getEnrollmentState()`).
	 */
	public function testCompleteState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(2, NULL, FALSE);
		$this->fillDate($eDate, 1, 1);

		$eDateCounted = $this->getCounted($eDate);
		$this->assertTrue($eDateCounted->isComplete(), 'décor : pleine, sans liste');
		$this->assertEquals('complete', $eDateCounted->getEnrollmentState(), 'complète');

		$eDateCounted['enrollmentPaused'] = TRUE;
		$this->assertEquals('paused', $eDateCounted->getEnrollmentState(), 'la pause passe devant les places');

	}

	/**
	 * Le verrou décide : deux éléments préparés sur le même compte, le second est refusé.
	 */
	public function testLastSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(2, NULL, FALSE);
		$this->fillDate($eDate, 1, 0);

		$eDateEnrollmentFirst = $this->buildLine($this->getCounted($eDate), DateEnrollment::PUBLIC);
		$eDateEnrollmentSecond = $this->buildLine($this->getCounted($eDate), DateEnrollment::PUBLIC);

		DateEnrollmentLib::create($eDateEnrollmentFirst);

		$fw = new \FailWatch();
		DateEnrollmentLib::create($eDateEnrollmentSecond);

		$this->assertTrue($fw->has('DateEnrollment::full'), 'le second n\'a plus de place');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eDateEnrollmentSecond['user'])->empty(), 'rien n\'est écrit');

		$eDatePublic = $this->createSeats(2, NULL, FALSE);
		$this->fillDate($eDatePublic, 1, 0);

		$eDateEnrollmentFirst = $this->buildPublicLine($this->getCounted($eDatePublic), DateEnrollment::PUBLIC, 'zztest-seats-1@example.org');
		$eDateEnrollmentSecond = $this->buildPublicLine($this->getCounted($eDatePublic), DateEnrollment::PUBLIC, 'zztest-seats-2@example.org');

		DateEnrollmentLib::createPublic($eDateEnrollmentFirst);

		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentSecond);

		$this->assertTrue($fw->has('DateEnrollment::full'), 'même refus sur la page publique');

	}

	public function testCompleteRefusesThePanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le panneau ne s'ouvre qu'à qui lit la fiche, ce que le catalogue public donne sans date confirmée.
		$this->eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($this->eCourse);

		$eDate = $this->createSeats(1, NULL, FALSE);
		$this->fillDate($eDate, 1, 0);

		$this->actAs($this->createPerson());

		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::full'], $this->executePage('learning/dateEnrollment:create', ['date' => $eDate['id']], 'GET'), 'en panneau');

	}

	public function testOpenFarmer(): void {

		$open = fn(?string $status, ?string $vivea) => new DateEnrollment(['status' => $status, 'vivea' => $vivea])->isOpenFarmer();

		$this->assertTrue($open(DateEnrollment::WAITING, DateEnrollment::FARMER), 'en attente, finançable');
		$this->assertTrue($open(DateEnrollment::REQUESTED, DateEnrollment::FARMER), 'demandée, finançable');
		$this->assertFalse($open(DateEnrollment::WAITING, DateEnrollment::PUBLIC), 'en attente, non finançable');
		$this->assertFalse($open(DateEnrollment::CANCELED, DateEnrollment::FARMER), 'annulée');
		$this->assertFalse($open(NULL, NULL), 'pas de ligne');

	}

	/**
	 * L'équipe baisse la limite pendant que l'écran est ouvert : c'est la valeur relue sous le verrou
	 * qui compte, pas celle de la date chargée.
	 */
	public function testLimitsAreReadUnderTheLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, 5, FALSE);
		$this->fillDate($eDate, 1, 0);

		$e = $this->buildLine($this->getCounted($eDate), DateEnrollment::FARMER);

		// Hors de `build()` : le cas pose l'autre écriture, celle d'une seconde connexion.
		Date::model()->update($eDate, ['seatsVivea' => 1]);

		$fw = new \FailWatch();
		DateEnrollmentLib::create($e);

		$this->assertTrue($fw->has('DateEnrollment::vivea.full'), 'la limite relue refuse');

	}

	/**
	 * Une adresse déjà inscrite reçoit le même refus qu'une autre : la réponse ne dit pas si elle
	 * l'est.
	 */
	public function testCompleteDoesNotTellAnAddressIsEnrolled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(1, NULL, FALSE);
		$this->enrollPublicConfirmed($eDate, 'zztest-seats-known@example.org');

		$eDateEnrollmentKnown = $this->buildPublicLine($this->getCounted($eDate), DateEnrollment::PUBLIC, 'zztest-seats-known@example.org');
		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentKnown);
		$this->assertTrue($fw->has('DateEnrollment::full'), 'adresse inscrite');

		$eDateEnrollmentUnknown = $this->buildPublicLine($this->getCounted($eDate), DateEnrollment::PUBLIC, 'zztest-seats-unknown@example.org');
		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentUnknown);
		$this->assertTrue($fw->has('DateEnrollment::full'), 'adresse inconnue');

		$eDateVivea = $this->createSeats(5, 1, FALSE);
		$this->enrollPublicConfirmed($eDateVivea, 'zztest-seats-known@example.org');

		// Hors de `build()` : le statut de la ligne est le décor, le cas éprouve le refus qui suit.
		DateEnrollment::model()
			->whereDate($eDateVivea)
			->update(['vivea' => DateEnrollment::FARMER]);

		$eDateEnrollmentKnown = $this->buildPublicLine($this->getCounted($eDateVivea), DateEnrollment::FARMER, 'zztest-seats-known@example.org');
		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentKnown);
		$this->assertTrue($fw->has('DateEnrollment::vivea.full'), 'adresse inscrite, finançable');

		$eDateEnrollmentUnknown = $this->buildPublicLine($this->getCounted($eDateVivea), DateEnrollment::FARMER, 'zztest-seats-unknown@example.org');
		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentUnknown);
		$this->assertTrue($fw->has('DateEnrollment::vivea.full'), 'adresse inconnue, finançable');

	}

	public function testTeamChangesStatus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, 1, FALSE);
		$this->fillDate($eDate, 1, 0);

		$eLinePublic = $this->createLine($eDate, DateEnrollment::PUBLIC);

		$eLine = $this->getLine($eLinePublic['id']);
		$this->assertTrue($eLine->acceptUpdateVivea(), 'le panneau s\'ouvre sur une personne non finançable');

		$eLine['vivea'] = DateEnrollment::FARMER;

		$fw = new \FailWatch();
		DateEnrollmentLib::updateVivea($eLine, DateEnrollmentLib::getPropertiesVivea()($eLine));
		$this->assertTrue($fw->has('DateEnrollment::vivea.fullTeam'), 'le retour en finançable se refuse à plein');
		$this->assertEquals(DateEnrollment::PUBLIC, $this->getLine($eLinePublic['id'])['vivea'], 'rien n\'est écrit');

		$eLineWaiting = $this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		$eLine = $this->getLine($eLineWaiting['id']);
		$eLine['vivea'] = DateEnrollment::FARMER;

		$fw = new \FailWatch();
		DateEnrollmentLib::updateVivea($eLine, DateEnrollmentLib::getPropertiesVivea()($eLine));
		$this->assertTrue($fw->ok(), 'une ligne en attente ne tient pas de place');
		$this->assertEquals(DateEnrollment::FARMER, $this->getLine($eLineWaiting['id'])['vivea'], 'écrit');

	}

	public function testTeamOnACanceledLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, NULL, FALSE);

		$eLine = $this->createLine($eDate, DateEnrollment::FARMER);

		$eLineOpened = $this->getLine($eLine['id']);

		DateEnrollmentLib::cancel($eLine, DateEnrollment::COMMUNITY);

		$eLineOpened['viveaBlock'] = DateEnrollment::ATTESTATION;

		$fw = new \FailWatch();
		DateEnrollmentLib::updateVivea($eLineOpened, ['viveaBlock']);

		$this->assertTrue($fw->has('DateEnrollment::changed'), 'la ligne a changé depuis l\'ouverture du panneau');
		$this->assertEquals(NULL, $this->getLine($eLine['id'])['viveaBlock'], 'rien n\'est écrit');

	}

	/**
	 * Le statut changé depuis que l'écran a chargé la ligne : c'est celui relu sous le verrou qui
	 * compte au plafond.
	 */
	public function testGiveSeatReadsTheStatusUnderTheLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, 1, TRUE);
		$this->fillDate($eDate, 1, 0);

		$eLine = $this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		$eLineOpened = $this->getLine($eLine['id']);

		// Hors de `build()` : le cas pose l'autre écriture, celle d'une seconde connexion.
		DateEnrollment::model()->update($eLine, ['vivea' => DateEnrollment::FARMER]);

		$fw = new \FailWatch();
		DateEnrollmentLib::giveSeat($eLineOpened);

		$this->assertTrue($fw->has('DateEnrollment::noSeatVivea'), 'le plafond voit le statut relu');

	}

	public function testTeamMovesToPublic(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, 1, FALSE);
		$eLineFarmer = $this->createLine($eDate, DateEnrollment::FARMER);

		// Hors de `build()` : le blocage et les réponses sont le décor, posés ensemble pour le cas.
		DateEnrollment::model()->update($eLineFarmer, [
			'viveaBlock' => DateEnrollment::ATTESTATION,
			'viveaCapped' => TRUE,
			'viveaAlready' => TRUE,
			'viveaChanged' => FALSE,
		]);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', [
			'id' => (string)$eLineFarmer['id'],
			'vivea' => DateEnrollment::PUBLIC,
			'viveaBlock' => DateEnrollment::ATTESTATION,
			'viveaCapped' => '1',
		]), 'l\'équipe enregistre');

		$eLine = $this->getLine($eLineFarmer['id']);

		$this->assertEquals(
			[DateEnrollment::PUBLIC, NULL, FALSE, NULL, NULL],
			[$eLine['vivea'], $eLine['viveaBlock'], $eLine['viveaCapped'], $eLine['viveaAlready'], $eLine['viveaChanged']],
			'en non finançable, le suivi tombe'
		);

		$this->assertFalse($this->getCounted($eDate)->isViveaFull(), 'la place finançable se libère');

	}

	/**
	 * VIVEA retiré de la date, un blocage posé se lève encore, sans statut à poster.
	 */
	public function testBlockLiftsWithoutVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, NULL, FALSE, vivea: FALSE);
		$eLineStale = $this->createLine($eDate, DateEnrollment::PUBLIC);

		// Hors de `build()` : `acceptUpdateVivea()` refuse ce blocage sur le formulaire, et c'est cette
		// ligne que le cas éprouve.
		DateEnrollment::model()->update($eLineStale, ['viveaBlock' => DateEnrollment::ATTESTATION]);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', [
			'id' => (string)$eLineStale['id'],
			'viveaBlock' => '',
		]), 'l\'équipe lève');

		$this->assertEquals(NULL, $this->getLine($eLineStale['id'])['viveaBlock'], 'levé');

	}

	public function testGiveSeat(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, 1, TRUE);
		$this->fillDate($eDate, 1, 0);

		$eLineFarmer = $this->createLine($eDate, DateEnrollment::FARMER, DateEnrollment::WAITING);
		$eLinePublic = $this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		$fw = new \FailWatch();
		DateEnrollmentLib::giveSeat($eLineFarmer);
		$this->assertTrue($fw->has('DateEnrollment::noSeatVivea'), 'plus de place finançable à donner');
		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eLineFarmer['id'])['status'], 'elle attend toujours');

		$fw = new \FailWatch();
		DateEnrollmentLib::giveSeat($eLinePublic);
		$this->assertTrue($fw->ok(), 'une place non finançable se donne');
		$this->assertTrue($this->getLine($eLinePublic['id'])['status'] !== DateEnrollment::WAITING, 'elle passe');

	}

	/**
	 * Une place en attente ne paie pas (`DateEnrollment::acceptPay()`) ; la place que l'équipe lui donne
	 * retrouve son lien, posé par `giveSeat()` avec le jeton de sa page.
	 */
	public function testGivenSeatPays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(20, NULL, TRUE, vivea: FALSE);

		$eLine = $this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		// Hors de `build()` : le prix d'une place en attente ne se pose pas au formulaire de l'équipe,
		// il vient de la page publique (`getPriceForNew()`), que ce cas n'éprouve pas.
		DateEnrollment::model()->update($eLine, ['price' => 30.0]);

		$eLine = $this->getLine($eLine['id']);

		$this->assertTrue($eLine->isDue(), 'en attente, le prix est posé et non payé');
		$this->assertFalse($eLine->acceptPay(), 'mais la place en attente ne se paie pas');

		$fw = new \FailWatch();
		DateEnrollmentLib::giveSeat($eLine);
		$this->assertTrue($fw->ok(), 'l\'équipe donne la place');

		$eLine = $this->getLine($eLine['id']);

		$this->assertEquals(DateEnrollment::CONFIRMED, $eLine['status'], 'la place est confirmée');
		$this->assertTrue($eLine['token'] !== NULL, 'avec la page au jeton où elle se paie');
		$this->assertTrue($eLine['paymentMailedAt'] !== NULL, 'son lien de paiement part avec la place');
		$this->assertTrue($eLine->acceptPay(), 'et la place se paie');

	}

	/**
	 * Une annulation libère une place non finançable : la première finançable de la file reste, la
	 * suivante non finançable passe.
	 */
	public function testAdvanceSkipsAFarmerAtTheCeiling(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(3, 1, TRUE);
		$this->fillDate($eDate, 1, 1);

		$eLineCanceled = $this->createLine($eDate, DateEnrollment::PUBLIC);
		$eLineFarmer = $this->createLine($eDate, DateEnrollment::FARMER, DateEnrollment::WAITING);
		$eLinePublic = $this->createLine($eDate, DateEnrollment::PUBLIC, DateEnrollment::WAITING);

		$this->promoteOnCancel();

		DateEnrollmentLib::cancel($eLineCanceled, DateEnrollment::COMMUNITY);

		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eLineFarmer['id'])['status'], 'la finançable au plafond reste');
		$this->assertTrue($this->getLine($eLinePublic['id'])['status'] !== DateEnrollment::WAITING, 'la suivante passe');

	}

	/**
	 * Un compte créé rattache sa ligne sans compte : deux lignes n'en font plus qu'une, le compte
	 * finançable baisse et ne dépasse jamais la limite. Sans refus possible ici : la personne tient
	 * déjà sa place.
	 */
	public function testAttachByUserOnlyLowersTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(5, 2, FALSE);
		$eUser = $this->createPerson();

		$eLineAccount = $this->buildLine($eDate, DateEnrollment::FARMER);
		$eLineAccount['user'] = $eUser;
		DateEnrollmentLib::create($eLineAccount);

		$eLinePublic = $this->buildPublicLine($this->getCounted($eDate), DateEnrollment::FARMER, $eUser['email']);
		DateEnrollmentLib::createPublic($eLinePublic);

		$this->assertEquals(2, $this->getCounted($eDate)['takenVivea'], 'deux lignes finançables avant');

		DateEnrollmentLib::attachByUser($eUser);

		$this->assertEquals(1, $this->getCounted($eDate)['takenVivea'], 'une seule après');

	}

	public function testAboveSeats(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createSeats(10, NULL, FALSE);

		$build = function(?int $seats, string $seatsVivea) use($eDate): array {

			$eDateBuilt = new Date(['id' => $eDate['id'], 'seats' => NULL, 'seatsVivea' => NULL]);

			$fw = new \FailWatch();
			$eDateBuilt->build(['seats', 'seatsVivea'], ['seats' => (string)$seats, 'seatsVivea' => $seatsVivea]);

			return array_column($fw->get(), 1);

		};

		$this->assertEquals([], $build(10, '10'), 'égal aux places');
		$this->assertEquals([], $build(NULL, '100'), 'sans limite totale');
		$this->assertEquals([], $build(10, ''), 'sans nombre');
		$this->assertTrue($build(10, '11') !== [], 'plus que les places');
		$this->assertTrue($build(10, '0') !== [], 'zéro n\'est pas une limite');

		$eDateBuilt = new Date(['id' => $eDate['id'], 'seats' => 3, 'seatsVivea' => NULL]);
		$fw = new \FailWatch();
		$eDateBuilt->build(['seats', 'seatsVivea'], ['seats' => '0', 'seatsVivea' => '5']);
		$this->assertEquals(['Date::seats.check'], array_column($fw->get(), 1), 'les places refusées disent seules l\'erreur');

	}

}
?>
