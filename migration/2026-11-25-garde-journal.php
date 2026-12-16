<?php
return new class extends \data\UpgradeLib {

	// Le module `security\RowGuardEvent` a quitté le code : il n'y a plus de table à créer, et un script poussé après ce retrait supprime celle qui reste.
	public function check(): bool {
		return TRUE;
	}

	public function run(): void {
	}

};
?>
