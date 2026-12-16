<?php
namespace selling;

/**
 * La page Paniers (chantier panier, lots B1 et B2) : une tuile par panier, puis les compositions du
 * panier choisi, que la fiche du produit montre aussi. La synthèse de l'année est l'onglet Paniers de
 * l'analyse des ventes (retour du 2026-12-05), dans `CompositionSeasonUi`.
 *
 * Maquette validée « panier-navigable » (écrans paniers, paniers-synthese et
 * leurs variantes -1 et -3).
 */
class BasketUi {

	// L'onglet Paniers de l'analyse des ventes
	const TAB = 'basket';

	public function __construct() {

		\Asset::css('selling', 'composition.css');

	}

	public static function url(\structure\Structure $eStructure, \product\Product $eProduct = new \product\Product()): string {

		$url = \structure\StructureUi::urlSellingBaskets($eStructure);

		if($eProduct->empty()) {
			return $url;
		}

		return $url.'?panier='.$eProduct['id'];

	}

	/**
	 * L'année que montre le bilan des paniers : l'année en cours à partir du 1er avril, la précédente
	 * jusqu'au 31 mars (retour du 2026-12-06). Elle ne lit que l'horloge, aucune donnée.
	 */
	public static function getAnalyzeYear(): int {
		return (\Clock::month() >= \Clock::year().'-04') ? \Clock::year() : \Clock::year() - 1;
	}

	/**
	 * L'onglet Paniers de l'analyse des ventes, sur un panier, ou sur tous les paniers quand `$eProduct`
	 * est vide.
	 */
	public static function urlAnalyze(\structure\Structure $eStructure, \product\Product $eProduct, int $year): string {
		return \structure\StructureUi::urlAnalyzeSelling($eStructure, $year, self::TAB).'?panier='.($eProduct->empty() ? 'tous' : $eProduct['id']);
	}

	/**
	 * La tête de la page, sans choix d'année : la page montre toujours l'année en cours (retour du 2026-12-06).
	 */
	public function getHeader(): string {
		return \main\DesignUi::getPageHeader(s("Paniers"));
	}

	/**
	 * Une tuile par panier, à son prix de vente seul (décidé le 2026-12-05) : la somme de ce qu'il
	 * contient se lit dans chaque composition. `$page` dit où mène la tuile : les compositions du panier
	 * sur la page Paniers (`compositions`), sa synthèse dans l'onglet Paniers de l'analyse des ventes
	 * (`self::TAB`). Dans l'analyse, une tuile de plus mène à la synthèse de tous les paniers, à partir de
	 * deux (retour du 2026-12-05) ; elle est choisie quand aucun panier ne l'est.
	 */
	public function getTiles(\structure\Structure $eStructure, \Collection $cProduct, \product\Product $eProductSelected, string $page, ?int $year = NULL): string {

		$url = fn(\product\Product $eProduct) => match($page) {
			'compositions' => self::url($eStructure, $eProduct),
			self::TAB => self::urlAnalyze($eStructure, $eProduct, $year),
		};

		$figures = [];

		foreach($cProduct as $eProduct) {

			$price = $eProduct['privatePrice'] ?? $eProduct['proPrice'];

			// Le complément sous le prix, pour que les prix restent sur une ligne commune d'une tuile à l'autre (retour du 2026-12-06)
			$figures[] = \main\DesignUi::getFigure(
				value: ($price === NULL) ? '-' : \util\TextUi::money($price),
				label: encode($eProduct['name']),
				url: $url($eProduct),
				tone: $eProduct->is($eProductSelected) ? 'selected' : '',
				labelTop: TRUE,
				more: self::getAdditional($eProduct, 'basket-tile-additional')
			);

		}

		if($page === self::TAB and $cProduct->count() >= 2) {

			$figures[] = \main\DesignUi::getFigure(
				value: s("Synthèse"),
				label: s("Tous les paniers"),
				url: $url(new \product\Product()),
				tone: $eProductSelected->empty() ? 'selected' : '',
				labelTop: TRUE
			);

		}

		return \main\DesignUi::getFigures($figures, 'mb-2', 'overflow');

	}

	/**
	 * Le complément du produit sous le nom d'un panier, sur deux lignes au plus, dans la forme de l'étal
	 * (`StallUi::getLine()`). Il s'affiche même sans homonyme (retour du 2026-12-06) : une structure qui a un panier
	 * par point de distribution les nomme pareil, et le complément dit aussi le lieu ou le jour d'un panier seul.
	 * `$class` borne sa largeur là où le bloc qui le porte prend la largeur de son contenu.
	 */
	public static function getAdditional(\product\Product $eProduct, string $class = ''): string {

		if(self::hasAdditional($eProduct) === FALSE) {
			return '';
		}

		return '<div class="util-annotation util-text-clamp util-text-clamp-2'.($class === '' ? '' : ' '.$class).'">'.encode($eProduct['additional']).'</div>';

	}

	/** Le .yml refuse un complément vide : seul NULL dit qu'il n'y en a pas. */
	public static function hasAdditional(\product\Product $eProduct): bool {
		return ($eProduct['additional'] !== NULL);
	}

