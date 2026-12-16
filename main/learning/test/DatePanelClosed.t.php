<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Où mènent les panneaux d'une date et de ses inscrits quand l'adresse qui les a ouverts se ferme :
 * la page entière et le panneau rouvert sur l'état que son geste a produit.
 *
 * Ouvert par son adresse, un panneau est la page : un `ReloadAction` le redemande à son adresse
 * (`renderRedirect()`, `framework/util/static/js/ajax.js`), et la lecture refusait alors l'état que
 * le geste venait de produire, comme « can not validate acceptCancel » après l'annulation d'une
 * place. Ce qui s'y prouve, pour l'annulation d'une place par l'équipe, l'annulation d'une date,
 * l'ouverture du quiz, l'envoi du lien de la visio et celui des attestations de présence :
 * 1. la lecture ne pose l'origine qu'en page entière, le panneau ouvert par-dessus un écran n'en
 *    poste aucune ;
 * 2. le geste qui poste l'origine mène à l'écran d'arrivée avec son succès, celui qui n'en poste pas
 *    recharge comme avant ;
 * 3. la lecture rouverte sur l'état atteint mène à l'écran d'arrivée, après le droit, que le
 *    cadriciel juge avant le corps : un compte sans droit reçoit son refus et n'apprend rien de
 *    l'état ; tout autre état fermé garde son refus.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `LearningDateFixtureTest`, des personnes fictives en `example.org` dont aucun e-mail
 * n'est écrit, et tout se joue au nom du conseiller du réseau.
 *
 * Lancement : dev/test package=learning file=DatePanelClosed
 */
class DatePanelClosedTest extends LearningDateFixtureTest {

