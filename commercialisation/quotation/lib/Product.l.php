<?php
namespace quotation;

/**
 * Les rattachements produit ↔ cotation.
 *
 * Les listes de propriétés sont ce que build() accepte de construire : hors de
 * là, rien n'est écrit, ni par la page ni par l'API. `structure` n'y figure pas
 * — elle est posée par l'appelant depuis la session, jamais par l'entrée.
 */
class ProductLib extends ProductCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['product', 'quotation', 'status'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['status'];
	}

	/**
	 * Ce qu'un produit doit avoir vendu, en jours, pour que son tarif compte.
	 *
	 * Plus large que la fenêtre des ventes de l'arrêté : on ne demande pas ici un
	 * prix de marché mais la preuve que le produit est encore au catalogue pour de
	 * vrai. Un tarif que personne n'a payé depuis un trimestre est un vestige.
	 */
	const SALES_DAYS = 90;

	/**
	 * Ce que la structure doit avoir vendu, toutes lignes confondues, pour compter.
	 */
	const STRUCTURE_DAYS = 30;
	const STRUCTURE_MINIMUM = 100.0;

	/**
	 * Reconstitue le prix catalogue de chaque rattachement accepté.
	 *
	 * La valeur est celle que l'écran de saisie propose au producteur — moyenne du
	 * tarif du produit et de ses prix en catalogue — ramenée à l'unité de la
	 * cotation. Elle tient lieu de prix déclaré dans l'arrêté quand la structure
	 * n'a rien saisi, ce qui suppose qu'elle soit fraîche : d'où le recalcul de
	 * nuit plutôt qu'un calcul à la volée.
	 *
	 * Deux conditions, deux natures. Le produit doit avoir été vendu récemment,
	 * sans quoi son tarif ne prouve rien ; la structure doit être en activité,
	 * sans quoi c'est tout son catalogue qui est un vestige.
	 *
	 * Écrit par le modèle et non par self::update() : c'est une donnée calculée,
	 * réécrite en lot chaque nuit sur des dizaines de milliers de lignes, et elle
	 * ne relève d'aucune règle métier que le Lib aurait à faire respecter — même
	 * choix que ReferenceLib pour les arrêtés.
	 */
	public static function updateCatalogPrices(bool $write = TRUE): array {

		$date = \Clock::date();

		$structures = self::getActiveStructures($date);
		$products = self::getSoldProducts($date);
		$offers = self::getOfferPrices();

		$cQuotationProduct = Product::model()
			->select([
				'id', 'structure', 'catalogPricePrivate', 'catalogPricePro',
				'quotation' => ['id', 'unit' => ['id', 'fqn']],
				'product' => ['id', 'privatePrice', 'proPrice', 'unit' => ['id', 'fqn', 'singular']],
			])
			->whereStatus(Product::ACCEPTED)
			->getCollection();

		$stats = ['lines' => $cQuotationProduct->count(), 'priced' => 0, 'emptied' => 0, 'written' => 0];

		foreach($cQuotationProduct as $eQuotationProduct) {

			$prices = self::getCatalogPrices($eQuotationProduct, $structures, $products, $offers);

			if($prices['private'] === NULL and $prices['pro'] === NULL) {
				$stats['emptied']++;
			} else {
				$stats['priced']++;
			}

			if(
				$prices['private'] === $eQuotationProduct['catalogPricePrivate'] and
				$prices['pro'] === $eQuotationProduct['catalogPricePro']
			) {
				continue;
			}

			$stats['written']++;

			if($write) {

				Product::model()
					->whereId($eQuotationProduct['id'])
					->update([
						'catalogPricePrivate' => $prices['private'],
						'catalogPricePro' => $prices['pro'],
						'catalogPriceAt' => $date,
					]);

			}

		}

		return $stats;

	}

	/**
	 * Le prix catalogue d'un rattachement, par circuit, dans l'unité de la cotation.
	 */
	private static function getCatalogPrices(Product $eQuotationProduct, array $structures, array $products, array $offers): array {

		$empty = ['private' => NULL, 'pro' => NULL];

		$eProduct = $eQuotationProduct['product'];

		if(
			array_key_exists($eQuotationProduct['structure']['id'], $structures) === FALSE or
			array_key_exists($eProduct['id'], $products) === FALSE
		) {
			return $empty;
		}

		$target = SuggestionLib::UNITS[$eQuotationProduct['quotation']['unit']['fqn'] ?? ''] ?? NULL;
		$unit = SuggestionLib::UNITS[SuggestionLib::getUnitFqn($eProduct['unit']) ?? ''] ?? NULL;

		if($target === NULL or $unit === NULL or $unit[0] !== $target[0]) {
			return $empty;
		}

		$factor = $unit[1] / $target[1];

		if($factor <= 0) {
			return $empty;
		}

		$prices = $empty;

		foreach([Suggestion::PRIVATE => 'privatePrice', Suggestion::PRO => 'proPrice'] as $type => $property) {

			$sources = [];

			// Un zéro n'est pas un prix, c'est un champ qu'on n'a pas rempli — les
			// produits qui en portent un ont souvent leur tarif dans leur nom. Le
			// compter tirerait la moyenne vers le bas sans que rien ne le signale,
			// et la borne MIN_PRICE ne rattrape que le cas où il est seul.
			if($eProduct[$property] > 0) {
				$sources[] = (float)$eProduct[$property];
			}

			// Les offres de la variante, et rien d'autre : la tête de famille de son contenant ne
			// sert plus de secours (décidé le 2026-09-08). En « prix propre à chaque variante » elle
			// ne porte aucun prix, et le repli ne pouvait donc ramener qu'un prix mort.
			foreach($offers[$eProduct['id']][$type] ?? [] as $price) {

				if($price > 0) {
					$sources[] = $price;
				}

			}

			if($sources === []) {
				continue;
			}

			$price = round(array_sum($sources) / count($sources) / $factor, 2);

			if($price < QuotationSetting::MIN_PRICE or $price > QuotationSetting::MAX_PRICE) {
				continue;
			}

			$prices[$type] = $price;

		}

		return $prices;

	}

	/**
	 * Les structures dont l'activité récente dépasse le plancher.
	 */
	private static function getActiveStructures(string $date): array {

		$from = new \DateTime($date)->modify('-'.self::STRUCTURE_DAYS.' day')->format('Y-m-d');

		$cItem = \selling\Item::model()
			->select([
				'structure',
				'net' => new \Sql('SUM(IF(type = "private", netPriceIncludingVat, netPriceExcludingVat))', 'float'),
			])
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->whereCreatedAt('>=', $from.' 00:00:00')
			->whereStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->group(['structure'])
			->getCollection();

		$structures = [];

		foreach($cItem as $eItem) {

			if($eItem['net'] >= self::STRUCTURE_MINIMUM) {
				$structures[$eItem['structure']['id']] = $eItem['net'];
			}

		}

		return $structures;

	}

	/**
	 * Les produits vendus au moins une fois sur la fenêtre.
	 */
	private static function getSoldProducts(string $date): array {

		$from = new \DateTime($date)->modify('-'.self::SALES_DAYS.' day')->format('Y-m-d');

		$cItem = \selling\Item::model()
			->select(['product'])
			->whereCreatedAt('>=', $from.' 00:00:00')
			->whereProduct('!=', NULL)
			->whereStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->group(['product'])
			->getCollection();

		return array_flip($cItem->getColumnCollection('product')->getIds());

	}

	/**
	 * Les prix catalogue de toutes les structures, par produit et par circuit.
	 *
	 * Même lecture que SuggestionLib pour un producteur, mais en une passe : le
	 * prix d'une offre est déjà unitaire, le conditionnement ne sert qu'à composer
	 * le total facturé. Les catalogues supprimés en sont écartés de la même façon,
	 * sans quoi l'arrêté communautaire et le prix proposé à l'écran divergeraient
	 * sur les mêmes produits.
	 */
	private static function getOfferPrices(): array {

		$cOffer = \catalog\Offer::model()
			->join(\catalog\Catalog::model(), 'm1.catalog = m2.id')
			->select(['product', 'type', 'price'])
			->where('m1.product', '!=', NULL)
			->where('m2.status', \catalog\Catalog::ACTIVE)
			->getCollection();

		$offers = [];

		foreach($cOffer as $eOffer) {
			$offers[$eOffer['product']['id']][$eOffer['type']][] = (float)$eOffer['price'];
		}

		return $offers;

	}

}
?>
