<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un mode de règlement créé par la structure peut être une carte bancaire, encaissée par un prestataire
	 * (`paymentMethod.cardProvider`), dont le cahier de caisse « Carte bancaire » peut recevoir les règlements, et un
	 * autre prestataire porte le nom que la structure lui donne (`paymentMethod.cardProviderOther`). Les deux colonnes
	 * sont nullables et s'ajoutent en place ; le script ne classe aucun mode, la reprise de l'existant est l'étape
	 * suivante du fichier de migration, qui laisse le nom vide.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'paymentMethod') === FALSE) {
				continue;
			}

			if(
				\data\SchemaLib::hasColumn($base, 'paymentMethod', 'cardProvider') === FALSE or
				\data\SchemaLib::hasColumn($base, 'paymentMethod', 'cardProviderOther') === FALSE
			) {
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

			if(\data\SchemaLib::hasColumn($base, 'paymentMethod', 'cardProvider') === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`paymentMethod` ADD COLUMN cardProvider ENUM('square','zettle','mypos','up2pay','viva','other') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER online, ALGORITHM=INSTANT");
			}

			if(\data\SchemaLib::hasColumn($base, 'paymentMethod', 'cardProviderOther') === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`paymentMethod` ADD COLUMN cardProviderOther VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL AFTER cardProvider, ALGORITHM=INSTANT");
			}

		}

	}

};
?>
