<?php
namespace amap;

/**
 * La troisième marche du tunnel de contrat, celle des produits.
 *
 * Ce qui s'y prouve :
 * 1. l'état vide mène chaque carte à la période avec son profil, des deux côtés ;
 * 2. la marche s'ouvre sur l'un de trois cas, selon le nombre de produits que le contrat porte ou
 *    peut recevoir : aucun, la ligne de saisie seule ; moins de `ContractProduct::LIST_MAX`, chacun
 *    son rang, coché s'il est au contrat ; au-delà, les rangs du contrat et la recherche ;
 * 3. « Continuer » n'écrit que les rangs cochés, et refuse le produit d'une autre structure ;
 * 4. la ligne de saisie crée le produit et sa ligne, ou rend ses refus ;
 * 5. « Plus de champs » ouvre le panneau sur ce que la ligne de saisie porte ;
 * 6. les bornes d'une commande par date portent l'unité de vente du produit, partout où elles se
 *    saisissent.
 *
 * Décor : `SubscriptionFixtureTest` sans sa scène, l'AMAP et ses distributions, le rattachement de
 * `structureFirst`, qui tient toutes les dates. La structure du décor n'a aucun produit à vendre en
 * début de test, chaque test étant annulé à la fin : le compte des produits est celui que le test
 * pose.
 *
 * Lancement : dev/test package=amap file=ContractTunnelProducts
 */
class ContractTunnelProductsTest extends SubscriptionFixtureTest {

