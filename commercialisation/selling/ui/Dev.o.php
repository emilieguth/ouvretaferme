<?php
namespace selling;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			// Le package couvre six sujets que la référence sépare, faute de quoi ses treize modules
			// s'entassent sous une même entrée : les clients (groupe par défaut du package), la caisse
			// enregistreuse, les ventes, les paniers, la facturation et la boutique collective. Les
			// libellés de menu sont courts parce que leur groupe les resitue ("Caisse enregistreuse >
			// Ventes"), là où le nom du tag, lui, reste complet et unique — il sert d'identifiant
			// OpenAPI et de titre de schéma.
			'selling' => [
				'title' => s('Clientèle'),
				'menu' => s('Clients'),
				'description' => s('À qui vous vendez : vos clients, les groupes qui les segmentent et les prix que vous leur réservez.')
			],
			'selling:composition' => [
				'title' => s('Paniers'),
				'description' => s('Ce que contiennent vos paniers : les compositions qui se succèdent dans le temps, et les produits qui remplissent chacune.')
			],
			// Groupes à une seule ressource : buildTagTree() les supprime et remonte la ressource
			// directement sous le scope, au même niveau que les ventes et la caisse.
			'selling:invoice' => [
				'title' => s('Facturation')
			],
			'selling:shared' => [
				'title' => s('Commandes collectives')
			],
			'selling:market' => [
				'title' => s('Caisse enregistreuse'),
				'description' => s("La vente directe journée par journée : le marché, les articles proposés à l'étal ce jour-là et les ventes qui y sont encaissées.")
			],
			'selling:sale' => [
				'title' => s('Ventes et articles'),
				'menu' => s('Ventes'),
				'description' => s("Vos ventes et le détail des articles qu'elles portent.")
			],
			'selling\Composition' => [
				'title' => s('Compositions'),
				'group' => 'selling:composition',
				'plural' => s('compositions'),
				'singular' => s('composition'),
				'gender' => 'f',
				'description' => s("Ce que contient un panier à partir d'une date donnée. Les compositions d'un même panier se succèdent sans se chevaucher, et la date de fin de chacune découle de la suivante. Modifier une composition change le contenu des ventes déjà livrées et non facturées sur la période qu'elle couvre, ce qui n'est plus possible passé trente jours.")
			],
			'selling\CompositionItem' => [
				'title' => s('Ingrédients de panier'),
				'menu' => s('Ingrédients'),
				'group' => 'selling:composition',
				'plural' => s('ingrédients de panier'),
				'singular' => s('ingrédient de panier'),
				'gender' => 'm',
				'description' => s("Le contenu d'une composition : un produit de votre catalogue, sa quantité et le prix qu'il représente dans le panier. À ne pas confondre avec le détail figé dans une vente, qui en est une copie répartie au prorata du prix payé et se lit sous la ligne de vente.")
			],
			'selling\Customer' => [
				'title' => s('Clients'),
				'plural' => s('clients'),
				'singular' => s('client'),
				'gender' => 'm',
				'description' => s('Vos clients particuliers, professionnels et points de vente. La catégorie détermine les champs attendus : coordonnées de facturation et numéro de TVA pour un professionnel, identité seule pour un point de vente.')
			],
			'selling\Item' => [
				'title' => s('Articles de vente'),
				'menu' => s('Articles'),
				'group' => 'selling:sale',
				'plural' => s('articles de vente'),
				'singular' => s('article de vente'),
				'gender' => 'm',
				'description' => s("Les articles d'une vente. Un article porte un produit de votre catalogue, ou une désignation libre dont vous fixez la nature et le prix. Il garde le prix retenu au moment de la vente.")
			],
			'selling\History' => [
				'title' => s('Événements de vente'),
				'menu' => s('Événements'),
				'group' => 'selling:sale',
				'plural' => s('événements'),
				'singular' => s('événement'),
				'gender' => 'm',
				'description' => s("Les changements d'état d'une vente ou d'une facture, de sa création à son règlement. Chaque événement sort sous un identifiant stable (sale-created, sale-delivered) et non sous son libellé, qui est traduit. Embarqués dans le champ events d'une vente ou d'une facture.")
			],
			'selling\Sale' => [
				'title' => s('Ventes'),
				'group' => 'selling:sale',
				'plural' => s('ventes'),
				'singular' => s('vente'),
				'gender' => 'f',
				'description' => s("Vos ventes, avec leurs articles et leur historique. Ses montants se recalculent à chaque changement d'article, et ses changements d'état (confirmer, livrer, annuler…) passent par les actions de la vente.")
			],
			'selling\Market' => [
				'title' => s('Marchés'),
				'menu' => s('Caisse'),
				'group' => 'selling:market',
				'plural' => s('marchés'),
				'singular' => s('marché'),
				'gender' => 'm',
				'description' => s("Une journée de vente directe : marché, vente à la ferme, tournée. Le marché porte les articles proposés ce jour-là avec leur prix, et ses totaux sont l'agrégat des ventes encaissées, pas la somme de ses articles.")
			],
			'selling\MarketSale' => [
				'title' => s('Ventes en caisse'),
				'menu' => s('Ventes'),
				'group' => 'selling:market',
				'plural' => s('ventes en caisse'),
				'singular' => s('vente en caisse'),
				'gender' => 'f',
				'description' => s("Les ventes encaissées sur un marché. Le plus souvent anonymes, elles reprennent les articles proposés par le marché et n'entrent dans ses totaux qu'une fois payées. Un appareil de caisse qui a encaissé sans réseau envoie sa vente avec sa clé et son numéro sur l'appareil. Renvoyée, la même vente rend celle déjà créée et répond 200 au lieu de 201. Un numéro déjà reçu, renvoyé avec un autre maillon, rend aussi la première vente et répond 200, sans créer la seconde, et le gérant en est averti. Quand l'un des deux envois n'a pas de maillon, c'est l'heure de vente envoyée par l'appareil qui les compare, telle qu'il l'a envoyée. Un appareil qui n'envoie ni maillon ni heure de vente ne permet pas de voir qu'un numéro a servi deux fois. Un appareil envoie sous un service pris sur le marché. Sur un marché clos, terminé, facturé ou annulé, ou après le rendu du service, l'envoi ne devient pas une vente et la réponse est 202. Le serveur n'en garde, hors des totaux, que l'en-tête de la vente, c'est-à-dire la clé, le numéro, le maillon et l'heure de vente, et l'appareil conserve ses articles et ses règlements jusqu'à ce que l'API les reçoive. Une réponse 409 dit que la vente n'a pas été enregistrée et qu'elle se renvoie telle quelle, après une attente et jamais aussitôt. Une ferme école n'encaisse pas, ce que dit un code 412 avec l'erreur market_school.")
			],
			'selling\MarketDevice' => [
				'title' => s('Services des appareils de caisse'),
				'menu' => s('Appareils'),
				'group' => 'selling:market',
				'plural' => s('services d\'appareil de caisse'),
				'singular' => s('service d\'appareil de caisse'),
				'gender' => 'm',
				'description' => s("Le service d'un appareil de caisse sur un marché, pris avant sa première vente et rendu quand il n'a plus rien à envoyer. La clé, un uuid v4 tiré par l'appareil, vaut pour un seul service : un appareil qui reprend un service en tire une nouvelle. Un service rendu ne se reprend pas. Un marché accepte au plus 10 services en même temps et 30 en tout. Une réponse 409 dit que rien n'a été enregistré et que la demande se renvoie telle quelle, après une attente et jamais aussitôt.")
			],
			'selling\MarketSaleUnsealed' => [
				'title' => s('Ventes déclarées sans sceau'),
				'menu' => s('Ventes sans sceau'),
				'group' => 'selling:market',
				'plural' => s('ventes déclarées sans sceau'),
				'singular' => s('vente déclarée sans sceau'),
				'gender' => 'f',
				'description' => s("Une vente qu'un appareil de caisse a encaissée sans pouvoir la sceller, parce qu'il ne reconnait plus son service ou que la prise de son service n'a jamais été reçue. L'appareil la déclare sous une clé qu'il a tirée pour elle, et le serveur la garde telle qu'elle est envoyée, hors du marché et de ses totaux, jusqu'à ce que le gérant l'ajoute au marché ou la laisse en dehors. La ressource est désignée par cette clé. La même vente renvoyée sous sa clé rend celle déjà déclarée et répond 200 au lieu de 201. Une vente scellée qui cite la clé en unsealedKey sur POST marketSale prend la place de la vente déclarée. Une réponse 409 market_device_retry dit que rien n'a été enregistré : l'appareil renvoie la demande telle quelle, après une attente et jamais aussitôt.")
			],
			'selling\MarketSaleItem' => [
				'title' => s('Articles de caisse'),
				'menu' => s('Articles'),
				'group' => 'selling:market',
				'plural' => s('articles de caisse'),
				'singular' => s('article de caisse'),
				'gender' => 'm',
				'description' => s("Les articles d'une vente encaissée en caisse. Chacun reprend un article proposé par le marché, dont il garde le nom, et prend le prix affiché à l'étal quand unitPrice est nul.")
			],
			'selling\Invoice' => [
				'title' => s('Factures'),
				'group' => 'selling:invoice',
				'plural' => s('factures'),
				'singular' => s('facture'),
				'gender' => 'f',
				'description' => s("Vos factures. Une facture de solde regroupe des ventes livrées d'un même client ; une facture d'acompte s'adosse à un règlement encaissé d'avance. Elle ne se modifie pas une fois émise : elle se confirme, s'envoie, se relance, et se régénère si besoin.")
			],
			'selling\SharedSale' => [
				'title' => s('Commandes de boutique collective'),
				'group' => 'selling:shared',
				'plural' => s('commandes de boutique collective'),
				'singular' => s('commande de boutique collective'),
				'gender' => 'f',
				'description' => s("Les commandes passées sur une boutique collective, tenue pour plusieurs producteurs, vues par la structure qui la tient. Une commande n'a pas d'articles à elle : son contenu est réparti en autant de ventes que de producteurs concernés, et ses totaux en sont la somme.")
			],
			'selling\Grid' => [
				'title' => s('Prix personnalisés'),
				'plural' => s('prix personnalisés'),
				'singular' => s('prix personnalisé'),
				'gender' => 'm',
				'description' => s("Les prix que vous appliquez à un client ou à un groupe de clients sur un produit, en remplacement du prix du catalogue. Le prix de base ne sert qu'à afficher un prix barré.")
			],
			'selling\CustomerGroup' => [
				'title' => s('Groupes de clients'),
				'plural' => s('groupes de clients'),
				'singular' => s('groupe de clients'),
				'gender' => 'm',
				'description' => s('Les groupes utilisés pour segmenter vos clients (tarifs, restrictions de vente).')
			],
			'selling\Configuration' => [
				'title' => s('Configuration des ventes'),
				'plural' => s('configurations des ventes'),
				'singular' => s('configuration des ventes'),
				'gender' => 'f',
				'description' => s('Les réglages des ventes de votre structure : taux de TVA proposés par défaut, adresse de facturation électronique, et les réglages de la caisse. Une seule fiche par structure. Seuls les six réglages de la caisse sont modifiables, par qui gère la structure, comme sur la page Réglages de la caisse. Une structure dont le pays n\'est pas vérifié est refusée.')
			]
		];

	}

	/**
	 * Le résumé des routes dont le motif ne dit pas ce qu'elles font : les gestes du cycle de vente
	 * et de la caisse, qu'un dernier segment anglais nomme à peine ('draft', 'dissociate'), et les
	 * sous-listes, qui listent autre chose que la ressource qui les porte — celles-ci ajoutent le
	 * module qu'elles rendent, faute de quoi la doc les décrirait sous le schéma de leur parent.
	 */
	/**
	 * Les champs qu'aucune colonne ne porte : compteurs, collections embarquées et valeurs
	 * recalculées par les corrélations de *_0_1beta.a.php.
	 */
	public static function apiFields(): array {

		$itemsCount = ['type' => 'integer', 'description' => s("Nombre de lignes")];

		// Les règlements d'une transaction sortent à plat, dans la forme que leur remplacement reçoit
		// (Sale_0_1betaApi::getPayments()), et non sous le schéma de la ressource payment
		$payment = fn(array $properties) => [
			'type' => 'array',
			'description' => s("Règlements enregistrés"),
			'items' => ['type' => 'object', 'properties' => $properties],
		];

		$paymentId = ['type' => 'integer', 'format' => 'int64'];
		$paymentMethod = ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du mode de règlement")];
		$paymentMethodName = ['type' => 'string'];
		$paymentAmount = ['type' => 'number'];
		$paymentStatus = ['type' => 'string', 'enum' => [\payment\Payment::NOT_PAID, \payment\Payment::PAID, \payment\Payment::FAILED]];
		$paymentPaidAt = ['type' => 'string', 'format' => 'date', 'nullable' => TRUE];
		$paymentLockedCause = s("Vrai quand le règlement ne peut plus être modifié, parce qu'il a été rapproché d'une opération bancaire, inscrit au journal de caisse, clôturé, ou encaissé par Stripe ou par SumUp.");
		$paymentLocked = ['type' => 'boolean', 'description' => $paymentLockedCause.' '.s("Renvoyé dans un remplacement des règlements, il fait refuser l'appel. Absent du corps, il est gardé tel quel.")];
		$paymentLockedMarket = ['type' => 'boolean', 'description' => $paymentLockedCause.' '.s("Un nouveau montant envoyé sur son mode de règlement (`marketSale/{id}/payment`) est alors refusé.")];

		// Les champs qui disent pourquoi une écriture sur la vente sera refusée, rendus tels que la base les porte
		$secured = fn(string $element) => ['type' => 'boolean', 'description' => s("Vrai quand l'enregistrement {element} a été rendu inaltérable, signé et chaîné, comme l'administration fiscale le demande à un logiciel de caisse (BOI-TVA-DECLA-30-10-30). La suppression est alors refusée.", ['element' => $element])];
		$readerCheckoutSent = fn(string $description) => ['type' => 'boolean', 'description' => $description];

		$events = ['type' => 'array', 'description' => s("Historique des changements d'état"), 'items' => ['$ref' => '#/components/schemas/History']];

		// La colonne items compte les lignes ; la corrélation rend la liste complète. Sans cette
		// déclaration le schéma annoncerait l'entier de la colonne pour un tableau d'objets.
		$items = fn(string $schema) => [
			'type' => 'array',
			'description' => s("Lignes de la vente"),
			'items' => ['$ref' => '#/components/schemas/'.$schema],
		];
		$ingredients = ['type' => 'array', 'description' => s("Lignes qui composent le panier"), 'items' => ['$ref' => '#/components/schemas/Item']];

		$documentEmails = fn(string $description) => [
			'type' => 'string',
			'nullable' => TRUE,
			'description' => $description.'. '.s("Une ou plusieurs adresses séparées par des virgules, {value} au plus, chacune recevant son propre message.", \selling\SellingSetting::CUSTOMER_DOCUMENT_EMAILS),
			'example' => 'compta@example.org, direction@example.org',
		];

		return [
			'selling\Sale' => [
				'shopDate' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Identifiant de la date de livraison de boutique dont la vente est une commande, ou null pour une vente hors boutique")],
				'structureName' => ['type' => 'string', 'description' => s("Nom du producteur, rendu seulement sur la vente d'un producteur d'une commande groupée")],
				'itemsCount' => $itemsCount,
				'items' => $items('Item'),
				'events' => $events,
				'payments' => $payment([
					'id' => $paymentId,
					'method' => $paymentMethod,
					'methodName' => $paymentMethodName,
					'amountIncludingVat' => $paymentAmount,
					'status' => $paymentStatus,
					'paidAt' => $paymentPaidAt,
					'locked' => $paymentLocked,
				]),
				'closed' => ['type' => 'boolean', 'description' => s("Vrai quand la vente est clôturée. Ses règlements, son client, son statut et sa date ne peuvent plus être modifiés.")],
				'secured' => $secured(s("de la vente")),
				'shopShared' => ['type' => 'boolean', 'description' => s("Vrai pour une vente passée sur une boutique collective. Son client, ses frais de livraison et son adresse de livraison ne peuvent pas être modifiés.")],
				'stripeRefundSent' => ['type' => 'boolean', 'description' => s("Vrai quand un remboursement a été demandé à Stripe pour cette vente. Ses règlements, son client et son statut ne peuvent plus être modifiés, et elle ne peut plus être supprimée. Rendu sur une vente désignée, jamais dans une liste.")],
				'readerCheckoutSent' => $readerCheckoutSent(s("Vrai quand un paiement de la vente attend au TPE. Tant que dure l'attente, ses règlements ne peuvent pas être modifiés, et elle ne peut être ni annulée, ni remise en brouillon, ni supprimée. Rendu sur une vente désignée, jamais dans une liste.")),
			],
			'selling\Invoice' => [
				'events' => $events,
				// amount reprend le montant du taux dans le sens de la facture : hors taxes quand
				// taxes vaut excluding, toutes taxes quand il vaut including.
				'vatByRate' => [
					'type' => 'array',
					'description' => s("Ventilation par taux de TVA"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'vatRate' => ['type' => 'number'],
							'amount' => ['type' => 'number'],
							'amountExcludingVat' => ['type' => 'number'],
							'amountIncludingVat' => ['type' => 'number'],
							'vat' => ['type' => 'number'],
						],
					],
				],
				'payments' => $payment([
					'id' => $paymentId,
					'method' => $paymentMethod,
					'methodName' => $paymentMethodName,
					'amountIncludingVat' => $paymentAmount,
					'status' => $paymentStatus,
					'paidAt' => $paymentPaidAt,
					'locked' => $paymentLocked,
				]),
			],
			'selling\Market' => [
				'customerName' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Nom du point de vente du marché")],
				'secured' => $secured(s("du marché")),
				'readerCheckoutSent' => $readerCheckoutSent(s("Vrai quand un paiement attend au TPE, pour une vente du marché ou pour un service d'appareil. Tant que dure l'attente, le marché ne peut pas être clôturé. Rendu sur un marché désigné, jamais dans une liste.")),
				'itemsCount' => $itemsCount,
				'items' => $items('Item'),
			],
			'selling\MarketDevice' => [
				'market' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du marché")],
				'key' => ['type' => 'string', 'format' => 'uuid', 'minLength' => 36, 'maxLength' => 36, 'example' => '3f6c2a91-8d4e-4b7a-9c15-6e2d8a4f1b03', 'description' => s("Clé du service, tirée par l'appareil. Absente du service d'une autre personne, sauf pour un administrateur de la structure")],
				'chainHash' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64, 'nullable' => TRUE, 'example' => '882e0dabc11b4d2126c3efed0c975557c1df881bc91a96663bf59b19b874ffee', 'description' => s("Dernier maillon reçu du service, 64 caractères hexadécimaux, null tant que le serveur n'en a reçu aucun. Absent du service d'une autre personne, sauf pour un administrateur de la structure")],
				'pending' => ['type' => 'integer', 'example' => 1, 'description' => s("Nombre de ventes que l'appareil gardait à envoyer à son dernier envoi. Absent du service d'une autre personne, sauf pour un administrateur de la structure")],
				'takenAt' => ['type' => 'string', 'description' => s("Heure de la prise du service, au format AAAA-MM-JJ HH:MM:SS")],
				'lost' => ['type' => 'boolean', 'description' => s("Vrai si le service a été déclaré perdu")],
				'lostAt' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Heure à laquelle le service a été déclaré perdu, au format AAAA-MM-JJ HH:MM:SS, null sinon")],
			],
			'selling\MarketSaleUnsealed' => [
				'key' => ['type' => 'string', 'description' => s("Clé de la vente déclarée, 32 caractères hexadécimaux minuscules tirés par l'appareil")],
				'outcome' => ['type' => 'string', 'enum' => ['pending', 'resumed', 'dismissed'], 'description' => s("pending tant que le gérant ne l'a ni ajoutée au marché ni laissée en dehors, resumed une fois ajoutée, dismissed une fois laissée en dehors")],
				'sale' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence de la vente qui la porte une fois ajoutée au marché, null sinon")],
			],
			'selling\MarketSale' => [
				'itemsCount' => $itemsCount,
				'items' => $items('MarketSaleItem'),
				'market' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du marché")],
				// La caisse ne rend ni l'identifiant du règlement ni sa date : la vente porte déjà paidAt
				'payments' => $payment([
					'method' => $paymentMethod,
					'methodName' => $paymentMethodName,
					'amountIncludingVat' => $paymentAmount,
					'status' => $paymentStatus,
					'locked' => $paymentLockedMarket,
				]),
				'secured' => $secured(s("de la vente")),
				'marketDevice' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Identifiant d'un élément `MarketDevice`, le service d'appareil qui a envoyé la vente, ou null pour une vente saisie à l'écran. Une vente envoyée par un appareil ne peut pas être supprimée, seulement annulée.")],
				'readerCheckoutSent' => $readerCheckoutSent(s("Vrai quand un paiement de la vente attend au TPE. Tant que dure l'attente, ses règlements ne peuvent pas être modifiés, et elle ne peut être ni encaissée, ni sortie de la caisse, ni supprimée. Rendu sur une vente désignée, jamais dans une liste.")),
			],
			'selling\SharedSale' => [
				'salesCount' => ['type' => 'integer', 'description' => s("Nombre de ventes regroupées")],
			],
			'selling\Composition' => [
				'itemsCount' => $itemsCount,
				'items' => $items('CompositionItem'),
				'product' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du produit composé")],
				'endAt' => ['type' => 'string', 'format' => 'date', 'nullable' => TRUE, 'description' => s("Fin de validité de la composition")],
			],
			'selling\Item' => [
				'ingredients' => $ingredients,
				'unitType' => ['type' => 'string', 'enum' => [\product\Unit::INTEGER, \product\Unit::DECIMAL], 'nullable' => TRUE, 'description' => s("Quantité vendue par nombre entier ou décimal dans l'unité de l'article, ou null pour un article sans unité")],
				'unitApproximate' => ['type' => 'boolean', 'nullable' => TRUE, 'description' => s("Vrai pour une unité de poids, sans boutons +/- en caisse et saisie par le prix quand marketSaleDefaultDecimal vaut price, ou null pour un article sans unité")],
				'discountable' => ['type' => 'boolean', 'description' => s("Vrai si l'article reçoit la remise de sa vente. Sur un marché, c'est la remise du produit, que reçoit chaque vente encaissée. Celle d'un ingrédient est sans effet, la remise portant sur l'article qui le contient. Absent des articles d'une autre structure")],
				'sale' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de la vente du producteur, rendue seulement par la liste des articles d'une commande groupée, sur les articles d'une autre structure")],
				'structure' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du producteur, rendue seulement par la liste des articles d'une commande groupée, sur les articles d'une autre structure")],
				'structureName' => ['type' => 'string', 'description' => s("Nom du producteur, rendu avec sa référence")],
				'unitLabels' => [
					'type' => 'object',
					'nullable' => TRUE,
					'description' => s("Libellés de l'unité, rendus avec la référence du producteur, ou null pour un article sans unité"),
					'properties' => [
						'singular' => ['type' => 'string'],
						'plural' => ['type' => 'string'],
						'short' => ['type' => 'string'],
					],
				],
				'accountNumber' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Numéro de compte comptable de l'article, absent des articles d'une autre structure")],
			],
			'selling\MarketSaleItem' => [
				'ingredients' => $ingredients,
				// La corrélation rend le même identifiant que la colonne : déclaré pour que la
				// contrainte « un champ corrélé se documente » n'ait pas d'exception à porter.
				'sale' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence de la vente")],
			],
			'selling\History' => [
				'event' => ['type' => 'string', 'description' => s("Nom de l'événement, sous sa forme lisible")],
			],
			'selling\Customer' => [
				'category' => [
					'type' => 'string',
					'enum' => [\selling\Customer::PRO, \selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE],
					'description' => s("Catégorie du client, qui commande les champs acceptés en écriture"),
				],
				// L'exemple de chaque champ passe la construction du client : le texte générique d'un champ
				// libre y serait refusé, et le pays de facturation d'exemple n'admet aucun numéro de TVA
				'phone' => ['type' => 'string', 'nullable' => TRUE, 'example' => '01 23 45 67 89', 'description' => s("Numéro de téléphone, écrit en chiffres, espaces et +")],
				'vatNumber' => ['type' => 'string', 'nullable' => TRUE, 'example' => NULL, 'description' => s("Numéro de TVA intracommunautaire d'un client facturé dans l'Union européenne")],
				'orderFormEmail' => $documentEmails(s("Adresses e-mail où partent les devis, à défaut email")),
				'deliveryNoteEmail' => $documentEmails(s("Adresses e-mail où partent les bons de livraison, à défaut email")),
				'invoiceEmail' => $documentEmails(s("Adresses e-mail où partent les factures, leurs relances et les liens de paiement, à défaut email")),
			],
		];

	}

	public static function apiRoutes(): array {

		// Une action qui ne lit pas le corps de la requête. Sans cette mention, la référence publie le
		// schéma d'écriture de la ressource, et annonce sept champs de facture à qui veut seulement
		// confirmer une facture.
		$sansCorps = fn(string $label) => ['label' => $label, 'body' => FALSE];

		$corps = fn(string $label, array $properties, array $required = []) => [
			'label' => $label,
			'body' => ['type' => 'object', 'properties' => $properties] + ($required === [] ? [] : ['required' => $required]),
		];

		$pdf = fn(string $label, string $description) => [
			'label' => $label,
			'response' => [
				'description' => $description,
				'contentType' => 'application/pdf',
				'schema' => ['type' => 'string', 'format' => 'binary'],
			],
		];

		$generated = fn(string $download) => [
			'description' => s("Le document généré."),
			'schema' => [
				'type' => 'object',
				'properties' => [
					'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du document")],
					'type' => ['type' => 'string', 'enum' => [\selling\Pdf::DELIVERY_NOTE, \selling\Pdf::ORDER_FORM]],
					'url' => ['type' => 'string', 'description' => s("Lien du document sur le site, qui demande d'y être connecté. Sous une clé, le PDF se télécharge par {value}.", $download)],
				],
			],
		];

		$customer = ['customer' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du client, ou null pour le retirer")]];

		$marketSaleItem = [
			'type' => 'object',
			'properties' => [
				'parent' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de l'article du marché")],
				'locked' => ['type' => 'string', 'enum' => [\selling\Item::PRICE, \selling\Item::NUMBER, \selling\Item::UNIT_PRICE], 'description' => s("La valeur que la caisse déduit des deux autres")],
				'number' => ['type' => 'integer', 'description' => s("Quantité en dix-millièmes")],
				'unitPrice' => ['type' => 'integer', 'description' => s("Prix unitaire en dix-millièmes")],
				'unitPriceInitial' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Prix unitaire avant remise en dix-millièmes, null sans remise")],
				'price' => ['type' => 'integer', 'description' => s("Montant de la ligne en centimes")],
				'packaging' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Conditionnement en dix-millièmes, null sans conditionnement")],
			],
		];

		$marketSalePayment = [
			'type' => 'object',
			'properties' => [
				'method' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du mode de règlement")],
				'amount' => ['type' => 'integer', 'description' => s("Montant réglé en centimes")],
			],
		];

		// PaymentTransactionLib::prepare() lit une liste sous la clé payments, et remplace l'état
		// complet : ce qui n'y figure plus est supprimé. Un règlement sans id est créé.
		$payments = ['payments' => [
			'type' => 'array',
			'description' => s("État complet voulu des règlements, une liste vide pour tous les supprimer. Ce qui n'y figure pas est supprimé. Quand les règlements de la pièce changent pendant le traitement de cette requête, par un autre remplacement ou par un paiement reçu d'un prestataire, la réponse est un refus Payment::concurrent et rien n'est écrit. Les règlements que le client a lus avant l'envoi ne sont pas comparés."),
			'example' => [],
			'items' => [
				'type' => 'object',
				'properties' => [
					'id' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du règlement à modifier, absente pour en créer un")],
					'method' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du mode de règlement")],
					'status' => ['type' => 'string', 'enum' => [\payment\Payment::NOT_PAID, \payment\Payment::PAID, \payment\Payment::FAILED], 'description' => s("Seul un règlement déjà en échec peut garder le statut failed, et il garde alors son montant enregistré, quel que soit le montant envoyé. Avec plusieurs règlements, tous les autres sont payés, y compris un règlement en échec renvoyé avec un autre statut.")],
					'amountIncludingVat' => ['type' => 'number'],
					'paidAt' => ['type' => 'string', 'format' => 'date', 'nullable' => TRUE],
					'transaction' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Avec un compte SumUp relié, un règlement par carte SumUp payé se rattache au paiement SumUp de son montant et de sa date. Quand plusieurs conviennent, la réponse les liste et cette référence désigne le bon.")],
				],
			],
		]];

		// ItemLib::buildFromInput() lit une liste sous la clé productsList, chaque entrée portant les
		// champs d'un article.
		$productsList = ['productsList' => [
			'type' => 'array',
			'description' => s("Articles à ajouter"),
			'items' => ['$ref' => '#/components/schemas/ItemWrite'],
		]];

		return [

			'GET sale/{id}/itemsList' => ['resource' => 'selling\Item', 'label' => s("Lister les articles d'une vente")],
			'GET saleItemStats' => [
				'label' => s("Cumuler les ventes par produit sur une période"),
				'response' => [
					'description' => s("Les ventes livrées entre dateFrom et dateTo, deux jours compris et {max} jours au plus, cumulées par produit et par unité comme l'onglet Produits de l'analyse des ventes, la ligne la plus vendue en tête. Comptent les articles livrés des ventes, des marchés clos et des livraisons d'abonnement, sans les achats ni la souscription d'un abonnement, et un panier compte comme un panier, sans ses ingrédients. La route cumule les variantes d'un produit sur le produit principal. Un seul filtre à la fois : shop pour les ventes d'une boutique, comme l'onglet Boutiques, ce qui demande de gérer la structure ; market pour un marché ; profile = sale pour tout ce qui ne passe pas par la caisse, livraisons d'abonnement comprises, profile = market pour les seuls marchés. Sur une boutique collective, la route ne rend que les articles de la structure qui appelle. Sans le scope commercialisation.market:read, la route laisse les marchés hors du cumul et refuse les filtres market et profile = market. product garde un seul produit, et une variante passée compte pour son produit principal ; plant garde les produits d'une espèce. Vous pouvez combiner ces deux filtres entre eux et avec les autres. step découpe le cumul par mois (month) ou par semaine (week), une ligne par produit, unité et pas, rangées du plus ancien pas au plus récent, chacune avec le premier jour de son pas (date) : pour une évolution dans le temps, un seul appel sur toute la période remplace un appel par mois. Le premier pas peut commencer avant dateFrom, et ne compte alors que les ventes livrées à partir de dateFrom. Découpé, le cumul rend {lines} lignes au plus, et la route refuse au-delà : choisissez alors un produit ou une espèce, passez au mois ou raccourcissez la période.", ['max' => \selling\SellingSetting::PRODUCTS_PERIOD_MAX, 'lines' => \selling\SellingSetting::$productsStepLines]),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'list' => [
								'type' => 'array',
								'items' => [
									'type' => 'object',
									'properties' => [
										'product' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du produit, principal pour une variante")],
										'productName' => ['type' => 'string'],
										'unit' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence de l'unité, null pour un produit vendu sans unité")],
										'unitShort' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Abréviation de l'unité")],
										'quantity' => ['type' => 'number', 'description' => s("Quantité vendue dans cette unité, colis déployés")],
										'priceExcludingVat' => ['type' => 'number', 'description' => s("Montant vendu hors taxes, remises déduites")],
										'average' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Prix moyen hors taxes de l'unité, null quand les retours annulent la quantité vendue")],
										'date' => ['type' => 'string', 'format' => 'date', 'description' => s("Premier jour du pas, le 1er du mois ou le lundi de la semaine, rendu seulement avec step")],
									],
								],
							],
						],
					],
				],
			],
			'GET saleItemSummary' => [
				'label' => s("Cumuler les produits à livrer sur une période"),
				'response' => [
					'description' => s("Les articles des commandes confirmées ou préparées dont la livraison tombe entre dateFrom et dateTo, deux jours compris et {max} jours au plus, cumulés par produit et par unité comme la synthèse des ventes d'un jour, par nom de produit. Comptent les commandes des boutiques, les ventes directes aux professionnels et aux particuliers et les livraisons d'abonnement. Un brouillon, un panier en cours, une commande annulée, expirée ou déjà livrée n'en sont pas, ni un marché, dont les ventes passent par la caisse le jour même, ni une ligne sans produit du catalogue. preparationStatus garde l'un des deux états, type les commandes des professionnels (pro) ou des particuliers (private). Par défaut, un panier compte comme un panier (composition = composition) ; composition = ingredient le remplace par les produits qu'il contient, comme le total à récolter du site. Un produit commandé dans deux unités a deux lignes. Sur une boutique collective, la route ne rend que les articles de la structure qui appelle.", ['max' => \selling\SellingSetting::PRODUCTS_PERIOD_MAX]),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'list' => [
								'type' => 'array',
								'items' => [
									'type' => 'object',
									'properties' => [
										'product' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du produit")],
										'productLabel' => ['type' => 'string', 'description' => s("Nom du produit tel que la synthèse l'affiche, avec sa variété, et précédé du nom de son produit principal pour une variante")],
										'unit' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence de l'unité, null pour un produit vendu sans unité")],
										'unitShort' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Abréviation de l'unité")],
										'quantity' => ['type' => 'number', 'description' => s("Quantité à livrer dans cette unité, colis déployés")],
									],
								],
							],
						],
					],
				],
			],
			'PATCH sale/{id}/customer' => $corps(s("Modifier le client d'une vente"), $customer),
			'PATCH sale/{id}/draft' => $sansCorps(s("Repasser une vente en brouillon")),
			'PATCH sale/{id}/confirm' => $sansCorps(s("Confirmer une vente")),
			'PATCH sale/{id}/prepare' => $sansCorps(s("Marquer une vente comme préparée")),
			'PATCH sale/{id}/deliver' => $sansCorps(s("Marquer une vente comme livrée")),
			'PATCH sale/{id}/cancel' => $sansCorps(s("Annuler une vente")),
			'PATCH sale/{id}/payments' => $corps(s("Remplacer les règlements d'une vente"), $payments, ['payments']),
			'PATCH sale/{id}/neverPaid' => $sansCorps(s("Classer une vente en jamais réglée")),
			'PATCH sale/{id}/deliveryNote' => $corps(s("Générer le bon de livraison d'une vente"), [
				'deliveryNoteDate' => ['type' => 'string', 'format' => 'date', 'nullable' => TRUE, 'description' => s("Par défaut, la date de livraison de la vente")],
				'deliveryNoteHeader' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Par défaut, l'en-tête configuré sur la structure")],
				'deliveryNoteFooter' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Par défaut, le pied configuré sur la structure")],
			]) + ['response' => $generated('GET sale/{id}/deliveryNote')],
			'GET sale/{id}/deliveryNote' => $pdf(s("Télécharger le bon de livraison d'une vente"), s("Le PDF du bon de livraison, tel qu'il a été généré en dernier.")),
			'PATCH sale/{id}/sendDeliveryNote' => $sansCorps(s("Envoyer le bon de livraison d'une vente")),
			'PATCH sale/{id}/orderForm' => $corps(s("Générer le bon de commande d'une vente"), [
				'orderFormValidUntil' => ['type' => 'string', 'format' => 'date', 'nullable' => TRUE],
				'orderFormPaymentCondition' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Par défaut, la condition configurée sur la structure")],
				'orderFormHeader' => ['type' => 'string', 'nullable' => TRUE],
				'orderFormFooter' => ['type' => 'string', 'nullable' => TRUE],
			]) + ['response' => $generated('GET sale/{id}/orderForm')],
			'GET sale/{id}/orderForm' => $pdf(s("Télécharger le bon de commande d'une vente"), s("Le PDF de la dernière version générée du bon de commande.")),
			'PATCH sale/{id}/sendOrderForm' => $sansCorps(s("Envoyer le bon de commande d'une vente")),
			'PATCH sale/{id}/addProducts' => $corps(s("Ajouter des produits à une vente"), $productsList, ['productsList']),

			'GET marketStructureList' => [
				'label' => s("Lister les structures où la personne connectée à la caisse mobile encaisse"),
				'response' => [
					'description' => s("Réservé à l'application Caisse mobile, dont le jeton sert une personne et non une structure. Les structures où elle gère les ventes, avec leurs marchés en cours de vente. L'appel ne porte pas d'en-tête X-Structure."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'list' => [
								'type' => 'array',
								'items' => [
									'type' => 'object',
									'properties' => [
										'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de la structure, à poser dans l'en-tête X-Structure des appels suivants")],
										'name' => ['type' => 'string'],
										'logo' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Lien du logo de la structure")],
										'subscription' => ['type' => 'boolean', 'description' => s("Vrai si l'offre de la structure ouvre la caisse mobile. Sinon, les appels qui nomment la structure répondent 403 avec l'erreur subscription_required.")],
										'rights' => [
											'type' => 'object',
											'description' => s("Les gestes de la caisse que la personne peut faire dans la structure. Un geste refusé ici est refusé par le serveur."),
											'properties' => [
												'settings' => ['type' => 'boolean', 'description' => s("Modifier les réglages de la caisse")],
												'close' => ['type' => 'boolean', 'description' => s("Clôturer un marché")],
												'draftRecord' => ['type' => 'boolean', 'description' => s("Enregistrer la vente restée sur un poste de caisse qui ne répond plus")],
												'deviceReturnOthers' => ['type' => 'boolean', 'description' => s("Rendre le poste de caisse pris par une autre personne")],
												'deviceDeclareLost' => ['type' => 'boolean', 'description' => s("Déclarer perdu un poste de caisse qui n'a pas été rendu")],
												'setAside' => ['type' => 'boolean', 'description' => s("Reprendre ou écarter une vente mise de côté")],
												'paymentTerminal' => ['type' => 'boolean', 'description' => s("Connecter un terminal de paiement")],
											],
										],
										'markets' => ['type' => 'array', 'description' => s("Marchés en cours de vente"), 'items' => ['$ref' => '#/components/schemas/Market']],
									],
								],
							],
						],
					],
				],
			],
			'GET marketConfiguration' => [
				'label' => s("Lire les réglages de la caisse d'une structure"),
				'response' => [
					'description' => s("Ce que la caisse mobile lit à l'ouverture, pour la structure de l'en-tête X-Structure : les réglages de la caisse, les moyens de paiement qu'elle propose et les marchés en cours de vente."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'marketSaleClosing' => ['type' => 'integer', 'description' => s("Nombre de jours après la vente au bout duquel la caisse se clôture automatiquement")],
							'marketSalePaymentMethod' => ['type' => 'integer', 'format' => 'int64', 'nullable' => TRUE, 'description' => s("Référence du moyen de paiement proposé par défaut")],
							'marketSaleDefaultDecimal' => ['type' => 'string', 'enum' => [\selling\Configuration::NUMBER, \selling\Configuration::PRICE], 'description' => s("Valeur saisie par défaut pour un produit vendu au poids, la quantité ou le prix")],
							'marketSaleGroup' => ['type' => 'string', 'enum' => [\selling\Configuration::CATEGORY], 'nullable' => TRUE, 'description' => s("Groupage des produits dans la caisse, par catégorie ou null pour aucun")],
							'marketReceiptRollSize' => ['type' => 'string', 'enum' => [\selling\Configuration::SIZE_57, \selling\Configuration::SIZE_80], 'description' => s("Largeur du ticket de caisse imprimé")],
							'marketRound' => ['type' => 'boolean', 'description' => s("Vrai si une vente peut s'arrondir aux 10 centimes inférieurs")],
							'marketRoundAuto' => ['type' => 'boolean', 'description' => s("Vrai si la caisse arrondit chaque vente aux 10 centimes inférieurs, sans le bouton Arrondir")],
							'paymentMethods' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/PaymentMethod']],
							'markets' => ['type' => 'array', 'description' => s("Marchés en cours de vente"), 'items' => ['$ref' => '#/components/schemas/Market']],
						],
					],
				],
			],
			'GET market/{id}/itemsList' => ['resource' => 'selling\Item', 'label' => s("Lister les articles proposés sur un marché")],
			'GET market/{id}/salesList' => ['resource' => 'selling\MarketSale', 'label' => s("Lister les ventes encaissées sur un marché")],
			'GET market/{id}/devicesList' => [
				'label' => s("Lister les services d'appareil ouverts sur un marché"),
				'response' => [
					'description' => s("Les services que la clôture du marché constate, à lister dans marketDevices à la clôture, y compris un service déclaré perdu, qui n'est pas rendu. Ni la clé, ni la chaîne, ni les ventes en attente d'un service ne sont rendues."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'count' => ['type' => 'integer'],
							'list' => [
								'type' => 'array',
								'items' => [
									'type' => 'object',
									'properties' => [
										'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du service")],
										'user' => [
											'type' => 'object',
											'description' => s("La personne qui a pris le service, sans nom quand son compte est fermé"),
											'properties' => [
												'id' => ['type' => 'integer', 'format' => 'int64'],
												'firstName' => ['type' => 'string', 'nullable' => TRUE],
												'lastName' => ['type' => 'string', 'nullable' => TRUE],
											],
										],
										'status' => ['type' => 'string', 'enum' => [\selling\MarketDevice::OPEN], 'description' => s("Toujours open, un service rendu ne figurant pas dans la liste")],
										'sequence' => ['type' => 'integer', 'description' => s("Dernier numéro de vente reçu du service")],
										'sales' => ['type' => 'integer', 'description' => s("Nombre de ventes que le service a fait entrer dans le marché")],
										'takenAt' => ['type' => 'string', 'format' => 'date-time', 'description' => s("Heure de la prise du service")],
										'lastSeenAt' => ['type' => 'string', 'format' => 'date-time', 'description' => s("Heure du dernier envoi reçu du service, ou de sa prise avant le premier envoi")],
										'lost' => ['type' => 'boolean', 'description' => s("Vrai si le service a été déclaré perdu")],
										'lostAt' => ['type' => 'string', 'format' => 'date-time', 'nullable' => TRUE, 'description' => s("Heure à laquelle le service a été déclaré perdu")],
									],
								],
							],
						],
					],
				],
			],
			'GET market/{id}/stats' => [
				'label' => s("Lire les chiffres d'un marché"),
				'response' => [
					'description' => s("Les chiffres de la page des ventes de la caisse, sur un marché ouvert comme clos. Les règlements par mode sont calculés sur les ventes payées tant que le marché n'est pas clos, puis ceux que la clôture a enregistrés. Les cumuls par article sont rendus par la liste des articles du marché."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'sales' => ['type' => 'integer', 'description' => s("Nombre de ventes payées")],
							'priceIncludingVat' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Montant TTC des ventes payées, null sur un marché qui n'a jamais ouvert")],
							'averageBasket' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Montant moyen d'une vente payée, avoirs exclus, null sous deux ventes")],
							'hours' => [
								'type' => 'array',
								'description' => s("Les ventes payées par heure de vente, de la première heure à la dernière, une heure sans vente comprise"),
								'items' => [
									'type' => 'object',
									'properties' => [
										'hour' => ['type' => 'string', 'description' => s("Heure, sur deux chiffres")],
										'sales' => ['type' => 'integer'],
										'turnover' => ['type' => 'number', 'description' => s("Montant TTC")],
									],
								],
							],
							'methods' => [
								'type' => 'array',
								'description' => s("Les règlements par mode"),
								'items' => [
									'type' => 'object',
									'properties' => [
										'method' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du moyen de paiement")],
										'methodName' => ['type' => 'string'],
										'sales' => ['type' => 'integer', 'description' => s("Nombre de ventes payées par ce mode, une vente réglée en deux modes comptant dans chacun")],
										'amountIncludingVat' => ['type' => 'number', 'description' => s("Montant encaissé par ce mode")],
									],
								],
							],
						],
					],
				],
			],
			'PATCH market/{id}/confirm' => $sansCorps(s("Confirmer un marché")),
			'PATCH market/{id}/draft' => $sansCorps(s("Repasser un marché en brouillon")),
			'PATCH market/{id}/open' => $sansCorps(s("Ouvrir la caisse d'un marché")),
			'PATCH market/{id}/close' => $sansCorps(s("Clôturer un marché, ce qui est refusé tant qu'une vente en cours a un montant différent de zéro")),
			'PATCH market/{id}/prices' => $corps(s("Modifier les prix affichés sur un marché"), [
				'prices' => [
					'type' => 'array',
					'description' => s("Un article sans prix est laissé tel quel, la liste peut donc porter tous les articles du marché."),
					'items' => [
						'type' => 'object',
						'properties' => [
							'item' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de l'article")],
							'unitPrice' => ['type' => 'number', 'nullable' => TRUE],
						],
					],
				],
			], ['prices']),

			'POST invoice/deposit' => s("Facturer un acompte encaissé"),
			'GET invoice/{id}/download' => $pdf(s("Télécharger une facture"), s("Le PDF de la facture. Celui d'un brouillon se construit à la demande.")),
			'PATCH invoice/{id}/confirm' => $sansCorps(s("Confirmer une facture")),
			'PATCH invoice/{id}/cancel' => $sansCorps(s("Annuler une facture")),
			'PATCH invoice/{id}/regenerate' => $sansCorps(s("Régénérer le document d'une facture")),
			'PATCH invoice/{id}/send' => $sansCorps(s("Envoyer une facture par email")),
			'PATCH invoice/{id}/remind' => $sansCorps(s("Relancer une facture impayée")),
			'PATCH invoice/{id}/payments' => $corps(s("Remplacer les règlements d'une facture"), $payments, ['payments']),
			'PATCH invoice/{id}/neverPaid' => $sansCorps(s("Classer une facture en jamais réglée")),

			'GET sharedSale/{id}/salesList' => ['resource' => 'selling\Sale', 'label' => s("Lister les ventes des producteurs d'une commande groupée")],
			'GET sharedSale/{id}/itemsList' => ['resource' => 'selling\Item', 'label' => s("Lister les articles des ventes des producteurs d'une commande groupée")],

			'GET shopDate/{id}/salesList' => ['resource' => 'selling\Sale', 'label' => s("Lister toutes les ventes d'une date de vente, y compris celles saisies par les producteurs")],
			'GET shopDate/{id}/itemsList' => ['resource' => 'selling\Item', 'label' => s("Lister les articles de toutes les ventes d'une date de vente")],

			'GET composition/{id}/itemsList' => ['resource' => 'selling\CompositionItem', 'label' => s("Lister les ingrédients d'une composition")],
			'PATCH composition/{id}/addProducts' => $corps(s("Ajouter des produits à une composition"), $productsList, ['productsList']),

			'POST marketDevice' => $corps(s("Prendre le service d'un appareil de caisse sur un marché"), [
				'market' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du marché en cours de vente")],
				'key' => ['type' => 'string', 'format' => 'uuid', 'description' => s("Identifiant du service, un uuid v4 en minuscules tiré par l'appareil pour ce service seul")],
				'secret' => ['type' => 'string', 'description' => s("Secret du service, 32 octets aléatoires en 64 caractères hexadécimaux minuscules tirés par l'appareil pour ce service seul. Il scelle chaque vente envoyée et n'est jamais rendu.")],
			], ['market', 'key', 'secret']),
			'PATCH marketDevice/{id}/return' => $corps(s("Rendre le service d'un appareil de caisse"), [
				'sequence' => ['type' => 'integer', 'description' => s("Numéro de la dernière vente envoyée par l'appareil sur ce service, 0 s'il n'en a envoyé aucune")],
				'pending' => ['type' => 'integer', 'description' => s("Nombre de ventes que l'appareil garde encore à envoyer, qui doit être 0")],
			], ['sequence', 'pending']),
			'PATCH marketDevice/{id}/lost' => $sansCorps(s("Déclarer perdu un appareil de caisse resté ouvert à la clôture du marché")) + [
				'precondition' => s("Le service a été rendu ou déjà déclaré perdu, ou le marché n'a pas encore été clôturé sans lui."),
			],
			'PATCH marketDevice/{id}/replacePayment' => $corps(s("Remplacer le mode d'un règlement d'une vente envoyée par un appareil de caisse"), [
				'sale' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence d'une vente du marché, encaissée par ce service ou par un autre, sous un service ouvert. Absente quand la vente est désignée par sequence.")],
				'sequence' => ['type' => 'integer', 'description' => s("Numéro d'une vente envoyée par ce service, même rendu. Absent quand la vente est désignée par sale.")],
				'from' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du mode que porte le règlement à remplacer")],
				'to' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du mode qui le remplace, parmi ceux de la caisse, cagnotte exceptée")],
				'replacedAt' => ['type' => 'string', 'description' => s("Heure locale du geste sur l'appareil, au format AAAA-MM-JJ HH:MM:SS")],
				'replaceSeal' => ['type' => 'string', 'description' => s("Sceau du remplacement, HMAC-SHA256 en minuscules de sa forme scellée sous le secret du service")],
			], ['from', 'to', 'replacedAt', 'replaceSeal']) + [
				'response' => [
					'description' => s("La vente, avec ses règlements tels que le remplacement les laisse, aussi quand le même remplacement est renvoyé. Un refus sur une vente retrouvée, une fois le sceau accepté, porte dans data.payments de son erreur les règlements que le serveur garde à cette vente, sous la forme de payments. Un interblocage (market_device_retry) sort sans."),
					'schema' => ['$ref' => '#/components/schemas/MarketSale'],
				],
			],

			'POST marketSale' => $corps(s("Ouvrir une vente en caisse sur un marché"), [
				'market' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du marché en cours de vente")],
				'key' => ['type' => 'string', 'format' => 'uuid', 'description' => s("Identifiant du service de l'appareil de caisse sur ce marché, celui de sa prise de service")],
				'pending' => ['type' => 'integer', 'description' => s("Nombre de ventes que l'appareil garde encore à envoyer")],
				'marketSequence' => ['type' => 'integer', 'description' => s("Numéro de la vente sur l'appareil, entier compté à partir de 1 sur chaque marché, obligatoire avec une clé")],
				'marketChainHash' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Empreinte sha256 en minuscules de la vente, chaînée sur celle de la vente précédente de l'appareil")],
				'soldAt' => ['type' => 'string', 'description' => s("Heure locale de la vente sur l'appareil, au format AAAA-MM-JJ HH:MM:SS, obligatoire avec une clé. Antérieure au jour du marché ou postérieure à l'envoi, elle est remplacée par l'heure d'envoi.")],
				'discountPercent' => ['type' => 'integer', 'description' => s("Remise de la vente en pourcentage, 0 sans remise, obligatoire avec une clé")],
				'discountValue' => ['type' => 'integer', 'description' => s("Remise de la vente en centimes, 0 sans remise, obligatoire avec une clé")],
				'round' => ['type' => 'boolean', 'description' => s("Arrondi de caisse aux 10 centimes inférieurs, obligatoire avec une clé")],
				'customer' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du client de la vente, un particulier de la structure. Absent pour une vente sans client, jamais null. Un client désactivé, supprimé ou qui n'est pas un particulier fait enregistrer la vente sans client ; un client absorbé par une fusion, sous le client conservé.")],
				'items' => [
					'type' => 'array',
					'description' => s("Les lignes de la vente, de 1 à {value}, obligatoires avec une clé. Un article du marché n'y figure qu'une fois.", \selling\SellingSetting::MARKET_SALE_ITEMS),
					'items' => $marketSaleItem,
				],
				'payments' => [
					'type' => 'array',
					'description' => s("Les règlements de la vente, de 1 à {value}, obligatoires avec une clé. Ils soldent la vente au centime.", \selling\SellingSetting::MARKET_SALE_PAYMENTS),
					'items' => $marketSalePayment,
				],
				'marketSeal' => ['type' => 'string', 'description' => s("Sceau de la vente, HMAC-SHA256 en minuscules de sa forme scellée sous le secret du service, obligatoire avec une clé")],
				'unsealedKey' => ['type' => 'string', 'description' => s("Clé sous laquelle l'appareil avait déclaré cette vente sans sceau, de la même forme que key sur POST marketSaleUnsealed. Encore en attente, la vente déclarée est remplacée par celle-ci. Déjà ajoutée au marché ou laissée en dehors, celle-ci est gardée hors des totaux et la réponse est 202. Une clé d'un autre marché ou d'une autre personne est ignorée.")],
			], ['market']),

			'POST marketSaleUnsealed' => $corps(s("Déclarer une vente encaissée sans sceau"), [
				'key' => ['type' => 'string', 'description' => s("Clé de la vente, 32 caractères hexadécimaux minuscules tirés par l'appareil pour elle seule")],
				'market' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du marché, en vente ou clôturé")],
				'marketDevice' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du service que l'appareil avait pris, s'il en connait un. Un service qui n'est pas un service de ce marché pris par la personne de la clé d'API est ignoré.")],
				'reason' => ['type' => 'string', 'enum' => [\selling\MarketDeviceSetAside::SECRET_MISSING, \selling\MarketDeviceSetAside::SERVICE_UNANSWERED], 'description' => s("secret-missing quand l'appareil ne reconnait plus son service, service-unanswered quand la prise du service n'a jamais été reçue")],
				'soldAt' => ['type' => 'string', 'description' => s("Heure locale de la vente sur l'appareil, au format AAAA-MM-JJ HH:MM:SS")],
				'discountPercent' => ['type' => 'integer', 'description' => s("Remise de la vente en pourcentage, 0 sans remise")],
				'discountValue' => ['type' => 'integer', 'description' => s("Remise de la vente en centimes, 0 sans remise")],
				'round' => ['type' => 'boolean', 'description' => s("Arrondi de caisse aux 10 centimes inférieurs")],
				'customer' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du client de la vente, absente pour une vente sans client. Un client d'une autre structure est refusé.")],
				'items' => [
					'type' => 'array',
					'description' => s("Les lignes de la vente, de 1 à {value}, gardées telles qu'elles sont envoyées. Un article d'une autre structure est refusé.", \selling\SellingSetting::MARKET_SALE_ITEMS),
					'items' => $marketSaleItem,
				],
				'payments' => [
					'type' => 'array',
					'description' => s("Les règlements de la vente, de 0 à {value}, sans paiement par carte passé au terminal. Un mode de règlement d'une autre structure est refusé.", \selling\SellingSetting::MARKET_SALE_PAYMENTS),
					'items' => $marketSalePayment,
				],
				'total' => ['type' => 'integer', 'description' => s("Total que le vendeur a vu, en centimes, négatif pour une consigne rendue")],
			], ['key', 'market', 'reason', 'soldAt', 'discountPercent', 'discountValue', 'round', 'items', 'payments', 'total']),
			'POST marketSale/notPaid' => $corps(s("Mettre en paiement différé une vente de caisse"), [
				'market' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du marché en cours de vente. Identifiant d'un élément `Market`.")],
				'key' => ['type' => 'string', 'format' => 'uuid', 'description' => s("Identifiant du service que la personne connectée a pris sur ce marché, ouvert")],
				'customer' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du client, un particulier actif de la structure. Absent, désactivé, absorbé par une fusion, professionnel ou d'une autre structure, il est refusé. Identifiant d'un élément `Customer`.")],
				'createdAt' => ['type' => 'string', 'description' => s("Heure locale où la vente a été commencée sur l'appareil, au format AAAA-MM-JJ HH:MM:SS, facultative. Antérieure au jour du marché ou postérieure à l'envoi, elle est remplacée par l'heure d'envoi.")],
				'discountPercent' => ['type' => 'integer', 'description' => s("Remise de la vente en pourcentage, 0 sans remise")],
				'discountValue' => ['type' => 'integer', 'description' => s("Remise de la vente en centimes, 0 sans remise")],
				'round' => ['type' => 'boolean', 'description' => s("Arrondi de caisse aux 10 centimes inférieurs, refusé si la caisse n'arrondit pas")],
				'items' => [
					'type' => 'array',
					'description' => s("Les lignes de la vente, de 1 à {value}. Un article du marché n'y figure qu'une fois.", \selling\SellingSetting::MARKET_SALE_ITEMS),
					'items' => $marketSaleItem,
				],
				'total' => ['type' => 'integer', 'description' => s("Total que le vendeur a vu, en centimes. Le total calculé par le serveur doit le rendre au centime.")],
				'notPaidKey' => ['type' => 'string', 'description' => s("Clé de l'envoi, facultative, 32 caractères hexadécimaux minuscules tirés par un générateur cryptographique pour cet envoi seul. Le même envoi renvoyé sous la même clé par la même personne rend la vente du premier, en 200. La même clé sous un autre contenu, sur un autre marché, par une autre personne ou pour une autre structure est refusée en 409 key_conflict.")],
			], ['market', 'key', 'customer', 'discountPercent', 'discountValue', 'round', 'items', 'total']) + [
				'response' => [
					'description' => s("La vente est créée livrée, sans règlement, au nom du client, hors du marché et de ses totaux, en 201. Vous la lisez ensuite par sale/{id}. Un refus n'écrit rien. Le même envoi renvoyé sous la même clé rend 200 et la même réponse, sans seconde vente ; sans clé, il crée une seconde vente."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence de la vente")],
							'notPaidKey' => ['type' => 'string', 'description' => s("La clé de l'envoi, présente quand l'envoi en portait une")],
						],
					],
				],
			],
			'POST marketSaleUnsealed/{id}/manual' => $sansCorps(s("Dire qu'une vente déclarée a été refaite autrement")),
			'GET marketSale/{id}/itemsList' => ['resource' => 'selling\MarketSaleItem', 'label' => s("Lister les articles d'une vente en caisse")],
			'PATCH marketSale/{id}/payment' => $corps(s("Poser un mode de règlement sur une vente en caisse"), [
				'method' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Référence du mode de règlement")],
				'amount' => ['type' => 'number', 'description' => s("Montant réglé par ce moyen. Absent, il solde la vente.")],
			], ['method']),
			'DELETE marketSale/{id}/payment' => $sansCorps(s("Retirer un mode de règlement d'une vente en caisse")),
			'PATCH marketSale/{id}/discount' => $corps(s("Appliquer une remise à une vente en caisse"), [
				'discountValue' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Remise du vendeur en euros, sans l'arrondi de caisse, null pour la retirer")],
				'discountPercent' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Remise en pourcentage, null pour la retirer")],
			]),
			'PATCH marketSale/{id}/round' => $sansCorps(s("Arrondir une vente en caisse")),
			'PATCH marketSale/{id}/pay' => $sansCorps(s("Encaisser une vente en caisse")),
			'PATCH marketSale/{id}/customer' => $corps(s("Attribuer un client à une vente en caisse"), $customer),
			'PATCH marketSale/{id}/ticket' => $corps(s("Envoyer le ticket de caisse d'une vente"), [
				'email' => ['type' => 'string', 'format' => 'email', 'description' => s("Adresse du destinataire")],
				'requestedAt' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Instant de la demande sur l'appareil, en millisecondes depuis le 1er janvier 1970. La même demande renvoyée rend la vente sans second e-mail, une demande à un autre instant envoie un duplicata.")],
			], ['email', 'requestedAt']),
			'PATCH marketSale/{id}/dissociate' => $sansCorps(s("Sortir une vente de la caisse")),

		];

	}

}
?>
