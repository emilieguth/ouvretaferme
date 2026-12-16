<?php
namespace plant;

/**
 * L'onglet Réalisé du prévisionnel financier : ce que la saison a vendu, hors taxes, face aux objectifs de vente et au
 * plan de culture (`ForecastSoldLib::getBySeason()`).
 */
class ForecastSoldUi {

	public function __construct() {

		\Asset::css('plant', 'forecast.css');
		\Asset::css('main', 'chart.css');
		\Asset::js('main', 'chart.js');
		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

	}

	/**
	 * L'adresse de l'écran, avec le tri du tableau quand il y en a un.
	 */
	public static function url(\structure\Structure $eStructure, int $season, \Search $search): string {

		$url = \structure\StructureUi::urlCultivationForecastSold($eStructure, season: $season);

		return ($search->getSort() === NULL) ? $url : \util\HttpUi::setArgument($url, 'sort', $search->getSort());

	}

	/**
	 * Le tableau seul, rendu trié sans quitter la page (`series/forecastSold:list`).
	 */
	public static function urlList(\structure\Structure $eStructure, int $season): string {
		return '/series/forecastSold:list?id='.$eStructure['id'].'&season='.$season;
	}

	public function get(\structure\Structure $eStructure, int $season, array $sold, \Search $search): string {

		$groups = array_filter($sold['groups'], fn(array $group) => $group['plants'] !== []);

		if($groups === []) {

			// Seul un membre qui analyse les ventes arrive ici, la phrase ne distingue pas de visiteur. Analyser les ventes
			// ne donne pas le droit d'en saisir : le bouton suit celui de l'écran des ventes
			$button = new \selling\Sale(['structure' => $eStructure])->assertCreate() ?
				'<a href="/selling/sale:createCollection?structure='.$eStructure['id'].'" class="btn btn-primary">'.s("Saisir une vente").'</a>' :
				'';

			return \main\DesignUi::getBlockEmpty(s("Rien à comparer sur cette saison"), s("Le réalisé compare les ventes livrées de chaque espèce aux objectifs de vente et au plan de culture."), $button);

		}

		$h = $this->getFigures($sold['totals']);
		$h .= $this->getSeason($sold['months'], $sold['season'], count($sold['groups'][ForecastSoldLib::GOAL]['plants']));
		$h .= \main\DesignUi::getTitle('h3', s("Par espèce"));

		$h .= $this->getList($eStructure, $season, $sold['groups'], $sold['cPlant'], $search, $eStructure->hasVat());

		return $h;

	}

	/**
	 * Les tuiles de la saison : les objectifs de vente, le plan de culture des mois jusqu'au mois en cours et le
	 * réalisé, un titre et un montant chacune. La colonne du tableau garde le plan de la saison.
	 */
	public function getFigures(array $totals): string {

		return \main\DesignUi::getFigures([
			$this->getFigure(s("Objectifs de vente"), $totals['forecast'], $totals['forecast'] > 0),
			$this->getFigure(s("Plan de culture à date"), $totals['plannedToDate'], $totals['plannedToDate'] > 0),
			// Comme la colonne Ventes : le tiret dit une saison sans vente, un réalisé nul ou négatif s'écrit comme tel
			$this->getFigure(s("Réalisé"), $totals['sold'], $totals['sold'] !== NULL),
		], 'mb-2', layout: 'overflow-touch', id: 'forecast-sold-figures');

	}

	protected function getFigure(string $label, ?float $value, bool $filled): string {
		return \main\DesignUi::getFigure($filled ? \util\TextUi::money($value, precision: 0) : ForecastUi::getNone(), $label, labelTop: TRUE);
	}

