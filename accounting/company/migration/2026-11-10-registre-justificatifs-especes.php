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
				\data\SchemaLib::isNullable($base, 'companyProofRegister', 'direction') === FALSE or
				\data\SchemaLib::hasColumn($base, 'companyProofRegister', 'nature') === FALSE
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

			if(\data\SchemaLib::isNullable($base, 'companyProofRegister', 'direction') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.companyProofRegister MODIFY COLUMN direction enum(\'in\',\'out\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL, ALGORITHM=INPLACE, LOCK=NONE');
			}

			if(\data\SchemaLib::hasColumn($base, 'companyProofRegister', 'nature') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.companyProofRegister ADD COLUMN nature enum(\'invoice\',\'credit-note\',\'receipt\',\'other\',\'cash-withdrawal\',\'cash-deposit\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER direction, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
