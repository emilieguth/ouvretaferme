<?php
namespace amap;

require_once __DIR__.'/../../shop/test/ShareFixture.php';

/**
 * Le rattachement d'une structure productrice à une AMAP, par invitation.
 *
 * Ce qui s'y prouve :
 * 1. `prepareCreate()` range les structures que l'utilisateur administre en rattachables et déjà
 *    rattachées, note s'il est membre d'une structure sans l'administrer, et s'il est déjà de
 *    l'équipe de l'AMAP ;
 * 2. l'étape `joinable` refuse une structure hors de la liste (forgée, ou déjà rattachée), le
 *    schéma refuse l'absence de choix ;
 * 3. l'acceptation d'une invitation Producteur crée le membre et la ligne ensemble, et ne crée
 *    rien quand elle arrive sans structure (l'appel de l'inscription, `signUp.p.php`) ;
 * 4. un producteur déjà membre rattache une seconde structure sans réadhérer (Q1, tranchée le 12/09),
 *    et la règle « déjà membre » reste entière pour toute autre invitation ;
 * 5. un double envoi et un membre clos laissent une seule ligne, le second sous la garde `exists()`
 *    de `acceptMember()` ; `UNIQUE(amap, producer)` refuse une seconde ligne en `producer.duplicate` ;
 * 6. la liste de l'AMAP est vide sur une structure qui n'en est pas une, et triée par nom ;
 * 7. le retrait retire l'adhésion Producteur (Q1 du lot ADM, « Le retrait la retire ») au dernier
 *    producteur actif que la personne suit, même quand c'est elle qui part, et jamais celle d'un
 *    administrateur ; la réactivation la recrée, et `leaving` dit avant le geste ce qu'il en sera ;
 * 8. `structure\Feature.hasAmap` suit les lignes de la structure : allumé à l'entrée, laissé allumé au
 *    retrait de l'une de deux AMAP, éteint au retrait de la dernière, et c'est lui que le menu lit.
 * 9. une structure qui livre plusieurs AMAP n'a qu'une entrée de menu, et cette entrée porte le fond
 *    de l'entrée choisie sur tous ses écrans AMAP, parce que toutes transmettent la même clé.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). ⚠️ Sauf les méthodes où
 * `accept()` échoue : `rollBack()` remet la pile à zéro (`framework/core/Module.php:1910`) et
 * emporterait la transaction du test avec celle de `accept()`, ce qui rendrait les constats vides.
 * Celles-là valident la transaction du test en entrant, travaillent comme la production, et
 * suppriment leurs lignes par identifiant en sortant.
 *
 * Lancement : dev/test package=amap file=Producer
 */
class ProducerTest extends AmapFixtureTest {

	use \shop\ShareFixture;

	const NAME_AMAP_SECOND = 'zzTest L\'AMAP des Coteaux 🌾';

	protected int $amapSecond;

