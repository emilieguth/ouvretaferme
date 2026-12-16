<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'écran Récoltes du planning se saisit par espèce ou par série : le membre garde son choix
	 * (`viewPlanningHarvestEntry`), d'une semaine et d'un appareil à l'autre. La colonne a un défaut et
	 * s'ajoute en place, sans recopie de la table : le code d'avant écrit encore ses lignes sans la connaître,
	 * et chaque membre garde l'écran par série qu'il avait.
	 *
	 * Les valeurs suivent celles que le cadriciel tire des constantes `PLANT` et `SERIES`.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningHarvestEntry') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningHarvestEntry') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewPlanningHarvestEntry ENUM(\'plant\', \'series\') NOT NULL DEFAULT \'series\' AFTER viewPlanningHarvestQuick, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
