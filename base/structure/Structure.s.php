<?php
namespace structure;

class StructureSetting extends \Settings {

	const INVITE_CUSTOMER_DELAY = 7;

	const CALENDAR_LIMIT = 20;

	const NEW_SEASON = 10;

	const PRODUCER_TYPES_COLLECTIVE = [Structure::PROJECT, Structure::SCHOOL];

	/**
	 * Les types qu'une ferme choisit pour elle-même, et non l'enum entier : PROJECT et SCHOOL sont posés
	 * par le groupe qui l'affilie, jamais postés. Un type ajouté au schéma et offert à l'écran se déclare
	 * ici, sans quoi build() le refuse.
	 */
	const PRODUCER_TYPES_CHOSEN = [Structure::REAL, Structure::TEST, Structure::LEARNER, Structure::INSTALLATION];

	/**
	 * L'accueil du compte cesse de proposer « À essayer » à une structure qui utilise déjà autant
	 * d'entrées du catalogue (`Structure::countStartedFeatures()`) : elle connaît le logiciel, la suite
	 * reste sur son tableau de bord (décidé le 2026-10-31).
	 */
	const START_HOME_LIMIT = 3;

	/**
	 * Le nombre d'adresses qu'un groupe invite à la fois depuis sa mise en route, comme pour les
	 * invitations à une collecte (`QuotationSetting::INVITATION_COMMUNITY`) : chaque adresse coûte
	 * ses lectures et un e-mail dans la même requête, au-delà l'envoi se fait en plusieurs fois.
	 */
	const INVITE_START_LIMIT = 50;

	/**
	 * Les identifiants réservés au décor des tests, que rien ne distingue en base d'une structure réelle.
	 * Jamais vide : un NOT IN sur une liste vide écarte toutes les lignes.
	 */
	const FIXTURE_STRUCTURES = [4, 5, 6, 8, 22, 50, 84, 87, 122, 164, 170, 173, 177, 208, 229, 265, 269, 283, 292, 315];

	/**
	 * Les fonctionnalités en bêta qu'une structure ayant souscrit un abonnement à l'offre Gestion ou Pilotage allume
	 * elle-même sur l'écran Fonctionnalités, une colonne `beta*` de `Feature` chacune. Une bêta qui sort d'essai
	 * quitte la liste, et sa colonne se retire par migration : aucune ne survit à sa bêta.
	 */
	const BETAS = ['betaDashboard'];

	const ROLE_FQNS_STAFF = ['advisor'];
	const ROLE_FQNS = ['admin', ...self::ROLE_FQNS_STAFF];

	const CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL = 1000;
	const CATEGORIE_JURIDIQUE_SARL = 5410;
	const CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION = 2300;
	const CATEGORIE_JURIDIQUE_SOCIETE_ANONYME = ['from' => 5410, 'to' => 5710];
	const CATEGORIE_GAEC = 6533;
	const CATEGORIE_EARL = 6598;
	const CATEGORIE_JURIDIQUE_AUTRE = 9999;
	const CATEGORIES_JURIDIQUES = [1000, 6598, 6533, self::CATEGORIE_JURIDIQUE_SARL, 5500, 5710, 6597, 6317, 2200, self::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION, 6318, 9999];
	const CATEGORIES_JURIDIQUES_FAMILLES = [54 => self::CATEGORIE_JURIDIQUE_SARL, 55 => 5500, 57 => 5710];

	const WALLET_CUSTOMER_CLASS = '41';
	const WALLET_GIFT_VOUCHER_CLASS = '6';

	// Dérivé à chaque lecture : une valeur posée au chargement du package dépendrait de l'ordre de chargement,
	// et tout réglage du package écrit avant Lime::setUrls() la figerait sans domaine.
	public static function communityDomain(): string {
		return 'reseau.'.\Lime::getDomain();
	}

	public static ?string $openMeteoKey = NULL;

