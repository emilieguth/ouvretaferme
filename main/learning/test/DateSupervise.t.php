<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le planning du formateur (lot G71 du chantier groupe) : en tête de Mes formations, le compte lit
 * les dates à venir qu'il anime, au sein d'un réseau dont il est membre, avec leurs seules
 * personnes confirmées, réduites au nom et à la structure. Le droit tient à la fiche de formateur
 * liée au compte et à l'adhésion, aucun rôle ne le donne.
 *
 * Tout s'écrit dans la transaction, par les routes et les Lib du produit : la fiche est saisie par
 * le conseiller du réseau du décor, à l'adresse vérifiée d'un compte fictif en `example.org`, qui
 * la lie à ce compte (`SupervisorLib::prepareUser()`). Les adhésions se lisent dans un cache par
 * compte (`MemberLib::getOnline()`), vidé par `actAs()` à chaque changement de compte.
 *
 * Lancement : dev/test package=learning file=DateSupervise
 */
class DateSuperviseTest extends LearningDateFixtureTest {

	const EMAIL_TRAINER = 'zztest.formateur-g71@example.org';

	/** Ce que le formateur ne lit pas d'une personne inscrite */
	const PRIVATE = ['email', 'phone', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'token', 'trainee', 'vivea', 'viveaAlready', 'price', 'priceCustom', 'paidAt', 'committedAt', 'conditionsAcceptedAt', 'linkMailedAt'];

	private \user\User $eUserTrainer;

	/**
	 * Le formateur membre lit sa date à venir et ses seules personnes confirmées, rangées par nom ;
	 * une demande, une annulation et un paiement en cours n'y sont pas.
	 */
	public function testVisible(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$eUserZoe = $this->createPerson();
		$this->rename($eUserZoe, 'Zoé', 'Zzz');
		$eUserAda = $this->createPerson();
		$this->rename($eUserAda, 'Ada', 'Aaa');

		$this->enrollConfirmed($eDate, $eUserZoe);
		$this->enrollConfirmed($eDate, $eUserAda);
		$eDateEnrollmentPublic = $this->enrollPublicConfirmed($eDate, 'zztest.public-g71@example.org');
		$this->enrollRequested($eDate, $this->createPerson());

		$eDateEnrollmentCanceled = $this->enrollConfirmed($eDate, $this->createPerson());
		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::COMMUNITY);

		$eDateEnrollmentPaying = $this->enrollRequested($eDate, $this->createPerson());

		// Hors build() et hors Lib : le tunnel de paiement pose PAYING sur une ligne neuve, que le décor
		// ne peut pas parcourir sans Stripe. build() n'aurait rien vérifié, le statut n'est jamais posté.
		DateEnrollment::model()->update($eDateEnrollmentPaying, ['status' => DateEnrollment::PAYING]);

		$this->actAs($this->eUserTrainer);

		$cDate = $this->getSupervised();

		if($this->assertEquals([$eDate['id']], $cDate->getIds(), 'le formateur lit sa date à venir') === FALSE) {
			return;
		}

		$eDateRead = $cDate->first();
		$cDateEnrollment = $eDateRead['cDateEnrollmentConfirmed'];

		$this->assertEquals(
			['Aaa', 'Public', 'Zzz'],
			array_values($cDateEnrollment->makeArray(fn(DateEnrollment $e) => $e->getLastName())),
			'les trois personnes confirmées, rangées par nom, sans la demande, l\'annulée ni le paiement en cours'
		);

		$this->assertEquals($eDateEnrollmentPublic['structureName'], $cDateEnrollment[$eDateEnrollmentPublic['id']]['structureName'], 'la structure saisie sur la page publique se lit');
		$this->assertTrue($eDateRead['course']['isReadable'], 'formation privée, la fiche s\'ouvre au simple membre qui anime la date, son titre y mène');

