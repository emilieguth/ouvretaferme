<?php
namespace preaccounting;

Class SuggestionUi {

	public function __construct() {
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Suggestion::model()->describer($property, [
			'paymentMethod' => s("Mode de règlement"),
		]);

		switch($property) {

			case 'reason' :
				$d->values = [
					Suggestion::DATE => s("Date"),
					Suggestion::THIRD_PARTY => s("Tiers"),
					Suggestion::REFERENCE => s("Référence"),
					Suggestion::AMOUNT => s("Montant"),
					Suggestion::PAYMENT_METHOD => s("Mode de règlement"),
				];
				break;

		}

		return $d;

	}
}
