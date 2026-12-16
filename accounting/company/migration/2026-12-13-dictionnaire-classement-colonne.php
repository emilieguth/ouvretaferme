<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le script vit dans son package, que `data/upgrade` ne lit que là où il est installé
	 * (`UpgradeLib::getDirectories()`) ; la garde de `check()` le redit.
	 */

	public function check(): bool {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return TRUE;
		}

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'companyDictionaryItem', 'ranking') === FALSE or
				str_contains(\data\SchemaLib::getColumnType($base, 'companyDictionaryItem', 'status'), "'disagreed'") === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'companyDictionaryItem', 'ranking') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.companyDictionaryItem ADD COLUMN ranking json NULL DEFAULT NULL, ALGORITHM=INSTANT');
			}

			// Une valeur ajoutée en fin de liste ne recopie pas la table
			if(str_contains(\data\SchemaLib::getColumnType($base, 'companyDictionaryItem', 'status'), "'disagreed'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.companyDictionaryItem MODIFY COLUMN status enum(\'pending\',\'classified\',\'disagreed\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'pending\', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
