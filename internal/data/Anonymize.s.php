<?php
namespace data;

/**
 * La règle de chaque colonne dans une copie anonymisée des sauvegardes de production.
 *
 * Une colonne d'un type que `AnonymizeLib::TYPES_DECLARED` désigne (texte, éditeur, json, e-mail,
 * url, adresse IP, binaire, position, adresse de page) porte ici une règle et sa raison, sous la
 * forme `[règle, raison]`, ou `[règle, raison, libellé]` pour les règles qui en prennent un
 * (`RULES_LABELLED`). Une règle `KEEP` peut prendre en troisième position les motifs que le contrôle
 * des colonnes gardées accepte d'y trouver (`RESIDUE_*`), et sa raison dit alors pourquoi ils n'y
 * nomment personne. Les autres colonnes se gardent, sauf celles qu'une règle nomme quand même :
 * une date de naissance est une date, et c'est pourtant une donnée personnelle.
 * `AnonymizeSentinel` refuse toute colonne sans règle et toute règle sans colonne.
 *
 * Un package fermé à la publication, comptabilité comprise, déclare ses règles et ses modules vidés
 * dans son `lib/Data.o.php` (`getAnonymizeRules()`, `getAnonymizeTruncate()`), sous la même forme :
 * la version publique ne peut pas nommer ses modules. Il y déclare aussi un module d'un package
 * ouvert que la version publique ne doit pas nommer, comme les journaux de `data` que déclarent
 * `pdp` et `admin`.
 * `AnonymizeLib::getRules()` et `getModulesTruncate()` rendent la fusion.
 *
 * La structure 7 reste en clair (décidé le 2026-09-27) : seules les règles `SECRET` et `FAKE_HASH`
 * s'appliquent à ses lignes. Les comptes des administrateurs de la production et des membres actifs
 * de la 7 aussi (`ADMIN_ROWS`). Une valeur `NULL` reste `NULL` sous toutes les règles, pour qu'un champ
 * vide le reste et qu'un écran ne montre pas une donnée qui n'existait pas.
 *
 * Une colonne `editor` écrite par une structure peut se garder (`KEEP`) quand elle ne dit rien d'une
 * personne : ses images s'y citent par leur hash, que le stockage sert en public, et c'est accepté
 * (décidé le 2026-10-28), le type `editor` étant public par construction. Chacune le redit dans sa
 * raison.
 *
 * La copie nocturne de la démonstration, publique, lit la même déclaration (`\structure\DemoLib`,
 * décidé le 2026-11-14) et n'y garde rien en clair, structure 7 comprise : une colonne sous une
 * règle autre que `KEEP` y part vide, sauf celles que la démonstration déclare montrer, et un module
 * vidé ici n'y est pas copié. Une colonne en `KEEP` part donc dans une base que tout le monde peut
 * lire : `KEEP` se pose en pensant aussi à ce lecteur-là.
 */
class AnonymizeSetting extends \Settings {

	/** Ne dit rien d'une personne ni d'une structure : référentiel, code, libellé de produit, réglage. */
	const KEEP = 'keep';

	/** Remplacée par `<libellé> <id>`, pour qu'un écran qui l'affiche reste lisible. */
	const FAKE = 'fake';

	/**
	 * Remplacée par `<libellé>-<id>` : une adresse de page ou un sous-domaine doit rester unique et
	 * ne porte pas d'espace.
	 */
	const FAKE_SLUG = 'fakeSlug';

	/** Remplacée par `<table><id>@example.invalid`, domaine réservé où aucun envoi n'aboutit. */
	const FAKE_EMAIL = 'fakeEmail';

	/** Remplacée par un numéro de mobile fictif dérivé de l'id. */
	const FAKE_PHONE = 'fakePhone';

	/** Vidée : `NULL` si la colonne l'accepte, sinon la valeur vide de son type. */
	const CLEAR = 'clear';

	/** Vidée partout, structure 7 comprise : un jeton, une clé, un mot de passe, une session. */
	const SECRET = 'secret';

	/**
	 * Un numéro ou un libellé de compte : les chiffres de tête restent, la suite est remplacée par une
	 * empreinte salée de la valeur d'origine.
	 *
	 * Une structure nomme ses comptes auxiliaires d'après ses tiers (« 401 » suivi du nom du
	 * fournisseur). L'empreinte est la même pour une même valeur dans toutes les tables et les deux
	 * familles de bases d'un export : les écritures, les tiers, les inventaires et les ventes se
	 * rejoignent encore, et les index uniques sur `accountLabel` tiennent. Un numéro fait de chiffres
	 * seuls ne nomme personne et sort inchangé. Le sel est tiré à chaque export et n'est écrit nulle
	 * part, sans quoi un nom court se retrouverait en essayant tous les noms.
	 *
	 * L'empreinte garde la longueur de la valeur d'origine : les numéros de compte des tiers et les
	 * comptes proposés sur les lignes de facture tiennent en 8 caractères. Elle reste unique dans la
	 * structure, faute de quoi l'index unique des numéros de tiers refuse la copie ; une collision
	 * arrête l'export plutôt que de fusionner deux comptes.
	 */
	const ACCOUNT = 'account';

	/**
	 * Gardée si elle figure au plan comptable de référence, sans égard à la casse comme la collation
	 * de la colonne, remplacée par `<libellé> <id>` sinon : le libellé d'un compte que la structure a
	 * créé peut nommer une personne (« prélèvement privé » suivi d'un prénom). La colonne qui fait
	 * foi est déclarée par le package fermé qui la porte (`getAnonymizeReference()`), lue dans la
	 * base commune de l'export avant toute réécriture.
	 */
	const REFERENCE = 'reference';

	/**
	 * Le hash d'un fichier du stockage : les 19 premiers caractères sont remplacés par une empreinte
	 * salée de leur valeur, le 20e (la lettre de l'extension) et la suite (couleur et version d'une
	 * vignette) restent.
	 *
	 * Le stockage sert les fichiers publics à qui connaît leur hash, et la copie ne doit pas ouvrir
	 * cet accès : les fichiers eux-mêmes ne partent pas. L'empreinte est celle de la même valeur dans
	 * `media\Media` et dans chaque colonne qui la cite, si bien que le lien entre les deux tient, que
	 * l'index unique `(type, hash)` de `media\Media` tient aussi, et que le nettoyage des médias de
	 * la dev ne les prend pas pour orphelins. Une collision arrête l'export. Le sel est celui
	 * d'`ACCOUNT`. La règle vaut pour toutes les lignes, 7 et administrateurs compris, comme `SECRET` :
	 * `media\Media` n'a pas de colonne `structure`, et la 7 n'y perd rien qu'elle puisse afficher.
	 *
	 * Le libellé est le type de média du fichier (`MediaSetting::$types`), qu'`AnonymizeSentinel`
	 * confronte à la déclaration des types ; `FAKE_HASH_ALL` pour `media\Media`, qui les porte tous.
	 */
	const FAKE_HASH = 'fakeHash';

	/** Le libellé de `FAKE_HASH` sur `media\Media.hash`. */
	const FAKE_HASH_ALL = '*';

	/**
	 * Les types de média qui ne se rangent dans aucune colonne d'un module, et la raison pour laquelle
	 * aucune règle `FAKE_HASH` ne les revendique.
	 */
	const MEDIA_WITHOUT_RULE = [
		'editor' => 'images d\'un texte riche, citées par leur hash dans le texte : une colonne `editor` se déclare comme un texte, et ses images restent servies (accepté le 2026-10-28)',
	];

