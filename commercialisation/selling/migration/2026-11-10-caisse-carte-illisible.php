<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingMarketDeviceSetAside', 'reason'), "'card-unreadable'") === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingMarketDeviceSetAside', 'reason'), "'card-unreadable'")) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside MODIFY COLUMN reason enum(\'after-close\',\'service-returned\',\'seal-invalid\',\'sequence-reused\',\'mismatch\',\'item-unknown\',\'method-deleted\',\'refused\',\'card-unpaid\',\'correction-refused\',\'card-unreadable\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');

		}

	}

};
