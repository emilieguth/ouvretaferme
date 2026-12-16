<?php
namespace shop;

/**
 * Basket management
 */
class BasketLib {

	public static function getProductsFromQuery(): ?array {

		try {
			if(get_exists('products')) {
				$products = [];
				foreach(json_decode(GET('products'), TRUE, flags:  JSON_THROW_ON_ERROR) as $product => $value) {
					$number = (float)($value['number'] ?? 0.0);
					if($number !== 0.0) {
						$products[(int)$product] = ['number' => $number];
					}
				}
				return $products;
			}
		} catch(\Exception) {
		}

		return NULL;

	}

	public static function getProductsFromBasket(array $basket): ?array {

		$products = [];
		foreach($basket as ['offer' => $eOffer, 'number' => $number]) {
			if($number !== 0.0) {
				$products[$eOffer['product']['id']] = ['number' => $number];
			}
		}
		return $products;

	}

	public static function getProductsFromItem(\Collection $cItem): ?array {

		$products = [];

		// La part due d'une souscription n'entre pas dans le panier : la boutique ne la modifie pas
		// (`SaleLib::updateForShop()`), et un panier qui la porterait la commanderait une seconde fois.
		// Les frais de livraison non plus : la vente les porte (`Sale.shipping`) et les réécrit à
		// chaque enregistrement (`SaleLib::updateShipping()`), et leur produit n'a aucune offre, donc
		// le panier le retirait en annonçant au client un produit « plus disponible ».
		foreach($cItem as $eItem) {

			if(
				$eItem['subscription']->notEmpty() or
				$eItem['product']['profile'] === \product\Product::SHIPPING
			) {
				continue;
			}

			$products[$eItem['product']['id']] = ['number' => $eItem['number']];

		}

		return $products;

	}

	public static function getItemsDue(\Collection $cItem): \Collection {
		return $cItem->find(fn(\selling\Item $eItem) => $eItem['subscription']->notEmpty());
	}

	/**
	 * Les lignes d'une commande qu'un enregistrement du panier remplace. Le disponible d'une offre rend
	 * au client ce qu'elles portent déjà ; la part due n'est jamais remplacée, elle ne se rend donc pas.
	 */
	public static function getItemsReplaced(\Collection $cItem): \Collection {
		return $cItem->find(fn(\selling\Item $eItem) => $eItem['subscription']->empty());
	}

	public static function checkAvailableProducts(array $products, \Collection $cOffer, \Collection $cItem, Date $eDate, bool &$warning = FALSE): array {

		$cItem = self::getItemsReplaced($cItem);

		$cleanBasket = [];

		foreach($cOffer as $eOffer) {

			$eProduct = $eOffer['product'];
			$numberOrdered = round((float)($products[$eProduct['id']]['number'] ?? 0.0), 4);

			if($numberOrdered === 0.0) {
				continue;
			}

			// Le POST se contourne, et une quantité négative retrancherait du total de la commande en rendant du stock
			if($numberOrdered < 0.0) {
				$warning = TRUE;
				continue;
			}

			[
				'order' => $available
			] = \catalog\OfferLib::getReallyAvailable($eOffer, $eProduct, $cItem, $eDate);

			$product = [
				'offer' => $eOffer,
				'ordered' => $numberOrdered,
				'warning' => NULL
			];

			// Le client ne peut rien corriger au taux, seulement retirer le produit, qui lui reste affiché
			if($eProduct->acceptVatRate() === FALSE) {

				$product['number'] = 0.0;
				$product['warning'] = 'vat';
				$warning = TRUE;

				$cleanBasket[$eProduct['id']] = $product;
				continue;

			}

			if($available === NULL or $numberOrdered <= $available) {
				$product['number'] = $numberOrdered;
			} else {
				// Le panier compare ses quantités strictement (`=== 0.0`) : le disponible, qui peut être une
				// quantité déjà commandée, entre en float comme la quantité demandée
				$product['number'] = (float)$available;
			}

			if($available !== NULL and $numberOrdered > $available) {
				// Le délai de préparation et la rupture de stock rabotent tous deux la quantité,
				// mais ils ne se corrigent pas de la même façon : le client doit lire lequel des
				// deux l'a fait.
				$product['warning'] = $eOffer->isPreparationClosed($eDate) ? 'preparation' : 'number';
				$warning = TRUE;
			}

			if(
				$eOffer['limitMin'] !== NULL and
				$product['number'] < $eOffer['limitMin']
			) {

				if($product['warning'] === 'number') {
					// Ce qui reste ne suffit pas au minimum : la ligne passe à zéro et reste au panier, déjà refusé,
					// pour que le client lise quel produit il a perdu, comme pour un taux inconnu
					$product['number'] = 0.0;
				} else if($available !== NULL and $eOffer['limitMin'] > $available) {
					continue;
				} else {
					$product['number'] = $eOffer['limitMin'];
					$product['warning'] = 'min';
					$warning = TRUE;
				}
			}

			$cleanBasket[$eProduct['id']] = $product;

		}

		return $cleanBasket;
	}

