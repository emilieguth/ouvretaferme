<?php
namespace notification;

/**
 * Un type de notification n'est plus déclaré nulle part dans le moteur : il vit dans la paire
 * `NotificationLib` + `NotificationUi` du package qui l'émet, que la convention résout depuis le
 * segment précédant son premier tiret. Cette sentinelle vérifie que la paire est complète, que ce
 * qu'elle annonce existe encore, et que le moteur n'a pas recommencé à nommer un type.
 *
 * Rien dans le code ne rappellera ce contrat à qui ajoutera un type dans six mois, depuis un package
 * qui n'a aucune raison d'ouvrir `base/notification`. C'est pourquoi il est écrit une fois
 * (`base/notification/CLAUDE.md`) et tenu ici, sous la forme d'un **inventaire** : la liste réelle se
 * dérive de `\Package::getList()`, jamais d'une table, et chaque écart est nommé.
 *
 * Les modes de panne que ces contrôles gardent fermés ne se voient pas au même endroit, et ce sont
 * les silencieux qui justifient le fichier :
 *
 * - un `NotificationLib` sans `NotificationUi` : le centre lève sur la première notification reçue,
 *   « Class not found », loin du package qui l'a émise ;
 * - une fonctionnalité qui a changé de nom : `Structure::conf()` ne lève pas sur elle, il rend faux,
 *   et le type est masqué pour tout le monde sans que personne ne sache pourquoi ;
 * - un type sans consommateur de file : `emit()` dépose une tâche que personne ne prend, elle
 *   vieillit jusqu'à `FAILED`, la purge l'emporte, et la notification n'a jamais existé — aucune
 *   erreur, aucun écran, rien à relire.
 *
 * Aucune écriture en base, aucune base ouverte, aucun comportement : cette sentinelle tourne avec
 * toutes les autres (`dev/test package='*' file='*Sentinel*'`) en quelques millisecondes. C'est ce
 * qui décide de la forme des contrôles : `describe()` relit son objet en base, elle se contrôle donc
 * par sa signature et non en l'appelant, quand `getAmount()` et `getUrl()` s'invoquent sur un élément
 * fabriqué ici.
 *
 * Lancement : dev/test package=notification file=NotificationTypeSentinel
 */
class NotificationTypeSentinelTest extends \Test {

