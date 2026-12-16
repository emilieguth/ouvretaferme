<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les réponses aux questions d'inscription d'un réseau et la copie des champs personnels, par les
 * routes d'inscription à une date (`dateEnrollment:doCreate` pour un membre, la page publique du
 * réseau sans compte) : les six types et leurs refus, l'index forgé, l'obligatoire, le statut
 * VIVEA sous les financeurs de la date, ce qui s'écrit sur la ligne et sur le compte, le rattachement
 * d'une ligne sans compte et l'export.
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test, et les personnes sont des
 * comptes fictifs en `example.org`, membres de la ferme rattachée. Tout s'écrit dans la transaction
 * du test.
 *
 * Lancement : dev/test package=learning file=EnrollmentAnswer
 */
class EnrollmentAnswerTest extends LearningDateFixtureTest {

	/**
	 * Une réponse par type, rangée comme la colonne la garde : les choix multiples dans l'ordre de la
	 * question et sans doublon, oui ou non en 1 ou 0. L'export les lit en clair.
	 */
	public function testTypes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $questions] = $this->seedQuestions();

		$eUser = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [
			$questions['text'] => 'zzTest Une ferme de 3 ha',
			$questions['date'] => '2026-03-15',
			$questions['single'] => 'Maraîchage',
			$questions['multiple'] => ['Vente directe', 'AMAP', 'Vente directe'],
			$questions['yesNo'] => '1',
		]), 'les cinq réponses');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$values = [];

		foreach(EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment) as $eEnrollmentAnswer) {
			$values[$eEnrollmentAnswer['question']['id']] = $eEnrollmentAnswer['value'];
		}

		$this->assertEquals([
			$questions['text'] => 'zzTest Une ferme de 3 ha',
			$questions['date'] => '2026-03-15',
			$questions['single'] => 'Maraîchage',
			$questions['multiple'] => 'AMAP'.EnrollmentAnswer::SEPARATOR.'Vente directe',
			$questions['yesNo'] => '1',
		], $values, 'chaque valeur rangée');

		$this->assertEquals(['zzTest Une ferme de 3 ha', '15/03/2026', 'Maraîchage', 'AMAP, Vente directe', s("oui")], $this->getExportAnswers($eDate, $eDateEnrollment), 'l\'export les lit en clair');

	}

	/**
	 * Chaque type refuse ce qu'il ne range pas, une réponse obligatoire vide est refusée, et rien ne
	 * s'écrit ; un index qui ne désigne aucune question posée n'est pas lu.
	 */
	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $questions] = $this->seedQuestions();

		$eUser = $this->createMember();

		$valid = [
			$questions['text'] => 'zzTest',
			$questions['date'] => '2026-03-15',
			$questions['single'] => 'Maraîchage',
			$questions['multiple'] => ['AMAP'],
			$questions['yesNo'] => '0',
		];

		foreach([
			'date' => ['15/03/2026', 'date'],
			'single' => ['Viticulture', 'choice'],
			'multiple' => [['AMAP', 'Viticulture'], 'choice'],
			'yesNo' => ['2', 'yesNo'],
			'text' => ['', 'required'],
		] as $type => [$value, $step]) {

			$result = $this->enroll($eUser, $eDate, [$questions[$type] => $value] + $valid);

			$this->assertEquals(\FailAction::class, $result[0], $type.' : refusé');
			$this->assertTrue(str_contains($result[1], 'EnrollmentAnswer::value.'.$step), $type.' : par l\'étape '.$step.' ('.$result[1].')');

		}

		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'aucune ligne écrite');

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, $valid + [999999999 => 'zzTest forgé']), 'un index forgé n\'empêche rien');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$this->assertEquals(5, EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment)->count(), 'et ne s\'écrit pas');

	}

	/**
	 * Une case à cocher (décidé le 2026-11-06, la case d'une formation devenue une question) : non
	 * cochée, l'inscription est refusée ; une valeur forgée l'est aussi ; cochée, elle s'écrit « 1 »
	 * et l'export la lit cochée. Facultative et non cochée, elle n'écrit rien.
	 */
	public function testCheck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();

		$this->postQuestion('zzTest J\'ai accès à ma banque en ligne', EnrollmentQuestion::CHECK);
		$this->postQuestion('zzTest J\'apporte un ordinateur', EnrollmentQuestion::CHECK, required: FALSE);

		[$questionRequired, $questionOptional] = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();

		$eUser = $this->createMember();

		$result = $this->enroll($eUser, $eDate, []);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'EnrollmentAnswer::value.required'), 'non cochée, refusée ('.$result[1].')');

		$result = $this->enroll($eUser, $eDate, [$questionRequired => '0']);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'EnrollmentAnswer::value.checked'), 'une autre valeur que 1, refusée ('.$result[1].')');

		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'aucune ligne écrite');

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [$questionRequired => '1']), 'cochée, l\'inscription passe');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$cEnrollmentAnswer = EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment);

		$this->assertEquals([$questionRequired], $cEnrollmentAnswer->getKeys(), 'seule la case cochée s\'écrit');
		$this->assertEquals('1', $cEnrollmentAnswer[$questionRequired]['value'], 'rangée 1');
		$this->assertEquals([s("cochée"), ''], $this->getExportAnswers($eDate, $eDateEnrollment), 'l\'export la lit cochée');

	}

	/**
	 * Une question facultative laissée vide n'écrit aucune réponse, et l'export garde sa colonne vide.
	 */
	public function testOptional(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();

		$this->postQuestion('zzTest Facultative', EnrollmentQuestion::YES_NO, required: FALSE);

		$eUser = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, []), 'sans réponse, l\'inscription passe');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$this->assertEquals(0, EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment)->count(), 'aucune réponse écrite');
		$this->assertEquals([''], $this->getExportAnswers($eDate, $eDateEnrollment), 'la colonne reste vide');

	}

	/**
	 * Les champs personnels s'écrivent sur la ligne, que le réseau lit, et sur le compte, qui les
	 * préremplit à l'inscription suivante. Un compte sans pays reçoit le téléphone, la date de
	 * naissance et le sexe, et l'adresse reste sur la ligne.
	 */
	public function testPersonal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();
		$eDateNext = $this->createDate($eCourse, 12);

		// VIVEA demande tous les champs personnels à une personne finançable (`DateEnrollment::getPersonalAsked()`).
		$this->fundByVivea($eCourse);
		$vivea = ['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '0'];

		$eUser = $this->createMember();

		$this->actAs($eUser);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::phone.required'], $this->executePage('learning/dateEnrollment:doCreate', ['phone' => ''] + $vivea + $this->getMemberInput($eDate)), 'sans téléphone, refusée');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::birthDate.past'], $this->executePage('learning/dateEnrollment:doCreate', ['birthDate' => \Clock::date()] + $vivea + $this->getMemberInput($eDate)), 'une date de naissance du jour refusée');
		$this->assertEquals([\FailAction::class, 'DateEnrollment::deliveryAddress.empty'], $this->executePage('learning/dateEnrollment:doCreate', ['deliveryCity' => ''] + $vivea + $this->getMemberInput($eDate)), 'une adresse sans ville refusée');

		$this->actAs($this->eUserAdmin);

		$eUserCountryless = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUserCountryless, $eDate, [], $vivea), 'sans pays sur le compte, l\'inscription passe');

		$eUserCountrylessWritten = \user\UserLib::getById($eUserCountryless['id']);

		$this->assertEquals(
			[self::PERSONAL['phone'], NULL],
			[$eUserCountrylessWritten['phone'], $eUserCountrylessWritten['deliveryCity']],
			'le compte sans pays reçoit le téléphone, pas l\'adresse'
		);
		$this->assertEquals(self::PERSONAL['deliveryCity'], DateEnrollmentLib::getByDateAndUser($eDate, $eUserCountryless)['deliveryCity'], 'qui reste sur la ligne');

		// Une ligne se rattache à qui se connecte avec son adresse e-mail, vérifiée ou non : sa copie
		// personnelle ne préremplit jamais le formulaire, seul le compte le fait.
		$this->actAs($eUserCountryless);
		$eDateEnrollmentReopened = DateEnrollmentLib::getCreateElement($this->prepareDate($eDate), $eUserCountryless);
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(
			[self::PERSONAL['phone'], NULL],
			[$eDateEnrollmentReopened['phone'], $eDateEnrollmentReopened['deliveryCity']],
			'la ligne rouverte se préremplit du compte, sans l\'adresse que seule la ligne porte'
		);

		// Le compte perd ce que la ligne garde : le cas d'une ligne anonyme rattachée à un compte neuf.
		$eUserCountryless['phone'] = NULL;
		$eUserCountryless['birthDate'] = NULL;
		$eUserCountryless['sex'] = NULL;
		\user\UserLib::update($eUserCountryless, ['phone', 'birthDate', 'sex']);

		$this->actAs($eUserCountryless);
		$eDateEnrollmentReopened = DateEnrollmentLib::getCreateElement($this->prepareDate($eDate), $eUserCountryless);
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(
			[NULL, NULL, NULL],
			[$eDateEnrollmentReopened['phone'], $eDateEnrollmentReopened['birthDate'], $eDateEnrollmentReopened['sex']],
			'un compte sans téléphone, date de naissance ni sexe ne reçoit pas ceux de la ligne'
		);
		$this->assertEquals(self::PERSONAL['phone'], DateEnrollmentLib::getByDateAndUser($eDate, $eUserCountryless)->getPhone(), 'que la ligne garde');

		$eUser['deliveryCountry'] = new \user\Country(['id' => \user\UserSetting::FR]);
		\user\UserLib::update($eUser, ['deliveryCountry']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [], $vivea), 'l\'inscription passe');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals(self::PERSONAL['phone'], $eDateEnrollment->getPhone(), 'la ligne garde le téléphone');
		$this->assertEquals(self::PERSONAL['birthDate'], $eDateEnrollment->getBirthDate(), 'la date de naissance');
		$this->assertEquals(self::PERSONAL['sex'], $eDateEnrollment->getSex(), 'le sexe');
		$this->assertEquals(self::PERSONAL['deliveryCity'], $eDateEnrollment['deliveryCity'], 'et l\'adresse');

		$eUserWritten = \user\UserLib::getById($eUser['id']);

		$this->assertEquals(
			[self::PERSONAL['phone'], self::PERSONAL['birthDate'], self::PERSONAL['sex'], self::PERSONAL['deliveryStreet1'], self::PERSONAL['deliveryPostcode'], self::PERSONAL['deliveryCity']],
			[$eUserWritten['phone'], $eUserWritten['birthDate'], $eUserWritten['sex'], $eUserWritten['deliveryStreet1'], $eUserWritten['deliveryPostcode'], $eUserWritten['deliveryCity']],
			'le compte les reçoit'
		);

		$this->actAs($eUser);
		$eDateEnrollmentNext = DateEnrollmentLib::getCreateElement($this->prepareDate($eDateNext), $eUser);
		$this->actAs($this->eUserAdmin);

		$this->assertEquals([self::PERSONAL['phone'], self::PERSONAL['birthDate'], self::PERSONAL['deliveryCity']], [$eDateEnrollmentNext['phone'], $eDateEnrollmentNext['birthDate'], $eDateEnrollmentNext['deliveryCity']], 'et préremplit l\'inscription suivante');

	}

	/**
	 * Le statut VIVEA ne se demande que lorsque VIVEA finance la date ou sa formation ; ailleurs, une
	 * valeur postée à la main ne s'écrit pas.
	 */
	public function testVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$eUserOther = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUserOther, $eDate, [], ['vivea' => DateEnrollment::FARMER]), 'sans VIVEA, l\'inscription passe');
		$this->assertEquals(NULL, DateEnrollmentLib::getByDateAndUser($eDate, $eUserOther)['vivea'], 'sans écrire le statut posté');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'priceFunded' => '',
			'price' => '',
			'funding' => [Course::VIVEA],
			'fundingNote' => '',
		]), 'VIVEA finance la formation');

		$eUser = $this->createMember();

		$result = $this->enroll($eUser, $eDate, []);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'DateEnrollment::vivea.required'), 'le statut est demandé ('.$result[1].')');

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [], ['vivea' => DateEnrollment::PUBLIC]), 'avec le statut, l\'inscription passe');
		$this->assertEquals(DateEnrollment::PUBLIC, DateEnrollmentLib::getByDateAndUser($eDate, $eUser)['vivea'], 'qui l\'écrit');

	}

	/**
	 * Sans compte, la page publique écrit la copie et les réponses sur la ligne ; à la connexion d'un
	 * compte à la même adresse, la ligne et ses réponses prennent le compte.
	 */
	public function testPublicAndAttach(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $questions] = $this->seedQuestions();

		$email = 'zztest.reponses-public@example.org';

		$this->actAs(new \user\User());

		$data = $this->executeView('reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'].'/formations/'.$eDate['id'].'/:doCreate', [
			'firstName' => 'Zztest',
			'lastName' => 'Public',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
			'value' => [
				$questions['text'] => 'zzTest sans compte',
				$questions['date'] => '2026-03-15',
				$questions['single'] => 'Élevage',
				$questions['multiple'] => ['AMAP'],
				$questions['yesNo'] => '0',
			],
		] + self::PERSONAL, 'POST');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($data instanceof \stdClass, 'la page publique accepte l\'inscription : '.(is_string($data) ? $data : 'vue'));

		$eDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

		$this->assertTrue($eDateEnrollment['user']->empty(), 'la ligne n\'a pas de compte');
		$this->assertEquals(self::PERSONAL['phone'], $eDateEnrollment->getPhone(), 'elle garde la copie');
		$this->assertEquals(5, EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollment)->count(), 'et les réponses');

		$eUser = $this->createUser($email);
		DateEnrollmentLib::attachByUser($eUser);

		$eDateEnrollmentAttached = DateEnrollmentLib::getById($eDateEnrollment['id'], DateEnrollment::getSelection());

		$this->assertEquals($eUser['id'], $eDateEnrollmentAttached['user']['id'], 'rattachée, la ligne porte le compte');
		$this->assertEquals(5, EnrollmentAnswerLib::getByDateEnrollment($eDateEnrollmentAttached)->count(), 'et garde ses réponses');
		$this->assertEquals(self::PERSONAL['phone'], $eDateEnrollmentAttached->getPhone(), 'et sa copie');

	}

	/**
	 * « Conditions acceptées » dit ce que la personne a accepté, pas ce que le réseau demande aujourd'hui :
	 * des conditions écrites après l'inscription ne s'y ajoutent pas, des conditions retirées ne l'effacent
	 * pas. La ligne du panneau se lit sur cette colonne, que la page lui transmet.
	 */
	public function testPanelConditions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();

		$getAccepted = function(\user\User $eUser) use ($eDate): ?string {

			$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

			return $this->executeView('learning/dateEnrollment:get', ['id' => (string)$eDateEnrollment['id']], 'GET')->e['conditionsAcceptedAt'];

		};

		$this->setConditions(NULL);

		$eUserBefore = $this->createMember();
		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUserBefore, $eDate, []), 'inscription sans conditions');

		$this->setConditions('<p>zzTest conditions</p>');

		$this->assertEquals(NULL, $getAccepted($eUserBefore), 'des conditions écrites après l\'inscription ne comptent pas comme acceptées');

		$eUserAfter = $this->createMember();
		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUserAfter, $eDate, []), 'inscription avec conditions');

		$accepted = $getAccepted($eUserAfter);
		$this->assertTrue($accepted !== NULL, 'l\'acceptation est datée');

		$this->setConditions(NULL);

		$this->assertEquals($accepted, $getAccepted($eUserAfter), 'des conditions retirées n\'effacent pas l\'acceptation');

	}

	/**
	 * Une ligne rouverte redit l'état du jour : l'heure de la nouvelle acceptation, ou NULL quand le
	 * réseau n'a plus de conditions, par le panneau comme par la page publique.
	 */
	public function testReopenConditions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();

		// Les heures se posent le jour même : l'inscription ferme avec la date, dix jours plus loin.
		$day = \Clock::date();

		$this->setConditions('<p>zzTest conditions</p>');

		$eUser = $this->createMember();

		$this->setClock($day.' 09:00:00');
		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, []), 'première inscription');
		$this->assertEquals($day.' 09:00:00', DateEnrollmentLib::getByDateAndUser($eDate, $eUser)['conditionsAcceptedAt'], 'l\'acceptation est datée');

		DateEnrollmentLib::cancel(DateEnrollmentLib::getByDateAndUser($eDate, $eUser), DateEnrollment::USER);

		$this->setClock($day.' 10:00:00');
		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, []), 'réouverture avec conditions');
		$this->assertEquals($day.' 10:00:00', DateEnrollmentLib::getByDateAndUser($eDate, $eUser)['conditionsAcceptedAt'], 'la date est reposée');

		DateEnrollmentLib::cancel(DateEnrollmentLib::getByDateAndUser($eDate, $eUser), DateEnrollment::USER);

		$this->setConditions(NULL);

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, []), 'réouverture sans conditions');
		$this->assertEquals(NULL, DateEnrollmentLib::getByDateAndUser($eDate, $eUser)['conditionsAcceptedAt'], 'la date retombe à NULL');

		$this->setConditions('<p>zzTest conditions</p>');

		$email = 'zztest.conditions-reouverture@example.org';

		$this->setClock($day.' 11:00:00');
		$this->enrollPublic($eDate, $email);
		$this->assertEquals($day.' 11:00:00', $this->getPublicLine($eDate, $email)['conditionsAcceptedAt'], 'la page publique date l\'acceptation');

		DateEnrollmentLib::cancel($this->getPublicLine($eDate, $email), DateEnrollment::USER);

		$this->setConditions(NULL);

		$this->enrollPublic($eDate, $email);
		$this->assertEquals(NULL, $this->getPublicLine($eDate, $email)['conditionsAcceptedAt'], 'sa réouverture sans conditions retombe à NULL');

	}

	/**
	 * Une acceptation réelle survit au rattachement : la ligne anonyme fusionnée dans celle du compte y
	 * reporte sa date quand la gardée n'en a pas, et n'écrase pas celle qu'elle a. Une ligne annulée ne reporte rien.
	 */
	public function testMoveKeepsConditions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedDate();

		// Les heures se posent le jour même : l'inscription ferme avec la date, dix jours plus loin.
		$day = \Clock::date();

		$merge = function(string $email, ?string $conditionsAccount) use ($eDate): DateEnrollment {

			$eUser = $this->createUser($email);
			$this->join($eUser, $this->eStructureFarm);

			$this->setConditions($conditionsAccount);
			$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, []), 'le compte s\'inscrit');

			DateEnrollmentLib::attachByUser($eUser);

			return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		};

		$this->setConditions('<p>zzTest conditions</p>');
		$this->setClock($day.' 09:00:00');
		$this->enrollPublic($eDate, 'zztest.conditions-report@example.org');

		$this->setClock($day.' 10:00:00');
		$this->assertEquals($day.' 09:00:00', $merge('zztest.conditions-report@example.org', NULL)['conditionsAcceptedAt'], 'la gardée à NULL reçoit la date de la fusionnée');

		$this->setConditions('<p>zzTest conditions</p>');
		$this->setClock($day.' 11:00:00');
		$this->enrollPublic($eDate, 'zztest.conditions-garde@example.org');

		$this->setClock($day.' 12:00:00');
		$this->assertEquals($day.' 12:00:00', $merge('zztest.conditions-garde@example.org', '<p>zzTest conditions</p>')['conditionsAcceptedAt'], 'la gardée garde sa date');

		$this->setConditions('<p>zzTest conditions</p>');
		$this->setClock($day.' 13:00:00');
		$this->enrollPublic($eDate, 'zztest.conditions-annulee@example.org');

		DateEnrollmentLib::cancel($this->getPublicLine($eDate, 'zztest.conditions-annulee@example.org'), DateEnrollment::USER);

		$this->setClock($day.' 14:00:00');
		$this->assertEquals(NULL, $merge('zztest.conditions-annulee@example.org', NULL)['conditionsAcceptedAt'], 'une acceptation annulée ne vaut pas pour la ligne ouverte');

	}

	/**
	 * L'export du suivi d'une formation en ligne range les champs personnels juste après le stagiaire,
	 * comme l'export d'une date, et ce qui tient à l'inscription après sa ferme.
	 */
	public function testOnlineExportOrder(): void {

		$eCourse = new Course(['cEnrollmentQuestion' => new \Collection(), 'withVivea' => FALSE]);

		$eEnrollment = new Enrollment([
			'structure' => new \structure\Structure(['name' => 'zzTest ferme', 'organic' => \structure\Structure::NO]),
			'vivea' => NULL,
			'conditionsAcceptedAt' => NULL,
			'cEnrollmentAnswer' => new \Collection(),
		] + self::PERSONAL + array_fill_keys(DateEnrollmentLib::getPropertiesPersonal(), NULL));

		$eUser = new \user\User(['id' => 1, 'firstName' => 'Zz', 'lastName' => 'Test', 'visibility' => \user\User::PUBLIC, 'eEnrollment' => $eEnrollment, 'followed' => 0, 'lastSeenAt' => NULL, 'track' => []]);

		[$header, $line] = new ProgressUi()->getExport($eCourse, new \Collection(), new \Collection([$eUser]), TRUE);

		$personal = DateEnrollmentUi::getExportPersonalHeader();

		$this->assertEquals(array_merge([s("Stagiaire")], $personal, [s("Ferme"), s("Agriculture biologique"), s("Conditions acceptées le"), s("Leçons suivies"), s("Dernière activité")]), $header, 'l\'ordre des colonnes');
		$this->assertEquals(count($header), count($line), 'une valeur par colonne');
		$this->assertEquals('zzTest ferme', $line[count($personal) + 1], 'la ferme suit les champs personnels');

	}

	/**
	 * Une formation du réseau et sa date. Le panneau ne s'ouvre qu'à qui lit la formation : retenue
	 * au catalogue public, elle se lit sans date confirmée.
	 *
	 * @return array{0: Course, 1: Date}
	 */
	private function seedDate(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		return [$eCourse, $this->createDate($eCourse, 10)];

	}

	/**
	 * Une date du réseau, et une question requise par type, posées par le panneau.
	 *
	 * @return array{0: Date, 1: array<string, int>}
	 */
	private function seedQuestions(): array {

		[, $eDate] = $this->seedDate();

		$this->postQuestion('zzTest Votre projet', EnrollmentQuestion::TEXT);
		$this->postQuestion('zzTest Votre installation', EnrollmentQuestion::DATE);
		$this->postQuestion('zzTest Votre production', EnrollmentQuestion::SINGLE, ['Maraîchage', 'Élevage']);
		$this->postQuestion('zzTest Vos circuits', EnrollmentQuestion::MULTIPLE, ['AMAP', 'Vente directe', 'Magasin']);
		$this->postQuestion('zzTest Déjà formé', EnrollmentQuestion::YES_NO);

		$ids = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();

		$this->assertEquals(5, count($ids), 'décor : cinq questions');

		return [$eDate, array_combine(['text', 'date', 'single', 'multiple', 'yesNo'], $ids)];

	}

	private function postQuestion(string $label, string $type, array $choices = [], bool $required = TRUE): void {

		$result = $this->executePage('learning/enrollmentQuestion:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'label' => $label,
			'type' => $type,
			'required' => $required ? '1' : '0',
			'choices' => [
				'id' => array_fill(0, count($choices), ''),
				'label' => $choices,
			],
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'décor : '.$label);

	}

	private function setConditions(?string $conditions): void {
		CommunityLib::updateEnrollment($this->eStructureNetwork, ['learningConfirm' => '1', 'learningOnlineConfirm' => \structure\Community::FUNDING, 'learningConditions' => $conditions, 'learningMailContact' => '1']);
	}

	/**
	 * L'inscription sans compte, par la page publique du réseau.
	 */
	private function enrollPublic(Date $eDate, string $email): void {

		$this->actAs(new \user\User());

		$data = $this->executeView('reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'].'/formations/'.$eDate['id'].'/:doCreate', [
			'firstName' => 'Zztest',
			'lastName' => 'Public',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
		] + self::PERSONAL, 'POST');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($data instanceof \stdClass, 'la page publique accepte l\'inscription : '.(is_string($data) ? $data : 'vue'));

	}

	private function getPublicLine(Date $eDate, string $email): DateEnrollment {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

	/**
	 * Un compte fictif membre de la ferme rattachée au réseau.
	 */
	private function createMember(): \user\User {

		$eUser = $this->createPerson();
		$this->join($eUser, $this->eStructureFarm);

		return $eUser;

	}

	/**
	 * L'inscription par le panneau du membre, ses réponses dans `value[<question>]`.
	 */
	private function enroll(\user\User $eUser, Date $eDate, array $values, array $input = []): array {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCreate', $input + ['value' => $values] + $this->getMemberInput($eDate));

		$this->actAs($this->eUserAdmin);

		return $result;

	}

	private function getMemberInput(Date $eDate): array {

		return [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
		] + self::PERSONAL;

	}

	/**
	 * Les cellules des questions dans la ligne d'export d'une inscription, comme la page les prépare.
	 */
	private function getExportAnswers(Date $eDate, DateEnrollment $eDateEnrollment): array {

		$eDateExport = $this->prepareDate($eDate);
		$cDateEnrollment = DateEnrollmentLib::getByDate($eDate);
		DateEnrollmentLib::fillExport($eDateExport, $cDateEnrollment);

		$questions = $eDateExport['cEnrollmentQuestion']->count();

		foreach(array_slice(new DateEnrollmentUi()->getExport($eDateExport, $cDateEnrollment), 1) as $line) {

			if($line[2] === $eDateEnrollment->getEmail()) {
				return array_slice($line, -$questions);
			}

		}

		return [];

	}

}
?>
