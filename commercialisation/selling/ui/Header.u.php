<?php
namespace selling;

class HeaderUi {


	/**
	 * @param string $search La recherche de la liste (`SaleUi::getSalesOmnibox()`, `SaleUi::getPurchasesOmnibox()`), que
	 *                       seules les vues des ventes et des achats portent.
	 */
	public static function getSales(\structure\Structure $eStructure, string $selectedView, string $search = ''): string {

		$categories = self::getSalesCategories($eStructure);

		$title = match($selectedView) {
			\structure\Member::SALE, \structure\Member::SALE_PRO, \structure\Member::SALE_PRIVATE => $categories[\structure\Member::SALE],
			\structure\Member::PURCHASE => s("Achats aux professionnels"),
			\structure\Member::LABEL, \structure\Member::ARCHIVES => $categories[$selectedView]
		};

		$state = match($selectedView) {
			\structure\Member::SALE_PRO, \structure\Member::SALE_PRIVATE => $categories[$selectedView],
			\structure\Member::SALE, \structure\Member::PURCHASE, \structure\Member::LABEL, \structure\Member::ARCHIVES => ''
		};

		$tools = '';
		$create = '';

		switch($selectedView) {

			case \structure\Member::SALE :
			case \structure\Member::SALE_PRIVATE :
			case \structure\Member::SALE_PRO :
				if(new \selling\Sale(['structure' => $eStructure])->assertCreate()) {
					// L'import garde sa place dans l'en-tête même là où le « + » le propose aussi (`SaleIntentionLib::getAttach()`) :
					// un geste de la page ne disparaît pas selon ce qu'offre un autre point d'entrée (décidé le 2026-11-14).
					$tools = self::getSalesImport($eStructure);
					$create = \main\DesignUi::getCreateButton('/selling/sale:createCollection?structure='.$eStructure['id'].'&view='.$selectedView, s("Nouvelle vente"));
				}
				break;

			case \structure\Member::PURCHASE :
				if(new \selling\Sale(['structure' => $eStructure])->assertCreate()) {
					$create = \main\DesignUi::getCreateButton('/selling/sale:create?structure='.$eStructure['id'].'&purchase=1', s("Nouvel achat"));
				}
				break;

			case \structure\Member::ARCHIVES :
				if(new \selling\Archive(['structure' => $eStructure])->assertCreate()) {
					$create = \main\DesignUi::getCreateButton('/selling/archives:create?structure='.$eStructure['id'], s("Nouvelle archive"));
				}
				break;

		}

		return \main\DesignUi::getPageHeader(
			$title,
			state: $state,
			tools: $tools,
			create: $create,
			search: $search,
			pages: new \main\DesignUi()->getPagesFromCategories($categories, fn(string $view) => \structure\StructureUi::urlSellingSales($eStructure, $view), $selectedView, html: TRUE)
		);

	}

	// L'import d'une vente faite ailleurs, ou pour qui n'a pas l'offre la page des ventes à importer, qui montre ce qu'il
	// ferait, sans ami de l'offre à côté du cachet (décidé le 2026-11-16).
	protected static function getSalesImport(\structure\Structure $eStructure): string {

		$label = \main\DesignUi::getGestureLabel('file-earmark-plus', s("Importer").' '.\structure\FeatureUi::getBetaStamp());

		if(new \external\Document()->assertCreate()) {
			return '<a href="'.\external\DocumentUi::route('/external/document:create').'" class="btn btn-outline-secondary">'.$label.'</a>';
		} else if(\external\ExternalSetting::isEnabled($eStructure)) {
			return '<a href="'.\external\DocumentUi::urlWaiting($eStructure).'" class="btn btn-outline-secondary">'.$label.'</a>';
		} else {
			return '';
		}

	}

	/**
	 * @param string $search La recherche des marchés (`SaleUi::getMarketOmnibox()`).
	 */
	public static function getMarket(\structure\Structure $eStructure, string $search = ''): string {

		return \main\DesignUi::getPageHeader(
			s("Caisse enregistreuse"),
			search: $search,
			create: \main\DesignUi::getCreateButton('/selling/customer:createCollective?structure='.$eStructure['id'], s("Nouveau point de vente"))
		);

	}

