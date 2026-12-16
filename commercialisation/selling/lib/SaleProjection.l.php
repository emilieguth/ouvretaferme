<?php
namespace selling;

/**
 * Reconstruit la table anonymisée des saisons de vente depuis les lignes de vente.
 *
 * Lancée chaque nuit par le cron de la bibliothèque de cultures, après la projection des prix au
 * détail, sur la même assiette de structures : active, consentante, productrice réelle.
 *
 * Une case par couple (espèce de référence, mois civil) porte le chiffre des lignes livrées de la
 * fenêtre glissante, et n'est écrite que si elle passe le seuil d'anonymat. Les totaux par mois, par
 * espèce et de l'année, qui somment aussi les cases sous le seuil, sont écrits à part dans
 * `SaleTotal`. La composition des paniers en tire le poids d'un mois dans les ventes d'une espèce
 * (`aggregate\CompositionSourceLib::getSaleSeasonality()`), et c'est tout ce qu'elle en lit.
 *
 * Ne sont cuites ici que les règles qui ne sont pas des boutons :
 * - l'assiette, et la fenêtre glissante de douze mois ;
 * - le mois civil de livraison, sans l'année ;
 * - le passage à l'espèce de référence ;
 * - le seuil d'anonymat, en deçà duquel rien n'est écrit qui ne soit un total.
 *
 * Aucune écriture dans `selling`, `product` ni `plant`.
 */
class SaleProjectionLib {

	/**
	 * La fenêtre glissante lue, en mois : celle des prix au détail, pour que les deux tables que lit
	 * la composition des paniers décrivent la même année.
	 */
	private const MONTHS = 12;

	public static function project(): array {

		$structureIds = PriceProjectionLib::getStructureIds();

		$cells = self::getCells($structureIds);
		$cSale = self::getSales($cells);
		$cSaleTotal = self::getTotals($cells);

		self::publish($cSale, $cSaleTotal);

		return [
			'sales' => $cSale->count(),
			'totals' => $cSaleTotal->count(),
		];

	}

	/**
	 * Réécrit les deux tables en place, sous une seule transaction : pour la raison écrite sur
	 * PriceProjectionLib::publish(), l'UNIQUE (plant, month) interdisant d'écrire la version neuve
	 * à côté de l'ancienne, et pour qu'un lecteur ne lise jamais les cases d'un passage avec les totaux
	 * d'un autre.
	 */
	protected static function publish(\Collection $cSale, \Collection $cSaleTotal): void {

		\aggregate\Sale::model()->beginTransaction();

			\aggregate\SaleLib::deleteAll();
			\aggregate\SaleTotalLib::deleteAll();
			\aggregate\SaleLib::createCollection($cSale);
			\aggregate\SaleTotalLib::createCollection($cSaleTotal);

		\aggregate\Sale::model()->commit();

	}

	/**
	 * Les cases, `[id d'espèce de référence][mois] => ['amount' => …, 'structureIds' => [id => TRUE]]`.
	 *
	 * Le montant est tenu en dix-millièmes d'euro, entiers : `netPriceIncludingVat` porte quatre
	 * décimales, et une somme de flottants arrondie au centime tombe du mauvais côté d'un demi-centime
	 * (4 cases sur 1 267 en dev).
	 */
	protected static function getCells(array $structureIds): array {

		if($structureIds === []) {
			return [];
		}

		$cItem = self::getItems($structureIds);

		if($cItem->empty()) {
			return [];
		}

		$cProduct = \product\Product::model()
			->select(['id', 'structure', 'plant'])
			->whereId('IN', array_unique($cItem->getColumn('product')))
			->getCollection(index: 'id');

		// Des produits de plusieurs structures : l'espèce de chacun se lit dans la base de sa structure
		\product\ProductLib::fillPlants($cProduct, ['reference']);

		$cells = [];

		foreach($cItem as $eItem) {

			$plantId = $cProduct[$eItem['product']]['plant']['reference']['id'];

			$cells[$plantId][$eItem['month']]['amount'] ??= 0;
			$cells[$plantId][$eItem['month']]['amount'] += $eItem['amount'];
			$cells[$plantId][$eItem['month']]['structureIds'][$eItem['structure']] = TRUE;

		}

		return $cells;

	}

