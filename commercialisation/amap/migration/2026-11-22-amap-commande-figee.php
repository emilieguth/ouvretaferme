<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'subscriptionEndClosesOrder') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'subscriptionEndClosesOrder') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					ADD COLUMN subscriptionEndClosesOrder TINYINT(1) NOT NULL DEFAULT 0 AFTER subscriptionEndAt,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
