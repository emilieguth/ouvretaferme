<?php
namespace amap;

/**
 * Le bureau d'une AMAP : ses rôles, passer la main, et ce qui garde la place du dernier
 * administrateur (lot C5, puis lot ADM du 17/09).
 *
 * Ce qui s'y prouve :
 * 1. une AMAP naît avec les rôles Administrateur, Producteur et Référent, et plus Client ;
 * 2. sur une AMAP, « Changer le rôle » n'existe plus (Q2 du lot ADM, « Retirer Producteur ») : ni le
 *    geste, ni pour une requête forgée, que la page refuse. Passer la main, c'est inviter un
 *    administrateur puis se faire retirer par lui. Une boutique et une ferme gardent le geste ;
 * 3. personne ne change son propre rôle, seul administrateur ou non : ni l'écran, ni la liste des
 *    propriétés qu'une requête pourrait écrire ;
 * 4. personne ne se retire lui-même ;
 * 5. le rôle Producteur, que le code relit par son `fqn`, ne se modifie ni ne se supprime, et
 *    `Role::isProducer()` / `Member::isProducer()` le reconnaissent, lui seul ;
 * 6. l'écran « Le bureau » ne liste que les administrateurs, les Producteurs ayant leur page, et
 *    les producteurs de l'AMAP disent quelles structures chaque administrateur fait livrer. Le filtre
 *    est recopié ici depuis `structure/page/member.p.php`, que le test n'exécute pas : si la page
 *    cessait de filtrer, ce contrôle resterait vert. L'écran s'appelle « Le bureau » sur une AMAP
 *    et « Équipe » sur une ferme ;
 * 7. le geste de retrait parle du bureau sur une AMAP et de l'équipe sur une ferme ;
 * 8. sur une AMAP, `Invite::isAmapRoleImposed()` est vraie quand le lien porte un rôle, fausse sans ; le
 *    panneau au rôle imposé le nomme dans son titre (D1), poste le rôle en champ caché et
 *    retire la limite d'utilisations ;
 * 9. après « Sortir du bureau », le message parle du bureau ; une invitation
 *    Administrateur d'AMAP est reconnue par `Invite::isAmapAdmin()`, qui choisit à l'acceptation la
 *    phrase de ce que le rôle tient (lot 1, `e5-5`), une invitation Producteur ou de ferme non ;
 *
 * ⚠️ **Aucune garde « dernier administrateur » n'est écrite, et c'est voulu** : les points 2 à 4
 * ferment chacun un chemin, et l'API refuse tout membre administrateur avant `build()`
 * (`MemberApiTest::testAdminCanNotBeWritten()`). Aucun chemin séquentiel ne vide donc la place.
 * Reste la course de deux administrateurs qui se retirent l'un l'autre au même instant, que rien ne
 * ferme sans verrou, comme pour `MemberLib::leave()`.
 *
 * Décor : l'AMAP semée par AmapFixtureTest, dont le compte `self::USER` est l'administrateur ; le second
 * administrateur est le compte fictif sans structure, posé dans la transaction de la méthode.
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=Bureau
 */
class BureauTest extends AmapFixtureTest {

	/**
	 * Une structure qui n'existe pas : `createForStructure()` n'écrit que des rôles, et les poser
	 * sur l'AMAP semée buterait sur ceux qu'elle porte déjà (`UNIQUE(structure, name)`). Hors de la
	 * plage des identifiants, et annulée avec la transaction.
	 */
	const STRUCTURE_FICTITIOUS = 4000000000;

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\RoleLib::deleteCache(new \structure\Structure(['id' => self::STRUCTURE_FICTITIOUS]));

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	public function testAmapRolesAreAdminProducerReferent(): void {

		$eStructure = new \structure\Structure([
			'id' => self::STRUCTURE_FICTITIOUS,
			'type' => \structure\Structure::AMAP
		]);

		// Les rôles sont des lignes de la structure fictive, qui les écrit et les relit
		[$cRole, $fqnsProposed] = $this->inStructure($eStructure, function() use($eStructure) {

			\structure\RoleLib::createForStructure($eStructure);

			$cRole = \structure\Role::model()
				->select('fqn', 'name', 'admin', 'visibility')
				->whereStructure($eStructure)
				->getCollection(index: 'fqn');

			return [$cRole, \structure\RoleLib::getByStructure($eStructure)->getColumn('fqn')];

		});

		$fqns = array_keys($cRole->getArrayCopy());
		sort($fqns);

		$this->assertEquals(['admin', 'producer', 'referent'], $fqns, 'Administrateur, Producteur et Référent, et plus Client');
		$this->assertEquals(\structure\RoleUi::getFqn('referent'), $cRole['referent']['name'], 'le Référent porte son nom');
		$this->assertTrue($cRole['admin']['admin'], 'seul le rôle admin administre');
		$this->assertFalse($cRole['referent']['admin'], 'pas le Référent');
		$this->assertEquals(\structure\Role::PRIVATE, $cRole['referent']['visibility'], 'le Référent est privé : il se désigne, il ne s\'invite ni ne s\'attribue');
		$this->assertEquals(\structure\Role::PUBLIC, $cRole['producer']['visibility'], 'le Producteur reste public');

		sort($fqnsProposed);

		$this->assertEquals(['admin', 'producer'], $fqnsProposed, 'l\'invitation ne propose qu\'Administrateur et Producteur');

	}

