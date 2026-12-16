<?php
namespace plant;

class CsvLib {

	/**
	 * Le tableau du prévisionnel d'une saison, une ligne par espèce et par unité de vente, dans l'ordre de l'écran. Pas
	 * de ligne de total : un outil qui somme une colonne la compterait deux fois. Une valeur nulle reste vide, comme le tiret
	 * de l'écran.
	 */
	public static function getExportForecast(\Collection $ccForecast): array {

		$output = [];

		foreach($ccForecast as $cForecast) {

			foreach($cForecast as $eForecast) {

				$output[] = [
					$eForecast['plant']['name'],
					$eForecast['unit'],
					\util\TextUi::csvNumber($eForecast['privatePrice']),
					\util\TextUi::csvNumber($eForecast['proPrice']),
					\util\TextUi::csvNumber($eForecast['quantity']),
					($eForecast['salesForecast'] > 0) ? \util\TextUi::csvNumber($eForecast['salesForecast']) : '',
					($eForecast['area'] > 0) ? \util\TextUi::csvNumber($eForecast['area'], 0) : '',
					($eForecast['harvestKept'] > 0) ? \util\TextUi::csvNumber($eForecast['harvestKept'], 0) : '',
					($eForecast['salesSeries'] > 0) ? \util\TextUi::csvNumber($eForecast['salesSeries']) : '',
				];

			}

		}

		return $output;

	}

}
?>
