<?php
namespace catalog;

class OfferUi {

	// Le rôle d'une ligne dans la table d'un catalogue, sur le patron de ProductUi::ROW_*.
	const ROW_OFFER = 'offer';
	const ROW_FAMILY = 'family';
	const ROW_VARIANT = 'variant';

	public function __construct() {

		\Asset::css('catalog', 'offer.css');
		\Asset::js('catalog', 'offer.js');

	}

	public function toggle(Offer $eOffer) {

		return \util\TextUi::switch([
			'id' => 'product-switch-'.$eOffer['id'],
			'disabled' => $eOffer->canWrite() === FALSE,
			'data-ajax' => $eOffer->canWrite() ? '/catalog/offer:doUpdateStatus' : NULL,
			'post-id' => $eOffer['id'],
			'post-status' => ($eOffer['status'] === Offer::ACTIVE) ? Offer::INACTIVE : Offer::ACTIVE
		], $eOffer['status'] === Offer::ACTIVE);

	}

	public function getList(\shop\Shop $eShop, \shop\Date $eDate, \selling\Sale $eSaleReference, \Collection $cItemDue, float $priceDue, \Collection $cCategory, ?array $basketProducts, bool $canBasket, ?string $saleReference): string {

		$eDate->expects(['productsIndex', 'productsEmpty', 'hasMenu']);

		$h = '';

		if($eDate['productsEmpty']) {

			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Il n'y a pas encore de produit disponible à la vente !").'</h4>';
				$h .= '<p>'.s("La vente est fermée pour le moment car votre producteur n'a pas encore indiqué les produits qu'il souhaite vous proposer.").'</p>';
			$h .= '</div>';

			return $h;

		}

		// Rendues d'un bloc hors de la liste : à l'intérieur, le châssis de carte de
		// `.shop-display-grid` s'appliquerait à des lignes qui n'en sont pas.
		$sheets = '';

		// Capture par référence : une fonction fléchée capture par valeur, et les feuilles
		// n'arriveraient jamais jusqu'au bloc qui les rend.
		$callback = function(\Collection $cOffer) use ($eShop, $eDate, $canBasket, $saleReference, &$sheets): string {
			return $this->getOffers($eShop, $eDate, $canBasket, $saleReference, $cOffer, $sheets);
		};

		$h .= '<div class="shop-product-wrapper shop-display-'.$eShop['customDisplay'].' shop-input-'.$eShop['productInput'].'">';

			// La barre rassemble tout ce qui sert à parcourir le catalogue : les
			// rayons, la recherche — dès que le catalogue du jour est assez fourni,
			// même quand rien ne le découpe en rayons ou en catégories — et le filtre
			// par producteur d'une boutique partagée, qui masque des produits comme la
			// recherche le fait. Elle apparaît dès qu'elle a l'un des trois à porter.
			//
			// Les entrées, elles, restent un choix de la structure : une boutique qui
			// tient à ce que son catalogue se parcoure d'un seul tenant les refuse,
			// sans perdre pour autant la recherche ni le filtre.
			$filter = $eShop['shared'] ? new \shop\BasketUi()->getSearch($eShop['cShare']) : '';

			$menuItems = $eShop['customTabs'] ? $this->getMenuItems($eShop, $eDate, $cCategory, court: TRUE) : '';

			if($menuItems !== '' or $eDate['hasMenu'] or $filter !== '') {

				$h .= $this->getMenu(
					$menuItems,
					$eShop['customTabs'] ? $this->getMenuItems($eShop, $eDate, $cCategory) : '',
					$filter.($canBasket ? new \shop\BasketUi()->getSearchBasket() : ''),
					search: $eDate['hasMenu'],
					label: ($eDate['productsIndex'] === 'department') ? s("Rayons") : s("Catégories")
				);

			}

			switch($eDate['productsIndex']) {

				case 'product'  :
					$h .= $this->getListByOffer($cCategory, $eShop, $eDate, $callback);
					break;

				case 'structure' :
					$h .= $this->getListByStructure($cCategory, $eShop, $eDate, $callback);
					break;

				case 'department' :
					$h .= $this->getListByDepartment($eShop['cDepartment'], $cCategory, $eShop, $eDate, $callback);
					break;

				case 'category' :
					$h .= $this->getListByCategory($cCategory, $eDate['ccOffer'], $callback);
					break;
			};

		$h .= '</div>';

		if($sheets !== '') {

			\Asset::css('catalog', 'shopVariant.css');
			\Asset::js('catalog', 'shopVariant.js');

			// `shop-input-*` porte les largeurs de bouton du sélecteur de quantité; `shop-display-*`
			// rhabillerait chaque ligne en carte de grille.
			$h .= '<div class="shop-family-sheets shop-input-'.$eShop['productInput'].'">'.$sheets.'</div>';

		}

		if($eDate->acceptOrder() and ($canBasket or $saleReference)) {
			$h .= $this->getOrderedOffers($eShop, $eDate, $eSaleReference, $cItemDue, $priceDue, $basketProducts, $saleReference);
		}

		return $h;

	}

	/**
	 * Les entrées du menu, selon ce que la liste des produits donne à parcourir.
	 *
	 * Une boutique dont les produits ne sont ni rangés en rayons ni en catégories
	 * n'a rien à proposer ici : le menu se réduit alors à sa recherche.
	 */
	protected function getMenuItems(\shop\Shop $eShop, \shop\Date $eDate, \Collection $cCategory, bool $court = FALSE): string {

		return match($eDate['productsIndex']) {

			'department' => $this->getMenuItemsByDepartments($eShop['cDepartment'], $eDate['ccOffer'], $court),
			'category' => $this->getMenuItemsByCategories($cCategory, $eDate['ccOffer'], court: $court),

			// getListByOffer retombe sur les catégories quand la boutique les
			// conserve : le menu doit suivre la liste, pas l'index.
			'product' => $eShop['preserveCategory'] ? $this->getMenuItemsByCategories($cCategory, $eDate['ccOffer'], court: $court) : '',

			'structure' => ''

		};

	}

	/**
	 * Un nom trop long étire son entrée à travers la barre : au-delà de 26
	 * caractères il est coupé. La liste déroulante, elle, a la place de le rendre
	 * en entier — c'est la même méthode, appelée sans couper.
	 *
	 * Dans la barre, le nom est enveloppé : un nœud texte nu ne peut pas être
	 * borné à deux lignes par la feuille de style (menu.css).
	 */
	protected function getMenuLabel(string $name, bool $court): string {

		if($court === FALSE) {
			return encode($name);
		}

		$label = (mb_strlen($name) <= 26) ? encode($name) : encode(mb_substr($name, 0, 22)).'…';

		return '<span class="shop-menu-item-name util-text-clamp util-text-clamp-2">'.$label.'</span>';

	}

	protected function getMenuItemsByDepartments(\Collection $cDepartment, \Collection $ccOffer, bool $court = FALSE): string {

		$h = '';

		foreach($cDepartment as $eDepartment) {

			if($ccOffer->offsetExists($eDepartment['id'])) {

				$h .= '<a onclick="ShopMenu.click(this);" class="shop-menu-item dropdown-item" data-menu="department-'.$eDepartment['id'].'">';
					$h .= \product\CategoryUi::getVignette($eDepartment, '2.5rem');
					$h .= $this->getMenuLabel($eDepartment['name'], $court);
				$h .= '</a>';

			}

		}

		return $h;

	}

	protected function getMenuItemsByCategories(\Collection $cCategory, \Collection $ccOffer, bool $showUncategorized = FALSE, bool $court = FALSE, string $size = '2.5rem'): string {

		$h = '';

		if(
			$showUncategorized and
			$ccOffer->offsetExists('')
		) {

			$h .= '<a onclick="ShopMenu.click(this);" class="shop-menu-item dropdown-item" data-menu="category-">';
				$h .= \Asset::icon('three-dots', ['style' => 'font-size: '.$size]);
				$h .= s("Non catégorisé");
			$h .= '</a>';

		}

		foreach($cCategory as $eCategory) {

			if($ccOffer->offsetExists($eCategory['id'])) {

				$h .= '<a onclick="ShopMenu.click(this);" class="shop-menu-item dropdown-item" data-menu="category-'.$eCategory['id'].'">';
					$h .= \product\CategoryUi::getVignette($eCategory, $size);
					$h .= $this->getMenuLabel($eCategory['name'], $court);
				$h .= '</a>';

			}

		}

		return $h;

	}

	/**
	 * Le marché reprend le menu de la boutique, mais sans sa recherche : il filtre
	 * déjà ses produits par ses propres moyens. La caisse de l'appareil range ses
	 * catégories sur plusieurs rangs, avec des vignettes plus petites (`$size`).
	 */
	public function getMenuByCategories(\Collection $cCategory, \Collection $ccOffer, bool $showUncategorized = FALSE, string $size = '2.5rem'): string {

		$items = $this->getMenuItemsByCategories($cCategory, $ccOffer, $showUncategorized, size: $size);

		return ($items === '') ? '' : $this->getMenu($items, search: FALSE, label: s("Catégories"));

	}

