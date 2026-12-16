<?php
return new class extends \data\UpgradeLib {

	/*
	 * La trace `amapConfiguration.featuresDefaultAt` : les fonctionnalités allumées par défaut posées sur
	 * l'AMAP. La colonne est vide à l'ajout et s'ajoute en place ; la reprise des AMAP existantes est
	 * l'étape 2 du fichier de migration/, qui ne lit que ce que le code d'avant connait.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapConfiguration') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'featuresDefaultAt') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapConfiguration') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'featuresDefaultAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapConfiguration` ADD COLUMN featuresDefaultAt DATETIME DEFAULT NULL AFTER features, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
