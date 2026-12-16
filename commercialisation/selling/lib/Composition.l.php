<?php
namespace selling;

/**
 * Les repères d'une composition de panier (chantier paniers, lot L1) :
 * - la valeur au tarif rapportée au prix du panier (P-19) ;
 * - les espèces que le panier contient ;
 * - l'ardoise du jour, qui met côte à côte les paniers composés pour une même date (P-47) ;
 * - la composition préremplie depuis une semaine des paniers de toolbox (r37b, r39).
 *
 * Tout se lit dans la base commune (selling, product, plant), sauf Paniers de l'année (toolbox), qui
 * vit dans la base de la structure, déjà connectée par la page qui appelle.
 */
class CompositionLib {

	// Deux semaines de part et d'autre de la livraison : « Repartir de » reste dans la saison du panier (retour du 2026-12-06)
	const RESTART_DAYS = 14;

	/**
	 * La jauge de valeur, telle que l'écran la dessine : une barre qui va de 0 à
	 * COMPOSITION_GAUGE_SCALE fois le prix, la part sous le prix, la part au-delà, et le repère du prix.
	 *
	 * Le même calcul existe en JS (`SellingComposition.update()`), qui le rejoue à chaque geste sur le bon :
	 * les deux lisent la même échelle, que le pied du panneau transmet en attribut.
	 *
	 * Sans prix (le produit composé n'a pas de prix pour ce type de vente), il n'y a rien à rapporter :
	 * la jauge ne porte que la valeur.
	 */
	public static function getGauge(float $value, ?float $price): array {

		if($price === NULL or $price <= 0) {
			return [
				'value' => $value,
				'price' => NULL,
				'inside' => 0.0,
				'over' => 0.0,
				'mark' => 0.0,
				'variation' => NULL
			];
		}

		$top = $price * SellingSetting::COMPOSITION_GAUGE_SCALE;

		return [
			'value' => $value,
			'price' => $price,
			// Un total négatif vide la barre, comme `SellingComposition.updateGauge()`
			'inside' => round(100 * max(0.0, min($value, $price)) / $top, 2),
			'over' => round(100 * max(0.0, min($value, $top) - $price) / $top, 2),
			'mark' => round(100 / SellingSetting::COMPOSITION_GAUGE_SCALE, 2),
			// Aucun écart à afficher tant que rien n'est composé : « -100 % » ne dirait rien d'utile
			'variation' => ($value > 0) ? (int)round(100 * ($value / $price - 1)) : NULL
		];

	}

	/**
	 * Le prix auquel le panier est vendu, dans les taxes de la composition.
	 *
	 * C'est le prix saisi pour le type de vente, sans le prix calculé depuis l'autre type : le
	 * panneau de composition l'affiche déjà ainsi (« toujours vendu à … »), et la jauge doit
	 * comparer au même chiffre que le texte au-dessus d'elle.
	 */
	public static function getPrice(Sale $eSale, \product\Product $eProductComposition): ?float {

		$eSale->expects(['type']);

		// Le produit composé a pu être supprimé depuis : la vente reste, sans prix de référence
		if($eProductComposition->empty()) {
			return NULL;
		}

		$eProductComposition->expects(['privatePrice', 'proPrice']);

		return match($eSale['type']) {
			Sale::PRIVATE => $eProductComposition['privatePrice'],
			Sale::PRO => $eProductComposition['proPrice']
		};

	}

	/**
	 * La jauge d'une composition déjà enregistrée : sa valeur est le total de la vente, dans ses taxes.
	 */
	public static function getGaugeBySale(Sale $eSale, \product\Product $eProductComposition): array {

		$eSale->expects(['taxes', 'priceExcludingVat', 'priceIncludingVat']);

		$value = match($eSale['taxes']) {
			Sale::EXCLUDING => $eSale['priceExcludingVat'],
			Sale::INCLUDING => $eSale['priceIncludingVat']
		};

		return self::getGauge((float)$value, self::getPrice($eSale, $eProductComposition));

	}

	/**
	 * Le formulaire d'une composition posée : son contenu enregistré (`items`), ou un autre départ que
	 * « Repartir de » propose, repris comme à la création (`fillWithRestart()`, retour du 2026-12-06).
	 * Le menu de « Repartir de » se remplit dans les deux cas. Un départ garde la date que le champ portait
	 * au clic (`$deliveredAt`), même changée depuis l'ouverture du formulaire.
	 */
	public static function fillForUpdate(Sale $eSale, string $from = 'items', int $sale = 0, ?string $deliveredAt = NULL): void {

		// Le formulaire repose le jeton du catalogue que la composition garde ; ses lignes enregistrées gardent leur prix
		// (relecture du 2026-12-06), seules les lignes reprises par « Repartir de » prennent ceux du catalogue
		$eSale['eCatalog'] = self::getCatalogBySale($eSale, $eSale);

		if($from !== 'items') {
			self::fillWithRestart($eSale, $from, $deliveredAt ?? $eSale['deliveredAt'], $sale);
			return;
		}

		self::fillWithItems($eSale);
		self::fillRestarts($eSale);

		$eSale['compositionFrom'] = 'empty';
		$eSale['eSaleFrom'] = new Sale();
		$eSale['compositionGauge'] = self::getGaugeBySale($eSale, $eSale['compositionOf']);

	}