	protected static function getSalesCategories(\structure\Structure $eStructure): array {

		$categories = [
			\structure\Member::SALE => s("Ventes"),
			\structure\Member::SALE_PRO => '<span class="badge badge-pro">'.s("Professionnels").'</span>',
			\structure\Member::SALE_PRIVATE => '<span class="badge badge-private">'.s("Particuliers").'</span>',
		];

		if($eStructure->conf(\structure\Feature::class)['hasPurchases']) {

			$categories = array_merge($categories, [
				NULL,
				\structure\Member::PURCHASE => '<span>'.s("Achats aux {value}", '<span class="badge badge-pro">'.s("professionnels").'</span>').'</span>'
			]);

		}

		$categories = array_merge($categories, [
			NULL,
			\structure\Member::LABEL => s("Étiquettes de colisage")
		]);

		if(
			$eStructure->conf(\structure\Feature::class)['hasSales'] and
			$eStructure->canManage()
		) {
			$categories[\structure\Member::ARCHIVES] = s("Archivage des données de vente");
		}

		return $categories;

	}


	/**
	 * @param string $search La recherche de la liste (`CustomerUi::getOmnibox()`), que seules les vues des clients portent.
	 * @param ?string $category La catégorie de la tuile choisie (`CustomerUi::getFigures()`), dont « Nouveau client » reprend le type.
	 */
	public static function getCustomers(\structure\Structure $eStructure, string $selectedView, string $search = '', ?string $category = NULL): string {

		$title = match($selectedView) {
			\structure\Member::CUSTOMER => s("Clients"),
			\structure\Member::WALLET => s("Cagnottes des clients"),
			\structure\Member::GROUP => s("Groupes de clients")
		};

		// Les cagnottes et les groupes s'ouvrent par les actions complémentaires de la liste : leur tête ramène à elle par
		// la flèche de retour, comme l'intégration d'une boutique, ouverte de la roue de la boutique, ramène à elle
		// (`shop/view/index.v.php`).
		$back = match($selectedView) {
			\structure\Member::CUSTOMER => '',
			\structure\Member::WALLET, \structure\Member::GROUP => \structure\StructureUi::urlSellingCustomersAll($eStructure)
		};

		$canCreate = new \selling\Customer(['structure' => $eStructure])->canCreate();

		$tools = '';
		$create = '';
		$settings = '';

		switch($selectedView) {

			case \structure\Member::CUSTOMER :

				if($canCreate) {

					// Un point de vente se crée comme un particulier, dont il est une destination.
					$type = match($category) {
						\selling\Customer::PRO => '&type='.\selling\Customer::PRO,
						\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE => '&type='.\selling\Customer::PRIVATE,
						NULL => ''
					};

					$create = \main\DesignUi::getCreateButton('/selling/customer:create?structure='.$eStructure['id'].$type, s("Nouveau client"));

				}

				$settings = self::getCustomersSettings($eStructure);
				break;

			case \structure\Member::GROUP :
				if(new \selling\CustomerGroup(['structure' => $eStructure])->assertCreate()) {
					$create = \main\DesignUi::getCreateButton('/selling/customerGroup:create?structure='.$eStructure['id'], s("Nouveau groupe"));
				}
				break;

			case \structure\Member::WALLET :
				// Sans cagnotte ouverte, l'affiche de la page porte seule le geste d'en activer une.
				if($eStructure->conf(\structure\Feature::class)['hasWallet']) {
					$uiWallet = new \payment\WalletUi();
					$tools = $uiWallet->getTools();
					$create = $uiWallet->getCreate($eStructure);
					$settings = $uiWallet->getSettings($eStructure);
				}
				break;

		}

		return \main\DesignUi::getPageHeader(
			$title,
			back: $back,
			tools: $tools,
			create: $create,
			search: $search,
			settings: $settings
		);

	}

	/**
	 * Les actions complémentaires de la page : les pages des groupes et des cagnottes, qui ne s'ouvrent qu'à qui gère la
	 * structure (`customerGroup:manage`, `payment/page/index.p.php`). Une structure qui a les cagnottes au menu
	 * Commercialisation les ouvre de là.
	 */
	protected static function getCustomersSettings(\structure\Structure $eStructure): string {

		$items = '';

		if($eStructure->canManage()) {

			$items .= '<a href="'.\structure\StructureUi::urlSellingCustomers($eStructure, \structure\Member::GROUP).'" class="dropdown-item">'.s("Groupes de clients").'</a>';

			if($eStructure->conf(\structure\Feature::class)['wallet'] === FALSE) {
				$items .= '<a href="'.\structure\StructureUi::urlSellingCustomers($eStructure, \structure\Member::WALLET).'" class="dropdown-item">'.s("Cagnottes des clients").'</a>';
			}

		}

		return ($items === '') ? '' : \main\DesignUi::getMoreActions($items);

	}

