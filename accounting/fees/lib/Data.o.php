<?php
namespace fees;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'fees\\Amount' => [
				'amountDeclared' => [\data\AnonymizeSetting::KEEP, 'montant choisi par la structure, qui ne nomme personne'],
			],
			'fees\\History' => [
				'snapshot' => [\data\AnonymizeSetting::CLEAR, 'photo du dépôt, seule à porter le nom, l\'adresse et le SIRET des bénéficiaires'],
			],
		];

	}

}
?>
