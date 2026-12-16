<?php
namespace selling;

/**
 * L'étal : les produits d'une vente en tableau, une ligne par produit qu'on touche, et le bon de la vente à côté.
 *
 * Il poste les champs de la liste qu'il remplace (`ItemUi::getCreateByCategoryField()`) : les champs cachés de
 * `ItemUi::getCreateHidden()`, et la quantité, le prix unitaire, le colisage et le montant rendus par les mêmes
 * describers que `ItemUi::getCreateFields()`. Un produit jamais touché garde sa ligne du bon dans son gabarit, dont le
 * contenu n'appartient à aucun formulaire ; `SellingStall.add()` la recopie dans le bon. Le serveur ne voit donc aucune
 * différence, `ItemLib::buildFromInput()` reste la seule porte.
 *
 * Le bon est un seul nœud à toutes les largeurs, une feuille ouverte et fermée par le bouton du pied du panneau : sous
 * 992 px, entre la tête et le pied du panneau ; à partir de 992 px, une seconde fenêtre posée à droite du panneau
 * (util-sheet-beside-lg-up).
 */
class StallUi {

	protected KeypadUi $keypad;

	/**
	 * Les formes de ligne du bon que les cartes de l'étal ont rendues, par signature : leur rang et leur gabarit
	 * (`getRowPatch()`).
	 *
	 * @var array<string, array{0: int, 1: \Dom\Element, 2: array<int, array<string, bool>>, 3: array<int, array{0: array<string, string>, 1: array<int, string>}>}>
	 */
	protected array $rowShapes = [];

	public function __construct() {

		\Asset::css('selling', 'item.css');
		// Le pavé avant l'étal : sa feuille et son script le prolongent
		$this->keypad = new KeypadUi();
		\Asset::css('selling', 'stall.css');
		\Asset::js('selling', 'stall.js');

	}

	/**
	 * Les ventes, les achats et les compositions prennent l'étal, à la création comme ensuite. La caisse (profil MARKET) le
	 * prend aussi, à sa création comme à l'ajout de produits, et l'étal y compose sa gamme (`isRange()`). Une vente de la
	 * caisse se saisit dans la caisse, le catalogue garde sa liste.
	 */
	public static function accept(Sale $eSale): bool {

		$eSale->expects(['profile']);

		return (
			$eSale->isSale() or
			$eSale->isPurchase() or
			$eSale->isComposition() or
			$eSale->isMarket()
		);

	}

	/**
	 * La caisse choisit les produits qu'elle proposera, chacun à son prix, et rarement une quantité prévue, que ses ventes
	 * remplacent (`MarketLib::updateSaleMarket()`) : toucher une ligne la retient sans quantité, un bouton ouvre son pavé,
	 * et rien n'a de montant.
	 */
	protected static function isRange(Sale $eSale): bool {
		return $eSale->isMarket();
	}

	/**
	 * Un panneau qui porte l'étal prend la largeur d'une fiche : au bureau, le bon s'ouvre dans une seconde fenêtre à sa
	 * droite (`getTicket()`), et la paire tient côte à côte.
	 */
	public static function getPanelWidth(Sale $eSale): string {
		return self::accept($eSale) ? \Panel::RECORD : \Panel::LARGE;
	}

