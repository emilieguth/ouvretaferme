<?php
namespace proof;

class DevObserverUi {

	/** Les justificatifs ont leur section, usage de la comptabilité qui garde sa page (`ApiDocLib::getScopeSection()`). */
	public static function apiScopes(): array {

		return [
			'accounting.proof' => [
				// Un titre distinct de celui de proof\Proof : le même nom déclare deux fois le tag, et GitBook
				// n'affiche alors plus aucune catégorie de la référence.
				'title' => s("Pièces justificatives"),
				'description' => s("Ces routes répondent à la clé d'une structure qui tient sa comptabilité et a activé les justificatifs, avec le scope accounting.proof:read ou accounting:read pour lire et accounting.proof:write ou accounting:write pour déposer. Une clé créée en lecture et dépôt porte les deux.")
			]
		];

	}

	public static function apiLabels(): array {

		return [
			'proof' => [
				'title' => s('Justificatifs'),
				'description' => s("Les factures, tickets et autres documents qui justifient vos écritures comptables. Le scope accounting.proof:read ou accounting:read permet de les lire, et le scope accounting.proof:write ou accounting:write d'en déposer.")
			],
			'proof\Proof' => [
				'title' => s('Justificatifs'),
				'plural' => s('justificatifs'),
				'singular' => s('justificatif'),
				'gender' => 'm',
				'description' => s("Les justificatifs déposés par votre structure. Un justificatif porte un fichier PDF, ou jusqu'à 15 photos, une par page. Il est lu après son dépôt, si votre offre le permet, pour en relever le tiers, la date, le montant et la TVA. La liste ne rend un justificatif mis à la corbeille qu'avec le filtre status=deleted, et il reste lisible et téléchargeable par son identifiant. Les filtres dateFrom et dateTo portent sur la date relevée sur le document et écartent un justificatif sans date relevée. Un retrait ou une remise d'espèces à la banque (nature cash-withdrawal ou cash-deposit), ou une remise de chèques (nature cheque-deposit), n'a ni tiers, ni sens, ni TVA, ni échéance, ni mode de règlement : thirdPartyName, direction, vatByRate, vatAutoLiquidation, amountDueForPayment, dueDate et paymentMethod y valent null, même quand ils avaient été relevés ou saisis sous une autre nature. Un avis de versement (nature payment-notice), par lequel un organisme annonce une somme versée à votre structure, est une recette : direction y vaut out, et vatByRate, vatAutoLiquidation, amountDueForPayment, dueDate et paymentMethod y valent null. Un appel de cotisations sociales (nature social-contribution), par lequel un organisme de protection sociale demande le paiement de cotisations personnelles, est une charge sans TVA : direction y vaut in, et vatByRate et vatAutoLiquidation y valent null. Un paiement d'impôt (nature tax-payment), certificat ou avis par lequel l'administration fiscale constate ou demande un paiement de votre structure, est une charge sans TVA : direction y vaut in, et vatByRate, vatAutoLiquidation et amountDueForPayment y valent null. Une relance (nature reminder), par laquelle un fournisseur réclame une facture impayée, porte le numéro de cette facture et le total demandé : direction y vaut in, et vatByRate, vatAutoLiquidation, amountDueForPayment et dueDate y valent null. Un relevé de versements (nature payout-statement), par lequel une plateforme d'encaissement reverse à votre structure les paiements par carte de ses clients après en avoir retenu ses frais, est une recette : direction y vaut out, amount porte le brut des paiements et amountDueForPayment le montant versé sur votre compte, et vatByRate, vatAutoLiquidation, dueDate et paymentMethod y valent null. Un bulletin de paie (nature payslip), que votre structure remet à son salarié, est une charge : direction y vaut in, amount porte le salaire brut et amountDueForPayment le net payé au salarié, et vatByRate, vatAutoLiquidation, dueDate et paymentMethod y valent null. Un relevé bancaire (nature bank-statement), le relevé de compte que votre banque édite, part dans les imports du compte bancaire dont il imprime l'IBAN, ou attend sur sa fiche le choix du compte : il n'a ni tiers, ni sens, ni montant, ni TVA, ni échéance, ni mode de règlement.")
			]
		];

	}

