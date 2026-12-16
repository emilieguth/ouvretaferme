<?php
namespace reference;

/**
 * Les documents cités par le référentiel du calculateur des besoins en fertilisation, lus avec ce qui
 * les cite (`ToolboxFertilizationCropLib::getList()`, `ToolboxFertilizationMaterialLib::getList()`) et écrits par le
 * seul script du référentiel.
 */
class ToolboxFertilizationSourceLib extends ToolboxFertilizationSourceCrud {

	/**
	 * Tous les documents du référentiel, par ordre alphabétique de leur libellé.
	 */
	public static function getList(): \Collection {

		return ToolboxFertilizationSource::model()
			->select(ToolboxFertilizationSource::getSelection())
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

}
?>
