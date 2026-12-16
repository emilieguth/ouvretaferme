<?php
namespace quotation;

/**
 * Les trois vues de la comparaison entre régions.
 *
 * Aucun calcul ici : tout arrive préparé par RegionLib via la page. L'UI choisit
 * la vue, pose les libellés et emprunte les composants du package — le châssis de
 * bloc de ResultUi, le format d'écart et la carte de ChartUi, le tableau du bloc
 * « Par région », les jetons above/below.
 */
class RegionUi {

	/**
	 * La collecte dont l'écran est un onglet, vide sur l'écran d'une ferme. Elle change les
	 * adresses, qui restent sous la page de la collecte, et retire les marques de confiance :
	 * le prix figé d'une collecte n'en porte pas, et en garder sur la France et les régions
	 * seules ferait lire le réseau comme moins sûr qu'elles.
	 *
	 * `$minimum` est le seuil de publication du réseau, lu seulement sur la page d'une collecte.
	 */
	public function __construct(
		private Collect $eCollect = new Collect(),
		private int $minimum = 0
	) {
	}

	public function get(
		\structure\Structure $eStructure,
		array $filters,
		string $date,
		array $comparison,
		string $view,
		\Collection $cSectorAll
	): string {

		if($this->hasCommunityPrices($comparison) === FALSE) {
			return $this->getCommunityEmpty($eStructure, $filters, $comparison, $view, $cSectorAll);
		}

		// La bascule des deux vues à droite du titre, et la date dessous : décidé le
		// 17/09 avec la sous-rangée d'onglets du réseau. Une rangée d'onglets sous les
		// filtres se lisait comme un troisième niveau de navigation.
		$title = '<div>';
			$title .= '<h2>'.s("Les prix par région").'</h2>';
			$title .= '<div class="util-annotation">'.$this->getContext($date).'</div>';
		$title .= '</div>';

		$h = \main\DesignUi::getActionBar($title, $this->getViews($eStructure, $filters, $view), 'mb-1');

		$h .= $this->getFilters($eStructure, $filters, $comparison, $view, $cSectorAll);

		$h .= match($view) {
			'matrix' => $this->getMatrix($comparison, $filters, $eStructure, $cSectorAll),
			default => $this->getRanking($eStructure, $filters, $comparison, $cSectorAll),
		};

		return $h;

	}

	/**
	 * La date de l'arrêté, sous le titre.
	 *
	 * La seule chose qui ne se lise nulle part ailleurs : le circuit et le mode sont
	 * dans leurs jetons juste en dessous, le compte de régions dans le titre du
	 * panneau. Les répéter ici faisait dire trois fois la même chose à l'écran.
	 */
	private function getContext(string $date): string {

		$arguments = ['date' => \util\DateUi::numeric($date, \util\DateUi::DATE)];

		// Sur la page d'une collecte, la date est celle de l'arrêté national et non de la
		// collecte : le libellé nomme ce qu'elle date.
		return $this->eCollect->empty() ?
			s("Relevé du {date}", $arguments) :
			s("France et régions au {date}", $arguments);

	}

	/**
	 * Sur la page d'une collecte, les régions ne se lisent que face au réseau : sans aucun prix
	 * du réseau sur le circuit et le mode choisis, l'écran ne montrerait que la France et ses
	 * régions, rien qui vienne de la collecte.
	 */
	private function hasCommunityPrices(array $comparison): bool {

		return (
			$this->eCollect->empty() or
			$comparison['community']['prices'] !== []
		);

	}

	private function getCommunityEmpty(\structure\Structure $eStructure, array $filters, array $comparison, string $view, \Collection $cSectorAll, ?string $area = NULL): string {

		$h = '<h2>'.s("Les prix par région").'</h2>';

		// Sans aucun prix figé, le filtre n'y est pour rien.
		if($this->eCollect['grid'] === []) {
			return $h.new CollectUi()->getPricesEmpty($eStructure, $this->eCollect, $this->minimum);
		}

		$h .= $this->getFilters($eStructure, $filters, $comparison, $view, $cSectorAll, $area);

		$h .= \main\DesignUi::getBlockEmpty(
			s("Le réseau ne publie aucun prix avec ces filtres pour cette collecte"),
			s("Il faut {minimum} fermes {of} sur un même produit pour publier un prix.", [
				'minimum' => $this->minimum,
				'of' => \structure\StructureUi::getText($eStructure, 'of'),
			])
		);

		return $h;

	}

	private function getFilters(\structure\Structure $eStructure, array $filters, array $comparison, string $view, \Collection $cSectorAll, ?string $area = NULL): string {

		// ⚠️ Sur la page d'une zone, les jetons réémettent l'URL **de cette page** :
		// sans cela, changer de circuit ramenait au classement, et le producteur perdait
		// la page qu'il était en train de lire. `$area` est la zone que l'adresse porte,
		// la zone opposée sur la page d'un réseau.
		$url = ($area === NULL) ?
			fn(array $change) => $this->url($eStructure, $filters, $view, $change) :
			fn(array $change) => $this->urlArea($eStructure, $change + $filters, $area);

		return $this->getFilterBar($filters, $comparison['sectors'], $comparison['organics'], $cSectorAll, $url);

	}

