<?php
namespace amap;

/**
 * Les référents d'un producteur : qui peut être désigné, qui désigne, ce que le référent ouvre, et
 * ce qu'il advient d'une désignation quand le lien qui la porte disparaît.
 *
 * Ce qui s'y prouve :
 * 1. `prepareCreate()` range en désignables les seuls adhérents **avec compte**, moins ceux qui
 *    suivent déjà ce producteur : un membre du bureau ne l'est que s'il est aussi adhérent ;
 * 2. l'étape `designable` refuse un identifiant forgé et un membre du bureau qui n'est pas
 *    adhérent, le schéma refuse l'absence de choix, et
 *    une personne déjà désignée, postée de nouveau, rend `user.duplicate` et non `user.designable`, à
 *    la construction comme à l'écriture ;
 * 3. les droits : `canWrite()` au bureau seul, `acceptWrite()` faux sur un producteur retiré,
 *    `Producer::canRead()` vrai pour le référent sur **son** producteur et faux sur un autre ;
 * 4. la borne d'AMAP : la même personne référente dans une AMAP ne l'est pas dans l'autre, et la
 *    mémoïsation distingue deux structures **et** deux utilisateurs dans le même processus ;
 * 5. `countLastByProducer()` compte ceux qui n'auront plus rien à suivre, un producteur retiré ne
 *    comptant pas comme producteur restant ;
 * 6. le gabarit : `canAmapCollective()` ouvre la famille au référent, `MenuUi::getCategories()` la
 *    réduit à ses producteurs, et le tableau de bord comme les adhérents lui restent fermés ;
 * 7. les lignes orphelines : producteur supprimé, adhérent retiré de l'AMAP ; la sortie du bureau
 *    laisse sa désignation à qui reste adhérent ;
 * 8. la fiche du producteur rend ses référents dans ses informations : le bureau y retire et ouvre la fiche de
 *    l'adhérente, le référent n'y trouve ni retrait ni lien vers un écran qui lui est fermé, ni
 *    panneau appelant un geste qu'il ne peut pas faire ;
 * 9. la carte « Mon AMAP » de l'accueil ne porte la porte « Mes producteurs » qu'au référent ;
 * 10. la roue de la fiche sans référent porte le geste quand le bureau peut désigner ; une ligne refusée de la
 *    complétion est du type `disabled`, jamais un intertitre `title` ;
 * 11. la liste du bureau : les référents de chaque producteur, lus pour toute la liste et bornés à
 *    l'AMAP, et « Ajouter un référent » dans la roue de chaque ligne active ;
 * 12. les menus de la vue groupe (`structure\MenuLib::getAmapGroupMenus()`) des comptes qui demandent
 *    une écriture pour exister : l'adhérent seul et retiré, le compte du bureau qui est aussi
 *    adhérent, le référent hors bureau et le producteur rattaché. Ils vivent ici pour les gestes et
 *    la transaction de ce fichier ; le bureau et l'anonyme sont dans `structure\MenuAmapTest`.
 *
 * ⚠️ Le contrôle du point 6 sur le sous-menu vit ici et non dans `base/structure/test/MenuAmap.t.php` :
 * `getCategories()` est lu par le fil d'Ariane et le sous-menu, mais la règle qu'il porte est celle
 * de ce lot, et elle tombera avec lui.
 *
 * Décor : celui de `AmapFixtureTest`, plus une **seconde AMAP** que ce fichier sème pour lui seul —
 * la borne d'AMAP ne se prouve pas avec une seule. Le semis est rejouable comme celui du décor
 * commun : ce qui existe se garde, ce qui manque se crée.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=Referent
 */
class ReferentTest extends AmapFixtureTest {

	const NAME_AMAP_OTHER = 'zzTest L\'AMAP du Bourg 🧺';

	const EMAIL_MEMBER = 'zztest.referent.bureau@example.org';
	const EMAIL_ADHERENT = 'zztest.referent.adherent@example.org';
	const EMAIL_SECOND = 'zztest.referent.second@example.org';
	const EMAIL_OTHER = 'zztest.referent.voisine@example.org';

	protected int $amapOther;

