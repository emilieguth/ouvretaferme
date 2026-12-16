<?php
namespace aggregate;

/**
 * Reconstruit chaque nuit la table des récoltes de la communauté, la semaine en cours et la précédente, depuis les
 * récoltes du jour (`series\Harvest`) de chaque ferme. Mêmes fermes et même bascule que PlantingProjectionLib.
 *
 * Ni quantité ni unité : une récolte mêle kilos, unités et bottes, et la carte ne publie que des fermes.
 */
class HarvestingProjectionLib {

	public static function project(): int {

		HarvestingLib::deleteOffline();

		$weeks = PlantingProjectionLib::getWeeks();

		$cHarvesting = new \Collection();

		foreach(PlantingProjectionLib::read(PlantingProjectionLib::getStructures(), fn(\structure\Structure $eStructure) => self::getByStructure($eStructure, $weeks)) as $rows) {
			foreach($rows as $row) {
				$cHarvesting[] = new Harvesting($row + ['online' => FALSE]);
			}
		}

		HarvestingLib::createOffline($cHarvesting);

		Harvesting::model()->beginTransaction();

			HarvestingLib::deleteOnline();
			HarvestingLib::publish();

		Harvesting::model()->commit();

		return $cHarvesting->count();

	}

	/**
	 * Les récoltes de la semaine d'une ferme, une ligne par espèce de référence et par jour de récolte, que la tâche
	 * de récolte soit encore à faire ou non : une récolte porte son jour (`series\Harvest.date`), la tâche seulement
	 * un cumul.
	 */
	public static function getByStructure(\structure\Structure $eStructure, array $weeks): array {

		$cHarvest = \series\Harvest::model()
			->select([
				'date',
				'task' => ['plant']
			])
			->whereStructure($eStructure)
			->whereWeek('IN', $weeks)
			->getCollection();

		$cHarvestPlant = new \Collection();

		foreach($cHarvest as $eHarvest) {

			if($eHarvest['task']['plant']->notEmpty()) {
				$eHarvest['plant'] = $eHarvest['task']['plant'];
				$cHarvestPlant[] = $eHarvest;
			}

		}

		return PlantingProjectionLib::getRows($eStructure, $cHarvestPlant, fn(\series\Harvest $eHarvest) => $eHarvest['date'], $weeks);

	}

}
?>
