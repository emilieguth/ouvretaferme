<?php
Lime::setApps(['framework', 'agora', 'main', 'base', 'commercialisation', 'internal', 'production', 'crop', 'accounting']);

L::setLang('fr_FR');
L::setVariables([
	'siteName' => 'Ouvretaferme',
]);

Lime::setName('Ouvretaferme');

if(LIME_HOST !== NULL) {
	define('OTF_BLANK', FALSE);
} else {
	// Un import à blanc rejoue une reprise sur la copie de la base d'une structure. Lu seulement hors
	// d'une requête HTTP, qu'aucune variable d'environnement ne peut donc faire passer à blanc.
	define('OTF_BLANK', getenv('OTF_BLANK') === '1');
}

// L'ancienne adresse de la démo, sous-domaine demo. du site, que la production et les postes reçoivent encore :
// elle renvoie à la démo, avant le secret, puisque la démo est une installation à part et que cet hôte n'en est pas une.
// L'adresse est écrite ici en clair, OTF_DEMO_URL ne se définissant qu'après le secret.
if(LIME_HOST !== NULL and str_starts_with(LIME_HOST, 'demo.')) {
	header('Location: https://www.testerouvretaferme.org'.$_SERVER['REQUEST_URI'], TRUE, 301);
	exit;
}

// L'installation de la démo, à côté de ENV_DEV et ENV_PROD que déclare framework/lime.php : avant le secret, qui
// peut ainsi la nommer. Une installation neuve se déclare ici, et prend sa clé dans Lime::setUrls().
define('ENV_DEMO', 'demo');

// Le bac à sable, une installation ordinaire à plusieurs structures, sur ses propres bases : on y essaie l'API et
// on y reçoit des copies de structures de formation (décidé le 2026-11-17).
define('ENV_SANDBOX', 'sandbox');

// Hier, la production de la veille restaurée chaque nuit sur son serveur, coupée : mêmes bases et mêmes identifiants
// que la production, tout ce qu'on y écrit disparait à la restauration suivante (décidé le 2026-11-26). Là où un
// bras distingue la production d'une copie fictive, hier prend celui de la production ; là où il distingue ce qui
// sort vers le monde de ce qui est coupé, hier prend celui qui est coupé.
define('ENV_YESTERDAY', 'yesterday');

// Le secret déclare l'environnement de la machine et, sur une installation qui le demande, pose le verrou de
// l'instance : tout ce qui suit lit l'un et l'autre.
// Il vient après les variables de langue, que ses réglages lisent déjà, et avant OTF_DEMO, qui découle de
// l'environnement qu'il déclare.
require_once Lime::getPath().'/secret.c.php';

// L'installation de la démo, en HTTP comme en ligne de commande : ses crons et data/upgrade y visent les bases demo_.
define('OTF_DEMO', LIME_ENV === ENV_DEMO);

// Hors dev et prod, une installation sert des données copiées ou jetables, qui ne doivent rien envoyer à
// personne : elle ne démarre que si son secret a posé le verrou, qu'aucun réglage ne retire ensuite.
if(in_array(LIME_ENV, [ENV_DEV, ENV_PROD], TRUE) === FALSE and \main\MainSetting::isCutOff() === FALSE) {
	throw new Exception('Installation '.LIME_ENV.' without \main\MainSetting::cutOff() in its secret.c.php');
}

if(\user\UserSetting::acceptAdmin(LIME_ENV, \user\UserSetting::$admin) === FALSE) {
	throw new Exception('Installation '.LIME_ENV.' with \user\UserSetting::$admin in its secret.c.php');
}

Lime::setUrls([
	ENV_DEV => 'http://www.dev-ouvretaferme.org',
	ENV_PROD => 'https://www.ouvretaferme.org',
	ENV_DEMO => 'https://www.testerouvretaferme.org',
	ENV_SANDBOX => 'https://www.bougetaferme.org',
	ENV_YESTERDAY => 'https://www.hiersurouvretaferme.org'
]);

// circuitscourts.fr, servi par la même application avec sa propre session (commercialisation/local).
Lime::setSessionHosts([
	ENV_DEV => ['www.dev-circuitscourts.fr'],
	ENV_PROD => ['www.circuitscourts.fr']
]);

// Le modèle 3D téléversé, à la place de l'avatar composé ou d'un élément du décor : ouvert à tous par
// TRUE, ou aux membres des structures d'une liste. Il se lit par deux closures, `UserSetting::$avatarUpload`
// et `MapSetting::$decorUploadEnabled`, qu'un test repose pour l'éprouver fermé.
define('FEATURE_UPLOAD_MODEL', TRUE);

// L'émission des notifications les lit en cron et en test, hors d'une page : donc hors de Page::construct().
define('FEATURE_NOTIFICATION', TRUE);
define('FEATURE_PILOTAGE', TRUE);

// Hors de Page::construct() : common() peut lever une action (sélection de structure d'une
// adresse en /x/, maintenance) avant la fin du constructeur, et le gabarit global en lit certains.
define('FEATURE_ACCOUNTING_ACCRUAL', FALSE);
define('FEATURE_SYSTEM_PROMO', TRUE);
define('FEATURE_SURVEY', TRUE);
define('FEATURE_BETA_AMAP', TRUE);
define('FEATURE_QUOTATION_VARIATION', FALSE);
define('FEATURE_TRAINING', TRUE);
// La date à partir de laquelle la colonne « Écart n-1 » du détail mensuel
// s'affiche. Elle compare un mois à son homologue de l'année précédente : tant
// que les relevés de prix n'ont pas douze mois d'arrêtés derrière eux, la colonne ne
// contient que des tirets et occupe la place d'une information.
define('FEATURE_QUOTATION_PREVIOUS', '2027-02-01');

switch(LIME_ENV) {

	case ENV_PROD :
	case ENV_DEMO :
	case ENV_SANDBOX :
	case ENV_YESTERDAY :

		\dev\DevSetting::$minify = TRUE;
		// La version des assets est fournie par asset.c.php, régénéré par .github/workflows/asset.yml

		Database::setPackages([
			'dev' => 'ouvretaferme',
			'shop' => 'ouvretaferme',
			'amap' => 'ouvretaferme',
			'pass' => 'ouvretaferme',
			'util' => 'ouvretaferme',
			'session' => 'ouvretaferme',
			'mail' => 'ouvretaferme',
			'user' => 'ouvretaferme',
			'media' => 'ouvretaferme',
			'notification' => 'ouvretaferme',
			'block' => 'ouvretaferme',
			'queue' => 'ouvretaferme',
			'portability' => 'ouvretaferme',
			'payment' => 'ouvretaferme',
			'ediRegister' => 'ouvretaferme',
			'stripe' => 'ouvretaferme',
			'sumup' => 'ouvretaferme',
			'zoom' => 'ouvretaferme',
			'storage' => 'ouvretaferme',
			'structure' => 'ouvretaferme',
			'aid' => 'ouvretaferme',
			'analyze' => 'ouvretaferme',
			'product' => 'ouvretaferme',
			'catalog' => 'ouvretaferme',
			'quotation' => 'ouvretaferme',
			'selling' => 'ouvretaferme',
			'external' => 'ouvretaferme',
			'local' => 'ouvretaferme',
			'reference' => 'ouvretaferme',
			'sandbox' => 'ouvretaferme',
			'network' => 'ouvretaferme',

			'main' => 'ouvretaferme',
			'learning' => 'ouvretaferme',
			'subscription' => 'ouvretaferme',
			'partner' => 'ouvretaferme',
			'admin' => 'ouvretaferme',
			'training' => 'ouvretaferme',

			'securing' => 'ouvretaferme',
			'api' => 'ouvretaferme',
			'communication' => 'ouvretaferme',
			'data' => 'ouvretaferme',
			'migration' => 'ouvretaferme',
			'aggregate' => 'ouvretaferme',
			'security' => 'ouvretaferme',
			'agent' => 'ouvretaferme',
			'forum' => 'ouvretaferme',
			'moderation' => 'ouvretaferme',
			'project' => 'ouvretaferme',
			'build' => 'ouvretaferme',

			'company' => 'ouvretaferme',
			'account' => 'ouvretaferme',
			'financialYear' => 'ouvretaferme',

		]);

		break;

	case ENV_DEV :

		\dev\DevSetting::$minify = FALSE;
		Database::setDebug(get_exists('sql'));

		Database::setPackages([
			'dev' => 'dev_ouvretaferme',
			'shop' => 'dev_ouvretaferme',
			'amap' => 'dev_ouvretaferme',
			'pass' => 'dev_ouvretaferme',
			'util' => 'dev_ouvretaferme',
			'session' => 'dev_ouvretaferme',
			'mail' => 'dev_ouvretaferme',
			'user' => 'dev_ouvretaferme',
			'media' => 'dev_ouvretaferme',
			'notification' => 'dev_ouvretaferme',
			'block' => 'dev_ouvretaferme',
			'queue' => 'dev_ouvretaferme',
			'portability' => 'dev_ouvretaferme',
			'payment' => 'dev_ouvretaferme',
			'ediRegister' => 'dev_ouvretaferme',
			'stripe' => 'dev_ouvretaferme',
			'sumup' => 'dev_ouvretaferme',
			'zoom' => 'dev_ouvretaferme',
			'storage' => 'dev_ouvretaferme',
			'structure' => 'dev_ouvretaferme',
			'aid' => 'dev_ouvretaferme',
			'analyze' => 'dev_ouvretaferme',
			'product' => 'dev_ouvretaferme',
			'catalog' => 'dev_ouvretaferme',
			'quotation' => 'dev_ouvretaferme',
			'selling' => 'dev_ouvretaferme',
			'external' => 'dev_ouvretaferme',
			'local' => 'dev_ouvretaferme',
			'reference' => 'dev_ouvretaferme',
			'sandbox' => 'dev_ouvretaferme',
			'network' => 'dev_ouvretaferme',
			'cash' => 'dev_ouvretaferme',

			'main' => 'dev_ouvretaferme',
			'learning' => 'dev_ouvretaferme',
			'subscription' => 'dev_ouvretaferme',
			'partner' => 'dev_ouvretaferme',
			'admin' => 'dev_ouvretaferme',
			'training' => 'dev_ouvretaferme',

			'communication' => 'dev_ouvretaferme',
			'data' => 'dev_ouvretaferme',
			'migration' => 'dev_ouvretaferme',
			'aggregate' => 'dev_ouvretaferme',
			'security' => 'dev_ouvretaferme',
			'agent' => 'dev_ouvretaferme',
			'forum' => 'dev_ouvretaferme',
			'moderation' => 'dev_ouvretaferme',
			'project' => 'dev_ouvretaferme',
			'build' => 'dev_ouvretaferme',
			'api' => 'dev_ouvretaferme',
			'securing' => 'dev_ouvretaferme',

			'company' => 'dev_ouvretaferme',
			'account' => 'dev_ouvretaferme',
			'financialYear' => 'dev_ouvretaferme',

		]);

		// Une sentinelle tournée sur la copie publiée laisse dormir les déclarations qui nomment ce que l'export a retiré.
		// L'export retire deux répertoires privés et en réécrit une partie à leur chemin : `.github/`, remplacé par celui du
		// dépôt public (`.claude/open-source/public`), et `.claude/`, où le kit (`.claude/open-source/kit.py`) écrit les
		// consignes et les outils que lit la revue d'une contribution. Un fichier de ces deux répertoires présent sur le
		// disque est donc un fichier publié, que SentinelLib::isExport() ne doit pas compter comme privé, et un fichier
		// absent reste un chemin retiré.
		\dev\SentinelLib::setExportPrivate(fn(string $path): bool => \main\MainSetting::isExportPrivate($path) and ((str_starts_with($path, '.github/') or str_starts_with($path, '.claude/')) and is_file(LIME_DIRECTORY.'/'.$path)) === FALSE);

		// Lu avant toute connexion : StructureLib::connectDatabase() réécrit ces rattachements en place.
		$packages = Database::getPackages();
		$devAccessToken = \api\ApiSetting::$devAccessToken;

		\dev\TestLib::addReset(function() use($devAccessToken) {
			\api\ApiSetting::$devAccessToken = $devAccessToken;
		});

		// Le compte d'API revient à sa déclaration avant chaque fichier, comme le jeton de dev, ou au compte d'API du
		// décor dans la copie publique, qui la reçoit vide (`ApiUserFixture`). Chargé dans la remise, que seuls les
		// tests jouent, et non à chaque requête.
		$apiUserId = \user\UserSetting::$apiUserId;

		\dev\TestLib::addReset(function() use($apiUserId) {
			require_once __DIR__.'/../base/structure/test/ApiUserFixture.php';
			\structure\ApiUserFixture::reset($apiUserId);
		});

		\dev\TestLib::addReset(fn() => \user\ConnectionLib::setOnline(new \user\User(), byToken: FALSE));
		// La borne d'un appel de l'API vaut pour sa requête, que la ligne de commande ne termine pas : levée entre deux cas
		\dev\TestLib::addReset(fn() => \user\ConnectionLib::unrestrict(), \dev\TestLib::METHOD);
		\dev\TestLib::addReset(fn() => \structure\StructureLib::disconnectDatabase($packages));

		// Avant chaque test : son rollback ne défait pas ce que les tables de réglages ont mémoïsé dans sa
		// transaction, et une écriture oubliée par le Lib se remémoïse à la lecture suivante. Seules les classes
		// déjà chargées peuvent avoir mémoïsé, d'où le parcours des classes déclarées.
		\dev\TestLib::addReset(function() {

			foreach(get_declared_classes() as $class) {
				if(in_array(\structure\ConfLib::class, class_uses($class), TRUE)) {
					$class::forgetAll();
				}
			}

		}, \dev\TestLib::METHOD);

		// Un renommage de fichier n'est pas annulé avec la transaction d'un test : chaque fichier de test de la communauté
		// rend le dossier privé de ses photos comme il l'a trouvé.
		foreach(\main\ForumLib::getTestFileChecks() as [$packages, $start]) {
			\dev\TestLib::addFileCheck($packages, $start);
		}

		break;

}