	/** La raison du refus du semis propre à ce fichier, rendue par assertFixtures(). */
	private ?string $otherFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapOther = $this->seedAmapOther()['id'];
		} catch(\Throwable $e) {
			$this->otherFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Referent::model();
	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->otherFailure !== NULL) {
			$this->assertFail('semis de la seconde AMAP refusé : '.$this->otherFailure);
			return FALSE;
		}

		return TRUE;

	}

	public function testPrepareSortsDesignableUsers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);
		$this->createCustomer($this->amap, 'zzBruno', 'Sanscompte', 'zztest.referent.sanscompte@example.org');

		$eUserMember = $this->createUser(self::EMAIL_MEMBER, 'Bureau');
		$this->join($this->amap, $eUserMember, 'admin');

		$eUserBoth = $this->createUser(self::EMAIL_SECOND, 'Deuxcasquettes');
		$this->join($this->amap, $eUserBoth, 'admin');
		$this->createCustomer($this->amap, 'zzClara', 'Deuxcasquettes', self::EMAIL_SECOND, $eUserBoth);

		$eReferent = $this->prepare($eProducer);

		$this->assertTrue($eReferent['cUserDesignable']->offsetExists($eUserAdherent['id']), 'un adhérent avec compte est désignable');
		$this->assertFalse($eReferent['cUserDesignable']->offsetExists($eUserMember['id']), 'un membre du bureau qui n\'est pas adhérent ne l\'est pas');
		$this->assertTrue($eReferent['cUserDesignable']->offsetExists($eUserBoth['id']), 'un membre du bureau adhérent l\'est, comme adhérent');
		$this->assertFalse($eReferent['cUserDesignable']->offsetExists(self::USER), 'l\'administrateur de l\'AMAP non plus, faute d\'être adhérent');

		// L'adhérent sans compte n'a pas d'utilisateur : il ne peut pas entrer dans une liste indexée
		// par compte, et c'est la complétion qui lui propose l'invitation.
		$this->assertEquals([$eUserAdherent['id'], $eUserBoth['id']], $this->sorted($eReferent['cUserDesignable']), 'un adhérent sans compte n\'entre pas dans la liste');

		$this->designate($eProducer, $eUserAdherent);

		$eReferent = $this->prepare($eProducer);

		$this->assertFalse($eReferent['cUserDesignable']->offsetExists($eUserAdherent['id']), 'qui suit déjà ce producteur sort de la liste');
		$this->assertTrue($eReferent['cUserDesignable']->offsetExists($eUserBoth['id']), 'et les autres y restent');

	}

	public function testPrepareKeepsDesignableOnAnotherProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$eProducerSecond = $this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducerFirst, $eUserAdherent);

		$this->assertFalse($this->prepare($eProducerFirst)['cUserDesignable']->offsetExists($eUserAdherent['id']));
		$this->assertTrue($this->prepare($eProducerSecond)['cUserDesignable']->offsetExists($eUserAdherent['id']), 'la désignation vaut pour un producteur, pas pour l\'AMAP');

	}

	public function testBuildRefusesForgedAndEmptyUser(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		// L'utilisateur du décor commun existe et n'est ni adhérent ni membre de l'AMAP : c'est
		// exactement ce qu'un POST forgé porterait, un identifiant réel hors de la liste.
		$this->assertEquals('amap\\Referent::user.designable', $this->buildFail($eProducer, ['user' => $this->userProducer]), 'un compte hors de la liste est refusé par l\'étape designable');

		$eUserMember = $this->createUser(self::EMAIL_MEMBER, 'Bureau');
		$this->join($this->amap, $eUserMember, 'admin');

		$this->assertEquals('amap\\Referent::user.designable', $this->buildFail($eProducer, ['user' => $eUserMember['id']]), 'un membre du bureau qui n\'est pas adhérent est refusé par l\'étape designable');
		$this->assertEquals('amap\\Referent::user.check', $this->buildFail($eProducer, ['user' => '']), 'aucun choix est refusé par le schéma');
		$this->assertEquals('', $this->buildFail($eProducer, ['user' => $eUserAdherent['id']]), 'un adhérent avec compte passe');

		// Sans ce nom, la complétion prend un nom de champ tiré au hasard, et les trois refus ci-dessus
		// tombent dans le bandeau global au lieu de s'afficher sous le champ.
		$this->assertTrue(str_contains(new ReferentUi()->create($this->prepare($eProducer))->body, 'data-wrapper="user"'), 'les refus s\'affichent sous le champ « Adhérent »');

	}

	public function testCreateRefusesDuplicate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);

		$fw = new \FailWatch();

		ReferentLib::create(new Referent(['producer' => $eProducer, 'user' => $eUserAdherent]));

		$this->assertFalse($fw->ok(), 'une seconde désignation de la même personne est refusée');
		$this->assertEquals('amap\\Referent::user.duplicate', $fw->getLast());
		$this->assertEquals(1, ReferentLib::getByProducer($eProducer)->count(), 'et une seule ligne reste');

		// Le panneau ne propose plus la personne, mais un second onglet ou un envoi à la main la poste
		// encore : le refus doit dire qu'elle suit déjà ce producteur, pas qu'elle n'est pas adhérente.
		$this->assertEquals('amap\\Referent::user.duplicate', $this->buildFail($eProducer, ['user' => $eUserAdherent['id']]), 'une personne déjà désignée est refusée comme doublon dès la construction');

	}

	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$eReferent = $this->designate($eProducer, $eUserAdherent);

		$this->connect(self::USER);
		$this->assertTrue($this->getReferent($eReferent['id'])->canWrite(), 'le bureau désigne et retire');

		$this->connect($eUserAdherent);
		$this->assertFalse($this->getReferent($eReferent['id'])->canWrite(), 'le référent ne se retire pas lui-même');
		$this->assertTrue($this->getReferent($eReferent['id'])->canRead(), 'il lit le producteur qu\'il suit');

		$this->connect($this->userEmployee);
		$this->assertFalse($this->getReferent($eReferent['id'])->canRead(), 'un tiers ne lit rien');

		$this->connect(self::USER);

		ProducerLib::archive($eProducer);

		$this->assertFalse($this->getReferent($eReferent['id'])->acceptWrite(), 'un producteur retiré n\'accueille plus de désignation');

	}

	public function testProducerReadIsBoundToFollowedProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$eProducerSecond = $this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducerFirst, $eUserAdherent);

		$this->connect($eUserAdherent);

		$this->assertTrue($this->getProducer($eProducerFirst['id'])->canRead(), 'le référent lit la fiche du producteur qu\'il suit');
		$this->assertFalse($this->getProducer($eProducerSecond['id'])->canRead(), 'et pas celle de l\'autre producteur de la même AMAP');

		$data = new \stdClass();
		$action = $this->runRoute('amap/producer', '/ferme/{id}/producteurs/{producer}', 'GET', ['id' => $this->amap, 'producer' => $eProducerSecond['id']], $data);

		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class, 'canRead'), 'et la route la lui refuse ('.$this->describe($action).')');

	}

	public function testReferentIsBoundToOneAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);
		$eProducerOther = $this->link($this->amapOther, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);
		$this->designate($eProducerOther, $eUserAdherent);

		$this->assertEquals([$eProducer['id']], ReferentLib::getProducerIdsByAmapAndUser($this->getStructure($this->amap), $eUserAdherent), 'la lecture ne rend que les producteurs de l\'AMAP demandée');
		$this->assertEquals([$eProducerOther['id']], ReferentLib::getProducerIdsByAmapAndUser($this->getStructure($this->amapOther), $eUserAdherent), 'et ceux de l\'autre pour l\'autre');

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->assertEquals([], ReferentLib::getProducerIdsByAmapAndUser($this->getStructure($this->amap), $eUserEmployee), 'et rien pour qui ne suit personne');

	}

	/**
	 * ⚠️ Les quatre lectures tournent dans le même processus et sans `forgetSeed()` entre elles :
	 * c'est le seul moment où la mémoïsation de `Structure::$amapReferent` est réellement exercée.
	 * Une clé réduite à la structure rendrait la réponse du premier connecté au second, une clé
	 * réduite à l'utilisateur celle de la première AMAP à la seconde.
	 */
	public function testReferentMemoizationKeepsStructureAndUserApart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);

		$this->connect($eUserAdherent);

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureOther = $this->getStructure($this->amapOther);

		$this->assertTrue(ReferentLib::isReferent($eStructureAmap), 'référent dans son AMAP');
		$this->assertFalse(ReferentLib::isReferent($eStructureOther), 'et pas dans l\'autre, dans le même processus');

		// Sans forgetSeed() : ce que la clé sait de l'utilisateur est justement ce qui se mesure.
		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$this->assertFalse(ReferentLib::isReferent($this->getStructure($this->amap)), 'un autre utilisateur sur la même structure n\'hérite pas de la réponse');

		\user\ConnectionLib::setOnline($eUserAdherent);

		$this->assertTrue(ReferentLib::isReferent($this->getStructure($this->amap)), 'et le premier retrouve la sienne');

	}

	public function testCollectiveOpensToReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);

		$this->connect($eUserAdherent);
		$this->assertTrue($this->getStructure($this->amap)->canAmapCollective(), 'le référent entre dans le collectif');
		$this->assertEquals(['amap-space', 'amap-referent-space'], array_keys(\structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap))), 'il a son espace d\'adhérent et ses producteurs, et aucun menu du bureau');

		$this->connect($this->userEmployee);
		$this->assertFalse($this->getStructure($this->amap)->canAmapCollective(), 'un adhérent quelconque n\'y entre pas');

		$this->connect(self::USER);
		$this->assertTrue($this->getStructure($this->amap)->canAmapCollective(), 'le bureau y entre par canManage()');

		// Les permanences, les cotisations et les demandes sont des entrées facultatives, tirées de
		// `Configuration.features` : les laisser dans la liste comparée ferait répondre l'assertion de
		// ce qu'un décor de dev a allumé sur cette AMAP. Leur présence et leur absence sont vérifiées
		// là où vit leur fonctionnalité (`amap\DutyTest`, `amap\MembershipTest`, `amap\MembershipRequestTest`).
		$menus = \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap));

		$this->assertEquals(
			[['distribution'], ['producer', 'contract', 'wallet', 'referent'], ['customer']],
			[$menus['amap-distribution'], $menus['amap-producer'], array_values(array_diff($menus['amap-customer'], ['membership', 'membershipRequest', 'duty']))],
			'et garde les six pages permanentes, réparties entre Distributions, Producteurs et Adhérents'
		);

	}

	public function testReferentListsOnlyFollowedProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducerFirst, $eUserAdherent);

		$this->connect($eUserAdherent);

		$data = new \stdClass();
		$action = $this->runRoute('amap/producer', '/ferme/{id}/producteurs', 'GET', ['id' => $this->amap], $data);

		$this->assertTrue($action instanceof \ViewAction, 'la liste s\'ouvre au référent ('.$this->describe($action).')');
		$this->assertFalse($data->bureau, 'et elle sait qu\'elle ne s\'adresse pas au bureau');
		$this->assertEquals([$eProducerFirst['id']], $this->ids($data->cProducer), 'elle ne montre que les producteurs suivis');
		$this->assertTrue($data->cInvite->empty(), 'et aucune invitation en cours');

	}

	public function testDashboardAndCustomersStayClosedToReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);

		$this->connect($eUserAdherent);

		$action = $this->runRoute('amap/dashboard', '/ferme/{id}/tableau-de-bord', 'GET', ['id' => $this->amap]);
		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class, 'canManage'), 'le tableau de bord reste au bureau ('.$this->describe($action).')');

		$action = $this->runRoute('amap/customer', '/ferme/{id}/adherents', 'GET', ['id' => $this->amap]);
		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class, 'canManage'), 'la liste des adhérents aussi ('.$this->describe($action).')');

	}

	/**
	 * Les référents d'une fiche **peuplée**, rendus par la vue de la fiche à partir de la donnée que la
	 * route prépare. C'est le seul contrôle qui descend dans `assertDelete()` et `assertRead()` ligne
	 * par ligne : la sélection de `getByProducer()` doit porter de quoi y répondre, sinon
	 * `Referent::acceptWrite()` lève `Property producer of Element amap\Referent is not set` et la
	 * fiche entière tombe dès qu'elle porte une désignation.
	 *
	 * Il prouve aussi les deux lecteurs : le bureau voit le lien vers la fiche de l'adhérent et le
	 * retrait, le référent ne voit ni l'un ni l'autre — la route `/adherent/{id}` est
	 * `addValidate: ['canManage', 'acceptAmap']` (`page/customer.p.php:94`), et un écran ne propose
	 * pas ce que l'action refusera.
	 */
	public function testSheetRendersReferentLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$eCustomer = $this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$eUserSecond = $this->createUser(self::EMAIL_SECOND, 'Second');
		$eCustomerSecond = $this->createCustomer($this->amap, 'zzClara', 'Second', self::EMAIL_SECOND, $eUserSecond);

		$this->designate($eProducer, $eUserAdherent);
		$this->designate($eProducer, $eUserSecond);

		$this->connect(self::USER);

		$bureau = $this->getSheet($eProducer);

		$this->assertEquals(
			[2, 1, 1, 2],
			[
				// Le retrait seul : la fiche porte d'autres gestes postés, la demande de gestion (`ProducerUi::getManageValue()`).
				substr_count($bureau, 'data-ajax="/amap/referent:doDelete" post-id="'),
				substr_count($bureau, 'href="'.CustomerUi::url($eCustomer).'"'),
				substr_count($bureau, 'href="'.CustomerUi::url($eCustomerSecond).'"'),
				substr_count($bureau, '/adherent/')
			],
			'il peut retirer les deux, et ouvre la fiche de chacun par son nom seulement, la roue ne portant que le retrait'
		);

		$this->assertEquals(1, substr_count($bureau, 'href="'.ProducerUi::urlUpdate($eProducer).'"'), 'la présentation absente appelle le geste qui la remplit');

		$this->connect($eUserAdherent);

		$referent = $this->getSheet($eProducer);

		$this->assertEquals(
			[0, 0],
			[
				substr_count($referent, 'post-id="'),
				substr_count($referent, '/adherent/')
			],
			'le référent lit les lignes avec un retrait ou un lien vers une fiche qui lui est fermée'
		);

		$this->assertEquals(0, substr_count($referent, ProducerUi::urlUpdate($eProducer)), 'le référent reçoit le geste qui écrit la présentation, qu\'il ne peut pas faire');

	}

	/**
	 * Une ligne refusée de la complétion n'est pas un intertitre : elle part sur le type `disabled`
	 * du cadriciel, qui garde `autocomplete-not-selectable` (le clavier et le survol l'ignorent) et
	 * ajoute son propre état.
	 */
	public function testRefusedLinesAreNotTitles(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);
		$this->createCustomer($this->amap, 'zzBruno', 'Sanscompte', 'zztest.referent.sanscompte@example.org');

		$cCustomer = ReferentLib::getDesignablesByProducer($this->getProducer($eProducer['id']), 'zz');

		$types = [];

		foreach($cCustomer as $eCustomer) {
			$types[$eCustomer['lastName']] = ReferentUi::getAutocompleteCustomer($eCustomer)['type'] ?? 'value';
		}

		$this->assertEquals('value', $types['Adhérent'], 'l\'adhérente avec compte se choisit');
		$this->assertEquals('disabled', $types['Sanscompte'], 'l\'adhérent sans compte est une ligne refusée, pas un intertitre');

		$js = file_get_contents(\Lime::getPath('framework').'/util/static/js/form.js');

		$this->assertEquals(
			1,
			preg_match("/type === 'disabled'\\) \\{\\s*html \\+= '<li class=\"autocomplete-not-selectable disabled\">';/", $js),
			'le cadriciel rend le type `disabled` en ligne non sélectionnable, avec son état'
		);

	}

	public function testSheetWithoutReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$this->connect(self::USER);

		$this->assertTrue(str_contains(new ProducerUi()->getUpdate($eProducer), 'href="'.ReferentUi::urlCreate($eProducer).'"'), 'la roue de la fiche sans référent ne porte pas le geste du bureau');

		ProducerLib::archive($eProducer);

		$eProducer = $this->getProducer($eProducer['id']);

		$this->assertFalse(str_contains(new ProducerUi()->getUpdate($eProducer), ReferentUi::urlCreate($eProducer)), 'la roue d\'un producteur retiré porte le geste de désignation');

	}

	/**
	 * La liste du bureau porte les référents de chaque producteur, et la roue de chaque ligne ouvre
	 * le panneau de désignation de la fiche.
	 */
	public function testListShowsReferents(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$eProducerSecond = $this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$eCustomer = $this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$eUserSecond = $this->createUser(self::EMAIL_SECOND, 'Second');
		$eCustomerSecond = $this->createCustomer($this->amap, 'zzClara', 'Second', self::EMAIL_SECOND, $eUserSecond);

		$eReferentSecond = $this->designate($eProducerFirst, $eUserSecond);
		$eReferentAdherent = $this->designate($eProducerFirst, $eUserAdherent);

		$this->connect(self::USER);

		[$data, $bureau] = $this->getList([]);

		// La fiche d'adhérent vient de la lecture des référents : deux requêtes, la lecture jointe et
		// celle des utilisateurs, quel que soit le nombre de lignes.
		$queries = new \ReflectionProperty('Database', 'count');
		$before = $queries->getValue();
		ReferentLib::fillProducers($data->eStructure, $data->cProducer);

		$this->assertEquals(2, $queries->getValue() - $before, 'la fiche d\'adhérent ne coûte aucune requête de plus');

		$this->assertEquals(
			[[$eReferentAdherent['id'], $eReferentSecond['id']], []],
			[
				$this->ids($this->getLine($data->cProducer, $eProducerFirst)['cReferent']),
				$this->ids($this->getLine($data->cProducer, $eProducerSecond)['cReferent'])
			],
			'chaque producteur porte ses référents, triés par nom'
		);

		$this->assertEquals(
			[TRUE, TRUE],
			[
				str_contains($bureau, 'href="'.CustomerUi::url($eCustomer).'"'),
				str_contains($bureau, 'href="'.CustomerUi::url($eCustomerSecond).'"')
			],
			'un référent ne mène pas à sa fiche d\'adhérent'
		);

		$this->assertEquals(
			[TRUE, TRUE],
			[
				str_contains($bureau, 'href="'.ReferentUi::urlCreate($eProducerFirst).'"'),
				str_contains($bureau, 'href="'.ReferentUi::urlCreate($eProducerSecond).'"')
			],
			'la roue de chaque ligne ouvre le panneau de désignation'
		);

		ReferentLib::fillProducers($this->getStructure($this->amapOther), $data->cProducer);

		$this->assertTrue(
			$this->getLine($data->cProducer, $eProducerFirst)['cReferent']->empty(),
			'la lecture est bornée à l\'AMAP passée'
		);

		ProducerLib::archive($eProducerSecond);

		[, $archived] = $this->getList(['status' => Producer::ARCHIVED]);

		$this->assertFalse(str_contains($archived, ReferentUi::urlCreate($eProducerSecond)), 'un producteur retiré propose la désignation');

		$this->connect($eUserAdherent);

		[, $referent] = $this->getList([]);

		$this->assertEquals(0, substr_count($referent, '/amap/referent:create'), 'le référent reçoit le geste du bureau');

	}

	/**
	 * La carte « Mon AMAP » de l'accueil : seul le référent y reçoit la porte « Mes producteurs ».
	 *
	 * ⚠️ `amapReferent` est vide en production : sans ce partage, **toutes** les cartes porteraient la
	 * porte réservée au référent.
	 */
	public function testHomeCardShapeFollowsTheReader(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$plain = $this->getHomeCards(FALSE);

		$this->assertEquals(
			[TRUE, 0],
			[
				str_contains($plain, 'href="'.HomeUi::url($this->getStructure($this->amap)).'"'),
				substr_count($plain, \structure\StructureUi::urlAmapProducers($this->getStructure($this->amap)))
			],
			'qui n\'est pas référent reçoit la porte de ses producteurs, ou ne mène plus à l\'AMAP'
		);

		$this->assertEquals(1, substr_count($this->getHomeCards(TRUE), \structure\StructureUi::urlAmapProducers($this->getStructure($this->amap))), 'le référent ne reçoit pas la porte de ses producteurs');

	}

	public function testCountLastByProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$eProducerSecond = $this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducerFirst, $eUserAdherent);

		$this->assertEquals(1, ReferentLib::countLastByProducer($eProducerFirst), 'son seul producteur part : il n\'aura plus rien à suivre');

		$this->designate($eProducerSecond, $eUserAdherent);

		$this->assertEquals(0, ReferentLib::countLastByProducer($eProducerFirst), 'il lui en reste un');

		ProducerLib::archive($eProducerSecond);

		$this->assertEquals(1, ReferentLib::countLastByProducer($eProducerFirst), 'un producteur retiré ne compte pas comme producteur restant');

		$this->assertEquals(0, ReferentLib::countLastByProducer($this->link($this->amapOther, $this->structureFirst)), 'un producteur sans référent ne fait perdre son suivi à personne');

	}

	public function testDeleteByProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->amap, $this->structureFirst);
		$eProducerSecond = $this->link($this->amap, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);

		$this->designate($eProducerFirst, $eUserAdherent);
		$this->designate($eProducerSecond, $eUserAdherent);

		ReferentLib::deleteByProducer($eProducerFirst);

		$this->assertEquals(0, ReferentLib::getByProducer($eProducerFirst)->count(), 'les désignations du producteur supprimé partent avec lui');
		$this->assertEquals(1, ReferentLib::getByProducer($eProducerSecond)->count(), 'et celles de l\'autre restent');

	}

	public function testRetiredCustomerLosesDesignations(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);
		$eProducerOther = $this->link($this->amapOther, $this->structureSecond);

		$eUserAdherent = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$eCustomer = $this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUserAdherent);
		$this->createCustomer($this->amapOther, 'zzAlice', 'Adhérent', self::EMAIL_OTHER, $eUserAdherent);

		$this->designate($eProducer, $eUserAdherent);
		$this->designate($eProducerOther, $eUserAdherent);

		$this->connect(self::USER);

		// Le geste réel : `amap/customer:doRetire` sur la fiche, qui écrit le statut et efface les
		// désignations.
		$action = $this->runRoute('amap/customer', 'doRetire', 'POST', ['id' => $eCustomer['id'], 'notify' => 0]);

		$this->assertTrue($action instanceof \ReloadAction, 'le retrait aboutit ('.$this->describe($action).')');
		$this->assertEquals(0, ReferentLib::getByProducer($eProducer)->count(), 'qui n\'est plus adhérent ne suit plus');
		$this->assertEquals(1, ReferentLib::getByProducer($eProducerOther)->count(), 'et le retrait d\'une AMAP ne touche pas l\'autre');

	}

	public function testMemberLeavingBureauKeepsCustomerDesignation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUserBoth = $this->createUser(self::EMAIL_ADHERENT, 'Deuxcasquettes');
		$eMemberBoth = $this->join($this->amap, $eUserBoth, 'admin');
		$this->createCustomer($this->amap, 'zzAlice', 'Deuxcasquettes', self::EMAIL_ADHERENT, $eUserBoth);

		$this->designate($eProducer, $eUserBoth);

		\structure\MemberLib::delete($eMemberBoth);

		$this->assertEquals(1, ReferentLib::getByProducer($eProducer)->count(), 'la désignation repose sur le lien d\'adhérent, que la sortie du bureau ne touche pas');

	}

	public function testGroupMenusOfDoubleAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		if(\selling\CustomerLib::getByUserAndStructure($this->getUser(self::USER), $eStructureAmap)->empty()) {
			$this->createCustomer($this->amap, 'zzTest', 'Bureau', NULL, $this->getUser(self::USER));
		}

		$this->connect(self::USER);

		$menus = \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap));
		$keys = array_keys($menus);

		$this->assertEquals('home', $menus['amap-space'][0] ?? NULL, 'le compte du bureau qui est aussi adhérent a son espace');
		$this->assertEquals(['amap-space', 'settings'], array_slice($keys, -2), 'juste avant les paramètres');
		$this->assertTrue(in_array('amap-dashboard', $keys, TRUE), 'sans rien perdre des menus du bureau');

	}

	public function testGroupMenusOfMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createUser(self::EMAIL_ADHERENT, 'Adhérent');
		$this->createCustomer($this->amap, 'zzAlice', 'Adhérent', self::EMAIL_ADHERENT, $eUser);

		$this->connect($eUser);

		$eStructureAmap = $this->getStructure($this->amap);
		$menus = \structure\MenuLib::getAmapGroupMenus($eStructureAmap);

		$this->assertEquals(['amap-space'], array_keys($menus), 'l\'adhérent n\'a que son espace');
		$this->assertEquals(['home'], array_slice($menus['amap-space'], 0, 1), 'qui commence par le tableau de bord');

		// Un onglet seul, déjà choisi, ne mènerait nulle part : l'adhérent n'a pas de rangée.
		$this->assertEquals([], new \structure\StructureAmapUi()->getGroupTabs($eStructureAmap, $menus), 'sans rangée');

		// Retiré de l'AMAP, l'adhérent garde son accueil, où il règle ce qu'il doit encore et où les
		// autres adresses de l'espace le ramènent (`page/home.p.php`) : son espace se réduit à lui.
		$eCustomer = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);
		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

		$eStructureAmap = $this->getStructure($this->amap);
		$menus = \structure\MenuLib::getAmapGroupMenus($eStructureAmap);

		$this->assertEquals(['amap-space' => ['home']], $menus, 'un adhérent retiré n\'a que son accueil');
		$this->assertEquals([], new \structure\StructureAmapUi()->getGroupTabs($eStructureAmap, $menus), 'toujours sans rangée');

	}

	public function testGroupMenusOfReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$eUser = $this->createUser(self::EMAIL_ADHERENT, 'Référent');
		$this->createCustomer($this->amap, 'zzAlice', 'Référent', self::EMAIL_ADHERENT, $eUser);
		$this->designate($eProducer, $eUser);

		$this->connect($eUser);

		$eStructureAmap = $this->getStructure($this->amap);
		$menus = \structure\MenuLib::getAmapGroupMenus($eStructureAmap);

		$this->assertEquals(['amap-space', 'amap-referent-space'], array_keys($menus), 'le référent hors bureau a son espace puis ses producteurs');
		$this->assertEquals([], $menus['amap-referent-space'], 'qui mènent à une seule page');
		$this->assertFalse(isset($menus['amap-producer']), 'et jamais la page Référents du bureau');

		$tabs = new \structure\StructureAmapUi()->getGroupTabs($eStructureAmap, $menus);

		$this->assertEquals(['amap-space', 'amap-referent-space'], array_keys($tabs), 'sa rangée porte Mon espace puis Mes producteurs');
		$this->assertEquals('/amap/'.$this->amap, $tabs['amap-space']['href'], 'Mon espace mène à son accueil');
		$this->assertFalse(isset($tabs['amap-space']['dropdown']), 'sans liste de pages');
		$this->assertEquals(\structure\StructureUi::urlAmapProducers($eStructureAmap), $tabs['amap-referent-space']['href'], 'Mes producteurs mène à la liste filtrée de ses producteurs');

	}

	public function testGroupMenusOfProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->link($this->amap, $this->structureFirst);

		$this->connect($this->userProducer);
		$this->assertEquals([], \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap)), 'le producteur rattaché n\'a rien dans les menus de l\'AMAP');

	}

	/** Le décor propre à ce fichier : une seconde AMAP, retrouvée par son nom comme celle du décor commun. */
	private function seedAmapOther(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName(self::NAME_AMAP_OTHER)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		$eUserOwner = $this->getUser(self::USER);

		\user\ConnectionLib::setOnline($eUserOwner);

		$eStructure = new \structure\Structure(['type' => \structure\Structure::AMAP, 'owner' => $eUserOwner]);

		$fw = new \FailWatch();

		$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
			'name' => self::NAME_AMAP_OTHER,
			'isLegal' => 0,
			'legalEmail' => 'zztest+'.uniqid().'@example.org',
			'legalCountry' => 75,
			'startedAt' => date('Y'),
			'organic' => \structure\Structure::NO,
			'qualities' => [],
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.self::NAME_AMAP_OTHER.' » refusée : '.json_encode($fw->get())));

		\structure\StructureLib::create($eStructure);

		return $this->getStructure($eStructure['id']);

	}

	private function link(int $amap, int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return $this->getProducer($eProducer['id']);

	}

	private function createUser(string $email, string $lastName): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	private function createCustomer(int $amap, string $firstName, string $lastName, ?string $email, \user\User $eUser = new \user\User()): \selling\Customer {

		$eStructure = $this->getStructure($amap);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => $eUser
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'formulaire de l\'adhérent '.$lastName.' : '.json_encode($fw->get()));

		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function join(int $amap, \user\User $eUser, string $fqn): \structure\Member {

		$eStructure = $this->getStructure($amap);

		$eMember = new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, $fqn),
			'status' => \structure\Member::IN
		]);

		\structure\MemberLib::create($eMember);

		return $eMember;

	}

	private function prepare(Producer $eProducer): Referent {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		return $eReferent;

	}

	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer, 'user' => $eUser]);

		$fw = new \FailWatch();

		ReferentLib::create($eReferent);

		$this->assertTrue($fw->ok(), 'désignation : '.json_encode($fw->get()));

		return $eReferent;

	}

	/** Le nom du fail levé par `build()` sur le formulaire du panneau, ou une chaîne vide s'il passe. */
	private function buildFail(Producer $eProducer, array $input): string {

		$eReferent = $this->prepare($eProducer);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), $input, new \PropertyList('create'));

		if($fw->ok()) {
			return '';
		}

		return (string)$fw->getLast();

	}

	/** Les cartes « Mon AMAP » de l'accueil, telles que `main/view/Root.php` les rend à cet adhérent. */
	private function getHomeCards(bool $referent): string {

		$eCustomer = new \selling\Customer([
			'structure' => $this->getStructure($this->amap),
			'isReferent' => $referent
		]);

		return new HomeUi()->getList(new \Collection([$eCustomer]));

	}

	/** La fiche d'un producteur telle que la vue la rend, donnée comprise (`view/producer.v.php:32`). */
	private function getSheet(Producer $eProducer): string {

		$data = new \stdClass();

		$action = $this->runRoute('amap/producer', '/ferme/{id}/producteurs/{producer}', 'GET', ['id' => $this->amap, 'producer' => $eProducer['id']], $data);

		$this->assertTrue($action instanceof \ViewAction, 'la fiche s\'ouvre ('.$this->describe($action).')');

		return new ProducerUi()->getSheet($data->eProducer, $data->cReferent, $data->cDistributionHeld, $data->months);

	}

	/** La liste des producteurs telle que la vue la rend (`view/producer.v.php`), avec la donnée de la route. */
	private function getList(array $input): array {

		$data = new \stdClass();

		$action = $this->runRoute('amap/producer', '/ferme/{id}/producteurs', 'GET', ['id' => $this->amap] + $input, $data);

		$this->assertTrue($action instanceof \ViewAction, 'la liste s\'ouvre ('.$this->describe($action).')');

		return [$data, new ProducerUi()->getList($data->eStructure, $data->cProducer, $data->eRoleProducer, $data->status, FALSE, $data->bureau)];

	}

	private function getLine(\Collection $cProducer, Producer $eProducer): Producer {
		return $cProducer->find(fn(Producer $eProducerLine) => $eProducerLine->is($eProducer))->first();
	}

	private function getReferent(int $id): Referent {

		return Referent::model()
			->select(Referent::getSelection())
			->whereId($id)
			->get();

	}

	private function getProducer(int $id): Producer {

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($id)
			->get();

	}

	/** Les adhésions et les désignations du connecté sont mémoïsées par processus. */
	private function connect(int|\user\User $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline(($user instanceof \user\User) ? $user : $this->getUser($user));

	}

	/**
	 * Joue une route comme `Page::build()` puis `Page::doRun()` : le fichier de page est inclus, la
	 * route retrouvée par son nom et sa méthode, sa closure appelée avec les entrées posées dans les
	 * superglobales. Rend l'action levée, que le test lit sans l'exécuter.
	 *
	 * Forme reprise de `amap/test/Customer.t.php`.
	 */
	private function runRoute(string $uri, string $name, string $method, array $input, \stdClass $data = new \stdClass()): ?\Throwable {

		$path = \Package::getFileFromUri($uri, 'page');

		\Page::includeFile($path);

		new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, $method);

		$_GET = ($method === 'GET') ? $input : [];
		$_POST = ($method === 'POST') ? $input : [];
		$_REQUEST = $input;

		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$pages = new \ReflectionProperty(\Page::class, 'pages')->getValue();

		foreach($pages[$path] ?? [] as $page) {

			if(
				$page['name'] === $name and
				in_array($method, $page['request'] ?? [], TRUE)
			) {

				try {
					$page['create']($data);
				} catch(\Action $action) {
					return $action;
				} catch(\Throwable $e) {
					return $e;
				} finally {
					$_GET = [];
					$_POST = [];
					$_REQUEST = [];
				}

				return NULL;

			}

		}

		$this->assertFail('route '.$uri.':'.$name.' en '.$method.' introuvable dans '.$path);

		return NULL;

	}

	/**
	 * Le refus attendu, et sur la bonne garde : `Element::validate()` nomme la méthode refusée dans
	 * le message de l'action (`can not validate <méthode>`), que le cadriciel garde dans `wrong`.
	 */
	private function isRefusedOn(?\Throwable $action, string $class, ?string $test = NULL): bool {

		if($action instanceof $class === FALSE) {
			return FALSE;
		}

		if($test === NULL) {
			return TRUE;
		}

		return str_contains($this->getWrong($action), 'can not validate '.$test.')');

	}

	private function describe(?\Throwable $action): string {

		if($action === NULL) {
			return 'aucune action';
		}

		if($action instanceof \Action === FALSE) {
			return get_class($action).' '.$action->getMessage().' ('.$action->getFile().':'.$action->getLine().')';
		}

		preg_match('/\(can not validate [A-Za-z]+\)/', $this->getWrong($action), $matches);

		return get_class($action).($matches ? ' '.$matches[0] : '');

	}

	private function getWrong(\Throwable $action): string {

		if($action instanceof \NotAction === FALSE) {
			return '';
		}

		return (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action);

	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

	/** Les identifiants d'une collection, rangés : une liste de désignables n'a pas d'ordre promis. */
	private function sorted(\Collection $c): array {

		$ids = $this->ids($c);

		sort($ids);

		return $ids;

	}

}
?>
