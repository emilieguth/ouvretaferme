<?php
namespace selling;

/**
 * Fusionner deux fiches client.
 *
 * Tout se joue en transaction annulée par tearDown() : rien ne persiste, ce qui compte sur une base
 * de dev partagée par plusieurs sessions dont les tests d'API travaillent sur la même structure.
 *
 * Les cas éprouvés sont ceux que la mesure du 2026-09-05 a trouvés dans la base et que la donnée
 * réelle ne couvre pas toute seule : un prix personnalisé sur le même produit des deux côtés
 * (8 paires sur 393), deux comptes utilisateur distincts (11 paires), une fiche à cagnotte, et la
 * composition champ par champ, dont trois chemins levaient une exception que les tests ne voyaient
 * pas parce qu'aucun n'appelait `buildFromChoices()` (relecteur du 2026-09-06).
 *
 * Lancement : dev/test package=selling file=CustomerMerge
 */
class CustomerMergeTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

	}

	public function setUp(): void {

		Customer::model()->beginTransaction();

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		\structure\Structure::setConnected($this->eStructure);

	}

	public function tearDown(): void {
		Customer::model()->rollBack();
	}

	/** UNIQUE(structure, user) : un compte déjà porté par une fiche de la structure ne sert à rien ici. */
	protected function getFreeUsers(int $number): array {

		return \user\User::model()
			->select(['id'])
			->join(Customer::model(), 'm1.id = m2.user AND m2.structure = '.$this->eStructure['id'], 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.status = '.\user\User::model()->format(\user\User::ACTIVE))
			->getColumn('id', 0, $number);

	}

	protected function reload(Customer $e): Customer {

		return Customer::model()
			->select(CustomerMergeLib::getSelection())
			->whereId($e['id'])
			->get();

	}

	protected function createCustomer(array $values = []): Customer {

		$e = new Customer($values + [
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'Fusion',
			'lastName' => 'Test'.uniqid(),
			'invoiceCountry' => $this->eStructure['legalCountry'],
			'deliveryCountry' => $this->eStructure['legalCountry'],
			'user' => new \user\User()
		]);

		CustomerLib::create($e);

		return Customer::model()
			->select(CustomerMergeLib::getSelection())
			->whereId($e['id'])
			->get();

	}

	/**
	 * Le doublon professionnel, que la paire `firstName`/`lastName` ne voyait pas.
	 *
	 * Un professionnel n'a ni prénom ni nom de famille : son identité vit dans `name`, construit
	 * depuis `commercialName` par `CustomerLib::fillName()`. La casse ne doit pas séparer non plus,
	 * la colonne étant en `utf8mb4_general_ci` (cas vu le 2026-09-06 sur deux fiches « Arthur Le
	 * Boulanger » et « Arthur le boulanger » que l'écran déclarait sans ressemblance).
	 */
	public function testCandidatesFindProfessionalNamesake(): void {

		$name = 'Fusion Boulangerie '.uniqid();

		$eCustomerFirst = $this->createCustomer([
			'type' => Customer::PRO,
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => $name,
			'legalName' => $name,
			'email' => 'fusion.pro.first'.uniqid().'@example.org'
		]);

		$eCustomerSecond = $this->createCustomer([
			'type' => Customer::PRO,
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => mb_strtolower($name),
			'legalName' => $name,
			'email' => 'fusion.pro.second'.uniqid().'@example.org'
		]);

		$this->assertEquals(NULL, $eCustomerFirst['firstName'], 'un professionnel n\'a pas de prénom');
		$this->assertEquals($name, $eCustomerFirst['name'], 'son nom vient du nom commercial');

		$cCustomer = CustomerMergeLib::getCandidates($eCustomerFirst);

		// getIds() et non offsetExists() : getCandidates() rend une collection indexée par position,
		// pas par identifiant.
		$this->assertTrue(
			in_array($eCustomerSecond['id'], $cCustomer->getIds()),
			'le doublon professionnel est proposé malgré la casse et deux adresses e-mail différentes'
		);

	}

	public function testMergeMovesHistory(): void {

		$eCustomerKept = $this->createCustomer(['discount' => 25]);
		$eCustomerMerged = $this->createCustomer();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eCustomerMergedAfter = Customer::model()
			->select(['id', 'status', 'mergedTo', 'mergedAt'])
			->whereId($eCustomerMerged)
			->get();

		$this->assertEquals(Customer::INACTIVE, $eCustomerMergedAfter['status'], 'la fiche absorbée devient inactive');
		$this->assertEquals($eCustomerKept['id'], $eCustomerMergedAfter['mergedTo']['id'], 'elle renvoie vers la fiche conservée');
		$this->assertTrue($eCustomerMergedAfter['mergedAt'] !== NULL, 'elle porte la date de fusion');

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'status', 'mergedTo'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals(Customer::ACTIVE, $eCustomerKeptAfter['status'], 'la fiche conservée reste active');
		$this->assertTrue($eCustomerKeptAfter['mergedTo']->empty(), 'la fiche conservée ne renvoie vers personne');

	}

	/** Une fiche déjà absorbée ne se refusionne pas : elle n'a plus d'historique à donner. */
	public function testMergeRefusesMerged(): void {

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eCustomerMergedAfter = Customer::model()
			->select(CustomerMergeLib::getSelection())
			->whereId($eCustomerMerged)
			->get();

		$eCustomerThird = $this->createCustomer();

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerThird, $eCustomerMergedAfter);

		$this->assertTrue($fw->has('Customer::merge.merged'), json_encode($fw->get()));

	}

	public function testMergeRefusesSelf(): void {

		$eCustomer = $this->createCustomer();

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomer, $eCustomer);

		$this->assertTrue($fw->has('Customer::merge.self'), json_encode($fw->get()));

	}

	/**
	 * Deux comptes utilisateur distincts : UNIQUE(structure, user) ne peut pas les tenir tous les
	 * deux, et détacher le perdant lui ferait recréer une fiche vide à sa prochaine connexion.
	 */
	public function testMergeRefusesTwoUsers(): void {

		$users = $this->getFreeUsers(2);

		if(count($users) < 2) {
			$this->assertTrue(TRUE, 'moins de deux comptes libres en base, cas non éprouvable');
			return;
		}

		$eCustomerKept = $this->createCustomer(['user' => new \user\User(['id' => $users[0]])]);
		$eCustomerMerged = $this->createCustomer(['user' => new \user\User(['id' => $users[1]])]);

		$this->assertFalse($eCustomerKept->acceptMergeUser($eCustomerMerged), 'deux comptes distincts sont refusés');

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$this->assertTrue($fw->has('Customer::merge.users'), json_encode($fw->get()));

		$eCustomerMergedAfter = Customer::model()
			->select(['id', 'status'])
			->whereId($eCustomerMerged)
			->get();

		$this->assertEquals(Customer::ACTIVE, $eCustomerMergedAfter['status'], 'un refus ne touche pas la fiche');

	}

	/** Le compte se déplace quand la fiche conservée n'en a pas : c'est le cas de la planche. */
	public function testMergeMovesUser(): void {

		$users = $this->getFreeUsers(1);

		if($users === []) {
			$this->assertTrue(TRUE, 'aucun compte libre en base, cas non éprouvable');
			return;
		}

		$eUser = new \user\User(['id' => $users[0]]);

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer(['user' => $eUser]);

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eCustomerKeptAfter = Customer::model()->select(['id', 'user'])->whereId($eCustomerKept)
			->get();
		$eCustomerMergedAfter = Customer::model()->select(['id', 'user'])->whereId($eCustomerMerged)
			->get();

		$this->assertEquals($eUser['id'], $eCustomerKeptAfter['user']['id'], 'le compte passe sur la fiche conservée');
		$this->assertTrue($eCustomerMergedAfter['user']->empty(), 'il quitte la fiche absorbée');

	}

	/**
	 * UNIQUE(customer, product) : la grille de la fiche conservée l'emporte, celle de l'absorbée
	 * disparaît, et celle qui ne se heurte à rien se déplace.
	 */
	public function testMergeResolvesGridConflict(): void {

		$eProductShared = $this->createProduct('Fusion produit commun');
		$eProductAlone = $this->createProduct('Fusion produit seul');

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		$this->createGrid($eCustomerKept, $eProductShared, 10.0);
		$this->createGrid($eCustomerMerged, $eProductShared, 20.0);
		$this->createGrid($eCustomerMerged, $eProductAlone, 30.0);

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$cGridKept = Grid::model()
			->select(['id', 'product', 'price'])
			->whereCustomer($eCustomerKept)
			->getCollection(index: 'product');

		$this->assertEquals(2, $cGridKept->count(), 'la fiche conservée porte les deux produits');
		$this->assertEquals(10.0, (float)$cGridKept[$eProductShared['id']]['price'], 'son prix l\'emporte sur le produit commun');
		$this->assertEquals(30.0, (float)$cGridKept[$eProductAlone['id']]['price'], 'le prix sans conflit est repris');

		$this->assertEquals(0, Grid::model()->whereCustomer($eCustomerMerged)->count(), 'la fiche absorbée ne porte plus de prix');

	}

	protected function createProduct(string $name): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'name' => $name.' '.uniqid(),
			'unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'kg'),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => (int)array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure)),
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		// Sans build() : il jugerait la saisie du formulaire produit, que le test fixe à des valeurs
		// valides ; le test éprouve ce que la fusion fait des prix posés sur le produit, pas sa création
		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	protected function createGrid(Customer $eCustomer, \product\Product $eProduct, float $price): void {

		$eGrid = new Grid([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'group' => new CustomerGroup(),
			'product' => $eProduct,
			'price' => $price,
			'priceInitial' => NULL
		]);

		GridLib::create($eGrid);

	}

	/**
	 * Une fiche qui porte une cagnotte ne s'absorbe pas : décision de l'utilisateur du 2026-09-06.
	 * La cagnotte de la fiche conservée, elle, ne gêne rien.
	 */
	public function testMergeRefusesWallet(): void {

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		$this->createWallet($eCustomerMerged, 40.0, \payment\Wallet::INITIAL, '2026-01-01 10:00:00');

		$eCustomerMerged = $this->reload($eCustomerMerged);

		$this->assertFalse($eCustomerMerged->acceptMerged(), 'une fiche à cagnotte est refusée');

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$this->assertTrue($fw->has('Customer::merge.wallet'), json_encode($fw->get()));

		$eCustomerMergedAfter = Customer::model()
			->select(['id', 'status', 'wallet'])
			->whereId($eCustomerMerged)
			->get();

		$this->assertEquals(Customer::ACTIVE, $eCustomerMergedAfter['status'], 'un refus ne touche pas la fiche');
		$this->assertEquals(40.0, (float)$eCustomerMergedAfter['wallet'], 'sa cagnotte reste intacte');

	}

	/**
	 * Le cas que `wallet` seul ne sait pas voir.
	 *
	 * Désactiver une cagnotte remet le solde à NULL et laisse ses mouvements en place : une fiche qui
	 * en a porté une redevient alors indiscernable d'une fiche qui n'en a jamais eu. C'est ce que
	 * `usedWallet` retient (décision de l'utilisateur du 2026-09-06).
	 */
	public function testMergeRefusesDisabledWallet(): void {

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		$this->createWallet($eCustomerMerged, 40.0, \payment\Wallet::INITIAL, '2026-01-01 10:00:00');

		Customer::model()->update($eCustomerMerged, ['wallet' => NULL]);

		$eCustomerMerged = $this->reload($eCustomerMerged);

		$this->assertEquals(NULL, $eCustomerMerged['wallet'], 'la cagnotte est bien désactivée');
		$this->assertFalse($eCustomerMerged->acceptMerged(), 'une cagnotte désactivée refuse quand même');

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$this->assertTrue($fw->has('Customer::merge.wallet'), json_encode($fw->get()));

	}

	/** La suppression suit la même règle : les mouvements de cagnotte nomment cette fiche. */
	public function testDeleteRefusesUsedWallet(): void {

		$eCustomer = $this->createCustomer();

		$this->assertTrue($this->reload($eCustomer)->acceptDelete(), 'une fiche sans cagnotte se supprime');

		$this->createWallet($eCustomer, 10.0, \payment\Wallet::INITIAL, '2026-01-01 10:00:00');

		Customer::model()->update($eCustomer, ['wallet' => NULL]);

		$eCustomer = $this->reload($eCustomer);

		$this->assertFalse($eCustomer->acceptDelete(), 'une fiche qui a porté une cagnotte ne se supprime plus');

		$fw = new \FailWatch();

		CustomerLib::delete($eCustomer);

		$this->assertTrue($fw->has('Customer::deletedWallet'), json_encode($fw->get()));

		$this->assertTrue(
			Customer::model()->whereId($eCustomer)->exists(),
			'la fiche est toujours là'
		);

	}

	/**
	 * Ce qui est proposé d'avance ne doit jamais jeter une valeur.
	 *
	 * Le cas qui a motivé la règle : la fiche conservée n'a pas d'adresse, l'absorbée en a une, et
	 * cocher la conservée d'office la perdait sans que personne l'ait demandé.
	 */
	public function testDefaultChoicesKeepTheOnlyValue(): void {

		$eCustomerKept = $this->createCustomer([
			'phone' => '0639980001',
			'invoiceStreet1' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL
		]);

		$eCustomerMerged = $this->createCustomer([
			'phone' => '0639980002',
			'invoiceStreet1' => 'Signalauze',
			'invoicePostcode' => '15320',
			'invoiceCity' => 'Ruynes en Margeride'
		]);

		$eCustomerKept = $this->reload($eCustomerKept);
		$eCustomerMerged = $this->reload($eCustomerMerged);

		$differences = CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerMerged);
		$choices = CustomerMergeLib::getDefaultChoices($eCustomerKept, $eCustomerMerged, $differences);

		$this->assertEquals(
			$eCustomerMerged['id'],
			$choices['invoiceAddress'],
			'la seule adresse des deux est proposée, même portée par la fiche absorbée'
		);

		$this->assertEquals(
			$eCustomerKept['id'],
			$choices['phone'],
			'deux téléphones renseignés : la fiche conservée l\'emporte, le choix est réel'
		);

	}

	/** La cagnotte de la fiche conservée ne bouge pas, elle ne reçoit rien et ne perd rien. */
	public function testMergeKeepsKeptWallet(): void {

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		$this->createWallet($eCustomerKept, 70.0, \payment\Wallet::INITIAL, '2026-01-01 10:00:00');

		$eCustomerKept = $this->reload($eCustomerKept);

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'status', 'wallet', 'mergedTo'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals(70.0, (float)$eCustomerKeptAfter['wallet'], 'la cagnotte de la fiche conservée est intacte');
		$this->assertTrue($eCustomerKeptAfter['mergedTo']->empty(), 'et la fusion a bien eu lieu sur elle');

		$eCustomerMergedAfter = Customer::model()
			->select(['id', 'status'])
			->whereId($eCustomerMerged)
			->get();

		$this->assertEquals(Customer::INACTIVE, $eCustomerMergedAfter['status'], 'la fiche sans cagnotte est absorbée');

	}

	protected function createWallet(Customer $eCustomer, float $amount, string $source, string $createdAt): void {

		$eWallet = new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $this->eStructure,
			'balance' => 0.0,
			'amount' => $amount,
			'source' => $source,
			'createdAt' => $createdAt
		]);

		\payment\Wallet::model()->insert($eWallet);

		// `usedWallet` avec le solde, comme le fait `WalletLib::write()` : une ligne de cagnotte sans
		// cette marque est un état que le produit ne sait pas produire.
		Customer::model()->update($eCustomer, [
			'wallet' => new \Sql('IFNULL(wallet, 0) + '.$amount),
			'usedWallet' => TRUE
		]);

	}

	/**
	 * Les cinq colonnes json qu'aucune clé étrangère ne protège. L'identifiant absorbé y devient
	 * celui de la fiche conservée, et une offre qui portait déjà les deux ne le porte qu'une fois.
	 */
	public function testMergeRewritesRestrictions(): void {

		$eCustomerKept = $this->createCustomer();
		$eCustomerMerged = $this->createCustomer();

		$eCatalog = new \catalog\Catalog([
			'structure' => $this->eStructure,
			'name' => 'Fusion catalogue '.uniqid(),
			'type' => \catalog\Catalog::PRIVATE,
			'availability' => \catalog\Catalog::CUSTOM
		]);

		// Sans build() : il jugerait la saisie du formulaire de catalogue, que le test fixe à des
		// valeurs valides ; le catalogue n'est que le support de l'offre éprouvée
		\catalog\CatalogLib::create($eCatalog);

		$eOffer = new \catalog\Offer([
			'structure' => $this->eStructure,
			'catalog' => $eCatalog,
			'product' => $this->createProduct('Fusion produit en offre'),
			'type' => \catalog\Offer::PRIVATE,
			'price' => 3.0,
			'priceInitial' => NULL,
			'limitCustomers' => [$eCustomerKept['id'], $eCustomerMerged['id']],
			'excludeCustomers' => [$eCustomerMerged['id']]
		]);

		// Sans build() : il refuse une offre à la fois réservée à des clients et fermée à d'autres
		// (`excludeCustomers`, Offer.e.php), que le test pose exprès pour voir la fusion réécrire
		// les deux colonnes json d'un coup
		\catalog\OfferLib::create($eOffer);

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eOfferAfter = \catalog\Offer::model()
			->select(['id', 'limitCustomers', 'excludeCustomers'])
			->whereId($eOffer)
			->get();

		$this->assertEquals([$eCustomerKept['id']], $eOfferAfter['limitCustomers'], 'les deux identifiants n\'en font plus qu\'un');
		$this->assertEquals([$eCustomerKept['id']], $eOfferAfter['excludeCustomers'], 'l\'identifiant absorbé est remplacé');

	}

	/**
	 * L'e-mail pris sur la fiche absorbée. Sans `new \PropertyList('update')`, le callback `email.save`
	 * ne pose pas `oldEmail` et `\mail\ContactLib::synchronizeCustomerEmail()` lève.
	 */
	public function testMergeTakesEmail(): void {

		$eCustomerKept = $this->createCustomer(['email' => 'fusion.gauche'.uniqid().'@example.org']);
		$eCustomerMerged = $this->createCustomer(['email' => 'fusion.droite'.uniqid().'@example.org']);

		$email = $eCustomerMerged['email'];

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged, ['email' => $eCustomerMerged['id']]);

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'email'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals($email, $eCustomerKeptAfter['email'], 'l\'e-mail de la fiche absorbée est repris');

	}

	/**
	 * Le numéro de TVA d'un client d'un autre pays de l'Union.
	 *
	 * `checkVatNumber()` lit alors si le pays est dans l'Union, ce que la colonne `eu` porte et que
	 * la sélection d'un délégué ne charge pas : la fusion refusait le numéro d'un client allemand
	 * (`Undefined array key "eu"` en production le 2026-09-18 sur `selling/customer:doMerge`).
	 */
	public function testMergeTakesVatNumberOfAnotherUnionCountry(): void {

		$eCountryGermany = \user\CountryLib::getById(57);

		$eCustomerKept = $this->createCustomer([
			'type' => Customer::PRO,
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => 'Fusion Deutschland '.uniqid(),
			'invoiceCountry' => $eCountryGermany,
			'deliveryCountry' => $eCountryGermany,
			'vatNumber' => 'DE111111111'
		]);

		$eCustomerMerged = $this->createCustomer([
			'type' => Customer::PRO,
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => 'Fusion Deutschland '.uniqid(),
			'invoiceCountry' => $eCountryGermany,
			'deliveryCountry' => $eCountryGermany,
			'vatNumber' => 'DE222222222'
		]);

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged, ['vatNumber' => $eCustomerMerged['id']]);

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'vatNumber'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals('DE222222222', $eCustomerKeptAfter['vatNumber'], 'un pays de l\'Union accepte le numéro de TVA de la fiche absorbée');

	}

	/**
	 * L'adresse prise sur la fiche absorbée. `\user\User::propertyAddress()` exige les quatre
	 * lignes ensemble : un choix ligne à ligne lèverait « Invalid address build ».
	 */
	public function testMergeTakesAddress(): void {

		$eCustomerKept = $this->createCustomer([
			'invoiceStreet1' => '1 rue de gauche',
			'invoicePostcode' => '63000',
			'invoiceCity' => 'Clermont-Ferrand'
		]);

		$eCustomerMerged = $this->createCustomer([
			'invoiceStreet1' => '2 rue de droite',
			'invoicePostcode' => '63122',
			'invoiceCity' => 'Ceyrat'
		]);

		$differences = CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerMerged);

		$this->assertTrue(in_array('invoiceAddress', $differences), 'l\'adresse est proposée d\'un bloc');
		$this->assertFalse(in_array('invoiceCity', $differences), 'et jamais ligne à ligne');

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged, ['invoiceAddress' => $eCustomerMerged['id']]);

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'invoiceStreet1', 'invoicePostcode', 'invoiceCity'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals('2 rue de droite', $eCustomerKeptAfter['invoiceStreet1'], 'la rue suit');
		$this->assertEquals('63122', $eCustomerKeptAfter['invoicePostcode'], 'le code postal suit');
		$this->assertEquals('Ceyrat', $eCustomerKeptAfter['invoiceCity'], 'la ville suit');

	}

	/** Un refus ne doit rien laisser derrière lui : la fusion est sans retour. */
	public function testRefusedMergeWritesNothing(): void {

		$eCustomerKept = $this->createCustomer(['phone' => '0639980001']);
		$eCustomerMerged = $this->createCustomer(['phone' => '0639980002']);

		$this->createWallet($eCustomerMerged, 10.0, \payment\Wallet::INITIAL, '2026-01-01 10:00:00');

		$eCustomerMerged = $this->reload($eCustomerMerged);

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged, ['phone' => $eCustomerMerged['id']]);

		$this->assertTrue($fw->has('Customer::merge.wallet'), json_encode($fw->get()));

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'phone'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals('0639980001', $eCustomerKeptAfter['phone'], 'la fiche conservée n\'a rien pris');

	}

	/** Une fiche déjà absorbée ne peut pas non plus en absorber : la chaîne rendrait l'historique invisible. */
	public function testMergeRefusesMergedKept(): void {

		$eCustomerFirst = $this->createCustomer();
		$eCustomerSecond = $this->createCustomer();
		$eCustomerThird = $this->createCustomer();

		CustomerMergeLib::merge($eCustomerFirst, $eCustomerSecond);

		$eCustomerSecond = $this->reload($eCustomerSecond);

		$fw = new \FailWatch();

		CustomerMergeLib::merge($eCustomerSecond, $eCustomerThird);

		$this->assertTrue($fw->has('Customer::merge.keptMerged'), json_encode($fw->get()));

		$eCustomerThirdAfter = Customer::model()
			->select(['id', 'status'])
			->whereId($eCustomerThird)
			->get();

		$this->assertEquals(Customer::ACTIVE, $eCustomerThirdAfter['status'], 'la troisième fiche est intacte');

	}

	/** Un point de vente n'a que son nom : l'exclure rendrait deux points de vente indiscernables. */
	public function testDifferencesKeepsNameForCollective(): void {

		$eCustomerKept = $this->createCustomer([
			'type' => Customer::PRO,
			'destination' => Customer::COLLECTIVE,
			'firstName' => NULL,
			'lastName' => NULL,
			'name' => 'Point relais nord'
		]);

		$eCustomerMerged = $this->createCustomer([
			'type' => Customer::PRO,
			'destination' => Customer::COLLECTIVE,
			'firstName' => NULL,
			'lastName' => NULL,
			'name' => 'Point relais sud'
		]);

		$differences = CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerMerged);

		$this->assertTrue(in_array('name', $differences), 'le nom d\'un point de vente s\'arbitre');

	}

	/**
	 * Deux fiches de catégories différentes se fusionnent en gardant l'identité de la conservée.
	 *
	 * Le type, le nom et les groupes ne s'arbitrent pas entre catégories : chaque catégorie a son
	 * porteur d'identité et les callbacks neutralisent ceux des autres, si bien qu'un choix isolé
	 * rendrait une fiche sans nom ou sans groupe, en silence.
	 */
	public function testDifferencesDropsCategoryProperties(): void {

		// La structure de référence ne porte que des groupes de particuliers : celui-ci est créé
		// pour le test et disparaît avec la transaction.
		$eCustomerGroup = new CustomerGroup([
			'name' => 'Fusion pro '.uniqid(),
			'type' => Customer::PRO,
			'structure' => $this->eStructure
		]);

		CustomerGroupLib::create($eCustomerGroup);

		$groupPro = $eCustomerGroup['id'];

		$eCustomerKept = $this->createCustomer(['type' => Customer::PRIVATE]);
		$eCustomerMerged = $this->createCustomer([
			'type' => Customer::PRO,
			'commercialName' => 'Fusion Pro'.uniqid(),
			'groups' => [$groupPro]
		]);

		$differences = CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerMerged);

		foreach(CustomerMergeLib::PROPERTIES_CATEGORY as $property) {
			$this->assertFalse(in_array($property, $differences), $property.' ne s\'arbitre pas entre deux catégories');
		}

		// Le contrôle sait échouer : les mêmes propriétés sont bien proposées entre deux fiches de
		// même catégorie, sans quoi les affirmer absentes ne prouverait rien.
		$eCustomerSame = $this->createCustomer(['firstName' => 'Autre']);

		$this->assertTrue(in_array('firstName', CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerSame)), 'le prénom s\'arbitre entre deux particuliers');

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged, ['category' => $eCustomerMerged['id']]);

		$eCustomerKeptAfter = Customer::model()
			->select(['id', 'type', 'firstName', 'name'])
			->whereId($eCustomerKept)
			->get();

		$this->assertEquals(Customer::PRIVATE, $eCustomerKeptAfter['type'], 'la fiche conservée garde son type');
		$this->assertTrue($eCustomerKeptAfter['firstName'] !== NULL, 'et son identité');

	}

	/** Seuls les champs qui diffèrent sont proposés à l'arbitrage. */
	public function testDifferences(): void {

		$eCustomerKept = $this->createCustomer(['discount' => 25, 'phone' => '0639980001']);
		$eCustomerMerged = $this->createCustomer(['discount' => 25, 'phone' => '0639980002']);

		$differences = CustomerMergeLib::getDifferences($eCustomerKept, $eCustomerMerged);

		$this->assertTrue(in_array('phone', $differences), 'un champ qui diffère est proposé');
		$this->assertFalse(in_array('discount', $differences), 'un champ identique ne l\'est pas');

		// `name` est la seule exclusion que `getPropertiesUpdate()` propose réellement pour un
		// particulier : l'affirmer absente sait échouer, alors que les quatre autres n'y figurent
		// dans aucune catégorie et ne prouveraient rien.
		$properties = CustomerLib::getPropertiesUpdate()($eCustomerKept);

		$this->assertTrue(in_array('name', $properties), 'name est bien une propriété modifiable');
		$this->assertFalse(in_array('name', CustomerMergeLib::getProperties($eCustomerKept)), 'et il est retiré de l\'arbitrage d\'un particulier');

	}

}
?>
