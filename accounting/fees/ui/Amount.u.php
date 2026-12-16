<?php
namespace fees;

class AmountUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Amount::model()->describer($property, [
			'nature' => s("Nature des sommes"),
			'amountDeclared' => s("Montant déclaré"),
		]);

		switch($property) {

			// Les intitulés de la déclaration des honoraires (formulaire 10144)
			case 'nature' :
				$d->values = [
					Amount::H => s("Honoraires"),
					Amount::C => s("Commissions"),
					Amount::CO => s("Courtages"),
					Amount::R => s("Ristournes"),
					Amount::JP => s("Jetons de présence"),
					Amount::DA => s("Droits d'auteur"),
					Amount::DI => s("Droits d'inventeur"),
					Amount::AR => s("Autres rémunérations"),
				];
				break;

		}

		return $d;

	}

}
?>
