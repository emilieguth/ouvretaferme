<?php
namespace selling;

/**
 * L'année d'un panier, pour l'onglet Paniers de l'analyse des ventes (chantier panier,
 * lot B2) : ses livraisons, ce qu'il a rapporté, la valeur donnée en plus, son poids et les produits
 * qu'il a portés.
 *
 * Seules comptent les ventes livrées (planche, « Passe ui du 03/12 ») : une livraison encore
 * confirmée ne fait ni la série, ni le cumul, ni le poids moyen. Une livraison se lit sur les lignes
 * de panier des ventes et des marchés, jamais sur leurs ingrédients, et la composition livrée ce
 * jour-là est celle que la ligne désigne (`Item.composition`). Une année sans vente livrée se lit sur
 * ses compositions (retour du 2026-12-05) : ce qu'elles portent se montre, sans paniers ni chiffre
 * d'affaires.
 *
 * Maquette validée « panier-navigable » (écran paniers-synthese).
 */
class CompositionSeasonLib {

	/**
	 * Les années de l'onglet Paniers, de la plus récente à la plus ancienne : celles où la structure a livré une vente,
	 * et celles où elle a composé un panier sans encore le vendre, dont la synthèse montre les compositions seules
	 * (retour du 2026-12-06).
	 */
	public static function getYears(\structure\Structure $eStructure, array $years): array {

		$cSale = Sale::model()
			->select([
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int')
			])
			->whereStructure($eStructure)
			->whereProfile(Sale::COMPOSITION)
			->group(new \Sql('year'))
			->getCollection();

		$years = array_unique(array_merge($years, $cSale->getColumn('year')));
		rsort($years);

		return $years;

	}

