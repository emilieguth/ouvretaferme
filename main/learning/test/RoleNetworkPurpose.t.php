<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Chaque rôle fixe d'un réseau dit ce qu'il permet (`structure\RoleUi::getNetworkPurpose()`), sous son
 * nom dans le choix du rôle d'une invitation, puis sur la page de l'invitation et à l'accueil. Le test
 * joue chaque rôle sur chaque geste que les quatre phrases nomment : ce que la phrase d'un rôle dit lui
 * est ouvert, ce qu'elle tait lui est fermé.
 *
 * Tout compte s'inscrit à une date par la page publique du réseau, qui ne pèse aucun rôle : aucune
 * phrase ne le dit, et le test le joue ouvert aux quatre. Tout membre partage ses structures avec le
 * réseau, et hors de l'équipe (`admin`, `advisor`), le réseau lui propose ses formations dans son
 * espace (`ShareLib::applyMembers()`) : la phrase du Producteur dit ces deux gestes, celle de
 * l'Encadrant y ajoute les siens, celle du Conseiller dit ce que l'équipe ouvre à la place de la
 * proposition, et celle de l'administrateur ce qu'il ajoute au Conseiller.
 *
 * Chaque rôle fixe lit aussi les cultures des producteurs (`productionObserve`), dans la mesure où
 * chacun les ouvre à son public (`structure\CommunityRightLib`, `shareProduction`) : aucune phrase ne
 * le dit, parce que la lecture tient à ce que le producteur a ouvert et non au rôle. La copie d'un
 * plan de culture (`productionExport`), propre à l'équipe, entre dans « accompagner ses structures ».
 *
 * Décor : le réseau G3, où le compte `USER_ADMIN` est conseiller (`LearningNetworkFixtureTest`), une
 * formation en visio ouverte aux membres avec une date et un inscrit, une seconde formation qu'aucune
 * fiche n'encadre, et un compte fictif par rôle. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=RoleNetworkPurpose
 */
class RoleNetworkPurposeTest extends LearningDateFixtureTest {

	const EMAIL_SUPERVISOR = 'zztest.role-encadrant-g199g@example.org';

	/**
	 * Les gestes ouverts à chaque rôle : ceux que sa phrase nomme, et `enroll`, ouvert à tout compte.
	 */
	const OPENED = [
		'admin' => ['invite', 'remove', 'profile', 'directoryPeople', 'directoryProducers', 'memberPage', 'duplicate', 'planCopy', 'createCourse', 'createDate', 'manageEnrollment', 'runDates', 'runOtherDates', 'share', 'enroll'],
		'advisor' => ['directoryPeople', 'directoryProducers', 'memberPage', 'duplicate', 'planCopy', 'createCourse', 'createDate', 'manageEnrollment', 'runDates', 'runOtherDates', 'share', 'enroll'],
		'supervisor' => ['runDates', 'share', 'proposed', 'enroll'],
		'member' => ['share', 'proposed', 'enroll'],
	];

	public function tearDown(): void {

		parent::tearDown();

		// Le cache des rôles vit dans redis, hors de la transaction.
		\structure\RoleLib::deleteCache(new \structure\Structure(['id' => self::COMMUNITY_NETWORK]));

	}

	/**
	 * Les quatre rôles fixes du réseau ont une phrase, un rôle que le réseau crée n'en a pas, et un même
	 * `fqn` hors d'un réseau n'en reçoit pas.
	 */
	public function testPurposes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cRole = \structure\RoleLib::getByStructure($this->eStructureNetwork);

		$fqns = [];

		foreach($cRole as $eRole) {

			if(\structure\RoleUi::getNetworkPurpose($this->eStructureNetwork, $eRole) !== NULL) {
				$fqns[] = $eRole['fqn'];
			}

		}

		sort($fqns);

