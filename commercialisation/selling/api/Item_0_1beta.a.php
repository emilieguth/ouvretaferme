<?php
namespace selling;

/**
 * Les lignes d'une vente. Une ligne porte soit un produit du catalogue, soit une désignation libre
 * (nature et prix saisis à la main) : c'est ItemLib::prepareCreate() qui dérive de la vente et du
 * produit tout ce qui n'est pas fourni.
 *
 * Le prix de la ligne est celui retenu au moment de la vente : il ne suit pas le produit, qui a pu
 * changer de tarif depuis. La ligne sort aussi imbriquée dans Sale.items, cf Sale_0_1betaApi.
 */
class Item_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		/**
		 * Pas de liste à plat : une ligne n'existe que dans sa vente, et sale/{id}/itemsList la rend là
		 * où elle a un sens. Une liste de toutes les lignes de la structure ne correspondait à aucun écran.
		 */
		$this->create('saleItem');
		$this->read('saleItem/{id}');
		$this->update('saleItem/{id}');
		$this->delete('saleItem/{id}');

		/**
		 * Les ventes livrées d'une période cumulées par produit, celles que l'analyse des ventes montre à qui
		 * l'analyse (`commercialisation/selling/page/index.p.php`) : l'onglet Produits sans filtre
		 * (`AnalyzeLib::getStructureProducts()`), l'onglet Boutiques avec `shop` (`getShopProducts()`), sur deux
		 * dates au lieu d'une année, d'un mois ou d'une semaine (`AnalyzeLib::getProductsBetween()`).
		 *
		 * Les droits sont ceux de la page, jugés avant de lire une boutique ou un marché, pour qu'un refus ne
		 * dise pas lequel existe : l'analyse, puis la gestion pour une boutique, que l'onglet Boutiques demande
		 * parce qu'il montre aussi les clients. Une boutique collective ne rend que les articles de la structure
		 * du jeton, à la productrice comme à celle qui tient la boutique, comme la page. Les articles d'un
		 * marché sont aussi ceux de `market/{id}/itemsList` : sans le scope de la caisse, un filtre sur les
		 * marchés est refusé et le cumul les laisse de côté.
		 *
		 * `step` découpe le cumul par mois ou par semaine pour qu'une évolution dans le temps tienne en un appel, et
		 * `product` ou `plant` le bornent à un produit ou à une espèce, jugés sous la structure du jeton après les droits,
		 * avec le 404 d'un identifiant absent. Découpé, le cumul se borne en lignes (`SellingSetting::$productsStepLines`) :
		 * une structure entière par semaine sur une année en rend des milliers, que personne ne lit.
		 */
		$this->requestGet('saleItemStats', [
			'dateFrom' => new \FilterValidator('date'),
			'dateTo' => new \FilterValidator('date'),
			'?shop' => Item::getValidator('shop'),
			'?market' => Item::getValidator('sale'),
			'?profile' => new \FilterValidator(['enum', [Sale::SALE, Sale::MARKET]]),
			'?step' => new \FilterValidator(['enum', SellingSetting::PRODUCTS_STEPS]),
			'?product' => Item::getValidator('product'),
			'?plant' => \product\Product::getValidator('plant'),
		], function(\ApiData $data) {

			$fw = new \FailWatch();

			if(count(array_filter(['shop', 'market', 'profile'], fn(string $filter) => $data->exists($filter))) > 1) {
				\Fail::log('Item::filters.exclusive');
			} else if(AnalyzeLib::acceptProductsPeriod($data->get('dateFrom'), $data->get('dateTo')) === FALSE) {
				\Fail::log('Item::dateTo.periodMax');
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->validateElement(fn() => $data->eStructure->canAnalyzeCommercialisation());

			if($data->exists('shop')) {
				$data->validateManage();
			}

			$withMarket = $data->hasScope('commercialisation.market:read');

			if(
				$withMarket === FALSE and
				($data->exists('market') or $data->get('?profile') === Sale::MARKET)
			) {
				throw new \ApiException('Scope \'commercialisation.market:read\' is required', 'scope_not_allowed', 403, ['scope' => 'commercialisation.market:read']);
			}

			$eShop = new \shop\Shop();

			if($data->exists('shop')) {

				if(in_array($data->get('shop')['id'], \shop\ShopLib::getVisibleIdsByStructure($data->eStructure)) === FALSE) {
					throw new \ApiException('Unknown shop', 'not_found', 404, []);
				}

				$eShop = $data->get('shop');

			}

			$eSaleMarket = new Sale();

			if($data->exists('market')) {

				$eSaleMarket = new SaleModel()
					->select('id')
					->whereStructure($data->eStructure)
					->whereProfile(Sale::MARKET)
					->whereId($data->get('market')['id'])
					->get();

				if($eSaleMarket->empty()) {
					throw new \ApiException('Unknown market', 'not_found', 404, []);
				}

			}

			$eProductPrincipal = new \product\Product();

			if($data->exists('product')) {

				$eProduct = \product\Product::model()
					->select('id', 'variantOf')
					->whereStructure($data->eStructure)
					->whereId($data->get('product')['id'])
					->get();

				if($eProduct->empty()) {
					throw new \ApiException('Unknown product', 'not_found', 404, []);
				}

				// Les lignes cumulent les variantes sur leur principal : une variante passée compte pour lui
				$eProductPrincipal = ItemLib::getProductVariantOf($eProduct);

			}

			$ePlant = new \plant\Plant();

			if($data->exists('plant')) {

				$ePlant = \plant\Plant::model()
					->select('id')
					->whereStructure($data->eStructure)
					->whereId($data->get('plant')['id'])
					->get();

				if($ePlant->empty()) {
					throw new \ApiException('Unknown plant', 'not_found', 404, []);
				}

			}

			$step = $data->get('?step');

			$cItem = AnalyzeLib::getProductsBetween($data->eStructure, $data->get('dateFrom'), $data->get('dateTo'), AnalyzeLib::getProductsProfiles($data->get('?profile'), $withMarket), $eShop, $eSaleMarket, $step, $eProductPrincipal, $ePlant);

			if($step !== NULL and $cItem->count() > SellingSetting::$productsStepLines) {
				\Fail::log('Item::step.lines');
				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));
			}

			$data->push('list', $cItem->makeArray(fn(Item $eItem) => [
				'product' => $eItem['product']['id'],
				'productName' => $eItem['product']['name'],
				'unit' => $eItem['unit']->empty() ? NULL : $eItem['unit']['id'],
				'unitShort' => $eItem['unit']->empty() ? NULL : $eItem['unit']['short'],
				'quantity' => round($eItem['quantity'], 4),
				'priceExcludingVat' => $eItem['turnover'],
				// Une quantité cumulée nulle, une vente et son retour, ne donne aucun prix moyen : la division SQL rend NULL
				'average' => ($eItem['average'] === NULL) ? NULL : round($eItem['average'], 2),
				...($step !== NULL ? ['date' => $eItem['date']] : []),
			]));

		});

		/**
		 * Ce qu'il reste à livrer sur une période, cumulé par produit et par unité : la synthèse des ventes que la page
		 * `selling/item:summary` montre pour un jour à qui vend (`canSelling`), sur deux dates
		 * (`ItemLib::getSummaryBetween()`), sans client ni prix.
		 *
		 * La lecture ne juge pas `canSelling`, qu'un jeton en lecture seule retire à toute adhésion (`RoleLib::ROLE_SCOPES`) :
		 * chaque porte de l'API relit à chaque appel que la personne administre la structure ou y vend, ce qui ouvre déjà la
		 * page. Les livraisons d'abonnement n'y sortent qu'en cumul, comme sur la page. Le cadrage par la structure du jeton
		 * laisse à chacune, sur une boutique collective, ses seuls articles.
		 */
		$this->requestGet('saleItemSummary', [
			'dateFrom' => new \FilterValidator('date'),
			'dateTo' => new \FilterValidator('date'),
			'?preparationStatus' => new \FilterValidator(['enum', [Sale::CONFIRMED, Sale::PREPARED]]),
			'?type' => new \FilterValidator(['enum', [Customer::PRO, Customer::PRIVATE]]),
			'?composition' => new \FilterValidator(['enum', [\structure\Member::COMPOSITION, \structure\Member::INGREDIENT]]),
		], function(\ApiData $data) {

			$fw = new \FailWatch();

			if(AnalyzeLib::acceptProductsPeriod($data->get('dateFrom'), $data->get('dateTo')) === FALSE) {
				\Fail::log('Item::dateTo.periodMax');
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$cItem = ItemLib::getSummaryBetween(
				$data->eStructure,
				$data->get('dateFrom'),
				$data->get('dateTo'),
				$data->get('?preparationStatus'),
				$data->get('?type'),
				$data->get('?composition') ?? \structure\Member::COMPOSITION
			);

			$data->push('list', $cItem->makeArray(fn(Item $eItem) => [
				'product' => $eItem['product']['id'],
				'productLabel' => $eItem['product']->getName(withPrincipal: TRUE),
				'unit' => $eItem['unit']->empty() ? NULL : $eItem['unit']['id'],
				'unitShort' => $eItem['unit']->empty() ? NULL : $eItem['unit']['short'],
				'quantity' => round($eItem['quantity'], 4),
			]));

		});

		/**
		 * Une ligne qui porte un panier rend en plus la composition qui s'appliquait le jour de la
		 * livraison et le détail qu'elle a figé — les deux ensemble, l'un datant l'autre. Les lignes
		 * ordinaires n'ont ni l'un ni l'autre plutôt qu'un tableau vide, qui se lirait comme un panier
		 * sans contenu.
		 *
		 * Le contenu sort quelle que soit la visibilité du panier : product\Product.compositionVisibility
		 * dit ce que la structure communique à ses clients, et l'API sert la structure. C'est le
		 * paramètre 'public' de ItemLib::fillIngredients(), que l'écran du producteur laisse à FALSE
		 * (sale.p.php) là où la boutique et la page de commande le passent à TRUE.
		 *
		 * Les ingrédients sortent comme les lignes qu'ils sont, par cette même déclaration : la leur
		 * est vide, la récursion s'arrête donc d'elle-même.
		 *
		 * L'unité sort par sa référence, et avec elle les deux propriétés sur lesquelles la caisse de
		 * market.p.php règle la saisie (MarketUi, MerchantUi) : une unité de poids n'a pas de boutons +/-
		 * et se saisit par le prix quand marketSaleDefaultDecimal le demande, une unité entière n'a pas de
		 * décimales. Une ligne sans unité les rend à null, là où Unit::isInteger() la tiendrait pour
		 * entière : la caisse ne lui donne pas non plus de boutons +/-.
		 *
		 * La remise d'un article du marché est celle de son produit, que la caisse applique à la vente
		 * (MarketCalculationLib::getDiscountable()) : la colonne de l'article reste celle qu'il a copiée
		 * à sa pose, et ne suit pas le produit quand il change. Un ingrédient garde sa colonne, la remise
		 * portant sur la ligne qui le contient.
		 */
		$this->element(
			'selling\Item',
			fn(\ApiData $data, Item $e) => [
				'id', 'name', 'reference', 'additional',
				'product', 'unit', 'unitType', 'unitApproximate', 'packaging', 'number',
				'unitPrice', 'unitPriceInitial', 'price', 'priceInitial',
				'vatRate', 'vatCode',
				'nature', 'organic', 'qualities', 'origin',
				'status',
				// Une ligne d'une autre structure ne sort que sous sharedSale/{id}/itemsList et shopDate/{id}/itemsList,
				// chez l'animateur d'une boutique partagée : elle dit de quelle vente et de quel producteur elle vient, et garde
				// pour elle le compte comptable, que le producteur tient pour sa seule comptabilité, et la remise,
				// que seule sa page de vente montre.
				// Le nom du producteur et le libellé de l'unité y sortent en clair : unit/{id} ne lit que les
				// unités de la structure qui appelle, et l'animateur ne pourrait résoudre ni l'un ni l'autre,
				// qu'il lit pourtant sur la page de la date.
				...($e['structure']->is($data->eStructure) ? ['accountNumber', 'discountable'] : ['sale', 'structure', 'structureName', 'unitLabels']),
				...(($e['composition'] ?? new Sale())->notEmpty() ? ['composition', 'ingredients'] : [])
			],
			[
				'ingredients' => fn(\ApiData $data, Item $e) => $data->exportCollection($e['cItemIngredient'] ?? new \Collection()),
				'unitType' => fn(\ApiData $data, Item $e) => $e['unit']->empty() ? NULL : $e['unit']['type'],
				'unitApproximate' => fn(\ApiData $data, Item $e) => $e['unit']->empty() ? NULL : $e['unit']['approximate'],
				'discountable' => fn(\ApiData $data, Item $e) => ($e['profile'] === Item::MARKET and $e['ingredientOf']->empty()) ? MarketCalculationLib::getDiscountable($e) : $e['discountable'],
				'structureName' => fn(\ApiData $data, Item $e) => $e['structure']['name'],
				'unitLabels' => fn(\ApiData $data, Item $e) => $e['unit']->empty() ? NULL : [
					'singular' => $e['unit']['singular'],
					'plural' => $e['unit']['plural'],
					'short' => $e['unit']['short'],
				],
			]
		);

	}

	/**
	 * getSelection() n'est empruntée que par getById() : une ligne lue par son id charge donc ses
	 * ingrédients comme celles qui accompagnent leur vente, où delegateBySale() les pose.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cItemIngredient' => ItemLib::delegateByIngredientOf()
		];

	}

	/**
	 * Une ligne n'existe pas sans sa vente, et Item::acceptWrite() a besoin du statut et de la facture
	 * de celle-ci avant même que les propriétés soient construites. getNewElement() ne peut pas s'en
	 * charger : ModuleApi::load() l'appelle avant d'avoir lu le corps de la requête.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('sale', $data->body) === FALSE) {
			throw new \ApiException('Missing sale', 'missing_sale', 400);
		}

		// Le profil est filtré ici comme dans getNewModel() : une ligne créée sur un marché ou sur une
		// vente de caisse ne serait plus relisable par cette ressource.
		$eSale = Sale::model()
			->select(Sale::getSelection())
			->whereStructure($data->eStructure)
			->whereProfile(Sale::SALE)
			->whereId($data->body['sale'])
			->get();

		if($eSale->empty()) {
			throw new \ApiException('Unknown sale', 'unknown_sale', 404);
		}

		$data->e['sale'] = $eSale;
		$data->e->fillFromSale();

	}

	/**
	 * Les lignes d'une vente ordinaire, et elles seules : les articles proposés sur un marché comme les
	 * lignes encaissées en caisse appartiennent aux ressources de la caisse, où ils sortent sous leur
	 * vente. Item.profile suit celui de sa vente, le filtre n'a donc pas besoin de jointure.
	 *
	 * Les ingrédients d'une composition n'ont pas non plus d'existence propre : ils ne sortent que sous
	 * la ligne qui les contient, comme dans ItemLib::getBySales().
	 */
	public function getNewModel(\ApiData $data): ItemModel {

		return new ItemModel()
			->whereStructure($data->eStructure)
			->whereProfile(Item::SALE)
			->whereIngredientOf(NULL);

	}

	/**
	 * 'product' est attendu vide comme dans le formulaire web (ItemLib::getNew()) : Item::isShipping(),
	 * que traverse acceptCreate(), le lit avant que les propriétés ne soient construites.
	 */
	public function getNewElement(\ApiData $data): Item {

		return new Item([
			'structure' => $data->eStructure,
			// Dès la construction : c'est ce que lisent les prédicats de element(), et convertProperties()
			// les évalue sur cet élément neuf. ItemLib::prepareCreate() le repose depuis la vente.
			'profile' => Item::SALE,
			'sale' => new Sale(),
			'product' => new \product\Product()
		]);

	}

}
?>
