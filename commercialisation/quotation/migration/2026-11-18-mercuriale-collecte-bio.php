<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollect', 'organic') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollect', 'organic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollect
					ADD COLUMN organic ENUM(\'all\', \'yes\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'all\' AFTER departments,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
