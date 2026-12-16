<?php
namespace structure;

/**
 * La page de la météo (L163, planche C) : le moment comme dans le menu, puis treize jours en courbes
 * du maximum et du minimum, la pluie en barres, une colonne par jour, et sous eux le détail du jour
 * ouvert. Au-delà du dernier jour du modèle lu, ECMWF prend le relais, nommé au-dessus de sa partie
 * (R1).
 *
 * Les pièces que le menu montre aussi viennent de `DashboardUi`, pour que le même jour se dessine
 * pareil aux deux endroits.
 */
class WeatherUi {

	public function __construct() {
		\Asset::css('structure', 'weather.css');
		\Asset::js('structure', 'weather.js');
	}

	public static function url(Structure $eStructure): string {
		return StructureUi::urlStructure($eStructure).'/meteo';
	}

	/**
	 * Le choix du modèle redessine toute la page (`view/member.v.php`) : tout ce qu'elle montre en
	 * dépend.
	 */
	public function getPage(Structure $eStructure, array $values): string {

		$h = '<div id="structure-weather-page" class="structure-weather">';

			$h .= new DashboardUi()->getNow($values);
			$h .= $this->getPeriod($eStructure, $values);
			$h .= $this->getOpen($eStructure, $values);

			if($values['member'] === NULL) {
				$h .= new DashboardUi()->getSource('structure-weather-source');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les modèles au-dessus de leurs jours, le tracé, puis la rangée des jours, sur la même grille d'une
	 * colonne par jour : le tracé n'a ni axe ni marge (`StructureWeather.createChart()`), donc chaque
	 * point tombe au milieu de sa colonne. Quand ses colonnes ne tiennent plus la rafale d'un jour, la
	 * période défile de côté plutôt que de les serrer (accepté avec la piste C) : chacune garde une largeur
	 * minimale, que `--days` multiplie par le nombre de jours, connu du seul PHP.
	 */
	private function getPeriod(Structure $eStructure, array $values): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');

		$chart = [
			'max' => array_column($values['days'], 'max'),
			'min' => array_column($values['days'], 'min'),
			'mm' => array_column($values['days'], 'mm'),
			'relay' => (count($values['parts']) > 1) ? $values['parts'][0]['days'] : NULL
		];

		$h = '<div class="structure-weather-period util-overflow" style="--days: '.count($values['days']).'">';

			$h .= $this->getModels($values);

			$h .= '<div class="structure-weather-period-chart">';
				$h .= '<canvas '.attr('onrender', 'StructureWeather.createChart(this, '.json_encode($chart).')').'></canvas>';
			$h .= '</div>';

			$h .= $this->getDays($eStructure, $values);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le modèle lu se choisit sur son étiquette, la première (L167). Celle du relais d'ECMWF reste une
	 * étiquette : on ne choisit pas un relais. Le menu porte le jour ouvert, donc les étiquettes se
	 * redessinent quand un autre jour s'ouvre (`view/structure.v.php`).
	 */
	public function getModels(array $values): string {

		$labels = MemberUi::p('viewWeatherModel')->values;

		$h = '<div class="structure-weather-period-models">';

			foreach($values['parts'] as $position => $part) {

				// La largeur se compte en jours, que seul le PHP connaît.
				$h .= '<div style="grid-column: span '.$part['days'].'">';
					$h .= ($position === 0) ?
						new DashboardUi()->getModel($values, 'weather') :
						'<span class="btn btn-badge btn-xs btn-readonly badge badge-neutral">'.$labels[$part['model']].'</span>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une colonne par jour, qui ouvre son détail dessous. Le jour ouvert le reste au clic : la page en
	 * montre toujours un.
	 */
	public function getDays(Structure $eStructure, array $values): string {

		$h = '<div class="structure-weather-period-days">';

			foreach($values['days'] as $day) {

				$selected = ($day['date'] === $values['day']['date']);

				$h .= '<a data-ajax="/structure/structure:weatherOpen?id='.$eStructure['id'].'&date='.$day['date'].'" data-ajax-method="get" class="structure-weather-period-day'.($selected ? ' selected' : '').'">';
					$h .= '<span class="structure-weather-day-name">'.\util\DateUi::getDayNameShort((int)date('N', strtotime($day['date']))).'</span>';
					$h .= '<span>'.(int)substr($day['date'], 8, 2).'</span>';
					$h .= \Asset::icon(new DashboardUi()->getSky($day['code']));
					// La rafale en pastille sous le ciel, sans l'icône du vent : treize colonnes ne la tiennent pas.
					if($day['gust'] !== NULL) {
						$h .= '<span class="badge '.($day['gustDanger'] ? 'badge-danger' : 'badge-neutral').' structure-weather-period-gust">'.s("{value} km/h", (int)round($day['gust'])).'</span>';
					}
					// Les millimètres dans la marque du menu, sans la goutte ni le risque : treize colonnes n'ont pas
					// la place de plus, et le risque se lit dans le détail du jour ouvert. À l'entier supérieur, comme
					// partout ailleurs (`DashboardUi::getMillimeters()`).
					if($day['mm'] !== NULL) {
						$h .= '<span class="badge badge-tint structure-weather-mm structure-weather-period-mm">'.s("{value} mm", (int)ceil($day['mm'])).'</span>';
					}
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour ouvert : son nom, ses températures, sa pluie et sa rafale dans les marques du menu (L188), puis
	 * ses moments comme dans le menu, ou toute la journée quand la place le permet (L166). Sa tête ne se borne
	 * pas à la largeur d'une lecture : sa rafale passerait à la ligne dès que la pluie porte un cumul.
	 */
	public function getOpen(Structure $eStructure, array $values): string {

		$day = $values['day'];
		$date = $day['date'];
		$rain = new DashboardUi()->getRainBadge($day);

		$h = '<div class="structure-weather-open">';

			$h .= '<div class="structure-weather-open-title">';
				$h .= '<h3>'.ucfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::textual($date, \util\DateUi::DAY_MONTH).'</h3>';
				$h .= new DashboardUi()->getRange($day);
				$h .= $rain;
				if($day['gust'] !== NULL) {
					$h .= $day['gustDanger'] ? new DashboardUi()->getGustBadge($day) : new DashboardUi()->getGust($day);
				}
			$h .= '</div>';

			if($values['day']['moments'] !== []) {
				$h .= new DashboardUi()->getDay($eStructure, $values['day'], named: TRUE);
			}

		$h .= '</div>';

		return $h;

	}

}
?>
