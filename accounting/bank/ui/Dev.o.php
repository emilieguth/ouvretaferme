<?php
namespace bank;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'bank' => [
				'title' => s('Banque'),
				'description' => s('Vos comptes bancaires et les mouvements qui y sont importés, avec leur état de rapprochement.')
			],
			'bank\BankAccount' => [
				'title' => s('Comptes bancaires'),
				'plural' => s('comptes bancaires'),
				'singular' => s('compte bancaire'),
				'gender' => 'm',
				'description' => s('Les comptes bancaires de votre structure.')
			],
			'bank\Cashflow' => [
				'title' => s('Opérations bancaires'),
				'plural' => s('mouvements bancaires'),
				'singular' => s('mouvement bancaire'),
				'gender' => 'm',
				'description' => s('Les mouvements importés depuis vos comptes bancaires, avec leur état de rapprochement et le compte auquel ils appartiennent. Les mouvements supprimés ne sont jamais renvoyés. Lire un mouvement donne aussi les rapprochements qui le justifient.')
			],
			'bank\Reconciliation' => [
				'title' => s('Rapprochements bancaires'),
				'plural' => s('rapprochements'),
				'singular' => s('rapprochement'),
				'gender' => 'm',
				'description' => s('Ce à quoi un mouvement bancaire a été rapproché : une facture, une vente, une opération de caisse, un mouvement de cagnotte ou une facture électronique. Un mouvement peut en porter plusieurs, dont les montants se totalisent au sien. Embarqués dans le champ reconciliations d\'un mouvement bancaire.')
			]
		];

	}

	/** Les champs que le compte tient de la connexion bancaire, et non de sa propre fiche. */
	public static function apiFields(): array {

		return [
			'bank\BankAccount' => [
				'bankName' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Nom de la banque, tel que la connexion le renvoie")],
				'balance' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Dernier solde connu")],
				'balanceUpdate' => ['type' => 'string', 'format' => 'date-time', 'nullable' => TRUE, 'description' => s("Date de ce dernier solde")],
			],
			'bank\Cashflow' => [
				'reconciliations' => [
					'type' => 'array',
					'description' => s("Ce à quoi ce mouvement a été rapproché"),
					'items' => ['$ref' => '#/components/schemas/Reconciliation'],
				],
				// L'annotation n'a pas de route, donc aucun schéma nommé : sa forme se décrit ici.
				'annotations' => [
					'type' => 'array',
					'description' => s("Les notes portées sur ce mouvement, sur un mouvement désigné"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'id' => ['type' => 'integer', 'format' => 'int64'],
							'text' => ['type' => 'string', 'description' => s("Texte de la note")],
							'author' => [
								'type' => 'object',
								'description' => s("Qui l'a écrite"),
								'properties' => [
									'firstName' => ['type' => 'string'],
									'lastName' => ['type' => 'string'],
								],
							],
							'createdAt' => ['type' => 'string', 'format' => 'date-time'],
							'updatedAt' => ['type' => 'string', 'format' => 'date-time', 'nullable' => TRUE],
						],
					],
				],
			],
		];

	}

}
?>
