<?php
namespace plant;

/**
 * Le prévisionnel financier d'une saison en PDF, à la charte des documents (`main\PdfUi`) : la tête de la saison, puis
 * le tableau de l'écran et ses totaux.
 *
 * Le pied ne porte pas la page : elle se numérote sur chaque page par le gabarit de Puppeteer
 * (`main\PdfUi::getPagingFooter()`), et un numéro écrit dans le flux se répéterait.
 */
class PdfUi {

	public function __construct() {
		\Asset::css('plant', 'pdf.css');
	}

	public static function urlForecast(\structure\Structure $eStructure, int $season): string {
		return '/plant/pdf:downloadForecast?structure='.$eStructure['id'].'&season='.$season;
	}

	public static function getForecastTitle(int $season): string {
		return s("Prévisionnel financier {value}", $season);
	}

	public static function getForecastFilename(int $season): string {
		return self::getForecastTitle($season).'.pdf';
	}

	public function getForecast(\structure\Structure $eStructure, int $season, \Collection $ccForecast, array $totals, array $figures): string {

		// Les marges des notes (`note\PdfUi::getNote()`) : `pdf.js` ne réserve que le bas de la page, pour le pied paginé
		$h = \main\PdfUi::getPage('15mm 18mm');

		$h .= \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, s("Prévisionnel financier"), s("Saison {value}", $season));

		$h .= \main\PdfUi::getFigures($figures);

		$h .= $this->getForecastTable($eStructure, $ccForecast, $totals);

		$h .= \main\PdfUi::getFooter($eStructure, note: s("Prévisionnel financier édité le {date}.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]));

		return $h;

	}

	/**
	 * Les colonnes de l'écran, sans ce qui ne se lit qu'à l'écran : la répartition tirée à la main, les badges des séries
	 * et l'anneau, que le volume de l'objectif et celui du plan de culture disent déjà en regard.
	 */
	protected function getForecastTable(\structure\Structure $eStructure, \Collection $ccForecast, array $totals): string {

		$taxes = [
			'private' => ForecastUi::getTaxesLabel($eStructure, 'private'),
			'pro' => ForecastUi::getTaxesLabel($eStructure, 'pro'),
			'sales' => ForecastUi::getTaxesLabel($eStructure, 'sales')
		];

		$h = '<table class="pdf-table-bordered pdf-table-compact plant-pdf-forecast">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th class="text-center" colspan="2">'.s("Prix moyen").'</th>';
					$h .= '<th class="text-center" colspan="2">'.s("Objectifs de vente").'</th>';
					$h .= '<th class="text-center" colspan="3">'.s("Plan de culture").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th>'.s("Espèce").'</th>';
					$h .= '<th class="text-end">'.s("Particuliers").$taxes['private'].'</th>';
					$h .= '<th class="text-end">'.s("Professionnels").$taxes['pro'].'</th>';
					$h .= '<th class="text-end">'.s("Volume").'</th>';
					$h .= '<th class="text-end">'.s("Ventes").$taxes['sales'].'</th>';
					$h .= '<th class="text-end">'.s("Surface").'</th>';
					$h .= '<th class="text-end">'.s("Volume").'</th>';
					$h .= '<th class="text-end">'.s("Ventes").$taxes['sales'].'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($ccForecast as $cForecast) {

					foreach($cForecast as $eForecast) {

						$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
						$cultivated = $eForecast['cCultivation']->notEmpty();

						$h .= '<tr>';
							$h .= '<td>';
								$h .= encode($eForecast['plant']['name']);
								if($cForecast->count() > 1 or $eForecast['unit'] !== Forecast::KG) {
									$h .= ' <span class="color-muted">'.mb_strtolower(ForecastUi::p('unit')->values[$eForecast['unit']]).'</span>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.$this->getPrice($eForecast['privatePrice'], $eForecast['unit']).'</td>';
							$h .= '<td class="text-end">'.$this->getPrice($eForecast['proPrice'], $eForecast['unit']).'</td>';
							$h .= '<td class="text-end">'.(($eForecast['quantity'] === NULL) ? $this->getNone() : \util\TextUi::number($eForecast['quantity'], 0).' '.$unit).'</td>';
							$h .= '<td class="text-end">'.$this->getSales($eForecast['salesForecast']).'</td>';
							$h .= '<td class="text-end color-muted">'.(($cultivated and $eForecast['area'] > 0) ? s("{value} m²", \util\TextUi::number($eForecast['area'], 0)) : $this->getNone()).'</td>';
							$h .= '<td class="text-end">'.(($cultivated and $eForecast['harvestKept'] > 0) ? \util\TextUi::number($eForecast['harvestKept'], 0).' '.$unit : $this->getNone()).'</td>';
							$h .= '<td class="text-end">'.($cultivated ? $this->getSales($eForecast['salesSeries']) : $this->getNone()).'</td>';
						$h .= '</tr>';

					}

				}

			$h .= '</tbody>';

			// Un tbody et non un tfoot, que l'impression répète au bas de chaque page traversée
			$h .= '<tbody>';
				$h .= '<tr class="plant-pdf-forecast-total">';
					$h .= '<td colspan="4">'.s("Total de la saison").'</td>';
					$h .= '<td class="text-end">'.$this->getSales($totals['salesForecast']).'</td>';
					$h .= '<td></td>';
					$h .= '<td></td>';
					$h .= '<td class="text-end">'.$this->getSales($totals['salesSeries']).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getPrice(?float $price, string $unit): string {

		if($price === NULL) {
			return $this->getNone();
		}

		return \util\TextUi::money($price).'<span class="color-muted">'.\product\UnitUi::getBy($unit, short: TRUE).'</span>';

	}

	protected function getSales(float $value): string {
		return ($value > 0) ? \util\TextUi::money($value, precision: 0) : $this->getNone();
	}

	/**
	 * Le tiret d'une valeur absente, le même que celui du tableau de l'écran.
	 */
	protected function getNone(): string {
		return \util\TextUi::none();
	}

}
?>
