<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'événement d'historique d'une souscription d'abonnement réglée dont la facture a été refusée
	 * (`\pass\PassLib::invoiceOnPayment()`) : le règlement est gardé, et l'historique de la vente dit que sa facture
	 * manque. `selling\HistoryLib::createByElement()` lève sur un événement absent, dans la transaction du règlement :
	 * sans cette ligne, le règlement serait défait. La liste des événements est gardée une heure en cache, vidée
	 * après l'insertion.
	 */
	private const FQN = 'pass-invoice-missing';

	private const NAME = 'Facture d\'abonnement non émise';

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if($this->hasEvent($base) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			if($this->hasEvent($base) === FALSE) {
				\data\SchemaLib::exec('INSERT INTO `'.$base.'`.sellingEvent (name, fqn, color) VALUES ("'.self::NAME.'", "'.self::FQN.'", "#aaaaaa")');
			}
		}

		\Cache::redis()->delete('event-all');

	}

	private function hasEvent(string $base): bool {
		return ((int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.sellingEvent WHERE fqn = "'.self::FQN.'"') > 0);
	}

};
?>