// La démo lit les rattachements de la production, puis les reporte tous sur sa base commune : ici et non dans
// une page, pour que ses crons, data/upgrade et les routes qui quittent common() avant la session en héritent.
if(OTF_DEMO) {
	RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_DEMO]);
	\structure\DemoLib::activate();
	\user\UserSetting::$accountOpen = FALSE;
	\main\MainSetting::$demoBand = TRUE;
}

// Le bac à sable lit aussi les rattachements de la production, tous sur la base commune à cet instant, et les
// porte sur la sienne. Chaque structure y garde sa base, que StructureLib::connectDatabase() rattache ensuite.
if(LIME_ENV === ENV_SANDBOX) {

	RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_SANDBOX]);

	\structure\StructureLib::setCommonDatabase(\structure\StructureSetting::SANDBOX_DATABASE);

	// Posés ici et non dans leur déclaration, qui ne peut pas lire l'environnement (base/structure/Structure.s.php)
	\structure\StructureSetting::$apiStructureBeta = [];
	\structure\StructureSetting::$apiWriteOpen = TRUE;
	\structure\StructureSetting::$createOpen = FALSE;
	\structure\StructureSetting::$legalOpen = FALSE;
	\structure\StructureSetting::$testAccountingOpen = TRUE;
	\structure\StructureSetting::$apiUnlimited = [];
	\main\MainSetting::$anonymousOpen = FALSE;
	\main\MainSetting::$anonymousMobileOpen = TRUE;
	\main\MainSetting::$sandboxBand = TRUE;
	\main\MainSetting::$homeExtrasOpen = FALSE;
	\user\UserSetting::$accountOpen = FALSE;

	// L'appli Android de recette de la caisse y reçoit sa connexion (décidé le 2026-12-07). L'empreinte est celle d'une
	// clé de test, publique par nature : tout assetlinks.json la montre.
	\main\MainSetting::$mobileAndroidFingerprints = ['86:FF:12:99:06:F5:EA:DB:C2:CB:EA:49:7E:E4:25:EE:1B:8E:74:38:1F:F8:3F:7D:DE:6F:80:5A:60:24:C1:9F'];

	// Une intégration s'y met au point en rejouant ses appels : la minute et le jour y valent dix fois ceux de la
	// production (décidé le 2026-11-20)
	\api\ApiSetting::setRateLimitFactor(10);

}

// Hier garde les rattachements de la production, et le Redis de son serveur sans préfixe, seule installation qui s'y trouve, et ses réglages
// d'API : écriture, bêta et quotas sont ceux de la veille (décidé le 2026-11-26). On n'y entre que par un lien
// ouvert depuis la production, d'où aucune page sans session, et ce qu'on y écrit disparait à la restauration de la
// nuit : une structure créée ou une identité changée sur place n'y survivrait pas. L'instance est coupée : le
// paiement, le Discord et l'e-mail y refusent par un message plutôt que d'échouer sur un appel qui ne part pas. Seul le
// formulaire d'entrée que signe la production y connecte, et le client officiel de l'API y est fermé (décidé le 2026-11-27).
if(LIME_ENV === ENV_YESTERDAY) {

	\structure\StructureSetting::$createOpen = FALSE;
	\main\MainSetting::$anonymousOpen = FALSE;
	\user\UserSetting::$accountOpen = FALSE;
	\payment\PaymentSetting::$providerOpen = FALSE;
	\communication\CommunicationSetting::$discordOpen = FALSE;
	\main\MainSetting::$mailOpen = FALSE;
	\main\MainSetting::$archiveOpen = FALSE;
	\main\MainSetting::$officialOpen = FALSE;
	\user\UserSetting::$remoteOnly = TRUE;

}

// Avant toute connexion, la base commune est encore la seule à laquelle les paquets sont rattachés :
// la copie de la structure, que StructureLib::connectDatabase() rattache ensuite, reste la seule
// base où un import à blanc écrit.
if(OTF_BLANK) {
	\ModuleModel::lockBases(array_values(array_unique(Database::getPackages())));
	RedisCache::setPrefix('blank:');
	\queue\QueueLib::setDiscard(TRUE);
	\util\CurlLib::setLocked(TRUE);
}

Page::construct(function($data) {

	\main\PageLib::common($data);

});

/**
 * Marque une valeur propre à l'exploitant, identifiants de structures ou de comptes, noms : elle se
 * déclare seule, en littéral, et la copie publique du dépôt la reçoit vide. Le code qui la lit rend
 * donc un résultat juste sur une liste vide (`.claude/rules/code.md`, « Architecture »). L'attribut
 * s'écrit avec sa barre, `#[\ClosedSource]` : sans elle, il se lirait dans l'espace de noms du fichier.
 */
#[\Attribute(\Attribute::TARGET_CLASS_CONSTANT | \Attribute::TARGET_PROPERTY)]
final class ClosedSource {}

class ApiData extends ApiInternalData {

	/**
	 * Ce que le jeton d'une application de Ouvretaferme ouvre : la caisse, les clients qu'elle choisit ou crée à
	 * l'encaissement, les ventes hors caisse avec leurs lignes, leurs factures et leurs règlements, et les produits
	 * et les espèces dont elle montre la catégorie, la photo et l'unité.
	 */
	const OFFICIAL_SCOPE_PREFIXES = [
		'commercialisation.market:', 'commercialisation.customers:', 'commercialisation.sales:',
		'commercialisation.products:', 'production.library:',
	];

	public \structure\Structure $eStructure;

	/**
	 * Le client officiel porte la caisse mobile, que la bêta de l'écriture ne retient pas, pour chacun des dix
	 * scopes de son client : le marché, les clients, les ventes, les produits et la bibliothèque (décidé le
	 * 2026-11-27). Une clé personnelle reste en bêta sur ces mêmes usages, hors de la bibliothèque, qui s'écrit
	 * avec la production (`Structure::acceptApiScope()`). `authorized()` borne déjà la structure et le rôle, et
	 * `ModuleApi::validateGesture()` ce que la page réserve à qui gère. Une route sans
	 * référence n'a pas de structure à lire. Le jeton vide est celui de la sonde de la documentation
	 * (`ApiDocLib::getProbeData()`), qui n'est d'aucun client.
	 */
	public function acceptScope(string $scope): bool {

		if(
			$this->eAccessToken->notEmpty() and
			$this->eAccessToken->isOfficial()
		) {
			return TRUE;
		}

		return $this->eStructure->acceptApiScope($scope);

	}

	public function authorized() {

		if($this->eAccessToken->isOfficial()) {
			$this->authorizedOfficial();
			return;
		}

		// Une clé ne sert qu'une structure : un en-tête qui en nomme une autre trahit un client qui se
		// trompe de clé, et l'appel ne doit pas réussir sur celle que la clé désigne à sa place.
		$header = SERVER('HTTP_X_STRUCTURE', '?string');

		if(
			$header !== NULL and
			$header !== (string)$this->eAccessToken['reference']
		) {
			throw new \ApiException('Header X-Structure does not match the structure of this key', 'structure_mismatch', 400);
		}

		$this->eStructure = \structure\StructureLib::getById($this->eAccessToken['reference']);

		// Une clé vit un an et ne porte que l'identité de qui l'a demandée : sans ce contrôle, elle
		// continue d'agir sur une structure que son porteur a quittée, ou dont on lui a retiré
		// l'administration, et personne d'autre ne peut la révoquer. Le droit se relit donc à chaque
		// appel, et c'est le même que celui exigé pour l'obtenir (`Structure::canManage()`, que la page
		// des clés et l'autorisation OAuth valident toutes deux). Il vient en premier, comme sous le jeton
		// officiel : les refus suivants disent l'offre et l'état de la structure, que seule son équipe a à connaître.
		if(\structure\MemberLib::isAdmin($this->eAccessToken['user'], $this->eStructure) === FALSE) {
			throw new \ApiException('The user of this key no longer administrates this structure', 'user_not_allowed', 403);
		}

		if($this->eStructure->acceptFeature(\structure\Structure::FEATURE_API) === FALSE) {
			throw new \ApiException('API requires a subscription for this structure', 'subscription_required', 403);
		}

		if($this->eStructure->acceptApi() === FALSE) {
			throw new \ApiException('API is not available for this structure', 'structure_not_allowed', 403);
		}

		$this->validateCommunityWrite();

		$this->connect();

	}

