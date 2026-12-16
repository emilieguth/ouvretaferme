<?php
namespace selling;

/**
 * Les ingrédients d'un panier valent, hors taxes comme toutes taxes comprises, le prix net du panier.
 *
 * L'analyse des ventes par ingrédients additionne ces montants à la place de celui du panier : un écart
 * y retire ou y ajoute ce que la vente a réellement encaissé.
 *
 * Le panier, ses produits, le client, les compositions et la vente sont créés par l'API, le geste réel,
 * sur une structure du décor qui n'en porte aucun.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionIngredientPrice
 */
class CompositionIngredientPriceTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un panier commandé après sa composition reçoit ses ingrédients à la commande (`ItemLib::createIngredients()`). */
	public function testOrderedAfterComposition(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$this->assertIngredientsMatch($eItem);

	}

	/** Un panier commandé avant sa composition reçoit ses ingrédients quand elle arrive (`SaleLib::recalculateComposition()`). */
	public function testOrderedBeforeComposition(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, new \Collection([$cProduct->first()]));

		$eItem = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')));

		$this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $cProduct);

		$this->assertIngredientsMatch($eItem);

	}

	/** Une remise posée sur la vente après la commande change les prix nets du panier, sans en reconstruire les ingrédients. */
	public function testDiscountAfterOrder(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day);

		$eSale = SaleLib::getById($eItem['sale']['id']);
		$eSale['discountPercent'] = 10;

		SaleLib::update($eSale, ['discountPercent']);

		$this->assertIngredientsMatch($eItem);

	}

	/** Un avoir porte des paniers à prix négatif, dont les ingrédients gardent chacun leur part. */
	public function testCreditNote(): void {

		[$eProductComposition, $cProduct, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $cProduct);

		$eItem = $this->orderComposition($eProductComposition, $day, -9);

		$this->assertIngredientsMatch($eItem);

		// Recalculer la vente ne change rien à la répartition
		SaleLib::recalculate(SaleLib::getById($eItem['sale']['id']));

		$this->assertIngredientsMatch($eItem);

	}

	/** Les ingrédients valent en somme le panier, et chacun en garde la part que lui donne son prix. */
	private function assertIngredientsMatch(Item $eItem): void {

		$eItemComposition = Item::model()
			->select(['price', 'netPriceExcludingVat', 'netPriceIncludingVat'])
			->whereId($eItem['id'])
			->get();

		$cItemIngredient = Item::model()
			->select(['price', 'netPriceExcludingVat', 'netPriceIncludingVat'])
			->whereIngredientOf($eItem)
			->getCollection();

		$this->assertTrue($cItemIngredient->notEmpty(), 'Le panier n\'a aucun ingrédient');
		$this->assertEquals(round($eItemComposition['netPriceExcludingVat'], 2), round($cItemIngredient->sum('netPriceExcludingVat'), 2), 'Hors taxes');
		$this->assertEquals(round($eItemComposition['netPriceIncludingVat'], 2), round($cItemIngredient->sum('netPriceIncludingVat'), 2), 'Toutes taxes comprises');

		foreach($cItemIngredient as $eItemIngredient) {
			$share = $eItemIngredient['price'] / $eItemComposition['price'];
			$this->assertEquals(round($eItemComposition['netPriceExcludingVat'] * $share, 2), round($eItemIngredient['netPriceExcludingVat'], 2), 'Part hors taxes d\'un ingrédient');
		}

	}

	/** Un panier neuf, trois produits à y mettre et le jour de sa première composition. */
	private function getDecor(): array {

		$eProductComposition = $this->createProduct('Test panier au prix', \product\Product::COMPOSITION, \product\Product::PRIVATE);

		$cProduct = new \Collection([
			$this->createProduct('Test ingrédient un', \product\Product::OTHER),
			$this->createProduct('Test ingrédient deux', \product\Product::OTHER),
			$this->createProduct('Test ingrédient trois', \product\Product::OTHER)
		]);

		return [$eProductComposition, $cProduct, \Clock::date()];

	}

	private function createProduct(string $name, string $profile, ?string $compositionVisibility = NULL): \product\Product {

		$response = $this->callApi('POST', 'product', body: [
			'unit' => NULL, 'name' => $name, 'category' => NULL, 'profile' => $profile,
			'reference' => NULL, 'compositionVisibility' => $compositionVisibility, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => FALSE, 'private' => TRUE, 'proOrPrivate' => NULL,
			'proPrice' => NULL, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => 20.0,
			'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return new \product\Product(['id' => $response['body']['id']]);

	}

	private function postComposition(\product\Product $eProductComposition, string $deliveredAt, \Collection $cProduct): int {

		$productsList = [];

		// Des prix différents, pour qu'un partage à parts égales se voie
		$unitPrices = [2.55, 1.30, 4.10];

		foreach($cProduct as $position => $eProduct) {
			$productsList[] = $this->getItem($eProduct, $unitPrices[$position % 3]);
		}

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => $deliveredAt,
			'productsList' => $productsList
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return $response['body']['id'];

	}

	/** Une vente de neuf paniers, ou un avoir sur neuf paniers pour un nombre négatif, livrée le jour donné. */
	private function orderComposition(\product\Product $eProductComposition, string $deliveredAt, int $number = 9): Item {

		$country = $this->eStructure['legalCountry']['id'];

		$customer = $this->callApi('POST', 'customer', body: [
			'category' => Customer::PRIVATE,
			'firstName' => 'Test',
			'lastName' => 'Panier au prix',
			'commercialName' => NULL,
			'name' => NULL,
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL
		]);

		$this->assertEquals(201, $customer['status'], json_encode($customer['body']));

		$item = $this->getItem($eProductComposition, 20.0);
		$item['number'] = $number;

		$response = $this->callApi('POST', 'sale', body: [
			'customer' => $customer['body']['id'],
			'deliveredAt' => $deliveredAt,
			'shipping' => NULL,
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => [$item]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return Item::model()
			->select(['id', 'sale'])
			->whereSale($response['body']['id'])
			->whereProduct($eProductComposition)
			->get();

	}

	private function getItem(\product\Product $eProduct, float $unitPrice): array {

		return [
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
