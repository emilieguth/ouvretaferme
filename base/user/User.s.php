<?php
namespace user;

class UserSetting extends \Settings {

	const PASSWORD_SIZE_MIN = 8;
	const NAME_SIZE_MAX = 50;

	const EMOJI = [
		'admin' => '👑',
		'producer' => '👩‍🌾',
		'teacher' => '👩‍🏫',
		'consultant' => '👨‍💼'
	];

	public static array $admin = [];

	/**
	 * L'adresse des conditions générales d'utilisation de l'exploitant, NULL sans conditions écrites : l'inscription et
	 * l'invitation ne demandent alors pas de les accepter.
	 */
	#[\ClosedSource]
	const ?string TOS_URL = NULL;

	// Le code de connexion des administrateurs, coupé en dev où le mail ne part qu'aux adresses de MailSetting::$devSendOnly
	public static bool $challenge = (LIME_ENV !== ENV_DEV);

	// Sur le bac à sable et sur hier, un compte vient de la production et l'on n'y entre que par un lien qu'elle émet
	// (décidé le 2026-11-17, étendu à hier le 2026-11-26) : aucun mot de passe ne s'y écrit ni ne s'y lit, et
	// l'adresse de courriel ne s'y change pas. `SignUpLib` refuse là où le mot de passe s'écrit, donc pour toute page
	// qui inscrit ou change un mot de passe. Des propriétés et non des constantes : un test les ferme pour jouer le refus.
	public static bool $passwordOpen = (LIME_ENV !== ENV_SANDBOX and LIME_ENV !== ENV_YESTERDAY);
	public static bool $emailOpen = (LIME_ENV !== ENV_SANDBOX and LIME_ENV !== ENV_YESTERDAY);

	/**
	 * Le compte se règle sur place : Mon compte, les informations personnelles et l'avatar. Le bac à sable et la
	 * démo le ferment, chacun dans son bloc de main/Lime.s.php (décidé le 2026-11-21) : leurs comptes portent une
	 * identité fictive, qui ne se remplace pas par la vraie.
	 */
	public static bool $accountOpen = TRUE;

	/**
	 * Seule une session ouverte par un lien d'une autre installation, et bornée à ses structures
	 * (`RemoteLoginLib::restrictStructures()`), reste connectée : une session sans borne, celle qu'ouvrirait le cookie de
	 * reconnexion d'un compte de la copie, se ferme (`\main\PageLib::closeUnrestricted()`). Hier la pose dans son bloc de
	 * main/Lime.s.php (décidé le 2026-11-27). Une propriété et non une constante : un test la pose.
	 */
	public static bool $remoteOnly = FALSE;

	/**
	 * Les administrateurs du site entrent dans tout compte : le bac à sable n'en a aucun, un identifiant recopié
	 * du secret de la production y désignerait un compte local sans rapport (décidé le 2026-11-17). Hier non plus
	 * (décidé le 2026-11-26) : ses comptes sont les vrais, et l'équipe y entre comme chacun, par un lien ouvert depuis
	 * la production. main/Lime.s.php refuse de démarrer sinon. L'environnement et la liste sont des arguments pour
	 * qu'un test joue chaque installation.
	 */
	public static function acceptAdmin(string $environment, array $admin): bool {
		return (in_array($environment, [ENV_SANDBOX, ENV_YESTERDAY], TRUE) === FALSE or $admin === []);
	}

	// Versions des CGU et leur date d'entrée en vigueur. Celle d'une version qui ouvre la fenêtre est la date de
	// sa mise en ligne augmentée du préavis que les CGU prévoient ; celle d'une version de `$tosWithoutWindow`,
	// qui ne s'annonce pas, est sa date d'application. La dernière est servie sous `main/document/cgu.pdf`,
	// chacune des précédentes sous `main/document/v<numéro>/cgu.pdf` (`MainSetting::getDocumentPath()`).
	public static array $tos = [
		1 => '2026-06-12',
		2 => '2026-11-16',
		3 => '2026-11-16',
	];

	// La date sous laquelle chaque version se cite, à l'écran et dans les archives, distincte de son entrée en
	// vigueur : la version 2 date du 1er octobre 2026 et ne s'applique qu'au 16 novembre. Mêmes clés que `$tos`.
	public static array $tosDatedAt = [
		1 => '2026-06-12',
		2 => '2026-10-01',
		3 => '2026-11-16',
	];

	// L'envoi d'un fichier qu'une IA peut lire accepte la dernière version (`TosLib::acceptOnFeature()`), qui
	// nomme Anthropic, avec la dernière des CGV pour la structure, et l'écran le dit tant que l'une manque.
	const TOS_FEATURE = TRUE;

	// Les versions qui n'ouvrent pas la fenêtre des CGU : elles ne s'acceptent qu'à l'inscription et par
	// l'envoi d'un fichier qu'une IA peut lire, et personne n'est appelé à les réaccepter. La fenêtre
	// présente la dernière version qui n'est pas dans cette liste (`TosLib::getWindowVersion()`).
	public static array $tosWithoutWindow = [3];