	/**
	 * La synthèse de l'année, ou un tableau dont `deliveries` est vide quand le panier n'a été ni
	 * livré ni composé cette année-là. `delivered` est FALSE pour une année sans vente livrée : chaque
	 * composition y tient lieu de livraison, sans panier ni chiffre d'affaires, et `extra` reste NULL.
	 *
	 * `cItemDelivery` : une ligne par livraison, indexée par date (`number` paniers, colis comptés pour
	 * les paniers qu'ils portent, `turnover` hors taxes, `turnoverIncludingVat` toutes taxes comprises,
	 * `composition` livrée, `extra` valeur donnée en plus par panier et `extraCumulative` son cumul sur
	 * l'année, qui ne compte que ce qui a été donné en plus et ne fait donc que monter, `kilos` et `estimated`, NULL et FALSE sans composition livrée).
	 * `weeks` : les 52 semaines de l'année, NULL sans livraison, sinon ses dates de livraison, ses
	 * paniers, le cumul de la valeur donnée en plus à la fin de la semaine et le poids moyen de ses
	 * compositions. `months` : la première semaine de chaque mois, qui porte son nom sur l'axe.
	 * `productIds` : les produits des compositions livrées, que la synthèse de tous les paniers réunit.
	 * `taxes` : les taxes où se saisit le prix du panier (`getTaxes()`), NULL pour une structure sans TVA.
	 * `compositionAverage` : la valeur moyenne d'une composition livrée dans ces taxes, NULL sans composition.
	 * `basketPriceAverage` : le prix moyen d'un panier dans ces taxes sur les livraisons qui font `compositionAverage`, NULL sans elles.
	 * `extra` compare la valeur de la composition au prix du panier ce jour-là, dans ces mêmes taxes,
	 * moyenne des paniers vendus : un panier vendu moins cher que ce qu'il contient donne la
	 * différence. `extraNone` compte les livraisons qui n'ont rien donné en plus.
	 */
	public static function getSummary(\product\Product $eProduct, int $year): array {

		$eProduct->expects(['structure']);

		$cItemDelivery = self::filterBaskets($eProduct['structure'], $eProduct)
			->select([
				'deliveredAt',
				'composition',
				'number' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				'turnover' => AnalyzeLib::getNetTurnoverField(),
				'turnoverIncludingVat' => new \Sql('ROUND(SUM(netPriceIncludingVat), 2)', 'float')
			])
			->whereDeliveredAt('BETWEEN', new \Sql(Item::model()->format($year.'-01-01').' AND '.Item::model()->format($year.'-12-31')))
			->group(['deliveredAt', 'composition'])
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection();

		$delivered = $cItemDelivery->notEmpty();

		if($delivered === FALSE) {
			$cItemDelivery = self::getComposedDeliveries($eProduct, $year);
		}

		// Deux compositions le même jour comptent comme une seule livraison, celle de la composition qui
		// porte le plus de paniers : une ligne vendue avant une composition neuve garde l'ancienne
		$deliveries = [];

		foreach($cItemDelivery as $eItem) {

			$date = $eItem['deliveredAt'];

			if(isset($deliveries[$date])) {

				$eItemDelivery = $deliveries[$date];

				if($eItem['number'] > $eItemDelivery['number']) {
					$eItemDelivery['composition'] = $eItem['composition'];
				}

				$eItemDelivery['number'] += $eItem['number'];
				$eItemDelivery['turnover'] += $eItem['turnover'];
				$eItemDelivery['turnoverIncludingVat'] += $eItem['turnoverIncludingVat'];

			} else {
				$deliveries[$date] = $eItem;
			}

		}

		$cSaleComposition = self::getCompositions(array_filter(array_map(fn($eItem) => $eItem['composition']->empty() ? NULL : $eItem['composition']['id'], $deliveries)));

		$extras = [];
		$extraGiven = 0.0;
		$kilos = [];
		$estimated = FALSE;
		$products = [];
		$deliveriesComposed = [];
		$compositionValues = [];
		$basketPrices = [];

		// La valeur moyenne se lit dans les taxes du prix du panier, pour s'y comparer (retour du 2026-12-06)
		$taxes = self::getTaxes($eProduct);
		[$priceField, $turnoverField] = match($taxes) {
			Sale::INCLUDING => ['priceIncludingVat', 'turnoverIncludingVat'],
			Sale::EXCLUDING, NULL => ['priceExcludingVat', 'turnover']
		};

		foreach($deliveries as $eItem) {

			$eItem['extra'] = NULL;
			$eItem['extraCumulative'] = NULL;
			$eItem['kilos'] = NULL;
			$eItem['estimated'] = FALSE;

			$eSale = $eItem['composition']->empty() ? new Sale() : ($cSaleComposition[$eItem['composition']['id']] ?? new Sale());

			if($eSale->empty() or ($delivered and $eItem['number'] <= 0)) {
				continue;
			}

			// Sans vente livrée, la valeur d'une composition compte pour un panier
			$deliveriesComposed[] = [$eItem, $eSale, $delivered ? $eItem['number'] : 1];

			if($eSale[$priceField] !== NULL) {
				$compositionValues[] = $eSale[$priceField];
			}

			if($delivered) {

				// Dans les taxes de la valeur moyenne, pour que la rangée se recoupe (relecture du 2026-12-06)
				$eItem['extra'] = round($eSale[$priceField] - $eItem[$turnoverField] / $eItem['number'], 2);
				$extras[] = $eItem['extra'];

				// Le prix d'un panier face à la valeur de sa composition : sur les seules livraisons dont la composition
				// a une valeur, comme `compositionValues` (relecture du 2026-12-06)
				if($eSale[$priceField] !== NULL) {
					$basketPrices[] = $eItem[$turnoverField] / $eItem['number'];
				}

				// Un panier vendu plus cher que ce qu'il contient n'a rien donné en plus : il ne retire rien au cumul
				// (retour du 2026-12-05)
				$extraGiven += max(0.0, $eItem['extra']);
				$eItem['extraCumulative'] = round($extraGiven, 2);

			}

			[$eItem['kilos'], $eItem['estimated']] = [$eSale['kilos'], $eSale['estimated']];

			if($eSale['kilos'] !== NULL) {
				$kilos[] = $eSale['kilos'];
				$estimated = ($estimated or $eSale['estimated']);
			}

			foreach($eSale['cItem'] as $eItemComposition) {
				if($eItemComposition['product']->notEmpty()) {
					$products[$eItemComposition['product']['id']] = TRUE;
				}
			}

		}

		$baskets = array_sum(array_map(fn($eItem) => $eItem['number'], $deliveries));

		$deliveriesByWeek = [];

		foreach($deliveries as $date => $eItem) {
			$deliveriesByWeek[self::getWeek($date)][$date] = $eItem;
		}

		return [
			'delivered' => $delivered,
			'cItemDelivery' => new \Collection($deliveries),
			'deliveries' => count($deliveries),
			'baskets' => $baskets,
			'turnover' => array_sum(array_map(fn($eItem) => $eItem['turnover'], $deliveries)),
			// La tuile finit au même chiffre que la courbe du cumul (retour du 2026-12-05)
			'extraTotal' => ($extras === []) ? NULL : round($extraGiven, 2),
			'extraAverage' => ($extras === []) ? NULL : $extraGiven / count($extras),
			// Les livraisons qui n'ont rien donné en plus, que la moyenne et le cumul comptent pour zéro (glaçon du 2026-12-06)
			'extraNone' => count(array_filter($extras, fn($extra) => $extra <= 0.0)),
			'kilos' => ($kilos === []) ? NULL : array_sum($kilos) / count($kilos),
			'kilosEstimated' => $estimated,
			'products' => count($products),
			'productIds' => array_keys($products),
			'taxes' => $taxes,
			'compositionAverage' => ($compositionValues === []) ? NULL : array_sum($compositionValues) / count($compositionValues),
			'basketPriceAverage' => ($basketPrices === []) ? NULL : array_sum($basketPrices) / count($basketPrices),
			'months' => self::getMonthWeeks($year),
			'weeks' => self::getWeeks($deliveriesByWeek),
			'grid' => self::getGrid($deliveriesByWeek, $cSaleComposition, self::getMonthWeeks($year)),
			'plants' => self::getPlants($deliveriesComposed)
		];

	}

