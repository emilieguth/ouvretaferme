<?php
namespace plant;

class CsvUi {

	public function getExportForecastHeader(): array {

		return [
			'species',
			'unit',
			'price_private',
			'price_pro',
			'goal_volume',
			'goal_sales',
			'plan_area',
			'plan_volume',
			'plan_sales',
		];

	}

	/**
	 * Le tableau de la saison en tableur, pour `\util\XlsxLib::build()` : les colonnes de l'écran, une ligne par espèce et
	 * par unité de vente, puis les totaux de la saison en gras. Une valeur absente de l'écran reste une cellule vide.
	 */
	public function getForecastXlsx(\structure\Structure $eStructure, int $season, \Collection $ccForecast, array $totals): array {

		// Chez une structure redevable de la TVA, chaque colonne d'euros dit sa base, comme l'écran
		$hasVat = ForecastUi::hasTaxes($eStructure);

		$rows = [[
			s("Espèce"),
			s("Unité de vente"),
			$hasVat ? s("Prix particulier (€ TTC)") : s("Prix particulier (€)"),
			$hasVat ? s("Prix pro (€ HT)") : s("Prix pro (€)"),
			s("Objectif, volume"),
			$hasVat ? s("Objectif, ventes (€ HT)") : s("Objectif, ventes (€)"),
			s("Plan de culture, surface (m²)"),
			s("Plan de culture, volume"),
			$hasVat ? s("Plan de culture, ventes (€ HT)") : s("Plan de culture, ventes (€)"),
		]];

		foreach($ccForecast as $cForecast) {

			foreach($cForecast as $eForecast) {

				$cultivated = $eForecast['cCultivation']->notEmpty();

				$rows[] = [
					$eForecast['plant']['name'],
					\product\UnitUi::getSingular($eForecast['unit'], noWrap: FALSE),
					$eForecast['privatePrice'],
					$eForecast['proPrice'],
					$eForecast['quantity'],
					self::getXlsxAmount($eForecast['salesForecast']),
					($cultivated and $eForecast['area'] > 0) ? (int)$eForecast['area'] : NULL,
					($cultivated and $eForecast['harvestKept'] > 0) ? (int)$eForecast['harvestKept'] : NULL,
					$cultivated ? self::getXlsxAmount($eForecast['salesSeries']) : NULL,
				];

			}

		}

		$rows[] = [
			s("Total de la saison"),
			NULL,
			NULL,
			NULL,
			NULL,
			self::getXlsxAmount($totals['salesForecast']),
			NULL,
			NULL,
			self::getXlsxAmount($totals['salesSeries']),
		];

		return [
			s("Prévisionnel {value}", $season) => ['rows' => $rows, 'bold' => [0, array_key_last($rows)]]
		];

	}

	/**
	 * Une vente nulle reste vide, comme le tiret de l'écran.
	 */
	protected static function getXlsxAmount(float $value): ?float {
		return ($value > 0) ? round($value, 2) : NULL;
	}

}
?>
