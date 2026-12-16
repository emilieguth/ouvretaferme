<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le mode Wero fourni par défaut porte le numéro de téléphone auquel les clients de la structure la règlent
	 * (`paymentMethod.phone`). La colonne est nullable et s'ajoute en place ; la ligne modèle et sa copie dans chaque
	 * structure suivent avec le code (`2026-12-09-wero-reference.php`).
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'paymentMethod') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'paymentMethod', 'phone') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'paymentMethod') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'paymentMethod', 'phone') === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`paymentMethod` ADD COLUMN phone VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL AFTER cardProviderOther, ALGORITHM=INSTANT");
			}

		}

	}

};
?>