	/**
	 * La synthèse de l'année de tous les paniers de la structure (retour du 2026-12-05), chaque panier avec la
	 * synthèse de son année dans `summary`. Une année où l'un d'eux a été vendu se lit sur les ventes livrées :
	 * un panier seulement composé cette année-là n'y compte pas. Une année sans vente livrée se lit sur les
	 * compositions de tous les paniers.
	 *
	 * `deliveries` : les dates de livraison distinctes, deux paniers livrés le même jour comptant pour une
	 * livraison, ou dans une année sans vente livrée le nombre de compositions. `customers` : les clients
	 * distincts des paniers livrés, NULL sans vente livrée. `months` : les paniers vendus de chaque panier,
	 * mois par mois. `plants` : la valeur de chaque espèce, paniers réunis, de la plus forte à la plus faible.
	 */
	public static function getSummaryByBaskets(\structure\Structure $eStructure, \Collection $cProduct, int $year): array {

		$delivered = FALSE;

		foreach($cProduct as $eProduct) {
			$eProduct['summary'] = self::getSummary($eProduct, $year);
			$delivered = ($delivered or $eProduct['summary']['delivered']);
		}

		$cProductCounted = $cProduct->find(fn($eProduct) => $eProduct['summary']['delivered'] === $delivered);

		$dates = [];
		$compositions = 0;
		$products = [];
		$plants = [];
		$months = [];

		foreach($cProduct as $eProduct) {
			$months[$eProduct['id']] = array_fill(1, 12, 0.0);
		}

		foreach($cProductCounted as $eProduct) {

			$summary = $eProduct['summary'];

			foreach($summary['cItemDelivery'] as $date => $eItem) {
				$dates[$date] = TRUE;
				$months[$eProduct['id']][(int)substr($date, 5, 2)] += $eItem['number'];
			}

			$compositions += $summary['deliveries'];
			$products += array_fill_keys($summary['productIds'], TRUE);

			foreach($summary['plants'] as $plant) {

				$key = $plant['plant']->empty() ? 0 : $plant['plant']['id'];

				$plants[$key] ??= ['plant' => $plant['plant'], 'value' => 0.0];
				$plants[$key]['value'] += $plant['value'];

			}

		}

		usort($plants, fn(array $a, array $b) => $b['value'] <=> $a['value']);

		$baskets = $cProductCounted->sum(fn($eProduct) => $eProduct['summary']['baskets']);

		return [
			'delivered' => $delivered,
			'deliveries' => $delivered ? count($dates) : $compositions,
			'baskets' => $baskets,
			'turnover' => $cProductCounted->sum(fn($eProduct) => $eProduct['summary']['turnover']),
			'customers' => $delivered ? self::filterBaskets($eStructure, $cProductCounted)
				->whereDeliveredAt('BETWEEN', new \Sql(Item::model()->format($year.'-01-01').' AND '.Item::model()->format($year.'-12-31')))
				->getValue(new \Sql('COUNT(DISTINCT customer)', 'int')) : NULL,
			'products' => count($products),
			'months' => $months,
			'plants' => array_map(fn(array $plant) => ['plant' => $plant['plant'], 'value' => round($plant['value'], 2)], $plants)
		];

	}

