<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'événement d'historique d'une part de carte collective qui n'a pas pu être vérifiée (`shop\SharedPaymentLib::expire()`).
	 * `selling\HistoryLib::createByElement()` lève sur un événement absent : sans lui, le premier dénouement arrêterait
	 * le passage de `shop/cron/clean:expired`. La liste des événements est gardée une heure en cache, vidée après
	 * l'insertion.
	 */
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
				\data\SchemaLib::exec('INSERT INTO '.$base.'.sellingEvent (name, fqn, color) VALUES ("Paiement non vérifié", "shop-payment-unread", "#aaaaaa")');
			}
		}

		\Cache::redis()->delete('event-all');

	}

	private function hasEvent(string $base): bool {
		return ((int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.sellingEvent WHERE fqn = "shop-payment-unread"') > 0);
	}

};
?>