	/**
	 * Les types connus au 2026-09-21, et ce que chacun suppose. `reason` porte la raison de l'entrée :
	 * c'est elle qu'on relit quand la sentinelle dit qu'une déclaration est périmée.
	 *
	 * `content` est ce que porte une occurrence de ce type, de quoi invoquer les libellés du package
	 * sans rien lire en base. Il n'est comparé à rien : ce qui se contrôle ici, c'est qu'aucun libellé
	 * ne manque de branche, pas ce qu'il rend.
	 *
	 * ⚠️ Les types sont écrits en toutes lettres et non par la constante du package. Une déclaration
	 * doit pouvoir devenir fausse et se faire **nommer** : lue dans `\shop\NotificationLib::SALE`,
	 * elle disparaîtrait avec la classe au lieu d'être signalée, et le fichier ne s'analyserait même
	 * plus.
	 */
	const array TYPES = [
		'shop-sale' => [
			'reason' => "une commande passée par un client sur une boutique en ligne : droit `selling`, fonctionnalité `hasShops`, famille commercialisation",
			'content' => [
				'customer' => 'zzTest client',
				'shop' => 'zzTest boutique',
				'deliveryDate' => '2026-09-20',
				'amount' => 12.0,
				'saleType' => 'private'
			]
		],
		'shop-sale-updated' => [
			'reason' => "une commande de boutique modifiée par le client, éteinte par défaut : droit `selling`, fonctionnalité `hasShops`, mêmes portées que `shop-sale`",
			'content' => [
				'customer' => 'zzTest client',
				'shop' => 'zzTest boutique',
				'deliveryDate' => '2026-09-20',
				'amount' => 12.0,
				'saleType' => 'pro'
			]
		],
		'shop-sale-canceled' => [
			'reason' => "une commande de boutique annulée : droit `selling`, fonctionnalité `hasShops`, mêmes portées que `shop-sale`",
			'content' => [
				'customer' => 'zzTest client',
				'shop' => 'zzTest boutique',
				'deliveryDate' => '2026-09-20',
				'amount' => 12.0,
				'saleType' => 'pro'
			]
		],
		'shop-date-end' => [
			'reason' => "la fin des commandes d'un créneau, à chaque structure qui y vend : droit `selling`, fonctionnalité `hasShops`",
			'content' => [
				'shop' => 'zzTest boutique',
				'deliveryDate' => '2026-09-20',
				'sales' => 3,
				'amount' => 36.0
			]
		],
		'shop-share' => [
			'reason' => "une structure qui rejoint une boutique collective, annoncée à celle qui la tient : droit `selling`, fonctionnalité `hasShops`",
			'content' => [
				'structure' => 'zzTest producteur',
				'shop' => 'zzTest boutique',
				'shopId' => 1
			]
		],
		'pass-subscription' => [
			'reason' => "un abonnement souscrit et payé par un client sur une boutique en ligne : droit `selling`, fonctionnalité `hasContracts`, structures où les abonnements sont ouverts",
			'content' => [
				'customer' => 'zzTest client',
				'offer' => 'zzTest offre',
				'shop' => 'zzTest boutique',
				'startAt' => '2026-09-22',
				'deliveries' => 10,
				'amount' => 150.0
			]
		],
		'pass-card-failed' => [
			'reason' => "le débit d'une échéance d'abonnement sur la carte du client refusé ou illisible : droit `selling`, fonctionnalité `hasContracts`, structures où les abonnements sont ouverts",
			'content' => [
				'pass' => 1,
				'customer' => 'zzTest client',
				'offer' => 'zzTest offre',
				'dueAt' => '2026-12-07',
				'card' => 'failed',
				'failure' => 'declined',
				'amount' => 50.0
			]
		],
		'payment-sale' => [
			'reason' => "une vente réglée par un lien de paiement : droit `selling`, fonctionnalité `hasSales`",
			'content' => [
				'customer' => 'zzTest client',
				'amount' => 12.0
			]
		],
		'payment-invoice' => [
			'reason' => "une facture réglée par un lien de paiement, type distinct de la vente parce que leurs identifiants se recouvrent : droit `selling`, fonctionnalité `hasInvoices`",
			'content' => [
				'customer' => 'zzTest client',
				'number' => 'FA1',
				'amount' => 12.0
			]
		],
		'payment-wallet' => [
			'reason' => "une cagnotte créditée par un lien de paiement : droit `selling`, fonctionnalité `hasWallet`",
			'content' => [
				'customer' => 'zzTest client',
				'customerId' => 1,
				'amount' => 12.0
			]
		],
		'selling-customer' => [
			'reason' => "une fiche client créée par un utilisateur qui commande, éteinte par défaut : droit `selling`, fonctionnalité `hasSales`",
			'content' => [
				'customer' => 'zzTest client',
				'customerType' => 'private'
			]
		],
		'selling-invoice-due' => [
			'reason' => "une facture non réglée à son échéance, relevée chaque matin par `selling/cron/invoiceDue` : droit `selling`, fonctionnalité `hasInvoices`",
			'content' => [
				'customer' => 'zzTest client',
				'number' => 'FA1',
				'dueDate' => '2026-09-20',
				'amount' => 12.0
			]
		],
		'selling-market-device-set-aside' => [
			'reason' => "les ventes d'un marché qu'un poste de caisse envoie et qui ne peuvent plus y entrer : droit `admin`, fonctionnalité `hasMarket`, hors offre Pilotage",
			'content' => [
				'customer' => ['id' => 1, 'name' => 'zzTest marché'],
				'sales' => 2,
				'amount' => 12.0
			]
		],
		'selling-market-device-card' => [
			'reason' => "les cartes encaissées au TPE par un poste de caisse sans vente pour les porter, ou comptées par deux ventes : droit `admin`, fonctionnalité `hasMarket`, hors offre Pilotage",
			'content' => [
				'customer' => ['id' => 1, 'name' => 'zzTest marché'],
				'cards' => 2,
				'amount' => 12.0
			]
		],
		'quotation-prices' => [
			'reason' => "les prix du mois clos, le 1er du mois, aux structures entrées dans les relevés de prix : droit `selling`, fonctionnalité `hasQuotation`",
			'content' => [
				'month' => '2026-08'
			]
		],
		'structure-member-joined' => [
			'reason' => "une personne entrée dans l'équipe par une invitation acceptée, obligatoire : droit `admin`, fonctionnalité `production`, famille équipe et groupes",
			'content' => [
				'firstName' => 'zzTest',
				'lastName' => 'Personne',
				'role' => 'zzTest rôle',
				'structureType' => 'community',
				'communityType' => 'network'
			]
		],
		'structure-member-left' => [
			'reason' => "une personne sortie d'elle-même de l'équipe d'un groupe, obligatoire : droit `admin`, fonctionnalité `production`",
			'content' => [
				'firstName' => 'zzTest',
				'lastName' => 'Personne',
				'structureType' => 'community',
				'communityType' => 'education'
			]
		],
		'structure-producer-joined' => [
			'reason' => "une ferme rattachée au groupe, annoncée une fois par couple : droit `admin`, fonctionnalité `production`",
			'content' => [
				'structure' => 'zzTest ferme',
				'productions' => ['maraichage'],
				'structureType' => 'community',
				'communityType' => 'network'
			]
		],
		'structure-producer-left' => [
			'reason' => "une ferme sortie d'elle-même du groupe : droit `admin`, fonctionnalité `production`",
			'content' => [
				'structure' => 'zzTest ferme',
				'structureType' => 'community',
				'communityType' => 'network'
			]
		],
		'structure-producer-excluded' => [
			'reason' => "une ferme retirée par un groupe, reçue par la ferme, obligatoire : droit `admin`, fonctionnalité `production`",
			'content' => [
				'community' => 'zzTest groupe',
				'structureType' => 'producer',
				'communityType' => NULL
			]
		],
		'hr-absence-requested' => [
			'reason' => "une absence demandée par une personne au planning, qui attend la réponse du gérant : droit `admin`, fonctionnalité `production`, producteurs seuls",
			'content' => [
				'firstName' => 'zzTest',
				'lastName' => 'Personne',
				'from' => '2026-11-16 00:00:00',
				'to' => '2026-11-20 12:00:00',
				'unit' => 'day',
				'duration' => 4.5
			]
		],
		'learning-enrollment' => [
			'reason' => "un stagiaire inscrit à une formation du groupe, une tête par formation et par jour (`group`) : rôle `fqn` conseiller ou formateur, fonctionnalité `production`",
			'content' => [
				'firstName' => 'zzTest',
				'lastName' => 'Stagiaire',
				'course' => 'zzTest formation',
				'courseId' => 1,
				'section' => 'zzTest promotion'
			]
		],
		'learning-completed' => [
			'reason' => "un stagiaire qui a suivi toutes les leçons obligatoires d'une formation du groupe : rôle `fqn` conseiller ou formateur, fonctionnalité `production`",
			'content' => [
				'firstName' => 'zzTest',
				'lastName' => 'Stagiaire',
				'course' => 'zzTest formation',
				'courseId' => 1,
				'section' => NULL
			]
		],
		'learning-review' => [
			'reason' => "un avis donné sur une formation du réseau au catalogue public, rien pour une formation de l'équipe : rôle `fqn` conseiller ou formateur, fonctionnalité `production`",
			'content' => [
				'author' => 'zzTest S.',
				'rating' => 4,
				'course' => 'zzTest formation',
				'courseId' => 1
			]
		],
		'invoicing-received' => [
			'reason' => "une facture électronique reçue d'un fournisseur : droit `accounting` en accès limité ou complet, fonctionnalité `hasPdp`, famille comptabilité",
			'content' => [
				'seller' => 'zzTest fournisseur',
				'number' => 'F-1',
				'dueDate' => '2026-10-20',
				'amount' => 120.0
			]
		],
		'preaccounting-suggestion' => [
			'reason' => "les paiements à rapprocher d'un relevé bancaire importé : droit `accounting` en accès complet seulement, l'écran des rapprochements exigeant `canManageAccounting()`, fonctionnalité `hasAccounting`, famille comptabilité",
			'content' => [
				'suggestions' => 3,
				'account' => 'zzTest compte courant'
			]
		],
		'bank-access-expired' => [
			'reason' => "une connexion bancaire dont l'accès est arrivé à son terme, constatée par le cron d'import du matin : droit `accounting` en accès complet seulement, le renouvellement exigeant `canManageAccounting()`, fonctionnalité `hasEnableBanking`, famille comptabilité",
			'content' => [
				'bank' => 'zzTest banque',
				'account' => 'zzTest compte courant'
			]
		],
		'toolbox-maintenance' => [
			'reason' => "un entretien du carnet du matériel en retard, ou dû à une date des six jours qui suivent, annoncé chaque lundi par le cron `toolbox/cron/maintenance` : droit `planning` en accès complet seulement, celui qui consigne un entretien (`canPlanning()`), fonctionnalité `production`, famille production",
			'content' => [
				'maintenance' => 'zzTest vidange',
				'equipment' => 'zzTest tracteur',
				'equipmentId' => 1,
				'meter' => 'hours',
				'late' => TRUE,
				'by' => 'value',
				'plannedDate' => NULL,
				'plannedValue' => 500,
				'readingValue' => 520,
				'until' => '2026-10-04'
			]
		],
		'toolbox-reading' => [
			'reason' => "un matériel à compteur sans relevé depuis deux mois (un mois quand le rappel est mensuel), ou jamais relevé, annoncé le 5 du mois par le cron `toolbox/cron/reading`, au rythme que la structure règle dans son carnet d'entretien (tous les 3 mois par défaut) : mêmes droit, fonctionnalité et famille que `toolbox-maintenance`",
			'content' => [
				'equipment' => 'zzTest tracteur',
				'lastDate' => '2026-06-12'
			]
		],
		'toolbox-water-reading' => [
			'reason' => "un compteur d'eau actif sans relevé depuis deux mois (un mois quand le rappel est mensuel), ou jamais relevé, annoncé le 5 du mois par le cron `toolbox/cron/reading`, au rythme que la structure règle dans sa consommation d'eau (tous les 3 mois par défaut) : mêmes droit, fonctionnalité et famille que `toolbox-reading`",
			'content' => [
				'meter' => 'zzTest puits',
				'lastDate' => '2026-06-12'
			]
		],
		'help-message' => [
			'reason' => "un envoi de l'équipe Ouvretaferme sur une demande d'aide comptable, avec l'état de la demande : droit `accounting` en accès complet, comme l'e-mail qui part au même envoi, obligatoire, sans fonctionnalité ni offre Pilotage, une structure qui demande la reprise de sa comptabilité ne l'ayant pas forcément ouverte",
			'content' => [
				'messages' => 2,
				'status' => 'incomplete'
			]
		],
		'help-status' => [
			'reason' => "un changement d'état d'une demande d'aide comptable décidé par l'équipe sans message, type distinct de l'envoi parce que leurs références (message, demande) ne se distinguent pas dans la file : mêmes droit, obligation et bornes que `help-message`",
			'content' => [
				'status' => 'done'
			]
		]
	];

