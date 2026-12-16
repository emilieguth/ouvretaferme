<?php
namespace fees;

class HistoryUi {

	public static function p(string $property): \PropertyDescriber {

		$d = History::model()->describer($property, [
			'action' => s("Action"),
		]);

		switch($property) {

			case 'action' :
				$d->values = [
					History::DECLARE => s("Déclarée"),
					History::REOPEN => s("Rouverte pour être corrigée"),
				];
				break;

		}

		return $d;

	}

}
?>