		$this->assertEquals(['admin', 'advisor', 'member', 'supervisor'], $fqns, 'les rôles fixes du réseau qui ont une phrase');
		$this->assertEquals(NULL, \structure\RoleUi::getNetworkPurpose($this->eStructureNetwork, new \structure\Role(['fqn' => NULL])), 'un rôle créé par le réseau n\'en a pas');
		$this->assertEquals(NULL, \structure\RoleUi::getNetworkPurpose(\structure\StructureLib::getById($this->eStructureFarm['id']), new \structure\Role(['fqn' => 'admin'])), 'l\'administrateur d\'une ferme n\'en a pas');

	}

	/**
	 * Aucun rôle fixe ne se distingue par la lecture des cultures : les quatre portent `productionObserve`,
	 * et ce qu'un producteur montre au réseau, il le choisit par public.
	 */
	public function testCulturesAreNotARoleMatter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach(array_keys(self::OPENED) as $fqn) {

			$eRole = \structure\RoleLib::getOne($this->eStructureNetwork, $fqn);

			$this->assertTrue($eRole->notEmpty() and $eRole['productionObserve'], $fqn.' : lit les cultures que les producteurs ouvrent à son public');

		}

	}

	/**
	 * Chaque rôle joué sur chaque geste nommé par l'une des phrases.
	 */
	public function testGestures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->seed(Course::REMOTE);
		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');
		$eCourse = $this->getCourse($eCourse['id']);

		$eDate = $this->createDate($eCourse, 5);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::REMOTE);

		$this->actAs($this->eUserAdmin);

		$users = [];

		foreach(array_keys(self::OPENED) as $fqn) {

			$users[$fqn] = $this->createUser($fqn === 'supervisor' ? self::EMAIL_SUPERVISOR : 'zztest.role-'.$fqn.'-g199g@example.org');
			$this->join($users[$fqn], $this->eStructureNetwork, $fqn);

		}

		// L'encadrant ne pointe que sur la formation qu'on lui confie, par sa fiche liée à son compte.
		$eSupervisor = $this->createSupervisor('zzTest Encadrant G199g', self::EMAIL_SUPERVISOR);
		$this->assertEquals($users['supervisor']['id'], $eSupervisor['user']['id'], 'la fiche est liée au compte par son adresse vérifiée');
		$this->addStaff($eCourse, $eSupervisor);

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$gestures = [
			'invite' => fn(\structure\Structure $eStructure) => new \structure\Invite(['structure' => $eStructure])->canWrite(),
			'remove' => fn(\structure\Structure $eStructure) => new \structure\Member(['structure' => $eStructure])->canWrite(),
			'profile' => fn(\structure\Structure $eStructure) => $eStructure->canManage(),
			'directoryPeople' => fn(\structure\Structure $eStructure) => new \network\Person(['community' => $eStructure])->canWrite(),
			'directoryProducers' => fn(\structure\Structure $eStructure) => new \network\Producer(['community' => $eStructure])->canWrite(),
			'memberPage' => fn(\structure\Structure $eStructure) => new \structure\Member(['structure' => $eStructure])->canShow(),
			'duplicate' => fn(\structure\Structure $eStructure) => $eStructure->canDuplicate(),
			'planCopy' => fn(\structure\Structure $eStructure) => $eStructure->getMember()['role']['productionExport'],
			'createCourse' => fn(\structure\Structure $eStructure) => CourseLib::getCreateElement($eStructure, Course::REMOTE)->canCreate(),
			'createDate' => fn() => new Date(['course' => $this->getCourse($eCourse['id'])])->canCreate(),
			'manageEnrollment' => fn() => $this->getLine($eDateEnrollment['id'])->canManage(),
			'runDates' => fn() => DateLib::getById($eDate['id'])->canRun(),
			'runOtherDates' => fn() => $this->getCourse($eCourseOther['id'])->canRunDates(),
			'share' => fn(\structure\Structure $eStructure) => $eStructure->canParticipate(),
			'proposed' => fn(\structure\Structure $eStructure, \user\User $eUser) => ShareLib::getNetworkCoursesByUserAndCommunity($eUser, $eStructure)->offsetExists($eCourse['id']),
			// La page publique ne pèse aucun rôle : c'est l'état de la date qui ferme l'inscription.
			'enroll' => fn(\structure\Structure $eStructure, \user\User $eUser) => DateEnrollmentLib::getPublicCreateElement(DateLib::getById($eDate['id']), $eStructureCommunity, $eUser)->acceptPublicCreate(),
		];

		foreach(self::OPENED as $fqn => $opened) {

			$this->actAs($users[$fqn]);

			$eStructure = \structure\StructureLib::getById($this->eStructureNetwork['id']);

			$this->assertEquals($fqn, $eStructure->getMember()['role']['fqn'], $fqn.' : le compte tient le rôle');

			foreach($gestures as $gesture => $play) {
				$this->assertEquals(in_array($gesture, $opened, TRUE), $play($eStructure, $users[$fqn]), $fqn.' : '.$gesture);
			}

		}

	}

	private function createSupervisor(string $name, string $email): Supervisor {

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => $name,
			'role' => 'formateur',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$name.' est saisie');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail($email)
			->get();

	}

	private function addStaff(Course $eCourse, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche est rattachée à la formation');

	}

}
?>
