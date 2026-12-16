<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentContacts') === FALSE or
				\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentItemDetails') === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Aucune coordonnée par défaut : les documents d'une structure qui n'a rien coché restent ce qu'ils étaient
			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentContacts') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingConfiguration ADD COLUMN documentContacts int unsigned NOT NULL DEFAULT 0 AFTER documentTarget, ALGORITHM=INSTANT');
			}

			// 15 = ADDITIONAL | PACKAGING | FROZEN | REFERENCE : tout reste imprimé comme avant le réglage, et la référence
			// reprend le oui/non documentReference qu'elle remplace. La reprise suit l'ajout dans la même garde : rejouée
			// après le déploiement, elle effacerait une référence cochée depuis par la structure.
			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentItemDetails') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingConfiguration ADD COLUMN documentItemDetails int unsigned NOT NULL DEFAULT 15 AFTER documentContacts, ALGORITHM=INSTANT');
				\data\SchemaLib::exec('UPDATE '.$base.'.sellingConfiguration SET documentItemDetails = documentItemDetails & ~8 WHERE documentReference = 0');
			}

		}

	}

};
?>
