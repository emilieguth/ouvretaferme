<?php
return new class extends \data\UpgradeLib {

	private const COLUMNS = ['postponedFrom', 'checkReceivedAt', 'checkReceivedBy'];

	public function check(): bool {

		foreach($this->getBases() as $base) {
			foreach(self::COLUMNS as $column) {
				if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', $column) === FALSE) {
					return FALSE;
				}
			}
			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'checksRemindedAt') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'postponedFrom') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionPayment ADD COLUMN postponedFrom DATE DEFAULT NULL AFTER dueAt, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'checkReceivedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionPayment ADD COLUMN checkReceivedAt DATE DEFAULT NULL AFTER wallet, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'checkReceivedBy') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionPayment ADD COLUMN checkReceivedBy INT UNSIGNED DEFAULT NULL AFTER checkReceivedAt, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'checksRemindedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription ADD COLUMN checksRemindedAt DATETIME DEFAULT NULL AFTER declinedAt, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
