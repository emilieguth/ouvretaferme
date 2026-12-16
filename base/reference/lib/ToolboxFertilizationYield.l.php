<?php
namespace reference;

/**
 * Les rendements de référence du calculateur des besoins en fertilisation, lus avec leur culture
 * (`ToolboxFertilizationCropLib::getList()`) et écrits par le seul script du référentiel.
 */
class ToolboxFertilizationYieldLib extends ToolboxFertilizationYieldCrud {

	/**
	 * Les rendements d'une culture dans l'ordre du référentiel, chacun avec sa source et sa fiabilité
	 * (`confidence`, cf. `\toolbox\FertilizationLib::getConfidence()`). La fiabilité se lit au regard de
	 * l'exporté de la culture, que le rappel reçoit chargée : l'écran et l'API la tiennent ainsi d'un
	 * seul calcul.
	 */
	public static function delegateByCrop(): ToolboxFertilizationYieldModel {

		return new ToolboxFertilizationYieldModel()
			->select(ToolboxFertilizationYield::getSelection() + [
				'source' => ToolboxFertilizationSource::getSelection(),
			])
			->sort('position')
			->delegateCollection('crop', callback: function(\Collection $cToolboxFertilizationYield, ToolboxFertilizationCrop $eToolboxFertilizationCrop): \Collection {

				foreach($cToolboxFertilizationYield as $eToolboxFertilizationYield) {
					$eToolboxFertilizationYield['confidence'] = \toolbox\FertilizationLib::getConfidence($eToolboxFertilizationCrop, $eToolboxFertilizationYield);
				}

				return $cToolboxFertilizationYield;

			});

	}

}
?>
