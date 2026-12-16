<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentCounts') === FALSE or
				\data\SchemaLib::hasColumn($base, 'amapSubscription', 'paymentCount') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'paymentCounts') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					ADD COLUMN paymentCounts JSON NULL AFTER paymentDates,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'paymentCount') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription
					ADD COLUMN paymentCount TINYINT UNSIGNED NULL AFTER invoicing,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
