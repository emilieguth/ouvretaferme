<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La clôture des inscriptions d'une date (lot G153) : une formation datée dit jusqu'à combien de jours
 * avant le premier jour d'une date celle-ci prend de nouvelles inscriptions
 * (`Course::enrollmentEndDays`), et aucun des chemins où une inscription naît ne passe la clôture :
 * - le panneau du membre et son envoi (`create`, `doCreate`) ;
 * - la page publique du réseau, qui sert la fiche à la place du formulaire et refuse l'envoi ;
 * - l'écriture sous le verrou, `DateEnrollmentLib::create()` et `createPublic()`, pour un élément
 *   chargé avant que le délai ne change.
 *
 * L'équipe inscrit encore, avertie, et donne encore à la main une place à la liste d'attente. Une
 * place qui se libère après la clôture ne lui revient plus d'office (décidé le 2026-11-18), quelle
 * que soit la voie qui la libère : la personne qui annule, l'équipe qui annule, l'équipe qui déplace.
 * Une date finie se ferme à toute écriture, y compris celle de l'équipe.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentEndDays
 */
class DateEnrollmentEndDaysTest extends LearningDateFixtureTest {

	/**
	 * La règle de date, sur un élément monté à la main : elle ne lit que le jour du début, à toute
	 * heure du jour présent, et jamais pour une formation qui inscrit chez l'organisme.
	 */
	public function testRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$today = \Clock::date();

		foreach(['00:00:00', '23:59:59'] as $time) {

			$this->setClock($today.' '.$time);

			foreach([
				[1, 2, FALSE],
				[1, 1, FALSE],
				[1, 0, TRUE],
				[0, 1, FALSE],
				[0, 0, FALSE],
				[0, -1, TRUE],
				[3, 4, FALSE],
				[3, 3, FALSE],
				[3, 2, TRUE],
				[30, 30, FALSE],
				[30, 29, TRUE],
			] as [$days, $offset, $ended]) {
				$this->assertEquals($ended, $this->getDate($days, $offset)->isEnrollmentEnded(), 'délai de '.$days.' jours, date à J+'.$offset.', à '.$time);
			}

			$this->assertTrue($this->getDate(0, -1)->isEnrollmentEnded(), 'une date commencée hier, même sur trois jours, est close à '.$time);
			$this->assertFalse($this->getDate(1, 1, externalOnly: TRUE)->isEnrollmentEnded(), 'une formation qui inscrit chez l\'organisme garde ses délais, à '.$time);

		}