	/**
	 * Le panneau « Modifier la composition » reprend l'étal de création, son bon prérempli d'après le
	 * contenu enregistré (retours de recette du 2026-09-17).
	 *
	 * Chaque ligne du bon porte l'article lui-même et non une ligne neuve : son prix, son unité, son
	 * colisage et sa TVA sont ceux de l'article, et un produit dont le tarif a changé depuis garde le
	 * prix auquel il a été composé. Un produit qui n'est plus proposé (désactivé, supprimé, plus
	 * vendu à ce type de client) reste sur l'étal et dans le bon, pour que l'enregistrer ne le retire
	 * pas en silence ; retirer sa ligne du bon le retire.
	 *
	 * Seul un doublon (un même produit porté deux fois) n'a qu'une ligne : le bon n'en a qu'une par
	 * produit. Mesuré sur les compositions modifiables : aucun.
	 */
	public static function fillWithItems(Sale $eSale): void {

		$eSale->expects(['cProduct']);

		$cItem = ItemLib::getBySale($eSale)->find(fn(Item $eItem) => $eItem['product']->notEmpty());

		$cProductMissing = \product\ProductLib::getByIds(
			array_values(array_diff($cItem->getColumnCollection('product')->getIds(), $eSale['cProduct']->getIds())),
			index: 'id'
		);

		foreach($cProductMissing as $eProduct) {
			$eSale['cProduct'][$eProduct['id']] = $eProduct;
		}

		if($cProductMissing->notEmpty()) {
			$eSale['cProduct']->sort('name', natural: TRUE);
		}

		foreach($cItem as $eItem) {

			// Le champ de prix d'une ligne lit son barème sans garde : il se pose ici comme pour une ligne neuve
			$eItem['sale'] = $eSale;
			$eItem['grid'] = new Grid();
			GridLib::applyPriceStepsToItem($eItem, $eItem['grid'], $eSale['type']);

			$eProduct = $eSale['cProduct'][$eItem['product']['id']];
			$eProduct['item'] = $eItem;
			$eProduct['checked'] = TRUE;

		}

	}

	/**
	 * L'espèce de chaque produit proposé à la composition, pour que le pied sache quelles vignettes
	 * montrer quand le produit entre dans le bon. Un produit sans espèce n'y figure pas : il ne compte pas
	 * (décision du 2026-09-16, « pas d'espèce = rien d'affiché »).
	 */
	public static function getPlantIdsByProducts(\Collection $cProduct): array {

		$plants = [];

		foreach($cProduct as $eProduct) {

			if($eProduct['plant']->notEmpty()) {
				$plants[$eProduct['id']] = $eProduct['plant']['id'];
			}

		}

		return $plants;

	}

	/**
	 * Ce que pèse une unité de chaque produit proposé, en kilos, pour le poids moyen de la synthèse :
	 * `[id de produit => ['kilos' => ?float, 'estimated' => bool]]`, que `CompositionSeasonLib` multiplie
	 * par la quantité de chaque ligne.
	 *
	 * Une unité de poids se convertit sans approximation (`UnitLib::CONVERSIONS`). Une botte ou une pièce
	 * prend le poids courant de son espèce (`ToolboxSetting::COMPOSITION_WEIGHTS`), qui n'est qu'une
	 * référence : le poids est alors estimé. Paniers de l'année affine ce poids par celui qu'une
	 * structure a tapé ou mesuré sur ses cultures d'une saison (`toolbox\CompositionLib::getWeightReferenceByUnit()`) ;
	 * une composition de vente ne se rattache ni à un plan ni à une saison, et garde la référence commune. Une autre unité, ou une botte dont l'espèce n'a pas de poids
	 * courant, n'a pas de poids : elle ne compte pas, et le total devient lui aussi une estimation.
	 */
	public static function getKilosByProducts(\Collection $cProduct): array {

		$kilos = [];

		foreach($cProduct as $eProduct) {

			$unit = $eProduct['unit']->empty() ? NULL : $eProduct['unit']['fqn'];
			$conversion = \product\UnitLib::CONVERSIONS[$unit ?? ''] ?? NULL;

			if($conversion !== NULL and $conversion[0] === 'weight') {
				$kilos[$eProduct['id']] = ['kilos' => (float)$conversion[1] / 1000, 'estimated' => FALSE];
			} else if($eProduct['plant']->notEmpty() and isset(\toolbox\ToolboxSetting::COMPOSITION_WEIGHTS[$eProduct['plant']['fqn'] ?? ''][$unit ?? ''])) {
				$kilos[$eProduct['id']] = ['kilos' => \toolbox\ToolboxSetting::COMPOSITION_WEIGHTS[$eProduct['plant']['fqn']][$unit], 'estimated' => TRUE];
			} else {
				$kilos[$eProduct['id']] = ['kilos' => NULL, 'estimated' => TRUE];
			}

		}

		return $kilos;

	}

	/**
	 * Le catalogue d'où part une composition neuve, parmi les catalogues actifs de son type, qui sont ceux que
	 * propose la recherche de l'étal : il y pose son jeton et ses prix s'appliquent (retour du 2026-12-06). « Repartir
	 * de » le reporte sur ses liens, et la composition enregistrée le garde (`Sale::$catalogs`).
	 */
	public static function getSearchCatalog(Sale $eSale, ?int $catalog): \catalog\Catalog {

		if($catalog === NULL) {
			return new \catalog\Catalog();
		}

		$eSale->expects(['structure', 'type']);

		return \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type'])
			->validateOffset($catalog)[$catalog];

	}

	/**
	 * Le catalogue que garde une composition enregistrée, `$eSaleFrom` quand elle est reprise par « Repartir de ».
	 * Un catalogue supprimé depuis, ou qui ne vend plus au type de `$eSale`, n'a plus de prix à lui donner : la
	 * composition se rouvre sans lui.
	 */
	public static function getCatalogBySale(Sale $eSale, Sale $eSaleFrom): \catalog\Catalog {

		$eSale->expects(['structure', 'type']);
		$eSaleFrom->expects(['catalogs']);

		if($eSaleFrom['catalogs'] === NULL) {
			return new \catalog\Catalog();
		}

		return \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type'], onlyIds: $eSaleFrom['catalogs'])->first() ?? new \catalog\Catalog();

	}

