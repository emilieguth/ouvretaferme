<?php
namespace journal;

class DeferralUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Deferral::model()->describer($property, [
			'type' => s("Type"),
			'operation' => s("Écriture"),
			'startDate' => s("Début de la période"),
			'endDate' => s("Fin de la période"),
			'amount' => s("Part reportée (HT)"),
			'financialYear' => s("Exercice comptable"),
			'status' => s("Statut"),
		]);

		switch($property) {

			case 'operation':
				$d->autocompleteBody = fn(\util\FormUi $form, Deferral $e) => [
					'accountClass' => match($e['type']) {
						Deferral::CHARGE => \account\AccountSetting::CHARGE_ACCOUNT_CLASS,
						Deferral::PRODUCT => \account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
					},
					'financialYear' => $e['financialYear']['id'],
				];
				new OperationWriteUi()->queryForDeferral($d, GET('structure', 'structure\Structure'));
				break;

			case 'status':
				$d->values = [
					Deferral::PLANNED => s("Planifiée"),
					Deferral::RECORDED => s("Constatée"),
					Deferral::DEFERRED => s("Reportée"),
					Deferral::CANCELLED => s("Annulée"),
				];
				break;

			case 'type':
				$d->values = [
					Deferral::CHARGE => s("Charge"),
					Deferral::PRODUCT => s("Produit"),
				];
				break;

		}

		return $d;

	}

}
?>