	/** La raison du refus du semis propre à ce fichier, rendue par assertFixtures(). */
	private ?string $secondFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapSecond = $this->seedAmapSecond()['id'];
		} catch(\Throwable $e) {
			$this->secondFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Producer::model();
	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->secondFailure !== NULL) {
			$this->assertFail('semis de la seconde AMAP refusé : '.$this->secondFailure);
			return FALSE;
		}

		return TRUE;

	}

	public function testPrepareSortsAdministeredStructures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->prepare($this->userProducer);

		$this->assertEquals([$this->structureFirst, $this->structureSecond], $this->ids($eProducer['cStructureJoinable']), 'les deux structures administrées sont rattachables');
		$this->assertEquals([], $this->ids($eProducer['cStructureLinked']));
		$this->assertTrue($eProducer['hasProducer']);

		$this->link($this->structureSecond);

		$eProducer = $this->prepare($this->userProducer);

		$this->assertEquals([$this->structureFirst], $this->ids($eProducer['cStructureJoinable']), 'une structure déjà rattachée sort des rattachables');
		$this->assertEquals([$this->structureSecond], $this->ids($eProducer['cStructureLinked']), 'et passe dans les rattachées');

	}

	public function testPrepareKeepsArchivedStructureLinked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerLinked = $this->link($this->structureFirst);

		ProducerLib::archive($eProducerLinked);

		$eProducer = $this->prepare($this->userProducer);

		$this->assertEquals([$this->structureFirst, $this->structureSecond], $this->ids($eProducer['cStructureJoinable']), 'une structure retirée redevient rattachable : une invitation acceptée la réactive');

		// Rattachable sans être neuve : l'écran dit qu'elle reprend sa place, d'où la liste à part.
		$this->assertEquals([], $this->ids($eProducer['cStructureLinked']), 'et elle n\'est plus comptée parmi celles qui livrent');
		$this->assertEquals([$this->structureFirst], $this->ids($eProducer['cStructureArchived']), 'elle est rangée parmi celles qui ont été retirées');

		$this->restoreProducer($eProducerLinked, $this->getUser($this->userProducer));

		$eProducer = $this->prepare($this->userProducer);

		$this->assertEquals([$this->structureFirst], $this->ids($eProducer['cStructureLinked']), 'rétablie, elle revient parmi celles qui livrent');
		$this->assertEquals([], $this->ids($eProducer['cStructureArchived']));

	}

	public function testPrepareWithoutAdministeredStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->prepare($this->userEmployee);

		$this->assertEquals([], $this->ids($eProducer['cStructureJoinable']));
		$this->assertEquals([], $this->ids($eProducer['cStructureLinked']));
		$this->assertFalse($eProducer['hasProducer'], 'sans aucune structure : le cas « Créer ma structure »');

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eRole = \structure\RoleLib::getByStructure($eStructureFirst, withAdmin: FALSE)->first();

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureFirst, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureFirst,
			'role' => $eRole,
			'status' => \structure\Member::IN
		])));

		$eProducer = $this->prepare($this->userEmployee);

		$this->assertEquals([], $this->ids($eProducer['cStructureJoinable']), 'membre sans administrer : rien à rattacher');
		$this->assertTrue($eProducer['hasProducer'], 'mais membre d\'une structure : le cas « Seul un administrateur »');

	}

	/**
	 * Glaçon du 21/11 : l'invitation disait « Vous ne toucherez ni aux adhésions ni aux permanences »
	 * à une personne du bureau, qui garde son rôle à l'acceptation (`InviteLib::acceptMember()`).
	 * `prepareCreate()` dit à l'écran si elle est déjà de l'équipe de l'AMAP.
	 */
	public function testPrepareKnowsTheAmapTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertFalse($this->prepare($this->userEmployee)['isMember'], 'une personne hors de l\'équipe de l\'AMAP y est comptée');

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getByStructure($eStructureAmap)->find(fn(\structure\Role $eRole) => $eRole['admin'], limit: 1),
			'status' => \structure\Member::IN
		]));

		$this->assertTrue($this->prepare($this->userEmployee)['isMember'], 'une personne du bureau de l\'AMAP n\'y est pas comptée');

	}

	/**
	 * Ce que l'invitation annonce est ce que l'acceptation fait : à qui `isMember` dit déjà de l'équipe,
	 * l'invitation Producteur ne change pas le rôle, et l'écran ne lui en promet aucun.
	 */
	public function testAnAmapAdministratorInvitedAsProducerKeepsHisRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eUser = $this->getUser($this->userProducer);

		$eRoleAdmin = \structure\RoleLib::getByStructure($eStructureAmap)->find(fn(\structure\Role $eRole) => $eRole['admin'], limit: 1);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureAmap,
			'role' => $eRoleAdmin,
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($eUser);

		$eInvite = $this->createInvite();

		\structure\InviteLib::prepareShare($eInvite);

		$this->assertTrue($eInvite['eProducer']['isMember'], 'l\'écran annoncerait le rôle Producteur à un administrateur de l\'AMAP');

		$this->accept($eInvite, $this->structureFirst);

		$eMember = \structure\Member::model()
			->select(['role'])
			->whereUser($eUser)
			->whereStructure($eStructureAmap)
			->get();

		$this->assertFalse($eInvite['memberCreated'], 'aucune adhésion créée');
		$this->assertTrue($eMember['role']->is($eRoleAdmin), 'l\'administrateur a reçu le rôle de l\'invitation');
		$this->assertProducers([$this->structureFirst], 'la structure livre l\'AMAP');

	}

	public function testBuildRefusesMissingForgedAndLinkedStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->link($this->structureSecond);

		$eProducer = $this->prepare($this->userProducer);

		$fw = new \FailWatch();
		$eProducer->build(ProducerLib::getPropertiesCreate(), []);
		$this->assertTrue($fw->has('Producer::producer.check'), 'rien de choisi : le schéma refuse');

		$fw = new \FailWatch();
		$eProducer->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->amap]);
		$this->assertTrue($fw->has('Producer::producer.joinable'), 'une structure que l\'utilisateur n\'administre pas');

		$fw = new \FailWatch();
		$eProducer->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureSecond]);
		$this->assertTrue($fw->has('Producer::producer.joinable'), 'une structure déjà rattachée');

		$fw = new \FailWatch();
		$eProducer->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);
		$this->assertTrue($fw->ok(), 'la structure rattachable passe');
		$this->assertEquals($this->structureFirst, $eProducer['producer']['id']);

	}

	public function testAcceptCreatesMemberAndProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();
		$eUser = $this->getUser($this->userProducer);

		\user\ConnectionLib::setOnline($eUser);
		\structure\InviteLib::prepareShare($eInvite);

		$this->assertEquals(2, $eInvite['eProducer']['cStructureJoinable']->count(), 'deux structures : le choix est posé');

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

		$accepted = \structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($accepted);

		$eMember = \structure\Member::model()
			->select(['role' => ['fqn'], 'status'])
			->whereUser($eUser)
			->whereStructure($this->amap)
			->get();

		$this->assertTrue($eMember->notEmpty(), 'le producteur est membre de l\'AMAP');
		$this->assertEquals('producer', $eMember['role']['fqn']);

		$cProducer = Producer::model()
			->select(['producer', 'user', 'status'])
			->whereAmap($this->amap)
			->getCollection();

		$this->assertEquals(1, $cProducer->count(), 'une ligne, pour la structure choisie');
		$this->assertEquals($this->structureFirst, $cProducer->first()['producer']['id']);
		$this->assertEquals($this->userProducer, $cProducer->first()['user']['id']);
		$this->assertEquals(Producer::ACTIVE, $cProducer->first()['status']);

		$this->assertEquals(1, \structure\Invite::model()->whereId($eInvite['id'])->getValue('used'));
		$this->assertTrue($eInvite['memberCreated'], 'l\'adhésion a été créée à la première acceptation');

	}

	public function testAcceptWithOneJoinableStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->link($this->structureSecond);

		$eInvite = $this->createInvite();
		$eUser = $this->getUser($this->userProducer);

		\user\ConnectionLib::setOnline($eUser);
		\structure\InviteLib::prepareShare($eInvite);

		$this->assertEquals([$this->structureFirst], $this->ids($eInvite['eProducer']['cStructureJoinable']), 'une seule rattachable : rien à choisir (CL-08)');

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

		$this->assertTrue(\structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertProducers([$this->structureFirst, $this->structureSecond], 'les deux structures livrent l\'AMAP');

	}

	/**
	 * Q1, tranchée par l'utilisateur le 12/09 : « Rattacher sans réadhérer ». Un producteur déjà
	 * membre rattache une seconde structure par l'invitation, et l'adhésion qu'il a n'est pas
	 * recréée. La règle « déjà membre » reste entière pour toute autre invitation.
	 */
	public function testSecondStructureWithoutRejoining(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();
		$eUser = $this->getUser($this->userProducer);

		\user\ConnectionLib::setOnline($eUser);

		$this->accept($eInvite, $this->structureFirst);

		// Les adhésions du connecté sont mémoïsées : la seconde lecture doit voir la première
		$this->forgetSeed();
		\user\ConnectionLib::setOnline($eUser);

		$fw = new \FailWatch();

		\structure\InviteLib::validateJoin($eInvite);

		$this->assertTrue($fw->ok(), 'un membre garde l\'invitation Producteur ouverte : '.json_encode($fw->get()));

		$eInvite = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

		$this->accept($eInvite, $this->structureSecond);

		$this->assertFalse($eInvite['memberCreated'], 'aucune adhésion créée à la seconde acceptation');
		$this->assertEquals(1, $this->countMembers($eUser), 'une seule adhésion, celle de la première acceptation');
		$this->assertProducers([$this->structureFirst, $this->structureSecond], 'deux structures rattachées');
		$this->assertEquals(2, \structure\Invite::model()->whereId($eInvite['id'])->getValue('used'), 'l\'invitation est consommée deux fois');

	}

	/**
	 * Une invitation échue ne fait plus entrer, même depuis la page de l'invitation restée ouverte :
	 * `validateJoin()` le refuse avant le reste, avec son propre message.
	 */
	public function testAnExpiredInviteNoLongerJoins(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$fw = new \FailWatch();

		\structure\InviteLib::validateJoin($eInvite);

		$this->assertTrue($fw->ok(), 'témoin : l\'invitation du décor ne fait déjà plus entrer, ce cas ne prouve donc rien : '.json_encode($fw->get()));

		$eInvite['expiresAt'] = new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d');

		$fw = new \FailWatch();

		\structure\InviteLib::validateJoin($eInvite);

		$this->assertTrue($fw->has('Invite::invalidExpired'), 'une invitation échue fait encore entrer : '.json_encode($fw->get()));

	}

	/**
	 * Le lien d'une invitation qui a servi autant de fois que prévu reste ouvrable : il dit qu'elle a
	 * servi, et non qu'elle a expiré. Une invitation échue garde son message.
	 */
	public function testAUsedInviteSaysItHasServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();
		$eInvite['limit'] = 1;
		$eInvite['used'] = 1;

		$ui = new \structure\InviteUi();

		// Les deux issues se comparent au rendu de leur méthode, et non à leurs mots.
		$used = new \ReflectionMethod(\structure\InviteUi::class, 'getUsed')->invoke($ui);
		$expired = new \ReflectionMethod(\structure\InviteUi::class, 'getExpired')->invoke($ui);

		$this->assertEquals($used, $ui->checkMember($eInvite), 'l\'invitation épuisée ne dit pas qu\'elle a servi');

		$eInvite['expiresAt'] = new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d');

		$this->assertEquals($expired, $ui->checkMember($eInvite), 'une invitation échue ne dit plus qu\'elle a expiré');

	}

	/**
	 * Le geste que « Rattacher ma structure » servait avant son retrait (recette du 12/09, retour 1) :
	 * un administrateur de l'AMAP qui administre aussi une structure s'envoie l'invitation, l'accepte,
	 * et garde son rôle d'administrateur.
	 */
	public function testOfficeAttachesItsOwnStructureByInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->getUser(self::USER);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureFirst, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureFirst,
			'role' => \structure\RoleLib::getOne($eStructureFirst, 'admin'),
			'status' => \structure\Member::IN
		])));

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($eUser);

		$eInvite = $this->createInvite();

		$fw = new \FailWatch();

		\structure\InviteLib::validateJoin($eInvite);

		$this->assertTrue($fw->ok(), 'le bureau garde l\'invitation Producteur ouverte : '.json_encode($fw->get()));

		$this->accept($eInvite, $this->structureFirst);

		$eMember = \structure\Member::model()
			->select(['role' => ['fqn']])
			->whereUser($eUser)
			->whereStructure($this->amap)
			->get();

		$this->assertFalse($eInvite['memberCreated'], 'son adhésion n\'est pas recréée');
		$this->assertEquals('admin', $eMember['role']['fqn'], 'il reste administrateur du collectif');
		$this->assertProducers([$this->structureFirst], 'sa structure livre l\'AMAP');

	}

	public function testAlreadyMemberIsStillRefusedOnOtherInvitations(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->getUser($this->userProducer);
		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($eUser);

		$eInvite = $this->createInvite('admin');

		$fw = new \FailWatch();

		\structure\InviteLib::validateJoin($eInvite);

		$this->assertTrue($fw->has('Invite::alreadyJoined'), 'une invitation Administrateur reste refusée à un membre');

	}

	/**
	 * L'invitation Producteur bâtie par le formulaire avec l'adresse d'un membre du bureau : une
	 * invitation Producteur rattache une structure, et un membre peut l'accepter (`isJoined()`), donc
	 * elle se crée à son adresse. Une invitation Administrateur à la même adresse reste refusée.
	 */
	public function testOfficeInvitesItsOwnAddressAsProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$email = $this->getUser(self::USER)['email'];

		$fw = new \FailWatch();

		$this->buildInvite('admin', $email);

		$this->assertTrue($fw->has('Invite::email.duplicateMember'), 'témoin : l\'adresse d\'un membre passe déjà sur une invitation Administrateur, ce cas ne prouve donc rien : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		$this->buildInvite('producer', $email);

		$this->assertTrue($fw->ok(), 'le bureau ne peut pas s\'inviter comme producteur : '.json_encode($fw->get()));

	}

	public function testDuplicateIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->link($this->structureFirst);

		$fw = new \FailWatch();

		ProducerLib::create(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser(self::USER)
		]));

		$this->assertTrue($fw->has('Producer::producer.duplicate'), 'UNIQUE(amap, producer)');
		$this->assertProducers([$this->structureFirst], 'la ligne d\'origine est seule');

	}

	public function testAcceptWithoutStructureCreatesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->leaveTransaction();

		$eInvite = $this->newInvite();

		try {

			$eInvite = $this->writeInvite($eInvite);
			$eUser = $this->getUser($this->userProducer);

			$fw = new \FailWatch();

			$accepted = \structure\InviteLib::accept($eInvite, $eUser);

			$this->assertFalse($accepted, 'l\'appel de signUp.p.php, sans structure');
			$this->assertTrue($fw->has('Producer::producer.check'));
			$this->assertEquals(0, $this->countMembers($eUser), 'aucun membre créé');
			$this->assertProducers([], 'aucune ligne');

			$eInvite = \structure\InviteLib::getById($eInvite['id']);

			$this->assertEquals(\structure\Invite::PENDING, $eInvite['status'], 'l\'invitation reste en attente');
			$this->assertEquals(0, $eInvite['used'], 'et n\'a pas servi');

		} finally {
			$this->clean($eInvite);
		}

	}

	public function testDoubleSubmitKeepsOneLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->leaveTransaction();

		$eInvite = $this->newInvite();

		try {

			$eInvite = $this->writeInvite($eInvite);
			$eUser = $this->getUser($this->userProducer);

			\user\ConnectionLib::setOnline($eUser);

			// Deux onglets ouverts sur la même invitation, tous deux au nom de la même structure
			$eInviteFirst = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());
			$eInviteSecond = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

			\structure\InviteLib::prepareShare($eInviteFirst);
			\structure\InviteLib::prepareShare($eInviteSecond);

			$eInviteFirst['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);
			$eInviteSecond['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

			$this->assertTrue(\structure\InviteLib::accept($eInviteFirst, $eUser, $eInviteFirst['eProducer']['producer']), 'le premier envoi passe');

			$fw = new \FailWatch();

			$this->assertFalse(\structure\InviteLib::accept($eInviteSecond, $eUser, $eInviteSecond['eProducer']['producer']), 'le second est refusé');
			$this->assertTrue($fw->has('Producer::producer.duplicate'), json_encode($fw->get()));

			$this->assertEquals(1, $this->countMembers($eUser), 'un seul membre');
			$this->assertProducers([$this->structureFirst], 'une seule ligne, celle de la première structure');
			$this->assertEquals(1, \structure\Invite::model()->whereId($eInvite['id'])->getValue('used'), 'le second passage est annulé');

		} finally {
			$this->clean($eInvite);
		}

	}

	public function testClosedMemberKeepsNoLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->leaveTransaction();

		$eInvite = $this->newInvite();

		try {

			$eInvite = $this->writeInvite($eInvite);
			$eUser = $this->getUser($this->userProducer);

			// Membre clos : `validateJoin()` le laisse passer, `MemberLib::getByUser()` le filtrant
			\structure\MemberLib::create(new \structure\Member([
				'user' => $eUser,
				'structure' => $this->getStructure($this->amap),
				'role' => \structure\RoleLib::getOne($this->getStructure($this->amap), 'producer'),
				'status' => \structure\Member::IN,
				'structureStatus' => \structure\Member::CLOSED
			]));

			\user\ConnectionLib::setOnline($eUser);

			$eInvite = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

			\structure\InviteLib::prepareShare($eInvite);

			$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

			$fw = new \FailWatch();

			$this->assertFalse(\structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']));
			$this->assertTrue($fw->has('Member::duplicate'));
			$this->assertProducers([], 'aucune ligne pour un membre qui n\'est pas entré');

		} finally {
			$this->clean($eInvite);
		}

	}

	public function testWelcomeTellsWhichStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eProducer = $this->link($this->structureFirst);
		$eProducer['producer'] = $this->getStructure($this->structureFirst);

		$h = new ProducerUi()->getWelcome($eStructureAmap, $eProducer);

		$this->assertTrue(str_contains($h, encode(self::NAME_STRUCTURE_FIRST)), 'la structure rattachée est nommée');
		$this->assertTrue(str_contains($h, 'href="'.ListUi::urlAmap($eProducer['producer'], $eProducer).'"'), 'le bouton de l\'accueil ne mène pas à l\'AMAP vue de la structure rattachée');

	}

	public function testGetByAmapAndProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eUser = $this->getUser($this->userProducer);

		$this->link($this->structureFirst);

		$this->assertTrue(ProducerLib::getByAmapAndProducer($eStructureAmap, $this->getStructure($this->structureFirst), $eUser)->notEmpty(), 'la ligne que cette personne a engagée');
		$this->assertTrue(ProducerLib::getByAmapAndProducer($eStructureAmap, $this->getStructure($this->structureSecond), $eUser)->empty(), 'une structure qui ne livre pas : élément vide');
		$this->assertTrue(ProducerLib::getByAmapAndProducer($eStructureAmap, new \structure\Structure(), $eUser)->empty(), 'un identifiant forgé : élément vide');
		$this->assertTrue(ProducerLib::getByAmapAndProducer($eStructureAmap, $this->getStructure($this->structureFirst), $this->getUser($this->userEmployee))->empty(), 'le rattachement d\'un autre, emprunté sur la page d\'arrivée : élément vide');

	}

	/**
	 * C8 · la présentation que l'AMAP écrit du producteur : la seule colonne que le bureau édite,
	 * et la seule voie d'écriture est `build(['description'])` par le panneau.
	 */
	public function testDescriptionIsWrittenByBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$this->assertEquals(NULL, $eProducer['description'], 'une ligne neuve n\'en porte pas');

		$fw = new \FailWatch();

		// ⚠️ `absenceBy` est un `set` non nul, et un `build()` qui ne le porte pas est refusé par le schéma :
		// ce POST le porte donc, comme `ProducerLib::updateAbsence()` le recompose toujours en entier.
		$eProducer->build(ProducerLib::getPropertiesUpdate(), [
			'description' => '<p>Pain de campagne au levain, toutes les semaines paires.</p>',
			'absenceBy' => [Producer::CUSTOMER]
		]);

		ProducerLib::update($eProducer, ProducerLib::getPropertiesUpdate());

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProducerRead = ProducerLib::getByAmapAndId($this->getStructure($this->amap), $eProducer['id']);

		$this->assertTrue(str_contains($eProducerRead['description'], 'levain'), 'la présentation est relue en base');
		$this->assertTrue(str_starts_with($eProducerRead['description'], '<main>'), 'stockée par le cast éditeur du cadriciel');

	}

	public function testUpdateWritesNothingElse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$fw = new \FailWatch();

		// Le POST se forge : ce qui n'est pas dans getPropertiesUpdate() n'est jamais construit
		$eProducer->build(ProducerLib::getPropertiesUpdate(), [
			'description' => '<p>Une présentation.</p>',
			'absenceBy' => [Producer::CUSTOMER],
			'producer' => $this->structureSecond,
			'amap' => $this->structureSecond,
			'status' => Producer::ARCHIVED,
			'user' => $this->userEmployee
		]);

		ProducerLib::update($eProducer, ProducerLib::getPropertiesUpdate());

		$eProducerRead = ProducerLib::getByAmapAndId($this->getStructure($this->amap), $eProducer['id']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($this->structureFirst, $eProducerRead['producer']['id'], 'la structure rattachée ne bouge pas');
		$this->assertEquals(Producer::ACTIVE, $eProducerRead['status'], 'ni son état');
		$this->assertEquals($this->userProducer, $eProducerRead['user']['id'], 'ni qui l\'a engagée');

	}

	public function testGetByAmapAndIdIsBoundedToItsAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureOther = $this->getStructure($this->structureSecond);

		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureAmap, $eProducer['id'])->notEmpty(), 'la fiche de son AMAP');
		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureOther, $eProducer['id'])->empty(), 'l\'identifiant d\'une autre AMAP : élément vide, donc 404');
		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureAmap, 0)->empty());

		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureAmap, NULL)->empty(), 'une adresse sans identifiant');

		$eProducerRead = ProducerLib::getByAmapAndId($eStructureAmap, $eProducer['id']);

		// La bande d'identité lit ces colonnes, la fiche publique ne descend pas les autres
		foreach(['name', 'logo', 'banner', 'description', 'legalCity', 'startedAt', 'organic', 'url'] as $property) {
			$this->assertTrue($eProducerRead['producer']->offsetExists($property), 'la sélection porte '.$property);
		}

		$this->assertFalse($eProducerRead['producer']->offsetExists('siret'), 'et pas le SIRET');

		// La fiche montre ce que la liste montre : archiver retire les deux, C4 élargira s'il le faut
		$eProducer['status'] = Producer::ARCHIVED;
		ProducerLib::update($eProducer, ['status']);

		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureAmap, $eProducer['id'])->empty(), 'une ligne archivée n\'a plus de fiche');
		$this->assertEquals(0, ProducerLib::getByAmap($eStructureAmap)->count(), 'ni de ligne dans la liste');

		// ⚠️ La lecture bornée ne ferme pas l'écriture : `ModulePage` résout l'élément du panneau par
		// `ProducerLib::getById()`. C'est `acceptUpdate()` qui la ferme, et c'est aussi le seul
		// endroit qu'une `ModuleApi` interroge.
		$eProducerArchived = ProducerLib::getById($eProducer['id']);

		$this->assertFalse($eProducerArchived->acceptUpdate(), 'une ligne archivée ne se présente plus');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertTrue($eProducerArchived->canUpdate(), 'le droit du bureau ne change pas, c\'est l\'état qui refuse');

		$eProducerArchived['status'] = Producer::ACTIVE;

		$this->assertTrue($eProducerArchived->acceptUpdate(), 'réactivée, elle se présente de nouveau');

	}

	public function testSheetRendersBothStates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		$eProducer = ProducerLib::getByAmapAndId($eStructureAmap, $this->link($this->structureFirst)['id']);

		$ui = new ProducerUi();

		$eProducer['producer']['url'] = 'https://www.example.org/nos-paniers/';

		$sheetUrl = $this->getSheet($ui, $eProducer);

		$this->assertTrue(str_contains($sheetUrl, '>www.example.org</a>'), 'le lien ne porte que l\'hôte, tel quel : sans schéma ni chemin, www compris');
		$this->assertTrue(str_contains($sheetUrl, 'href="https://www.example.org/nos-paniers/" target="_blank"'), 'le lien ne s\'ouvre pas à part sur l\'adresse entière');

		// Le contrôle du type `url` porte le drapeau `i` : un hôte en majuscules passe `build()`
		$eProducer['producer']['url'] = 'https://WWW.EXEMPLE.FR/';

		$this->assertTrue(str_contains($this->getSheet($ui, $eProducer), '>WWW.EXEMPLE.FR</a>'), 'l\'hôte en majuscules est rendu tel quel');

		// La description que la structure productrice écrit d'elle-même reste sur la fiche, à côté de celle de l'AMAP
		$this->assertTrue($eProducer['producer']->offsetExists('description'), 'la sélection de la fiche porte la description de la structure productrice');

		$eProducer['producer']['description'] = '<main><p>Maraichage sur deux hectares.</p></main>';

		$this->assertTrue(str_contains($this->getSheet($ui, $eProducer), 'Maraichage sur deux hectares.'), 'la description de la structure productrice quitte la fiche');

		$eProducer['description'] = '<main><p>Pain de campagne au levain.</p></main>';

		$written = $this->getSheet($ui, $eProducer);

		$this->assertTrue(str_contains($written, 'Pain de campagne au levain.'));
		$this->assertTrue(str_contains($ui->getSheetHeader($eProducer), ProducerUi::urlUpdate($eProducer)), 'et le geste de modification, dans la roue de la tête');

	}

	public function testSheetRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertTrue($eProducer->canUpdate(), 'le bureau écrit la présentation');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));
		$this->assertFalse($eProducer->canUpdate(), 'le producteur rattaché ne l\'écrit pas');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));
		$this->assertFalse($eProducer->canUpdate(), 'ni un tiers');

	}

	public function testGetByAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals(0, ProducerLib::getByAmap($this->getStructure($this->structureFirst))->count(), 'une structure qui n\'est pas une AMAP ne livre rien');
		$this->assertEquals(0, ProducerLib::getByAmap($this->getStructure($this->amap))->count(), 'l\'AMAP semée ne porte aucune ligne hors des tests');

		// Huit structures productrices du décor, pour leur nom (CL-77) et les informations légales que l'entrée demande
		$cStructure = \structure\Structure::model()
			->select(array_merge(['id', 'name'], Producer::LEGAL_SELECTION))
			->whereId('IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereType(\structure\Structure::PRODUCER)
			->whereStatus(\structure\Structure::ACTIVE)
			->sort(['id' => SORT_DESC])
			->getCollection(0, 8);

		if($cStructure->count() !== 8) {
			$this->assertFail('huit structures productrices actives introuvables dans le décor');
			return;
		}

		foreach($cStructure as $eStructure) {

			$this->seedLegal($eStructure);

			ProducerLib::create(new Producer([
				'amap' => $this->getStructure($this->amap),
				'producer' => $eStructure,
				'user' => $this->getUser(self::USER)
			]));

		}

		$eProducerArchived = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($this->amap)
			->whereProducer($cStructure->first())
			->get();

		$eProducerArchived['status'] = Producer::ARCHIVED;

		ProducerLib::update($eProducerArchived, ['status']);

		$names = $cStructure
			->find(fn(\structure\Structure $eStructure) => $eStructure['id'] !== $cStructure->first()['id'])
			->getColumn('name');

		usort($names, fn(string $name1, string $name2) => \L::getCollator(TRUE)->compare($name1, $name2));

		$cProducer = ProducerLib::getByAmap($this->getStructure($this->amap));

		$this->assertEquals(7, $cProducer->count(), 'sept lignes actives, l\'archivée écartée');

		$this->assertEquals(
			$names,
			array_values($cProducer->getColumnCollection('producer')->getColumn('name')),
			'triées par nom'
		);

	}

	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La ligne est écrite plutôt que construite à la main : depuis C6, `canRead()` interroge aussi
		// l'identifiant, pour le comparer aux producteurs que le connecté suit.
		$eProducerAmap = $this->link($this->structureFirst);
		$eProducerFarm = new Producer(['amap' => $this->getStructure($this->structureFirst)]);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertTrue($eProducerAmap->canRead(), 'l\'administrateur de l\'AMAP voit ses producteurs');
		$this->assertTrue($eProducerAmap->canUpdate(), 'et il écrit la présentation');
		$this->assertTrue($eProducerAmap->acceptCreate());
		$this->assertFalse($eProducerFarm->acceptCreate(), 'une structure productrice n\'a pas de producteurs');

		// ⚠️ La paire, sur le même élément et le même utilisateur, et les deux assertions comptent :
		// `canWrite()` retombe sur `canRead()` dans le cadriciel, donc la lecture ouverte à la ferme
		// lui donnerait l'écriture si l'épingle de `Producer::canWrite()` sautait. Prise seule, la
		// première repasserait au vert le jour où l'épingle disparaît, et la seconde le jour où la
		// lecture se referme : c'est leur conjonction qui tient le contrat de C4.
		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertTrue($eProducerAmap->canRead(), 'l\'administrateur de la ferme lit ce qu\'elle livre');
		$this->assertFalse($eProducerAmap->canUpdate(), 'mais la présentation appartient à l\'AMAP, qui l\'écrit seule');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$this->assertFalse($eProducerAmap->canRead(), 'un tiers ne lit ni n\'écrit');
		$this->assertFalse($eProducerAmap->canUpdate());

		// `canRead()` interroge les deux délégués : une lecture qui ne les charge pas lèverait à
		// l'appel, et le contrat de sélection se resserre sans que rien d'autre ne le dise.
		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eProducerRead = ProducerLib::getById($eProducerAmap['id']);

		$this->assertTrue($eProducerRead->canRead(), 'la sélection des accesseurs porte ce que le droit interroge');

	}

	/**
	 * ⚠️ Le message de succès traverse la redirection de la liste. Défaut prouvé dans le vrai chemin
	 * avant d'être corrigé : une ferme qui livrait deux AMAP et en quitte une est renvoyée sur sa liste
	 * avec `?success=`, la liste n'en compte plus qu'une et redirige, et le message se perdait. La page
	 * décide, l'adresse porte le message : c'est ce que ce contrôle tient.
	 */
	public function testAmapUrlKeepsSuccess(): void {

		$eStructureProducer = new \structure\Structure(['id' => 11, 'type' => \structure\Structure::PRODUCER]);
		$eProducer = new Producer(['id' => 21, 'amap' => new \structure\Structure(['id' => 31])]);

		$this->assertEquals('/ferme/11/amap/21?success=amap%5CProducer%3A%3Aleft', ListUi::urlAmap($eStructureProducer, $eProducer, 'amap\\Producer::left'), 'le message du départ vient avec l\'adresse');
		$this->assertEquals('/ferme/11/amap/21', ListUi::urlAmap($eStructureProducer, $eProducer), 'sans message à porter, l\'adresse reste nue');
		$this->assertEquals('/ferme/11/amap/21?success=a%26b%3Dc', ListUi::urlAmap($eStructureProducer, $eProducer, 'a&b=c'), 'et une valeur ne peut pas injecter un second paramètre');

		$this->assertEquals('/ferme/11/amap/21?origin=tunnel', ListUi::urlAmap($eStructureProducer, $eProducer, origin: 'tunnel'), 'l\'origine voyage seule quand elle est seule');
		$this->assertEquals('/ferme/11/amap/21?success=amap%5CProducer%3A%3Aleft&origin=tunnel', ListUi::urlAmap($eStructureProducer, $eProducer, 'amap\\Producer::left', 'tunnel'), 'et les deux ensemble ne font qu\'une seule chaîne de requête');

	}

	public function testEmptyListRenders(): void {

		$this->assertTrue(new ListUi()->getList(new \structure\Structure(['id' => 11]), new \Collection()) !== '', 'la liste vide ne se rend pas');

	}

	public function testHeaderSelector(): void {

		$eStructureProducer = new \structure\Structure(['id' => 11, 'type' => \structure\Structure::PRODUCER]);

		$eProducerFirst = new Producer(['id' => 21, 'status' => Producer::ACTIVE, 'producer' => $eStructureProducer, 'amap' => new \structure\Structure(['id' => 31, 'name' => 'AMAP du Pont', 'logo' => NULL, 'defaultLogo' => \structure\Structure::AMAP])]);
		$eProducerSecond = new Producer(['id' => 22, 'status' => Producer::ACTIVE, 'producer' => $eStructureProducer, 'amap' => new \structure\Structure(['id' => 32, 'name' => 'AMAP des Prés', 'logo' => NULL, 'defaultLogo' => \structure\Structure::AMAP])]);

		$alone = HeaderUi::getAmap($eStructureProducer, $eProducerFirst, new \Collection([21 => $eProducerFirst]), FALSE);

		// Le menu paraît dès la première AMAP, comme celui des boutiques (choix 1 du lot K, tranché
		// le 02/10). « Toutes les AMAP » n'y paraît qu'avec plusieurs AMAP, la liste
		// redirigeant vers la seule (remarque 1 de K2) ; « Rejoindre une AMAP » y est toujours (remarque 2).
		$this->assertTrue(str_contains($alone, 'href="/ferme/11/amap/21"'), 'la seule AMAP est dans le menu');
		$this->assertFalse(str_contains($alone, 'href="/ferme/11/amap"'), 'le menu d\'une seule AMAP ne mène pas à la liste, qui redirigerait vers elle');
		$this->assertTrue(str_contains($alone, 'href="/amap/index:join?id=11"'), 'une seule AMAP : le menu ne mène pas à « Rejoindre une AMAP »');
		$this->assertFalse(str_contains($alone, 'href="/demarrer/amap"'), 'le menu mène à la création d\'une AMAP, que le parcours refuserait');

		$two = HeaderUi::getAmap($eStructureProducer, $eProducerFirst, new \Collection([21 => $eProducerFirst, 22 => $eProducerSecond]), TRUE);

		$this->assertTrue(str_contains($two, '<h1>AMAP du Pont</h1>'), 'avec deux, le titre porte le nom de l\'AMAP courante');
		$this->assertTrue(str_contains($two, 'href="/ferme/11/amap/22"') and str_contains($two, 'href="/ferme/11/amap/21"'), 'les deux AMAP sont dans le menu');
		$this->assertTrue(str_contains($two, 'href="/ferme/11/amap"') and str_contains($two, 'href="/amap/index:join?id=11"'), 'avec deux, le menu ne mène pas à la liste et à « Rejoindre une AMAP »');
		$this->assertTrue(str_contains($two, 'href="/demarrer/amap"'), 'à qui le parcours accepte, le menu ne mène pas à la création d\'une AMAP');

		// ⚠️ Rejoué avec la SECONDE pour courante, sur la même collection : sans ce tour, un titre
		// écrit `$cProducer->first()` passerait au vert, juste sur la première AMAP, fausse sur toutes
		// les autres, et invisible à la lecture.
		$second = HeaderUi::getAmap($eStructureProducer, $eProducerSecond, new \Collection([21 => $eProducerFirst, 22 => $eProducerSecond]), TRUE);

		$this->assertTrue(str_contains($second, '<h1>AMAP des Prés</h1>'), 'le titre suit l\'AMAP courante, et pas la première de la liste');

	}

	/** Le départ s'offre à qui gère la structure, et à lui seul, en bas de l'écran de paramétrage. */
	public function testSettingsCarryLeave(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$eProducer['amap'] = $this->getStructure($this->amap);
		$eProducer['producer'] = $this->getStructure($this->structureFirst);

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertTrue(str_contains(new ProducerUi()->getLeave($eProducer), 'href="'.HeaderUi::urlLeave($eProducer).'"'), 'qui gère la structure ne trouve pas le départ');

		// Le départ ne vit que sur la page Paramétrage, même pour qui peut quitter (décidé le 2026-11-21).
		$this->assertFalse(str_contains(HeaderUi::getAmap($eProducer['producer'], $eProducer, new \Collection([$eProducer['id'] => $eProducer]), TRUE), 'href="'.HeaderUi::urlLeave($eProducer).'"'), 'la tête de l\'AMAP porte le départ');

		// Un tiers ne quitte rien
		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$this->assertEquals('', new ProducerUi()->getLeave($eProducer), 'un tiers trouve le départ');

	}

	/**
	 * Réactiver le dernier retiré mène à la liste active, avec le message du geste, et l'onglet des
	 * retirés, demandé quand il n'y en a plus, ramène aussi à la liste active.
	 */
	public function testRestoringTheLastArchivedLeadsToActiveList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		$eProducer = $this->link($this->structureFirst);
		$eProducer['amap'] = $eStructureAmap;
		$eProducer['producer'] = $this->getStructure($this->structureFirst);

		ProducerLib::archive($eProducer);

		$this->assertEquals(1, ProducerLib::getCountsByAmap($eStructureAmap)[Producer::ARCHIVED], 'le décor a bien un seul retiré');
		$this->assertEquals('', $this->runProducersRoute($eStructureAmap, ['status' => Producer::ARCHIVED]), 'tant qu\'il reste un retiré, l\'onglet se rend');

		// Le vrai geste : `doRestore` sur le dernier retiré mène à la liste active, le message dans l'adresse.
		// En ajax, un rechargement ne porte pas le message dans l'adresse rechargée : c'est l'action qui décide.
		$url = \structure\StructureUi::urlAmapProducers($eStructureAmap);

		$action = $this->runRestore($eProducer);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'réactiver le dernier retiré ne recharge pas un onglet vide');
		$this->assertEquals($url.'?success=amap\\Producer::restored', $action instanceof \RedirectAction ? $this->getRedirectUrl($action) : '', 'il mène à la liste active, avec son message');
		$this->assertEquals(0, ProducerLib::getCountsByAmap($eStructureAmap)[Producer::ARCHIVED], 'et la ligne est bien réactivée');

		$this->assertEquals($url, $this->runProducersRoute($eStructureAmap, ['status' => Producer::ARCHIVED]), 'plus aucun retiré : l\'onglet demandé ramène à la liste active');

		// Tant qu'il en reste un autre, le geste recharge l'onglet des retirés, qui a encore une ligne
		$eProducerSecond = $this->link($this->structureSecond);
		$eProducerSecond['amap'] = $eStructureAmap;
		$eProducerSecond['producer'] = $this->getStructure($this->structureSecond);

		ProducerLib::archive($eProducer);
		ProducerLib::archive($eProducerSecond);

		$this->assertEquals(\ReloadAction::class, get_class($this->runRestore($eProducer)), 'un retiré restant : l\'onglet se recharge');

	}

	public function testRestoreDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$eProducer['amap'] = $this->getStructure($this->amap);
		$eProducer['producer'] = $this->getStructure($this->structureFirst);

		ProducerLib::archive($eProducer);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertTrue($eProducer->canRestore(), 'le bureau rétablit');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));
		$this->assertFalse($eProducer->canRestore(), 'la ferme qui est partie ne se réadmet pas : c\'est la seule porte que le retrait n\'ouvre pas des deux côtés');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));
		$this->assertFalse($eProducer->canRestore(), 'ni un tiers');

		$eProducer['amapFull'] = FALSE;

		$this->assertTrue($eProducer->acceptRestore(), 'une ligne retirée se rétablit');

		ProducerLib::restore($eProducer);

		$this->assertFalse($eProducer->acceptRestore(), 'une ligne active ne se rétablit pas');

	}

	public function testArchiveRemovesProducerMembershipAtTheLast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eUser = $this->getUser($this->userProducer);

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$this->assertTrue(ProducerLib::getMember($eProducerFirst)->empty(), 'sans adhésion, rien à retirer');

		ProducerLib::prepareArchive($eProducerFirst);
		ProducerLib::prepareArchive($eProducerSecond);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'status' => \structure\Member::IN
		]));

		$eMember = ProducerLib::getMember($eProducerFirst);

		$this->assertFalse($eMember['leaving'], 'deux producteurs actifs : le premier retrait ne retirerait pas l\'adhésion');

		ProducerLib::archive($eProducerFirst);

		$this->assertEquals('producer', $this->getMemberOf($eUser)['role']['fqn'], 'après le premier retrait, la personne reste membre, comme Producteur');

		$eMember = ProducerLib::getMember($eProducerSecond);

		$this->assertEquals($this->getMemberOf($eUser)['id'], $eMember['id'], 'l\'adhésion lue est celle de la personne');
		$this->assertTrue($eMember['leaving'], 'le dernier retrait la retirerait');

		// Le départ par la personne elle-même : `delete()` le refuserait.
		$this->forgetSeed();
		\user\ConnectionLib::setOnline($eUser);

		$fw = new \FailWatch();

		ProducerLib::archive($eProducerSecond);

		$this->assertTrue($fw->ok(), 'le départ par la personne rattachée ne lève rien');
		$this->assertTrue($this->getMemberOf($eUser)->empty(), 'et le dernier retrait retire l\'adhésion');
		$this->assertEquals(Producer::ARCHIVED, Producer::model()->select('status')->whereId($eProducerSecond['id'])->getValue('status'), 'la ligne est bien retirée, dans la même transaction');

		unset($fw);

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		ProducerLib::restore($eProducerFirst);

		$eMember = $this->getMemberOf($eUser);

		$this->assertEquals('producer', $eMember['role']['fqn'], 'la réactivation recrée l\'adhésion Producteur');
		$this->assertEquals(\structure\Member::IN, $eMember['status'], 'active');

		ProducerLib::archive($eProducerFirst);

		$this->assertTrue($this->getMemberOf($eUser)->empty(), 'un retrait rejoué derrière la retire de nouveau');

	}

	public function testArchiveKeepsAdminMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eUser = $this->getUser($this->userProducer);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

		$eProducer = $this->link($this->structureFirst);

		$eMember = ProducerLib::getMember($eProducer);

		$this->assertEquals('admin', $eMember['role']['fqn'], 'l\'adhésion lue est celle de l\'administrateur');
		$this->assertFalse($eMember['leaving'], 'un administrateur qui livre ne perdrait pas son adhésion');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		ProducerLib::archive($eProducer);

		$this->assertEquals('admin', $this->getMemberOf($eUser)['role']['fqn'], 'son dernier producteur retiré, il reste administrateur');

		$fw = new \FailWatch();

		ProducerLib::restore($eProducer);

		$this->assertTrue($fw->ok(), 'la réactivation ne tente pas de doublon');
		$this->assertEquals('admin', $this->getMemberOf($eUser)['role']['fqn'], 'et ne touche pas son rôle');
		$this->assertEquals(Producer::ACTIVE, Producer::model()->select('status')->whereId($eProducer['id'])->getValue('status'), 'la ligne est bien réactivée');

	}

	private function getMemberOf(\user\User $eUser): \structure\Member {

		return \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($this->amap)
			->whereUser($eUser)
			->get();

	}

	public function testListTabsAndRestoreButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		// La réponse que la page pose (`page/producer.p.php`), que `AmapCloseTest` éprouve sur une AMAP fermée.
		$eStructureAmap['inviteCreate'] = TRUE;
		$eStructureAmap['inviteFull'] = FALSE;
		$eRole = \structure\RoleLib::getOne($eStructureAmap, 'producer');
		$ui = new ProducerUi();

		$eProducer = $this->link($this->structureFirst);

		$this->assertEquals('', $ui->getFilters($eStructureAmap, ProducerLib::getCountsByAmap($eStructureAmap), Producer::ACTIVE), 'aucun filtre tant que personne n\'est parti');

		ProducerLib::archive($eProducer);

		$counts = ProducerLib::getCountsByAmap($eStructureAmap);
		$filters = $ui->getFilters($eStructureAmap, $counts, Producer::ARCHIVED);

		// Comme la page le pose, pour l'écran vide de la liste active : le retiré ne livre rien.
		$eStructureAmap['producersFormer'] = ($counts[Producer::ARCHIVED] > 0);

		$this->assertTrue(str_contains($filters, '?status=archived"'), 'la seconde option du filtre ne mène pas aux retirés');

		$cArchived = ProducerLib::getByAmap($eStructureAmap, Producer::ARCHIVED);
		ProducerLib::fillDeliveringUntil($cArchived);
		$cArchived->setColumn('amapFull', ProducerLib::isFull($eStructureAmap));
		$avecOnglets = $ui->getList($eStructureAmap, $cArchived, $eRole, Producer::ARCHIVED, TRUE);

		$this->assertTrue(str_contains($avecOnglets, '<a data-ajax="/amap/producer:doRestore" post-id="'.$eProducer['id'].'"'), 'la réactivation n\'est pas sur la ligne');

		$this->assertFalse(str_contains($ui->getList($eStructureAmap, $this->getActive($eStructureAmap), $eRole, Producer::ACTIVE, TRUE), 'doRestore'), 'rien à réactiver sur la liste des actifs');

	}

	/**
	 * Les gestes de la roue, sur chaque ligne active et dans la tête de la fiche : chaque entrée ne
	 * paraît que si son action l'accepte, et la roue de la fiche porte la désignation d'un référent,
	 * seul geste de la fiche qui l'ouvre.
	 */
	public function testGearOnListAndSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		$eRole = \structure\RoleLib::getOne($eStructureAmap, 'producer');
		$ui = new ProducerUi();

		$eProducerLinked = $this->link($this->structureFirst);
		$eProducer = ProducerLib::getByAmapAndId($eStructureAmap, $eProducerLinked['id']);

		$liste = $ui->getList($eStructureAmap, $this->getActive($eStructureAmap), $eRole, Producer::ACTIVE, FALSE);

		$this->assertTrue(str_contains($liste, 'href="'.ProducerUi::urlUpdate($eProducer).'"'), 'la ligne ne mène pas à la modification');
		$this->assertTrue(str_contains($liste, 'href="'.ReferentUi::urlCreate($eProducer).'"'), 'ni à la désignation d\'un référent');
		$this->assertTrue(str_contains($liste, 'href="'.ProducerUi::urlArchive($eProducer).'"'), 'ni au retrait');

		$this->assertTrue(str_contains($ui->getUpdate($eProducer), 'href="'.ReferentUi::urlCreate($eProducer).'"'), 'la roue de la fiche ne porte pas la désignation, seule à l\'ouvrir');

		// Chaque entrée ne paraît que si son action l'accepte : une ligne retirée n'a plus de roue du tout
		ProducerLib::archive($eProducerLinked);
		$eProducerLinked['status'] = Producer::ARCHIVED;
		$eProducerLinked['amap'] = $eStructureAmap;
		$eProducerLinked['producer'] = $this->getStructure($this->structureFirst);

		$this->assertEquals('', $ui->getUpdate($eProducerLinked), 'retirée, ni modification ni retrait : pas de roue qui n\'ouvrirait sur rien');

		// Un producteur qui n'administre pas l'AMAP ne voit que ce que ses droits ouvrent
		$eProducerRead = ProducerLib::getById($this->link($this->structureSecond)['id']);

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$roue = $ui->getUpdate($eProducerRead);

		$this->assertFalse(str_contains($roue, 'href="'.ProducerUi::urlUpdate($eProducerRead).'"'), 'la ferme ne modifie pas la présentation que l\'AMAP fait d\'elle');
		$this->assertTrue(str_contains($roue, 'href="'.ProducerUi::urlArchive($eProducerRead).'"'), 'mais elle peut partir, donc le retrait reste');

	}

	public function testCountsByAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertEquals([Producer::ACTIVE => 0, Producer::ARCHIVED => 0], ProducerLib::getCountsByAmap($eStructureAmap), 'les deux clés sont toujours là, à zéro : l\'onglet teste un compte, pas une clé');

		$eProducer = $this->link($this->structureFirst);
		$this->link($this->structureSecond);

		$this->assertEquals([Producer::ACTIVE => 2, Producer::ARCHIVED => 0], ProducerLib::getCountsByAmap($eStructureAmap));

		ProducerLib::archive($eProducer);

		$this->assertEquals([Producer::ACTIVE => 1, Producer::ARCHIVED => 1], ProducerLib::getCountsByAmap($eStructureAmap), 'un retiré fait apparaître l\'onglet');
		$this->assertEquals([$this->structureFirst], $this->ids(ProducerLib::getByAmap($eStructureAmap, Producer::ARCHIVED)->getColumnCollection('producer')), 'et la liste de cet onglet ne porte que lui');
		$this->assertEquals([$this->structureSecond], $this->ids(ProducerLib::getByAmap($eStructureAmap)->getColumnCollection('producer')), 'quand la liste par défaut ne porte que l\'autre');

	}

	public function testArchiveDoorsAndState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$eProducer['amap'] = $this->getStructure($this->amap);
		$eProducer['producer'] = $this->getStructure($this->structureFirst);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertTrue($eProducer->canArchive(), 'le bureau retire un producteur');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));
		$this->assertTrue($eProducer->canArchive(), 'la ferme quitte le collectif : même transition, seconde porte');

		$this->forgetSeed();
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));
		$this->assertFalse($eProducer->canArchive(), 'un tiers ne fait ni l\'un ni l\'autre');

		$this->assertTrue($eProducer->acceptArchive(), 'une ligne active se retire');

		$eProducer['status'] = Producer::ARCHIVED;

		$this->assertFalse($eProducer->acceptArchive(), 'une ligne déjà retirée ne se retire pas deux fois');

	}

	/**
	 * L'aller-retour, relevé comme un inventaire et comparé terme à terme.
	 *
	 * ⚠️ Le contrôle qui compte n'est pas « la ligne redevient active », c'est « elle redevient
	 * exactement ce qu'elle était » : un rétablissement qui rendrait un droit de plus ou de moins
	 * serait un défaut, et il passerait inaperçu derrière une assertion sur le seul statut.
	 */
	public function testRestoreGivesBackTheSameRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProducer = $this->link($this->structureFirst);
		$eProducer['amap'] = $eStructureAmap;
		$eProducer['producer'] = $eStructureProducer;
		$eProducer['description'] = '<main><p>Avant le retrait.</p></main>';

		ProducerLib::update($eProducer, ['description']);

		$inventory = function(Producer $e) use ($eStructureAmap, $eStructureProducer) {

			$eProducerPrepared = $this->prepare($this->userProducer);

			// Comme la page le pose sur la liste
			$e['amapFull'] = ProducerLib::isFull($eStructureAmap);

			return [
				'canRead' => $e->canRead(),
				'canUpdate' => $e->canUpdate(),
				'canArchive' => $e->canArchive(),
				'canRestore' => $e->canRestore(),
				'acceptUpdate' => $e->acceptUpdate(),
				'acceptArchive' => $e->acceptArchive(),
				'acceptRestore' => $e->acceptRestore(),
				// Ce que l'écran appelle, et non seulement ses composants
				'assertArchive' => $e->assertArchive(),
				'assertRestore' => $e->assertRestore(),
				'listeAmap' => ProducerLib::getByAmap($eStructureAmap)->count(),
				'listeFerme' => ProducerLib::getByProducer($eStructureProducer)->count(),
				'fiche' => ProducerLib::getByAmapAndId($eStructureAmap, $e['id'])->notEmpty(),
				'description' => ProducerLib::getById($e['id'])['description'],
				// La valeur que l'onglet lit, et la seule du lot qui soit déjà tombée une fois
				'comptes' => ProducerLib::getCountsByAmap($eStructureAmap),
				// Les trois seaux de l'invitation : la transition déplace la structure de l'un à l'autre
				'joignables' => $this->ids($eProducerPrepared['cStructureJoinable']),
				'rattachees' => $this->ids($eProducerPrepared['cStructureLinked']),
				'retirees' => $this->ids($eProducerPrepared['cStructureArchived'])
			];

		};

		$before = $inventory($eProducer);

		$this->assertEquals(
			[
				'canRead' => TRUE, 'canUpdate' => TRUE, 'canArchive' => TRUE, 'canRestore' => TRUE,
				'acceptUpdate' => TRUE, 'acceptArchive' => TRUE, 'acceptRestore' => FALSE,
				'assertArchive' => TRUE, 'assertRestore' => FALSE,
				'listeAmap' => 1, 'listeFerme' => 1, 'fiche' => TRUE,
				'description' => '<main><p>Avant le retrait.</p></main>',
				'comptes' => [Producer::ACTIVE => 1, Producer::ARCHIVED => 0],
				'joignables' => [$this->structureSecond], 'rattachees' => [$this->structureFirst], 'retirees' => []
			],
			$before,
			'l\'état d\'avant est celui qu\'on croit : sans cette ligne, la comparaison finale pourrait être vraie de deux états faux'
		);

		ProducerLib::archive($eProducer);

		$this->assertEquals(
			[
				'canRead' => TRUE, 'canUpdate' => TRUE, 'canArchive' => TRUE, 'canRestore' => TRUE,
				'acceptUpdate' => FALSE, 'acceptArchive' => FALSE, 'acceptRestore' => TRUE,
				'assertArchive' => FALSE, 'assertRestore' => TRUE,
				'listeAmap' => 0, 'listeFerme' => 0, 'fiche' => FALSE,
				'description' => '<main><p>Avant le retrait.</p></main>',
				'comptes' => [Producer::ACTIVE => 0, Producer::ARCHIVED => 1],
				'joignables' => [$this->structureFirst, $this->structureSecond], 'rattachees' => [], 'retirees' => [$this->structureFirst]
			],
			$inventory($eProducer),
			'retirée : **aucun `can*` ne bouge**, c\'est l\'état qui ferme tout sauf le rétablissement, et la présentation est conservée'
		);

		ProducerLib::restore($eProducer);

		$this->assertEquals($before, $inventory($eProducer), 'rétablie, elle est exactement ce qu\'elle était');

	}

	public function testArchiveRemovesFromBothLists(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProducer = $this->link($this->structureFirst);

		$this->assertEquals(1, ProducerLib::getByAmap($eStructureAmap)->count(), 'la ligne est dans la liste du bureau');
		$this->assertEquals(1, ProducerLib::getByProducer($eStructureProducer)->count(), 'et dans celle de la ferme');

		ProducerLib::archive($eProducer);

		$this->assertEquals(Producer::ARCHIVED, ProducerLib::getById($eProducer['id'])['status'], 'la ligne existe toujours, elle est archivée');
		$this->assertEquals(0, ProducerLib::getByAmap($eStructureAmap)->count(), 'elle quitte la liste du bureau');
		$this->assertEquals(0, ProducerLib::getByProducer($eStructureProducer)->count(), 'et celle de la ferme');
		$this->assertTrue(ProducerLib::getByAmapAndId($eStructureAmap, $eProducer['id'])->empty(), 'et la fiche du producteur');

	}

	public function testGetByProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eStructureSecond = $this->getStructure($this->structureSecond);

		$this->assertEquals(0, ProducerLib::getByProducer($eStructureProducer)->count(), 'une ferme qui ne livre rien');

		$eProducer = $this->link($this->structureFirst);

		$cProducer = ProducerLib::getByProducer($eStructureProducer);

		$this->assertEquals(1, $cProducer->count());
		$this->assertEquals($this->amap, $cProducer->first()['amap']['id'], 'la ligne porte l\'AMAP, sélection explicite');
		$this->assertTrue($cProducer->first()['amap']->offsetExists('name'), 'avec son nom, que la liste affiche');
		$this->assertFalse($cProducer->first()['amap']->offsetExists('siret'), 'et sans le SIRET');
		$this->assertEquals(0, ProducerLib::getByProducer($eStructureSecond)->count(), 'la lecture est bornée à la ferme demandée');

		$this->assertEquals(
			[$this->amap => $this->structureFirst],
			ProducerLib::getFarmByAmap(new \Collection([$this->amap => $this->getStructure($this->amap)]), new \Collection([$this->structureFirst => $eStructureProducer])),
			'la carte de l\'accueil sait par quelle ferme entrer'
		);

		ProducerLib::archive($eProducer);

		$this->assertEquals([], ProducerLib::getFarmByAmap(new \Collection([$this->amap => $this->getStructure($this->amap)]), new \Collection([$this->structureFirst => $eStructureProducer])), 'plus de porte quand la ferme a quitté');

	}

	/**
	 * `structure\Feature.hasAmap`, que le menu lit sur chaque écran de structure à la place d'une
	 * requête sur `amapProducer`. Le cas que le lot peut rater est celui du milieu : une structure qui
	 * livre deux AMAP et en quitte une garde son entrée de menu.
	 */
	public function testHasAmapFollowsProducerLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		// Le drapeau, et le menu qui le lit, sont lus sous la structure qui porte la ligne de `structure\Feature`
		$eStructure = $this->readStructure($this->structureFirst);

		$this->assertFalse($this->hasAmap($eStructure), 'une structure qui ne livre aucune AMAP');
		$this->assertFalse($this->inStructure($eStructure, fn() => $eStructure->assertAmapProducer()), 'et le menu ne lui ouvre pas la catégorie');

		$eProducerFirst = $this->link($this->structureFirst);

		$eStructure = $this->readStructure($this->structureFirst);

		$this->assertTrue($this->hasAmap($eStructure), 'l\'entrée allume le drapeau');
		$this->assertTrue($this->inStructure($eStructure, fn() => $eStructure->assertAmapProducer()), 'et le menu ouvre la catégorie');
		$this->assertFalse($this->hasAmap($this->readStructure($this->structureSecond)), 'la structure d\'à côté reste éteinte');

		$eProducerSecond = $this->linkTo($this->amapSecond, $this->structureFirst);

		$this->assertTrue($this->hasAmap($this->readStructure($this->structureFirst)), 'une seconde AMAP livrée le laisse allumé');

		ProducerLib::archive($eProducerSecond);

		$this->assertTrue($this->hasAmap($this->readStructure($this->structureFirst)), 'le retrait de l\'une des deux le laisse allumé');

		ProducerLib::archive($eProducerFirst);

		$eStructure = $this->readStructure($this->structureFirst);

		$this->assertFalse($this->hasAmap($eStructure), 'le retrait de la dernière l\'éteint');
		$this->assertFalse($this->inStructure($eStructure, fn() => $eStructure->assertAmapProducer()), 'et le menu referme la catégorie');

		ProducerLib::restore($eProducerFirst);

		$this->assertTrue($this->hasAmap($this->readStructure($this->structureFirst)), 'la réactivation le rallume');

	}

	/**
	 * L'entrée AMAP du menu de gauche, quand la structure en livre plusieurs : une seule entrée, qui
	 * mène à la liste et porte le fond de l'entrée choisie sur tous les écrans AMAP.
	 *
	 * Tout tient à une clé unique, `amap`, et c'est la seule chose que ce cas protège. `updateHeader`
	 * (`main/main/static/js/instruction.js`) retire `selected` de **tous** les `[data-sub-nav]`
	 * puis ne le repose que sur l'égalité **exacte** `[data-sub-nav-menu="<nav>"][data-sub-nav="<subNav>"]`.
	 * L'entrée ne peut donc être marquée en navigation ajax que si chaque écran AMAP transmet la clé
	 * qu'elle porte. Une vue qui reviendrait à une clé par AMAP (`amap-<id>`) laisserait l'entrée sans
	 * fond dès le premier geste, sans erreur et sans que rien ne la rende au rechargement : c'est le
	 * défaut que ce cas attrape, et il se constate ici sur la valeur de `$subNav`, seul endroit où le
	 * contrat des vues et celui du menu se rencontrent.
	 *
	 * Et l'entrée n'a rien de particulier : elle est celle que `getSubNav()` rend pour n'importe quelle
	 * catégorie, et c'est déjà celle que rend l'amont, qui pose `$categories[] = 'amap'`. Ce qui le
	 * permet est que l'adresse générique de la catégorie soit bien celle de la liste des AMAP, constaté
	 * ici aussi. Le menu propre aux AMAP que ce lot a retiré n'a jamais quitté notre arbre de travail,
	 * ce que les gardes de la fin disent sur place, pour qui en chercherait la trace en production.
	 */
	public function testAmapNavIsOneSelectedEntry(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->link($this->structureFirst);
		$this->linkTo($this->amapSecond, $this->structureFirst);

		$eStructure = $this->readStructure($this->structureFirst);

		$this->assertEquals(2, ProducerLib::getMemorizedByProducer($eStructure)->count(), 'la structure livre bien deux AMAP, sans quoi « une seule entrée » ne constaterait rien');

		$this->assertEquals(
			\amap\ListUi::url($eStructure),
			\structure\StructureUi::urlSelling($eStructure, 'amap'),
			'l\'adresse générique de la catégorie est celle de la liste des AMAP, ce qui est ce qui permet à l\'entrée de n\'avoir aucun code à elle'
		);

		// Les deux attributs que `updateHeader` égalise exactement pour marquer l'entrée en navigation ajax.
		$navAmap = new \structure\MenuUi()->getMainTabs($eStructure, 'selling', 'amap');

		$this->assertTrue(str_contains($navAmap, 'data-sub-nav-menu="selling" data-sub-nav="amap"'), 'l\'entrée de la catégorie AMAP ne porte pas la clé `amap` que le script égalise');

		// Celle-ci porte sur toute la sortie à dessein, et non sur l'entrée : ce qu'elle refuse est qu'une
		// entrée par AMAP apparaisse quelque part, menu ou fil d'Ariane. Le motif exige un chiffre, pour
		// que le rouge ne nomme qu'une entrée par AMAP et aucune autre clé qui commencerait par `amap-`.
		$this->assertEquals(0, preg_match('#data-sub-nav="amap-\d#', $navAmap), 'et aucune entrée par AMAP livrée, ni dans le menu ni dans le fil d\'Ariane');

	}

	public function testIsAmapProducer(): void {

		$eStructureAmap = new \structure\Structure(['type' => \structure\Structure::AMAP]);
		$eStructureProducer = new \structure\Structure(['type' => \structure\Structure::PRODUCER]);
		$eRoleProducer = new \structure\Role(['fqn' => 'producer']);
		$eRoleAdmin = new \structure\Role(['fqn' => 'admin']);

		$build = fn(string $type, \structure\Structure $eStructure, \structure\Role $eRole) => new \structure\Invite([
			'type' => $type,
			'structure' => $eStructure,
			'memberRole' => $eRole
		]);

		$this->assertTrue($build(\structure\Invite::MEMBER, $eStructureAmap, $eRoleProducer)->isAmapProducer());
		$this->assertFalse($build(\structure\Invite::MEMBER, $eStructureAmap, $eRoleAdmin)->isAmapProducer(), 'le bureau');
		$this->assertFalse($build(\structure\Invite::MEMBER, $eStructureProducer, $eRoleProducer)->isAmapProducer(), 'une ferme');
		$this->assertFalse($build(\structure\Invite::CUSTOMER, $eStructureAmap, new \structure\Role())->isAmapProducer(), 'un client, sans rôle');

	}

	public function testExpiredInvite(): void {

		$this->assertFalse(new \structure\Invite(['expiresAt' => date('Y-m-d', strtotime('-1 day'))])->acceptExpired());
		$this->assertTrue(new \structure\Invite(['expiresAt' => \Clock::date()])->acceptExpired());
		$this->assertTrue(new \structure\Invite(['expiresAt' => NULL])->acceptExpired());

	}

	/**
	 * Exécute `/ferme/{id}/producteurs` comme HttpRoute le ferait : rend l'adresse vers laquelle la page
	 * redirige, ou une chaîne vide quand elle rend l'écran. Forme reprise de `shop/test/ShopFqn.t.php`.
	 */
	private function runProducersRoute(\structure\Structure $eStructureAmap, array $get): string {

		// Le lanceur exécute tous les fichiers du package dans un seul processus : la méthode est
		// reposée à la sortie, sinon les fichiers suivants en héritent
		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		$_GET = $get;

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		try {
			\Page::execute(\Route::getCompatiblePages('ferme/'.$eStructureAmap['id'].'/producteurs'), new \stdClass());
		} catch(\RedirectAction $action) {
			return $this->getRedirectUrl($action);
		} catch(\ViewAction $action) {
			return '';
		} catch(\Action $action) {
			$this->assertFail('la liste des producteurs a rendu '.get_class($action));
			return '';
		} finally {
			$_GET = [];
			$method->setValue(NULL, $methodBefore);
		}

		$this->assertFail('la liste des producteurs n\'a levé aucune action');
		return '';

	}

	/** Exécute le vrai `amap/producer:doRestore` et rend l'action qu'il lève. */
	private function runRestore(Producer $eProducer): \Action {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		// `amap/producer:doRestore` suit la convention package/page:action : getPages() la résout
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = ['id' => $eProducer['id']];
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, 'amap/producer:doRestore'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		$this->assertFail('la réactivation n\'a levé aucune action');
		return new \ViewAction(new \stdClass());

	}

	private function getRedirectUrl(\RedirectAction $action): string {

		$url = new \ReflectionProperty($action, 'url');

		return $url->getValue($action);

	}

	/**
	 * Le plafond de `ShopSetting::PRODUCERS_MAX`, compté sur les producteurs actifs : à un du plafond, l'AMAP en
	 * accueille encore un, et plein, elle n'en accueille plus.
	 */
	public function testTheLastProducerUnderTheMaximumJoins(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->fillProducers(\shop\ShopSetting::PRODUCERS_MAX - 1);

		$this->assertFalse(ProducerLib::isFull($eStructureAmap), 'à un producteur du plafond, l\'AMAP en accueille encore un');
		$this->assertTrue($this->inviteProducer('zztest-dernier@example.org')->exists(), 'et l\'invite');

		$eProducer = $this->link($this->structureFirst);

		$this->assertTrue($eProducer->exists(), 'le '.\shop\ShopSetting::PRODUCERS_MAX.'e producteur entre');
		$this->assertTrue(ProducerLib::isFull($eStructureAmap), 'et l\'AMAP pleine n\'en accueille plus');

	}

	/**
	 * Le refus tient à l'entrée (`ProducerLib::create()`), que l'acceptation d'une invitation appelle : une invitation
	 * envoyée avant que l'AMAP soit pleine y arrive aussi. La réactivation d'un retiré est refusée de même.
	 */
	public function testTheProducerOverTheMaximumIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le décor peut faire participer la première ferme à la boutique de l'AMAP sans qu'elle la livre : sa place
		// dans la boutique remplirait celle-ci avant l'AMAP (`testTheFullShopOfTheAmapRefusesANewProducer()`)
		$this->leaveShop($this->structureFirst);

		$eProducerArchived = $this->link($this->structureSecond);
		ProducerLib::archive($eProducerArchived);

		$this->fillProducers(\shop\ShopSetting::PRODUCERS_MAX);

		$fw = new \FailWatch();

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		$this->assertFalse($eProducer->exists(), 'le '.(\shop\ShopSetting::PRODUCERS_MAX + 1).'e producteur n\'entre pas');
		$this->assertEquals([['amap', 'Producer::full']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()), 'et le message le dit');

		$fw = new \FailWatch();

		$this->assertFalse($this->inviteProducer('zztest-plein@example.org')->exists(), 'l\'AMAP pleine n\'invite plus de producteur');
		$this->assertEquals([['amap', 'Producer::full']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()), 'et le message le dit');

		$eProducerArchived = ProducerLib::getById($eProducerArchived['id'], Producer::getSelection());
		$eProducerArchived['amapFull'] = ProducerLib::isFull($eProducerArchived['amap']);

		$this->assertFalse($eProducerArchived->acceptRestore(), 'un retiré ne se réactive pas dans une AMAP pleine');

		$fw = new \FailWatch();

		$this->restoreProducer($eProducerArchived, $this->getUser($this->userProducer));

		$this->assertEquals(Producer::ARCHIVED, Producer::model()->select('status')->whereId($eProducerArchived['id'])->get()['status'], 'et la réactivation forcée est refusée');
		$this->assertEquals([['amap', 'Producer::full']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()));

	}

	/**
	 * La boutique de l'AMAP garde la place d'une structure qui y participe sans livrer l'AMAP, comme un retiré
	 * qui doit encore des paniers : pleine avant l'AMAP, elle refuse une structure neuve avant toute écriture, et
	 * laisse entrer celle qui y participe déjà.
	 */
	public function testTheFullShopOfTheAmapRefusesANewProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = \shop\ShopLib::getByAmap($eStructureAmap);

		$this->assertTrue($eShop->notEmpty(), 'l\'AMAP du décor a sa boutique');

		$this->joinAsProducer($eShop, $this->getStructure($this->structureFirst));

		$this->fillProducers(\shop\ShopSetting::PRODUCERS_MAX - 1);

		$this->assertFalse(ProducerLib::isFull($eStructureAmap), 'l\'AMAP n\'est pas pleine');
		$this->assertTrue(\shop\ShareLib::isFull($eShop), 'sa boutique l\'est');

		$fw = new \FailWatch();

		$eProducer = new Producer([
			'amap' => $eStructureAmap,
			'producer' => $this->getStructure($this->structureSecond),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		$this->assertFalse($eProducer->exists(), 'une structure neuve n\'entre pas');
		$this->assertEquals([['amap', 'Producer::shopFull']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()), 'et le message parle de la boutique');

		$eProducer = $this->link($this->structureFirst);

		$this->assertTrue($eProducer->exists(), 'la structure qui participe déjà entre');

	}

	/**
	 * Retire la structure de la boutique de l'AMAP, dans la transaction du test.
	 */
	private function leaveShop(int $structure): void {

		$eShop = \shop\ShopLib::getByAmap($this->getStructure($this->amap));

		if($eShop->notEmpty()) {
			\shop\ShopLib::leaveShared($eShop, $this->getStructure($structure));
		}

	}

	/**
	 * L'invitation d'un producteur, sans envoi de courriel, telle que le formulaire de l'AMAP la bâtit.
	 */
	private function inviteProducer(string $email): \structure\Invite {

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'sendMail' => FALSE,
			'cRole' => \structure\RoleLib::getByStructure($eStructureAmap),
			'cSection' => new \Collection()
		]);

		$fw = new \FailWatch();

		$eInvite->build(['memberRole', 'memberSection', 'email'], [
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer')['id'],
			'memberSection' => '',
			'email' => $email
		]);

		$this->assertTrue($fw->ok(), 'l\'invitation se bâtit');

		\structure\InviteLib::create($eInvite);

		return $eInvite;

	}

	/**
	 * Fait monter l'AMAP à `$producers` producteurs actifs avec des structures posées dans la transaction du test,
	 * sans leur base : vingt structures créées par `StructureLib::create()` demanderaient chacune la sienne, que
	 * l'entrée dans l'AMAP ne lit pas. Les structures du décor restent dehors, pour que le test les fasse entrer
	 * lui-même.
	 */
	private function fillProducers(int $producers): void {

		$eStructureAmap = $this->getStructure($this->amap);

		$missing = $producers - Producer::model()->whereAmap($eStructureAmap)->whereStatus(Producer::ACTIVE)->count();

		for($position = 1; $position <= $missing; $position++) {

			// Sans `StructureLib::create()` ni `build()` : la ligne seule, données légales comprises, est ce que
			// l'entrée lit (`ProducerLib::create()`), et la base de la structure n'y sert pas.
			$eStructure = new \structure\Structure([
				'name' => 'zzTest producteur de l\'AMAP '.$position,
				'legalEmail' => 'zztest.amap-producer-'.$position.'@example.org',
				'type' => \structure\Structure::PRODUCER,
				'producerType' => \structure\Structure::REAL,
				'status' => \structure\Structure::ACTIVE,
				'interstitials' => [],
			]);

			\structure\Structure::model()->insert($eStructure);

			$eStructure = $this->getStructure($eStructure['id']);

			$this->seedLegal($eStructure);

			$this->createProducer(new Producer([
				'amap' => $eStructureAmap,
				'producer' => $eStructure,
				'user' => $this->getUser($this->userProducer)
			]), $this->getUser($this->userProducer));
		}

		$this->assertEquals($producers, Producer::model()->whereAmap($eStructureAmap)->whereStatus(Producer::ACTIVE)->count(), 'l\'AMAP compte '.$producers.' producteurs actifs');

	}

	private function prepare(int $user): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'user' => $this->getUser($user)
		]);

		ProducerLib::prepareCreate($eProducer);

		return $eProducer;

	}

	/**
	 * Le décor propre à ce fichier : une seconde AMAP, semée par le décor commun. Une structure qui
	 * livre deux AMAP ne se monte pas autrement, `UNIQUE(amap, producer)` refusant deux lignes sur
	 * la même.
	 */
	private function seedAmapSecond(): \structure\Structure {

		return $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_SECOND, $this->getUser(self::USER));

	}

	private function link(int $structure): Producer {
		return $this->linkTo($this->amap, $structure);
	}

	private function linkTo(int $amap, int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return $eProducer;

	}

	/**
	 * La structure relue après une écriture : `Structure::conf()` mémoïse la ligne `Feature` par
	 * identifiant pour la durée du processus, et rendrait l'état d'avant le geste.
	 */
	private function readStructure(int $structure): \structure\Structure {

		$this->forgetSeed();

		return $this->getStructure($structure);

	}

	/** Le drapeau `hasAmap` d'une structure, ligne de `structure\Feature` qu'elle porte, lu sous elle. */
	private function hasAmap(\structure\Structure $eStructure): bool {
		return $this->inStructure($eStructure, fn() => $eStructure->conf(\structure\Feature::class)['hasAmap']);
	}

	/** L'acceptation telle que `doJoin` la joue : prepareShare(), build() sur le choix, puis accept(). */
	private function accept(\structure\Invite $eInvite, int $structure): void {

		$eUser = \user\ConnectionLib::getOnline();

		\structure\InviteLib::prepareShare($eInvite);

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $structure]);

		$accepted = \structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($accepted, 'acceptation de la structure '.$structure);

	}

	/** La liste active telle que la page la prépare pour le bureau, référents et distributions tenues compris. */
	private function getActive(\structure\Structure $eStructureAmap): \Collection {

		$cProducer = ProducerLib::getByAmap($eStructureAmap);

		ReferentLib::fillProducers($eStructureAmap, $cProducer);
		DistributionHolderLib::fillProducers($eStructureAmap, $cProducer);
		$cProducer->setColumn('amapFull', ProducerLib::isFull($eStructureAmap));

		return $cProducer;

	}

	/**
	 * La fiche, avec ses référents et ses contrats ici toujours vides, l'un et l'autre ayant leur
	 * propre suite (`amap/test/Referent.t.php`, `amap/test/ContractAmapSide.t.php`).
	 */
	private function getSheet(ProducerUi $ui, Producer $eProducer): string {

		$eProducer['cContract'] = new \Collection();
		$eProducer['contractsCurrent'] = 0;
		$eProducer['contractsShown'] = 0;
		$eProducer['cContractFinished'] = new \Collection();
		$eProducer['finishedOlder'] = 0;
		$eProducer['finishedPlaces'] = [];
		$eProducer['eContractNew'] = ContractLib::getNew($eProducer);
		DistributionLib::fillDistributionsDesignableByProducers(new \Collection([$eProducer['id'] => $eProducer]));

		return $ui->getSheet($eProducer, new \Collection(), new \Collection(), []);

	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

	private function createInvite(string $fqn = 'producer'): \structure\Invite {
		return $this->writeInvite($this->newInvite($fqn));
	}

	private function newInvite(string $fqn = 'producer'): \structure\Invite {

		$eStructureAmap = $this->getStructure($this->amap);

		return new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, $fqn),
			'email' => NULL,
			'notifyEmail' => FALSE
		]);

	}

	/** L'invitation telle que la bâtit le formulaire de l'équipe (`structure/page/invite.p.php`), par `build()`. */
	private function buildInvite(string $fqn, string $email): \structure\Invite {

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'member' => new \structure\Member(),
			'type' => \structure\Invite::MEMBER,
			'cRole' => \structure\RoleLib::getByStructure($eStructureAmap),
			'cSection' => \structure\SectionLib::getByStructure($eStructureAmap, onlyOpen: TRUE)
		]);

		$eInvite->build(\structure\InviteLib::getPropertiesCreate()($eInvite), [
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, $fqn)['id'],
			'email' => $email
		]);

		return $eInvite;

	}

	/**
	 * Hors transaction, l'invitation est écrite pour de bon dès `InviteLib::create()` : l'appelant
	 * garde l'élément qu'il a passé, qui reçoit son id à l'insertion, pour que `clean()` la retrouve
	 * même si la relecture lève.
	 */
	private function writeInvite(\structure\Invite $eInvite): \structure\Invite {

		\structure\InviteLib::create($eInvite);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

	/**
	 * Les structures du décor qui livrent l'AMAP, et elles seules.
	 *
	 * Ce qu'un test sait, c'est ce qu'il a posé. Compter toutes les lignes de l'AMAP affirme en plus
	 * que personne d'autre n'y a écrit : c'était vrai jusqu'au 2026-09-21, où un script de recette a
	 * semé sous le même nom de structure que ce décor et rendu dix tests rouges sans que leur package
	 * ait bougé. L'appartenance, elle, reste vraie quel que soit le voisinage.
	 *
	 * @param int[] $structures
	 */
	private function assertProducers(array $structures, string $message): void {

		$producers = Producer::model()
			->select(['producer'])
			->whereAmap($this->amap)
			->whereProducer('IN', [$this->structureFirst, $this->structureSecond])
			->getCollection()
			->getColumnCollection('producer')
			->getIds();

		sort($producers);
		sort($structures);

		$this->assertEquals($structures, $producers, $message);

	}

	private function countMembers(\user\User $eUser): int {

		return \structure\Member::model()
			->whereUser($eUser)
			->whereStructure($this->amap)
			->count();

	}

	private function clean(\structure\Invite $eInvite): void {

		// L'invitation d'abord, et seulement si elle a été écrite : c'est la ligne qu'un échec plus bas
		// laisserait dans l'AMAP du décor, où `StartTest` et `ProducerInviteFinishedTest` la comptent.
		if($eInvite->exists()) {

			\structure\Invite::model()
				->whereId($eInvite['id'])
				->delete();

		}

		Producer::model()
			->whereAmap($this->amap)
			->whereProducer('IN', [$this->structureFirst, $this->structureSecond])
			->delete();

		\structure\Member::model()
			->whereUser('IN', [$this->userProducer, $this->userEmployee])
			->whereStructure($this->amap)
			->delete();

		// Ces méthodes-là valident leur transaction : le drapeau que `ProducerLib::create()` a allumé
		// survivrait à la suppression de la ligne, qui ne passe pas par `archive()`.
		foreach([$this->structureFirst, $this->structureSecond] as $structure) {
			\structure\FeatureLib::updateFeature($this->getStructure($structure), 'hasAmap', FALSE);
		}

	}

}
?>
