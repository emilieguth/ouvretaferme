<?php
namespace structure;

/**
 * Le droit d'un rôle sur les formations d'un réseau (`Role.learning`, chantier rôles des encadrants,
 * lot 2) : un rôle neuf ne l'a pas, l'administrateur et le conseiller le reçoivent entier à la
 * création de la structure, et `grants()` le lit comme la comptabilité.
 *
 * Les rôles de `createForStructure()` s'écrivent dans la transaction du test, sur un réseau (G3),
 * un groupe de formation (G2) et une ferme (F3) du décor : les rôles déjà en base ne disent rien de ce
 * que la création décide aujourd'hui, et les deux premiers ont été mis à `full` par la migration.
 *
 * L'écran des rôles d'un réseau (lot 3) : il n'existe que pour le réseau de
 * `LearningSetting::$structureSubscription` quand il a les formations, n'y règle que ce droit, et seul
 * un administrateur du réseau y crée un rôle. Le compte qui administre G3 le temps du test est
 * l'administrateur de la ferme F1, membre producteur de G3 au décor, promu dans la transaction : G3
 * n'a pas d'administrateur parmi ses membres.
 *
 * Lancement : dev/test package=structure file=RoleLearning
 */
class RoleLearningTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Role::model();
	}

	private ?int $structureSubscriptionInitial;

	/**
	 * G3 tient le temps du test la place du réseau dont les rôles règlent les formations
	 * (`Structure::acceptLearningRoles()`) : en dev, ce réseau n'est pas celui du décor.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = \learning\LearningSetting::$structureSubscription;
		\learning\LearningSetting::$structureSubscription = FixtureLib::G3;

	}

	public function tearDown(): void {

		\learning\LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

		// Le cache des rôles vit dans redis, hors de la transaction : un rôle créé par le test y resterait.
		RoleLib::deleteCache(new Structure(['id' => FixtureLib::G3]));

		\user\ConnectionLib::setOnline(new \user\User());
		$this->forgetMemoization();

	}

	public function testCreateForStructure(): void {

		foreach([
			FixtureLib::G3 => ['admin' => Role::FULL, 'advisor' => Role::FULL, 'member' => Role::DENIED, 'supervisor' => Role::LIMITED],
			FixtureLib::G2 => ['admin' => Role::FULL, 'student' => Role::DENIED],
			FixtureLib::F3 => ['admin' => Role::FULL, 'ghost' => Role::DENIED],
		] as $structure => $expected) {

			$eStructure = Structure::model()
				->select(['id', 'type', 'communityType'])
				->whereId($structure)
				->get();

			if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure '.$structure.' du décor') === FALSE) {
				continue;
			}

			// Les rôles du décor s'effacent dans la transaction du test : `createForStructure()` nomme ses
			// rôles comme eux, et le UNIQUE (structure, name) refuserait la seconde écriture.
			Role::model()->whereStructure($eStructure)->delete();

			RoleLib::createForStructure($eStructure);

			$cRole = Role::model()
				->select(['fqn', 'name', 'admin', 'learning'])
				->whereStructure($eStructure)
				->getCollection();

			// Le cache des rôles vit dans redis, hors de la transaction : vidé, il se relit sur les rôles
			// que l'annulation rend à la base.
			RoleLib::deleteCache($eStructure);

			$learning = [];
			$withoutFqn = [];

			foreach($cRole as $eRole) {

				if($eRole['fqn'] !== NULL) {
					$learning[$eRole['fqn']] = $eRole['learning'];
				} else {
					$withoutFqn[] = $eRole['learning'];
				}

			}

			ksort($learning);
			ksort($expected);

			$this->assertEquals($expected, $learning, 'structure '.$structure.' : le droit de chaque rôle nommé');
			$this->assertEquals([], array_values(array_diff($withoutFqn, [Role::DENIED])), 'structure '.$structure.' : aucun rôle sans fqn ne le reçoit');

		}

	}

	/**
	 * Le rôle fixe Encadrant d'un réseau neuf (décidé le 2026-12-05) : les droits du rôle sur mesure
	 * « Formateur » que s'était donné le réseau de `LearningSetting::$structureSubscription`, l'encadrement
	 * des formations et les fermes vues comme un producteur, rien d'autre. Fixe, il ne se modifie ni ne
	 * se supprime, et il n'est pas de l'équipe du réseau.
	 */
	public function testSupervisorOfNewNetwork(): void {

		$eStructure = $this->getStructure(FixtureLib::G3);

		if($this->assertDecorPresent($eStructure->isNetwork(), 'le réseau G3 du décor') === FALSE) {
			return;
		}

		// Les rôles du décor s'effacent dans la transaction du test, comme dans testCreateForStructure().
		Role::model()->whereStructure($eStructure)->delete();

		RoleLib::createForStructure($eStructure);
		RoleLib::deleteCache($eStructure);

		$eRole = Role::model()
			->select(Role::getSelection())
			->whereStructure($eStructure)
			->whereFqn('supervisor')
			->get();

		$this->assertTrue($eRole->notEmpty(), 'le réseau naît avec le rôle fixe Encadrant');

		if($eRole->empty()) {
			return;
		}

		$this->assertEquals('Encadrant', $eRole['name'], 'son nom');

		$this->assertEquals([
			'admin' => FALSE,
			'visibility' => Role::PUBLIC,
			'sections' => Role::ALL,
			'learning' => Role::LIMITED,
			'productionObserve' => TRUE,
			'productionExport' => FALSE,
			'productionAnalyze' => FALSE,
			'planning' => Role::DENIED,
			'selling' => FALSE,
			'commercialisationAnalyze' => FALSE,
			'accounting' => Role::DENIED,
			'accountingAnalyze' => FALSE,
		], $eRole->extracts(['admin', 'visibility', 'sections', 'learning', 'productionObserve', 'productionExport', 'productionAnalyze', 'planning', 'selling', 'commercialisationAnalyze', 'accounting', 'accountingAnalyze']), 'ses droits, ceux du rôle sur mesure qu\'il remplace');

		$this->assertFalse($eRole->isStaff(), 'il n\'est pas de l\'équipe du réseau');
		$this->assertFalse($eRole->acceptUpdate(), 'il ne se modifie pas');
		$this->assertFalse($eRole->acceptDelete(), 'ni ne se supprime');

		$this->assertFalse(RoleLib::createSupervisor($eStructure), 'un réseau qui l\'a ne le reçoit pas une seconde fois');

	}

	/**
	 * La reprise des réseaux créés avant le rôle fixe : elle le pose où il manque, une fois, refuse un
	 * réseau dont un rôle sur mesure porte déjà le nom, et ne touche à rien d'autre qu'un réseau.
	 */
	public function testCreateSupervisor(): void {

		$eStructure = $this->getStructure(FixtureLib::G3);
		$eStructureFarm = $this->getStructure(FixtureLib::F3);

		if($this->assertDecorPresent($eStructure->isNetwork() and $eStructureFarm->notEmpty(), 'le réseau G3 et la ferme F3 du décor') === FALSE) {
			return;
		}

		// Le réseau du décor tel qu'avant le rôle fixe, dans la transaction du test : aucun membre ne le porte,
		// un réseau du décor n'en recevant que par un test.
		Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->delete();
		RoleLib::deleteCache($eStructure);

		$this->assertTrue(RoleLib::createSupervisor($eStructure), 'le réseau reçoit le rôle fixe');
		$this->assertEquals(1, Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->count(), 'une fois');
		$this->assertFalse(RoleLib::createSupervisor($eStructure), 'et pas au second passage');

		Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->delete();

		$eRoleCustom = RoleLib::getCreateElement($eStructure);
		$eRoleCustom['name'] = 'Encadrant';
		$eRoleCustom['learning'] = Role::LIMITED;

		// Hors build(), qui aurait vérifié la longueur du nom et la valeur de `learning` : le nom est celui
		// que le rôle fixe prend, et c'est la collision que le cas éprouve.
		RoleLib::create($eRoleCustom);

		$refused = FALSE;

		try {
			RoleLib::createSupervisor($eStructure);
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un rôle sur mesure du même nom arrête la reprise sur ce réseau');

		$refused = FALSE;

		try {
			RoleLib::createSupervisor($eStructureFarm);
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'une ferme ne reçoit pas le rôle');

	}

	/**
	 * Le script de reprise passe le réseau qu'un rôle sur mesure « Encadrant » empêche, au lieu de lever et d'arrêter
	 * `data/upgrade` avec tous les scripts qui le suivent, et son contrôle ne le compte pas parmi ceux qui restent.
	 */
	public function testMigrationPassesCustomName(): void {

		$eStructure = $this->getStructure(FixtureLib::G3);

		if($this->assertDecorPresent($eStructure->isNetwork(), 'le réseau G3 du décor') === FALSE) {
			return;
		}

		$script = require LIME_DIRECTORY.'/migration/2026-12-05-reseau-role-encadrant.php';

		Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->delete();
		RoleLib::deleteCache($eStructure);

		$this->assertFalse($script->check(), 'le réseau sans le rôle fixe reste à reprendre');

		$eRoleCustom = RoleLib::getCreateElement($eStructure);
		$eRoleCustom['name'] = 'Encadrant';
		$eRoleCustom['learning'] = Role::LIMITED;

		// Hors build(), comme dans testCreateSupervisor() : le nom est celui que le rôle fixe prend.
		RoleLib::create($eRoleCustom);

		$refused = FALSE;

		try {
			$script->run();
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertFalse($refused, 'la reprise passe le réseau sans lever');
		$this->assertFalse(Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->exists(), 'il ne reçoit pas le rôle fixe');
		$this->assertEquals(1, Role::model()->whereStructure($eStructure)->whereName('Encadrant')->count(), 'il garde son rôle sur mesure');
		$this->assertTrue($script->check(), 'le contrôle ne le compte plus');

		RoleLib::delete($eRoleCustom);

		$this->assertFalse($script->check(), 'sans le rôle sur mesure, il redevient à reprendre');

		$script->run();

		$this->assertTrue(Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->exists(), 'et la reprise lui pose le rôle fixe');
		$this->assertTrue($script->check(), 'jouée');

	}

	/**
	 * Le rôle sur mesure « Formateur » aux droits du rôle fixe : son membre et son invitation passent
	 * Encadrant, puis il disparaît. Rejouée, la reprise ne fait rien.
	 */
	public function testMergeTrainerIntoSupervisor(): void {

		[$eStructure, $eMember, $eRoleTrainer] = $this->placeTrainer(Role::LIMITED);

		if($eStructure->empty()) {
			return;
		}

		$eInvite = new Invite([
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'email' => NULL,
			'memberRole' => $eRoleTrainer,
			'notifyEmail' => FALSE
		]);

		InviteLib::create($eInvite);

		$this->assertEquals('ready', RoleLib::getTrainerMerge($eStructure)['status'], 'le réseau est prêt à passer');

		$merge = RoleLib::mergeTrainerIntoSupervisor($eStructure);

		$this->assertEquals(['merged', [$eMember['id']], [$eInvite['id']]], [$merge['status'], $merge['cMember']->getIds(), $merge['cInvite']->getIds()], 'un membre et une invitation passés');

		$fqnMember = Member::model()
			->select(['role' => ['fqn']])
			->whereId($eMember['id'])
			->get()['role']['fqn'];

		$fqnInvite = Invite::model()
			->select(['memberRole' => ['fqn']])
			->whereId($eInvite['id'])
			->get()['memberRole']['fqn'];

		$this->assertEquals(['supervisor', 'supervisor'], [$fqnMember, $fqnInvite], 'le membre et son invitation passent Encadrant');
		$this->assertFalse(Role::model()->whereId($eRoleTrainer['id'])->exists(), 'le rôle sur mesure est supprimé');
		$this->assertEquals('none', RoleLib::mergeTrainerIntoSupervisor($eStructure)['status'], 'rejouée, la reprise ne fait rien');

	}

	/**
	 * Un rôle sur mesure « Formateur » aux droits différents, ou un réseau sans le rôle fixe : la reprise ne
	 * déplace personne et ne supprime rien, l'équipe de Ouvretaferme tranchant.
	 */
	public function testMergeTrainerLeavesOthers(): void {

		[$eStructure, $eMember, $eRoleTrainer] = $this->placeTrainer(Role::DENIED);

		if($eStructure->empty()) {
			return;
		}

		$this->assertEquals('rights', RoleLib::mergeTrainerIntoSupervisor($eStructure)['status'], 'des droits différents arrêtent la reprise');
		$this->assertTrue(Member::model()->whereId($eMember['id'])->whereRole($eRoleTrainer)->exists(), 'le membre garde son rôle');
		$this->assertTrue(Role::model()->whereId($eRoleTrainer['id'])->exists(), 'le rôle sur mesure reste');

		$eRoleTrainer['learning'] = Role::LIMITED;
		RoleLib::update($eRoleTrainer, ['learning']);

		Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->delete();
		RoleLib::deleteCache($eStructure);

		$this->assertEquals('supervisor', RoleLib::mergeTrainerIntoSupervisor($eStructure)['status'], 'un réseau sans le rôle fixe est passé');
		$this->assertTrue(Member::model()->whereId($eMember['id'])->whereRole($eRoleTrainer)->exists(), 'et son membre garde son rôle');

	}

	/**
	 * Un rôle sur mesure « Formateur » aux droits différents : la reprise le supprime quand personne ne le
	 * porte ni ne l'attend par une invitation (décidé le 2026-12-05).
	 */
	public function testMergeTrainerDeletesEmptyRole(): void {

		[$eStructure, , $eRoleTrainer] = $this->placeTrainer(Role::DENIED, FALSE);

		if($eStructure->empty()) {
			return;
		}

		$this->assertEquals('ready', RoleLib::getTrainerMerge($eStructure)['status'], 'le rôle vide est prêt à partir malgré ses droits');

		$merge = RoleLib::mergeTrainerIntoSupervisor($eStructure);

		$this->assertEquals(['merged', 0, 0], [$merge['status'], $merge['cMember']->count(), $merge['cInvite']->count()], 'il est supprimé sans rien déplacer');
		$this->assertFalse(Role::model()->whereId($eRoleTrainer['id'])->exists(), 'le rôle sur mesure n\'existe plus');
		$this->assertEquals('none', RoleLib::mergeTrainerIntoSupervisor($eStructure)['status'], 'rejouée, la reprise ne fait rien');

	}

	/**
	 * Le réseau G3 avec son rôle fixe Encadrant et un rôle sur mesure « Formateur », que porte le compte
	 * decor.f2.admin quand `$withMember` le demande, un réseau vide quand le décor manque.
	 */
	private function placeTrainer(string $learning, bool $withMember = TRUE): array {

		$eStructure = $this->getStructure(FixtureLib::G3);
		$eUserMember = $this->getUser('decor.f2.admin@example.org');

		if($this->assertDecorPresent($eStructure->isNetwork() and $eUserMember->notEmpty(), 'le réseau G3 et le compte decor.f2.admin du décor') === FALSE) {
			return [new Structure(), new Member(), new Role()];
		}

		$eMember = MemberLib::getByUserAndStructure($eUserMember, $eStructure);

		if($this->assertDecorPresent($eMember->notEmpty(), 'decor.f2.admin membre de G3') === FALSE) {
			return [new Structure(), new Member(), new Role()];
		}

		RoleLib::createSupervisor($eStructure);

		$eRoleTrainer = RoleLib::getCreateElement($eStructure);
		$eRoleTrainer['name'] = 'Formateur';
		$eRoleTrainer['learning'] = $learning;

		// Hors build(), qui aurait vérifié la valeur de `learning` sur le seul réseau qui règle ses rôles : le
		// cas éprouve des droits écrits avant que l'écran les borne.
		RoleLib::create($eRoleTrainer);

		if($withMember) {

			// Hors build(), dont les étapes `known` et `staff` auraient vérifié que le rôle appartient au groupe
			// et qu'aucun sous-groupe ne vient avec lui : il vient d'y être créé, et aucun sous-groupe n'est posté.
			$eMember['role'] = $eRoleTrainer;
			MemberLib::update($eMember, ['role']);

		}

		return [$eStructure, $eMember, $eRoleTrainer];

	}

	public function testGrants(): void {

		foreach([
			[FALSE, Role::FULL, TRUE],
			[FALSE, Role::LIMITED, TRUE],
			[FALSE, Role::DENIED, FALSE],
			[TRUE, Role::DENIED, TRUE],
		] as [$admin, $learning, $expected]) {

			$eRole = new Role([
				'admin' => $admin,
				'accounting' => Role::DENIED,
				'learning' => $learning,
			]);

			$this->assertEquals($expected, $eRole->grants('learning'), 'admin '.var_export($admin, TRUE).', learning '.$learning);

		}

	}

	public function testAcceptRoles(): void {

		foreach([
			FixtureLib::F3 => TRUE,
			FixtureLib::B1 => FALSE,
			FixtureLib::A1 => FALSE,
			FixtureLib::G2 => FALSE,
			FixtureLib::G3 => TRUE,
		] as $structure => $expected) {

			$eStructure = $this->getStructure($structure);

			if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure '.$structure.' du décor') === FALSE) {
				continue;
			}

			$this->assertEquals($expected, $eStructure->acceptRoles(), 'structure '.$structure.' : l\'écran des rôles');
			$this->assertEquals($expected, RoleLib::getCreateElement($eStructure)->acceptCreate(), 'structure '.$structure.' : la création d\'un rôle');

		}

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);

		if($this->assertDecorPresent($eStructureNetwork->acceptLearning(), 'le réseau G3 a les formations') === FALSE) {
			return;
		}

		$eStructureNetwork->conf(Feature::class)['hasCommunityLearning'] = FALSE;

		$this->assertFalse($eStructureNetwork->acceptRoles(), 'un réseau sans les formations n\'a pas d\'écran des rôles');
		$this->assertFalse(RoleLib::getCreateElement($eStructureNetwork)->acceptCreate(), 'ni de création de rôle');

	}

	public function testRightsOfNetwork(): void {

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);
		$eStructureFarm = $this->getStructure(FixtureLib::F3);

		if($this->assertDecorPresent($eStructureNetwork->notEmpty() and $eStructureFarm->notEmpty(), 'le réseau G3 et la ferme F3 du décor') === FALSE) {
			return;
		}

		$this->assertEquals(['learning' => ['learning']], RoleLib::getRights($eStructureNetwork), 'un réseau ne règle que les formations');
		$this->assertEquals(['name', 'learning'], RoleLib::getPropertiesCreate()(RoleLib::getCreateElement($eStructureNetwork)), 'l\'écran construit le nom et le droit');
		$this->assertEquals(['name', 'learning'], RoleLib::getPropertiesCreate('api')(RoleLib::getCreateElement($eStructureNetwork)), 'l\'API aussi');

		$rights = array_merge(...array_values(RoleLib::getRights($eStructureFarm)));

		$this->assertTrue(in_array('planning', $rights, TRUE), 'une ferme garde ses droits');
		$this->assertFalse(in_array('learning', $rights, TRUE), 'sans celui des formations');

		$this->assertTrue(RoleLib::getCreateElement($eStructureNetwork)['productionObserve'], 'un rôle de réseau voit les fermes comme un producteur');
		$this->assertFalse(RoleLib::getCreateElement($eStructureFarm)['productionObserve'], 'un rôle de ferme part du défaut');

	}

	/**
	 * Un réseau qui a les formations mais n'est pas celui de `LearningSetting::$structureSubscription`
	 * n'a ni écran des rôles ni droit à y régler : la fiche d'un membre ne montre pas la ligne des
	 * formations, et l'écran comme l'API ne construisent que le nom. G7 tient la place du réseau
	 * désigné, G3 celle d'un autre réseau.
	 */
	public function testOtherNetworkHasNoLearningRights(): void {

		\learning\LearningSetting::$structureSubscription = FixtureLib::G7;

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);
		$eStructureDesignated = $this->getStructure(FixtureLib::G7);

		if($this->assertDecorPresent($eStructureNetwork->acceptLearning() and $eStructureDesignated->acceptLearning(), 'les réseaux G3 et G7 du décor, avec les formations') === FALSE) {
			return;
		}

		$this->assertTrue(is_int($eStructureNetwork['id']), 'l\'identifiant lu en base est un entier, que la comparaison stricte au réglage demande');

		$this->assertFalse($eStructureNetwork->acceptLearningRoles(), 'un autre réseau ne règle pas les formations de ses rôles');
		$this->assertFalse($eStructureNetwork->acceptRoles(), 'ni n\'a d\'écran des rôles');
		$this->assertFalse(RoleLib::getCreateElement($eStructureNetwork)->acceptCreate(), 'ni de création de rôle');
		$this->assertEquals([], RoleLib::getRights($eStructureNetwork), 'aucun droit à montrer sur la fiche d\'un membre');
		$this->assertEquals(['name'], RoleLib::getPropertiesUpdate()(RoleLib::getCreateElement($eStructureNetwork)), 'l\'écran ne construit que le nom');
		$this->assertEquals(['name'], RoleLib::getPropertiesUpdate('api')(RoleLib::getCreateElement($eStructureNetwork)), 'l\'API aussi');

		$this->assertTrue($eStructureDesignated->acceptLearningRoles(), 'le réseau désigné règle les formations de ses rôles');
		$this->assertTrue($eStructureDesignated->acceptRoles(), 'et a son écran des rôles');
		$this->assertEquals(['learning' => ['learning']], RoleLib::getRights($eStructureDesignated), 'et le droit des formations à régler');

	}

	/**
	 * Le réglage à NULL, comme dans le bac à sable : aucun réseau ne règle les formations de ses rôles,
	 * sans erreur.
	 */
	public function testNoDesignatedNetwork(): void {

		\learning\LearningSetting::$structureSubscription = NULL;

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);

		if($this->assertDecorPresent($eStructureNetwork->acceptLearning(), 'le réseau G3 a les formations') === FALSE) {
			return;
		}

		$this->assertFalse($eStructureNetwork->acceptLearningRoles(), 'aucun réseau désigné');
		$this->assertFalse($eStructureNetwork->acceptRoles(), 'aucun écran des rôles sur un réseau');
		$this->assertEquals([], RoleLib::getRights($eStructureNetwork), 'aucun droit à régler');

		$eStructureFarm = $this->getStructure(FixtureLib::F3);

		$this->assertTrue($eStructureFarm->acceptRoles(), 'une ferme garde son écran des rôles');

	}

	/**
	 * Hors du réseau désigné, l'administrateur et le conseiller gardent le droit complet sur les
	 * formations que la création du réseau leur a donné : ils écrivent toujours une formation
	 * (`Course::canWrite()`), seul l'écran qui règle ce droit disparaît. L'administrateur est celui de
	 * F1, promu sur G3 le temps du test comme dans `testNetworkAdminCreatesRole()`.
	 */
	public function testOtherNetworkKeepsLearningWrite(): void {

		\learning\LearningSetting::$structureSubscription = FixtureLib::G7;

		$eUserAdmin = $this->getUser('decor.f1.admin@example.org');
		$eUserAdvisor = $this->getUser('decor.g3.conseiller@example.org');
		$eStructureNetwork = $this->getStructure(FixtureLib::G3);

		if($this->assertDecorPresent($eStructureNetwork->acceptLearning() and $eUserAdmin->notEmpty() and $eUserAdvisor->notEmpty(), 'le réseau G3 avec les formations, les comptes decor.f1.admin et decor.g3.conseiller') === FALSE) {
			return;
		}

		if($this->assertDecorPresent($this->promote($eUserAdmin, $eStructureNetwork), 'decor.f1.admin membre de G3') === FALSE) {
			return;
		}

		foreach([
			'administrateur' => $eUserAdmin,
			'conseiller' => $eUserAdvisor,
		] as $who => $eUser) {

			$this->actAs($eUser);

			$eStructure = $this->getStructure(FixtureLib::G3);

			$this->assertFalse($eStructure->acceptRoles(), $who.' : le réseau n\'a pas d\'écran des rôles');
			$this->assertTrue($eStructure->getMember()->isRole('learning', Role::FULL), $who.' : garde le droit complet sur les formations');
			$this->assertTrue(new \learning\Course(['community' => $eStructure])->canWrite(), $who.' : écrit une formation du réseau');

		}

	}

	/**
	 * Le chemin de l'écran : `RolePage` valide `canCreate` et `acceptCreate`, construit par `build()` les
	 * propriétés de `getPropertiesCreate()`, puis appelle `RoleLib::create()`.
	 */
	public function testNetworkAdminCreatesRole(): void {

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);
		$eUserAdmin = $this->getUser('decor.f1.admin@example.org');

		if($this->assertDecorPresent($eStructureNetwork->notEmpty() and $eUserAdmin->notEmpty(), 'le réseau G3 et le compte decor.f1.admin du décor') === FALSE) {
			return;
		}

		if($this->assertDecorPresent($this->promote($eUserAdmin, $eStructureNetwork), 'decor.f1.admin membre de G3') === FALSE) {
			return;
		}

		$this->actAs($eUserAdmin);

		$eRole = RoleLib::getCreateElement($this->getStructure(FixtureLib::G3));

		$this->assertTrue($eRole->canCreate(), 'un administrateur du réseau crée un rôle');
		$this->assertTrue($eRole->acceptCreate(), 'sur un réseau qui a les formations');

		$fw = new \FailWatch();

		$eRole->build(RoleLib::getPropertiesCreate()($eRole), ['name' => 'zzTest Encadrant', 'learning' => Role::LIMITED], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'build() accepte le nom et le droit');

		RoleLib::create($eRole);

		$eRoleSaved = Role::model()
			->select(['name', 'fqn', 'admin', 'learning', 'productionObserve', 'planning', 'accounting'])
			->whereId($eRole['id'])
			->get();

		$this->assertEquals(Role::LIMITED, $eRoleSaved['learning'], 'le droit posé');
		$this->assertTrue($eRoleSaved['productionObserve'], 'le rôle voit les fermes comme un producteur');
		$this->assertEquals([NULL, FALSE, Role::DENIED, Role::DENIED], [$eRoleSaved['fqn'], $eRoleSaved['admin'], $eRoleSaved['planning'], $eRoleSaved['accounting']], 'et rien d\'autre');

		$fw = new \FailWatch();

		$eRoleWrong = RoleLib::getCreateElement($this->getStructure(FixtureLib::G3));
		$eRoleWrong->build(RoleLib::getPropertiesCreate()($eRoleWrong), ['name' => 'zzTest Faux', 'learning' => 'teacher'], new \PropertyList('create'));

		$this->assertTrue($fw->has('Role::learning.check'), 'une valeur hors de l\'enum est refusée');

	}

	/**
	 * Rôles et invitations restent à l'administrateur : un rôle sans `fqn` au droit complet sur les
	 * formations n'en crée pas d'autre, n'invite pas et ne change pas un rôle. C'est ce qui empêche qu'un
	 * droit complet se donne à soi-même ou à un autre.
	 */
	public function testOnlyAdminGrants(): void {

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);
		$eUserMember = $this->getUser('decor.f2.admin@example.org');
		$eUserAdvisor = $this->getUser('decor.g3.conseiller@example.org');

		if($this->assertDecorPresent($eStructureNetwork->notEmpty() and $eUserMember->notEmpty() and $eUserAdvisor->notEmpty(), 'le réseau G3, ses comptes decor.f2.admin et decor.g3.conseiller') === FALSE) {
			return;
		}

		$eRoleFull = RoleLib::getCreateElement($eStructureNetwork);
		$eRoleFull['name'] = 'zzTest Complet';
		$eRoleFull['learning'] = Role::FULL;

		// Hors build(), qui aurait vérifié la longueur du nom et la valeur de `learning` : les deux sont
		// écrites ici en dur, et la saisie est éprouvée par testNetworkAdminCreatesRole() ; ce test éprouve
		// ce que peut ensuite celui qui reçoit le rôle.
		RoleLib::create($eRoleFull);

		$eMember = MemberLib::getByUserAndStructure($eUserMember, $eStructureNetwork);

		if($this->assertDecorPresent($eMember->notEmpty(), 'decor.f2.admin membre de G3') === FALSE) {
			return;
		}

		// Hors build(), dont les étapes `known` et `staff` auraient vérifié que le rôle appartient au groupe
		// et qu'un rôle d'encadrement ne vient pas avec des sous-groupes : il vient d'y être créé, et aucun
		// sous-groupe n'est posté.
		$eMember['role'] = $eRoleFull;
		MemberLib::update($eMember, ['role']);

		foreach([
			'rôle sans fqn au droit complet' => $eUserMember,
			'conseiller' => $eUserAdvisor,
		] as $who => $eUser) {

			$this->actAs($eUser);

			$eStructure = $this->getStructure(FixtureLib::G3);

			$this->assertTrue($eStructure->getMember()->isRole('learning', Role::FULL), $who.' : a le droit complet sur les formations');
			$this->assertFalse($eStructure->canManage(), $who.' : n\'administre pas le réseau');
			$this->assertFalse(RoleLib::getCreateElement($eStructure)->canCreate(), $who.' : ne crée pas de rôle');
			$this->assertFalse(new Invite(['structure' => $eStructure])->canCreate(), $who.' : n\'invite pas');
			$this->assertFalse(new Member(['structure' => $eStructure])->canUpdate(), $who.' : ne change le rôle de personne');

		}

	}

	/**
	 * Les membres d'un réseau dont l'un porte un rôle ajouté par l'onglet Rôles se rangent dans une
	 * section nommée par le nom de ce rôle : il n'a pas de `fqn`, et l'annuaire levait une TypeError en
	 * nommant la section par lui (contre-recette du 2026-11-17). La donnée est celle de la page, préparée
	 * par `CommunityAction` (`main/Lime.s.php`).
	 */
	public function testMembersOfAddedRole(): void {

		$eStructureNetwork = $this->getStructure(FixtureLib::G3);
		$eUserMember = $this->getUser('decor.f2.admin@example.org');

		if($this->assertDecorPresent($eStructureNetwork->notEmpty() and $eUserMember->notEmpty(), 'le réseau G3 et le compte decor.f2.admin du décor') === FALSE) {
			return;
		}

		$eMember = MemberLib::getByUserAndStructure($eUserMember, $eStructureNetwork);

		if($this->assertDecorPresent($eMember->notEmpty(), 'decor.f2.admin membre de G3') === FALSE) {
			return;
		}

		$eRoleAdded = RoleLib::getCreateElement($eStructureNetwork);
		$eRoleAdded['name'] = 'zzTest Encadrant';
		$eRoleAdded['learning'] = Role::LIMITED;

		// Hors build(), qui aurait vérifié la longueur du nom et la valeur de `learning` : les deux sont
		// écrites ici en dur, et la saisie est éprouvée par testNetworkAdminCreatesRole() ; ce cas lit
		// l'annuaire de celui qui reçoit le rôle.
		RoleLib::create($eRoleAdded);

		// Hors build(), dont les étapes `known` et `staff` auraient vérifié que le rôle appartient au groupe
		// et qu'un rôle d'encadrement ne vient pas avec des sous-groupes : il vient d'y être créé, et aucun
		// sous-groupe n'est posté.
		$eMember['role'] = $eRoleAdded;
		MemberLib::update($eMember, ['role']);

		RoleLib::deleteCache($eStructureNetwork);

		$cRole = RoleLib::getByStructure($eStructureNetwork);
		$ccMember = MemberLib::getByStructure($eStructureNetwork);

		$sections = [];

		foreach(StructureCommunityUi::getMembersOrder($eStructureNetwork, $ccMember, $cRole) as [$label, $cMember]) {
			$sections[$label] = $cMember->getColumnCollection('user')->getIds();
		}

		$this->assertTrue(array_key_exists('zzTest Encadrant', $sections), 'une section se nomme par le nom du rôle ajouté');
		$this->assertEquals([$eUserMember['id']], $sections['zzTest Encadrant'] ?? NULL, 'et ne range que le membre qui le porte');

	}

	private function getStructure(int $id): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($id)
			->get();

	}

	private function getUser(string $email): \user\User {
		return \user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get();
	}

	/**
	 * L'administrateur de G3 le temps du test, par le rôle `admin` du réseau.
	 */
	private function promote(\user\User $eUser, Structure $eStructure): bool {

		$eMember = MemberLib::getByUserAndStructure($eUser, $eStructure);

		if($eMember->empty()) {
			return FALSE;
		}

		RoleLib::deleteCache($eStructure);

		// Hors build(), dont les étapes `known` et `staff` auraient vérifié que le rôle appartient au groupe
		// et qu'un rôle d'encadrement ne vient pas avec des sous-groupes : il est lu sur ce groupe même, et
		// aucun sous-groupe n'est posté.
		$eMember['role'] = RoleLib::getOne($eStructure, 'admin');
		MemberLib::update($eMember, ['role']);

		return TRUE;

	}

	private function actAs(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);

		$this->forgetMemoization();

	}

	/**
	 * La structure connectée, ses fonctionnalités et les rôles du membre se mémoïsent dans le processus :
	 * chaque statique reprend sa valeur de départ, comme dans `CommunityDashboardTest::forgetMemoization()`.
	 */
	private function forgetMemoization(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

	/**
	 * Un rôle créé sans la propriété reçoit `denied`, défaut du schéma : un rôle que se donne une
	 * structure n'écrit pas ses formations sans qu'on le lui accorde.
	 */
	public function testDefault(): void {

		$this->assertEquals(Role::DENIED, Role::model()->getDefaultValue('learning'), 'défaut du modèle');

	}

}
?>
