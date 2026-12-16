<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le Plan de l'assolement s'affiche en colonnes larges ou étroites : le membre garde son choix
	 * (`viewSoilDensity`), comme la couleur des blocs. La colonne a un défaut et s'ajoute en place, sans
	 * recopie de la table : le code d'avant écrit encore ses lignes sans la connaître, et chaque membre
	 * garde le Plan large qu'il avait.
	 *
	 * Les valeurs suivent celles que le cadriciel tire des constantes `LARGE` et `DENSE`.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilDensity') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilDensity') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSoilDensity ENUM(\'large\', \'dense\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'large\' AFTER viewSoilOverlay, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