		foreach($cDateEnrollment as $eDateEnrollment) {
			foreach(self::PRIVATE as $property) {
				$this->assertFalse($eDateEnrollment->offsetExists($property), 'la ligne '.$eDateEnrollment['id'].' ne porte pas '.$property);
			}
			$this->assertFalse($eDateEnrollment['user']->notEmpty() and $eDateEnrollment['user']->offsetExists('email'), 'le compte de la ligne '.$eDateEnrollment['id'].' ne porte pas son adresse');
		}

		$this->assertEquals($eSupervisor['id'], $eDateRead['supervisor']['id'], 'la date est celle de sa fiche');

		$this->enrollConfirmed($eDate, $this->eUserTrainer);

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->getCourse($eCourse['id']);

		$fw = new \FailWatch();

		$eCourse->build(['status'], ['status' => Course::DRAFT]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dépublication refusée : '.json_encode($this->getFails($fw))));

		CourseLib::update($eCourse, ['status']);

		$this->actAs($this->eUserTrainer);

		$cDate = $this->getSupervised();

		$this->assertEquals([$eDate['id']], $cDate->getIds(), 'formation dépubliée, la date reste à animer');
		// L'encadrant lit la fiche de sa formation, brouillon compris (décidé le 2026-12-10).
		$this->assertTrue($cDate->first()['course']['isReadable'], 'et son titre mène toujours à la fiche');
		$this->assertEquals(4, $cDate->first()['cDateEnrollmentConfirmed']->count(), 'avec ses quatre personnes confirmées, le formateur compris');

	}

	/**
	 * Une date annulée ou passée, une formation d'un réseau fermé aux formations : plus rien à animer.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();
		$eDatePast = $this->createDate($eCourse, 6);
		$this->setSupervisor($eDatePast, $this->getSupervisorByEmail());
		$eDatePast = $this->moveDate($eDatePast, -2);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id']], $this->getSupervised()->getIds(), 'la date passée n\'est pas lue');
		$this->assertFalse($this->getDate($eDatePast)->assertSupervise(), 'et la porte la refuse');

		$this->setLearning(FALSE);
		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getSupervised()->getIds(), 'réseau fermé aux formations, rien à animer');
		$this->setLearning(TRUE);

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCancel', ['id' => (string)$eDate['id']]), 'la date est annulée');

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getSupervised()->getIds(), 'la date annulée n\'est plus lue');
		$this->assertFalse($this->getDate($eDate)->assertSupervise(), 'et la porte la refuse');

	}

	/**
	 * Sans adhésion au réseau, adhésion sortie ou fiche désactivée, la date n'est pas lue, même si la
	 * fiche reste liée au compte. Le formateur d'une autre date du même réseau ne lit pas celle-ci.
	 */
	public function testHidden(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate, $eSupervisor] = $this->seedTrainer();

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id']], $this->getSupervised()->getIds(), 'le formateur membre lit sa date');

		// Un autre compte, sans fiche, membre du même réseau.
		$eUserOther = $this->createUser('zztest.membre-g71@example.org');
		$this->join($eUserOther, $this->eStructureNetwork, 'member');
		$this->actAs($eUserOther);
		$this->assertEquals([], $this->getSupervised()->getIds(), 'un autre membre du réseau ne lit pas la date');
		$this->assertFalse($this->getDate($eDate)->canSupervise(), 'et la porte la lui refuse');