	/**
	 * La paire d'un package, nommée par sa classe : `\shop\NotificationLib` ou `use shop\NotificationUi;`.
	 *
	 * Le nom de package est exigé **littéral entre deux antislashs**, ce qui écarte la classe
	 * construite à l'exécution et les commentaires qui écrivent la classe sans préfixe.
	 */
	const string PATTERN_PAIR = '/(?:\\\\|use\s+)([a-z][a-zA-Z0-9_]*)\\\\Notification(?:Lib|Ui)\b/';

	/**
	 * Les méthodes que le `NotificationUi` d'un package doit porter, et ce que chacune reçoit :
	 * `type`, le type et la structure qui règle (`structure`, dont le mot dépend : « le groupe »,
	 * « la ferme »), `element`, l'occurrence elle-même, ou une portée, que seuls les types à choix
	 * appellent.
	 * C'est le contrat d'affichage, dans le même ordre que l'écran les appelle.
	 * L'icône se lit sur l'occurrence : celle d'un groupe est celle de sa tête, c'est-à-dire de sa
	 * première occurrence (`NotificationLib::group()`), et un type groupé ne la fait pas dépendre de ce
	 * qui varie d'une occurrence à l'autre.
	 */
	const array METHODS_UI = [
		'getTypeName' => 'type',
		'getTypeDescription' => 'structure',
		'getActor' => 'element',
		'getIcon' => 'element',
		'getText' => 'element',
		'getGroupText' => 'element',
		'getDetails' => 'element',
		'getGroupDetails' => 'element',
		'getScope' => 'scope',
		'getScopeClass' => 'scope'
	];

	/**
	 * Un package qui émet des notifications apporte les deux côtés, ou aucun.
	 *
	 * Le moteur demande le sens d'un type à son `NotificationLib` et ses mots à son `NotificationUi`,
	 * sans jamais vérifier que le second existe : un package qui n'apporterait que le premier
	 * passerait tous les autres contrôles et tomberait sur l'écran du premier destinataire.
	 */
	public function testEveryPackageCarriesBothSides(): void {

		$packagesLib = [];
		$packagesUi = [];

		foreach(\Package::getList() as $package => $app) {

			// Le package du moteur porte les deux classes, qui sont le moteur lui-même et n'émettent
			// aucun type.
			if($package === __NAMESPACE__) {
				continue;
			}

			if(class_exists('\\'.$package.'\\NotificationLib')) {
				$packagesLib[] = $package;
			}

			if(class_exists('\\'.$package.'\\NotificationUi')) {
				$packagesUi[] = $package;
			}

		}

		$this->assertEquals([], array_values(array_diff($packagesLib, $packagesUi)), "packages qui portent un NotificationLib sans NotificationUi : ".implode(', ', array_diff($packagesLib, $packagesUi)));
		$this->assertEquals([], array_values(array_diff($packagesUi, $packagesLib)), "packages qui portent un NotificationUi sans NotificationLib : ".implode(', ', array_diff($packagesUi, $packagesLib)));

	}

	/**
	 * La déclaration ci-dessus dit-elle encore ce que les packages portent ?
	 *
	 * Les deux sens ne signalent pas la même chose : un type apparu sans déclaration est un type
	 * qu'on n'a pas relu, une déclaration sans type est une entrée devenue fausse.
	 */
	public function testDeclarationSaysWhatTheCodeCarries(): void {

		$found = array_keys(NotificationLib::getTypes());
		$declared = array_keys($this->getDeclarations());

		$this->assertEquals([], array_values(array_diff($found, $declared)), "types apparus sans déclaration ici : ".implode(', ', array_diff($found, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $found)), "types déclarés ici qu'aucun package ne porte plus : ".implode(', ', array_diff($declared, $found)));

	}

