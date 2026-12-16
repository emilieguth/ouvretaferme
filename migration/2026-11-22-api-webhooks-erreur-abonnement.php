<?php
return new class extends \data\UpgradeLib {

	/*
	 * La classe d'échec `subscription` d'un envoi de webhook : l'abonnement a été supprimé, suspendu ou
	 * coupé, ou son adresse a changé, avant que l'envoi parte.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'apiWebhookDelivery', 'error'), "'subscription'") === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'apiWebhookDelivery', 'error'), "'subscription'")) {
				continue;
			}

			// Le jeu de caractères est celui de la colonne : omis, elle prendrait celui de la table
			\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiWebhookDelivery MODIFY error ENUM(\'address\',\'dns\',\'connect\',\'tls\',\'timeout\',\'access\',\'structure\',\'secret\',\'challenge\',\'subscription\') CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL');

		}

	}

};
?>
