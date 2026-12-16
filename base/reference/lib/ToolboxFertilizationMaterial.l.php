<?php
namespace reference;

/**
 * Les matières du calculateur des besoins en fertilisation. Comme les cultures, elles ne s'écrivent
 * que par `toolbox\FertilizationLib::seedReference()`.
 */
class ToolboxFertilizationMaterialLib extends ToolboxFertilizationMaterialCrud {

	/**
	 * Les matières indexées par id, dans l'ordre que le script leur donne.
	 */
	public static function getList(): \Collection {

		return ToolboxFertilizationMaterial::model()
			->select(ToolboxFertilizationMaterial::getSelection() + [
				'source' => ToolboxFertilizationSource::getSelection(),
			])
			->sort('position')
			->getCollection(index: 'id');

	}

}
?>