	// Utilisateur attribué aux actions effectuées via l'API (clé personnelle/OAuth2). Sans lui, l'API refuse
	// chaque appel qui connecte une structure plutôt que de l'exécuter sous personne (`ApiData::connect()`, main/Lime.s.php).
	#[\ClosedSource]
	public static ?int $apiUserId = NULL;

	// Les comptes qui voient les écrans du partenariat INRAE hors de la dev, que `getInraeUsers()` lit
	#[\ClosedSource]
	const INRAE_USERS = [];

	// Les comptes hors de l'équipe à qui la production ouvre le design system (main/design/page/index.p.php)
	#[\ClosedSource]
	const DESIGN_USERS = [];

	// Number of days for saving logs
	const KEEP_LOGS = 365;

	// Number of days to cancel account closing
	const CLOSE_TIMEOUT = 90;

	// Authorized authentication
	const AUTH = ['basic'];

	// Maximum allowed people on the same IP to allow banishment by IP
	const MAX_BAN_ON_SAME_IP = 1000;

	// Maximum ban displayed per page on ban admin page
	const MAX_BY_PAGE = 50;
	const LOG_SPLIT = 1;

	const FR = 75;
	const BE = 20;

	const GF = 80;
	const GP = 87;
	const MQ = 151;
	const PM = 181;
	const RE = 189;
	const TF = 217;
	const YT = 247;

	const COUNTRY_FRANCE = [75, 80, 87, 151, 181, 189, 217, 247];
	const COUNTRY_BELGIUM = [20];

	// La clarté d'une couleur libre de l'avatar, en pour cent : les bornes que le modèle du personnage tient lui-même
	const AVATAR_LIGHTNESS_MIN = 4;
	const AVATAR_LIGHTNESS_MAX = 95;

	/**
	 * Le modèle 3D téléversé à la place de l'avatar composé, ouvert à tous quand `FEATURE_UPLOAD_MODEL`
	 * vaut `TRUE`, et sinon à qui appartient à une structure de sa liste.
	 *
	 * ⚠️ Une closure et non une lecture directe de la constante : la constante se définit une fois par
	 * processus (`main/Lime.s.php`), et seule une closure laisse un test éprouver le drapeau
	 * fermé. Même forme que `NotificationSetting::$enabled`.
	 */
	public static \Closure $avatarUpload;

	// L'adresse où l'auteur d'un modèle 3D retiré conteste le retrait (DSA, art. 17), choisie par l'équipe : l'e-mail du
	// retrait l'invite à répondre et y adresse sa réponse quand elle est posée, et ne propose aucune voie de réponse sinon
	public static ?string $avatarUploadContest = NULL;

	public static function isAvatarUploadEnabled(\structure\Structure $eStructure): bool {
		return (self::$avatarUpload)($eStructure);
	}

	/**
	 * Le drapeau des écrans du partenariat INRAE (fiche publique d'une structure, visibilité du profil,
	 * réseaux et coin des formateurs), lu sur le compte connecté.
	 *
	 * ⚠️ Une closure et non une constante calculée sur l'environnement : une constante se définit une
	 * fois par processus, et seule une closure laisse un test éprouver le côté fermé, celui de presque
	 * tous les comptes en production.
	 */
	public static \Closure $inraeEnabled;

	public static function isInraeEnabled(User $eUser): bool {
		return (self::$inraeEnabled)($eUser);
	}

	/**
	 * Les comptes que le drapeau ouvre : tous en dev (`TRUE`), ceux de `INRAE_USERS` en production, en démo et
	 * sur hier, aucun dans le bac à sable, dont les identifiants ne sont pas ceux de la production.
	 *
	 * L'environnement est un argument pour qu'un test lise la valeur de production, `LIME_ENV` étant
	 * fixée pour le processus.
	 */
	public static function getInraeUsers(string $environment = LIME_ENV): bool|array {

		return match($environment) {
			ENV_DEV => TRUE,
			ENV_PROD, ENV_DEMO, ENV_YESTERDAY => self::INRAE_USERS,
			ENV_SANDBOX => []
		};

	}

	/**
	 * La règle du drapeau, séparée de sa valeur : un booléen vaut pour tout le monde, une liste n'ouvre
	 * que ses comptes. Un visiteur sans compte n'y est jamais.
	 */
	public static function acceptsInrae(User $eUser, bool|array $users): bool {

		if(is_bool($users)) {
			return $users;
		}

		return (
			$eUser->notEmpty() and
			in_array($eUser['id'], $users, TRUE)
		);

	}

}

UserSetting::$avatarUpload = fn(\structure\Structure $eStructure): bool => (FEATURE_UPLOAD_MODEL === TRUE or (is_array(FEATURE_UPLOAD_MODEL) and in_array($eStructure['id'], FEATURE_UPLOAD_MODEL, TRUE)));
UserSetting::$inraeEnabled = fn(User $eUser): bool => UserSetting::acceptsInrae($eUser, UserSetting::getInraeUsers());
?>
