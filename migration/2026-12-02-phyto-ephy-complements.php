<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le catalogue E-Phy reçoit ce que la fiche d'un produit affiche en plus de ses doses : sur un produit
	 * (`referencePhyto`), les mentions biocontrôle et faible risque et le délai de rentrée ; sur un usage
	 * (`referencePhytoUsage`), les trois zones non traitées, le nombre maximal d'applications et l'intervalle
	 * minimal entre deux applications. Toutes les colonnes s'ajoutent nullables ou à FALSE, et restent vides
	 * jusqu'au rechargement suivant du catalogue (`work/cron/phyto`), que l'étape 2 du `.md` joue sans attendre.
	 */

	const COLUMNS = [
		'referencePhyto' => [
			'biocontrol' => 'tinyint(1) NOT NULL DEFAULT 0 AFTER substances',
			'lowRisk' => 'tinyint(1) NOT NULL DEFAULT 0 AFTER biocontrol',
			'reentryDelay' => 'tinyint unsigned NULL DEFAULT NULL AFTER lowRisk',
			'reentryDelayClosed' => 'tinyint unsigned NULL DEFAULT NULL AFTER reentryDelay',
			'reentryCondition' => 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER reentryDelayClosed',
		],
		'referencePhytoUsage' => [
			'zntWater' => 'tinyint unsigned NULL DEFAULT NULL AFTER harvestDelay',
			'zntArthropods' => 'tinyint unsigned NULL DEFAULT NULL AFTER zntWater',
			'zntPlants' => 'tinyint unsigned NULL DEFAULT NULL AFTER zntArthropods',
			'applicationMax' => 'tinyint unsigned NULL DEFAULT NULL AFTER zntPlants',
			'applicationInterval' => 'smallint unsigned NULL DEFAULT NULL AFTER applicationMax',
		],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {
			foreach(self::COLUMNS as $table => $columns) {
				foreach($columns as $column => $definition) {

					if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
						return FALSE;
					}

				}
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			foreach(self::COLUMNS as $table => $columns) {
				foreach($columns as $column => $definition) {

					if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
						\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$table.'` ADD COLUMN '.$column.' '.$definition.', ALGORITHM=INSTANT');
					}

				}
			}
		}

	}

};
?>