	/**
	 * La barre de filtres.
	 *
	 * `$sectors` compte les cotations de chaque filière, `$organics` liste les modes
	 * qui rendent quelque chose, `$url` construit l'adresse d'un changement.
	 */
	private function getFilterBar(array $filters, array $sectors, array $organics, \Collection $cSectorAll, \Closure $url): string {

		// Des jetons déroulants et non des rangées d'options : c'est le composant que
		// la mercuriale emploie déjà pour ces deux mêmes filtres (`ResultUi::getTypeChip`).
		// L'assiette voyage avec le circuit, sinon elle n'est écrite nulle part au
		// moment où on le choisit.
		$h = $this->getFilterDropdown(s("Circuit"), [
			[$url(['type' => Suggestion::PRIVATE]), s("Vente directe"), s("TTC"), $filters['type'] === Suggestion::PRIVATE],
			[$url(['type' => Suggestion::PRO]), s("Vente en magasin"), s("HT"), $filters['type'] === Suggestion::PRO],
		]);

		// Un mode sans prix n'est pas proposé, sauf s'il est celui de l'adresse : le
		// jeton fermé resterait sinon sans libellé, comme pour la filière plus bas.
		$options = [];

		foreach([
			Reference::ALL => s("Tous"),
			Reference::YES => s("Bio"),
			Reference::NO => s("Conventionnel"),
		] as $organic => $label) {

			$selected = ($filters['organic'] === $organic);

			if($selected or in_array($organic, $organics, TRUE)) {
				$options[] = [$url(['organic' => $organic]), $label, '', $selected];
			}

		}

		$h .= $this->getFilterDropdown(s("Mode de production"), $options);

		// Les filières viennent du réglage et non du socle, mais celles qu'aucune
		// cotation comparée ne porte sont écartées : les proposer mènerait à un écran
		// vide. Le compte est celui du socle avant réduction par la filière courante,
		// sinon choisir une filière ferait disparaître toutes les autres du menu.
		$options = [[$url(['sector' => NULL]), s("Toutes les filières"), '', $filters['sector'] === NULL]];

		foreach($cSectorAll as $eSector) {

			$selected = ($filters['sector'] === $eSector['id']);

			// ⚠️ La filière courante reste dans la liste même sans cotation comparée :
			// c'est un état d'URL légitime — Fruits ne publie qu'en vente directe — et
			// l'écarter laissait le jeton fermé **sans libellé**, donc sans moyen de
			// savoir ce qui filtre ni de revenir en arrière.
			if(($sectors[$eSector['id']] ?? 0) === 0 and $selected === FALSE) {
				continue;
			}

			$options[] = [$url(['sector' => $eSector['id']]), $eSector['name'], '', $selected];

		}

		$h .= $this->getFilterDropdown(s("Filière"), $options);

		return \main\DesignUi::getFilters($h, 'mb-1');

	}

	private function getFilterDropdown(string $label, array $options): string {

		$current = '';

		foreach($options as [, $optionLabel, $taxes, $selected]) {

			if($selected) {

				// Le jeton fermé porte le seul libellé, l'assiette reste dans les options
				// ouvertes : c'est ce que rend « Les prix du moment », et deux jetons
				// voisins qui ne disent pas la même chose se lisent mal.
				$current = $optionLabel;

			}

		}

		$chipOptions = [];

		foreach($options as [$optionUrl, $optionLabel, $taxes, $selected]) {
			$chipOptions[] = [$optionUrl, encode($optionLabel).($taxes !== '' ? ' <span class="color-muted">'.$taxes.'</span>' : ''), $selected];
		}

		return \main\DesignUi::getFilter($label, '<div>'.\main\DesignUi::getChipDropdown(encode($current), $chipOptions, TRUE, $label).'</div>');

	}

	private function getViews(\structure\Structure $eStructure, array $filters, string $view): string {

		$url = fn(string $target) => $this->url($eStructure, $filters, $target, []);

		// La bascule d'un titre du design system (`tabs-sm`), dans un `span` et non un
		// `div` : `div.tabs-item` lui donnerait la marge basse et le défilement d'une
		// rangée de navigation.
		$h = '<span class="tabs-item tabs-sm">';

			foreach([
				['ranking', s("Synthèse")],
				['matrix', s("Tableau des prix")],
			] as [$target, $label]) {
				$h .= '<a href="'.$url($target).'" class="tab-item'.(($view === $target) ? ' selected' : '').'">'.$label.'</a>';
			}

		$h .= '</span>';

		return $h;

	}

	/**
	 * Le socle est vide : rien à comparer, et il faut dire pourquoi.
	 *
	 * ⚠️ Ce n'est pas un cas théorique. La filière Fruits ne publie qu'en vente
	 * directe : poser le jeton « Vente en magasin » avec ce filtre laisse un socle
	 * vide, et le classement plantait alors sur `TextUi::money(NULL)` — la médiane
	 * d'aucun prix n'est pas un prix.
	 */
	private function getEmpty(array $filters, \Collection $cSectorAll, string $urlAllSectors, array $zones = []): string {

		$sector = ($filters['sector'] === NULL) ? NULL : encode($cSectorAll[$filters['sector']]['name']);

		if($zones === []) {

			$title = ($sector === NULL) ?
				s("Aucune cotation n'est publiée par toutes les régions comparées") :
				s("Aucune cotation de {sector} n'est publiée par toutes les régions comparées", ['sector' => $sector]);

		} else {

			$arguments = ['first' => encode($zones[0]), 'second' => encode($zones[1])];

			$title = ($sector === NULL) ?
				s("{first} et {second} ne publient aucune cotation en commun", $arguments) :
				s("{first} et {second} ne publient aucune cotation de {sector} en commun", $arguments + ['sector' => $sector]);

		}

		$buttons = '';

		if($sector !== NULL) {
			$buttons = '<a href="'.$urlAllSectors.'" class="btn btn-primary">'.s("Voir toutes les filières").'</a>';
		}

		return \main\DesignUi::getBlockEmpty($title, buttons: $buttons);

	}

