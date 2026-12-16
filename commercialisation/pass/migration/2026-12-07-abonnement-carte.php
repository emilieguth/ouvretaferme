<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le débit des échéances d'un abonnement par la carte que le client enregistre : la carte et l'accord sur
	 * l'abonnement, le débit et son issue sur chaque échéance (`\pass\PassCardLib`). Aucun client n'a encore
	 * enregistré de carte : toutes les colonnes naissent vides, rien n'est repris.
	 *
	 * Et les trois événements d'historique de la vente de souscription, carte enregistrée, carte retirée et carte
	 * demandée au client (`\pass\PassLib::saveCard()`, `stopCard()`, `requestCard()`) : `selling\HistoryLib::createByElement()` lève sur un événement
	 * absent, dans la transaction qui pose la carte. La liste des événements est gardée une heure en cache, vidée après
	 * l'insertion.
	 */
	private const EVENTS = [
		'pass-card-saved' => 'Carte enregistrée pour les échéances',
		'pass-card-removed' => 'Carte retirée des échéances',
		'pass-card-requested' => 'Carte demandée au client',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'pass', 'cardStoppedAt') === FALSE or
				\data\SchemaLib::hasColumn($base, 'passPayment', 'cardFailure') === FALSE
			) {
				return FALSE;
			}

			foreach(array_keys(self::EVENTS) as $fqn) {
				if($this->hasEvent($base, $fqn) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'pass', 'cardExternalId') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`pass` ADD COLUMN `cardExternalId` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL AFTER `walletEmailedAt`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'pass', 'cardConsentAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`pass` ADD COLUMN `cardConsentAt` datetime NULL DEFAULT NULL AFTER `cardExternalId`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'pass', 'cardStoppedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`pass` ADD COLUMN `cardStoppedAt` datetime NULL DEFAULT NULL AFTER `cardConsentAt`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'passPayment', 'card') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`passPayment` ADD COLUMN `card` enum(\'processing\', \'paid\', \'failed\', \'unknown\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER `secondRemindedAt`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'passPayment', 'cardAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`passPayment` ADD COLUMN `cardAt` datetime NULL DEFAULT NULL AFTER `card`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'passPayment', 'cardPayment') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`passPayment` ADD COLUMN `cardPayment` int unsigned NULL DEFAULT NULL AFTER `cardAt`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'passPayment', 'cardFailure') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`passPayment` ADD COLUMN `cardFailure` enum(\'declined\', \'expired\', \'insufficient\', \'authentication\', \'unreachable\', \'other\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER `cardPayment`, ALGORITHM=INSTANT');
			}

			foreach(self::EVENTS as $fqn => $name) {
				if($this->hasEvent($base, $fqn) === FALSE) {
					\data\SchemaLib::exec('INSERT INTO `'.$base.'`.sellingEvent (name, fqn, color) VALUES ("'.$name.'", "'.$fqn.'", "#aaaaaa")');
				}
			}

		}

		\Cache::redis()->delete('event-all');

	}

	private function hasEvent(string $base, string $fqn): bool {
		return ((int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.sellingEvent WHERE fqn = "'.$fqn.'"') > 0);
	}

};
?>
