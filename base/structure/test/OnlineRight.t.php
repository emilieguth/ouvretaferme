<?php
namespace structure;

/**
 * Les droits de la personne en ligne que porte `Structure` (`isMember()`, `isRole()`, `canManage()` et les droits
 * nommés qui en dérivent), et leurs formes `*By()`, jugés sur une table de réponses fixée profil par profil.
 *
 * Ces méthodes se lisent les unes par les autres, et un rangement qui change la voie d'une seule change ce que des
 * centaines de gardes de pages valident. La table dit ce que chaque profil reçoit : une réponse qui bouge fait
 * rougir le cas en nommant la méthode et le profil.
 *
 * Profils : l'administrateur de F1, un salarié de F1 (planning limité, sans la vente), ce salarié passé au rôle de
 * F1 qui vend sans administrer, un compte qui n'adhère à rien, personne en ligne, le même compte dans l'équipe
 * Ouvretaferme (`UserSetting::$admin`), qui n'ouvre pas une structure productrice, et ce compte de l'équipe listé
 * dans `StructureSetting::$visitorUsers`, à qui le réseau G3 prête le rôle d'administrateur. Une dernière table
 * juge les formes `*By()` sur une autre personne que celle en ligne, qui lisent son adhésion écrite.
 *
 * La liste des visiteurs et les administrateurs du site se posent par affectation et se remettent après chaque
 * méthode. Isolation : la transaction de `\dev\TransactionTest` couvre le journal de l'administration, que la visite
 * écrit.
 *
 * Lancement : dev/test package=structure file=OnlineRight
 */