	/**
	 * Direction A : le bloc « Par région » du produit, au markup près.
	 *
	 * Le même composant qu'à la fiche d'une cotation (`ChartUi::getRegions()`), les
	 * régions sous le seuil restent en `is-empty` avec un tiret. Plus de barre entre le
	 * nom et l'indice, ici comme partout ailleurs depuis le 18/09 : le tableau partage
	 * le bloc avec la carte, et la piste prenait au nom de la région la place qu'il lui
	 * fallait (« Nouvelle-Aquitai… »). L'écart se lit déjà sur l'indice et sur la carte.
	 */
	private function getRanking(\structure\Structure $eStructure, array $filters, array $comparison, \Collection $cSectorAll): string {

		// Sans socle, le classement et la carte tombent ensemble : lister les régions
		// sous le seuil sans rien à comparer ne dirait rien de plus que l'état vide.
		if($comparison['cQuotation']->empty()) {
			return $this->getEmpty($filters, $cSectorAll, $this->url($eStructure, $filters, 'ranking', ['sector' => NULL]));
		}

		$table = $this->getRankingHead();

		foreach($this->getRankingRows($eStructure, $filters, $comparison) as $row) {
			$table .= $row['html'];
		}

		foreach($comparison['others'] as $row) {

			$table .= '<div class="quotation-region is-empty">';

				$table .= '<div class="quotation-region-name">'.encode($row['name']).'</div>';
				$table .= '<div class="quotation-region-price">'.\util\TextUi::none().'</div>';
				$table .= '<div class="quotation-region-gap"></div>';
				$table .= $this->getRegionCount($row['respondents'], QuotationSetting::REGIONS_MINIMUM);

			$table .= '</div>';

		}

		$table .= '</div>';

		// Le composant du produit : tableau à gauche, carte à droite au-dessus de
		// 992px, empilés en dessous avec la carte d'abord.
		$body = '<div class="quotation-regions-pair">';
			$body .= '<div>'.$table.'</div>';
			$body .= $this->getMap($comparison, $filters, $eStructure);
		$body .= '</div>';

		// Le réseau n'entre pas dans le compte : ce ne sont pas des régions comparées.
		$aside = '<b>'.s("{count} régions comparées sur {total}", [
			'count' => count($comparison['areas']),
			'total' => count($comparison['areas']) + count($comparison['others']),
		]).'</b>';

		// ⚠️ Le socle **hors** de la carte : il qualifie ce qu'elle contient, il n'en
		// fait pas partie. Dedans, il se lisait comme une quatrième section du bloc.
		return ResultUi::getBlock(s("Par région"), $aside, $body).$this->getShared($comparison, $cSectorAll);

	}

	/**
	 * L'ouverture du tableau du classement, jusqu'à sa ligne d'en-tête.
	 *
	 * ⚠️ Le markup du composant `quotation-regions` (`quotation.css`), celui que
	 * `ChartUi::getRegions()` rend sur « Les prix du moment ». Pas un appel à cette
	 * méthode : elle calcule un prix à partir de `price`/`national`, là où cet écran
	 * affiche un **indice** et intercale une ligne de référence. Quatre cellules sur
	 * quatre divergeraient, autant de crochets optionnels dans un composant partagé.
	 */
	private function getRankingHead(): string {

		$h = '<div class="quotation-regions quotation-ranking">';

			$h .= '<div class="quotation-region quotation-regions-head">';
				$h .= '<div class="quotation-region-name">'.s("Région").'</div>';
				$h .= '<div class="quotation-region-price">'.s("Indice").'</div>';
				$h .= '<div class="quotation-region-gap">'.s("Écart").'</div>';
				$h .= '<div class="quotation-region-structures">'.s("Producteurs").'</div>';
			$h .= '</div>';

		return $h;

	}

	/**
	 * Les lignes comparées du classement, dans leur ordre : les régions, la France et
	 * le réseau quand l'écran est le sien.
	 *
	 * Rangées par écart décroissant, puis par rang à écart égal : une région avant la
	 * France, la France avant le réseau. La France tombe ainsi à sa place d'indice 100,
	 * entre celles qui le dépassent et celles qui restent en dessous, et une région à
	 * écart nul la précède comme avant l'arrivée du réseau.
	 *
	 * Chaque ligne dit si elle est celle du réseau : le bloc de position en a besoin
	 * pour garder ses voisines.
	 */
	private function getRankingRows(\structure\Structure $eStructure, array $filters, array $comparison): array {

		$community = $comparison['community'];

		if($community !== NULL and $community['gap'] === NULL) {
			$community = NULL;
		}

		$respondents = 0;

		foreach([$comparison['areas'], $comparison['others']] as $rows) {

			foreach($rows as $row) {
				$respondents += $row['respondents'];
			}

		}

		$entries = [];

		foreach($comparison['areas'] as $area => $row) {

			$entries[] = [
				'gap' => $row['gap'],
				'rank' => 0,
				'community' => FALSE,
				'html' => $this->getRankingRow(
					'<a href="'.$this->urlArea($eStructure, $filters, (string)$area).'">'.encode($row['name']).'</a>',
					$row['gap'],
					$row['respondents']
				),
			];

		}

		$reference = '<div class="quotation-region is-reference">';
			$reference .= '<div class="quotation-region-name">'.s("France").'</div>';
			$reference .= '<div class="quotation-region-price">'.\util\TextUi::number(100, 1).'</div>';
			$reference .= '<div class="quotation-region-gap">'.ChartUi::getGapChip(0.0, s("référence")).'</div>';
			$reference .= $this->getRegionCount($respondents);
		$reference .= '</div>';

		$entries[] = [
			'gap' => 0.0,
			'rank' => 1,
			'community' => FALSE,
			'html' => $reference,
		];

		// Le réseau se lit sur sa région choisie : son lien ouvre le duel face à elle,
		// ou face à la France quand elle n'est pas comparée à cet arrêté.
		if($community !== NULL) {

			$entries[] = [
				'gap' => $community['gap'],
				'rank' => 2,
				'community' => TRUE,
				'html' => $this->getRankingRow(
					'<a href="'.$this->urlArea($eStructure, $filters, $community['region']).'">'.encode($community['name']).'</a>',
					$community['gap'],
					$community['respondents'],
					'is-selected'
				),
			];

		}

		usort($entries, fn(array $first, array $second) => [$second['gap'], $first['rank']] <=> [$first['gap'], $second['rank']]);

		return $entries;

	}