	/**
	 * Un groupe ne vend que les places de ses formations, et l'inscription fabrique la vente de chacune, qu'elle juge
	 * payée sur son total (`DateEnrollmentSaleLib`) : une vente, une ligne, un règlement ou une facture écrits à côté
	 * par l'API la désaccorderaient de son inscription (décidé le 2026-12-12). Une ressource qui les écrit le déclare par
	 * `const COMMUNITY_WRITE = FALSE`, et chacune de ses routes autres que `GET` est refusée à un groupe, celles qu'elle
	 * gagnera plus tard comprises. Le refus vient avant la lecture de l'élément, pour qu'un 404 ne dise pas quel
	 * identifiant existe. Ses lectures restent ouvertes.
	 */
	private function validateCommunityWrite(): void {

		$class = get_class($this->api);

		if(
			$this->routeInfo['requestMethod'] !== 'GET' and
			defined($class.'::COMMUNITY_WRITE') and
			constant($class.'::COMMUNITY_WRITE') === FALSE and
			$this->eStructure->isCommunity()
		) {
			throw new \ApiException('A community can not write sales through the API', 'community_not_allowed', 403);
		}

	}

	/**
	 * Le jeton de la caisse mobile sert une personne, et chaque appel nomme la structure par l'en-tête
	 * `X-Structure`. Le rôle se relit donc à chaque appel, comme l'administration d'une clé : la gestion
	 * des ventes retirée dans l'équipe ferme la caisse de cette structure sans toucher au téléphone.
	 *
	 * Le jeton ne sert que les usages de `OFFICIAL_SCOPE_PREFIXES`, même si son client en gagnait un autre.
	 * Dans ces usages, une route dont la page réserve le geste à qui gère la structure le refuse à la personne qui
	 * ne fait que vendre (`ModuleApi::validateGesture()`), et l'administration de la structure se refuse à tous
	 * (`Structure::canAdminister()`). L'appel agit sous cette personne
	 * (`getUserActing()`), dans les droits de son rôle ramenés aux scopes du jeton.
	 */
	private function authorizedOfficial(): void {

		// Sur hier, seules les clés personnelles servent (décidé le 2026-11-27) : le client officiel choisit sa
		// structure par l'en-tête X-Structure, hors des structures auxquelles le formulaire d'entrée borne la session.
		if(\main\MainSetting::$officialOpen === FALSE) {
			throw new \ApiException('The applications of Ouvretaferme are not available on this copy', 'official_closed', 403);
		}

		// La liste des structures de la personne, seule route sans référence : aucune structure à connecter. La
		// structure reste vide plutôt que non posée, `ModuleApi::load()` construisant l'élément neuf de toute route sans
		// id. La personne est mise en ligne sous la borne de ses scopes, sans borne de structure : les gestes que la
		// route dit ouverts dans chacune (`MarketLib::getRightsBy()`) se jugent comme sous une route de structure.
		if($this->routeInfo['reference'] === FALSE) {

			$this->eStructure = new \structure\Structure();

			\user\ConnectionLib::setOnline($this->getUserActing(), byToken: TRUE);
			\user\ConnectionLib::restrictToken(NULL, $this->getRestrictedScopes());

			return;

		}

		if(array_any(self::OFFICIAL_SCOPE_PREFIXES, fn(string $prefix) => str_starts_with($this->routeInfo['scope'], $prefix)) === FALSE) {
			throw new \ApiException('Scope \''.$this->routeInfo['scope'].'\' is not available to the applications of Ouvretaferme', 'scope_not_allowed', 403, ['scope' => $this->routeInfo['scope']]);
		}

		$header = SERVER('HTTP_X_STRUCTURE', '?string');

		if($header === NULL) {
			throw new \ApiException('Header X-Structure is required', 'structure_missing', 400);
		}

		if(\structure\Structure::model()->check('id', $header) === FALSE) {
			throw new \ApiException('Header X-Structure must be an integer', 'structure_invalid', 400);
		}

		$this->eStructure = \structure\StructureLib::getById((int)$header);

		// Le rôle d'abord, et une structure inconnue refusée comme celle où la personne ne vend pas : les refus
		// suivants disent l'offre et l'état d'une structure, que seule son équipe a à connaître.
		if(
			$this->eStructure->empty() or
			\structure\MemberLib::isSelling($this->eAccessToken['user'], $this->eStructure) === FALSE
		) {
			throw new \ApiException('The user can not sell for this structure', 'user_not_allowed', 403);
		}

		if($this->eStructure->acceptApi() === FALSE) {
			throw new \ApiException('API is not available for this structure', 'structure_not_allowed', 403);
		}

		if($this->eStructure->acceptFeature(\structure\Structure::FEATURE_MARKET_MOBILE) === FALSE) {
			throw new \ApiException('The mobile cash register requires a subscription for this structure', 'subscription_required', 403);
		}

		// Le jeton ne porte aucune structure : celle que l'appel nomme rattache la ligne du journal à son équipe
		\api\LogLib::updateReference(\ApiRoute::getLog(), $this->eStructure['id']);

		$this->validateCommunityWrite();

		$this->connect();

	}

	/**
	 * Le droit d'une page réservée à qui gère la structure (`Structure::canManage()`), là où `ModuleApi` ne juge
	 * rien, une lecture ou une route posée en `validate: []` : sans ce refus, l'appel ferait ce que la page refuse. Toute
	 * autre écriture se juge par le `can*` de son geste (`ModuleApi::validateGesture()`).
	 *
	 * Sous un jeton obtenu par OAuth, celui de la caisse comme celui d'une application tierce, le droit se lit sur la
	 * personne en ligne, sous la borne du jeton (`ConnectionLib::restrictToken()`) : un administrateur y garde la
	 * gestion, derrière le scope de chaque route. Une clé agit sous le compte d'API, membre de rien, au nom d'un
	 * administrateur que `authorized()` relit à chaque appel.
	 */
	public function validateManage(): void {

		if($this->isPersonalKey()) {
			return;
		}

		if($this->eStructure->canManage() === FALSE) {
			throw new \ApiException('The user can not manage this structure', 'user_not_allowed', 403);
		}

	}

	/**
	 * Le droit d'une page qui mêle le rôle et la personne, comme le temps de travail (qui gère, ou son propre temps au
	 * planning limité) ou le commentaire d'une intervention (son auteur, ou qui gère), ou d'une page qui juge le rôle
	 * par le `can*` de l'élément, comme la comptabilité : la route le juge par le `can*` de l'élément, que `$can`
	 * appelle sur la personne du jeton, que `connect()` met en ligne sous la borne du jeton.
	 * Une clé agit au nom d'un administrateur, comme sous `validateManage()`. `ModuleApi::validateGesture()` passe par
	 * ici pour le droit du geste de chaque route.
	 */
	#[\Override]
	public function validateElement(\Closure $can): void {

		if($this->isPersonalKey()) {
			return;
		}

		parent::validateElement($can);

	}

	/**
	 * Le droit d'administrer la structure (`Structure::canAdminister()`), pour une donnée qu'une route ne sort qu'à qui
	 * administre. Aucun jeton obtenu par OAuth ne l'a, même au nom d'un administrateur (décidé le 2026-11-30) ; une clé,
	 * délivrée à un administrateur que `authorized()` relit à chaque appel, le garde.
	 */
	public function canAdminister(): bool {

		return (
			$this->isPersonalKey() or
			$this->eStructure->canAdminister()
		);

	}

	private function connect(): void {

		$eUser = $this->getUserActing();

		\structure\StructureLib::connectDatabase($this->eStructure);

		// Connecté par un jeton, le compte perd le rôle de plateforme (`ConnectionLib::isSuper()`), qu'aucune autorisation ne délègue,
		// et ses droits sont bornés à la structure du jeton et à ses scopes, y compris sous une clé : le compte d'API n'est
		// membre de rien, et la borne l'empêche d'en devenir membre ailleurs.
		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], $this->getRestrictedScopes());

		// Pendant API de StructureLib::load() : les modules comptables lisent le régime de l'exercice
		// sur la structure connectée, qui n'est pas forcément l'élément rechargé ci-dessus (une
		// structure déjà connectée court-circuite connectDatabase).
		\structure\StructureLib::loadAccountingApi(\structure\Structure::getConnected());

	}

	/**
	 * Les scopes auxquels le rôle de la personne est ramené : ceux du jeton, et pour le jeton de la caisse, les usages
	 * de `OFFICIAL_SCOPE_PREFIXES` qu'ils ouvrent, seuls servis même si son client en gagnait un autre.
	 *
	 * @return string[]
	 */
	private function getRestrictedScopes(): array {

		if($this->eAccessToken->isOfficial() === FALSE) {
			return $this->authorizedScopes;
		}

		return array_values(array_filter(
			\api\ApiSetting::OAUTH_SCOPE_NAMES,
			fn(string $scope) => (
				array_any(self::OFFICIAL_SCOPE_PREFIXES, fn(string $prefix) => str_starts_with($scope, $prefix)) and
				$this->hasScope($scope)
			)
		));

	}

	/**
	 * Le compte sous lequel l'appel agit. Un jeton obtenu par OAuth, celui d'une application officielle comme celui
	 * d'une application tierce, sert la personne qui s'est connectée pour l'autoriser : l'appel agit sous elle, avec
	 * ses droits, et ses écritures sont signées d'elle comme à l'écran. Une clé personnelle agit sous le compte d'API,
	 * même si elle garde la personne qui l'a créée (décidé le 2026-11-29).
	 */
	private function getUserActing(): \user\User {

		// Le rôle relu par `authorized()` ne dit rien du compte : un compte fermé ou suspendu ne se connecte plus à
		// l'écran, et son jeton ne le connecte pas davantage. Sa clé non plus, qui n'agit que par sa délégation.
		$eUser = \user\UserLib::getById($this->eAccessToken['user']['id']);

		if(
			$eUser->empty() or
			$eUser->active() === FALSE
		) {
			throw new \ApiException('The user of this token can no longer use Ouvretaferme', 'user_not_allowed', 403);
		}

		if($this->isPersonalKey()) {

			// Une installation dont le secret ne pose pas le compte d'API, comme la copie publique, où l'export vide
			// la déclaration : l'appel s'exécuterait sous personne, il est refusé avant de toucher la structure.
			if(\user\UserSetting::$apiUserId === NULL) {
				throw new \ApiException('No user is attributed to the API on this installation', 'api_user_missing', 500);
			}

			return \user\UserLib::getById(\user\UserSetting::$apiUserId);

		}

		return $eUser;

	}

	/**
	 * Une clé se crée sur la page des clés, sous le client réservé aux clés personnelles ; tout autre jeton vient
	 * d'une autorisation OAuth. Le client officiel n'est jamais réservé aux clés, mais celui que le décor des tests
	 * bâtit ne le dit pas, et `ApiSetting::getDevAccessToken()` le complète comme une clé : la règle se lit donc
	 * comme `AccessToken::acceptWebhook()`, sur les deux colonnes.
	 */
	private function isPersonalKey(): bool {

		$this->eAccessToken->expects(['client' => ['isPersonal', 'isOfficial']]);

		return (
			$this->eAccessToken['client']['isPersonal'] and
			$this->eAccessToken['client']['isOfficial'] === FALSE
		);

	}

}

