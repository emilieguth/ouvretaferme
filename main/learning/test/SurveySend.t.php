<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'envoi du questionnaire de satisfaction d'une date : quand il se propose, à qui, une seule fois,
 * les questions et l'introduction figées sur la date à l'envoi, les personnes confirmées seules
 * destinataires, et la fermeture `Date::SURVEY_DAYS` jours plus tard.
 *
 * Le décor est celui de `LearningDateFixtureTest`, qui part sans question du réseau : chaque test
 * pose les siennes par le panneau du réseau.
 *
 * Lancement : dev/test package=learning file=SurveySend
 */
class SurveySendTest extends LearningDateFixtureTest {

	/**
	 * Le geste ne se propose que sur une date planifiée commencée, pas encore questionnée, qui a au
	 * moins une personne confirmée et une question à poser.
	 */
	public function testAcceptSendSurvey(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 0);
		$this->enrollConfirmed($eDate, $this->createPerson());

		$this->assertFalse($this->prepareSurvey($eDate)->acceptSendSurvey(), 'sans question, rien à envoyer');

		$this->postSurveyQuestion('zzTest satisfaction');

		$this->assertTrue($this->prepareSurvey($eDate)->acceptSendSurvey(), 'dès le premier jour');

		$eDate = $this->moveDate($eDate, -5);
		$this->assertTrue($this->prepareSurvey($eDate)->acceptSendSurvey(), 'une date finie s\'envoie encore');

		$eDateUpcoming = $this->createDate($eCourse, 2);
		$this->enrollConfirmed($eDateUpcoming, $this->createPerson());
		$this->assertFalse($this->prepareSurvey($eDateUpcoming)->acceptSendSurvey(), 'une date à venir ne s\'envoie pas');

		$eDateRequested = $this->createDate($eCourse, 0);
		$this->enrollRequested($eDateRequested, $this->createPerson());
		$this->assertFalse($this->prepareSurvey($eDateRequested)->acceptSendSurvey(), 'une demande à confirmer ne compte pas');

		$eDateCanceled = $this->createDate($eCourse, 3);
		$this->enrollConfirmed($eDateCanceled, $this->createPerson());
		DateLib::cancel(DateLib::getById($eDateCanceled['id']));
		$eDateCanceled = $this->moveDate($eDateCanceled, -1);
		$this->assertFalse($this->prepareSurvey($eDateCanceled)->acceptSendSurvey(), 'une date annulée ne s\'envoie pas');

