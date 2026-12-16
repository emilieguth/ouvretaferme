<?php
namespace portability;

/**
 * Ce qu'une lecture d'une structure emporte, module par module : la copie d'une structure de formation vers une
 * autre installation (`export()`), et l'archive qu'un propriétaire télécharge (`exportPortability()`).
 *
 * Une base `structure_<id>` est entière à sa structure : ses modules partent par dérivation, sauf ceux qu'une
 * déclaration ou une règle de l'anonymisation écarte. La base commune ne se dérive pas : une colonne `structure`
 * n'y veut pas toujours dire « cette ligne est à elle seule », et une table neuve partirait sans que personne
 * l'ait décidé. Un module commun ne part donc que nommé ici, avec sa raison, et tout module du dépôt a un rang
 * et un seul :
 *
 * - `RANK_STRUCTURE` : module d'une base `structure_<id>`, emporté ;
 * - `RANK_COMMON` : module commun emporté, borné par sa colonne `structure` ;
 * - `RANK_CHILD` : module commun emporté sans colonne `structure`, borné par la propriété qui vise son parent ;
 * - `RANK_REFERENCE` : référentiel commun, que l'installation qui reçoit doit porter aux mêmes identifiants, qui restent ;
 * - `RANK_OUT` : rien ne part.
 *
 * Un package fermé déclare les siens dans son `lib/Portability.o.php`, absent de la version publique, qui ne peut
 * pas nommer ses modules.
 *
 * Aucune ligne de compte ne part, ni la ligne de la structure elle-même : l'envoi n'en portera que des
 * identifiants (décidé le 2026-11-18).
 *
 * Chaque colonne d'un module emporté a un rôle, qui dit à l'import ce que vaut sa valeur une fois sortie de la
 * production (`getRoles()`). Il se dérive du modèle, sauf pour ce que le modèle ne dit pas : le contenu d'un
 * `json`, ce que désigne un `int32` ou un `int64`, et les colonnes qui décrivent ce qui ne suit pas la copie.
 * Celles-là se déclarent dans `PROPERTIES`, ou dans le `lib/Portability.o.php` d'un package fermé.
 *
 * `export()` lit la structure et remet l'envoi à qui l'appelle, part par part. Elle n'écrit dans aucune base et
 * n'appelle aucun serveur : ce que devient une part est l'affaire de l'appelant, que `ExportSentinel` déclare.
 */
class ExportLib {

	use \Notifiable;

	const RANK_STRUCTURE = 'structure';
	const RANK_COMMON = 'common';
	const RANK_CHILD = 'child';
	const RANK_REFERENCE = 'reference';
	const RANK_OUT = 'out';

	/** Identifiant de la ligne. */
	const ROLE_ID = 'id';

	/** Identifiant de la structure copiée. */
	const ROLE_STRUCTURE = 'structure';

	/** Identifiant d'un compte, seul ou dans un `json`. */
	const ROLE_ACCOUNT = 'account';

	/** Renvoi vers une ligne d'un module emporté ou d'un référentiel, par une colonne d'élément. */
	const ROLE_ELEMENT = 'element';

	/** Le même renvoi, porté par un entier que le modèle ne rattache à rien. */
	const ROLE_INTEGER = 'integer';

	/** Le même renvoi, par des identifiants logés dans un `json`. */
	const ROLE_JSON = 'json';

	/** Identifiant dont le module est dit, ligne par ligne, par une autre colonne. */
	const ROLE_POLYMORPHIC = 'polymorphic';

	/**
	 * Part vide : secret, fichier, autre structure, module qui ne part pas, identifiant chez le prestataire
	 * d'encaissement ou la plateforme agréée. L'identifiant qu'une banque donne à un mouvement reste, il ne
	 * commande rien chez elle.
	 */
	const ROLE_EMPTY = 'empty';

	/** Part à la valeur par défaut du module : la colonne n'accepte pas d'être vide et décrit ce qui ne part pas. */
	const ROLE_DEFAULT = 'default';

	/** Valeur binaire ou géométrique, écrite en hexadécimal. */
	const ROLE_HEX = 'hex';

	/** Copiée telle quelle. */
	const ROLE_VALUE = 'value';

	/** Les types dont le modèle ne dit pas ce qu'ils portent : chaque colonne d'un module emporté se déclare. */
	const TYPES_DECLARED = ['json', 'int32', 'int64'];

	const TYPES_HEX = ['binary32', 'point', 'polygon'];

	/** La forme de l'envoi. Elle monte dès que la tête, une part ou le sens d'un rôle change, et l'import refuse celle qu'il ne lit pas. */
	const VERSION = 1;

	/**
	 * Ce que pèse une part, en octets de son texte JSON, lignes comptées une à une. Une structure plus lourde donne
	 * plus de parts, jamais un refus (décidé le 2026-11-18), et la route qui les recevra règle sa limite de corps
	 * sur ce nombre. Une ligne plus lourde que lui part seule, dans une part qui le dépasse.
	 */
	const PART_BYTES = 1000000;

	/** Les lignes lues par requête : une table ne se tient jamais entière en mémoire. */
	const PAGE = 500;

	/** Les identifiants lus par requête, et posés par requête dans un `IN`. */
	const PAGE_IDS = 5000;

	const BASE_COMMON = 'common';
	const BASE_STRUCTURE = 'structure';

	/**
	 * Le destinataire d'une lecture, qui fixe ses rangs et ses rôles : l'installation qui reçoit une copie, ou le propriétaire qui
	 * télécharge l'archive de sa structure. Privés, et choisis par l'entrée seule (`export()`,
	 * `exportPortability()`) : aucun appelant ne peut faire partir une structure réelle en copie, ni
	 * une copie de formation vers une personne.
	 */
	private const RECIPIENT_COPY = 'copy';
	private const RECIPIENT_PORTABILITY = 'portability';

	// Sous la portabilité, une colonne qui part à l'instant de l'export plutôt qu'à sa valeur.
	private const ROLE_EXPORTED_AT = 'exportedAt';

	// Le nom que porte, dans l'archive, le compte d'une personne citée sans adhésion à la structure.
	const ACCOUNT_OUT_NAME = 'Ancien compte';

