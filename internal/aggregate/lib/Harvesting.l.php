<?php
namespace aggregate;

/**
 * La carte des récoltes de la communauté. Elle se lit par la règle des plantations, `PlantingLib::getFarms()` sur sa
 * table puis `getMap()` et `getDiscs()`, sous les seuils de `PlantingSetting`, sans seconde copie.
 */
class HarvestingLib extends HarvestingCrud {

	// Même découpage que PlantingLib, et pour la même raison.
	private const CHUNK = 2000;

	public static function createOffline(\Collection $cHarvesting): void {

		foreach(array_chunk($cHarvesting->getArrayCopy(), self::CHUNK) as $chunk) {
			// Comme PlantingLib::createOffline() : chaque colonne vient d'une base de ferme lue telle quelle.
			$cHarvestingChunk = new \Collection($chunk);
			Harvesting::model()->insert($cHarvestingChunk);
		}

	}

	public static function deleteOffline(): void {

		Harvesting::model()
			->whereOnline(FALSE)
			->delete();

	}

	public static function deleteOnline(): void {

		Harvesting::model()
			->whereOnline(TRUE)
			->delete();

	}

	public static function publish(): void {

		Harvesting::model()
			->whereOnline(FALSE)
			->update(['online' => TRUE]);

	}

}
?>