	/**
	 * Les motifs que le contrôle des colonnes gardées cherche (`AnonymizeLib::RESIDUES`). Une règle
	 * `KEEP` qui en accepte un le nomme, colonne par colonne : une empreinte hexadécimale ou une liste
	 * d'identifiants bancaires porte des suites de chiffres qui ressemblent à un téléphone ou à un
	 * SIRET sans en être un (décidé le 2026-10-28).
	 */
	const RESIDUE_EMAIL = 'e-mail';
	const RESIDUE_PHONE = 'téléphone';
	const RESIDUE_IBAN = 'IBAN';
	const RESIDUE_SIRET = 'SIRET';

	/** Les règles qui prennent un libellé en troisième position. */
	const RULES_LABELLED = [self::FAKE, self::FAKE_SLUG, self::REFERENCE, self::FAKE_HASH];

	/**
	 * Les lignes dont l'adresse fictive est celle d'une ligne d'un autre module : par module, la
	 * propriété qui la désigne et ce module. L'identifiant de connexion d'un utilisateur et son
	 * adresse doivent rester la même adresse, faute de quoi la connexion de la copie ne retrouve plus
	 * personne.
	 */
	const FAKE_EMAIL_OF = [
		'user\\UserAuth' => ['user', 'user\\User'],
	];

	/** Le module part en entier. */
	const TRUNCATE_ALL = 'all';

	/**
	 * Le module part sauf les lignes de la 7. Il faut pouvoir les borner : le module porte une
	 * colonne `structure`, ou vit dans une base `structure_<id>`.
	 */
	const TRUNCATE_EXCEPT_7 = 'except7';

	/**
	 * Les modules dont les lignes partent, sous la forme `[portée, raison]`, ou
	 * `[portée, raison, types de média]` quand leurs lignes sont les seules à citer les fichiers d'un
	 * type de média sans colonne désignée. Leurs colonnes ne se déclarent pas.
	 *
	 * La portée se déclare module par module et ne se déduit pas de la présence d'une colonne
	 * `structure` : un journal d'échanges avec un tiers porte des jetons et des factures d'autres
	 * structures jusque dans les lignes de la 7, et il part en entier.
	 */
	const MODULES_TRUNCATE = [
		'aggregate\\Harvesting' => [self::TRUNCATE_ALL, 'récoltes de chaque ferme par espèce et par jour, avec son département, refaites chaque nuit'],
		'aggregate\\Planting' => [self::TRUNCATE_ALL, 'plantations de chaque ferme par espèce et par jour, avec son département, refaites chaque nuit'],
		'api\\AccessToken' => [self::TRUNCATE_ALL, 'jetons d\'accès à l\'API'],
		'api\\AuthCode' => [self::TRUNCATE_ALL, 'codes d\'autorisation OAuth'],
		'api\\ClientRequest' => [self::TRUNCATE_ALL, 'demandes d\'accès à l\'API, demandeurs et adresses compris'],
		'api\\ClientRequestMessage' => [self::TRUNCATE_ALL, 'échanges entre les demandeurs et l\'équipe sur les demandes d\'accès à l\'API'],
		'api\\ClientRequestScope' => [self::TRUNCATE_ALL, 'droits demandés et leurs raisons, avec les demandes d\'accès à l\'API'],
		'api\\Log' => [self::TRUNCATE_ALL, 'journal des appels à l\'API, en-têtes et réponses compris'],
		'api\\RateLimitUser' => [self::TRUNCATE_ALL, 'appels à l\'API de chaque personne par seconde, qui datent son activité'],
		'api\\RefreshToken' => [self::TRUNCATE_ALL, 'jetons de renouvellement de l\'API'],
		'api\\Webhook' => [self::TRUNCATE_ALL, 'abonnements aux webhooks de l\'API, avec l\'adresse du serveur de l\'intégrateur et le secret de signature'],
		'api\\WebhookDelivery' => [self::TRUNCATE_ALL, 'envois des webhooks de l\'API, sans objet une fois les abonnements partis'],
		'api\\WebhookEvent' => [self::TRUNCATE_ALL, 'événements des webhooks de l\'API, sans objet une fois les abonnements partis'],
		'dev\\Error' => [self::TRUNCATE_ALL, 'erreurs de production, avec les paramètres des requêtes'],
		'dev\\ErrorParameter' => [self::TRUNCATE_ALL, 'paramètres des requêtes en erreur'],
		'dev\\ErrorTrace' => [self::TRUNCATE_ALL, 'arguments des appels en erreur'],
		'dev\\Query' => [self::TRUNCATE_ALL, 'journal des réponses de la dev, adresses et utilisateurs compris'],
		'dev\\QueryStatement' => [self::TRUNCATE_ALL, 'requêtes en double ou lentes de chaque réponse du journal'],
		'learning\\Diagnostic' => [self::TRUNCATE_ALL, 'diagnostics de positionnement, qui disent la situation et les acquis d\'une personne, avec ses réponses libres et son téléphone'],
		'notification\\Notification' => [self::TRUNCATE_EXCEPT_7, 'notifications, qui citent les clients par leur nom'],
		'map\\DecorUpload' => [self::TRUNCATE_ALL, 'modèles 3D téléversés à la place d\'un bâtiment composé, et leur modération'],
		'map\\Relief' => [self::TRUNCATE_ALL, 'altitudes autour des zones, dont les tuiles situent la structure'],
		'migration\\History' => [self::TRUNCATE_ALL, 'migrations constatées ou déclarées sur la production, avec le compte qui a tapé chaque déclaration, que seul le serveur qui les a écrites relit'],
		'portability\\Request' => [self::TRUNCATE_ALL, 'demandes d\'archive des propriétaires, dont les fichiers ne suivent pas la copie'],
		'queue\\Task' => [self::TRUNCATE_ALL, 'tâches en attente, dont la charge cite les éléments traités'],
		'reference\\MapDecorUpload' => [self::TRUNCATE_ALL, 'file de modération des modèles 3D téléversés, qui cite des envois vidés avec le plan'],
		'security\\AccessEvent' => [self::TRUNCATE_ALL, 'journal des accès, adresses IP comprises'],
		'security\\Refusal' => [self::TRUNCATE_ALL, 'refus d\'accès des comptes connectés, par structure et par heure'],
		'session\\Session' => [self::TRUNCATE_ALL, 'sessions ouvertes'],
		'storage\\Buffer' => [self::TRUNCATE_ALL, 'fichiers en transit'],
		'user\\AdminLog' => [self::TRUNCATE_ALL, 'journal des actions d\'administration, adresses IP comprises'],
		'user\\Ban' => [self::TRUNCATE_ALL, 'adresses IP bannies'],
		'user\\Challenge' => [self::TRUNCATE_ALL, 'codes de connexion envoyés par e-mail'],
		'user\\Log' => [self::TRUNCATE_ALL, 'journal des connexions, adresses IP comprises'],
		'user\\LoginAttempt' => [self::TRUNCATE_ALL, 'tentatives de connexion, identifiants et adresses IP compris'],
		'user\\LoginLink' => [self::TRUNCATE_ALL, 'liens de connexion envoyés par e-mail, adresses IP comprises'],
		'user\\MailCode' => [self::TRUNCATE_ALL, 'codes envoyés par e-mail pour un geste sensible, hachés et liés à un compte'],
		'user\\UserAuto' => [self::TRUNCATE_ALL, 'clés de reconnexion automatique, adresses IP comprises'],
		'user\\UserAvatarRequest' => [self::TRUNCATE_ALL, 'photos de visage envoyées pour faire un avatar, et leur suite'],
		'user\\UserAvatarUpload' => [self::TRUNCATE_ALL, 'modèles 3D téléversés à la place d\'un avatar composé'],
		'util\\Cache' => [self::TRUNCATE_ALL, 'cache, qui recopie des données de toutes les tables'],
		'website\\Contact' => [self::TRUNCATE_EXCEPT_7, 'messages reçus par les sites des structures'],
	];