	/**
	 * Le compte de dépôt du serveur de la démo, où la production publie chaque nuit les bases et les images de la
	 * démonstration (`DemoExportLib`) : le compte, l'hôte, et le chemin de la clé ssh propre à ce dépôt. Posé par le
	 * secret de la production seule. Laissé tel quel, la publication ne fait rien, ce qui permet de livrer le code
	 * avant que le serveur existe ; posé à moitié, elle lève. Lu par `DemoExportLib::getServer()` et nulle part ailleurs.
	 */
	public static array $demoServer = ['user' => NULL, 'hostname' => NULL, 'identity' => NULL];

	/**
	 * La veille du matin sur la nuit de la démo (`structure/cron/demo:watch`), allumée par le secret de la
	 * production une fois le serveur de la démo livré : avant, elle alerterait chaque matin sur un serveur absent.
	 */
	public static bool $demoWatch = FALSE;

	/**
	 * Les comptes de l'équipe qui entrent dans tout réseau et tout groupe de formation actif avec les droits d'un
	 * administrateur du groupe, qu'ils en soient membres ou non (`MemberLib::getVisitor()`). Seul un compte aussi dans
	 * `UserSetting::$admin` y entre. Posé par le secret de chaque installation et vide dans le dépôt, qui est
	 * publié : la liste dirait quels comptes ouvrent tous les groupes.
	 */
	public static array $visitorUsers = [];

	// Une clé tirée par `openssl rand -hex 32` fait 64 caractères ; la moitié écarte tout ce qui se tape à la main.
	const DEMO_WATCH_KEY_MIN = 32;

	private static bool $hasDemoWatchKey = FALSE;

	/**
	 * Pose la clé de la route `/structure/remote/demo` (`demo-watch`), depuis `secret.c.php`. Une valeur trop
	 * courte, une valeur de remplissage comme `[KEY]` comprise, retire la clé au lieu de la poser : une telle valeur
	 * se lit dans tout texte publié, et la clé elle-même ne se relit pas hors du cadriciel.
	 */
	public static function setDemoWatchKey(string $value): void {

		if(strlen($value) < self::DEMO_WATCH_KEY_MIN) {
			\Lime::setRemoteKey(DemoWatchLib::KEY, NULL);
			self::$hasDemoWatchKey = FALSE;
			return;
		}

		\Lime::setRemoteKey(DemoWatchLib::KEY, $value);
		self::$hasDemoWatchKey = TRUE;

	}

	public static function hasDemoWatchKey(): bool {
		return self::$hasDemoWatchKey;
	}

	// Versions des CGV et leur date d'entrée en vigueur, publiées avec les CGU (UserSetting::$tos). La dernière est
	// servie sous `main/document/cgv.pdf`, chacune des précédentes sous `main/document/v<numéro>/cgv.pdf`.
	public static array $terms = [
		1 => '2026-06-12',
		2 => '2026-11-16',
		3 => '2026-11-16',
	];

	// La date sous laquelle chaque version se cite, comme `UserSetting::$tosDatedAt`. Mêmes clés que `$terms`.
	public static array $termsDatedAt = [
		1 => '2026-06-12',
		2 => '2026-10-01',
		3 => '2026-11-16',
	];

	#[\ClosedSource]
	const API_STRUCTURE_BETA = [];

	// Les structures sans plafond d'appels d'API par jour en production, que `$apiUnlimited` reprend.
	#[\ClosedSource]
	const API_UNLIMITED_STRUCTURES = [];

	// Les réglages qui suivent portent ici la valeur de la production, et main/Lime.s.php pose celle du bac à
	// sable une fois le secret chargé (décidé le 2026-11-17). Aucun ne lit l'environnement dans sa déclaration : le
	// secret d'une installation écrit des propriétés de cette classe, et PHP évalue toutes ses déclarations à la
	// première écriture, donc avant que l'environnement soit forcément défini.

