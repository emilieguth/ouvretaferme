<?php
namespace thirdParty;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'thirdParty\ThirdParty' => [
				'title' => s('Tiers'),
				'plural' => s('tiers'),
				'singular' => s('tiers'),
				'gender' => 'm',
				'description' => s('Les tiers (clients, fournisseurs...) de votre structure, référencés par les comptes comptables et les écritures.')
			]
		];

	}

}
?>