	/**
	 * La valeur hors taxes que chaque espèce a portée sur l'année, de la plus forte à la plus faible,
	 * chaque livraison comptée pour les paniers qu'elle a vendus, chaque composition pour un panier
	 * dans une année sans vente livrée. Les produits sans espèce se rangent ensemble,
	 * `plant` vide.
	 */
	protected static function getPlants(array $deliveriesComposed): array {

		$plants = [];

		foreach($deliveriesComposed as [, $eSale, $baskets]) {

			foreach($eSale['cItem'] as $eItemComposition) {

				$ePlant = $eItemComposition['product']->empty() ? new \plant\Plant() : $eItemComposition['product']['plant'];
				$key = $ePlant->empty() ? 0 : $ePlant['id'];

				$plants[$key] ??= ['plant' => $ePlant, 'value' => 0.0];
				$plants[$key]['value'] += $eItemComposition['netPriceExcludingVat'] * $baskets;

			}

		}

		usort($plants, fn(array $a, array $b) => $b['value'] <=> $a['value']);

		return array_map(fn(array $plant) => ['plant' => $plant['plant'], 'value' => round($plant['value'], 2)], $plants);

	}

	/**
	 * Les compositions livrées, chacune avec ses lignes, sa valeur et son poids (`kilos`, NULL quand
	 * aucune ligne n'a de poids connu, `estimated` quand une ligne n'est qu'estimée ou inconnue).
	 */
	protected static function getCompositions(array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		$cSale = Sale::model()
			->select(['id', 'deliveredAt', 'priceExcludingVat', 'priceIncludingVat'])
			->whereId('IN', array_unique($ids))
			->whereProfile(Sale::COMPOSITION)
			->getCollection(index: 'id');

		$ccItem = Item::model()
			->select([
				'sale', 'number', 'netPriceExcludingVat',
				'product' => [
					'name', 'variety', 'frozen', 'variants',
					'plant' => ['name', 'fqn', 'vignette', 'color'],
					'unit' => \product\Unit::getSelection()
				],
			])
			->whereSale('IN', $cSale)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, ['sale', NULL]);

		$cProduct = new \Collection();

		foreach($ccItem as $cItem) {
			foreach($cItem as $eItem) {
				if($eItem['product']->notEmpty()) {
					$cProduct[$eItem['product']['id']] = $eItem['product'];
				}
			}
		}

		$weights = CompositionLib::getKilosByProducts($cProduct);

		foreach($cSale as $eSale) {

			$eSale['cItem'] = $ccItem[$eSale['id']] ?? new \Collection();

			$kilos = NULL;
			$estimated = FALSE;

			foreach($eSale['cItem'] as $eItem) {

				$weight = $eItem['product']->empty() ? ['kilos' => NULL, 'estimated' => TRUE] : $weights[$eItem['product']['id']];

				if($weight['kilos'] !== NULL) {
					$kilos = ($kilos ?? 0) + $weight['kilos'] * ($eItem['number'] ?? 0);
				}

				$estimated = ($estimated or $weight['estimated']);

			}

			$eSale['kilos'] = $kilos;
			$eSale['estimated'] = $estimated;

		}