\api\ApiSetting::setReferenceContextResolver(function($data) {

	if(
		\Route::getRequestMethod() === 'GET' and
		get_exists('structure') === FALSE
	) {
		\structure\ApiKeyLib::resolveAuthorize($data);
	}

	$data->eStructure = \structure\StructureLib::getById(REQUEST('structure'));

	// Même droit que la page des clés personnelles : les deux portes délivrent le même pouvoir sur
	// la structure, et `ApiData::authorized()` le relit à chaque appel
	$data->eStructure->validate('canManageApi', 'acceptApi');

	// Un client enregistré seul (RFC 7591) est un assistant relié par le connecteur MCP, qui passe la même porte que
	// l'API : son refus vient avant celui de l'API pour nommer ce que la personne a demandé, au GET comme au POST
	// qui émettrait le code. `McpLib::respond()` relit l'offre à chaque appel.
	if(
		$data->eClient['isDynamic'] and
		$data->eStructure->acceptFeature(\structure\Structure::FEATURE_MCP) === FALSE
	) {
		$data->featureOffer = \structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_MCP, TRUE);
		throw new \ViewAction($data, path: 'structure/apiKey:mcpClosed');
	}

	if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_API) === FALSE) {
		throw new \RedirectAction(\structure\StructureUi::getClosedUrl($data->eStructure), 'replace');
	}

	\structure\StructureLib::connectDatabase($data->eStructure);

});

\api\ApiSetting::setReferenceScopesResolver(fn(int $reference, array $names): array => \structure\StructureLib::getById($reference)->getApiScopesGranted($names));

// Le décor des tests d'API bâtit un jeton sans passer par OAuth, et `ApiData::authorized()` exige de
// son porteur qu'il administre encore la structure : c'est ici, et non dans le cadriciel, que se sait
// qui remplit cette condition.
\api\ApiSetting::$devAccessTokenUser = function(int $reference): \user\User {

	$eStructure = \structure\StructureLib::getById($reference);

	if($eStructure->empty()) {
		throw new \Exception('Structure #'.$reference.' introuvable : sème le décor par structure/fixture write=1, ou importe la copie de production pour une structure réelle');
	}

	$eMember = \structure\MemberLib::getAdminsByStructure($eStructure)->first();

	if($eMember === NULL) {
		throw new \Exception('Aucune personne n\'administre la structure #'.$reference.' : un jeton pour elle serait refusé');
	}

	return $eMember['user'];

};

\api\ApiSetting::setReferenceResolver(fn() => \structure\Structure::getConnected()['id']);

// Hors de tout scope : c'est la structure que l'utilisateur vient de choisir au consentement.
\api\ApiSetting::setTokenParamsResolver(function(int $reference): array {

	$eStructure = \structure\StructureLib::getById($reference);

	return [
		'structure' => [
			'id' => $eStructure['id'],
			'name' => $eStructure['name']
		]
	];

});

// L'écran de connexion de la caisse mobile, dont la personne connaît l'application et non le client OAuth
\api\ApiSetting::setOfficialTextsResolver(function(string $clientId, \user\User $eUser): ?array {

	if($clientId !== \main\MainSetting::MOBILE_CLIENT_ID) {
		return NULL;
	}

	return [
		'title' => s("Continuer vers la caisse"),
		'heading' => s("Continuer vers la caisse avec le compte de {value}", \user\UserUi::name($eUser)),
		'text' => s("Vous y retrouverez les structures où vous gérez les ventes."),
		'submit' => s("Continuer vers la caisse"),
	];

});

// Les demandes d'accès à l'API et leurs échanges partent sous le gabarit des e-mails du logiciel. Personne ne
// répond à un e-mail : les échanges passent par le fil de la demande.
\api\ApiSetting::setMailer(function(string $to, array $format): void {

	\main\MailLib::getInstance()
		->setTo($to)
		->setContent(...\main\MailSoftwareUi::format(...$format))
		->send();

});

\api\ApiSetting::setTeamMailer(function(array $format): void {

	\main\MailLib::getInstance()
		->setTo(\main\MainSetting::EMAIL_TEAM)
		->setContent(...\main\MailSoftwareUi::format(...$format))
		->send();

});

\api\ApiSetting::setDiscordNotifier(function(string $discord): void {
	\communication\TeamChannelLib::send($discord);
});

