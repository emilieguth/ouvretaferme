<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le règlement d'un remboursement fait chez Stripe hors du bouton « Rembourser », que `\stripe\RefundLib::createRefunded()`
	 * enregistre sur l'avoir, porte `payment.onlineRefunded` et ne se supprime plus. La colonne a une valeur par défaut et
	 * s'ajoute en place ; le script ne marque aucun règlement, la reprise de l'existant est une étape à part.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'payment') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'payment', 'onlineRefunded') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'payment') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'payment', 'onlineRefunded') === FALSE) {
				\data\SchemaLib::exec("ALTER TABLE `".$base."`.`payment` ADD COLUMN onlineRefunded TINYINT(1) NOT NULL DEFAULT '0' AFTER updatable, ALGORITHM=INSTANT");
			}

		}

	}

};
?>
