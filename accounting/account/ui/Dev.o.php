<?php
namespace account;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'account' => [
				'title' => s('Comptabilité générale'),
				'description' => s('Le cadre de votre comptabilité : les exercices et le plan comptable auxquels se rattachent les écritures.')
			],
			'account\Account' => [
				'title' => s('Plan comptable'),
				'plural' => s('comptes comptables'),
				'singular' => s('compte comptable'),
				'gender' => 'm',
				'description' => s('Le plan comptable de votre structure : les comptes utilisés dans les écritures, rattachés à un exercice comptable.')
			]
		];

	}

	public static function apiFields(): array {

		return [
			'account\Account' => [
				'vatRate' => ['type' => 'number', 'nullable' => TRUE, 'example' => 20.0, 'description' => s("Taux de TVA du compte en pourcentage, par exemple 20 ou 5.5, choisi parmi les taux de TVA de la structure")],
			]
		];

	}

}
?>