class OnlineRightTest extends \dev\TransactionTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_EMPLOYEE = 'decor.f1.planning@example.org';
	const EMAIL_OUTSIDER = 'decor.sans.structure@example.org';

	private \user\User $eUserAdmin;
	private \user\User $eUserEmployee;
	private \user\User $eUserOutsider;

	private Role $eRoleSeller;

	private \user\User $eUserInitial;
	private array $visitorUsersInitial;
	private array $adminInitial;

	private ?string $decorFailure = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->visitorUsersInitial = StructureSetting::$visitorUsers;
		$this->adminInitial = \user\UserSetting::$admin;

		// Un décor absent n'arrête pas le fichier ici : chaque cas le signale par `assertDecorPresent()`.
		try {
			$this->readDecor();
		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function setUp(): void {

		parent::setUp();

		// Ni la liste de l'installation ni un test joué avant ne décident du profil : les comptes du test en sortent.
		StructureSetting::$visitorUsers = [];
		$users = ($this->decorFailure === NULL) ? [$this->eUserAdmin['id'], $this->eUserEmployee['id'], $this->eUserOutsider['id']] : [];
		\user\UserSetting::$admin = array_values(array_diff($this->adminInitial, $users));
		MemberLib::clearCache();

	}

	public function tearDown(): void {

		$this->restore();

		parent::tearDown();

	}

	public function finalize(): void {
		$this->restore();
	}

	private function restore(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);
		StructureSetting::$visitorUsers = $this->visitorUsersInitial;
		\user\UserSetting::$admin = $this->adminInitial;
		MemberLib::clearCache();

	}

	public function testAdmin(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		$this->connect($this->eUserAdmin);

		$this->assertAnswers($this->getStructure(FixtureLib::F1), self::all(TRUE), 'administrateur de F1');

		// Une structure vide n'a pas d'adhésion à lire : chaque droit rend FALSE.
		$eStructure = new Structure();

		$this->assertEquals([FALSE, FALSE, FALSE, FALSE, FALSE, FALSE], [
			$eStructure->isMember(),
			$eStructure->isRole('selling'),
			$eStructure->canManage(),
			$eStructure->canPersonalData(),
			$eStructure->canCommunication(),
			$eStructure->canWriteSelling(),
		], 'administrateur de F1 sur une structure vide');

	}

	public function testEmployee(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		$this->connect($this->eUserEmployee);

		$this->assertAnswers($this->getStructure(FixtureLib::F1), [
			'isMember' => TRUE,
			'isRole planning limité' => TRUE,
			'isRole planning complet' => FALSE,
			'isRole selling' => FALSE,
			'canManage' => FALSE,
			'canPersonalData' => FALSE,
			'canCommunication' => FALSE,
			'canWriteSelling' => FALSE,
			'getMemberBy en ligne' => TRUE,
			'isRoleBy en ligne' => FALSE,
			'canManageBy en ligne' => FALSE,
			'canWriteSellingBy en ligne' => FALSE,
		], 'salarié de F1');

	}

	public function testSeller(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		// Sans `build()` ni `MemberLib::update()` : le test change le rôle d'une adhésion du décor dans sa transaction,
		// vers un rôle de F1, ce que l'étape `known` de `build()` aurait vérifié.
		Member::model()
			->whereStructure(FixtureLib::F1)
			->whereUser($this->eUserEmployee)
			->update(['role' => $this->eRoleSeller]);

		$this->connect($this->eUserEmployee);

		$this->assertAnswers($this->getStructure(FixtureLib::F1), [
			'isMember' => TRUE,
			'isRole planning limité' => FALSE,
			'isRole planning complet' => TRUE,
			'isRole selling' => TRUE,
			'canManage' => FALSE,
			'canPersonalData' => FALSE,
			'canCommunication' => FALSE,
			'canWriteSelling' => TRUE,
			'getMemberBy en ligne' => TRUE,
			'isRoleBy en ligne' => TRUE,
			'canManageBy en ligne' => FALSE,
			'canWriteSellingBy en ligne' => TRUE,
		], 'vendeur de F1 qui n\'administre pas');

	}

	public function testOutsider(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		$this->connect($this->eUserOutsider);

		$this->assertAnswers($this->getStructure(FixtureLib::F1), self::all(FALSE), 'non-membre de F1');

	}

	public function testNobodyOnline(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		// Un appel anonyme ou en ligne de commande : aucun droit, ni sur la personne en ligne ni par les formes `*By()`.
		$this->connect(new \user\User());

		$this->assertAnswers($this->getStructure(FixtureLib::F1), self::all(FALSE), 'personne en ligne, sur F1');

	}

	public function testTeamOnProducer(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		\user\UserSetting::$admin[] = $this->eUserOutsider['id'];
		StructureSetting::$visitorUsers = [$this->eUserOutsider['id']];
		$this->connect($this->eUserOutsider);

		$this->assertTrue($this->eUserOutsider->isSuperAccount(), 'le compte est de l\'équipe Ouvretaferme');
		$this->assertAnswers($this->getStructure(FixtureLib::F1), self::all(FALSE), 'équipe Ouvretaferme sur F1, qui ne prête rien à une structure productrice');

	}

	public function testTeamVisitorOnNetwork(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		$eStructure = $this->getStructure(FixtureLib::G3);

		$this->connect($this->eUserOutsider);
		$this->assertAnswers($eStructure, self::all(FALSE), 'équipe Ouvretaferme hors de la liste des visiteurs, sur G3');

		\user\UserSetting::$admin[] = $this->eUserOutsider['id'];
		StructureSetting::$visitorUsers = [$this->eUserOutsider['id']];
		$this->connect($this->eUserOutsider);

		$this->assertTrue($eStructure->getMember()->isVisitor(), 'G3 prête son rôle d\'administrateur au compte de l\'équipe listé');
		$this->assertAnswers($eStructure, self::all(TRUE), 'équipe Ouvretaferme listée dans les visiteurs, sur G3');

	}

	/**
	 * Les formes `*By()` sur une autre personne lisent son adhésion écrite, quel que soit le compte en ligne.
	 */
	public function testOtherPerson(): void {

		if($this->assertDecorPresent($this->decorFailure === NULL, 'décor des tests de F1 et G3 : '.$this->decorFailure) === FALSE) {
			return;
		}

		$eStructure = $this->getStructure(FixtureLib::F1);

		$this->connect($this->eUserOutsider);

		$this->assertEquals([
			'getMemberBy administrateur' => TRUE,
			'canManageBy administrateur' => TRUE,
			'canWriteSellingBy administrateur' => TRUE,
			'getMemberBy salarié' => TRUE,
			'canManageBy salarié' => FALSE,
			'isRoleBy salarié planning limité' => TRUE,
			'canWriteSellingBy salarié' => FALSE,
		], [
			'getMemberBy administrateur' => $eStructure->getMemberBy($this->eUserAdmin)->notEmpty(),
			'canManageBy administrateur' => $eStructure->canManageBy($this->eUserAdmin),
			'canWriteSellingBy administrateur' => $eStructure->canWriteSellingBy($this->eUserAdmin),
			'getMemberBy salarié' => $eStructure->getMemberBy($this->eUserEmployee)->notEmpty(),
			'canManageBy salarié' => $eStructure->canManageBy($this->eUserEmployee),
			'isRoleBy salarié planning limité' => $eStructure->isRoleBy($this->eUserEmployee, 'planning', Role::LIMITED),
			'canWriteSellingBy salarié' => $eStructure->canWriteSellingBy($this->eUserEmployee),
		], 'un non-membre en ligne qui demande les droits d\'une autre personne de F1');

		$this->assertFalse($eStructure->canManage(), 'la personne en ligne garde les siens');

	}

	/**
	 * @param array<string, bool> $expected
	 */
	private function assertAnswers(Structure $eStructure, array $expected, string $profile): void {

		$answers = [
			'isMember' => $eStructure->isMember(),
			'isRole planning limité' => $eStructure->isRole('planning', Role::LIMITED),
			'isRole planning complet' => $eStructure->isRole('planning', Role::FULL),
			'isRole selling' => $eStructure->isRole('selling'),
			'canManage' => $eStructure->canManage(),
			'canPersonalData' => $eStructure->canPersonalData(),
			'canCommunication' => $eStructure->canCommunication(),
			'canWriteSelling' => $eStructure->canWriteSelling(),
			'getMemberBy en ligne' => $eStructure->getMemberBy(\user\ConnectionLib::getOnline())->notEmpty(),
			'isRoleBy en ligne' => $eStructure->isRoleBy(\user\ConnectionLib::getOnline(), 'selling'),
			'canManageBy en ligne' => $eStructure->canManageBy(\user\ConnectionLib::getOnline()),
			'canWriteSellingBy en ligne' => $eStructure->canWriteSellingBy(\user\ConnectionLib::getOnline()),
		];

		$changed = array_keys(array_diff_assoc(array_map(intval(...), $answers), array_map(intval(...), $expected)));

		$this->assertEquals([], $changed, 'réponse changée pour '.$profile.' : '.implode(', ', $changed));

	}

	/**
	 * @return array<string, bool>
	 */
	private static function all(bool $value): array {

		return array_fill_keys([
			'isMember', 'isRole planning limité', 'isRole planning complet', 'isRole selling', 'canManage',
			'canPersonalData', 'canCommunication', 'canWriteSelling',
			'getMemberBy en ligne', 'isRoleBy en ligne', 'canManageBy en ligne', 'canWriteSellingBy en ligne',
		], $value);

	}

	/**
	 * Les identifiants d'utilisateur et de rôle changent d'une base à l'autre : ils se lisent par le courriel et par
	 * les droits du rôle.
	 */
	private function readDecor(): void {

		$gaps = FixtureLib::check([FixtureLib::F1, FixtureLib::G3]);

		if($gaps !== []) {
			throw new \Exception(implode(' ; ', $gaps));
		}

		$emails = [self::EMAIL_ADMIN, self::EMAIL_EMPLOYEE, self::EMAIL_OUTSIDER];

		$cUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('IN', $emails)
			->getCollection(index: 'email');

		foreach($emails as $email) {

			if($cUser->offsetExists($email) === FALSE) {
				throw new \Exception('le compte '.$email.' est absent');
			}

		}

		$this->eUserAdmin = $cUser[self::EMAIL_ADMIN];
		$this->eUserEmployee = $cUser[self::EMAIL_EMPLOYEE];
		$this->eUserOutsider = $cUser[self::EMAIL_OUTSIDER];

		if(Member::model()->whereUser($this->eUserOutsider)->exists()) {
			throw new \Exception('le compte '.self::EMAIL_OUTSIDER.' adhère à une structure');
		}

		$eRoleAdmin = $this->readRole($this->eUserAdmin);
		$eRoleEmployee = $this->readRole($this->eUserEmployee);

		if($eRoleAdmin->empty() or $eRoleAdmin['admin'] === FALSE) {
			throw new \Exception('le compte '.self::EMAIL_ADMIN.' n\'administre pas F1');
		}

		if($eRoleEmployee->empty() or $eRoleEmployee['admin'] or $eRoleEmployee['planning'] !== Role::LIMITED or $eRoleEmployee['selling']) {
			throw new \Exception('le compte '.self::EMAIL_EMPLOYEE.' n\'est pas salarié de F1 au planning limité, sans la vente');
		}

		$this->eRoleSeller = Role::model()
			->select(['id'])
			->whereStructure(FixtureLib::F1)
			->whereAdmin(FALSE)
			->wherePlanning(Role::FULL)
			->whereSelling(TRUE)
			->get();

		if($this->eRoleSeller->empty()) {
			throw new \Exception('F1 n\'a aucun rôle qui vend au planning complet sans administrer');
		}

	}

	// Lu en SQL et non par `Structure` : la table de réponses ne s'appuie pas sur ce qu'elle juge.
	private function readRole(\user\User $eUser): Role {

		return Role::model()
			->select(['admin', 'planning', 'selling'])
			->join(Member::model(), 'm1.id = m2.role')
			->where('m2.structure', FixtureLib::F1)
			->where('m2.status', Member::IN)
			->where('m2.user', $eUser)
			->get();

	}

	private function connect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		MemberLib::clearCache();

	}

	private function getStructure(int $structure): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($structure)
			->get();

	}

}
?>