	protected function getMenu(string $items, string $itemsComplets = '', string $filter = '', bool $search = TRUE, string $label = ''): string {

		\Asset::js('shop', 'menu.js');
		\Asset::css('shop', 'menu.css');

		// Sans rayon ni catégorie, la barre n'a plus que ses filtres à porter : elle
		// se réduit à eux et se range à droite, au lieu d'étirer un bandeau vide.
		$h = '<div id="shop-menu-list"'.($items === '' ? ' class="shop-menu-list-search"' : '').'>';

			// Sur un écran étroit, les entrées ne tiennent plus côte à côte : elles
			// passent derrière ce bouton, qui les déroule dans une liste. La page ne
			// connaît pas la largeur disponible : la feuille de style plie sous ses
			// paliers, le script plie au-dessus une barre dont les entrées ne tiennent
			// pas en ligne (ShopMenu.fold()). Le bouton reste masqué sinon, et sa
			// liste avec lui.
			//
			// Les entrées sont rendues deux fois, en barre et en liste : c'est ce que
			// fait déjà la barre de personnalisation avec ses vignettes et sa liste
			// déroulante, et cela évite de déplacer des nœuds au redimensionnement.
			if($items !== '') {

				$h .= '<a data-dropdown="bottom-start" class="shop-menu-burger" data-label="'.encode($label).'">';
					$h .= \Asset::icon('list');
					$h .= '<span class="shop-menu-burger-label">'.encode($label).'</span>';
				$h .= '</a>';
				$h .= '<div class="dropdown-list shop-menu-dropdown">'.($itemsComplets ?: $items).'</div>';

			}

			$h .= '<div class="shop-menu-items">'.$items.'</div>';

			$h .= $filter;

			if($search) {
				$h .= $this->getMenuSearch();
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche filtre les produits déjà rendus, sans aller-retour serveur : le
	 * catalogue d'une livraison tient dans la page, et une frappe qui attend le
	 * réseau se ferait sentir à chaque lettre.
	 */
	protected function getMenuSearch(): string {

		$h = '<div class="shop-menu-search">';

			$h .= '<label class="shop-menu-search-field">';
				$h .= \Asset::icon('search', ['class' => 'shop-menu-search-icon']);
				$h .= '<input type="search" class="shop-menu-search-input" placeholder="'.s("Rechercher un produit").'" oninput="ShopMenu.search(this.value)" onfocus="ShopMenu.openSearch(this)" onblur="ShopMenu.closeSearch(this)"/>';
				$h .= '<span class="shop-menu-search-clear" onclick="ShopMenu.clearSearch(this)">'.\Asset::icon('x-lg').'</span>';
			$h .= '</label>';

		$h .= '</div>';

		return $h;

	}

	protected function getListByOffer(\Collection $cCategory, \shop\Shop $eShop, \shop\Date $eDate, \Closure $callback): string {

		if($eShop['preserveCategory']) {
			return $this->getListByCategory($cCategory, $eDate['ccOffer'], $callback);
		} else {
			return $callback($eDate['cOffer']);
		}

	}

	protected function getListByStructure(\Collection $cCategory, \shop\Shop $eShop, \shop\Date $eDate, \Closure $callback): string {

		$cShare = $eShop['cShare'];

		$h = '';

		if($eShop['preserveCategory']) {
			$xOffer = $eDate['cccOffer'];
		} else {
			$xOffer = $eDate['ccOffer'];
		}

		foreach($cShare as $eShare) {

			$eStructure = $eShare['structure'];

			if($xOffer->offsetExists($eStructure['id']) === FALSE) {
				continue;
			}

			$h .= '<div class="shop-menu-element" data-filter-structure="'.$eStructure['id'].'">';
				$h .= '<h3 class="shop-title-group">';
					$h .= '<span>'.encode($eStructure['name']).'</span>';
					if($eShare['label'] !== NULL) {
						$h .= '<span class="shop-title-group-label">/  '.encode($eShare['label']).'</span>';
					}
				$h .= '</h3>';

				if($eShop['preserveCategory']) {
					$h .= $this->getListByCategory($cCategory, $xOffer[$eStructure['id']], $callback);
				} else {
					$h .= $callback($xOffer[$eStructure['id']]);
				}
			$h .= '</div>';

		}

		if($xOffer->offsetExists('')) {
			$h .= '<div class="shop-menu-element" data-filter-structure="">';
				$h .= '<h3 class="shop-title-group"><span>'.s("Autres producteurs").'</span></h3>';
				if($eShop['preserveCategory']) {
					$h .= $this->getListByCategory($cCategory, $xOffer[''], $callback);
				} else {
					$h .= $callback($xOffer['']);
				}
			$h .= '</div>';
		}

		return $h;

	}

	protected function getListByDepartment(\Collection $cDepartment, \Collection $cCategory, \shop\Shop $eShop, \shop\Date $eDate, \Closure $callback, string $header = ''): string {

		if($eShop['preserveCategory']) {
			$xOffer = $eDate['cccOffer'];
		} else {
			$xOffer = $eDate['ccOffer'];
		}

		$h = '<div id="shop-menu-wrapper">';

			foreach($cDepartment as $eDepartment) {

				if($xOffer->offsetExists($eDepartment['id']) === FALSE) {
					continue;
				}


				$structures = $xOffer[$eDepartment['id']]->reduce(function($yOffer, $structures) use ($eShop) {

					if($eShop['preserveCategory']) {
						$structures = array_merge($structures, $yOffer->getColumnCollection('product')->getColumnCollection('structure')->getIds());
					} else {
						$structures[] = $yOffer['product']['structure']['id'];
					}

					return $structures;

				}, []);

				$structures = array_unique($structures);

				$h .= '<div class="shop-menu-element" data-menu="department-'.$eDepartment['id'].'" data-filter-structure="'.implode(' ', $structures).'">';
					$h .= '<h3 class="shop-title-group">';
						$h .= \product\CategoryUi::getVignette($eDepartment, '1.5rem').'<span>'.encode($eDepartment['name']).'</span>';
					$h .= '</h3>';
					if($eShop['preserveCategory']) {
						$h .= $this->getListByCategory($cCategory, $xOffer[$eDepartment['id']], $callback);
					} else {
						$h .= $callback($xOffer[$eDepartment['id']]);
					}
				$h .= '</div>';

			}

			if($xOffer->offsetExists('')) {
				$h .= '<div class="shop-menu-element">';
					$h .= '<h3 class="shop-title-group"><span>'.s("Autres").'</span></h3>';
					if($eShop['preserveCategory']) {
						$h .= $this->getListByCategory($cCategory, $xOffer[''], $callback);
					} else {
						$h .= $callback($xOffer['']);
					}
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getListByCategory(\Collection $cCategory, \Collection $ccOffer, \Closure $callback): string {

		$h = '';

		if($ccOffer->count() === 1) {
			$h .= $callback($ccOffer->first());
		} else {

			if($ccOffer->offsetExists('')) {
				$h .= $callback($ccOffer['']);
			}

			foreach($cCategory as $eCategory) {

				if($ccOffer->offsetExists($eCategory['id']) === FALSE) {
					continue;
				}

				$h .= '<div class="shop-menu-element" data-menu="category-'.$eCategory['id'].'">';
					$h .= '<h3 class="shop-title-group">'.\product\CategoryUi::getVignette($eCategory, '1.5rem').'<span>'.encode($eCategory['name']).'</span></h3>';
					$h .= $callback($ccOffer[$eCategory['id']]);
				$h .= '</div>';

			}

		}


		return $h;

	}

	protected function getOrderedOffers(\shop\Shop $eShop, \shop\Date $eDate, \selling\Sale $eSaleReference, \Collection $cItemDue, float $priceDue, ?array $basketProducts, ?string $saleReference): string {

		if(
			$basketProducts or
			$saleReference !== NULL
		) {
			$defaultJson = new \shop\BasketUi()->getJsonBasket($basketProducts, $saleReference);
		} else {
			$defaultJson = 'null';
		}

		// Les trois phrases que le panier prononce quand il retire un produit vivent ici : le
		// javascript n'a pas de s(), et c'est lui qui connaît la liste des produits retirés.
		// `{name}` traverse s() parce qu'il n'est pas son argument, qui est `{value}`.
		$h = '<div class="shop-product-ordered hide" id="shop-basket"';
			$h .= ' '.attr('data-removed-preparation', s("{value} a été retiré de votre panier : il est trop tard pour commander ce produit sur cette livraison.", '{name}'));
			$h .= ' '.attr('data-removed-unavailable', s("{value} a été retiré de votre panier : ce produit n'est plus disponible sur cette livraison.", '{name}'));
			$h .= ' '.attr('data-removed-unknown', s("Un produit a été retiré de votre panier : il n'est plus disponible sur cette livraison."));
			$h .= ' '.attr('data-due-articles', $cItemDue->count());
			$h .= ' '.attr('data-due-price', $priceDue);
			$h .= ' '.attr('onrender', 'BasketManage.init('.$eDate['id'].', '.$defaultJson.')');
		$h .= '>';
			$h .= '<div class="shop-product-ordered-item">';
				$h .= '<div class="shop-product-ordered-icon">'.\Asset::icon('basket').'</div>';
				$h .= '<span id="shop-basket-articles"></span>';
			$h .= '</div>';
			$h .= '<div class="shop-product-ordered-item '.($eShop->isApproximate() ? 'shop-product-ordered-approximate' : '').'">';
				$h .= '<div class="shop-product-ordered-icon">'.\Asset::icon('currency-euro').'</div>';
				$h .= '<div>';
					if($eShop->isApproximate()) {
						$h .= '<div id="shop-product-ordered-around" class="shop-product-around hide">'.s("Environ").'</div>';
					}
					$h .= '<span id="shop-basket-price"></span>';
				$h .= '</div>';
				$h .= ' '.$this->getTaxes($eDate);
			$h .= '</div>';
			$h .= '<div class="shop-product-ordered-item">';

				if(\shop\Shop::isEmbed()) {

					$h .= '<a onclick="BasketManage.transfer(this, '.$eDate['id'].')" data-url="'.\shop\ShopUi::basketUrl($eShop, $eDate).'?products=" class="btn btn-secondary" id="shop-basket-next">';
						$h .= '<span class="hide-sm-up">'.($saleReference ? s("Modifier") : s("Commander")).'</span>';
						$h .= '<span class="hide-xs-down">'.($saleReference ? s("Modifier la commande") : s("Poursuivre la commande")).'</span>';
					$h .= '</a>';
					$h .= '&nbsp;';

				} else {

					$h .= '<a href="'.($saleReference ? \shop\ShopUi::basketModifyUrl($eShop, $eDate, $eSaleReference) : \shop\ShopUi::basketUrl($eShop, $eDate)).'" class="btn btn-secondary" id="shop-basket-next">';
						$h .= '<span class="hide-sm-up">'.($saleReference ? s("Modifier") : s("Commander")).'</span>';
						$h .= '<span class="hide-xs-down">'.($saleReference ? s("Modifier la commande") : s("Poursuivre la commande")).'</span>';
					$h .= '</a>';

				}

				$h .= '&nbsp;';

				if($saleReference) {

					$confirmEmpty = s("Votre commande n'a pas été modifiée, et votre ancienne commande reste valide. Confirmer ?");
					$labelEmpty = s("Annuler");
					$urlEmpty = \shop\ShopUi::confirmationUrl($eShop, $eDate, $eSaleReference);

				} else {

					$confirmEmpty = s("Voulez-vous vider votre panier ?");
					$labelEmpty = s("Vider mon panier");
					$urlEmpty = \shop\ShopUi::dateUrl($eShop, $eDate).(\shop\Shop::isEmbed() ? '?embed' : '');

				}

				$h .= '<a onclick="BasketManage.empty(this, '.$eDate['id'].')" data-url="'.$urlEmpty.'" class="shop-basket-empty btn btn-outline-secondary" data-confirm="'.$confirmEmpty.'">';
					$h .= '<span class="hide-sm-up">'.\Asset::icon('trash').'</span>';
					$h .= '<span class="hide-xs-down">'.$labelEmpty.'</span>';
				$h .= '</a>';

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getOffers(\shop\Shop $eShop, \shop\Date $eDate, bool $canBasket, ?string $saleReference, \Collection $cOffer, string &$sheets = ''): string {

		$h = '<div class="shop-product-list">';

			$h .= $cOffer->makeString(function($eOffer) use ($eShop, $eDate, $canBasket, $saleReference, &$sheets): string {

				if($eOffer->isFamily()) {

					return ($eOffer['cOfferVariant']->count() > 1) ?
						$this->getFamilyOffer($eShop, $eDate, $eOffer, $canBasket, $saleReference, $sheets):
						$this->getOffer($eShop, $eDate, $eOffer['cOfferVariant']->first(), $canBasket, $saleReference);

				}

				return $this->getOffer($eShop, $eDate, $eOffer, $canBasket, $saleReference);

			});

		$h .= '</div>';

		return $h;

	}

	/**
	 * ⚠️ Sans `data-id` : le panier compte les cartes qui le portent, et un contenant ne se vend
	 * jamais. Ses variantes comptent chacune pour elle-même, depuis la feuille.
	 */
	public function getFamilyOffer(\shop\Shop $eShop, \shop\Date $eDate, Offer $eOffer, bool $canBasket, ?string $saleReference, string &$sheets): string {

		$eShop->expects(['shared']);
		$eDate->expects(['productsIndex']);
		$eOffer->expects(['preparation', 'cOfferVariant', 'promotion', 'promotionCustom']);

		$showStructure = (
			$eShop['shared'] and
			$eDate['productsIndex'] !== 'structure'
		);

		$isOff = $eOffer['preparation']['closed'];

		$promotion = $isOff ? '' : $this->getPromotion($eOffer);

		$eProduct = $eOffer['product'];
		$eStructure = $eProduct['structure'];

		$url = $this->getVignetteUrl($eOffer);

		$sheets .= $this->getFamilySheet($eShop, $eDate, $eOffer, $canBasket, $saleReference);

		$h = '<div id="shop-family-'.$eProduct['id'].'" class="shop-product shop-product-family '.($isOff ? 'shop-product-off' : '').'" data-family="'.$eProduct['id'].'" data-variants="'.implode(',', $eOffer['cOfferVariant']->getColumnCollection('product')->getIds()).'" '.($showStructure ? 'data-filter-structure="'.$eStructure['id'].'"': '').($url !== NULL ? ' style="--shop-product-image: url('.$url.')"': '').'>';

			$h .= '<div class="shop-product-decor"></div>';

			$h .= '<div ';
			if($url !== NULL) {
				$h .= 'class="shop-product-image" style="background-image: url('.$url.')"';
			} else {
				$h .= 'class="shop-product-image shop-product-image-empty"';
			}
			$h .= '>';
				if($url === NULL) {
					$h .= $this->getDefaultVignette($eOffer, $eShop);
				}
				$h .= $this->getMarks($eShop, $eProduct);

				if($eShop['customDisplay'] === \shop\Shop::GRID) {
					$h .= $promotion;
				}
			$h .= '</div>';

					$buyInfos = '<div class="shop-product-buy-infos">';

						if($isOff) {
							$buyInfos .= self::getPreparationOffInfo($eDate, $eOffer);
						}

					$buyInfos .= '</div>';

			$h .= '<div class="shop-product-content">';

				if($eShop['customDisplay'] === \shop\Shop::LINE) {
					$h .= $promotion;
				}

				$h .= '<div class="shop-product-header">';

					[$compositionAttributes, $compositionIcon, $compositionList] = self::getComposition($eProduct);

					$h .= '<div class="shop-product-name">';
						$h .= '<h4 class="shop-product-name-link"'.$compositionAttributes.'>';
							$h .= $eProduct->getName('html');
							$h .= $compositionIcon;
							$h .= '<div class="shop-product-additional">'.p("{value} format", "{value} formats", $eOffer['cOfferVariant']->count()).'</div>';

							// ShopMenu.apply() cherche le terme saisi dans le texte de cet élément, et
							// les formats vivent dans la feuille, hors de la liste qu'il balaie : sans
							// leurs noms ici, une variante cesse d'être trouvable le jour où elle entre
							// dans une famille.
							$h .= '<span hidden>'.encode($eOffer['cOfferVariant']->makeString(fn($eOfferVariant) => ' '.$eOfferVariant['product']->getName())).'</span>';

						$h .= '</h4>';
						$h .= $compositionList;

						// Sous le nom et non à côté du prix, où le bloc décale la colonne des prix d'une ligne
						// à l'autre : même place que dans getOffer().
						if($eShop['customDisplay'] === \shop\Shop::LINE) {
							$h .= $buyInfos;
						}

					$h .= '</div>';

					$h .= '<div class="shop-product-title">';

						$h .= '<div class="shop-product-buy-price">';
							$h .= $this->getPriceRange($eOffer, $eOffer['cOfferVariant']);
						$h .= '</div>';

						if($eShop['customDisplay'] !== \shop\Shop::LINE) {
							$h .= $buyInfos;
						}

					$h .= '</div>';

				$h .= '</div>';

				$h .= self::getDescription($eProduct, $eShop['customDisplay'] === \shop\Shop::GRID);

			$h .= '</div>';

			$h .= '<div class="shop-product-buy">';
				if($isOff === FALSE) {

					// Deux libellés : le serveur rend toutes les quantités à zéro, BasketManage les pose au
					// chargement et ne compose aucun texte lui-même.
					$open = s("Voir les {value} formats", $eOffer['cOfferVariant']->count());

					$h .= '<a class="btn btn-outline-primary shop-family-open" onclick="CatalogShopVariant.open('.$eProduct['id'].')" '.attr('data-label-open', $open).' '.attr('data-label-edit', s("Modifier mon choix")).'>';
						$h .= '<span class="shop-family-open-label">'.$open.'</span>';
						$h .= \main\DesignUi::getCounter('', class: 'shop-family-open-count', attributes: ['hidden']);
					$h .= '</a>';

				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Rendue avec la liste et cachée, jamais chargée en ajax : le panier du visiteur efface au
	 * chargement toute ligne dont le sélecteur n'est pas dans la page. Chaque ligne porte
	 * `shop-product` et les attributs d'une carte : c'est ce qui suffit au panier pour la compter.
	 */
	protected function getFamilySheet(\shop\Shop $eShop, \shop\Date $eDate, Offer $eOffer, bool $canBasket, ?string $saleReference): string {

		$eProduct = $eOffer['product'];
		$acceptOrder = ($canBasket or $saleReference);
		$url = $this->getVignetteUrl($eOffer);

		$h = '<div class="util-sheet shop-family-sheet'.(\shop\Shop::isEmbed() ? ' shop-family-sheet-embed' : '').'" id="shop-family-sheet-'.$eProduct['id'].'" data-family="'.$eProduct['id'].'" hidden>';

			$h .= '<div class="util-sheet-scrim" onclick="CatalogShopVariant.close('.$eProduct['id'].')"></div>';

			$h .= '<div class="util-sheet-panel shop-family-sheet-panel">';

				$h .= '<div class="util-sheet-grab"></div>';

				$h .= '<div class="util-sheet-head shop-family-sheet-head">';

					$h .= '<div class="shop-family-sheet-vignette'.($url === NULL ? ' shop-family-sheet-vignette-empty' : '').'"'.($url !== NULL ? ' style="background-image: url('.$url.')"': '').'>';
						if($url === NULL) {
							$h .= $this->getDefaultVignette($eOffer, $eShop, '1.75rem');
						}
					$h .= '</div>';

					$h .= '<div class="shop-family-sheet-title">';
						$h .= '<h4>'.$eProduct->getName('html').'</h4>';
						$h .= '<div class="shop-family-sheet-subtitle">'.p("{value} format", "{value} formats", $eOffer['cOfferVariant']->count()).'</div>';
					$h .= '</div>';
					$h .= '<a class="util-sheet-close shop-family-sheet-close" onclick="CatalogShopVariant.close('.$eProduct['id'].')">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';

				$h .= '<div class="util-sheet-body shop-family-sheet-rows">';
					foreach($eOffer['cOfferVariant'] as $eOfferVariant) {
						$h .= $this->getFamilyRow($eShop, $eDate, $eOfferVariant, $acceptOrder);
					}
				$h .= '</div>';

				$h .= '<div class="util-sheet-foot shop-family-sheet-foot">';
					$h .= '<div class="shop-family-sheet-total" data-field="family-total"></div>';
					$h .= '<a class="btn btn-primary" onclick="CatalogShopVariant.close('.$eProduct['id'].')">'.s("Terminé").'</a>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getFamilyRow(\shop\Shop $eShop, \shop\Date $eDate, Offer $eOffer, bool $acceptOrder): string {

		$eOffer->expects(['reallyAvailable', 'preparation']);

		$eProduct = $eOffer['product'];

		$orderAvailable = $eOffer['reallyAvailable']['order'];
		$acceptOrderAvailable = ($orderAvailable === NULL or $orderAvailable > 0.0);
		$isOff = $eOffer->isPreparationOff();

		if($eOffer['packaging'] === NULL) {
			$price = $eOffer['price'];
			$priceInitial = $eOffer['priceInitial'];
		} else {
			$price = $eOffer['price'] * $eOffer['packaging'];
			$priceInitial = ($eOffer['priceInitial'] !== NULL) ? $eOffer['priceInitial'] * $eOffer['packaging'] : NULL;
		}

		$unit = ' '.$this->getTaxes($eOffer).\product\UnitUi::getBy($eProduct['unit']);
		$priceSteps = $eOffer->getEffectivePriceSteps();

		// Toujours abrégée : trois formats bavards feraient du panneau un mur de texte où les prix
		// ne se comparent plus.
		$description = self::getDescription($eProduct, TRUE);

		$h = '<div class="shop-product shop-family-row '.($description === '' ? 'shop-family-row-short' : '').' '.($isOff ? 'shop-product-off' : '').'" data-id="'.$eProduct['id'].'" data-price="'.$price.'" '.($priceInitial !== NULL ? 'data-price-initial="'.$priceInitial.'" ': '').'data-price-unit="'.encode($unit).'" data-packaging="'.($eOffer['packaging'] ?? 1).'" '.($priceSteps ? 'data-price-steps="'.encode(json_encode($priceSteps)).'" ': '').'data-approximate="'.($eProduct['unit']->notEmpty() and $eProduct['unit']['approximate'] ? 1: 0).'" data-has="0">';

			// `shop-product-name-link` n'est pas décorative : la ligne porte `data-id`, donc le
			// panier la compte, et BasketManage.getRemovedMessage() déréférence cette classe sans
			// garde pour nommer un produit retiré. Sans elle, une variante en rupture encore
			// présente dans le panier fait lever init(), qui tourne en onrender, et toute la boucle
			// parseRender de la page avorte avec lui.
			[$compositionAttributes, $compositionIcon, $compositionList] = self::getComposition($eProduct);

			$h .= '<div class="shop-family-row-name shop-product-name-link"'.$compositionAttributes.'>';

				if($eProduct['vignette'] !== NULL) {
					$h .= '<span class="shop-family-row-vignette" style="background-image: url('.new \media\ProductVignetteUi()->getUrlByElement($eProduct, 's').')"></span>';
				}

				$h .= '<span>'.$eProduct->getName('html').self::getAdditional($eProduct).$compositionIcon.'</span>';

			$h .= '</div>';
			$h .= $compositionList;

			$h .= $description;

			$h .= '<div class="shop-family-row-price">';
				$h .= '<span data-field="price-initial">';
					if($eOffer['priceInitial'] !== NULL) {
						$h .= new \product\PriceUi()->priceWithoutDiscount($eOffer['priceInitial'], unit: $unit);
					}
				$h .= '</span>';
				$h .= '<span data-field="price">'.\util\TextUi::money($eOffer['price']).'</span>'.$unit;
			$h .= '</div>';

			if($isOff === FALSE and $acceptOrder) {
				$h .= $this->getPriceStepsVolumes($eOffer, $priceSteps, $unit);
			}

			$h .= '<div class="shop-family-row-infos">';
				$h .= $this->getBuyInfos($eShop, $eDate, $eOffer, $acceptOrder);
			$h .= '</div>';

			$h .= '<div class="shop-family-row-number">';
				if($acceptOrder and $acceptOrderAvailable and $isOff === FALSE) {
					$h .= self::numberOrder($eShop, $eDate, $eProduct, $eOffer, 0, $orderAvailable);
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les paliers d'une remise sur volume, tels que la boutique les annonce sous le prix d'un produit
	 * ou d'une variante.
	 */
	protected function getPriceStepsVolumes(Offer $eOffer, array $priceSteps, string $unit): string {

		if($priceSteps === []) {
			return '';
		}

		$eProduct = $eOffer['product'];

		$h = '<div class="shop-product-volumes">';

			foreach($priceSteps as $step) {

				$h .= '<span class="shop-product-volume">';
					$h .= '<span class="shop-product-volume-from">'.s("dès {value}", ($eOffer['packaging'] === NULL) ?
						\product\UnitUi::getValue($step['from'], $eProduct['unit']) :
						s("{value} colis", $step['from'])).'</span>';
					$h .= '<span class="shop-product-volume-price">'.\util\TextUi::money($step['price']).$unit.'</span>';
				$h .= '</span>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getPriceRange(Offer $eOffer, \Collection $cOfferPart): string {

		$prices = [];

		foreach($cOfferPart as $eOfferPart) {

			$eProduct = $eOfferPart['product'];
			$unit = $eProduct['unit']->notEmpty() ? $eProduct['unit']['id'] : '';

			$prices[$unit] ??= [
				'eUnit' => $eProduct['unit'],
				'min' => $eOfferPart['price'],
				'max' => $eOfferPart['price']
			];

			$prices[$unit]['min'] = min($prices[$unit]['min'], $eOfferPart['price']);
			$prices[$unit]['max'] = max($prices[$unit]['max'], $eOfferPart['price']);

		}

		$list = [];

		foreach($prices as ['eUnit' => $eUnit, 'min' => $min, 'max' => $max]) {

			$unit = ' '.$this->getTaxes($eOffer).\product\UnitUi::getBy($eUnit);

			if($min === $max) {
				$list[] = \util\TextUi::money($min).$unit;
			} else {
				$list[] = s("{from} à {to}", ['from' => \util\TextUi::money($min), 'to' => \util\TextUi::money($max).$unit]);
			}

		}

		return implode(' '.s("ou").' ', $list);

	}

	public function getBuyInfos(\shop\Shop $eShop, \shop\Date $eDate, Offer $eOffer, bool $acceptOrder): string {

		$eOffer->expects(['reallyAvailable', 'preparation']);

		$eProduct = $eOffer['product'];
		$displayAvailable = $eOffer['reallyAvailable']['display'];
		$acceptOrderAvailable = ($eOffer['reallyAvailable']['order'] === NULL or $eOffer['reallyAvailable']['order'] > 0.0);
		$isOff = $eOffer->isPreparationOff();

		$h = '';

		if($isOff) {

			$h .= '<div class="shop-product-buy-infos">';
				$h .= self::getPreparationOffInfo($eDate, $eOffer);
			$h .= '</div>';

		} else {

			// Sans panier, le stock ne se dit que si la page l'a décidé pour la date (`stockWithoutBasket`), et les gestes d'achat restent tus.
			if($acceptOrder === FALSE) {
				$eDate->expects(['stockWithoutBasket']);
			}

			$stockState = ($acceptOrder or $eDate['stockWithoutBasket']) ? $eOffer->getStockState($eShop) : NULL;

			if($acceptOrder === FALSE and $stockState === NULL) {
				return $h;
			}

			$h .= '<div class="shop-product-buy-infos">';

				if($acceptOrder and $eOffer['preparation']['closed']) {
					$h .= '<div class="shop-product-buy-info shop-product-buy-info-wrap">';
						$h .= s("Trop tard pour en ajouter, vous pouvez encore réduire");
					$h .= '</div>';
				}

				if($acceptOrder and $eOffer['packaging'] !== NULL) {
					$h .= '<div class="shop-product-buy-packaging">';
						$h .= s("Colis : {value}", \product\UnitUi::getValue($eOffer['packaging'], $eProduct['unit']));
					$h .= '</div>';
				}

				if($acceptOrder and $acceptOrderAvailable) {

					if($eOffer['limitMin'] !== NULL) {

						$h .= '<div class="shop-product-buy-info">';
							$h .= s("Minimum de commande : {value}", ($eOffer['packaging'] === NULL) ? \product\UnitUi::getValue($eOffer['limitMin'], $eProduct['unit'], TRUE) : s("{value} colis", $eOffer['limitMin']));
						$h .= '</div>';

					}

					if(
						$eOffer['limitMax'] !== NULL and
						(
							$displayAvailable === NULL or
							$displayAvailable > $eOffer['limitMax']
						)
					) {

						$h .= '<div class="shop-product-buy-info">';
							$h .= s("Limite par commande : {value}", ($eOffer['packaging'] === NULL) ? \product\UnitUi::getValue($eOffer['limitMax'], $eProduct['unit'], TRUE) : s("{value} colis", $eOffer['limitMax']));
						$h .= '</div>';

					}

				}

				if($stockState !== NULL) {

					$h .= '<div class="shop-product-buy-info">';

						if($stockState === Offer::STOCK_STATE_QUANTITY) {

							$value = ($eOffer['packaging'] === NULL) ? \product\UnitUi::getValue($displayAvailable, $eProduct['unit'], TRUE) : s("{value} colis", $displayAvailable);
							$h .= '<span class="hide-sm-down">'.s("Disponible : {value}", $value).'</span>';
							$h .= '<span class="hide-md-up">'.s("Dispo : {value}", $value).'</span>';

						} else {

							$h .= match($stockState) {
								Offer::STOCK_STATE_LOW => \Asset::icon('exclamation-circle').' '.s("Stock faible"),
								Offer::STOCK_STATE_OUT => s("Rupture de stock")
							};

						}

					$h .= '</div>';

				}

			$h .= '</div>';

		}

		return $h;

	}
	/**
	 * L'extrait de description que porte une carte en grille, coupé au dernier
	 * mot entier, ou NULL quand la description tient sans coupe.
	 *
	 * C'est ce même test qui décide d'afficher « Lire la suite » : ce que le lien
	 * révèle est exactement ce que l'extrait masque, jamais rien de plus.
	 */
	protected static function getDescriptionExcerpt(string $description): ?string {

		// Les balises de bloc ne séparent pas les mots : sans cette espace, la fin
		// d'un paragraphe se colle au début du suivant.
		$text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $description))));

		// Une description qui tient sur la carte y est affichée en entier : la
		// couper pour n'en cacher que quelques mots donnerait un lien qui ne
		// révèle presque rien.
		if(mb_strlen($text) <= \product\ProductSetting::DESCRIPTION_EXCERPT_LENGTH) {
			return NULL;
		}

		// Le lien s'écrit à la suite de l'extrait et occupe donc la même place que
		// lui : sa longueur est prise sur celle de l'extrait, pas ajoutée.
		$excerpt = mb_substr($text, 0, \product\ProductSetting::DESCRIPTION_EXCERPT_LENGTH - \product\ProductSetting::DESCRIPTION_EXCERPT_LINK_LENGTH);
		$position = mb_strrpos($excerpt, ' ');

		return ($position === FALSE) ? $excerpt : mb_substr($excerpt, 0, $position);

	}

	/**
	 * La description d'un produit, abrégée par `getDescriptionExcerpt()` quand `$shorten` le demande,
	 * avec son « Lire la suite ».
	 */
	// Complément et conditionnement suivent le nom dans le fil du texte : en bloc, ils repoussaient
	// l'info-bulle sur une ligne à elle seule.
	protected static function getAdditional(\product\Product $eProduct): string {

		$h = '';

		if($eProduct['additional'] !== NULL) {
			$h .= ' <span class="shop-product-additional">'.encode($eProduct['additional']).'</span>';
		}

		if($eProduct['packaging'] !== NULL) {
			$h .= ' <span class="shop-product-additional">'.encode($eProduct['packaging']).'</span>';
		}

		return $h;

	}

	protected static function getDescription(\product\Product $eProduct, bool $shorten): string {

		if($eProduct['description'] === NULL) {
			return '';
		}

		$excerpt = $shorten ? self::getDescriptionExcerpt($eProduct['description']) : NULL;

		$h = '<div class="shop-product-description">';

			if($excerpt === NULL) {
				$h .= new \editor\EditorUi()->value($eProduct['description']);
			} else {

				$h .= '<div class="shop-product-description-excerpt">';
					$h .= encode($excerpt).'… ';
					$h .= '<a '.attr('onclick', 'this.parentElement.parentElement.classList.add("shop-product-description-expanded")').'>'.s("Lire la suite").'</a>';
				$h .= '</div>';

				$h .= '<div class="shop-product-description-full">';
					$h .= new \editor\EditorUi()->value($eProduct['description']);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getOffer(\shop\Shop $eShop, \shop\Date $eDate, Offer $eOffer, bool $canBasket, ?string $saleReference): string {

		$eShop->expects(['shared']);
		$eDate->expects(['productsIndex']);

		$eOffer->expects(['reallyAvailable', 'preparation']);

		$showStructure = (
			$eShop['shared'] and
			$eDate['productsIndex'] !== 'structure'
		);

		$displayAvailable = $eOffer['reallyAvailable']['display'];
		$orderAvailable = $eOffer['reallyAvailable']['order'];

		$acceptOrder = ($canBasket or $saleReference);
		$acceptOrderAvailable = ($orderAvailable === NULL or $orderAvailable > 0.0);

		// Passé sa limite de préparation, la carte garde sa place et perd tout ce qui parle
		// d'acheter. La règle vit sur l'élément : la famille la pose à l'identique sur chacune de
		// ses variantes pour décider si elle s'éteint elle-même.
		$isOff = $eOffer->isPreparationOff();

		$eProduct = $eOffer['product'];

		if($eOffer['packaging'] === NULL) {
			$price = $eOffer['price'];
			$priceInitial = $eOffer['priceInitial'];
		} else {
			$price = $eOffer['price'] * $eOffer['packaging'];
			$priceInitial = ($eOffer['priceInitial'] !== NULL) ? $eOffer['priceInitial'] * $eOffer['packaging'] : NULL;
		}

		// Le suffixe est posé sur la carte et pas seulement dans le prix : `basket.js` réécrit le
		// montant au franchissement d'un palier et rendrait « 1,40 € » sans son unité.
		$unit = ' '.$this->getTaxes($eOffer).\product\UnitUi::getBy($eProduct['unit']);

		$marks = $this->getMarks($eShop, $eOffer['product']);
		$promotion = $isOff ? '' : $this->getPromotion($eOffer);

		$priceSteps = $eOffer->getEffectivePriceSteps();

		$eStructure = $eOffer['product']['structure'];

		$url = $this->getVignetteUrl($eOffer);

		// La carte porte l'adresse de sa photo en propriété personnalisée : c'est
		// ainsi que l'ornement du thème Halo la reprend, floutée, en auréole
		// derrière le bloc.
		$h = '<div id="shop-product-'.$eOffer['id'].'" class="shop-product '.($isOff ? 'shop-product-off' : '').' '.(($eProduct['compositionVisibility'] === \product\Product::PUBLIC and $eProduct['cItemIngredient']->notEmpty()) ? 'shop-product-composition' : '').'" data-id="'.$eProduct['id'].'" data-price="'.$price.'" '.($priceInitial !== NULL ? 'data-price-initial="'.$priceInitial.'" ' : '').'data-price-unit="'.encode($unit).'" '.'data-packaging="'.($eOffer['packaging'] ?? 1).'" '.($priceSteps ? 'data-price-steps="'.encode(json_encode($priceSteps)).'" ' : '').'data-approximate="'.($eProduct['unit']->notEmpty() and $eProduct['unit']['approximate'] ? 1 : 0).'" data-has="0" '.($showStructure ? 'data-filter-structure="'.$eStructure['id'].'"' : '').($url !== NULL ? ' style="--shop-product-image: url('.$url.')"' : '').'>';

			$h .= '<div class="shop-product-decor"></div>';

			$h .= '<div ';
			if($url !== NULL) {
				$h .= 'class="shop-product-image" style="background-image: url('.$url.')"';
			} else {
				$h .= 'class="shop-product-image shop-product-image-empty"';
			}
			$h .= '>';
				if($url === NULL) {
					$h .= $this->getDefaultVignette($eOffer, $eShop);
				}
				// La mention de qualité se pose sur la photo dans les deux affichages :
				// c'est ce que dessine sa feuille de style, qui la place en pastille sur
				// un coin. Rendue à côté du nom, elle n'avait plus de repère et se
				// calait sur le coin de la ligne entière.
				$h .= $marks;

				if($eShop['customDisplay'] === \shop\Shop::GRID) {
					$h .= $promotion;
				}
			$h .= '</div>';
			$h .= '<div class="shop-product-content">';

				$buyInfos = $this->getBuyInfos($eShop, $eDate, $eOffer, $acceptOrder);

				if($eShop['customDisplay'] === \shop\Shop::LINE) {
					$h .= $promotion;
				}
				$h .= '<div class="shop-product-header">';
					$h .= '<div class="shop-product-name">';

						$name = $eProduct->getName('html', withPrincipal: TRUE).self::getAdditional($eProduct);

						[$compositionAttributes, $compositionIcon, $compositionList] = self::getComposition($eProduct);

						$h .= '<h4 class="shop-product-name-link"'.$compositionAttributes.'>';
							$h .= $name;
							$h .= $compositionIcon;
						$h .= '</h4>';
						$h .= $compositionList;

						if($showStructure) {
							$h .= '<div class="shop-product-structure">';
								$h .= \Asset::icon('person-fill').' '.encode($eStructure['name']);
							$h .= '</div>';
						}

						if($eProduct['origin'] !== NULL) {
							$h .= '<div class="shop-product-origin">';
								$h .= s("Origine <u>{value}</u>", encode($eProduct['origin']));
							$h .= '</div>';
						}

						if($eShop['customDisplay'] === \shop\Shop::LINE) {
							$h .= $buyInfos;
						}
					$h .= '</div>';
					$h .= '<div class="shop-product-title">';

						$h .= '<div class="shop-product-buy-price">';

							// `basket.js` réécrit ces deux emplacements par `[data-field]` quand la quantité
							// franchit un palier : les renommer laisse la carte afficher un prix périmé.
							$h .= '<span data-field="price-initial">';
								if($eOffer['priceInitial'] !== NULL) {
									$h .= new \product\PriceUi()->priceWithoutDiscount($eOffer['priceInitial'], unit: $unit);
								}
							$h .= '</span>';
							$h .= '<span data-field="price">'.\util\TextUi::money($eOffer['price']).'</span>'.$unit;

						$h .= '</div>';

						if($isOff === FALSE and $acceptOrder) {
							$h .= $this->getPriceStepsVolumes($eOffer, $priceSteps, $unit);
						}

						if($eShop['customDisplay'] !== \shop\Shop::LINE) {
							$h .= $buyInfos;
						}

					$h .= '</div>';
				$h .= '</div>';

				$h .= self::getDescription($eProduct, $eShop['customDisplay'] === \shop\Shop::GRID);

			$h .= '</div>';

			$h .= '<div class="shop-product-buy">';

				
				if(
					$acceptOrder and
					$acceptOrderAvailable
				) {

					$h .= self::numberOrder($eShop, $eDate, $eProduct, $eOffer, 0, $orderAvailable);

				}

			$h .= '</div>';

			if(
				$eProduct['compositionVisibility'] === \product\Product::PUBLIC and
				$eProduct['cItemIngredient']->notEmpty()
			) {

				$ingredients = $eProduct['cItemIngredient']->count();

				$h .= '<div class="shop-product-ingredients">';

					$h .= '<h5>'.s("Composition").'</h5>';

					$vignetteSize = 2.25;
					$listSize = 1;

					if($ingredients >= 6) {
						$vignetteSize = 2;
						$listSize = 6;
					}

					if($ingredients >= 10) {
						$vignetteSize = 1.5;
						$listSize = 10;
					}

					$h .= '<div class="shop-product-ingredients-list shop-product-ingredients-list-'.$listSize.'">';

						foreach($eProduct['cItemIngredient'] as $eItemIngredient) {

							$h .= \product\ProductUi::getVignette($eItemIngredient['product'], $vignetteSize.'rem');
							$h .= '<div>';
								$h .= encode($eItemIngredient['name']).' ';
								$h .= '<b>'.\product\UnitUi::getValue($eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1), $eItemIngredient['unit'], short: TRUE).'</b>';
							$h .= '</div>';


						}
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getMarks(\shop\Shop $eShop, \product\Product $eProduct): ?string {

		// La taille du logo est posée en style en ligne par le composant : c'est donc
		// ici qu'elle se décide, et non dans les feuilles des thèmes. En liste, la
		// photo n'est plus qu'une pastille de 4rem et le logo doit se ranger dans son
		// coin sans la manger.
		$logos = \product\ProductUi::getMarksLogos($eProduct, match($eShop['customDisplay']) {

			\shop\Shop::LINE => '1.25rem',

			\shop\Shop::GRID => match($eShop['type']) {
				\shop\Shop::PRO => '1.75rem',
				\shop\Shop::PRIVATE => '2.5rem'
			}

		});

		if($logos) {
			return '<div class="shop-header-image-quality">'.$logos.'</div>';
		} else {
			return '';
		}

	}

	public function getVignetteUrl(Offer $eOffer): ?string {

		$eProduct = $eOffer['product'];

		if($eProduct['vignette'] !== NULL) {
			return new \media\ProductVignetteUi()->getUrlByElement($eProduct, 'm');
		} else if($eProduct['plant']->notEmpty()) {
			return new \media\PlantVignetteUi()->getUrlByElement($eProduct['plant'], 'm');
		} else {
			return NULL;
		}

	}

	public function getDefaultVignette(Offer $eOffer, \shop\Shop $eShop, string $size = ''): string {

		$eProduct = $eOffer['product'];

		if($eProduct['plant']->notEmpty()) {

			// `PlantUi::getVignette()` écrit la taille en style en ligne, hors d'atteinte d'une feuille de style.
			if($size === '') {
				$size = match($eShop['customDisplay']) {
					\shop\Shop::LINE => '4rem',
					\shop\Shop::GRID => '9rem'
				};
			}

			return \plant\PlantUi::getVignette($eProduct['plant'], $size);

		} else {
			return \Asset::icon('camera', ['class' => 'shop-product-image-placeholder']);
		}

	}

	public function getPromotion(Offer $eOffer): string {

		switch($eOffer['promotion']) {

			case Offer::NONE :
			case Offer::BASIC :
				return '';

			case Offer::NEW :
				return '<div class="shop-header-image-promotion">'.\Asset::icon('star-fill').' '.s("Nouveauté").'</div>';

			case Offer::WEEK :
				return '<div class="shop-header-image-promotion">'.\Asset::icon('star-fill').' '.s("Produit de la semaine").'</div>';

			case Offer::MONTH :
				return '<div class="shop-header-image-promotion">'.\Asset::icon('star-fill').' '.s("Produit du mois").'</div>';

			case Offer::CUSTOM :
				return '<div class="shop-header-image-promotion">'.\Asset::icon('star-fill').' '.encode($eOffer['promotionCustom']).'</div>';

		}

	}

	/**
	 * Le rond d'information d'un nom de produit, quand il a une composition ou des allergènes : les
	 * attributs qui font du nom le déclencheur, l'icône à poser dans le nom, et la liste qui le suit.
	 */
	protected static function getComposition(\product\Product $eProduct): array {

		if(($eProduct['ingredients'] or $eProduct['allergens']) === FALSE) {
			return ['', '', ''];
		}

		$list = '<div class="dropdown-list dropdown-list-unstyled shop-product-name-dropdown">';
			if($eProduct['ingredients']) {
				$list .= '<h5>'.s("Composition").'</h5>';
				$list .= '<div class="shop-product-name-dropdown-content">'.\util\TextUi::multiline($eProduct['ingredients']).'</div>';
			}
			if($eProduct['allergens']) {
				$list .= '<h5>'.s("Allergènes").'</h5>';
				$list .= '<div class="shop-product-name-dropdown-content">'.\util\TextUi::multiline($eProduct['allergens']).'</div>';
			}
		$list .= '</div>';

		return [
			' data-dropdown="bottom-start" data-dropdown-hover="true" data-dropdown-enter-timeout="0"',
			'<span class="shop-product-name-info">'.\Asset::icon('info-circle').'</span>',
			$list
		];

	}

	/**
	 * Ce que dit une carte fermée par son délai de préparation.
	 *
	 * Deux phrases : que c'est trop tard pour cette livraison, et pour quand le produit revient.
	 * La seconde ne s'écrit que si une livraison peut l'accueillir.
	 */
	protected static function getPreparationOffInfo(\shop\Date $eDate, Offer $eOffer): string {

		[
			'delay' => $delay,
			'eDateNext' => $eDateNext
		] = $eOffer['preparation'];

		$h = '<div class="shop-product-off-info">';

			$h .= '<b>'.(($eDate['deliveryDate'] === NULL) ?
				s("Trop tard pour cette livraison") :
				s("Trop tard pour le {value}", \util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DAY_MONTH))).'</b>';

			$phrases = [];

			// Une famille ne porte pas de délai : ceux de ses variantes peuvent différer d'un format à
			// l'autre, et aucun nombre unique ne serait vrai.
			if($delay !== NULL) {
				$phrases[] = s("À commander au plus tard {value}.", self::getPreparationDelayLabel($delay));
			}

			if($eDateNext->notEmpty()) {
				$phrases[] = s("Vous pourrez l'avoir pour le {value}.", \util\DateUi::textual($eDateNext['deliveryDate'], \util\DateUi::DAY_MONTH));
			}

			if($phrases !== []) {
				$h .= '<br/>'.implode(' ', $phrases);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le blocage tel que le client le lit : « 2 jours avant la livraison, à 16:00 ».
	 */
	public static function getPreparationDelayLabel(array $delay): string {

		$time = substr($delay['time'], 0, 5);

		if($delay['days'] === 0) {
			return s("le jour de la livraison, à {time}", ['time' => $time]);
		} else {
			return p("{value} jour avant la livraison, à {time}", "{value} jours avant la livraison, à {time}", $delay['days'], ['time' => $time]);
		}

	}

	/**
	 * La ligne de tête d'une famille dans le panneau d'ajout : un nom, un compteur, et une case qui
	 * coche ses variantes.
	 *
	 * Elle reprend la grille d'une ligne de produit cellule pour cellule — case, vignette, nom, puis
	 * le bloc des champs — pour qu'aucune colonne ne se décale. Les champs y sont vides : une
	 * famille n'a ni prix ni quantité propres à l'entrée du catalogue, ce sont ses variantes qui les
	 * portent.
	 */
	protected static function getCreateFamily(\product\Product $eProductFamily, bool $displayStock): string {

		$h = '<div class="item-create-product date-products date-products-family '.($displayStock ? 'date-products-with-stock' : '').'">';

			$h .= '<label class="field-checkbox-label">';
				$h .= '<input type="checkbox" data-family="'.$eProductFamily['id'].'" onclick="CatalogOfferVariant.selectFamily(this)"/>';
			$h .= '</label>';

			$h .= '<label>';
				$h .= \product\ProductUi::getVignette($eProductFamily, '2rem');
			$h .= '</label>';

			$h .= '<div class="date-products-info">';
				$h .= '<span class="product-item-label-name">'.encode($eProductFamily['name']).'</span>';
				$h .= ' <span class="util-annotation">'.p("{value} variante", "{value} variantes", $eProductFamily['variants']).'</span>';
			$h .= '</div>';

			$h .= '<div class="date-products-fields">';
				$h .= '<div class="date-products-multiple"></div>';
				$h .= '<div></div>';
				$h .= '<div></div>';
				if($displayStock) {
					$h .= '<div></div>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function getCreateByCategory(\util\FormUi $form, \structure\Structure $eStructure, Catalog $eCatalog, string $type, \Collection $cProduct): string {

		\Asset::css('shop', 'shop.css');
		\Asset::css('shop', 'manage.css');
		\Asset::js('shop', 'manage.js');
		\Asset::css('catalog', 'offerVariant.css');
		\Asset::js('catalog', 'offerVariant.js');

		// Les variantes empruntent les classes de ProductUi::getInfos(), qui charge cette feuille
		// pour son compte : une catégorie sans aucun produit ordinaire ne la ferait jamais venir.
		\Asset::css('product', 'product.css');

		$displayStock = $cProduct->match(fn($eProduct) => $eProduct->acceptStock());
		$displayNumber = $eCatalog->getAvailability() === Catalog::CUSTOM;

		$h = '<div class="date-products-wrapper">';
			$h .= '<div class="date-products '.($displayStock ? 'date-products-with-stock' : '').' util-table-header">';

				$h .= '<div class="field-checkbox-label '.($cProduct->count() < 2 ? 'date-products-hide' : '').'">';
					$h .= '<input type="checkbox" '.attr('onclick', 'CheckboxField.all(this.firstParent(\'.date-products-wrapper\'), this.checked, \'[name^="products["]\', node => DateManage.selectProduct(node))').'/>';
				$h .= '</div>';
				$h .= '<div style="grid-column: span 2">';
					$h .= s("Produit");
				$h .= '</div>';
				$h .= '<div class="date-products-fields">';
					$h .= '<div class="date-products-multiple">';
						if($type === \shop\Date::PRIVATE) {
							$h .= s("Multiple<br/>de vente");
						}
					$h .= '</div>';
					$h .= '<div>';
						$h .= s("Prix unitaire");
						if($eStructure->conf()['hasVat']) {
							$h .= ' <span class="util-annotation">'.self::getListTaxes($eStructure, $type).'</span>';
						}
					$h .= '</div>';
					$h .= '<div>';
						if($displayNumber) {
							$h .= s("Disponible à la vente");
						}
					$h .= '</div>';
					if($displayStock) {
						$h .= '<div>';
							$h .= s("Stock");
						$h .= '</div>';
					}

				$h .= '</div>';
			$h .= '</div>';

			$familyPreviousId = NULL;

			foreach($cProduct as $eProduct) {

				// La ligne de famille, écrite une fois avant la première variante de cette famille :
				// sa case coche les variantes, chacune restant décochable ensuite. Elle reprend la grille d'une ligne de produit à l'identique, cellule
				// pour cellule, pour qu'aucune colonne ne se décale.
				//
				// Le déclencheur est le changement de famille : OfferLib::excludeExisting() retire
				// les produits déjà au catalogue après le regroupement, et une famille dont la
				// première variante était déjà entrée perdrait sinon sa ligne de tête — ses sœurs
				// resteraient sans nom au milieu de la liste.
				// Comparé par l'id et non par `is()`, qui rend VRAI sur deux éléments sans id.
				$familyId = $eProduct['eProductFamily']->notEmpty() ? $eProduct['eProductFamily']['id'] : NULL;

				if($familyId !== NULL and $familyId !== $familyPreviousId) {
					$h .= self::getCreateFamily($eProduct['eProductFamily'], $displayStock);
				}

				$familyPreviousId = $familyId;

				$checked = $eProduct['checked'] ?? FALSE;

				$attributes = [
					'id' => 'checkbox-'.$eProduct['id'],
					'onclick' => 'DateManage.selectProduct(this)'
				];

				if($eProduct['checked'] ?? FALSE) {
					$attributes['checked'] = $checked;
				}

				switch($type) {

					case \shop\Date::PRIVATE :
						$priceInitial = $eProduct['privatePriceInitial'];
						$price = $eProduct['privatePrice'] ?? $eProduct->calcPrivateMagicPrice($eStructure->hasVat());
						$packaging = NULL;
						break;

					case \shop\Date::PRO :
						$priceInitial = $eProduct['proPriceInitial'];
						$price = $eProduct['proPrice'] ?? $eProduct->calcProMagicPrice($eStructure->hasVat());
						$packaging = $eProduct['proPackaging'];
						break;

				}

				$eOffer = new Offer([
					'structure' => $eStructure,
					'type' => $type,
					'product' => $eProduct,
					'price' => $price,
					'priceInitial' => $priceInitial,
					'packaging' => $packaging,
					'available' => NULL,
				]);

				$isVariant = $eProduct['eProductFamily']->notEmpty();

				$h .= '<div class="item-create-product date-products '.($displayStock ? 'date-products-with-stock' : '').' '.($checked ? 'selected' : '').'"'.($isVariant ? ' data-family="'.$eProduct['eProductFamily']['id'].'"' : '').' '.\selling\ItemUi::getCreateSearch($type, $eProduct).'>';

					$h .= '<label class="field-checkbox-label">';
						$h .= $form->inputCheckbox('products['.$eProduct['id'].']', $eProduct['id'], $attributes);
					$h .= '</label>';
					$h .= '<label for="'.$attributes['id'].'">';
						if($isVariant === FALSE) {
							$h .= \product\ProductUi::getVignette($eProduct, '2rem');
						}
					$h .= '</label>';
					$h .= '<label for="'.$attributes['id'].'" class="date-products-info">';
						// Sans lien : la cellule est un <label for> dont le clic doit cocher la case.
						if($isVariant) {
							// Même structure que ProductUi::getInfos() ci-dessous, et pas seulement
							// les mêmes classes : `date-products-info` est un flex en colonne, deux
							// spans nus y tomberaient l'un sous l'autre au lieu de rester en ligne.
							// Une variante se choisit comme un produit, rien ne doit la faire
							// paraître indisponible.
							$h .= '<div class="product-item-label">';
								$h .= '<div>';
									$h .= '<span class="product-item-label-name">'.$eProduct->getName('html').'</span>';
									$h .= '<span class="product-item-label-unit">'.\product\UnitUi::getSingular($eProduct['unit']).'</span>';
								$h .= '</div>';
							$h .= '</div>';
						} else {
							$h .= \product\ProductUi::getInfos($eProduct, includeUnit: TRUE, link: FALSE);
						}
					$h .= '</label>';
					$h .= '<div class="date-products-fields">';
						$h .= '<div class="date-products-multiple">';

							switch($type) {

								case \shop\Date::PRIVATE :
									$step = OfferUi::getStep($type, $eProduct);
									$h .= '<h4>'.s("Multiple de vente").'</h4>';
									$h .= \product\UnitUi::getValue($step, $eProduct['unit'], short: TRUE);
									break;

								case \shop\Date::PRO :
									if($eProduct['proPackaging'] !== NULL) {
										$h .= '<h4>'.s("Colisage").'</h4>';
										$h .= s("Colis de {value}", \product\UnitUi::getValue($eProduct['proPackaging'], $eProduct['unit'], short: TRUE));
									}
									break;

							}

						$h .= '</div>';
						$h .= '<div data-wrapper="price['.$eProduct['id'].']">';
							$h .= '<h4>'.s("Prix unitaire").'</h4>';
							$h .= '<div>';
								$h .= $form->dynamicField($eOffer, 'price['.$eProduct['id'].']', function($d) use($eOffer) {
									$d->default = fn() => OfferUi::getPriceDefault($eOffer, $eOffer['priceInitial'] ?? $eOffer['price']);
								});
								// Le prix remisé se replie derrière le bouton « Remiser » du champ de prix, comme
								// sur le panneau de l'offre et sur la fiche du produit : trois écrans qui
								// règlent la même chose ne se règlent pas de trois façons. `PriceInitial`
								// bascule ce qui porte la paire `data-price-discount` / la référence, et
								// le bouton la porte déjà avec l'identifiant du produit.
								$h .= '<div'.($eOffer['priceInitial'] ? '' : ' class="hide"').' data-price-discount="field" data-price-discount-reference="'.$eProduct['id'].'">';
									$h .= $form->dynamicField($eOffer, 'priceDiscount['.$eProduct['id'].']', function($d) use($eOffer) {
										$d->default = fn() => $eOffer['priceInitial'] ? $eOffer['price'] : NULL;
									});
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</div>';
						$h .= '<div data-wrapper="available['.$eProduct['id'].']">';
							if($displayNumber) {
								$h .= '<h4>'.s("Disponible").'</h4>';
								$h .= $form->dynamicField($eOffer, 'available', function($d) use($eProduct) {
									$d->name = 'available['.$eProduct['id'].']';
								});
							}
						$h .= '</div>';
						if($displayStock) {
							$h .= '<label for="'.$attributes['id'].'">';
								if($eProduct->acceptStock()) {
									$h .= '<h4>'.s("Stock").'</h4>';
									$h .= '<div>';
										$h .= \product\StockUi::link($eProduct, withExpired: TRUE);
									$h .= '</div>';
								}
							$h .= '</label>';
						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';


		return $h;

	}

	/**
	 * La base des prix d'une liste du catalogue, à l'écran du producteur : celle où il saisit ses prix pro.
	 * La boutique et le panier gardent `getTaxes()`, hors taxes.
	 */
	public static function getListTaxes(\structure\Structure $eStructure, string $type): string {

		if($type === Offer::PRO and $eStructure->conf(\product\Configuration::class)->isProPriceIncluding()) {
			return s("TTC");
		} else {
			return \selling\CustomerUi::getTaxes($type);
		}

	}

	/**
	 * Un prix enregistré de l'offre, dans la base où il se saisit.
	 */
	public static function getPriceDisplayed(Offer $eOffer, float $price): float {
		return $eOffer->isPriceIncluding() ? $eOffer['product']->calcPriceIncludingVat($price) : $price;
	}

	/**
	 * Un prix de l'offre dans une liste. Saisi toutes taxes comprises, il porte dessous le prix hors taxes
	 * enregistré, comme les prix pro du produit.
	 */
	public static function getPriceValue(Offer $eOffer, float $price, string $unit): string {

		if($eOffer->isPriceIncluding()) {
			return \product\ProductUi::getProPriceValue($eOffer['product'], $price, '', $unit);
		} else {
			return \util\TextUi::money($price).$unit;
		}

	}

	/**
	 * Les paliers de l'offre qui s'appliquent, dans la base où ils se saisissent.
	 */
	public static function getEffectivePriceStepsDisplayed(Offer $eOffer): array {

		$steps = $eOffer->getEffectivePriceSteps();

		if($eOffer->isPriceIncluding()) {

			foreach($steps as $key => $step) {
				$steps[$key]['price'] = $eOffer['product']->calcPriceIncludingVat($step['price']);
			}

		}

		return $steps;

	}

	/**
	 * La valeur d'un champ de prix de l'offre, dans la base où il se saisit.
	 */
	public static function getPriceDefault(Offer $eOffer, ?float $price): ?float {
		return ($price === NULL) ? NULL : self::getPriceDisplayed($eOffer, $price);
	}

	public static function getPriceAttributes(Offer $eOffer): array {
		return $eOffer->isPriceIncluding() ? new \product\PriceUi()->getIncludingAttributes($eOffer['product']->getVatRate()) : [];
	}

	/**
	 * Sous un champ de prix saisi toutes taxes comprises, le prix hors taxes enregistré et, avec `$name`,
	 * la base postée sous le nom du champ (`priceInput[<id>]` pour `price[<id>]`).
	 */
	public static function getPriceIncluding(\util\FormUi $form, Offer $eOffer, ?string $name, ?float $price): string {

		if($eOffer->isPriceIncluding() === FALSE) {
			return '';
		}

		$h = new \product\PriceUi()->getIncludingInfo($price);

		if($name !== NULL) {
			$h .= $form->hidden(preg_replace('/^price(Discount)?/', 'priceInput', $name), \product\Configuration::INCLUDING);
		}

		return $h;

	}

	public static function getTaxes(Offer|\shop\Date $eOffer): string {

		if(
			$eOffer['type'] === \shop\Shop::PRO and
			$eOffer['structure']->conf()['hasVat']
		) {
			return \selling\CustomerUi::getTaxes($eOffer['type']);
		} else {
			return '';
		}

	}

	public static function numberOrder(\shop\Shop $eShop, \shop\Date $eDate, \product\Product $eProduct, Offer $eOffer, float $number, ?float $available): string {

		if($eDate->acceptOrder() === FALSE) {
			return '';
		}

		$step = self::getStep($eDate['type'], $eProduct);
		$min = $eOffer['limitMin'] ?? 0;

		$attributesDecrease = 'BasketManage.update('.$eDate['id'].', '.$eProduct['id'].', -'.$step.', '.$step.', '.$min.', '.($available !== NULL ? $available : -1).')';
		$attributesIncrease = 'BasketManage.update('.$eDate['id'].', '.$eProduct['id'].', '.$step.', '.$step.', '.$min.', '.($available !== NULL ? $available : -1).')';

		if($available !== NULL) {
			$inconsistency = ($min > $available);
		} else {
			$inconsistency = FALSE;
		}

		if($eOffer['packaging'] === NULL) {
			$price = $eOffer['price'];
		} else {
			$price = $eOffer['price'] * $eOffer['packaging'];
		}

		if($eOffer['packaging'] === NULL) {
			$unit = \product\UnitUi::getSingular($eProduct['unit'], short: TRUE);
		} else {
			$unit = s("colis");
		}

		$form = new \util\FormUi();

		$h = '<div class="shop-product-number" data-inconsistency="'.($inconsistency ? 1 : 0).'">';
			$h .= '<a class="btn btn-outline-primary shop-product-number-decrease" onclick="'.$attributesDecrease.'">-</a>';
			$h .= '<span class="shop-product-number-value" data-price="'.$price.'" data-step="'.$step.'" data-available="'.$available.'" data-number="'.$number.'" data-product="'.$eProduct['id'].'" data-field="number">';
				$h .= match($eShop['productInput']) {
					\shop\Shop::PLUS_MINUS => '<span class="shop-product-number-display">'.$number.'</span> '.$unit,
					\shop\Shop::TEXT => $form->inputGroup(
						$form->number('value', $number > 0 ? $number : '', ['min' => $min, 'class' => 'shop-product-number-display', 'onfocus' => 'this.select()', 'onchange' => 'BasketManage.update('.$eDate['id'].', '.$eProduct['id'].', this, '.$step.', '.$min.', '.($available !== NULL ? $available : -1).')']).
						// Sans unité, pas de cadre : il resterait vide après le champ
						($unit === '' ? '' : $form->unit($unit))
					)
				};

			$h .= '</span>';
			// Le « + » est plafonné au disponible et n'ajouterait rien : il s'efface sans quitter le balisage,
			// pour que la quantité garde sa place d'une ligne à l'autre du panier
			if(
				$available === NULL or
				$number < $available
			) {
				$h .= '<a class="btn btn-outline-primary shop-product-number-increase" onclick="'.$attributesIncrease.'">+</a>';
			} else {
				$h .= '<a class="btn btn-outline-primary shop-product-number-increase disabled">+</a>';
			}
		$h .= '</div>';

		return $h;

	}

	public static function getStep(string $type, \product\Product $eProduct): float {

		return match($type) {
			\shop\Date::PRIVATE => $eProduct['privateStep'] ?? \product\ProductUi::getDefaultPrivateStep($eProduct),
			\shop\Date::PRO => $eProduct['proStep'] ?? \product\ProductUi::getDefaultProStep($eProduct),
		};

	}

	public function getUpdateDate(\structure\Structure $eStructure, \shop\Shop $eShop, \shop\Date $eDate, bool $isExpired = FALSE): string {

		$eDate->expects(['productsIndex', 'nProductVatRateMissing']);

		$showStructure = ($eShop['shared'] and $eDate['productsIndex'] !== 'structure');

		$callback = fn(\Collection $cOffer) => $this->getListByDate($eStructure, $eDate, $cOffer, $isExpired, $showStructure);

		$h = $this->getVatRateMissing($eStructure, $eDate['nProductVatRateMissing']);

		$h .= match($eDate['productsIndex']) {
			'product' => $this->getListByOffer($eDate['cCategory'], $eShop, $eDate, $callback),
			'structure' => $this->getListByStructure($eDate['cCategory'], $eShop, $eDate, $callback),
			'department' => $this->getListByDepartment($eShop['cDepartment'], $eDate['cCategory'], $eShop, $eDate, $callback),
			'category' => $this->getListByCategory($eDate['cCategory'], $eDate['ccOffer'], $callback),
		};

		return $h;

	}

	public function getUpdateCatalog(\structure\Structure $eStructure, Catalog $eCatalog, \Collection $cOffer, \Collection $cCategory): string {

		$eCatalog->expects(['nProductVatRateMissing']);

		$ccOffer = $cOffer->reindex(['product', 'category']);

		$h = $this->getVatRateMissing($eStructure, $eCatalog['nProductVatRateMissing']);

		$h .= $this->getListByCategory(
			$cCategory,
			$ccOffer,
			fn(\Collection $cOffer) => $this->getListByCatalog($eStructure, $eCatalog, $cOffer)
		);

		return $h;

	}

	/**
	 * Les produits de la liste que la boutique ne propose pas faute de taux de TVA
	 * (`OfferLib::findAvailable()`). Le bouton mène à tous les produits sans taux de la structure, et
	 * non aux seuls produits de la liste : ils se paramètrent d'un coup.
	 */
	protected function getVatRateMissing(\structure\Structure $eStructure, int $number): string {

		if($number === 0) {
			return '';
		}

		$h = '<div class="util-block-todo">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.p("{value} produit ne peut pas être commandé par vos clients.", "{value} produits ne peuvent pas être commandés par vos clients.", $number).'</div>';
				$h .= '<div class="util-block-info-help">'.p("Paramétrez la TVA de ce produit.", "Paramétrez la TVA de ces produits.", $number).'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.\structure\StructureUi::urlSellingProductsAll($eStructure).'?vat='.\product\ProductSetting::VAT_UNKNOWN.'" class="btn">'.s("Paramétrer la TVA").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getListByDate(\structure\Structure $eStructure, \shop\Date $eDate, \Collection $cOffer, bool $isExpired, bool $showStructure): string {

		\Asset::css('catalog', 'offerVariant.css');
		\Asset::js('catalog', 'offerVariant.js');

		$taxes = $eStructure->conf()['hasVat'] ? '<span class="util-annotation">'.self::getListTaxes($eStructure, $eDate['type']).'</span>' : '';

		// Les colonnes se décident sur les offres et non sur la porteuse d'une famille, qui n'en est pas une.
		$cOfferRow = new \Collection();

		foreach($cOffer as $eOffer) {

			if($eOffer->isFamily()) {
				foreach($eOffer['cOfferVariant'] as $eOfferVariant) {
					$cOfferRow->append($eOfferVariant);
				}
			} else {
				$cOfferRow->append($eOffer);
			}

		}

		$hasSold = (
			$eDate['deliveryDate'] !== NULL and
			$cOfferRow->contains(fn($eOffer) => $eOffer['sold'] !== NULL)
		);

		$hasCatalog = ($eDate->acceptAddOffer() === FALSE);
		$canAction = ($isExpired === FALSE and $cOfferRow->contains(fn($eOffer) => $eOffer->exists() and $eOffer['catalog']->empty()));

		if($eDate['type'] === \shop\Date::PRIVATE) {
			$overflow = $eDate['shop']['shared'] ? 'util-overflow-sm' : 'util-overflow-xs';
		} else {
			$overflow = $eDate['shop']['shared'] ? 'util-overflow-lg' : 'util-overflow-md';
		}

		$h = '<div class="'.$overflow.' util-deck-bleed">';
			$h .= '<table class="tbody-even offer-family-table" data-batch="#batch-catalog">';
				$h .= '<thead>';
					$h .= '<tr>';
						if($canAction) {
							$h .= '<th class="td-checkbox">';
								$h .= '<label>';
									$h .= '<input type="checkbox" class="batch-all" onclick="CatalogOffer.toggleSelection(this)"/>';
								$h .= '</label>';
							$h .= '</th>';
						}
						$h .= '<th colspan="2">'.s("Produit").'</th>';
						if($showStructure) {
							$h .= '<th></th>';
						}
						if($eDate['type'] === \shop\Date::PRO) {
							$h .= '<th></th>';
						}
						$h .= '<th class="text-end">'.s("Prix").' '.$taxes.'</th>';
						if($isExpired === FALSE) {
							$h .= '<th>'.s("Disponible<br/>à la vente").'</th>';
						}
						if($hasSold) {
							$h .= '<th class="text-center">'.s("Vendu").'</th>';
						}
						if($canAction) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($cOffer as $eOffer) {

					if($eOffer->isFamily()) {

						$h .= '<tbody class="product-family product-family-open tbody-group tbody-group-head">';
							$h .= $this->getOneByDate($eStructure, $eDate, $eOffer, $showStructure, $canAction, $isExpired, $hasCatalog, $hasSold, self::ROW_FAMILY);
						$h .= '</tbody>';

						$h .= '<tbody class="product-family-variants tbody-group-sub">';
							foreach($eOffer['cOfferVariant'] as $eOfferVariant) {
								$h .= $this->getOneByDate($eStructure, $eDate, $eOfferVariant, $showStructure, $canAction, $isExpired, $hasCatalog, $hasSold, self::ROW_VARIANT);
							}
						$h .= '</tbody>';

					} else {

						$h .= '<tbody>';
							$h .= $this->getOneByDate($eStructure, $eDate, $eOffer, $showStructure, $canAction, $isExpired, $hasCatalog, $hasSold);
						$h .= '</tbody>';

					}

				}

			$h .= '</table>';
		$h .= '</div>';

		$h .= $this->getBatch();

		return $h;

	}

	protected function getOneByDate(\structure\Structure $eStructure, \shop\Date $eDate, Offer $eOffer, bool $showStructure, bool $canAction, bool $isExpired, bool $hasCatalog, bool $hasSold, string $role = self::ROW_OFFER): string {

		$eProduct = $eOffer['product'];
		$uiProduct = new \product\ProductUi();

		$isFamily = ($role === self::ROW_FAMILY);
		$isVariant = ($role === self::ROW_VARIANT);

		$canUpdate = ($isExpired === FALSE and $eOffer->exists() and $eOffer['catalog']->empty());
		$outCatalog = ($hasCatalog and $canUpdate);

		// La tête d'une famille est une porteuse sans id : elle n'est pas une offre absente du créneau.
		$cContract = $eDate['cContract'] ?? new \Collection();
		$eContract = ($eOffer->exists() === FALSE and $isFamily === FALSE and $cContract->offsetExists($eProduct['id'])) ? $cContract[$eProduct['id']] : new \amap\Contract();

		$notExist = ($isExpired === FALSE and $isFamily === FALSE and $eOffer->exists() === FALSE and $eContract->empty()) ? 'shop-product-not-exist' : '';

		if($showStructure) {
			$eOffer['structure'] = $eDate['cStructure'][$eOffer['structure']['id']] ?? new \structure\Structure();
		}

		$h = '<tr'.match($role) {
			self::ROW_OFFER => '',
			self::ROW_FAMILY => ' class="tr-title"',
			self::ROW_VARIANT => ' class="tr-sub"'
		}.'>';

			if($canAction) {
				$h .= '<td class="td-checkbox">';
					if($canUpdate) {
						$h .= '<label>';
							$h .= '<input type="checkbox" name="batch[]" value="'.$eOffer['id'].'" oninput="CatalogOffer.changeSelection()"/>';
						$h .= '</label>';
					}
				$h .= '</td>';
			}

			$h .= '<td class="td-vignette">';
				if(
					$eProduct['vignette'] !== NULL or
					$eProduct->isComposed()
				) {
					$h .= \product\ProductUi::getVignette($eProduct, $isVariant ? '2rem' : '3rem');
				} else if($isVariant === FALSE and $eProduct['plant']->notEmpty()) {
					$h .= \plant\PlantUi::getVignette($eProduct['plant'], '3rem');
				}
			$h .= '</td>';

			$h .= '<td class="'.$notExist.'">';
				$h .= match($role) {
					self::ROW_OFFER => $uiProduct->getInfos($eProduct),
					self::ROW_FAMILY => $this->getFamilyName($eOffer),
					self::ROW_VARIANT => \product\VariantUi::getListVariantName($eProduct, includeUnit: TRUE)
				};
				if($isFamily === FALSE) {
					$h .= $this->getLimits($eOffer, $eDate['cCustomer'], $eDate['cCustomerGroup'], excludeAt: TRUE, outCatalog: $outCatalog, named: $eOffer['structure']->is($eStructure));
				}
			$h .= '</td>';

			if($showStructure) {
				$h .= '<td class="util-annotation">';
					if($eOffer['structure']->empty()) {
						$h .= '<i>'.s("Ancien producteur").'</i>';
					} else {
						$h .= encode($eOffer['structure']['name']);
					}
				$h .= '</td>';
			}

			if($eDate['type'] === \shop\Date::PRO) {
				$h .= '<td class="td-min-content '.$notExist.'">';
					if($isFamily === FALSE and $eOffer['packaging'] !== NULL) {
						$h .= s("Colis de {value}", \product\UnitUi::getValue($eOffer['packaging'], $eProduct['unit'], TRUE));
					}
				$h .= '</td>';
			}

			$h .= '<td class="text-end '.$notExist.'" style="white-space: nowrap">';
				if($isFamily === FALSE) {
					$h .= $this->getPriceCell($eOffer, self::ROW_OFFER, $canUpdate);
				}
			$h .= '</td>';

			// La tête ne porte ni disponibilité ni ventes : chaque format est une offre qui se vend pour
			// son compte, la famille n'a rien à additionner.
			if($isExpired === FALSE) {

				$h .= '<td class="shop-product-available t-highlight" '.($eOffer->exists() ? 'id="product-available-'.$eOffer['id'].'"' : '').'>';
					if($eContract->notEmpty()) {
						$h .= '<span class="badge badge-outline badge-info">'.encode($eContract['name']).'</span>';
					} else if($isFamily === FALSE) {
						$h .= $this->getAvailability($eOffer, TRUE);
					}
				$h .= '</td>';

			}

			if($hasSold) {

				$h .= '<td class="text-center">';

					if($isFamily === FALSE) {

						$sold = $eOffer['sold'] ?? 0;

						if($sold > 0) {
							$h .= '<span class="shop-product-sold">'.$sold.'</span>';
						} else {
							$h .= '-';
						}

					}

				$h .= '</td>';

			}

			if($canAction) {

				$h .= '<td class="td-min-content">';

					if($canUpdate) {

						$h .= '<a href="/catalog/offer:update?id='.$eOffer['id'].'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a> ';
						$h .= '<a data-ajax="/catalog/offer:doDelete" class="btn btn-only-icon btn-outline-primary" data-confirm="'.s("Voulez-vous vraiment supprimer ce produit de la vente ?").'" post-id="'.$eOffer['id'].'">'.\Asset::icon('trash-fill').'</a>';

					}

				$h .= '</td>';

			}

		$h .= '</tr>';

		return $h;

	}

	public function getListByCatalog(\structure\Structure $eStructure, Catalog $eCatalog, \Collection $cOffer): string {

		\Asset::css('product', 'product.css');
		\Asset::css('catalog', 'offerVariant.css');
		\Asset::js('catalog', 'offerVariant.js');

		$taxes = $eStructure->conf()['hasVat'] ? '<span class="util-annotation">'.self::getListTaxes($eStructure, $eCatalog['type']).'</span>' : '';

		$h = '<div class="util-overflow util-overflow-md stick-xs mb-2">';
			$h .= '<table class="tbody-even offer-family-table" data-batch="#batch-catalog">';
				$h .= '<thead>';
					$h .= '<tr>';
						if($eCatalog->canWrite()) {
							$h .= '<th class="td-checkbox">';
								$h .= '<label>';
									$h .= '<input type="checkbox" class="batch-all" onclick="CatalogOffer.toggleSelection(this)"/>';
								$h .= '</label>';
							$h .= '</th>';
						} else {
							$h .= '<th class="shop-product-group-readonly"></th>';
						}
						$h .= '<th colspan="2">'.s("Produit").'</th>';
						if($eCatalog['type'] === \shop\Date::PRO) {
							$h .= '<th>'.s("Colisage").'</th>';
						}
						$h .= '<th class="text-end">'.s("Prix").' '.$taxes.'</th>';

						switch($eCatalog['availability']) {

							case Catalog::STOCK :
								$h .= '<th>'.s("Stock").'</th>';
								break;

							case Catalog::CUSTOM :
								$h .= '<th>'.s("Stock du<br/>catalogue").'</th>';
								break;

						}

						$h .= '<th></th>';

						$h .= '<th class="text-center">';
							$h .= s("En vente");
						$h .= '</th>';
						if($eCatalog->canWrite()) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($cOffer as $eOffer) {

					if($eOffer->isFamily()) {

						// Deux tbody, comme la liste des produits : le zébrage de table.tbody-even
						// les traiterait sinon comme deux bandes et couperait la famille en deux.
						$h .= '<tbody id="offer-family-'.$eOffer['id'].'" class="product-family product-family-open tbody-group tbody-group-head">';
							$h .= $this->getOneByCatalog($eCatalog, $eOffer, self::ROW_FAMILY);
						$h .= '</tbody>';

						$h .= '<tbody id="offer-family-'.$eOffer['id'].'-variants" class="product-family-variants tbody-group-sub">';
							foreach($eOffer['cOfferVariant'] as $eOfferVariant) {
								$h .= $this->getOneByCatalog($eCatalog, $eOfferVariant, self::ROW_VARIANT);
							}
						$h .= '</tbody>';

					} else {

						$h .= '<tbody>';
							$h .= $this->getOneByCatalog($eCatalog, $eOffer);
						$h .= '</tbody>';

					}

				}

			$h .= '</table>';
		$h .= '</div>';

		$h .= $this->getBatch($eCatalog);

		return $h;

	}

	protected function getOneByCatalog(Catalog $eCatalog, Offer $eOffer, string $role = self::ROW_OFFER): string {

		$eProduct = $eOffer['product'];
		$uiProduct = new \product\ProductUi();

		$isFamily = ($role === self::ROW_FAMILY);
		$isVariant = ($role === self::ROW_VARIANT);

		$class = match($role) {
			self::ROW_OFFER => '',
			self::ROW_FAMILY => 'tr-title',
			self::ROW_VARIANT => 'tr-sub'
		};

		$h = '<tr class="'.$class.'">';

			if($eCatalog->canWrite()) {
				$h .= '<td class="td-checkbox">';
					if($isVariant === FALSE) {
						$h .= '<label>';
							$h .= '<input type="checkbox" name="batch[]" value="'.$eOffer['id'].'" oninput="CatalogOffer.changeSelection()"/>';
						$h .= '</label>';
					}
				$h .= '</td>';
			} else {
				$h .= '<td class="shop-product-group-readonly"></td>';
			}

			$h .= '<td class="td-vignette">';
				if($eProduct['vignette'] !== NULL) {
					$h .= \product\ProductUi::getVignette($eProduct, $isVariant ? '2rem' : '3rem');
				} else if($isVariant === FALSE and $eProduct['plant']->notEmpty()) {
					$h .= \plant\PlantUi::getVignette($eProduct['plant'], '3rem');
				}
			$h .= '</td>';

			$h .= '<td>';
				$h .= match($role) {
					self::ROW_OFFER => $uiProduct->getInfos($eProduct),
					self::ROW_FAMILY => $this->getFamilyName($eOffer),
					self::ROW_VARIANT => \product\VariantUi::getListVariantName($eProduct, includeUnit: TRUE)
				};
			$h .= '</td>';

			if($eCatalog['type'] === \shop\Date::PRO) {
				$h .= '<td class="td-min-content">';
					if($isFamily === FALSE) {
						if($eOffer['packaging'] !== NULL) {
							$h .= $eOffer->quick('packaging', s("Colis de {value}", \product\UnitUi::getValue($eOffer['packaging'], $eProduct['unit'], TRUE)));
						} else {
							$h .= $eOffer->quick('packaging', \util\TextUi::none());
						}
					}
				$h .= '</td>';
			}

			$h .= '<td class="text-end" style="white-space: nowrap">';
				$h .= $this->getPriceCell($eOffer, $role);
			$h .= '</td>';

			$h .= '<td class="shop-product-available t-highlight" id="product-available-'.$eOffer['id'].'">';
				// Le stock personnalisé se compte par format, pas par famille : la tête n'en a pas
				// à annoncer, et une cellule vide ici dit exactement cela.
				if($isFamily === FALSE) {
					$h .= $this->getAvailability($eOffer, TRUE);
				}
			$h .= '</td>';

			$h .= '<td class="offer-settings-cell">';
				$h .= '<div class="offer-settings">';
					$h .= $this->getSettings($eOffer, $eCatalog['cCustomer'], $eCatalog['cCustomerGroup'], $eCatalog['cShop'], isAttached: ($isVariant and $eOffer['variantOf']->notEmpty()), withStock: ($eCatalog['availability'] === Catalog::CUSTOM));
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="text-center">';
				$h .= $this->toggle($eOffer);
			$h .= '</td>';

			if($eOffer->canWrite()) {

				$h .= '<td class="td-min-content">';
					$h .= '<a href="/catalog/offer:update?id='.$eOffer['id'].'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a> ';
					$h .= '<a data-ajax="/catalog/offer:doDelete" class="btn btn-only-icon btn-outline-primary" data-confirm="'.($isFamily ? $this->getFamilyDeleteConfirm($eOffer) : s("Voulez-vous vraiment supprimer ce produit de ce catalogue ?")).'" post-id="'.$eOffer['id'].'">'.\Asset::icon('trash-fill').'</a>';
				$h .= '</td>';

			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ce que retirer une famille du catalogue emporte, compté sur cette famille-ci.
	 *
	 * Une phrase générale s'est révélée fausse deux fois de suite, et pour la même raison : elle
	 * décrivait par le prix un tri que `OfferLib::delete()` fait par `whereVariantOf()`. Les deux ne
	 * se recouvrent que sous un prix commun — en « prix propre à chaque variante », une sous-ligne
	 * rattachée porte son propre prix et part quand même. La ligne de tête sait ce qu'elle emporte :
	 * elle le compte plutôt que de le décrire.
	 */
	protected function getFamilyDeleteConfirm(Offer $eOffer): string {

		$eOffer->expects(['cOfferVariant']);

		$total = $eOffer['cOfferVariant']->count();

		// find() et non filter(), qui muterait la collection que la page vient de ranger.
		$kept = $eOffer['cOfferVariant']
			->find(fn($eOfferVariant) => $eOfferVariant['variantOf']->empty())
			->count();

		// Quatre cas et non deux : compter ne suffit pas, il faut borner le compte. Une phrase qui
		// ouvre par « ses variantes partiront avec » sur une famille dont aucune ne part promet
		// l'inverse de ce qui va se passer, et la ligne affiche le total juste à côté.
		if($total === 0) {
			return s("Voulez-vous vraiment retirer cette famille de ce catalogue ?");
		}

		if($kept === 0) {
			return p(
				"Voulez-vous vraiment retirer cette famille de ce catalogue ? Sa variante partira avec.",
				"Voulez-vous vraiment retirer cette famille de ce catalogue ? Ses variantes partiront avec.",
				$total
			);
		}

		if($kept === $total) {
			return p(
				"Voulez-vous vraiment retirer cette famille de ce catalogue ? Sa variante gardera sa ligne et son prix.",
				"Voulez-vous vraiment retirer cette famille de ce catalogue ? Ses {value} variantes garderont leur ligne et leur prix.",
				$kept
			);
		}

		return p(
			"Voulez-vous vraiment retirer cette famille de ce catalogue ? Ses variantes partiront avec, sauf une qui garde sa ligne et son prix.",
			"Voulez-vous vraiment retirer cette famille de ce catalogue ? Ses variantes partiront avec, sauf {value} qui gardent leur ligne et leur prix.",
			$kept
		);

	}

	/**
	 * La cellule Nom d'une ligne de tête : le nom de la famille et son compteur de variantes, qui
	 * est aussi ce qui déplie.
	 *
	 * Le compteur dit ce que le catalogue porte, pas ce que la famille compte : « 1 variante sur 3 »
	 * quand deux sœurs sont restées dehors (parti pris P4 de la planche). C'est le seul endroit de
	 * l'écran qui peut le dire.
	 */
	protected function getFamilyName(Offer $eOffer): string {

		$eProduct = $eOffer['product'];

		$atCatalog = $eOffer['cOfferVariant']->count();
		$count = ($atCatalog === $eProduct['variants']) ?
			p("{value} variante", "{value} variantes", $atCatalog) :
			p("{value} variante sur {total}", "{value} variantes sur {total}", $atCatalog, ['total' => $eProduct['variants']]);

		$h = '<div class="product-item-label">';

			$h .= '<div>';

				$h .= '<a href="'.\product\ProductUi::url($eProduct).'" class="product-item-label-name">'.encode($eProduct['name']).'</a>';

				$h .= ' <a class="btn btn-outline-primary btn-sm product-family-toggle" onclick="CatalogOfferVariant.toggleFamily(this)">';
					$h .= $count.' '.\Asset::icon('chevron-down').\Asset::icon('chevron-up');
				$h .= '</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La cellule du prix : la valeur, et le cadenas dans sa propre colonne (`DesignUi::getPadlockCell()`).
	 *
	 * Une colonne à part et non un cadenas collé à la valeur : une ligne remisée écrit trois lignes
	 * là où une autre en écrit une, et le cadenas suivait le texte au lieu de tenir sa place.
	 */
	protected function getPriceCell(Offer $eOffer, string $role, bool $canUpdate = TRUE): string {

		$value = match($role) {
			self::ROW_OFFER => $this->getPrice($eOffer, $canUpdate),
			self::ROW_FAMILY => $this->getFamilyPrice($eOffer),
			self::ROW_VARIANT => $this->getVariantPrice($eOffer)
		};

		// Le cadenas suit la valeur : une cellule vide, ou une sous-ligne qui suit sa famille, n'a
		// pas de source de prix à basculer.
		$lock = '';

		if($canUpdate and $eOffer->hasOwnPrice() and $value !== '') {

			$wording = self::getPriceSourceWording($eOffer);

			$lock = self::getPriceSourceLock($eOffer, $wording);

		}

		return \main\DesignUi::getPadlockCell($value, $lock);

	}

	/**
	 * Le prix d'une tête.
	 *
	 * Vide en « prix propre à chaque variante » : le régime du contenant gouverne le catalogue, et
	 * dans celui-là le prix n'est pas commun à la famille — la tête n'en porte aucun. Chaque sous-ligne affiche le sien, la cellule vide dit exactement cela, comme le
	 * fait déjà celle du stock personnalisé.
	 */
	protected function getFamilyPrice(Offer $eOffer): string {

		if($eOffer->hasOwnPrice() === FALSE) {
			return '';
		}

		return $this->getPrice($eOffer);

	}

	/**
	 * Le prix d'une sous-ligne.
	 *
	 * Quand sa famille tient le prix, elle le suit et l'écrit « = », le signe que la liste des
	 * produits emploie déjà pour un prix de famille : elle porte physiquement ce prix, la tête le lui
	 * recopie à chaque écriture, elle renonce seulement à l'éditer pour son compte. Sinon — détachée,
	 * ou en « prix propre à chaque variante » — c'est une ligne de catalogue comme une autre, avec le
	 * verrou de prix ordinaire.
	 */
	protected function getVariantPrice(Offer $eOffer): string {

		if($eOffer->hasOwnPrice()) {
			return $this->getPrice($eOffer);
		}

		// Elle ne détient pas son prix : soit sa famille le tient, et « = » le dit, soit elle n'en
		// porte aucun et la cellule reste vide, comme celle d'une tête sans prix commun. La troisième
		// cellule de la colonne passe donc par la même question que les deux autres.
		return $eOffer->followsFamilyPrice() ? \product\VariantUi::getSameAsFamilyValue() : '';

	}

	protected function getPrice(Offer $eOffer, bool $canUpdate = TRUE): string {

		$h = '';

		$eProduct = $eOffer['product'];
		$unit = \product\UnitUi::getBy($eProduct['unit'], short: TRUE);

		if($eOffer['priceInitial'] !== NULL) {
			$h .= new \product\PriceUi()->priceWithoutDiscount(self::getPriceDisplayed($eOffer, $eOffer['priceInitial']), unit: $unit);
			$field = 'priceDiscount';
		} else {
			$field = 'price';
		}
		$price = self::getPriceValue($eOffer, $eOffer['price'], $unit);

		if($canUpdate) {

			// La liste et le panneau lisent les mêmes textes : une confirmation qui nomme autre
			// chose que l'écran arrive au moment exact où le producteur décide.
			$wording = self::getPriceSourceWording($eOffer);

			if($eOffer['priceSource'] === Offer::OFFER) {

				$h .= $eOffer->quick($field, $price);

			} else {

				$h .= '<a data-ajax="/catalog/offer:doUpdatePriceSource" post-id="'.$eOffer['id'].'" post-price-source="'.$wording['target'].'" data-confirm="'.$wording['confirm'].'" class="util-quick">'.$price.'</a>';

			}

		} else {
			$h .= $price;
		}

		if($eOffer['price'] < 0) {
			$h .= '<div class="offer-price-info">'.\Asset::icon('info-circle').' '.s("Prix négatif").'</div>';
		}

		return $h;

	}

	public function getBatch(Catalog $eCatalog = new Catalog()): string {

		$menu = '';

		if($eCatalog->notEmpty()) {

			$menu .= '<a data-ajax-submit="/catalog/offer:doUpdateStatusCollection" post-status="'.Offer::ACTIVE.'" data-confirm="'.s("Activer ces produits ?").'" class="batch-item">';
				$menu .= \Asset::icon('toggle-on');
				$menu .= '<span>'.s("Activer").'</span>';
			$menu .= '</a>';

			$menu .= '<a data-ajax-submit="/catalog/offer:doUpdateStatusCollection" post-status="'.Offer::INACTIVE.'" data-confirm="'.s("Désactiver ces produits ?").'" class="batch-item">';
				$menu .= \Asset::icon('toggle-off');
				$menu .= '<span>'.s("Désactiver").'</span>';
			$menu .= '</a>';

		}

		$danger = '<a data-ajax-submit="/catalog/offer:doDeleteCollection" data-confirm="'.s("Confirmer la suppression de ces produits du catalogue ?").'" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-catalog', $menu, $danger, title: s("Pour les produits sélectionnés"));

	}

	protected function getSettings(Offer $eOffer, \Collection $cCustomer, \Collection $cCustomerGroup, \Collection $cShop, bool $isAttached = FALSE, bool $withStock = TRUE): string {

		$settings = [];
		$eProduct = $eOffer['product'];

		$settings[] = $isAttached ? '' : match($eOffer['promotion']) {
			Offer::BASIC => '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Mis en avant").'</span>',
			Offer::NEW => '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Nouveauté").'</span>',
			Offer::WEEK => '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Produit de la semaine").'</span>',
			Offer::MONTH => '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Produit du mois").'</span>',
			Offer::CUSTOM => '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.encode($eOffer['promotionCustom']).'</span>',
			Offer::NONE => '',
		};

		if($isAttached === FALSE and $eOffer['limitMin']) {
			$settings[] = '<span class="badge badge-primary">'.s("minimum {value}", self::getSettingsQuantity($eOffer, $eOffer['limitMin'])).'</span>';
		}

		if($isAttached === FALSE and $eOffer['limitMax']) {
			$settings[] = '<span class="badge badge-primary">'.s("maximum {value}", self::getSettingsQuantity($eOffer, $eOffer['limitMax'])).'</span>';
		}

		// Les badges de restriction ne lisent pas la liste des fiches, mais l'appel reste : il ne rend rien
		// quand aucune fiche restreinte n'existe plus, et le badge ne doit pas paraître pour elles.
		if($isAttached === FALSE and ($eOffer['limitCustomers'] or $eOffer['limitGroups'])) {

			$settings[] = new \selling\CustomerUi()->getRestrictions(
				$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eOffer['limitCustomers'])),
				$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eOffer['limitGroups'])),
				fn() => '<span class="badge badge-primary">'.\Asset::icon('people-fill').' '.(count($eOffer['limitCustomers']) + count($eOffer['limitGroups'])).'</span>'
			);

		}

		if($isAttached === FALSE and ($eOffer['excludeCustomers'] or $eOffer['excludeGroups'])) {

			$settings[] = new \selling\CustomerUi()->getRestrictions(
				$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eOffer['excludeCustomers'])),
				$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eOffer['excludeGroups'])),
				fn() => '<span class="badge badge-outline badge-primary">'.\Asset::icon('people-fill').' '.(count($eOffer['excludeCustomers']) + count($eOffer['excludeGroups'])).'</span>'
			);

		}

		if($isAttached === FALSE and $eOffer['limitShops']) {

			$settings[] = new \shop\ShopUi()->getRestrictions(
				$cShop->find(fn($eShop) => in_array($eShop['id'], $eOffer['limitShops'])),
				fn() => '<span class="badge badge-primary">'.\Asset::icon('shop').' '.count($eOffer['limitShops']).'</span>'
			);

		}

		if($isAttached === FALSE and $eOffer['excludeShops']) {

			$settings[] = new \shop\ShopUi()->getRestrictions(
				$cShop->find(fn($eShop) => in_array($eShop['id'], $eOffer['excludeShops'])),
				fn() => '<span class="badge badge-outline badge-primary">'.\Asset::icon('shop').' '.count($eOffer['excludeShops']).'</span>'
			);

		}

		if($withStock and $eProduct->acceptStock() and $eProduct['stock'] !== NULL) {
			$settings[] = '<span class="badge badge-primary">'.\Asset::icon('clock-history').' '.s("stock {value}", \product\UnitUi::getValue($eProduct['stock'], $eProduct['unit'])).'</span>';
		}

		$priceProduct = $eProduct[$eOffer['type'].'Price'];

		if(
			$eOffer['priceSource'] === Offer::OFFER and
			$eOffer['price'] !== $priceProduct
		) {

			if($priceProduct !== NULL) {
				$settings[] = '<span class="badge badge-primary">'.\Asset::icon('info-circle').' '.s("prix de base {value}", \util\TextUi::money(self::getPriceDisplayed($eOffer, $priceProduct))).'</span>';
			} else {
				$settings[] = '<span class="badge badge-primary">'.\Asset::icon('exclamation-circle').' '.match($eOffer['type']) {
					Offer::PRIVATE => s("Produit de base non vendu aux particuliers"),
					Offer::PRO => s("Produit de base non vendu aux professionnels"),
				}.'</span>';
			}

		}

		$priceSteps = self::getEffectivePriceStepsDisplayed($eOffer);

		if($priceSteps) {

			$settings[] = (count($priceSteps) === 1) ?
				\product\ProductUi::getVolumes($priceSteps, $eProduct['unit'], $eOffer['packaging']):
				'<span class="badge badge-primary">'.\Asset::icon('graph-down-arrow').' '.p("{value} palier", "{value} paliers", count($priceSteps)).'</span>';

		}

		if($isAttached === FALSE and ($eOffer['limitStartAt'] !== NULL or $eOffer['limitEndAt'] !== NULL)) {

			if($eOffer['limitStartAt'] !== NULL and $eOffer['limitEndAt'] !== NULL) {
				$period = s("du {from} au {to}", ['from' => \util\DateUi::numeric($eOffer['limitStartAt']), 'to' => \util\DateUi::numeric($eOffer['limitEndAt'])]);
			} else if($eOffer['limitStartAt'] !== NULL) {
				$period = s("dès le {value}", \util\DateUi::numeric($eOffer['limitStartAt']));
			} else {
				$period = s("jusqu'au {value}", \util\DateUi::numeric($eOffer['limitEndAt']));
			}

			$settings[] = '<span class="badge badge-primary">'.\Asset::icon('calendar-range').' '.$period.'</span>';

		}

		return implode(' ', array_filter($settings));

	}

	protected static function getSettingsQuantity(Offer $eOffer, float $value): string {

		return ($eOffer['packaging'] === NULL) ?
			\product\UnitUi::getValue($value, $eOffer['product']['unit']):
			s("{value} colis", $value);

	}

	/**
	 * `$named` faux, les restrictions se disent par leur nombre : l'écran d'une livraison collective montre aux uns les offres
	 * des autres, et une structure ne lit pas les fiches clients d'une autre.
	 */
	protected function getLimits(Offer $eOffer, \Collection $cCustomer, \Collection $cCustomerGroup, bool $excludeAt = FALSE, bool $outCatalog = FALSE, bool $named = TRUE): string {

		$limits = [];

		switch($eOffer['promotion']) {

			case Offer::BASIC :
				$limits[] = '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Mis en avant").'</span>';
				break;

			case Offer::NEW :
				$limits[] = '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Nouveauté").'</span>';
				break;

			case Offer::WEEK :
				$limits[] = '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Produit de la semaine").'</span>';
				break;

			case Offer::MONTH :
				$limits[] = '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.s("Produit du mois").'</span>';
				break;

			case Offer::CUSTOM :
				$limits[] = '<span class="badge badge-info">'.\Asset::icon('star-fill').' '.encode($eOffer['promotionCustom']).'</span>';
				break;

		}

		if($outCatalog) {
			$limits[] = '<span style="color: var(--text); font-weight: bold">'.s("Hors catalogue").'</span>';
		}

		if($eOffer['limitMin']) {

			if($eOffer['packaging'] === NULL) {
				$value = \product\UnitUi::getValue($eOffer['limitMin'], $eOffer['product']['unit']);
			} else {
				$value = s("{value} colis", $eOffer['limitMin']);
			}

			$limits[] = '<span>'.s("Minimum demandé par commande {value}", '<u>'.$value.'</u>').'</span>';
		}

		if($eOffer['limitMax']) {

			if($eOffer['packaging'] === NULL) {
				$value = \product\UnitUi::getValue($eOffer['limitMax'], $eOffer['product']['unit']);
			} else {
				$value = s("{value} colis", $eOffer['limitMax']);
			}

			$limits[] = '<span>'.s("Maximum autorisé par commande {value}", '<u>'.$value.'</u>').'</span>';
		}

		if($eOffer['limitCustomers'] or $eOffer['limitGroups']) {

			$encapsulate = fn($list) => '<span>'.s("Uniquement vendu à {value}", $list).'</span>';

			$limits[] = $named ?
				new \selling\CustomerUi()->getRestrictions(
					$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eOffer['limitCustomers'])),
					$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eOffer['limitGroups'])),
					$encapsulate
				) :
				new \selling\CustomerUi()->getRestrictionsCount($eOffer['limitCustomers'], $eOffer['limitGroups'], $encapsulate);

		}

		if($eOffer['excludeCustomers'] or $eOffer['excludeGroups']) {

			$encapsulate = fn($list) => '<span>'.s("Non vendu à {value}", $list).'</span>';

			$limits[] = $named ?
				new \selling\CustomerUi()->getRestrictions(
					$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eOffer['excludeCustomers'])),
					$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eOffer['excludeGroups'])),
					$encapsulate
				) :
				new \selling\CustomerUi()->getRestrictionsCount($eOffer['excludeCustomers'], $eOffer['excludeGroups'], $encapsulate);

		}