	public function testNoRoleChangeOnAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eRoleProducer = \structure\RoleLib::getOne($eStructureAmap, 'producer');

		$this->addAdmin($this->userEmployee);

		$eMemberFirst = $this->getMember(self::USER);

		$this->connect($this->userEmployee);

		$this->assertTrue($eMemberFirst->canUpdateRole(), 'le témoin : le second administrateur a le droit de changer le rôle du premier');
		$this->assertFalse($eMemberFirst->acceptUpdateRole(), 'mais une AMAP n\'accepte plus de changement de rôle');
		$this->assertFalse($eMemberFirst->assertUpdateRole(), 'donc le geste n\'existe pas');
		$this->assertEquals([], \structure\MemberLib::getPropertiesUpdate()($eMemberFirst), 'et une requête forgée n\'a aucune propriété à écrire');

		$action = $this->runPage('structure/member:doUpdate', ['id' => $eMemberFirst['id'], 'role' => $eRoleProducer['id']]);

		$wrong = new \ReflectionProperty(\NotAction::class, 'wrong');

		$this->assertTrue($action instanceof \NotExpectedAction and str_contains((string)$wrong->getValue($action), 'can not validate acceptUpdateRole'), 'la vraie action refuse le POST forgé, sur acceptUpdateRole');
		$this->assertEquals('admin', $this->getMember(self::USER)['role']['fqn'], 'et le premier reste administrateur');

		// Passer la main : le second administrateur retire le premier.
		\structure\MemberLib::delete($this->getMember(self::USER));

		$this->assertTrue($this->getMember(self::USER)->empty(), 'passer la main, c\'est retirer l\'autre administrateur');

		$this->connect(self::USER);

