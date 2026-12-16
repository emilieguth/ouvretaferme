<?php
namespace amap;

/**
 * « Ajouter depuis mes clients » : le bureau d'une AMAP ajoute comme adhérents des clients
 * particuliers d'une structure productrice qu'il administre aussi (`customerLink:create`, `weigh`,
 * `doCreate`), et chaque adhérent ajouté garde sa fiche d'origine chez cette structure.
 *
 * Ce qui s'y prouve :
 * 1. les structures proposées sont celles que le connecté administre et qui livrent l'AMAP, par nom ;
 *    une ligne de producteur archivée ne livre pas ; le lien ne s'ouvre qu'avec un particulier à
 *    ajouter, dans le tableau de bord comme dans le panneau « Ajouter un adhérent » ; une seule
 *    structure qui livre ouvre droit sa liste, deux le choix, aucune rien ; la liste n'a aucune case
 *    cochée à l'ouverture ;
 * 2. chaque fiche de la structure porte sa raison d'être écartée : professionnel, point de vente,
 *    sans nom, téléphone, adresse ou nom que `build()` refuserait, déjà adhérent ou ancien adhérent
 *    (par l'adresse sans la casse, par le compte, ou sans adresse par le prénom et le nom sans les
 *    accents), et même adresse qu'une fiche déjà retenue, ou sans adresse même prénom et même nom ; une
 *    fiche retirée ou fusionnée n'est pas listée ;
 * 3. l'ajout crée un adhérent par fiche cochée, avec ses coordonnées et sans invitation, et le
 *    relie à elle ; un identifiant hors des candidats ou aucune case refusent tout, sans rien écrire,
 *    et un second envoi de la même sélection ne crée rien, l'ajout attendant le verrou de l'AMAP ;
 * 4. la route refuse une structure que le connecté n'administre pas, ou qu'il administre sans
 *    qu'elle livre l'AMAP, sans rien écrire, le membre de l'AMAP qui n'en est pas administrateur, et
 *    « Continuer » sans structure cochée ;
 * 5. la souscription trouve la fiche d'origine d'un adhérent sans compte ni adresse, et retombe sur
 *    ses autres voies quand cette fiche n'est plus active ;
 * 6. la fusion déplace le lien des deux côtés, et en supprime un qui ferait doublon.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, dont le producteur fictif devient administrateur dans
 * la transaction de chaque méthode ; il administre déjà les deux structures productrices semées, qui
 * ne livrent l'AMAP qu'une fois rattachées par `link()`.
 * Les fiches sont posées dans la même transaction, en `example.org`.
 *
 * Lancement : dev/test package=amap file=CustomerLink
 */
