<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le relevé des résistances des variétés est abandonné (décidé le 2026-10-31) : leur table part, la
	 * liste des organismes `plantPathogen` reste en base sans usage dans le produit. Une base restée au
	 * fichier du 2026-10-25 porte encore les fiches et leurs sources, qui partent avec elle.
	 */
	const TABLES = ['plantVarietyResistance', 'plantVarietySheet', 'plantVarietySource'];

	const IRREVERSIBLE = 'Les tables plantVarietyResistance, plantVarietySheet et plantVarietySource sont supprimées avec leurs lignes.';

	public function check(): bool {

		foreach($this->getBases() as $base) {
			foreach(self::TABLES as $table) {
				if(\data\SchemaLib::hasTable($base, $table)) {
					return FALSE;
				}
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			foreach(self::TABLES as $table) {
				if(\data\SchemaLib::hasTable($base, $table)) {
					\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`'.$table.'`');
				}
			}
		}

	}

};
?>