		$this->assertFalse($eStructureAmap->canManage(), 'qui n\'administre plus l\'AMAP');

	}

	/**
	 * Le témoin du point 2 : une boutique n'a qu'un rôle, Administrateur, et garde pourtant le geste,
	 * comme avant le lot. La boutique est la première du décor, lue et non créée ; ses deux
	 * administrateurs de test sont posés dans la transaction.
	 */
	public function testShopKeepsRoleChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureShop = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId('IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereType(\structure\Structure::SHOP)
			->whereStatus(\structure\Structure::ACTIVE)
			->sort(['id' => SORT_ASC])
			->get();

		if($eStructureShop->empty()) {
			$this->assertFail('aucune boutique active dans le décor : le témoin ne peut pas se poser');
			return;
		}

		$eRoleAdmin = \structure\RoleLib::getOne($eStructureShop, 'admin');

		foreach([$this->userEmployee, $this->userProducer] as $user) {
			// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
			$this->inStructure($eStructureShop, fn() => \structure\MemberLib::create(new \structure\Member([
				'user' => $this->getUser($user),
				'structure' => $eStructureShop,
				'role' => $eRoleAdmin,
				'status' => \structure\Member::IN
			])));
		}

		$this->connect($this->userEmployee);

		// Le membre est une ligne de la boutique, qui le lit
		$eMember = $this->inStructure($eStructureShop, fn() => \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($eStructureShop)
			->whereUser($this->userProducer)
			->get());

		$eMember['structure'] = $eStructureShop;

		$this->assertEquals(1, \structure\RoleLib::getByStructure($eStructureShop)->count(), 'le témoin : une boutique n\'a qu\'un rôle à attribuer');
		$this->assertTrue($eMember->acceptUpdateRole(), 'une boutique accepte le changement de rôle');
		$this->assertTrue($eMember->assertUpdateRole(), 'et le geste existe');
		$this->assertEquals(['role'], \structure\MemberLib::getPropertiesUpdate()($eMember), 'la requête peut écrire le rôle');

		$ccMember = $this->getMembers($eStructureShop);

		\hr\PresenceLib::fillUsers($eStructureShop, $ccMember->getColumnCollection('user'));
		$eStructureShop['admins'] = \structure\MemberLib::countAdminsByStructure($eStructureShop);

		$html = new \structure\MemberUi()->getManage($eStructureShop, $ccMember, new \Collection(), new \Collection());

		$this->assertTrue(str_contains($html, 'href="/structure/member:update?id='.$eMember['id'].'"'), 'la roue de la boutique mène au changement de rôle');

		$action = $this->runPage('structure/member:doUpdate', ['id' => $eMember['id'], 'role' => $eRoleAdmin['id']]);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'et la vraie action l\'accepte ('.$action->getMessage().')');

	}

	public function testNobodyChangesTheirOwnRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eMember = $this->getMember(self::USER);

		$this->assertTrue($this->getStructure($this->amap)->canManage(), 'le témoin : il administre l\'AMAP');
		$this->assertFalse($eMember->canUpdateRole(), 'seul administrateur, il ne change pas son propre rôle');
		$this->assertEquals([], \structure\MemberLib::getPropertiesUpdate()($eMember), 'et une requête forgée n\'a aucune propriété à écrire');

		$this->addAdmin($this->userEmployee);
		$this->connect(self::USER);

		$eMember = $this->getMember(self::USER);

		$this->assertFalse($eMember->canUpdateRole(), 'à deux administrateurs non plus');
		$this->assertEquals([], \structure\MemberLib::getPropertiesUpdate()($eMember), 'ni par une requête forgée');

	}

	public function testNobodyRemovesThemself(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->addAdmin($this->userEmployee);
		$this->connect(self::USER);

		$fw = new \FailWatch();

		\structure\MemberLib::delete($this->getMember(self::USER));

		$this->assertTrue($fw->has('Member::deleteItself'), 'un administrateur ne se retire pas lui-même, même à deux');
		$this->assertTrue($this->getMember(self::USER)->notEmpty(), 'et reste membre');

	}

	public function testIsProducerReadsTheRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		foreach(['producer' => TRUE, 'admin' => FALSE, 'referent' => FALSE] as $fqn => $expected) {

			$eRole = \structure\RoleLib::getOne($eStructureAmap, $fqn);

			if($eRole->empty()) {
				$this->assertFail('l\'AMAP semée ne porte pas de rôle '.$fqn.' : le décor ne prouve rien');
				continue;
			}

			$this->assertEquals($expected, $eRole->isProducer(), 'Role::isProducer() sur le rôle '.$fqn);

			\structure\MemberLib::create(new \structure\Member([
				'user' => $this->getUser($this->userEmployee),
				'structure' => $eStructureAmap,
				'role' => $eRole,
				'status' => \structure\Member::IN
			]));

			$this->assertEquals($expected, $this->getMember($this->userEmployee)->isProducer(), 'Member::isProducer() sur un membre au rôle '.$fqn.', relu par Member::getSelection()');

			\structure\MemberLib::delete($this->getMember($this->userEmployee));

		}

		$this->assertFalse(new \structure\Member()->isProducer(), 'un membre vide n\'est pas producteur');

		// Le rôle délégué vide est le cas majoritaire des invitations (793 MEMBER sur 1 118 sans rôle
		// en dev le 2026-09-13, `memberRole` étant nullable) : `Role::isProducer()` exige son `fqn`
		// et lèverait sur lui.
		$eInvite = new \structure\Invite([
			'type' => \structure\Invite::MEMBER,
			'structure' => $eStructureAmap,
			'memberRole' => new \structure\Role()
		]);

		try {
			$this->assertFalse($eInvite->isAmapProducer(), 'une invitation MEMBER sur une AMAP sans rôle n\'est pas une invitation Producteur');
		} catch(\Throwable $e) {
			$this->assertFail('Invite::isAmapProducer() lève sur une invitation MEMBER d\'AMAP sans rôle : '.$e->getMessage());
		}

	}

	public function testProducerRoleIsNotWritable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eRole = \structure\RoleLib::getOne($this->getStructure($this->amap), 'producer');

		if($eRole->empty()) {
			$this->assertFail('l\'AMAP semée ne porte pas de rôle producer : le décor ne prouve rien');
			return;
		}

		$this->assertFalse($eRole['admin'], 'le rôle Producteur n\'administre pas : le refus ne peut venir que du fqn');
		$this->assertEquals(\structure\Role::PUBLIC, $eRole['visibility'], 'et il est public');

		$this->assertFalse($eRole->acceptUpdate(), 'le rôle Producteur ne se modifie pas');
		$this->assertFalse($eRole->acceptDelete(), 'ni ne se supprime');

		$eRoleWithoutFqn = new \structure\Role($eRole->getArrayCopy());
		$eRoleWithoutFqn['fqn'] = NULL;

		$this->assertTrue($eRoleWithoutFqn->acceptUpdate(), 'le même rôle sans fqn se modifie : le refus vient bien du fqn');

	}

	public function testAdministrationListsAdminsOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureFarm = $this->getStructure($this->structureFirst);
		$eRoleAdmin = \structure\RoleLib::getOne($eStructureAmap, 'admin');

		// Un second administrateur qui fait livrer deux structures : la colonne Structure reste utile.
		$this->addAdmin($this->userProducer);

		ProducerLib::create(new Producer([
			'amap' => $eStructureAmap,
			'producer' => $eStructureFarm,
			'user' => $this->getUser($this->userProducer)
		]));

		ProducerLib::create(new Producer([
			'amap' => $eStructureAmap,
			'producer' => $this->getStructure($this->structureSecond),
			'user' => $this->getUser($this->userProducer)
		]));

		// Un Producteur : il est sur la page Producteurs, et pas ici.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'status' => \structure\Member::IN
		]));

		$this->connect(self::USER);

		$this->assertEquals(2, \structure\MemberLib::getByStructure($eStructureAmap)->count(), 'le témoin : sans filtre, deux groupes, les administrateurs et les Producteurs');

		$ccMember = $this->getMembers($eStructureAmap, $eRoleAdmin);

		$this->assertEquals([$eRoleAdmin['id']], $ccMember->getKeys(), 'filtré sur le rôle Administrateur, un seul groupe');
		$this->assertEquals([self::USER, $this->userProducer], array_values(array_intersect([self::USER, $this->userProducer, $this->userEmployee], $ccMember[$eRoleAdmin['id']]->getColumnCollection('user')->getIds())), 'les deux administrateurs, sans le Producteur');

		$cProducer = ProducerLib::getByAmap($eStructureAmap);

		$structuresDelivered = $cProducer
			->find(fn(Producer $eProducer) => $eProducer['user']['id'] === $this->userProducer)
			->getColumnCollection('producer')
			->getIds();
		sort($structuresDelivered);

		$structuresExpected = [$this->structureFirst, $this->structureSecond];
		sort($structuresExpected);

		$this->assertEquals($structuresExpected, $structuresDelivered, 'l\'administrateur fait livrer ses deux structures');

	}

	public function testLeaveAndEscapedName(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->addAdmin($this->userEmployee);
		$this->connect(self::USER);

		$amap = $this->renderBureau();

		$this->assertTrue(str_contains($amap, 'data-ajax="/structure/member:doDelete"'), 'la sortie ouverte mène au retrait');

		$amap = $this->renderBureau([$this->userEmployee => 'Gîte & Pré']);

		$this->assertTrue(str_contains($amap, 'Gîte &amp; Pré'), 'le titre de la roue encode le nom une fois');
		$this->assertFalse(str_contains($amap, 'Gîte &amp;amp; Pré'), 'et une seule');

		$eMemberEmployee = $this->getMember($this->userEmployee);
		$eMemberEmployee['user']['firstName'] = NULL;
		$eMemberEmployee['user']['lastName'] = 'Gîte & Pré';
		$eMemberEmployee['cRole'] = \structure\RoleLib::getByStructure($eMemberEmployee['structure']);
		$eMemberEmployee['roleRights'] = \structure\RoleLib::getRights($eMemberEmployee['structure']);

		$this->assertEquals('Gîte &amp; Pré', new \structure\MemberUi()->update($eMemberEmployee, $this->getStructure($this->amap))->title, 'le titre du panneau de rôle encode le nom une fois');

	}

	public function testInvitePanelWithImposedRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertTrue($this->buildInvite($eStructureAmap, 'producer')->isAmapRoleImposed(), 'sur une AMAP, le rôle porté par le lien est imposé');
		$this->assertFalse($this->buildInvite($eStructureAmap, NULL)->isAmapRoleImposed(), 'sans rôle dans le lien, rien n\'est imposé, et le rôle vide ne lève pas');

		$producer = $this->renderInvite($eStructureAmap, 'producer');

		$this->assertTrue(str_contains($producer, 'name="memberRole" type="hidden"'), 'le rôle voyage en champ caché');
		$this->assertFalse(str_contains($producer, 'name="memberRole" type="radio"'), 'aucun bouton radio ne poste un autre rôle');
		$this->assertTrue(str_contains($producer, 'name="limit"'), 'la limite d\'utilisations reste');

		// Le titre du panneau devient celui de l'onglet : le nom de l'AMAP n'y est pas collé, il vient dessous.
		$panel = new \structure\InviteUi()->createMember($this->buildInvite($eStructureAmap, 'admin'));

		$this->assertEquals(
			[s("Inviter un administrateur"), \structure\StructureUi::getPanelHeader($eStructureAmap)],
			[$panel->title, $panel->subTitle],
			'le nom de l\'AMAP est collé au titre du panneau au lieu de venir dessous'
		);

		$admin = $this->renderInvite($eStructureAmap, 'admin');

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="email")(?=[^>]*required)[^>]*>/', $admin), 'le champ de l\'adresse la réclame');
		$this->assertFalse(str_contains($admin, 'name="limit"'), 'la limite d\'utilisations, sans objet pour un administrateur, ne se rend pas');

		$free = $this->renderInvite($eStructureAmap, NULL);

		$this->assertTrue(str_contains($free, 'name="memberRole" type="radio"'), 'sans rôle imposé, le choix du rôle reste');

		$farm = $this->renderInvite($this->getStructure($this->structureFirst), NULL);

		$this->assertTrue(str_contains($farm, 'invite-email-admin'), 'sur une ferme, l\'avertissement Administrateur porte la classe que le rôle coché révèle');

	}

	/** @param string[] $lastNames Noms posés en mémoire sur les membres, par id d'utilisateur. */
	private function renderBureau(array $lastNames = []): string {

		$eStructureAmap = $this->getStructure($this->amap);
		$ccMember = $this->getMembers($eStructureAmap, \structure\RoleLib::getOne($eStructureAmap, 'admin'));
		$cProducer = ProducerLib::getByAmap($eStructureAmap);

		foreach($ccMember as $cMember) {
			foreach($cMember as $eMember) {
				$eMember['cProducer'] = $cProducer->find(fn(Producer $eProducer) => $eProducer['user']->is($eMember['user']));
				if(array_key_exists($eMember['user']['id'], $lastNames)) {
					$eMember['user']['firstName'] = NULL;
					$eMember['user']['lastName'] = $lastNames[$eMember['user']['id']];
				}
			}
		}

		\hr\PresenceLib::fillUsers($eStructureAmap, $ccMember->getColumnCollection('user'));
		$eStructureAmap['admins'] = \structure\MemberLib::countAdminsByStructure($eStructureAmap);

		return new \structure\MemberUi()->getManage($eStructureAmap, $ccMember, new \Collection(), new \Collection());

	}

	public function testInviteAdminButtonByType(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// La structure que la page de l'équipe prépare, avec le rôle imposé et la réponse à l'invitation.
		$eStructureAmap = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('ferme/'.$this->getStructure($this->amap)['id'].'/equipe', [], 'GET'))->eStructure;

		$header = \structure\HeaderUi::getTeam($eStructureAmap, \structure\Member::TEAM);
		$start = StartLib::getByAmap($eStructureAmap);

		if($this->assertDecorPresent($start !== NULL and $start['done']['admin'] === FALSE, 'une AMAP du décor dont le bureau reste à inviter') === FALSE) {
			return;
		}

		// Le bureau reste à inviter : l'étape poste les adresses à la route des invitations, qui relit
		// le rôle chez la structure (`structure/test/InviteCollection.t.php`).
		$this->assertEquals(1, preg_match('/data-ajax-form="\/structure\/invite:doCreateCollection".*?name="audience"[^>]* value="admin"/s', new StartUi()->getProcedure($eStructureAmap, $start)), 'la mise en route invite le bureau par le formulaire des invitations');

		// Le bureau invité : l'étape repliée garde « Inviter un administrateur ».
		$start['counts']['adminInvites'] = 1;
		$start['done'] = StartLib::getDone($start['counts']);

		foreach(['le bouton de l\'en-tête du bureau' => $header, '« Inviter un administrateur » de la mise en route' => new StartUi()->getProcedure($eStructureAmap, $start)] as $where => $html) {

			if(preg_match('/href="\/structure\/invite:createMember\?structure='.$eStructureAmap['id'].'&memberRole=(\d+)"/', $html, $match) !== 1) {
				$this->assertFail($where.' ne mène pas à une invitation au rôle posé');
				continue;
			}

			$cRole = \structure\RoleLib::getByStructure($eStructureAmap);

			$eInvite = new \structure\Invite([
				'structure' => $eStructureAmap,
				'type' => \structure\Invite::MEMBER,
				'memberRole' => $cRole[(int)$match[1]] ?? new \structure\Role()
			]);

			$this->assertTrue($eInvite->isAmapRoleImposed(), $where.' impose le rôle, relu comme la page le relit');
			$this->assertTrue($eInvite['memberRole']['admin'], $where.' impose le rôle Administrateur');

		}

		$this->connect($this->userProducer);

		$eStructureFarm = $this->getStructure($this->structureFirst);
		$headerFarm = \structure\HeaderUi::getTeam($eStructureFarm, \structure\Member::TEAM);

		$this->assertTrue(str_contains($headerFarm, 'href="/structure/invite:createMember?structure='.$eStructureFarm['id'].'"'), 'une ferme invite sans rôle imposé');

	}

	public function testDeletedMessageByType(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// L'AMAP : l'administrateur semé retire un second membre posé dans la transaction.
		$this->addAdmin($this->userEmployee);
		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertEquals(
			\structure\StructureUi::urlMembers($eStructureAmap).'?success=structure\\Member::deletedAmap',
			$this->runDelete($this->getMember($this->userEmployee)),
			'sortir quelqu\'un du bureau d\'une AMAP ramène à la page du bureau avec son message'
		);

		// La ferme : son administrateur semé retire le même compte fictif, posé comme membre.
		$eStructureFarm = $this->getStructure($this->structureFirst);

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureFarm, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureFarm,
			'role' => \structure\RoleLib::getOne($eStructureFarm, 'admin'),
			'status' => \structure\Member::IN
		])));

		$this->connect($this->userProducer);

		// Le membre est une ligne de la ferme, qui le lit
		$eMemberFarm = $this->inStructure($eStructureFarm, fn() => \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($eStructureFarm)
			->whereUser($this->userEmployee)
			->get());

		$this->assertEquals(
			\structure\StructureUi::urlMembers($eStructureFarm).'?success=structure\\Member::deleted',
			$this->runDelete($eMemberFarm),
			'sortir quelqu\'un de l\'équipe d\'une ferme garde le message de l\'équipe'
		);

		// La même personne, de nouveau membre et cette fois au planning : elle reste dans l'équipe, seul son rôle part.
		$eMemberFarm = new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureFarm,
			'role' => \structure\RoleLib::getOne($eStructureFarm, 'admin'),
			'status' => \structure\Member::IN
		]);

		// Le membre et sa présence sont des lignes de la ferme, qui les écrit
		$this->inStructure($eStructureFarm, function() use($eStructureFarm, $eMemberFarm) {

			\structure\MemberLib::create($eMemberFarm);

			// Hors build() : l'étape `member` de `Teammate::user` demande l'accès qui vient d'être posé.
			\hr\TeammateLib::create(new \hr\Teammate([
				'structure' => $eStructureFarm,
				'user' => $eMemberFarm['user'],
				'ePresence' => new \hr\Presence([
					'from' => '2026-01-01',
					'to' => NULL,
					'eContract' => new \hr\Contract()
				])
			]));

		});

		$this->assertEquals(
			\structure\StructureUi::urlMembers($eStructureFarm).'?success=structure\\Member::deletedRole',
			$this->runDelete($eMemberFarm),
			'retirer le rôle d\'une personne au planning d\'une ferme le dit'
		);

	}

	/**
	 * Exécute une vraie action en POST et rend ce qu'elle lève, action ou exception. `runDelete()`
	 * en garde la lecture de l'adresse de redirection.
	 */
	private function runPage(string $page, array $post): \Throwable {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

	/** Exécute le vrai `structure/member:doDelete` et rend l'adresse de redirection. Forme reprise de `ProducerTest::runRestore()`. */
	private function runDelete(\structure\Member $eMember): string {

		$action = $this->runPage('structure/member:doDelete', ['id' => $eMember['id']]);

		if($action instanceof \RedirectAction) {
			$url = new \ReflectionProperty($action, 'url');
			return $url->getValue($action);
		}

		$this->assertFail('le retrait a rendu '.get_class($action).' : '.$action->getMessage());
		return '';

	}

	public function testAdminInvitationAcceptance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userEmployee);

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureFarm = $this->getStructure($this->structureFirst);

		$this->assertTrue($this->buildInvite($eStructureAmap, 'admin')->isAmapAdmin(), 'l\'invitation Administrateur d\'une AMAP prend la variante qui dit ce que le rôle tient (glaçon 14 du 17/10/2026)');
		$this->assertFalse($this->buildInvite($eStructureAmap, 'producer')->isAmapAdmin(), 'l\'invitation Producteur garde sa propre variante');

		$customer = $this->renderCustomerAcceptance($eStructureAmap);

		$this->assertFalse(str_contains($customer, 'data-wrapper="tos"'), 'sans case, un client n\'ayant pas de conditions à accepter ici');

		$this->assertFalse($this->buildInvite($eStructureFarm, 'admin')->isAmapAdmin(), 'une ferme n\'a pas la variante de l\'AMAP');

	}

	private function renderCustomerAcceptance(\structure\Structure $eStructure): string {

		$eInvite = new \structure\Invite([
			'id' => 1,
			'key' => 'zztestc5',
			'structure' => $eStructure,
			'type' => \structure\Invite::CUSTOMER,
			'email' => NULL,
			'status' => \structure\Invite::PENDING,
			'expiresAt' => NULL,
			'limit' => NULL,
			'used' => 0,
		]);

		\structure\InviteLib::prepareTos($eInvite, \user\ConnectionLib::getOnline());

		return new \structure\InviteUi()->check($eInvite);

	}

	private function buildInvite(\structure\Structure $eStructure, ?string $fqn): \structure\Invite {

		return new \structure\Invite([
			'structure' => $eStructure,
			'member' => new \structure\Member(),
			'eMemberRevoked' => new \structure\Member(),
			'type' => \structure\Invite::MEMBER,
			'cRole' => \structure\RoleLib::getByStructure($eStructure),
			'memberRole' => $fqn === NULL ? new \structure\Role() : \structure\RoleLib::getOne($eStructure, $fqn),
			'cSection' => new \Collection(),
			'memberSection' => new \structure\Section()
		]);

	}

	private function renderInvite(\structure\Structure $eStructure, ?string $fqn): string {

		$panel = new \structure\InviteUi()->createMember($this->buildInvite($eStructure, $fqn));

		return $panel->title.$panel->subTitle.$panel->body;

	}

	private function addAdmin(int $user): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

	}

	/** L'adhésion à l'AMAP semée, sa structure posée entière comme la page la pose. */
	private function getMember(int $user): \structure\Member {

		$eMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($this->amap)
			->whereUser($user)
			->get();

		if($eMember->notEmpty()) {
			$eMember['structure'] = $this->getStructure($this->amap);
		}

		return $eMember;

	}

	/** Les membres d'une structure, sa structure posée sur chacun comme la page la pose. */
	private function getMembers(\structure\Structure $eStructure, \structure\Role $eRole = new \structure\Role()): \Collection {

		// Les membres sont des lignes de leur structure, qui les lit
		$ccMember = $this->inStructure($eStructure, fn() => \structure\MemberLib::getByStructure($eStructure, eRole: $eRole));

		foreach($ccMember as $cMember) {
			foreach($cMember as $eMember) {
				$eMember['structure'] = $eStructure;
			}
		}

		return $ccMember;

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

}
?>