	/**
	 * Le chiffre des lignes de vente par (structure, produit, mois), en une requête groupée.
	 *
	 * L'assiette se lit sur la ligne seule, sans joindre la vente : `sellingItem.status` et
	 * `sellingItem.profile` sont les copies de ceux de la vente, et la jointure ne rend qu'une ligne
	 * de plus sur 303 515 en dev (une ligne restée `sale-market` après la sortie de caisse de sa vente,
	 * que `MarketLib` ne recopie pas sur la ligne).
	 *
	 * - `SALE` et `MARKET` seulement : une ligne `SALE_MARKET` est déjà comptée dans la vente de caisse
	 *   `MARKET` qui la reprend, et une ligne `PURCHASE`, `COMPOSITION` ou `SHARED` ne décrit pas une
	 *   vente de la structure ;
	 * - aucun panier composé : ni sa ligne, dont le produit composé n'a pas d'espèce et sort avec les
	 *   produits qui ne sont pas de profil `PLANT`, ni ses ingrédients (`ingredientOf`), dont
	 *   ItemLib::createIngredients() fixe le montant au prorata du prix du panier et non à la vente ;
	 * - ni la revente, qui dirait ce que la structure achète et non ce qu'elle produit ;
	 * - tout client : une vente à un professionnel compte, au montant TTC, pour que le chiffre d'une
	 *   structure qui vend hors TVA et celui d'une structure assujettie se somment sur la même base.
	 *
	 * Le mois se regroupe par son expression passée en `Sql` : une chaîne serait résolue vers une
	 * colonne, et `only_full_group_by` refuserait la requête.
	 *
	 * Une espèce sans référence n'aurait pas de case où aller : ses produits sont écartés avant la
	 * requête, par getProductIds().
	 */
	protected static function getItems(array $structureIds): \Collection {

		$productIds = self::getProductIds($structureIds);

		if($productIds === []) {
			return new \Collection();
		}

		$mItem = \selling\Item::model();

		return $mItem
			->select([
				'structure' => new \Sql('structure', 'int'),
				'product' => new \Sql('product', 'int'),
				'month' => new \Sql('MONTH(deliveredAt)', 'int'),
				'amount' => new \Sql('SUM(netPriceIncludingVat) * 10000', 'int'),
			])
			->whereStructure('IN', $structureIds)
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format(toDate(\Clock::shift('-'.self::MONTHS.' months'))).' AND '.$mItem->format(\Clock::date())))
			->whereStatus(\selling\Sale::DELIVERED)
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->whereIngredientOf(NULL)
			->whereNumber('>', 0)
			->where('distribution IS NULL OR distribution != '.$mItem->format(\selling\Item::RESALE))
			->whereProduct('IN', $productIds)
			->group([new \Sql('structure'), new \Sql('product'), new \Sql('MONTH(deliveredAt)')])
			->getCollection();

	}

	/**
	 * Les produits de profil `PLANT` des structures `$structureIds` dont l'espèce est la copie d'une
	 * espèce de référence. Le couple (structure, espèce) les désigne, un id d'espèce n'étant unique
	 * que borné par sa structure.
	 */
	private static function getProductIds(array $structureIds): array {

		$cStructure = new \Collection(array_map(fn(int $structureId) => new \structure\Structure(['id' => $structureId]), $structureIds));

		$cPlantWithoutReference = \plant\PlantLib::getWithoutReferenceByStructures($cStructure);

		$cProduct = \product\Product::model()
			->select(['id', 'structure', 'plant'])
			->whereStructure('IN', $structureIds)
			->whereProfile(\product\Product::PLANT)
			->where('plant IS NOT NULL')
			->getCollection();

		$productIds = [];

		foreach($cProduct as $eProduct) {

			if($cPlantWithoutReference[$eProduct['structure']['id']]->offsetExists($eProduct['plant']['id']) === FALSE) {
				$productIds[] = $eProduct['id'];
			}

		}

		return $productIds;

	}

	/**
	 * Une ligne par case servie, dans l'ordre des clés et non dans celui du parcours, pour la raison
	 * écrite sur PriceProjectionLib::getPrices(). Une case sous le seuil (isServed()) n'est pas
	 * écrite : elle ne compte que dans les totaux (getTotals()).
	 */
	protected static function getSales(array $cells): \Collection {

		$structuresTotal = self::countStructures($cells);

		ksort($cells);

		$cSale = new \Collection();

		foreach($cells as $plantId => $months) {

			ksort($months);

			foreach($months as $month => $cell) {

				if(self::isServed($cell, $structuresTotal) === FALSE) {
					continue;
				}

				$cSale[] = new \aggregate\Sale([
					'plant' => new \reference\Plant(['id' => $plantId]),
					'month' => $month,
					'contributors' => count($cell['structureIds']),
					'amount' => self::getCents($cell['amount']) / 100,
				]);

			}

		}

		return $cSale;

	}

	/**
	 * Les totaux que lit la saison de vente : celui de chaque mois, celui de chaque espèce sur
	 * l'année, celui de l'année. Chacun somme toutes les cases, servies ou non.
	 *
	 * Un total se lit à côté des cases servies qu'il couvre, donc il livre aussi leur différence, le
	 * reste, c'est-à-dire la somme des cases sous le seuil. Un total n'est donc écrit que si ce reste
	 * passe lui-même le seuil d'anonymat (isServed()), comme s'il était une case. Sinon il n'est pas
	 * écrit, et la lecture reprend à sa place la somme des cases servies
	 * (`aggregate\CompositionSourceLib::getSaleSeasonality()`) : ni le reste ni le total ne se déduisent
	 * alors de la base. Un total sans reste n'est pas écrit non plus, la somme des cases servies
	 * disant exactement la même chose.
	 *
	 * Rien n'est écrit pour un mois ou une espèce sans case servie, dont la lecture n'a aucun poids à
	 * calculer. Mesuré sur la base de dev le 2026-09-26 : 20 espèces sur 76 ont un reste de moins de
	 * dix structures et perdent leur total, les douze mois et l'année gardent le leur.
	 *
	 * Les sommes se font en centimes entiers, sur le montant arrondi de chaque case : le total est
	 * exactement la somme des cases telles qu'une lecture de toutes les cases l'aurait faite.
	 */
	protected static function getTotals(array $cells): \Collection {

		$structuresTotal = self::countStructures($cells);

		$byMonth = [];
		$byPlant = [];
		$byYear = [];

		foreach($cells as $plantId => $months) {

			foreach($months as $month => $cell) {

				$isServed = self::isServed($cell, $structuresTotal);
				$cents = self::getCents($cell['amount']);

				self::addCell($byMonth[$month], $cell, $cents, $isServed);
				self::addCell($byPlant[$plantId], $cell, $cents, $isServed);
				self::addCell($byYear[0], $cell, $cents, $isServed);

			}

		}

		ksort($byMonth);
		ksort($byPlant);

		$cSaleTotal = new \Collection();

		foreach($byMonth as $month => $total) {
			if(self::isWritten($total, $structuresTotal)) {
				$cSaleTotal[] = self::getSaleTotal(new \reference\Plant(), $month, $total);
			}
		}

		foreach($byPlant as $plantId => $total) {
			if(self::isWritten($total, $structuresTotal)) {
				$cSaleTotal[] = self::getSaleTotal(new \reference\Plant(['id' => $plantId]), NULL, $total);
			}
		}

		foreach($byYear as $total) {
			if(self::isWritten($total, $structuresTotal)) {
				$cSaleTotal[] = self::getSaleTotal(new \reference\Plant(), NULL, $total);
			}
		}

		return $cSaleTotal;

	}

	/**
	 * Ajoute une case à un total, `NULL` pour un total pas encore ouvert.
	 */
	protected static function addCell(?array &$total, array $cell, int $cents, bool $isServed): void {

		$total ??= ['cents' => 0, 'structureIds' => [], 'served' => FALSE, 'remainder' => ['structureIds' => []]];

		$total['cents'] += $cents;
		$total['structureIds'] += $cell['structureIds'];

		if($isServed) {
			$total['served'] = TRUE;
		} else {
			$total['remainder']['structureIds'] += $cell['structureIds'];
		}

	}

	/**
	 * Un total s'écrit s'il couvre une case servie et que son reste n'est ni vide ni sous le seuil.
	 */
	protected static function isWritten(array $total, int $structuresTotal): bool {

		return (
			$total['served'] and
			$total['remainder']['structureIds'] !== [] and
			self::isServed($total['remainder'], $structuresTotal)
		);

	}

	protected static function getSaleTotal(\reference\Plant $ePlant, ?int $month, array $total): \aggregate\SaleTotal {

		return new \aggregate\SaleTotal([
			'plant' => $ePlant,
			'month' => $month,
			'contributors' => count($total['structureIds']),
			'amount' => $total['cents'] / 100,
		]);

	}

	/**
	 * Le nombre de structures distinctes du relevé, dont le seuil d'anonymat prend une part.
	 */
	protected static function countStructures(array $cells): int {

		$structureIds = [];

		foreach($cells as $months) {
			foreach($months as $cell) {
				$structureIds += $cell['structureIds'];
			}
		}

		return count($structureIds);

	}

	/**
	 * Le seuil d'anonymat d'une case, celui des créneaux de la bibliothèque de cultures, dont la
	 * composition des paniers lit déjà les récoltes : au moins `SLOT_STRUCTURES_MIN` structures, et
	 * au moins `SLOT_STRUCTURES_SHARE_MIN` % des structures du relevé. Le second compte ici, à la
	 * différence des prix : une espèce vendue par dix structures sur mille ne dit pas la saison de
	 * l'espèce, elle dit celle de ces dix-là.
	 */
	protected static function isServed(array $cell, int $structuresTotal): bool {

		$contributors = count($cell['structureIds']);

		return (
			$contributors >= \aggregate\CultivationSetting::SLOT_STRUCTURES_MIN and
			$contributors * 100 / $structuresTotal >= \aggregate\CultivationSetting::SLOT_STRUCTURES_SHARE_MIN
		);

	}

	/**
	 * Des dix-millièmes d'euro aux centimes entiers, la moitié arrondie vers le haut comme le
	 * `ROUND()` de MySQL sur un décimal positif, et par une division entière pour que le flottant n'y
	 * soit pour rien.
	 */
	protected static function getCents(int $amount): int {

		return intdiv($amount + 50, 100);

	}

}
?>
