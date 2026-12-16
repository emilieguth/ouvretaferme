<?php
namespace payment;

class ConfigurationUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'cardPartner' => s("Moyen de paiement en ligne par défaut"),
		]);

		switch($property) {

			case 'cardPartner' :
				$d->values = [
					Configuration::STRIPE => s("Stripe"),
					Configuration::SUMUP => s("SumUp"),
					Configuration::NONE => s("Aucun"),
				];
				break;

		}

		return $d;

	}

}
?>
