<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentMethodDefault') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentMethodDefault') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					ADD COLUMN paymentMethodDefault INT UNSIGNED DEFAULT NULL AFTER paymentMethods,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
