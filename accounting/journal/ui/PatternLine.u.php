<?php
namespace journal;

class PatternLineUi {

	public static function p(string $property): \PropertyDescriber {

		$d = PatternLine::model()->describer($property, [
			'accountNumber' => s("Compte"),
			'accountLabel' => s("Numéro de compte"),
			'description' => s("Libellé"),
			'type' => s("Type (débit / crédit)"),
			'amountMode' => s("Montant HT"),
			'amountValue' => s("Part"),
			'amountFixed' => s("Montant"),
			'vatRate' => s("Taux de TVA"),
			'vatCoefficient' => s("TVA déductible"),
			'vatRule' => s("Règle de TVA"),
		]);

		switch($property) {

			case 'vatRule' :
				$d->placeholder = s("La règle du compte");
				$d->field = 'select';
				$d->values = \journal\OperationUi::p('vatRule')->values;
				break;

			case 'accountNumber' :
				$d->autocompleteDefault = function(PatternLine $e) {

					$eAccount = $e['eAccount'] ?? new \account\Account();

					return $eAccount->notEmpty() ? $eAccount : NULL;

				};
				$d->autocompleteBody = [
					'withVat' => TRUE,
				];
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				break;

			case 'accountLabel' :
				new \account\AccountUi()->queryLabel($d, \structure\Structure::getConnected(), query: '');
				break;

			case 'description' :
				$d->placeholder = s("Carburant, part professionnelle...");
				break;

			case 'type' :
				$d->values = [
					PatternLine::DEBIT => s("Débit"),
					PatternLine::CREDIT => s("Crédit"),
				];
				break;

			case 'amountMode' :
				$d->values = [
					PatternLine::FULL => s("Tout le montant"),
					PatternLine::PERCENTAGE => s("Une part du montant TTC d'entrée"),
					PatternLine::REMAINING => s("Ce qui reste à ventiler"),
					PatternLine::VAT_COMPLEMENT => s("Le complément de TVA"),
					PatternLine::FIXED_AMOUNT => s("Un montant précis (HT)"),
				];
				$d->field = 'select';
				$d->attributes['mandatory'] = TRUE;
				break;

			case 'amountValue' :
				$d->unit = '%';
				$d->after = \util\FormUi::info(s("Seulement pour une part du montant d'entrée."));
				break;

			case 'amountFixed' :
				$d->field = 'calculation';
				$d->unit = '€';
				$d->after = \util\FormUi::info(s("Seulement pour un montant précis. Il se retire du montant d'entrée avant tout autre calcul."));
				break;

			case 'vatRate' :
				$d->unit = '%';
				$d->after = \util\FormUi::info(s("Laisser vide pour prendre le taux du compte, ou si l'écriture ne porte pas de TVA."));
				break;

			case 'vatCoefficient' :
				$d->unit = '%';
				$d->after = \util\FormUi::info(s("Part de la TVA réellement déduite : 100 % dans le cas courant, 80 % pour un véhicule de tourisme. Laisser les deux champs vides si l'écriture ne porte pas de TVA."));
				break;

		}

		return $d;

	}

}
?>