	/**
	 * Le graphique de la saison, sur les espèces qui ont un objectif de vente ou un plan de culture, celles du premier
	 * groupe du tableau. Le réalisé en barres et le plan de culture en repère, mois par mois puis cumulés.
	 * Les deux vues sont deux panneaux d'une rangée tabs, sans identifiant : l'écran rouvre sur « Par mois ».
	 */
	public function getSeason(array $months, array $season, int $plants): string {

		if($plants === 0) {
			return '';
		}

		$labels = array_map(fn(string $month) => \util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'), $months);

		$title = p("L'espèce qui a un objectif", "Les {value} espèces qui ont un objectif", $plants);

		$h = '<div class="tabs">';

			$h .= \main\DesignUi::getTitle('h3', s("La saison"), '<span class="tabs-item tabs-sm">'.\main\DesignUi::getTabItem('month', s("Par mois"), TRUE).\main\DesignUi::getTabItem('cumulated', s("Cumulé")).'</span>');

			foreach(['month' => $season['monthly'], 'cumulated' => $season['cumulated']] as $tab => $series) {

				$h .= '<div class="tab-panel'.($tab === 'month' ? ' selected' : '').'" data-tab="'.$tab.'">';
					$h .= '<div class="util-block mb-2">';
						$h .= '<h5 class="text-center">'.$title.'</h5>';
						$h .= '<div class="analyze-bar">';
							$h .= '<canvas '.attr('onrender', 'UtilChart.createSeasonReferences(this, '.$this->getSeasonArguments($months, $labels, $series).')').'></canvas>';
						$h .= '</div>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les arguments de `UtilChart.createSeasonReferences()`, à l'euro. Un mois à venir du réalisé reste NULL : ses
	 * barres s'arrêtent au mois en cours. Un plan de culture nul sur toute la saison n'est pas passé, pour ne pas tracer
	 * un repère à zéro.
	 */
	protected function getSeasonArguments(array $months, array $labels, array $series): string {

		$round = fn(array $values) => array_map(fn(?float $value) => ($value === NULL) ? NULL : (int)round($value), array_values($values));

		return implode(', ', array_map(json_encode(...), [
			$months,
			$labels,
			['label' => s("Réalisé"), 'values' => $round($series['sold'])],
			array_values(array_filter([
				['label' => s("Plan de culture"), 'values' => $round($series['planned']), 'dashed' => FALSE],
			], fn(array $reference) => array_filter($reference['values']) !== [])),
		]));

	}

	/**
	 * Le tableau par espèce, en deux groupes : les espèces qui ont un objectif de vente ou un plan de culture, puis
	 * celles qui n'ont que des ventes ; un groupe sans espèce n'a pas de titre. Chaque espèce tient en un rang, que la carte du
	 * téléphone reprend. L'intitulé d'une colonne la trie dans chaque groupe, par `series/forecastSold:list`, qui ne
	 * remplace que le tableau, comme dans la Saisie ; un montant se lit d'abord par le plus élevé. Au téléphone, le rang
	 * des intitulés est masqué par les cartes, et le tri avec lui.
	 */
	public function getList(\structure\Structure $eStructure, int $season, array $groups, \Collection $cPlant, \Search $search, bool $hasVat = FALSE): string {

		$groups = array_filter($groups, fn(array $group) => $group['plants'] !== []);

		$url = \structure\StructureUi::urlCultivationForecastSold($eStructure, season: $season);
		$ajax = self::urlList($eStructure, $season);

		// Les deux prévus gardent l'icône qu'ils portent dans la Saisie : à la taille du texte dans la tête des cartes du
		// téléphone ; dans le tableau, à la taille des en-têtes de groupe de la Saisie et dans le rang de la bande des
		// prix, au-dessus de leur colonne, pour que le rang des intitulés ne porte que des intitulés
		$goal = ForecastUi::getGoalIcon('forecast-icon-title').' '.s("Objectif de vente");
		$cultivated = ForecastUi::getCultivatedIcon('forecast-icon-title').' '.s("Plan de culture");
		// Chez une structure redevable de la TVA, le prix aux particuliers est toutes taxes comprises, celui aux
		// professionnels hors taxes, comme dans la Saisie et dans les mots des prix d'un produit
		$taxes = fn(string $for) => $hasVat ? ' <span class="util-annotation">'.\product\ProductUi::getTaxes($for).'</span>' : '';

		$goalBand = '<div class="forecast-icon-above">'.ForecastUi::getGoalIcon('forecast-icon-head').'</div>';
		$cultivatedBand = '<div class="forecast-icon-above">'.ForecastUi::getCultivatedIcon('forecast-icon-head').'</div>';

		$h = '<table id="forecast-sold-list" class="util-table-stack util-table-stack-equal util-table-stack-equal-head util-list-cards forecast-list">';

			$h .= '<thead class="thead-sticky">';
				// Au téléphone, les noms des valeurs de chaque carte, une fois au-dessus de toutes (util-table-stack-equal-head)
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					$h .= '<th>'.$goal.'</th>';
					$h .= '<th>'.$cultivated.'</th>';
					$h .= '<th>'.s("Ventes").'</th>';
				$h .= '</tr>';
				// Les prix prennent l'en-tête de groupe de la Saisie ; les deux prévus, une colonne chacun, gardent leur icône
				$h .= '<tr class="util-table-groups">';
					$h .= '<th colspan="3"></th>';
					$h .= '<th>'.$goalBand.'</th>';
					$h .= '<th>'.$cultivatedBand.'</th>';
					$h .= '<th></th>';
					$h .= ForecastUi::getGroupHead(2, '', '', s("Prix moyen"), s("Constatés sur vos ventes"));
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th>'.$search->linkSort('plant', s("Espèce"), url: $url, ajax: $ajax).'</th>';
					$h .= '<th class="text-end">'.s("Cumul des ventes").'</th>';
					$h .= '<th class="text-end">'.$search->linkSort('forecast', s("Objectif de vente"), SORT_DESC, $url, $ajax).'</th>';
					$h .= '<th class="text-end">'.$search->linkSort('planned', s("Plan de culture"), SORT_DESC, $url, $ajax).'</th>';
					// La piste de la pastille d'écart, vide ici, tient l'intitulé au-dessus de ses montants
					$h .= '<th class="text-end"><div class="forecast-sold"><span>'.$search->linkSort('sold', s("Ventes"), SORT_DESC, $url, $ajax).'</span></div></th>';
					$h .= '<th class="text-end util-table-group-rule color-private">'.s("Particuliers").$taxes('private').'</th>';
					$h .= '<th class="text-end color-pro">'.s("Professionnels").$taxes('pro').'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as $group => ['sold' => $sold, 'plants' => $plants]) {

				$h .= '<tbody class="tbody-group tbody-group-head">';
					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="6">';
							$h .= self::getGroupName($group).' '.\main\DesignUi::getCounter(count($plants));
							// Comme la tuile et la colonne : dès qu'une espèce a une vente, des avoirs qui l'effacent écrivent 0 €
							if(array_any($plants, fn(array $row) => $row['sold'] !== NULL)) {
								$h .= ' <span class="util-annotation">'.s("{value} réalisés", \util\TextUi::money($sold, precision: 0)).'</span>';
							}
						$h .= '</td>';
						// Le filet du groupe des prix traverse le titre, pour descendre d'un seul tenant de la bande au dernier rang
						$h .= '<td colspan="2" class="util-table-group-rule util-table-stack-table-only"></td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub">';
					foreach($plants as $plantId => $row) {
						$h .= $this->getPlant($cPlant[$plantId], $row, $hasVat);
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	protected static function getGroupName(string $group): string {

		return match($group) {
			ForecastSoldLib::GOAL => s("Avec un objectif"),
			ForecastSoldLib::WITHOUT => s("Sans objectif"),
		};

	}

	protected function getPlant(Plant $ePlant, array $row, bool $hasVat): string {

		$taxes = fn(string $for) => $hasVat ? ' '.\product\ProductUi::getTaxes($for) : '';

		$h = '<tr class="tr-sub util-table-stack-lead">';
			$h .= '<td class="td-min-content td-vertical-align-middle">'.PlantUi::getVignette($ePlant, '2rem').'</td>';
			$h .= '<td class="util-list-subject td-vertical-align-middle"><b>'.encode($ePlant['name']).'</b></td>';
			$h .= '<td class="text-end td-vertical-align-middle util-table-stack-table-only">'.$this->getCurve($row).'</td>';
			$h .= '<td class="text-end td-vertical-align-middle" data-label="'.s("Objectif de vente").'">'.$this->getAmount($row['forecast']).'</td>';
			$h .= '<td class="text-end td-vertical-align-middle" data-label="'.s("Plan de culture").'">'.$this->getAmount($row['planned']).'</td>';
			$h .= '<td class="text-end td-vertical-align-middle" data-label="'.s("Ventes").'">';
				// Le tiret dit une espèce sans vente ; un réalisé nul ou négatif, quand les avoirs égalent ou dépassent les ventes,
				// s'écrit comme tel
				// L'écart au plan de culture à date, celui des mois jusqu'au mois en cours, dans une piste de largeur fixe
				// pour que les montants tombent sur le même bord. La colonne voisine porte le plan de la saison entière : le
				// menu de la pastille donne le montant auquel elle compare. Sans vente, l'écart n'existe pas : la place de la
				// pastille reste vide et le tiret du montant ouvre le même menu, seul endroit qui donne le plan à date de l'espèce
				$h .= '<div class="forecast-sold">';
					if($row['sold'] !== NULL) {
						$h .= '<b class="forecast-figure font-lg">'.\util\TextUi::money($row['sold'], precision: 0).'</b>';
					} else {
						$none = ForecastUi::getNone();
						$h .= ($row['plannedToDate'] !== NULL) ? '<span data-dropdown="bottom" data-dropdown-hover="true">'.$none.'</span>' : $none;
					}
					if($row['plannedToDate'] !== NULL) {
						if($row['sold'] !== NULL) {
							$h .= '<span data-dropdown="bottom" data-dropdown-hover="true">'.$this->getGap(self::getGapValue($row['sold'], $row['plannedToDate'])).'</span>';
						}
						$h .= '<div class="dropdown-list">';
							$h .= '<div class="dropdown-text dropdown-info">'.s("Plan de culture à date").' <b>'.\util\TextUi::money($row['plannedToDate'], precision: 0).'</b></div>';
						$h .= '</div>';
					}
				$h .= '</div>';
			$h .= '</td>';
			$h .= '<td class="td-vertical-align-middle util-table-group-rule util-table-stack-table-only color-private">'.$this->getPrices($row['prices'][\selling\Sale::PRIVATE]).'</td>';
			$h .= '<td class="td-vertical-align-middle util-table-stack-table-only color-pro">'.$this->getPrices($row['prices'][\selling\Sale::PRO]).'</td>';
			// Second rendu des prix, pour la carte du téléphone : les deux canaux y vont côte à côte sur une rangée, ce que
			// le CSS ne peut pas tirer de deux colonnes du tableau. Sans data-label, qui en ferait une quatrième colonne à parts
			// égales : chaque moitié porte son nom, celui de la carte de la Saisie. Sans aucun prix, la carte n'a pas cette
			// rangée
			if($row['prices'][\selling\Sale::PRIVATE] !== [] or $row['prices'][\selling\Sale::PRO] !== []) {
				$h .= '<td class="util-table-stack-card-only util-table-stack-block">';
					$h .= '<div class="forecast-parts">';
						$h .= '<div class="color-private"><div class="util-annotation">'.s("Prix particulier").$taxes('private').'</div>'.$this->getPrices($row['prices'][\selling\Sale::PRIVATE]).'</div>';
						$h .= '<div class="color-pro"><div class="util-annotation">'.s("Prix pro").$taxes('pro').'</div>'.$this->getPrices($row['prices'][\selling\Sale::PRO]).'</div>';
					$h .= '</div>';
				$h .= '</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La marche des ventes cumulées de l'espèce vers ses deux prévus : le plan de culture en repère plein, l'objectif
	 * en tirets, comme sur le graphique de la saison. Au survol, chaque repère montre l'icône de sa colonne ; le cadre
	 * qui leur réserve la place est posé aussi sans repère, pour que toutes les courbes partent du même bord. Sans vente,
	 * rien n'est tracé.
	 */
	protected function getCurve(array $row): string {

		if($row['sold'] === NULL or round($row['sold']) <= 0.0) {
			return '';
		}

		$limits = [];

		if($row['planned'] !== NULL) {
			$limits[] = ['value' => $row['planned'], 'dashed' => FALSE, 'icon' => ForecastUi::getCultivatedIcon()];
		}

		if($row['forecast'] !== NULL) {
			$limits[] = ['value' => $row['forecast'], 'dashed' => TRUE, 'icon' => ForecastUi::getGoalIcon()];
		}

		return \main\DesignUi::getCurve(array_values($row['soldCumulated']), $limits, frame: TRUE);

	}

	/**
	 * Les prix moyens constatés d'un canal, un par unité vendue. Celui qui a un prix prévu dans la même unité porte à
	 * sa gauche un caret, vert au-dessus du prévu, rouge en dessous, et ouvre au survol ou au toucher le menu qui
	 * donne ce prix prévu et l'écart. Aucune conversion d'unité : sans prix prévu dans l'unité vendue, le prix est
	 * écrit seul.
	 */
	protected function getPrices(array $prices): string {

		if($prices === []) {
			return '<div class="text-end">'.ForecastUi::getNone().'</div>';
		}

		$h = '';

		foreach($prices as ['unit' => $eUnit, 'price' => $price, 'forecast' => $forecast]) {

			$unit = $eUnit->notEmpty() ? '<span class="util-annotation">'.\product\UnitUi::getBy($eUnit, short: TRUE).'</span>' : '';
			$value = '<span class="util-unit"><b class="font-lg">'.\util\TextUi::money(round($price, 2)).'</b>'.$unit.'</span>';

			$h .= '<div class="text-end">';

				if($forecast === NULL or $forecast <= 0) {
					$h .= $value;
				} else {

					$gap = self::getGapValue($price, $forecast);

					$h .= '<span class="forecast-price-compared" data-dropdown="bottom" data-dropdown-hover="true">';
						$h .= match($gap <=> 0) {
							1 => '<span class="color-success">'.\Asset::icon('caret-up-fill').'</span>',
							-1 => '<span class="color-danger">'.\Asset::icon('caret-down-fill').'</span>',
							0 => '',
						};
						$h .= $value;
					$h .= '</span>';
					$h .= '<div class="dropdown-list">';
						$h .= '<div class="dropdown-text dropdown-info">';
							$h .= s("Prix prévu").' <span class="util-unit"><b>'.\util\TextUi::money($forecast).'</b>'.$unit.'</span> '.$this->getGap($gap);
						$h .= '</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * L'écart d'un constaté à son prévu, en pourcentage arrondi à l'unité.
	 */
	protected static function getGapValue(float $value, float $reference): int {
		return (int)round(($value - $reference) / $reference * 100);
	}

	/**
	 * La pastille d'un écart. Vendre au-dessus du prévu est une bonne nouvelle pour qui vend. Un écart arrondi à zéro
	 * garde sa pastille, « = » sur le châssis nu : sans elle, un constaté égal au prévu ne se distinguerait plus d'un
	 * constaté sans prévu.
	 */
	protected function getGap(int $gap): string {

		if($gap === 0) {
			return \main\DesignUi::getVariation('=');
		}

		return \main\DesignUi::getVariation(s("{value} %", ($gap > 0 ? '+' : '-').abs($gap)), ($gap > 0) ? 'good' : 'bad');

	}

	protected function getAmount(?float $value): string {
		return ($value === NULL) ? ForecastUi::getNone() : '<span class="forecast-figure font-lg">'.\util\TextUi::money($value, precision: 0).'</span>';
	}

}
?>
