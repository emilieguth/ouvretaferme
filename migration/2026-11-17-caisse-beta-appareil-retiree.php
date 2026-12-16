<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le choix de chaque structure d\'essayer en bêta la caisse sur l\'appareil, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'betaMarketDevice')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture des fonctionnalités d'une structure.
		if(\structure\Feature::model()->hasProperty('betaMarketDevice')) {
			throw new \Exception('structure\Feature still declares betaMarketDevice, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'betaMarketDevice')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureFeature` DROP COLUMN `betaMarketDevice`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