	/**
	 * L'onglet Compositions : « Composer le panier », le bilan (`self::getAnalyzeYear()`) et le chemin vers sa
	 * fiche, sous la tuile du panier qui le nomme, puis les compositions de l'année en cours et à venir comme la fiche du
	 * produit les montre, par pages.
	 * Sans composition, le seul bouton de création est celui du bloc qui invite à composer.
	 */
	public function getCompositions(\product\Product $eProduct, bool $acceptCreate): string {

		$eProduct->expects(['structure', 'name', 'status', 'cSaleComposition', 'compositionsFound']);

		$h = self::getGestures($eProduct, $acceptCreate, '<a href="'.\product\ProductUi::url($eProduct).'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('basket2', s("Fiche du produit")).'</a>');

		if($eProduct['cSaleComposition']->empty()) {

			// Une composition est une vente : sans réponse sur la TVA, la structure ne peut pas en créer
			if($acceptCreate) {
				$h .= self::getEmptyComposition($eProduct, TRUE);
			} else {
				$h .= '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
				$h .= new \structure\ConfigurationUi()->updateVat($eProduct['structure'], new \Collection());
			}

		} else {
			$h .= self::getCompositionList($eProduct);
		}

		return $h;

	}

	/**
	 * La barre des gestes des compositions, la même dans Paniers et sur la fiche du produit (retours du 2026-12-05) :
	 * les créations au bord gauche, `$end` au bord droit, chaque écran y menant à l'autre, et sur un panier actif le
	 * bilan de l'année que nomme `self::getAnalyzeYear()` dans l'analyse des ventes juste avant, à qui a le droit
	 * de l'analyse (retours du 2026-12-06) :
	 * l'onglet Paniers de l'analyse ne connait que les paniers actifs. Les deux créations gardent leur mot au
	 * téléphone, où leurs icônes, les mêmes, ne les distingueraient pas. Sans composition, le seul bouton
	 * de création est celui du bloc qui invite à composer.
	 */
	public static function getGestures(\product\Product $eProduct, bool $acceptCreate, string $end): string {

		$start = '';

		// Le geste se dit par ce qu'il fait sur un panier (retour du 2026-12-06), un autre produit composé gardant son nom
		if($acceptCreate and $eProduct['cSaleComposition']->notEmpty()) {
			$start .= \main\DesignUi::getCreateButton('/selling/sale:create?structure='.$eProduct['structure']['id'].'&compositionOf='.$eProduct['id'], $eProduct->isBasket() ? s("Composer le panier") : s("Nouvelle composition"));
		}

		// La vente d'un panier ne propose que lui (retour du 2026-12-05) ; un autre produit composé ouvre la vente de tout le catalogue
		if(
			$eProduct['status'] === \product\Product::ACTIVE and
			new Sale(['structure' => $eProduct['structure']])->assertCreate()
		) {
			$start .= '<a href="/selling/sale:createCollection?structure='.$eProduct['structure']['id'].($eProduct->isBasket() ? '&basket='.$eProduct['id'] : '').'" class="btn btn-outline-secondary">'.\main\DesignUi::getActionLabel('plus-circle', s("Nouvelle vente")).'</a>';
		}

		if(
			$eProduct->isBasket() and
			$eProduct['status'] === \product\Product::ACTIVE and
			$eProduct['structure']->canAnalyzeCommercialisation()
		) {
			$end = '<a href="'.self::urlAnalyze($eProduct['structure'], $eProduct, self::getAnalyzeYear()).'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('bar-chart', s("Bilan")).'</a>'.$end;
		}

		if($start === '' and $end === '') {
			return '';
		}

		return '<div class="mb-2">'.\main\DesignUi::getGesturesBar($end, start: $start).'</div>';

	}

	public static function getEmptyComposition(\product\Product $eProduct, bool $acceptCreate): string {

		$h = '<div class="util-block-info">';
			$h .= '<h4>'.s("Composez votre produit").'</h4>';
			$h .= '<p>'.s("Vous n'avez pas encore indiqué la composition de votre produit {value}.", '<u>'.encode($eProduct['name']).'</u>').'</p>';
			if($acceptCreate) {
				// Le même geste que celui de la barre, qui le nomme ainsi sur un panier (`getGestures()`)
				$h .= '<a href="/selling/sale:create?structure='.$eProduct['structure']['id'].'&compositionOf='.$eProduct['id'].'" class="btn btn-secondary">'.($eProduct->isBasket() ? s("Composer le panier") : s("Ajouter la composition du moment")).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les compositions, de la plus récente à la plus ancienne. Celle qui sera livrée à la prochaine
	 * livraison mène au total à récolter de ce jour-là.
	 */
	public static function getCompositionList(\product\Product $eProduct): string {

		$eProduct->expects(['cSaleComposition', 'compositionsPage', 'compositionsFound', 'nextDelivery', 'eSaleDelivered']);

		// Les tableaux des compositions partagent leurs colonnes, pour se comparer de l'un à l'autre
		$h = '<div class="composition-list">';

			foreach($eProduct['cSaleComposition'] as $eSale) {

				$h .= self::getComposition($eProduct, $eSale);

			}

		$h .= '</div>';

		$h .= \util\TextUi::pagination($eProduct['compositionsPage'], $eProduct['compositionsFound'] / BasketLib::COMPOSITIONS);

		return $h;

	}

	public static function getComposition(\product\Product $eProduct, Sale $eSale): string {

		// La prochaine livraison se lit dans le pied de la composition, et son total à récolter dans ses gestes (retour du 2026-12-05)
		$harvest = $eSale->is($eProduct['eSaleDelivered']) ? $eProduct['nextDelivery']['date'] : NULL;

		return new ItemUi()->getBySale($eSale, $eSale['cItem'], compositionHarvest: $harvest, compositionFold: TRUE);

	}

}
?>
