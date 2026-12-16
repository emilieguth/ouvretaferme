<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasContracts') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasContracts') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureFeature ADD COLUMN hasContracts tinyint(1) NOT NULL DEFAULT 0 AFTER hasHr, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