		$this->actAs($this->eUserAdmin);
		$this->leave($this->eUserTrainer, $this->eStructureNetwork);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getSupervised()->getIds(), 'sorti du réseau, le formateur ne lit plus sa date');
		$this->assertFalse($this->getDate($eDate)->canSupervise(), 'et la porte la refuse');

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');

		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => Supervisor::INACTIVE], 'POST');
		$this->assertTrue($data instanceof \stdClass, 'la fiche est désactivée');

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([], $this->getSupervised()->getIds(), 'fiche désactivée, la date n\'est plus lue');
		$this->assertFalse($this->getDate($eDate)->canSupervise(), 'et la porte la refuse');

	}

	/**
	 * Un compte sans aucune adhésion ne lit rien, sans requête de dates ; une fiche liée au compte dans
	 * un réseau dont il n'est pas membre n'ouvre rien.
	 */
	public function testNoMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer(join: FALSE);

		$this->actAs($this->eUserTrainer);

		$this->assertEquals(0, \structure\MemberLib::getOnline()->count(), 'le formateur n\'a aucune adhésion');
		$this->assertEquals([], $this->getSupervised()->getIds(), 'fiche liée sans adhésion, rien à animer');
		$this->assertFalse($this->getDate($eDate)->canSupervise(), 'et la porte refuse la date');

	}

	/**
	 * Deux réseaux : membre du seul réseau A, le compte a une fiche dans A et une dans B. Seules les
	 * dates de A se lisent, puis celles de B une fois le compte entré dans B. Le réseau B est le
	 * groupe de formation du décor, où le compte entre en étudiant et dont l'admin écrit les fiches ;
	 * sa date est posée hors route, un groupe de formation ne datant pas ses formations.
	 */
	public function testTwoNetworks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();

		$eStructureOther = $this->getCommunity(self::COMMUNITY_EDUCATION);

		$this->actAs($this->eUserAdmin);

		$eSupervisorOther = new Supervisor([
			'community' => $eStructureOther,
			'name' => 'zzTest Formateur B',
			'email' => self::EMAIL_TRAINER,
		]);

		// Hors build() : la fiche de B n'est saisie que pour être liée au compte, ce que `create()` fait
		// par l'adresse vérifiée. build() aurait vérifié le nom et l'adresse, fixés ici.
		SupervisorLib::create($eSupervisorOther);

		$eCourseOther = $this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE);

		// Hors Lib : une date dans une formation d'un groupe de formation, ce que le produit refuse
		// (`Date::acceptWrite()`). Seule la porte du formateur est éprouvée ici : la date de B, animée par
		// la fiche de B, ne doit pas se lire sans adhésion à B.
		$eDateOther = new Date([
			'course' => $eCourseOther,
			'supervisor' => $eSupervisorOther,
			'startAt' => $eDate['startAt'],
			'endAt' => $eDate['endAt'],
		]);
		Date::model()->insert($eDateOther);

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id']], DateLib::getSupervisedOnline()->getIds(), 'la requête ne lit que les réseaux dont le compte est membre');
		$this->assertEquals([$eDate['id']], $this->getSupervised()->getIds(), 'seule la date du réseau A se lit');
		$this->assertFalse($this->getDate($eDateOther)->canSupervise(), 'la porte refuse la date de B');

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $eStructureOther, 'student');

		$this->actAs($this->eUserTrainer);
		$this->assertEquals([$eDate['id'], $eDateOther['id']], $this->getSupervised()->getIds(), 'membre de B, ses deux dates se lisent, dans l\'ordre du calendrier');

	}

	/**
	 * Une fiche de l'équipe Ouvretaferme, sans réseau, liée au compte, n'ouvre jamais la liste.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->eUserTrainer = $this->createUser(self::EMAIL_TRAINER);

		$eDate = new Date([
			'course' => new Course(['community' => new \structure\Structure()]),
			'supervisor' => new Supervisor([
				'user' => $this->eUserTrainer,
				'status' => Supervisor::ACTIVE,
				'community' => new \structure\Structure(),
			]),
		]);

		$this->actAs($this->eUserTrainer);
		$this->assertFalse($eDate->canSupervise(), 'fiche et formation sans réseau, la porte reste fermée');

	}

	/**
	 * Une date sans formateur ferme la porte sans exception, au membre du réseau comme aux autres.
	 */
	public function testNoSupervisor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedTrainer(join: TRUE);

		$eDate = new Date([
			'course' => new Course(['community' => $this->eStructureNetwork]),
			'supervisor' => new Supervisor(),
		]);

		$this->actAs($this->eUserTrainer);
		$this->assertFalse($eDate->canSupervise(), 'date sans formateur, la porte reste fermée');

	}

	/**
	 * Une fiche d'un autre réseau que celui de la formation, que le produit ne pose pas (le formateur se
	 * choisit parmi les personnes de la formation), n'ouvre pas la date, même au membre des deux.
	 */
	public function testOtherNetworkSupervisor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedTrainer();

		$eStructureOther = $this->getCommunity(self::COMMUNITY_EDUCATION);

		$this->actAs($this->eUserAdmin);
		$this->join($this->eUserTrainer, $eStructureOther, 'student');

		$this->actAs($this->eUserTrainer);

		$eDate = $this->getDate($eDate);
		$this->assertTrue($eDate->canSupervise(), 'la fiche du réseau de la formation ouvre la date');

		$eDate['supervisor']['community'] = $eStructureOther;
		$this->assertFalse($eDate->canSupervise(), 'une fiche du groupe de formation ne l\'ouvre pas');

	}

	/**
	 * Le décor : un compte formateur, membre du réseau (sauf `$join` à faux), une fiche du réseau
	 * liée à son adresse, rattachée à la formation et posée sur une date à venir.
	 *
	 * @return array{0: Course, 1: Date, 2: Supervisor}
	 */
	private function seedTrainer(bool $join = TRUE): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$this->eUserTrainer = $this->createUser(self::EMAIL_TRAINER);

		$this->actAs($this->eUserAdmin);

		if($join) {
			$this->join($this->eUserTrainer, $this->eStructureNetwork, 'member');
		}

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => 'zzTest Formateur',
			'role' => 'formateur',
			'description' => '',
			'email' => self::EMAIL_TRAINER,
			'handicap' => '0',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche du formateur est saisie');

		$eSupervisor = $this->getSupervisorByEmail();
		$this->assertEquals($this->eUserTrainer['id'], $eSupervisor['user']['id'], 'la fiche est liée au compte par son adresse vérifiée');

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'le formateur est rattaché à la formation');

		$this->setSupervisor($eDate, $eSupervisor);

		return [$eCourse, $this->getDate($eDate), $eSupervisor];

	}

	private function setSupervisor(Date $eDate, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$eSupervisor['id']
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'le formateur anime la date '.$eDate['id']);

	}

	private function getSupervisorByEmail(): Supervisor {

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail(self::EMAIL_TRAINER)
			->get();

	}

	/**
	 * La date telle que la page la lit, sa fiche comprise.
	 */
	private function getDate(Date $eDate): Date {

		$select = Date::getSelection();
		$select['supervisor'] = ['name', 'user', 'status', 'community'];

		return Date::model()
			->select($select)
			->whereId($eDate['id'])
			->get();

	}

	/**
	 * Les dates de la section « Dates à animer », par la route de Mes formations.
	 */
	private function getSupervised(): \Collection {

		$data = $this->executeView('mes-formations', []);

		if($data instanceof \stdClass) {
			return $data->cDateSupervised;
		}

		throw new \Exception('/mes-formations ne s\'ouvre pas : '.$data);

	}

	private function rename(\user\User $eUser, string $firstName, string $lastName): void {

		$eUser['firstName'] = $firstName;
		$eUser['lastName'] = $lastName;

		\user\UserLib::update($eUser, ['firstName', 'lastName']);

	}

	/**
	 * Le décor bascule la fonctionnalité du réseau par le Lib, sans `build()` : la valeur est celle que
	 * le test veut, le refus d'éteindre se juge dans `CommunityFeature.t.php`.
	 */
	private function setLearning(bool $value): void {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasCommunityLearning'] = $value;

		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		\structure\FeatureLib::forgetAll();

	}

}
?>