	/**
	 * Les lignes neuves ou reprises d'une composition qui porte un catalogue prennent le prix qu'il donne à leur produit, comme la saisie
	 * d'une vente depuis un catalogue (`OfferLib::exportAsSelling()`) et comme `Item.getCatalogPrice()` sur les
	 * cartes : sans quoi son jeton annoncerait des prix que le bon ne porte pas. Un produit hors du catalogue garde son
	 * prix. Les quantités déjà posées se recomptent au nouveau prix.
	 */
	public static function applyCatalog(Sale $eSale): void {

		$eSale->expects(['eCatalog', 'cProduct']);

		if($eSale['eCatalog']->empty()) {
			return;
		}

		foreach(\catalog\OfferLib::getByCatalog($eSale['eCatalog']) as $eOffer) {

			$productId = $eOffer['product']['id'];

			if($eSale['cProduct']->offsetExists($productId) === FALSE) {
				continue;
			}

			$eItem = $eSale['cProduct'][$productId]['item'];
			$eItem['unitPrice'] = $eOffer['price'];
			$eItem['unitPriceInitial'] = $eOffer['priceInitial'];

			if($eItem['number'] !== NULL) {
				$eItem['price'] = $eItem->calcPrice();
			}

		}

	}

	/**
	 * Le retour de chaque espèce dans les compositions précédentes du même panier (B3-A, lot L1d) :
	 * une case par composition parmi les COMPOSITION_RETURNS dernières, de la plus ancienne à la plus
	 * récente, pleine quand l'espèce y était, la date du dernier passage quand elle n'est dans
	 * aucune de ces cases (NULL : jamais), et la couleur de l'espèce, que prend une case pleine.
	 *
	 * Les précédentes sont celles d'avant la date de la composition, celle qu'elle porte ou celle que le
	 * formulaire d'une composition neuve propose, jamais une composition à venir (décidé le 2026-09-18). Dans le
	 * formulaire d'une composition neuve, `SellingComposition.refreshDate()` suit la date quand elle change
	 * (retour du 2026-12-06) ; celui d'une composition posée garde la date du chargement. Sans précédente, le
	 * tableau est vide et la ligne n'a rien à montrer.
	 *
	 * Chaque relevé porte le nom de ce qu'il suit, l'espèce ou le produit sans espèce, que la bulle d'une case dit :
	 * une case pleine sur « Carotte botte » peut venir de la carotte en vrac.
	 *
	 * Trois lectures : la liste des compositions (index unique `compositionOf, deliveredAt`), les
	 * lignes des seules dernières pour les cases, puis, pour les plus anciennes, une date par produit.
	 * La troisième est groupée pour que ce qui s'hydrate soit borné par le catalogue et non par
	 * l'historique, qui grossit d'une composition par semaine et par panier.
	 *
	 * Un produit sans espèce a ses cases à lui, relevées sur ce seul produit et sans couleur (retour du
	 * 2026-12-06) : il n'a pas d'espèce qu'un autre produit ramènerait. Les cases se relèvent par
	 * `getReturnKey()`, qui sépare les deux, et le tableau est indexé par produit proposé : l'écran
	 * lit les cases de chaque carte sans refaire la clé.
	 */
	public static function getReturns(Sale $eSale): array {

		$eSale->expects(['structure', 'compositionOf', 'cProduct', 'deliveredAt']);

		$cSale = Sale::model()
			->select(['id', 'deliveredAt'])
			->whereCompositionOf($eSale['compositionOf'])
			->whereStructure($eSale['structure'])
			->whereProfile(Sale::COMPOSITION)
			->whereDeliveredAt('<', $eSale['deliveredAt'])
			->sort(['deliveredAt' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		if($cSale->empty()) {
			return [];
		}

		$cSaleRecent = $cSale->slice(0, min($cSale->count(), SellingSetting::COMPOSITION_RETURNS), preserveKeys: TRUE);
		$cSaleOlder = $cSale->slice($cSaleRecent->count(), preserveKeys: TRUE);

		// Les cases se lisent de gauche à droite, de la plus ancienne à la plus récente
		$recent = array_reverse($cSaleRecent->getIds());

		$in = [];

		$cItemRecent = Item::model()
			->select([
				'sale',
				'product' => ['plant']
			])
			->whereSale('IN', $recent)
			->whereIngredientOf(NULL)
			->whereProduct('!=', NULL)
			->getCollection();

		foreach($cItemRecent as $eItem) {
			$in[self::getReturnKey($eItem['product'])][$eItem['sale']['id']] = TRUE;
		}

		$last = [];

		if($cSaleOlder->notEmpty()) {

			$cItemOlder = Item::model()
				->select([
					'product' => ['plant'],
					'last' => new \Sql('MAX(deliveredAt)')
				])
				->whereSale('IN', $cSaleOlder)
				->whereIngredientOf(NULL)
				->whereProduct('!=', NULL)
				->group('product')
				->getCollection();

			foreach($cItemOlder as $eItem) {
				$key = self::getReturnKey($eItem['product']);
				$last[$key] = max($last[$key] ?? $eItem['last'], $eItem['last']);
			}

		}

		$returns = [];
		$dates = array_map(fn(int $saleId) => $cSale[$saleId]['deliveredAt'], $recent);

		// Seules les cases lisent le nom et la couleur de l'espèce : les lire ici évite de l'ajouter à `Product::getSelection()`, que tout le logiciel charge
		$plantIds = array_unique(self::getPlantIdsByProducts($eSale['cProduct']));

		$cPlant = ($plantIds === []) ? new \Collection() : \plant\Plant::model()
			->select(['id', 'name', 'color'])
			->whereId('IN', $plantIds)
			->getCollection(index: 'id');

		foreach($eSale['cProduct'] as $eProduct) {

			$key = self::getReturnKey($eProduct);
			$lastDate = isset($in[$key]) ? NULL : ($last[$key] ?? NULL);

			$returns[$eProduct['id']] = [
				'in' => array_map(fn(int $saleId) => isset($in[$key][$saleId]), $recent),
				'dates' => $dates,
				'last' => $lastDate,
				'lastDistant' => self::isDistant($lastDate),
				'name' => $eProduct['plant']->empty() ? $eProduct['name'] : $cPlant[$eProduct['plant']['id']]['name'],
				'color' => $eProduct['plant']->empty() ? NULL : $cPlant[$eProduct['plant']['id']]['color']
			];

		}

		return $returns;

	}

	/** La clé des cases de retour d'un produit : son espèce, ou le produit lui-même quand il n'en a pas. */
	private static function getReturnKey(\product\Product $eProduct): string {
		return $eProduct['plant']->empty() ? 'product-'.$eProduct['id'] : 'plant-'.$eProduct['plant']['id'];
	}

	/** Plus d'un an glissant avant aujourd'hui : la date du dernier passage s'affiche alors avec son année. */
	public static function isDistant(?string $date): bool {
		return ($date !== NULL and $date < date('Y-m-d', strtotime(\Clock::date().' - 1 year')));
	}

	/**
	 * Les paniers que l'ardoise d'une composition peut porter : les compositions de la structure en
	 * cours le jour où celle-ci est livrée, une par panier, que `reorderComposition()` garantit en
	 * bornant chaque composition à la veille de la suivante. Un panier composé la semaine d'avant et
	 * toujours distribué ce jour-là y figure donc.
	 *
	 * Avec `$ids`, seules restent celles qui y figurent : la sélection vient du navigateur, et seul
	 * ce que rend la requête, bornée par la structure de la composition ouverte, est retenu.
	 */
	public static function getSlateSales(Sale $eSale, ?array $ids = NULL): \Collection {

		$eSale->expects(['structure', 'deliveredAt']);

		$cSale = Sale::model()
			->select([
				'id', 'type', 'taxes', 'deliveredAt', 'compositionEndAt',
				'compositionOf' => ['name', 'additional', 'privatePrice', 'proPrice']
			])
			->whereStructure($eSale['structure'])
			->whereProfile(Sale::COMPOSITION)
			->whereDeliveredAt('<=', $eSale['deliveredAt'])
			->where('compositionEndAt IS NULL OR compositionEndAt >= '.Sale::model()->format($eSale['deliveredAt']))
			->getCollection(NULL, NULL, 'id');

		if($ids !== NULL) {
			// Comparaison large : un id posté arrive en chaîne. Elle laisse passer des écritures voisines
			// d'un entier (' 12', '12.0', '1.2e1' égalent 12), jamais un tableau ni un texte. Rien de ce qui
			// est posté ne ressort : la suite ne manipule que les ids de la requête (getSlateUrl)
			$cSale = $cSale->find(fn(Sale $eSaleComposition) => in_array($eSaleComposition['id'], $ids));
		}

		foreach($cSale as $eSaleComposition) {

			// Une composition d'un seul jour ou sans suite n'a pas de fin à afficher
			$eSaleComposition['slatePeriodEnd'] = ($eSaleComposition['compositionEndAt'] === $eSaleComposition['deliveredAt']) ? NULL : $eSaleComposition['compositionEndAt'];

		}

		// Du panier le moins cher au plus cher : c'est l'ordre dans lequel on les remplit sur la table
		$cSale->sort(function(Sale $eSaleFirst, Sale $eSaleSecond) {
			return self::getSlateOrder($eSaleFirst) <=> self::getSlateOrder($eSaleSecond);
		});

		return $cSale;

	}

	/**
	 * Les articles de la composition d'un panier le jour donné : ceux qui entrent comme ingrédients dans une vente du
	 * panier livrée ce jour-là. Vide si le panier n'a pas de composition ce jour-là.
	 */
	public static function getIngredients(\product\Product $eProductComposition, string $date): \Collection {

		$eSale = SaleLib::whereCompositionAt(Sale::model(), $date)
			->select('id')
			->whereCompositionOf($eProductComposition)
			->whereProfile(Sale::COMPOSITION)
			->get();

		return $eSale->empty() ? new \Collection() : ItemLib::getBySale($eSale);

	}

	/**
	 * Ce que vaut un panier remplacé par ses articles dans une vente de `$eSale`, pour un panier : le total de sa
	 * composition dans les taxes de la vente, sa part que la remise du client atteint, le nombre de ses articles, et la plus petite et la plus grande remise des
	 * clients, que la vente de chacun portera (`SaleLib::fillForCreate()`). NULL sans composition ce jour-là.
	 */
	public static function getReplacement(Sale $eSale, \product\Product $eProductComposition, string $date, \Collection $cCustomer): ?array {

		$eSale->expects(['taxes']);

		$cItemIngredient = self::getIngredients($eProductComposition, $date);

		if($cItemIngredient->empty()) {
			return NULL;
		}

		$value = 0.0;
		$valueDiscountable = 0.0;

		foreach($cItemIngredient as $eItem) {

			$unitPrice = self::getUnitPriceIn($eItem, $eSale['taxes']);
			$price = round($unitPrice * $eItem['number'] * ($eItem['packaging'] ?? 1), 2);

			$value += $price;

			// La remise du client ne porte que sur les articles que la vente remisera, ceux que `ItemLib::prepareDiscountable()` marque
			$eItemReplacement = new Item([
				'discountable' => $eItem['product']->empty() ? TRUE : $eItem['product']['discountable'],
				'unitPrice' => $unitPrice
			]);

			if($eItemReplacement->isInDiscountBase()) {
				$valueDiscountable += $price;
			}

		}

		$discounts = $cCustomer->empty() ? [0] : $cCustomer->getColumn('discount');

		return [
			'value' => $value,
			'valueDiscountable' => $valueDiscountable,
			'articles' => $cItemIngredient->count(),
			'discountMin' => min($discounts),
			'discountMax' => max($discounts)
		];

	}

	/**
	 * Les articles qui remplacent les lignes d'un panier dans une vente : ceux de la composition du jour de la vente, à leurs
	 * prix et à leurs quantités multipliées par le nombre de paniers. La vente vaut alors ce que vaut le contenu des paniers,
	 * et non leur prix. Ils se construisent comme une saisie du formulaire (`ItemLib::buildFromInput()`), qui refuse ce
	 * qu'une vente neuve ne peut pas porter, un produit supprimé depuis la composition par exemple.
	 *
	 * Chaque article se construit seul : le formulaire n'a pas de ligne à sa position, et son refus se répète donc sur la
	 * case, avec son nom (retour du 2026-12-06).
	 */
	public static function buildReplacement(Sale $eSale, \Collection $cItemBasket): \Collection {

		$eSale->expects(['deliveredAt', 'taxes']);

		$cItemIngredient = self::getIngredients($cItemBasket->first()['product'], $eSale['deliveredAt']);

		if($cItemIngredient->empty()) {
			Sale::fail('basketReplace.composition');
			return new \Collection();
		}

		$baskets = 0.0;

		foreach($cItemBasket as $eItemBasket) {
			$baskets += $eItemBasket['number'] * ($eItemBasket['packaging'] ?? 1);
		}

		$cItem = new \Collection();

		foreach($cItemIngredient as $position => $eItem) {

			$values = [
				'product' => $eItem['product']->empty() ? '' : $eItem['product']['id'],
				'nature' => $eItem['nature'],
				'organic' => $eItem['organic'],
				'qualities' => (string)$eItem['qualities'],
				'name' => $eItem['name'],
				'packaging' => $eItem['packaging'] ?? '',
				'locked' => Item::PRICE,
				'unit' => $eItem['unit']->empty() ? '' : $eItem['unit']['id'],
				'unitPrice' => self::getUnitPriceIn($eItem, $eSale['taxes']),
				'unitPriceDiscount' => '',
				'number' => $eItem['number'] * $baskets,
				'price' => '',
				'vatRate' => $eItem['vatRate'] ?? ''
			];

			$input = [];

			foreach($values as $property => $value) {
				$input[$property][$position] = $value;
			}

			// Un article refusé ne laisse que le refus qui le nomme, sur la case : bâti en levant au premier refus
			// (`Fail::bazooka()`, forme de `pass\PassLib::failThrows()`), il n'écrit pas dans la pile des fails celui de sa
			// ligne, que la page ne sait rattacher à aucun champ et qui tomberait dans le bandeau
			$refused = FALSE;

			\Fail::bazooka();

			try {
				$cItem->appendCollection(ItemLib::buildFromInput($eSale, $input, TRUE));
			}
			catch(\Exception $exception) {

				// `Fail::bazooka()` lève une `\Exception` nue dont le message est le nom du refus, toute autre remonte
				if(
					$exception::class !== \Exception::class or
					preg_match('/^([a-z][a-zA-Z0-9]*\\\\)?[A-Z][a-zA-Z0-9]*::[a-zA-Z0-9.]+$/', $exception->getMessage()) === 0
				) {
					throw $exception;
				}

				$refused = TRUE;

			}
			finally {
				\Fail::dove();
			}

			if($refused) {
				Sale::fail('basketReplace.article', ['article' => $eItem['name']]);
			}

		}

		return $cItem;

	}

	/** Le prix unitaire d'un article de la composition, rendu dans les taxes de la vente qui le reçoit. */
	private static function getUnitPriceIn(Item $eItem, string $taxes): float {

		if(
			$eItem['sale']['taxes'] === $taxes or
			$eItem['vatRate'] === NULL
		) {
			return $eItem['unitPrice'];
		}

		return match($taxes) {
			Sale::EXCLUDING => $eItem->calcUnitPriceExcludingVat($eItem['unitPrice']),
			Sale::INCLUDING => $eItem->calcUnitPriceIncludingVat($eItem['unitPrice'])
		};

	}

	/**
	 * L'adresse que Puppeteer lit pour fabriquer le PDF. `PdfLib::build()` la passe à la ligne de
	 * commande sans l'échapper : elle ne s'écrit donc qu'avec les ids que `getSlateSales()` a retenus,
	 * jamais avec la valeur postée.
	 */
	public static function getSlateUrl(Sale $eSale, \Collection $cSale): string {

		return '/selling/composition:getSlate?id='.$eSale['id'].'&'.implode('&', $cSale->makeArray(fn(Sale $eSaleComposition) => 'sales[]='.$eSaleComposition['id']));

	}

	/**
	 * L'ardoise : les paniers retenus parmi ceux de `getSlateSales()`, et leurs produits en lignes.
	 * La troisième requête lit au plus quelques dizaines de lignes par l'index de `sale`.
	 */
	public static function getSlate(Sale $eSale, array $ids): array {

		$cSale = self::getSlateSales($eSale, $ids);

		$cItem = Item::model()
			->select([
				'id', 'sale', 'name', 'number', 'packaging',
				'unit' => \product\Unit::getSelection(),
				'product' => [
					'plant' => ['name', 'fqn', 'vignette']
				]
			])
			->whereSale('IN', $cSale)
			// Un article sans quantité n'a rien à imprimer : sa case reste un tiret
			->whereNumber('!=', NULL)
			->sort([
				'name' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection();

		// Une ligne d'ardoise par produit et par unité, ou par nom pour un article saisi sans produit.
		// L'unité entre dans la clé parce que deux quantités ne s'additionnent que dans la même unité.
		$lines = [];

		foreach($cItem as $eItem) {

			$key = ($eItem['product']->notEmpty() ? 'product-'.$eItem['product']['id'] : 'name-'.$eItem['name']).'-'.($eItem['unit']->notEmpty() ? $eItem['unit']['id'] : '');

			$lines[$key] ??= [
				'name' => $eItem['name'],
				'plant' => $eItem['product']->notEmpty() ? $eItem['product']['plant'] : new \plant\Plant(),
				'unit' => $eItem['unit'],
				'quantities' => []
			];

			// La quantité livrée, colis compris, comme sur la vente ; un produit posé deux fois dans un
			// panier s'additionne, l'ardoise n'ayant qu'une case par panier
			$saleId = $eItem['sale']['id'];
			$lines[$key]['quantities'][$saleId] = ($lines[$key]['quantities'][$saleId] ?? 0.0) + $eItem['number'] * ($eItem['packaging'] ?? 1);

		}

		// Les produits communs au plus grand nombre de paniers en tête, puis l'ordre alphabétique
		uasort($lines, fn(array $first, array $second) => [count($second['quantities']), $first['name']] <=> [count($first['quantities']), $second['name']]);

		return [
			'cSale' => $cSale,
			'lines' => array_values($lines)
		];

	}

	/**
	 * Pose `hasSlate` sur chaque composition : porte-t-elle au moins un article avec une quantité ?
	 * Une composition vide n'a pas d'ardoise, même quand un panier voisin est garni ce jour-là
	 * (décision du 2026-09-17) : le panneau n'ouvre que sur une composition qui s'y coche.
	 */
	public static function fillSlate(\Collection $cSale): void {

		// Une fiche produit qui n'est pas une composition n'a rien à interroger
		if($cSale->empty()) {
			return;
		}

		$sales = Item::model()
			->select(['sale'])
			->whereSale('IN', $cSale)
			->whereNumber('!=', NULL)
			->group(['sale'])
			->getColumn('sale')
			->getIds();

		foreach($cSale as $eSale) {
			$eSale['hasSlate'] = in_array($eSale['id'], $sales);
		}

	}

	/**
	 * Le jour de livraison proposé pour la semaine `$week` d'un plan de paniers : le jour de la semaine
	 * où `$eProductComposition` a été composé la dernière fois, qui est celui où la structure livre ce
	 * produit, sinon le lundi. La date se change dans le panneau.
	 */
	public static function getDeliveredAt(\toolbox\CompositionPlan $eCompositionPlan, int $week, \product\Product $eProductComposition): string {

		$eSaleLast = Sale::model()
			->select(['deliveredAt'])
			->whereStructure($eCompositionPlan['structure'])
			->whereCompositionOf($eProductComposition)
			->sort(['deliveredAt' => SORT_DESC])
			->get();

		$day = $eSaleLast->empty() ? 1 : (int)date('N', strtotime($eSaleLast['deliveredAt']));

		return date('Y-m-d', strtotime(\toolbox\CompositionUi::getIsoWeek($eCompositionPlan['season'], $week).'-'.$day));

	}

	/**
	 * Le jour où la prochaine composition de `$eProductComposition` sera livrée : celui de la première
	 * vente confirmée qui le porte, à partir d'aujourd'hui, sinon aujourd'hui. Une composition déjà posée
	 * pour ce jour-là ou après le prend : la prochaine part alors de la livraison suivante, l'unique
	 * `compositionOf, deliveredAt` refusant une seconde composition le même jour.
	 */
	public static function getNextDeliveredAt(\product\Product $eProductComposition): string {

		$eProductComposition->expects(['structure']);

		$from = \Clock::date();

		$eSaleLast = Sale::model()
			->select(['deliveredAt'])
			->whereStructure($eProductComposition['structure'])
			->whereCompositionOf($eProductComposition)
			->whereDeliveredAt('>=', $from)
			->sort(['deliveredAt' => SORT_DESC])
			->get();

		if($eSaleLast->notEmpty()) {
			$from = date('Y-m-d', strtotime($eSaleLast['deliveredAt'].' + 1 day'));
		}

		$eItem = Item::model()
			->select(['deliveredAt'])
			->whereStructure($eProductComposition['structure'])
			->whereProduct($eProductComposition)
			->whereDeliveredAt('>=', $from)
			->whereStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED, Sale::DELIVERED])
			->sort(['deliveredAt' => SORT_ASC])
			->get();

		return $eItem->empty() ? $from : $eItem['deliveredAt'];

	}

	/**
	 * La semaine de Paniers de l'année d'où `$eSale` peut repartir : celle de sa livraison, dans la taille
	 * du plan qui porte le nom du panier, sinon dans la seule taille à son prix. Vide sans plan, sans
	 * taille qui corresponde, sans panier cette semaine-là, ou pour qui ne lit pas la production.
	 */
	public static function getPlanWeek(Sale $eSale): \toolbox\CompositionWeek {

		$eSale->expects(['structure', 'compositionOf', 'deliveredAt', 'type']);

		$eStructure = $eSale['structure'];

		if($eStructure->acceptComposition() === FALSE) {
			return new \toolbox\CompositionWeek();
		}

		$eCompositionPlan = \toolbox\CompositionPlanLib::getByStructure($eStructure);

		if($eCompositionPlan->empty()) {
			return new \toolbox\CompositionWeek();
		}

		$eCompositionPlan['structure'] = $eStructure;

		if($eCompositionPlan->canRead() === FALSE) {
			return new \toolbox\CompositionWeek();
		}

		$cCompositionFormula = \toolbox\CompositionFormulaLib::getByPlan($eCompositionPlan);
		$cCompositionFormula->setColumn('plan', $eCompositionPlan);

		$name = mb_strtolower($eSale['compositionOf']['name']);
		$eCompositionFormula = $cCompositionFormula->find(fn(\toolbox\CompositionFormula $e) => mb_strtolower($e['name']) === $name, limit: 1, default: new \toolbox\CompositionFormula());

		if($eCompositionFormula->empty()) {

			$price = self::getPrice($eSale, $eSale['compositionOf']);

			$cCompositionFormulaPrice = ($price === NULL) ?
				new \Collection() :
				$cCompositionFormula->find(fn(\toolbox\CompositionFormula $e) => round((float)$e['price'], 2) === round($price, 2));

			if($cCompositionFormulaPrice->count() !== 1) {
				return new \toolbox\CompositionWeek();
			}

			$eCompositionFormula = $cCompositionFormulaPrice->first();

		}

		// Le plan sert de gabarit d'une année à l'autre : seule compte la semaine, comme une structure qui
		// prépare en décembre le plan de la saison suivante et compose encore ses paniers de l'année
		return \toolbox\CompositionSaleLib::getWeek($eCompositionFormula, (int)date('W', strtotime($eSale['deliveredAt'])));

	}

	/**
	 * Ce d'où une composition neuve, livrée le `deliveredAt` de `$eSale`, peut repartir, que « Repartir
	 * de » propose (retour du 2026-12-06), chaque fois à `RESTART_DAYS` jours près :
	 * - `cSaleThisYear`, les compositions du panier autour de ce jour ;
	 * - `cSaleLastYear`, celles du panier autour du même jour un an plus tôt ;
	 * - `cSaleOther`, celles des autres paniers actifs de la structure autour de ce jour, par panier ;
	 * - `eCompositionWeekPlan`, la semaine de Paniers de l'année.
	 *
	 * Une composition du panier ce jour-là est celle qu'on prépare (index unique `compositionOf, deliveredAt`) :
	 * elle ne se propose pas. Chaque composition porte son panier, nom et complément compris, que le menu affiche pour un
	 * autre panier. Deux lectures : toutes les compositions de la structure autour du jour (index
	 * `structure, deliveredAt`), puis celles du panier un an plus tôt.
	 */
	public static function fillRestarts(Sale $eSale): void {

		$eSale->expects(['structure', 'compositionOf', 'deliveredAt']);

		// Déjà lue quand `fillWithRestart()` part de Paniers de l'année
		$eSale['eCompositionWeekPlan'] ??= self::getPlanWeek($eSale);

		$between = function(string $date): \Sql {
			$from = date('Y-m-d', strtotime($date.' - '.self::RESTART_DAYS.' days'));
			$to = date('Y-m-d', strtotime($date.' + '.self::RESTART_DAYS.' days'));
			return new \Sql(Sale::model()->format($from).' AND '.Sale::model()->format($to));
		};

		$cSaleAround = Sale::model()
			->select(['id', 'deliveredAt', 'catalogs', 'compositionOf' => ['name', 'additional', 'profile', 'status']])
			->whereStructure($eSale['structure'])
			->whereProfile(Sale::COMPOSITION)
			->whereDeliveredAt('BETWEEN', $between($eSale['deliveredAt']))
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$eSale['cSaleThisYear'] = $cSaleAround->find(fn(Sale $eSaleAround) => (
			$eSaleAround['compositionOf']->is($eSale['compositionOf']) and
			$eSaleAround['deliveredAt'] !== $eSale['deliveredAt'] and
			// Une composition posée dont le formulaire a changé la date ne se propose pas à elle-même
			$eSaleAround->is($eSale) === FALSE
		));

		$eSale['cSaleOther'] = $cSaleAround
			->find(fn(Sale $eSaleAround) => (
				$eSaleAround['compositionOf']->is($eSale['compositionOf']) === FALSE and
				$eSaleAround['compositionOf']['profile'] === \product\Product::BASKET and
				$eSaleAround['compositionOf']['status'] === \product\Product::ACTIVE
			))
			// Par nom de panier dans l'ordre français, sans casse ni accents, comme la grille de l'année (retour du 2026-12-06)
			->sort(fn(Sale $eSaleA, Sale $eSaleB) => (
				\L::getCollator()->compare($eSaleA['compositionOf']['name'], $eSaleB['compositionOf']['name']) ?:
				strcmp($eSaleA['deliveredAt'], $eSaleB['deliveredAt'])
			));

		$eSale['cSaleLastYear'] = Sale::model()
			->select(['id', 'deliveredAt', 'catalogs', 'compositionOf' => ['name']])
			->whereStructure($eSale['structure'])
			->whereCompositionOf($eSale['compositionOf'])
			->whereProfile(Sale::COMPOSITION)
			->whereDeliveredAt('BETWEEN', $between(date('Y-m-d', strtotime($eSale['deliveredAt'].' - 1 year'))))
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Prépare une composition neuve : sa date, `$deliveredAt` quand le panneau la garde d'un départ à
	 * l'autre, sinon la prochaine livraison ; ce d'où elle peut repartir (`fillRestarts()`) ; et le bon
	 * rempli d'après ce que `$from` désigne, `$sale` nommant la composition reprise, qui doit être l'une
	 * de celles que `fillRestarts()` propose. Sans le départ demandé, le bon reste vide. Paniers de
	 * l'année remplit le bon comme le panneau ouvert depuis sa semaine (`fillWithWeek()`).
	 *
	 * La reprise se fait au tarif du jour : chaque produit garde la ligne que `generateItemsByCustomer()`
	 * lui a préparée, avec son prix, son colisage et sa TVA d'aujourd'hui, le prix pris au catalogue que la
	 * composition porte (`applyCatalog()`), et ne prend que la quantité,
	 * telle quelle, même depuis un autre panier : c'est au producteur de l'ajuster (retour du 2026-12-06).
	 * Cette quantité est celle des unités reprises, rapportée au colis du jour : `number` compte des colis
	 * sur une ligne qui en porte. Un produit qui n'est plus proposé, ou dont l'unité a changé depuis, ne
	 * revient pas, ni une ligne à zéro. Un produit porté deux fois par la composition reprise, sur deux
	 * lignes, n'a qu'une ligne dans le bon : elle prend la somme des deux.
	 */
	public static function fillWithRestart(Sale $eSale, string $from, ?string $deliveredAt = NULL, int $sale = 0): void {

		$eSale->expects(['compositionOf', 'cProduct', 'type']);

		$eSale['deliveredAt'] = $deliveredAt ?? self::getNextDeliveredAt($eSale['compositionOf']);

		if($from === 'plan') {

			$eSale['eCompositionWeekPlan'] = self::getPlanWeek($eSale);

			if($eSale['eCompositionWeekPlan']->notEmpty()) {
				self::applyCatalog($eSale);
				self::fillWithWeek($eSale, $eSale['eCompositionWeekPlan']['formula']['plan'], $eSale['eCompositionWeekPlan'], $eSale['deliveredAt']);
				return;
			}

		}

		self::fillRestarts($eSale);

		$eSaleFrom = match($from) {
			'sale' => self::getRestart($eSale, $sale),
			'plan', 'empty' => new Sale()
		};

		$eSale['compositionFrom'] = $eSaleFrom->empty() ? 'empty' : $from;
		$eSale['eSaleFrom'] = $eSaleFrom;

		// Une composition neuve qui repart d'une autre en reprend le catalogue, si rien ne lui en donne déjà un ; une
		// composition posée garde le sien, que sa modification ne change pas (`SaleLib::getPropertiesUpdate()`)
		if(
			$eSale->exists() === FALSE and
			$eSale['eCatalog']->empty() and
			$eSaleFrom->notEmpty()
		) {
			$eSale['eCatalog'] = self::getCatalogBySale($eSale, $eSaleFrom);
		}

		self::applyCatalog($eSale);

		$value = 0.0;

		if($eSaleFrom->notEmpty()) {

			$cItem = Item::model()
				->select(['product', 'unit', 'number', 'packaging'])
				->whereSale($eSaleFrom)
				->whereIngredientOf(NULL)
				->whereProduct('!=', NULL)
				->whereNumber('>', 0)
				->getCollection();

			$units = [];

			foreach($cItem as $eItem) {

				$productId = $eItem['product']['id'];

				if(
					$eSale['cProduct']->offsetExists($productId) and
					$eItem['unit']->is($eSale['cProduct'][$productId]['unit'])
				) {
					$units[$productId] = ($units[$productId] ?? 0.0) + $eItem['number'] * ($eItem['packaging'] ?? 1.0);
				}

			}

			foreach($units as $productId => $unit) {

				$eProduct = $eSale['cProduct'][$productId];

				$eProduct['checked'] = TRUE;
				$eProduct['item']['number'] = round($unit / ($eProduct['item']['packaging'] ?? 1.0), 2);

				if($eProduct['item']['unitPrice'] !== NULL) {
					$eProduct['item']['price'] = $eProduct['item']->calcPrice();
					$value += $eProduct['item']['price'];
				}

			}

		}

		$eSale['compositionGauge'] = self::getGauge($value, self::getPrice($eSale, $eSale['compositionOf']));

	}

	/** La composition `$sale` parmi celles que « Repartir de » propose (`fillRestarts()`), vide sinon. */
	private static function getRestart(Sale $eSale, int $sale): Sale {

		foreach(['cSaleThisYear', 'cSaleLastYear', 'cSaleOther'] as $property) {

			if($eSale[$property]->offsetExists($sale)) {
				return $eSale[$property][$sale];
			}

		}

		return new Sale();

	}

	/**
	 * La composition de vente de `$eProductComposition` qu'ouvre le panneau de composition depuis une
	 * semaine des paniers (`compositionSale.p.php`), préparée comme `sale.p.php` la prépare pour son
	 * panneau (`create`) : c'est ce panneau qui la valide.
	 */
	public static function getNewSale(\structure\Structure $eStructure, \product\Product $eProductComposition): Sale {

		$eSale = new Sale([
			'structure' => $eStructure,
			'profile' => Sale::COMPOSITION,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'compositionOf' => $eProductComposition,
		]);

		$eSale['offers'] = FALSE;
		$eSale['customer'] = new Customer();
		$eSale['type'] = $eProductComposition['private'] ? Sale::PRIVATE : Sale::PRO;
		$eSale['discountPercentCalculated'] = 0;
		$eSale['discountPercent'] = 0;
		$eSale['discountValue'] = 0;
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		$eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type']);
		$eSale['eCatalog'] = new \catalog\Catalog();
		$eSale['catalogChoice'] = FALSE;

		ItemLib::fillSold($eSale);
		SaleLib::fillVat($eSale);

		$eSale['taxes'] = $eSale->getTaxesFromType();
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['nGrid'] = ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);

		return $eSale;

	}

	/**
	 * Préremplit la composition `$eSale` avec la semaine `$eCompositionWeek` des paniers : chaque ligne
	 * dont l'espèce retient un produit met ce produit dans le bon à la quantité du panier, dans la même
	 * unité par construction (`toolbox\CompositionSaleLib::getRetained()`), et la date est
	 * `$deliveredAt`.
	 *
	 * Chaque ligne du bon porte son montant, colis compris (`Item::calcPrice()`), que le bon additionne
	 * à son rendu (`SellingStall.refresh()`) ; sans prix unitaire, le montant reste à saisir. La jauge
	 * se pose ici avec la même valeur composée, et non à zéro comme pour une composition vide.
	 */
	public static function fillWithWeek(Sale $eSale, \toolbox\CompositionPlan $eCompositionPlan, \toolbox\CompositionWeek $eCompositionWeek, string $deliveredAt): void {

		$cCompositionSpecies = \toolbox\CompositionSpecies::model()
			->select(['id', 'plant', 'plantReference', 'product'])
			->wherePlan($eCompositionPlan)
			->where('product IS NOT NULL')
			->getCollection();

		$retained = \toolbox\CompositionSaleLib::getRetained($eSale['structure'], $cCompositionSpecies);

		$value = 0.0;

		foreach($eCompositionWeek['cCompositionLine'] as $eCompositionLine) {

			$speciesId = $eCompositionLine['species']['id'];

			if(
				array_key_exists($speciesId, $retained) === FALSE or
				$retained[$speciesId]['unit'] !== $eCompositionLine['unit']['fqn'] or
				$eSale['cProduct']->offsetExists($retained[$speciesId]['product']) === FALSE
			) {
				continue;
			}

			$eProduct = $eSale['cProduct'][$retained[$speciesId]['product']];
			$eProduct['checked'] = TRUE;
			$eProduct['item']['number'] = $eCompositionLine['quantity'];

			if($eProduct['item']['unitPrice'] !== NULL) {
				$eProduct['item']['price'] = $eProduct['item']->calcPrice();
				$value += $eProduct['item']['price'];
			}

		}

		$eSale['deliveredAt'] = $deliveredAt;
		$eSale['compositionFrom'] = 'plan';
		$eSale['compositionWeek'] = (int)date('W', strtotime($deliveredAt));
		$eSale['eSaleFrom'] = new Sale();
		$eSale['compositionGauge'] = self::getGauge($value, self::getPrice($eSale, $eSale['compositionOf']));
		$eSale['compositionReturns'] = self::getReturns($eSale);

		self::fillRestarts($eSale);

	}

	private static function getSlateOrder(Sale $eSale): array {
		return [self::getPrice($eSale, $eSale['compositionOf']) ?? 0.0, $eSale['compositionOf']['name'], $eSale['id']];

	}

}
?>