	// Les structures de la bêta de l'API sur cette installation, `API_STRUCTURE_BETA` par défaut. Vide sur le bac à
	// sable : la liste nomme des structures de la production, et les identifiants du bac à sable sont les siens.
	public static array $apiStructureBeta = self::API_STRUCTURE_BETA;

	// L'écriture de l'API ouverte à toute structure, sans attendre son ouverture générale
	// (`ApiSetting::IS_API_WRITE_ACTIVE`) : `Structure::acceptApiWrite()` la lit. Ouverte sur le bac à sable, où
	// l'API s'essaie.
	public static bool $apiWriteOpen = FALSE;

	// Une structure se crée sur place : `Structure::acceptCreate()` la lit. Fermée sur le bac à sable, où une
	// structure ne nait que par le canal de la production, jamais d'un compte sur place.
	public static bool $createOpen = TRUE;

	// L'identité légale se règle sur place : SIRET, raison sociale, adresse du siège, numéro de TVA. Fermée sur le
	// bac à sable (décidé le 2026-11-21), où chaque structure porte l'identité fictive que le canal lui donne
	// (`ChannelLib::updateStructureIdentity()`), qui ne se remplace pas par une vraie. Le pays reste à choisir tant
	// qu'il n'est pas vérifié. La lisent les listes d'écriture (`StructureLib::getPropertiesUpdate()` et
	// `getPropertiesLegal()`, `ConfigurationLib::getPropertiesVat()`, `Configuration::acceptUpdateVatNumber()`),
	// la mercuriale (`quotation\SuggestionLib::getIdentity()`), l'écran 1 de la comptabilité et les formulaires, qui
	// montrent alors l'identité sans champ.
	public static bool $legalOpen = TRUE;

	// Le module de gestion s'active sur une structure de test : `CompanySetting::isAccountingAvailable()` le lit, et
	// `Structure::acceptRealAccounting()` lui ferme alors la banque, les impôts et la lecture par IA du module, hors
	// import de ventes. Ouvert sur le bac à sable (décidé le 2026-11-21), où une structure nait de test par le canal.
	// Il vit ici et non dans `CompanySetting` parce que main/Lime.s.php, qui le pose, ne nomme pas le code fermé
	// (ClosedBoundarySentinel).
	public static bool $testAccountingOpen = FALSE;

	// Les sujets et réponses du décor que la communauté pose (`structure.applyFixtureForum`) : en dev seulement. Rien ne cache
	// leurs auteurs des listes du forum, et le décor monte aussi en production, où ils deviendraient publics à
	// l'ouverture de la communauté. Une closure et non une constante, pour qu'un test éprouve le côté fermé.
	public static \Closure $fixtureForum;

	/**
	 * Les structures qui n'ont pas de plafond d'appels d'API par jour (décidé le 2026-11-06) : le réseau
	 * des tutoriels de Ouvretaferme (`LearningSetting::$structureTutorial`), qui y porte la documentation
	 * du logiciel et la reprend en entier d'un seul portage. Lue en tête du résolveur de `main/Lime.s.php`, avant
	 * l'abonnement. Elle ne lève que le plafond du jour : ceux de la seconde et de la minute du cadriciel
	 * (`ApiSetting::RATE_LIMIT_SECOND` et `RATE_LIMIT_MINUTE`) restent ceux de toute structure, et la porte
	 * de l'abonnement reste la même. `API_UNLIMITED_STRUCTURES` par défaut. Une propriété et non une
	 * constante : un test y pose une structure du décor, ou la vide.
	 */
	public static array $apiUnlimited = self::API_UNLIMITED_STRUCTURES;