	/**
	 * Les produits du panier que la disponibilité, le délai de préparation, le minimum de commande ou le taux
	 * ont changés, dans l'ordre du panier.
	 */
	public static function getChanged(array $basket): array {
		return array_values(array_filter($basket, fn(array $product) => $product['warning'] !== NULL));
	}

	/**
	 * La disponibilité contrôlée par `build()`, relue dans la transaction qui enregistre la commande. `build()` lit la
	 * disponibilité hors de toute transaction : deux commandes de la dernière unité y passent toutes les deux,
	 * et le décrément qui suit (`OfferLib::setAvailable()`) ne refuse rien.
	 *
	 * Le verrou porte sur toutes les offres que la commande écrit, celles du panier et celles des lignes
	 * qu'elle remplace et recrédite, toutes structures confondues, prises dans l'ordre des id : deux
	 * commandes qui se croisent s'attendent au lieu de s'interbloquer. Une offre de catalogue se retrouve
	 * par son couple `(catalog, product)`, celui que `setAvailable()` recrédite, une offre de date par son id.
	 *
	 * ⚠️ À appeler avant toute écriture de la transaction : un refus en sort par un `commit()` qui ne
	 * valide rien. Une modification verrouille ses ventes avant d'appeler, et lit `$cItem` après : la vente
	 * puis l'offre, c'est l'ordre du producteur qui ajoute une ligne et du client qui annule.
	 */
	public static function checkAvailableLocked(array $basket, \Collection $cItem): bool {

		$cItemReplaced = self::getItemsReplaced($cItem);

		$offers = array_map(fn(array $product) => $product['offer']['id'], array_values($basket));

		foreach($cItemReplaced as $eItem) {

			if(
				$eItem['product']->notEmpty() and
				$eItem['catalog']->empty() and
				$eItem['offer']->notEmpty()
			) {
				$offers[] = $eItem['offer']['id'];
			}

		}

		$cItemCatalog = $cItemReplaced->find(fn(\selling\Item $eItem) => $eItem['product']->notEmpty() and $eItem['catalog']->notEmpty());

		if($cItemCatalog->notEmpty()) {

			// Une seule lecture pour toutes les lignes de catalogue, qui ramène aussi les couples croisés : seuls
			// ceux d'une ligne sont gardés
			$cOfferCatalog = \catalog\Offer::model()
				->select('id', 'catalog', 'product')
				->whereCatalog('IN', $cItemCatalog->getColumnCollection('catalog'))
				->whereProduct('IN', $cItemCatalog->getColumnCollection('product'))
				->getCollection();

			foreach($cOfferCatalog as $eOffer) {

				if($cItemCatalog->contains(fn(\selling\Item $eItem) => $eItem['catalog']->is($eOffer['catalog']) and $eItem['product']->is($eOffer['product']))) {
					$offers[] = $eOffer['id'];
				}

			}

		}

		if($offers === []) {
			return TRUE;
		}

		$cOfferLocked = \catalog\Offer::model()
			->select('id', 'available')
			->whereId('IN', array_unique($offers))
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

		// Seule la disponibilité se rejoue : c'est ce qu'une autre commande peut changer entre `build()` et ici.
		// Comme dans `getReallyAvailable()`, ce que la commande porte déjà lui revient, puisque ses lignes
		// remplacées sont recréditées avant le décrément
		foreach($basket as $product => ['offer' => $eOffer, 'number' => $number]) {

			// Une offre supprimée depuis `build()` ne se commande plus
			if($cOfferLocked->offsetExists($eOffer['id']) === FALSE) {
				return FALSE;
			}

			$available = $cOfferLocked[$eOffer['id']]['available'];

			if($available === NULL) {
				continue;
			}

			$ordered = $cItemReplaced
				->find(fn(\selling\Item $eItem) => $eItem['product']->notEmpty() and $eItem['product']['id'] === $product)
				->sum('number');

			if(round($available + $ordered, 4) < $number) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public static function reorganizeByStructure(Shop $eShop, array $basket, array $discounts): array {

		$basketByStructure = [];
		$approximate = FALSE;

		foreach($basket as $product) {

			$eStructure = $product['offer']['product']['structure'];

			$basketByStructure[$eStructure['id']] ??= [
				'structure' => $eStructure,
				'products' => [],
				'discount' => $discounts[$eStructure['id']] ?? 0,
				'priceInitial' => NULL,
				'price' => 0,
				'priceDiscountable' => 0
			];

			$unitPrice = $product['offer']->getPriceForNumber($product['number']);
			$priceProduct = round($unitPrice * $product['number'] * ($product['offer']['packaging'] ?? 1), 2);

			$basketByStructure[$eStructure['id']]['products'][] = $product;
			$basketByStructure[$eStructure['id']]['price'] += $priceProduct;

			// La remise du client ne porte que sur les produits qui l'acceptent, jamais sur une consigne, comme sur la vente
			// (`Item::isInDiscountBase()`)
			if(
				$product['offer']['product']['discountable'] and
				$unitPrice > 0
			) {
				$basketByStructure[$eStructure['id']]['priceDiscountable'] += $priceProduct;
			}

			if(
				$eShop->isApproximate() and
				$product['offer']['product']['unit']->notEmpty() and
				$product['offer']['product']['unit']['approximate']
			) {
				$approximate = TRUE;
			}

		}

		$price = 0;
		$priceInitial = 0;

		foreach($basketByStructure as $structure => $basket) {

			$priceInitial += $basket['price'];

			if(
				$basket['discount'] > 0 and
				$basket['priceDiscountable'] > 0
			) {

				$basketByStructure[$structure]['priceInitial'] = $basket['price'];
				$basketByStructure[$structure]['price'] = round($basket['price'] - \selling\Sale::calculateDiscount($basket['priceDiscountable'], $basket['discount']), 2);

			}

			$price += $basketByStructure[$structure]['price'];

		}

		$price = round($price, 2);
		$priceInitial = round($priceInitial, 2);

		return [$basketByStructure, $price, $approximate, $priceInitial];

	}

	public static function getPriceChanges(array $basket, \Collection $cItem): array {

		$changes = [];

		foreach($cItem as $eItem) {

			if(
				$eItem['customerControl'] !== \selling\Item::FREE or
				$eItem['subscription']->notEmpty() or
				$eItem['ingredientOf']->notEmpty() or
				$eItem['product']->empty() or
				array_key_exists($eItem['product']['id'], $basket) === FALSE
			) {
				continue;
			}

			$eOffer = $basket[$eItem['product']['id']]['offer'];
			$unitPrice = $eOffer->getPriceForNumber($eItem['number']);

			if(round($unitPrice, 2) !== round($eItem['unitPrice'], 2)) {
				$changes[] = [
					'name' => $eItem['name'],
					'before' => $eItem['unitPrice'],
					'now' => $unitPrice
				];
			}

		}

		return $changes;

	}

}
?>