	public function get(\util\FormUi $form, Sale $eSale): string {

		$eSale->expects(['cProduct', 'cCategory', 'cCatalogSearch']);

		$cProduct = $eSale['cProduct'];

		$h = '<div id="stall" class="stall" onrender="SellingStall.init(this)" '.$this->getLabels($eSale).(self::isRange($eSale) ? ' data-range="1"' : '').'>';

			// Un seul produit à proposer, comme le panier d'une vente ouverte depuis la page Paniers, ne se cherche pas (retour du 2026-12-05)
			if($cProduct->count() > 1) {
				$h .= $this->getTools($eSale, $cProduct);
			}

			$h .= $this->getCards($form, $eSale, $cProduct);
			$h .= $this->getRowTemplates();
			$h .= '<div class="util-empty hide" id="stall-empty">'.s("Aucun produit ne correspond à votre recherche").'</div>';

			$h .= $this->getTicket($form, $eSale, $cProduct);
			$h .= $this->getKeypadSheet();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pied du panneau : le bouton d'envoi, puis à sa droite le total du bon, qui ouvre et ferme sa feuille.
	 */
	public static function getSubmit(Sale $eSale, \util\FormUi $form, string $submitText, ?string $waiter = NULL): string {

		$h = '<div class="stall-submit">';
			$h .= $form->submit($submitText, ['class' => 'btn btn-primary btn-lg'] + ($waiter !== NULL ? ['data-waiter' => $waiter] : []));
			$h .= self::getTicketOpener($eSale, self::isRange($eSale) === FALSE);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste qui ouvre et ferme la feuille du bon, dans le pied du panneau, porte le titre du bon, son total et son
	 * nombre d'articles. Le pied d'une composition (`CompositionUi::getSubmit()`) montre déjà la valeur sur sa jauge, et
	 * n'y reprend que le nombre d'articles, sans titre (retour du 2026-12-06).
	 */
	public static function getTicketOpener(Sale $eSale, bool $withAmount): string {

		// Le libellé tient dans un seul nœud : le bouton écarterait d'un gap le titre, le montant, les points et le nombre
		// d'articles. Le pied se rend après l'étal : il relit le bon, qui peut déjà porter une ligne, comme le panier d'une
		// vente ouverte depuis la page Paniers (retour du 2026-12-05)
		$h = '<a class="btn btn-outline-primary btn-lg stall-submit-ticket" onclick="SellingStall.toggleTicket()" onrender="SellingStall.refresh()">';
			$h .= '<span>';
				if($eSale->isComposition() === FALSE) {
					$h .= self::getTicketTitle($eSale).' · ';
				}
				if($withAmount) {
					$h .= '<b class="stall-amount">'.self::getAmount($eSale, 0.0).'</b> · ';
				}
				$h .= '<span class="stall-articles">'.(self::isRange($eSale) ? p("{value} produit", "{value} produits", 0) : p("{value} article", "{value} articles", 0)).'</span>';
			$h .= '</span>';
		$h .= '</a>';

		return $h;

	}

	protected static function getTicketTitle(Sale $eSale): string {

		return match($eSale['profile']) {
			Sale::COMPOSITION => s("La composition"),
			Sale::PURCHASE => s("L'achat"),
			Sale::MARKET => s("Gamme"),
			default => s("Panier"),
		};

	}

	protected static function getAmount(Sale $eSale, float $amount): string {
		return trim(\util\TextUi::money($amount).' '.$eSale->getTaxes());
	}

	/**
	 * Les textes que le script compose, au singulier et au pluriel.
	 */
	protected function getLabels(Sale $eSale): string {

		$h = attr('data-taxes', $eSale->getTaxes());
		$h .= ' '.attr('data-label-article', s("{value} article", ['value' => '{value}']));
		$h .= ' '.attr('data-label-articles', s("{value} articles", ['value' => '{value}']));
		$h .= ' '.attr('data-label-product', s("{value} produit", ['value' => '{value}']));
		$h .= ' '.attr('data-label-products', s("{value} produits", ['value' => '{value}']));
		$h .= ' '.attr('data-label-packaging', s("{number} colis de {packaging}", ['number' => '{number}', 'packaging' => '{packaging}']));
		$h .= ' '.attr('data-label-detail', s("{number} à {price}", ['number' => '{number}', 'price' => '{price}']));
		$h .= ' '.attr('data-label-colis', s("{value} colis", ['value' => '{value}']));
		$h .= ' '.attr('data-label-discount', s("Prix remisé"));
		$h .= ' '.attr('data-label-range', s("{min} à {max}", ['min' => '{min}', 'max' => '{max}']));

		return $h;

	}

	/**
	 * La recherche de l'étal : une omnibox en mode local, dont la liste porte les filtres et où chaque filtre choisi
	 * devient un jeton. Elle ne poste rien, `SellingStall.search()` filtre les cartes d'après le mot tapé et les jetons,
	 * recompte les catégories et écrit le nombre de produits en vue au bout du champ.
	 */
	protected function getTools(Sale $eSale, \Collection $cProduct): string {

		// Ce qui la porte reste collé au téléphone (stall.css)
		return '<div class="stall-tools">'.\main\OmniboxUi::get(
			suggestions: $this->getSuggestions($eSale, $cProduct),
			tokens: $this->getTokens($eSale),
			placeholder: s("Chercher un produit"),
			count: p("{value} produit", "{value} produits", $cProduct->count()),
			id: 'stall-search',
			class: 'util-omnibox-md',
			singleByGroup: TRUE,
			fullscreen: FALSE,
			chips: [s("Vendus récemment")],
			// Dès que l'écran en a la place, le titre de chaque famille dans une colonne à gauche de ses filtres, comme la
			// recherche des factures, sur une liste plus large que le champ (stall.css)
			familyAside: TRUE
		).'</div>';

	}

	/**
	 * Les filtres de la liste, par famille. Une famille porte un seul jeton (`singleByGroup`) : la composition et les
	 * périodes de vente s'excluent dans « Vendus récemment », comme deux catégories ou deux catalogues. Chaque valeur
	 * dit son genre devant elle, que `SellingStall.getFilters()` lit sur le jeton posé. Le seul filtre posé d'office
	 * est le catalogue d'où part une composition (`getTokens()`).
	 */
	protected function getSuggestions(Sale $eSale, \Collection $cProduct): array {

		$suggestions = [];

		$sold = s("Vendus récemment");

		$composed = self::getComposedSuggestion($eSale, $cProduct);

		if($composed !== NULL) {
			$suggestions[] = $composed;
		}

		if($cProduct->match(fn($eProduct) => $eProduct['soldDays'] !== NULL)) {
			foreach(SellingSetting::SOLD_DAYS as $days) {
				$suggestions[] = ['group' => $sold, 'label' => s("Vendus ces {value} jours", $days), 'value' => 'sold:'.$days];
			}
		}

		$categories = $this->getCategories($eSale, $cProduct);

		// Une seule catégorie ne filtrerait rien. Le nombre de produits de chacune est son détail, que le script recompte
		// sous les autres filtres
		if(count($categories) > 1) {

			$ccProduct = $cProduct->reindex(['category']);

			foreach($categories as $category => $name) {
				$suggestions[] = [
					'group' => s("Catégorie"),
					'label' => $name ?? s("Non catégorisé"),
					'value' => 'category:'.$category,
					'detail' => (string)$ccProduct[$category === 'empty' ? '' : $category]->count()
				];
			}

		}

		// Le jeton d'un catalogue dit qu'il en est un : son nom seul se lirait comme celui d'une catégorie
		foreach($eSale['cCatalogSearch'] as $eCatalog) {
			$suggestions[] = [
				'group' => s("Catalogue"),
				'label' => $eCatalog['name'],
				'value' => 'catalog:'.$eCatalog['id'],
				'token' => s("Catalogue {value}", $eCatalog['name'])
			];
		}

		return $suggestions;

	}

	/**
	 * Le jeton posé d'office : celui du catalogue que porte une composition (`CompositionLib::getSearchCatalog()`,
	 * `getCatalogBySale()`), dont `SellingStall.init()` applique les prix. Une vente n'en porte pas.
	 */
	protected function getTokens(Sale $eSale): array {

		if($eSale->isComposition() === FALSE) {
			return [];
		}

		$eCatalog = $eSale['eCatalog'];

		if($eCatalog->empty()) {
			return [];
		}

		return [[
			'group' => s("Catalogue"),
			'label' => s("Catalogue {value}", $eCatalog['name']),
			'value' => 'catalog:'.$eCatalog['id']
		]];

	}

	/**
	 * Les catégories qui ont un produit, dans l'ordre de leurs positions, « Non catégorisé » en tête sous la clé `empty`.
	 */
	protected function getCategories(Sale $eSale, \Collection $cProduct): array {

		$ccProduct = $cProduct->reindex(['category']);

		$categories = [];

		if($ccProduct->offsetExists('')) {
			$categories['empty'] = NULL;
		}

		foreach($eSale['cCategory'] as $eCategory) {
			if($ccProduct->offsetExists($eCategory['id'])) {
				$categories[$eCategory['id']] = $eCategory['name'];
			}
		}

		return $categories;

	}

	protected function getCards(\util\FormUi $form, Sale $eSale, \Collection $cProduct): string {

		$ccProduct = $cProduct->reindex(['category']);
		$categories = $this->getCategories($eSale, $cProduct);
		$homonyms = $this->getHomonyms($cProduct);

		$h = '';

		// Sous le jeton des dernières compositions, les lignes quittent leur catégorie pour un seul tableau
		if($cProduct->match(fn($eProduct) => self::isComposed($eSale, $eProduct))) {
			$h .= '<div class="stall-category hide" id="stall-composed">'.$this->getLinesTable($eSale, '').'</div>';
		}

		foreach($categories as $category => $name) {

			$h .= '<div class="stall-category" data-category="'.$category.'">';

				if($name !== NULL and count($categories) > 1) {
					$h .= '<h4>'.encode($name).'</h4>';
				}

				$lines = '';
				foreach($ccProduct[$category === 'empty' ? '' : $category] as $eProduct) {
					$lines .= $this->getLine($form, $eSale, $eProduct, in_array($eProduct->getName(withPrincipal: TRUE), $homonyms, TRUE));
				}

				$h .= $this->getLinesTable($eSale, $lines);

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les noms que portent deux produits au moins : leurs lignes disent leur complément et leur référence, sans quoi rien ne
	 * les départage.
	 */
	protected function getHomonyms(\Collection $cProduct): array {

		$names = array_count_values($cProduct->makeArray(fn($eProduct) => $eProduct->getName(withPrincipal: TRUE)));

		return array_keys(array_filter($names, fn(int $count) => $count > 1));

	}

	/**
	 * L'espèce du produit entre dans l'une des dernières compositions du même panier, celles des cases de retour
	 * (`CompositionLib::getReturns()`).
	 */
	protected static function isComposed(Sale $eSale, \product\Product $eProduct): bool {
		return (self::countReturns($eSale, $eProduct) > 0);
	}

	/**
	 * Le nombre de ces compositions où l'espèce, ou le produit sans espèce, entre : le jeton range ses cartes du plus au moins composé
	 * (`SellingStall.arrange()`).
	 */
	public static function countReturns(Sale $eSale, \product\Product $eProduct): int {

		if(
			$eSale->isComposition() and
			array_key_exists($eProduct['id'], $eSale['compositionReturns'])
		) {
			return count(array_filter($eSale['compositionReturns'][$eProduct['id']]['in']));
		}

		return 0;

	}

	/**
	 * Le filtre des produits des dernières compositions, que l'étal propose tant qu'un produit y entre. Une autre date
	 * de composition le refait (`SellingStall.setComposed()`).
	 */
	public static function getComposedSuggestion(Sale $eSale, \Collection $cProduct): ?array {

		if($cProduct->match(fn($eProduct) => self::isComposed($eSale, $eProduct)) === FALSE) {
			return NULL;
		}

		return ['group' => s("Vendus récemment"), 'label' => self::getComposedLabel($eSale), 'value' => 'composed'];

	}

	/**
	 * Le jeton dit combien de compositions les cases de retour comptent : cinq au plus
	 * (`SellingSetting::COMPOSITION_RETURNS`), moins pour un panier encore peu composé.
	 */
	protected static function getComposedLabel(Sale $eSale): string {

		$compositions = count(first($eSale['compositionReturns'])['in']);

		return p("Dans la dernière composition", "Dans les {value} dernières compositions", $compositions);

	}

	/**
	 * Le tableau d'une catégorie, une ligne par produit, qui se lit au téléphone en un bloc de rangs filetés
	 * (util-table-stack-compact, util-list-cards). Le colisage n'a sa colonne que dans une vente aux professionnels.
	 */
	protected function getLinesTable(Sale $eSale, string $lines): string {

		$packaging = ($eSale['type'] === Sale::PRO);
		// Les cases de retour ont leur colonne, après le prix (retour du 2026-12-05)
		$returns = ($eSale->isComposition() and $eSale['compositionReturns'] !== []);

		// Un filet entre deux lignes et le fond du survol, demandés en recette (« il manque le border-bottom sur chaque ligne
		// + le hover ») : util-table-bordered, la grille qu'on remplit, et util-table-hover ; util-table-sticky garde la tête
		// de la grille sous l'en-tête du panneau quand on la fait défiler (retour du 2026-12-06)
		$h = '<div class="util-table util-table-bordered util-table-hover util-table-sticky util-table-stack util-table-stack-compact util-list-cards stall-lines'.($packaging ? ' stall-lines-packaging' : '').($returns ? ' stall-lines-returns' : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Produit").'</div>';
				$h .= '<div class="text-end">'.s("Prix").'</div>';
				if($returns) {
					$h .= '<div data-returns-dates>'.ItemUi::getReturnDates(first($eSale['compositionReturns'])['dates']).'</div>';
				}
				if($packaging) {
					$h .= '<div>'.s("Colisage").'</div>';
				}
				$h .= '<div>'.s("Stock").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			$h .= $lines;

		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne d'un produit, une cellule par colonne. Elle garde les classes stall-card-* que lisent les gestes de
	 * `SellingStall`, qui l'appellent une carte.
	 */
	protected function getLine(\util\FormUi $form, Sale $eSale, \product\Product $eProduct, bool $homonym): string {

		$eItem = $eProduct['item'];
		$eItem['unitShort'] = TRUE;

		$packaging = ($eSale['type'] === Sale::PRO) ? $eItem['packaging'] : NULL;
		// Un colis se compte même au poids : hors du bon, seule une ligne au poids sans colisage ouvre le pavé au toucher
		$approximate = (
			$packaging === NULL and
			$eItem['unit']->notEmpty() and
			$eItem['unit']['approximate']
		);

		$category = $eProduct['category']->empty() ? 'empty' : $eProduct['category']['id'];
		$returns = self::countReturns($eSale, $eProduct);
		// Au poids, − et + vont du multiple de vente du produit, celui de la boutique, et non d'une unité
		$step = $approximate ? ' data-step="'.\catalog\OfferUi::getStep($eSale['type'], $eProduct).'"' : '';

		[$shape, $patch] = $this->getRowPatch($this->getRow($form, $eSale, $eProduct, $eItem, $homonym));

		// Les attributs de recherche et de prix de la liste d'aujourd'hui : `Item.writeCatalogPrice()` les lit sur la ligne
		$h = '<div id="stall-card-'.$eProduct['id'].'" class="util-table-row util-table-stack-lead stall-card" tabindex="0" onclick="SellingStall.touch(this)" data-category="'.$category.'" data-approximate="'.($approximate ? 1 : 0).'"'.$step.(($returns > 0) ? ' data-composed="'.$returns.'"' : '').' '.ItemUi::getCreateSearch($eSale['type'], $eProduct, $eItem).' '.new ItemUi()->getCreateSaleSearch($eSale, $eProduct, $eItem).' data-row-shape="'.$shape.'" '.attr('data-row', json_encode($patch, JSON_UNESCAPED_UNICODE)).'>';

			$h .= '<div class="util-table-stack-lead-cell stall-card-media">'.\product\ProductUi::getVignette($eProduct, '3.25rem').'</div>';

			$h .= '<div class="stall-card-head">';

				// Les marques de qualité suivent le nom sur sa ligne, demandé en recette (« signe de qualité après le nom »)
				$h .= '<span class="stall-card-name">'.self::getRowName($eProduct).' '.self::getCardMarks($eProduct).'</span>';

				// Une composition qu'on modifie garde les produits qu'on ne propose plus, et dit pourquoi
				if(
					$eSale->isComposition() and
					$eItem->exists()
				) {
					$h .= ItemUi::getProductState($eSale, $eProduct);
				}

				if($homonym) {

					if($eProduct['additional'] !== NULL) {
						$h .= '<span class="util-annotation util-text-clamp util-text-clamp-2 stall-card-additional">'.encode($eProduct['additional']).'</span>';
					}

					if($eProduct['reference'] !== NULL) {
						$h .= '<span class="util-annotation">'.encode($eProduct['reference']).'</span>';
					}

				}

			$h .= '</div>';

			$h .= '<div class="stall-card-body text-end">';

				$h .= $this->getCardPrice($eSale, $eProduct, $eItem);

			$h .= '</div>';

			// Le retour de l'espèce, ou du produit sans espèce, dans les dernières compositions du même panier, dans sa colonne
			if(
				$eSale->isComposition() and
				$eSale['compositionReturns'] !== []
			) {
				$h .= '<div data-returns="'.$eProduct['id'].'">'.ItemUi::getReturnBoxes($eSale['compositionReturns'][$eProduct['id']]).'</div>';
			}

			if($eSale['type'] === Sale::PRO) {
				$h .= '<div>'.($packaging === NULL ? '' : '<span class="util-annotation">'.s("Colis de {value}", \product\UnitUi::getValue($packaging, $eItem['unit'], short: TRUE)).'</span>').'</div>';
			}

			// Le stock est un état de la ligne : sa pastille passe à l'alerte quand la quantité du bon le dépasse
			// (`SellingStall.writeCard()`), et `SellingStall.writeKeypadStock()` la lit sous le pavé. Le nombre seul, ni unité
			// ni alarme d'un stock ancien, comme dans le pavé
			if($eProduct->acceptStock() and $eProduct['stock'] !== NULL) {
				$h .= '<span class="badge badge-neutral stall-card-stock" data-stock="'.$eProduct['stock'].'">'.\Asset::icon('box').' '.\product\UnitUi::getValue(round($eProduct['stock'], 2), NULL).'</span>';
			} else {
				$h .= '<div></div>';
			}

			// La quantité au bon entre − et +. + ajoute sans ouvrir le pavé, − et + ne sont en vue qu'au bon (stall.css),
			// hors du bon + se lit « +1 », sauf au poids, où la ligne ouvre son pavé pour qu'on y tape la quantité. La ligne
			// est un bloc et non un lien, qui n'admettrait pas ces boutons.
			$h .= '<span class="util-table-stack-action stall-card-steps">';
				$h .= '<button type="button" class="btn btn-only-icon btn-outline-primary stall-card-step" onclick="SellingStall.step(event, this, -1)">'.\Asset::icon('dash-lg').'</button>';
				$h .= '<span class="badge badge-info stall-card-number hide"></span>';
				// Dans la gamme d'une caisse, la ligne se retient d'un toucher et seul ce bouton ouvre son pavé : − et + n'y sont
				// pas en vue (stall.css)
				if(self::isRange($eSale)) {
					$h .= '<button type="button" class="btn btn-only-icon btn-outline-primary stall-card-keypad" onclick="SellingStall.openCard(event, this)">'.\Asset::icon('pencil').'</button>';
				}
				if($approximate === FALSE) {
					$h .= '<button type="button" class="btn btn-secondary-light stall-card-add" onclick="SellingStall.step(event, this, 1)">'.s("+1").'</button>';
				}
				$h .= '<button type="button" class="btn btn-only-icon btn-outline-primary stall-card-step" onclick="SellingStall.step(event, this, 1)">'.\Asset::icon('plus-lg').'</button>';
			$h .= '</span>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne du bon d'une carte ne part plus entière avec elle : un étal de quelques centaines de produits en portait des
	 * mégaoctets, des dizaines de milliers de nœuds que le navigateur garde en mémoire, et qui faisaient attendre le
	 * panneau au téléphone (retour du 2026-12-08). Les lignes ne prennent que quelques formes, un balisage qui ne diffère que par ses valeurs : chaque forme
	 * part une fois en gabarit (`getRowTemplates()`), comme la ligne du ticket de la caisse (`MarketUi::getTicketTemplate()`), et
	 * la carte ne porte que ce qui distingue sa ligne du gabarit, que `SellingStall.build()` y écrit. Ce qui la distingue
	 * se mesure sur la ligne rendue, et non sur une liste de valeurs : la ligne refaite est celle que le PHP a rendue, quels
	 * que soient les champs du pavé.
	 *
	 * Une ligne se lit comme ses éléments dans l'ordre du document, la ligne d'abord. Sa forme est la balise, les noms
	 * d'attributs et la suite des enfants de chacun ; deux lignes de même forme ne diffèrent que par la valeur d'un
	 * attribut ou d'un texte, qui forment la retouche de la carte, `[rang, attribut, valeur]`, ou `[rang, '#position',
	 * texte]` pour le texte d'un enfant. Le produit de la ligne figure dans ses noms de champs : le gabarit l'écrit
	 * `{id}`, que `SellingStall.build()` remplace aux seuls attributs que le gabarit désigne, une retouche suivant pour
	 * une valeur qui s'en écarte.
	 *
	 * @return array{0: int, 1: array<int, array{0: int, 1: string, 2: string}>}
	 */
	protected function getRowPatch(string $row): array {

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$row.'</body>', LIBXML_NOERROR);
		$root = $document->body->firstElementChild;

		$id = $root->getAttribute('data-product');
		[$signature, $values] = self::readRowNodes($root);

		if(isset($this->rowShapes[$signature]) === FALSE) {
			$this->rowShapes[$signature] = [count($this->rowShapes), ...$this->getRowTemplate($root->cloneNode(TRUE), $id)];
		}

		[$shape, , $ids, $templateValues] = $this->rowShapes[$signature];

		$patch = [];

		foreach($values as $position => [$attributes, $texts]) {

			foreach($attributes as $name => $value) {

				$expected = $templateValues[$position][0][$name];

				if(isset($ids[$position][$name])) {
					$expected = str_replace('{id}', $id, $expected);
				}

				if($expected !== $value) {
					$patch[] = [$position, $name, $value];
				}

			}

			foreach($texts as $child => $text) {
				if($text !== $templateValues[$position][1][$child]) {
					$patch[] = [$position, '#'.$child, $text];
				}
			}

		}

		return [$shape, $patch];

	}

	/**
	 * Le gabarit d'une forme, tiré de la première ligne qui la prend : son produit y devient `{id}` dans les attributs qui
	 * le citent, sauf ceux qui portent déjà le texte `{id}`, qu'un nom de produit peut contenir.
	 *
	 * @return array{0: \Dom\Element, 1: array<int, array<string, bool>>, 2: array<int, array{0: array<string, string>, 1: array<int, string>}>}
	 */
	protected function getRowTemplate(\Dom\Element $root, string $id): array {

		$ids = [];

		foreach([$root, ...$root->querySelectorAll('*')] as $position => $node) {
			foreach($node->attributes as $attribute) {

				$value = preg_replace('/(?<![0-9])'.$id.'(?![0-9])/', '{id}', $attribute->value);

				if(
					$value !== $attribute->value and
					str_contains($attribute->value, '{id}') === FALSE
				) {
					$attribute->value = $value;
					$ids[$position][$attribute->name] = TRUE;
				}

			}
		}

		return [$root, $ids, self::readRowNodes($root)[1]];

	}

	/**
	 * La forme d'une ligne et ses valeurs, en un seul parcours : chaque carte de l'étal en fait un à l'ouverture du panneau.
	 * Un commentaire se retouche comme un texte.
	 *
	 * @return array{0: string, 1: array<int, array{0: array<string, string>, 1: array<int, string>}>}
	 */
	protected static function readRowNodes(\Dom\Element $root): array {

		$signature = '';
		$values = [];

		foreach([$root, ...$root->querySelectorAll('*')] as $node) {

			$attributes = [];
			$texts = [];

			$signature .= '|'.$node->tagName.'[';

			foreach($node->attributes as $attribute) {
				$attributes[$attribute->name] = $attribute->value;
				$signature .= $attribute->name.' ';
			}

			$signature .= ']';

			foreach($node->childNodes as $child => $text) {
				if($text instanceof \Dom\Element) {
					$signature .= 'e';
				} else if($text instanceof \Dom\CharacterData) {
					$signature .= ($text instanceof \Dom\Comment) ? 'c' : 't';
					$texts[$child] = $text->textContent;
				} else {
					$signature .= 'o';
				}
			}

			$values[] = [$attributes, $texts];

		}

		return [$signature, $values];

	}

	/**
	 * Les gabarits des formes de ligne, une fois chacun. Le gabarit désigne les attributs qui portent `{id}`, par rang.
	 */
	protected function getRowTemplates(): string {

		$h = '';

		foreach($this->rowShapes as [$shape, $template, $ids]) {
			$h .= '<template data-row-shape="'.$shape.'" '.attr('data-row-ids', json_encode(array_map(array_keys(...), $ids))).'>'.$template->ownerDocument->saveHtml($template).'</template>';
		}

		return $h;

	}

	/**
	 * Les marques de qualité du produit (bio, signes de qualité), qui suivent son nom.
	 */
	protected static function getCardMarks(\product\Product $eProduct): string {

		$eProduct->expects(['organic', 'qualities']);

		$marks = \product\ProductUi::getOrganicLogo($eProduct['organic'], '0.75rem').\product\ProductUi::getQualitiesLogos($eProduct['qualities'], '0.75rem');

		return ($marks === '') ? '' : '<span class="stall-card-marks">'.$marks.'</span>';

	}

	/**
	 * Le nom du produit et sa variété d'un seul corps, puis la surgélation.
	 */
	protected static function getRowName(\product\Product $eProduct): string {

		$eProduct->expects(['frozen']);

		// Le tiret qui sépare le nom de sa précision (« Laitue - Gros volume ») ne commence pas une ligne
		$h = str_replace(' - ', "\u{A0}- ", encode($eProduct->getName(withPrincipal: TRUE)));

		if($eProduct['frozen']) {
			$h .= ' '.\product\ProductUi::getFrozenIcon();
		}

		return $h;

	}

	/**
	 * Le prix lu de la ligne, celui d'une ligne pliée de la liste, que `Item.writeCatalogPrice()` réécrit quand le
	 * catalogue choisi change ; marqué quand il vient de la grille du client, qu'aucun catalogue ne réécrit.
	 * Au bon, il laisse la place au prix de l'article, remisé ou changé au pavé, que `SellingStall.writeCardPrice()` écrit à
	 * côté : le prix du produit reste intact pour revenir quand l'article quitte le bon.
	 */
	protected function getCardPrice(Sale $eSale, \product\Product $eProduct, Item $eItem): string {

		$h = '<div class="items-products-read stall-card-price">';
			$h .= new ItemUi()->getCreateReadPrice($eSale, $eProduct, $eItem);
			if($eItem['grid']->notEmpty()) {
				$h .= \Asset::icon('person-check');
			}
		$h .= '</div>';

		$h .= '<div class="stall-card-price stall-card-price-item">';
			$h .= '<div class="items-products-unit-price" data-unit="'.encode(\product\UnitUi::getBy($eItem['unit'], short: TRUE)).'"></div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne du bon d'un produit, avec ses champs : le pavé de la ligne, que `SellingStall.open()` montre dans sa feuille.
	 * Il porte `item-write`, comme la ligne : `Item` y retrouve les champs, que le pavé soit dans sa ligne ou dans la feuille.
	 */
	protected function getRow(\util\FormUi $form, Sale $eSale, \product\Product $eProduct, Item $eItem, bool $homonym): string {

		$id = $eProduct['id'];

		if($eItem->exists()) {
			$vatRate = $eItem['vatRate'];
		} else {
			$vatRate = \product\ProductSetting::getVatRate($eSale['structure'], $eProduct['vat']);
		}

		$packaging = ($eSale['type'] === Sale::PRO) ? $eItem['packaging'] : NULL;
		$unit = $eItem['unit']->empty() ? '' : \product\UnitUi::getSingular($eItem['unit'], short: TRUE, noWrap: FALSE);

		$name = '<b>'.self::getRowName($eProduct).'</b>';
		// Deux lignes du même nom se départagent par le complément, comme leurs cartes
		if($homonym and $eProduct['additional'] !== NULL) {
			$name .= ' <span class="util-annotation">'.encode($eProduct['additional']).'</span>';
		}
		$name .= '<br/>';
		$name .= '<span class="util-annotation stall-row-detail"></span>';

		// Le crayon dit que la ligne se modifie
		$end = '<span class="stall-row-price"></span><a class="stall-row-edit" tabindex="0">'.\Asset::icon('pencil').'</a>';

		// Fermée, la ligne cache son pavé, sauf sur un champ refusé (util-basket-row-fold)
		$fold = '<div class="util-basket-row-fold item-write util-keypad">';

			$fold .= new ItemUi()->getCreateHidden($form, $eSale, $eProduct, $eProduct, $eItem, $vatRate);

			$fold .= ItemUi::getGrid($eItem);

			// La gamme d'une caisse n'a ni montant ni quantité obligatoire, seulement un prix. Le calcul du pavé
			// (`Item.recalculateLock()`) tient toujours un montant : il l'écrit dans ce champ caché, désactivé pour ne pas
			// être posté, le serveur ne gardant aucun montant pour un marché (`ItemLib::preparePricing()`)
			if(self::isRange($eSale)) {
				$fold .= $this->keypad->getFields($form, $eSale, $eItem, $id, 'SellingStall', withPackaging: ($eSale['type'] === Sale::PRO), withPrice: FALSE, requiredUnitPrice: TRUE);
				$fold .= $form->hidden('price['.$id.']', '', ['disabled' => 'disabled']);
			} else {
				$fold .= $this->keypad->getFields($form, $eSale, $eItem, $id, 'SellingStall', required: TRUE, withPackaging: ($eSale['type'] === Sale::PRO));
			}

			$fold .= '<div class="stall-keypad-holder"></div>';

			if($eProduct->acceptStock() and $eProduct['stock'] !== NULL) {
				// La pastille du stock de la ligne, qui mène à la mise à jour du stock comme le lien de StockUi::link()
				$fold .= '<a href="/product/stock:update?id='.$eProduct['id'].'" class="badge badge-neutral stall-card-stock stall-keypad-stock">'.\Asset::icon('box').' '.\product\UnitUi::getValue(round($eProduct['stock'], 2), NULL).'</a>';
			}

		$fold .= '</div>';

		// Le produit reste dans la ligne, où le pied d'une composition le lit (`SellingComposition.updateSelection()`),
		// le pavé ouvert ou non. Il suit le pavé, que util-basket-row-fold veut juste après la fin de la ligne
		$fold .= $form->hidden('product['.$id.']', $id);

		return \main\DesignUi::getBasketRow(
			$name,
			$end,
			\product\ProductUi::getVignette($eProduct, '2.25rem'),
			attributes: [
				'id' => 'stall-row-'.$id,
				'data-packaging' => (string)$packaging,
				'data-unit-short' => $unit,
				// Une chaîne d'attributs, que la carte du produit porte aussi : attrs() pose telle quelle une valeur sans clé
				ItemUi::getCreateSearch($eSale['type'], $eProduct, $eItem)
			],
			class: 'item-write stall-row',
			labelLink: TRUE,
			// La vignette, le nom et le montant ouvrent le pavé, la ligne entière ne le peut pas : son pli se touche aussi
			iconAttributes: ['onclick' => 'SellingStall.open(this)'],
			labelAttributes: ['class' => 'stall-row-name', 'onclick' => 'SellingStall.open(this)'],
			valueAttributes: ['class' => 'stall-row-end', 'onclick' => 'SellingStall.open(this)'],
			fold: $fold
		);

	}

	/**
	 * La feuille du pavé, vide : `SellingStall.open()` y déplace le pavé de la ligne ouverte, et pose dans sa tête la
	 * vignette, le nom et le stock du produit ; `SellingStall.close()` les rend à la ligne. `SellingStall.init()` la pose
	 * dans le formulaire du panneau, hors de `.panel-body`, dont le contexte d'empilement laisserait la tête et le pied du
	 * panneau par-dessus : les champs du pavé partent avec le formulaire, la feuille ouverte ou non.
	 */
	protected function getKeypadSheet(): string {

		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="stall-keypad-sheet" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="SellingStall.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<span class="selling-keypad-vignette"></span>';
					$h .= '<div class="selling-keypad-title"><h3 class="text-break"></h3></div>';
					// Retirer retire la ligne ouverte, à la suite du nom, loin des touches où un doigt qui tape le toucherait par
					// erreur, et de la croix
					$h .= '<button type="button" class="btn btn-outline-danger stall-keypad-trash" data-key="trash" onclick="SellingStall.press(this)">'.s("Retirer").'</button>';
					$h .= '<a class="util-sheet-close" onclick="SellingStall.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset"></div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bon : ses lignes, et les touches du pavé, que le script déplace dans la feuille du pavé. Son total est sur le
	 * bouton qui l'ouvre (`getTicketOpener()`).
	 */
	protected function getTicket(\util\FormUi $form, Sale $eSale, \Collection $cProduct): string {

		$h = '<div class="util-sheet util-sheet-beside-lg-up" id="stall-ticket" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="SellingStall.closeTicket()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<h3>'.self::getTicketTitle($eSale).'</h3>';
					$h .= '<a class="util-sheet-close" onclick="SellingStall.closeTicket()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset stall-ticket-body">';
					$h .= '<div id="stall-rows">';
						$homonyms = $this->getHomonyms($cProduct);
						foreach($cProduct as $eProduct) {
							if($eProduct['checked'] ?? FALSE) {
								$h .= $this->getRow($form, $eSale, $eProduct, $eProduct['item'], in_array($eProduct->getName(withPrincipal: TRUE), $homonyms, TRUE));
							}
						}
					$h .= '</div>';
					$h .= '<div class="util-empty" id="stall-rows-empty">'.s("Aucun article").'</div>';
					$h .= '<div class="hide" id="stall-keys-home">'.$this->keypad->getKeys('SellingStall', 'stall-keys').'</div>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

}
