<?php
namespace amap;

/**
 * Le bureau et le référent composent les contrats du producteur quand celui-ci laisse l'AMAP les gérer
 * en son nom (`Producer.manage`, `Contract::canCompose()`), parmi les produits que la ferme vend aux
 * particuliers.
 *
 * Ce qui s'y prouve :
 * 1. sans l'autorisation, les sept routes de la composition (ajout, prix, roue) restent fermées au
 *    référent ;
 * 2. sous l'autorisation, il ajoute, modifie et retire une ligne, et la ligne écrite se relit en base ;
 *    créer un produit, l'exemple d'un nouveau panier, le tunnel et le règlement restent au
 *    producteur ;
 * 3. sous l'autorisation, le bureau passe les quatre routes de l'ajout sans atteindre les grilles ni
 *    les produits aux professionnels, et le référent d'un autre producteur n'obtient rien ;
 * 4. le référent ne voit ni ne pose une grille de prix aux professionnels, ni un produit que la
 *    ferme réserve aux professionnels ;
 * 5. un contrat archivé et un rattachement retiré referment le geste ;
 * 6. le produit présélectionné par l'adresse se borne à la ferme du contrat, pour le producteur
 *    comme pour le référent ;
 * 7. la composition qu'un producteur cache à ses clients reste cachée au référent et au bureau, dans
 *    le panneau d'ajout comme sur la fiche du contrat ;
 * 8. seul le producteur accorde et retire l'autorisation, ni le bureau ni le référent ;
 * 9. le salarié de la ferme qui est aussi le référent désigné est jugé par ce droit-là sur la fiche ;
 * 10. une ligne dont le produit est réservé aux professionnels après coup, ou que le producteur a
 *    posée sur une grille aux professionnels, reste au producteur : le référent ne la modifie ni ne
 *    la retire, et la fiche ne lui en propose pas la roue ; une ligne au prix de base lui reste.
 *
 * Décor : `ComposeFixtureTest`, et le produit composé de `CompositeFixtureTest` pour le point 7.
 *
 * Lancement : dev/test package=amap file=ContractCompose
 */
class ContractComposeTest extends ComposeFixtureTest {

