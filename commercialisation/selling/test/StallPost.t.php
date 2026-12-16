<?php
namespace selling;

/**
 * Ce que poste l'étal (`StallUi`) : les champs lus dans le gabarit d'une carte, saisis comme le pavé les écrit, puis
 * construits par `ItemLib::buildFromInput()` et créés comme `item.p.php` le fait. Le serveur ne connaît pas l'étal :
 * chaque cas dit qu'il reçoit ce qu'il recevait de la liste, valeurs négatives et refus compris.
 *
 * Lancement : dev/test package=selling file=StallPost
 */
class StallPostTest extends StallFixtureTest {

	/** item.p.php doCreateCollection, sur les champs saisis. */
	private function post(Sale $eSale, array $cards): \Collection {
		return ItemLib::buildFromInput($eSale, $this->getInput($cards), TRUE);
	}

	private function create(Sale $eSale, array $cards): bool {

		$fw = new \FailWatch();

		$cItem = $this->post($eSale, $cards);

		if($fw->ko()) {
			$this->assertFail('refusé : '.json_encode($fw->get()));
			return FALSE;
		}

		ItemLib::createCollection($eSale, $cItem);

		return TRUE;

	}

	private function assertRefused(Sale $eSale, array $cards, string $fail): void {

		$fw = new \FailWatch();
		$this->post($eSale, $cards);
		$this->assertTrue($fw->has($fail), $fail.' attendu : '.json_encode($fw->get()));

	}

