<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structure', 'phone') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// utf8mb4_bin est ce que `?text8` reconstruit, comme pour `siret` et `legalName` de la même table
			if(\data\SchemaLib::hasColumn($base, 'structure', 'phone') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structure ADD COLUMN phone varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER legalEmail, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
