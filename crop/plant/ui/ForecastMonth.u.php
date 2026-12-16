<?php
namespace plant;

/**
 * La tête du prévisionnel financier : les chiffres clés de la saison de la page, puis son plan de culture mois par
 * mois, ses voisines en regard, et la part de chaque espèce. On change de saison par le sélecteur de la page.
 */
class ForecastMonthUi {

	public function __construct() {

		\Asset::css('main', 'chart.css');
		\Asset::js('main', 'chart.js');
		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

	}

	public function get(\structure\Structure $eStructure, int $species, int $season, array $month, array $monthTotals): string {

		$h = $this->getFigures($eStructure, $species, $season, $month, $monthTotals);
		$h .= $this->getSeason($eStructure, $season, $month, $monthTotals);

		return $h;

	}

	/**
	 * Le nombre d'espèces compte celles du tableau de la saison. Sans objectif de vente ni plan de culture chiffrés, la
	 * rangée ne montre rien, pas même les cultures sans rendement (décidé le 2026-12-03).
	 */
	public function getFigures(\structure\Structure $eStructure, int $species, int $season, array $month, array $monthTotals): string {

		// Le bloc vide reste dans la page : la réponse d'une saisie rapide le remplace par son id (forecast.v.php)
		if($monthTotals['forecastTotal'] === 0.0 and $monthTotals['plannedTotal'] === 0.0) {
			return '<div id="forecast-month-figures"></div>';
		}

		// Les tuiles ne disent pas leur base : les colonnes du tableau la portent (décidé le 2026-12-02)
		$figures = [
			$this->getFigure(s("Objectifs de vente"), $this->getMoney($monthTotals['forecastTotal'])),
			$this->getFigure(s("Plan de culture"), $this->getMoney($monthTotals['plannedTotal']), $this->getGap($monthTotals['gap'])),
			$this->getFigure(s("Espèces"), $species),
		];

		if($month['withoutYield'] > 0) {
			$figures[] = \main\DesignUi::getFigure(p("{value} culture", "{value} cultures", $month['withoutYield']), s("Manque un rendement"), \structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, $season), 'todo', labelTop: TRUE);
		}

