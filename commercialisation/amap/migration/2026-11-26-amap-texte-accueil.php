<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'formWelcome') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'formWelcome') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapConfiguration
					ADD COLUMN formWelcome TEXT NULL AFTER formConfirmDays,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