	/**
	 * Ce que chaque type annonce existe-t-il encore là où le moteur le lit ?
	 *
	 * `Member::isRole()` et `Structure::conf()` lisent un nom de propriété : un droit ou une
	 * fonctionnalité renommés ailleurs ne lèveraient pas, ils rendraient faux, et le type serait
	 * verrouillé ou masqué pour tout le monde. La famille, elle, décide de l'intertitre de l'écran des
	 * réglages, qui lèverait sur une famille que le moteur ne connaît pas. Une fonctionnalité à NULL
	 * n'en nomme aucune, et n'est admise que sur un type obligatoire.
	 */
	public function testEveryTypeBindingStillExists(): void {

		$rights = \structure\Role::model()->getProperties();
		$features = \structure\Feature::model()->getProperties();

		$prefix = NotificationLib::getAction('');
		$served = [];

		foreach(\queue\QueueLib::getActions() as $action) {

			if(str_starts_with($action, $prefix)) {
				$served[] = substr($action, strlen($prefix));
			}

		}

		$types = array_keys(NotificationLib::getTypes());

		foreach(NotificationLib::getTypes() as $type => $setting) {

			$this->assertTrue(in_array($setting['right'], $rights, TRUE), $type." : le droit ".$setting['right']." est encore une colonne de structure\Role");
			// Sans fonctionnalité, un type se reçoit partout où son droit et son type de structure le
			// laissent passer : réservé aux types obligatoires, pour qu'un type facultatif ne perde pas
			// sa borne par un oubli de déclaration.
			if($setting['feature'] === NULL) {
				$this->assertTrue($setting['mandatory'], $type." : il ne déclare aucune fonctionnalité, ce que seul un type obligatoire peut faire");
			} else {
				$this->assertTrue(in_array($setting['feature'], $features, TRUE), $type." : la fonctionnalité ".$setting['feature']." est encore une colonne de structure\Feature");
			}
			$this->assertTrue(array_key_exists($setting['family'], NotificationSetting::FAMILIES), $type." : la famille ".$setting['family']." est encore une famille du moteur");
			$this->assertTrue(in_array(NotificationSetting::getPackage($type), NotificationSetting::FAMILIES[$setting['family']] ?? [], TRUE), $type." : son package ".NotificationSetting::getPackage($type)." est rangé dans NotificationSetting::FAMILIES['".$setting['family']."'], sans quoi l'écran des réglages ne sait où le placer");

			// OFF en tête : `getRecipients()` ne sait écarter que lui, et l'interrupteur de l'écran
			// rallume sur la valeur qui le suit. Un défaut hors de la liste ne se choisirait plus.
			$this->assertEquals(NotificationSetting::OFF, $setting['values'][0] ?? NULL, $type." : ses valeurs commencent par OFF");
			$this->assertTrue(count($setting['values']) >= 2, $type." : son réglage offre au moins une valeur en plus d'OFF");
			$this->assertTrue(in_array($setting['default'], $setting['values'], TRUE), $type." : son défaut ".$setting['default']." est l'une de ses valeurs");
			$this->assertTrue(is_bool($setting['once'] ?? NULL), $type." : il déclare par `once` si un même objet ne se notifie qu'une fois, ce que la déduplication de treat() lit");

			// Un type obligatoire se reçoit quel que soit le réglage : `getValue()` rend ON sans lire
			// le défaut, qui doit donc dire la même chose, sans quoi l'écran et l'envoi divergeraient.
			$this->assertTrue(is_bool($setting['mandatory']), $type." : `mandatory` est un booléen");
			$this->assertTrue($setting['mandatory'] === FALSE or $setting['default'] === NotificationSetting::ON, $type." : un type obligatoire a son défaut à ON");

			// `pilotage` à FALSE ouvre le type aux structures sans l'offre, et les gardes du moteur
			// comparent strictement : un 0 laisserait le type fermé sans erreur.
			$this->assertTrue(is_bool($setting['pilotage']), $type." : `pilotage` est un booléen");

			// `receivable` s'appelle au traitement et à l'écran des réglages : une méthode renommée y lèverait, loin du package qui la déclare.
			$this->assertTrue($setting['receivable'] === NULL or is_callable($setting['receivable']), $type." : `receivable` est NULL ou une méthode qui existe");

			// L'émission et le traitement lisent le type seul (`getType()`), l'écran des réglages la
			// liste entière : les deux lectures doivent rendre la même déclaration. `receivable` se
			// compare à part : `Classe::methode(...)` fabrique une closure neuve à chaque lecture.
			$eType = NotificationLib::getType($type);
			$this->assertEquals(array_diff_key($setting, ['receivable' => TRUE]), array_diff_key($eType, ['receivable' => TRUE]), $type." : getType() rend la déclaration que getTypes() porte");
			$this->assertEquals($setting['receivable'] === NULL, $eType['receivable'] === NULL, $type." : getType() rend le `receivable` que getTypes() porte");

			// `hasRight()` compare chaque valeur par `isRole()`, en égalité stricte : une valeur hors
			// de la colonne ne vaudrait pour personne, sans une erreur. `fqn` est un texte libre et
			// non un enum : ses valeurs sont celles que `RoleLib::createForStructure()` pose, tenues
			// par `StructureSetting::ROLE_FQNS`.
			if($setting['right'] === 'fqn') {
				$valuesRight = \structure\StructureSetting::ROLE_FQNS;
			} else if(\structure\Role::model()->getPropertyType($setting['right']) === 'bool') {
				$valuesRight = [TRUE];
			} else {
				$valuesRight = \structure\Role::model()->getPropertyEnum($setting['right']);
			}

			$foreign = array_values(array_diff($setting['rightValues'], $valuesRight));

			$this->assertEquals([], $foreign, $type." : valeurs de `rightValues` que la colonne ".$setting['right']." ne porte pas : ".implode(', ', array_map(fn($value) => var_export($value, TRUE), $foreign)));

			// `isReceivable()` compare le type de la structure en égalité stricte : un type de
			// structure inventé ne serait reçu par personne, et une liste vide ferait de même.
			$foreign = array_values(array_diff($setting['structureTypes'], \structure\Structure::model()->getPropertyEnum('type')));

			$this->assertEquals([], $foreign, $type." : valeurs de `structureTypes` que Structure.type ne porte pas : ".implode(', ', $foreign));
			$this->assertTrue($setting['structureTypes'] !== [], $type." : `structureTypes` nomme au moins un type de structure");

			// Même comparaison stricte sur le type de groupe : un type de groupe inventé ne serait
			// reçu par aucun groupe, et une liste vide fermerait le type à tous les groupes.
			$foreign = array_values(array_diff($setting['communityTypes'], \structure\Structure::model()->getPropertyEnum('communityType')));

			$this->assertEquals([], $foreign, $type." : valeurs de `communityTypes` que Structure.communityType ne porte pas : ".implode(', ', $foreign));
			$this->assertTrue($setting['communityTypes'] !== [], $type." : `communityTypes` nomme au moins un type de groupe");

		}

		$this->assertEquals([], array_values(array_diff($types, $served)), "types qu'aucun consommateur de la file ne sert : ".implode(', ', array_diff($types, $served)));
		$this->assertEquals([], array_values(array_diff($served, $types)), "actions de notification servies par la file sans type correspondant : ".implode(', ', array_diff($served, $types)));

	}

