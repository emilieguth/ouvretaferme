<?php
return new class extends \data\UpgradeLib {

	/*
	 * La date du dernier changement d'état d'un abonnement de webhook : l'écran dit depuis quand il est
	 * suspendu ou coupé.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'apiWebhook', 'statusAt') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'apiWebhook', 'statusAt')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiWebhook ADD COLUMN statusAt datetime NULL DEFAULT NULL AFTER status, ALGORITHM=INSTANT');

		}

	}

};
?>