		DateLib::sendSurvey($this->prepareSurvey($eDate));
		$this->assertFalse($this->prepareSurvey($eDate)->acceptSendSurvey(), 'une date questionnée ne s\'envoie plus');

	}

	/**
	 * L'administrateur du réseau envoie, le conseiller qui écrit la formation non, mais il lit la
	 * ligne de l'envoi et la colonne des réponses.
	 */
	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->postSurveyQuestion('zzTest satisfaction');

		$eDate = $this->createDate($eCourse, 0);
		$eUserConfirmed = $this->createPerson();
		$this->enrollConfirmed($eDate, $eUserConfirmed);

		$eUserNetworkAdmin = $this->createUser('zztest.reseau-admin-questionnaire@example.org');
		$this->join($eUserNetworkAdmin, $this->eStructureNetwork, 'admin');

		$this->actAs($eUserConfirmed);
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:doSendSurvey', ['id' => (string)$eDate['id']]), 'une personne inscrite n\'envoie pas');

		$this->actAs($this->eUserAdmin);
		$this->assertFalse($this->prepareSurvey($eDate)->canSendSurvey(), 'le conseiller n\'envoie pas');
		$this->assertTrue($this->prepareSurvey($eDate)->canReadSurvey(), 'mais il lit le questionnaire de la date');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:doSendSurvey', ['id' => (string)$eDate['id']]), 'ni le geste');

		$this->actAs($eUserNetworkAdmin);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/date:sendSurvey', ['id' => (string)$eDate['id']], 'GET'), 'l\'administrateur ouvre le panneau');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendSurvey', ['id' => (string)$eDate['id']]), 'et envoie');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/date:doSendSurvey', ['id' => (string)$eDate['id']]), 'une seconde fois, l\'état le refuse');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Un seul envoi, aux personnes confirmées au moment de l'envoi : ni aux demandes, ni aux
	 * annulées. Chacune garde le jour de l'envoi et reçoit un jeton ; les questions sont copiées sur
	 * la date, et ce qui les change ensuite ne touche pas la copie. Le questionnaire ferme
	 * `SURVEY_DAYS` jours après l'envoi.
	 */
	public function testSendOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->postSurveyQuestion('zzTest satisfaction', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Pas du tout', 'scaleHigh' => 'Tout à fait']);
		$this->postSurveyQuestion('zzTest moyen', EnrollmentQuestion::SINGLE, ['Bouche-à-oreille', 'Site'], ['other' => '1']);

		$eDate = $this->createDate($eCourse, 0);

		$eDateEnrollmentA = $this->enrollConfirmed($eDate, $this->createPerson());
		$eDateEnrollmentB = $this->enrollConfirmed($eDate, $this->createPerson());
		$eDateEnrollmentRequested = $this->enrollRequested($eDate, $this->createPerson());
		$eDateEnrollmentCanceled = $this->enrollConfirmed($eDate, $this->createPerson());
		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::USER);

		$this->assertEquals(2, DateLib::sendSurvey($this->prepareSurvey($eDate)), 'deux e-mails, aux deux confirmées');

		$eDateSent = DateLib::getById($eDate['id']);
		$this->assertTrue($eDateSent->isSurveyMailed(), 'la date est questionnée');
		$this->assertTrue($eDateSent->isSurveyOpen(), 'et ouverte');

		foreach([$eDateEnrollmentA, $eDateEnrollmentB] as $eDateEnrollment) {
			$eDateEnrollment = $this->getLine($eDateEnrollment['id']);
			$this->assertEquals($eDateSent['surveyMailedAt'], $eDateEnrollment['surveyMailedAt'], 'la confirmée garde le jour de l\'envoi');
			$this->assertTrue($eDateEnrollment['token'] !== NULL, 'et reçoit un jeton pour répondre');
		}

		$this->assertEquals(NULL, $this->getLine($eDateEnrollmentRequested['id'])['surveyMailedAt'], 'la demande ne le reçoit pas');
		$this->assertEquals(NULL, $this->getLine($eDateEnrollmentCanceled['id'])['surveyMailedAt'], 'l\'annulée non plus');

		$cSurveyQuestion = SurveyQuestionLib::getByDate($eDateSent);

		$this->assertEquals(
			[
				['zzTest satisfaction', SurveyQuestion::SCALE, NULL, 'Pas du tout', 'Tout à fait', FALSE, 0],
				['zzTest moyen', SurveyQuestion::SINGLE, ['Bouche-à-oreille', 'Site'], NULL, NULL, TRUE, 1]
			],
			array_values($cSurveyQuestion->makeArray(fn(SurveyQuestion $e) => [$e['label'], $e['type'], $e['choices'], $e['scaleLow'], $e['scaleHigh'], $e['other'], $e['position']])),
			'les questions sont copiées sur la date dans leur ordre, choix compris'
		);

		$eEnrollmentQuestion = $this->getSurveyQuestion('zzTest satisfaction');
		$eEnrollmentQuestion['label'] = 'zzTest satisfaction changée';
		EnrollmentQuestionLib::update($eEnrollmentQuestion, ['label']);

		$this->assertEquals('zzTest satisfaction', SurveyQuestionLib::getByDate($eDateSent)->first()['label'], 'la copie ne bouge plus');

		$fw = new \FailWatch();
		$this->assertEquals(0, DateLib::sendSurvey($this->prepareSurvey($eDate)), 'un second envoi n\'envoie rien');
		$this->assertEquals(['Date::surveyAlreadyMailed'], array_column($fw->get(), 1), 'et lève son refus');
		$this->assertEquals(2, SurveyQuestionLib::getByDate($eDateSent)->count(), 'sans recopier les questions');

		$this->assertEquals(date('Y-m-d H:i:s', strtotime($eDateSent['surveyMailedAt'].' + '.Date::SURVEY_DAYS.' DAY')), $eDateSent->getSurveyClosedAt(), 'il ferme quatorze jours après l\'envoi');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eDateSent['surveyMailedAt'].' + '.Date::SURVEY_DAYS.' DAY + 1 SECOND')));
		$this->assertFalse(DateLib::getById($eDate['id'])->isSurveyOpen(), 'et ne rouvre jamais');

	}

	/**
	 * L'e-mail remercie, mène au questionnaire par le jeton de la ligne et ne porte aucun contact
	 * (« Pour en savoir plus ») : le texte de `DateEnrollmentUi::getContact()` n'y paraît pas.
	 */
	public function testMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->postSurveyQuestion('zzTest satisfaction');

		$eDate = $this->createDate($eCourse, 0);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		DateLib::sendSurvey($this->prepareSurvey($eDate));

		$eDateEnrollment = $this->getLine($eDateEnrollment['id']);
		$eDateEnrollment['date'] = $this->prepareSurvey($eDate);
		$eDateEnrollment['date']['surveyQuestions'] = 1;

		$mails = DateEnrollmentLib::getMails($eDateEnrollment, 'surveyMailed');

		$this->assertEquals(1, count($mails), 'un e-mail');

		[, $text, $html] = $mails[0]['content'];
		$url = DatePublicUi::urlSurvey(\structure\CommunityLib::getByStructure($this->eStructureNetwork), $eDateEnrollment['token']);

		$this->assertTrue(str_contains($text, $url), 'le lien porte le jeton de la ligne');
		$this->assertFalse(str_contains($html, 'mailto:'), 'aucun contact à qui écrire');

	}

	/**
	 * L'introduction du réseau est copiée sur la date à l'envoi, ses repères remplacés par le nom de la
	 * formation, encodé pour le texte riche, et par le premier jour de la date en JJ/MM/AAAA. Le texte
	 * du réseau garde ses repères pour les envois suivants.
	 */
	public function testIntroReplaced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->postSurveyQuestion('zzTest satisfaction');

		// Posé sans `build()` : le texte est celui du script du jeu par défaut, que le panneau du
		// réseau accepterait tel quel ; le test veut exactement ses repères.
		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$intro = '<p>Vous avez assisté à la formation '.Date::SURVEY_INTRO_COURSE.' du '.Date::SURVEY_INTRO_DAY.'.</p>';
		$eCommunity['learningSurveyIntro'] = $intro;
		\structure\CommunityLib::update($eCommunity, ['learningSurveyIntro']);

		$eCourse['name'] = 'zzTest Banque & caisse';
		CourseLib::update($eCourse, ['name']);

		$eDate = $this->createDate($eCourse, -2);
		$this->enrollConfirmed($eDate, $this->createPerson());

		$eDatePrepared = $this->prepareSurvey($eDate);
		$day = date('d/m/Y', strtotime($eDatePrepared['startAt']));

		$this->assertEquals('<p>Vous avez assisté à la formation zzTest Banque &amp; caisse du '.$day.'.</p>', DateLib::getSurveyIntro($eDatePrepared, $intro), 'les deux repères remplacés');
		$this->assertEquals(NULL, DateLib::getSurveyIntro($eDatePrepared, NULL), 'sans texte du réseau, rien');

		DateLib::sendSurvey($eDatePrepared);

		$this->assertEquals('<p>Vous avez assisté à la formation zzTest Banque &amp; caisse du '.$day.'.</p>', DateLib::getById($eDate['id'])['surveyIntro'], 'figé sur la date à l\'envoi');
		$this->assertEquals($intro, \structure\CommunityLib::getByStructure($this->eStructureNetwork)['learningSurveyIntro'], 'le réseau garde ses repères');

	}

	/**
	 * Une formation dont une date a été questionnée ne s'efface pas : les réponses restent au réseau.
	 */
	public function testCourseNotDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->postSurveyQuestion('zzTest satisfaction');

		$eDate = $this->createDate($eCourse, 0);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		DateLib::sendSurvey($this->prepareSurvey($eDate));
		DateEnrollmentLib::cancel($this->getLine($eDateEnrollment['id']), DateEnrollment::USER);

		$fw = new \FailWatch();
		CourseLib::delete(CourseLib::getById($eCourse['id']));
		$this->assertEquals(['Course::deleteSurveyed'], array_column($fw->get(), 1), 'la formation reste');
		$this->assertTrue(CourseLib::getById($eCourse['id'])->notEmpty(), 'avec sa date');

	}

	/**
	 * La date telle que la liste des inscrits la prépare (`prepareDate()` du décor).
	 */
	private function prepareSurvey(Date $eDate): Date {

		return $this->prepareDate($eDate);

	}

	private function getSurveyQuestion(string $label): EnrollmentQuestion {

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereLabel($label)
			->get();

	}

}
?>