	/**
	 * Les fermes école, désignées par constante de déploiement et non découvertes par requête.
	 *
	 * ⚠️ Une structure `SCHOOL` absente de cette liste **n'existe pour personne** : ni les écrans
	 * qui la montrent, ni les droits qui l'ouvrent, ni le script qui la met à jour. C'est voulu —
	 * une ferme école se pose par l'équipe, pas par un geste du produit — mais il faut que ce soit
	 * vrai des deux côtés, sinon on fabrique une ferme copiée et invisible.
	 *
	 * Elle est lue depuis `canRead()` et `canWrite()`, donc des centaines de fois par page : une
	 * requête à cet endroit, fût-elle mémoïsée, n'a pas sa place dans un chemin de droits.
	 *
	 * ⚠️ Un identifiant n'entre dans cette liste qu'une fois vérifié libre en production, **l'id 1
	 * étant réservé à la démo** : un id déjà pris désignerait une ferme réelle et ouvrirait ses
	 * données à tout organisme de formation.
	 *
	 * Chaque entrée porte les deux bornes de la copie, et elles sont ici plutôt qu'en paramètre du
	 * script parce qu'elles décrivent la ferme et non l'exécution : un rejeu doit rendre le même
	 * contenu que le précédent, ce qu'un argument de ligne de commande ne garantit pas.
	 *
	 * - `salesUntil` : dernière date de livraison agrégée. Elle existe parce que les ventes d'une
	 *   ferme réelle continuent d'arriver, et qu'une ferme école dont la dernière semaine bouge
	 *   sans prévenir n'est pas un support d'enseignement stable ;
	 * - `source` : la ferme réelle recopiée. Elle est aussi posée sur `structure.source` au premier
	 *   passage, mais elle est déclarée ici pour que la création d'une ferme école ne demande rien
	 *   d'autre que cette entrée ;
	 * - `name` et `logo` : l'identité de la ferme école. Elle ne se copie pas — ce serait celle de
	 *   la ferme réelle — et elle ne se laisse pas au défaut, une ferme sans nom ni logo n'ayant
	 *   pas l'air d'une ferme. Le chemin du logo part de `Lime::getPath()`, soit `ouvretaferme/` ;
	 * - `seasonFirst` / `seasonLast` : l'intervalle de saisons copié. ⚠️ Il s'arrête à la dernière
	 *   saison qui porte vraiment quelque chose, et non à celle que la source déclare : sans
	 *   adhésion, `MemberLib::getDynamicSeason()` retombe sur `seasonLast`
	 *   (`structure/lib/Member.l.php:401`), si bien qu'un visiteur atterrissait sur une saison
	 *   vide. Mesuré le 2026-09-05 : 2027 ne portait que 3 séries et aucun rapport sur l'une des
	 *   sources, 5 séries et aucune vente sur l'autre. Ce que la borne coûte est donc ces quelques séries,
	 *   et ce qu'elle évite est un écran vide à l'ouverture ; Sept tables des paquets
	 *   copiés portent une colonne `season` — `series`, `seriesCultivation`, `seriesPlace`,
	 *   `seriesRepeat`, `seriesTask`, `mapDraw`, `plantForecast` —
	 *   et la borne s'applique à toutes ensemble, sinon une culture survivrait à sa série.
	 */
	#[\ClosedSource]
	const SCHOOL_STRUCTURES = [];

	// La base commune du bac à sable, que main/Lime.s.php rattache aux packages hors structure.
	const SANDBOX_DATABASE = 'sandbox_ouvretaferme';

	/**
	 * La base d'une structure. `$isDemo` nomme, depuis la production, celle que la structure a dans la démo.
	 * L'environnement est un argument pour qu'un test rende le nom de chaque installation, LIME_ENV étant fixée
	 * par la sienne (base/structure/test/DatabaseName.t.php).
	 */
	public static function getDatabaseName(\structure\Structure $eStructure, bool $isDemo = FALSE, bool $isBlank = FALSE, string $environment = LIME_ENV): string {

		if(OTF_BLANK or $isBlank) {
			return match($environment) {
				ENV_DEV => 'dev_',
				ENV_PROD, ENV_DEMO, ENV_YESTERDAY => '',
				ENV_SANDBOX => 'sandbox_'
			}.'blank_structure_'.$eStructure['id'];
		}

		if($isDemo) {
			return 'demo_structure_'.$eStructure['id'];
		}

		return self::getDatabasePrefix($environment).'structure_'.$eStructure['id'];
	}