	public function testCancelByCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);
		$eDateEnrollmentPage = $this->enrollConfirmed($eDate, $this->createPerson());
		$eDateEnrollmentPanel = $this->enrollConfirmed($eDate, $this->createPerson());

		$this->actAs($this->eUserAdmin);

		$path = 'learning/dateEnrollment:cancelByCommunity';
		$list = '/formation/date/'.$eDate['id'];

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDateEnrollmentPage['id']], 'http'), 'la page entière ne nomme pas la liste des inscrits');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDateEnrollmentPage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success=learning\DateEnrollment::canceledByCommunity'],
			$this->writeOutcome('learning/dateEnrollment:doCancelByCommunity', ['id' => (string)$eDateEnrollmentPage['id'], 'origin' => 'list']),
			'l\'annulation en page entière ne mène pas à la liste des inscrits avec le succès'
		);

		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollmentPage['id'])['status'], 'l\'annulation en page entière n\'est pas écrite');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->writeOutcome('learning/dateEnrollment:doCancelByCommunity', ['id' => (string)$eDateEnrollmentPanel['id']]),
			'l\'annulation en panneau ne recharge plus l\'écran dessous'
		);

		$this->assertEquals(
			[\RedirectAction::class, $list],
			$this->readOutcome($path, ['id' => $eDateEnrollmentPage['id']], 'ajax'),
			'le panneau rechargé sur la place annulée ne mène pas à la liste des inscrits'
		);

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->readOutcome($path, ['id' => $eDateEnrollmentPage['id']], 'ajax'), 'un compte sans droit apprend l\'état atteint');
		$this->actAs($this->eUserAdmin);

		$eDatePast = $this->createDate($eCourse, 6);
		$eDateEnrollmentPast = $this->enrollConfirmed($eDatePast, $this->createPerson());
		$this->moveDate($eDatePast, -2);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDateEnrollmentPast['id']], 'http'), 'la place d\'une date passée ne garde pas son refus');

	}

	public function testDateCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDatePage = $this->createDate($eCourse, 5);
		$this->enrollConfirmed($eDatePage, $this->createPerson());
		$eDatePanel = $this->createDate($eCourse, 6);

		$this->actAs($this->eUserAdmin);

		$path = 'learning/date:cancel';
		$dates = '/formation/'.$eCourse['id'].'/edition?tab=dates';

		$this->assertEquals('dates', $this->readOrigin($path, ['id' => $eDatePage['id']], 'http'), 'la page entière ne nomme pas les dates de l\'éditeur');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDatePage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $dates.'&success=learning\Date::canceled'],
			$this->writeOutcome('learning/date:doCancel', ['id' => (string)$eDatePage['id'], 'origin' => 'dates']),
			'l\'annulation en page entière ne mène pas aux dates de l\'éditeur avec le succès'
		);

		$this->assertEquals(Date::CANCELED, DateLib::getById($eDatePage['id'])['status'], 'l\'annulation en page entière n\'est pas écrite');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doCancel', ['id' => (string)$eDatePanel['id']]), 'l\'annulation en panneau ne recharge plus l\'écran dessous');

		$this->assertEquals(
			[\RedirectAction::class, $dates],
			$this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'),
			'le panneau rechargé sur la date annulée ne mène pas aux dates de l\'éditeur'
		);

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'), 'un compte sans droit apprend l\'état atteint');
		$this->actAs($this->eUserAdmin);

		$eDatePast = $this->createDate($eCourse, -3);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePast['id']], 'http'), 'une date passée ne garde pas son refus');

	}

	/**
	 * L'enregistrement d'une date ne ferme pas son panneau : en page entière, il rouvre l'adresse du
	 * panneau, dont la lecture repose l'origine. Il le ferme quand il porte la date dans le passé, que
	 * la lecture refuse : la page entière mène alors aux dates de l'éditeur, le rechargement ne
	 * redemande plus l'adresse fermée. Sans origine, ou avec celle d'un autre panneau, il recharge
	 * l'écran dessous comme avant.
	 */
	public function testDateUpdate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);

		$this->actAs($this->eUserAdmin);

		$path = 'learning/date:update';
		$update = '/learning/date:update?id='.$eDate['id'];
		$dates = '/formation/'.$eCourse['id'].'/edition?tab=dates';

		$posted = fn(int $offset, string $start, string $end): array => ['id' => (string)$eDate['id'], 'link' => '', 'seats' => '8'] + $this->postSequences([[$this->day($offset), $start, $end, DateSequence::ONSITE, 'Salle des fêtes, Crest']]);

		$this->assertEquals('dates', $this->readOrigin($path, ['id' => $eDate['id']], 'http'), 'la page entière ne nomme pas les dates de l\'éditeur');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDate['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doUpdate', $posted(6, '09:00', '17:00')), 'l\'enregistrement en panneau ne recharge pas l\'écran dessous');
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doUpdate', $posted(6, '09:00', '17:00') + ['origin' => 'list']), 'l\'enregistrement avec l\'origine d\'un autre panneau mène quelque part');

		$this->assertEquals(
			[\RedirectAction::class, $update.'&success=learning\Date::updated'],
			$this->writeOutcome('learning/date:doUpdate', $posted(7, '09:00', '17:00') + ['origin' => 'dates']),
			'l\'enregistrement en page entière ne rouvre pas l\'adresse du panneau avec le succès'
		);

		$this->assertEquals($this->day(7).' 09:00:00', DateLib::getById($eDate['id'])['startAt'], 'l\'enregistrement en page entière n\'est pas écrit');
		$this->assertEquals('dates', $this->readOrigin($path, ['id' => $eDate['id'], 'success' => 'learning\Date::updated'], 'http'), 'le panneau rouvert après l\'enregistrement perd son origine');

		// Midi, l'heure figée du décor : la séance du matin est finie.
		$this->assertEquals(
			[\RedirectAction::class, $dates.'&success=learning\Date::updated'],
			$this->writeOutcome('learning/date:doUpdate', $posted(0, '08:00', '10:00') + ['origin' => 'dates']),
			'la date portée dans le passé en page entière ne mène pas aux dates de l\'éditeur avec le succès'
		);

		$this->assertEquals($this->day(0).' 10:00:00', DateLib::getById($eDate['id'])['endAt'], 'la date portée dans le passé n\'est pas écrite');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDate['id']], 'ajax'), 'l\'adresse d\'une date passée ne garde pas son refus');

		$eDatePanel = $this->createDate($eCourse, 8);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->writeOutcome('learning/date:doUpdate', ['id' => (string)$eDatePanel['id'], 'link' => '', 'seats' => ''] + $this->postSequences([[$this->day(0), '08:00', '10:00', DateSequence::ONSITE, 'Salle des fêtes, Crest']])),
			'la date portée dans le passé en panneau ne recharge pas l\'écran dessous'
		);

	}

	/**
	 * Le suivi VIVEA d'une inscription ne tient, sur une date que VIVEA ne finance pas, que par son
	 * blocage : l'enregistrement qui le lève fermerait l'adresse que la page entière rechargeait.
	 * Rouvert sur un suivi qui tient encore, le panneau garde son origine, comme après la demande
	 * d'attestation. Sans origine, ou avec celle d'un autre panneau, l'enregistrement recharge l'écran
	 * dessous comme avant.
	 */
	public function testUpdateVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);

		$eDateFunded = $this->createDate($eCourse, 5);
		// Hors de `build()` : il vérifierait le financement parmi ceux de la formation, et cette date
		// n'est pas ce que le cas éprouve.
		Date::model()->update($eDateFunded, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);

		$eDateEnrollmentPage = $this->enrollConfirmed($eDateFunded, $this->createPerson());
		$eDateEnrollmentPanel = $this->enrollConfirmed($eDateFunded, $this->createPerson());

		$eDateBare = $this->createDate($eCourse, 6);
		$eDateEnrollmentBare = $this->enrollConfirmed($eDateBare, $this->createPerson());
		$eDateEnrollmentBarePanel = $this->enrollConfirmed($eDateBare, $this->createPerson());

		// Hors de `build()` : le blocage se pose sur une date que VIVEA finance, et la date le perd
		// ensuite par le panneau des prix ; les deux gestes ne sont pas ce que le cas éprouve.
		DateEnrollment::model()->whereId('IN', [$eDateEnrollmentBare['id'], $eDateEnrollmentBarePanel['id']])->update(['viveaBlock' => DateEnrollment::ATTESTATION]);

		$this->actAs($this->eUserAdmin);

		$path = 'learning/dateEnrollment:updateVivea';
		$update = '/learning/dateEnrollment:updateVivea?id=';

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDateEnrollmentPage['id']], 'http'), 'la page entière ne nomme pas la liste des inscrits');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDateEnrollmentPage['id']], 'ajax'), 'le panneau poste une origine');

		$funded = fn(DateEnrollment $eDateEnrollment): array => ['id' => (string)$eDateEnrollment['id'], 'vivea' => DateEnrollment::FARMER, 'viveaBlock' => DateEnrollment::ATTESTATION, 'viveaCapped' => '0'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doUpdateVivea', $funded($eDateEnrollmentPanel)), 'le suivi enregistré en panneau ne recharge pas l\'écran dessous');
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doUpdateVivea', $funded($eDateEnrollmentPanel) + ['origin' => 'dates']), 'le suivi enregistré avec l\'origine d\'un autre panneau mène quelque part');

		$this->assertEquals(
			[\RedirectAction::class, $update.$eDateEnrollmentPage['id'].'&success=learning\DateEnrollment::viveaUpdated'],
			$this->writeOutcome('learning/dateEnrollment:doUpdateVivea', $funded($eDateEnrollmentPage) + ['origin' => 'list']),
			'le suivi enregistré en page entière ne rouvre pas l\'adresse du panneau avec le succès'
		);

		$this->assertEquals(DateEnrollment::ATTESTATION, $this->getLine($eDateEnrollmentPage['id'])['viveaBlock'], 'le suivi enregistré en page entière n\'est pas écrit');
		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDateEnrollmentPage['id'], 'success' => 'learning\DateEnrollment::viveaUpdated'], 'http'), 'le panneau rouvert après l\'enregistrement perd son origine');

		$this->assertEquals(
			[\RedirectAction::class, $update.$eDateEnrollmentPage['id'].'&success=learning\DateEnrollment::attestationAsked'],
			$this->writeOutcome('learning/dateEnrollment:doMailAttestation', ['id' => (string)$eDateEnrollmentPage['id'], 'origin' => 'list']),
			'la demande d\'attestation en page entière ne rouvre pas l\'adresse du panneau avec le succès'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doMailAttestation', ['id' => (string)$eDateEnrollmentPanel['id']]), 'la demande d\'attestation en panneau ne recharge pas l\'écran dessous');

		$unblocked = fn(DateEnrollment $eDateEnrollment): array => ['id' => (string)$eDateEnrollment['id'], 'viveaBlock' => '', 'viveaCapped' => '0'];

		$this->assertEquals(
			[\RedirectAction::class, '/formation/date/'.$eDateBare['id'].'?success=learning\DateEnrollment::viveaUpdated'],
			$this->writeOutcome('learning/dateEnrollment:doUpdateVivea', $unblocked($eDateEnrollmentBare) + ['origin' => 'list']),
			'le blocage levé en page entière sur une date sans VIVEA ne mène pas à la liste des inscrits avec le succès'
		);

		$this->assertEquals(NULL, $this->getLine($eDateEnrollmentBare['id'])['viveaBlock'], 'le blocage levé en page entière n\'est pas écrit');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDateEnrollmentBare['id']], 'ajax'), 'l\'adresse du suivi sans blocage ni VIVEA ne garde pas son refus');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doUpdateVivea', $unblocked($eDateEnrollmentBarePanel)), 'le blocage levé en panneau ne recharge pas l\'écran dessous');

	}

	/**
	 * L'inscription d'un membre ferme son panneau : rechargée, la lecture refuse la date à qui vient de
	 * s'y inscrire. En page entière, l'envoi mène à la fiche de la formation. Sans origine, ou avec
	 * celle d'un autre panneau, il recharge l'écran dessous comme avant.
	 */
	public function testCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		// Le panneau ne s'ouvre qu'à qui lit la fiche : retenue au catalogue public, la formation se lit
		// sans date confirmée (`DateEnrollmentExternalTest::testMember()`).
		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		$eDate = $this->createDate($eCourse, 10);

		$path = 'learning/dateEnrollment:create';
		$posted = ['date' => (string)$eDate['id'], 'commitment' => ['presence', 'cancel', 'conditions'], 'structure' => '', 'trainee' => DateEnrollment::FARMER] + self::PERSONAL;

		$eUserPage = $this->createPerson();

		$this->actAs($eUserPage);

		$this->assertEquals('course', $this->readOrigin($path, ['date' => $eDate['id']], 'http'), 'la page entière ne nomme pas la fiche de la formation');
		$this->assertEquals('', $this->readOrigin($path, ['date' => $eDate['id']], 'ajax'), 'le panneau poste une origine');

		$outcome = $this->writeOutcome('learning/dateEnrollment:doCreate', $posted + ['origin' => 'course']);
		$eDateEnrollmentPage = DateEnrollmentLib::getByDateAndUser($eDate, $eUserPage);

		$this->assertTrue($eDateEnrollmentPage->notEmpty(), 'l\'inscription en page entière n\'est pas écrite');
		$this->assertEquals(
			[\RedirectAction::class, '/formation/'.$eCourse['id'].'?success=learning\DateEnrollment::'.$eDateEnrollmentPage['status']],
			$outcome,
			'l\'inscription en page entière ne mène pas à la fiche de la formation avec le succès'
		);

		// Ce que le rechargement de la page entière aurait affiché après l'envoi.
		$this->assertEquals([\FailAction::class, 'learning\DateEnrollment::closed'], $this->readOutcome($path, ['date' => $eDate['id']], 'ajax'), 'l\'adresse rechargée après l\'inscription ne refuse plus la date');

		$this->actAs($this->createPerson());
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doCreate', $posted), 'l\'inscription en panneau ne recharge pas l\'écran dessous');

		$this->actAs($this->createPerson());
		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/dateEnrollment:doCreate', $posted + ['origin' => 'list']), 'l\'inscription avec l\'origine d\'un autre panneau mène quelque part');

		$this->actAs($this->eUserAdmin);

	}

	public function testOpenQuiz(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse();

		$eDatePage = $this->createDate($eCourse, 2);
		$this->enrollConfirmed($eDatePage, $this->createPerson());
		$eDatePage = $this->moveDate($eDatePage, -1);

		$eDatePanel = $this->createDate($eCourse, 3);
		$this->enrollConfirmed($eDatePanel, $this->createPerson());
		$eDatePanel = $this->moveDate($eDatePanel, -1);

		$this->actAs($this->eUserAdmin);

		$path = 'learning/date:openQuiz';
		$list = '/formation/date/'.$eDatePage['id'];

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDatePage['id']], 'http'), 'la page entière ne nomme pas la liste des inscrits');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDatePage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success=learning\Date::quizOpened'],
			$this->writeOutcome('learning/date:doOpenQuiz', ['id' => (string)$eDatePage['id'], 'origin' => 'list']),
			'l\'ouverture en page entière ne mène pas à la liste des inscrits avec le succès'
		);

		$this->assertTrue(DateLib::getById($eDatePage['id'])->isQuizOpened(), 'l\'ouverture en page entière n\'est pas écrite');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doOpenQuiz', ['id' => (string)$eDatePanel['id']]), 'l\'ouverture en panneau ne recharge plus l\'écran dessous');

		$this->assertEquals(
			[\RedirectAction::class, $list],
			$this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'),
			'le panneau rechargé sur le quiz ouvert ne mène pas à la liste des inscrits'
		);

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'), 'un compte sans droit apprend l\'état atteint');
		$this->actAs($this->eUserAdmin);

		$eDateUpcoming = $this->createDate($eCourse, 4);
		$this->enrollConfirmed($eDateUpcoming, $this->createPerson());

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDateUpcoming['id']], 'http'), 'une date à venir ne garde pas son refus');

	}

	public function testSendLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);

		$eDatePage = $this->createDate($eCourse, 5);
		$this->enrollConfirmed($eDatePage, $this->createPerson());
		$eDatePanel = $this->createDate($eCourse, 6);
		$this->enrollConfirmed($eDatePanel, $this->createPerson());

		$this->actAs($this->eUserAdmin);

		$path = 'learning/date:sendLink';
		$list = '/formation/date/'.$eDatePage['id'];

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDatePage['id']], 'http'), 'la page entière ne nomme pas la liste des inscrits');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDatePage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success=learning\Date::linkMailed'],
			$this->writeOutcome('learning/date:doSendLink', ['id' => (string)$eDatePage['id'], 'origin' => 'list']),
			'l\'envoi en page entière ne mène pas à la liste des inscrits avec le succès'
		);

		$this->assertTrue($this->prepareDate($eDatePage)->isLinkMailed(), 'l\'envoi en page entière n\'est pas écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doSendLink', ['id' => (string)$eDatePanel['id']]), 'l\'envoi en panneau ne recharge plus l\'écran dessous');

		$this->assertEquals(
			[\RedirectAction::class, $list],
			$this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'),
			'le panneau rechargé sur le lien envoyé ne mène pas à la liste des inscrits'
		);

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'), 'un compte sans droit apprend l\'état atteint');
		$this->actAs($this->eUserAdmin);

		$eDatePast = $this->createDate($eCourse, 7);
		$this->enrollConfirmed($eDatePast, $this->createPerson());
		$this->moveDate($eDatePast, -2);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePast['id']], 'http'), 'une date finie ne garde pas son refus');

	}

	public function testSendAttestations(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::ONSITE);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');

		$this->actAs($this->eUserAdmin);

		$this->assertEquals(\ReloadAction::class, $this->executePage('learning/course:doUpdateDetails', [
			'id' => (string)$eCourse['id'],
			'objectiveList' => ['posted' => '1', 'id' => [''], 'label' => ['Tenir le registre des traitements.']],
		])[0], 'les objectifs s\'écrivent');

		$eDatePage = $this->createDate($eCourse, 2);
		$eDateEnrollmentPage = $this->enrollConfirmed($eDatePage, $this->createPerson());
		$this->moveDate($eDatePage, -2);
		DateEnrollmentLib::attend($this->getLine($eDateEnrollmentPage['id']));

		$eDatePanel = $this->createDate($eCourse, 3);
		$eDateEnrollmentPanel = $this->enrollConfirmed($eDatePanel, $this->createPerson());
		$this->moveDate($eDatePanel, -2);
		DateEnrollmentLib::attend($this->getLine($eDateEnrollmentPanel['id']));

		$this->actAs($this->eUserAdmin);

		$path = 'learning/date:sendAttestations';
		$list = '/formation/date/'.$eDatePage['id'];

		$this->assertEquals('list', $this->readOrigin($path, ['id' => $eDatePage['id']], 'http'), 'la page entière ne nomme pas la liste des inscrits');
		$this->assertEquals('', $this->readOrigin($path, ['id' => $eDatePage['id']], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success=learning\Date::attestationsMailed'],
			$this->writeOutcome('learning/date:doSendAttestations', ['id' => (string)$eDatePage['id'], 'origin' => 'list']),
			'l\'envoi en page entière ne mène pas à la liste des inscrits avec le succès'
		);

		$this->assertTrue($this->getLine($eDateEnrollmentPage['id'])['attestationMailedAt'] !== NULL, 'l\'envoi en page entière n\'est pas écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->writeOutcome('learning/date:doSendAttestations', ['id' => (string)$eDatePanel['id']]), 'l\'envoi en panneau ne recharge plus l\'écran dessous');

		$this->assertEquals(
			[\RedirectAction::class, $list],
			$this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'),
			'le panneau rechargé sur les attestations parties ne mène pas à la liste des inscrits'
		);

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->readOutcome($path, ['id' => $eDatePage['id']], 'ajax'), 'un compte sans droit apprend l\'état atteint');
		$this->actAs($this->eUserAdmin);

		$eDateNobody = $this->createDate($eCourse, 4);
		$this->enrollConfirmed($eDateNobody, $this->createPerson());
		$this->moveDate($eDateNobody, -2);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->readOutcome($path, ['id' => $eDateNobody['id']], 'http'), 'une date où personne n\'est pointé ne garde pas son refus');

	}

}
?>