	/**
	 * La paire du package couvre-t-elle chacun de ses types, méthode par méthode ?
	 *
	 * Les `match` des packages sont sans `default`, ce qui est voulu : une valeur inattendue doit
	 * échouer fort. Encore faut-il que l'échec arrive ici et non sur l'écran d'un membre.
	 */
	public function testPairCoversEveryType(): void {

		$declarations = $this->getDeclarations();

		foreach(NotificationLib::getTypes() as $type => $setting) {

			$classUi = '\\'.NotificationSetting::getPackage($type).'\\NotificationUi';
			$classLib = NotificationSetting::resolve($type);

			// Un type apparu sans déclaration se fait nommer par le contrôle précédent ; ici il
			// s'invoque quand même, sur un contenu vide, pour dire aussi ce qui lui manque ailleurs.
			$content = $declarations[$type]['content'] ?? [];

			$eNotification = new Notification([
				// Le moteur pose la structure lue par la page, entière : une adresse peut suivre son type
				'eStructure' => new \structure\Structure(['id' => 1, 'type' => \structure\Structure::PRODUCER]),
				'type' => $type,
				'reference' => 1,
				'content' => $content,
				'amount' => 12.0,
				'amountGroup' => 24.0,
				'cNotificationGroup' => new \Collection(),
				'earlier' => FALSE
			]);

			// `new` sur une classe absente lève une `Error` que l'exécuteur attrape, mais en
			// abandonnant la méthode : les types suivants ne seraient plus éprouvés, et l'écart ne
			// serait pas nommé. Le sens « paire incomplète » a son contrôle, celui-ci ne doit pas
			// tomber avec lui.
			if(class_exists($classUi) === FALSE) {
				$this->assertFail($type." : ".$classUi." n'existe pas");
				continue;
			}

			$ui = new $classUi();

			foreach(self::METHODS_UI as $method => $argument) {

				// Une portée n'existe que pour un type à choix : un type binaire n'en appelle aucune,
				// un type à choix doit avoir un libellé et une teinte pour chacune.
				if($argument === 'scope') {

					foreach(array_diff($setting['values'], [NotificationSetting::ON, NotificationSetting::OFF]) as $value) {
						$this->assertLabel($ui, $method, $value, $type." : la portée ".$value);
					}

					continue;

				}

				$this->assertLabel($ui, $method, match($argument) {
					'type' => $type,
					'structure' => [$type, $this->getStructureReceiving($setting)],
					'element' => $eNotification
				}, $type);

			}

			// La part ancienne d'un groupe coupé (`NotificationLib::group()`) a sa propre phrase. Rien ne
			// déclare qu'un type se groupe, le `group` naissant dans `describe()` : la tête est éprouvée
			// dans les deux états pour tous les types.
			$eNotification['earlier'] = TRUE;
			$this->assertLabel($ui, 'getGroupText', $eNotification, $type." : la phrase de la part reçue plus tôt");
			$eNotification['earlier'] = FALSE;

			$this->assertLabel($classLib, 'getAmount', $eNotification, $type." : le montant d'une occurrence");
			$this->assertLabel($classLib, 'getGroupName', $eNotification, $type." : ce que son groupe désigne");
			$this->assertLabel($classLib, 'getUrl', $eNotification, $type." : la destination d'un clic");

			// `describe()` relit son objet en base : elle se contrôle par sa présence et sa signature,
			// une sentinelle n'ouvrant aucune base.
			$this->assertDescribe($classLib, $type);

			$this->assertIcon($ui, $eNotification, $type);

			// Une valeur que le moteur ne lit pas lui-même est demandée au package : chacune doit
			// avoir sa branche, sinon le `match` lèverait sous le cron, à la première occurrence.
			foreach(array_diff($setting['values'], [NotificationSetting::ON, NotificationSetting::OFF]) as $value) {
				$this->assertWanted($classLib, $value, $eNotification, $type);
			}

		}

		// La famille reste au moteur, qui en tient la liste, l'ordre et le libellé.
		$ui = new \ReflectionClass(NotificationUi::class)->newInstanceWithoutConstructor();

		foreach(array_keys(NotificationSetting::FAMILIES) as $family) {
			$this->assertLabel($ui, 'getFamily', $family, "la famille ".$family);
		}

		// Dans l'autre sens : un package rangé dans une famille y émet encore au moins un type, sinon
		// la déclaration survit à ce qu'elle ordonnait.
		$emitted = [];

		foreach(NotificationLib::getTypes() as $type => $setting) {
			$emitted[$setting['family']][] = NotificationSetting::getPackage($type);
		}

		foreach(NotificationSetting::FAMILIES as $family => $packages) {

			// La copie publique n'emporte pas les packages fermés, que la famille range encore : leur absence n'est pas une
			// déclaration périmée. Un package supprimé du dépôt et laissé dans FAMILIES ne se fait donc pas nommer ici.
			$stale = array_diff(array_filter($packages, \Package::exists(...)), $emitted[$family] ?? []);

			$this->assertEquals([], array_values($stale), "NotificationSetting::FAMILIES['".$family."'] range des packages qui n'y émettent plus : ".implode(', ', $stale));

		}

	}

	/**
	 * Le moteur a-t-il recommencé à nommer un type ?
	 *
	 * Dérivé et non cherché au `grep` : un type dont le package serait `notification` ferait du moteur
	 * l'émetteur de sa propre notification, et une constante de `NotificationSetting` qui vaudrait un
	 * type rouvrirait la table que ce lot a retirée. Les deux se voient sans lire un seul fichier.
	 */
	public function testEngineNamesNoType(): void {

		$types = array_keys(NotificationLib::getTypes());

		$owned = [];
		$named = [];

		foreach($types as $type) {

			$package = NotificationSetting::getPackage($type);

			if($package === __NAMESPACE__) {
				$owned[] = $type;
			}

			if(\Package::exists($package) === FALSE) {
				$this->assertFail($type." : le package ".$package." que son nom désigne n'existe pas");
			}

		}

		foreach(new \ReflectionClass(NotificationSetting::class)->getConstants() as $constant => $value) {

			if(is_string($value) and in_array($value, $types, TRUE)) {
				$named[] = $constant;
			}

		}

		$this->assertEquals([], $owned, "types que le moteur émettrait lui-même : ".implode(', ', $owned));
		$this->assertEquals([], $named, "constantes de NotificationSetting qui nomment un type : ".implode(', ', $named));

	}