	/**
	 * Ce qui précède `structure_<id>` dans le nom des bases de structure d'une installation. Le motif des droits
	 * du compte MySQL de lecture le lit aussi (`\agent\QuerySecretLib::getFamily()`), sans passer par un élément :
	 * un préfixe écrit à deux endroits laisserait un jour ce compte lire les bases d'une autre installation.
	 */
	public static function getDatabasePrefix(string $environment = LIME_ENV): string {

		return match($environment) {
			ENV_DEV => 'dev_',
			ENV_PROD, ENV_YESTERDAY => '', // hier restaure la sauvegarde de la production sur son propre serveur MySQL
			ENV_DEMO => 'demo_',
			ENV_SANDBOX => 'sandbox_'
		};

	}

	// L'export public retire l'application accounting de Lime::setApps().
	public static function hasAccountingApp(): bool {
		return in_array('accounting', \Lime::getApps(), TRUE);
	}

	// L'export public retire l'application commercialisation de Lime::setApps().
	public static function hasCommercialisationApp(): bool {
		return in_array('commercialisation', \Lime::getApps(), TRUE);
	}

	// L'export public retire le package analyze, qui croise les cultures et les ventes.
	public static function hasAnalyzePackage(): bool {
		return \Package::exists('analyze');
	}

	// L'export public retire le package subscription : le logiciel s'y installe sans abonnement.
	public static function hasSubscriptionPackage(): bool {
		return \Package::exists('subscription');
	}

	// L'export public retire le package presentation : le logiciel s'y installe sans site de présentation.
	public static function hasPresentationPackage(): bool {
		return \Package::exists('presentation');
	}

	// L'export public retire le package admin : ni statistiques du parc ni instantané des structures comptables.
	public static function hasAdminPackage(): bool {
		return \Package::exists('admin');
	}

	// L'export public retire le package mail : les e-mails partent sans être enregistrés, ni contacts ni suivi de remise.
	public static function hasMailPackage(): bool {
		return \Package::exists('mail');
	}

	// L'export public retire le package aid : ni outil des aides agricoles, ni veille de son catalogue.
	public static function hasAidPackage(): bool {
		return \Package::exists('aid');
	}

	// L'export public retire l'application community : ni forum, ni exploration, ni modération.
	public static function hasForumPackage(): bool {
		return \Package::exists('forum');
	}

	public static function getStartPackages(): array {

		$packages = ['securing', 'invoicing', 'notification', 'note', 'dashboard', 'hr', 'website', 'plant', 'work', 'sequence', 'map', 'toolbox', 'series', 'gallery', 'planning', 'pdp', 'thirdParty', 'help', 'external', 'projection', 'loan'];

		if(self::hasAccountingApp() === FALSE) {
			$packages = array_values(array_diff($packages, ['invoicing', 'pdp', 'thirdParty', 'help', 'projection', 'loan']));
		}

		if(self::hasCommercialisationApp() === FALSE) {
			$packages = array_values(array_diff($packages, ['external']));
		}

		// L'export public retire le connecteur de la plateforme agréée
		if(\Package::exists('pdp') === FALSE) {
			$packages = array_values(array_diff($packages, ['pdp']));
		}

		return $packages;

	}

	public static function getAccountingPackages(): array {

		if(self::hasAccountingApp()) {
			return ['account', 'asset', 'bank', 'financialYear', 'journal', 'overview', 'preaccounting', 'proof', 'taxReturn', 'vat', 'cash', 'edi', 'fees'];
		} else {
			return [];
		}

	}

	public static function getPackages(): array {
		return array_merge(self::getStartPackages(), self::getAccountingPackages());
	}

}

StructureSetting::$fixtureForum = fn(): bool => match(LIME_ENV) {
	ENV_DEV => TRUE,
	ENV_PROD, ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => FALSE
};
?>
