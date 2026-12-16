<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les événements d'historique d'une facture que la comptabilité écrit : son rapprochement en banque ou
	 * dans un cahier de caisse, le passage en comptabilité de la facture et de ses règlements, et chacun de ces
	 * gestes défait. `selling\HistoryLib::createByElement()` lève sur un événement absent, dans la transaction
	 * du geste : sans ces lignes, tout rapprochement et toute intégration d'une facture échoueraient. La liste
	 * des événements est gardée une heure en cache, vidée après l'insertion.
	 */
	// Des valeurs littérales, sans guillemet : elles s'écrivent telles quelles dans la requête
	private const EVENTS = [
		'invoice-bank-reconciled' => 'Rapprochée en banque',
		'invoice-bank-unreconciled' => 'Rapprochement bancaire défait',
		'invoice-cash-reconciled' => 'Rapprochée dans le cahier de caisse',
		'invoice-cash-unreconciled' => 'Rapprochement de caisse défait',
		'invoice-accounted' => 'Facture intégrée en comptabilité',
		'invoice-unaccounted' => 'Facture retirée de la comptabilité',
		'invoice-payment-accounted' => 'Règlement intégré en comptabilité',
		'invoice-payment-unaccounted' => 'Règlement retiré de la comptabilité',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {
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