	private function getRankingRow(string $name, float $gap, int $respondents, string $class = ''): string {

		$h = '<div class="quotation-region'.(($class === '') ? '' : ' '.$class).'">';

			// Le lien sur le seul nom : une ligne entière cliquable empêche d'y poser
			// quoi que ce soit d'autre.
			$h .= '<div class="quotation-region-name">'.$name.'</div>';

			$h .= '<div class="quotation-region-price">'.\util\TextUi::number(100 + $gap * 100, 1).'</div>';
			$h .= '<div class="quotation-region-gap">'.ChartUi::getGapChip($gap).'</div>';
			$h .= $this->getRegionCount($respondents);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cotations sur lesquelles les régions sont comparées, sous la carte.
	 *
	 * Toujours dépliées : le lien « voir / masquer » demandait un geste pour une
	 * information qui qualifie tout ce qui est au-dessus. Rangées par filière parce
	 * qu'une liste de trente-cinq noms à plat ne se parcourt pas.
	 */
	private function getShared(array $comparison, \Collection $cSectorAll): string {

		if($comparison['cQuotation']->empty()) {
			return '';
		}

		$h = '<div class="quotation-shared">';

			$h .= '<h3>'.p("{value} cotation comparée", "{value} cotations comparées", $comparison['cQuotation']->count()).'</h3>';

			$h .= '<p class="util-annotation">'.s("Les régions sont comparées sur les seules cotations qu'elles publient toutes.").'</p>';

			foreach($cSectorAll as $eSector) {

				$cSector = $comparison['cQuotation']->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

				if($cSector->empty()) {
					continue;
				}

				$h .= '<h4>'.encode($eSector['name']).' '.\main\DesignUi::getCounter($cSector->count()).'</h4>';

				// Des jetons et non une liste en colonnes : quarante-neuf noms de longueurs
				// très inégales se rangeaient mal en colonnes fixes, et le badge dit qu'un
				// nom est une unité qu'on ne coupe pas.
				$h .= '<div class="quotation-shared-list">';

					foreach($cSector as $eQuotation) {
						$h .= '<span class="badge badge-outline">'.$this->getQuotationName($eQuotation).'</span>';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'effectif d'une région : le nombre seul, le mot est dans l'en-tête.
	 */
	private function getRegionCount(int $respondents, ?int $minimum = NULL): string {

		return '<div class="quotation-region-structures">'.$respondents.(($minimum === NULL) ? '' : ' / '.$minimum).'</div>';

	}

	/**
	 * La carte du produit, alimentée par les écarts médians.
	 *
	 * `ChartUi::getMap()` déduit l'écart d'une région de deux prix. Ici l'écart est
	 * déjà connu et ne vient d'aucun prix unique.
	 *
	 * Le réseau n'y figure pas : il n'a pas de tracé à lui.
	 */
	private function getMap(array $comparison, array $filters, \structure\Structure $eStructure): string {

		$regions = [];

		foreach($comparison['areas'] as $area => $row) {

			$regions[$area] = [
				// ⚠️ Le nom court du produit et non le code : la même carte, sur la fiche
				// d'une cotation, étiquette « Occitanie » et « Bretagne ». « NAQ » n'est
				// lisible que par qui connaît le découpage.
				'name' => QuotationSetting::getAreaName($area),
				'url' => $this->urlArea($eStructure, $filters, (string)$area),
				// Une référence de 1 et un « prix » de 1 + écart : getMap() retrouve
				// exactement l'écart voulu. Le libellé, lui, est imposé, sans quoi la
				// carte afficherait « 0,94 € », qui n'est un prix de rien.
				'price' => 1 + $row['gap'],
				// ⚠️ Dépouillé de son markup : getGap() passe par TextUi::pc(), qui
				// enveloppe la valeur dans un <span>. Un <span> à l'intérieur d'un
				// <text> SVG fait décrocher le parseur, qui éjecte alors toutes les
				// étiquettes hors du tracé. Strip plutôt qu'un second format d'écart,
				// qui divergerait le jour où le premier bouge.
				'label' => strip_tags(ChartUi::getGap($row['gap'])),
				'n' => $row['respondents'],
				'confidence' => 0,
			];

		}

		// Les régions non comparées restent grises et **sans étiquette** : quatorze
		// noms sur un tracé dont trois seulement portent une valeur surchargent la
		// carte sans rien apprendre.
		foreach($comparison['others'] as $area => $row) {
			$regions[$area] = ['name' => '', 'price' => NULL, 'n' => $row['respondents'], 'confidence' => 0];
		}

		$h = '<div class="quotation-region-map">';

			$h .= new ChartUi()->getMap($regions, 1.0, $filters['area']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Direction B : une ligne par cotation, une colonne par zone.
	 *
	 * La France d'abord, puis le réseau quand l'écran est le sien, puis sa région
	 * choisie, puis les autres régions dans l'ordre du classement. Remonter la région
	 * du réseau est un tri d'affichage : le socle et la liste des régions comparées
	 * n'en savent rien.
	 */
	private function getMatrix(array $comparison, array $filters, \structure\Structure $eStructure, \Collection $cSectorAll): string {

		if($comparison['cQuotation']->empty()) {
			return $this->getEmpty($filters, $cSectorAll, $this->url($eStructure, $filters, 'matrix', ['sector' => NULL]));
		}

		$columns = [[
			'name' => s("France"),
			'prices' => $comparison['country'],
			'confidences' => $comparison['confidences'][QuotationSetting::COUNTRY_SPLIT] ?? [],
			'colored' => FALSE,
			'wide' => FALSE,
			'ranges' => [],
		]];

		$areas = $comparison['areas'];

		if($comparison['community'] !== NULL) {

			$columns[] = [
				'name' => $comparison['community']['name'],
				'prices' => $comparison['community']['prices'],
				'confidences' => $comparison['community']['confidences'],
				'colored' => TRUE,
				'wide' => TRUE,
				'ranges' => [],
			];

			$region = $comparison['community']['region'];

			if($region !== QuotationSetting::COUNTRY_SPLIT) {
				$areas = [$region => $areas[$region]] + $areas;
			}

		}

		foreach($areas as $area => $row) {

			$columns[] = [
				'name' => $row['short'],
				'prices' => $comparison['prices'][$area],
				'confidences' => $comparison['confidences'][$area] ?? [],
				'colored' => TRUE,
				'wide' => FALSE,
				'ranges' => [],
			];

		}

		return $this->getMatrixSectors($columns, $comparison['country'], $comparison['cQuotation'], $cSectorAll, $filters);

	}

	/**
	 * La matrice, une table par filière, pour n'importe quel jeu de colonnes.
	 *
	 * Groupée par filière puis par espèce, comme « Les prix du moment » : un tableau
	 * plat de trente-cinq lignes ne dit pas que l'ail sec et l'ail en botte sont le
	 * même ail. L'ordre est celui du référentiel et non celui de l'écart.
	 *
	 * Chaque colonne porte `name`, ses `prices` et ses `confidences` indexés par
	 * cotation, `colored` (le prix prend la couleur de son écart à `$references`) et
	 * `wide` (la colonne porte un nom entier et non un sigle). Une cotation absente
	 * d'une colonne laisse la case vide.
	 */
	public function getMatrixSectors(array $columns, array $references, \Collection $cQuotation, \Collection $cSectorAll, array $filters): string {

		$body = '';

		foreach($cSectorAll as $eSector) {

			$cSector = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

			if($cSector->empty()) {
				continue;
			}

			$body .= '<div class="quotation-sector">';

				$body .= '<div class="quotation-sector-head">';
					$body .= '<h2>'.SectorUi::getLabel($eSector).' '.\main\DesignUi::getCounter($cSector->count()).'</h2>';
				$body .= '</div>';

				$body .= $this->getMatrixTable($columns, $references, $cSector, $filters);

			$body .= '</div>';

		}

		return $body;

	}

	/**
	 * Le tableau d'une filière, en `util-table` comme « Les prix du moment ».
	 *
	 * ⚠️ La vignette par `TableUi::getVignette()`, le reste par les **classes** de
	 * `Table.u.php` et non ses méthodes : elles sont privées et demandent une structure, un
	 * contributeur et une norme que cet écran n'a pas. Même arbitrage que pour `getRegions()`.
	 *
	 * ⚠️ `util-overflow` et non `util-overflow-xs` : ce dernier ne défile que sous
	 * 450 px, et la matrice sortait de sa boîte au-dessus (86 px à 1200, 165 à 767).
	 */
	private function getMatrixTable(array $columns, array $references, \Collection $cSector, array $filters): string {

		$tracks = ['minmax(12rem, 30%)'];

		foreach($columns as $column) {
			$tracks[] = $column['wide'] ? 'minmax(8.5rem, 1.4fr)' : 'minmax(6rem, 1fr)';
		}

		$h = '<div class="util-overflow">';

			$h .= '<div class="util-table util-table-even util-table-hover util-table-plain quotation-matrix" style="grid-template-columns: '.implode(' ', $tracks).'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Cotation").'</div>';

					foreach($columns as $column) {
						$h .= '<div class="text-end">'.$this->getAreaHeader($column['name'], $filters).'</div>';
					}

				$h .= '</div>';

				foreach($cSector as $eQuotation) {

					$quotationId = $eQuotation['id'];
					$reference = $references[$quotationId];

					$h .= '<div class="util-table-row">';

						$h .= $this->getQuotationCell($eQuotation);

						foreach($columns as $column) {

							// ⚠️ Vide et non un tiret : le tiret dit qu'une valeur est sans objet,
							// l'absence dit qu'elle manque. Ici la cotation existe, la zone n'a
							// pas atteint son seuil.
							if(array_key_exists($quotationId, $column['prices']) === FALSE) {
								$h .= '<div class="quotation-matrix-price text-end"></div>';
								continue;
							}

							$price = $column['prices'][$quotationId];

							$h .= $this->getMatrixCell(
								$price,
								$column['confidences'][$quotationId] ?? 0,
								$column['colored'] ? ($price - $reference) / $reference : NULL,
								array_key_exists($quotationId, $column['ranges']) ? $column['ranges'][$quotationId] : []
							);

						}

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une cellule de la matrice, dans le style de `Table.u.php` : le prix en gras avec
	 * sa marque de confiance.
	 *
	 * Le prix porte la couleur de l'écart, seul ce qui reste pour le situer face à la
	 * colonne de référence : la barre puis la pastille chiffrée ont disparu.
	 */
	private function getMatrixCell(float $price, int $confidence, ?float $gap, array $range): string {

		$color = ($gap === NULL) ? '' : ' style="color: var(--quotation-'.(($gap > 0) ? 'above' : 'below').')"';

		$h = '<div class="quotation-matrix-price text-end">';

			$h .= '<b'.$color.'>'.\util\TextUi::money($price).'</b>';
			$h .= $this->getConfidenceMark($confidence);

			// La fourchette est décidée par le Lib (`RegionLib::getCollectRanges()`) : l'écran ne
			// fait que l'afficher quand elle est là.
			if($range !== []) {
				$h .= '<div class="color-muted font-xs">'.s("{low} à {high}", ['low' => \util\TextUi::number($range[0], 2), 'high' => \util\TextUi::money($range[1])]).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page d'une zone face à une autre : ce que la première a de plus cher et de
	 * moins cher.
	 *
	 * Sur l'écran d'une ferme, la zone fixe est une région. Sur celui d'un réseau,
	 * c'est le réseau lui-même, et `$area` porte son id : l'adresse ne nomme alors que
	 * la zone opposée. La zone fixe ne se choisit pas, c'est le sujet de la page ;
	 * seule la zone comparée se change.
	 */
	public function getArea(
		\structure\Structure $eStructure,
		array $filters,
		array $comparison,
		array $duel,
		string $area,
		string $second,
		\Collection $cSectorAll
	): string {

		if($this->hasCommunityPrices($comparison) === FALSE) {
			return $this->getCommunityEmpty($eStructure, $filters, $comparison, 'ranking', $cSectorAll, $second);
		}

		$community = ($comparison['communityArea'] === $area);

		$h = '';

		// Sur l'écran d'une ferme, la zone est le sujet de la page et sa tête est la bande
		// (`getAreaTitle()`, posée par la vue). Dans une collecte, la bande est celle de la
		// collecte, une page n'en portant qu'une : la zone n'y est qu'un intertitre, sans
		// retour, l'onglet « Régions » ramenant au classement.
		if($this->eCollect->notEmpty()) {

			$download = $this->getAreaDownload($eStructure, $filters, $comparison, $area);

			$h .= \main\DesignUi::getActionBar(
				'<div><h2>'.encode($this->getZoneName($comparison, $area)).'</h2></div>',
				($download !== '') ? '<div class="text-end">'.$download.'</div>' : ''
			);

		}

		$h .= $this->getFilters($eStructure, $filters, $comparison, 'ranking', $cSectorAll, $community ? $second : $area);

		$h .= '<div class="quotation-duel-zones">';

			// La zone fixe en texte et non en jeton : elle ne se change pas, et un jeton
			// promettrait un menu.
			$h .= '<div class="quotation-duel-zone is-fixed">';
				$h .= '<span class="quotation-duel-chip is-fixed">'.encode($this->getZoneName($comparison, $area)).'</span>';
				$h .= '<div class="quotation-duel-meta">'.p("{value} producteur", "{value} producteurs", $this->getZoneRespondents($comparison, $area)).'</div>';
			$h .= '</div>';

			$h .= '<div class="quotation-duel-versus">'.s("CONTRE").'</div>';

			$h .= '<div class="quotation-duel-zone is-right">';
				$h .= $this->getAreaDropdown($eStructure, $filters, $comparison, $area, $second);
				$h .= '<div class="quotation-duel-meta">';

					if($second === QuotationSetting::COUNTRY_SPLIT) {
						$h .= s("référence nationale, toutes régions confondues");
					} else {
						$h .= p("{value} producteur", "{value} producteurs", $this->getZoneRespondents($comparison, $second));
					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		if($duel['quotations'] === 0) {
			return $h.$this->getEmpty(
				$filters,
				$cSectorAll,
				$this->urlDuel($eStructure, $comparison, ['sector' => NULL] + $filters, $area, $second),
				[$this->getZoneName($comparison, $area), $this->getZoneName($comparison, $second, TRUE)]
			);
		}

		return $h.$this->getComparison($eStructure, $filters, $comparison, $duel, $area, $second, $cSectorAll);

	}

	/**
	 * La tête de la page d'une zone, sur l'écran d'une ferme : le nom de la zone, le retour au
	 * classement et le relevé de la zone à télécharger. La roue est celle des relevés de prix,
	 * sous la même condition que sur les écrans voisins (`SuggestionUi::getTitle()`).
	 */
	public function getAreaTitle(\structure\Structure $eStructure, array $filters, array $comparison, string $area): string {

		return \main\DesignUi::getPageHeader(
			encode($this->getZoneName($comparison, $area)),
			back: $this->urlBase($eStructure).'/regions',
			tools: $this->getAreaDownload($eStructure, $filters, $comparison, $area, 'btn-outline-secondary'),
			settings: ($eStructure['consentData'] === TRUE) ? new SuggestionUi()->getActions($eStructure) : ''
		);

	}

	/**
	 * Le relevé de la zone à télécharger. Rien pour le réseau : son document est celui qu'il
	 * envoie à ses fermes, pas le relevé d'une région.
	 */
	private function getAreaDownload(\structure\Structure $eStructure, array $filters, array $comparison, string $area, string $btn = 'btn-outline-primary'): string {

		if($comparison['communityArea'] === $area) {
			return '';
		}

		return PdfUi::getLink($eStructure, ['area' => $area] + $filters, btn: $btn);

	}

	/**
	 * L'effectif d'une zone du duel. Le réseau n'est pas une clé de `areas`.
	 */
	private function getZoneRespondents(array $comparison, string $area): int {

		if($comparison['communityArea'] === $area) {
			return $comparison['community']['respondents'];
		}

		return $comparison['areas'][$area]['respondents'] ?? 0;

	}

	/**
	 * Le choix de la zone comparée, la zone fixe exclue.
	 */
	private function getAreaDropdown(\structure\Structure $eStructure, array $filters, array $comparison, string $area, string $second): string {

		$options = [QuotationSetting::COUNTRY_SPLIT => $this->getZoneName($comparison, QuotationSetting::COUNTRY_SPLIT, chip: TRUE)];

		foreach($comparison['areas'] as $code => $row) {

			if((string)$code !== $area) {
				$options[$code] = $row['name'];
			}

		}

		$h = '<a class="quotation-duel-chip" data-dropdown="bottom-end">'.encode($options[$second] ?? $this->getZoneName($comparison, $second, chip: TRUE)).'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Comparer à").'</div>';

			foreach($options as $code => $name) {
				$h .= '<a href="'.$this->urlDuel($eStructure, $comparison, $filters, $area, (string)$code).'" class="dropdown-item'.(((string)$code === $second) ? ' selected' : '').'">'.encode($name).'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La synthèse et le tableau qui compare deux zones, cotation par cotation.
	 *
	 * Sans les zones elles-mêmes : c'est la page de zone qui les pose, elle seule
	 * sait laquelle se change et laquelle est le sujet.
	 *
	 * ⚠️ Les phrases s'accordent au sujet : une région est « plus chère », un réseau
	 * ou un groupe « plus cher ». Deux jeux de chaînes entières et non un accord
	 * assemblé, que la traduction ne saurait pas suivre.
	 */
	private function getComparison(\structure\Structure $eStructure, array $filters, array $comparison, array $duel, string $first, string $second, \Collection $cSectorAll): string {

		$community = ($comparison['communityArea'] === $first);

		$body = '';

		// L'agencement d'origine, chiffre à gauche, texte sur deux lignes à droite,
		// mais sans fond ni bordure : c'est la couleur de fond qui a été refusée, pas
		// la disposition.
		$body .= '<div class="quotation-duel-summary">';

			$figureColor = (abs(round($duel['gap'] * 100)) < 1) ?
				'var(--color-neutral)' :
				'var(--quotation-'.(($duel['gap'] > 0) ? 'above' : 'below').')';

			$body .= '<div class="quotation-duel-figure" style="color: '.$figureColor.'">'.ChartUi::getGap($duel['gap']).'</div>';

			$body .= '<div>';

				$body .= '<p class="mb-0">';

					// ⚠️ Trois directions et non deux : un écart médian qui s'arrondit à « = »
					// n'est ni plus cher ni moins cher, et la phrase affirmait « plus chère »
					// à côté d'un chiffre qui disait le contraire. Le seuil est celui de
					// `ChartUi::getGap()`, sans quoi le texte et le chiffre pourraient
					// diverger d'un arrondi.
					$flat = (abs(round($duel['gap'] * 100)) < 1);

					if($flat) {
						$direction = s("au même niveau que");
					} else if($community) {
						$direction = ($duel['gap'] > 0) ? s("plus cher que") : s("moins cher que");
					} else {
						$direction = ($duel['gap'] > 0) ? s("plus chère que") : s("moins chère que");
					}

					// Le réseau se nomme par son type dans la phrase : son nom est déjà en
					// titre et dans le jeton juste au-dessus.
					$subject = $community ?
						mb_ucfirst(\structure\StructureUi::getText($eStructure, 'the')) :
						'<b>'.encode($this->getZoneName($comparison, $first)).'</b>';

					$body .= s("{first} est {direction} {second}, en écart médian sur les {count} cotations comparées des deux côtés.", [
						'first' => $subject,
						'second' => '<b>'.encode($this->getZoneName($comparison, $second)).'</b>',
						'direction' => $direction,
						'count' => '<b>'.$duel['quotations'].'</b>',
					]);

				$body .= '</p>';

				$values = ['below' => $duel['below'], 'above' => $duel['above']];

				$body .= '<p class="mb-0 color-muted">'.($community ?
					s("Moins cher sur {below}, plus cher sur {above}.", $values) :
					s("Moins chère sur {below}, plus chère sur {above}.", $values)
				).'</p>';

			$body .= '</div>';

		$body .= '</div>';

		// ⚠️ Le châssis de « Les prix du moment » (`Table.u.php:53`) : le titre de
		// filière **hors** du tableau, puis un tableau blanc par filière avec son propre
		// en-tête. Un seul tableau à lignes de filière obligeait à relire l'en-tête de
		// mémoire après trente lignes, et les deux écrans ne se ressemblaient pas.
		foreach($cSectorAll as $eSector) {

			$sectorLines = array_filter(
				$duel['lines'],
				fn(array $line) => $line['eQuotation']['sector']['id'] === $eSector['id']
			);

			if($sectorLines === []) {
				continue;
			}

			$body .= '<div class="quotation-sector">';

				$body .= '<div class="quotation-sector-head">';
					$body .= '<h2>'.SectorUi::getLabel($eSector).' '.\main\DesignUi::getCounter(count($sectorLines)).'</h2>';
				$body .= '</div>';

				$body .= $this->getComparisonTable($filters, $sectorLines, $this->getZoneName($comparison, $first), $this->getZoneName($comparison, $second));

			$body .= '</div>';

		}

		$legend = [
			'first' => $community ? mb_ucfirst(\structure\StructureUi::getText($eStructure, 'the')) : encode($this->getZoneName($comparison, $first)),
			'second' => encode($this->getZoneName($comparison, $second)),
		];

		if($community) {
			$body .= $this->getLegend(s("{first} est plus cher que {second}", $legend), s("{first} est moins cher", $legend));
		} else {
			$body .= $this->getLegend(s("{first} est plus chère que {second}", $legend), s("{first} est moins chère", $legend));
		}

		// La note dit l'ordre du tableau : sans elle, un lecteur qui cherche une cotation
		// précise ne sait pas si la liste est rangée par écart ou par nom.
		$body .= '<p class="util-annotation">'.s("Les {count} cotations comparées, par filière et par espèce.", ['count' => $duel['quotations']]).'</p>';

		// À même la page, sans util-card : le duel n'est pas un bloc parmi d'autres, il
		// est toute la vue.
		return $body;

	}

	/**
	 * Le tableau d'une filière : deux zones, une ligne par cotation.
	 */
	private function getComparisonTable(array $filters, array $lines, string $firstName, string $secondName): string {

		// ⚠️ `util-table` et non `table` : le même châssis que « Les prix du moment », la
		// matrice et la fiche d'une cotation. C'était le seul tableau de prix de la
		// mercuriale à rester un `table`. `util-overflow` pour la même raison que la
		// matrice.
		$h = '<div class="util-overflow">';

			$h .= '<div class="util-table util-table-even util-table-hover util-table-plain quotation-duel-table" style="grid-template-columns: minmax(12rem, 1fr) minmax(6rem, auto) minmax(6rem, auto) minmax(4rem, auto)">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Cotation").'</div>';
					$h .= '<div class="text-end">'.$this->getAreaHeader($firstName, $filters).'</div>';
					$h .= '<div class="text-end">'.$this->getAreaHeader($secondName, $filters).'</div>';
					$h .= '<div class="text-end">'.s("Écart").'</div>';
				$h .= '</div>';

				foreach($lines as $line) {

					$eQuotation = $line['eQuotation'];

					$h .= '<div class="util-table-row">';
						$h .= $this->getQuotationCell($eQuotation);
						$h .= '<div class="quotation-matrix-price text-end">'.$this->getComparisonPrice($line['first'], $line['firstConfidence']).'</div>';
						$h .= '<div class="quotation-matrix-price text-end">'.$this->getComparisonPrice($line['second'], $line['secondConfidence']).'</div>';
						$h .= '<div class="quotation-matrix-price text-end">'.ChartUi::getGapChip($line['gap']).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un prix du tableau : en gras, avec sa marque de confiance.
	 *
	 * La marque est celle de `Table.u.php`, et elle est rendue par lui : deux dessins
	 * de la même échelle divergeraient au premier ajustement.
	 */
	private function getComparisonPrice(float $price, int $confidence): string {

		$h = '<b>'.\util\TextUi::money($price).'</b>';
		$h .= $this->getConfidenceMark($confidence);

		return $h;

	}

	private function getConfidenceMark(int $confidence): string {

		if($this->eCollect->notEmpty()) {
			return '';
		}

		return new TableUi()->getConfidenceMark(QuotationSetting::getConfidenceLevel($confidence));

	}

	/**
	 * Le nom d'une zone dans le duel.
	 *
	 * Le réseau par son nom, lu dans son panier : `QuotationSetting::getAreaName()`
	 * rend l'id d'une zone de réseau, un réglage ne lisant pas la base.
	 *
	 * ⚠️ « France entière » **seulement dans le jeton de la zone comparée**, où il fait
	 * face à une région et où le nom seul se lirait comme une région de plus. Partout
	 * ailleurs (en-tête de colonne, synthèse, légende, PDF), c'est « France », comme
	 * sur les trois autres écrans.
	 */
	private function getZoneName(array $comparison, string $area, bool $chip = FALSE): string {

		if($comparison['communityArea'] === $area) {
			return $comparison['community']['name'];
		}

		if($chip and $area === QuotationSetting::COUNTRY_SPLIT) {
			return s("France entière");
		}

		return QuotationSetting::getAreaName($area);

	}

	/**
	 * Un en-tête de colonne de zone : le nom, et l'assiette dessous.
	 *
	 * ⚠️ Un seul libellé et non deux formes que le CSS départage : la matrice affiche
	 * les sigles à toutes largeurs, décidé le 29/08. Émettre les deux donnait « OCCOCC »
	 * dès que l'appelant passait le même mot aux deux paramètres.
	 */
	private function getAreaHeader(string $name, array $filters): string {

		$h = '<span>'.encode($name).'</span>';
		$h .= '<div class="quotation-area-taxes">'.(($filters['type'] === Reference::PRO) ? s("Prix HT") : s("Prix TTC")).'</div>';

		return $h;

	}

	/**
	 * Le nom d'une cotation, dans la forme de « Les prix du moment ».
	 *
	 * « Ail sec par kg » et non « Ail sec / kg » : c'est ce que rend `Table.u.php:338`,
	 * et deux écrans voisins qui nomment la même chose de deux façons obligent à
	 * réapprendre à lire en changeant d'onglet.
	 */
	private function getQuotationName(Quotation $eQuotation, ?string $name = NULL): string {

		$h = encode($name ?? $eQuotation['name']);
		$h .= ' <span class="quotation-table-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</span>';

		return $h;

	}

	/**
	 * La cellule du nom d'une ligne, avec la vignette de son espèce (`TableUi::getVignette()`).
	 */
	private function getQuotationCell(Quotation $eQuotation): string {

		$name = '<div class="quotation-table-name">'.$this->getQuotationName($eQuotation, $eQuotation['name']).'</div>';

		return '<div>'.TableUi::getVignette($eQuotation, $name).'</div>';

	}

	/**
	 * La clé de lecture des couleurs du duel, phrases déjà accordées.
	 *
	 * Le tableau est entièrement coloré : sans légende, rien ne dit ce que les deux
	 * teintes veulent dire, et le lecteur doit le deviner d'une ligne à l'autre.
	 */
	private function getLegend(string $above, string $below): string {

		$h = '<div class="util-annotation quotation-gap-legend">';

			$h .= '<span>'.ChartUi::getGapChip(0.05).' '.$above.'</span>';
			$h .= '<span>'.ChartUi::getGapChip(-0.05).' '.$below.'</span>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'adresse de l'écran des régions : celle de la collecte sur un réseau, dont l'écran est
	 * un onglet, celle de la ferme ailleurs. Le choix se fait ici et nulle part ailleurs.
	 */
	private function urlBase(\structure\Structure $eStructure): string {

		return $this->eCollect->notEmpty() ?
			CollectUi::url($eStructure, $this->eCollect) :
			QuotationUi::url($eStructure);

	}

	/**
	 * L'adresse du duel entre deux zones.
	 *
	 * Sur la page d'un réseau, la zone fixe est implicite et l'adresse ne porte que la
	 * zone opposée ; sur celle d'une ferme, elle porte la région puis la zone opposée.
	 */
	private function urlDuel(\structure\Structure $eStructure, array $comparison, array $filters, string $first, string $second): string {

		if($comparison['communityArea'] === $first) {
			return $this->urlArea($eStructure, $filters, $second);
		}

		return $this->urlArea($eStructure, $filters, $first, $second);

	}

	/**
	 * L'adresse de la page d'une zone, filtres conservés.
	 */
	private function urlArea(\structure\Structure $eStructure, array $filters, string $area, ?string $second = NULL): string {

		$query = [
			'type' => $filters['type'],
			'organic' => $filters['organic'],
		];

		if(($filters['sector'] ?? NULL) !== NULL) {
			$query['sector'] = $filters['sector'];
		}

		if($second !== NULL) {
			$query['second'] = $second;
		}

		return $this->urlBase($eStructure).'/regions/'.$area.'?'.http_build_query($query);

	}

	private function url(\structure\Structure $eStructure, array $filters, string $view, array $change): string {

		$query = [
			'type' => $change['type'] ?? $filters['type'],
			'organic' => $change['organic'] ?? $filters['organic'],
			'view' => $view,
		];

		$sector = array_key_exists('sector', $change) ? $change['sector'] : ($filters['sector'] ?? NULL);

		if($sector !== NULL) {
			$query['sector'] = $sector;
		}

		return $this->urlBase($eStructure).'/regions?'.http_build_query($query);

	}

}
?>
