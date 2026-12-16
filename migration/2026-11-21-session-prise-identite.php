<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'session', 'userOld') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'session', 'userOld') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.session ADD COLUMN userOld int unsigned NULL DEFAULT NULL AFTER user, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
