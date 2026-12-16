<?php
namespace amap;

/**
 * G9-04 : un contrat de panier de saison propose des formules, et une formule composée se lit avec
 * son exemple de panier.
 *
 * Ce qui s'y prouve :
 * 1. le panneau d'ajout crée la formule composée et son exemple d'un même geste : le produit, sa
 *    composition (une vente `COMPOSITION` et ses lignes, aux quantités saisies) et la ligne du
 *    contrat. L'exemple est visible des adhérents, puisque c'est pour eux qu'il s'écrit. La croix
 *    qui retire un produit de l'exemple porte la classe que le script écoute ;
 * 2. une quantité d'exemple refusée n'écrit rien, ni le produit, ni sa composition, ni la ligne,
 *    et une quantité vide se refuse dès le premier envoi, sous son champ, avec un message du contrat ;
 * 3. l'exemple que le choix de la formule lit pose une quantité sans unité devant le nom du produit,
 *    et se lit sous la formule sur la marche du contrat et sur son onglet Produits ;
 * 4. un exemple que le producteur a caché aux clients n'est montré à aucun adhérent ;
 * 5. sur un panier de saison, le panneau annonce ce qu'il a fait, la création ou l'ajout, et l'un
 *    comme l'autre ramène à l'onglet Produits du contrat, du côté d'où le panneau s'est ouvert, ou à
 *    la marche 3 d'un brouillon : ouvert en page, un rechargement rendrait le formulaire vide sur une
 *    ligne déjà écrite ;
 * 6. un produit qui naît pour le contrat ne prend pas un prix négatif, un prix nul passe ;
 * 7. ouverts depuis la marche des produits, l'ajout et la création rendent la seule ligne écrite, que
 *    le contrat relu garde en dernier, et la création reprend le nom tapé dans la recherche ;
 * 8. une requête arrive sans base de structure ouverte : la création d'un panier composé et la
 *    recherche du champ Produit lisent des produits qui portent une espèce.
 *
 * La marche ne se juge plus sur ses mots : « formule » est sorti du package (« Produit partout »,
 * décidé le 18/10), et c'est `dev/WritingSentinel` qui l'empêche de revenir.
 *
 * Lancement : dev/test package=amap file=ContractFormula
 */
class ContractFormulaTest extends SubscriptionFixtureTest {