		if($excludeAt === FALSE) {

			if($eOffer['limitStartAt'] !== NULL and $eOffer['limitEndAt'] !== NULL) {
				$limits[] = '<span>'.s("Disponible pour les ventes livrées du {from} au {to}", [
					'from' => '<u>'.\util\DateUi::numeric($eOffer['limitStartAt']).'</u>',
					'to' => '<u>'.\util\DateUi::numeric($eOffer['limitEndAt']).'</u>',
				]).'</span>';
			} else if($eOffer['limitStartAt'] !== NULL) {
				$limits[] = '<span>'.s("Disponible à partir des ventes livrées le {value}", '<u>'.\util\DateUi::numeric($eOffer['limitStartAt']).'</u>').'</span>';
			} else if($eOffer['limitEndAt'] !== NULL) {
				$limits[] = '<span>'.s("Disponible jusqu'aux ventes livrées le {value}", '<u>'.\util\DateUi::numeric($eOffer['limitEndAt']).'</u>').'</span>';
			}

		}

		$h = '';

		if($limits) {

			$h .= '<div class="shop-product-limits">';
				$h .= implode('', $limits);
			$h .= '</div>';

		}

		return $h;

	}

	public function getAvailability(Offer $eOffer, bool $canUpdate): string {

		if(
			$eOffer['catalog']->empty() or
			$eOffer['catalog']['availability'] === Catalog::CUSTOM
		) {
			return $this->getCustomAvailability($eOffer, $canUpdate);
		} else {
			return $this->getStockAvailability($eOffer, $canUpdate);
		}

	}

	public function getStockAvailability(Offer $eOffer, bool $canUpdate): string {

		return $this->getAvailabilityTemplate($eOffer, function() use ($eOffer, $canUpdate) {

			$eProduct = $eOffer['product'];

			if($eProduct->acceptStock()) {

				$packagingNumber = NULL;

				if($eProduct['stock'] === NULL) {

					$available = '<span class="badge badge-success">'.\Asset::icon('check-circle-fill').' '.s("Illimité").'</span>';

				} else {

					if($eProduct['stock'] === 0.0) {
						$available = '<span class="badge badge-danger">'.\Asset::icon('x-circle-fill').' '.s("Rupture de stock").'</span>';
					} else {

						$color = 'neutral';

						if($eOffer['packaging'] !== NULL) {

							$packagingNumber = (int)($eProduct['stock'] / $eOffer['packaging']);

							if($packagingNumber === 0) {
								$color = 'danger';
							}

						}

						$available = '<span class="badge badge-'.$color.'">'.\Asset::icon('check-circle-fill').' '.$eProduct['stock'].' <small>'.\product\UnitUi::getSingular($eProduct['unit'], short: TRUE).'</small></span>';

					}

				}

				$h = '<a href="/product/stock:update?id='.$eProduct['id'].'" class="util-quick">'.$available.'</a>';

				if($packagingNumber !== NULL) {
					$h .= '<span class="offer-packaging-stock">'.\Asset::icon('arrow-right').' '.p("{value} colis", "{value} colis", $packagingNumber).'</span>';
				}

				return $h;

			} else {
				return '<a data-ajax="/product/stock:doEnableStock" post-id="'.$eProduct['id'].'" class="btn btn-sm btn-outline-primary">'.s("Activer le stock").'</a>';
			}

		});

	}

	public function getCustomAvailability(Offer $eOffer, bool $canUpdate): string {

		return $this->getAvailabilityTemplate($eOffer, function() use ($eOffer, $canUpdate) {

			if($eOffer['available'] === NULL) {

				$available = '<span class="badge badge-success">'.\Asset::icon('check-circle-fill').' '.s("Illimité").'</span>';

			} else {

				if($eOffer['available'] === 0.0) {
					$available = '<span class="badge badge-danger">'.\Asset::icon('x-circle-fill').' '.s("Rupture de stock").'</span>';
				} else {

					if($eOffer['packaging'] === NULL) {
						$unit = \product\UnitUi::getSingular($eOffer['product']['unit'], short: TRUE);
					} else {
						$unit = s("colis");
					}

					$available = '<span class="badge badge-neutral">'.\Asset::icon('check-circle-fill').' '.$eOffer['available'].' '.$unit.'</span>';
				}

			}

			if($canUpdate) {
				return $eOffer->quick('available', $available);
			} else {
				return $available;
			}

		});

	}

	public function getAvailabilityTemplate(Offer $eOffer, \Closure $active): string {

		$h = '';

		if($eOffer->exists()) {

			switch($eOffer['status']) {

				case Offer::ACTIVE :
					// La boutique ne propose pas un produit sans taux (`OfferLib::findAvailable()`), quel que soit son stock
					$h .= ($eOffer['product']->acceptVatRate() === FALSE) ?
						'<span class="badge badge-danger">'.\Asset::icon('x-circle-fill').' '.s("TVA à paramétrer").'</span>' :
						$active();
					break;

				case Offer::INACTIVE :
					$h .= '<span class="badge">'.\Asset::icon('x-circle-fill').' '.s("Pas en vente").'</span>';
					break;

			};

		} else {
			$h .= '<span class="badge badge-neutral">'.\Asset::icon('x-circle-fill').' '.s("Supprimé").'</span>';
		}

		return $h;

	}

	public function create(\structure\Structure $eStructure, \shop\Date|Catalog $e): \Panel {

		$e->expects(['cProduct', 'cCategory']);

		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$title = ($e instanceof \shop\Date) ?
			s("Ajouter des produits à la vente") :
			s("Ajouter des produits au catalogue");

		if($e['cProduct']->empty()) {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.s("Vous devez d'abord renseigner les produits que vous souhaitez proposer à la vente dans votre ferme !").'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlSellingProducts($eStructure).'" class="btn btn-secondary">'.s("Renseigner mes produits").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: 'panel-product-create',
				title: $title,
				body: $h
			);

		} else {

			$h = '';

			if($e instanceof \shop\Date) {
				$h .= $form->hidden('date', $e['id']);
			} else {
				$h .= $form->hidden('catalog', $e['id']);
			}

			$h .= $form->hidden('structure', $eStructure['id']);

			$h .= $form->dynamicField($e, 'productsList');

		}

		return new \Panel(
			id: 'panel-product-create',
			title: $title,
			dialogOpen: $form->openAjax('/catalog/offer:doCreateCollection', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Ajouter les produits"), ['data-waiter' => s("Ajout en cours..."), 'class' => 'btn btn-primary btn-lg'])
		);
	}

	public function update(Offer $e): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/catalog/offer:doUpdate', ['class' => 'offer-update']);

			$h .= $form->hidden('id', $e['id']);

			if($e['variantOf']->notEmpty()) {

				// Une sous-ligne rattachée ne détient aucun des réglages que sa famille tient : le
				// panneau les offrait quand même, et OfferLib::getPropertiesUpdate() les jetait ensuite
				// sans un mot — sept champs saisis pour rien. Reste ce qui lui appartient en propre.
				// Ce que la famille tient, nommé et non résumé : « les conditions de vente » incluait le
				// colisage, que la ligne détient et que ce panneau édite juste dessous.
				$h .= '<div class="util-block-info">';
					$h .= $e->followsFamilyPrice() ?
						s("Le prix, la mise en avant et les limitations de clients et de boutiques de cette variante sont ceux de sa famille dans ce catalogue.") :
						s("La mise en avant et les limitations de clients et de boutiques de cette variante sont celles de sa famille dans ce catalogue.");
				$h .= '</div>';

				// Son prix quand le régime du contenant le laisse à chaque variante : getPriceGroup()
				// pose lui-même la question par Offer::hasOwnPrice(), l'endroit unique où l'on y répond.
				$h .= $this->getPriceGroup($form, $e);

				// Le colisage ne suit pas le prix : un colis de 500 g n'est pas celui d'un 250 g, il
				// reste à la ligne même quand sa famille tient tout le reste, et
				// OfferLib::getPropertiesUpdate() le construit sans regarder le prix. Le conditionner
				// ici l'effaçait à chaque enregistrement, un champ absent du formulaire étant un champ
				// posté vide (Data.php:1795).
				if($e['type'] === Offer::PRO) {
					$h .= $form->dynamicGroups($e, ['packaging']);
				}

				// Ce qui se commande, c'est la variante : le minimum, le maximum et la période
				// bornent sa quantité et n'ont aucun sens sur une tête, qui ne se vend pas.
				$h .= '<div class="offer-update-stacks">';
					$h .= $this->getStackLimits($form, $e);
				$h .= '</div>';

			} else {

				if($e->acceptUpdateVariants()) {
					$h .= $form->dynamicGroup($e, 'variantsList');
				}

				$h .= $this->getPriceGroup($form, $e);

				// Le colisage reste visible avec le prix : « 2,70 € » ne veut rien dire replié, par colis
				// ou par pièce. Il donne son sens au prix affiché à côté, il n'est pas une limitation.
				// Une tête de famille ne vend rien : elle n'a pas de colisage à porter, et le champ
				// serait offert pour être jeté par getPropertiesUpdate().
				$h .= $form->dynamicGroups($e, match($e['type']) {
					Offer::PRO => $e->isFamily() ? ['promotion', 'promotionCustom'] : ['packaging', 'promotion', 'promotionCustom'],
					Offer::PRIVATE => ['promotion', 'promotionCustom']
				});

				// Les piles forment un groupe qui porte son propre rythme : l'écart entre deux piles
				// est une décision, et non le reliquat de la marge que `util-deck-1|2|3` réserve à
				// ses traits. Cette marge ne vaut plus que fermée, quand ils sont dessinés, sans quoi
				// le rythme du panneau dépendrait du contenu.
				$h .= '<div class="offer-update-stacks">';
					if($e->isFamily() === FALSE) {
						$h .= $this->getStackLimits($form, $e);
					}
					$h .= $this->getStackShops($form, $e);
					$h .= $this->getStackCustomers($form, $e);
				$h .= '</div>';

			}

			// Sans condition depuis que les limitations de commande sont descendues sur la variante
			// (2026-09-08) : chaque branche rend désormais au moins un champ, y compris une
			// sous-ligne privée qui suit le prix de sa famille, laquelle n'avait rien à enregistrer
			// et n'avait donc pas de bouton.
			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-product-update',
			title: s("Modifier un produit"),
			subTitle: \product\ProductUi::getPanelHeader($e['product']),
			body: $h
		);

	}

	/**
	 * Le champ `variantsList` : une case par variante de la famille, cochée quand la variante a
	 * une offre dans ce catalogue. Décocher retire la ligne, comme sa corbeille. Une variante que
	 * le catalogue ne peut pas prendre est montrée avec sa raison plutôt que cachée, et sa case ne
	 * se poste pas.
	 */
	public static function getVariantsListField(\util\FormUi $form, Offer $e): string {

		$cProductVariant = $e['cProductVariant'];

		$values = [];
		$selected = [];

		foreach($cProductVariant as $eProductVariant) {

			// La valeur d'une option scalaire est sa clé, et checkboxes() la compare en strict à la
			// sélection : des entiers des deux côtés.
			$values[$eProductVariant['id']] = (string)$eProductVariant['id'];

			if($eProductVariant['eOffer']->notEmpty()) {
				$selected[] = $eProductVariant['id'];
			}

		}

		return $form->checkboxes('variantsList[]', $values, $selected, [
			'all' => FALSE,
			'callbackCheckboxContent' => function(string $id) use($cProductVariant, $e) {

				$eProductVariant = $cProductVariant[(int)$id];

				$h = $eProductVariant->getName('html').' <span class="product-item-label-unit">'.\product\UnitUi::getSingular($eProductVariant['unit']).'</span>';

				if($eProductVariant['unofferable'] !== NULL) {
					$h .= ' <span class="util-annotation">'.match($eProductVariant['unofferable']) {
						'status' => s("Désactivée"),
						'channel' => match($e['type']) {
							Offer::PRIVATE => s("Pas vendue aux particuliers"),
							Offer::PRO => s("Pas vendue aux professionnels")
						},
						'price' => s("Sans prix")
					}.'</span>';
				}

				return $h;

			},
			'callbackCheckboxAttributes' => fn(string $id) => ($cProductVariant[(int)$id]['unofferable'] === NULL) ? [] : ['disabled' => 'disabled']
		]);

	}

	/**
	 * Le bloc Prix du panneau, quand cette ligne détient un prix.
	 *
	 * La phrase dit d'où vient le prix, elle n'explique plus le geste : c'est le cadenas qui le
	 * porte, celui-là même que la liste du catalogue emploie déjà (`getPrice()`). Une interface qui a
	 * besoin d'être expliquée n'est pas finie.
	 *
	 * Rien pour une ligne qui ne détient pas de prix : `Offer::hasOwnPrice()` est la **même** question
	 * que celle de `OfferLib::getPropertiesUpdate()`, et c'est ce qui garantit que le panneau n'offre
	 * jamais un champ que la liste de propriétés jetterait.
	 */
	protected function getPriceGroup(\util\FormUi $form, Offer $e): string {

		if($e->hasOwnPrice() === FALSE) {
			return '';
		}

		$wording = self::getPriceSourceWording($e);

		$priceField = match($e['priceSource']) {

			Offer::OFFER => $form->dynamicField($e, 'price'),

			Offer::PRODUCT => (
				($e['priceInitial'] !== NULL ? new \product\PriceUi()->priceWithoutDiscount(self::getPriceDisplayed($e, $e['priceInitial'])) : '')
				.self::getPriceValue($e, $e['price'], '')
			)

		};

		$priceField = \main\DesignUi::getPadlockLine($priceField, self::getPriceSourceLock($e, $wording));

		$h = $form->group(
			(self::p('price')->label)($e).\util\FormUi::info($wording['info']),
			$priceField
		);

		$h .= $this->getPriceDiscountGroup($form, $e);
		$h .= $this->getPriceStepsGroup($form, $e);

		return $h;

	}

	public static function getPriceSourceWording(Offer $e): array {

		$e->expects(['catalog', 'priceSource']);

		$inCatalog = $e['catalog']->notEmpty();

		return match($e['priceSource']) {

			Offer::PRODUCT => [
				'info' => s("Le prix de base du produit est utilisé."),
				'confirm' => $inCatalog ?
					s("Personnaliser le prix du produit dans ce catalogue ?") :
					s("Personnaliser le prix du produit dans cette livraison ?"),
				'target' => Offer::OFFER,
				'locked' => TRUE
			],

			Offer::OFFER => [
				'info' => $inCatalog ?
					s("Un prix est défini pour ce catalogue.") :
					s("Prix propre à cette livraison."),
				'confirm' => $inCatalog ?
					s("Utiliser le prix de base du produit dans ce catalogue ?") :
					s("Utiliser le prix de base du produit dans cette livraison ?"),
				'target' => Offer::PRODUCT,
				'locked' => FALSE
			]

		};

	}

	/**
	 * Le cadenas qui bascule la source du prix, repris tel quel de la liste du catalogue
	 * (`getPrice()`) : même route, mêmes confirmations.
	 */
	protected static function getPriceSourceLock(Offer $e, array $wording): string {

		return \main\DesignUi::getPadlock($wording['locked'], [
			'data-ajax' => '/catalog/offer:doUpdatePriceSource',
			'post-id' => $e['id'],
			'post-price-source' => $wording['target'],
			'data-confirm' => $wording['confirm']
		]);

	}

	/**
	 * Une pile repliable du panneau de l'offre.
	 *
	 * `$settings` est le nombre de réglages qu'elle offre, pas le nombre de valeurs posées :
	 * `component.css` fait dépendre l'épaisseur du contenu de la pile par `min(nombre - 1, 3)`, et
	 * une épaisseur qui bougerait quand un producteur remplit un champ cesserait d'être un repère de
	 * l'écran pour devenir un affichage de sa donnée.
	 *
	 * Une pile qui porte une valeur s'ouvre d'office : rien de réglé ne se cache, et c'est
	 * l'ouverture seule qui le dit. Aucun résumé en en-tête, il répéterait ce que la pile ouverte
	 * montre juste dessous.
	 */
	protected function getStack(string $title, bool $filled, int $settings, string $body): string {

		$layers = min($settings - 1, 3);

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' '.($filled ? 'util-deck-open' : '').'">';

			$h .= \main\DesignUi::getDeckHeadVisual('', $title, toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-content">'.$body.'</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getPriceDiscountGroup(\util\FormUi $form, Offer $e): string {

		if($e['priceSource'] !== Offer::OFFER) {
			return '';
		}

		return $form->group(
			self::p('priceDiscount')->label,
			$form->dynamicField($e, 'priceDiscount'),
			[
				'data-wrapper' => 'priceDiscount',
				'data-price-discount' => 'field',
				'data-price-discount-reference' => $e['product']['id'],
				'class' => ($e['priceInitial'] !== NULL) ? '' : 'hide'
			]
		);

	}

	protected function getPriceStepsGroup(\util\FormUi $form, Offer $e): string {

		if($e['priceSource'] !== Offer::OFFER) {
			return '';
		}

		$unit = \product\UnitUi::getSingular($e['product']['unit'], short: TRUE);

		return $form->group(
			self::p('priceSteps')->label,
			\product\ProductUi::getPriceStepsTable(
				$form,
				'priceSteps',
				$e['priceSteps'],
				'price',
				'priceDiscount',
				($e['packaging'] === NULL) ? $unit : s("colis"),
				'€ '.($e->isPriceIncluding() ? s("TTC") : $this->getTaxes($e)).' / '.$unit,
				$e->isPriceIncluding() ? $e['product']->getVatRate() : NULL
			),
			[
				'data-wrapper' => 'priceSteps',
				'data-price-steps' => 'field',
				'data-price-steps-reference' => self::getPriceStepsIdentifier($e),
				'class' => $e['priceSteps'] ? '' : 'hide'
			]
		);

	}

	/** Le bouton et le groupe qu'il commande se retrouvent par cet identifiant, et lui seul. */
	public static function getPriceStepsIdentifier(Offer $e): string {
		return $e['id'].'-offer-steps';
	}

	/** La pile qui limite la commande : la période, les quantités et le délai de préparation. */
	protected function getStackLimits(\util\FormUi $form, Offer $e): string {

		$hasPeriod = $e['catalog']->notEmpty();

		$body = '';

		if($hasPeriod) {
			$body .= $this->getLimitAtField($form, $e);
		}

		$body .= $form->dynamicGroups($e, ['limitMin', 'limitMax']);

		return $this->getStack(
			s("Limitations de commande"),
			self::hasOrderLimits($e),
			$hasPeriod ? 4 : 2,
			$body
		);

	}

	/**
	 * Cette offre pose-t-elle une limitation de commande ?
	 *
	 * C'est ce qui ouvre la pile à l'arrivée sur le panneau : un réglage posé ne se cache pas.
	 */
	public static function hasOrderLimits(Offer $e): bool {

		return (
			$e['limitStartAt'] !== NULL or
			$e['limitEndAt'] !== NULL or
			$e['limitMin'] !== NULL or
			$e['limitMax'] !== NULL
		);

	}

	/**
	 * La pile qui limite les boutiques, absente sur une structure qui n'en a qu'une.
	 *
	 * Les deux listes ne veulent rien dire là : n'autoriser que l'unique boutique ne restreint rien,
	 * et l'y interdire retire le produit du catalogue, ce qui se fait ailleurs. 866 structures sur
	 * 1 142 sont dans ce cas (2026-09-06), et toute offre de livraison l'est par construction.
	 */
	protected function getStackShops(\util\FormUi $form, Offer $e): string {

		if(
			$e['catalog']->empty() or
			($e['nShop'] ?? 0) <= 1
		) {
			return '';
		}

		return $this->getStack(
			s("Limitations sur les boutiques"),
			self::hasShopRestrictions($e),
			2,
			self::getExclusiveRule()
			.$form->group(
				self::p('limitShops')->label,
				new \shop\ShopUi()->getLimitFields($form, $e),
				['data-wrapper' => 'limitShops']
			)
			.$form->group(
				self::p('excludeShops')->label,
				new \shop\ShopUi()->getExcludeFields($form, $e),
				['data-wrapper' => 'excludeShops']
			)
		);

	}

	/** La pile qui limite la clientèle, toujours rendue. */
	protected function getStackCustomers(\util\FormUi $form, Offer $e): string {

		$body = self::getExclusiveRule();

		$body .= $form->group(
			s("Autoriser ce produit uniquement à certains clients"),
			new \selling\CustomerUi()->getLimitFields($form, $e)
		);

		$body .= $form->group(
			s("Interdire ce produit à certains clients").\util\FormUi::info(s("Nous vous recommandons d'utiliser l'interdiction avec précaution car vos clients pourraient voir qu'ils ne peuvent pas acheter ce produit s'ils consultent votre boutique sans être connecté.")),
			new \selling\CustomerUi()->getExcludeFields($form, $e)
		);

		return $this->getStack(
			s("Limitations sur les clients"),
			self::hasCustomerRestrictions($e),
			2,
			$body
		);

	}

	/**
	 * La règle métier que l'écran ne peut pas montrer, en tête de chacune des deux piles.
	 *
	 * Elle vaut pour chaque paire prise à part, et une pile se replie sans l'autre : le producteur
	 * qui n'ouvre que celle des boutiques doit la lire là.
	 */
	protected static function getExclusiveRule(): string {

		return \main\DesignUi::getCallout('info', s("Autoriser et interdire ne se combinent pas sur un même produit."));

	}

	public static function hasShopRestrictions(Offer $e): bool {

		return ($e['limitShops'] or $e['excludeShops']);

	}

	public static function hasCustomerRestrictions(Offer $e): bool {

		return (
			$e['limitCustomers'] or $e['excludeCustomers'] or
			$e['limitGroups'] or $e['excludeGroups']
		);

	}

	protected function getLimitAtField(\util\FormUi $form, Offer $e): string {

		$h = '<div class="mb-1">';
			$h .= $form->dynamicField($e, 'limitStartAt');
		$h .= '</div>';
		$h .= '<div>';
			$h .= $form->dynamicField($e, 'limitEndAt');
		$h .= '</div>';

		return $form->group(
			s("Disponible uniquement pour les ventes livrées"),
			$h,
			['data-wrapper' => 'limitStartAt limitStartEnd']
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Offer::model()->describer($property, [
			'product' => s("Produit"),
			'variantsList' => s("Variantes vendues dans ce catalogue"),
			'available' => s("Disponible à la vente"),
			'packaging' => s("Colisage"),
			'promotion' => s("Mise en avant"),
			'promotionCustom' => s("Mention personnalisée de mise en avant"),
			'price' => fn($e) => s("Prix unitaire").($e['structure']->conf()['hasVat'] ? ' <span class="util-annotation">'.($e->isPriceIncluding() ? s("TTC") : $e->getTaxes()).'</span>' : ''),
			'priceDiscount' => s("Prix remisé"),
			'date' => s("Vente"),
			'limitStartAt' => s("Proposer pour les commandes livrées à partir de"),
			'limitEndAt' => s("Proposer pour les commandes livrées jusqu'au"),
			'limitMin' => s("Quantité minimale demandée en cas de commande"),
			'limitMax' => s("Quantité maximale autorisée par commande"),
			'priceSteps' => s("Remise sur volume"),
			'limitCustomers' => s("Autoriser ce produit uniquement à certains clients"),
			'excludeCustomers' => s("Interdire ce produit à certains clients"),
			'limitShops' => s("Autoriser ce produit uniquement sur certaines boutiques"),
			'excludeShops' => s("Interdire ce produit sur certaines boutiques")
		]);

		switch($property) {

			case 'promotion' :
				$d->required = TRUE;
				$d->field = 'select';
				$d->prepend = \Asset::icon('star-fill');
				$d->labelAfter = \util\FormUi::info(s("Les produits mis en avant sont affichés en tête de leur catégorie."));
				$d->values = [
					Offer::NONE => s("Pas de mise en avant"),
					Offer::BASIC => s("Mise en avant sans mention"),
					Offer::NEW => s("Mise en avant avec mention « Nouveauté »"),
					Offer::WEEK => s("Mise en avant avec mention « Produit de la semaine »"),
					Offer::MONTH => s("Mise en avant avec mention « Produit du mois »"),
					Offer::CUSTOM => s("Mise en avant une mention personnalisée")
				];
				break;

			case 'promotionCustom' :
				$d->placeholder = s("Tapez votre texte");
				$d->attributes = ['data-limit' => Offer::model()->getPropertyRange('promotionCustom')[1]];
				break;

			case 'limitStartAt' :
				$d->prepend = s("À partir du");
				break;

			case 'limitEndAt' :
				$d->prepend = s("Jusqu'au");
				break;

			case 'limitMin' :
				$d->unit = fn(\util\FormUi $form, Offer $e) => ($e['packaging'] === NULL) ?
					\product\UnitUi::getSingular($e['product']['unit'], short: TRUE) :
					s("colis");
				$d->placeholder = s("Aucune");
				break;

			case 'limitMax' :
				$d->unit = fn(\util\FormUi $form, Offer $e) => ($e['packaging'] === NULL) ?
					\product\UnitUi::getSingular($e['product']['unit'], short: TRUE) :
					s("colis");
				$d->placeholder = s("Illimité");
				break;

			case 'limitCustomers' :
				\selling\CustomerUi::getLimitAutocomplete($d, TRUE);
				break;

			case 'excludeCustomers' :
				\selling\CustomerUi::getExcludeAutocomplete($d, TRUE);
				break;

			case 'limitShops' :
				\shop\ShopUi::getLimitAutocomplete($d);
				$d->after = \util\FormUi::info(s("Vide, ce produit va sur toutes les boutiques qui prennent ce catalogue."));
				break;

			case 'excludeShops' :
				\shop\ShopUi::getExcludeAutocomplete($d);
				break;

			case 'limitGroups' :
				\selling\CustomerGroupUi::getLimitAutocomplete($d, TRUE);
				break;

			case 'excludeGroups' :
				\selling\CustomerGroupUi::getExcludeAutocomplete($d, TRUE);
				break;

			case 'available' :
				// Le champ appelle DateManage au focus et au blur : il charge son script, quel que soit l'écran qui l'ouvre
				$d->load = fn() => \Asset::js('shop', 'manage.js');
				// Comme le colis : la tête dit de quel produit il s'agit
				$d->quickTitle = fn(Offer $e) => $e['product']->getName();
				$d->field = function(\util\FormUi $form, Offer $e) use($d) {

					$e->expects([
						'packaging',
					]);

					$step = (
						$e['type'] === Offer::PRO or
						$e['product']['unit']->isInteger()
					) ? 1 : 0.1;

					if(
						$e['type'] === Offer::PRIVATE or
						$e['packaging'] === NULL
					) {
						$unit = \product\UnitUi::getSingular($e['product']['unit'], TRUE);
					} else {
						$unit = s("colis");
					}

					return $form->inputGroup(
						$form->number($d->name, $e['available'] ?? NULL, [
							'data-product' => $e['product']['id'],
							'onfocusin' => 'DateManage.checkAvailableFocusIn(this)',
							'onfocusout' => 'DateManage.checkAvailableFocusOut(this)',
							'placeholder' => s("Illimité"),
							'data-placeholder' => s("Illimité"),
							'min' => 0,
							'max' => Offer::model()->getPropertyRange('available')[1],
							'step' => $step,
						]).
						// Sans unité, pas de cadre : il resterait vide après le champ
						($unit === '' ? '' : $form->unit($unit)),
						['data-product' => $e['product']['id']]
					);

				};
				break;

			case 'packaging' :
				$d->unit = fn(\util\FormUi $form, Offer $e) => \product\UnitUi::getSingular($e['product']['unit'], TRUE);
				$d->quickTitle = fn(Offer $e) => $e['product']->getName();
				break;

			case 'price' :
				// Le quick porte la base dans son libellé ; le formulaire complet la dit sur chacun des deux prix
				$d->quickTitle = fn(Offer $e) => $e['product']->getName();
				$d->unit = function(\util\FormUi $form, Offer $e) {
					return s('€ {unit}', [
							'unit' => (($e->isPriceIncluding() and $e->isQuick() === FALSE) ? s("TTC").' ' : '').\product\UnitUi::getBy($e['product']['unit'], short: TRUE)
						]);

				};
				$d->default = function(Offer $e) {
					return OfferUi::getPriceDefault($e, $e['priceInitial'] ?? $e['price']);
				};
				$d->attributes = fn(\util\FormUi $form, Offer $e) => OfferUi::getPriceAttributes($e) + [
					'onfocus' => 'this.select()',
				];
				// `after` est appelé hors du describer (`dynamicField()`, framework/util/ui/Form.u.php) :
				// le nom posté, `price[<produit>]` sur les écrans d'ajout, se lit sur le describer capturé
				$d->after = function(\util\FormUi $form, Offer $e) use($d) {
					$h = OfferUi::getPriceIncluding($form, $e, $d->name, $e['priceInitial'] ?? $e['price']);
					if($e->isQuick()) {
						return $h;
					}
					// ⚠️ Ce describer sert aussi les lignes neuves des écrans d'ajout de produits, qui ne
					// portent ni `id` ni `priceSource` : l'ordre des opérandes compte, `exists()` garde
					// la lecture qui suit.
					$hasPriceSteps = ($e->exists() and $e['priceSource'] === Offer::OFFER);

					return $h.\util\FormUi::getFieldAction(
						new \product\PriceUi()->getDiscountLink($e['product']['id'], hasDiscountPrice: $e['priceInitial'] !== NULL)
						.($hasPriceSteps ? \product\ProductUi::getPriceStepsLink(self::getPriceStepsIdentifier($e), (bool)$e['priceSteps']) : '')
					);
				};
				break;

			case 'priceDiscount':
				$d->quickTitle = fn(Offer $e) => $e['product']->getName();
				$d->field = function(\util\FormUi $form, Offer $eOffer) {
					return $form->number(
						$this->name,
						OfferUi::getPriceDefault($eOffer, ($eOffer['priceInitial'] ?? NULL) !== NULL ? $eOffer['price'] : NULL),
						['step' => 0.0001] + OfferUi::getPriceAttributes($eOffer),
					);
				};
				// Le champ du prix porte déjà la base, sauf dans le quick du prix remisé, qui le rend seul
				$d->after = fn(\util\FormUi $form, Offer $eOffer) => OfferUi::getPriceIncluding($form, $eOffer, $eOffer->isQuick() ? $d->name : NULL, ($eOffer['priceInitial'] ?? NULL) !== NULL ? $eOffer['price'] : NULL);
				$d->unit = fn(\util\FormUi $form, Offer $eOffer) => s("€ {unit}", ['unit' => ($eOffer->isPriceIncluding() ? s("TTC").' ' : '').\product\UnitUi::getBy($eOffer['product']['unit'], short: TRUE)]);
				$d->append = fn(\util\FormUi $form, Offer $eOffer) => '<div class="input-group-addon">'.new \product\PriceUi()->getDiscountTrashAddon($eOffer['product']['id']).'</div>';
				break;

			case 'variantsList' :
				$d->field = fn(\util\FormUi $form, Offer $e) => OfferUi::getVariantsListField($form, $e);
				$d->wrapper = 'variantsList';
				break;

		}

		return $d;

	}

}
