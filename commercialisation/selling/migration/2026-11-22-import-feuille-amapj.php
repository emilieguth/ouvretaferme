<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le registre des documents déposés reconnaît la feuille de distribution d'AmapJ, déposée en .xls : le type de
	 * fichier `xls`, et les trois refus d'un fichier Excel qui ne s'importe pas, `sheet` (ce n'est pas une feuille
	 * d'AmapJ), `sheets` (la feuille porte plusieurs dates de distribution) et `sheet-gap` (ses totaux ne tombent
	 * pas juste).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				str_contains(\data\SchemaLib::getColumnType($base, 'sellingExternalRegister', 'fileType'), "'xls'") === FALSE
				or str_contains(\data\SchemaLib::getColumnType($base, 'sellingExternalRegister', 'refusal'), "'sheet-gap'") === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Le jeu de caractères est celui des colonnes : omis, elles prendraient celui de la table
			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingExternalRegister', 'fileType'), "'xls'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingExternalRegister MODIFY fileType ENUM(\'photo\',\'pdf\',\'xls\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
			}

			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingExternalRegister', 'refusal'), "'sheet-gap'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingExternalRegister MODIFY refusal ENUM(\'several\',\'photo-invoice\',\'purchase\',\'draft\',\'quote\',\'specimen\',\'credit-note\',\'deposit\',\'not-closed\',\'sheet\',\'sheets\',\'sheet-gap\') CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL');
			}

		}

	}

};
?>
