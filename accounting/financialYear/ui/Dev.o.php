<?php
namespace financialYear;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			// 'group' => 'account' : l'exercice a quitté le package account, mais pas le chapitre de
			// la doc. Sans cette clé, getGroupLabel() prendrait le package comme groupe et ouvrirait
			// une section « FinancialYear » sans libellé à côté de « Comptabilité générale ».
			'financialYear\FinancialYear' => [
				'group' => 'account',
				'title' => s('Exercices comptables'),
				'plural' => s('exercices comptables'),
				'singular' => s('exercice comptable'),
				'gender' => 'm',
				'description' => s('Les exercices comptables de votre structure.')
			],
		];

	}

	/**
	 * Les routes de lecture de l'exercice ne rendent pas l'exercice mais un document : sans
	 * cette déclaration, la référence OpenAPI présenterait le schéma de la ressource à leur place.
	 */
	public static function apiRoutes(): array {

		$amount = fn(string $description) => ['type' => 'number', 'format' => 'double', 'description' => $description];

		$operation = [
			'type' => 'object',
			'properties' => [
				'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de l'écriture")],
				'date' => ['type' => 'string', 'format' => 'date', 'description' => s("Date de l'écriture")],
				'document' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Pièce comptable justifiant l'écriture")],
				'description' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Libellé de l'écriture")],
				'thirdParty' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du tiers")],
				'thirdPartyName' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Nom du tiers, pour que le document se lise sans second appel")],
				'debit' => ['type' => 'number', 'format' => 'double', 'nullable' => TRUE, 'description' => s("Montant au débit, nul si l'écriture est au crédit")],
				'credit' => ['type' => 'number', 'format' => 'double', 'nullable' => TRUE, 'description' => s("Montant au crédit, nul si l'écriture est au débit")],
				'balance' => $amount(s("Solde du compte après cette écriture")),
			],
		];

		return [
			'GET financialYear/{id}/fec' => [
				'label' => s("Obtenir le fichier des écritures comptables"),
				'response' => [
					'description' => s("Le fichier des écritures comptables de l'exercice."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'filename' => ['type' => 'string', 'description' => s("Nom réglementaire du fichier")],
							'lines' => ['type' => 'integer', 'description' => s("Nombre d'écritures, en-tête non compris")],
							'content' => ['type' => 'string', 'description' => s("Contenu du fichier, colonnes séparées par des tabulations")],
						],
					],
				],
			],
			'GET financialYear/{id}/book' => [
				'label' => s("Obtenir le grand livre"),
				'response' => [
					'description' => s("Les écritures de l'exercice rangées sous leur compte."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'accounts' => [
								'type' => 'array',
								'description' => s("Un élément par compte mouvementé, dans l'ordre des numéros"),
								'items' => [
									'type' => 'object',
									'properties' => [
										'class' => ['type' => 'string', 'description' => s("Classe du compte, ses trois premiers chiffres")],
										'account' => ['type' => 'string', 'description' => s("Numéro du compte sur huit chiffres")],
										'label' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Libellé du compte au plan comptable, absent si le numéro n'y figure pas")],
										'debit' => $amount(s("Total porté au débit du compte")),
										'credit' => $amount(s("Total porté au crédit du compte")),
										'balance' => $amount(s("Solde du compte, son débit moins son crédit")),
										'operations' => ['type' => 'array', 'items' => $operation, 'description' => s("Écritures du compte, par date")],
									],
								],
							],
							'debit' => $amount(s("Total porté au débit, tous comptes confondus")),
							'credit' => $amount(s("Total porté au crédit, tous comptes confondus")),
							'balance' => $amount(s("Solde du livre, nul dès lors que l'exercice est équilibré")),
						],
					],
				],
			],
			'GET financialYear/{id}/balance' => [
				'label' => s("Obtenir la balance"),
				'response' => [
					'description' => s("Un compte par ligne, avec son débit, son crédit et son solde."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'precision' => ['type' => 'integer', 'description' => s("Nombre de chiffres sur lequel les comptes ont été regroupés")],
							'lines' => [
								'type' => 'array',
								'items' => [
									'type' => 'object',
									'properties' => [
										'number' => ['type' => 'string', 'description' => s("Numéro sur lequel la ligne regroupe, à la précision demandée")],
										'account' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Numéro du compte du plan comptable qui porte le libellé")],
										'accountDetail' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Chiffres du regroupement que le compte trouvé ne couvre pas")],
										'label' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Libellé du compte au plan comptable")],
										'debit' => $amount(s("Total porté au débit sur la période")),
										'credit' => $amount(s("Total porté au crédit sur la période")),
										'balance' => $amount(s("Solde de la ligne, son débit moins son crédit")),
									],
								],
							],
							'debit' => $amount(s("Total porté au débit, toutes lignes confondues")),
							'credit' => $amount(s("Total porté au crédit, toutes lignes confondues")),
						],
					],
				],
			],
			'GET financialYear/{id}/document' => [
				'label' => s("Télécharger un état financier"),
				'response' => [
					'description' => s("Le PDF de l'état financier demandé par son type, tel qu'il a été généré."),
					'contentType' => 'application/pdf',
					'schema' => ['type' => 'string', 'format' => 'binary'],
				],
			],
		];

	}

	/** Les états financiers déjà générés, indexés par type de document. */
	public static function apiFields(): array {

		return [
			'financialYear\FinancialYear' => [
				'documents' => [
					'type' => 'object',
					'description' => s("Adresses des états financiers générés, indexées par type de document. Chacune se lit avec la même clé que les autres appels. Au livre des recettes, ni balance, ni grand livre, ni SIG, ni compte de résultat, ni bilan n'y figurent."),
					'additionalProperties' => ['type' => 'string', 'format' => 'uri'],
				],
			],
		];

	}

}
?>