	/**
	 * Le moteur a-t-il recommencé à nommer un type **dans ses fichiers** ?
	 *
	 * Le contrôle précédent dérive du code sans lire un fichier, et c'est sa limite : une méthode
	 * portant `match($type) { 'shop-sale' => … }` posée dans `ui/Notification.u.php` ne fait ni du
	 * moteur l'émetteur d'un type, ni une constante de `NotificationSetting`. Elle passait donc vert,
	 * alors qu'elle rouvre exactement la table que ce lot a retirée et redevient un endroit qu'un
	 * auteur de type devrait connaître — la première conséquence annoncée par `CLAUDE.md` du package.
	 *
	 */
	public function testEngineFilesNameNoType(): void {

		$types = array_keys(NotificationLib::getTypes());
		$found = [];

		foreach(self::getEngineLines() as $place => $line) {

			foreach($types as $type) {

				if(str_contains($line, $type)) {
					$found[] = $place.' ('.$type.')';
				}

			}

		}

		sort($found);

		$this->assertEquals([], $found, "fichiers du moteur qui nomment un type : ".implode(', ', $found));

	}

	/**
	 * Le moteur nomme-t-il la paire d'un package, sous la forme que le dépôt écrit vraiment ?
	 *
	 * Le contrôle précédent cherche la **valeur littérale** du type, et c'est sa limite : le
	 * `.claude/rules/code.md` dit « en PHP, employer la constante », donc la forme qu'un auteur de type
	 * écrira est `\shop\NotificationLib::SALE`, qui ne contient nulle part la chaîne `shop-sale`. Le
	 * contrôle attrapait la forme découragée et laissait passer la probable.
	 *
	 * Une constante ne se lit qu'à travers sa classe : c'est donc le nom de classe préfixé qui
	 * trahit, et il n'a que deux écritures, `\<package>\NotificationXxx` dans le corps ou
	 * `use <package>\NotificationXxx;` en tête — cette seconde forme laisse ensuite le corps écrire
	 * `NotificationLib` tout court, qui désigne ici celui du moteur et ne trahit rien.
	 *
	 * Le motif exige **un nom de package littéral entre deux antislashs**. C'est ce qui le sépare des
	 * quatre écritures légitimes du package : la classe construite à l'exécution
	 * (`'\\'.NotificationSetting::getPackage($type).'\\NotificationLib'`), qui ne nomme aucun package,
	 * et les commentaires qui écrivent `NotificationLib` ou `NotificationUi` sans préfixe. Un motif
	 * plus large les prendrait toutes et demanderait une liste d'exceptions, qui est exactement ce
	 * qu'une sentinelle ne doit pas avoir.
	 */
	public function testEngineFilesNameNoPackagePair(): void {

		$temoins = [
			'\shop\NotificationLib::SALE => $eSale' => 'shop',
			'use shop\NotificationUi;' => 'shop'
		];

		foreach($temoins as $temoin => $package) {
			$this->assertEquals($package, preg_match(self::PATTERN_PAIR, $temoin, $m) === 1 ? $m[1] : NULL, "le motif ne sait plus lire la forme par constante : ".$temoin);
		}

		$found = [];

		foreach(self::getEngineLines() as $place => $line) {

			if(preg_match(self::PATTERN_PAIR, $line, $match) === 1 and $match[1] !== __NAMESPACE__) {
				$found[] = $place.' ('.$match[1].')';
			}

		}

		sort($found);

		$this->assertEquals([], $found, "fichiers du moteur qui nomment la paire d'un package : ".implode(', ', $found));

	}

	/**
	 * Toutes les lignes des fichiers du moteur, indexées `chemin:ligne`.
	 *
	 * Tous les fichiers du répertoire sont lus, et non les seuls `.php` : un type nommé dans une
	 * feuille, dans un script ou dans la documentation du package rouvre la même table. `test/` est
	 * hors contrôle, puisque c'est ici que les types sont écrits en toutes lettres, par construction.
	 *
	 * Le répertoire se déduit de l'emplacement de ce fichier : un package déplacé ne doit pas rendre
	 * les contrôles silencieusement vides.
	 */
	private static function getEngineLines(): array {

		$root = dirname(__DIR__);
		$lines = [];

		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

		foreach($files as $file) {

			$path = $file->getPathname();

			if(str_starts_with($path, $root.'/test/')) {
				continue;
			}

			foreach(file($path, FILE_IGNORE_NEW_LINES) as $number => $line) {
				$lines[substr($path, strlen($root) + 1).':'.($number + 1)] = $line;
			}

		}

		return $lines;

	}

	/**
	 * La liste des méthodes d'affichage dit-elle encore ce que le moteur délègue ?
	 *
	 * `METHODS_UI` est le contrat que chaque paire doit tenir, et il était déclaré sans être confronté
	 * au code : une délégation ajoutée au moteur sans branche dans une paire passait verte jusqu'à
	 * l'écran d'un destinataire. La liste réelle se lit dans le seul endroit qui appelle la paire,
	 * `getPackageUi(…)->methode(`, et les deux sens ne disent pas la même chose — une délégation non
	 * déclarée n'est éprouvée nulle part, une déclaration sans délégation est une entrée périmée.
	 */
	public function testDeclaredMethodsMatchEngineDelegations(): void {

		$file = dirname(__DIR__).'/ui/Notification.u.php';

		preg_match_all('/getPackageUi\([^)]*\)->(\w+)\(/', file_get_contents($file), $matches);

		$delegated = array_values(array_unique($matches[1]));
		$declared = array_keys(self::METHODS_UI);

		$this->assertTrue($delegated !== [], "aucune délégation lue dans ui/Notification.u.php : le motif ne trouve plus rien");

		$this->assertEquals([], array_values(array_diff($delegated, $declared)), "méthodes que le moteur délègue sans être déclarées ici : ".implode(', ', array_diff($delegated, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $delegated)), "méthodes déclarées ici que le moteur ne délègue plus : ".implode(', ', array_diff($declared, $delegated)));

	}

	/**
	 * Les sources communes connues au 2026-09-23 : les packages dont les lignes vivent en base commune
	 * et que le moteur fusionne à la lecture de chaque structure (`NotificationLib`, en tête). La
	 * raison est celle de l'entrée, relue quand la déclaration se dit périmée.
	 */
	const array SOURCES = [
		'communication' => "notes de l'équipe Ouvretaferme aux administrateurs (lot 6), table communicationNoteRecipient",
	];

	/**
	 * Les méthodes que le `NotificationLib` d'une source commune doit porter, en plus de celles d'une
	 * paire. Le moteur les appelle sans les vérifier : `getSources()` ne reconnaît une source qu'à
	 * `getCommon()`, et une source à qui manquerait `seeCommon()` lèverait à la première ouverture
	 * de la cloche, dans toutes les structures à la fois.
	 */
	const array METHODS_SOURCE_LIB = ['getCommon', 'getCommonById', 'countCommonUnseen', 'seeCommon', 'readCommon', 'cleanCommon'];

