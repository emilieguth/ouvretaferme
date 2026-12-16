<?php
namespace reference;

/**
 * PlantFamily basic functions
 */
class PlantFamilyLib extends PlantFamilyCrud {

	public static function getList(): \Collection {

		return PlantFamily::model()
			->select(PlantFamily::getSelection())
			->sort('name')
			->getCollection();

	}

	public static function delete(PlantFamily $e): void {

		throw new \UnsupportedException();

	}

}
?>