// Le secret de signature d'un abonnement aux webhooks se chiffre sous une passe à lui, distincte en dev et
// en production : un chiffré recopié de l'une ne se lit pas dans l'autre.
\api\ApiSetting::setWebhookEncrypter(fn(#[\SensitiveParameter] string $secret): string => \main\CryptLib::encrypt($secret, 'webhook'));

\api\ApiSetting::setWebhookDecrypter(fn(#[\SensitiveParameter] string $encrypted): ?string => \main\CryptLib::decrypt($encrypted, 'webhook'));

// Les e-mails d'un abonnement aux webhooks partent aux administrateurs de sa structure, qui seuls gèrent les
// clés d'API. Un compte sans adresse n'en reçoit pas.
\api\ApiSetting::setWebhookAdminEmailsResolver(function(int $reference): array {

	$emails = [];

	foreach(\structure\MemberLib::getAdminsByStructure(new \structure\Structure(['id' => $reference])) as $eMember) {

		if($eMember['user']['email'] !== NULL) {
			$emails[] = $eMember['user']['email'];
		}

	}

	return $emails;

});

// L'admin de l'API nomme la structure de chaque abonnement et de chaque envoi, en une requête par page
\api\ApiSetting::setReferenceNamesResolver(function(array $references): array {

	$names = [];

	foreach(\structure\StructureLib::getByIds($references, ['id', 'name']) as $eStructure) {
		$names[$eStructure['id']] = $eStructure['name'];
	}

	return $names;

});

// Une structure sans plafond par jour le reste sans le package des abonnements, qui ne règle que le
// plafond des autres.
\api\ApiSetting::setDayLimitResolver(function(int $reference): int {

	if(in_array($reference, \structure\StructureSetting::$apiUnlimited, TRUE)) {
		return PHP_INT_MAX;
	}

	return \structure\StructureLib::getApiDayLimit(\structure\StructureLib::getById($reference)) ?? \api\ApiSetting::RATE_LIMIT_DAY;

});

// La modification rapide s'ouvre dans la feuille de main, et dans la bulle du cadriciel pour ce que la feuille écarte
\util\UtilSetting::setQuickFieldResolver(fn(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden): ?string => \main\QuickSheetUi::resolve($e, $property, $d, $url, $hidden));

// L'adresse où la démo se parcourt, celle de son installation, vers laquelle pointent les liens de toutes les autres.
define('OTF_DEMO_URL', match(LIME_ENV) {
	ENV_DEV, ENV_PROD, ENV_SANDBOX, ENV_YESTERDAY => 'https://www.testerouvretaferme.org',
	ENV_DEMO => Lime::getUrl()
});
define('OTF_DEMO_HOST', parse_url(OTF_DEMO_URL, PHP_URL_HOST));

// Les premiers segments d'URL que les vhosts servent eux-mêmes au lieu de les passer à la page d'un
// tenant : la connexion, l'inscription, les fichiers statiques et minifiés. Une adresse choisie par
// un utilisateur qui vaudrait l'un d'eux aurait une page masquée par le vhost, sans erreur nulle
// part. Ici et non dans un paquet : l'adresse d'un réseau est la première à s'en servir, celle
// d'une boutique ou d'un groupe s'y heurtera de la même façon. Tenue égale aux vhosts par
// structure/test/CommunityHostSentinel.
define('RESERVED_FQN', ['inscription', 'minify', 'static', 'user']);

define('CATEGORIE_CULTURE', 'culture');
define('CATEGORIE_PRODUCTION', 'production');
define('CATEGORIE_COMMERCIALISATION', 'commercialisation');
define('CATEGORIE_ADMINISTRATION', 'administration');

define('ACTION_FERTILISATION', 'fertilisation');
define('ACTION_RECOLTE', 'recolte');
define('ACTION_SEMIS_PEPINIERE', 'semis-pepiniere');
define('ACTION_SEMIS_DIRECT', 'semis-direct');
define('ACTION_PLANTATION', 'plantation');
define('ACTION_TRAITEMENT', 'traitement');


function vat_from_including(float $amount, float $vatRate, int $precision = 2): float {
	return $amount - round($amount / (1 + $vatRate / 100), $precision);
}

function vat_from_excluding(float $amount, float $vatRate, int $precision = 2): float {
	return round($amount * $vatRate / 100, $precision);
}

function including_from_excluding(float $amount, float $vatRate, int $precision = 2): float {
	return round($amount + vat_from_excluding($amount, $vatRate, $precision), $precision);
}

function excluding_from_including(float $amount, float $vatRate, int $precision = 2): float {
	return round($amount - vat_from_including($amount, $vatRate, $precision), $precision);
}

/**
 * Un prix hors taxes enregistré à 4 décimales, rendu toutes taxes comprises pour être relu dans un champ de saisie.
 *
 * Le hors taxes est faux d'au plus 0,00005, et le toutes taxes comprises qui en revient d'au plus
 * 0,00005 × (1 + taux), soit 0,0000605 à 21 %. Un prix saisi au centime revient donc à moins de 0,0001 de ce
 * centime, et s'y accroche : arrondi à 4 décimales, 3,00 € reviendrait 2,9999 €. Le seuil reste loin du
 * demi-centime, et ne peut pas confondre deux centimes voisins.
 */
function including_from_excluding_price(float $price, float $vatRate): float {

	$priceIncludingVat = $price * (1 + $vatRate / 100);
	$priceRounded = round($priceIncludingVat, 2);

	if(abs($priceIncludingVat - $priceRounded) <= 0.0001) {
		return $priceRounded;
	} else {
		return round($priceIncludingVat, 4);
	}

}

class CommunityAction extends \ViewAction {

	public function render(View $view): void {

		$eStructure = $this->data->eStructure ?? throw new UnsupportedException('Missing $data->eStructure for CommunityAction');

		if($eStructure['type'] !== \structure\Structure::COMMUNITY) {
			throw new NotExpectedAction('Expected COMMUNITY structure');
		}

		$this->data->cRole ??= \structure\RoleLib::getByStructure($eStructure);
		$this->data->ccMember ??= \structure\MemberLib::getByStructure($eStructure);

		// Les réglages du groupe vivent sur `Community`, que ses écrans lisent sans aller la
		// chercher. Préparée ici comme les cinq lignes voisines, elle vaut pour tous les
		// écrans de groupe d'un coup — sur un seul, son absence se lirait comme un défaut
		// plutôt que comme une limite.
		$this->data->eCommunity ??= $eStructure->community();

		$this->data->hasStructures ??= $eStructure->acceptGroupStructure();
		$this->data->eMember ??= $eStructure->getMember();

		// Le compte du groupe entier, que la mise en route et l'accueil reprennent :
		// `prepareSection()` borne ensuite `members` au sous-groupe regardé.
		$this->data->membersTotal = \structure\MemberLib::countByStructure($eStructure);
		$this->data->members ??= $this->data->membersTotal;

		$this->data->hasLearningShared ??= (
			$eStructure->acceptLearning() and
			$eStructure->isNetwork() and
			$this->data->eMember->isRole('learning', \structure\Role::FULL) === FALSE and
			\learning\ShareLib::hasNetworkByUser($this->data->eUserOnline, $eStructure)
		);

		$ccStructure = $this->data->hasStructures
			? \structure\AffiliationLib::groupStructuresByUser($this->getAffiliations())
			: new \Collection();

		// Le périmètre ne se lit plus ici : il vit sur chaque rattachement, donc c'est la
		// préparation qui trie ferme par ferme. Elle ne requête rien quand aucune n'ouvre sa
		// production.
		\structure\ProfileLib::prepareRailProductions($ccStructure, $eStructure);

		// Le nom d'une ferme mène à sa fiche partout où le groupe le nomme. L'adresse ne se pose
		// que sous `UserSetting::isInraeEnabled()` : hors du drapeau, `profile.p.php` refuse la requête, et le
		// lien serait mort. Même règle que celle des cartes de fermes, dans `community.p.php`.
		foreach($ccStructure as $cStructure) {

			foreach($cStructure as $eStructureProducer) {
				$eStructureProducer['url'] = \user\UserSetting::isInraeEnabled($this->data->eUserOnline) ? \structure\StructureUi::urlProfile($eStructureProducer) : '';
			}

		}

		foreach($this->data->ccMember as $cMember) {
			foreach($cMember as $eMember) {
				$eMember['cStructure'] = $ccStructure[$eMember['user']['id']] ?? new \Collection();
			}
		}

		$this->prepareSection();
		$this->prepareMe();
		$this->prepareOnboarding();
		$this->prepareCompare();
		$this->prepareVegetable();
		$this->prepareMap();

		$view->render($this->data, NetworkTemplate::serves($eStructure) ? new NetworkTemplate() : new CommunityTemplate());

	}

	/**
	 * Les rattachements du groupe, que le rail et le menu de la personne regroupent chacun à leur
	 * façon. La route qui les a déjà lus les pose sur `$data->cAffiliation`, et ils ne se relisent
	 * pas : une seule lecture par réponse.
	 */
	private function getAffiliations(): \Collection {

		return $this->data->cAffiliation ??= \structure\AffiliationLib::getByCommunity($this->data->eStructure);

	}

	/**
	 * Ce que ce groupe sait de son lecteur, pour le menu de la personne.
	 *
	 * ⚠️ Ses sous-groupes se filtrent sur `cSection`, déjà chargée par `prepareSection()`, et ne se
	 * relisent pas : les ids vivent dans une colonne json, la collection les porte déjà.
	 */
	private function prepareMe(): void {

		$eStructure = $this->data->eStructure;

		$this->data->cStructureMe = new \Collection();
		$this->data->cSectionMe = new \Collection();

		// Un groupe ne se lit pas déconnecté, mais la propriété se pose quand même : le menu se
		// rend sur chaque écran hors mise en route, et c'est lui qui répondrait de l'absence.
		if($this->data->eUserOnline->empty()) {
			return;
		}

		// ⚠️ `getSharedByUser()` et non les rattachements dont je suis l'auteur :
		// `Affiliation.user` est un fait historique — qui a **présenté** la ferme —, gelé au
		// rattachement. Mesuré sur 5984, les deux règles rendaient cinq fermes d'un côté et trois
		// de l'autre, dont deux communes : trois ne m'appartiennent plus, et une que j'administre
		// vraiment manquait parce qu'un associé l'avait rattachée. La page « Mes fermes dans ce
		// groupe » applique déjà cette règle, et le menu y renvoie — deux définitions du même
		// mot sur le même écran en feraient un lien mort.
		$this->data->cStructureMe = \structure\StructureLib::findSharedByUser($this->data->eUserOnline, \structure\AffiliationLib::groupByStructure($this->getAffiliations(), $this->data->eUserOnline));

		$user = $this->data->eUserOnline['id'];

		// ⚠️ Les clos comptent : un sous-groupe clos range toujours ses membres, et l'écran de
		// gestion les sépare pour les administrer, pas pour les oublier. Les lire sur la seule
		// `cSection` aurait fait dépendre le menu de ce que la route en cours a mis dedans.
		$cSection = new \Collection();

		foreach([$this->data->cSection, $this->data->cSectionClosed] as $cSectionPart) {
			foreach($cSectionPart as $eSection) {
				$cSection[$eSection['id']] = $eSection;
			}
		}

		// ⚠️ **Un clos ne se montre plus à un membre**, ici comme dans le déroulant de portée : ce
		// qui est fini n'a pas à figurer dans ce qu'on lui présente de son appartenance. Le critère
		// est `Role::isStaff()`, celui du produit pour ceux qui encadrent, et jamais la portée.
		//
		// ⚠️ Aucune exception ici, contrairement à la barre de portée : le menu **dit** une
		// appartenance, il ne borne pas un écran. Un membre borné à une promotion close continue
		// de le lire dans le sur-titre, où l'étiquette est nécessaire pour comprendre le filtre.
		$staff = $this->data->eMember->isStaff();

		// ⚠️ `find()` et non `filter()` : le second mute la collection reçue, et celle-ci est
		// celle que les écrans du groupe affichent.
		$this->data->cSectionMe = $cSection
			->find(fn(\structure\Section $eSection) => (
				in_array($user, $eSection['users'], TRUE) and
				($staff or $eSection->isClosed() === FALSE)
			))
			->sort(['name' => SORT_ASC]);

	}

	/**
	 * Ce que l'écran de comparaison met en regard.
	 *
	 * ⚠️ Préparé ici et non dans la route, parce que `prepareSection()` vient de filtrer
	 * `cStructure` : lire les espèces avant lui les prendrait sur toutes les fermes du groupe, et
	 * un étudiant borné à sa promotion se verrait proposer les espèces de l'établissement entier.
	 * L'ordre des deux préparations est donc le sujet, pas un détail d'écriture.
	 */
	private function prepareCompare(): void {

		$this->data->compareApply ??= FALSE;

		if($this->data->compareApply === FALSE) {
			return;
		}

		// ⚠️ Le partage se filtre ici et non dans la route : `prepareSection()` vient de borner
		// `cStructure` au sous-groupe regardé, et le compte des fermes comparées se dit sur cette
		// population-là.
		//
		// ⚠️ Le résultat dépend du lecteur, et c'est assumé : voir `findSharing()`. Le
		// compte ci-dessous est ce qui empêche un producteur de prendre une comparaison partielle
		// pour celle du groupe entier — un chiffre, qui ne nomme aucune ferme et ne dit donc à
		// personne laquelle lui a refusé la lecture.
		$this->data->structures = $this->data->cStructure->count();

		$cStructure = \structure\AffiliationLib::findSharing($this->data->eStructure, $this->data->cStructure, 'shareProduction');

		$this->data->hasSharing = $cStructure->notEmpty();

		// ⚠️ La ferme de départ et celle d'en face se lisent ici et non dans la route, pour la même
		// raison que les espèces : elles se valident contre la population déjà bornée au
		// sous-groupe **et** filtrée par le partage. Une ferme hors de cette population rend l'écran
		// sans ferme choisie, quelle que soit l'adresse demandée.
		$this->data->cStructureFarm = $cStructure;

		$this->data->eStructureFarm = $cStructure[GET('farm', 'int')] ?? new \structure\Structure();
		$this->data->eStructureAgainst = $this->data->eStructureFarm->notEmpty()
			? ($cStructure[GET('against', 'int')] ?? new \structure\Structure())
			: new \structure\Structure();

		if($this->data->eStructureAgainst->is($this->data->eStructureFarm)) {
			$this->data->eStructureAgainst = new \structure\Structure();
		}

		if($this->data->eStructureFarm->notEmpty()) {

			$cStructureCompared = new \Collection([$this->data->eStructureFarm['id'] => $this->data->eStructureFarm]);

			if($this->data->eStructureAgainst->notEmpty()) {
				$cStructureCompared[$this->data->eStructureAgainst['id']] = $this->data->eStructureAgainst;
			} else {
				foreach($cStructure as $eStructureSharing) {
					$cStructureCompared[$eStructureSharing['id']] = $eStructureSharing;
				}
			}

			$cStructure = $cStructureCompared;

		}

		$this->data->cStructure = $cStructure;

		$this->data->seasons = \series\CompareLib::getSeasons($cStructure);

		// ⚠️ La saison a un défaut, l'espèce n'en a pas. La saison n'est qu'un cadre, et l'année en
		// cours est celle qu'on regarde quand on ne demande rien ; l'espèce, elle, est l'objet même
		// de la comparaison, et proposée d'office le lecteur ne peut plus savoir si ce qu'il lit
		// est son choix ou celui du logiciel.
		//
		// ⚠️ La saison la plus fournie a été le défaut un temps : elle ouvrait FRAB Aura sur 2027,
		// mesuré le 07/09/2026. Un écran qui s'ouvre sur l'an prochain sans le dire fait lire des
		// prévisions pour des faits.
		//
		// À défaut, la plus récente que les fermes du groupe portent — même repli que
		// `MemberLib::getDynamicSeason()`, qui retombe sur `seasonLast` pour une ferme.
		$seasonDefault = $this->getCompareSeasonDefault($this->data->seasons);

		$this->data->season = GET('season', 'int', $seasonDefault);

		// Une saison qu'aucune ferme du groupe ne porte n'a pas de ligne dans le sélecteur : elle
		// rendait un écran vide sous un titre qui la nomme, et rien pour en sortir.
		if(in_array($this->data->season, $this->data->seasons, TRUE) === FALSE) {
			$this->data->season = $seasonDefault;
		}

		// ⚠️ La fenêtre de la frise est **fixe et la même pour toutes les espèces** : du 1er
		// septembre N-1 au 30 avril N+1. C'est une configuration de calendrier, pas un axe à
		// écrire, donc l'écran de comparaison reçoit la même barre de saison que le plan de culture.
		//
		// ⚠️ Jamais dérivée des dates réelles, et c'est ce qui rend deux lignes comparables :
		// mesurée sur la donnée, la fenêtre valait 20 mois sur la carotte, 9 sur l'aubergine et 6
		// sur la courgette, donc deux frises du même groupe ne se superposaient pas. Le prix est
		// qu'une courgette n'occupe qu'un tiers de la largeur.
		// La barre de saison lit `calendarMonths`, que chaque calendrier construit à la main porte
		// lui-même, comme `Configuration::getCalendarSeason()` : les quatre mois de N-1, les douze
		// de N, les quatre de N+1.
		$this->data->eConfiguration = new \map\Configuration([
			'calendarMonthStart' => 9,
			'calendarMonthStop' => 4,
			'calendarMonths' => 20
		]);

		$this->data->cSpecies = ($this->data->eStructureFarm->empty() or get_exists('plant'))
			? \series\CompareLib::getSpecies($cStructure, $this->data->season)
			: new \Collection();

		$this->data->nothingToCompare = ($this->data->eStructureFarm->empty() and $this->data->cSpecies->empty());
		$this->data->hasCompareCommunity = $this->hasCompareCommunity();

		$this->data->ePlant = $this->data->cSpecies[GET('plant', 'int')] ?? new \reference\Plant();

		if($this->data->ePlant->empty()) {

			$this->data->cByStructure = new \Collection();

			$this->data->cPlantTimeline = $this->data->eStructureFarm->notEmpty()
				? \series\CompareLib::getSpeciesTimeline($cStructure, $this->data->eStructureFarm, $this->data->season)
				: new \Collection();

			return;

		}

		$this->data->cPlantTimeline = new \Collection();

		$this->data->cByStructure = \series\CompareLib::getCultivations($cStructure, $this->data->ePlant, $this->data->season);

		// ⚠️ Le droit d'ouvrir une série se pose ici et non dans le tableau : le laisser à la
		// cellule le ferait relire ligne à ligne. Le tableau ne rend un lien que là où il mène
		// quelque part.
		//
		// ⚠️ Les rattachements se chargent d'abord, en une requête pour toutes les fermes : la
		// mémoïsation de `getCommunitiesByStructure()` est par couple (ferme, lecteur), donc rien
		// ne se transmet d'un `canRead()` au suivant et chaque ferme que le lecteur n'atteint que
		// par un partage coûte sa propre lecture.
		\structure\AffiliationLib::fillCommunitiesByStructures($cStructure, $this->data->eUserOnline);

		foreach($cStructure as $eStructureCompared) {
			$eStructureCompared['canReadSeries'] = $eStructureCompared->canRead();
		}

	}

	private function getCompareSeasonDefault(array $seasons): int {

		return in_array(\Clock::year(), $seasons, TRUE)
			? \Clock::year()
			: ($seasons[0] ?? \Clock::year());

	}

	/**
	 * Ce que le tableau de bord maraîchage agrège.
	 *
	 * ⚠️ Préparé ici et non dans la route, pour la même raison que `prepareCompare()` :
	 * `prepareSection()` vient de borner `cStructure` au sous-groupe regardé, et lire les agrégats
	 * avant lui les prendrait sur tout l'établissement.
	 *
	 * ⚠️ **`cStructure` n'est pas réaffectée**, contrairement à `prepareCompare()`. La population
	 * du tableau de bord est faite des fermes rattachées, partageuses ou non (le Lib n'en retire, dans un
	 * réseau, que les fermes qui ne sont pas en production) : le partage du
	 * plan de culture décide de ce qu'un lecteur peut ouvrir ferme par ferme, pas de ce qu'un
	 * agrégat masqué sous un plancher peut dire du réseau. `findSharing()` ne sert donc
	 * ici qu'à savoir si les liens vers la comparaison mènent quelque part.
	 */
	private function prepareVegetable(): void {

		$this->data->vegetableApply ??= FALSE;

		if($this->data->vegetableApply === FALSE) {
			return;
		}

		$cStructureSharing = \structure\AffiliationLib::findSharing($this->data->eStructure, $this->data->cStructure, 'shareProduction');

		$this->data->hasSharing = $cStructureSharing->notEmpty();

		// ⚠️ Les saisons sont déjà bornées par le plancher : une saison qu'une seule ferme porte
		// n'ouvrirait qu'un écran entièrement masqué.
		$this->data->seasons = \series\VegetableDashboardLib::getSeasons($this->data->eStructure, $this->data->cStructure);

		$seasonDefault = $this->getVegetableSeasonDefault($this->data->seasons);

		$this->data->season = GET('season', 'int', $seasonDefault);

		if(in_array($this->data->season, $this->data->seasons, TRUE) === FALSE) {
			$this->data->season = $seasonDefault;
		}

		$this->data->dashboard = \series\VegetableDashboardLib::get($this->data->eStructure, $this->data->cStructure, $this->data->season);

		// L'écran entier bascule sur cette seule condition : aucune valeur n'atteint le plancher,
		// et le tableau de bord cède la place au bloc qui dit combien de fermes contribuent.
		$this->data->hasAboveFloor = \series\VegetableDashboardLib::hasAboveFloor($this->data->dashboard);

		// Les fermes rattachées dans la portée, le nombre que l'écran des fermes affiche : le bloc
		// vide le dit tel quel, quand `dashboard['farms']` ne compte que celles que le tableau de
		// bord retient.
		$this->data->structures = $this->data->cStructure->count();

		$this->data->hasCompare = $this->hasVegetableCompare($cStructureSharing);
		$this->data->hasFiguresCommunity = $this->hasVegetableFiguresCommunity();

	}

	private function getVegetableSeasonDefault(array $seasons): int {
		return $seasons[0] ?? \Clock::year();
	}

	/**
	 * Le bloc « Rien à comparer pour l'instant » d'un sous-groupe renvoie à la comparaison de tout le
	 * groupe, et ne doit jamais mener au même bloc : la réponse est celle de l'adresse sans
	 * sous-groupe, sans ferme, sans espèce ni saison, calculée comme elle.
	 *
	 * Les lectures sont celles que cette adresse fait à chaque affichage, et ne sont faites ici que
	 * sur l'écran déjà vide. Un lecteur borné à ses sous-groupes n'a pas de groupe entier où aller.
	 */
	private function hasCompareCommunity(): bool {

		if(
			$this->data->nothingToCompare === FALSE or
			$this->data->eSection->empty() or
			$this->data->sectionScope !== NULL
		) {
			return FALSE;
		}

		$cStructureSharing = \structure\AffiliationLib::findSharing($this->data->eStructure, $this->data->cStructureCommunity, 'shareProduction');

		return $this->hasCompareSpecies($cStructureSharing);

	}

	/**
	 * La comparaison de ces fermes a-t-elle une espèce à proposer, à l'adresse sans ferme, sans
	 * espèce ni saison ? C'est le contraire de son bloc « Rien à comparer pour l'instant »
	 * (`prepareCompare()`, `nothingToCompare`).
	 */
	private function hasCompareSpecies(\Collection $cStructureSharing): bool {

		if($cStructureSharing->empty()) {
			return FALSE;
		}

		$seasons = \series\CompareLib::getSeasons($cStructureSharing);

		return \series\CompareLib::getSpecies($cStructureSharing, $this->getCompareSeasonDefault($seasons))->notEmpty();

	}

	/**
	 * Le bloc vide des statistiques et l'écran sans plan de culture renvoient à la comparaison des
	 * cultures, et ne doivent jamais mener à son bloc « Rien à comparer pour l'instant »
	 * (`hasCompareSpecies()`).
	 *
	 * Les deux lectures de la comparaison ne sont faites que là où le bouton peut paraître : dès que
	 * `FLOOR` fermes ont un plan de culture, l'écran rend ses chiffres et n'y renvoie pas
	 * (`VegetableDashboardUi::get()`).
	 */
	private function hasVegetableCompare(\Collection $cStructureSharing): bool {

		if($this->data->dashboard['plan']['farms'] >= \series\VegetableDashboardLib::FLOOR) {
			return FALSE;
		}

		return $this->hasCompareSpecies($cStructureSharing);

	}

	/**
	 * Le bloc vide d'un sous-groupe renvoie aux statistiques de tout le groupe, et ne doit jamais
	 * mener à un second bloc vide : la réponse est celle de l'adresse sans sous-groupe ni saison,
	 * calculée comme elle.
	 *
	 * ⚠️ Un second tableau de bord coûte 35 à 200 ms : il n'est lu que sur l'écran déjà vide, quand
	 * aucun bouton ne passe devant lui (la comparaison, si elle a quelque chose à montrer). Un lecteur
	 * borné à ses sous-groupes n'a pas de groupe entier où aller.
	 */
	private function hasVegetableFiguresCommunity(): bool {

		if(
			$this->data->hasAboveFloor or
			$this->data->hasCompare or
			$this->data->eSection->empty() or
			$this->data->sectionScope !== NULL
		) {
			return FALSE;
		}

		$cStructure = $this->data->cStructureCommunity;

		$seasons = \series\VegetableDashboardLib::getSeasons($this->data->eStructure, $cStructure);
		$dashboard = \series\VegetableDashboardLib::get($this->data->eStructure, $cStructure, $this->getVegetableSeasonDefault($seasons));

		return \series\VegetableDashboardLib::hasAboveFloor($dashboard);

	}

	/**
	 * ⚠️ Lue après `prepareSection()`, qui a borné les fermes au sous-groupe regardé : la carte montre
	 * ce que la liste montre dessous. Les fermes projet n'y sont pas.
	 */
	private function prepareMap(): void {

		$this->data->mapApply ??= FALSE;

		if($this->data->mapApply === FALSE) {
			return;
		}

		$cStructure = $this->getStructuresMembers();
		// Les fermes rattachées au groupe ouvert, que sa page a lues sur ses rattachements (`AffiliationLib::getByCommunity()`).
		$cSystem = \structure\SystemLib::getByStructures($cStructure);

		$this->data->cStructureLocated = new \Collection();

		foreach($cStructure as $eStructure) {

			$eStructure['eSystem'] = $cSystem[$eStructure['id']];

			if($eStructure['eSystem']['placeLngLat'] !== NULL) {
				$this->data->cStructureLocated[$eStructure['id']] = $eStructure;
			}

		}

		$this->data->mapTotal = $cStructure->count();

	}

	private function getStructuresMembers(): \Collection {

		$cStructure = new \Collection();

		foreach([$this->data->cStructureMine, $this->data->cStructureMember] as $cStructureList) {
			foreach($cStructureList as $eStructure) {
				$cStructure[$eStructure['id']] = $eStructure;
			}
		}

		return $cStructure;

	}

	/**
	 * Ce que le groupe propose de faire ensuite, rendu en tête du contenu par le gabarit.
	 *
	 * ⚠️ L'état se calcule dans le Lib du type : le gabarit ne sait pas quel enchaînement
	 * s'applique, il demande. Chaque route qui montre l'appel à l'action le déclare par
	 * `$data->onboardingApply`, et le défaut est FAUX — les écrans qui ne le portent pas ne
	 * paient pas les lectures qu'il demande.
	 */
	private function prepareOnboarding(): void {

		$this->prepareStart();

		$this->data->onboardingApply ??= FALSE;
		$this->data->onboardingHidden ??= [];

		if($this->data->onboardingApply === FALSE) {
			return;
		}

		$class = \structure\StructureLib::getCommunityClass($this->data->eStructure);

		$this->data->onboarding = $class::getOnboarding($this->data->eStructure, $this->data->eUserOnline, $this->data->membersTotal);

		// ⚠️ Pendant la mise en route, l'appel à l'action se tait aussi hors de l'accueil : il propose
		// les gestes du parcours, et deux guides du même geste ne se mettraient pas à jour ensemble.
		if(
			$this->data->startPending or
			in_array($this->data->onboarding['state'], $this->data->onboardingHidden)
		) {
			$this->data->onboarding['state'] = \structure\StructureCommunityLib::NOTHING;
		}

	}

	/**
	 * La mise en route d'un groupe : le parcours sur son accueil, et rien sur ses autres écrans.
	 *
	 * ⚠️ **Le parcours ne tient que l'accueil**, que sa route déclare par `$data->startApply`, dont
	 * le défaut est FAUX (décidé le 12/10, question 1 du cadrage de la mise en route).
	 * Il a remplacé tous les écrans du groupe : une formatrice qui ouvrait Formations retombait
	 * sur lui, et la fin la ramenait à l'accueil. Les autres écrans s'ouvrent donc sans en parler :
	 * le rappel qu'ils portaient en tête a été retiré (19/10).
	 *
	 * ⚠️ Le bandeau de fin paraît sur tout écran : c'est celui où la fin ramène, qui n'est pas
	 * toujours l'accueil.
	 *
	 * ⚠️ Rien n'est compté tant que le parcours n'a pas lieu d'être : ces lectures ne coûtent
	 * qu'aux groupes en cours de démarrage, et à l'écran qui affiche leur bandeau de fin.
	 *
	 * `prepareSection()` a déjà chargé `cSection`, c'est ce qui permet de ne pas la relire.
	 */
	private function prepareStart(): void {

		$this->data->startApply ??= FALSE;

		$this->data->start = NULL;
		$this->data->startWelcome = FALSE;
		$this->data->startPending = FALSE;
		$this->data->startOrigin = \structure\CommunityStartUi::ORIGIN_HOME;

		$eStructure = $this->data->eStructure;

		// ⚠️ Le parcours demande à la classe du type des mots qu'elle doit savoir dire : la garde nomme
		// les types qui les disent (`acceptCommunityStart()`), et un type ajouté depuis n'a rien qui le
		// rappelle à qui l'ajoute, d'où le test d'appariement.
		if(
			$eStructure->acceptCommunityStart() === FALSE or
			$eStructure->canManage() === FALSE
		) {
			return;
		}

		// Le bandeau d'arrivée : demandé par l'adresse au retour de la fermeture, et par elle
		// seule. Il efface son paramètre en paraissant, donc il ne revient pas.
		$welcome = (GET('demarrage') === 'fini');

		if(
			$welcome === FALSE and
			$eStructure->conf(\structure\Feature::class)['hasStart'] === FALSE
		) {
			return;
		}

		if(
			$welcome === FALSE and
			$this->data->startApply === FALSE
		) {
			$this->data->startPending = TRUE;
			return;
		}

		// ⚠️ Le rôle de l'équipe se lit dans la table des publics et ne s'écrit pas ici : un
		// organisme de formation appelle la sienne `admin` et un réseau `advisor`. Écrit en dur, le
		// compte valait zéro sur un réseau pourtant pourvu, et le bandeau d'arrivée proposait
		// d'inviter une équipe déjà là.
		$roles = $eStructure->getAudienceRoles();
		$staff = $roles['staff'] ?? NULL;

		if($staff === NULL) {
			$staffCount = 0;
		} else {
			$staffCount = \structure\MemberLib::countByRoleFqn($eStructure, $staff) + \structure\InviteLib::countMembersByRoleFqn($eStructure, $staff);
		}

		// Le créateur, administrateur, ferait passer une équipe d'administrateurs pour pourvue.
		if($staff === 'admin') {
			$staffCount--;
		}

		// Une invitation épuisée reste listée jusqu'à son nettoyage (`InviteLib::clean()`), mais n'attend plus personne.
		$cInvite = \structure\InviteLib::getMembersByStructure($eStructure)->find(fn(\structure\Invite $eInvite) => $eInvite->acceptLimit());

		$this->data->startCounts = [
			// L'étape des invitations est faite dès que le lien du groupe existe, donc il compte comme les autres.
			'invites' => $cInvite->count(),
			// Une invitation sans adresse est un lien, qui n'est parti chez personne, et le bandeau de fin ne compte que les invitations parties.
			'invitesSent' => $cInvite->find(fn(\structure\Invite $eInvite) => $eInvite['email'] !== NULL)->count(),
			'members' => $this->data->membersTotal,
			'staff' => $staffCount
		];

		if($welcome) {

			// Lu sur le seul écran du bandeau, qui propose la première formation tant qu'il n'y en a aucune.
			$this->data->startCounts['courses'] = \learning\CourseLib::countByCommunity($eStructure);

			$this->data->startWelcome = TRUE;
			return;

		}


		$this->data->startOrigin = GET('origin', \structure\CommunityStartUi::ORIGINS, \structure\CommunityStartUi::ORIGIN_HOME);

		$this->data->eInviteLink = array_key_exists('member', $roles) ? \structure\InviteLib::getLinkByStructure($eStructure) : new \structure\Invite();

		// L'étape du partage réemploie le formulaire du réglage, qui attend ces comptes : préparés
		// ici comme l'écran de réglage les prépare, et non lus avec un défaut dans l'UI, qui ne va
		// pas chercher sa donnée.
		$eStructure['shareCounts'] = \structure\AffiliationLib::countSharesByCommunity($eStructure);

		// ⚠️ L'étape ouverte vient de l'adresse quand un enregistrement vient de la poser, sinon
		// c'est la première qui manque. Sans elle, passer une étape puis enregistrer la suivante
		// ramènerait sur celle qu'on vient de passer : rien ne mémorise qu'on l'a passée.
		$this->data->start = \structure\CommunityStartUi::getOpenStep($eStructure, GET('demarrage', '?int'), $this->data->cSection, $this->data->startCounts);

	}

	/**
	 * Le filtre par sous-groupe, préparé pour les écrans que ce gabarit sert.
	 *
	 * ⚠️ Il ne s'applique **que là où la page liste des objets rangés dans les sous-groupes** :
	 * les fermes des membres et les membres eux-mêmes. Chaque route concernée le déclare par
	 * `$data->sectionApply`, et le défaut est FAUX — un écran neuf ne se met donc pas à filtrer
	 * tout seul, il le demande.
	 *
	 * Les autres écrans du groupe ne montrent pas le sélecteur et ne filtrent rien, pas même leur
	 * rail : les fermes école n'appartiennent à personne, « mes fermes » sont celles de la
	 * personne connectée et non du groupe, les relevés sont ceux du groupe, et la liste des
	 * sous-groupes filtrée par un sous-groupe ne rendrait qu'elle-même. Un contrôle qui n'agit pas
	 * sur ce qu'on regarde ment sur son effet ; un rail restreint sans le contrôle qui l'explique
	 * ment dans l'autre sens.
	 *
	 * Le paramètre continue pourtant de voyager sur ces écrans-là, sinon chaque aller-retour par
	 * un onglet voisin effacerait le choix.
	 */
	private function prepareSection(): void {

		$this->data->cSection ??= \structure\SectionLib::getByStructure($this->data->eStructure);

		// `??=` : l'écran de gestion sépare lui-même ouverts et clos, et n'applique pas le filtre.
		// Une affectation sèche écraserait sa liste avant qu'il l'affiche.
		$this->data->cSectionClosed ??= new \Collection();
		$this->data->eSection = new \structure\Section();
		$this->data->sectionScope = \structure\SectionLib::getScope($this->data->eStructure);
		$this->data->sectionChoice = TRUE;
		$this->data->sectionApply ??= FALSE;

		// Le rôle borne ce qu'on peut choisir : un étudiant ne se voit proposer que ses promotions,
		// et « toutes » veut alors dire « toutes les miennes ». Borné à aucune, il n'a pas de
		// sélecteur du tout — c'est le même écran qu'un groupe sans sous-groupe.
		if($this->data->sectionScope !== NULL) {

			$scope = $this->data->sectionScope;

			$this->data->cSection = $this->data->cSection->find(
				fn(\structure\Section $eSection) => in_array($eSection['id'], $scope, TRUE)
			);

		}

		// ⚠️ Un choix ne s'affiche que s'il existe plus d'une option qui change le résultat, et
		// cela se mesure sur la borne et non sur le groupe. Borné à un seul sous-groupe, un membre
		// se voyait proposer « toutes les promotions » et « sa promotion », qui rendaient le même
		// écran : un menu dont toutes les options mènent au même endroit n'est pas un choix, et
		// « toutes » lui mentait puisqu'il en voit une sur deux.
		$this->data->sectionChoice = (
			$this->data->sectionScope === NULL or
			$this->data->cSection->count() > 1
		);

		// Un groupe sans sous-groupe rend exactement les mêmes écrans qu'avant : pas de sélecteur,
		// pas de propriété posée, pas une requête de plus.
		if($this->data->cSection->empty()) {

			$this->data->sectionApply = FALSE;

			return;

		}

		$section = GET('section');

		// Un sous-groupe clos reste sélectionnable : le choix se cherche donc avant la séparation.
		$this->data->eSection = \structure\SectionLib::getSelected($this->data->cSection, $section);

		$filtered = $this->data->eSection->notEmpty();

		// Le choix voyage dans l'adresse et jamais en session : un lien envoyé montre ce qu'on
		// regarde, et non ce que la dernière visite du destinataire avait laissé. Il y voyage
		// maintenant en **segment** — `/groupe/12/membres/101` —, porté par les url helpers et non
		// concaténé à la fin : c'est la forme du dépôt pour une portée, comme la saison du plan de
		// culture ou la région des relevés.
		//
		// ⚠️ Les écrans qui ne filtrent pas — « Mes fermes », les relevés — n'ont pas de segment,
		// donc la portée s'oublie en passant par eux. C'est assumé : leur en donner un serait une
		// commande qui n'agit pas sur ce qu'on regarde.

		if($this->data->sectionApply === FALSE) {
			return;
		}

		\structure\SectionLib::fillSections($this->data->ccMember, $this->data->cSection);

		// Les effectifs se comptent avant de filtrer : le sélecteur annonce toujours ce que
		// chaque entrée contient, y compris celles qu'on ne regarde pas.
		$counts = [];
		$membersScope = 0;

		foreach($this->data->ccMember as $cMember) {
			foreach($cMember as $eMember) {

				foreach($eMember['cSection'] as $eSection) {

					$counts[$eSection['id']] = ($counts[$eSection['id']] ?? 0) + 1;

					// L'union de la borne, comptée une fois par personne : deux promotions qui se
					// partagent quelqu'un ne le comptent pas deux fois.
					if(
						$this->data->sectionScope !== NULL and
						in_array($eSection['id'], $this->data->sectionScope, TRUE)
					) {

						$membersScope++;

						break;

					}

				}

			}
		}

		foreach($this->data->cSection as $eSection) {
			$eSection['countMember'] = $counts[$eSection['id']] ?? 0;
		}

		// Chaque chiffre est borné par qui le calcule : celui des fermes l'est dans la route du
		// tableau de bord, qui tient les rattachements. Les deux disent ce que le filtre laisse
		// voir, sinon le tableau qui les ventile contredirait ce qu'ils annoncent.
		if($this->data->eSection->notEmpty()) {
			$this->data->members = $this->data->eSection['countMember'];
		} else if($this->data->sectionScope !== NULL) {
			$this->data->members = $membersScope;
		}

		// Les clos ferment la liste du sélecteur : la séparation se décide ici et non par un tri
		// sur la colonne `status`, qui marcherait par accident de l'ordre alphabétique de ses deux
		// valeurs. `cSection` garde les ouverts, qui sont ce que la liste propose d'abord.
		$cSection = $this->data->cSection;

		// ⚠️ **Un clos ne se propose plus à un membre**, il ne reste que pour l'encadrement. Ce qui
		// est fini n'a pas à figurer dans une liste où l'on choisit, et le critère est
		// `Role::isStaff()` et jamais la portée : c'est le mot du produit pour ceux qui encadrent.
		//
		// ⚠️ Sauf ceux qui **bornent** ce lecteur. Clore ne retire aucun accès — le `.yml` le dit —
		// et un rôle borné à la promotion de l'an dernier continue d'y être borné : sans sa ligne,
		// l'étudiant regarderait un écran filtré sans étiquette, sans rien qui dise à quoi. La
		// visibilité change, les droits non.
		$scope = $this->data->sectionScope ?? [];

		if($this->data->eMember->isStaff() === FALSE) {

			$cSection = $cSection->find(fn(\structure\Section $eSection) => (
				$eSection->isClosed() === FALSE or
				in_array($eSection['id'], $scope, TRUE)
			));

		}

		// ⚠️ Un clos qui **borne** le lecteur reste dans le corps et non dans la queue de la liste :
		// la queue est ce qu'on propose en dernier, et sa promotion n'est pas une option qu'on lui
		// propose, c'est l'écran qu'il regarde. Sans ça, `cSection` se vidait et le sur-titre
		// perdait le nom du filtre qui agissait quand même.

		$this->data->cSection = $cSection->find(fn(\structure\Section $eSection) => (
			$eSection->isClosed() === FALSE or
			in_array($eSection['id'], $scope, TRUE)
		));

		$this->data->cSectionClosed = $cSection->find(fn(\structure\Section $eSection) => (
			$eSection->isClosed() and
			in_array($eSection['id'], $scope, TRUE) === FALSE
		));

		// Le sous-groupe qu'on regarde a toujours sa ligne, ouvert ou clos : marquer suppose que la
		// ligne existe, et un tableau qui montre les deux sous-groupes où l'on n'est pas mais pas
		// celui qu'on regarde ne se lit plus. Le clos choisi rejoint donc le corps.
		if($this->data->eSection->notEmpty() and $this->data->eSection->isClosed()) {

			$this->data->cSectionClosed->offsetUnset($this->data->eSection['id']);
			$this->data->cSection[$this->data->eSection['id']] = $this->data->eSection;

		}

		// Borné, on filtre même sans choix : la vue par défaut est l'union de ses sous-groupes, et
		// non le groupe entier. C'est la différence entre un filtre de confort et une portée.
		if($filtered === FALSE and $this->data->sectionScope === NULL) {
			return;
		}

		$users = $this->filterMembers();

		$this->filterStructures($users);

	}

	/**
	 * Réduit le rail aux membres du sous-groupe et rend les utilisateurs qu'il laisse passer.
	 *
	 * Les administrateurs restent visibles quel que soit le filtre : un professeur qui regarde une
	 * promotion ne doit pas disparaître de son propre rail. Ils ne comptent pas pour autant parmi
	 * les utilisateurs rendus — une ferme n'entre pas dans la promotion parce que
	 * l'administrateur, lui, y reste affiché. Ce que l'équipe apporte se garde ailleurs, dans
	 * `SectionLib::keepsStructure()`.
	 */
	private function filterMembers(): array {

		$users = [];
		$rolesEmpty = [];

		foreach($this->data->ccMember as $role => $cMember) {

			$cMemberKept = $cMember->find(function(\structure\Member $eMember) use (&$users) {

				$keep = $this->keepMember($eMember);

				if($keep) {
					$users[$eMember['user']['id']] = TRUE;
				}

				// ⚠️ Toujours visible : l'encadrement quand le lecteur choisit librement, et tout
				// rôle de portée ALL quand il est borné. C'est ce qui fait qu'un étudiant voit son
				// enseignant, lequel n'est rangé dans aucune promotion.
				//
				// La seconde règle ne se généralise pas au premier cas : tous les rôles portent
				// ALL par défaut, et le sélecteur cesserait de filtrer quoi que ce soit — mesuré,
				// le rail d'un réseau passerait de 2 membres à 5. L'encadrement, lui, se borne aux
				// trois `fqn` que le produit pose : en réseau il ajoute les conseillers et rien
				// d'autre, `member` restant filtré.
				$visible = ($this->data->sectionScope === NULL)
					? $eMember->isStaff()
					: ($eMember['role']['sections'] === \structure\Role::ALL);

				return ($keep or $visible);

			});

			$this->data->ccMember[$role] = $cMemberKept;

			if($cMemberKept->empty()) {
				$rolesEmpty[] = $role;
			}

		}

		// Un rôle que le filtre a vidé disparaît du rail : le gabarit rend un titre et un compteur
		// par rôle, et laisser la clé afficherait « Étudiants 0 ». Retiré après la boucle, jamais
		// pendant : Collection étend ArrayIterator, dont on ne retire pas une clé en cours de
		// parcours.
		foreach($rolesEmpty as $role) {
			$this->data->ccMember->offsetUnset($role);
		}

		return $users;

	}

	/**
	 * Ce que la vue courante laisse passer : le sous-groupe choisi, ou la borne du rôle quand
	 * aucun choix n'a été fait.
	 */
	private function keepMember(\structure\Member $eMember): bool {

		if($this->data->eSection->notEmpty()) {
			return $eMember['cSection']->offsetExists($this->data->eSection['id']);
		}

		foreach($this->data->sectionScope as $section) {

			if($eMember['cSection']->offsetExists($section)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Réduit les fermes des étudiants à celles qu'un membre du sous-groupe a apportées.
	 *
	 * C'est `cUser` qui répond, posée par la page depuis la table des rattachements : une ferme
	 * appartient au groupe au nom de qui l'y a mise, et c'est cette personne que le sous-groupe
	 * range. Les collections absentes de l'écran courant ne sont pas touchées.
	 */
	private function filterStructures(array $users): void {

		if(isset($this->data->cStructureMine)) {
			$this->data->cStructureMine = $this->filterStructureCollection($this->data->cStructureMine, $users);
		}

		if(isset($this->data->cStructureMember)) {
			$this->data->cStructureMember = $this->filterStructureCollection($this->data->cStructureMember, $users);
		}

		if(isset($this->data->cStructure)) {
			$this->data->cStructure = $this->filterStructureCollection($this->data->cStructure, $users);
		}

	}

	private function filterStructureCollection(mixed $cStructure, array $users): mixed {

		if($cStructure instanceof \Collection === FALSE or $cStructure->empty()) {
			return $cStructure;
		}

		// `cUser` **définit** ce qui se filtre : une ferme qui la porte est entrée dans le
		// groupe au nom de quelqu'un, et c'est cette personne que le sous-groupe range. Une
		// liste qui ne la porte pas n'est pas une liste de fermes de membres, et /mes-fermes
		// montre les miennes, qu'aucune promotion ne restreint. Les fermes projet du groupe et
		// les fermes école ne sont celles de personne, elles ne sont donc jamais dans ce tour.
		if($cStructure->first()->offsetExists('cUser') === FALSE) {
			return $cStructure;
		}

		return $cStructure->find(
			fn(\structure\Structure $eStructure) => \structure\SectionLib::keepsStructure($this->data->eStructure, $eStructure, $users, $this->data->sectionScope !== NULL)
		);

	}

}

/**
 * Rend une page de l'AMAP sous `AmapTemplate`, celle du bureau comme celle de l'adhérent.
 *
 * ⚠️ Ne pose que ce que le bandeau montre au compte connecté : son rang au bureau et ses menus. Rien
 * de l'équipe ni des rattachements d'un groupe (`CommunityAction`), qui n'ont pas de sens pour une
 * AMAP et feraient descendre la liste du bureau sur la page d'un adhérent. Les menus se calculent pour
 * le connecté et jamais d'après la fiche que la page affiche, qui peut être celle d'un autre
 * adhérent. Deux pages s'ouvrent sans connexion, la charte et le partage d'un contrat : un anonyme
 * y reçoit un bandeau sans menu.
 */
class AmapAction extends \ViewAction {

	public function render(View $view): void {

		$eStructure = $this->data->eStructure ?? throw new UnsupportedException('Missing $data->eStructure for AmapAction');

		if($eStructure['type'] !== \structure\Structure::AMAP) {
			throw new NotExpectedAction('Expected AMAP structure');
		}

		$this->data->amapMenus = \structure\MenuLib::getAmapGroupMenus($eStructure);

		$view->render($this->data, AmapTemplate::create());

	}

}

/**
 * Rend une page de l'AMAP qui se passe du bandeau (l'adhésion, l'entrée dans l'espace, l'arrêt des rappels) sous
 * le gabarit des pages publiques de l'hôte qui la sert.
 */
class AmapBaseAction extends \ViewAction {

	public function render(View $view): void {

		$view->render($this->data, BaseTemplate::create());

	}

}

class DynamicAction extends \ViewAction {

	public function render(View $view): void {

		$eStructure = $this->data->eStructure ?? throw new UnsupportedException('Missing $data->eStructure for DynamicActionF');

		if(\main\PageLib::acceptStructure($eStructure) === FALSE) {
			throw new NotExistsAction('Structure not served on this host');
		}

		switch($eStructure['type']) {

			case \structure\Structure::COMMUNITY :
				new CommunityAction(
					data: $this->data,
					path: $this->path,
					view: $this->view
				)->render($view);
				break;

			case \structure\Structure::AMAP :
				new AmapAction(
					data: $this->data,
					path: $this->path,
					view: $this->view
				)->render($view);
				break;

			default :
				$view->render($this->data, template: new StructureTemplate());
				break;

		}

	}

}

interface DynamicTemplate {

	/**
	 * Le rang du titre que la vue pose en tête de son contenu : 1 quand il est le titre de la page, 2 quand le
	 * gabarit garde le `h1` dans sa propre tête. Lu par la vue après `nav`, le gabarit ne sachant qu'alors quel
	 * écran il rend.
	 */
	public function getTitleLevel(): int;

}

/**
 * Ce qu'un groupe (`CommunityTemplate`) et un réseau ou un groupe de formation (`NetworkTemplate`) ont en
 * commun : les vues d'un collectif se typent par lui, `CommunityAction` leur donnant l'un ou l'autre. Un
 * type union ne s'écrit pas dans une vue : `View::getTemplate()` lit le nom d'un type seul.
 */
interface CommunityCommonTemplate {
}
?>
