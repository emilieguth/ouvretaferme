<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'apiClient', 'isDynamic') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Faux par défaut, posé après isOfficial comme dans le .yml : aucune ligne ne se réécrit
			if(\data\SchemaLib::hasColumn($base, 'apiClient', 'isDynamic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiClient ADD COLUMN isDynamic TINYINT(1) NOT NULL DEFAULT 0 AFTER isOfficial, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
