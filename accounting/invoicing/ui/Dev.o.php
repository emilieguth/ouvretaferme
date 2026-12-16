<?php
namespace invoicing;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'invoicing' => [
				'title' => s('Facturation électronique'),
				'description' => s('Les factures échangées via votre plateforme agréée, avec leur détail ligne à ligne et le suivi de leurs statuts.')
			],
			'invoicing\Invoicing' => [
				'title' => s('Factures électroniques'),
				'plural' => s('factures électroniques'),
				'singular' => s('facture électronique'),
				'gender' => 'f',
				'description' => s('Les factures électroniques que votre structure a émises ou reçues via sa plateforme agréée, avec leur état de paiement et leur dernier statut de plateforme. Elles se consultent uniquement : leur cycle de vie appartient à la plateforme. Lire une facture donne aussi son détail ligne à ligne et l\'historique de ses statuts.')
			],
			'invoicing\Line' => [
				'title' => s('Lignes de facture'),
				'plural' => s('lignes de facture'),
				'singular' => s('ligne de facture'),
				'gender' => 'f',
				'description' => s('Le détail d\'une facture électronique, au format EN 16931 : désignation, quantité, prix unitaire, TVA et compte comptable. Embarqué dans le champ lines d\'une facture.')
			],
			'invoicing\Event' => [
				'title' => s('Événements de facture'),
				'plural' => s('événements de facture'),
				'singular' => s('événement de facture'),
				'gender' => 'm',
				'description' => s('L\'historique des statuts qu\'une facture a traversés sur la plateforme, du dépôt à l\'encaissement, avec le motif éventuel. Embarqué dans le champ events d\'une facture.')
			]
		];

	}

	/** Les collections embarquées dans une facture électronique lue par son identifiant. */
	public static function apiFields(): array {

		return [
			'invoicing\Invoicing' => [
				'lines' => [
					'type' => 'array',
					'description' => s("Lignes de la facture"),
					'items' => ['$ref' => '#/components/schemas/Line'],
				],
				'events' => [
					'type' => 'array',
					'description' => s("Événements échangés avec la plateforme"),
					'items' => ['$ref' => '#/components/schemas/Event'],
				],
			],
			'invoicing\Event' => [
				'amounts' => [
					'type' => 'array',
					'description' => s("Montants rapportés par l'événement, un par code de montant et par bloc transmis, jamais additionnés, car un même événement peut porter un montant approuvé et un montant non approuvé"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'typeCode' => ['type' => 'string', 'description' => s("Code AFNOR du montant"), 'example' => InvoicingSetting::AMOUNT_APPROVED_INCLUDING_VAT],
							'amount' => ['type' => 'number', 'example' => 120.0],
						],
					],
				],
				'notes' => [
					'type' => 'array',
					'description' => s("Notes jointes à l'événement, une par message, dans le texte écrit par la plateforme ou par la partie à la facture, non traduit et non échappé"),
					'items' => ['type' => 'string'],
				],
				'requestedAction' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Code AFNOR de l'action demandée à l'émetteur avec le motif, ou null si aucune action n'est demandée"),
					'example' => EventSetting::REQUESTED_ACTION_CORRECTED_INVOICE,
				],
			],
		];

	}

}
?>