	/**
	 * sale.p.php doCreate et doCreateCollection : la vente se construit avec les champs de l'étal, une fois par client,
	 * comme la page le fait pour chacun des clients cochés.
	 */
	private function createSales(array $customers, array $cards): \Collection {

		$eSaleReference = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'shopDate' => SaleLib::getShopDateForCreate($this->eStructure, NULL),
		]);

		$properties = SaleLib::getPropertiesCreate()($eSaleReference);

		$input = [
			'deliveredAt' => \Clock::date(),
			'source' => 'sale-direct',
			'preparationStatus' => Sale::CONFIRMED,
		] + $this->getInput($cards);

		$cSale = new \Collection();

		foreach($customers as $eCustomer) {

			$fw = new \FailWatch();

			$eSale = clone $eSaleReference;
			$eSale->build($properties, ['customer' => $eCustomer['id']] + $input, new \PropertyList('create'));

			if($fw->ko()) {
				$this->assertFail('vente refusée : '.json_encode($fw->get()));
				return new \Collection();
			}

			SaleLib::create($eSale);

			$cSale[] = $eSale;

		}

		return $cSale;

	}

	/** La création d'une vente poste les champs de l'étal, et la vente naît avec ses articles. */
	public function testCreateSale(): void {

		$eCustomer = $this->getCustomerOther();
		$eProduct = $this->createProductPiece('Salade de la création', 1.2);

		$xpath = $this->renderCreate($eCustomer);

		$cSale = $this->createSales([$eCustomer], [$this->typeCard($xpath, $eProduct, ['number' => 3])]);

		if($cSale->empty()) {
			return;
		}

		$eItem = $this->getItems($cSale->first())[$eProduct['id']];

		$this->assertEquals(3.0, $eItem['number']);
		$this->assertEquals(3.6, $eItem['price'], '3 p. à 1,20 €');

	}

	/**
	 * La gamme d'une caisse : une carte retenue sans quantité poste son prix, une autre une quantité prévue, et aucune ne
	 * poste de montant, son champ étant désactivé. La caisse naît avec les deux articles à leur prix, sans montant, et la quantité prévue reste sur le sien.
	 */
	public function testCreateMarketRange(): void {

		$eCustomer = $this->getCustomerOther();
		$eProductKept = $this->createProductPiece('Radis de la gamme', 1.5);
		$eProductPlanned = $this->createProductPiece('Poireau de la gamme', 2.0);

		$xpath = $this->renderCreate($eCustomer, Sale::MARKET);

		$this->assertEquals(1, $xpath->query('//*[@id="stall-card-'.$eProductKept['id'].'"]//template//input[@name="price['.$eProductKept['id'].']"][@disabled]')->length, 'le montant désactivé');

		// Un champ désactivé n'est pas posté
		$withoutPrice = fn(array $fields) => array_filter($fields, fn(string $name) => str_starts_with($name, 'price[') === FALSE, ARRAY_FILTER_USE_KEY);

		$fieldsKept = $withoutPrice($this->getCardFields($xpath, $eProductKept));

		$this->assertEquals('', $fieldsKept['number['.$eProductKept['id'].']'] ?? NULL, 'retenue sans quantité');

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::MARKET,
			'shopDate' => SaleLib::getShopDateForCreate($this->eStructure, NULL),
		]);

		$input = [
			'customer' => $eCustomer['id'],
			'deliveredAt' => \Clock::date(),
			'source' => 'sale-direct',
			'preparationStatus' => Sale::CONFIRMED,
		] + $this->getInput([$fieldsKept, $withoutPrice($this->typeCard($xpath, $eProductPlanned, ['number' => 12]))]);

		$fw = new \FailWatch();

		$eSale->build(SaleLib::getPropertiesCreate()($eSale), $input, new \PropertyList('create'));

		if($fw->ko()) {
			$this->assertFail('caisse refusée : '.json_encode($fw->get()));
			return;
		}

		SaleLib::create($eSale);

		$cItem = $this->getItems($eSale);

		$this->assertEquals([$eProductKept['id'], $eProductPlanned['id']], array_keys($cItem->getArrayCopy()), 'les deux produits retenus');
		$this->assertEquals([NULL, 1.5, NULL], [$cItem[$eProductKept['id']]['number'], $cItem[$eProductKept['id']]['unitPrice'], $cItem[$eProductKept['id']]['price']], 'à son prix, sans quantité ni montant');
		$this->assertEquals([12.0, 2.0, NULL], [$cItem[$eProductPlanned['id']]['number'], $cItem[$eProductPlanned['id']]['unitPrice'], $cItem[$eProductPlanned['id']]['price']], 'la quantité prévue, sans montant');

	}

	/** Deux clients cochés : la même saisie fait une vente à chacun. */
	public function testCreateSaleTwoCustomers(): void {

		$eCustomer = $this->getCustomerOther();
		$eCustomerOther = $this->getCustomer();
		$eProduct = $this->createProductPiece('Salade des deux clients', 1.2);

		$xpath = $this->renderCreate($eCustomer);

		$cSale = $this->createSales([$eCustomer, $eCustomerOther], [$this->typeCard($xpath, $eProduct, ['number' => -2])]);

		$this->assertEquals(2, $cSale->count());

		foreach($cSale as $eSale) {
			$this->assertEquals(-2.4, $this->getItems($eSale)[$eProduct['id']]['price'], 'un retour de 2 p. à chacun');
		}

	}

	/** Les valeurs enregistrées des articles d'une vente, par produit. */
	private function getValues(Sale $eSale): array {

		$values = [];

		foreach($this->getItems($eSale) as $product => $eItem) {
			$values[$product] = [$eItem['number'], $eItem['unitPrice'], $eItem['price'], $eItem['locked']];
		}

		ksort($values);

		return $values;

	}

	/** Une composition de deux produits créée par l'étal, prête à être modifiée. */
	private function createCompositionWithTwo(): array {

		$eComposition = $this->createComposition('Panier de l\'étal', 12.0);
		$eProductKept = $this->createProductPiece('Salade du panier', 1.2);
		$eProductRemoved = $this->createProductPiece('Radis du panier', 1.5);

		$eSale = $this->prepareCompositionCreate($eComposition);
		$xpath = $this->renderComposition($eSale);

		$eSale = $this->createCompositionFromInput($eSale, ['deliveredAt' => $this->getCompositionDay()] + $this->getInput([
			$this->typeCard($xpath, $eProductKept, ['number' => 2]),
			$this->typeCard($xpath, $eProductRemoved, ['number' => 3]),
		]));

		return [$eSale, $eProductKept, $eProductRemoved];

	}

	/** La composition créée par l'étal naît avec ses articles ; modifiée, le bon retiré d'une ligne perd cet article. */
	public function testCompositionCreatedThenModified(): void {

		[$eSale, $eProductKept, $eProductRemoved] = $this->createCompositionWithTwo();

		if($eSale->empty()) {
			return;
		}

		$cItem = $this->getItems($eSale);
		$this->assertEquals([2.0, 3.0], [$cItem[$eProductKept['id']]['number'], $cItem[$eProductRemoved['id']]['number']]);

		// La corbeille retire la ligne du bon, et ses champs avec elle
		$fields = $this->getTicketFields($this->renderComposition($this->prepareCompositionUpdate($eSale)));
		$fields = array_filter($fields, fn(string $name) => preg_match('/\['.$eProductRemoved['id'].'\]/', $name) === 0, ARRAY_FILTER_USE_KEY);

		$fw = $this->updateCompositionFromInput($eSale, $this->getInput([$fields]));
		$this->assertTrue($fw->ok(), (string)$fw);

		$cItem = $this->getItems($eSale);
		$this->assertEquals([$eProductKept['id']], $cItem->getKeys(), 'seul le produit gardé reste au panier');
		$this->assertEquals(2.0, $cItem[$eProductKept['id']]['number']);

	}

	/**
	 * Une composition modifiée sans aucun geste garde ses articles, aux valeurs enregistrées et non au prix du jour : le bon
	 * préchargé les poste tels quels, alors que la modification remplace tous les articles.
	 */
	public function testCompositionModifiedWithoutGesture(): void {

		[$eSale, $eProductKept, $eProductRemoved] = $this->createCompositionWithTwo();

		if($eSale->empty()) {
			return;
		}

		$before = $this->getValues($eSale);

		$eProductKept['privatePrice'] = 9.9;
		\product\ProductLib::update($eProductKept, ['privatePrice']);

		$fields = $this->getTicketFields($this->renderComposition($this->prepareCompositionUpdate($eSale)));

		$fw = $this->updateCompositionFromInput($eSale, $this->getInput([$fields]));
		$this->assertTrue($fw->ok(), (string)$fw);

		$after = $this->getValues($eSale);

		$this->assertEquals($before, $after, 'mêmes articles, mêmes valeurs');
		$this->assertEquals(1.2, $after[$eProductKept['id']][1], 'le prix enregistré, pas le prix du jour');

	}

	/** Vente au professionnel : deux colis du colisage du produit, au prix du professionnel. */
	public function testProPackages(): void {

		$eProduct = $this->getProduct();
		$eSale = $this->createSaleDraft($this->getCustomerPro());
		$xpath = $this->renderCreateCollection($eSale);

		if($this->create($eSale, [$this->typeCard($xpath, $eProduct, ['number' => 2])]) === FALSE) {
			return;
		}

		$eItem = $this->getItems($eSale)[$eProduct['id']];

		$this->assertEquals(2.0, $eItem['number']);
		$this->assertEquals(10.0, $eItem['packaging']);
		$this->assertEquals(1.9, $eItem['unitPrice']);
		$this->assertEquals(38.0, $eItem['price'], '2 colis de 10 kg à 1,90 €');

	}

	/** Vente au particulier : une pesée au kilo et une unité, sur deux cartes. */
	public function testPrivateWeightAndPiece(): void {

		$eProductKg = $this->getProduct();
		$eProductPiece = $this->createProductPiece('Salade du décor', 1.2);
		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		if($this->create($eSale, [
			$this->typeCard($xpath, $eProductKg, ['number' => 1.25]),
			$this->typeCard($xpath, $eProductPiece, ['number' => 1]),
		]) === FALSE) {
			return;
		}

		$cItem = $this->getItems($eSale);

		$this->assertEquals(1.25, $cItem[$eProductKg['id']]['number']);
		$this->assertEquals(NULL, $cItem[$eProductKg['id']]['packaging']);
		$this->assertEquals(3.38, $cItem[$eProductKg['id']]['price'], '1,25 kg à 2,70 €');
		$this->assertEquals(1.2, $cItem[$eProductPiece['id']]['price']);

	}

	/** Un retour, une consigne et un avoir : quantité, prix unitaire et montant négatifs sous chaque cadenas, et la vente au total négatif. */
	public function testNegativeValues(): void {

		$eProductReturn = $this->createProductPiece('Retour du décor', 6.0);
		$eProductDeposit = $this->createProductPiece('Consigne de bocal du décor', -0.5);
		$eProductAmount = $this->createProductPiece('Avoir à montant du décor', 4.0);
		$eProductNumber = $this->createProductPiece('Avoir à quantité du décor', -0.5);
		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		if($this->create($eSale, [
			// Montant calculé : −2 × 6,00
			$this->typeCard($xpath, $eProductReturn, ['number' => -2]),
			// Le prix de la consigne arrive négatif de la carte
			$this->typeCard($xpath, $eProductDeposit, ['number' => 4]),
			// Prix unitaire calculé : −12 / 3
			$this->typeCard($xpath, $eProductAmount, ['locked' => Item::UNIT_PRICE, 'number' => 3, 'price' => -12]),
			// Quantité calculée : −12 / −0,50
			$this->typeCard($xpath, $eProductNumber, ['locked' => Item::NUMBER, 'number' => '', 'price' => -12]),
		]) === FALSE) {
			return;
		}

		$cItem = $this->getItems($eSale);

		$this->assertEquals([-2.0, 6.0, -12.0], [$cItem[$eProductReturn['id']]['number'], $cItem[$eProductReturn['id']]['unitPrice'], $cItem[$eProductReturn['id']]['price']]);
		$this->assertEquals([4.0, -0.5, -2.0], [$cItem[$eProductDeposit['id']]['number'], $cItem[$eProductDeposit['id']]['unitPrice'], $cItem[$eProductDeposit['id']]['price']]);
		$this->assertEquals([3.0, -4.0, -12.0], [$cItem[$eProductAmount['id']]['number'], $cItem[$eProductAmount['id']]['unitPrice'], $cItem[$eProductAmount['id']]['price']]);
		$this->assertEquals([24.0, -0.5, -12.0], [$cItem[$eProductNumber['id']]['number'], $cItem[$eProductNumber['id']]['unitPrice'], $cItem[$eProductNumber['id']]['price']]);

		$eSale = SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['priceIncludingVat'] < 0, 'la vente a un total négatif : '.$eSale['priceIncludingVat']);

	}

	/** Une remise sur un prix négatif : même règle que le serveur, sans borne. */
	public function testDiscountOnNegativePrice(): void {

		$eProduct = $this->createProductPiece('Consigne de bocal du décor', -0.5);
		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		if($this->create($eSale, [$this->typeCard($xpath, $eProduct, ['number' => 2, 'unitPriceDiscount' => -0.8])]) === FALSE) {
			return;
		}

		$eItem = $this->getItems($eSale)[$eProduct['id']];

		$this->assertEquals(-0.8, $eItem['unitPrice']);
		$this->assertEquals(-0.5, $eItem['unitPriceInitial']);
		$this->assertEquals(-1.6, $eItem['price']);

	}

	/** Une quantité nulle : refusée quand le prix unitaire en est déduit, acceptée sinon. */
	public function testZeroQuantity(): void {

		$eProduct = $this->createProductPiece('Salade du décor', 1.2);
		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);
		$id = $eProduct['id'];

		$this->assertRefused($eSale, [$this->typeCard($xpath, $eProduct, ['locked' => Item::UNIT_PRICE, 'number' => 0, 'price' => 5])], 'Item::number.division');

		if($this->create($eSale, [$this->typeCard($xpath, $eProduct, ['number' => 0])]) === FALSE) {
			return;
		}

		$eItem = $this->getItems($eSale)[$id];
		$this->assertEquals([0.0, 0.0], [$eItem['number'], $eItem['price']]);

	}

	/** Le colisage reste strictement positif, la touche ± ne s'y applique pas et le serveur le refuse. */
	public function testNegativePackagingRefused(): void {

		$eProduct = $this->getProduct();
		$eSale = $this->createSaleDraft($this->getCustomerPro());
		$xpath = $this->renderCreateCollection($eSale);

		$this->assertRefused($eSale, [$this->typeCard($xpath, $eProduct, ['number' => 2, 'packaging' => -10])], 'Item::packaging.check');

	}

	/** Une carte touchée puis vidée part sans quantité : le serveur la refuse, la ligne montre son erreur. */
	public function testEmptyQuantityRefused(): void {

		$eProduct = $this->createProductPiece('Salade du décor', 1.2);
		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		$this->assertRefused($eSale, [$this->typeCard($xpath, $eProduct, ['number' => ''])], 'Item::number.empty');

	}

}