	/**
	 * Les lignes des administrateurs de la production (`\user\UserSetting::$admin`) restent en
	 * clair, comme la structure 7, pour que chaque membre de l'équipe retrouve son compte (décidé le
	 * 2026-09-27). Les comptes des membres de la 7 qui en font encore partie aussi, qui en sont
	 * l'équipe ; un ancien membre est anonymisé (décidé le 2026-10-28). Les secrets de tous ces comptes
	 * partent, empreinte du mot de passe comprise (décidé le 2026-10-28) : une empreinte de la
	 * production ne sort pas de la production, et le mot de passe de la copie se pose à l'import. Par
	 * module, la propriété qui rattache une ligne à l'utilisateur, et la raison.
	 *
	 * La liste se lit dans la configuration de la machine qui exporte (`secret.c.php`, hors git) :
	 * elle doit être celle de la production, et le manifeste de l'export nomme les comptes gardés.
	 */
	const ADMIN_ROWS = [
		'user\\User' => ['id', 'identité et adresse de connexion du membre de l\'équipe'],
		'user\\UserAuth' => ['user', 'identifiant et mot de passe du membre de l\'équipe'],
	];

	/**
	 * La règle de chaque colonne, par module puis par propriété.
	 */
	const RULES = [
		'aggregate\\Calendar' => [
			'harvestWeeks' => [self::KEEP, 'table agrégée anonyme par construction (AnonymitySentinel)'],
			'weeks' => [self::KEEP, 'table agrégée anonyme par construction (AnonymitySentinel)'],
		],
		'aggregate\\Cultivation' => [
			'harvestWeeks' => [self::KEEP, 'table agrégée anonyme par construction (AnonymitySentinel)'],
		],
		'aggregate\\CultivationVariety' => [
			'name' => [self::KEEP, 'nom de variété du référentiel partagé'],
		],
		'aggregate\\VarietyRating' => [
			'criteria' => [self::KEEP, 'notes par critère d\'une variété, recopiées de plant\\VarietyRating, gardées comme la note globale de plant\\Variety'],
		],
		'aggregate\\VegetableHours' => [
			'fqn' => [self::KEEP, 'code du référentiel'],
		],
		'aggregate\\VegetableSpecies' => [
			'months' => [self::KEEP, 'mois de culture agrégés'],
		],
		'api\\Client' => [
			'clientId' => [self::KEEP, 'identifiant public du client OAuth'],
			'name' => [self::KEEP, 'nom de l\'application cliente'],
			'secret' => [self::SECRET, 'secret du client OAuth'],
			'redirectUris' => [self::KEEP, 'adresses de retour de l\'application'],
		],
		'api\\Scope' => [
			'name' => [self::KEEP, 'nom de portée du référentiel de l\'API'],
		],
		'block\\Block' => [
			'owner' => [self::KEEP, 'usage du bloc, contenu éditorial de la formation'],
			'type' => [self::KEEP, 'type de bloc'],
			'variant' => [self::KEEP, 'variante de bloc'],
			'title' => [self::KEEP, 'contenu éditorial de la formation, écrit par OTF'],
			'content' => [self::KEEP, 'contenu éditorial de la formation, écrit par OTF'],
			'media' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'block-item'],
			'url' => [self::KEEP, 'adresse publique d\'une vidéo ou d\'un bouton, contenu éditorial de la formation'],
			'settings' => [self::KEEP, 'grille d\'un tableau, surtitre d\'une section ou étiquettes, contenu éditorial de la formation'],
			'anchor' => [self::KEEP, 'ancre d\'une section, visée par un lien public vers la leçon, contenu éditorial de la formation'],
		],
		'communication\\DiscordAccess' => [
			'discordId' => [self::CLEAR, 'identifiant d\'une personne sur Discord'],
			'refreshToken' => [self::SECRET, 'jeton Discord'],
		],
		'communication\\DiscordInvitation' => [
			'key' => [self::SECRET, 'clé d\'invitation'],
		],
		'communication\\Note' => [
			'title' => [self::KEEP, 'note éditoriale écrite par OTF'],
			'content' => [self::KEEP, 'note éditoriale écrite par OTF'],
			'buttonLabel' => [self::KEEP, 'note éditoriale écrite par OTF'],
			'buttonPath' => [self::KEEP, 'chemin dans le produit'],
			'structureTypes' => [self::KEEP, 'ciblage de la note'],
			'features' => [self::KEEP, 'ciblage de la note'],
		],
		'communication\\WebinaireSubscription' => [
			'firstName' => [self::FAKE, 'prénom d\'un inscrit', 'Prénom'],
			'lastName' => [self::FAKE, 'nom d\'un inscrit', 'Nom'],
			'email' => [self::FAKE_EMAIL, 'adresse d\'un inscrit'],
		],
		'dashboard\\Preference' => [
			'name' => [self::KEEP, 'nom d\'une pièce de l\'accueil, pris dans l\'inventaire des packages (Preference::properties()) : un code du logiciel, qui ne dit rien du membre qui l\'a réglée'],
			'column' => [self::KEEP, 'colonne où le membre range une pièce, un code du logiciel'],
			'view' => [self::KEEP, 'vue choisie dans le menu du titre d\'un bloc, prise dans les views de sa déclaration : un code du logiciel'],
		],
		'dashboard\\PreferenceColumn' => [
			'column' => [self::KEEP, 'colonne de l\'accueil, un code du logiciel'],
			'title' => [self::CLEAR, 'nom libre donné par le membre à une colonne'],
		],
		'gallery\\Photo' => [
			'hash' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'gallery'],
			'title' => [self::CLEAR, 'légende libre'],
		],
		'learning\\Attachment' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'hash' => [self::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'learning-attachment'],
		],
		'learning\\Chapter' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'summary' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'token' => [self::SECRET, 'jeton du lien qui ouvre le module à qui le reçoit, sans compte'],
		],
		'learning\\Choice' => [
			'label' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'image' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'learning-quiz'],
		],
		'learning\\Course' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'summary' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'description' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'audience' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'prerequisites' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'objectives' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'access' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'accessibility' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'recognition' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'preparation' => [self::CLEAR, 'écrite par le réseau pour ses inscrits, hors de la fiche, et elle peut citer une adresse porteuse'],
			'externalUrl' => [self::KEEP, 'page publique de la formation sur le site de l\'organisme'],
			'catalogReason' => [self::KEEP, 'motif d\'une décision sur le catalogue public, écrit par l\'équipe OTF'],
			'fundingNote' => [self::KEEP, 'conditions de financement d\'une formation, publiées par le réseau'],
			'vignette' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'learning-course'],
		],
		'learning\\Date' => [
			'place' => [self::KEEP, 'lieu de session de formation publié par OTF'],
			'link' => [self::KEEP, 'lien de session de formation publié par OTF'],
			'sharedFolderUrl' => [self::CLEAR, 'adresse porteuse : elle ouvre ses documents à qui la détient, et le réseau ne la publie pas'],
			'externalUrl' => [self::KEEP, 'page publique de la date sur le site de l\'organisme'],
			'fundingNote' => [self::KEEP, 'conditions de financement d\'une date, publiées par le réseau'],
			'surveyIntro' => [self::KEEP, 'texte d\'introduction du questionnaire de satisfaction, écrit par le réseau pour chaque stagiaire et copié à l\'envoi'],
			'replayUrl' => [self::CLEAR, 'adresse porteuse du replay : elle ouvre l\'enregistrement de la séance à qui la détient, et le réseau ne la publie pas'],
			'certificateHash' => [self::FAKE_HASH, 'hash du PDF privé des certificats VIVEA, remplacé par la même empreinte salée que sa ligne de media\\Media', 'learning-date-certificate'],
			'certificateName' => [self::CLEAR, 'nom du fichier des certificats, qui peut nommer une personne'],
		],
		'learning\\DateSequence' => [
			'place' => [self::KEEP, 'lieu d\'une séance de formation, publié par le réseau comme celui de sa date'],
		],
		'learning\\DateSheet' => [
			'name' => [self::CLEAR, 'nom du fichier d\'une feuille signée, qui peut nommer une personne'],
			'hash' => [self::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'learning-date-sheet'],
		],
		'learning\\DateCertificate' => [
			'name' => [self::FAKE, 'nom du stagiaire lu sur son certificat VIVEA', 'Nom'],
			'hash' => [self::FAKE_HASH, 'hash du certificat privé d\'un stagiaire, remplacé par la même empreinte salée que sa ligne de media\\Media', 'learning-date-certificate'],
		],
		'learning\\DateEnrollment' => [
			'structureName' => [self::FAKE, 'nom de la structure saisi sur la page publique', 'Structure'],
			'firstName' => [self::FAKE, 'prénom saisi sur la page publique', 'Prénom'],
			'lastName' => [self::FAKE, 'nom saisi sur la page publique', 'Nom'],
			'email' => [self::FAKE_EMAIL, 'adresse saisie sur la page publique'],
			'phone' => [self::FAKE_PHONE, 'téléphone donné au réseau à l\'inscription'],
			'birthDate' => [self::CLEAR, 'date de naissance d\'une personne'],
			'vivea' => [self::CLEAR, 'statut de financement déclaré par une personne'],
			'viveaUnsure' => [self::KEEP, 'une case sans identité, sur une ligne dont le statut est effacé, et que le schéma veut non nulle'],
			'viveaAlready' => [self::CLEAR, 'réponse d\'une personne sur ses formations VIVEA passées'],
			'viveaChanged' => [self::CLEAR, 'réponse d\'une personne sur un changement de nom ou de statut'],
			'viveaBlock' => [self::CLEAR, 'motif de blocage du financement d\'une personne'],
			'viveaCapped' => [self::KEEP, 'une case sans identité, sur une ligne dont l\'identité est effacée, et que le schéma veut non nulle'],
			'viveaAttestationMailedAt' => [self::CLEAR, 'demande d\'attestation MSA faite à une personne'],
			'price' => [self::CLEAR, 'montant dû par une personne, qui dit son statut de financement'],
			'priceCustom' => [self::KEEP, 'une case sans identité, que le schéma veut non nulle'],
			'paidAt' => [self::CLEAR, 'paiement reçu d\'une personne'],
			'paymentMailedAt' => [self::CLEAR, 'lien de paiement envoyé à une personne'],
			'sex' => [self::CLEAR, 'sexe d\'une personne, aucune valeur à fabriquer'],
			'deliveryStreet1' => [self::CLEAR, 'adresse'],
			'deliveryStreet2' => [self::CLEAR, 'adresse'],
			'deliveryPostcode' => [self::CLEAR, 'adresse'],
			'deliveryCity' => [self::CLEAR, 'adresse'],
			'token' => [self::SECRET, 'jeton qui ouvre l\'inscription depuis l\'e-mail, pour la relire et l\'annuler'],
			'diagnostic' => [self::CLEAR, 'diagnostic de positionnement d\'une personne, dont la table part avec la copie'],
		],
		'learning\\Enrollment' => [
			'phone' => [self::FAKE_PHONE, 'téléphone donné au réseau à l\'inscription'],
			'birthDate' => [self::CLEAR, 'date de naissance d\'une personne'],
			'vivea' => [self::CLEAR, 'statut de financement déclaré par une personne'],
			'sex' => [self::CLEAR, 'sexe d\'une personne, aucune valeur à fabriquer'],
			'deliveryStreet1' => [self::CLEAR, 'adresse'],
			'deliveryStreet2' => [self::CLEAR, 'adresse'],
			'deliveryPostcode' => [self::CLEAR, 'adresse'],
			'deliveryCity' => [self::CLEAR, 'adresse'],
		],
		'learning\\EnrollmentAnswer' => [
			'label' => [self::KEEP, 'libellé d\'une question écrit par le réseau, posé à chaque stagiaire'],
			'value' => [self::CLEAR, 'réponse libre, qui peut nommer une personne ou dire une situation ; vidée en chaîne vide, que l\'écran lit comme une case vide quel que soit le type'],
		],
		'learning\\EnrollmentChoice' => [
			'label' => [self::KEEP, 'choix d\'une question écrit par le réseau, posé à chaque stagiaire'],
		],
		'learning\\EnrollmentQuestion' => [
			'label' => [self::KEEP, 'question écrite par le réseau, posée à chaque stagiaire'],
			'scaleLow' => [self::KEEP, 'bout d\'une échelle écrit par le réseau, posé à chaque stagiaire'],
			'scaleHigh' => [self::KEEP, 'bout d\'une échelle écrit par le réseau, posé à chaque stagiaire'],
		],
		'learning\\Faq' => [
			'question' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle'],
			'answer' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'symptoms' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'steps' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'notes' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'demoPage' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle'],
			'demoPath' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle'],
			'keywords' => [self::KEEP, 'contenu de FAQ écrit par la structure pour être publié, sans donnée personnelle'],
			'discordUrl' => [self::KEEP, 'adresse d\'une discussion publique, publiée avec la question'],
		],
		'learning\\Lesson' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'objective' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'deliverable' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'feature' => [self::KEEP, 'clé d\'une fonctionnalité déclarée dans le code, sans donnée personnelle'],
		],
		'learning\\Level' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
		],
		'learning\\Objective' => [
			'label' => [self::KEEP, 'contenu de formation écrit par OTF, comme le texte des objectifs qu\'il remplace'],
		],
		'learning\\ObjectiveAnswer' => [
			'label' => [self::KEEP, 'libellé d\'un objectif écrit par le réseau, copié au jour de la réponse ; le niveau, un entier de 1 à 4, ne nomme personne sans l\'inscription'],
		],
		'learning\\Phase' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'summary' => [self::KEEP, 'contenu de formation écrit par OTF'],
		],
		'learning\\Question' => [
			'statement' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'image' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'learning-quiz'],
			'explanation' => [self::KEEP, 'contenu de formation écrit par OTF'],
		],
		'learning\\Requirement' => [
			'label' => [self::KEEP, 'contenu de formation écrit par OTF'],
		],
		'learning\\Review' => [
			'text' => [self::CLEAR, 'avis d\'un stagiaire, qui peut nommer une personne'],
			'reportReason' => [self::CLEAR, 'motif de signalement d\'un avis, qui peut nommer son auteur'],
			'hideReason' => [self::CLEAR, 'motif de masquage d\'un avis, adressé à son auteur'],
			'answer' => [self::CLEAR, 'réponse d\'un réseau à un avis, qui peut nommer son auteur'],
		],
		'learning\\Staff' => [
			'role' => [self::KEEP, 'rôle d\'un formateur dans une formation, présenté publiquement sur sa fiche'],
		],
		'learning\\Subtheme' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
		],
		'learning\\Supervisor' => [
			'name' => [self::KEEP, 'formateur présenté publiquement par OTF'],
			'role' => [self::KEEP, 'formateur présenté publiquement par OTF'],
			'description' => [self::KEEP, 'formateur présenté publiquement par OTF'],
			'email' => [self::FAKE_EMAIL, 'adresse personnelle d\'un formateur, publiée sur la fiche quand il est contact'],
		],
		'learning\\SurveyAnswer' => [
			'value' => [self::CLEAR, 'réponse libre au questionnaire, qui peut nommer une personne ou dire une situation, comme une réponse à l\'inscription'],
			'other' => [self::CLEAR, 'précision libre d\'un choix « Autre », qui peut nommer une personne'],
		],
		'learning\\SurveyQuestion' => [
			'label' => [self::KEEP, 'question écrite par le réseau, copiée à l\'envoi du questionnaire'],
			'choices' => [self::KEEP, 'choix d\'une question écrits par le réseau, copiés à l\'envoi du questionnaire'],
			'scaleLow' => [self::KEEP, 'bout d\'une échelle écrit par le réseau, copié à l\'envoi du questionnaire'],
			'scaleHigh' => [self::KEEP, 'bout d\'une échelle écrit par le réseau, copié à l\'envoi du questionnaire'],
		],
		'learning\\Theme' => [
			'name' => [self::KEEP, 'contenu de formation écrit par OTF'],
			'icon' => [self::KEEP, 'nom d\'icône'],
		],
		'map\\Bed' => [
			'name' => [self::KEEP, 'nom de planche'],
		],
		'map\\Configuration' => [
			'rotationExclude' => [self::KEEP, 'identifiants d\'espèces'],
			'seriesImportIgnored' => [self::KEEP, 'années de saison'],
			'sceneToken' => [self::SECRET, 'jeton qui ouvre la page publique de la scène'],
		],
		'map\\Decor' => [
			'kit' => [self::KEEP, 'clé du catalogue de décor'],
			'coordinates' => [self::CLEAR, 'position GPS, qui situe la structure'],
			'trace' => [self::CLEAR, 'points GPS d\'un tracé, qui situent la structure'],
		],
		'map\\DecorBuilding' => [
			'name' => [self::FAKE, 'nom saisi du bâtiment, qui peut nommer une personne (« Maison de Anatole »)', 'Bâtiment'],
			'settings' => [self::KEEP, 'choix du catalogue de bâtiments (choices.json), sans texte libre'],
			'upload' => [self::CLEAR, 'modèle téléversé montré, dont la table est vidée : le bâtiment revient à sa composition'],
		],
		'map\\DecorLayer' => [
			'name' => [self::KEEP, 'nom de calque'],
		],
		'map\\DecorObject' => [
			'name' => [self::FAKE, 'nom saisi de l\'élément importé, qui peut nommer une personne (« Mare de Anatole »)', 'Objet'],
		],
		'map\\Draw' => [
			'corner' => [self::CLEAR, 'position GPS, qui situe la structure'],
		],
		'map\\Plot' => [
			'name' => [self::KEEP, 'nom de parcelle'],
			'coordinates' => [self::CLEAR, 'position GPS, qui situe la structure'],
		],
		'map\\Zone' => [
			'name' => [self::KEEP, 'nom d\'îlot'],
			'coordinates' => [self::CLEAR, 'position GPS, qui situe la structure'],
		],
		'media\\Media' => [
			'hash' => [self::FAKE_HASH, 'hash de chaque fichier du stockage, tous types confondus : l\'empreinte salée coupe l\'accès à ceux que le stockage sert en public, et chaque colonne qui cite le fichier reçoit la même', self::FAKE_HASH_ALL],
		],
		'network\\Person' => [
			'firstName' => [self::FAKE, 'prénom saisi par un réseau', 'Prénom'],
			'lastName' => [self::FAKE, 'nom saisi par un réseau', 'Nom'],
			'email' => [self::FAKE_EMAIL, 'adresse d\'une personne d\'un réseau'],
		],
		'network\\Producer' => [
			'name' => [self::FAKE, 'nom d\'une ferme saisi par un réseau, qui peut nommer une personne', 'Ferme'],
			'postcode' => [self::CLEAR, 'adresse'],
		],
		'note\\Note' => [
			'title' => [self::FAKE, 'titre libre d\'une note de structure, qui peut nommer un salarié ou un client', 'Note'],
			'content' => [self::CLEAR, 'texte libre d\'une note, qui porte des prénoms et des téléphones comme les commentaires de série'],
		],
		'note\\Notebook' => [
			'name' => [self::FAKE, 'nom de carnet choisi par la structure, qui peut nommer une personne ou un client', 'Carnet'],
		],
		'note\\Target' => [
			'targetType' => [self::KEEP, 'code du type d\'objet rattaché'],
		],
		'planning\\Due' => [
			'source' => [self::KEEP, 'nom de package'],
			'type' => [self::KEEP, 'type écrit par OTF'],
		],
		'planning\\Reminder' => [
			'text' => [self::CLEAR, 'texte libre du pense-bête, qui porte des téléphones et des prénoms comme les interventions « 📌 » qu\'il remplace'],
		],
		'plant\\Plant' => [
			'name' => [self::KEEP, 'nom d\'espèce'],
			'fqn' => [self::KEEP, 'code du référentiel'],
			'aliases' => [self::KEEP, 'noms d\'espèce'],
			'tagsAccepted' => [self::KEEP, 'étiquettes'],
			'vignette' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'plant-vignette'],
			'criteria' => [self::KEEP, 'critères de variété'],
		],
		'plant\\Size' => [
			'name' => [self::KEEP, 'calibre'],
			'comment' => [self::KEEP, 'description de calibre ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
		],
		'plant\\Variety' => [
			'fqn' => [self::KEEP, 'code formé sur le nom de la variété'],
			'name' => [self::KEEP, 'nom de variété'],
			'tags' => [self::KEEP, 'étiquettes'],
			'ratingComment' => [self::KEEP, 'appréciation d\'une variété'],
		],
		'product\\Category' => [
			'name' => [self::KEEP, 'catégorie de produit'],
			'icon' => [self::KEEP, 'nom d\'icône'],
		],
		'product\\Configuration' => [
			'stockNotes' => [self::CLEAR, 'texte libre'],
		],
		'product\\Product' => [
			'name' => [self::KEEP, 'nom de produit'],
			'additional' => [self::CLEAR, 'complément écrit par la structure, qui peut la nommer'],
			'description' => [self::CLEAR, 'description écrite par la structure, qui peut la nommer'],
			'vignette' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'product-vignette'],
			'reference' => [self::KEEP, 'référence de produit'],
			'variety' => [self::KEEP, 'variété'],
			'packaging' => [self::KEEP, 'conditionnement'],
			'allergens' => [self::KEEP, 'allergènes'],
			'ingredients' => [self::KEEP, 'ingrédients'],
			'origin' => [self::KEEP, 'origine'],
			'privatePriceSteps' => [self::KEEP, 'paliers de prix'],
			'proPriceSteps' => [self::KEEP, 'paliers de prix'],
			'privateAccountNumber' => [self::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			'proAccountNumber' => [self::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
		],
		'product\\Stock' => [
			'comment' => [self::CLEAR, 'texte libre'],
		],
		'product\\Unit' => [
			'fqn' => [self::KEEP, 'code d\'unité, 20 valeurs distinctes sur les unités des structures'],
			'singular' => [self::KEEP, 'nom d\'unité'],
			'plural' => [self::KEEP, 'nom d\'unité'],
			'short' => [self::KEEP, 'nom d\'unité'],
		],
		'reference\\PlantCriterion' => [
			'name' => [self::KEEP, 'référentiel'],
		],
		'reference\\PlantFamily' => [
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
			'name' => [self::KEEP, 'référentiel'],
		],
		'reference\\PlantPathogen' => [
			'code' => [self::KEEP, 'code de résistance des catalogues de semences'],
			'name' => [self::KEEP, 'nom d\'organisme écrit par OTF'],
		],
		'reference\\PlantTag' => [
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
			'name' => [self::KEEP, 'référentiel'],
		],
		'reference\\Plant' => [
			'name' => [self::KEEP, 'référentiel'],
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
			'aliases' => [self::KEEP, 'référentiel'],
			'tagsAccepted' => [self::KEEP, 'référentiel'],
			'criteria' => [self::KEEP, 'classement communautaire, sans personne'],
		],
		'reference\\PlantVariety' => [
			'name' => [self::KEEP, 'référentiel'],
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
			'tags' => [self::KEEP, 'étiquettes'],
		],
		'reference\\PlantVarietyName' => [
			'name' => [self::KEEP, 'référentiel'],
			'searchKey' => [self::KEEP, 'référentiel'],
			'sortKey' => [self::KEEP, 'référentiel'],
		],
		'reference\\WebsiteDesign' => [
			'fqn' => [self::KEEP, 'code de thème écrit par OTF'],
			'name' => [self::KEEP, 'gabarit de site'],
		],
		'reference\\WebsiteDomain' => [
			'internalDomain' => [self::FAKE_SLUG, 'sous-domaine, formé sur le nom de la structure', 'site'],
			'domain' => [self::CLEAR, 'domaine de la structure'],
		],
		'reference\\WebsiteTemplate' => [
			'fqn' => [self::KEEP, 'code de gabarit écrit par OTF'],
			'name' => [self::KEEP, 'gabarit écrit par OTF'],
			'description' => [self::KEEP, 'gabarit écrit par OTF'],
			'defaultUrl' => [self::KEEP, 'gabarit écrit par OTF'],
			'defaultLabel' => [self::KEEP, 'gabarit écrit par OTF'],
			'defaultTitle' => [self::KEEP, 'gabarit écrit par OTF'],
			'defaultDescription' => [self::KEEP, 'gabarit écrit par OTF'],
			'defaultContent' => [self::KEEP, 'gabarit écrit par OTF'],
		],
		'reference\\Phyto' => [
			'amm' => [self::KEEP, 'numéro d\'autorisation du catalogue E-Phy de l\'ANSES'],
			'name' => [self::KEEP, 'nom commercial du catalogue E-Phy'],
			'otherNames' => [self::KEEP, 'noms commerciaux du catalogue E-Phy'],
			'functions' => [self::KEEP, 'fonctions du catalogue E-Phy'],
			'formulation' => [self::KEEP, 'formulation du catalogue E-Phy'],
			'substances' => [self::KEEP, 'substances actives du catalogue E-Phy'],
			'reentryCondition' => [self::KEEP, 'condition d\'emploi du catalogue E-Phy'],
		],
		'reference\\PhytoUsage' => [
			'crop' => [self::KEEP, 'culture du catalogue E-Phy'],
			'treatment' => [self::KEEP, 'type de traitement du catalogue E-Phy'],
			'target' => [self::KEEP, 'cible du catalogue E-Phy'],
			'doseUnit' => [self::KEEP, 'unité de dose du catalogue E-Phy'],
			'plants' => [self::KEEP, 'identifiants des espèces du référentiel partagé'],
		],
		'reference\\WorkAction' => [
			'name' => [self::KEEP, 'référentiel'],
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
			'short' => [self::KEEP, 'abréviation'],
			'categories' => [self::KEEP, 'identifiants de catégories du référentiel'],
		],
		'reference\\WorkCategory' => [
			'name' => [self::KEEP, 'référentiel'],
			'fqn' => [self::KEEP, 'code de référentiel écrit par OTF'],
		],
		'reference\\ToolboxFertilizationMaterial' => [
			'name' => [self::KEEP, 'matière du référentiel de fertilisation écrit par OTF'],
		],
		'reference\\ToolboxFertilizationSource' => [
			'name' => [self::KEEP, 'libellé d\'un document publié, cité par le référentiel de fertilisation écrit par OTF'],
			'url' => [self::KEEP, 'adresse d\'un document publié, cité par le référentiel de fertilisation écrit par OTF'],
		],
		'reference\\ToolboxFertilizationYield' => [
			'name' => [self::KEEP, 'rendement de référence du référentiel de fertilisation écrit par OTF'],
		],
		'sequence\\Flow' => [
			'methods' => [self::KEEP, 'identifiants de méthodes'],
			'tools' => [self::KEEP, 'identifiants d\'outils'],
			'description' => [self::CLEAR, 'texte libre, recopié dans les interventions de la série'],
			'fertilizer' => [self::KEEP, 'fertilisation'],
			'products' => [self::KEEP, 'identifiants de produits de traitement et d\'intrants, avec leur dose'],
		],
		'sequence\\Sequence' => [
			'name' => [self::KEEP, 'itinéraire de culture'],
			'description' => [self::CLEAR, 'texte de l\'itinéraire écrit par la structure, où elle laisse ses coordonnées'],
			'comment' => [self::KEEP, 'itinéraire de culture ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
		],
		'series\\Comment' => [
			'text' => [self::CLEAR, 'note libre, qui peut nommer un salarié'],
		],
		'series\\Cultivation' => [
			'harvestedByUnit' => [self::KEEP, 'quantités récoltées, dont les décimales passent pour un SIRET', [self::RESIDUE_SIRET]],
			'harvestMonths' => [self::KEEP, 'calendrier de récolte'],
			'harvestWeeks' => [self::KEEP, 'calendrier de récolte'],
			'harvestMonthsExpected' => [self::KEEP, 'calendrier de récolte'],
			'harvestWeeksExpected' => [self::KEEP, 'calendrier de récolte'],
		],
		'series\\Repeat' => [
			'methods' => [self::KEEP, 'identifiants de méthodes'],
			'tools' => [self::KEEP, 'identifiants d\'outils'],
			'description' => [self::CLEAR, 'texte libre, recopié dans les interventions qu\'il répète'],
			'fertilizer' => [self::KEEP, 'fertilisation'],
			'products' => [self::KEEP, 'identifiants de produits de traitement et d\'intrants, avec leur dose'],
			'discrete' => [self::KEEP, 'réglage de répétition'],
		],
		'series\\Series' => [
			'name' => [self::KEEP, 'nom de série'],
			'comment' => [self::CLEAR, 'note libre, qui peut nommer un salarié'],
		],
		'series\\Task' => [
			'methods' => [self::KEEP, 'identifiants de méthodes'],
			'tools' => [self::KEEP, 'identifiants d\'outils'],
			'description' => [self::CLEAR, 'texte libre, qui porte des téléphones, des adresses et des prénoms de salariés'],
			'fertilizer' => [self::KEEP, 'fertilisation'],
			'products' => [self::KEEP, 'identifiants de produits de traitement et d\'intrants, avec leur dose'],
			'treatment' => [self::KEEP, 'dose et volume de bouillie'],
			'plannedUsers' => [self::KEEP, 'identifiants d\'utilisateurs'],
		],
		'structure\\BetaAmap' => [
			'amapName' => [self::FAKE, 'nom d\'une AMAP donné par le candidat, qui peut nommer une commune ou une personne', 'AMAP'],
			'tool' => [self::CLEAR, 'réponse libre du candidat'],
			'discordName' => [self::FAKE, 'pseudo Discord du candidat, qui le désigne sur le serveur', 'Discord'],
			'expectations' => [self::FAKE, 'réponse libre du candidat, qui peut nommer une AMAP, une commune ou une personne', 'Attentes'],
		],
		'structure\\Community' => [
			'fqn' => [self::FAKE_SLUG, 'adresse de la page du groupe, formée sur son nom', 'groupe'],
			'rules' => [self::KEEP, 'règles d\'une communauté, publiées à ses membres ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'quotationHelp' => [self::KEEP, 'aide de la mercuriale ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'quotationRegion' => [self::KEEP, 'région de la mercuriale'],
			'learningConditions' => [self::KEEP, 'conditions de formation ; ses images, citées par leur hash, restent servies (accepté le 2026-10-28)'],
			'learningSurveyIntro' => [self::KEEP, 'texte d\'introduction du questionnaire de satisfaction écrit par le réseau, posé à chaque stagiaire ; ses images, citées par leur hash, restent servies comme celles des conditions'],
			'learningVat' => [self::KEEP, 'clé de taux de TVA, liste fermée'],
			'departments' => [self::KEEP, 'périmètre d\'intervention, liste fermée de codes de département'],
		],
		'structure\\CommunityRedirect' => [
			'fqn' => [self::FAKE_SLUG, 'ancienne adresse d\'un groupe, formée sur son nom ; libellé distinct de celui des groupes, qui partagent les mêmes numéros', 'ancien-groupe'],
		],
		'structure\\Configuration' => [
			'vatNumber' => [self::CLEAR, 'numéro de TVA de la structure'],
			'organicCertifier' => [self::KEEP, 'organisme certificateur'],
			'emailBanner' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'structure-email-banner'],
			'emailFooter' => [self::CLEAR, 'signature d\'e-mail de la structure'],
		],
		'structure\\ConfigurationHistory' => [
			'field' => [self::KEEP, 'nom du réglage modifié'],
			'value' => [self::CLEAR, 'valeur d\'un réglage, vidée par précaution, la démonstration ne montrant que les réglages de structure\\DemoLib::COPY_HISTORY_FIELD_SHOW'],
		],
		'structure\\Feature' => [
			'hasToolbox' => [self::KEEP, 'réglage'],
		],
		'structure\\Invite' => [
			'email' => [self::FAKE_EMAIL, 'adresse d\'un invité'],
			'key' => [self::SECRET, 'clé d\'invitation'],
		],
		'structure\\Member' => [
			'inviteKey' => [self::SECRET, 'clé d\'invitation'],
			'viewSellingPreparing' => [self::KEEP, 'réglage d\'affichage'],
			'viewPlanningOrder' => [self::KEEP, 'réglage d\'affichage, liste d\'ids d\'action de la structure'],
			'viewSeriesColumns' => [self::KEEP, 'réglage d\'affichage, liste des colonnes cochées de l\'écran Séries'],
			'viewSeriesActions' => [self::KEEP, 'réglage d\'affichage, identifiants des actions montrées sur la frise de l\'écran Séries'],
			'viewSeriesHidden' => [self::KEEP, 'réglage d\'affichage, liste des vues de Ouvretaferme masquées'],
			'viewSeriesTables' => [self::KEEP, 'réglage d\'affichage, colonnes cochées de Récoltes et de Temps de travail'],
			'viewDashboardActions' => [self::KEEP, 'réglage d\'affichage, liste d\'ids d\'action de la structure'],
			'viewPlanningSearch' => [self::CLEAR, 'recherche du planning, dont les jetons nomment des personnes et des emplacements'],
			'viewToolboxFavorites' => [self::KEEP, 'réglage d\'affichage, liste de valeurs d\'outil de la Boite à outils'],
			'viewQuotationRegion' => [self::KEEP, 'réglage d\'affichage'],
			'helpers' => [self::KEEP, 'réglage d\'affichage'],
			'notifications' => [self::KEEP, 'réglage de notification'],
		],
		'structure\\Production' => [
			'fqn' => [self::KEEP, 'code de production'],
			'description' => [self::CLEAR, 'texte libre'],
		],
		'structure\\Role' => [
			'fqn' => [self::KEEP, 'code de rôle, 8 valeurs distinctes sur les rôles des structures'],
			'name' => [self::KEEP, 'intitulé de rôle'],
		],
		'structure\\Section' => [
			'name' => [self::KEEP, 'intitulé de section'],
			'users' => [self::KEEP, 'identifiants d\'utilisateurs'],
		],
		'structure\\Structure' => [
			'name' => [self::FAKE, 'nom de la structure', 'Structure'],
			'legalName' => [self::CLEAR, 'raison sociale'],
			'legalEmail' => [self::FAKE_EMAIL, 'adresse de la structure'],
			'phone' => [self::FAKE_PHONE, 'téléphone de la structure, imprimé sur ses documents de vente'],
			'siret' => [self::CLEAR, 'SIRET'],
			'legalStreet1' => [self::CLEAR, 'adresse de la structure'],
			'legalStreet2' => [self::CLEAR, 'adresse de la structure'],
			'legalPostcode' => [self::CLEAR, 'adresse de la structure'],
			'legalCity' => [self::CLEAR, 'adresse de la structure'],
			'url' => [self::CLEAR, 'site de la structure'],
			'description' => [self::CLEAR, 'présentation de la structure'],
			'logo' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'structure-logo'],
			'banner' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'structure-banner'],
			'defaultLogo' => [self::KEEP, 'nom du dessin du logo par défaut, liste fermée'],
			'interstitials' => [self::KEEP, 'écrans déjà vus'],
		],
		'structure\\Survey' => [
			'productionMissing' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'commercialisationMissing' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'accountingMissing' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'useful' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'missing' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'otherSoftware' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
			'comment' => [self::CLEAR, 'réponse libre à l\'enquête des adhérents'],
		],
		'structure\\System' => [
			'place' => [self::CLEAR, 'lieu de la structure'],
			'placeLngLat' => [self::CLEAR, 'position GPS de la structure'],
			'placeCity' => [self::CLEAR, 'commune du lieu de production, qui situe la structure comme sa position'],
			'placeDepartment' => [self::KEEP, 'département du lieu de production, le flou que la ferme école publie déjà'],
			'placeEpci' => [self::CLEAR, 'intercommunalité du lieu de production, qui situe la structure à quelques communes près'],
		],
		'structure\\Terms' => [
			'ip' => [self::CLEAR, 'adresse IP de la personne qui a accepté les CGV'],
		],
		'structure\\Tip' => [
			'list' => [self::KEEP, 'astuces déjà vues'],
		],
		'toolbox\\CompositionFormula' => [
			'name' => [self::KEEP, 'intitulé de formule'],
		],
		'toolbox\\CompositionPlan' => [
			'weeks' => [self::KEEP, 'calendrier'],
		],
		'toolbox\\CompositionSpecies' => [
			'name' => [self::KEEP, 'intitulé d\'une variante de panier, comme celui d\'une formule'],
			'windowWeeks' => [self::KEEP, 'calendrier'],
		],
		'toolbox\\Equipment' => [
			'registration' => [self::CLEAR, 'immatriculation d\'un véhicule réel'],
		],
		'toolbox\\Maintenance' => [
			'name' => [self::KEEP, 'intitulé d\'entretien'],
		],
		'toolbox\\MaintenanceDone' => [
			'name' => [self::KEEP, 'libellé d\'une intervention sans entretien, qui entre dans l\'historique sous ce nom'],
			'comment' => [self::CLEAR, 'note libre sur un entretien fait'],
			'photo' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'maintenance-done'],
		],
		'toolbox\\WaterMeter' => [
			'name' => [self::KEEP, 'nom de compteur d\'eau'],
		],
		'user\\Country' => [
			'code' => [self::KEEP, 'référentiel des pays'],
			'name' => [self::KEEP, 'référentiel des pays'],
			'center' => [self::KEEP, 'référentiel des pays'],
		],
		'user\\Tos' => [
			'ip' => [self::CLEAR, 'adresse IP d\'une personne'],
		],
		'user\\User' => [
			'firstName' => [self::FAKE, 'prénom', 'Prénom'],
			'lastName' => [self::FAKE, 'nom', 'Nom'],
			'legalName' => [self::CLEAR, 'raison sociale'],
			'email' => [self::FAKE_EMAIL, 'adresse de connexion'],
			'phone' => [self::FAKE_PHONE, 'téléphone'],
			'birthDate' => [self::CLEAR, 'date de naissance d\'une personne'],
			'sex' => [self::CLEAR, 'sexe d\'une personne, aucune valeur à fabriquer'],
			'siret' => [self::CLEAR, 'SIRET'],
			'invoiceStreet1' => [self::CLEAR, 'adresse'],
			'invoiceStreet2' => [self::CLEAR, 'adresse'],
			'invoicePostcode' => [self::CLEAR, 'adresse'],
			'invoiceCity' => [self::CLEAR, 'adresse'],
			'deliveryStreet1' => [self::CLEAR, 'adresse'],
			'deliveryStreet2' => [self::CLEAR, 'adresse'],
			'deliveryPostcode' => [self::CLEAR, 'adresse'],
			'deliveryCity' => [self::CLEAR, 'adresse'],
			'vignette' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'user-vignette'],
		],
		'user\\UserAuth' => [
			'login' => [self::FAKE_EMAIL, 'identifiant de connexion, une adresse e-mail'],
			'loginArchive' => [self::CLEAR, 'ancien identifiant de connexion'],
			'password' => [self::SECRET, 'mot de passe'],
			'passwordHash' => [self::SECRET, 'jeton de réinitialisation du mot de passe'],
		],
		'user\\UserAvatar' => [
			'composition' => [self::KEEP, 'choix du catalogue fermé de l\'éditeur d\'avatar'],
			'accessory' => [self::KEEP, 'clé du catalogue des accessoires'],
			'companion' => [self::KEEP, 'clé d\'un animal des ambiances'],
			'photo' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'user-vignette'],
		],
		'website\\Menu' => [
			'url' => [self::FAKE_SLUG, 'lien vers une page extérieure, souvent le profil de la structure sur un réseau social', 'https://example.invalid/lien'],
			'label' => [self::FAKE, 'intitulé de menu écrit par la structure, qui peut la nommer', 'Menu'],
		],
		'website\\News' => [
			'title' => [self::KEEP, 'titre d\'actualité'],
			'content' => [self::CLEAR, 'actualité écrite par la structure, qui la nomme'],
		],
		'website\\Webpage' => [
			'title' => [self::KEEP, 'titre de page'],
			'banner' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'webpage-banner'],
			'url' => [self::KEEP, 'chemin de page'],
			'description' => [self::CLEAR, 'présentation écrite par la structure'],
			'content' => [self::CLEAR, 'page écrite par la structure, qui la nomme'],
		],
		'website\\Website' => [
			'logo' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'website-logo'],
			'favicon' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'website-favicon'],
			'banner' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'website-banner'],
			'name' => [self::FAKE, 'nom du site, qui nomme la structure', 'Site'],
			'footer' => [self::CLEAR, 'pied de page, qui porte l\'adresse'],
			'description' => [self::CLEAR, 'présentation de la structure'],
			'customTitleFont' => [self::KEEP, 'nom de police'],
			'customFont' => [self::KEEP, 'nom de police'],
		],
		'work\\Action' => [
			'name' => [self::KEEP, 'intitulé d\'intervention'],
			'fqn' => [self::KEEP, 'code d\'intervention'],
			'short' => [self::KEEP, 'abréviation'],
			'categories' => [self::KEEP, 'identifiants de catégories'],
		],
		'work\\Category' => [
			'name' => [self::KEEP, 'intitulé de catégorie'],
			'fqn' => [self::KEEP, 'code de catégorie'],
		],
		'work\\Method' => [
			'name' => [self::KEEP, 'intitulé de méthode'],
		],
		'work\\Supplier' => [
			'name' => [self::FAKE, 'nom de fournisseur de semences ou de matériel', 'Fournisseur'],
		],
		'work\\Tool' => [
			'name' => [self::KEEP, 'intitulé d\'outil'],
			'vignette' => [self::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'tool-vignette'],
			'routineName' => [self::KEEP, 'code de routine'],
			'routineValue' => [self::KEEP, 'réglage de routine'],
			'comment' => [self::CLEAR, 'texte libre'],
		],
		'securing\\Log' => [
			'event' => [self::KEEP, 'type d\'événement'],
			'data' => [self::CLEAR, 'contenu de l\'événement, qui cite les pièces et les tiers'],
			'comment' => [self::CLEAR, 'texte libre'],
		],
		'securing\\Signature' => [
			'hmac' => [self::KEEP, 'empreinte hexadécimale de la chaîne d\'inaltérabilité, dont une suite de chiffres passe pour un téléphone ou un SIRET', [self::RESIDUE_PHONE, self::RESIDUE_SIRET]],
			'hmacChained' => [self::KEEP, 'empreinte hexadécimale de la chaîne d\'inaltérabilité, dont une suite de chiffres passe pour un téléphone ou un SIRET', [self::RESIDUE_PHONE, self::RESIDUE_SIRET]],
			'data' => [self::CLEAR, 'contenu signé, qui cite les pièces et les tiers'],
		],
		'securing\\SignatureTail' => [
			'hmac' => [self::KEEP, 'empreinte hexadécimale du dernier maillon de la chaîne d\'inaltérabilité, dont une suite de chiffres passe pour un téléphone ou un SIRET', [self::RESIDUE_PHONE, self::RESIDUE_SIRET]],
		],
	];

}
?>
