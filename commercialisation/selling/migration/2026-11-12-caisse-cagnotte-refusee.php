<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingMarketDeviceSetAside', 'reason'), "'wallet-refused'") === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'sellingMarketDeviceSetAside', 'reason'), "'wallet-refused'")) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside MODIFY COLUMN reason enum(\'after-close\',\'service-returned\',\'seal-invalid\',\'sequence-reused\',\'mismatch\',\'item-unknown\',\'method-deleted\',\'refused\',\'card-unpaid\',\'correction-refused\',\'card-unreadable\',\'wallet-refused\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');

		}

	}

};
