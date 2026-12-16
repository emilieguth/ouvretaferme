<?php
namespace plant;

class CommunityMonthUi {

	public static function urlMonth(\structure\Structure $eStructure, int $month, ?int $seasonCreate): string {
		return \structure\StructureUi::urlIntelligenceCropPlan($eStructure).'/mois/'.$month.(($seasonCreate !== NULL) ? '?seasonCreate='.$seasonCreate : '');
	}

	/**
	 * Le nom propre de seasonCreate en fait la marque du panneau « Ajouter une série » : le paramètre
	 * season d'un lien de création reste la saison de ce lien, et ne ramène pas à un panneau jamais ouvert.
	 */
	public static function urlBack(\structure\Structure $eStructure, array $filters): string {

		if($filters['seasonCreate'] === NULL) {
			return CommunityUi::urlHome($eStructure, $filters);
		}

		return '/series/series:createFrom?'.http_build_query(array_filter([
			'structure' => $eStructure['id'],
			'season' => $filters['seasonCreate'],
		], fn($value) => $value !== NULL));

	}

	public function __construct() {

		\Asset::css('plant', 'community.css');
		\Asset::css('plant', 'communityMonth.css');

	}

	public function get(\structure\Structure $eStructure, array $plan, ?int $seasonCreate): string {

		$month = $plan['month'];

		$h = '<div id="community-month" class="community-crop is-planting community-month">';

			$h .= '<h4>'.s("Ce que les fermes implantent en {month}", ['month' => \util\DateUi::months()[$month]]).'</h4>';

			$h .= '<div class="community-month-chart">';
				$h .= $this->getBars($plan['bars'], $month, 'community-month-bars');
				$h .= $this->getMonths($eStructure, $month, $seasonCreate);
			$h .= '</div>';

			if($plan['cPlant']->empty()) {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucune espèce à montrer"), s("Trop peu de fermes implantent une même espèce en {month} pour en montrer une.", ['month' => \util\DateUi::months()[$month]]), attributes: ['class' => 'mt-1']);
			} else {

				$h .= '<div class="util-cards util-cards-small mt-1">';

					foreach($plan['cPlant'] as $ePlant) {
						$h .= $this->getPlant($eStructure, $ePlant, ['month' => $month, 'seasonCreate' => $seasonCreate], withBars: TRUE);
					}

				$h .= '</div>';

			}

			$h .= '<a href="'.CommunityUi::urlHome($eStructure, ['month' => $month, 'seasonCreate' => $seasonCreate]).'" class="btn btn-sm btn-outline-primary mt-1">'.s("Toutes les espèces dans la bibliothèque").' '.\Asset::icon('chevron-right').'</a>';

		$h .= '</div>';

		return $h;

	}

	private function getMonths(\structure\Structure $eStructure, int $monthSelected, ?int $seasonCreate): string {

		$h = '<div class="util-timeline mt-1">';

			foreach(\util\DateUi::months('letter') as $month => $letter) {
				$h .= '<a data-get="'.self::urlMonth($eStructure, $month, $seasonCreate).'" data-ajax-class="Ajax.Query" class="util-timeline-month'.(($month === $monthSelected) ? ' util-timeline-selected' : '').'">';
					$h .= '<small>'.$letter.'</small>';
				$h .= '</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page d'espèce qu'ouvre une carte ou une ligne de l'accueil, ou un mois de son histogramme, sur la conduite
	 * qu'elle compte. L'implantation choisie à l'arrivée y reste demandée ; celle qu'une ligne compte d'elle-même, un mois
	 * ou une espèce en repli, s'ouvre sous `actionShown`, jeton Implantation au repos (CommunityLib::getFilters()).
	 */
	public static function urlPlant(\structure\Structure $eStructure, \reference\Plant $ePlant, array $filters): string {

		if($ePlant['isConductDefault'] or $ePlant['conduct'] === []) {
			$conduct = [];
		} else if($filters['actionHome'] !== NULL) {
			$conduct = ['action' => $ePlant['conduct']['action']];
		} else {
			$conduct = ['actionShown' => $ePlant['conduct']['action']];
		}

		$url = CommunityUi::urlCropPlan($eStructure, $filters, ['plant' => $ePlant['fqn']] + $conduct);

		// Hors de la liste de urlCropPlan() : un filtre de la fiche ne doit pas ramener aux créneaux.
		if(($filters['seasonCreate'] ?? NULL) !== NULL) {
			$url .= '&tab=slots';
		}

		// La page s'ouvre sur le calendrier, au créneau du mois. Le mois d'une récolte n'est pas celui d'un créneau, qui
		// se lit à l'implantation : la page choisit le créneau qui récolte le plus ce mois-là
		// (`CommunityLib::getArrival()`), que l'adresse ne connait pas, et s'ouvre sans ancre.
		if(($filters['month'] ?? NULL) !== NULL) {

			if(($filters['seasonCreate'] ?? NULL) === NULL) {
				$url .= '&tab=slots';
			}

			if(($filters['harvest'] ?? NULL) !== 1) {
				$url .= '#community-slot-'.$filters['month'];
			}

		}

		return $url;

	}

	/**
	 * Avec $withBars, la carte porte sous son nom l'année de l'espèce, son mois en évidence.
	 */
	public function getPlant(\structure\Structure $eStructure, \reference\Plant $ePlant, array $filters = [], bool $withBars = FALSE): string {

		$h = '<a href="'.self::urlPlant($eStructure, $ePlant, $filters).'" class="util-deck">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				PlantUi::getVignette($ePlant, '2rem'),
				encode($ePlant['name']),
				p("{value} ferme", "{value} fermes", $ePlant['structures']),
				'chevron-right'
			);

			if($withBars) {
				$h .= '<div class="util-deck-band community-month-band">';
					$h .= $this->getBars($ePlant['bars'], $filters['month'], 'community-month-plant-bars');
				$h .= '</div>';
			}

		$h .= '</a>';

		return $h;

	}

	private function getBars(array $bars, int $monthSelected, string $class): string {

		$h = '<div class="util-bars util-bars-light '.$class.'">';

			foreach($bars as $month => $bar) {
				$h .= '<div style="--bar: '.$bar.'"'.(($month === $monthSelected) ? ' class="community-month-selected"' : '').'></div>';
			}

		$h .= '</div>';

		return $h;

	}

}
?>
