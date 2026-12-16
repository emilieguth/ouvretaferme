<?php
namespace journal;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'journal' => [
				'title' => s('Livre journal'),
				'description' => s('Le livre-journal de votre structure : les journaux qui classent les écritures, les écritures elles-mêmes, et les trames qui les produisent à partir d\'un montant.')
			],
			'journal\JournalCode' => [
				'title' => s('Journaux'),
				'plural' => s('journaux'),
				'singular' => s('journal'),
				'gender' => 'm',
				'description' => s('Le livre journal et les journaux de votre structure (achats, ventes, banque...), utilisés pour classer les écritures.')
			],
			'journal\Pattern' => [
				'title' => s('Trames'),
				'plural' => s('trames'),
				'singular' => s('trame'),
				'gender' => 'f',
				'description' => s('Une ventilation enregistrée une fois pour toutes : un montant et une date suffisent ensuite à en tirer plusieurs écritures. Chaque trame porte ses lignes, qui disent le compte, le sens, la part du montant et la TVA, et parfois une part privée et des tiers qui la font remonter à la saisie. Les lignes s\'envoient avec la trame et remplacent les précédentes : leur cohérence se juge sur l\'ensemble.')
			],
			'journal\Operation' => [
				'title' => s('Écritures comptables'),
				'plural' => s('écritures comptables'),
				'singular' => s('écriture comptable'),
				'gender' => 'f',
				'description' => s('Les écritures du livre-journal, en lecture seule : une écriture appartient toujours à un lot équilibré, elle ne se crée donc pas ligne à ligne.')
			]
		];

	}

	/** Les rattachements d'une écriture et les listes d'une trame, qu'aucune colonne ne porte. */
	public static function apiFields(): array {

		// La ligne d'une trame n'a pas de route, donc aucun schéma nommé : sa forme se décrit ici, et
		// une référence `#/components/schemas/PatternLine` ne désignerait rien.
		$line = [
			'type' => 'object',
			'properties' => [
				'id' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Identifiant de la ligne à modifier, absent pour une ligne à créer")],
				'position' => ['type' => 'integer', 'description' => s("Rang d'affichage, posé d'après l'ordre de la liste envoyée")],
				'accountNumber' => ['type' => 'string', 'description' => s("Compte du plan comptable sur lequel la ligne s'impute")],
				'accountLabel' => ['type' => 'string', 'description' => s("Compte détaillé, qui descend du compte choisi")],
				'description' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Libellé repris sur l'écriture produite")],
				'type' => ['type' => 'string', 'enum' => [\journal\PatternLine::DEBIT, \journal\PatternLine::CREDIT], 'description' => s("Sens de la ligne")],
				'amountMode' => [
					'type' => 'string',
					'enum' => [\journal\PatternLine::FULL, \journal\PatternLine::PERCENTAGE, \journal\PatternLine::REMAINING, \journal\PatternLine::VAT_COMPLEMENT, \journal\PatternLine::FIXED_AMOUNT],
					'description' => s("Ce que la ligne prend du montant d'entrée : tout, une part, ce qui reste, la TVA des autres lignes, ou un montant fixe"),
				],
				'amountValue' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Part du montant en pourcentage, sur une ligne qui en prend une part")],
				'amountFixed' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Montant fixe de la ligne, indépendant du montant d'entrée")],
				'vatRate' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Taux de TVA, à défaut celui du compte")],
				'vatCoefficient' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Part de la TVA effectivement déduite, en pourcentage")],
				'vatRule' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Règle de TVA, à défaut celle du compte")],
			],
		];

		$thirdParties = ['type' => 'array', 'items' => ['type' => 'integer', 'format' => 'int64']];

		return [
			'journal\Pattern' => [
				'thirdParties' => $thirdParties + [
					'description' => s("Références des tiers rattachés à la trame, qui la font remonter en tête de liste à la saisie et pré-remplissent le champ quand il n'y en a qu'un."),
				],
				'thirdPartiesList' => $thirdParties + [
					'description' => s("Références des tiers à rattacher à la trame. La liste envoyée remplace la précédente, et une liste vide les détache tous."),
				],
				'lines' => [
					'type' => 'array',
					'description' => s("Les lignes de la trame, dans l'ordre d'affichage."),
					'items' => $line,
				],
				'linesList' => [
					'type' => 'array',
					'description' => s("Les lignes de la trame, dans l'ordre où elles s'affichent. La liste envoyée remplace la précédente : une ligne absente est supprimée, une ligne qui porte son identifiant est modifiée, une ligne sans identifiant est créée. Leur cohérence se juge sur l'ensemble, une trame devant couvrir exactement le montant d'entrée."),
					'items' => $line,
				],
			],
			'journal\Operation' => [
				'cashflows' => [
					'type' => 'array',
					'description' => s("Références des mouvements bancaires rapprochés de l'écriture, sur une écriture désignée"),
					'items' => ['type' => 'integer', 'format' => 'int64'],
				],
				'assets' => [
					'type' => 'array',
					'description' => s("Immobilisations rattachées à l'écriture, sur une écriture désignée. Le lien porte le montant rattaché et ce qu'il dit de l'écriture."),
					'items' => [
						'type' => 'object',
						'properties' => [
							'asset' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de l'immobilisation")],
							'amount' => ['type' => 'number', 'description' => s("Montant rattaché")],
							'mode' => [
								'type' => 'string',
								'enum' => [OperationAsset::ADD, OperationAsset::MATCH, OperationAsset::AMORTIZATION, OperationAsset::DISPOSAL, OperationAsset::SETTLEMENT],
								'description' => s("Une dépense qui a augmenté la valeur brute, une écriture qui justifie une valeur déjà déclarée, un mouvement d'amortissement, la sortie du bilan, ou le règlement de la cession et la bascule de sa TVA"),
							],
						],
					],
				],
			],
		];

	}

}
?>
