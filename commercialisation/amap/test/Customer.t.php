<?php
namespace amap;

/**
 * Les adhérents d'une AMAP (lot D1) : des `selling\Customer` de la structure AMAP, que le bureau
 * ajoute, retire et réintègre.
 *
 * Ce qui s'y prouve :
 * 1. les comptes par statut et les filtres de la liste : une fiche fusionnée ne compte pas,
 *    « Seulement ceux sans compte rattaché » ne garde que les adhérents sans utilisateur ; l'onglet
 *    des retirés ramène à la liste active quand il n'en reste aucun ;
 * 2. une adresse déjà portée par un autre adhérent de l'AMAP est refusée par `build()`, à l'ajout
 *    comme à la modification, et pas hors AMAP ; celle d'un retiré lève `email.retired` et celle d'un
 *    actif `email.duplicate`, jamais les deux ; une fiche fusionnée n'est plus un adhérent, et une
 *    fiche qui partage déjà son adresse enregistre ses coordonnées sans en changer ; une fusion qui
 *    reprend l'adresse de la fiche absorbée passe, pas celle d'une troisième fiche ; `createForAmap()` refuse une invitation sans
 *    adresse, et crée l'invitation avec l'adhérent quand elle est demandée ; le refus d'un nom ou d'un
 *    prénom manquant a son message dans une AMAP, et une ferme garde le sien ;
 * 3. la fiche `/adherent/{id}` et les routes d'écriture gardent `canManage` et `acceptAmap` : un membre qui n'administre pas est
 *    refusé, une structure qui n'est pas une AMAP aussi. **La création fait exception** et s'ouvre aussi
 *    au producteur rattaché et au référent qu'il a désigné (C-7), panneau compris ;
 * 4. retirer puis réintégrer ne change que `status`, sous les messages `Customer::retired` et
 *    `Customer::restored` ; réintégrer le dernier retiré depuis l'onglet des retirés mène à la liste
 *    active, depuis la fiche la recharge ; « Modifier ses coordonnées » n'écrit que ses quatre propriétés, et ses panneaux comme
 *    celui du retrait refusent une structure qui n'est pas une AMAP ;
 * 5. la recherche de la liste garde les actifs, sans les retirés ni les fiches fusionnées ;
 * 6. la page `/amap/{id}` ne s'ouvre qu'à un adhérent présent dans le collectif ;
 * 7. l'import tableur des clients (`selling/page/csv.p.php`) refuse un membre qui n'administre pas ;
 * 8. le tableur d'un bureau, sans colonne type ni pays, s'importe dans une AMAP : ses lignes sont des
 *    particuliers au pays de l'AMAP, et l'aperçu compte celles qui n'ont pas d'adresse e-mail. Une autre
 *    structure garde ses deux exigences. Une adresse déjà connue de l'AMAP, ou d'une ligne plus haut
 *    dans le tableur, rend la ligne ignorée, sans erreur qui bloquerait le tableur ; l'aperçu ne la compte
 *    ni dans les adhérents à créer ni dans les invitations, et l'import écrit ce que l'aperçu annonce ; un
 *    tableur entièrement connu ne compte aucun adhérent, et `doCreateCustomers` n'écrit rien ; chaque
 *    erreur comptée par l'aperçu a un texte sur sa ligne, dans une ferme comme dans une AMAP ;
 * 9. l'invitation envoyée depuis la fiche d'un adhérent est relue en base, avec la fiche qu'elle vise ;
 *    la renvoyer la remplace par une seule invitation, nouvelle clé et adresse de la fiche, sous le
 *    titre « Renvoyer l'invitation », « Inviter à rejoindre l'AMAP » une fois expirée ; le renvoi à
 *    l'adresse inchangée passe `email.duplicate`, que lèvent toujours l'invitation en cours d'un autre
 *    adhérent ou d'un rôle à la même adresse ; un client qui a déjà son compte est refusé par `acceptCreate` ;
 * 10. la fiche ne répète l'adresse d'une invitation en cours que si elle n'est plus la sienne, dit
 *     « Dans l'AMAP depuis le » pour un actif et « Ajouté à l'AMAP le » pour un retiré, et la
 *     ligne d'adresse de la liste, onglet des retirés compris, disparaît sous 575 px ;
 * 11. le formulaire de recherche de la liste est replié sans critère et ouvert dès qu'un nom est
 *     cherché, replié sous le jeton « Compte non rattaché », qui garde les adhérents sans compte
 *     (les autres jetons, `CustomerChips.t.php`), et ni lui ni sa loupe n'existent sur l'onglet des
 *     retirés.
 *
 * ⚠️ Les points 3, 6 et 7 jouent la **route** et non le prédicat. Un `assertFalse($e->canManage())`
 * resterait vert si la route perdait sa garde, puisqu'il éprouve la structure et pas la page. Le test
 * charge donc le fichier de page comme le fait `Page::build()`, retrouve la route par son nom et sa
 * méthode, et appelle la closure que `ModulePage` a construite avec ses gardes. Il ne lit que l'action
 * levée : la vue ne tourne pas.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, dont le compte `self::USER` est l'administrateur. Les
 * adhérents et les adhésions sont posés dans la transaction de chaque méthode, en
 * `example.org`. Le dernier retiré se prouve dans l'AMAP sans adhérent (`seedAmapBlank()`) : la page
 * compte les retirés de toute l'AMAP, et aucune méthode ne touche une fiche qu'elle n'a pas posée.
 *
 * Lancement : dev/test package=amap file=Customer
 */