	/**
	 * Sous la portabilité, les modules que la copie écarte et qui partent quand même, réduits à une liste
	 * positive de colonnes : la ligne de la structure, et chaque compte cité, celui d'un membre sous son seul nom,
	 * pour que l'équipe se lise à l'arrivée. Une colonne absente de la liste l'est de la tête et de l'archive, et prend son
	 * défaut à l'arrivée ; une colonne non nulle sans défaut y entre avec son rôle, sans quoi l'insertion échoue.
	 */
	private const PORTABILITY_COLUMNS = [
		'structure\Structure' => ['id', 'name', 'type', 'producerType', 'legalName', 'legalEmail', 'phone', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalCategory', 'interstitials', 'status', 'createdAt', 'version'],
		'user\User' => ['id', 'firstName', 'lastName', 'loggedAt', 'createdAt', 'ping'],
	];

	/**
	 * Sous la portabilité, les rôles qui passent avant ceux de la copie : le rôle, le module visé, la raison.
	 */
	private const PORTABILITY_PROPERTIES = [
		'structure\Structure' => [
			'id' => [self::ROLE_STRUCTURE, NULL, 'la structure exportée elle-même'],
			'interstitials' => [self::ROLE_VALUE, NULL, 'messages d\'accueil déjà montrés, sans identifiant'],
			'version' => [self::ROLE_VALUE, NULL, 'niveau du schéma de sa base, que la mise à niveau de l\'installation relit'],
		],
		'user\User' => [
			'loggedAt' => [self::ROLE_EXPORTED_AT, NULL, 'trace de connexion, qui ne part pas'],
			'createdAt' => [self::ROLE_EXPORTED_AT, NULL, 'date de création du compte, qui ne part pas'],
			'ping' => [self::ROLE_EXPORTED_AT, NULL, 'trace de connexion, qui ne part pas'],
		],
		'selling\Customer' => [
			'user' => [self::ROLE_EMPTY, NULL, 'compte en ligne d\'un client, qui ne part pas : sa fiche part sans lui'],
		],
	];

	/**
	 * Pour une colonne `ROLE_POLYMORPHIC`, ce que désigne l'identifiant selon la valeur de la colonne qui dit son
	 * type : les modules où il se cherche. Un type qui se lit dans la structure puis dans le référentiel
	 * (`\plant\NoteTargetLib::getByIds()`) nomme les deux.
	 */
	const POLYMORPHIC = [
		'note\Target' => [
			'targetId' => [
				'plant-plant' => ['plant\Plant', 'reference\Plant'],
				'work-action' => ['work\Action'],
				'map-bed' => ['map\Bed'],
			],
		],
	];

	/**
	 * Les modules communs emportés, chacun lu colonne par colonne avant d'entrer ici : ses lignes ne parlent
	 * que de la structure copiée.
	 */
	const COMMON = [
		'product\Category' => 'catégories de produits de la structure',
		'product\Configuration' => 'réglages des produits de la structure',
		'product\Product' => 'produits de la structure',
		'product\Stock' => 'mouvements de stock de ses produits',
		'product\StockBookmark' => 'produits que la structure suit en stock',
		'product\Unit' => 'unités de la structure ; les lignes sans structure sont le référentiel commun, qui ne part pas',
		'structure\Configuration' => 'réglages de la structure',
		'structure\ConfigurationHistory' => 'réglages datés (assujettissement à la TVA, exigibilité) que la comptabilité relit période par période',
		'structure\Feature' => 'fonctionnalités ouvertes à la structure',
		'structure\Member' => 'membres de la structure et leurs préférences d\'affichage ; le compte n\'y est qu\'un identifiant',
		'structure\Production' => 'productions que la structure déclare',
		'structure\Role' => 'rôles de la structure',
		'structure\System' => 'description de la structure (lieu, sol, climat, main-d\'œuvre)',
	];

	/**
	 * Les modules communs sans colonne `structure` qui suivent un parent emporté : la propriété qui le vise, puis
	 * la raison. Aucun module public n'en est : ceux d'un package fermé se déclarent dans son observateur.
	 */
	const CHILD = [];

	/** Les référentiels communs : aucune ligne ne part, leurs identifiants restent tels quels dans la copie. */
	const REFERENCE = [
		'reference\Phyto' => 'référentiel des produits phytosanitaires',
		'reference\PhytoUsage' => 'référentiel des usages phytosanitaires',
		'reference\Plant' => 'référentiel des espèces',
		'reference\PlantCriterion' => 'référentiel des critères de notation des variétés',
		'reference\PlantFamily' => 'référentiel des familles botaniques',
		'reference\PlantPathogen' => 'référentiel des bioagresseurs',
		'reference\PlantTag' => 'référentiel des étiquettes de variétés',
		'reference\PlantVariety' => 'référentiel des variétés',
		'reference\PlantVarietyName' => 'référentiel des noms de variétés',
		'reference\ToolboxFertilizationCrop' => 'référentiel de fertilisation',
		'reference\ToolboxFertilizationMaterial' => 'référentiel de fertilisation',
		'reference\ToolboxFertilizationSource' => 'référentiel de fertilisation',
		'reference\ToolboxFertilizationYield' => 'référentiel de fertilisation',
		'reference\WebsiteDesign' => 'référentiel des habillages de site',
		'reference\WebsiteTemplate' => 'référentiel des modèles de page',
		'reference\WorkAction' => 'référentiel des interventions',
		'reference\WorkCategory' => 'référentiel des catégories d\'intervention',
		'user\Country' => 'référentiel des pays',
	];

	/**
	 * Ce qui ne part pas de la base commune, par module, ou par package quand aucun de ses modules ne part.
	 */
	const OUT = [
		'aggregate' => 'agrégats calculés sur tout le parc',
		'api' => 'clients, jetons et journaux de l\'API de la production',
		'block' => 'blocs de contenu des leçons d\'une formation, rattachés à leur objet par un nom et un identifiant brut',
		'communication' => 'messages de l\'équipe et accès Discord',
		'data' => 'mesures d\'audience et journaux d\'échanges avec des tiers',
		'dev' => 'journaux d\'erreurs et de requêtes de la production',
		'learning' => 'formations d\'un groupe et inscriptions de personnes',
		'media' => 'fichiers téléversés, dont aucun ne suit la copie',
		'migration' => 'migrations jouées sur la production : l\'installation qui reçoit la copie tient son propre registre',
		'network' => 'fiches de personnes et de fermes tenues par un réseau',
		'portability' => 'demandes d\'archive de leur structure par les propriétaires, dont les fichiers ne suivent pas la copie',
		'queue' => 'tâches en attente de la production, que l\'installation qui reçoit la copie rejouerait',
		'reference\MapDecorUpload' => 'file de modération des modèles 3D téléversés',
		'reference\WebsiteDomain' => 'annuaire des domaines des sites de tout le parc',
		'security' => 'journal des accès',
		'session' => 'sessions ouvertes',
		'storage' => 'fichiers en transit',
		'structure\Affiliation' => 'lien entre une structure et un groupe',
		'structure\BetaAmap' => 'candidatures d\'un compte à une bêta',
		'structure\Community' => 'réglages d\'un groupe, que l\'export refuse',
		'structure\CommunityRedirect' => 'anciennes adresses d\'un groupe',
		'structure\Invite' => 'invitations, qui portent l\'adresse d\'une personne qui n\'est pas membre',
		'structure\ProducerSurvey' => 'réponses d\'un compte à un questionnaire de l\'équipe',
		'structure\Section' => 'sous-groupes d\'un groupe',
		'structure\Structure' => 'la ligne de la structure ne part pas : l\'envoi n\'en porte que l\'identifiant',
		'structure\Survey' => 'réponses à un questionnaire de l\'équipe',
		'structure\Terms' => 'acceptation des conditions par un compte, adresse IP comprise',
		'structure\Tip' => 'astuces montrées à un compte',
		'user\AdminLog' => 'journal des actions d\'administration',
		'user\Ban' => 'bannissements',
		'user\Challenge' => 'codes de connexion',
		'user\Log' => 'journal des connexions',
		'user\LoginAttempt' => 'tentatives de connexion',
		'user\LoginLink' => 'liens de connexion',
		'user\MailCode' => 'codes envoyés par e-mail',
		'user\Tos' => 'acceptation des conditions par un compte',
		'user\User' => 'aucune ligne de compte ne part, l\'envoi n\'en porte que des identifiants',
		'user\UserAuth' => 'identifiants et mots de passe',
		'user\UserAuto' => 'clés de reconnexion',
		'user\UserAvatar' => 'avatar d\'un compte',
		'user\UserAvatarRequest' => 'photos envoyées pour un avatar',
		'user\UserAvatarUpload' => 'modèles 3D d\'un avatar',
		'util' => 'cache',
	];

	/**
	 * Les modules d'une base `structure_<id>` qui ne partent pas, par décision, ou par package quand aucun de ses
	 * modules ne part.
	 */
	const STRUCTURE_OUT = [
		'gallery' => 'photos, dont aucun fichier ne suit la copie',
		'notification\Notification' => 'notifications, écrites pour un compte et qui citent des personnes',
		'planning\Due' => 'échéances recalculées depuis d\'autres modules, désignés par un identifiant brut',
		'securing\Signature' => 'chaine de signatures, dont chaque maillon désigne par un entier une ligne signée qui, pour une partie des sources, ne part pas',
		'securing\SignatureTail' => 'dernier maillon de chaque source de la chaine de signatures, qui ne part pas',
		'website\Contact' => 'messages que des visiteurs ont laissés sur le site de la structure',
	];

	/**
	 * Le rôle des colonnes que le modèle ne dit pas, pour les modules publics emportés : le rôle, le module visé
	 * (ou, pour `ROLE_POLYMORPHIC`, la colonne qui le dit) et la raison.
	 *
	 * Toute colonne d'un type de `TYPES_DECLARED` y figure, lue une à une, sauf les tableaux d'identifiants que
	 * la duplication d'une structure déclare déjà (`\structure\SchoolLib::PROPERTIES_JSON` et
	 * `PROPERTIES_JSON_USER`), lus là-bas. Un `json` qui porte des identifiants
	 * d'un seul module est `ROLE_JSON` ou `ROLE_ACCOUNT`, et sa raison dit s'ils sont en liste ou en clés. Un
	 * `json` qui mêle des valeurs à des identifiants n'est `ROLE_VALUE` que si ces identifiants sont ceux de
	 * lignes de la même base de structure, qui arrive entière et garde les siens ; sinon il part vide.
	 *
	 * Une colonne d'un autre type ne s'y déclare que pour partir vide ou à son défaut, quand elle décrit ce qui
	 * ne suit pas la copie.
	 */
	const PROPERTIES = [
		'map\Configuration' => [
			'seriesImportIgnored' => [self::ROLE_VALUE, NULL, 'saisons où la structure ne reprend aucune série annuelle de la saison précédente'],
		],
		'map\Decor' => [
			'seed' => [self::ROLE_VALUE, NULL, 'graine du tirage du décor'],
			'trace' => [self::ROLE_VALUE, NULL, 'coordonnées d\'un tracé'],
		],
		'map\DecorBuilding' => [
			'settings' => [self::ROLE_VALUE, NULL, 'choix de forme et de teinte d\'un bâtiment'],
		],
		'map\Plot' => [
			'area' => [self::ROLE_VALUE, NULL, 'surface'],
			'gardenLargeX' => [self::ROLE_VALUE, NULL, 'place de la carte du jardin sur la toile du Plan en Large, en px'],
			'gardenLargeY' => [self::ROLE_VALUE, NULL, 'place de la carte du jardin sur la toile du Plan en Large, en px'],
			'gardenDenseX' => [self::ROLE_VALUE, NULL, 'place de la carte du jardin sur la toile du Plan en Dense, en px'],
			'gardenDenseY' => [self::ROLE_VALUE, NULL, 'place de la carte du jardin sur la toile du Plan en Dense, en px'],
		],
		'map\Zone' => [
			'area' => [self::ROLE_VALUE, NULL, 'surface'],
		],
		'note\Target' => [
			'targetId' => [self::ROLE_POLYMORPHIC, 'targetType', 'objet auquel la note est rattachée, dont `targetType` dit le type'],
		],
		'plant\Forecast' => [
			'quantity' => [self::ROLE_VALUE, NULL, 'quantité prévue'],
		],
		'plant\Plant' => [
			'tagsAccepted' => [self::ROLE_JSON, 'reference\PlantTag', 'liste d\'étiquettes du référentiel'],
			'criteria' => [self::ROLE_JSON, 'reference\PlantCriterion', 'liste de critères du référentiel'],
		],
		'plant\Variety' => [
			'numberPlantKilogram' => [self::ROLE_VALUE, NULL, 'nombre de plants au kilogramme'],
			'stock' => [self::ROLE_VALUE, NULL, 'quantité en stock'],
			'ratingOverall' => [self::ROLE_VALUE, NULL, 'note d\'ensemble'],
			'tags' => [self::ROLE_JSON, 'reference\PlantTag', 'liste d\'étiquettes du référentiel'],
		],
		'plant\VarietyRating' => [
			'value' => [self::ROLE_VALUE, NULL, 'note'],
		],
		'product\Product' => [
			'privatePriceSteps' => [self::ROLE_VALUE, NULL, 'paliers de prix, quantités et montants'],
			'proPriceSteps' => [self::ROLE_VALUE, NULL, 'paliers de prix, quantités et montants'],
		],
		'securing\Log' => [
			'data' => [self::ROLE_EMPTY, NULL, 'détail d\'un événement, dont la forme change avec lui et qui porte des noms de comptes et des identifiants de tous modules'],
			'apiLog' => [self::ROLE_EMPTY, NULL, 'identifiant d\'un appel du journal de l\'API, qui ne part pas'],
		],
		'sequence\Flow' => [
			'fertilizer' => [self::ROLE_VALUE, NULL, 'apports par élément'],
		],
		'series\Cultivation' => [
			'harvestedByUnit' => [self::ROLE_VALUE, NULL, 'quantités récoltées par unité'],
			'harvestMonths' => [self::ROLE_VALUE, NULL, 'mois de récolte'],
			'harvestWeeks' => [self::ROLE_VALUE, NULL, 'semaines de récolte'],
			'harvestMonthsExpected' => [self::ROLE_VALUE, NULL, 'mois de récolte attendus'],
			'harvestWeeksExpected' => [self::ROLE_VALUE, NULL, 'semaines de récolte attendues'],
		],
		'series\Repeat' => [
			'fertilizer' => [self::ROLE_VALUE, NULL, 'apports par élément'],
			'discrete' => [self::ROLE_VALUE, NULL, 'semaines choisies une à une'],
		],
		'series\Series' => [
			'area' => [self::ROLE_VALUE, NULL, 'surface'],
			'areaPermanent' => [self::ROLE_VALUE, NULL, 'surface'],
			'areaTarget' => [self::ROLE_VALUE, NULL, 'surface visée'],
		],
		'series\Slice' => [
			'partArea' => [self::ROLE_VALUE, NULL, 'part de surface'],
			'partLength' => [self::ROLE_VALUE, NULL, 'part de longueur'],
			'partPlant' => [self::ROLE_VALUE, NULL, 'part de plants'],
		],
		'series\Task' => [
			'fertilizer' => [self::ROLE_VALUE, NULL, 'apports par élément'],
			'treatment' => [self::ROLE_VALUE, NULL, 'dose et unité d\'un traitement'],
		],
		'structure\ConfigurationHistory' => [
			'value' => [self::ROLE_VALUE, NULL, 'réglages de TVA à leur date'],
		],
		'structure\Feature' => [
			'hasToolbox' => [self::ROLE_VALUE, NULL, 'noms des outils déjà utilisés'],
			'hasPdp' => [self::ROLE_DEFAULT, NULL, 'connexion à une plateforme agréée, qui ne part pas'],
			'hasEnableBanking' => [self::ROLE_DEFAULT, NULL, 'connexion bancaire, dont les secrets partent vides'],
			'hasQuotation' => [self::ROLE_DEFAULT, NULL, 'relevés de prix d\'un réseau, qui ne partent pas'],
			'hasAmap' => [self::ROLE_DEFAULT, NULL, 'livraisons d\'une AMAP, qui ne partent pas'],
			'hasTrial' => [self::ROLE_DEFAULT, NULL, 'mois d\'essai d\'un abonnement, qui ne part pas'],
			'hasCommunityVegetable' => [self::ROLE_DEFAULT, NULL, 'fonctionnalité d\'un groupe, que l\'export refuse'],
			'hasCommunitySections' => [self::ROLE_DEFAULT, NULL, 'fonctionnalité d\'un groupe, que l\'export refuse'],
			'hasCommunitySchools' => [self::ROLE_DEFAULT, NULL, 'fonctionnalité d\'un groupe, que l\'export refuse'],
			'hasCommunityLearning' => [self::ROLE_DEFAULT, NULL, 'fonctionnalité d\'un groupe, que l\'export refuse'],
			'hasCommunityAid' => [self::ROLE_DEFAULT, NULL, 'fonctionnalité d\'un groupe, que l\'export refuse'],
		],
		'structure\Member' => [
			'viewPlanningOrder' => [self::ROLE_JSON, 'work\Action', 'liste ordonnée d\'actions'],
			'viewSeriesColumns' => [self::ROLE_VALUE, NULL, 'noms de colonnes cochées'],
			'viewSeriesActions' => [self::ROLE_JSON, 'work\Action', 'liste d\'actions montrées sur la frise de Séries'],
			'viewSeriesHidden' => [self::ROLE_VALUE, NULL, 'vues de Ouvretaferme masquées'],
			'viewSeriesTables' => [self::ROLE_VALUE, NULL, 'noms de colonnes cochées de Récoltes et de Temps de travail'],
			'viewPlanningSearch' => [self::ROLE_EMPTY, NULL, 'recherche mémorisée du planning, qui cite des personnes par leur nom'],
			'viewSellingPreparing' => [self::ROLE_EMPTY, NULL, 'ventes en cours de préparation à l\'écran, un état d\'affichage'],
			'viewDashboardActions' => [self::ROLE_JSON, 'work\Action', 'liste ordonnée d\'actions'],
			'viewToolboxFavorites' => [self::ROLE_VALUE, NULL, 'noms d\'outils épinglés'],
			'helpers' => [self::ROLE_VALUE, NULL, 'noms des aides déjà vues'],
			'notifications' => [self::ROLE_VALUE, NULL, 'préférences de notification'],
			'notificationsUnseen' => [self::ROLE_DEFAULT, NULL, 'compte des notifications, qui ne partent pas'],
			// Le favori du modèle n'est pas celui du destinataire : un formateur reçoit une série par session, et la
			// copie qu'aurait marquée le propriétaire du modèle sortirait en grand sur son accueil sans qu'il l'ait
			// choisie (décidé le 2026-11-24).
			'favorite' => [self::ROLE_DEFAULT, NULL, 'structure présentée en grand sur l\'accueil du compte, un choix qui ne part pas'],
		],
		'structure\Production' => [
			'areaGreenhouse' => [self::ROLE_VALUE, NULL, 'surface sous abri'],
		],
		'structure\System' => [
			'altitude' => [self::ROLE_VALUE, NULL, 'altitude'],
		],
		'toolbox\CompositionPlan' => [
			'weeks' => [self::ROLE_VALUE, NULL, 'numéros de semaine'],
		],
		'toolbox\CompositionSpecies' => [
			'windowWeeks' => [self::ROLE_VALUE, NULL, 'intervalles de semaines'],
		],
		'toolbox\EquipmentReading' => [
			'value' => [self::ROLE_VALUE, NULL, 'relevé de compteur'],
		],
		'toolbox\Maintenance' => [
			'everyValue' => [self::ROLE_VALUE, NULL, 'intervalle d\'entretien'],
			'plannedValue' => [self::ROLE_VALUE, NULL, 'échéance d\'entretien'],
		],
		'toolbox\MaintenanceDone' => [
			'value' => [self::ROLE_VALUE, NULL, 'compteur à l\'entretien'],
		],
		'website\Menu' => [
			'position' => [self::ROLE_VALUE, NULL, 'rang dans le menu'],
		],
		'website\Website' => [
			'customWidth' => [self::ROLE_VALUE, NULL, 'largeur de page'],
		],
		'work\Tool' => [
			'routineValue' => [self::ROLE_VALUE, NULL, 'réglages d\'une routine, doses et unités'],
		],
	];

	/**
	 * Tous les modules du dépôt, par leur nom.
	 *
	 * @return array<string, \ModuleModel>
	 */
	public static function getModules(): array {
		return \structure\DemoLib::getModules();
	}

	/**
	 * Les déclarations de chaque rang, celles de ce fichier et celles des packages fermés.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function getDeclarations(): array {

		return [
			self::RANK_COMMON => array_merge(self::COMMON, ...self::notify('getExportModulesCommon')),
			self::RANK_CHILD => array_merge(self::CHILD, ...self::notify('getExportModulesChild')),
			self::RANK_REFERENCE => array_merge(self::REFERENCE, ...self::notify('getExportModulesReference')),
			self::RANK_OUT => array_merge(self::OUT, self::STRUCTURE_OUT, ...self::notify('getExportModulesOut')),
		];

	}

	/**
	 * Ce qui écarte un module sans qu'il soit déclaré, dans les deux bases : l'anonymisation vide ses lignes, ou
	 * l'une de ses colonnes porte un secret ou le hash d'un fichier et n'accepte pas d'être vide.
	 *
	 * La valeur vide qu'une telle colonne recevrait serait un secret connu de tous, ou le nom d'un fichier
	 * qui ne suit pas la copie.
	 */
	public static function getDerivedOut(\ModuleModel $m): ?string {

		$module = $m->getModule();

		if(array_key_exists($module, \data\AnonymizeLib::getModulesTruncate())) {
			return 'module que l\'anonymisation vide';
		}

		$properties = self::getPropertiesEmptyRequired($m);

		if($properties !== []) {
			return 'secret ou hash de fichier non nullable ('.implode(', ', $properties).')';
		}

		return NULL;

	}

	/**
	 * Les colonnes `SECRET` et `FAKE_HASH` non nullables d'un module.
	 *
	 * Jumelle de `\structure\DemoLib::getPropertiesSecretRequired()`, qui ne relève que `SECRET` : une copie de
	 * démonstration reste sur le serveur qui garde les fichiers, celle-ci le quitte sans eux.
	 *
	 * @return string[]
	 */
	public static function getPropertiesEmptyRequired(\ModuleModel $m): array {

		$properties = [];

		foreach(\data\AnonymizeLib::getRules()[$m->getModule()] ?? [] as $property => $rule) {

			if(
				in_array($rule[0], [\data\AnonymizeSetting::SECRET, \data\AnonymizeSetting::FAKE_HASH], TRUE) and
				$m->hasProperty($property) and
				$m->isPropertyNull($property) === FALSE
			) {
				$properties[] = $property;
			}

		}

		return $properties;

	}

	/**
	 * Les modules, communs ou d'une base de structure, dont une ligne ne part qu'avec la ligne qu'elle vise, déclarés
	 * par les packages : la propriété qui la vise, puis la raison. Le module garde son rang et ce qui le borne, une
	 * ligne dont la ligne visée ne part pas s'écarte en plus.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function getFollows(): array {
		return array_merge(...self::notify('getExportModulesFollow'));
	}

	/**
	 * Tous les rangs que les déclarations et la dérivation donnent à un module, avec leur raison ou, pour
	 * `RANK_CHILD`, la propriété qui vise le parent suivie de la raison. Un module bien rangé en a un seul.
	 *
	 * Une déclaration par package ne vaut que pour `RANK_OUT`. Ce qui écarte un module s'ajoute à ce qui
	 * l'emporterait au lieu de le remplacer : un module commun déclaré emporté et que l'anonymisation vide
	 * ressort avec deux rangs, que `getManifest()` refuse.
	 *
	 * @return array<string, string|array{string, string}>
	 */
	public static function getRanks(\ModuleModel $m, array $declarations): array {

		$module = $m->getModule();
		$ranks = [];

		foreach($declarations as $rank => $declaration) {

			if(array_key_exists($module, $declaration)) {
				$ranks[$rank] = $declaration[$module];
			}

		}

		if(array_key_exists($m->getPackage(), $declarations[self::RANK_OUT])) {
			$ranks[self::RANK_OUT] ??= $declarations[self::RANK_OUT][$m->getPackage()];
		}

		$reason = self::getDerivedOut($m);

		if($reason !== NULL) {
			$ranks[self::RANK_OUT] ??= $reason;
		}

		if($ranks === [] and self::isStructureModule($m)) {
			$ranks[self::RANK_STRUCTURE] = 'module d\'une base de structure';
		}

		return $ranks;

	}

	public static function isStructureModule(\ModuleModel $m): bool {
		return in_array($m->getPackage(), \structure\StructureSetting::getPackages(), TRUE);
	}

	/**
	 * Le rang de chaque module du dépôt, ce qui ne dépend d'aucune structure : par rang, les modules et leur
	 * raison, ou la propriété qui vise le parent suivie de la raison pour `RANK_CHILD`.
	 *
	 * Lève sur un module sans rang ou à deux rangs : un classement incohérent n'emporte rien.
	 *
	 * @return array<string, array<string, string|array{string, string}>>
	 */
	public static function getManifest(): array {

		$declarations = self::getDeclarations();

		$manifest = [
			self::RANK_STRUCTURE => [],
			self::RANK_COMMON => [],
			self::RANK_CHILD => [],
			self::RANK_REFERENCE => [],
			self::RANK_OUT => [],
		];

		foreach(self::getModules() as $module => $m) {

			$ranks = self::getRanks($m, $declarations);

			if(count($ranks) !== 1) {
				throw new \Exception('Module '.$module.' has '.count($ranks).' export ranks, expected one');
			}

			$manifest[array_key_first($ranks)][$module] = $ranks[array_key_first($ranks)];

		}

		return $manifest;

	}

	/**
	 * Le rang de chaque module du dépôt dans une copie, par module.
	 *
	 * @return array<string, string>
	 */
	public static function getModuleRanks(): array {
		return self::getModuleRanksFor(self::RECIPIENT_COPY);
	}

	/**
	 * Le rang de chaque module pour un destinataire. La portabilité part de celui de la copie, puis :
	 *
	 * - écarte tout module d'un package fermé à la publication : l'archive s'importe
	 *   dans la copie publique, qui n'a pas ses tables, et un renvoi vers lui part vide ;
	 * - écarte la comptabilité d'une structure qui ne l'a jamais ouverte, dont la base n'a pas les tables ;
	 * - emporte, réduits à leur liste positive, la ligne de la structure et les comptes de ses membres.
	 *
	 * @param bool $accounting la base de la structure porte-t-elle la comptabilité, sous la portabilité seule
	 * @return array<string, string>
	 */
	private static function getModuleRanksFor(string $recipient, bool $accounting = TRUE): array {

		$ranks = [];

		foreach(self::getManifest() as $rank => $modules) {
			$ranks += array_fill_keys(array_keys($modules), $rank);
		}

		if($recipient === self::RECIPIENT_PORTABILITY) {

			foreach(self::getModules() as $module => $m) {

				$directory = substr(\Package::getPath($m->getPackage()), strlen(LIME_DIRECTORY) + 1).'/';

				if(
					\main\MainSetting::isExportPrivate($directory) or
					($accounting === FALSE and in_array($m->getPackage(), \structure\StructureSetting::getAccountingPackages(), TRUE))
				) {
					$ranks[$module] = self::RANK_OUT;
				}

			}

			foreach(array_keys(self::PORTABILITY_COLUMNS) as $module) {
				$ranks[$module] = self::RANK_COMMON;
			}

		}

		return $ranks;

	}

	public static function isCarriedRank(string $rank): bool {
		return in_array($rank, [self::RANK_STRUCTURE, self::RANK_COMMON, self::RANK_CHILD], TRUE);
	}

	/**
	 * Un module commun emporté dont la colonne `structure` accepte d'être vide peut porter aussi des lignes de
	 * référentiel, communes à toutes les structures : elles ne partent pas, et un renvoi qui en vise une garde
	 * son identifiant, comme pour un module de `REFERENCE`.
	 */
	public static function hasReferenceLines(\ModuleModel $m): bool {
		return ($m->hasProperty('structure') and $m->isPropertyNull('structure'));
	}

	/**
	 * Les rôles déclarés, ceux de ce fichier et ceux des packages fermés : par module, par propriété, le rôle,
	 * le module visé ou la colonne qui le dit, et la raison.
	 *
	 * @return array<string, array<string, array{string, ?string, string}>>
	 */
	public static function getPropertiesDeclarations(): array {

		$declarations = self::PROPERTIES;

		foreach(self::notify('getExportProperties') as $declaration) {

			foreach($declaration as $module => $properties) {
				$declarations[$module] = ($declarations[$module] ?? []) + $properties;
			}

		}

		return $declarations;

	}

	/**
	 * Le rôle d'une colonne d'un module emporté et, selon le rôle, le module visé ou la colonne qui le dit.
	 * `NULL` pour une colonne d'un type de `TYPES_DECLARED` que rien ne déclare.
	 *
	 * Un secret ou un hash de fichier part vide avant toute autre lecture, par la règle de l'anonymisation
	 * posée sur (module, propriété) et quel que soit le type de la colonne. Un renvoi qui vise une autre
	 * structure, ou un module qui ne part pas, part vide lui aussi : son identifiant désignerait, à l'arrivée,
	 * la ligne d'une autre copie.
	 *
	 * @param array<string, string> $ranks le rang de chaque module du dépôt
	 * @return ?array{string, ?string}
	 */
	public static function getRole(\ModuleModel $m, string $property, ?array $declaration, array $ranks): ?array {

		$rule = \data\AnonymizeLib::getRules()[$m->getModule()][$property][0] ?? NULL;

		if(in_array($rule, [\data\AnonymizeSetting::SECRET, \data\AnonymizeSetting::FAKE_HASH], TRUE)) {
			return [self::ROLE_EMPTY, NULL];
		}

		if($declaration !== NULL) {
			return [$declaration[0], $declaration[1]];
		}

		$role = self::getRoleFromDuplication($m->getModule(), $property);

		if($role !== NULL) {
			return $role;
		}

		if($property === 'id') {
			return [self::ROLE_ID, NULL];
		}

		$type = $m->getPropertyType($property);
		$target = $m->getPropertyToModule($property);

		if($target !== NULL) {

			if($target === 'structure\Structure') {
				return ($property === 'structure') ? [self::ROLE_STRUCTURE, NULL] : [self::ROLE_EMPTY, NULL];
			}

			if($target === 'user\User') {
				return [self::ROLE_ACCOUNT, NULL];
			}

			if(($ranks[$target] ?? self::RANK_OUT) === self::RANK_OUT) {
				return [self::ROLE_EMPTY, NULL];
			}

			return [self::ROLE_ELEMENT, $target];

		}

		if(in_array($type, self::TYPES_DECLARED, TRUE)) {
			return NULL;
		}

		if(in_array($type, self::TYPES_HEX, TRUE)) {
			return [self::ROLE_HEX, NULL];
		}

		return [self::ROLE_VALUE, NULL];

	}

	/**
	 * Le rôle d'un tableau d'identifiants que la duplication d'une structure connait déjà : elle décale les mêmes
	 * identifiants quand elle copie une structure dans une autre, et sa liste se tient à jour par sa sentinelle.
	 *
	 * @return ?array{string, ?string}
	 */
	public static function getRoleFromDuplication(string $module, string $property): ?array {

		if(isset(\structure\SchoolLib::PROPERTIES_JSON[$module][$property])) {
			return [self::ROLE_JSON, \structure\SchoolLib::PROPERTIES_JSON[$module][$property]];
		}

		if(in_array($property, \structure\SchoolLib::PROPERTIES_JSON_USER[$module] ?? [], TRUE)) {
			return [self::ROLE_ACCOUNT, NULL];
		}

		return NULL;

	}

	/**
	 * Le rôle de chaque colonne de chaque module emporté par une copie, ce qui ne dépend d'aucune structure.
	 *
	 * Lève sur une colonne sans rôle : une colonne dont personne n'a dit ce qu'elle porte n'emporte rien.
	 *
	 * @return array<string, array<string, array{string, ?string}>>
	 */
	public static function getRoles(): array {
		return self::getRolesFor(self::RECIPIENT_COPY);
	}

	/**
	 * Le rôle de chaque colonne pour un destinataire. Sous la portabilité, un module réduit ne porte que les
	 * colonnes de sa liste positive, une déclaration de `PORTABILITY_PROPERTIES` passe avant toute autre, et un
	 * renvoi déclaré vers un module qui ne part plus, fermé à la publication, part vide comme un renvoi dérivé.
	 *
	 * @return array<string, array<string, array{string, ?string}>>
	 */
	private static function getRolesFor(string $recipient, bool $accounting = TRUE): array {

		$ranks = self::getModuleRanksFor($recipient, $accounting);
		$isPortability = ($recipient === self::RECIPIENT_PORTABILITY);

		if($isPortability) {

			$errors = self::checkPortabilityProperties(self::PORTABILITY_PROPERTIES);

			if($errors !== []) {
				throw new \Exception('Portability declarations do not apply: '.implode(', ', $errors));
			}

		}

		$declarations = self::getPropertiesDeclarations();
		$roles = [];

		foreach(self::getModules() as $module => $m) {

			if(self::isCarriedRank($ranks[$module]) === FALSE) {
				continue;
			}

			$properties = $m->getProperties();

			// La liste positive garde l'ordre du modèle, celui des colonnes de la tête.
			if($isPortability and isset(self::PORTABILITY_COLUMNS[$module])) {

				$unknown = array_diff(self::PORTABILITY_COLUMNS[$module], $properties);

				if($unknown !== []) {
					throw new \Exception('Properties '.$module.'::'.implode(', ', $unknown).' are listed for portability and do not exist');
				}

				$properties = array_values(array_intersect($properties, self::PORTABILITY_COLUMNS[$module]));

			}

			foreach($properties as $property) {

				$declaration = ($isPortability ? (self::PORTABILITY_PROPERTIES[$module][$property] ?? NULL) : NULL) ?? $declarations[$module][$property] ?? NULL;

				$role = self::getRole($m, $property, $declaration, $ranks);

				if($role === NULL) {
					throw new \Exception('Property '.$module.'::'.$property.' has no export role');
				}

				if(
					$isPortability and
					in_array($role[0], [self::ROLE_ELEMENT, self::ROLE_INTEGER, self::ROLE_JSON], TRUE) and
					($ranks[$role[1]] ?? self::RANK_OUT) === self::RANK_OUT
				) {
					$role = [self::ROLE_EMPTY, NULL];
				}

				$roles[$module][$property] = $role;

			}

		}

		return $roles;

	}

	/**
	 * Une structure part-elle en copie ? Seule une structure de formation ouverte : ni la structure
	 * réelle d'un utilisateur, ni un groupe, ni une structure fermée (décidé le 2026-11-18).
	 *
	 * La réponse vaut ce que valent les trois colonnes de l'élément reçu. `export()` ne la croit que sur une
	 * ligne qu'elle vient de relire.
	 */
	public static function acceptCopy(\structure\Structure $eStructure): bool {

		$eStructure->expects(['type', 'producerType', 'status']);

		return (
			$eStructure['type'] === \structure\Structure::PRODUCER and
			$eStructure['producerType'] === \structure\Structure::TRAINING and
			$eStructure['status'] === \structure\Structure::ACTIVE
		);

	}

	/**
	 * Lit une structure de formation et remet chaque part de l'envoi à `$send`, puis rend la tête :
	 *
	 * - `version` : la forme de l'envoi ;
	 * - `commit` : le code qui a lu, donné par l'appelant ;
	 * - `structure` : l'identifiant de la structure, et rien d'autre d'elle ;
	 * - `modules` : par module emporté, sa base (`BASE_COMMON` ou `BASE_STRUCTURE`), sa table et ses colonnes
	 *   dans l'ordre des valeurs d'une ligne, chacune `[propriété, type, rôle, module visé ou colonne du type]` ;
	 * - `accounts` : les identifiants de compte cités, sans aucune ligne de compte ;
	 * - `references` : par module de référentiel, les identifiants cités, que l'installation qui reçoit doit porter.
	 *
	 * Une part est le texte JSON de `[module, [ligne, …]]`, une ligne étant la liste des valeurs, chacune une
	 * chaine ou `NULL`. La tête ne se connait qu'après la dernière part : les comptes et les référentiels se
	 * relèvent en lisant.
	 *
	 * Tout se lit dans une seule transaction, que l'export ouvre lui-même en `REPEATABLE READ` et en lecture
	 * seule : l'instantané est celui de la première lecture, la relecture de la structure, et MySQL refuse toute
	 * écriture tant que cette transaction dure. Une transaction déjà ouverte par l'appelant aurait son propre instantané, pris
	 * avant et sous une isolation que l'export ne choisit pas : elle est refusée. `$send` ne touche pas davantage
	 * à celle de l'export : s'il la ferme ou en laisse une ouverte, l'envoi est refusé à la fin de la lecture, après
	 * que les parts lui ont été remises. Un destinataire ne fait donc rien d'une part avant la tête. Ce refus ne
	 * lit que la pile : un `$send` qui validerait puis rouvrirait une transaction la laisse au même compte et
	 * passe. La suite se lit alors hors de l'instantané, dans une transaction qui n'est plus en lecture seule,
	 * et la validation de la fin valide ce que `$send` y aurait écrit. Rien ici ne l'arrête, c'est
	 * `ExportSentinel::CALLERS` qui fait relire chaque appelant, donc chaque `$send`.
	 *
	 * @param \Closure(string): void $send
	 */
	public static function export(\structure\Structure $eStructure, string $commit, \Closure $send): array {

		$eStructure->expects(['id']);

		$structure = (int)$eStructure['id'];

		return self::readInSnapshot(fn(\Database $pdo) => self::read($pdo, $structure, self::RECIPIENT_COPY, $commit, NULL, NULL, $send));

	}

	/**
	 * Une structure part-elle vers son propriétaire ? Seul un producteur ouvert qui tient ses propres données :
	 * ni une structure de formation, qui ne part qu'en copie, ni une ferme école, copie commune à tout le site,
	 * ni la ferme projet d'un groupe, ni un groupe, une AMAP ou une boutique.
	 *
	 * La réponse vaut ce que valent les trois colonnes de l'élément reçu. `exportPortability()` ne la croit que
	 * sur une ligne qu'elle vient de relire.
	 */
	public static function acceptPortability(\structure\Structure $eStructure): bool {

		$eStructure->expects(['type', 'producerType', 'status']);

		return (
			$eStructure['type'] === \structure\Structure::PRODUCER and
			in_array($eStructure['producerType'], [\structure\Structure::TRAINING, \structure\Structure::SCHOOL, \structure\Structure::PROJECT], TRUE) === FALSE and
			$eStructure['status'] === \structure\Structure::ACTIVE
		);

	}

	/**
	 * Lit une structure pour son propriétaire, dans l'instantané et sous les gardes d'`export()`, avec les rangs
	 * et les rôles de la portabilité. `$eUserOwner` doit y être membre actif et administrateur de la structure,
	 * relu dans l'instantané. Chaque compte cité part en ligne `user\User` : sous son nom pour un membre, sous
	 * `ACCOUNT_OUT_NAME` pour les autres (`sendAccountsOut()`).
	 *
	 * `$begin` reçoit, avant la première part, la tête sans les comptes ni les référentiels : `version`,
	 * `structure`, et `modules` sous la forme de `export()`, dont chaque ligne d'une part suit les colonnes.
	 * Rend la même tête, complétée de `accounts`, `references`, et `skipped` : par module, le nombre de lignes
	 * écartées parce qu'elles renvoient vers une ligne absente sans pouvoir partir vide.
	 *
	 * @param \Closure(array): void $begin
	 * @param \Closure(string): void $send
	 */
	public static function exportPortability(\structure\Structure $eStructure, \user\User $eUserOwner, \Closure $begin, \Closure $send): array {

		$eStructure->expects(['id']);
		$eUserOwner->expects(['id']);

		$structure = (int)$eStructure['id'];
		$owner = (int)$eUserOwner['id'];

		return self::readInSnapshot(fn(\Database $pdo) => self::read($pdo, $structure, self::RECIPIENT_PORTABILITY, NULL, $owner, $begin, $send));

	}

	/**
	 * Ouvre l'instantané de lecture, y joue `$read`, et refuse la fin si le destinataire a touché à la
	 * transaction (voir `export()`).
	 *
	 * @param \Closure(\Database): array $read
	 */
	private static function readInSnapshot(\Closure $read): array {

		$mStructure = \structure\Structure::model();

		if($mStructure->inTransaction()) {
			throw new \Exception('Export cannot run inside an open transaction');
		}

		return \structure\StructureLib::keepConnection(function() use($mStructure, $read) {

			$pdo = $mStructure->pdo();

			// Sans `SESSION`, le réglage ne vaut que pour la transaction qui suit : la connexion retrouve le sien.
			$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

			$mStructure->beginTransaction();

			try {
				$head = $read($pdo);
			} catch(\Throwable $e) {
				// Vide la pile entière : une transaction que `$send` aurait ouverte avant de lever part avec.
				$mStructure->rollBack();
				throw $e;
			}

			// La pile ne dit que si une transaction est ouverte : vide ici, `$send` a validé ou annulé celle de
			// l'export, et tout ce qui s'est lu ensuite l'a été hors de son instantané.
			if($mStructure->inTransaction() === FALSE) {
				throw new \Exception('Export ends outside its transaction, closed by its recipient');
			}

			// La transaction de l'export, en lecture seule, n'a rien à annuler ni à valider : la valider la ferme.
			$mStructure->commit();

			if($mStructure->inTransaction()) {
				$mStructure->rollBack();
				throw new \Exception('Export ends inside a transaction left open by its recipient');
			}

			return $head;

		});

	}

	/**
	 * @param ?string $commit le code qui lit, que la tête d'une copie porte et que la portabilité ne dit pas
	 * @param ?int $owner le compte qui reçoit l'archive, sous la portabilité seule
	 * @param ?\Closure $begin ce qui reçoit la tête avant la première part, sous la portabilité seule
	 */
	private static function read(\Database $pdo, int $structure, string $recipient, ?string $commit, ?int $owner, ?\Closure $begin, \Closure $send): array {

		$isPortability = ($recipient === self::RECIPIENT_PORTABILITY);

		// L'élément de l'appelant n'a donné que son identifiant : ce qui autorise l'export est la ligne relue ici.
		$eStructure = \structure\Structure::model()
			->select(['id', 'type', 'producerType', 'status', 'version'])
			->whereId($structure)
			->get();

		if($eStructure->empty() or ($isPortability ? self::acceptPortability($eStructure) : self::acceptCopy($eStructure)) === FALSE) {
			throw new \Exception('Structure #'.$structure.' cannot be exported to '.($isPortability ? 'its owner' : 'a copy'));
		}

		$members = $isPortability ? self::getMembers($pdo, $structure, $owner) : NULL;

		// Migrer écrirait dans la base lue, et sous le code d'un export : une base en retard se refuse.
		if($eStructure['version'] % 10 !== 0 or $eStructure['version'] < \data\MigrateLib::VERSION * 10) {
			throw new \Exception('Structure #'.$structure.' has a database behind the code (version '.$eStructure['version'].')');
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$databaseStructure = \structure\StructureSetting::getDatabaseName($eStructure);
		$databaseCommon = \structure\Structure::model()->getDatabase();

		$accounting = ($isPortability === FALSE or self::hasAccountingTables($pdo, $databaseStructure));

		$ranks = self::getModuleRanksFor($recipient, $accounting);
		$manifest = self::getManifest();
		$roles = self::getRolesFor($recipient, $accounting);
		$polymorphic = self::POLYMORPHIC;

		$modules = [];
		$modulesReference = [];
		$columns = [];

		foreach(self::getModules() as $module => $m) {

			if($ranks[$module] === self::RANK_OUT) {
				continue;
			}

			// L'instantané est celui d'une connexion : un module servi par une autre se lirait hors de lui.
			if($m->pdo() !== $pdo) {
				throw new \Exception('Module '.$module.' is not read on the connection of the export');
			}

			// Une table de la base de structure se lit entière, hors des lignes qui suivent une ligne visée
			// (`getFollows()`) : seul le nom de sa base la borne.
			// La connexion rend la main sans rien poser quand une structure est déjà dite connectée, donc ce nom
			// se compare ici à celui de la structure relue, pour chaque module.
			$database = ($ranks[$module] === self::RANK_STRUCTURE) ? $databaseStructure : $databaseCommon;

			if($m->getDatabase() !== $database) {
				throw new \Exception('Module '.$module.' is read in '.$m->getDatabase().' instead of '.$database);
			}

			if($ranks[$module] === self::RANK_REFERENCE) {
				$modulesReference[$module] = $m;
				continue;
			}

			$modules[$module] = $m;
			$columns[$module] = self::getColumns($m, $roles[$module], $ranks, $polymorphic);

		}

		self::assertSchema($pdo, $modules);

		$state = [
			'structure' => $structure,
			'ranks' => $ranks,
			'polymorphic' => $polymorphic,
			'ids' => [],
			'idsReference' => [],
			'accounts' => [],
			'references' => [],
			'exportedAt' => \Clock::datetime(),
			'skippable' => [],
			'skip' => FALSE,
		];

		// Un enfant que le destinataire écarte ne se lit pas, et n'attend donc rien de son parent.
		$children = array_filter($manifest[self::RANK_CHILD], fn(string $module) => $ranks[$module] === self::RANK_CHILD, ARRAY_FILTER_USE_KEY);

		$follows = array_intersect_key(self::getFollows(), $modules);

		$conditions = self::readIds($pdo, $modules, $modulesReference, $columns, $children, $follows, $state);

		// Sous la portabilité, une ligne qui renvoie, sans pouvoir partir vide, vers une ligne qui ne part pas, une
		// donnée abîmée comme une ligne d'une autre structure, est écartée et comptée plutôt que de refuser l'archive :
		// seulement dans un module que rien d'emporté ne vise, sans quoi une autre ligne renverrait vers elle.
		if($isPortability) {

			foreach(array_keys($modules) as $module) {
				$state['skippable'][$module] = (array_key_exists($module, $state['ids']) === FALSE);
			}

		}

		$skipped = [];

		// Les noms des tables se composent avant la première part : la base d'un module se relit à chaque appel,
		// et ce que fait `$send` entre deux modules ne doit pas pouvoir la changer après la garde.
		$tables = array_map(fn(\ModuleModel $m) => self::getTable($pdo, $m), $modules);

		$partBytes = PortabilitySetting::$exportPartBytes;
		$head = array_map(fn(\ModuleModel $m) => self::getHeadModule($m, $ranks[$m->getModule()], $columns[$m->getModule()]), $modules);

		if($begin !== NULL) {
			$begin([
				'version' => self::VERSION,
				'structure' => $structure,
				'modules' => $head,
			]);
		}

		foreach($modules as $module => $m) {

			$table = $tables[$module];

			// Le poids d'une part se compte sur son texte entier, enveloppe et virgules comprises.
			$bytesEmpty = strlen(self::getPart($module, []));

			$lines = [];
			$bytes = $bytesEmpty;

			$skippable = ($state['skippable'][$module] ?? FALSE);
			$rows = 0;

			foreach(self::getRows($pdo, $m, $table, $columns[$module], $conditions[$module]) as $row) {

				$values = [];
				$state['skip'] = FALSE;
				$rows++;

				// Une ligne écartée ne cite rien : ce qu'elle relève se retire. Un ensemble à clés garde l'ordre
				// d'insertion, ce qu'elle ajoute est donc à la fin.
				if($skippable) {
					$accountsBefore = count($state['accounts']);
					$referencesBefore = array_map(count(...), $state['references']);
				}

				foreach($columns[$module] as $column) {
					$values[] = self::getValue($module, $column, $row, $state);
				}

				if($state['skip']) {

					$skipped[$module] = ($skipped[$module] ?? 0) + 1;

					$state['accounts'] = array_slice($state['accounts'], 0, $accountsBefore, TRUE);

					foreach($state['references'] as $target => $ids) {
						$state['references'][$target] = array_slice($ids, 0, $referencesBefore[$target] ?? 0, TRUE);
					}

					$state['references'] = array_filter($state['references'], fn(array $ids) => $ids !== []);

					continue;

				}

				$line = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

				if($lines !== [] and $bytes + strlen($line) + 1 > $partBytes) {
					$send(self::getPart($module, $lines));
					$lines = [];
					$bytes = $bytesEmpty;
				}

				$lines[] = $line;
				$bytes += strlen($line) + 1;

			}

			if($lines !== []) {
				$send(self::getPart($module, $lines));
			}

			// Une ligne qui n'a pas suivi sa ligne visée n'est pas lue : elle se compte par différence, dans l'instantané.
			if($isPortability and isset($follows[$module])) {

				$rowsOut = (int)$pdo->selectUnique('SELECT COUNT(*) FROM '.$table.' WHERE '.self::getConditionRank($ranks[$module], $structure)) - $rows;

				if($rowsOut > 0) {
					$skipped[$module] = ($skipped[$module] ?? 0) + $rowsOut;
				}

			}

		}

		$accounts = array_keys($state['accounts']);
		sort($accounts);

		if($isPortability) {
			self::sendAccountsOut($columns['user\User'], array_values(array_diff($accounts, array_keys($members))), $state['exportedAt'], $partBytes, $send);
		}

		$references = [];

		foreach($state['references'] as $module => $ids) {
			$references[$module] = array_keys($ids);
			sort($references[$module]);
		}

		ksort($references);

		return [
			'version' => self::VERSION,
			...($isPortability ? [] : ['commit' => $commit]),
			'structure' => $structure,
			'modules' => $head,
			'accounts' => $accounts,
			'references' => $references,
			...($isPortability ? ['skipped' => $skipped] : []),
		];

	}

	/**
	 * Les déclarations de la portabilité qui ne s'appliqueraient pas, `'<module>::<propriété>'`. Une déclaration
	 * cesse de s'appliquer sans bruit quand sa colonne est renommée, que son module ne part pas, ou qu'elle n'est
	 * pas dans la liste positive de son module : celle qui couvre un secret le laisserait partir sous le rôle que
	 * son modèle dérive, ou ne protégerait rien en le laissant croire. Les rangs sont ceux d'une structure qui a la
	 * comptabilité, la plus large.
	 *
	 * @param array<string, array<string, array>> $declarations
	 * @return string[]
	 */
	public static function checkPortabilityProperties(array $declarations): array {

		$modules = self::getModules();
		$ranks = self::getModuleRanksFor(self::RECIPIENT_PORTABILITY);
		$errors = [];

		foreach($declarations as $module => $properties) {

			foreach(array_keys($properties) as $property) {

				$applies = (
					isset($modules[$module]) and
					$modules[$module]->hasProperty($property) and
					$ranks[$module] !== self::RANK_OUT and
					(isset(self::PORTABILITY_COLUMNS[$module]) === FALSE or in_array($property, self::PORTABILITY_COLUMNS[$module], TRUE))
				);

				if($applies === FALSE) {
					$errors[] = $module.'::'.$property;
				}

			}

		}

		return $errors;

	}

	/**
	 * Un compte cité par une ligne de la structure sans y avoir d'adhésion, celui d'une personne partie de l'équipe
	 * ou d'un client, part en dernière part de `user\User`, sans son nom : la valeur citée reste celle de la base,
	 * et aucune clé unique qui porte un compte ne voit de doublon à l'arrivée.
	 *
	 * @param int[] $accounts
	 */
	private static function sendAccountsOut(array $columns, array $accounts, string $exportedAt, int $partBytes, \Closure $send): void {

		$bytesEmpty = strlen(self::getPart('user\User', []));
		$lines = [];
		$bytes = $bytesEmpty;

		foreach($accounts as $account) {

			$values = array_map(fn(array $column) => match($column['property']) {
				'id' => (string)$account,
				'lastName' => self::ACCOUNT_OUT_NAME,
				default => ($column['role'] === self::ROLE_EXPORTED_AT) ? $exportedAt : NULL,
			}, $columns);

			$line = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

			if($lines !== [] and $bytes + strlen($line) + 1 > $partBytes) {
				$send(self::getPart('user\User', $lines));
				$lines = [];
				$bytes = $bytesEmpty;
			}

			$lines[] = $line;
			$bytes += strlen($line) + 1;

		}

		if($lines !== []) {
			$send(self::getPart('user\User', $lines));
		}

	}

	/**
	 * La base de la structure porte-t-elle une table de la comptabilité ? Elles naissent à son ouverture
	 * (`\company\CompanyLib::initializeAccounting()`) : une seule suffit, et `assertSchema()` refuse ensuite une
	 * base où il en manque une autre. C'est la règle de `\company\CompanyLib::hasAccountingTables()`, privée et
	 * lue hors de l'instantané : celle-ci la lit sur la connexion de l'export.
	 */
	private static function hasAccountingTables(\Database $pdo, string $database): bool {

		$tables = [];

		foreach(self::getModules() as $m) {

			if(in_array($m->getPackage(), \structure\StructureSetting::getAccountingPackages(), TRUE)) {
				$tables[] = $pdo->api->quote($m->getTable());
			}

		}

		if($tables === []) {
			return FALSE;
		}

		return (int)$pdo->select('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '.$pdo->api->quote($database).' AND TABLE_NAME IN ('.implode(', ', $tables).')', \PDO::FETCH_NUM)->fetchColumn() > 0;

	}

	/**
	 * Les comptes des membres de la structure, quel que soit l'état de leur adhésion, relus dans l'instantané.
	 * Lève si `$owner` n'y est pas membre actif et administrateur : l'archive ne part qu'à son propriétaire. C'est
	 * la règle de `\structure\MemberLib::isAdmin()`, écrite ici sur la connexion de l'export pour être lue dans
	 * son instantané : qui change l'une change l'autre.
	 *
	 * @return array<int, true>
	 */
	private static function getMembers(\Database $pdo, int $structure, int $owner): array {

		$tableMember = self::getTable($pdo, \structure\Member::model());
		$tableRole = self::getTable($pdo, \structure\Role::model());

		$owners = $pdo->select(
			'SELECT COUNT(*) FROM '.$tableMember.' AS m INNER JOIN '.$tableRole.' AS r ON r.`id` = m.`role`'.
			' WHERE m.`structure` = '.$structure.' AND m.`user` = '.$owner.' AND m.`status` = '.$pdo->api->quote(\structure\Member::IN).
			' AND m.`structureStatus` = '.$pdo->api->quote(\structure\Member::ACTIVE).' AND r.`structure` = '.$structure.' AND r.`admin` = 1',
			\PDO::FETCH_NUM
		)->fetchColumn();

		if((int)$owners !== 1) {
			throw new \Exception('User #'.$owner.' does not own structure #'.$structure);
		}

		$members = [];

		foreach($pdo->select('SELECT DISTINCT `user` FROM '.$tableMember.' WHERE `structure` = '.$structure, \PDO::FETCH_NUM)->fetchAll() as [$user]) {
			$members[(int)$user] = TRUE;
		}

		return $members;

	}

	/**
	 * Ce que la tête dit de chaque module emporté, ce qui ne dépend d'aucune structure : l'installation qui reçoit
	 * un envoi le recalcule sur son propre code et le compare à la tête reçue.
	 *
	 * @return array<string, array{base: string, table: string, columns: array<array{string, string, string, ?string}>}>
	 */
	public static function getHeadModules(): array {

		$ranks = self::getModuleRanks();
		$roles = self::getRoles();

		$head = [];

		foreach(self::getModules() as $module => $m) {

			if(self::isCarriedRank($ranks[$module])) {
				$head[$module] = self::getHeadModule($m, $ranks[$module], self::getColumns($m, $roles[$module], $ranks, self::POLYMORPHIC));
			}

		}

		return $head;

	}

	/** `$columns` est le rendu de `getColumns()`, dont la tête ne garde que ce qui décrit une valeur de l'envoi. */
	private static function getHeadModule(\ModuleModel $m, string $rank, array $columns): array {

		return [
			'base' => ($rank === self::RANK_STRUCTURE) ? self::BASE_STRUCTURE : self::BASE_COMMON,
			'table' => $m->getTable(),
			'columns' => array_map(fn(array $column) => [$column['property'], $column['type'], $column['role'], $column['target']], $columns),
		];

	}

	/** Le texte d'une part, assemblé depuis des lignes déjà écrites en JSON : leur poids compté est celui qui part. */
	private static function getPart(string $module, array $lines): string {
		return '['.json_encode($module, JSON_THROW_ON_ERROR).',['.implode(',', $lines).']]';
	}

	/**
	 * Les colonnes d'un module emporté, dans l'ordre de son modèle, avec ce que la lecture doit savoir de chacune.
	 * Lève sur ce qu'une déclaration promet et que la colonne ne peut pas tenir : l'erreur se dit avant la
	 * première ligne lue, pas au milieu d'un envoi.
	 */
	private static function getColumns(\ModuleModel $m, array $roles, array $ranks, array $polymorphic): array {

		$module = $m->getModule();
		$columns = [];

		// Les colonnes sont celles qui ont un rôle, dans son ordre : celui du modèle, réduit par une liste positive.
		foreach($roles as $property => [$role, $target]) {

			$column = [
				'property' => $property,
				'type' => $m->getPropertyType($property),
				'role' => $role,
				'target' => $target,
				'null' => $m->isPropertyNull($property),
				'default' => NULL,
			];

			if($role === self::ROLE_EMPTY and $column['null'] === FALSE) {
				throw new \Exception('Property '.$module.'::'.$property.' leaves empty and is not nullable');
			}

			if($role === self::ROLE_DEFAULT) {
				$column['default'] = self::getDefault($m, $property);
			}

			if(in_array($role, [self::ROLE_ELEMENT, self::ROLE_INTEGER, self::ROLE_JSON], TRUE) and ($ranks[$target] ?? self::RANK_OUT) === self::RANK_OUT) {
				throw new \Exception('Property '.$module.'::'.$property.' refers to '.$target.', which is not exported');
			}

			if($role === self::ROLE_POLYMORPHIC) {

				if($m->hasProperty($target) === FALSE or isset($polymorphic[$module][$property]) === FALSE) {
					throw new \Exception('Property '.$module.'::'.$property.' is polymorphic and no table says what its type designates');
				}

				foreach($polymorphic[$module][$property] as $targets) {

					foreach($targets as $moduleTarget) {

						if(($ranks[$moduleTarget] ?? self::RANK_OUT) === self::RANK_OUT) {
							throw new \Exception('Property '.$module.'::'.$property.' refers to '.$moduleTarget.', which is not exported');
						}

					}

				}

			}

			$columns[] = $column;

		}

		return $columns;

	}

	/**
	 * La valeur par défaut du modèle, écrite comme une valeur lue en base : celle qu'un export pose dans la tête,
	 * et à laquelle un import compare ce qu'il reçoit.
	 */
	public static function getDefault(\ModuleModel $m, string $property): string {

		$value = $m->getDefaultValue($property);

		if(is_bool($value)) {
			return $value ? '1' : '0';
		}

		if(is_int($value) or is_string($value)) {
			return (string)$value;
		}

		throw new \Exception('Property '.$m->getModule().'::'.$property.' has no default value written as a value read from the database');

	}

	/** La table qualifiée par sa base : la connexion n'en a pas par défaut. */
	private static function getTable(\Database $pdo, \ModuleModel $m): string {
		return $pdo->api->field($m->getDatabase()).'.'.$pdo->api->field($m->getTable());
	}

	/**
	 * Refuse une base dont une table emportée n'a pas chaque colonne de son modèle : la lecture échouerait au
	 * milieu de l'envoi. Rien n'est migré ici.
	 *
	 * @param array<string, \ModuleModel> $modules
	 */
	private static function assertSchema(\Database $pdo, array $modules): void {

		$databases = [];

		foreach($modules as $m) {
			$databases[$m->getDatabase()] = TRUE;
		}

		$found = [];

		foreach(array_keys($databases) as $database) {

			$rows = $pdo->select('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '.$pdo->api->quote($database), \PDO::FETCH_NUM)->fetchAll();

			foreach($rows as [$table, $property]) {
				$found[$database][$table][] = $property;
			}

		}

		foreach($modules as $module => $m) {

			$propertiesModel = $m->getProperties();
			$propertiesTable = $found[$m->getDatabase()][$m->getTable()] ?? [];

			// Une table absente n'est pas un retard : le package n'a jamais été ouvert dans cette base.
			if($propertiesTable === []) {
				throw new \Exception('Table '.$m->getDatabase().'.'.$m->getTable().' of module '.$module.' does not exist');
			}

			if(self::acceptTable($propertiesModel, $propertiesTable) === FALSE) {
				throw new \Exception('Table '.$m->getDatabase().'.'.$m->getTable().' does not have the columns of module '.$module.', its database is behind the code');
			}

		}

	}

	/**
	 * Une table porte chaque propriété de son modèle. Une colonne en trop passe : un retrait se pousse en deux
	 * temps, la colonne quittant la table après le code, et l'export ne lit que les propriétés du modèle.
	 *
	 * @param string[] $propertiesModel
	 * @param string[] $propertiesTable
	 */
	public static function acceptTable(array $propertiesModel, array $propertiesTable): bool {
		return array_diff($propertiesModel, $propertiesTable) === [];
	}

	/**
	 * Ce qui borne la lecture de chaque module emporté, en conditions SQL, et les identifiants retenus de ceux
	 * qu'une autre ligne peut viser : c'est sur eux, lus une fois dans l'instantané, que se juge l'appartenance
	 * d'un renvoi à l'envoi, jamais par une relecture de la ligne visée.
	 *
	 * Un module commun se borne par sa colonne `structure`, un module d'une base de structure part entier, un
	 * module enfant suit les identifiants retenus de son parent. Un module qui suit la ligne qu'il vise
	 * (`getFollows()`) porte les deux bornes, celle de son rang et les identifiants retenus de la ligne visée. Tout
	 * identifiant entre dans le SQL par un entier.
	 *
	 * @param array<string, array{string, string}> $follows
	 * @return array<string, string[]> par module, les conditions à lire l'une après l'autre
	 */
	private static function readIds(\Database $pdo, array $modules, array $modulesReference, array $columns, array $children, array $follows, array &$state): array {

		$targeted = [];

		foreach($columns as $module => $list) {

			foreach($list as $column) {

				if(in_array($column['role'], [self::ROLE_ELEMENT, self::ROLE_INTEGER, self::ROLE_JSON], TRUE)) {
					$targeted[$column['target']] = TRUE;
				}

				if($column['role'] === self::ROLE_POLYMORPHIC) {

					foreach($state['polymorphic'][$module][$column['property']] as $targets) {

						foreach($targets as $moduleTarget) {

							$targeted[$moduleTarget] = TRUE;

							// Un identifiant qui se cherche dans plusieurs modules n'est celui du référentiel que
							// s'il y existe : ce référentiel-là se lit, les autres se croient sur leur clé étrangère.
							if($state['ranks'][$moduleTarget] === self::RANK_REFERENCE) {
								$state['idsReference'][$moduleTarget] = NULL;
							}

						}

					}

				}

			}

		}

		$parents = [];
		$own = self::getConditionsOwn($pdo, $modules, $state);

		// Un module qui suit garde la borne de structure de son rang : un enfant n'en a pas, et la condition propre
		// d'un module emporté sans colonne `structure` effacerait le suivi.
		foreach(array_keys($follows) as $module) {

			if(in_array($state['ranks'][$module], [self::RANK_STRUCTURE, self::RANK_COMMON], TRUE) === FALSE or isset($own[$module])) {
				throw new \Exception('Module '.$module.' follows a line and is not bound by its structure');
			}

		}

		foreach($children + $follows as $module => [$property]) {

			$parents[$module] = [$property, $modules[$module]->getPropertyToModule($property)];
			$targeted[$parents[$module][1]] = TRUE;

		}

		$conditions = [];
		$pending = $modules;

		// Un enfant attend les identifiants de son parent, qui peut être un enfant lui-même.
		while($pending !== []) {

			$count = count($pending);

			foreach($pending as $module => $m) {

				$rank = $state['ranks'][$module];

				if(isset($own[$module])) {
					$conditions[$module] = $own[$module];
				} else if($rank === self::RANK_CHILD or isset($follows[$module])) {

					[$property, $parent] = $parents[$module];

					if(isset($modules[$parent]) === FALSE) {
						throw new \Exception('Module '.$module.' follows '.$parent.', which is not exported');
					}

					if(array_key_exists($parent, $state['ids']) === FALSE) {
						continue;
					}

					$conditions[$module] = [];

					// Un identifiant de la ligne visée ne dit pas la structure de celle qui la suit : la ligne d'une autre
					// structure peut le porter, et seule la condition du rang l'écarte.
					$conditionRank = self::getConditionRank($rank, $state['structure']);

					foreach(array_chunk(array_keys($state['ids'][$parent]), self::PAGE_IDS) as $ids) {
						$conditions[$module][] = $conditionRank.' AND '.$pdo->api->field($property).' IN ('.implode(', ', array_map(intval(...), $ids)).')';
					}

				} else {
					$conditions[$module] = [self::getConditionRank($rank, $state['structure'])];
				}

				if(isset($targeted[$module])) {

					if($m->hasProperty('id') === FALSE) {
						throw new \Exception('Module '.$module.' is referred to and has no id');
					}

					$table = self::getTable($pdo, $m);

					$state['ids'][$module] = self::getIds($pdo, $table, $conditions[$module]);

					if($rank === self::RANK_COMMON and self::hasReferenceLines($m)) {
						$state['idsReference'][$module] = self::getIds($pdo, $table, ['`structure` IS NULL']);
					}

				}

				unset($pending[$module]);

			}

			if(count($pending) === $count) {
				throw new \Exception('Modules '.implode(', ', array_keys($pending)).' follow each other and none can be read first');
			}

		}

		foreach(array_keys($state['idsReference'], NULL, TRUE) as $module) {
			$state['idsReference'][$module] = self::getIds($pdo, self::getTable($pdo, $modulesReference[$module]), ['TRUE']);
		}

		return $conditions;

	}

	/** Ce qui borne un module par son seul rang. Un module enfant n'a pas de colonne `structure`, son parent le borne. */
	private static function getConditionRank(string $rank, int $structure): string {

		return match($rank) {
			self::RANK_COMMON => '`structure` = '.$structure,
			self::RANK_STRUCTURE, self::RANK_CHILD => 'TRUE',
		};

	}

	/**
	 * Les modules communs sans colonne `structure` que la portabilité emporte, et ce qui borne leurs lignes : la
	 * structure par son identifiant, les comptes par l'adhésion de chacun à la structure, quel qu'en soit l'état.
	 *
	 * @return array<string, string[]>
	 */
	private static function getConditionsOwn(\Database $pdo, array $modules, array $state): array {

		// Seule la portabilité les emporte.
		if(isset($modules['structure\Structure']) === FALSE) {
			return [];
		}

		return [
			'structure\Structure' => ['`id` = '.$state['structure']],
			'user\User' => ['`id` IN (SELECT `user` FROM '.self::getTable($pdo, $modules['structure\Member']).' WHERE `structure` = '.$state['structure'].')'],
		];

	}

	/**
	 * Les identifiants d'une table sous des conditions, lus par pages.
	 *
	 * @return array<int, true>
	 */
	private static function getIds(\Database $pdo, string $table, array $conditions): array {

		$ids = [];

		foreach($conditions as $condition) {

			$last = 0;

			do {

				$rows = $pdo->select('SELECT `id` FROM '.$table.' WHERE ('.$condition.') AND `id` > '.$last.' ORDER BY `id` LIMIT '.self::PAGE_IDS, \PDO::FETCH_NUM)->fetchAll();

				foreach($rows as [$id]) {
					$last = (int)$id;
					$ids[$last] = TRUE;
				}

			} while(count($rows) === self::PAGE_IDS);

		}

		return $ids;

	}

	/**
	 * Les lignes d'un module, par pages, chacune par propriété. Une colonne qui part vide ou à son défaut n'est
	 * pas lue : un secret ne quitte pas la base.
	 *
	 * Une table sans `id` se pagine par rang, sur un ordre que toutes ses colonnes fixent : dans l'instantané de
	 * la transaction, deux pages ne se chevauchent pas.
	 */
	private static function getRows(\Database $pdo, \ModuleModel $m, string $table, array $columns, array $conditions): \Generator {

		$expressions = [];

		foreach($columns as $column) {

			$field = $pdo->api->field($column['property']);

			$expressions[] = (in_array($column['role'], [self::ROLE_EMPTY, self::ROLE_DEFAULT, self::ROLE_EXPORTED_AT], TRUE) ? 'NULL' : self::getExpression($column['type'], $field)).' AS '.$field;

		}

		// L'ordre se dit sur la colonne de la table : sous son seul nom, `ORDER BY` prendrait la chaine que la
		// sélection en tire, et une page rangée « 10, 100, 11 » sauterait des lignes.
		$select = 'SELECT '.implode(', ', $expressions).' FROM '.$table.' AS t';
		$hasId = $m->hasProperty('id');
		$order = implode(', ', array_map(fn(string $property) => 't.'.$pdo->api->field($property), $m->getProperties()));

		foreach($conditions as $condition) {

			$last = 0;
			$offset = 0;

			do {

				if($hasId) {
					$sql = $select.' WHERE ('.$condition.') AND t.`id` > '.$last.' ORDER BY t.`id` LIMIT '.self::PAGE;
				} else {
					$sql = $select.' WHERE ('.$condition.') ORDER BY '.$order.' LIMIT '.self::PAGE.' OFFSET '.$offset;
				}

				$rows = $pdo->select($sql)->fetchAll();

				foreach($rows as $row) {

					if($hasId) {
						$last = (int)$row['id'];
					}

					yield $row;

				}

				$offset += self::PAGE;

			} while(count($rows) === self::PAGE);

		}

	}

	/**
	 * Les lignes de référentiel d'un module, pour leur envoi de nuit à l'installation qui reçoit les copies, lues
	 * comme celles d'une copie : par pages, dans l'ordre des identifiants, chaque valeur en chaine. La connexion est
	 * celle de l'appelant.
	 *
	 * @param array<string, string> $columns le type de chaque propriété lue, par propriété
	 */
	public static function getReferenceRows(\Database $pdo, \ModuleModel $m, array $columns, string $condition): \Generator {

		$read = [];

		foreach($columns as $property => $type) {
			$read[] = ['property' => $property, 'type' => $type, 'role' => self::ROLE_VALUE];
		}

		return self::getRows($pdo, $m, self::getTable($pdo, $m), $read, [$condition]);

	}

	/**
	 * Ce qui se lit en base pour une colonne, selon son type : tout sort en chaine, et un type que personne n'a
	 * rangé ici arrête l'export au lieu de partir dans une forme que l'import ne saurait pas relire.
	 */
	public static function getExpression(string $type, string $field): string {

		return match($type) {
			'binary32', 'point', 'polygon' => 'HEX('.$field.')',
			'bool', 'color', 'date', 'datetime', 'decimal', 'editor16', 'editor24', 'element32', 'email', 'enum', 'float32', 'fqn',
			'int8', 'int16', 'int24', 'int32', 'int64', 'ipv4', 'json', 'month', 'serial32', 'set', 'sid',
			'text8', 'text16', 'text24', 'text32', 'textFixed', 'time', 'url', 'week' => 'CAST('.$field.' AS CHAR)',
		};

	}

	/**
	 * Ce que vaut une colonne dans l'envoi, par son rôle. Un rôle que ce `match` ne connait pas arrête l'export :
	 * une colonne ne part jamais telle quelle faute d'avoir été lue.
	 *
	 * `$column` est une entrée de `getColumns()`, `$row` la ligne lue par propriété, et `$state` ce que la lecture
	 * sait de l'envoi : la structure, les rangs, les identifiants retenus, et les comptes et référentiels cités,
	 * qu'elle complète.
	 */
	public static function getValue(string $module, array $column, array $row, array &$state): ?string {

		$value = $row[$column['property']];

		return match($column['role']) {
			self::ROLE_ID, self::ROLE_VALUE, self::ROLE_HEX => $value,
			self::ROLE_STRUCTURE => self::getStructureValue($module, $column, $value, $state),
			self::ROLE_ACCOUNT => self::getAccountValue($module, $column, $value, $state),
			self::ROLE_ELEMENT, self::ROLE_INTEGER => self::getElementValue($module, $column, $value, [$column['target']], $state),
			self::ROLE_JSON => self::getJsonValue($module, $column, $value, $state),
			self::ROLE_POLYMORPHIC => self::getPolymorphicValue($module, $column, $value, $row, $state),
			self::ROLE_EMPTY => NULL,
			self::ROLE_DEFAULT => $column['default'],
			self::ROLE_EXPORTED_AT => $state['exportedAt'],
		};

	}

	/**
	 * Une ligne qui nomme une autre structure n'a rien à faire dans l'envoi, quelle que soit la requête qui l'a
	 * rendue. Dans une base de structure, la colonne peut être vide sur une ligne que la structure a reçue du
	 * référentiel : elle part ainsi.
	 */
	private static function getStructureValue(string $module, array $column, ?string $value, array $state): ?string {

		if($value === NULL and $state['ranks'][$module] === self::RANK_STRUCTURE and $column['null']) {
			return NULL;
		}

		if($value === NULL or (int)$value !== $state['structure']) {
			throw new \Exception('A line of '.$module.' belongs to another structure');
		}

		return $value;

	}

	/** Un compte cité part tel quel et se relève dans la tête ; la portabilité en emporte la ligne (`sendAccountsOut()`). */
	private static function getAccountValue(string $module, array $column, ?string $value, array &$state): ?string {

		if($value === NULL) {
			return NULL;
		}

		if($column['type'] === 'json') {

			foreach(self::getJsonIds($module, $column, $value) ?? [] as $id) {
				$state['accounts'][$id] = TRUE;
			}

		} else {
			$state['accounts'][(int)$value] = TRUE;
		}

		return $value;

	}

	/**
	 * Un renvoi vers une ligne qui n'est pas dans l'envoi part vide, et l'export s'arrête si la colonne ne
	 * l'accepte pas : l'identifiant désignerait, à l'arrivée, la ligne d'une autre copie.
	 *
	 * @param string[] $targets les modules où l'identifiant se cherche
	 */
	private static function getElementValue(string $module, array $column, ?string $value, array $targets, array &$state): ?string {

		if($value === NULL) {
			return NULL;
		}

		$has = FALSE;

		// Chaque module se lit, sans s'arrêter au premier qui répond : rien sur la ligne ne dit lequel est visé, et
		// un identifiant que la structure et le référentiel portent tous deux se relève aussi dans `references`.
		foreach($targets as $target) {

			if(self::hasId($target, (int)$value, $state)) {
				$has = TRUE;
			}

		}

		if($has) {
			return $value;
		}

		if($column['null'] === FALSE) {

			if($state['skippable'][$module] ?? FALSE) {
				$state['skip'] = TRUE;
				return NULL;
			}

			throw new \Exception('Property '.$module.'::'.$column['property'].' refers to line #'.(int)$value.', which is not exported, and cannot leave empty');
		}

		return NULL;

	}

	/**
	 * L'identifiant est-il dans l'envoi, ou dans le référentiel que l'installation qui reçoit porte ? Dans le second cas il
	 * se relève dans `references`.
	 */
	private static function hasId(string $target, int $id, array &$state): bool {

		if(isset($state['ids'][$target][$id])) {
			return TRUE;
		}

		// Un référentiel dont les identifiants n'ont pas été lus est visé par une clé étrangère, qui ne se relit pas.
		$isReference = array_key_exists($target, $state['idsReference']) ?
			isset($state['idsReference'][$target][$id]) :
			($state['ranks'][$target] === self::RANK_REFERENCE);

		if($isReference) {
			$state['references'][$target][$id] = TRUE;
		}

		return $isReference;

	}

	/**
	 * Les identifiants d'un `json` : une liste les porte en valeurs, un objet en clés. Toute autre forme arrête
	 * l'export, une déclaration qui ne décrit plus sa colonne ne se devine pas.
	 *
	 * @return ?int[] `NULL` pour un `json` qui vaut `null`
	 */
	private static function getJsonIds(string $module, array $column, string $value): ?array {

		$decoded = json_decode($value, FALSE, 512, JSON_THROW_ON_ERROR);

		if($decoded === NULL) {
			return NULL;
		}

		if(is_array($decoded)) {
			$candidates = $decoded;
		} else if(is_object($decoded)) {
			$candidates = array_keys(get_object_vars($decoded));
		} else {
			throw new \Exception('Property '.$module.'::'.$column['property'].' does not hold a list or an object of ids');
		}

		$ids = [];

		foreach($candidates as $candidate) {

			if(is_int($candidate) === FALSE and (is_string($candidate) === FALSE or ctype_digit($candidate) === FALSE)) {
				throw new \Exception('Property '.$module.'::'.$column['property'].' holds something else than ids');
			}

			$ids[] = (int)$candidate;

		}

		return $ids;

	}

	/**
	 * Un tableau d'identifiants perd ceux qui ne sont pas dans l'envoi, par exemple le catalogue d'une autre
	 * structure. Quand rien n'est retiré, le texte lu part tel quel.
	 */
	private static function getJsonValue(string $module, array $column, ?string $value, array &$state): ?string {

		if($value === NULL) {
			return NULL;
		}

		$ids = self::getJsonIds($module, $column, $value);

		if($ids === NULL) {
			return $value;
		}

		$idsOut = [];

		foreach($ids as $id) {

			if(self::hasId($column['target'], $id, $state) === FALSE) {
				$idsOut[$id] = TRUE;
			}

		}

		if($idsOut === []) {
			return $value;
		}

		$decoded = json_decode($value, FALSE, 512, JSON_THROW_ON_ERROR);
		$kept = [];

		if(is_array($decoded)) {

			foreach($decoded as $id) {

				if(isset($idsOut[(int)$id]) === FALSE) {
					$kept[] = $id;
				}

			}

		} else {

			foreach(get_object_vars($decoded) as $id => $content) {

				if(isset($idsOut[(int)$id]) === FALSE) {
					$kept[$id] = $content;
				}

			}

			// Un objet vidé de ses clés reste un objet.
			$kept = (object)$kept;

		}

		return json_encode($kept, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	}

	/** Le module d'un identifiant polymorphe se lit sur sa ligne ; un type que la table ne connait pas arrête l'export. */
	private static function getPolymorphicValue(string $module, array $column, ?string $value, array $row, array &$state): ?string {

		if($value === NULL) {
			return NULL;
		}

		$type = $row[$column['target']];
		$targets = $state['polymorphic'][$module][$column['property']][$type] ?? NULL;

		if($targets === NULL) {
			throw new \Exception('Property '.$module.'::'.$column['property'].' has a type no table declares');
		}

		return self::getElementValue($module, $column, $value, $targets, $state);

	}

}
?>
