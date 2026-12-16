<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les usages E-Phy des agrumes, de l'amandier, des fruits à coque, du grenadier, du kaki, du pistachier et des
	 * cultures fruitières couvrent les fruits entrés au référentiel le 30/11/2026 (`2026-11-30-bibliotheque-fruits`),
	 * et ceux de « Traitements généraux » couvrent toutes les espèces, ces fruits compris.
	 *
	 * Le recalcul réécrit tous les usages d'après `\reference\PhytoUsageLib::CROPS` : il se rejoue sans dommage, et le
	 * contrôle le tient pour joué quand chaque usage porte les espèces que la table lui donne.
	 */

	public function check(): bool {

		$plantsByCrop = \reference\PhytoUsageLib::getPlantsByCrop();

		// Une ligne par culture et par liste d'espèces, au lieu des 18 750 usages.
		$cPhytoUsage = \reference\PhytoUsage::model()
			->select('crop', 'plants')
			->group(['crop', 'plants'])
			->getCollection();

		foreach($cPhytoUsage as $ePhytoUsage) {

			$plants = $ePhytoUsage['plants'];
			sort($plants);

			if($plants !== ($plantsByCrop[\reference\PhytoUsageLib::getCropKey($ePhytoUsage['crop'])] ?? [])) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		$unknown = \reference\PhytoUsageLib::updatePlants();

		if($unknown !== []) {
			echo 'Cultures absentes de la table : '.implode(', ', $unknown)."\n";
		}

	}

};
