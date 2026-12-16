<?php
namespace company;

class DictionaryItemHistoryUi {

	public static function p(string $property): \PropertyDescriber {

		$d = DictionaryItemHistory::model()->describer($property, [
			'plan' => s("Plan"),
		]);

		switch($property) {

			case 'plan' :
				$d->values = [
					DictionaryItemHistory::AGRICULTURAL => s("Agricole"),
					DictionaryItemHistory::GENERAL => s("Général"),
					DictionaryItemHistory::ASSOCIATION => s("Association"),
				];
				break;

		}

		return $d;

	}

}
?>
