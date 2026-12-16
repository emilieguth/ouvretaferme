<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'abonnement réglé par la cagnotte du client : le mode de règlement de l'offre, et la réservation de l'e-mail de
	 * cagnotte basse de l'abonnement (`\pass\PaymentLib::emailWalletLow()`). Les offres existantes se règlent toutes à la
	 * souscription, la valeur par défaut ; aucun abonnement n'a encore reçu cet e-mail.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'passOffer', 'paymentMode') === FALSE or
				\data\SchemaLib::hasColumn($base, 'pass', 'walletEmailedAt') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'passOffer', 'paymentMode') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`passOffer` ADD COLUMN `paymentMode` enum(\'subscription\', \'wallet\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'subscription\' AFTER `price`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'pass', 'walletEmailedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`pass` ADD COLUMN `walletEmailedAt` datetime NULL DEFAULT NULL AFTER `canceledBy`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