	/**
	 * Ce que seule une ligne commune affiche, dans l'ordre où `getCommonRow()` les appelle. Le reste
	 * de la ligne (icône, titre, méta) passe par les méthodes de toute paire.
	 */
	const array METHODS_SOURCE_UI = ['getCommonButton', 'getCommonBody'];

	/**
	 * Les méthodes de paire qu'une ligne commune emprunte. Une source n'a aucun type à régler, donc
	 * `testPairCoversEveryType()` ne l'éprouve jamais : c'est ici qu'on s'assure qu'elle les porte.
	 */
	const array METHODS_SOURCE_PAIR = ['getIcon', 'getText', 'getDetails'];

	/**
	 * La déclaration dit-elle les sources que le moteur voit, et une source à moitié écrite se fait-elle
	 * nommer ? Un package qui porte une seule méthode commune sans `getCommon()` échappe à
	 * `getSources()` : ses lignes ne s'affichent nulle part et rien ne lève. Il est donc cherché ici
	 * méthode par méthode, pas par le moteur.
	 */
	public function testSourcesAreDeclaredAndComplete(): void {

		$found = [];
		$incomplete = [];

		foreach(\Package::getList() as $package => $app) {

			if($package === __NAMESPACE__) {
				continue;
			}

			$classLib = '\\'.$package.'\\NotificationLib';

			if(class_exists($classLib) === FALSE) {
				continue;
			}

			$carried = array_filter(self::METHODS_SOURCE_LIB, fn($method) => method_exists($classLib, $method));

			if($carried === []) {
				continue;
			}

			$found[] = $package;

			foreach(array_diff(self::METHODS_SOURCE_LIB, $carried) as $method) {
				$incomplete[] = $classLib.'::'.$method.'()';
			}

			$classUi = '\\'.$package.'\\NotificationUi';

			foreach(array_merge(self::METHODS_SOURCE_UI, self::METHODS_SOURCE_PAIR) as $method) {

				if(method_exists($classUi, $method) === FALSE) {
					$incomplete[] = $classUi.'::'.$method.'()';
				}

			}

		}

		$declared = array_keys(self::SOURCES);

		$this->assertEquals([], array_values(array_diff($found, $declared)), "sources communes non déclarées ici : ".implode(', ', array_diff($found, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $found)), "sources déclarées ici qu'aucun package ne porte plus : ".implode(', ', array_diff($declared, $found)));
		$this->assertEquals([], $incomplete, "méthodes qui manquent à une source commune : ".implode(', ', $incomplete));
		$this->assertEquals($found, NotificationLib::getSources(), "sources que le moteur ne reconnaît pas, faute de getCommon() : ".implode(', ', array_diff($found, NotificationLib::getSources())));

	}

	/**
	 * Les listes ci-dessus disent-elles ce que le moteur appelle ? Même lecture que pour les paires,
	 * sur les deux seuls endroits qui délèguent à une source : `getSourceLib(…)::methode(` dans le Lib,
	 * `$sourceUi->methode(` dans l'Ui.
	 */
	public function testDeclaredSourceMethodsMatchEngineDelegations(): void {

		$checks = [
			'lib/Notification.l.php' => ['/getSourceLib\([^)]*\)::(\w+)\(/', self::METHODS_SOURCE_LIB],
			'ui/Notification.u.php' => ['/\$sourceUi->(\w+)\(/', self::METHODS_SOURCE_UI],
		];

		foreach($checks as $path => [$pattern, $declared]) {

			preg_match_all($pattern, file_get_contents(dirname(__DIR__).'/'.$path), $matches);

			$delegated = array_values(array_unique($matches[1]));

			$this->assertTrue($delegated !== [], "aucune délégation à une source lue dans ".$path." : le motif ne trouve plus rien");

			$this->assertEquals([], array_values(array_diff($delegated, $declared)), $path." délègue à une source sans déclaration ici : ".implode(', ', array_diff($delegated, $declared)));
			$this->assertEquals([], array_values(array_diff($declared, $delegated)), "méthodes de source déclarées ici que ".$path." n'appelle plus : ".implode(', ', array_diff($declared, $delegated)));

		}

	}

	/**
	 * Un package déclare-t-il bien ses propres types, et lui seul ?
	 *
	 * La résolution lit le segment qui précède le premier tiret : un `getTypes()` de `shop` qui
	 * déclarerait `selling-facture` enverrait le moteur chercher la paire de `selling`, qui ne connaît
	 * pas ce type. L'écart se voit à la déclaration, pas à l'écran — mais seulement si on regarde
	 * **qui** déclare, ce que la fusion de `getTypes()` a déjà effacé.
	 */
	public function testEveryPackageDeclaresItsOwnTypes(): void {

		$found = [];

		foreach(self::getTypesByPackage() as $package => $types) {

			foreach($types as $type) {

				if(NotificationSetting::getPackage($type) !== $package) {
					$found[] = $package.' déclare '.$type;
				}

			}

		}

		$this->assertEquals([], $found, "types déclarés par un package qui n'est pas le leur : ".implode(', ', $found));

	}

	/**
	 * Deux packages peuvent-ils déclarer la même clé sans que personne ne le sache ?
	 *
	 * `getTypes()` fusionne par `+=`, qui garde la première valeur rencontrée : le second package
	 * perdrait son droit, sa fonctionnalité et sa famille, et rien ne lèverait — ses notifications
	 * partiraient avec les réglages d'un autre. L'ordre de `\Package::getList()` décidant du gagnant,
	 * le défaut se déplacerait même d'un environnement à l'autre.
	 *
	 * Le doublon se voit en comparant la somme des cardinalités au nombre de types fusionnés, sans
	 * rien changer au Lib.
	 */
	public function testNoTypeIsDeclaredTwice(): void {

		$seen = [];
		$found = [];

		foreach(self::getTypesByPackage() as $package => $types) {

			foreach($types as $type) {

				if(array_key_exists($type, $seen)) {
					$found[] = $type.' ('.$seen[$type].' puis '.$package.')';
				}

				$seen[$type] = $package;

			}

		}

		$this->assertEquals([], $found, "types déclarés par deux packages, dont un seul survit à la fusion : ".implode(', ', $found));

	}