	/**
	 * `$eProductBasket` : sur l'onglet Paniers, le panier ouvert, que le choix de l'année garde, ou vide pour tous les
	 * paniers.
	 */
	public static function getAnalyze(\structure\Structure $eStructure, array $years, int $selectedYear, ?int $selectedMonth, ?string $selectedWeek, string $selectedView, \product\Product $eProductBasket = new \product\Product()): string {

		$tools = '';

		// Les paniers se synthétisent sur l'année : ni recherche ni choix de mois ou de semaine
		$isBasket = ($selectedView === BasketUi::TAB);

		if($selectedView !== \structure\Member::SHOP and $isBasket === FALSE) {
			$tools .= '<a '.attr('onclick', 'Lime.Search.toggle("#analyze-selling-search-'.LIME_TIME.'")').' class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('search').'</a>';
		}

		if($selectedView !== \structure\Member::PERIOD and $isBasket === FALSE) {

			$tools .= ' <a class="dropdown-toggle btn btn-outline-secondary" data-dropdown="bottom-end">'.\Asset::icon('calendar3').'</a>';
			$tools .= '<div class="dropdown-list dropdown-list-minimalist">';
				$tools .= \util\FormUi::weekSelector(
					$selectedYear,
					\util\HttpUi::setArgument(LIME_REQUEST, 'week', '__CURRENT__'),
					\util\HttpUi::setArgument(LIME_REQUEST, 'month', '__CURRENT__'),
					defaultWeek: $selectedWeek,
					showYear: FALSE
				);
			$tools .= '</div>';

		}

		return \main\DesignUi::getPageHeader(
			s("Analyse des ventes"),
			season: new \work\AnalyzeUi()->getYear($years, $selectedYear, $selectedMonth, $selectedWeek, fn($year) => $isBasket ? BasketUi::urlAnalyze($eStructure, $eProductBasket, $year) : \structure\StructureUi::urlAnalyzeSelling($eStructure, $year, $selectedView)),
			tools: $tools
		);

	}

	public static function getAnalyzeTabs(\structure\Structure $eStructure, int $selectedYear, string $selectedView): string {

		return self::getTabs(self::getAnalyzeCategories($eStructure), fn(string $view) => \structure\StructureUi::urlAnalyzeSelling($eStructure, $selectedYear, $view), $selectedView);

	}

	protected static function getAnalyzeCategories(\structure\Structure $eStructure): array {

		$categories = [
			\structure\Member::ITEM => s("Produits"),
			\structure\Member::CUSTOMER => s("Clients"),
		];

		if($eStructure->conf(\structure\Feature::class)['hasBaskets']) {
			$categories[BasketUi::TAB] = s("Paniers");
		}

		$categories += [
			\structure\Member::SHOP => s("Boutiques en ligne"),
			\structure\Member::PERIOD => s("Saisonnalité des ventes")
		];

		if($eStructure->canPersonalData() === FALSE) {
			unset($categories[\structure\Member::CUSTOMER]);
			unset($categories[\structure\Member::SHOP]);
		}

		return $categories;

	}

	protected static function splitCategories(array $categories): array {

		$tabs = [];
		$pages = [];
		$after = FALSE;

		foreach($categories as $key => $value) {

			if($after) {
				$pages[$key] = $value;
			} else if($value === NULL) {
				$after = TRUE;
			} else {
				$tabs[$key] = $value;
			}

		}

		return [$tabs, $pages];

	}

	protected static function getTabs(array $categories, \Closure $url, string $selectedView, array $counts = []): string {

		[$tabs] = self::splitCategories($categories);

		if(array_key_exists($selectedView, $tabs) === FALSE) {
			return '';
		}

		$h = '';

		foreach($tabs as $key => $value) {

			$h .= '<a href="'.$url($key).'" class="tab-item '.($key === $selectedView ? 'selected' : '').'">';
				$h .= '<span class="tab-item-name">'.$value.'</span>';
				if($counts !== []) {
					$h .= ' '.\main\DesignUi::getCounter($counts[$key], 'solid');
				}
			$h .= '</a>';

		}

		return \main\DesignUi::getPageTabs($h, fold: TRUE);

	}

}
?>
