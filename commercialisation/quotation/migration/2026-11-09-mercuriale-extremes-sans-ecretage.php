<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollectPrice', 'productHighest') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollectPrice', 'productHighest') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollectPrice
					ADD COLUMN productLowest DECIMAL(10,2) DEFAULT NULL AFTER productHigh,
					ADD COLUMN productHighest DECIMAL(10,2) DEFAULT NULL AFTER productLowest,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
