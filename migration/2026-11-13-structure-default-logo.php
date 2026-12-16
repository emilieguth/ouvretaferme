<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structure', 'defaultLogo') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structure', 'defaultLogo')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structure` ADD COLUMN defaultLogo VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'none\' AFTER banner, ALGORITHM=INSTANT');

		}

	}

};
?>