class CustomerTest extends AmapFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \selling\Customer::model();
	}

	public function testCountsAndFilters(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$countsBefore = \selling\CustomerLib::getCountsByStructure($eStructureAmap);

		$eCustomerPlain = $this->createCustomer($eStructureAmap, 'Zoé', 'Plain');
		$this->createCustomer($eStructureAmap, 'Zoé', 'Compte', eUser: $this->getUser($this->userEmployee));
		$eCustomerRetired = $this->createCustomer($eStructureAmap, 'Zoé', 'Retirée');
		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Zoé', 'Fusionnée');

		$this->retire($eCustomerRetired);

		$eCustomerMerged['mergedTo'] = $eCustomerPlain;
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$this->assertEquals([
			\selling\Customer::ACTIVE => $countsBefore[\selling\Customer::ACTIVE] + 2,
			\selling\Customer::INACTIVE => $countsBefore[\selling\Customer::INACTIVE] + 1
		], \selling\CustomerLib::getCountsByStructure($eStructureAmap), 'le retiré compte à part, la fiche fusionnée nulle part');

		$names = fn(bool $withoutAccount) => \selling\CustomerLib::getByStructure($eStructureAmap, search: new \Search([
			'name' => 'Zoé',
			'status' => \selling\Customer::ACTIVE,
			'withoutAccount' => $withoutAccount
		], 'lastName'))->getColumn('lastName');

		$this->assertEquals(['Compte', 'Plain'], $names(FALSE), 'la liste garde les actifs non fusionnés, triés par nom');
		$this->assertEquals(['Plain'], $names(TRUE), '« Seulement ceux sans compte rattaché » ne garde que les adhérents sans utilisateur');

	}

	public function testCreateForAmapRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->createCustomer($eStructureAmap, 'Léa', 'Doublon', email: 'zztest.d1.doublon@example.org');

		$fw = new \FailWatch();

		new \selling\Customer(['structure' => $eStructureAmap, 'user' => new \user\User()])->build(['email'], ['email' => 'zztest.d1.doublon@example.org'], new \PropertyList('create'));

		$this->assertEquals([TRUE, FALSE], [$fw->has('Customer::email.duplicate'), $fw->has('Customer::email.retired')], 'une adresse déjà portée par un adhérent est refusée dès build(), comme un doublon');

		$this->retire($this->createCustomer($eStructureAmap, 'Léa', 'Retirée', email: 'zztest.d1.retiree@example.org'));

		$fw = new \FailWatch();

		new \selling\Customer(['structure' => $eStructureAmap, 'user' => new \user\User()])->build(['email'], ['email' => 'zztest.d1.retiree@example.org'], new \PropertyList('create'));

		$this->assertEquals([FALSE, TRUE, 1], [$fw->has('Customer::email.duplicate'), $fw->has('Customer::email.retired'), count($fw->get())], 'l\'adresse d\'un retiré lève son propre message, et lui seul');

		$this->createCustomer($this->getStructure($this->structureFirst), 'Léa', 'Ferme', email: 'zztest.d1.doublon.ferme@example.org');

		$fw = new \FailWatch();

		new \selling\Customer(['structure' => $this->getStructure($this->structureFirst), 'user' => new \user\User()])->build(['email'], ['email' => 'zztest.d1.doublon.ferme@example.org'], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'hors AMAP, la règle ne s\'applique pas');

		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Léo', 'Fusionné', email: 'zztest.d1.fusion@example.org');
		$eCustomerMerged['mergedTo'] = $this->createCustomer($eStructureAmap, 'Léo', 'Gardé');
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$fw = new \FailWatch();

		new \selling\Customer(['structure' => $eStructureAmap, 'user' => new \user\User()])->build(['email'], ['email' => 'zztest.d1.fusion@example.org'], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'l\'adresse d\'une fiche fusionnée se reprend : cette fiche n\'est plus un adhérent');

		$fw = new \FailWatch();

		$eCustomer = $this->buildCustomer($eStructureAmap, 'Léa', 'Sansadresse', NULL);
		\selling\CustomerLib::createForAmap($eCustomer, TRUE);

		$this->assertTrue($fw->has('Customer::email.inviteEmpty'), 'une invitation sans adresse est refusée');

		$fw = new \FailWatch();

		$eCustomer = $this->buildCustomer($eStructureAmap, 'Léa', 'Sansadresse', NULL);
		\selling\CustomerLib::createForAmap($eCustomer, FALSE);

		$this->assertTrue($fw->ok(), 'sans invitation, un adhérent sans adresse se crée');
		$this->assertEquals(0, $this->countInvites($eCustomer), 'et sans invitation');

		// Le formulaire s'ouvre sans adresse : la case d'invitation ne peut pas y partir cochée, sans
		// quoi l'ajout d'un adhérent sans adresse bute sur le refus ci-dessus. L'adresse saisie la rouvre.
		$body = new CustomerUi()->create(new \selling\Customer(['structure' => $eStructureAmap, 'user' => new \user\User()]), ConfigurationLib::readByStructure($eStructureAmap), 0)->body;

		$this->assertTrue((bool)preg_match('/<input [^>]*name="invite"[^>]*>/', $body, $match), 'le formulaire ne propose plus l\'invitation');
		$this->assertFalse(str_contains($match[0], 'checked'), 'la case d\'invitation est cochée sur un formulaire sans adresse : '.$match[0]);
		$this->assertTrue(str_contains($match[0], 'disabled'), 'la case d\'invitation se coche sans adresse : '.$match[0]);
		$this->assertTrue(str_contains($body, 'oninput="AmapCustomer.toggleInvite(this)"'), 'l\'adresse saisie ne rouvre pas la case d\'invitation');

	}

	public function testCreateForAmapInvites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$fw = new \FailWatch();

		$eCustomer = $this->buildCustomer($eStructureAmap, 'Hugo', 'Invité', 'zztest.d1.invite@example.org');
		\selling\CustomerLib::createForAmap($eCustomer, TRUE);

		$this->assertTrue($fw->ok(), 'l\'adhérent avec adresse se crée');
		$this->assertEquals(1, $this->countInvites($eCustomer), 'avec son invitation à ouvrir un compte');

	}

	public function testDoCreateRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$input = [
			'structure' => $this->amap,
			'firstName' => 'Inès',
			'lastName' => 'Parlaroute',
			'email' => 'zztest.d1.route@example.org',
			'invite' => 0
		];

		// La création suit la règle de la page entière, `canCreate` puis `canManage` : ce que le bureau
		// y passe se mesure ici, sur lui, et non en relisant `Member::isRole()`.
		$this->assertTrue(
			new \selling\Customer(['structure' => $this->getStructure($this->amap)])->canCreate(),
			'le bureau ne passait pas `canCreate()`, donc la garde retirée le refusait et son retrait l\'ouvre'
		);

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', $input);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'administrateur de l\'AMAP crée un adhérent ('.$this->describe($action).')');

		$eCustomer = $this->getCustomerByEmail($this->amap, 'zztest.d1.route@example.org');

		$this->assertTrue($eCustomer->notEmpty(), 'l\'adhérent existe');
		$this->assertEquals([\selling\Customer::PRIVATE, 'Inès PARLAROUTE'], [$eCustomer['type'], $eCustomer['name']], 'en particulier, nommé par build() et create()');

		$this->joinAmap($this->userEmployee, 'producer');
		$this->connect($this->userEmployee);

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', ['email' => 'zztest.d1.route2@example.org'] + $input);

		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class), 'un membre qui n\'administre pas l\'AMAP est refusé ('.$this->describe($action).')');
		$this->assertTrue($this->getCustomerByEmail($this->amap, 'zztest.d1.route2@example.org')->empty(), 'et rien n\'est créé');

		// Seul le bureau ajoute un adhérent : le producteur qui tient le papier d'un adhérent sans
		// adresse électronique, et le référent qu'il désigne, le font ajouter par le bureau avant de
		// l'inscrire.
		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		$this->connect($this->userProducer);

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', ['email' => 'zztest.d1.route4@example.org'] + $input);

		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class), 'le producteur rattaché ajoute un adhérent à l\'AMAP ('.$this->describe($action).')');
		$this->assertTrue($this->getCustomerByEmail($this->amap, 'zztest.d1.route4@example.org')->empty(), 'et la fiche existe dans le collectif');

		// Le panneau se ferme comme son action.
		$action = $this->runRoute('amap/customer', 'create', 'GET', ['structure' => $this->amap]);

		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class), 'le formulaire du collectif s\'ouvre au producteur ('.$this->describe($action).')');

		\amap\ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($this->userEmployee);

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', ['email' => 'zztest.d1.route5@example.org'] + $input);

		$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class), 'le référent désigné par ce producteur ajoute un adhérent à l\'AMAP ('.$this->describe($action).')');

		$this->connect($this->userProducer);

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', ['structure' => $this->structureFirst, 'email' => 'zztest.d1.route3@example.org'] + $input);

		$this->assertTrue($this->isRefusedOn($action, \NotExpectedAction::class, 'acceptAmapCreate'), 'une structure qui n\'est pas une AMAP est refusée, même à son administrateur ('.$this->describe($action).')');

	}

	public function testRetireAndRestoreRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amapBlank), 'Anatole', 'Départ');

		$action = $this->runRoute('amap/customer', 'doRestore', 'POST', ['id' => $eCustomer['id']]);

		$this->assertTrue($this->isRefusedOn($action, \NotExpectedAction::class, 'acceptAmapRestore'), 'la réintégration retire un adhérent actif ('.$this->describe($action).')');

		$action = $this->runRoute('amap/customer', 'doRetire', 'POST', ['id' => $eCustomer['id'], 'notify' => 0]);

		$this->assertTrue($action instanceof \ReloadAction, 'le retrait passe ('.$this->describe($action).')');
		$this->assertEquals('Customer::retired', $this->getActionProperty($action, 'fqn'), 'sous son message');
		$this->assertEquals(\selling\Customer::INACTIVE, $this->getCustomer($eCustomer['id'])['status'], 'l\'adhérent est retiré');

		$action = $this->runRoute('amap/customer', 'doRestore', 'POST', ['id' => $eCustomer['id'], 'origin' => 'list']);

		$this->assertTrue($action instanceof \RedirectAction, 'la réintégration du seul retiré passe, et mène à la liste active ('.$this->describe($action).')');
		$this->assertTrue(str_ends_with($this->getActionProperty($action, 'url'), '?success=amap\\Customer::restored'), 'sous son message');
		$this->assertEquals(\selling\Customer::ACTIVE, $this->getCustomer($eCustomer['id'])['status'], 'l\'adhérent est de nouveau dans l\'AMAP');

		$eCustomerFarm = $this->createCustomer($this->getStructure($this->structureFirst), 'Anatole', 'Ferme');

		$this->connect($this->userProducer);

		$action = $this->runRoute('amap/customer', 'doRetire', 'POST', ['id' => $eCustomerFarm['id'], 'notify' => 0]);

		// La fiche d'une ferme n'est pas une ligne d'AMAP : elle est introuvable.
		$this->assertTrue($this->isRefusedOn($action, \NotExistsAction::class), 'la route de l\'AMAP ne retire pas le client d\'une autre structure ('.$this->describe($action).')');
		$this->assertEquals(\selling\Customer::ACTIVE, $this->getCustomer($eCustomerFarm['id'])['status'], 'qui reste actif');

	}

	public function testRestoreLastRedirects(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amapBlank);

		$this->assertEquals(0, \selling\CustomerLib::getCountsByStructure($eStructureAmap)[\selling\Customer::INACTIVE], 'l\'AMAP sans adhérent n\'a aucun retiré');

		$action = $this->runRoute('amap/customer', '/ferme/{id}/adherents', 'GET', ['id' => $this->amapBlank, 'status' => \selling\Customer::INACTIVE]);

		$this->assertTrue($action instanceof \RedirectAction, 'sans retiré, l\'onglet des retirés ramène à la liste active ('.$this->describe($action).')');

		$eCustomerFirst = $this->createCustomer($eStructureAmap, 'Rémi', 'Premier');
		$eCustomerSecond = $this->createCustomer($eStructureAmap, 'Rémi', 'Second');

		$this->retire($eCustomerFirst);
		$this->retire($eCustomerSecond);

		$data = new \stdClass();
		$action = $this->runRoute('amap/customer', '/ferme/{id}/adherents', 'GET', ['id' => $this->amapBlank, 'status' => \selling\Customer::INACTIVE, 'name' => 'Premier'], $data);

		$this->assertTrue($action instanceof \ViewAction, 'avec des retirés, l\'onglet s\'ouvre ('.$this->describe($action).')');
		$this->assertEquals([$eCustomerFirst['id'], $eCustomerSecond['id']], $this->ids($data->cCustomer), 'il liste les retirés, sans la recherche de l\'onglet actif');

		$action = $this->runRoute('amap/customer', 'doRestore', 'POST', ['id' => $eCustomerFirst['id'], 'origin' => 'list']);

		$this->assertTrue($action instanceof \ReloadAction, 'un retiré réintégré parmi d\'autres recharge l\'écran ('.$this->describe($action).')');
		$this->assertEquals('Customer::restored', $this->getActionProperty($action, 'fqn'), 'sous son message');

		$action = $this->runRoute('amap/customer', 'doRestore', 'POST', ['id' => $eCustomerSecond['id'], 'origin' => 'customer']);

		$this->assertTrue($action instanceof \ReloadAction, 'le dernier, réintégré depuis sa fiche, la recharge ('.$this->describe($action).')');
		$this->assertEquals(\selling\Customer::ACTIVE, $this->getCustomer($eCustomerSecond['id'])['status'], 'après avoir écrit');

		$this->retire($eCustomerSecond);

		$action = $this->runRoute('amap/customer', 'doRestore', 'POST', ['id' => $eCustomerSecond['id'], 'origin' => 'list']);

		$this->assertTrue($action instanceof \RedirectAction, 'le dernier, depuis l\'onglet des retirés, mène à la liste active ('.$this->describe($action).')');
		$this->assertEquals(\selling\Customer::ACTIVE, $this->getCustomer($eCustomerSecond['id'])['status'], 'après avoir écrit');

	}

	public function testUpdateRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Iris', 'Avant', email: 'zztest.d1.avant@example.org');
		$this->createCustomer($eStructureAmap, 'Jean', 'Voisin', email: 'zztest.d1.voisin@example.org');

		$action = $this->runRoute('amap/customer', 'update', 'GET', ['id' => $eCustomer['id']]);

		$this->assertTrue($action instanceof \ViewAction, 'le panneau s\'ouvre ('.$this->describe($action).')');

		$input = [
			'id' => $eCustomer['id'],
			'firstName' => 'Iris',
			'lastName' => 'Après',
			'email' => 'zztest.d1.avant@example.org',
			'phone' => '0639980000',
			'category' => \selling\Customer::PRO,
			'discount' => 50
		];

		$action = $this->runRoute('amap/customer', 'doUpdate', 'POST', $input);

		$this->assertTrue($action instanceof \ReloadAction, 'garder sa propre adresse passe ('.$this->describe($action).')');

		$eCustomerAfter = $this->getCustomer($eCustomer['id']);

		$this->assertEquals(['Iris APRÈS', '0639980000', \selling\Customer::PRIVATE, $eCustomer['discount']], [$eCustomerAfter['name'], $eCustomerAfter['phone'], $eCustomerAfter['type'], $eCustomerAfter['discount']], 'le nom et le téléphone sont écrits, la catégorie et la remise postées ne le sont pas');

		$fw = new \FailWatch();

		$action = $this->runRoute('amap/customer', 'doUpdate', 'POST', ['email' => 'zztest.d1.voisin@example.org'] + $input);

		$this->assertTrue($fw->has('Customer::email.duplicate'), 'l\'adresse d\'un autre adhérent est refusée ('.$this->describe($action).')');
		$this->assertEquals('zztest.d1.avant@example.org', $this->getCustomer($eCustomer['id'])['email'], 'et n\'est pas écrite');

		$eCustomerTwin = $this->createCustomer($eStructureAmap, 'Jeanne', 'Jumelle', email: 'zztest.d1.jumelle@example.org');
		$eCustomerTwin['oldEmail'] = $eCustomerTwin['email'];
		$eCustomerTwin['email'] = 'zztest.d1.voisin@example.org';
		\selling\CustomerLib::update($eCustomerTwin, ['email']);

		$action = $this->runRoute('amap/customer', 'doUpdate', 'POST', [
			'id' => $eCustomerTwin['id'],
			'firstName' => 'Jeanne',
			'lastName' => 'Jumelle',
			'email' => 'zztest.d1.voisin@example.org',
			'phone' => '0639981111'
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'une fiche qui partage déjà son adresse enregistre ses coordonnées sans en changer ('.$this->describe($action).')');
		$this->assertEquals('0639981111', $this->getCustomer($eCustomerTwin['id'])['phone'], 'et le téléphone est écrit');

		$eCustomerFarm = $this->createCustomer($this->getStructure($this->structureFirst), 'Iris', 'Ferme');

		$this->connect($this->userProducer);

		foreach([['/adherent/{id}', 'GET'], ['update', 'GET'], ['retire', 'GET'], ['doUpdate', 'POST']] as [$name, $method]) {

			$action = $this->runRoute('amap/customer', $name, $method, ['firstName' => 'Iris', 'lastName' => 'Détournée', 'id' => $eCustomerFarm['id']]);

			$this->assertTrue($this->isRefusedOn($action, \NotExistsAction::class), $name.' refuse le client d\'une structure qui n\'est pas une AMAP ('.$this->describe($action).')');

		}

		// La fiche est une ligne de la ferme, qui la relit
		$this->assertEquals('Iris FERME', $this->inStructure($eCustomerFarm['structure'], fn() => $this->getCustomer($eCustomerFarm['id']))['name'], 'qui reste tel quel');

	}

	/**
	 * Le refus d'un nom manquant vient de `build()`, donc du paquet selling, qui dit « adhérent » pour le
	 * client d'une AMAP. Le test compare le message d'une AMAP à celui d'une ferme, sans en recopier le texte.
	 */
	public function testNameRefusalSaysMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', [
			'structure' => $this->amap,
			'firstName' => '',
			'lastName' => '',
			'email' => '',
			'invite' => 0
		]);

		$lastNameAmap = $this->getFailMessage($fw, 'Customer::lastName.empty');
		$lastNameFarm = $this->getNameRefusal($this->structureFirst, new \user\User(), ['firstName' => '', 'lastName' => ''], 'Customer::lastName.empty');

		$this->assertTrue($lastNameAmap !== NULL and $lastNameFarm !== NULL, 'l\'ajout sans nom est refusé, dans une AMAP comme dans une ferme ('.$this->describe($action).')');
		$this->assertTrue($lastNameAmap !== $lastNameFarm, 'sous un message propre à l\'AMAP');

		// Une fiche qui a un compte exige aussi le prénom, au panneau « Modifier ses coordonnées ».
		$firstNameAmap = $this->getNameRefusal($this->amap, $this->getUser(self::USER), ['firstName' => '', 'lastName' => 'Zzcompte'], 'Customer::firstName.empty');
		$firstNameFarm = $this->getNameRefusal($this->structureFirst, $this->getUser(self::USER), ['firstName' => '', 'lastName' => 'Zzcompte'], 'Customer::firstName.empty');

		$this->assertTrue($firstNameAmap !== NULL and $firstNameFarm !== NULL, 'le prénom vidé d\'une fiche avec compte est refusé, dans une AMAP comme dans une ferme');
		$this->assertTrue($firstNameAmap !== $firstNameFarm, 'sous un message propre à l\'AMAP');

	}

	public function testMergeTakesAbsorbedEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerKept = $this->createCustomer($eStructureAmap, 'Marc', 'Gardé', email: 'zztest.d1.garde@example.org');
		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Marc', 'Absorbé', email: 'zztest.d1.absorbe@example.org');

		$select = \selling\CustomerMergeLib::getSelection();
		$reload = fn(\selling\Customer $e) => \selling\Customer::model()->select($select)->whereId($e['id'])->get();

		$fw = new \FailWatch();

		$properties = \selling\CustomerMergeLib::buildFromChoices($reload($eCustomerKept), $reload($eCustomerMerged), ['email' => $eCustomerMerged['id']]);

		$this->assertEquals([TRUE, TRUE], [$fw->ok(), in_array('email', $properties)], 'la fusion reprend l\'adresse de la fiche absorbée, qui la porte encore ('.implode(', ', array_column($fw->get(), 1)).')');

		$eCustomerThird = $this->createCustomer($eStructureAmap, 'Marc', 'Tiers', email: 'zztest.d1.tiers@example.org');
		$eCustomerThird['oldEmail'] = $eCustomerThird['email'];
		$eCustomerThird['email'] = 'zztest.d1.absorbe@example.org';
		\selling\CustomerLib::update($eCustomerThird, ['email']);

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::buildFromChoices($reload($eCustomerKept), $reload($eCustomerMerged), ['email' => $eCustomerMerged['id']]);

		$this->assertTrue($fw->has('Customer::email.duplicate'), 'une troisième fiche active à cette adresse reste un doublon');

	}

	public function testInviteFromCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Nadia', 'Invitée', email: 'zztest.d1.fiche@example.org');

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomer['id'], 'email' => 'zztest.d1.fiche@example.org']);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation part de la fiche ('.$this->describe($action).')');

		$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		$this->assertEquals(
			[$this->amap, $eCustomer['id'], \structure\Invite::CUSTOMER, 'zztest.d1.fiche@example.org', \structure\Invite::PENDING, date('Y-m-d', strtotime('+'.\structure\StructureSetting::INVITE_CUSTOMER_DELAY.' days'))],
			[$eInvite['structure']['id'], \selling\CustomerInviteLib::getCustomerByInvite($eInvite)['id'], $eInvite['type'], $eInvite['email'], $eInvite['status'], $eInvite['expiresAt']],
			'l\'invitation est en attente, rattachée à la fiche et à l\'AMAP'
		);

		$eCustomerAfter = $this->getCustomer($eCustomer['id']);

		$this->assertEquals([\selling\Customer::ACTIVE, TRUE, 'zztest.d1.fiche@example.org'], [$eCustomerAfter['status'], $eCustomerAfter['user']->empty(), $eCustomerAfter['email']], 'la fiche reste active, sans compte, avec son adresse');

		$data = new \stdClass();
		$action = $this->runRoute('selling/customerInvite', 'create', 'GET', ['customer' => $eCustomer['id']], $data);

		$this->assertTrue($action instanceof \ViewAction, 'le panneau de renvoi s\'ouvre ('.$this->describe($action).')');
		$this->assertTrue($data->e['eInvitePending']->notEmpty() and $data->e['eInvitePending']->acceptExpired(), 'la page ne lit pas l\'invitation en cours, que le panneau renvoie');

		$data->e['eInvitePending']['expiresAt'] = date('Y-m-d', strtotime('-1 day'));

		$this->assertFalse($data->e['eInvitePending']->acceptExpired(), 'une invitation expirée se renvoie, au lieu de se refaire comme le dit la roue');

		$keyBefore = \selling\CustomerInviteLib::getByCustomer($eCustomer)['key'];

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomer['id'], 'email' => 'zztest.d1.fiche@example.org']);

		$this->assertTrue($action instanceof \ReloadAction, 'le renvoi à l\'adresse de la fiche passe : l\'invitation en cours du même adhérent n\'est pas un doublon ('.$this->describe($action).')');

		$eInviteResent = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		$this->assertEquals(
			[1, TRUE, 'zztest.d1.fiche@example.org'],
			[$this->countInvites($eCustomer), $eInviteResent['key'] !== $keyBefore, $eInviteResent['email']],
			'une seule invitation reste, avec une nouvelle clé, à la même adresse'
		);

		$eCustomerOther = $this->createCustomer($this->getStructure($this->amap), 'Nadia', 'Voisine', email: 'zztest.d1.fiche.voisine@example.org');

		$fw = new \FailWatch();

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomerOther['id'], 'email' => 'zztest.d1.fiche@example.org']);

		$this->assertTrue($fw->has('Invite::email.duplicate'), 'l\'adresse d\'une invitation en cours pour un autre adhérent reste un doublon ('.$this->describe($action).')');
		$this->assertEquals([0, 1], [$this->countInvites($eCustomerOther), $this->countInvites($eCustomer)], 'rien n\'est écrit, l\'invitation de la fiche reste');

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\InviteLib::create(new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => 'zztest.d1.fiche.role@example.org',
			'notifyEmail' => FALSE
		]));

		$fw = new \FailWatch();

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomerOther['id'], 'email' => 'zztest.d1.fiche.role@example.org']);

		$this->assertTrue($fw->has('Invite::email.duplicate'), 'l\'adresse d\'une invitation en cours à un rôle, sans adhérent, reste un doublon ('.$this->describe($action).')');
		$this->assertEquals(0, $this->countInvites($eCustomerOther), 'et rien n\'est écrit');

		$keyBefore = $eInviteResent['key'];

		$eCustomerAfter['oldEmail'] = $eCustomerAfter['email'];
		$eCustomerAfter['email'] = 'zztest.d1.fiche.nouvelle@example.org';
		\selling\CustomerLib::update($eCustomerAfter, ['email']);

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomer['id'], 'email' => 'zztest.d1.fiche.nouvelle@example.org']);

		$this->assertTrue($action instanceof \ReloadAction, 'le renvoi passe par la création ('.$this->describe($action).')');

		$eInviteResent = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		$this->assertEquals(
			[1, TRUE, 'zztest.d1.fiche.nouvelle@example.org'],
			[$this->countInvites($eCustomer), $eInviteResent['key'] !== $keyBefore, $eInviteResent['email']],
			'une seule invitation reste, avec une nouvelle clé et l\'adresse de la fiche'
		);

		$eCustomerWithAccount = $this->createCustomer($this->getStructure($this->amap), 'Nadia', 'Compte', email: 'zztest.d1.compte@example.org', eUser: $this->getUser($this->userEmployee));

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomerWithAccount['id'], 'email' => 'zztest.d1.compte@example.org']);

		$this->assertTrue($this->isRefusedOn($action, \NotExpectedAction::class, 'acceptInvite'), 'un client qui a déjà son compte ne s\'invite plus ('.$this->describe($action).')');
		$this->assertEquals(0, $this->countInvites($eCustomerWithAccount), 'et aucune invitation n\'est écrite');

	}

	public function testAccountAndNameCellRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Nadia', 'Rendu', email: 'ZZtest.d1.Rendu@example.org');

		// Le rattachement que lit la fiche, et l'invitation que sa ligne « Compte » décrit : son adresse,
		// si c'est celle de la fiche, et son dernier jour.
		$sheet = function(\selling\Customer $eCustomer): array {

			$data = new \stdClass();
			$action = $this->runRoute('amap/customer', '/adherent/{id}', 'GET', ['id' => $eCustomer['id']], $data);

			$this->assertTrue($action instanceof \ViewAction, 'la fiche s\'ouvre ('.$this->describe($action).')');
			$this->assertTrue(new CustomerUi()->getOne($data->e, $data->duties) !== '', 'la fiche ne se rend pas');

			$eInvite = $data->e['invite'];

			return [
				$data->e['user']->empty(),
				$eInvite->empty() ? NULL : [$eInvite['email'], $eInvite->acceptEmail($data->e['email']), substr($eInvite['expiresAt'], 0, 10)]
			];

		};

		$account = fn(): ?array => $sheet($eCustomer)[1];

		// Le bureau ne sait pas si l'adresse a déjà un compte, et ne doit pas l'apprendre : la fiche ne
		// rattache aucun compte, et la ligne « Compte » ne dit rien tant que personne n'est invité.
		$eCustomerKnown = $this->createCustomer($this->getStructure($this->amap), 'Nadia', 'Connue', email: $this->getUser($this->userEmployee)['email']);

		$this->assertEquals([[TRUE, NULL], [TRUE, NULL]], [$sheet($eCustomer), $sheet($eCustomerKnown)], 'un adhérent ajouté par le bureau n\'a aucun compte rattaché, qu\'un compte existe ou non à son adresse');

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomer['id'], 'email' => 'ZZtest.d1.Rendu@example.org']);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation part de la fiche ('.$this->describe($action).')');

		$date = date('Y-m-d', strtotime('+'.\structure\StructureSetting::INVITE_CUSTOMER_DELAY.' days'));

		$this->assertEquals(['zztest.d1.rendu@example.org', TRUE, $date], $account(), 'l\'invitation envoyée à l\'adresse de la fiche, qu\'elle enregistre en minuscules, ne se lit pas comme celle de la fiche');
		$this->assertEquals(['zztest.d1.rendu@example.org'], $this->getInviteEmails($this->amap, 'zztest.d1.rendu@example.org'), 'l\'adresse de l\'invitation est relue en minuscules');

		$action = $this->runRoute('selling/customerInvite', 'doCreate', 'POST', ['customer' => $eCustomer['id'], 'email' => 'zztest.d1.rendu.autre@example.org']);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation repart à une autre adresse que celle de la fiche ('.$this->describe($action).')');

		$this->assertEquals(['zztest.d1.rendu.autre@example.org', FALSE, $date], $account(), 'l\'invitation envoyée à une autre adresse se lit comme celle de la fiche');

	}

	public function testSearchForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Olga', 'Zzformulaire');

		$render = function(array $input) use($eStructureAmap): array {

			$data = new \stdClass();
			$action = $this->runRoute('amap/customer', '/ferme/{id}/adherents', 'GET', ['id' => $this->amap] + $input, $data);

			$this->assertTrue($action instanceof \ViewAction, 'la liste s\'ouvre ('.$this->describe($action).')');

			$ui = new CustomerUi();

			return [
				'title' => $ui->getTitle($data->eStructure, $data->counts, $data->customersFound, $data->status, $data->months, $data->monthCurrent),
				'search' => $ui->getSearch($data->eStructure, $data->counts, $data->status, $data->search),
				'data' => $data
			];

		};

		$loupe = 'Lime.Search.toggle(&quot;#amap-customer-search&quot;)';

		$html = $render([]);

		$this->assertTrue(str_contains($html['title'], $loupe), 'la loupe du titre l\'ouvre');
		$this->assertEquals(
			[TRUE, TRUE],
			[
				str_contains($html['title'], 'href="/amap/csv:exportCustomers?id='.$this->amap.'"'),
				str_contains($html['title'], 'href="/amap/csv:exportBalance?id='.$this->amap.'"')
			],
			'les adhérents et leur bilan s\'exportent depuis la liste, sans passer par les paramètres'
		);

		// Qui n'administre pas l'AMAP : la route d'export le refuse (`CustomerExportTest::testTheDoors()`),
		// la tête ne lui offre donc pas le lien.
		$this->connect($this->userProducer);

		$titleForeign = new CustomerUi()->getTitle($this->getStructure($this->amap), [\selling\Customer::ACTIVE => 1, \selling\Customer::INACTIVE => 0], 1, \selling\Customer::ACTIVE, [], '');

		$this->connect(self::USER);

		$this->assertEquals(
			[TRUE, FALSE],
			[str_contains($titleForeign, CustomerUi::urlCreate($this->getStructure($this->amap))), str_contains($titleForeign, '/amap/csv:')],
			'sans droit sur les données personnelles, la tête se rend sans aucun export'
		);

		$html = $render(['withoutAccount' => '1']);

		$this->assertTrue($html['data']->search->get('withoutAccount'), 'le jeton « Compte non rattaché » n\'est pas choisi');
		$this->assertEquals([$eCustomer['id']], $render(['withoutAccount' => '1', 'name' => 'Zzformulaire'])['data']->cCustomer->getIds(), 'le jeton « Compte non rattaché » écarte l\'adhérent sans compte, ou perd le nom cherché');
		// La croix efface le nom sous le jeton choisi : son adresse est le comportement éprouvé.
		$this->assertTrue(str_contains($render(['withoutAccount' => '1', 'name' => 'Zzformulaire'])['search'], 'href="'.\structure\StructureUi::urlAmapCustomers($eStructureAmap).'?withoutAccount=1"'), 'la croix de la recherche retire aussi le jeton choisi');

		$this->retire($eCustomer);

		$html = $render(['status' => \selling\Customer::INACTIVE]);

		$this->assertEquals('', $html['search'], 'l\'onglet des retirés n\'a pas de formulaire');
		$this->assertFalse(str_contains($html['title'], $loupe), 'ni de loupe');

	}

	public function testListSearchKeepsActive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerActive = $this->createCustomer($eStructureAmap, 'Anna', 'Zzrecherche');
		$eCustomerRetired = $this->createCustomer($eStructureAmap, 'Bruno', 'Zzrecherche');
		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Carla', 'Zzrecherche');

		$this->retire($eCustomerRetired);

		$eCustomerMerged['mergedTo'] = $eCustomerActive;
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$data = new \stdClass();
		$action = $this->runRoute('amap/customer', '/ferme/{id}/adherents', 'GET', ['id' => $this->amap, 'name' => 'Zzrecherche'], $data);

		$this->assertTrue($action instanceof \ViewAction, 'la recherche de la liste répond ('.$this->describe($action).')');
		$this->assertEquals([$eCustomerActive['id']], $this->ids($data->cCustomer), 'elle garde les actifs, sans le retiré ni la fiche fusionnée');

	}

	public function testAcceptAmapHome(): void {

		$eStructureAmap = new \structure\Structure(['type' => \structure\Structure::AMAP]);
		$eStructureFarm = new \structure\Structure(['type' => \structure\Structure::PRODUCER]);

		$customer = fn(\structure\Structure $eStructure, string $status, \selling\Customer $eCustomerMerged) => new \selling\Customer([
			'structure' => $eStructure,
			'status' => $status,
			'mergedTo' => $eCustomerMerged
		]);

		$this->assertTrue($customer($eStructureAmap, \selling\Customer::ACTIVE, new \selling\Customer())->acceptAmapHome(), 'un adhérent actif');
		$this->assertFalse($customer($eStructureAmap, \selling\Customer::INACTIVE, new \selling\Customer())->acceptAmapHome(), 'pas un retiré');
		$this->assertFalse($customer($eStructureAmap, \selling\Customer::ACTIVE, new \selling\Customer(['id' => 1]))->acceptAmapHome(), 'pas une fiche fusionnée');
		$this->assertFalse($customer($eStructureFarm, \selling\Customer::ACTIVE, new \selling\Customer())->acceptAmapHome(), 'pas le client d\'une structure productrice');

	}

	public function testHomeRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// `checkLogged()` lit l'adresse de la requête, que seul `Route` pose sur une requête HTTP.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->connect($this->userEmployee);

		$action = $this->runRoute('amap/home', '/amap/{id@int}', 'GET', ['id' => $this->amap]);

		// Un compte sans fiche apprend à l'entrée avec quel compte entrer, au lieu d'une page introuvable.
		$this->assertTrue($action instanceof \RedirectAction, 'la page de l\'AMAP ne renvoie pas à l\'entrée qui n\'en est pas adhérent ('.$this->describe($action).')');
		$this->assertEquals(HomeUi::urlEnter($this->getStructure($this->amap)), $action instanceof \RedirectAction ? new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action) : NULL, 'le renvoi ne mène pas à l\'entrée de l\'AMAP');

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Sophie', 'Adhérente', eUser: $this->getUser($this->userEmployee));

		$action = $this->runRoute('amap/home', '/amap/{id@int}', 'GET', ['id' => $this->amap]);

		$this->assertTrue($action instanceof \ViewAction, 'elle s\'ouvre à l\'adhérent ('.$this->describe($action).')');

		$this->retire($eCustomer);

		$action = $this->runRoute('amap/home', '/amap/{id@int}', 'GET', ['id' => $this->amap]);

		$this->assertTrue($action instanceof \ViewAction, 'et reste ouverte au retiré, pour ce qu\'il doit encore ('.$this->describe($action).')');

		$eCustomer['mergedTo'] = $this->createCustomer($this->getStructure($this->amap), 'Simone', 'Absorbante');
		\selling\CustomerLib::update($eCustomer, ['mergedTo']);

		$action = $this->runRoute('amap/home', '/amap/{id@int}', 'GET', ['id' => $this->amap]);

		$this->assertTrue($this->isRefusedOn($action, \NotExpectedAction::class, 'acceptAmapHome'), 'et se referme à la fiche absorbée par une fusion ('.$this->describe($action).')');

		$action = $this->runRoute('amap/home', '/amap/{id@int}', 'GET', ['id' => $this->structureFirst]);

		$this->assertTrue($this->isRefusedOn($action, \NotExpectedAction::class, 'isAmap'), 'une structure productrice n\'a pas de page d\'AMAP ('.$this->describe($action).')');

	}

	/**
	 * La garde déclarée par chacune des trois routes de l'import des clients : un membre refusé sur
	 * `canManage`, l'administrateur qui passe.
	 *
	 * L'administrateur va jusqu'au gestionnaire. Le tableur en attente est vidé d'abord : sans lui,
	 * `doImportCustomers` n'a pas de fichier et `doCreateCustomers` rien à créer, et chacun renvoie
	 * vers l'écran d'import sans écrire.
	 */
	public function testImportCustomersGuard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userEmployee, 'producer');
		$this->connect($this->userEmployee);

		$this->assertTrue($this->getStructure($this->amap)->canWrite(), 'le membre passe canWrite : un refus ne peut venir que de canManage');

		$routes = [
			['importCustomers', 'GET'],
			['doImportCustomers', 'POST'],
			['doCreateCustomers', 'POST'],
		];

		foreach($routes as [$name, $method]) {

			$this->connect($this->userEmployee);

			$action = $this->runRoute('selling/csv', $name, $method, ['id' => $this->amap]);

			$this->assertTrue($this->isRefusedOn($action, \NotAllowedAction::class, 'canManage'), $name.' refuse le membre qui n\'administre pas, sur canManage ('.$this->describe($action).')');

			$this->connect(self::USER);

			\selling\CsvLib::resetCustomers($this->getStructure($this->amap));

			$action = $this->runRoute('selling/csv', $name, $method, ['id' => $this->amap]);

			$this->assertTrue($action instanceof \ViewAction or $action instanceof \RedirectAction, $name.' laisse passer l\'administrateur ('.$this->describe($action).')');

		}

	}

	public function testImportSpreadsheetWithoutTypeOrCountry(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureFarm = $this->getStructure($this->structureFirst);

		$this->createCustomer($eStructureAmap, 'Xavier', 'Connu', email: 'zztest.d1.connu@example.org');

		$spreadsheet = "private_first_name,private_last_name,email\nZoé,Tableur,zztest.d1.tableur@example.org\nYves,Tableur,\nXavier,Connu,zztest.d1.connu@example.org\n";

		$fw = new \FailWatch();

		$this->assertFalse($this->uploadCustomers($eStructureFarm, $spreadsheet), 'hors AMAP, un fichier sans colonne type est refusé');
		$this->assertTrue($fw->has('csvSource'), 'et le refus est celui du format');

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $spreadsheet), 'une AMAP reconnaît son tableur au nom de famille');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);
		\selling\CsvLib::resetCustomers($eStructureAmap);

		$this->assertEquals(0, $data['errorsCount'], 'les lignes sont importables ('.implode(', ', array_merge(...array_column($data['import'], 'errors'))).')');
		$this->assertEquals(1, $data['withoutEmail'], 'l\'aperçu compte la ligne sans adresse e-mail');
		$this->assertEquals([['emailExisting'], TRUE], [$data['import'][2]['warnings'], $data['import'][2]['eCustomer']->empty()], 'la ligne d\'une adresse déjà connue est ignorée, sans erreur');

		$spreadsheet = "private_first_name,private_last_name,email\nWanda,Double,zztest.d1.double@example.org\nWalter,Double,ZZTEST.D1.Double@example.org\n";

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $spreadsheet), 'le tableur à deux lignes de même adresse se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);

		$this->assertEquals(0, $data['errorsCount'], 'deux lignes de même adresse ne bloquent pas le tableur');
		$this->assertEquals([[], FALSE], [$data['import'][0]['warnings'], $data['import'][0]['eCustomer']->empty()], 'la première ligne s\'importe');
		$this->assertEquals([['emailExisting'], TRUE], [$data['import'][1]['warnings'], $data['import'][1]['eCustomer']->empty()], 'la seconde, à la même adresse dans une autre casse, est ignorée avec son avertissement');

		$this->assertTrue(\selling\CsvLib::importCustomers($eStructureAmap, $data['import']), 'l\'import passe');

		$this->assertEquals(1, \selling\Customer::model()->whereStructure($eStructureAmap)->whereEmail('zztest.d1.double@example.org')->count(), 'une seule fiche est créée');

		$eCustomer = $data['import'][0]['eCustomer'];

		$this->assertEquals(\selling\Customer::PRIVATE, $eCustomer['type'], 'l\'adhérent est un particulier');
		$this->assertEquals($eStructureAmap['legalCountry']['id'], $eCustomer['deliveryCountry']['id'], 'son pays de livraison est celui de l\'AMAP');
		$this->assertEquals($eStructureAmap['legalCountry']['id'], $eCustomer['invoiceCountry']['id'], 'son pays de facturation aussi');

		$this->assertTrue($this->uploadCustomers($eStructureFarm, "type,private_last_name\nParticulier,Tableur\n"), 'hors AMAP, la colonne type suffit à reconnaître le fichier');

		$data = \selling\CsvLib::getCustomers($eStructureFarm);
		\selling\CsvLib::resetCustomers($eStructureFarm);

		$this->assertTrue(in_array('countryMissing', $data['import'][0]['errors']), 'mais le pays y reste exigé');

	}

	/**
	 * Un tableur d'une ligne invitée, d'une ligne à l'adresse d'un adhérent déjà là, d'une ligne sans
	 * adresse et d'une ligne ordinaire. L'aperçu compte trois adhérents à créer et une invitation,
	 * comme `importCustomers()` les écrit.
	 */
	public function testImportCountsLinesImported(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->createCustomer($eStructureAmap, 'Anne', 'Connue', email: 'zztest.l10c.connue@example.org');

		$head = "private_first_name,private_last_name,email,invite,phone,invoice_street_1,invoice_postcode,invoice_city\n";
		$lines = [
			"Zoé,zzTelImport,zztest.l10c.zoe@example.org,yes,0639980304,12 rue du Lot,46000,Cahors\n",
			"Marc,zzTelImport,zztest.l10c.connue@example.org,,,,,\n",
			"Jean-Baptiste,zzTelImport-Delacroix,,,,\"Lieu-dit les Grandes Garrigues du Haut, chemin de la Fontaine\",11360,Villesèque-des-Corbières\n",
			"Marie-Christine-Alexandra,Delacroix-Villeneuve-Montagnac,zztest.l10c.mca@example.org,,,,,\n",
		];

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $head.implode('', $lines)), 'le tableur se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);
		\selling\CsvLib::resetCustomers($eStructureAmap);

		$this->assertEquals(0, $data['errorsCount'], 'les lignes sont importables ('.implode(', ', array_merge(...array_column($data['import'], 'errors'))).')');
		$this->assertEquals(['emailExisting'], $data['import'][1]['warnings'], 'la ligne de Marc porte l\'avertissement de l\'adresse connue');
		$this->assertEquals(3, $data['customersCount'], 'l\'aperçu compte trois adhérents à créer, sans la ligne de Marc');
		$this->assertEquals(1, $data['withoutEmail'], 'dont un sans adresse e-mail');
		$this->assertEquals(1, $data['invites'], 'et une invitation, celle de Zoé');

		$lines[1] = "Marc,zzTelImport,zztest.l10c.connue@example.org,yes,,,,\n";

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $head.implode('', $lines)), 'le tableur où Marc est invité se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);

		$this->assertEquals(1, $data['invites'], 'la ligne de Marc, ignorée, n\'ajoute pas d\'invitation');

		$this->assertTrue(\selling\CsvLib::importCustomers($eStructureAmap, $data['import']), 'l\'import passe');

		$this->assertEquals(
			[$data['customersCount'], $data['invites']],
			[
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('LIKE', 'zzTelImport%')->count() + \selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('Delacroix-Villeneuve-Montagnac')->count(),
				\structure\Invite::model()->whereStructure($eStructureAmap)->whereEmail('IN', ['zztest.l10c.zoe@example.org', 'zztest.l10c.connue@example.org'])->count()
			],
			'l\'import écrit autant d\'adhérents et d\'invitations que l\'aperçu en annonce'
		);

	}

	/**
	 * L'adresse d'une fiche garde la casse saisie, celle de son invitation s'enregistre en minuscules sur
	 * les trois voies du bureau : l'ajout d'un adhérent invité et l'import posent l'invitation sans
	 * `build()`, l'invitation en lot passe par lui. L'acceptation compare l'adresse du compte, en minuscules.
	 */
	public function testDoCreateInviteSavesLowercase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$action = $this->runRoute('amap/customer', 'doCreate', 'POST', [
			'structure' => $this->amap,
			'firstName' => 'Inès',
			'lastName' => 'Casse',
			'email' => 'ZZtest.G151.Ajout@Example.org',
			'invite' => 1
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'adhérent invité se crée ('.$this->describe($action).')');
		$this->assertEquals(['zztest.g151.ajout@example.org'], $this->getInviteEmails($this->amap, 'zztest.g151.ajout@example.org'), 'et son invitation est enregistrée en minuscules');

	}

	public function testInviteCollectionSavesLowercase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Iris', 'Casse', 'ZZtest.G151.Lot@Example.org');

		$action = $this->runRoute('amap/customer', 'doInviteCollection', 'POST', ['ids' => [$eCustomer['id']]]);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation en lot part ('.$this->describe($action).')');
		$this->assertEquals(['zztest.g151.lot@example.org'], $this->getInviteEmails($this->amap, 'zztest.g151.lot@example.org'), 'et son invitation est enregistrée en minuscules');

	}

	public function testImportInviteSavesLowercase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertTrue($this->uploadCustomers($eStructureAmap, "private_first_name,private_last_name,email,invite\nZoé,zzTelImport,ZZtest.G151.Import@Example.org,yes\n"), 'le tableur se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);

		$this->assertEquals([0, 1], [$data['errorsCount'], $data['invites']], 'la ligne est importable, avec son invitation');
		$this->assertTrue(\selling\CsvLib::importCustomers($eStructureAmap, $data['import']), 'l\'import passe');
		$this->assertEquals(['zztest.g151.import@example.org'], $this->getInviteEmails($this->amap, 'zztest.g151.import@example.org'), 'et l\'invitation est enregistrée en minuscules');

	}

	/**
	 * Un tableur dont toutes les adresses sont déjà celles d'adhérents : l'aperçu ne compte aucun adhérent
	 * à créer, et `doCreateCustomers` renvoie à l'aperçu sans rien écrire, le POST étant contournable.
	 */
	public function testImportAllKnownWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->createCustomer($eStructureAmap, 'Anne', 'zzCsvConnue', email: 'zztest.csvcompte.anne@example.org');
		$this->createCustomer($eStructureAmap, 'Anatole', 'zzCsvConnu', email: 'zztest.csvcompte.anatole@example.org');

		$content = "private_first_name,private_last_name,email,invite\n".
			"Anne,zzCsvConnue,zztest.csvcompte.anne@example.org,yes\n".
			"Anatole,zzCsvConnu,zztest.csvcompte.anatole@example.org,\n";

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $content), 'le tableur se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);

		$this->assertEquals([0, 0, 0], [$data['errorsCount'], $data['customersCount'], $data['invites']], 'l\'aperçu ne compte ni erreur, ni adhérent à créer, ni invitation');

		$customersBefore = \selling\Customer::model()->whereStructure($eStructureAmap)->count();

		$action = $this->runRoute('selling/csv', 'doCreateCustomers', 'POST', ['id' => $this->amap]);

		$this->assertTrue($action instanceof \RedirectAction, 'doCreateCustomers redirige ('.$this->describe($action).')');
		$this->assertEquals('/selling/csv:importCustomers?id='.$this->amap, $this->getActionProperty($action, 'url'), 'vers l\'aperçu, sans le bandeau des adhérents ajoutés');
		$this->assertEquals($customersBefore, \selling\Customer::model()->whereStructure($eStructureAmap)->count(), 'aucun adhérent n\'est écrit');
		$this->assertTrue(\selling\CsvLib::getCustomers($eStructureAmap) !== NULL, 'et le tableur reste téléversé, pour que l\'aperçu le montre de nouveau');

		\selling\CsvLib::resetCustomers($eStructureAmap);

	}

	/**
	 * Chaque erreur que l'aperçu compte a un texte sur sa ligne : un nom ou un prénom au-delà de leur
	 * borne, dans une ferme comme dans une AMAP, et dans une ferme un nom commercial manquant ou trop
	 * long, une raison sociale trop longue. Une partie d'adresse trop longue se juge par sa seule clé, qui isole son texte
	 * du reste de la ligne ; ce texte vit dans l'import et non dans Alert.u.php, où le formulaire du client
	 * l'afficherait aussi pour une partie manquante.
	 */
	public function testImportErrorsShowOnTheirLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$lastNameMax = \selling\Customer::model()->getPropertyRange('lastName')[1];
		$firstNameMax = \selling\Customer::model()->getPropertyRange('firstName')[1];
		$nameMax = \selling\Customer::model()->getPropertyRange('commercialName')[1];

		$lastNameLong = 'zz'.str_repeat('n', $lastNameMax - 1);
		$firstNameLong = 'zz'.str_repeat('p', $firstNameMax - 1);
		$nameLong = 'zz'.str_repeat('c', $nameMax - 1);

		$content = "type,private_first_name,private_last_name,pro_commercial_name,pro_legal_name,delivery_country\n".
			"Particulier,Zoé,".$lastNameLong.",,,France\n".
			"Particulier,".$firstNameLong.",zzCsvNomLong,,,France\n".
			"Professionnel,,,,,France\n".
			"Professionnel,,,".$nameLong.",".$nameLong.",France\n".
			"Particulier,Yves,zzCsvNomLong,,,France\n".
			"Particulier,,,,,France\n";

		// Une AMAP écarte la ligne d'un professionnel sans en vérifier les colonnes : elle n'y a aucune erreur.
		$expectedByStructure = [
			$this->structureFirst => [
				['selling\Customer::lastName.check'],
				['selling\Customer::firstName.check'],
				['selling\Customer::commercialName.empty'],
				['selling\Customer::commercialName.check', 'selling\Customer::legalName.check'],
				[],
				['selling\Customer::lastName.empty'],
			],
			$this->amap => [
				['selling\Customer::lastName.check'],
				['selling\Customer::firstName.check'],
				[],
				[],
				[],
				['selling\Customer::lastName.empty'],
			],
		];

		foreach([$this->structureFirst, $this->amap] as $structure) {

			$expected = $expectedByStructure[$structure];

			$eStructure = $this->getStructure($structure);

			$this->assertTrue($this->uploadCustomers($eStructure, $content), 'le tableur se téléverse ('.$structure.')');

			$data = \selling\CsvLib::getCustomers($eStructure);
			\selling\CsvLib::resetCustomers($eStructure);

			$this->assertEquals($expected, array_map(fn(array $customer) => array_values($customer['errors']), $data['import']), 'chaque erreur est rattachée à sa ligne ('.$structure.')');

			$texts = array_merge(...array_map(fn(array $customer) => new \selling\CsvUi()->getCustomerErrors($eStructure, $customer), $data['import']));

			$this->assertEquals($data['errorsCount'], count($texts), 'l\'aperçu compte autant d\'erreurs que de textes ('.$structure.')');
			$this->assertEquals([], array_filter($texts, fn(string $text) => $text === ''), 'aucune erreur n\'a un texte vide ('.$structure.')');

		}

		$errors = [];

		foreach(['invoice', 'delivery'] as $type) {
			foreach(['Street1', 'Street2', 'Postcode', 'City'] as $part) {
				$errors[] = 'selling\Customer::'.$type.$part.'.check';
			}
		}

		foreach([$this->structureFirst => FALSE, $this->amap => TRUE] as $structure => $isAmap) {
			$texts = new \selling\CsvUi()->getCustomerErrors($this->getStructure($structure), ['errors' => $errors, 'warnings' => [], 'type' => NULL]);
			$this->assertEquals([], array_keys(array_filter($texts, fn(string $text) => $text === '')), 'chaque partie d\'adresse trop longue a son texte ('.($isAmap ? 'AMAP' : 'ferme').')');
		}

		$this->assertEquals([], array_values(array_filter($errors, fn(string $error) => \util\TextUi::error($error) !== '')), 'Alert.u.php ne leur donne pas de texte : le formulaire du client le répéterait sous une partie manquante, déjà dite par xxxAddress.empty');

	}

	/**
	 * Le fichier de clients qu'un producteur exporte, importé dans une AMAP : la colonne des groupes est
	 * ignorée, la ligne d'un professionnel écartée sans erreur, et une ligne sans adresse e-mail écartée
	 * quand un adhérent, actif ou retiré, porte déjà son prénom et son nom, sans la casse ni les accents.
	 * De deux lignes sans adresse au même nom, la seconde est écartée de la même façon ; une ligne avec
	 * adresse au même nom reste importée, et deux lignes sans prénom ni nom ne se rapprochent pas. Le même
	 * fichier dans une structure productrice garde son comportement : groupe inconnu refusé, professionnels
	 * lus, aucune ligne écartée, pas même la seconde au même nom.
	 */
	public function testImportAmapIgnoresGroupsAndPros(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureFarm = $this->getStructure($this->structureFirst);

		$this->createCustomer($eStructureAmap, 'Élodie', 'zzL3Connue');
		$this->retire($this->createCustomer($eStructureAmap, 'Rémi', 'zzL3Retire'));
		$this->createCustomer($eStructureFarm, 'Élodie', 'zzL3Connue');

		$content = "type,private_first_name,private_last_name,pro_commercial_name,pro_legal_name,email,groups,delivery_country\n".
			"Particulier,Zoé,zzL3Import,,,zztest.l3.zoe@example.org,Paniers du jeudi,France\n".
			"Professionnel,,,zzL3 Primeurs,zzL3 SARL,,,France\n".
			"Professionnel,,,,,,,France\n".
			"Particulier,ELODIE,ZZL3CONNUE,,,,,France\n".
			"Particulier,Remi,zzL3Retire,,,,,France\n".
			"Particulier,Yves,zzL3Double,,,,,France\n".
			"Particulier,YVÈS,zzl3double,,,,,France\n".
			"Particulier,Yves,zzL3Double,,,zztest.l3.yves@example.org,,France\n";

		$this->assertTrue($this->uploadCustomers($eStructureAmap, $content), 'le tableur se téléverse dans l\'AMAP');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);

		$this->assertEquals(0, $data['errorsCount'], 'aucune ligne ne bloque le tableur ('.implode(', ', array_merge(...array_column($data['import'], 'errors'))).')');
		$this->assertEquals([[], ['proExcluded'], ['proExcluded'], ['nameExisting'], ['nameExisting'], [], ['nameExisting'], []], array_column($data['import'], 'warnings'), 'une ligne n\'a pas son sort : professionnels, noms d\'adhérents et seconde ligne sans adresse au même nom écartés, ligne avec adresse gardée');
		$this->assertEquals([FALSE, TRUE, TRUE, TRUE, TRUE, FALSE, TRUE, FALSE], array_map(fn(array $customer) => $customer['eCustomer']->empty(), $data['import']), 'une ligne écartée n\'a rien à écrire');
		$this->assertEquals([3, 1], [$data['customersCount'], $data['withoutEmail']], 'l\'aperçu ne compte ni les lignes écartées ni leur adresse manquante');
		$this->assertTrue($data['groupsIgnored'], 'l\'aperçu sait que la colonne des groupes est ignorée');
		$this->assertEquals([], $data['errorsGlobal']['groups'], 'aucun groupe n\'est refusé');
		$this->assertEquals(['zzL3 Primeurs'], $data['infoGlobal']['pros'], 'le professionnel nommé est cité');
		$this->assertEquals(['ELODIE ZZL3CONNUE', 'Remi zzL3Retire', 'YVÈS zzl3double'], $data['infoGlobal']['names'], 'les noms écartés sont cités comme le fichier les écrit');

		$this->assertTrue(\selling\CsvLib::importCustomers($eStructureAmap, $data['import']), 'l\'import passe');

		$this->assertEquals(
			[1, 1, 1, 1, 0],
			[
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('zzL3Connue')->count(),
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('zzL3Retire')->count(),
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('zzL3Double')->whereEmail(NULL)->count(),
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereLastName('zzL3Double')->whereEmail('zztest.l3.yves@example.org')->count(),
				\selling\Customer::model()->whereStructure($eStructureAmap)->whereCommercialName('zzL3 Primeurs')->count(),
			],
			'aucun adhérent n\'est créé une seconde fois, aucun professionnel n\'entre'
		);
		$this->assertEquals([], \selling\Customer::model()->select('groups')->whereStructure($eStructureAmap)->whereEmail('zztest.l3.zoe@example.org')->get()['groups'], 'l\'adhérent importé n\'a aucun groupe');

		$this->assertTrue($this->uploadCustomers($eStructureFarm, $content), 'le même tableur se téléverse dans la structure productrice');

		$data = \selling\CsvLib::getCustomers($eStructureFarm);
		\selling\CsvLib::resetCustomers($eStructureFarm);

		$this->assertTrue(in_array('groupError', $data['import'][0]['errors']), 'le groupe inconnu y reste refusé');
		$this->assertEquals([\selling\Customer::PRO, FALSE], [$data['import'][1]['customerType'], $data['import'][1]['eCustomer']->empty()], 'le professionnel y est lu');
		$this->assertTrue(in_array('selling\Customer::commercialName.empty', $data['import'][2]['errors']), 'le professionnel sans nom y reste refusé');
		$this->assertEquals([[], [], [], [], [], [], [], []], array_column($data['import'], 'warnings'), 'aucune ligne n\'y est écartée, pas même celle d\'un client au même nom ni la seconde au même nom');
		$this->assertEquals([FALSE, [], []], [$data['groupsIgnored'], $data['infoGlobal']['pros'], $data['infoGlobal']['names']], 'ni colonne ignorée ni ligne citée');

		// Deux lignes sans prénom ni nom sont refusées chacune pour ce nom manquant, pas rapprochées l'une de l'autre.
		$this->assertTrue($this->uploadCustomers($eStructureAmap, "type,private_first_name,private_last_name,email,delivery_country\nParticulier,,,,France\nParticulier,,,,France\n"), 'le tableur sans noms se téléverse dans l\'AMAP');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);
		\selling\CsvLib::resetCustomers($eStructureAmap);

		$this->assertEquals([[], []], array_column($data['import'], 'warnings'), 'une ligne sans prénom ni nom écarte la suivante comme le même adhérent');

	}

	/**
	 * Téléverse un tableur comme le formulaire d'import, depuis un fichier temporaire.
	 */
	private function uploadCustomers(\structure\Structure $eStructure, string $content): bool {

		$file = tempnam(sys_get_temp_dir(), 'amap-csv-');
		file_put_contents($file, $content);

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		try {
			return \selling\CsvLib::uploadCustomers($eStructure);
		} finally {
			unset($_FILES['csv']);
			unlink($file);
		}

	}

	/**
	 * Joue une route comme `Page::build()` puis `Page::doRun()` : le fichier de page est inclus, la
	 * route retrouvée par son nom et sa méthode, sa closure appelée avec les entrées posées dans les
	 * superglobales. Rend l'action levée, que le test lit sans l'exécuter.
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

	/** Le message du refus que `build()` lève sur le nom d'un particulier de cette structure, NULL sans refus. */
	private function getNameRefusal(int $structure, \user\User $eUser, array $input, string $failName): ?string {

		$fw = new \FailWatch();

		new \selling\Customer([
			'structure' => $this->getStructure($structure),
			'user' => $eUser,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL
		])->build(['firstName', 'lastName'], $input, new \PropertyList($eUser->empty() ? 'create' : 'update'));

		return $this->getFailMessage($fw, $failName);

	}

	/** Le message que la chaîne d'erreur affiche pour ce refus, NULL s'il n'a pas été levé. */
	private function getFailMessage(\FailWatch $fw, string $failName): ?string {

		foreach($fw->format() as [$name, $message]) {

			if($name === $failName) {
				return $message;
			}

		}

		return NULL;

	}

	/** Ce que l'action emporte, message ou adresse, lu sans l'exécuter. */
	private function getActionProperty(\Throwable $action, string $property): string {
		return (string)new \ReflectionProperty($action, $property)->getValue($action);
	}

	private function getWrong(\Throwable $action): string {

		if($action instanceof \NotAction === FALSE) {
			return '';
		}

		return (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action);

	}

	/** Le formulaire « Ajouter un adhérent », construit comme `doCreate`. */
	private function buildCustomer(\structure\Structure $eStructure, string $firstName, string $lastName, ?string $email, \user\User $eUser = new \user\User()): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => $eUser
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => $email ?? '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' '.$lastName.' refusé : '.json_encode($fw->get())));

		return $eCustomer;

	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName, string $lastName, ?string $email = NULL, \user\User $eUser = new \user\User()): \selling\Customer {

		$eCustomer = $this->buildCustomer($eStructure, $firstName, $lastName, $email, $eUser);

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eCustomer) {

			\selling\CustomerLib::create($eCustomer);

			return $this->getCustomer($eCustomer['id']);

		});

	}

	private function retire(\selling\Customer $eCustomer): void {

		$eCustomer['status'] = \selling\Customer::INACTIVE;

		// La fiche est une ligne de sa structure, qui l'écrit
		$this->inStructure($eCustomer['structure'], fn() => \selling\CustomerLib::update($eCustomer, ['status']));

	}

	private function joinAmap(int $user, string $role): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, $role),
			'status' => \structure\Member::IN
		]));

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

	private function getCustomer(int $id): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($id)
			->get();

	}

	private function getCustomerByEmail(int $structure, string $email): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($structure)
			->whereEmail($email)
			->get();

	}

	/** Les adresses des invitations de la structure qui répondent à `$email`, telles qu'enregistrées : `whereEmail()` ne voit pas la casse. */
	private function getInviteEmails(int $structure, string $email): array {

		return \structure\Invite::model()
			->select('email')
			->whereStructure($structure)
			->whereEmail($email)
			->getColumn('email');

	}

	private function countInvites(\selling\Customer $eCustomer): int {

		return \selling\CustomerInvite::model()
			->whereCustomer($eCustomer)
			->count();

	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

}
?>