	/**
	 * La forme de la ventilation de TVA, que son type de colonne ne dit pas, les pages, qu'aucune colonne ne
	 * porte, et le dossier, dont les valeurs se lisent dans le modèle, qui les tient toutes, et non dans le describer.
	 */
	public static function apiFields(): array {

		// L'enum se lit dans le modèle, comme `ApiDocLib::enumSchema()` : une valeur que le describer ne nomme
		// pas encore sort quand même, sans libellé
		$folders = array_values(Proof::model()->getPropertyEnum('folder'));
		$labels = ProofUi::p('folder')->values;

		return [
			'proof\Proof' => [
				'folder' => [
					'type' => 'string',
					'enum' => $folders,
					'nullable' => TRUE,
					'example' => $folders[0],
					'description' => s("Dossier. Valeurs : {values}.", ['values' => implode(', ', array_map(fn(string $value) => '`'.$value.'`'.(isset($labels[$value]) ? ' ('.trim(strip_tags($labels[$value])).')' : ''), $folders))]),
				],
				// Ces champs se calculent pour valoir null sur un retrait ou une remise d'espèces : le
				// générateur ne lit plus leur type dans le modèle
				'thirdPartyName' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Nom du tiers"),
				],
				'direction' => [
					'type' => 'string',
					'enum' => array_values(Proof::model()->getPropertyEnum('direction')),
					'nullable' => TRUE,
					'description' => s("Sens du document, in pour un achat et out pour une vente"),
				],
				'dueDate' => [
					'type' => 'string',
					'format' => 'date',
					'nullable' => TRUE,
					'description' => s("Date d'échéance"),
				],
				'vatAutoLiquidation' => [
					'type' => 'boolean',
					'nullable' => TRUE,
					'description' => s("La TVA est due par le preneur (autoliquidation)"),
				],
				'amountDueForPayment' => [
					'type' => 'number',
					'nullable' => TRUE,
					'description' => s("Reste à régler, quand le document déduit de son total TTC un acompte ou un montant déjà payé, au signe du montant. Il vaut null quand le document n'en déduit rien, ou quand la lecture n'a pas pu le vérifier contre le total."),
				],
				'paymentMethod' => [
					'type' => 'string',
					'enum' => array_values(Proof::model()->getPropertyEnum('paymentMethod')),
					'nullable' => TRUE,
					'description' => s("Mode de règlement imprimé sur le document"),
				],
				'vatByRate' => [
					'type' => 'array',
					'nullable' => TRUE,
					'description' => s("Ventilation par taux de TVA relevée sur le document"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'rate' => ['type' => 'number', 'description' => s("Taux de TVA, en pourcentage")],
							'base' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Base hors taxes, quand le document la donne")],
							'amount' => ['type' => 'number', 'description' => s("Montant de la TVA")],
						],
					],
				],
				'pages' => [
					'type' => 'array',
					'description' => s("Les pages du justificatif dans leur ordre, sur un justificatif désigné. Un PDF en porte une seule."),
					'items' => [
						'type' => 'object',
						'properties' => [
							'position' => ['type' => 'integer', 'description' => s("Rang de la page, de 1 à 15, à passer à la route de téléchargement")],
							'type' => ['type' => 'string', 'enum' => ['pdf', 'jpeg', 'png'], 'description' => s("Format du fichier de la page")],
							'size' => ['type' => 'integer', 'description' => s("Poids du fichier, en octets")],
							'available' => ['type' => 'boolean', 'description' => s("Le fichier est conservé. Une page dont le fichier a été effacé à la fin de sa conservation ne se télécharge plus.")],
						],
					],
				],
			],
		];

	}

	/**
	 * Le fichier part en base64 dans le corps JSON : sans cette déclaration, la référence présenterait
	 * le schéma de la ressource comme corps du dépôt.
	 */
	public static function apiRoutes(): array {

		$content = fn(string $description) => [
			'type' => 'string',
			'format' => 'byte',
			'description' => $description,
		];

		return [
			// Le résumé d'une création est celui du cadriciel, « Créer un justificatif » : seul son corps se déclare
			'POST proof' => [
				'body' => [
					'type' => 'object',
					'required' => ['fileName', 'content'],
					'properties' => [
						'fileName' => [
							'type' => 'string',
							'description' => s("Le nom du fichier, extension comprise, qui nomme le justificatif tant que la lecture ne lui en a pas donné un autre"),
						],
						'content' => $content(s("Le fichier encodé en base64, 5 Mo au plus une fois réduit. PDF, JPEG, PNG et HEIC sont acceptés, un HEIC étant converti en JPEG. Un fichier déjà déposé n'est pas refusé : la réponse est 200 et rend l'identifiant du justificatif qui le porte, avec sa fiche si la clé a le scope accounting.proof:read, sans rien écrire sur un justificatif déposé à l'écran ou par e-mail.")),
						'folder' => [
							'type' => 'string',
							'nullable' => TRUE,
							'enum' => ['insurance', 'payroll', 'loan', 'lease'],
							'description' => s("Le dossier où ranger le justificatif, qui n'est alors pas lu : assurance, paie, emprunts, location et crédit-bail"),
						],
					],
				],
			],
			'GET proof/{id}/download' => [
				'label' => s("Télécharger une page d'un justificatif"),
				'response' => [
					'description' => s("Le fichier de la page demandée par son rang, la première par défaut, tel qu'il a été déposé : un PDF, ou une photo en JPEG ou en PNG. La réponse porte le type du fichier."),
					'contentType' => '*/*',
					'schema' => ['type' => 'string', 'format' => 'binary'],
				],
			],
			'POST proof/{id}/file' => [
				'label' => s("Ajouter une page à un justificatif"),
				'body' => [
					'type' => 'object',
					'required' => ['content'],
					'properties' => [
						'content' => $content(s("La photo de la page, encodée en base64, en JPEG, PNG ou HEIC. Un justificatif PDF ne reçoit pas de page, et un justificatif en porte 15 au plus. Seul un justificatif déposé par l'API reçoit une page, celui d'un membre répondant 404.")),
					],
				],
			],
		];

	}

}
?>