		foreach([[0, $this->day(2)], [1, $this->day(1)], [3, $this->day(-1)]] as [$days, $lastDay]) {
			$this->assertEquals($lastDay, $this->getDate($days, 2)->getEnrollmentLastDay(), 'délai de '.$days.' jours, date à J+2 : le dernier jour où une inscription passe');
		}

	}

	/**
	 * Le dernier instant où une inscription passe (`Date::getEnrollmentLastInstant()`), que l'aide de
	 * la clôture dit pour la prochaine date : minuit moins une seconde de son dernier jour, ou la fin
	 * d'une date qui finit ce jour-là. À cet instant la date inscrit encore, une seconde plus tard
	 * elle ne le fait plus, par le délai ou par sa fin.
	 */
	public function testLastInstant(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Les jours du décor se comptent depuis l'horloge, que chaque cas déplace : elle revient à midi.
		$noon = \Clock::date().' 12:00:00';

		foreach([
			[1, 2, 1, $this->day(1).' 23:59:59', 'la veille'],
			[3, 2, 1, $this->day(-1).' 23:59:59', 'trois jours avant'],
			[30, 30, 1, $this->day(0).' 23:59:59', 'trente jours avant'],
			[0, 2, 1, $this->day(2).' 17:00:00', 'le jour même, à la fin de la date'],
			[0, 2, 3, $this->day(2).' 23:59:59', 'le jour même, sur trois jours, à la fin de son premier jour'],
		] as [$days, $offset, $length, $instant, $case]) {

			$this->setClock($noon);

			$eDate = $this->getDate($days, $offset, length: $length);

			$this->assertEquals($instant, $eDate->getEnrollmentLastInstant(), $case);

			$this->setClock($instant);
			$this->assertFalse($eDate->isEnrollmentEnded() or $eDate->isPast(), $case.', la date inscrit encore à cet instant');

			$this->setClock(date('Y-m-d H:i:s', strtotime($instant.' + 1 second')));
			$this->assertTrue($eDate->isEnrollmentEnded() or $eDate->isPast(), $case.', la date n\'inscrit plus une seconde après');

			// Le délai passé en argument rend ce que rend celui de la formation.
			$this->assertEquals($eDate->isEnrollmentEnded(), $eDate->isEnrollmentEnded($days), $case.', le délai en argument');

		}

		// Un délai passé en argument remplace celui de la formation, pour chaque valeur de la liste du panneau.
		$this->setClock($noon);

		$eDate = $this->getDate(3, 2);

		$this->assertEquals([$this->day(1), $this->day(1).' 23:59:59'], [$eDate->getEnrollmentLastDay(1), $eDate->getEnrollmentLastInstant(1)], 'la veille au lieu de trois jours avant');
		$this->assertEquals($this->day(2).' 17:00:00', $eDate->getEnrollmentLastInstant(0), 'le jour même au lieu de trois jours avant');
		$this->assertEquals([$this->day(-1), $this->day(-1).' 23:59:59'], [$eDate->getEnrollmentLastDay(), $eDate->getEnrollmentLastInstant()], 'sans argument, le délai de la formation');
		$this->assertEquals([TRUE, FALSE, FALSE], [$eDate->isEnrollmentEnded(), $eDate->isEnrollmentEnded(1), $eDate->isEnrollmentEnded(0)], 'close par trois jours avant, ouverte la veille et le jour même');

	}

	/**
	 * La prochaine date que les pages de la clôture posent sur la formation (`eDateNext`) : la
	 * première à venir, une date vide sans date à venir.
	 */
	public function testDateNext(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		// L'onglet d'abord : les deux pages peuvent lire la même instance de la formation, que le panneau aurait déjà remplie.
		$this->assertTrue($this->getDateNext($eCourse, 'formation/'.$eCourse['id'].'/edition')->empty(), 'sans date, l\'onglet Organisation n\'en reçoit aucune');
		$this->assertTrue($this->getDateNext($eCourse)->empty(), 'sans date, le panneau non plus');

		$this->createDate($eCourse, 20);
		$eDateNext = $this->createDate($eCourse, 5);
		$this->createDate($eCourse, -3);

		$this->assertTrue($eDateNext->is($this->getDateNext($eCourse, 'formation/'.$eCourse['id'].'/edition')), 'l\'onglet Organisation reçoit la première date à venir, une date passée écartée');
		$this->assertTrue($eDateNext->is($this->getDateNext($eCourse)), 'le panneau de l\'inscription la reçoit');

	}

	/**
	 * Le panneau du membre et son envoi, sur une date du jour close par le délai d'un jour, puis sur
	 * celle du lendemain, qui inscrit encore. L'horloge se fige avant le début de la date du jour,
	 * pour que ce soit le délai, et non sa fin, qui la ferme.
	 */
	public function testMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(\Clock::date().' 08:00:00');

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		// Le panneau ne s'ouvre qu'à qui lit la formation : retenue au catalogue public, elle se lit
		// sans date confirmée.
		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		$this->assertEquals(1, $this->getCourse($eCourse['id'])['enrollmentEndDays'], 'une formation neuve inscrit jusqu\'à la veille');

		$eDateEnded = $this->createDate($eCourse, 0);
		$eDateOpen = $this->createDate($eCourse, 1);

		$eUser = $this->createPerson();

		$this->actAs($eUser);
		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::ended'], $this->executePage('learning/dateEnrollment:create', ['date' => (string)$eDateEnded['id']], 'GET'), 'le jour même, le panneau refuse');
		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::ended'], $this->executePage('learning/dateEnrollment:doCreate', $this->getMemberInput($eDateEnded)), 'le jour même, le POST forgé refuse');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreate', $this->getMemberInput($eDateOpen)), 'la veille, l\'inscription s\'envoie');
		$this->actAs($this->eUserAdmin);

		$this->assertFalse($this->prepareMember($eDateEnded, $this->createPerson())->acceptCreate(), 'la date close refuse une inscription');
		$this->assertTrue($this->prepareMember($eDateOpen, $this->createPerson())->acceptCreate(), 'la date ouverte en accepte une');

		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDateEnded, $eUser)->empty(), 'aucune ligne sur la date close');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDateOpen, $eUser)->isOpen(), 'la ligne de la date ouverte est écrite');

	}

	/**
	 * La page publique : l'adresse du formulaire sert la fiche d'une date close, et l'envoi refuse
	 * avec le message de la clôture. L'horloge se fige comme dans `testMember()`.
	 */
	public function testPublic(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(\Clock::date().' 08:00:00');

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateEnded = $this->createDate($eCourse, 0);
		$eDateOpen = $this->createDate($eCourse, 1);

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPublicPath($eDateEnded), ['step' => 2]);
		$this->assertEquals(1, $data->step, 'la date close sert sa fiche à l\'adresse du formulaire');

		$data = $this->executeView($this->getPublicPath($eDateOpen), ['step' => 2]);
		$this->assertEquals(2, $data->step, 'la date ouverte sert le formulaire');

		$email = 'zztest.cloture-publique@example.org';

		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::ended'], $this->executePage($this->getPublicPath($eDateEnded).'/:doCreate', $this->getPublicInput($email)), 'l\'envoi sur la date close refuse');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($this->getLineByEmail($eDateEnded, $email)->empty(), 'aucune ligne publique écrite');

		$this->assertTrue($this->preparePublic($eDateOpen, 'zztest.cloture-ouverte@example.org')->acceptPublicCreate(), 'la date ouverte accepte');
		$this->assertFalse($this->preparePublic($eDateEnded, 'zztest.cloture-close@example.org')->acceptPublicCreate(), 'la date close refuse');

	}

	/**
	 * Les éléments chargés avant que le délai ne grandisse, écrits après : le contrôle sous le verrou
	 * relit la formation et refuse avec le message de la clôture. L'équipe, elle, inscrit encore.
	 */
	public function testLockDays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEndDays($eCourse, '0'), 'décor : le délai à 0');

		$eDate = $this->createDate($eCourse, 3);

		$eUser = $this->createPerson();
		$email = 'zztest.verrou-delai@example.org';

		$eDateEnrollment = $this->prepareMember($eDate, $eUser);
		$eDateEnrollmentPublic = $this->preparePublic($eDate, $email);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEndDays($eCourse, '5'), 'le réseau passe le délai à 5 jours');

		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentPublic);
		$this->assertEquals([['DateEnrollment::ended', NULL]], $this->getFails($fw), 'createPublic() refuse sous le verrou');

		$fw = new \FailWatch();
		DateEnrollmentLib::create($eDateEnrollment);
		$this->assertEquals([['DateEnrollment::ended', NULL]], $this->getFails($fw), 'create() refuse sous le verrou');

		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'aucune ligne du membre');
		$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), 'aucune ligne publique');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getCommunityInput($eDate, 'zztest.verrou-equipe@example.org')), 'l\'équipe inscrit encore');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.verrou-equipe@example.org')->isOpen(), 'la ligne de l\'équipe est écrite');

	}

	/**
	 * Une date du jour qui finit à 17:00 : son panneau d'équipe ouvert à 16:59 inscrit encore, et
	 * tout ce que la personne envoie à 17:01 se refuse comme fermé. Le refus de la date finie passe
	 * avant celui de la clôture, qui ne dit pas que la date est passée. L'équipe, elle, ajoute encore
	 * à 17:01 la personne venue sans s'être inscrite, sans prix ni e-mail (décidé le 2026-12-11).
	 */
	public function testLockEnd(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);
		$eDate = $this->writeSequences($eDate, [[$this->day(0).' 09:00:00', $this->day(0).' 17:00:00']]);

		$this->setClock(\Clock::date().' 16:59:00');

		$eUser = $this->createPerson();
		$email = 'zztest.verrou-fin@example.org';

		$eDateEnrollment = $this->prepareMember($eDate, $eUser);
		$eDateEnrollmentPublic = $this->preparePublic($eDate, $email);
		$eDateEnrollmentCommunity = $this->prepareCommunity($eDate, 'zztest.verrou-fin-equipe@example.org');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getCommunityInput($eDate, 'zztest.verrou-fin-avant@example.org')), 'à 16:59, l\'équipe inscrit encore');

		$this->setClock(\Clock::date().' 17:01:00');

		$fw = new \FailWatch();
		DateEnrollmentLib::createPublic($eDateEnrollmentPublic);
		$this->assertEquals([['DateEnrollment::closed', NULL]], $this->getFails($fw), 'à 17:01, createPublic() refuse comme fermée');

		$fw = new \FailWatch();
		DateEnrollmentLib::create($eDateEnrollment);
		$this->assertEquals([['DateEnrollment::closed', NULL]], $this->getFails($fw), 'à 17:01, create() refuse comme fermée');

		$fw = new \FailWatch();
		DateEnrollmentLib::createByCommunity($eDateEnrollmentCommunity);
		$this->assertTrue($fw->ok(), 'à 17:01, createByCommunity() ajoute encore');

		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'aucune ligne du membre');
		$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), 'aucune ligne publique');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.verrou-fin-equipe@example.org')->isOpen(), 'la ligne de l\'équipe est écrite');

	}

	/**
	 * Le délai 0, « le jour de la formation » : une date du jour qui a commencé à 09:00 prend encore
	 * une inscription à 16:59, puis sa fin la ferme à 17:01. Une date de deux jours, elle, est close
	 * par le délai dès son second jour, sans être finie.
	 */
	public function testSameDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEndDays($eCourse, '0'), 'décor : le délai à 0');

		$today = \Clock::date();
		$tomorrow = $this->day(1);

		$eDate = $this->createDate($eCourse, 5);
		$eDate = $this->writeSequences($eDate, [[$today.' 09:00:00', $today.' 17:00:00']]);

		$this->setClock($today.' 16:59:00');

		$this->assertFalse($eDate->isEnrollmentEnded(), 'délai 0, à 16:59 le jour même, la date n\'est pas close');

		$eUser = $this->createPerson();

		$fw = new \FailWatch();
		DateEnrollmentLib::create($this->prepareMember($eDate, $eUser));
		$this->assertEquals([], $this->getFails($fw), 'délai 0, à 16:59 le jour même, l\'inscription s\'écrit');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->isOpen(), 'la ligne du jour même est écrite');

		$eUserLate = $this->createPerson();
		$eDateEnrollmentLate = $this->prepareMember($eDate, $eUserLate);

		$this->setClock($today.' 17:01:00');

		$fw = new \FailWatch();
		DateEnrollmentLib::create($eDateEnrollmentLate);
		$this->assertEquals([['DateEnrollment::closed', NULL]], $this->getFails($fw), 'délai 0, à 17:01 la date finie refuse');

		$eDateLong = $this->extendDate($this->createDate($eCourse, 0), 1);

		$this->setClock($tomorrow.' 10:00:00');

		$eDateLong = DateLib::getById($eDateLong['id']);

		$this->assertFalse($eDateLong->isPast(), 'décor : la date de deux jours n\'est pas finie le second jour');
		$this->assertTrue($eDateLong->isEnrollmentEnded(), 'délai 0, la date de deux jours est close dès son second jour');

		$fw = new \FailWatch();
		DateEnrollmentLib::create($this->prepareMember($eDateLong, $this->createPerson()));
		$this->assertEquals([['DateEnrollment::ended', NULL]], $this->getFails($fw), 'délai 0, le second jour refuse avec le message de la clôture');

	}

	/**
	 * Sur une date close, l'équipe est avertie et inscrit, donne une place libérée à la liste
	 * d'attente et déplace une ligne ; une annulation ne fait plus avancer la file, même sur un réseau
	 * qui donne les places libérées automatiquement. L'horloge se fige comme dans `testMember()`.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(\Clock::date().' 08:00:00');

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->customizeDate($this->createDate($eCourse, 5), ['seats' => 1, 'waitingList' => TRUE]);
		$eDateOther = $this->createDate($eCourse, 10);

		[$eUserA, $eUserB, $eUserC, $eUserD] = [$this->createPerson(), $this->createPerson(), $this->createPerson(), $this->createPerson()];

		$eDateEnrollmentA = $this->enrollConfirmed($eDate, $eUserA);

		DateEnrollmentLib::create($this->prepareMember($eDate, $eUserB));
		DateEnrollmentLib::create($this->prepareMember($eDate, $eUserC));
		DateEnrollmentLib::create($this->prepareMember($eDate, $eUserD));

		$eDateEnrollmentB = DateEnrollmentLib::getByDateAndUser($eDate, $eUserB);
		$eDateEnrollmentC = DateEnrollmentLib::getByDateAndUser($eDate, $eUserC);
		$eDateEnrollmentD = DateEnrollmentLib::getByDateAndUser($eDate, $eUserD);

		if($this->assertDecorPresent([$eDateEnrollmentB['status'], $eDateEnrollmentC['status'], $eDateEnrollmentD['status']] === [DateEnrollment::WAITING, DateEnrollment::WAITING, DateEnrollment::WAITING], 'trois lignes en liste d\'attente sur une date d\'une place') === FALSE) {
			return;
		}

		$eDate = $this->moveDate($eDate, 0);

		$this->assertTrue($eDate->isEnrollmentEnded(), 'décor : la date du jour est close');

		$eDatePaused = clone $eDate;
		$eDatePaused['enrollmentPaused'] = TRUE;
		$this->assertEquals(['ended', 'ended'], [$eDate->getEnrollmentState(), $eDatePaused->getEnrollmentState()], 'la clôture passe devant la pause, définitive quand la pause ne l\'est pas');

		$data = $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']]);
		$this->assertEquals(['ended', 'noSeat'], $data->e['date']->getEnrollAlerts(), 'le panneau de l\'équipe dit la clôture, puis la date pleine');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getCommunityInput($eDate, 'zztest.cloture-equipe@example.org')), 'l\'équipe inscrit sur la date close');

		// Une place de plus, pour que la liste d'attente ait où aller.
		$this->customizeDate($eDate, ['seats' => 3]);

		$this->assertEquals(\ReloadAction::class, $this->executePage('learning/dateEnrollment:doGiveSeat', ['id' => (string)$eDateEnrollmentB['id']])[0], 'l\'équipe donne une place à la liste d\'attente');
		$this->assertTrue($this->getLine($eDateEnrollmentB['id'])->isOpen(), 'B prend la place');

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doMove', [
			'id' => (string)$eDateEnrollmentD['id'],
			'date' => (string)$eDateOther['id'],
		]), 'l\'équipe déplace une ligne depuis la date close');

		$this->setAdvanceWaiting(TRUE);

		$this->actAs($eUserA);
		$this->executePage('learning/dateEnrollment:doCancel', ['id' => (string)$eDateEnrollmentA['id']]);
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollmentA['id'])['status'], 'A annule sa place');

		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentC['id'])['status'], 'la place de A ne va pas à C, la date est close');

	}

	/**
	 * La personne qui annule sa place sur une date close : personne n'avance. Les e-mails de
	 * `advanceWaiting()` ne partent qu'aux lignes qu'il fait avancer, une file inchangée dit donc
	 * aussi qu'aucun n'est parti.
	 */
	public function testWaitingCancelMine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertFalse($this->cancelWaitingMine(0), 'date close, B attend toujours');

	}

	/**
	 * La même annulation la veille, inscriptions ouvertes : la place revient à B.
	 */
	public function testWaitingOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertTrue($this->cancelWaitingMine(1), 'date ouverte, B prend la place');

	}

	/**
	 * L'annulation de A, postée avant la fin de la date et écrite après elle, ne donne pas la place à
	 * B : sous le délai d'un jour, la date est close par le délai et par sa fin, ce que
	 * `getClosedReason()` dit d'abord.
	 */
	public function testWaitingCancelPast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->cancelWaitingPast(1);

	}

	/**
	 * La même annulation sous le délai de 0 : la fin seule ferme la date, le délai la laissant ouverte
	 * jusqu'à minuit, et la place ne va pas plus à B.
	 */
	public function testWaitingCancelPastSameDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->cancelWaitingPast(0);

	}

	/**
	 * La fiche dit à B, qui attend sur une date close, si les places libérées lui revenaient
	 * d'office : la ligne porte le réseau de la formation. Celle de A, qui tient sa place, n'en porte
	 * aucun. Mes formations, qui dit la même chose, porte le réseau sur toutes ses lignes.
	 */
	public function testWaitingEnded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eDateEnrollmentA, $eDateEnrollmentB] = $this->seedWaiting(0);

		$cDateEnrollment = DateEnrollmentLib::getUpcomingByUser($eDateEnrollmentB['user']);
		DateEnrollmentLib::fillWaitingEnded($cDateEnrollment);

		$this->assertEquals([$this->eStructureNetwork['id'], TRUE], [
			$cDateEnrollment->first()['eCommunity']['structure']['id'],
			$cDateEnrollment->first()['eCommunity']['learningAdvanceWaiting']
		], 'B attend sur une date close : le réseau, qui donnait les places d\'office');

		$cDateEnrollment = DateEnrollmentLib::getUpcomingByUser($eDateEnrollmentA['user']);
		DateEnrollmentLib::fillWaitingEnded($cDateEnrollment);

		$this->assertTrue($cDateEnrollment->first()['eCommunity']->empty(), 'A tient sa place : aucun réseau');

	}

	/**
	 * L'équipe qui annule une place sur une date close : son panneau ne promet plus la place à la liste
	 * d'attente et dit qu'elle reste libre, et personne n'avance.
	 */
	public function testWaitingCancelByCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eDateEnrollmentA, $eDateEnrollmentB] = $this->seedWaiting(0);

		$data = $this->executeView('learning/dateEnrollment:cancelByCommunity', ['id' => $eDateEnrollmentA['id']]);
		$this->assertFalse($data->e['advancesWaiting'], 'le panneau ne donne pas la place');
		$this->assertTrue($data->e['seatStaysFree'], 'le panneau dit qu\'elle reste libre');

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCancelByCommunity', ['id' => (string)$eDateEnrollmentA['id']]), 'l\'équipe annule la place de A');

		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollmentA['id'])['status'], 'la ligne de A est annulée');
		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentB['id'])['status'], 'B attend toujours');

	}

	/**
	 * L'équipe qui déplace une ligne depuis une date close : l'aperçu ne promet plus la place, et
	 * personne n'avance sur la date quittée.
	 */
	public function testWaitingMove(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDateOther, $eDateEnrollmentA, $eDateEnrollmentB] = $this->seedWaiting(0);

		$data = $this->executeView('learning/dateEnrollment:doMovePreview', ['id' => $eDateEnrollmentA['id'], 'date' => $eDateOther['id']], 'POST');
		$this->assertFalse($data->eDateEnrollment['advancesWaiting'], 'l\'aperçu ne donne pas la place');

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doMove', [
			'id' => (string)$eDateEnrollmentA['id'],
			'date' => (string)$eDateOther['id'],
		]), 'l\'équipe déplace A');

		$this->assertTrue($this->getLine($eDateEnrollmentA['id'])->isOpen(), 'A est sur l\'autre date');
		$this->assertEquals($eDateOther['id'], $this->getLine($eDateEnrollmentA['id'])['date']['id'], 'la ligne de A a changé de date');
		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentB['id'])['status'], 'B attend toujours');

	}

	/**
	 * Le réglage, par le panneau de l'inscription : les deux bornes s'écrivent, ce qui les dépasse ou
	 * n'est pas un nombre se refuse sans rien écrire. La liste rend une option par jour, sans option vide.
	 */
	public function testSetting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		foreach(['0' => 0, '30' => 30] as $posted => $written) {
			$this->assertEquals([\ReloadAction::class, NULL], $this->updateEndDays($eCourse, $posted), $posted.' s\'envoie');
			$this->assertEquals($written, $this->getCourse($eCourse['id'])['enrollmentEndDays'], $posted.' s\'écrit');
		}

		foreach(['31', '-1', 'deux'] as $posted) {
			$this->assertEquals([\FailAction::class, 'Course::enrollmentEndDays.check'], $this->updateEndDays($eCourse, $posted), $posted.' se refuse');
			$this->assertEquals(30, $this->getCourse($eCourse['id'])['enrollmentEndDays'], $posted.', rien n\'est écrit');
		}

		$this->assertTrue(AlertUi::getError('Course::enrollmentEndDays.check') !== NULL, 'le refus a son message');

		// Un envoi sans le champ, celui d'un panneau d'avant la clôture ou d'un client qui ne la connaît
		// pas, garde la valeur : seul un 0 choisi s'écrit.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateExternal', [
			'id' => (string)$eCourse['id'],
			'externalOnly' => '0',
			'externalUrl' => '',
		]), 'sans le champ, l\'envoi passe');
		$this->assertEquals(30, $this->getCourse($eCourse['id'])['enrollmentEndDays'], 'sans le champ, la clôture reste à 30');

		$this->assertEquals([\FailAction::class, 'Course::enrollmentEndDays.check'], $this->updateEndDays($eCourse, ''), 'vide se refuse');
		$this->assertEquals(30, $this->getCourse($eCourse['id'])['enrollmentEndDays'], 'vide, rien n\'est écrit');

		$this->assertEquals([
			0 => 'Le jour de la formation',
			1 => 'La veille',
			2 => '2 jours avant',
			30 => '30 jours avant',
		], array_map(fn(int $days) => CourseUi::getEnrollmentEndDaysLabel($days), [0 => 0, 1 => 1, 2 => 2, 30 => 30]), 'le texte de chaque valeur');

		$values = CourseUi::p('enrollmentEndDays')->values;

		$this->assertEquals(range(0, 30), array_keys($values), 'la liste porte une option par jour, de 0 à 30');

	}

	/**
	 * A annule sa place sur la date de `seedWaiting()` : B avance-t-il ? La fiche peut ne plus se lire
	 * pour A une fois annulé, et la page le renvoie alors ailleurs : seul l'état des lignes compte ici.
	 */
	private function cancelWaitingMine(int $offset): bool {

		[, , $eDateEnrollmentA, $eDateEnrollmentB] = $this->seedWaiting($offset);

		$this->actAs($eDateEnrollmentA['user']);
		$this->executePage('learning/dateEnrollment:doCancel', ['id' => (string)$eDateEnrollmentA['id']]);
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollmentA['id'])['status'], 'la ligne de A est annulée, date à J+'.$offset);

		return in_array($this->getLine($eDateEnrollmentB['id'])['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE);

	}

	/**
	 * A annule sa place sur la date du jour de `seedWaiting()`, sous le délai `$days`, à 23:30, après
	 * la fin de la date. Les e-mails de `advanceWaiting()` ne partent qu'aux lignes qu'il fait avancer,
	 * une file inchangée dit donc aussi qu'aucun n'est parti.
	 */
	private function cancelWaitingPast(int $days): void {

		[$eDate, , $eDateEnrollmentA, $eDateEnrollmentB] = $this->seedWaiting(0);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEndDays($eDate['course'], (string)$days), 'décor : le délai à '.$days);

		$this->setClock($this->day(0).' 23:30:00');

		$eDateRead = DateLib::getById($eDate['id']);

		$this->assertEquals([TRUE, $days > 0], [$eDateRead->isPast(), $eDateRead->isEnrollmentEnded()], 'décor : la date est finie, close par le délai sous un délai de '.$days);
		$this->assertEquals('past', $eDateRead->getEnrollmentState(), 'passée avant close, sous un délai de '.$days);

		// Le Lib, sans la page : `acceptCancel()` refuse une date finie, l'annulation lue avant la fin
		// s'écrit après elle.
		DateEnrollmentLib::cancel($this->getLine($eDateEnrollmentA['id']), DateEnrollment::USER);

		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollmentA['id'])['status'], 'la ligne de A est annulée, délai de '.$days);
		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentB['id'])['status'], 'date finie, délai de '.$days.' : la place de A ne va pas à B');

	}

	/**
	 * Une date d'une place sur un réseau qui donne les places libérées automatiquement : A la tient,
	 * B attend, toutes deux reçues à J+5, puis la date passe à J+`$offset`, close le jour même par le
	 * délai d'un jour que reçoit une formation neuve. Une autre date de la formation, à J+10, reçoit
	 * les déplacements. L'horloge se fige à 08:00, avant le début de la date du jour, pour que ce
	 * soit le délai, et non sa fin, qui la ferme.
	 *
	 * @return array{Date, Date, DateEnrollment, DateEnrollment}
	 */
	private function seedWaiting(int $offset): array {

		$this->setClock(\Clock::date().' 08:00:00');

		$this->setAdvanceWaiting(TRUE);

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->customizeDate($this->createDate($eCourse, 5), ['seats' => 1, 'waitingList' => TRUE]);
		$eDateOther = $this->createDate($eCourse, 10);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$eDateEnrollmentA = $this->enrollConfirmed($eDate, $eUserA);

		DateEnrollmentLib::create($this->prepareMember($eDate, $eUserB));

		$eDateEnrollmentB = DateEnrollmentLib::getByDateAndUser($eDate, $eUserB);

		$this->assertEquals(DateEnrollment::WAITING, $eDateEnrollmentB['status'], 'décor : B attend');

		$eDate = $this->moveDate($eDate, $offset);

		return [$eDate, $eDateOther, $this->getLine($eDateEnrollmentA['id']), $eDateEnrollmentB];

	}

	private function getDate(int $days, int $offset, bool $externalOnly = FALSE, int $length = 1): Date {

		return new Date([
			'startAt' => $this->day($offset).' 09:00:00',
			'endAt' => $this->day($offset + $length - 1).' 17:00:00',
			'course' => new Course([
				'community' => new \structure\Structure([
					'id' => $this->eStructureNetwork['id'],
					'type' => \structure\Structure::COMMUNITY,
					'communityType' => \structure\Structure::NETWORK,
				]),
				'type' => Course::ONSITE,
				'externalOnly' => $externalOnly,
				'enrollmentEndDays' => $days,
			]),
		]);

	}

	/**
	 * Le délai posté par le panneau de l'inscription, l'inscription restant sur Ouvretaferme.
	 */
	private function updateEndDays(Course $eCourse, string $days): array {

		return $this->executePage('learning/course:doUpdateExternal', [
			'id' => (string)$eCourse['id'],
			'externalOnly' => '0',
			'externalUrl' => '',
			'enrollmentEndDays' => $days,
		]);

	}

	/**
	 * La prochaine date que pose le panneau de l'inscription, ou l'onglet Organisation de l'éditeur.
	 */
	private function getDateNext(Course $eCourse, string $page = 'learning/course:updateExternal'): Date {

		$edition = ($page !== 'learning/course:updateExternal');

		// Sans le catalogue, dont la carte pose aussi la prochaine date (`CourseLib::fillCounts()`) :
		// seule la page parle.
		$activeInitial = LearningSetting::$active;
		LearningSetting::$active = FALSE;

		try {
			$data = $this->executeView($page, $edition ? ['tab' => 'organisation'] : ['id' => (string)$eCourse['id']]);
		} finally {
			LearningSetting::$active = $activeInitial;
		}

		if(is_string($data)) {
			throw new \Exception($page.' a levé '.$data);
		}

		return $edition ? $data->eCourse['eDateNext'] : $data->e['eDateNext'];

	}

	private function getPublicPath(Date $eDate): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'].'/formations/'.$eDate['id'];
	}

	private function getMemberInput(Date $eDate): array {

		return [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL;

	}

	private function getPublicInput(string $email): array {

		return [
			'firstName' => 'Zztest',
			'lastName' => 'Public',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
		] + self::PERSONAL;

	}

	private function getCommunityInput(Date $eDate, string $email): array {

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		return [
			'date' => (string)$eDate['id'],
			'firstName' => 'Zztest',
			'lastName' => 'Equipe',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'trainee' => DateEnrollment::FARMER,
			'value' => [],
		] + self::PERSONAL;

	}

	/**
	 * Les deux éléments sont remplis sans `build()` : il aurait vérifié les engagements et l'identité
	 * postés, que `testMember()` éprouve par les pages. Ici, seul compte ce que `create()` et
	 * `createPublic()` relisent sous le verrou, et ce que `acceptPublicCreate()` juge.
	 */
	private function prepareMember(Date $eDate, \user\User $eUser): DateEnrollment {

		$e = DateEnrollmentLib::getCreateElement(DateLib::getById($eDate['id']), $eUser);
		$e['structure'] = new \structure\Structure();
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		return $e;

	}

	private function preparePublic(Date $eDate, string $email): DateEnrollment {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e = DateEnrollmentLib::getPublicCreateElement(DateLib::getById($eDate['id']), $eStructureCommunity, new \user\User());
		$e['firstName'] = 'Zztest';
		$e['lastName'] = 'Public';
		$e['email'] = $email;
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		return $e;

	}

	/**
	 * L'élément du panneau de l'équipe, construit comme son envoi le construit.
	 */
	private function prepareCommunity(Date $eDate, string $email): DateEnrollment {

		$e = $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e;

		$fw = new \FailWatch();

		$e->build(DateEnrollmentLib::getPropertiesCreateByCommunity()($e), $this->getCommunityInput($eDate, $email));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('panneau de l\'équipe refusé : '.json_encode($this->getFails($fw))));

		return $e;

	}

	private function getLineByEmail(Date $eDate, string $email): DateEnrollment {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

}
?>
