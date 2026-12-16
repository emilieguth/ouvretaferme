<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'écriture d'une formation se garde par le droit `learning` du rôle (chantier rôles des encadrants,
 * lot 2), et non plus par le `fqn` du rôle (`Role::isStaff()`). Le lot ne change rien de ce que
 * chacun peut faire : l'administrateur et le conseiller ont le droit entier, tout autre rôle ne l'a
 * pas, et un rôle d'encadrement (`LIMITED`) n'écrit pas davantage.
 *
 * Les gardes éprouvées sont celles qui sont passées au droit : `Course::canWrite()`,
 * `Faq::canWrite()`, `Supervisor::canRead()`, `EnrollmentQuestion::canRead()` et l'entrée des pages
 * d'équipe de `page/community.p.php`, puis au lot 3 la vue d'équipe de la liste des formations et de
 * leur calendrier. Pour chaque personne, `Member::isStaff()`, la garde d'avant, rend la même réponse,
 * sauf pour un rôle sans `fqn` au droit entier, que l'écran des rôles d'un réseau donne depuis le lot 3 :
 * ce cas témoin prouve que chaque garde lit bien le droit et non le `fqn`.
 *
 * Décor : le réseau G3, où le compte `USER_ADMIN` est conseiller (`LearningNetworkFixtureTest`), et les
 * comptes fictifs de `LearningDateFixtureTest`. Le reste s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=CourseWriteRole
 */
class CourseWriteRoleTest extends LearningDateFixtureTest {

	private ?int $structureSubscriptionInitial;

	/**
	 * G3 tient le temps du test la place du réseau dont les rôles règlent les formations
	 * (`Structure::acceptLearningRoles()`) : en dev, ce réseau n'est pas celui du décor, et
	 * `createRole()` n'y construirait pas le droit `learning`.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;
		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

		// Le cache des rôles vit dans redis, hors de la transaction : un rôle créé par le test y resterait.
		\structure\RoleLib::deleteCache(new \structure\Structure(['id' => self::COMMUNITY_NETWORK]));

	}

	public function testWriters(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$eRoleAdvisor = \structure\RoleLib::getOne($this->eStructureNetwork, 'advisor');

		if($this->assertDecorPresent($eRoleAdvisor['learning'] === \structure\Role::FULL, 'le conseiller du réseau '.self::COMMUNITY_NETWORK.' a le droit entier sur les formations (migration/2026-11-16-reseau-role-formations.md)') === FALSE) {
			return;
		}

		$eUserNetworkAdmin = $this->createUser('zztest.encadrant-admin@example.org');
		$this->join($eUserNetworkAdmin, $this->eStructureNetwork, 'admin');

		$eUserMember = $this->createUser('zztest.encadrant-membre@example.org');
		$this->join($eUserMember, $this->eStructureNetwork, 'member');

		$eUserLimited = $this->createUser('zztest.encadrant-limite@example.org');
		$this->joinRole($eUserLimited, $this->createRole(\structure\Role::LIMITED));

		$eUserFull = $this->createUser('zztest.encadrant-complet@example.org');
		$this->joinRole($eUserFull, $this->createRole(\structure\Role::FULL));

		foreach([
			'conseiller' => [$this->eUserAdmin, TRUE, TRUE],
			'administrateur du réseau' => [$eUserNetworkAdmin, TRUE, TRUE],
			'membre' => [$eUserMember, FALSE, FALSE],
			'rôle sans fqn en encadrement' => [$eUserLimited, FALSE, FALSE],
			'non-membre' => [$this->eUserReader, FALSE, FALSE],
			// Le seul cas où l'ancienne garde et la nouvelle diffèrent.
			'rôle sans fqn au droit entier' => [$eUserFull, TRUE, FALSE],
		] as $who => [$eUser, $expected, $staff]) {

			$this->actAs($eUser);

			$eMember = \structure\StructureLib::getById($this->eStructureNetwork['id'])->getMember();

			$this->assertEquals($staff, $eMember->isStaff(), $who.' : la garde d\'avant');

			$this->assertEquals($expected, $this->getCourse($eCourse['id'])->canWrite(), $who.' : écrit la formation');
			$this->assertEquals($expected, new Faq(['community' => $this->eStructureNetwork])->canWrite(), $who.' : écrit la FAQ');
			$this->assertEquals($expected, new Supervisor(['community' => $this->eStructureNetwork])->canRead(), $who.' : lit les encadrants');
			$this->assertEquals($expected, new EnrollmentQuestion(['community' => $this->eStructureNetwork])->canRead(), $who.' : lit les questions d\'inscription');

			$result = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/encadrants', ['id' => (string)$this->eStructureNetwork['id']]);
			$this->assertEquals($expected, $result instanceof \stdClass, $who.' : entre dans les pages d\'équipe ('.(is_string($result) ? $result : 'vue').')');

			// La vue d'équipe de la liste est la seule à compter les avis nouveaux, celle d'un membre lisant
			// les formations que le réseau lui ouvre.
			$result = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', ['id' => (string)$this->eStructureNetwork['id']]);
			$this->assertEquals($expected, ($result instanceof \stdClass and property_exists($result, 'reviewsNew')), $who.' : voit la liste des formations en équipe ('.(is_string($result) ? $result : 'vue').')');

			$result = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);
			$this->assertEquals($expected, ($result instanceof \stdClass and $result->isTeam), $who.' : voit le calendrier en équipe ('.(is_string($result) ? $result : 'vue').')');

		}

	}

	/**
	 * Un rôle de réseau sans `fqn`, au droit donné, comme l'écran des rôles le crée.
	 */
	private function createRole(string $learning): \structure\Role {

		$eRole = \structure\RoleLib::getCreateElement($this->eStructureNetwork);

		$fw = new \FailWatch();

		$eRole->build(\structure\RoleLib::getPropertiesCreate()($eRole), ['name' => 'zzTest '.$learning, 'learning' => $learning], new \PropertyList('create'));

		$fw->validate();

		\structure\RoleLib::create($eRole);

		return $eRole;

	}

	private function joinRole(\user\User $eUser, \structure\Role $eRole): void {

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureNetwork,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

	}

}
?>
