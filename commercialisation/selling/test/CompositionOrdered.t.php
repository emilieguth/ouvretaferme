<?php
namespace selling;

/**
 * Un panier commandé avant sa composition suit celle qui le couvre à sa date de livraison.
 *
 * Signalé par la Ferme de Villiers sur Terre le 01/10/2026 : un panier commandé sur la boutique,
 * puis une nouvelle composition à partir de la livraison. La page de chaque vente du PDF de
 * préparation montrait le nouveau contenu, le récapitulatif en tête l'ancien. La composition
 * nouvelle reconstruisait les ingrédients du panier (`SaleLib::recalculateComposition()`) sans
 * rattacher le panier à elle : `Item.composition` désignait toujours l'ancienne, que lisent le
 * récapitulatif (`ItemLib::extractSummaryBySales()`) et la reconstruction des ingrédients à chaque
 * modification du panier (`ItemLib::updateIngredients()`), qui remettait donc l'ancien contenu.
 *
 * Le panier, ses produits, le client, les compositions et la vente sont créés par l'API, le geste
 * réel, sur une structure du décor qui n'en porte aucun.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionOrdered
 */
class CompositionOrderedTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testNewCompositionTakesOrderedItem(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();

		$compositionOld = $this->postComposition($eProductComposition, $day, $eProductOld);

		$eItem = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')));

		$this->assertEquals($compositionOld, $this->getItemComposition($eItem));
		$this->assertEquals([$eProductOld['id']], $this->getIngredients($eItem));

		$compositionNew = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItem));
		$this->assertEquals($compositionNew, $this->getItemComposition($eItem), 'Le panier reste rattaché à la composition qui ne le couvre plus');

		// Le récapitulatif du PDF de préparation lit le contenu de la composition rattachée
		$cItemSummary = ItemLib::extractSummaryBySales(new \Collection([$eItem['sale']]))
			->find(fn($eItemSummary) => $eItemSummary['product']->is($eProductComposition));

		$this->assertEquals(1, $cItemSummary->count());
		$this->assertEquals([$eProductNew['id']], $cItemSummary->first()['cItemIngredient']->getColumnCollection('product')->getIds());

	}

	/** Modifier le panier reconstruit ses ingrédients depuis sa composition, qui doit être la nouvelle. */
	public function testUpdateKeepsNewComposition(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();

		$this->postComposition($eProductComposition, $day, $eProductOld);

		$eItem = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')));

		$this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

		$eItem = ItemLib::getById($eItem['id']);
		$eItem['number'] = 2;
		ItemLib::update($eItem, ['number']);

		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItem));

	}

	/**
	 * Une composition créée entre deux autres ne réécrit que les paniers de sa période, qui s'arrête la veille de la
	 * suivante : un panier livré après celle-ci garde son contenu (retour du 2026-12-06).
	 */
	public function testCompositionBetweenKeepsNextPeriod(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();
		$eProductNext = $this->createProduct('Test contenu suivant', \product\Product::OTHER);

		$this->postComposition($eProductComposition, $day, $eProductOld);
		$compositionNext = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 14 days')), $eProductNext);

		$eItemBetween = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 10 days')));
		$eItemNext = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 21 days')));

		$compositionBetween = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItemBetween), 'Le panier de sa période prend la composition');
		$this->assertEquals($compositionBetween, $this->getItemComposition($eItemBetween));

		$this->assertEquals([$eProductNext['id']], $this->getIngredients($eItemNext), 'Le panier de la période suivante garde son contenu');
		$this->assertEquals($compositionNext, $this->getItemComposition($eItemNext));

	}

	/**
	 * Une composition déplacée avant la suivante, avec son contenu comme le fait le formulaire, ne réécrit que les
	 * paniers de sa nouvelle période : le panier de la composition qu'elle ne couvre plus garde son contenu (retour du
	 * 2026-12-06).
	 */
	public function testCompositionMovedKeepsNextPeriod(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();
		$eProductNext = $this->createProduct('Test contenu suivant', \product\Product::OTHER);

		$this->postComposition($eProductComposition, $day, $eProductOld);
		$compositionNext = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 14 days')), $eProductNext);
		$compositionMoved = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 21 days')), $eProductNew);

		$eItemBetween = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 10 days')));
		$eItemNext = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 15 days')));

		// Le formulaire envoie la date et le contenu ensemble (`SaleLib::getPropertiesUpdate()`)
		$eSale = SaleLib::getById($compositionMoved);
		$properties = ['deliveredAt', 'source', 'productsList'];

		$eSale->build($properties, [
			'deliveredAt' => date('Y-m-d', strtotime($day.' + 7 days')),
			'source' => 'sale-direct',
			'productsList' => [$this->getItem($eProductNew)]
		], new \PropertyList('update', 'api'));

		SaleLib::update($eSale, $properties);

		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItemBetween), 'Le panier de sa nouvelle période prend la composition');
		$this->assertEquals([$eProductNext['id']], $this->getIngredients($eItemNext), 'Le panier de la période suivante garde son contenu');
		$this->assertEquals($compositionNext, $this->getItemComposition($eItemNext));

	}

	/**
	 * Une composition décalée plus tard rend les paniers qu'elle ne couvre plus à celle qui vaut à leur date, que le
	 * décalage vienne seul, comme par l'API, ou avec son contenu, comme par le formulaire (relecture du 2026-12-06).
	 */
	public function testCompositionMovedLaterReturnsBaskets(): void {

		foreach([['deliveredAt'], ['deliveredAt', 'source', 'productsList']] as $properties) {

			[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();

			$compositionBefore = $this->postComposition($eProductComposition, $day, $eProductOld);
			$compositionMoved = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

			$eItemLeft = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 10 days')));
			$eItemKept = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 15 days')));

			$this->assertEquals($compositionMoved, $this->getItemComposition($eItemLeft));

			$eSale = SaleLib::getById($compositionMoved);

			$eSale->build($properties, [
				'deliveredAt' => date('Y-m-d', strtotime($day.' + 14 days')),
				'source' => 'sale-direct',
				'productsList' => [$this->getItem($eProductNew)]
			], new \PropertyList('update', 'api'));

			SaleLib::update($eSale, $properties);

			$this->assertEquals($compositionBefore, $this->getItemComposition($eItemLeft), 'Le panier laissé derrière prend la composition de sa date');
			$this->assertEquals([$eProductOld['id']], $this->getIngredients($eItemLeft));
			$this->assertEquals($compositionMoved, $this->getItemComposition($eItemKept), 'Le panier de la nouvelle période garde la composition');
			$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItemKept));

		}

	}

	/**
	 * Une composition supprimée rend ses paniers à celle qui vaut à leur date ; sans composition avant elle, ils
	 * redeviennent des paniers vendus avant la première, sans composition ni ingrédient (relecture du 2026-12-06).
	 */
	public function testCompositionDeletedReturnsBaskets(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();

		$compositionFirst = $this->postComposition($eProductComposition, $day, $eProductOld);
		$compositionDeleted = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

		$eItemFirst = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 1 day')));
		$eItemLeft = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 10 days')));

		SaleLib::delete(SaleLib::getById($compositionDeleted));

		$this->assertEquals($compositionFirst, $this->getItemComposition($eItemLeft), 'Le panier de la composition supprimée prend celle de sa date');
		$this->assertEquals([$eProductOld['id']], $this->getIngredients($eItemLeft));

		SaleLib::delete(SaleLib::getById($compositionFirst));

		$this->assertEquals(NULL, $this->getItemComposition($eItemFirst), 'Sans composition à sa date, le panier n\'en désigne plus');
		$this->assertEquals([], $this->getIngredients($eItemFirst), 'Comme un panier vendu avant la première composition, il n\'a plus d\'ingrédient');

	}

	/**
	 * Un panier resté rattaché à une composition supprimée avant le correctif ne se répare qu'à partir de la date
	 * donnée (`2026-12-06-paniers-compositions-supprimees`, retour du 2026-12-06) : celui d'après prend la composition de sa date, celui
	 * d'avant reste tel quel, et la composition qui le reprend ne réécrit pas ses paniers d'avant la date.
	 */
	public function testCompositionDeletedRepairedFrom(): void {

		[$eProductComposition, $eProductOld, $eProductNew, $day] = $this->getDecor();

		$compositionFirst = $this->postComposition($eProductComposition, $day, $eProductOld);
		$compositionDeleted = $this->postComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 7 days')), $eProductNew);

		$eItemCovered = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 2 days')));
		$eItemBefore = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 8 days')));
		$eItemAfter = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 10 days')));

		// Vidé à la main : une réécriture par la composition qui le couvre lui rendrait son ingrédient
		Item::model()
			->whereIngredientOf($eItemCovered)
			->delete();

		$eSaleDeleted = SaleLib::getById($compositionDeleted);

		// En direct, sans SaleLib::delete() : la ligne disparaît et la chaîne se referme comme avant le correctif,
		// ses paniers restent rattachés
		Sale::model()->delete($eSaleDeleted);
		SaleLib::reorderComposition($eSaleDeleted);

		SaleLib::recalculateCompositionLeft($eSaleDeleted, date('Y-m-d', strtotime($day.' + 9 days')));

		$this->assertEquals($compositionFirst, $this->getItemComposition($eItemAfter), 'Le panier d\'après la date prend la composition de sa date');
		$this->assertEquals([$eProductOld['id']], $this->getIngredients($eItemAfter));
		$this->assertEquals($compositionDeleted, $this->getItemComposition($eItemBefore), 'Le panier d\'avant la date reste tel quel');
		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItemBefore));
		$this->assertEquals([], $this->getIngredients($eItemCovered), 'La composition qui reprend ne réécrit pas ses paniers d\'avant la date');

	}

	/**
	 * Sans composition à sa date, un panier d'après la date donnée redevient un panier sans composition ni
	 * ingrédient, et celui d'avant garde son lien et son contenu (`2026-12-06-paniers-compositions-supprimees`,
	 * relecture du 2026-12-06).
	 */
	public function testCompositionDeletedUncoveredRepairedFrom(): void {

		[$eProductComposition, , $eProductNew, $day] = $this->getDecor();

		$compositionDeleted = $this->postComposition($eProductComposition, $day, $eProductNew);

		$eItemBefore = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 1 day')));
		$eItemAfter = $this->orderComposition($eProductComposition, date('Y-m-d', strtotime($day.' + 3 days')));

		$eSaleDeleted = SaleLib::getById($compositionDeleted);

		Sale::model()->delete($eSaleDeleted);

		SaleLib::recalculateCompositionLeft($eSaleDeleted, date('Y-m-d', strtotime($day.' + 2 days')));

		$this->assertEquals(NULL, $this->getItemComposition($eItemAfter), 'Le panier d\'après la date n\'a plus de composition');
		$this->assertEquals([], $this->getIngredients($eItemAfter));
		$this->assertEquals($compositionDeleted, $this->getItemComposition($eItemBefore), 'Le panier d\'avant la date reste tel quel');
		$this->assertEquals([$eProductNew['id']], $this->getIngredients($eItemBefore));

	}

	/**
	 * Le formulaire d'une composition dit ce que fait `SaleLib::recalculateComposition()` : les paniers déjà vendus sur
	 * sa période la prennent. Il annonçait l'inverse, des ventes « pas modifiées » (glaçon du 2026-12-06).
	 */
	public function testFormSaysOrderedBasketsFollow(): void {

		[$eProductComposition, $eProductOld, , $day] = $this->getDecor();

		$eSale = SaleLib::getById($this->postComposition($eProductComposition, $day, $eProductOld));
		$eSale['compositionOf'] = \product\ProductLib::getById($eProductComposition['id']);

		$label = (SaleUi::p('deliveredAt')->labelAfter)($eSale);

		$this->assertTrue(str_contains($label, 'jusqu\'à la composition suivante'), 'le formulaire annonce que les paniers vendus suivent');
		$this->assertFalse(str_contains($label, 'ne seront pas modifiées'), 'le formulaire ne promet plus des ventes inchangées');

	}

	/** Un panier neuf, deux produits à y mettre et le jour de sa première composition. */
	private function getDecor(): array {

		$eProductComposition = $this->createProduct('Test panier commandé', \product\Product::COMPOSITION, \product\Product::PRIVATE);
		$eProductOld = $this->createProduct('Test ancien contenu', \product\Product::OTHER);
		$eProductNew = $this->createProduct('Test nouveau contenu', \product\Product::OTHER);

		return [$eProductComposition, $eProductOld, $eProductNew, \Clock::date()];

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

	private function postComposition(\product\Product $eProductComposition, string $deliveredAt, \product\Product $eProduct): int {

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => $deliveredAt,
			'productsList' => [$this->getItem($eProduct)]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return $response['body']['id'];

	}

	/** Une vente d'un panier, livrée le jour donné. */
	private function orderComposition(\product\Product $eProductComposition, string $deliveredAt): Item {

		$country = $this->eStructure['legalCountry']['id'];

		$customer = $this->callApi('POST', 'customer', body: [
			'category' => Customer::PRIVATE,
			'firstName' => 'Test',
			'lastName' => 'Panier commandé',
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

		$response = $this->callApi('POST', 'sale', body: [
			'customer' => $customer['body']['id'],
			'deliveredAt' => $deliveredAt,
			'shipping' => NULL,
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => [$this->getItem($eProductComposition)]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return Item::model()
			->select(['id', 'sale'])
			->whereSale($response['body']['id'])
			->whereProduct($eProductComposition)
			->get();

	}

	private function getItemComposition(Item $eItem): ?int {

		return Item::model()
			->select(['composition'])
			->whereId($eItem['id'])
			->get()['composition']['id'] ?? NULL;

	}

	private function getIngredients(Item $eItem): array {

		return Item::model()
			->select(['product'])
			->whereIngredientOf($eItem)
			->getColumn('product')
			->getIds();

	}

	private function getItem(\product\Product $eProduct): array {

		return [
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 3,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