		return $cSale;

	}

	/**
	 * La semaine de l'année d'une date, de 1 à 52 : les jours de janvier comptés dans la dernière
	 * semaine de l'année d'avant reviennent à la première, ceux de décembre comptés dans la première de
	 * l'année suivante, et une 53e semaine, à la dernière. L'année se lit ainsi sur 52 colonnes.
	 */
	protected static function getWeek(string $date): int {

		$week = (int)date('W', strtotime($date));
		$month = (int)substr($date, 5, 2);

		if($month === 1 and $week > 50) {
			return 1;
		}

		if($month === 12 and $week === 1) {
			return 52;
		}

		return min($week, 52);

	}

	protected static function getMonthWeeks(int $year): array {

		$months = [];

		for($month = 1; $month <= 12; $month++) {
			$months[$month] = self::getWeek($year.'-'.sprintf('%02d', $month).'-01');
		}

		return $months;

	}

	/**
	 * Une semaine qui porte deux livraisons additionne leurs paniers, garde le cumul de la dernière et
	 * la moyenne de leurs poids.
	 */
	protected static function getWeeks(array $deliveriesByWeek): array {

		$weeks = array_fill(1, 52, NULL);

		foreach($deliveriesByWeek as $week => $deliveries) {

			$kilos = array_values(array_filter(array_map(fn($eItem) => $eItem['kilos'], $deliveries), fn($value) => $value !== NULL));
			$extras = array_values(array_filter(array_map(fn($eItem) => $eItem['extraCumulative'], $deliveries), fn($value) => $value !== NULL));

			$weeks[$week] = [
				'dates' => array_keys($deliveries),
				'number' => array_sum(array_map(fn($eItem) => $eItem['number'], $deliveries)),
				'extraCumulative' => ($extras === []) ? NULL : end($extras),
				'kilos' => ($kilos === []) ? NULL : array_sum($kilos) / count($kilos),
				'estimated' => in_array(TRUE, array_map(fn($eItem) => $eItem['estimated'], $deliveries), TRUE)
			];

		}

		return $weeks;

	}

	/**
	 * Les produits du panier sur l'année, semaine par semaine et mois par mois : les semaines qui les
	 * portaient, et le nombre de semaines livrées. Les produits arrivent par espèce, puis par nom, et
	 * chaque espèce compte les semaines où l'un de ses produits était dans le panier.
	 */
	protected static function getGrid(array $deliveriesByWeek, \Collection $cSaleComposition, array $monthWeeks): array {

		$weeks = array_fill(1, 52, FALSE);
		$products = [];
		$plants = [];

		foreach($deliveriesByWeek as $week => $deliveries) {

			$weeks[$week] = TRUE;

			foreach($deliveries as $eItem) {

				$eSale = $eItem['composition']->empty() ? new Sale() : ($cSaleComposition[$eItem['composition']['id']] ?? new Sale());

				if($eSale->empty()) {
					continue;
				}

				foreach($eSale['cItem'] as $eItemComposition) {

					$eProduct = $eItemComposition['product'];

					if($eProduct->empty()) {
						continue;
					}

					$products[$eProduct['id']] ??= [
						'product' => $eProduct,
						'weeks' => array_fill(1, 52, FALSE)
					];

					$products[$eProduct['id']]['weeks'][$week] = TRUE;

					if($eProduct['plant']->notEmpty()) {
						$plants[$eProduct['plant']['id']] ??= ['weeks' => array_fill(1, 52, FALSE), 'products' => []];
						$plants[$eProduct['plant']['id']]['weeks'][$week] = TRUE;
						$plants[$eProduct['plant']['id']]['products'][$eProduct['id']] = TRUE;
					}

				}

			}

		}

		// Au téléphone, la grille passe aux mois : un mois porte le produit dès qu'une de ses semaines le porte
		$getMonths = function(array $weeks) use ($monthWeeks): array {

			$months = array_fill(1, 12, FALSE);

			foreach($monthWeeks as $month => $first) {
				$last = ($month === 12) ? 52 : $monthWeeks[$month + 1] - 1;
				$months[$month] = in_array(TRUE, array_slice($weeks, $first - 1, max(0, $last - $first + 1)), TRUE);
			}

			return $months;

		};

		foreach($products as $key => $product) {
			$products[$key]['total'] = count(array_filter($product['weeks']));
			$products[$key]['months'] = $getMonths($product['weeks']);
		}

		// L'ordre alphabétique en français, accents compris, de ce que la grille affiche en tête de rang : le nom de
		// l'espèce, ou celui du produit qui n'en a pas, rangé parmi elles. Sous une espèce, ses produits par leur nom
		// (retour du 2026-12-06).
		$collator = \L::getCollator();

		uasort($products, function(array $a, array $b) use ($collator) {

			$ePlantA = $a['product']['plant'];
			$ePlantB = $b['product']['plant'];

			return (
				$collator->compare($ePlantA->empty() ? $a['product']['name'] : $ePlantA['name'], $ePlantB->empty() ? $b['product']['name'] : $ePlantB['name']) ?:
				(($ePlantA->empty() ? 0 : $ePlantA['id']) <=> ($ePlantB->empty() ? 0 : $ePlantB['id'])) ?:
				$collator->compare($a['product']['name'], $b['product']['name'])
			);

		});

		return [
			'weeks' => $weeks,
			'months' => $getMonths($weeks),
			'monthWeeks' => $monthWeeks,
			'total' => count(array_filter($weeks)),
			// Une espèce de plusieurs produits prend son rang au-dessus d'eux (`products`)
			'plants' => array_map(fn($plant) => ['weeks' => $plant['weeks'], 'months' => $getMonths($plant['weeks']), 'total' => count(array_filter($plant['weeks'])), 'products' => count($plant['products'])], $plants),
			'products' => $products
		];

	}

	/**
	 * Les taxes où se saisit le prix du panier : toutes taxes comprises pour le prix aux particuliers, que la tuile
	 * du panier montre d'abord (`BasketUi`), sinon celles du prix aux professionnels (`Product::isProPriceIncluding()`).
	 * NULL pour une structure sans TVA, dont les prix n'ont ni HT ni TTC.
	 */
	public static function getTaxes(\product\Product $eProduct): ?string {

		$eProduct->expects(['structure', 'vat', 'privatePrice']);

		if($eProduct['structure']->hasVat() === FALSE) {
			return NULL;
		}

		return ($eProduct['privatePrice'] !== NULL or $eProduct->isProPriceIncluding()) ? Sale::INCLUDING : Sale::EXCLUDING;

	}

	/**
	 * Les compositions de l'année, une par jour, en livraisons sans panier : la plus récente d'un jour
	 * l'emporte, comme dans Paniers.
	 */
	protected static function getComposedDeliveries(\product\Product $eProduct, int $year): \Collection {

		$cSale = self::filterCompositions($eProduct)
			->select(['id', 'deliveredAt'])
			->whereDeliveredAt('BETWEEN', new \Sql(Sale::model()->format($year.'-01-01').' AND '.Sale::model()->format($year.'-12-31')))
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_DESC])
			->getCollection();

		$cItem = new \Collection();

		foreach($cSale as $eSale) {

			if($cItem->offsetExists($eSale['deliveredAt'])) {
				continue;
			}

			$cItem[$eSale['deliveredAt']] = new Item([
				'deliveredAt' => $eSale['deliveredAt'],
				'composition' => $eSale,
				'number' => 0.0,
				'turnover' => 0.0,
				'turnoverIncludingVat' => 0.0
			]);

		}

		return $cItem;

	}

	protected static function filterCompositions(\product\Product $eProduct): SaleModel {

		return Sale::model()
			->whereCompositionOf($eProduct)
			->whereProfile(Sale::COMPOSITION);

	}

	/**
	 * Les lignes de panier livrées du produit, ou des paniers de la structure donnés en collection : ventes et
	 * marchés de la structure, sans les ingrédients.
	 */
	protected static function filterBaskets(\structure\Structure $eStructure, \product\Product|\Collection $product): ItemModel {

		return Item::model()
			->whereStructure($eStructure)
			->whereProduct('IN', $product, if: $product instanceof \Collection)
			->whereProduct($product, if: $product instanceof \product\Product)
			->whereIngredientOf(NULL)
			->whereStatus(Sale::DELIVERED)
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			->whereNetPriceExcludingVat('!=', NULL);

	}

}
?>