class CustomerLinkTest extends AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \selling\Customer::model();
	}

	public function testStructuresAdministered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');
		$this->connect($this->userProducer);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertEquals([], $this->ids(CustomerLinkLib::getStructures($eStructureAmap, $this->getUser($this->userProducer))), 'aucune ne livre l\'AMAP : aucune n\'est proposée');

		// Un particulier chez une structure qui ne livre pas : pas de lien.
		$this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org');

		CustomerLinkLib::fillAddable($eStructureAmap, $this->getUser($this->userProducer));
		$this->assertFalse($eStructureAmap['addFromProducer'], 'un particulier chez une structure qui ne livre pas l\'AMAP n\'ouvre pas le lien');

		$this->link($this->structureSecond);
		$this->connect($this->userProducer);

		$this->assertEquals([$this->structureSecond], $this->ids(CustomerLinkLib::getStructures($eStructureAmap, $this->getUser($this->userProducer))), 'seule celle qui livre l\'AMAP est proposée');

		CustomerLinkLib::fillAddable($eStructureAmap, $this->getUser($this->userProducer));
		$this->assertFalse($eStructureAmap['addFromProducer'], 'sans particulier actif chez celle qui livre, pas de lien');

		$this->link($this->structureFirst);
		$this->connect($this->userProducer);

		$this->assertEquals([$this->structureFirst, $this->structureSecond], $this->ids(CustomerLinkLib::getStructures($eStructureAmap, $this->getUser($this->userProducer))), 'les deux livrent : les deux par nom');

		CustomerLinkLib::fillAddable($eStructureAmap, $this->getUser($this->userProducer));
		$this->assertTrue($eStructureAmap['addFromProducer'], 'un particulier actif chez une structure qui livre ouvre le lien');

		$this->archive($this->structureFirst);
		$this->connect($this->userProducer);

		$this->assertEquals([$this->structureSecond], $this->ids(CustomerLinkLib::getStructures($eStructureAmap, $this->getUser($this->userProducer))), 'une ligne de producteur archivée ne livre pas');

		$this->assertEquals([], $this->ids(CustomerLinkLib::getStructures($eStructureAmap, $this->getUser($this->userEmployee))), 'un compte qui n\'administre aucune structure n\'en a aucune');

		$this->connect($this->userEmployee);

		CustomerLinkLib::fillAddable($eStructureAmap, $this->getUser($this->userEmployee));
		$this->assertFalse($eStructureAmap['addFromProducer'], 'qui n\'administre pas l\'AMAP n\'a pas le bouton');

	}

	public function testCandidatesCarryTheirReason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		// Les adhérents de l'AMAP, actifs et retirés.
		$this->createSource($this->amap, 'Bérénice', 'Zztest', 'berenice.zztest@example.org');
		$this->createSource($this->amap, 'Éloïse', 'Bérard-Zztest', NULL);
		$this->retire($this->createSource($this->amap, 'Rémi', 'Zztest', 'remi.zztest@example.org'));
		$this->createSource($this->amap, 'Ulysse', 'Zztest', 'autre.ulysse.zztest@example.org', $this->getUser($this->userEmployee));

		$expected = [
			$this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org')['id'] => NULL,
			$this->createSource($this->structureFirst, 'Anouk', 'Zztest-Bis', 'ANOUK.zztest@example.org')['id'] => CustomerLinkLib::DUPLICATE,
			$this->createSource($this->structureFirst, 'Sans', 'Adresse-Zztest', NULL)['id'] => NULL,
			$this->createSource($this->structureFirst, 'Hugo', 'Doublon-Zztest', NULL)['id'] => NULL,
			$this->createSource($this->structureFirst, 'hûgo', 'DOUBLON-ZZTEST', NULL)['id'] => CustomerLinkLib::NAME_DUPLICATE,
			$this->createSource($this->structureFirst, 'Hugo', 'Doublon-Zztest', 'hugo.doublon.zztest@example.org')['id'] => NULL,
			$this->createSource($this->structureFirst, 'Bérénice', 'Autre-Zztest', 'Berenice.Zztest@example.org')['id'] => CustomerLinkLib::MEMBER,
			$this->createSource($this->structureFirst, 'eloise', 'berard-zztest', NULL)['id'] => CustomerLinkLib::MEMBER,
			$this->createSource($this->structureFirst, 'Rémi', 'Zztest', 'remi.zztest@example.org')['id'] => CustomerLinkLib::RETIRED,
			$this->createSource($this->structureFirst, 'Ulysse', 'Zztest', 'ulysse.zztest@example.org', $this->getUser($this->userEmployee))['id'] => CustomerLinkLib::MEMBER,
			$this->createSource($this->structureFirst, 'Téléphone', 'Zztest', 'tel.zztest@example.org', phone: '06.12.34.56.78')['id'] => CustomerLinkLib::PHONE,
			$this->createSource($this->structureFirst, 'Adresse', 'Zztest', 'adresse.zztest@example')['id'] => CustomerLinkLib::EMAIL,
			$this->createSource($this->structureFirst, 'Long', str_repeat('Zztest', 6), NULL)['id'] => CustomerLinkLib::NAME_FORMAT,
			$this->createSource($this->structureFirst, 'Pro', 'Zztest', 'pro.zztest@example.org', type: \selling\Customer::PRO)['id'] => CustomerLinkLib::PRO,
			$this->createSource($this->structureFirst, 'Marché', 'Zztest', NULL, destination: \selling\Customer::COLLECTIVE)['id'] => CustomerLinkLib::COLLECTIVE,
			$this->createSource($this->structureFirst, NULL, NULL, 'sans.nom.zztest@example.org')['id'] => CustomerLinkLib::NAME
		];

		$this->retire($this->createSource($this->structureFirst, 'Retiré', 'Zztest', 'retire.zztest@example.org'));

		$cCustomer = CustomerLinkLib::getCandidates($eStructureFirst, CustomerLinkLib::getMembers($eStructureAmap));

		$reasons = [];

		foreach($cCustomer as $eCustomer) {
			$reasons[$eCustomer['id']] = $eCustomer['reason'];
		}

		ksort($expected);
		ksort($reasons);

		$this->assertEquals($expected, $reasons, 'chaque fiche active porte sa raison, la fiche retirée n\'est pas listée');

	}

	public function testCreateLinksWithoutInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$this->link($this->structureFirst);

		$eCustomerFirst = $this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org', phone: '06 12 34 56 78');
		$eCustomerSecond = $this->createSource($this->structureFirst, 'Sans', 'Adresse-Zztest', NULL);
		$eCustomerMember = $this->createSource($this->structureFirst, 'Pro', 'Zztest', 'pro.zztest@example.org', type: \selling\Customer::PRO);

		$this->connect($this->userProducer);

		$invites = $this->countInvites();

		$this->assertEquals(
			[\FailAction::class, 'CustomerLink::customers.check'],
			$this->executePage('amap/customerLink:doCreate', ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => [$eCustomerFirst['id'], $eCustomerMember['id']]]),
			'une fiche écartée refuse tout l\'ajout'
		);

		$this->assertEquals(
			[\FailAction::class, 'CustomerLink::customers.empty'],
			$this->executePage('amap/customerLink:doCreate', ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => []]),
			'sans case cochée, rien'
		);

		$this->assertEquals(0, CustomerLink::model()->whereProducer($this->structureFirst)->count(), 'un refus n\'écrit aucun lien');

		$this->assertEquals(
			[\ReloadAction::class, 'CustomerLink::created', NULL],
			$this->actionOutcome('amap/customerLink:doCreate', ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => [$eCustomerFirst['id'], $eCustomerSecond['id']]])
		);

		$cCustomerLink = CustomerLink::model()
			->select(['customer' => ['structure', 'firstName', 'lastName', 'email', 'phone', 'user', 'status', 'type'], 'producer', 'customerProducer', 'createdBy'])
			->whereProducer($this->structureFirst)
			->sort(['customerProducer' => SORT_ASC])
			->getCollection();

		$this->assertEquals([$eCustomerFirst['id'], $eCustomerSecond['id']], array_values($cCustomerLink->getColumnCollection('customerProducer')->getIds()), 'un lien par fiche cochée');

		$eCustomerLink = $cCustomerLink->first();

		$this->assertEquals(
			[$this->amap, 'Anouk', 'Zztest', 'anouk.zztest@example.org', '06 12 34 56 78', TRUE, \selling\Customer::ACTIVE, \selling\Customer::PRIVATE, $this->userProducer],
			[$eCustomerLink['customer']['structure']['id'], $eCustomerLink['customer']['firstName'], $eCustomerLink['customer']['lastName'], $eCustomerLink['customer']['email'], $eCustomerLink['customer']['phone'], $eCustomerLink['customer']['user']->empty(), $eCustomerLink['customer']['status'], $eCustomerLink['customer']['type'], $eCustomerLink['createdBy']['id']],
			'l\'adhérent reprend les coordonnées de sa fiche, sans compte'
		);

		$this->assertEquals($invites, $this->countInvites(), 'aucune invitation ne part');

		$this->assertEquals(
			[\FailAction::class, 'CustomerLink::customers.check'],
			$this->executePage('amap/customerLink:doCreate', ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => [$eCustomerFirst['id']]]),
			'une fiche déjà ajoutée est écartée, son identifiant reposté est refusé'
		);

	}

	/**
	 * Deux envois de la même sélection, un double clic : le second relit les ajoutables sous le verrou
	 * de l'AMAP, trouve les fiches devenues adhérents et ne crée rien. Les fiches sont sans adresse,
	 * pour que l'adresse en double de `build()` ne refuse pas à la place de la relecture. Rejoués l'un
	 * après l'autre : l'attente du second sur le verrou ne se rejoue pas dans un seul processus.
	 */
	public function testSecondSendCreatesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$this->link($this->structureFirst);

		$eCustomerFirst = $this->createSource($this->structureFirst, 'Double', 'Clic-Zztest', NULL);
		$eCustomerSecond = $this->createSource($this->structureFirst, 'Second', 'Clic-Zztest', NULL);

		$this->connect($this->userProducer);

		$input = ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => [$eCustomerFirst['id'], $eCustomerSecond['id']]];

		$this->assertEquals([\ReloadAction::class, 'CustomerLink::created', NULL], $this->actionOutcome('amap/customerLink:doCreate', $input));

		$this->assertEquals(
			[\FailAction::class, 'CustomerLink::customers.check'],
			$this->executePage('amap/customerLink:doCreate', $input),
			'le second envoi est refusé'
		);

		$this->assertEquals(2, \selling\Customer::model()->whereStructure($this->amap)->whereLastName('Clic-Zztest')->count(), 'un seul adhérent par fiche cochée');
		$this->assertEquals(2, CustomerLink::model()->whereProducer($this->structureFirst)->count(), 'un seul lien par fiche cochée');

	}

	/**
	 * L'ajout attend le verrou de l'AMAP qu'un autre geste tient, avant de relire les ajoutables : c'est
	 * cette attente qui fait voir au second envoi ce que le premier a validé. Éprouvé par une course
	 * réelle (`assertWaitsForTheLock()`), le verrou tenu par un processus à part sur l'AMAP semée.
	 */
	public function testCreateWaitsForTheAmapLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$eCustomer = $this->createSource($this->structureFirst, 'Course', 'Verrou-Zztest', NULL);

		$this->assertWaitsForTheLock(
			'\\amap\\DistributionLib::lockAmap(new \\structure\\Structure([\'id\' => '.$this->amap.']));',
			fn() => CustomerLinkLib::createCollection($this->getStructure($this->amap), $this->getStructure($this->structureFirst), [$eCustomer['id']]),
			'l\'ajout n\'attend pas le verrou de l\'AMAP'
		);

		$this->assertEquals(1, CustomerLink::model()->whereCustomerProducer($eCustomer)->count(), 'témoin : l\'ajout écrit son lien après l\'attente');

	}

	/**
	 * Le panneau selon ce que livrent les structures du bureau : aucune, il est refusé et le lien
	 * fermé, jusque dans « Ajouter un adhérent » ; une, il ouvre sa liste sans rien cocher ; deux, il
	 * demande laquelle.
	 */
	public function testPanelFollowsDeliveringStructures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org');
		$this->createSource($this->structureFirst, 'Sans', 'Adresse-Zztest', NULL);
		$this->createSource($this->structureSecond, 'Basile', 'Zztest', 'basile.zztest@example.org');

		$this->connect($this->userProducer);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:create', ['structure' => $this->amap], 'GET')[0], 'aucune structure ne livre : le panneau est refusé');
		$this->assertFalse($this->readCreateAddable(), 'aucune structure ne livre : « Ajouter un adhérent » ne propose pas le lien');

		$this->link($this->structureFirst);
		$this->connect($this->userProducer);

		$this->assertTrue($this->readCreateAddable(), 'une structure livre et porte un particulier : « Ajouter un adhérent » propose le lien');

		$data = $this->openPanel(['structure' => $this->amap]);

		$this->assertEquals($this->structureFirst, $data->eStructureProducer['id'] ?? NULL, 'une seule structure livre : le panneau ouvre sa liste sans demander laquelle');

		// Ce que la liste coche à l'ouverture part au POST : aucune case ne l'est.
		$xpath = new \DOMXPath($this->loadHtml(new CustomerLinkUi()->create($data->eStructure, $data->eStructureProducer, $data->cStructure->count(), $data->cCustomer, $data->cCustomerGroup, $data->eConfiguration, $data->households)->body));

		$this->assertEquals(2, $xpath->query('//input[@name="customers[]"]')->length, 'témoin : les deux particuliers ont leur case');
		$this->assertEquals(0, $xpath->query('//input[@name="customers[]"][@checked]')->length, 'aucune case n\'est cochée à l\'ouverture');

		$this->link($this->structureSecond);
		$this->connect($this->userProducer);

		$data = $this->openPanel(['structure' => $this->amap]);

		$this->assertTrue($data->eStructureProducer->empty(), 'deux structures livrent : le panneau demande laquelle');
		$this->assertEquals([$this->structureFirst, $this->structureSecond], $this->ids($data->cStructure));

	}

	/**
	 * Une structure que le connecté administre, mais qui ne livre pas l'AMAP, est refusée au POST comme
	 * celle qu'il n'administre pas, à la pesée comme à l'ajout, sans rien écrire. Une ligne de producteur
	 * archivée ne livre pas.
	 */
	public function testNotDeliveringStructureRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$eCustomer = $this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org');

		$this->link($this->structureSecond);
		$this->connect($this->userProducer);

		$input = ['structure' => $this->amap, 'producer' => $this->structureFirst, 'customers' => [$eCustomer['id']]];

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:doCreate', $input)[0], 'une structure administrée qui ne livre pas l\'AMAP est refusée');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:weigh', $input)[0], 'la pesée aussi');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:create', ['structure' => $this->amap, 'producer' => $this->structureFirst], 'GET')[0], 'le panneau aussi');

		$this->link($this->structureFirst);
		$this->archive($this->structureFirst);
		$this->connect($this->userProducer);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:doCreate', $input)[0], 'une structure dont la ligne de producteur est archivée est refusée');

		$this->assertEquals(0, CustomerLink::model()->whereProducer($this->structureFirst)->count(), 'aucun lien écrit');
		$this->assertEquals(0, \selling\Customer::model()->whereStructure($this->amap)->whereEmail('anouk.zztest@example.org')->count(), 'aucun adhérent écrit');

	}

	public function testRouteGuards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createSource($this->producer, 'Anouk', 'Zztest', 'anouk.zztest@example.org');

		$this->joinAmap($this->userProducer, 'admin');
		$this->connect($this->userProducer);

		$input = ['structure' => $this->amap, 'producer' => $this->producer, 'customers' => [$eCustomer['id']]];

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:doCreate', $input)[0], 'une structure que le connecté n\'administre pas est refusée');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:weigh', $input)[0], 'la pesée aussi');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customerLink:create', ['structure' => $this->amap, 'producer' => $this->producer], 'GET')[0], 'le panneau aussi');

		$this->link($this->structureFirst);
		$this->link($this->structureSecond);
		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/customerLink:create', ['structure' => $this->amap], 'GET'), 'deux structures qui livrent, le panneau demande laquelle');
		$this->assertEquals([\FailAction::class, 'amap\CustomerLink::producer.check'], $this->executePage('amap/customerLink:create', ['structure' => $this->amap, 'choose' => 1], 'GET'), '« Continuer » sans structure cochée est refusé');

		$this->joinAmap($this->userEmployee, 'producer');
		$this->connect($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage('amap/customerLink:create', ['structure' => $this->amap], 'GET'), 'un membre qui n\'administre pas l\'AMAP est refusé');

		$this->assertEquals(0, CustomerLink::model()->whereCustomerProducer($eCustomer)->count());

	}

	public function testProducerOutsideTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->link($this->structureFirst);
		$this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org');

		$this->joinAmap($this->userProducer, 'producer');
		$this->connect($this->userProducer);

		$eStructureAmap = $this->getStructure($this->amap);

		CustomerLinkLib::fillAddable($eStructureAmap, $this->getUser($this->userProducer));

		$this->assertFalse($eStructureAmap['addFromProducer'], 'un producteur de l\'AMAP hors du bureau n\'a pas le bouton, ses clients ont pourtant de quoi être ajoutés');
		$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage('amap/customerLink:create', ['structure' => $this->amap, 'producer' => $this->structureFirst], 'GET'), 'ni le panneau');

	}

	public function testSubscriptionFindsTheLinkedCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		// Deux fiches sans adresse, au même nom : seule celle qui est cochée est la fiche d'origine. La
		// seconde n'est pas candidate (`CustomerLinkLib::NAME_DUPLICATE`), la première se coche.
		$eCustomerSource = $this->createSource($this->structureFirst, 'Sans', 'Adresse-Zztest', NULL);
		$this->createSource($this->structureFirst, 'Sans', 'Adresse-Zztest', NULL);

		$this->connect($this->userProducer);

		CustomerLinkLib::createCollection($this->getStructure($this->amap), $this->getStructure($this->structureFirst), [$eCustomerSource['id']]);

		$eCustomerMember = $this->getLinked($eCustomerSource);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		$this->assertTrue(SubscriptionLib::getCustomerProducer($eCustomerMember, $eStructureFirst)->is($eCustomerSource), 'la souscription trouve la fiche d\'origine');
		$this->assertTrue(SubscriptionLib::getCustomerProducer($eCustomerMember, $this->getStructure($this->structureSecond))->empty(), 'et rien chez une autre structure');

		$this->retire($eCustomerSource);

		$this->assertTrue(CustomerLinkLib::getByCustomerAndProducer($eCustomerMember, $eStructureFirst)->empty(), 'une fiche d\'origine retirée n\'est plus rendue');

	}

	public function testLinkedCustomerKeepsItsAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$eCustomerSource = $this->createSource($this->structureFirst, 'Compte', 'Zztest', 'compte.zztest@example.org', new \user\User(['id' => $this->userEmployee]));

		$this->connect($this->userProducer);

		CustomerLinkLib::createCollection($this->getStructure($this->amap), $this->getStructure($this->structureFirst), [$eCustomerSource['id']]);

		$eCustomerMember = $this->getLinked($eCustomerSource);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		// L'adhérent ouvre un autre compte que celui de la fiche d'origine : écrit sans build(), aucun écran ne
		// pose `user`, qui vient de l'invitation acceptée.
		\selling\Customer::model()->update($eCustomerMember, ['user' => $this->userProducer]);
		$eCustomerMember = $this->getCustomer($eCustomerMember['id']);

		$this->assertTrue(CustomerLinkLib::getByCustomerAndProducer($eCustomerMember, $eStructureFirst)->empty(), 'une fiche d\'origine au compte d\'un autre n\'est pas rendue');
		$this->assertFalse(SubscriptionLib::getCustomerProducer($eCustomerMember, $eStructureFirst)->is($eCustomerSource), 'ni à la souscription');

		\selling\Customer::model()->update($eCustomerMember, ['user' => $this->userEmployee]);
		$eCustomerMember = $this->getCustomer($eCustomerMember['id']);

		$this->assertTrue(CustomerLinkLib::getByCustomerAndProducer($eCustomerMember, $eStructureFirst)->is($eCustomerSource), 'au même compte, elle l\'est');

	}

	public function testMergeMovesTheLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->joinAmap($this->userProducer, 'admin');

		$eCustomerSource = $this->createSource($this->structureFirst, 'Anouk', 'Zztest', 'anouk.zztest@example.org');
		$eCustomerSourceKept = $this->createSource($this->structureFirst, 'Anouk', 'Zztest-Bis', NULL);
		$eCustomerSecond = $this->createSource($this->structureSecond, 'Anouk', 'Zztest', 'anouk.zztest@example.org');

		$this->connect($this->userProducer);

		CustomerLinkLib::createCollection($this->getStructure($this->amap), $this->getStructure($this->structureFirst), [$eCustomerSource['id']]);

		$eCustomerMember = $this->getLinked($eCustomerSource);

		// Côté producteur, par la fusion du produit : la fiche absorbée cède son lien à la fiche conservée.
		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge($eCustomerSourceKept, $eCustomerSource);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('fusion refusée : '.json_encode($fw->get())));

		$this->assertTrue(CustomerLinkLib::getByCustomerAndProducer($eCustomerMember, $this->getStructure($this->structureFirst))->is($eCustomerSourceKept), 'la fiche conservée chez le producteur devient la fiche d\'origine');

		// Côté AMAP : un second adhérent, relié chez les deux structures, est absorbé par le premier.
		$eCustomerMemberOther = $this->createSource($this->amap, 'Anouk', 'Autre-Zztest', NULL);

		$this->writeLink($eCustomerMemberOther, $this->structureFirst, $eCustomerSource);
		$this->writeLink($eCustomerMemberOther, $this->structureSecond, $eCustomerSecond);

		CustomerLinkLib::updateCustomer($eCustomerMemberOther, $eCustomerMember);

		$links = CustomerLink::model()
			->select(['producer', 'customerProducer'])
			->whereCustomer($eCustomerMember)
			->sort(['producer' => SORT_ASC])
			->getCollection()
			->makeArray(fn(CustomerLink $eCustomerLink) => [$eCustomerLink['producer']['id'], $eCustomerLink['customerProducer']['id']]);

		$this->assertEquals([[$this->structureFirst, $eCustomerSourceKept['id']], [$this->structureSecond, $eCustomerSecond['id']]], $links, 'le lien en doublon chez le même producteur est supprimé, l\'autre passe à la fiche conservée');
		$this->assertEquals(0, CustomerLink::model()->whereCustomer($eCustomerMemberOther)->count(), 'la fiche absorbée ne garde aucun lien');

	}

	/**
	 * Une fiche client de décor, posée sans `build()` : le test éprouve aussi des fiches que le
	 * formulaire refuserait (sans nom, téléphone mal écrit), celles que l'ajout doit écarter.
	 */
	private function createSource(int $structure, ?string $firstName, ?string $lastName, ?string $email, \user\User $eUser = new \user\User(), ?string $phone = NULL, string $type = \selling\Customer::PRIVATE, ?string $destination = NULL): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->getStructure($structure),
			'user' => $eUser,
			'type' => $type,
			'destination' => $destination ?? (($type === \selling\Customer::PRIVATE) ? \selling\Customer::INDIVIDUAL : NULL),
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => $email,
			'phone' => $phone,
			'status' => \selling\Customer::ACTIVE,
			'deliveryCountry' => new \user\Country(['id' => 75]),
			'invoiceCountry' => new \user\Country(['id' => 75])
		]);

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eCustomer['structure'], function() use($eCustomer) {

			\selling\Customer::model()->insert($eCustomer);

			return $this->getCustomer($eCustomer['id']);

		});

	}

	private function retire(\selling\Customer $eCustomer): void {

		$eCustomer['status'] = \selling\Customer::INACTIVE;

		// La fiche est une ligne de sa structure, qui l'écrit
		$this->inStructure($eCustomer['structure'], fn() => \selling\CustomerLib::update($eCustomer, ['status']));

	}

	/** Un lien posé à la main, que seul l'ajout écrit dans le produit : la fusion se prouve sur deux adhérents reliés. */
	private function writeLink(\selling\Customer $eCustomer, int $producer, \selling\Customer $eCustomerProducer): void {

		CustomerLinkLib::create(new CustomerLink([
			'customer' => $eCustomer,
			'producer' => $this->getStructure($producer),
			'customerProducer' => $eCustomerProducer
		]));

	}

	private function getLinked(\selling\Customer $eCustomerProducer): \selling\Customer {

		return $this->getCustomer(CustomerLink::model()
			->whereCustomerProducer($eCustomerProducer)
			->getValue('customer')['id']);

	}

	private function getCustomer(int $id): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($id)
			->get();

	}

	private function countInvites(): int {

		return \structure\Invite::model()
			->whereStructure($this->amap)
			->count();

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

	private function link(int $structure): void {

		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

	}

	/** Ce que lit « Ajouter un adhérent » pour proposer le lien, sur la fiche que son formulaire rend (`CustomerUi::create()`). */
	private function readCreateAddable(): ?bool {

		$action = $this->executePageAction('amap/customer:create', ['structure' => $this->amap], 'GET');

		if($action instanceof \ViewAction === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->e['structure']['addFromProducer'] ?? NULL;

	}

	/** Ce que le panneau prépare à son ouverture. */
	private function openPanel(array $input): \stdClass {

		$action = $this->executePageAction('amap/customerLink:create', $input, 'GET');

		if($action instanceof \ViewAction === FALSE) {
			throw new \Exception('le panneau ne rend pas de vue : '.($action === NULL ? 'aucune action' : $action::class));
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function loadHtml(string $html): \DOMDocument {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

		return $document;

	}

	/** Le producteur cesse de livrer l'AMAP, écrit sans le Lib : le test ne juge que la lecture de `status`. */
	private function archive(int $structure): void {

		Producer::model()
			->whereAmap($this->getStructure($this->amap))
			->whereProducer($this->getStructure($structure))
			->update(['status' => Producer::ARCHIVED]);

	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

}
?>