	public function testTheAddPanelCreatesTheFormulaWithItsExample(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductCarrot = $this->product(2.0);
		$eProductLeek = $this->product(1.5);

		$name = 'zzTest petit panier '.uniqid();

		$fw = new \FailWatch();

		ContractProductLib::createFromNewProduct($this->reload($eContract), [
			'name' => $name,
			'profile' => \product\Product::COMPOSITION,
			'unit' => '',
			'privatePrice' => '12',
			'number' => '1',
			'ingredients' => [
				$eProductCarrot['id'] => '1',
				$eProductLeek['id'] => '2.5'
			]
		]);

		$this->assertTrue($fw->ok(), 'la formule composée est refusée : '.json_encode($fw->get()));

		$eProduct = $this->getProductByName($name);

		$this->assertTrue($eProduct->notEmpty(), 'la formule composée n\'est pas en base');
		$this->assertEquals(\product\Product::COMPOSITION, $eProduct['profile'], 'la formule n\'est pas un produit composé');
		$this->assertEquals(\product\Product::PUBLIC, $eProduct['compositionVisibility'], 'l\'exemple de panier est caché aux adhérents pour qui il s\'écrit');

		$this->assertEquals(
			[$eProductCarrot['id'] => 1.0, $eProductLeek['id'] => 2.5],
			$this->getIngredients($eProduct),
			'la composition ne porte pas les produits et les quantités saisis'
		);

		$this->assertTrue(
			ContractProductLib::getByContract($eContract)->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct))->notEmpty(),
			'la formule composée n\'est pas au contrat'
		);

		$nameRefused = 'zzTest panier refusé '.uniqid();

		$refused = FALSE;

		try {
			ContractProductLib::createFromNewProduct($this->reload($eContract), [
				'name' => $nameRefused,
				'profile' => \product\Product::COMPOSITION,
				'unit' => '',
				'privatePrice' => '12',
				'number' => '1',
				'ingredients' => [
					$eProductCarrot['id'] => ''
				]
			]);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'une quantité d\'exemple vide passe le panneau');
		$this->assertTrue($this->getProductByName($nameRefused)->empty(), 'la formule reste au catalogue alors que son exemple est refusé');

	}

	/**
	 * Une quantité d'exemple vide se refuse dès le premier envoi, sous son propre champ et avec un
	 * message du contrat : celui de la vente parlerait d'un produit à ajouter à une vente que
	 * l'utilisateur ne voit pas.
	 */
	public function testAnEmptyExampleQuantityIsRefusedUnderItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductCarrot = $this->product(2.0);
		$eProductLeek = $this->product(1.5);

		$fw = new \FailWatch();

		try {
			ContractProductLib::createFromNewProduct($this->reload($eContract), [
				'name' => 'zzTest panier sans quantité '.uniqid(),
				'profile' => \product\Product::COMPOSITION,
				'unit' => '',
				'privatePrice' => '12',
				'number' => '1',
				'ingredients' => [
					$eProductCarrot['id'] => '',
					$eProductLeek['id'] => '2'
				]
			]);
		} catch(\FailAction) {
		}

		$this->assertEquals(
			[['ContractProduct::ingredients.empty', 'number['.$eProductCarrot['id'].']']],
			array_map(fn(array $fail) => [$fail[0], $fail[2]], $fw->format()),
			'une quantité d\'exemple vide n\'est pas refusée seule, sous son champ'
		);

		$fw = new \FailWatch();

		try {
			ContractProductLib::createFromNewProduct($this->reload($eContract), [
				'name' => 'zzTest panier sans type '.uniqid(),
				'unit' => '',
				'privatePrice' => '12',
				'number' => '1',
				'ingredients' => [$eProductCarrot['id'] => '']
			]);
		} catch(\FailAction) {
		}

		$this->assertEquals(['Product::profile.check'], array_column($fw->format(), 0), 'un panneau posté sans type ne se refuse pas sur le type seul');

	}

	/**
	 * Le message qui suit le panneau dit ce qu'il a fait sur un panier de saison, un produit créé avec
	 * sa composition ou un produit existant ajouté au contrat, et l'annonce sur l'onglet Produits du
	 * côté d'où le panneau s'est ouvert. Sur un brouillon, cet onglet est la troisième marche du
	 * tunnel, où le producteur reprend.
	 */
	public function testTheSuccessSaysWhatThePanelDid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductCarrot = $this->product(2.0);
		$eProductLeek = $this->product(1.5);
		$eProductCabbage = $this->product(2.5);
		$eProductSquash = $this->product(3.0);

		$this->connect($this->userProducer);

		$eContractRead = Contract::model()
			->select(Contract::getSelection())
			->whereId($eContract['id'])
			->get();

		$newProduct = fn(string $origin) => $this->redirection('amap/contract:doCreateNewProduct', [
			'id' => $eContract['id'],
			'origin' => $origin,
			'name' => 'zzTest panier annoncé '.uniqid(),
			'profile' => \product\Product::COMPOSITION,
			'unit' => '',
			'privatePrice' => '12',
			'number' => '1',
			'ingredients' => [$eProductCarrot['id'] => '1']
		]);

		$this->assertEquals(
			ContractUi::urlContract($eContractRead['producer']['producer'], $eContractRead, 'produits', 'amap\Contract::productCreated'),
			$newProduct(''),
			'la création d\'un produit ne mène pas à l\'onglet Produits du contrat chez le producteur, avec son annonce'
		);

		$this->assertEquals(
			ContractUi::urlContract($eContractRead['producer']['amap'], $eContractRead, 'produits', 'amap\Contract::productCreated'),
			$newProduct('amap'),
			'la création d\'un produit ouverte depuis le collectif ne ramène pas à l\'onglet Produits du collectif'
		);

		$addProduct = fn(\product\Product $eProduct, string $origin) => $this->redirection('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'origin' => $origin,
			'product' => $eProduct['id'],
			'number' => '1'
		]);

		$this->assertEquals(
			ContractUi::urlContract($eContractRead['producer']['producer'], $eContractRead, 'produits', 'amap\Contract::productAdded'),
			$addProduct($eProductLeek, ''),
			'l\'ajout d\'un produit existant ne mène pas à l\'onglet Produits du contrat chez le producteur, avec son annonce'
		);

		$this->assertEquals(
			ContractUi::urlContract($eContractRead['producer']['amap'], $eContractRead, 'produits', 'amap\Contract::productAdded'),
			$addProduct($eProductCabbage, 'amap'),
			'l\'ajout d\'un produit existant ouvert depuis le collectif ne ramène pas à l\'onglet Produits du collectif'
		);

		$this->connect(self::USER);
		$this->tune($eContract, ['status' => Contract::DRAFT]);
		$this->connect($this->userProducer);

		$urlStep = ContractUi::urlContract($eContractRead['producer']['producer'], $eContractRead, 'produits');

		$this->assertEquals($urlStep.'?success='.urlencode('amap\Contract::productAdded'), $addProduct($eProductSquash, ''), 'l\'ajout sur un brouillon ne ramène pas à sa troisième marche');
		$this->assertTrue($this->viewData(ltrim($urlStep, '/'))->tunnel, 'l\'onglet Produits d\'un brouillon ne rend plus la troisième marche du tunnel');

		$this->connect(self::USER);

	}

	/**
	 * Glaçon du 21/11 : une quantité tapée sur la marche des produits se perdait à l'ajout d'un autre
	 * produit, la marche entière revenant du serveur. Ouverts depuis la marche, l'ajout et la création
	 * rendent la seule ligne écrite. La création reprend le nom tapé dans la recherche.
	 */
	public function testTheTunnelReceivesOnlyTheAddedLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductOlder = $this->product(2.0);
		$eProductLeek = $this->product(1.5);

		$this->tune($eContract, ['status' => Contract::DRAFT]);

		$this->connect($this->userProducer);

		$data = fn(\Action $action) => new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$action = $this->executePageAction('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'origin' => 'tunnel',
			'product' => $eProductLeek['id'],
			'catalog' => ''
		]);

		$this->assertTrue($action instanceof \ViewAction, 'l\'ajout depuis la marche rend '.($action === NULL ? 'aucune action' : get_class($action)).' et non la seule ligne écrite');
		$this->assertTrue($data($action)->eContractProduct['product']->is($eProductLeek), 'l\'ajout depuis la marche ne rend pas la ligne du produit ajouté');
		$this->assertEquals('Contract::productAdded', $data($action)->fqn, 'l\'ajout depuis la marche ne s\'annonce plus');

		// La marche pose la ligne rendue sous les autres : un produit plus ancien, ajouté après, doit
		// revenir au même rang quand le contrat est relu.
		$this->executePageAction('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'origin' => 'tunnel',
			'product' => $eProductOlder['id'],
			'catalog' => ''
		]);

		$this->assertTrue(ContractProductLib::getByContract($eContract)->last()['product']->is($eProductOlder), 'la ligne ajoutée en dernier depuis la marche revient à un autre rang quand le contrat est relu');

		$name = 'zzTest courge '.uniqid();

		$action = $this->executePageAction('amap/contract:doCreateNewProduct', [
			'id' => $eContract['id'],
			'origin' => 'tunnel',
			'name' => $name,
			'profile' => \product\Product::PLANT,
			'unit' => '',
			'privatePrice' => '4',
			'number' => '1'
		]);

		$this->assertTrue($action instanceof \ViewAction, 'la création depuis la marche rend '.($action === NULL ? 'aucune action' : get_class($action)).' et non la seule ligne écrite');
		$this->assertEquals($name, $data($action)->eContractProduct['product']['name'], 'la création depuis la marche ne rend pas la ligne du produit créé');
		$this->assertEquals(1.0, (float)$data($action)->eContractProduct['number'], 'la ligne rendue n\'a pas la quantité saisie dans le panneau');

		$action = $this->executePageAction('amap/contract:createProduct', ['id' => $eContract['id'], 'origin' => 'tunnel', 'new' => '1', 'name' => 'Courge'], 'GET');

		$this->assertEquals('Courge', $data($action)->eProductNew['name'], 'le panneau de création ne reprend pas le nom tapé dans la recherche');

		$this->connect(self::USER);

	}

	/**
	 * Une requête qui arrive n'a aucune base de structure ouverte, contrairement au décor : le panier
	 * composé lit ses ingrédients (`ContractProductLib::getNewExample()`), dont l'espèce vit dans la
	 * base de la structure depuis 8-4c2b. Relevé à la lecture le 10/11.
	 */
	public function testTheNewCompositionArrivesWithoutAStructureBase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductCarrot = $this->product(2.0);
		$eProductLeek = $this->product(1.5);

		// L'espèce n'est lue que pour un ingrédient qui en porte une : le décor n'en pose pas. Sans
		// `build()` : le cas éprouve la lecture de la route, pas la saisie du produit.
		$eStructureProducer = $this->getStructure($this->structureFirst);
		\structure\StructureLib::connectDatabase($eStructureProducer);

		$ePlant = \plant\Plant::model()
			->select('id')
			->whereStructure($eStructureProducer)
			->whereStatus(\plant\Plant::ACTIVE)
			->get();

		$this->assertTrue($ePlant->notEmpty(), 'la structure productrice du décor n\'a aucune espèce');

		$this->inStructure($eProductCarrot['structure'], fn() => \product\Product::model()->update($eProductCarrot, ['plant' => $ePlant]));

		$this->connect($this->userProducer);

		$packages = \Database::getPackages();
		\structure\StructureLib::disconnectDatabase(array_diff_key($packages, array_flip(\structure\StructureSetting::getPackages())));

		try {
			$action = $this->executePageAction('amap/contract:doCreateNewProduct', [
				'id' => $eContract['id'],
				'origin' => '',
				'name' => 'zzTest panier sans base '.uniqid(),
				'profile' => \product\Product::COMPOSITION,
				'unit' => '',
				'privatePrice' => '12',
				'number' => '1',
				'ingredients' => [$eProductCarrot['id'] => '1', $eProductLeek['id'] => '2']
			], 'POST');
		} finally {
			\structure\StructureLib::disconnectDatabase($packages);
		}

		$this->assertTrue($action instanceof \RedirectAction, 'le panier composé posté sans base ouverte rend '.($action === NULL ? 'aucune action' : get_class($action)));

		$this->connect(self::USER);

	}

	/**
	 * La recherche du champ Produit (`contract:queryProduct`) sur un produit qui porte une espèce.
	 * Relevé en dev le 2026-11-22, sur la marche des produits d'un contrat neuf.
	 */
	public function testTheProductQueryArrivesWithoutAStructureBase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eProductCarrot = $this->product(2.0);

		// Sans `build()` : le cas éprouve la lecture de la route, pas la saisie du produit.
		$eStructureProducer = $this->getStructure($this->structureFirst);
		\structure\StructureLib::connectDatabase($eStructureProducer);

		$ePlant = \plant\Plant::model()
			->select('id')
			->whereStructure($eStructureProducer)
			->whereStatus(\plant\Plant::ACTIVE)
			->get();

		$this->assertTrue($ePlant->notEmpty(), 'la structure productrice du décor n\'a aucune espèce');

		$this->inStructure($eProductCarrot['structure'], fn() => \product\Product::model()->update($eProductCarrot, ['plant' => $ePlant]));

		$this->connect($this->userProducer);

		$packages = \Database::getPackages();
		\structure\StructureLib::disconnectDatabase(array_diff_key($packages, array_flip(\structure\StructureSetting::getPackages())));

		try {
			$action = $this->executePageAction('amap/contract:queryProduct', [
				'id' => $eContract['id'],
				'query' => '#'.$eProductCarrot['id']
			], 'POST');
		} finally {
			\structure\StructureLib::disconnectDatabase($packages);
		}

		$this->assertTrue($action instanceof \ViewAction, 'la recherche postée sans base ouverte rend '.($action === NULL ? 'aucune action' : get_class($action)));
		$this->assertEquals([$eProductCarrot['id']], array_values(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProduct->getIds()), 'la recherche sans base ouverte ne rend pas le produit qui porte une espèce');

		$this->connect(self::USER);

	}

	public function testTheExampleReadsUnderTheFormulaName(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		[$eProduct, $eProductCarrot] = $this->composed($eContract);

		$eProductChosen = SubscriptionLib::getProductsByContract($eContract)[$eProduct['id']]['product'];

		// Une quantité sans unité se lit devant le nom, arbitrage en contre-recette de G9-04.
		$this->assertTrue(str_starts_with(ContractProductUi::getExampleText($eProductChosen), '1 × '.$eProductCarrot['name']), 'le choix de la formule ne donne pas l\'exemple de panier, quantité devant le nom');

		$example = encode(ContractProductUi::getExampleText($eProductChosen));

		[$lines, $tunnel] = $this->producerScreens($eContract);

		$this->assertTrue(str_contains($tunnel, $example), 'la marche du contrat ne donne pas l\'exemple de panier sous la formule');
		$this->assertTrue(str_contains($lines, $example), 'l\'onglet Produits ne donne pas l\'exemple de panier sous la formule');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/contract:createProductPrice', ['id' => $eContract['id'], 'product' => $eProduct['id']], 'GET'));

		$this->assertTrue(new ContractProductUi()->getPriceField(new \util\FormUi(), $data->eContractProduct, $data->ccOffer) !== '', 'l\'onglet « Produit existant » ne se rend pas');

	}

	public function testAHiddenExampleStaysWithTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		[$eProduct] = $this->composed($eContract);

		$eProduct['compositionVisibility'] = \product\Product::PRIVATE;

		// Sans `build()` : le test pose l'état que le producteur choisit sur la fiche du produit, et
		// n'éprouve pas cette fiche.
		// La ligne de contrat ne lit pas la structure du produit (sous-sélection `product` de `ContractProduct`) :
		// c'est la ferme du décor qui l'a créé.
		$this->inStructure($this->getStructure($this->structureFirst), fn() => \product\Product::model()->select(['compositionVisibility'])->update($eProduct));

		$this->assertTrue(SubscriptionLib::getProductsByContract($eContract)[$eProduct['id']]['product']['cItemIngredient']->empty(), 'le choix de la formule montre un exemple caché aux clients');

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$this->assertTrue($this->homeIngredients($eStructureAmap, $eContract, $eProduct)->empty(), '« Mes contrats » montre un exemple caché aux clients');

	}

	/**
	 * Un produit qui naît pour le contrat ne prend pas un prix de base négatif : seul, il ne pourrait
	 * jamais être souscrit. Une consigne ou une remise se reprend d'un produit du catalogue.
	 */
	public function testANewProductRefusesANegativePrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->connect(self::USER);

		$create = function(string $name, string $privatePrice) use($eContract): array {

			$fw = new \FailWatch();

			try {
				ContractProductLib::createFromNewProduct($this->reload($eContract), [
					'name' => $name,
					'profile' => \product\Product::FOOD,
					'unit' => '',
					'privatePrice' => $privatePrice,
					'number' => '1'
				]);
			} catch(\FailAction) {
			}

			return array_column($fw->get(), 1);

		};

		$nameRefused = 'zzTest consigne '.uniqid();

		$this->assertEquals(['ContractProduct::product.price'], $create($nameRefused, '-2'), 'un produit neuf à prix négatif passe le panneau');
		$this->assertTrue($this->getProductByName($nameRefused)->empty(), 'le produit à prix négatif refusé est au catalogue');

		$this->assertEquals([], $create('zzTest gratuit '.uniqid(), '0'), 'un produit neuf à prix nul est refusé');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/** Le contrat relu avec la sélection que le Lib attend. */
	private function reload(Contract $eContract): Contract {

		return ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

	}

	/**
	 * Une formule composée ajoutée par le panneau, son exemple portant deux produits. Rend la formule
	 * et le premier produit de l'exemple.
	 */
	private function composed(Contract $eContract): array {

		$eProductCarrot = $this->product(2.0);
		$eProductLeek = $this->product(1.5);

		$name = 'zzTest petit panier '.uniqid();

		$fw = new \FailWatch();

		ContractProductLib::createFromNewProduct($this->reload($eContract), [
			'name' => $name,
			'profile' => \product\Product::COMPOSITION,
			'unit' => '',
			'privatePrice' => '12',
			'number' => '1',
			'ingredients' => [
				$eProductCarrot['id'] => '1',
				$eProductLeek['id'] => '2'
			]
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('formule composée refusée : '.json_encode($fw->get())));

		return [$this->getProductByName($name), $eProductCarrot];

	}

	/**
	 * L'onglet Produits et la marche du contrat, préparés comme la page les prépare, et vus par la
	 * personne qui gère la structure productrice : c'est à elle seule que la marche donne ses boutons.
	 */
	private function producerScreens(Contract $eContract): array {

		$this->connect($this->userProducer);

		$eContract = $this->reload($eContract)->merge(['profile' => $eContract['profile']]);
		ContractLib::prepareSettings($eContract);

		$cContractProduct = ContractProductLib::getByContract($eContract);
		ContractProductLib::applyPrices($cContractProduct);
		ContractProductLib::fillIngredients($cContractProduct->getColumnCollection('product'), \Clock::date(), onlyPublic: FALSE);

		$eContract['cContractProduct'] = $cContractProduct;
		ContractProductLib::fillEngaged($eContract);
		$eContract['productsRemovable'] = FALSE;
		ContractProductLib::fillAmounts($eContract);

		$ccOffer = ContractProductLib::getOffersByContract($eContract);
		ContractProductLib::fillCandidates($eContract, $ccOffer);

		$eStructure = $this->producer($eContract)['producer'];

		return [
			new ContractProductUi()->getLines($eContract),
			new ContractProductUi()->getTunnelLines($eStructure, $eContract, $ccOffer, ContractProductLib::getNewProduct($eContract))
		];

	}

	/**
	 * L'exemple de panier de la formule sur une carte de « Mes contrats » de l'adhérent connecté,
	 * préparé par sa route : `cItemIngredient`, vide quand l'exemple ne se montre pas.
	 */
	private function homeIngredients(\structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct): \Collection {

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$eContractOpen = $data->cContractOpen->find(fn(Contract $eContractOpen) => $eContractOpen->is($eContract))->first();

		$this->assertTrue($eContractOpen !== NULL and $eContractOpen->notEmpty(), 'témoin : « Mes contrats » n\'a pas le contrat ouvert');

		return $eContractOpen['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct))->first()['product']['cItemIngredient'];

	}

	private function getProductByName(string $name): \product\Product {

		return \product\Product::model()
			->select(['id', 'profile', 'compositionVisibility'])
			->whereStructure($this->getStructure($this->structureFirst))
			->whereName($name)
			->get();

	}

	/** Les quantités de la composition du produit, par produit, relues en base. */
	private function getIngredients(\product\Product $eProduct): array {

		$eSale = \selling\Sale::model()
			->select(['id'])
			->whereCompositionOf($eProduct)
			->whereProfile(\selling\Sale::COMPOSITION)
			->get();

		if($eSale->empty()) {
			return [];
		}

		$ingredients = [];

		foreach(\selling\Item::model()->select(['product', 'number'])->whereSale($eSale)->getCollection() as $eItem) {
			$ingredients[$eItem['product']['id']] = (float)$eItem['number'];
		}

		return $ingredients;

	}

}
?>
