<?php
namespace quotation;

class ConfigurationUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'quotationAlert' => s("Recevoir automatiquement les prix du moment par e-mail"),
		]);

		switch($property) {

			case 'quotationAlert' :
				$d->values = [
					Configuration::MONTHLY => s("Tous les mois"),
					Configuration::BIMONTHLY => s("Tous les deux mois"),
					Configuration::QUARTERLY => s("Tous les trois mois"),
				];
				$d->placeholder = s("Ne pas recevoir cet e-mail");
				$d->labelAfter = \util\FormUi::info(s("Le 1<sup>er</sup> du mois, vous recevrez à l'adresse e-mail de votre ferme les prix de vente directe relevés dans toute la France."));
				break;

		}

		return $d;

	}

}
?>
