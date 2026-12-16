<?php
namespace cash;

class Import extends ImportElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	// Une réponse gardée pèse jusqu'à plusieurs Mo : aucune lecture courante ne doit la charger
	public static function getSelection(): array {

		return array_values(array_diff(parent::getSelection(), ['raw', 'rawPayouts']));

	}

}
?>