	public function testEachCardOfTheEmptyListOpensThePeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer] = $this->heldScene();

		$eStructureProducer = $eProducer['producer'];

		$this->forgetSeed();
		$list = $this->renderView($this->producerPath($eProducer).'/contrats', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats');

		$this->assertEquals(
			[TRUE, TRUE],
			[
				str_contains($list, 'href="'.ContractUi::urlCreate($eStructureProducer, $eProducer, Contract::SEASON_BASKET).'"'),
				str_contains($list, 'href="'.ContractUi::urlCreate($eStructureProducer, $eProducer, Contract::ORDER_BY_DATE).'"')
			],
			'côté producteur, chaque carte mène à la période avec son profil'
		);

		$this->assertEquals(
			Contract::SEASON_BASKET,
			$this->viewData($this->producerPath($eProducer).'/contrats/creer', ['profile' => Contract::SEASON_BASKET])->eContract['profile'],
			'la carte des livraisons régulières n\'ouvre pas la période sur son profil'
		);

		// Arrivé par la carte de la commande par date, « Le type de contrat » ramène à la première marche, qui
		// coche ce profil et non le premier.
		$back = ContractUi::urlCreateProfile($eStructureProducer, $eProducer, Contract::ORDER_BY_DATE);

		$this->forgetSeed();
		$period = $this->renderView($this->producerPath($eProducer).'/contrats/creer', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/creer', ['profile' => Contract::ORDER_BY_DATE]);

		$choice = $this->viewData($this->producerPath($eProducer).'/contrats/creer', ['profile' => Contract::ORDER_BY_DATE, 'etape' => 'profil']);
		$next = $this->viewData($this->producerPath($eProducer).'/contrats/creer', ['profile' => Contract::ORDER_BY_DATE]);

		$this->assertEquals(
			[TRUE, 1, Contract::ORDER_BY_DATE, 2],
			[
				str_contains($period, 'href="'.$back.'"'),
				$choice->step,
				$choice->profile,
				$next->step
			],
			'le retour à la première marche ne coche pas le profil choisi sur la carte'
		);

		$this->connect(self::USER);
		$this->forgetSeed();

		$list = $this->renderView('ferme/'.$eStructureAmap['id'].'/producteurs/'.$eProducer['id'].'/contrats', 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats');

		$this->assertEquals(
			[TRUE, TRUE],
			[
				str_contains($list, 'href="'.ContractUi::urlCreate($eStructureAmap, $eProducer, Contract::SEASON_BASKET).'"'),
				str_contains($list, 'href="'.ContractUi::urlCreate($eStructureAmap, $eProducer, Contract::ORDER_BY_DATE).'"')
			],
			'côté collectif, chaque carte mène à la période avec son profil'
		);

	}

	public function testTheProductsStepOpensOnOneOfThreeCases(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);

		// Chaque cas qui suit compte les produits qu'il pose : la structure du décor ne doit en porter
		// aucun à vendre en entrant.
		// Une structure au-delà du seuil laisserait aussi la liste des candidats vide : `productsListed`
		// les distingue.
		$eContractRead = $this->viewData($this->productsPath($eContract))->eContract;
		$this->assertTrue(
			$eContractRead['productsListed'] and $eContractRead['cContractProductCandidate']->empty(),
			'le décor : la structure productrice porte déjà des produits à vendre, et les cas sous le seuil ne comptent plus ce qu\'ils posent'
		);

		$eProductLine = $this->product();
		$eProductFree = $this->product();

		// Deux produits, aucun encore au contrat : deux rangs décochés.
		$this->forgetSeed();
		$step = $this->renderProducts($eContract);

		$this->assertEquals(
			[TRUE, FALSE, FALSE],
			[
				str_contains($step, 'name="product['.$eProductLine['id'].']"'),
				$this->isChecked($step, $eProductLine),
				$this->isChecked($step, $eProductFree)
			],
			'sous le seuil et sans ligne, la marche coche un rang'
		);

		// L'un au contrat : un seul rang coché.
		$this->line($eContract, $eProductLine, new \catalog\Catalog());

		$this->forgetSeed();
		$step = $this->renderProducts($eContract);

		$this->assertEquals(
			[TRUE, TRUE, FALSE],
			[
				$this->viewData($this->productsPath($eContract))->eContract['productsListed'],
				$this->isChecked($step, $eProductLine),
				$this->isChecked($step, $eProductFree)
			],
			'sous le seuil, chaque produit n\'a pas son rang, coché s\'il est au contrat'
		);

		// Le rang décoché part avec ses champs désactivés : le navigateur ne les poste pas.
		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="number\['.$eProductFree['id'].'\]")(?=[^>]*disabled="disabled")[^>]*>/', $step), 'la quantité d\'un rang décoché n\'est pas désactivée');
		$this->assertEquals(0, preg_match('/<input(?=[^>]*name="number\['.$eProductLine['id'].'\]")(?=[^>]*disabled)[^>]*>/', $step), 'la quantité d\'un rang coché est désactivée');

		// Le seuil atteint : la marche ne porte plus que la ligne du contrat, et cherche les autres.
		$products = 2;

		while($products < ContractProduct::LIST_MAX) {
			$this->product();
			$products++;
		}

		$this->forgetSeed();
		$step = $this->renderProducts($eContract);

		$this->assertEquals(
			[FALSE, TRUE, FALSE],
			[
				$this->viewData($this->productsPath($eContract))->eContract['productsListed'],
				$this->isChecked($step, $eProductLine),
				str_contains($step, 'name="product['.$eProductFree['id'].']"')
			],
			'au seuil, la marche ne porte pas les seules lignes du contrat et la recherche'
		);

		// Au seuil et sans ligne : la recherche seule, sans liste.
		$eContractEmpty = $this->heldContract($eProducer, $cDistribution);

		$this->forgetSeed();

		$this->assertFalse($this->viewData($this->productsPath($eContractEmpty))->eContract['productsListed'], 'au seuil et sans ligne, la marche liste encore les produits au lieu de la recherche');

	}

	public function testContinueWritesTheCheckedRowsOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);

		$eProductKept = $this->product();
		$eProductUnchecked = $this->product();
		$eProductChecked = $this->product();

		$this->line($eContract, $eProductKept, new \catalog\Catalog());
		$this->line($eContract, $eProductUnchecked, new \catalog\Catalog());

		// Ce que le navigateur poste : les champs des rangs cochés, ceux d'un rang décoché étant désactivés.
		$input = ['id' => $eContract['id'], 'origin' => 'tunnel'];

		foreach([$eProductKept, $eProductChecked] as $eProduct) {
			$input['product'][$eProduct['id']] = (string)$eProduct['id'];
			$input['catalog'][$eProduct['id']] = '';
			$input['number'][$eProduct['id']] = '2';
		}

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/contract:doUpdateProducts', $input)[0], 'les rangs cochés ne passent pas la marche');

		$this->assertEquals(
			[$eProductKept['id'] => 2.0, $eProductChecked['id'] => 2.0],
			$this->numbers($eContract),
			'la marche n\'écrit pas les seuls rangs cochés'
		);

		// Le produit d'une autre structure, posté à la main, est refusé, et rien n'est écrit.
		$this->connect(self::USER);
		$eProductOther = $this->product(eStructure: $this->getStructure($this->structureSecond));
		$this->connect($this->userProducer);

		$input['product'][$eProductOther['id']] = (string)$eProductOther['id'];
		$input['catalog'][$eProductOther['id']] = '';
		$input['number'][$eProductOther['id']] = '1';

		[$class, $fail] = $this->executePage('amap/contract:doUpdateProducts', $input);

		$this->assertEquals([\FailAction::class, TRUE], [$class, str_contains((string)$fail, 'product.sellable')], 'le produit d\'une autre structure n\'est pas refusé : '.$fail);
		$this->assertEquals(
			[$eProductKept['id'] => 2.0, $eProductChecked['id'] => 2.0],
			$this->numbers($eContract),
			'le refus a écrit une ligne'
		);

	}

	public function testTheEntryCreatesTheProductAndItsLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);

		$name = 'zzTest saisie '.uniqid();

		// Ce que la ligne de saisie poste, `vat` compris quand la structure en déclare.
		$input = [
			'id' => $eContract['id'],
			'origin' => 'tunnel',
			'name' => $name,
			'profile' => \product\Product::FOOD,
			'privatePrice' => '4.5',
			'number' => '2',
			'vat' => '2'
		];

		$refused = function(array $changes) use ($input): ?string {
			[$class, $fail] = $this->executePage('amap/contract:doCreateNewProduct', $changes + $input);
			return ($class === \FailAction::class) ? $fail : $class;
		};

		$this->assertTrue(str_contains((string)$refused(['name' => '']), 'Product::name'), 'un produit sans nom n\'est pas refusé');
		$this->assertTrue(str_contains((string)$refused(['privatePrice' => '-1']), 'ContractProduct::product.price'), 'un prix négatif n\'est pas refusé');
		$this->assertEquals([], $this->numbers($eContract), 'un refus a écrit une ligne');

		$this->assertEquals(\ViewAction::class, $this->executePage('amap/contract:doCreateNewProduct', $input)[0], 'la saisie ne rend pas le rang ajouté');

		$cContractProduct = ContractProductLib::getByContract($eContract);

		$this->assertEquals(
			[1, $name, 4.5, 2.0],
			[$cContractProduct->count(), $cContractProduct->first()['product']['name'], (float)$cContractProduct->first()['product']['privatePrice'], (float)$cContractProduct->first()['number']],
			'la saisie ne crée pas le produit et sa ligne'
		);

		$this->assertTrue(str_contains((string)$refused([]), 'ContractProduct::product.homonym'), 'le même envoi rejoué crée un second produit');

	}

	public function testMoreFieldsOpensThePanelOnTheEntry(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);

		$data = $this->panelData($eContract, ['new' => '1', 'name' => 'Pain de seigle', 'profile' => \product\Product::FOOD, 'privatePrice' => '4.2', 'number' => '3']);

		$this->assertEquals(
			['Pain de seigle', \product\Product::FOOD, 4.2, 3.0],
			[$data->eProductNew['name'], $data->eProductNew['profile'], (float)$data->eProductNew['privatePrice'], (float)$data->eContractProduct['number']],
			'le panneau ne reprend pas ce que la ligne de saisie porte'
		);

		$body = new ContractProductUi()->create($data->e, $data->eContractProduct, $data->properties, $data->cProduct, $data->ccOffer, $data->cUnit, $data->eProductNew)->body;

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="profile")(?=[^>]*value="'.\product\Product::FOOD.'")(?=[^>]*checked="checked")[^>]*>/', $body), 'le panneau ne coche pas le type reçu');
		$this->assertTrue(str_contains($body, 'value="Pain de seigle"'), 'le panneau ne reprend pas le nom reçu');

		$data = $this->panelData($eContract, ['new' => '1', 'profile' => 'inconnu', 'privatePrice' => 'abc']);

		$this->assertEquals([NULL, NULL], [$data->eProductNew['profile'], $data->eProductNew['privatePrice']], 'le panneau reprend une valeur que sa propriété refuse');

	}

	/**
	 * Sur une commande par date, la ligne de saisie porte un minimum et un maximum par date au lieu
	 * d'une quantité : « Plus de champs » les passe au panneau, qui les rend en champs du formulaire
	 * qu'il poste, et la création écrit les deux bornes sur la ligne.
	 */
	public function testMoreFieldsCarriesTheBoundsOfAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$data = $this->panelData($eContract, ['new' => '1', 'name' => 'Pain aux noix', 'profile' => \product\Product::FOOD, 'privatePrice' => '5.2', 'orderMin' => '2', 'orderMax' => '6']);

		$this->assertEquals(
			[2.0, 6.0],
			[(float)$data->eContractProduct['orderMin'], (float)$data->eContractProduct['orderMax']],
			'le panneau ne reprend pas les bornes que la ligne de saisie porte'
		);

		// Le nom des champs est celui que `doCreateNewProduct` lit (`ContractProductLib::getPropertiesQuantity()`).
		$body = new ContractProductUi()->create($data->e, $data->eContractProduct, $data->properties, $data->cProduct, $data->ccOffer, $data->cUnit, $data->eProductNew)->body;

		foreach(['orderMin' => '2', 'orderMax' => '6'] as $property => $value) {
			$this->assertEquals(1, preg_match('/<input(?=[^>]*name="'.$property.'")(?=[^>]*value="'.$value.'")[^>]*>/', $body), 'le panneau ne pose pas le champ '.$property.' reçu');
		}

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="privatePrice")(?=[^>]*value="5\.20")[^>]*>/', $body), 'le panneau ne rend pas au centime le prix reçu');

		// Un prix plus fin que le centime garde ses décimales : arrondi, il serait écrit autrement que tapé.
		$dataFine = $this->panelData($eContract, ['new' => '1', 'name' => 'Pain aux noix', 'profile' => \product\Product::FOOD, 'privatePrice' => '4.805']);
		$bodyFine = new ContractProductUi()->create($dataFine->e, $dataFine->eContractProduct, $dataFine->properties, $dataFine->cProduct, $dataFine->ccOffer, $dataFine->cUnit, $dataFine->eProductNew)->body;

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="privatePrice")(?=[^>]*value="4\.805")[^>]*>/', $bodyFine), 'le panneau arrondit le prix reçu');

		// Ouvert depuis l'onglet Produits, le même panneau a aussi l'onglet « Produit existant », qui
		// demande les mêmes bornes, que `doCreateProduct` construit aussi.
		$this->product();

		$dataExisting = $this->panelData($eContract, []);
		$bodyExisting = new ContractProductUi()->create($dataExisting->e, $dataExisting->eContractProduct, $dataExisting->properties, $dataExisting->cProduct, $dataExisting->ccOffer, $dataExisting->cUnit, $dataExisting->eProductNew)->body;

		$this->assertEquals(1, preg_match('/contract:doCreateProduct".*?<\/form>/s', $bodyExisting, $match), 'témoin : le formulaire du produit existant manque');

		foreach(['orderMin', 'orderMax'] as $property) {
			$this->assertTrue(str_contains($match[0], 'name="'.$property.'"'), 'le produit existant ne demande pas le champ '.$property);
		}

		$data = $this->panelData($eContract, ['new' => '1', 'orderMin' => 'abc', 'orderMax' => '-1']);

		$this->assertEquals([NULL, NULL], [$data->eContractProduct['orderMin'], $data->eContractProduct['orderMax']], 'le panneau reprend une borne que sa propriété refuse');

		$name = 'zzTest bornes '.uniqid();

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/contract:doCreateNewProduct', [
			'id' => $eContract['id'],
			'name' => $name,
			'profile' => \product\Product::FOOD,
			'privatePrice' => '5.2',
			'orderMin' => '2',
			'orderMax' => '6',
			'vat' => '2'
		])[0], 'le panneau ne crée pas le produit');

		$eContractProduct = ContractProductLib::getByContract($eContract)->first();

		$this->assertEquals(
			[$name, 2.0, 6.0],
			[$eContractProduct['product']['name'], (float)$eContractProduct['orderMin'], (float)$eContractProduct['orderMax']],
			'le panneau n\'écrit pas les bornes sur la ligne'
		);

	}

	/**
	 * Les bornes d'une commande par date portent l'unité de vente du produit en suffixe : chaque écran
	 * où elles se saisissent prépare l'unité du produit de la ligne, que le rendu lit. L'onglet
	 * « Nouveau produit » pose leur groupe sans unité, que le script remplit quand l'unité change, et
	 * la recherche du champ Produit lui donne celle du produit choisi. Le suffixe lui-même se juge
	 * dans Chrome.
	 */
	public function testTheBoundsCarryTheSaleUnit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $cDistribution] = $this->heldScene();

		$eContract = $this->heldContract($eProducer, $cDistribution);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		// La botte a deux formes distinctes, « botte » et « bte » : la recherche dit laquelle elle donne.
		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eUnit = $this->inStructure($eStructureFirst, fn() => \product\UnitLib::getOneByStructure($eStructureFirst, 'bunch'));

		if($this->assertDecorPresent($eUnit->notEmpty(), 'l\'unité bunch de la structure productrice') === FALSE) {
			return;
		}

		$eProduct = $this->product();
		$eProduct['unit'] = $eUnit;

		// Sans `build()`, qui jugerait un formulaire de produit : le décor veut seulement un produit
		// vendu à la botte, ce que `product()` de la fixture ne pose pas.
		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->select(['unit'])->update($eProduct));

		$eProductBare = $this->product();

		$this->forgetSeed();
		$cContractProductCandidate = $this->viewData($this->productsPath($eContract))->eContract['cContractProductCandidate'];

		$this->assertTrue(
			$cContractProductCandidate->offsetExists($eProduct['id']) and $cContractProductCandidate[$eProduct['id']]['product']['unit']->is($eUnit),
			'la marche ne prépare pas l\'unité du produit de ses bornes'
		);

		// Le panneau d'ajout ouvert sur le produit à la botte : l'onglet du produit existant a son unité.
		$data = $this->panelData($eContract, ['product' => $eProduct['id']]);

		$this->assertTrue($data->eContractProduct['product']['unit']->is($eUnit), 'le panneau d\'ajout ne prépare pas l\'unité du produit existant');

		// La recherche du champ Produit donne au script l'unité en toutes lettres, et rien sans unité.
		$action = $this->executePageAction('amap/contract:queryProduct', ['id' => $eContract['id'], 'query' => '']);
		$results = ContractProductUi::getAutocompleteResults(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProduct);
		$units = array_column($results, 'unit', 'value');

		$this->assertEquals(
			['botte', ''],
			[$units[$eProduct['id']] ?? NULL, $units[$eProductBare['id']] ?? NULL],
			'la recherche ne donne pas l\'unité du produit choisi'
		);

		$eContractProduct = $this->line($eContract, $eProduct, new \catalog\Catalog(), NULL);

		$action = $this->executePageAction('amap/contract:updateProduct', ['id' => $eContractProduct['id']], 'GET');
		$dataUpdate = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($dataUpdate->e['product']['unit']->is($eUnit), '« Modifier le produit du contrat » ne prépare pas l\'unité du produit');

	}

	/**
	 * L'AMAP du décor et ses distributions, le rattachement de `structureFirst` qui en tient toutes les dates,
	 * joué au nom du producteur.
	 *
	 * @return array{0: \structure\Structure, 1: Producer, 2: \Collection}
	 */
	private function heldScene(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 4);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$this->connect($this->userProducer);

		return [$eStructureAmap, $eProducer, $cDistribution];

	}

	private function heldContract(Producer $eProducer, \Collection $cDistribution): Contract {

		return $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

	}

	/** La case du rang du produit, cochée ou non ; FALSE aussi quand le rang manque. */
	private function isChecked(string $html, \product\Product $eProduct): bool {

		if(preg_match('/<input(?=[^>]*type="checkbox")(?=[^>]*name="product\['.$eProduct['id'].'\]")[^>]*>/', $html, $match) === 0) {
			return FALSE;
		}

		return str_contains($match[0], 'checked="checked"');

	}

	/** Les quantités des lignes du contrat, par produit. */
	private function numbers(Contract $eContract): array {

		$numbers = [];

		foreach(ContractProductLib::getByContract($eContract) as $eContractProduct) {
			$numbers[$eContractProduct['product']['id']] = (float)$eContractProduct['number'];
		}

		ksort($numbers);

		return $numbers;

	}

	/** Ce que prépare le panneau d'ajout d'un produit. */
	private function panelData(Contract $eContract, array $get): \stdClass {

		$action = $this->executePageAction('amap/contract:createProduct', ['id' => $eContract['id']] + $get, 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function productsPath(Contract $eContract): string {
		return 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/produits';
	}

	private function renderProducts(Contract $eContract): string {
		return $this->renderView($this->productsPath($eContract), 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits');
	}

	private function producerPath(Producer $eProducer): string {
		return 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'];
	}

}
?>
