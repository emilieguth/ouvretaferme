<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les traits sur les blocs de l'assolement, en pied à la Liste et au bord droit au Plan, à la semaine de chaque intervention (`viewSoilTaskWeeks`), s'allument
	 * par membre. La colonne porte un défaut, éteint, et s'ajoute en place, sans recopie de la table : le code d'avant écrit
	 * encore ses lignes sans la connaître.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilTaskWeeks') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilTaskWeeks') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSoilTaskWeeks TINYINT(1) NOT NULL DEFAULT 0 AFTER viewSoilMonths, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
