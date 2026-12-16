<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'pointDefault') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'pointDefault') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapConfiguration
					ADD COLUMN pointDefault INT UNSIGNED DEFAULT NULL AFTER day,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
