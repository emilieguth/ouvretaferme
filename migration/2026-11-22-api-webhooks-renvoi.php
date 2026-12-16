<?php
return new class extends \data\UpgradeLib {

	/*
	 * La date du dernier renvoi d'un envoi de webhook demandé par la structure : un envoi ne se renvoie
	 * qu'une fois par heure, et le renvoi compte au plafond horaire de la structure.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'apiWebhookDelivery', 'resentAt') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'apiWebhookDelivery', 'resentAt')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiWebhookDelivery ADD COLUMN resentAt datetime NULL DEFAULT NULL AFTER sentAt, ALGORITHM=INSTANT');

		}

	}

};
?>
