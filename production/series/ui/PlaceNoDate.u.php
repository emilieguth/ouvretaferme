<?php
namespace series;

/**
 * Les séries assolées mais sans dates, dans la vue chronologie.
 *
 * Elles occupent une planche sans pouvoir se poser sur l'axe du temps : la
 * chronologie les rend au pied de la carte du jardin, comme le jardin les rend
 * en pied de colonne. Le critère « invisible » n'est pas le
 * même dans les deux vues — ici il suffit qu'aucune date de démarrage ne soit
 * positionnable — donc il vit avec le rendu qui s'en sert.
 */
class PlaceNoDateUi extends PlaceUi {

	/**
	 * Les séries qu'une chronologie laisse de côté sur cette planche :
	 * getTimeline() écarte tout emplacement sans positionStart, et positionPlace()
	 * est le seul à savoir qu'une pérenne au-delà de sa première saison s'en passe.
	 */
	public function getByBed(\map\Bed $eBed, int $season): array {

		$cSeries = [];

		foreach($eBed['cPlace'] as $ePlace) {

			$eSeries = $ePlace['series'];

			if($eSeries->empty() or $eSeries['season'] !== $season) {
				continue;
			}

			$ePlaceTest = new Place([
				'missing' => FALSE,
				'series' => $eSeries,
				'task' => new Task(),
			]);

			$this->positionPlace($ePlaceTest, $season, 0, 100);

			if($ePlaceTest['positionStart'] === NULL) {
				$cSeries[] = $eSeries;
			}

		}

		return $cSeries;

	}

	/**
	 * Le pied d'une carte de la Liste : les séries sans dates de toutes ses planches, chacune précédée du nom de sa
	 * planche. Elles ne trouvent pas de place sur l'axe du temps, et une ligne de plus sous chaque planche
	 * concernée aurait décalé les rangées voisines. Le Plan y passe son propre critère ($byBed), celui qui décide
	 * qu'un bloc ne se dessine pas (PlaceGardenUi::getGardenNoDateSeries()).
	 *
	 * @param ?\Closure(\map\Bed): Series[] $byBed
	 */
	public function getFoot(\map\Plot $ePlot, int $season, ?\Closure $byBed = NULL): string {

		$lines = [];

		foreach($ePlot['cBed'] as $eBed) {

			$bed = $eBed['plotFill'] ? s("Surface libre") : $eBed['name'];

			foreach(($byBed === NULL) ? $this->getByBed($eBed, $season) : $byBed($eBed) as $eSeries) {
				$lines[] = '<a class="place-nodate-line" data-series="'.$eSeries['id'].'" data-bed="'.$eBed['id'].'">'.encode($bed).' · '.encode($eSeries['name']).'</a>';
			}

		}

		if($lines === []) {
			return '';
		}

		$h = '<div class="place-nodate-block place-nodate-block-foot">';
			$h .= '<span class="place-nodate-head">'.s("Sans dates · {value}", count($lines)).'</span>';
			$h .= '<div class="place-nodate-list">'.implode('', $lines).'</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
