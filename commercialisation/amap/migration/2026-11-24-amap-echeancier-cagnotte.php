<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'wallet') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'wallet') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionPayment
					ADD COLUMN wallet INT UNSIGNED NULL AFTER paidBy,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
