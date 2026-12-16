<?php
namespace plant;

/**
 * Ce que les autres fermes font un mois donné : l'année de la communauté, puis les espèces du mois.
 */
class CommunityMonthLib {

	/**
	 * Vide pour une structure sans légumes, et sans aucune requête sur l'agrégat. L'adhésion n'est pas demandée : les
	 * cartes mènent aux espèces, qui la demandent. Le droit sur la structure reste à la charge de l'appelant.
	 */
	public static function getPlan(\structure\Structure $eStructure, int $month): array {

		if($eStructure->acceptVegetable() === FALSE) {
			return [];
		}

		return self::buildPlan(\aggregate\CultivationMonthLib::get(), CommunityLib::getPlantReference(), $month);

	}

	/**
	 * Une espèce hors de $cPlant n'a pas de carte : la bibliothèque ouvrirait une autre espèce à sa place.
	 */
	public static function buildPlan(array $table, \Collection $cPlant, int $month): array {

		if(array_sum($table['total']) === 0) {
			return [];
		}

		$cPlantMonth = self::getPlants($table['plants'], $cPlant, $month);

		return [
			'month' => $month,
			'bars' => self::getBars($table['total']),
			'cPlant' => $cPlantMonth->slice(0, min(PlantSetting::COMMUNITY_MONTH_PLANTS, $cPlantMonth->count())),
		];

	}

	/**
	 * Les espèces de $cPlant que le mois réunit, les plus pratiquées d'abord, chacune avec son année. Une carte
	 * n'ouvre aucune conduite : la page d'espèce prend alors la plus pratiquée.
	 */
	public static function getPlants(array $plants, \Collection $cPlant, int $month): \Collection {

		$cPlantMonth = $cPlant->find(fn($ePlant) => (array_key_exists($ePlant['id'], $plants) and $plants[$ePlant['id']][$month] > 0));

		foreach($cPlantMonth as $ePlant) {
			$ePlant['structures'] = $plants[$ePlant['id']][$month];
			$ePlant['conduct'] = [];
			$ePlant['isConductDefault'] = FALSE;
			$ePlant['bars'] = self::getBars($plants[$ePlant['id']]);
		}

		$cPlantMonth->sort(['structures' => SORT_DESC, 'name' => SORT_ASC]);

		return $cPlantMonth;

	}

	/**
	 * Chaque ligne a son échelle : on compare la forme des années, pas les volumes.
	 */
	public static function getBars(array $values): array {

		$max = max($values);

		return array_map(fn(int $value) => round($value / $max, 2), $values);

	}

}
?>
