<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'équipe ajoute une personne à une date (`dateEnrollment:doCreateByCommunity`) : elle donne ce
 * que la page publique demande sans compte, hors engagements, sous les mêmes refus ; la ligne écrite
 * porte la ferme, les champs personnels et les réponses, et la personne s'engage ensuite depuis la
 * page de son inscription. Une ligne annulée rouverte prend la nouvelle saisie. Les places
 * finançables prises, le panneau pose le statut en non finançable.
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test, et les adresses sont en
 * `example.org`. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentByCommunity
 */
class DateEnrollmentByCommunityTest extends LearningDateFixtureTest {

	/**
	 * La liste du panneau est celle de la page publique sans compte, moins les engagements : les deux
	 * ne divergent plus quand l'une gagne un champ.
	 */
	public function testProperties(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$personal = ['phone', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'];

		$e = DateEnrollmentLib::getCommunityCreateElement(DateLib::getById($eDate['id']));

		$this->assertEquals(
			array_merge(['firstName', 'lastName', 'email', 'structureName', 'trainee'], $personal, ['deliveryAddress', 'answers']),
			DateEnrollmentLib::getPropertiesCreateByCommunity()($e),
			'sans VIVEA, les champs publics sans les engagements'
		);

		$this->setVivea($eCourse);

		$e = DateEnrollmentLib::getCommunityCreateElement(DateLib::getById($eDate['id']));

		$this->assertEquals(
			array_merge(['firstName', 'lastName', 'email', 'structureName', 'vivea', 'viveaAlready', 'viveaChanged', 'trainee'], $personal, ['deliveryAddress', 'answers']),
			DateEnrollmentLib::getPropertiesCreateByCommunity()($e),
			'avec VIVEA, les questions avant le statut professionnel, qui passe avant les champs qu\'ils commandent'
		);

		$this->assertEquals(
			array_values(array_diff(DateEnrollmentLib::getPropertiesCreate('public')($e), ['committedAt', 'conditions', 'levels'])),
			DateEnrollmentLib::getPropertiesCreateByCommunity()($e),
			'la liste publique, moins les engagements et le niveau de départ'
		);

	}

	/**
	 * Les refus de la page publique, champ par champ, par la route ; la ferme reste facultative.
	 */
	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$this->postQuestion('zzTest J\'ai deux ans de pratique', EnrollmentQuestion::CHECK);

		[$question] = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();

		$add = fn(array $input) => $this->executePage('learning/dateEnrollment:doCreateByCommunity', $input + $this->getInput($eDate, 'zztest.encadrant-refus@example.org', [$question => '1']));

		$result = $add(['value' => []]);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'EnrollmentAnswer::value.required'), 'la question du réseau est due ('.($result[1] ?? $result[0]).')');

		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.encadrant-refus@example.org')->empty(), 'aucune ligne écrite');

		$this->setVivea($eCourse);

		// VIVEA demande tous les champs personnels à une personne finançable, l'équipe comprise
		// (`DateEnrollment::getPersonalAsked()`) ; ailleurs l'ajout passe sans eux (`DateEnrollmentPersonal`).
		$refusals = [
			'DateEnrollment::phone.required' => ['phone' => ''],
			'DateEnrollment::sex.required' => ['sex' => ''],
			'DateEnrollment::birthDate.required' => ['birthDate' => ''],
			'DateEnrollment::deliveryAddress.empty' => ['deliveryCity' => ''],
			'DateEnrollment::trainee.chosen' => ['trainee' => ''],
		];

		foreach($refusals as $fail => $input) {

			$result = $add($input + ['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '0']);

			$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], $fail), $fail.' ('.($result[1] ?? $result[0]).')');

		}

		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.encadrant-refus@example.org')->empty(), 'aucune ligne écrite');

		$result = $add(['vivea' => DateEnrollment::FARMER]);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'DateEnrollment::viveaAlready.required'), 'finançable, la première question VIVEA est due ('.($result[1] ?? $result[0]).')');

		$result = $add(['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '1']);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'DateEnrollment::viveaChanged.required'), 'déjà formée, la seconde est due ('.($result[1] ?? $result[0]).')');

		$this->assertEquals([\ReloadAction::class, NULL], $add(['vivea' => DateEnrollment::PUBLIC, 'structureName' => '']), 'sans ferme, à titre personnel, l\'ajout passe');

		$this->assertEquals(NULL, $this->getLineByEmail($eDate, 'zztest.encadrant-refus@example.org')['structureName'], 'sans nom de ferme');

	}

	/**
	 * La ligne porte tout ce que l'équipe a saisi, et la personne s'engage ensuite elle-même.
	 */
	public function testWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$this->setVivea($eCourse);

		$this->postQuestion('zzTest J\'ai deux ans de pratique', EnrollmentQuestion::CHECK);
		$this->postQuestion('zzTest Votre projet', EnrollmentQuestion::TEXT);

		[$questionCheck, $questionText] = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::FARMER,
			'viveaAlready' => '1',
			'viveaChanged' => '0',
		] + $this->getInput($eDate, 'zztest.encadrant-ecrit@example.org', [$questionCheck => '1', $questionText => 'Installation en 2027'])), 'l\'ajout passe');

		$e = $this->getLineByEmail($eDate, 'zztest.encadrant-ecrit@example.org');

		$this->assertEquals('zzTest ferme', $e['structureName'], 'la ferme');
		$this->assertEquals([self::PERSONAL['phone'], self::PERSONAL['birthDate'], self::PERSONAL['sex'], self::PERSONAL['deliveryStreet1'], NULL, self::PERSONAL['deliveryPostcode'], self::PERSONAL['deliveryCity']], [$e['phone'], $e['birthDate'], $e['sex'], $e['deliveryStreet1'], $e['deliveryStreet2'], $e['deliveryPostcode'], $e['deliveryCity']], 'les champs personnels');
		$this->assertEquals([DateEnrollment::FARMER, TRUE, FALSE], [$e['vivea'], $e['viveaAlready'], $e['viveaChanged']], 'le statut VIVEA et ses deux réponses');
		$this->assertTrue($e['user']->empty(), 'sans compte');
		$this->assertEquals(DateEnrollment::CONFIRMED, $e['status'], 'confirmée d\'emblée');
		$this->assertEquals(NULL, $e['committedAt'], 'sans engagement pris à sa place');
		$this->assertTrue($e->acceptCommit(), 'la personne s\'engage depuis la page de son inscription');

		$cEnrollmentAnswer = EnrollmentAnswerLib::getByDateEnrollment($e);

		$this->assertEquals(['1', 'Installation en 2027'], [$cEnrollmentAnswer[$questionCheck]['value'], $cEnrollmentAnswer[$questionText]['value']], 'les réponses aux questions du réseau');

	}

	/**
	 * Une ligne sans compte annulée, rouverte par l'équipe, prend la nouvelle saisie entière, réponses
	 * comprises. Le statut non finançable efface les deux réponses VIVEA postées à la main.
	 */
	public function testReopen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$this->setVivea($eCourse);

		$this->postQuestion('zzTest Votre projet', EnrollmentQuestion::TEXT, required: FALSE);

		[$question] = EnrollmentQuestionLib::getByCommunity($this->eStructureNetwork, EnrollmentQuestion::ENROLLMENT)->getIds();

		$email = 'zztest.encadrant-rouverte@example.org';

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::FARMER,
			'viveaAlready' => '0',
		] + $this->getInput($eDate, $email, [$question => 'Premier projet'])), 'décor : l\'ajout passe');

		DateEnrollmentLib::cancel($this->getLine($this->getLineByEmail($eDate, $email)['id']), DateEnrollment::COMMUNITY);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::PUBLIC,
			'viveaAlready' => '1',
			'viveaChanged' => '1',
			'structureName' => 'zzTest autre ferme',
			'phone' => '0611111111',
			'deliveryCity' => 'Riom',
		] + $this->getInput($eDate, $email, [$question => ''])), 'la ligne annulée se rouvre');

		$e = $this->getLineByEmail($eDate, $email);

		$this->assertEquals(DateEnrollment::CONFIRMED, $e['status'], 'rouverte');
		$this->assertEquals(['zzTest autre ferme', '0611111111', 'Riom'], [$e['structureName'], $e['phone'], $e['deliveryCity']], 'la nouvelle saisie');
		$this->assertEquals([DateEnrollment::PUBLIC, NULL, NULL], [$e['vivea'], $e['viveaAlready'], $e['viveaChanged']], 'non finançable, sans les réponses VIVEA');
		$this->assertTrue(EnrollmentAnswerLib::getByDateEnrollment($e)->empty(), 'la réponse effacée ne reste pas');

	}

	/**
	 * Les places finançables prises, liste d'attente ou non, le panneau pose le statut en non
	 * finançable ; une finançable postée à la main reste refusée.
	 */
	public function testViveaFull(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		$this->setVivea($eCourse);

		// Hors de `build()` : il jugerait les places finançables avec les financeurs de la date, que le
		// cas ne change pas ; seul le plafond d'une place est éprouvé. Avec la liste d'attente, que la
		// page publique propose aux finançables suivantes et que l'équipe ne leur donne pas.
		Date::model()->update($eDate, ['seatsVivea' => 1, 'waitingList' => TRUE]);

		$getElement = fn(): DateEnrollment => $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e;

		$this->assertFalse($getElement()['date']->isViveaFull(), 'une place finançable libre, la page le sait');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::FARMER,
			'viveaAlready' => '0',
		] + $this->getInput($eDate, 'zztest.encadrant-financee@example.org', [])), 'décor : la place finançable se prend');

		$eDateEnrollment = $getElement();

		$this->assertTrue($eDateEnrollment['date']->isViveaFull(), 'les places prises, la page le sait');

		// Le champ caché est ce que le formulaire envoie au serveur, pas la forme de l'écran.
		$this->assertEquals(1, preg_match(
			'/<input(?=[^>]*type="hidden")(?=[^>]*name="vivea")(?=[^>]*value="'.DateEnrollment::PUBLIC.'")/',
			DateEnrollmentUi::getViveaFields(new \util\FormUi(), $eDateEnrollment, byCommunity: TRUE)
		), 'les places prises, le statut part en non finançable');

		$result = $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::FARMER,
			'viveaAlready' => '0',
		] + $this->getInput($eDate, 'zztest.encadrant-forcee@example.org', []), wrappers: $wrappers);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::noSeatVivea'], $result, 'une finançable postée à la main se refuse');
		$this->assertEquals(['DateEnrollment::noSeatVivea' => 'vivea'], $wrappers, 'sous le statut VIVEA, que le formulaire ouvert avant que la dernière place parte affichait');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'vivea' => DateEnrollment::PUBLIC,
		] + $this->getInput($eDate, 'zztest.encadrant-forcee@example.org', [])), 'non finançable, l\'ajout passe');

	}

	/**
	 * Une date pleine ou en pause reçoit l'ajout de l'équipe : le bouton se propose, le panneau
	 * porte ses alertes (`Date::getEnrollAlerts()`), toutes les deux quand les deux valent, et
	 * l'envoi passe, au-delà des places. La personne ajoutée prend une place confirmée, la liste
	 * d'attente garde la sienne. Le doublon reste refusé.
	 */
	public function testFullAndPaused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedDate();

		// Hors de `build()` : il demanderait les autres réglages des places, que le cas ne change pas ;
		// seule la limite est éprouvée.
		Date::model()->update($eDate, ['seats' => 1, 'waitingList' => TRUE]);

		$getAdd = function() use($eDate): DateEnrollment {
			$eDateCounted = DateLib::getById($eDate['id']);
			DateEnrollmentLib::fillCounts(new \Collection([$eDateCounted]));
			return new DateEnrollment(['date' => $eDateCounted]);
		};

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getInput($eDate, 'zztest.encadrant-derniere@example.org', [])), 'décor : la dernière place se prend');

		$this->assertTrue($getAdd()->assertCreateByCommunity(), 'la date pleine, l\'ajout se propose');
		$this->assertEquals(['noSeat'], $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e['date']->getEnrollAlerts(), 'le panneau porte l\'alerte de la date pleine');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getInput($eDate, 'zztest.encadrant-pleine@example.org', [])), 'la date pleine reçoit l\'ajout');
		$this->assertEquals(DateEnrollment::CONFIRMED, $this->getLineByEmail($eDate, 'zztest.encadrant-pleine@example.org')['status'], 'une place confirmée, au-delà des places');
		$this->assertEquals([2, 1], [$getAdd()['date']['taken'], $getAdd()['date']['seats']], 'une personne de plus que ses places');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::email.enrolled'], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getInput($eDate, 'zztest.encadrant-pleine@example.org', [])), 'la même adresse deux fois se refuse');

		// Hors de `build()` : la pause de la formation se pose par son propre geste, que ce cas
		// n'éprouve pas.
		Course::model()->update($eCourse, ['enrollmentPaused' => TRUE]);

		$this->assertTrue($getAdd()->assertCreateByCommunity(), 'la formation en pause, l\'ajout se propose');
		$this->assertEquals(['paused', 'noSeat'], $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e['date']->getEnrollAlerts(), 'la date en pause et pleine dit les deux');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getInput($eDate, 'zztest.encadrant-pause@example.org', [])), 'la formation en pause reçoit l\'ajout');

		// Une date annulée ne reçoit plus personne, même ouverte avant l'annulation.
		$eDateEnrollmentLate = $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e;

		// Hors de `build()` : l'annulation a son propre geste, que ce cas n'éprouve pas.
		Date::model()->update($eDate, ['status' => Date::CANCELED]);

		$this->assertFalse($getAdd()->assertCreateByCommunity(), 'la date annulée, le bouton d\'ajout se cache');

		$fw = new \FailWatch();

		$eDateEnrollmentLate->build(DateEnrollmentLib::getPropertiesCreateByCommunity()($eDateEnrollmentLate), $this->getInput($eDate, 'zztest.encadrant-tardive@example.org', []));

		$this->assertTrue($fw->ok(), 'décor : la saisie du panneau ouvert avant est complète');

		DateEnrollmentLib::createByCommunity($eDateEnrollmentLate);

		$this->assertTrue($fw->has('DateEnrollment::closed'), 'sous le verrou, la date annulée se refuse');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.encadrant-tardive@example.org')->empty(), 'aucune ligne écrite');

	}

	/**
	 * Une date passée reçoit l'ajout de la personne venue sans s'être inscrite (décidé le
	 * 2026-12-11) : le bouton se propose, le panneau ne demande pas de prix même sur une date que la
	 * personne paie, et rien ne part, la borne des e-mails du réseau restant à zéro et ne retenant
	 * pas l'ajout même dépassée. La place est confirmée, sans prix ni compte. Une date passée
	 * annulée, ou inscrite sur le site de l'organisme, reste fermée, et sous le verrou aussi.
	 */
	public function testPast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, -2);

		// Hors de `build()` : le paiement par la personne se règle par son propre panneau, que le cas
		// n'éprouve pas ; seul compte qu'une date payante passée n'ait pas de prix.
		// Le lien de visio, déjà envoyé, partirait d'office à une place ajoutée sur une date à venir.
		Date::model()->update($eDate, ['offer' => Date::TRAINEE, 'priceCustom' => TRUE, 'price' => 150.0, 'link' => 'https://visio.example.org/zztest', 'linkMailedAt' => \Clock::datetime()]);

		$getAdd = fn(): DateEnrollment => new DateEnrollment(['date' => DateLib::getById($eDate['id'])]);

		$this->assertTrue($getAdd()['date']->isPast(), 'décor : la date est passée');
		$this->assertTrue($getAdd()->assertCreateByCommunity(), 'la date passée, l\'ajout se propose');

		$e = $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e;

		$this->assertEquals(NULL, $e['price'], 'aucun prix prérempli');
		$this->assertFalse(in_array('price', DateEnrollmentLib::getPropertiesCreateByCommunity()($e), TRUE), 'le prix ne se demande pas');

		$input = $this->getInput($eDate, 'zztest.encadrant-passee@example.org', []);

		// La borne dépassée retiendrait un ajout sur une date à venir : elle ne compte que les e-mails.
		\user\ThrottleLib::increment('learning-community-mail', $this->eStructureNetwork['id'], DateEnrollmentLib::COMMUNITY_MAIL_WINDOW, DateEnrollmentLib::COMMUNITY_MAIL_MAX);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $input, success: $success), 'la date passée reçoit l\'ajout, la borne dépassée');
		$this->assertEquals('DateEnrollment::createdByCommunityPast', $success, 'le message ne dit aucun e-mail');

		$eDateEnrollmentWritten = $this->getLineByEmail($eDate, 'zztest.encadrant-passee@example.org');

		$this->assertEquals(DateEnrollment::CONFIRMED, $eDateEnrollmentWritten['status'], 'une place confirmée');
		$this->assertEquals([NULL, FALSE, NULL, NULL], [$eDateEnrollmentWritten['price'], $eDateEnrollmentWritten['priceCustom'], $eDateEnrollmentWritten['paymentMailedAt'], $eDateEnrollmentWritten['linkMailedAt']], 'sans prix, sans lien de paiement ni de visio');
		$this->assertTrue($eDateEnrollmentWritten['user']->empty(), 'sans compte');
		$this->assertEquals(DateEnrollmentLib::COMMUNITY_MAIL_MAX, \user\ThrottleLib::count('learning-community-mail', $this->eStructureNetwork['id']), 'aucun e-mail compté dans la borne du réseau');

		// Le même ajout sur une date à venir compte son e-mail : la borne mesure bien l'envoi.
		$eDateUpcoming = $this->createDate($eCourse, 10);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreateByCommunity', $this->getInput($eDateUpcoming, 'zztest.encadrant-avenir@example.org', []), success: $success), 'la date à venir reçoit l\'ajout');
		$this->assertEquals('DateEnrollment::createdByCommunity', $success, 'le message dit l\'e-mail parti');
		$this->assertEquals(1, \user\ThrottleLib::count('learning-community-mail', $this->eStructureNetwork['id']), 'sur une date à venir, l\'e-mail est compté');

		// La date passée annulée après l'ouverture du panneau : le bouton se cache, le verrou refuse.
		$eDateEnrollmentLate = $this->executeView('learning/dateEnrollment:createByCommunity', ['date' => $eDate['id']])->e;

		// Hors de `build()` : l'annulation a son propre geste, qu'une date passée ne permet plus.
		Date::model()->update($eDate, ['status' => Date::CANCELED]);

		$this->assertFalse($getAdd()->assertCreateByCommunity(), 'la date passée annulée, le bouton se cache');

		$fw = new \FailWatch();

		$eDateEnrollmentLate->build(DateEnrollmentLib::getPropertiesCreateByCommunity()($eDateEnrollmentLate), $this->getInput($eDate, 'zztest.encadrant-tardive@example.org', []));
		DateEnrollmentLib::createByCommunity($eDateEnrollmentLate);

		$this->assertTrue($fw->has('DateEnrollment::closed'), 'sous le verrou, la date passée annulée se refuse');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.encadrant-tardive@example.org')->empty(), 'aucune ligne écrite');

		// Planifiée de nouveau, mais inscrite sur le site de l'organisme.
		// Hors de `build()` : aucun geste ne replanifie une date annulée, le cas veut seulement la rouvrir.
		Date::model()->update($eDate, ['status' => Date::PLANNED]);
		// Hors de `build()` : l'inscription chez l'organisme demande une adresse, que le cas n'éprouve pas.
		Course::model()->update($eCourse, ['externalOnly' => TRUE]);

		$this->assertFalse($getAdd()->assertCreateByCommunity(), 'inscrite chez l\'organisme, le bouton se cache');

		$fw = new \FailWatch();

		$eDateEnrollmentLate->build(DateEnrollmentLib::getPropertiesCreateByCommunity()($eDateEnrollmentLate), $this->getInput($eDate, 'zztest.encadrant-organisme@example.org', []));
		DateEnrollmentLib::createByCommunity($eDateEnrollmentLate);

		$this->assertTrue($fw->has('DateEnrollment::closed'), 'sous le verrou, la date inscrite chez l\'organisme se refuse');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.encadrant-organisme@example.org')->empty(), 'aucune ligne écrite chez l\'organisme');

	}

	private function getInput(Date $eDate, string $email, array $values): array {

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		return [
			'date' => (string)$eDate['id'],
			'firstName' => 'Zztest',
			'lastName' => 'Encadrant',
			'email' => $email,
			'structureName' => 'zzTest ferme',
			'trainee' => DateEnrollment::FARMER,
			'value' => $values,
		] + self::PERSONAL;

	}

	private function seedDate(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		return [$eCourse, $this->createDate($eCourse, 10)];

	}

	/**
	 * VIVEA finance la formation, donc la date, par le panneau des prix.
	 */
	private function setVivea(Course $eCourse): void {

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'priceFunded' => '',
			'price' => '',
			'funding' => [Course::VIVEA],
			'fundingNote' => '',
		]), 'décor : VIVEA finance la formation');

	}

	private function postQuestion(string $label, string $type, bool $required = TRUE): void {

		$result = $this->executePage('learning/enrollmentQuestion:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'label' => $label,
			'type' => $type,
			'required' => $required ? '1' : '0',
			'choices' => ['id' => [], 'label' => []],
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'décor : '.$label);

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