		return \main\DesignUi::getFigures($figures, 'mb-2', layout: 'overflow-touch', id: 'forecast-month-figures');

	}

	/**
	 * Le bloc de la saison. Il ne montre rien quand le plan de culture est vide faute de rendement (la tuile des cultures
	 * sans rendement le dit déjà et mène au plan de culture), ni quand trop peu d'espèces à objectif ont des séries et que
	 * le plan de culture ne dit rien de la saison : aucune phrase n'y invite à ajouter des séries (décidé le 2026-12-03).
	 * Quand le plan de culture a un total dont aucun mois ne porte un euro, faute d'une culture qui ait à la fois une
	 * semaine de récolte prévue et un prix, la phrase et son bouton prennent la place des graphiques, et le bloc lui-même
	 * passe en util-block-todo plutôt que d'en porter un.
	 */
	public function getSeason(\structure\Structure $eStructure, int $season, array $month, array $monthTotals): string {

		$plannedTotal = $monthTotals['plannedTotal'];
		$withoutYield = ($plannedTotal === 0.0 and $month['withoutYield'] > 0);
		$withoutMonth = ($plannedTotal > 0 and $monthTotals['months'] === []);
		$withoutSeries = ($withoutYield === FALSE and ($plannedTotal === 0.0 or $withoutMonth) and $month['mostlyUncultivated']);

		// Sans cadre ni marge, le bloc reste dans la page : la réponse d'une saisie rapide le remplace par son id (forecast.v.php)
		if($withoutYield or $withoutSeries) {
			return '<div id="forecast-month-season"></div>';
		}

		$h = '<div id="forecast-month-season" class="'.($withoutMonth ? 'util-block-todo' : 'util-block').' mb-2">';

			if($plannedTotal === 0.0) {

				$h .= '<p>'.s("Nous ne pouvons pas encore estimer ce que votre plan de culture vous rapportera cette saison. Il faut pour cela des séries, et un prix de vente pour leurs espèces.").'</p>';

			} else if($withoutMonth) {

				// Ni barre ni axe à dessiner : les semaines de récolte sont saisies au plan de culture, comme les rendements
				$h .= '<p>'.s("Aucune de vos cultures n'a à la fois une semaine de récolte prévue et un prix de vente. Sans les deux, nous ne pouvons pas répartir mois par mois ce que votre plan de culture vous rapportera.").'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, $season).'" class="btn">'.s("Voir le plan de culture").'</a>';

			} else {

				$h .= $this->getCharts($season, $monthTotals);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les barres de la saison, ses voisines en lignes très claires à leurs dates (`UtilChart.createSeason()`), et
	 * l'anneau à côté, sur toute la hauteur du bloc. Une voisine s'interrompt sur un mois à 0 €, et ne se dessine
	 * ni ne se nomme quand l'axe ne lui en laisse aucun autre (décidé le 2026-11-30).
	 */
	protected function getCharts(int $season, array $monthTotals): string {

		$round = fn(array $values) => array_values(array_map(fn(float $value) => round($value), $values));

		$neighbour = function(int $season, array $values) use($round): ?array {

			$values = array_map(fn(float $value) => ($value > 0) ? $value : NULL, $round($values));

			if(array_filter($values) === []) {
				return NULL;
			}

			return [
				'label' => s("Saison {value}", $season),
				'values' => $values,
			];

		};

		$labels = array_map(fn(string $month) => \util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'), $monthTotals['months']);

		$chart = [
			$monthTotals['months'],
			$labels,
			['label' => s("Saison {value}", $season), 'values' => $round($monthTotals['planned'])],
			$neighbour($season - 1, $monthTotals['previous']),
			$neighbour($season + 1, $monthTotals['next']),
		];

		$arguments = implode(', ', array_map(fn($value) => json_encode($value), $chart));

		$h = '<div class="analyze-charts analyze-charts-compact">';

			$h .= '<div class="analyze-pie">';
				$h .= '<h5>'.s("Plan de culture cette saison").'</h5>';
				$h .= '<div class="analyze-bar">';
					$h .= '<div class="forecast-month-chart">';
						$h .= '<canvas '.attr('onrender', 'UtilChart.createSeason(this, '.$arguments.')').'></canvas>';
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			// Au téléphone, les barres restent seules : la part de chaque espèce se lit dans le tableau
			$h .= '<div class="hide-sm-down">';
				$h .= new \main\ChartUi()->buildPie(
					NULL,
					$monthTotals['cPlant'],
					'planned',
					fn($ePlant) => $ePlant['name']
				);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart en encre neutre : un plan de culture sous l'objectif n'est pas une faute. Rien quand il n'y a pas
	 * d'objectif, de plan de culture, ou quand l'écart arrondi est nul.
	 */
	protected function getGap(?int $gap): string {

		if($gap === NULL or $gap === 0) {
			return '';
		}

		// Le trait d'union d'un négatif, comme TextUi::number() et la variation de l'accueil (DashboardUi::getPercent())
		$sign = ($gap > 0) ? '+' : '-';

		return '<div class="util-figure-variation">'.s("{value} % des objectifs", $sign.abs($gap)).'</div>';

	}

	protected function getMoney(float $value): string {
		return ($value > 0) ? \util\TextUi::money($value, precision: 0) : ForecastUi::getNone();
	}

	protected function getFigure(string $label, string $value, string $more = ''): string {
		return \main\DesignUi::getFigure($value, $label, labelTop: TRUE, more: $more);
	}

	/**
	 * Les chiffres clés de `getFigures()`, pour `\main\PdfUi::getFigures()` : la tête de la saison dans le PDF. Le plan de
	 * culture est le total de la dernière ligne du tableau : le PDF ne l'imprime pas une seconde fois dans sa tête.
	 */
	public function getPdfFigures(int $species, array $month, array $monthTotals): array {

		$figures = [
			[$this->getMoney($monthTotals['forecastTotal']), s("Objectifs de vente")],
			[$species, s("Espèces")],
		];

		if($month['withoutYield'] > 0) {
			$figures[] = [p("{value} culture", "{value} cultures", $month['withoutYield']), s("Manque un rendement")];
		}

		return $figures;

	}

}
?>