	/**
	 * `TYPES`, et ce que déclare chaque package qui porte `test/notificationTypeData.php` : les types d'un package que la
	 * copie publique n'emporte pas s'y déclarent, sous la même forme, pour que la sentinelle publiée ne les nomme pas.
	 * Chaque type d'un fichier est de son package, et n'est déclaré qu'une fois.
	 */
	private function getDeclarations(): array {

		$declarations = self::TYPES;

		foreach(array_keys(\Package::getList()) as $package) {

			$file = \Package::getPath($package).'/test/notificationTypeData.php';

			if(is_file($file) === FALSE) {
				continue;
			}

			$types = require $file;
			$file = substr($file, strlen(LIME_DIRECTORY) + 1);

			$foreign = array_values(array_filter(array_keys($types), fn(string $type) => NotificationSetting::getPackage($type) !== $package));
			$this->assertEquals([], $foreign, $file.' déclare des types d\'un autre package, à déclarer dans le fichier du package qui les émet : '.implode(', ', $foreign));

			$twice = array_values(array_intersect(array_keys($types), array_keys($declarations)));
			$this->assertEquals([], $twice, $file.' déclare des types déjà déclarés, dans TYPES ou dans le fichier d\'un autre package : n\'en garder qu\'une déclaration, '.implode(', ', $twice));

			$declarations += $types;

		}

		return $declarations;

	}

	/**
	 * Les types que chaque package déclare, avant la fusion du moteur.
	 *
	 * Le balayage refait celui de `NotificationLib::getTypes()`, jusqu'à la sortie sur le package du
	 * moteur : c'est ce que la fusion par `+=` rend invisible ensuite, et c'est précisément ce que
	 * deux des contrôles ci-dessus ont besoin de voir.
	 */
	private static function getTypesByPackage(): array {

		$byPackage = [];

		foreach(\Package::getList() as $package => $app) {

			if($package === __NAMESPACE__) {
				continue;
			}

			$class = '\\'.$package.'\\NotificationLib';

			if(class_exists($class) === FALSE) {
				continue;
			}

			$byPackage[$package] = array_keys($class::getTypes());

		}

		return $byPackage;

	}

	/**
	 * Un libellé rendu par la paire du package, ou l'écart nommé.
	 *
	 * Deux échecs bien distincts : la méthode manque — le contrat n'est pas tenu —, ou elle est là
	 * sans branche pour ce type. `UnhandledMatchError` est attrapé plutôt que laissé remonter :
	 * l'exécuteur (`dev\TestLib::run()`) attrape bien ce qui sort d'une méthode et poursuit le
	 * fichier, mais il abandonne **la méthode**, donc les branches qui restaient à éprouver. Attrapé
	 * ici, un `match` sans branche est nommé et les suivants sont quand même contrôlés.
	 *
	 * ⚠️ L'appel passe par `ReflectionMethod` et non par `$ui->$method()` : les mots d'un type sont
	 * publics sur le `NotificationUi` de son package, mais la famille reste privée sur celui du
	 * moteur, qui est seul à l'appeler.
	 */
	private function assertLabel(object|string $target, string $method, string|array|Notification $argument, string $message): void {

		if(method_exists($target, $method) === FALSE) {
			$this->assertFail($message." : ".(is_string($target) ? $target : $target::class)." ne porte pas ".$method."()");
			return;
		}

		$reflection = new \ReflectionMethod($target, $method);

		try {
			$label = $reflection->invokeArgs($reflection->isStatic() ? NULL : $target, is_array($argument) ? $argument : [$argument]);
		} catch(\UnhandledMatchError) {
			$this->assertFail($message." n'a pas de branche dans ".$method."()");
			return;
		}

		// Une méta sans morceau est une réponse : le moteur n'affiche alors rien (`NotificationUi::getRow()`),
		// et un type qui n'a rien à ajouter à son texte (les prix du mois, une participation) n'a pas à
		// en inventer. Un libellé vide, lui, laisserait une ligne ou un réglage sans mots.
		$this->assertTrue($label !== '', $message." est vide dans ".$method."()");

	}

	/**
	 * Le moteur pose les classes et le SVG tels quels dans la pastille (`NotificationUi::getIcon()`) :
	 * un nom d'icône ou une section nue, la forme d'avant, y ferait une pastille sans teinte ni dessin,
	 * sans rien lever.
	 */
	private function assertIcon(object $ui, Notification $eNotification, string $type): void {

		try {
			$icon = $ui->getIcon($eNotification);
		} catch(\UnhandledMatchError) {
			return;
		}

		[$classes, $svg] = $icon;

		$classesForeign = array_filter(explode(' ', $classes), fn(string $class) => str_starts_with($class, 'util-icon-') === FALSE);

		$this->assertEquals([], array_values($classesForeign), $type." : getIcon() rend des classes hors de la pastille : ".implode(', ', $classesForeign));
		$this->assertTrue(str_starts_with($svg, '<svg'), $type." : getIcon() ne rend pas un SVG");

	}

	/**
	 * Une structure du premier type qui reçoit ce type : c'est celle dont l'écran des réglages lit les
	 * mots, et un type réservé aux groupes n'a jamais à parler d'une ferme. Elle porte un identifiant
	 * comme celle de l'écran : une description peut mener à l'endroit où le type se paramètre, et
	 * l'adresse d'un lien se construit sur lui (`\toolbox\NotificationUi::getTypeDescription()`).
	 */
	private function getStructureReceiving(array $setting): \structure\Structure {

		return new \structure\Structure([
			'id' => 1,
			'type' => $setting['structureTypes'][0],
			'communityType' => ($setting['structureTypes'][0] === \structure\Structure::COMMUNITY) ? \structure\Structure::NETWORK : NULL
		]);

	}

	/** La relecture de l'objet, contrôlée sur sa forme : `(structure, ?référence) => Notification`. */
	private function assertDescribe(string $classLib, string $type): void {

		if(method_exists($classLib, 'describe') === FALSE) {
			$this->assertFail($type." : ".$classLib." ne porte pas describe()");
			return;
		}

		$method = new \ReflectionMethod($classLib, 'describe');

		$parameters = array_map(fn(\ReflectionParameter $parameter) => (string)$parameter->getType(), $method->getParameters());

		$this->assertEquals(['string', 'structure\Structure', '?int'], $parameters, $type." : describe() prend le type, la structure et la référence de l'objet, et rien d'autre");
		$this->assertEquals(Notification::class, (string)$method->getReturnType(), $type." : describe() rend une notification");

	}

	/** Le tri d'une valeur à choix, contrôlé sur sa présence et sur une branche par valeur. */
	private function assertWanted(string $classLib, string $value, Notification $eNotification, string $type): void {

		if(method_exists($classLib, 'isWanted') === FALSE) {
			$this->assertFail($type." : ".$classLib." déclare la valeur ".$value." et ne porte pas isWanted()");
			return;
		}

		try {
			$wanted = $classLib::isWanted($value, $eNotification);
		} catch(\UnhandledMatchError) {
			$this->assertFail($type." : la valeur ".$value." n'a pas de branche dans isWanted()");
			return;
		}

		$this->assertTrue(is_bool($wanted), $type." : isWanted() rend un booléen pour ".$value);

	}

}
?>
