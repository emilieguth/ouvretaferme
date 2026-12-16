<?php
namespace payment;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'payment' => [
				'title' => s('Règlements'),
				'description' => s('Comment vos clients vous règlent : les modes de règlement que vous acceptez, et ce qui a été encaissé sur vos ventes et vos factures.')
			],
			'payment\Method' => [
				'title' => s('Modes de règlement'),
				'plural' => s('modes de règlement'),
				'singular' => s('mode de règlement'),
				'gender' => 'm',
				'description' => s('Les modes de règlement acceptés par votre structure (espèces, carte, virement...), référencés par vos ventes, vos cahiers de caisse et vos écritures comptables. Seuls ceux que vous avez ajoutés vous-même peuvent être supprimés.')
			],
			'payment\Payment' => [
				'title' => s('Encaissements'),
				'plural' => s('encaissements'),
				'singular' => s('encaissement'),
				'gender' => 'm',
				'description' => s('Ce qui a été encaissé, toutes ventes et factures confondues : montant, mode de règlement, état et date de règlement. En lecture seule, un règlement appartenant à la transaction qu\'il solde : il se pose par les actions de la vente ou de la facture.')
			]
		];

	}

}
?>
