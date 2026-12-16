<?php
namespace series;

/**
 * La fiche d'une série sur le plan d'assolement, ouverte par un clic sur un de ses blocs en lecture : celle du plan 3D
 * (`\map\SceneUi::getSheet()`), dont le corps est rendu par le même script (`SeriesSheet`, seriesSheet.js) sur la même
 * donnée (`SeriesLib::getSheet()`).
 *
 * Seule une série en place sur l'année en cours porte des gestes, sous sa tête : « Récolter » et « Intervention ».
 * « Assoler », à côté de « Voir la série », ouvre le mode assoler sur cette série, comme l'appui long sur son bloc.
 */
class PlaceSheetUi {

	public function __construct() {

		\Asset::css('series', 'place.css');
		\Asset::js('series', 'place.js');
		\Asset::js('scene', 'loader.js');

	}

	/** Le support vide, posé sous le plan, que le clic sur un bloc remplit. */
	public function getEmpty(\structure\Structure $eStructure): string {

		return '<div id="place-sheet" class="hide" data-structure="'.$eStructure['id'].'"></div>';

	}

	/**
	 * `$sheet` est la donnée de la fiche (`SeriesLib::getSheet()`), que le script rend au jour `$date`, et `$cCultivation`
	 * les cultures de la série : « Récolter » les propose à une série en place (`$inPlace`), et la fiche du plan de culture
	 * pose la vignette de chacune devant son espèce, avec son chiffre d'affaires prévisionnel.
	 */
	public function get(\structure\Structure $eStructure, Series $eSeries, string $date, array $sheet, ?string $color, bool $inPlace, \Collection $cCultivation, bool $canHarvest, bool $canTask): string {

		$uiSeriesSheet = new SeriesSheetUi();

		$h = '<div id="place-sheet" class="util-card series-sheet" data-structure="'.$eStructure['id'].'" data-series="'.$eSeries['id'].'">';

			$h .= '<div class="series-sheet-head">';
				$h .= '<div>';
					$h .= '<div class="util-label">'.s("Série {value}", $eSeries['season']).'</div>';
					$h .= '<h3>'.$uiSeriesSheet->getTitle($eSeries, $color).'</h3>';
					// Une série clôturée le dit sous son nom, avec son dénouement, comme en tête de sa page
					if($eSeries['status'] === Series::CLOSED) {
						$h .= '<div class="series-sheet-state">'.SeriesUi::getState($eSeries).'</div>';
					}
				$h .= '</div>';
				$h .= '<button type="button" class="btn btn-only-icon" data-place-sheet-close="true">'.\Asset::icon('x-lg').'</button>';
			$h .= '</div>';
			$h .= '<div class="util-mores">';
				$h .= '<a href="'.encode(SeriesUi::url($eSeries)).'" class="util-more util-more-lg">'.s("Voir la série").'</a>';
				// Le bloc ouvert dit seul si la série se pose depuis l'écran affiché (`PlaceUi::isLocked()`, sur la saison de la
				// page), et la taille de l'écran si le mode s'y offre : « Assoler » reste masqué tant que `SeriesPlaceSheet.paintEdit()` n'a
				// pas lu l'un et l'autre
				if($eSeries->assertUpdate()) {
					$h .= '<a data-place-sheet-edit="true" class="util-more util-more-lg hide">'.s("Assoler").'</a>';
				}
			$h .= '</div>';

			$gestures = '';

			if($inPlace and $canHarvest) {
				$gestures .= $this->getHarvest($eStructure, $cCultivation);
			}

			if($inPlace and $canTask) {
				foreach([Task::TODO, Task::DONE] as $status) {
					$gestures .= \planning\TaskCreateUi::getButtonTo(\planning\TaskCreateUi::url($eStructure, 'taskWeek', \Clock::week(), status: $status, eSeries: $eSeries, origin: 'assolement'), $status);
				}
			}

			if($gestures !== '') {
				$h .= '<div class="place-sheet-actions">'.$gestures.'</div>';
			}

			$h .= '<div';
				$h .= ' data-scene-directory="'.encode(\Asset::directory('scene')).'"';
				$h .= ' data-texts="'.encode(json_encode(SeriesSheetUi::getTexts(), JSON_UNESCAPED_UNICODE)).'"';
				$h .= ' data-sheet="'.encode(json_encode($sheet, JSON_UNESCAPED_UNICODE)).'"';
				$h .= ' data-vignettes="'.encode(json_encode($this->getVignettes($cCultivation), JSON_UNESCAPED_UNICODE)).'"';
				$h .= ' data-figures="'.encode(json_encode($this->getFigures($eStructure, $eSeries, $cCultivation), JSON_UNESCAPED_UNICODE)).'"';
				$h .= ' data-date="'.$date.'"';
				$h .= ' onrender="SeriesPlaceSheet.render(this)"';
			$h .= '></div>';

		$h .= '</div>';

		return $h;

	}

	/** La vignette de l'espèce de chaque culture, par l'id de la culture, celle du titre d'espèce du plan de culture. */
	private function getVignettes(\Collection $cCultivation): array {

		$vignettes = [];

		foreach($cCultivation as $eCultivation) {
			$vignettes[$eCultivation['id']] = \plant\PlantUi::getVignette($eCultivation['plant'], '2rem');
		}

		return $vignettes;

	}

	/**
	 * Les chiffres que la fiche du plan de culture reprend de ses colonnes : ce que la série occupe, comme la colonne
	 * Linéaire (`CultivationUi::getAreaLength()`), et le chiffre d'affaires prévisionnel de chaque culture qui en a un, comme
	 * la colonne du même nom, par l'id de la culture. `$cCultivation` porte `sales` (`CultivationLib::fillSales()`).
	 */
	private function getFigures(\structure\Structure $eStructure, Series $eSeries, \Collection $cCultivation): array {

		[$area, $areaMissing] = new CultivationUi()->getAreaLength($eSeries);

		$sales = [];

		foreach($cCultivation as $eCultivation) {
			if(($eCultivation['sales'] ?? 0.0) > 0) {
				$sales[$eCultivation['id']] = \util\TextUi::money($eCultivation['sales'], precision: 0);
			}
		}

		$taxes = \plant\ForecastUi::getTaxes($eStructure, 'sales');

		return [
			'area' => $area,
			'areaMissing' => $areaMissing,
			'sales' => $sales,
			'salesLabel' => ($taxes === '') ? s("CA prévisionnel") : s("CA prévisionnel {value}", $taxes),
		];

	}

	/** Une série à plusieurs cultures choisit la sienne dans un menu : le pavé (`harvestWeek:opener`) en prend une seule. */
	private function getHarvest(\structure\Structure $eStructure, \Collection $cCultivation): string {

		$url = fn(\series\Cultivation $eCultivation) => \planning\HarvestKeypadUi::urlOpener($eStructure, 'assolement', ['cultivation' => $eCultivation['id']]);
		$label = \Asset::icon('basket').' '.s("Récolter");

		if($cCultivation->count() === 1) {
			return '<a data-ajax="'.encode($url($cCultivation->first())).'" data-ajax-method="get" class="btn btn-primary">'.$label.'</a>';
		}

		$h = '<a data-dropdown="bottom-start" class="btn btn-primary dropdown-toggle">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			foreach($cCultivation as $eCultivation) {
				$h .= '<a data-ajax="'.encode($url($eCultivation)).'" data-ajax-method="get" class="dropdown-item">'.encode($eCultivation['plant']['name']).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

}
?>