	public function testOptionOffKeepsTheReferentOut(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(FALSE);

		$this->connectAs($this->userEmployee);

		foreach($this->getComposeRoutes($eContract, $eContractProduct, $eProductFree) as $route => [$input, $method, $right]) {
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/contract:'.$route, $input, $method), $route.' s\'ouvre au référent sans que le producteur l\'ait choisi');
		}

	}

	public function testReferentComposesWhenTheProducerAllowsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$this->connectAs($this->userEmployee);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/contract:createProduct', ['id' => $eContract['id']], 'GET'), 'le panneau d\'ajout est refusé au référent');
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/contract:createProductPrice', ['id' => $eContract['id'], 'product' => $eProductFree['id']], 'GET'), 'le prix du produit choisi est refusé au référent');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doCreateProduct', [
				'id' => $eContract['id'],
				'product' => $eProductFree['id'],
				'catalog' => $eContractProduct['catalog']['id'],
				'number' => '2'
			]),
			'l\'ajout d\'un produit de la ferme est refusé au référent'
		);

		$this->assertTrue(ContractProduct::model()->whereContract($eContract)->whereProduct($eProductFree)->exists(), 'la ligne ajoutée par le référent n\'est pas écrite');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/contract:updateProduct', ['id' => $eContractProduct['id']], 'GET'), 'la roue d\'une ligne est refusée au référent');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '3']), 'la modification d\'une ligne est refusée au référent');
		$this->assertEquals(3.0, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité postée par le référent n\'est pas écrite');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProduct['id']]), 'le retrait d\'une ligne est refusé au référent');
		$this->assertFalse(ContractProduct::model()->whereId($eContractProduct['id'])->exists(), 'la ligne retirée par le référent est toujours au contrat');

		// Ce qui écrit dans le catalogue de la ferme, le tunnel et le règlement restent au producteur :
		// `canUpdate()` retombe sur `Contract::canWrite()`.
		foreach(['doCreateNewProduct' => 'POST', 'createProductIngredient' => 'GET', 'doUpdateProducts' => 'POST', 'doUpdatePayment' => 'POST'] as $route => $method) {
			$this->assertEquals([\NotAllowedAction::class, 'canUpdate'], $this->executePage('amap/contract:'.$route, ['id' => $eContract['id'], 'product' => $eProductFree['id']], $method), $route.' s\'ouvre au référent qui compose');
		}

	}

	/**
	 * Le bureau compose sous l'autorisation, borné comme le référent : les quatre routes qui lisent
	 * `canCompose()` s'ouvrent, et ni la grille ni le produit aux professionnels ne lui sont proposés.
	 */
	public function testBureauComposesUnderManage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE, designate: FALSE);

		$this->connectAs(self::USER);

		$routes = $this->getComposeRoutes($eContract, $eContractProduct, $eProductFree);

		foreach(['createProduct', 'createProductPrice', 'queryProduct', 'doCreateProduct'] as $route) {
			[$input, $method] = $routes[$route];
			[$action] = $this->executePage('amap/contract:'.$route, $input, $method);
			$this->assertTrue(in_array($action, [\ViewAction::class, \RedirectAction::class], TRUE), $route.' reste fermé au bureau sous l\'autorisation : '.$action);
		}

		$this->assertTrue(ContractProduct::model()->whereContract($eContract)->whereProduct($eProductFree)->exists(), 'la ligne ajoutée par le bureau n\'est pas écrite');

		$this->connect(self::USER);

		$eCatalogPro = $this->proCatalog();
		$eOfferPro = $this->offer($eCatalogPro, $this->product());

		// Écrit hors de `build()` : `offer()` monte une offre aux particuliers, et le cas éprouvé est
		// une grille aux professionnels, qu'aucun champ du décor ne demande.
		$eOfferPro['type'] = \catalog\Offer::PRO;
		$this->inStructure($eCatalogPro['structure'], fn() => \catalog\Offer::model()->select(['type'])->update($eOfferPro));

		$eProductPro = $this->product();

		// Écrit hors de `build()` : `product()` monte un produit vendu aux particuliers, et le cas éprouvé
		// est un produit que la ferme réserve aux professionnels.
		$eProductPro['private'] = FALSE;
		$this->inStructure($eProductPro['structure'], fn() => \product\Product::model()->select(['private'])->update($eProductPro));

		$this->connectAs(self::USER);

		$eContractRead = ContractLib::getById($eContract['id']);

		$this->assertFalse(ContractProductLib::getOffersByContract($eContractRead)->offsetExists($eCatalogPro['id']), 'le bureau lit la grille aux professionnels de la ferme');
		$this->assertFalse(ContractProductLib::getSellableProductsByContract($eContractRead)->offsetExists($eProductPro['id']), 'le bureau se voit proposer un produit réservé aux professionnels');

	}

	public function testOtherReferentGetsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE, designate: FALSE);

		// Le référent d'un autre producteur du même collectif, qui laisse lui aussi l'AMAP gérer ses contrats.
		$eProducerOther = $this->link($this->structureSecond);
		$this->allow($eProducerOther);
		$this->designate($eProducerOther);

		$this->connectAs($this->userEmployee);

		foreach($this->getComposeRoutes($eContract, $eContractProduct, $eProductFree) as $route => [$input, $method, $right]) {
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/contract:'.$route, $input, $method), $route.' s\'ouvre au référent d\'un autre producteur');
		}

	}

	public function testReferentDoesNotReachProfessionalPrices(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $eProductFree] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		$eCatalogPro = $this->proCatalog();
		$eOfferPro = $this->offer($eCatalogPro, $eProductFree);

		// Écrit hors de `build()` : `offer()` monte une offre aux particuliers, et le cas éprouvé est
		// une grille aux professionnels, qu'aucun champ du décor ne demande.
		$eOfferPro['type'] = \catalog\Offer::PRO;
		$this->inStructure($eCatalogPro['structure'], fn() => \catalog\Offer::model()->select(['type'])->update($eOfferPro));

		$this->connectAs($this->userEmployee);

		$eContractRead = ContractLib::getById($eContract['id']);

		$this->assertFalse(ContractProductLib::getOffersByContract($eContractRead)->offsetExists($eCatalogPro['id']), 'le référent lit la grille aux professionnels de la ferme');

		[$action, $fail] = $this->executePage('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'product' => $eProductFree['id'],
			'catalog' => $eCatalogPro['id'],
			'number' => '1'
		]);

		$this->assertEquals(\FailAction::class, $action, 'le référent pose une ligne sur une grille aux professionnels');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::catalog.attached'), 'le refus de la grille aux professionnels ne vient plus de l\'étape attached : '.$fail);

		$this->connectAs($this->userProducer);

		$this->assertTrue(ContractProductLib::getOffersByContract(ContractLib::getById($eContract['id']))->offsetExists($eCatalogPro['id']), 'le producteur ne lit plus sa propre grille aux professionnels');

	}

	public function testReferentDoesNotReachProfessionalProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		// Écrit hors de `build()` : `product()` monte un produit vendu aux particuliers, et le cas
		// éprouvé est un produit que la ferme réserve aux professionnels, qu'aucun champ du décor ne
		// demande.
		$eProductFree['private'] = FALSE;
		$this->inStructure($eProductFree['structure'], fn() => \product\Product::model()->select(['private'])->update($eProductFree));

		$this->connectAs($this->userEmployee);

		$this->assertFalse(ContractProductLib::getSellableProductsByContract(ContractLib::getById($eContract['id']))->offsetExists($eProductFree['id']), 'le référent se voit proposer un produit réservé aux professionnels');

		[$action, $fail] = $this->executePage('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'product' => $eProductFree['id'],
			'catalog' => $eContractProduct['catalog']['id'],
			'number' => '1'
		]);

		$this->assertEquals(\FailAction::class, $action, 'le référent pose une ligne sur un produit réservé aux professionnels');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::product.sellable'), 'le refus du produit réservé aux professionnels ne vient plus de l\'étape sellable : '.$fail);

		$this->connectAs($this->userProducer);

		$this->assertTrue(ContractProductLib::getSellableProductsByContract(ContractLib::getById($eContract['id']))->offsetExists($eProductFree['id']), 'le producteur ne se voit plus proposer son produit réservé aux professionnels');

	}

	/**
	 * La recherche du champ Produit propose les produits actifs que le contrat peut encore recevoir :
	 * pas le produit déjà au contrat, pas au référent le produit réservé aux professionnels, pas le
	 * produit désactivé, que le contrat accepterait pourtant (décidé le 2026-11-20).
	 */
	public function testQueryProposesTheAddableProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		$eProductHeld = $eContractProduct['product'];
		$eProductPro = $this->product();
		$eProductInactive = $this->product();

		// Écrit hors de `build()` : `product()` monte un produit actif vendu aux particuliers, et les cas
		// éprouvés sont un produit réservé aux professionnels et un produit désactivé, qu'aucun champ du
		// décor ne demande.
		$eProductPro['private'] = FALSE;
		$this->inStructure($eProductPro['structure'], fn() => \product\Product::model()->select(['private'])->update($eProductPro));

		$eProductInactive['status'] = \product\Product::INACTIVE;
		$this->inStructure($eProductInactive['structure'], fn() => \product\Product::model()->select(['status'])->update($eProductInactive));

		$query = function(string $query) use ($eContract): \Collection {

			$action = $this->executePageAction('amap/contract:queryProduct', ['id' => $eContract['id'], 'query' => $query]);
			$this->assertEquals(\ViewAction::class, get_class($action), 'la recherche ne rend pas sa vue');

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProduct;

		};

		foreach([$this->userEmployee => 'référent', $this->userProducer => 'producteur'] as $user => $actor) {

			$this->connectAs($user);

			$eContractRead = ContractLib::getById($eContract['id']);
			$productsAddable = ContractProductLib::getAddableProductsByContract($eContractRead, ContractProductLib::getSellableProductsByContract($eContractRead))->getIds();
			$productsExpected = array_values(array_diff($productsAddable, [$eProductInactive['id']]));
			$cProduct = $query('');
			$products = $cProduct->getIds();

			sort($productsExpected);
			sort($products);

			$this->assertTrue(in_array($eProductInactive['id'], $productsAddable, TRUE), 'le panneau n\'accepte plus le produit désactivé du '.$actor.', l\'épreuve ne distinguerait rien');
			$this->assertEquals($productsExpected, $products, 'la recherche vide du '.$actor.' ne rend pas les produits actifs que le contrat peut recevoir');
			$this->assertFalse(in_array($eProductHeld['id'], $products, TRUE), 'la recherche propose au '.$actor.' un produit déjà au contrat');
			$this->assertFalse(in_array($eProductInactive['id'], $products, TRUE), 'la recherche propose au '.$actor.' un produit désactivé');

			$offered = $cProduct->find(fn(\product\Product $eProduct) => $eProduct['offered'])->getIds();

			$this->assertTrue(in_array($eProductFree['id'], $offered, TRUE), 'la recherche ne dit pas au '.$actor.' que le produit sur une grille se choisit dans le panneau');
			$this->assertFalse(in_array($eProductPro['id'], $offered, TRUE), 'la recherche envoie au panneau un produit sans grille du '.$actor);

			// Par identifiant et non par nom : le FULLTEXT de la recherche ne voit pas les produits que
			// la transaction du test vient de créer, et `#<id>` passe par la même borne.
			$this->assertEquals([$eProductFree['id']], array_values($query('#'.$eProductFree['id'])->getIds()), 'la recherche du '.$actor.' par identifiant ne rend pas le produit ajoutable');
			$this->assertEquals([], array_values($query('#'.$eProductHeld['id'])->getIds()), 'la recherche du '.$actor.' par identifiant rend un produit déjà au contrat');

		}

		$this->connectAs($this->userEmployee);
		$this->assertFalse(in_array($eProductPro['id'], $query('')->getIds(), TRUE), 'la recherche propose au référent un produit réservé aux professionnels');

		$this->connectAs($this->userProducer);
		$this->assertTrue(in_array($eProductPro['id'], $query('')->getIds(), TRUE), 'la recherche ne propose plus au producteur son produit réservé aux professionnels');

	}

	public function testHiddenCompositionStaysHiddenFromTheReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		// `composite()` cache la composition à ses clients (`compositionVisibility` privé), et la pose
		// aujourd'hui, date que l'exemple de panier lit.
		$eProductComposite = $this->composite($eContract, \Clock::date());

		$input = ['id' => $eContract['id'], 'product' => $eProductComposite['id']];

		foreach(['createProduct', 'createProductPrice'] as $route) {

			$this->connectAs($this->userEmployee);
			$this->assertTrue($this->getExample($route, $input)->empty(), $route.' montre au référent la composition que le producteur cache à ses clients');

			$this->connectAs($this->userProducer);
			$this->assertTrue($this->getExample($route, $input)->notEmpty(), $route.' cache au producteur sa propre composition, l\'épreuve ne distinguerait rien');

		}

		// La fiche du contrat, où le produit composé est déjà une ligne : côté collectif pour le
		// référent et le bureau, côté producteur pour le producteur.
		$eProducer = $this->producer($eContract);
		$pathAmap = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits';
		$pathProducer = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits';

		foreach([$this->userEmployee => 'référent', self::USER => 'bureau'] as $user => $actor) {

			$this->connectAs($user);
			$this->assertTrue($this->getSheetLine($pathAmap, $eProductComposite)['product']['cItemIngredient']->empty(), 'la fiche du contrat montre au '.$actor.' la composition que le producteur cache à ses clients');

		}

		$this->connectAs($this->userProducer);
		$this->assertTrue($this->getSheetLine($pathProducer, $eProductComposite)['product']['cItemIngredient']->notEmpty(), 'la fiche du contrat cache au producteur sa propre composition, l\'épreuve ne distinguerait rien');

	}

	public function testProfessionalProductLineStaysWithTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		// Écrit hors de `build()` : `scene()` monte un produit vendu aux particuliers, et le cas éprouvé
		// est la ferme qui le réserve aux professionnels une fois la ligne posée, ce qu'aucun champ du
		// décor ne demande.
		$eProduct = $eContractProduct['product'];
		$eProduct['private'] = FALSE;
		// La ligne de contrat ne lit pas la structure du produit (sous-sélection `product` de `ContractProduct`) :
		// c'est la ferme du décor qui l'a créé.
		$this->inStructure($this->getStructure($this->structureFirst), fn() => \product\Product::model()->select(['private'])->update($eProduct));

		$this->assertLineKeptByTheProducer($eContract, $eContractProduct, $eProductFree, 'un produit réservé aux professionnels');

	}

	public function testBasePriceLineStaysWithTheReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		// Écrit hors de `build()` : le cas éprouvé est la ligne au prix de base déjà posée, que le décor
		// monte sur une grille ; `build()` accepterait d'ailleurs le catalogue vide.
		$eContractProduct['catalog'] = new \catalog\Catalog();
		ContractProduct::model()->select(['catalog'])->update($eContractProduct);

		$this->connectAs($this->userEmployee);

		$eProducer = $this->producer($eContract);
		$pathAmap = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits';

		$this->assertTrue($this->getSheetLine($pathAmap, $eContractProduct['product'])->assertUpdate(), 'la fiche refuse au référent la roue d\'une ligne au prix de base');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '3']), 'la modification d\'une ligne au prix de base est refusée au référent');
		$this->assertEquals(3.0, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité postée par le référent sur une ligne au prix de base n\'est pas écrite');

	}

	public function testProfessionalGridLineStaysWithTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		// Le catalogue **et** l'offre aux professionnels, comme la ferme les écrit : une offre aux
		// professionnels sur un catalogue aux particuliers n'est pas le cas éprouvé ici.
		$eCatalogPro = $this->proCatalog();
		// L'offre se monte sur le produit tel que le catalogue le lit, et non sur la sous-sélection
		// d'une ligne de contrat, qui sert la fiche.
		$eOfferPro = $this->offer($eCatalogPro, $this->inStructure($eCatalogPro['structure'], fn() => \product\ProductLib::getById($eContractProduct['product']['id'])));

		// Écrit hors de `build()` : `offer()` monte une offre aux particuliers, et c'est le catalogue
		// qui en donne le type.
		$eOfferPro['type'] = \catalog\Offer::PRO;
		$this->inStructure($eCatalogPro['structure'], fn() => \catalog\Offer::model()->select(['type'])->update($eOfferPro));

		// Écrit hors de `build()` : l'étape `attached` refuserait la grille au référent, pas au
		// producteur, et le cas éprouvé est la ligne que le producteur y a déjà posée.
		$eContractProduct['catalog'] = $eCatalogPro;
		ContractProduct::model()->select(['catalog'])->update($eContractProduct);

		$this->assertLineKeptByTheProducer($eContract, $eContractProduct, $eProductFree, 'une grille aux professionnels');

	}

	public function testOnlyTheProducerSwitchesTheOption(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE);

		$eProducer = $this->producer($eContract);
		$input = ['id' => $eProducer['id'], 'manage' => Producer::GRANTED];

		foreach([self::USER => 'bureau', $this->userEmployee => 'référent'] as $user => $actor) {
			$this->connectAs($user);
			// Le référent ne gère aucune des deux structures : le rattachement ne s'ouvre pas pour lui.
			$this->assertEquals($user === $this->userEmployee ? \NotExistsAction::class : \NotAllowedAction::class, $this->executePage('amap/producer:doUpdateManage', $input)[0], 'le '.$actor.' accorde l\'autorisation du producteur');
		}

		$this->connectAs($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateManage', $input), 'le producteur n\'accorde pas l\'autorisation');
		$this->assertEquals(Producer::GRANTED, ProducerLib::getById($eProducer['id'])['manage'], 'l\'autorisation accordée ne s\'écrit pas');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateManage', ['manage' => Producer::NONE] + $input), 'le producteur ne retire pas l\'autorisation');
		$this->assertEquals(Producer::NONE, ProducerLib::getById($eProducer['id'])['manage'], 'l\'autorisation retirée ne s\'écrit pas');

	}

	/**
	 * Un salarié de la ferme qui vend sans gérer atteint la fiche du contrat côté producteur, et peut
	 * aussi être le référent désigné. La fiche d'un brouillon sans produit lui dit soit qu'il ajoute
	 * la ligne, soit que le producteur le peut, jamais les deux : les deux gardes lisent
	 * `Contract::assertCompose()`, et c'est la paire que la page lui prépare qui les sépare de
	 * `assertUpdate()`.
	 */
	public function testTheSellingReferentIsJudgedByTheComposeRight(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE);

		$eProducer = $this->producer($eContract);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		$eRoleSelling = $this->inStructure($eStructureFirst, fn() => \structure\Role::model()
			->select(\structure\Role::getSelection())
			->whereStructure($eStructureFirst)
			->whereSelling(TRUE)
			->whereAdmin(FALSE)
			->get());

		$this->assertTrue($eRoleSelling->notEmpty(), 'la ferme semée ne porte pas de rôle qui vend sans gérer : le décor ne prouve rien');

		// Sans `build()` : son étape `status.can` n'admet un statut posé à la main que pour un fantôme,
		// l'équipe se rejoignant par invitation. Le test pèse ce que la fiche lit pour un salarié déjà
		// dans l'équipe, pas le chemin qui l'y fait entrer.
		$this->inStructure($eStructureFirst, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureFirst,
			'role' => $eRoleSelling,
			'status' => \structure\Member::IN
		])));

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'];

		$this->connectAs($this->userEmployee);

		$eContractRead = $this->viewData($path)->eContract;

		$this->assertFalse($eContractRead->assertUpdate(), 'le salarié qui vend gère le contrat');
		$this->assertTrue($eContractRead->assertCompose(), 'le salarié référent ne compose pas le contrat que le producteur lui confie');

		// Le retrait écrit par le Lib, sans `build()`, pour la raison de `allow()`.
		$eProducer['manage'] = Producer::NONE;
		ProducerLib::update($eProducer, ['manage']);

		$this->connectAs($this->userEmployee);

		$this->assertFalse($this->viewData($path)->eContract->assertCompose(), 'le salarié référent compose encore une fois l\'autorisation retirée');

	}

	public function testArchivedContractAndRetiredLinkCloseTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$input = ['id' => $eContract['id'], 'product' => $eProductFree['id'], 'catalog' => $eContractProduct['catalog']['id'], 'number' => '1'];

		// Le rattachement retiré : le référent ne suit plus qu'un producteur actif
		// (`ReferentLib::getProducerIdsByAmapAndUser()`). Écrit hors de `ProducerLib::archive()`, qui
		// retire aussi la ferme de la boutique du collectif, ce que le cas n'éprouve pas.
		$eProducer = $eContract['producer'];
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->connectAs($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canCompose'], $this->executePage('amap/contract:doCreateProduct', $input), 'le référent compose le contrat d\'un producteur retiré');

		$this->connect(self::USER);

		// Le rattachement rendu actif hors de `build()`, comme il a été archivé juste avant.
		$eProducer['status'] = Producer::ACTIVE;
		Producer::model()->select(['status'])->update($eProducer);

		// Le contrat archivé, écrit hors de `ContractLib::archive()` pour la même raison : seul l'état
		// est éprouvé ici, l'archivage a ses propres tests.
		$eContract['status'] = Contract::ARCHIVED;
		Contract::model()->select(['status'])->update($eContract);

		$this->connectAs($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdate'], $this->executePage('amap/contract:doCreateProduct', $input), 'le référent compose un contrat archivé');

	}

	public function testPreselectedProductStaysInTheFarm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE);

		$this->connect(self::USER);

		$eProductElsewhere = $this->product(5.0, $this->getStructure($this->structureSecond));

		foreach([$this->userProducer => 'producteur', $this->userEmployee => 'référent'] as $user => $actor) {

			$this->connectAs($user);

			foreach(['createProduct', 'createProductPrice'] as $route) {

				[$action] = $this->executePage('amap/contract:'.$route, ['id' => $eContract['id'], 'product' => $eProductElsewhere['id']], 'GET');

				$this->assertEquals(\NotExpectedAction::class, $action, $route.' lit pour le '.$actor.' un produit d\'une autre ferme');

			}

		}

	}

	/** Un catalogue de la ferme aux professionnels, par le même chemin que `ownCatalog()`. */
	private function proCatalog(): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->getStructure($this->structureFirst)]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => 'zzTest pro '.uniqid(),
			'type' => \catalog\Catalog::PRO,
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

		$this->inStructure($eCatalog['structure'], fn() => \catalog\CatalogLib::create($eCatalog));

		return $eCatalog;

	}

	/**
	 * Le référent ne modifie ni ne retire la ligne, et la fiche côté collectif ne lui en propose pas la
	 * roue ; le producteur la modifie toujours.
	 */
	private function assertLineKeptByTheProducer(Contract $eContract, ContractProduct $eContractProduct, \product\Product $eProductFree, string $case): void {

		$number = ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'];

		$this->connectAs($this->userEmployee);

		$routes = $this->getComposeRoutes($eContract, $eContractProduct, $eProductFree);

		foreach(['updateProduct', 'doUpdateProduct', 'doDeleteProduct'] as $route) {
			[$input, $method, $right] = $routes[$route];
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/contract:'.$route, $input, $method), $route.' s\'ouvre au référent sur '.$case);
		}

		$this->assertEquals($number, ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité d\'une ligne sur '.$case.' change sous le référent');

		$eProducer = $this->producer($eContract);
		$pathAmap = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits';

		$this->assertFalse($this->getSheetLine($pathAmap, $eContractProduct['product'])->assertUpdate(), 'la fiche propose au référent la roue d\'une ligne sur '.$case);

		$this->connectAs($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/contract:updateProduct', ['id' => $eContractProduct['id']], 'GET'), 'la roue d\'une ligne sur '.$case.' est refusée au producteur');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '3']), 'la modification d\'une ligne sur '.$case.' est refusée au producteur');

	}

	/** La ligne de ce produit sur la fiche du contrat, telle que la page la prépare. */
	private function getSheetLine(string $path, \product\Product $eProduct): ContractProduct {

		$cContractProduct = $this->viewData($path)->eContract['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct));

		// Une exception et non une assertion : sans la ligne, rien de ce que l'appelant vérifie ensuite
		// n'a de sens, et la méthode s'arrête sur cette phrase plutôt que sur une porte qui lève.
		if($cContractProduct->count() !== 1) {
			throw new \Exception('la fiche ne porte pas une et une seule ligne du produit '.$eProduct['id']);
		}

		return $cContractProduct->first();

	}

	/** L'exemple de panier que la page prépare pour le produit présélectionné. */
	private function getExample(string $route, array $input): \Collection {

		$action = $this->executePageAction('amap/contract:'.$route, $input, 'GET');
		$this->assertEquals(\ViewAction::class, get_class($action), $route.' ne rend pas sa vue');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eContractProduct['product']['cItemIngredient'];

	}

}
?>
