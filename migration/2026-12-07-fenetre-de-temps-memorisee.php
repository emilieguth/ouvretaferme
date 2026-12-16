<?php
return new class extends \data\UpgradeLib {

	/*
	 * La fenêtre de temps du plan de culture (`viewSeriesMonths`) et celle de l'assolement (`viewSoilMonths`) s'ouvrent sur
	 * le nombre de mois que le membre a choisi en dernier. Les colonnes sont nullables et s'ajoutent en place, sans recopie
	 * de la table : le code d'avant écrit encore ses lignes sans les connaître, et NULL garde l'ouverture d'avant.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesMonths') === FALSE or
				\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilMonths') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesMonths') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSeriesMonths TINYINT UNSIGNED NULL DEFAULT NULL AFTER viewSeriesAssistant, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilMonths') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSoilMonths TINYINT UNSIGNED NULL DEFAULT NULL AFTER viewSoilDensity, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
