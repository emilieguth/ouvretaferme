<?php
namespace user;

/**
 * Limitation des tentatives sur les entrées anonymes du site : connexion, mot de passe oublié,
 * inscription, les formulaires publics d'un site de structure, et les appels d'API refusés à
 * l'authentification.
 *
 * Un compteur par sujet (identifiant tenté, adresse e-mail, adresse IP) vit dans Redis avec une
 * fenêtre fixe : il naît à la première tentative, expire seul, et se refuse au-delà de sa limite.
 * L'API a sa propre limitation en base (`api\RateLimitLib`), sur un jeton connu ; ici le sujet est
 * anonyme, donc c'est ce qu'il tente ou d'où il vient qui le désigne. Un appel d'API sans jeton
 * valide est de ceux-là : il ne consomme aucun quota de structure, et coûte pourtant le chargement
 * de PHP et la vérification de la signature avant d'être refusé.
 *
 * La connexion compte les échecs seulement : un mot de passe juste remet le compteur de
 * l'identifiant à zéro, et la limite par adresse IP, dix fois plus haute, protège les identifiants
 * qu'un même poste essaierait à tour de rôle. Les autres entrées comptent chaque envoi, parce
 * qu'elles coûtent à chaque fois (un e-mail part, un compte se crée).
 *
 * Deux entrées sont comptées pour un utilisateur connecté, par son compte. L'envoi d'un modèle 3D
 * d'avatar, dont la conversion lance un processus node à chaque fois, que le modèle soit gardé ou
 * refusé. Et la demande d'une structure au bac à sable, comptée par son appelant sur `increment()`,
 * qui retient un processus le temps d'un appel sortant.
 *
 * La surveillance d'un administrateur (`AdminWatchLib`) y compte aussi ses gestes sensibles et les SMS
 * qu'elle envoie, sur des compteurs à elle : épuiser son plafond ne retient jamais le code du défi.
 *
 * Sans Redis (`\Cache::isDisabled()`), rien n'est compté et rien n'est refusé : la limitation est
 * une protection de production, pas une condition de fonctionnement. La carte de circuitscourts.fr
 * fait exception : chacun de ses chargements est facturé, elle se refuse sans compteur. Les rendus par
 * Chrome d'une instance coupée aussi, refusés par `\main\ChromeLib`, et l'enregistrement d'un client OAuth,
 * dont chaque appel écrit une ligne.
 */
class ThrottleLib {

	const WINDOW_LOGIN = 900;
	const LIMIT_LOGIN = 10;
	const LIMIT_LOGIN_IP = 100;

	// À partir de ce nombre d'échecs, le refus propose de choisir un nouveau mot de passe
	const FORGOTTEN_LOGIN = 5;

	const WINDOW_FORGOTTEN = 3600;
	const LIMIT_FORGOTTEN = 3;
	const LIMIT_FORGOTTEN_IP = 20;

	const WINDOW_SIGN_UP = 3600;
	const LIMIT_SIGN_UP_IP = 10;

	const WINDOW_CONTACT = 3600;
	const LIMIT_CONTACT_IP = 5;

	const WINDOW_API = 900;
	const LIMIT_API_IP = 100;

	// Une clé d'invitation porte 48 bits : 30 clés inconnues par quart d'heure laissent passer un lien périmé
	// recliqué, pas un balayage.
	const WINDOW_INVITE = 900;
	const LIMIT_INVITE_IP = 30;

	const WINDOW_AVATAR_UPLOAD = 86400;
	const LIMIT_AVATAR_UPLOAD = 50;

	// Une commune se trouve en 3 à 6 requêtes, une par pause de la saisie : 60 laissent chercher 10 à 20 communes par heure.
	const WINDOW_PLACE = 3600;
	const LIMIT_PLACE_IP = 60;

	const WINDOW_SEARCH = 3600;
	const LIMIT_SEARCH_IP = 120;

	// Un chargement de carte par page servie : 20 gestes d'exploration par heure et par poste, et un plafond du site
	// par jour qui borne la facture quel que soit le nombre de postes.
	const WINDOW_MAP_IP = 3600;
	const LIMIT_MAP_IP = 20;
	const WINDOW_MAP_SITE = 86400;
	const LIMIT_MAP_SITE = 1000;

	// L'enregistrement d'un client OAuth (RFC 7591), ouvert à tout l'internet, écrit une ligne à chaque appel. Un agent
	// s'enregistre depuis les adresses de son éditeur, partagées par tous ses utilisateurs : le plafond par abonné
	// (IPv4, ou /64 en IPv6) reste haut, et celui du site borne la table entre deux purges. Le plafond du jour par
	// abonné vaut le cinquième de celui du site : un abonné seul ne le vide jamais. Les deux plafonds du jour courent
	// jusqu'à minuit. Valeurs estimées (décidé le 2026-12-11), à revoir sur la mesure de la production.
	const WINDOW_CLIENT_REGISTRATION_IP = 3600;
	const LIMIT_CLIENT_REGISTRATION_IP = 300;
	const WINDOW_CLIENT_REGISTRATION_IP_DAY = 86400;
	const LIMIT_CLIENT_REGISTRATION_IP_DAY = 1000;
	const WINDOW_CLIENT_REGISTRATION_SITE = 86400;
	const LIMIT_CLIENT_REGISTRATION_SITE = 5000;

	// `/mcp` reçoit les appels de tous les utilisateurs d'un agent depuis les adresses de son éditeur : son seau est à
	// part de celui de l'API, et seul un jeton que le serveur n'a pas signé y compte. Valeurs estimées (décidé le
	// 2026-12-11), à revoir sur la mesure de la production.
	const WINDOW_MCP = 900;
	const LIMIT_MCP_IP = 100;

	// Sur la démo, où chacun est connecté d'office : les rendus par Chrome (PDF) et les sessions neuves d'un même
	// poste, par heure. Décidés le 2026-11-14.
	const WINDOW_CHROME = 3600;
	const LIMIT_CHROME_IP = 20;
	const WINDOW_DEMO_SESSION = 3600;
	const LIMIT_DEMO_SESSION_IP = 30;

	const PREFIX = 'throttle-';

	/**
	 * La connexion est-elle encore ouverte à cet identifiant depuis ce poste ?
	 */
	public static function checkLogin(string $login): bool {

		if(
			self::isExceeded('login', self::subjectLogin($login), self::LIMIT_LOGIN) or
			self::isExceeded('login-ip', getIp(), self::LIMIT_LOGIN_IP)
		) {
			return User::fail('connectionThrottled', ['login' => $login]);
		}

		return TRUE;

	}

	public static function failLogin(string $login): void {

		self::hit('login', self::subjectLogin($login), self::WINDOW_LOGIN);
		self::hit('login-ip', getIp(), self::WINDOW_LOGIN);

	}

	/**
	 * Les échecs sont-ils assez nombreux pour que le refus propose un nouveau mot de passe ?
	 */
	public static function isForgottenLogin(string $login): bool {
		return self::count('login', self::subjectLogin($login)) >= self::FORGOTTEN_LOGIN;
	}

	public static function succeedLogin(string $login): void {

		self::clear('login', self::subjectLogin($login));

	}

	/**
	 * Le lien de mot de passe oublié peut-il encore partir vers cette adresse depuis ce poste ?
	 * Chaque demande compte, qu'elle aboutisse ou non : une adresse inconnue coûte une requête et
	 * renseigne sur l'existence du compte.
	 */
	public static function checkForgotten(string $email): bool {

		if(
			self::isExceeded('forgotten', self::subjectLogin($email), self::LIMIT_FORGOTTEN) or
			self::isExceeded('forgotten-ip', getIp(), self::LIMIT_FORGOTTEN_IP)
		) {
			return User::fail('forgottenThrottled');
		}

		self::hit('forgotten', self::subjectLogin($email), self::WINDOW_FORGOTTEN);
		self::hit('forgotten-ip', getIp(), self::WINDOW_FORGOTTEN);

		return TRUE;

	}

	/**
	 * Un compte de plus peut-il se créer depuis ce poste ?
	 */
	public static function checkSignUp(): bool {

		if(self::isExceeded('sign-up-ip', getIp(), self::LIMIT_SIGN_UP_IP)) {
			return User::fail('signUpThrottled');
		}

		self::hit('sign-up-ip', getIp(), self::WINDOW_SIGN_UP);

		return TRUE;

	}

	/**
	 * Un formulaire public d'un site de structure (message, lettre d'information) peut-il encore
	 * être envoyé depuis ce poste ? Le refus est à la charge de l'appelant, qui a son propre module.
	 */
	public static function acceptContact(): bool {

		if(self::isExceeded('contact-ip', getIp(), self::LIMIT_CONTACT_IP)) {
			return FALSE;
		}

		self::hit('contact-ip', getIp(), self::WINDOW_CONTACT);

		return TRUE;

	}

	/**
	 * Un appel d'API peut-il encore tenter de s'authentifier depuis ce poste ? Seuls les refus
	 * comptent, comme pour la connexion : une intégration dont le jeton est valide n'use rien, et un
	 * balayage sans jeton se coupe avant la vérification de la signature.
	 */
	public static function acceptApi(): bool {
		return (self::isExceeded('api-ip', getIp(), self::LIMIT_API_IP) === FALSE);
	}

	public static function failApi(): void {

		self::hit('api-ip', getIp(), self::WINDOW_API);

	}

	/**
	 * `/mcp` répond-il encore à ce poste ? Ses refus se comptent dans leur propre seau, par abonné (`getSubscriber()`),
	 * là où l'API compte par adresse.
	 */
	public static function acceptMcp(): bool {
		return (self::isExceeded('mcp-ip', self::getSubscriber(), self::LIMIT_MCP_IP) === FALSE);
	}

	public static function failMcp(): void {

		self::hit('mcp-ip', self::getSubscriber(), self::WINDOW_MCP);

	}

	/**
	 * Une clé d'invitation peut-elle encore être essayée depuis ce poste ? Seules les clés inconnues
	 * comptent, comme pour l'API : un invité qui suit son lien n'use rien.
	 */
	public static function acceptInvite(): bool {
		return (self::isExceeded('invite-ip', getIp(), self::LIMIT_INVITE_IP) === FALSE);
	}

	public static function failInvite(): void {

		self::hit('invite-ip', getIp(), self::WINDOW_INVITE);

	}

	/**
	 * Un modèle 3D de plus peut-il être converti pour cet utilisateur ? L'envoi compte avant d'être
	 * jugé, refus compris, et se juge sur la valeur que rend l'incrément : deux envois simultanés qui
	 * liraient le compteur avant de l'incrémenter passeraient tous les deux sur la même valeur.
	 */
	public static function acceptAvatarUpload(User $eUser): bool {
		return (self::increment('avatar-upload', (string)$eUser['id'], self::WINDOW_AVATAR_UPLOAD) <= self::LIMIT_AVATAR_UPLOAD);
	}

	/**
	 * Une commune de plus peut-elle être cherchée depuis ce poste ? Chaque recherche appelle
	 * geo.api.gouv.fr, dont le quota est partagé par tout le site. Comptée comme l'avatar, sur la
	 * valeur que rend l'incrément.
	 */
	public static function acceptPlace(): bool {
		return (self::increment('place-ip', getIp(), self::WINDOW_PLACE) <= self::LIMIT_PLACE_IP);
	}

	/**
	 * Une page de recherche de plus peut-elle être servie à ce poste ? Chacune mesure la distance de
	 * toutes les structures situées, et en rejoue deux fois la requête quand le rayon est vide.
	 */
	public static function acceptSearch(): bool {
		return (self::increment('search-ip', getIp(), self::WINDOW_SEARCH) <= self::LIMIT_SEARCH_IP);
	}

	/**
	 * Une carte de plus peut-elle être chargée sur circuitscourts.fr, par ce poste puis par tout le site ? Mapbox
	 * facture chaque chargement. Le poste se juge d'abord, pour qu'un poste refusé n'use pas le plafond du site, et
	 * chaque compte se juge sur la valeur que rend l'incrément.
	 */
	public static function acceptMap(): bool {

		if(\Cache::isDisabled()) {
			return FALSE;
		}

		if(self::increment('map-ip', getIp(), self::WINDOW_MAP_IP) > self::LIMIT_MAP_IP) {
			return FALSE;
		}

		return (self::increment('map-site', \Clock::date(), self::WINDOW_MAP_SITE) <= self::LIMIT_MAP_SITE);

	}

	/**
	 * Un client OAuth de plus peut-il s'enregistrer, depuis ce poste puis sur tout le site ? Comptée comme la carte, le
	 * poste d'abord, à l'heure puis au jour, et refusée comme elle sans Redis : chaque enregistrement écrit une ligne.
	 */
	public static function acceptClientRegistration(): bool {

		if(\Cache::isDisabled()) {
			return FALSE;
		}

		$subscriber = self::getSubscriber();

		if(self::increment('client-registration-ip', $subscriber, self::WINDOW_CLIENT_REGISTRATION_IP) > self::LIMIT_CLIENT_REGISTRATION_IP) {
			return FALSE;
		}

		if(self::increment('client-registration-ip-day', self::getClientRegistrationDaySubject($subscriber), self::WINDOW_CLIENT_REGISTRATION_IP_DAY) > self::LIMIT_CLIENT_REGISTRATION_IP_DAY) {
			return FALSE;
		}

		return (self::increment('client-registration-site', \Clock::date(), self::WINDOW_CLIENT_REGISTRATION_SITE) <= self::LIMIT_CLIENT_REGISTRATION_SITE);

	}

	/**
	 * Les secondes à attendre après un refus d'`acceptClientRegistration()` : jusqu'à minuit quand un plafond du jour
	 * est atteint, celui de l'abonné ou celui du site, la fenêtre de l'heure sinon.
	 */
	public static function getClientRegistrationRetryAfter(): int {

		if(
			self::count('client-registration-ip-day', self::getClientRegistrationDaySubject(self::getSubscriber())) > self::LIMIT_CLIENT_REGISTRATION_IP_DAY or
			self::count('client-registration-site', \Clock::date()) > self::LIMIT_CLIENT_REGISTRATION_SITE
		) {
			return \Clock::shift('tomorrow') - \Clock::timestamp();
		}

		return self::WINDOW_CLIENT_REGISTRATION_IP;

	}

	/**
	 * Le plafond du jour d'un abonné se compte sur la date, comme celui du site : les deux s'ouvrent à minuit.
	 */
	public static function getClientRegistrationDaySubject(string $subscriber): string {
		return $subscriber.' '.\Clock::date();
	}

	/**
	 * L'abonné derrière l'adresse du poste : l'adresse IPv4 entière, le /64 d'une adresse IPv6, préfixe que reçoit un seul
	 * abonné, chaque adresse de ce préfixe lui appartenant. Une adresse IPv4 écrite en IPv6 (`::ffff:a.b.c.d`) reste
	 * celle d'un poste IPv4.
	 */
	private static function getSubscriber(): string {

		$ip = getIp();

		if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === FALSE) {
			return $ip;
		}

		$binary = inet_pton($ip);

		if(str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
			return inet_ntop(substr($binary, 12));
		}

		return bin2hex(substr($binary, 0, 8)).'::/64';

	}

	/**
	 * Ce poste peut-il encore demander un rendu par Chrome sur une instance coupée ? Le rendu ne compte qu'une fois
	 * sa place prise (`hitChrome()`), pour qu'un refus faute de place n'entame pas le quota du poste. L'appelant
	 * (`\main\ChromeLib::runVisitor()`) ne laisse qu'un rendu à la fois par poste, ce qui tient lieu d'incrément jugé.
	 */
	public static function acceptChrome(): bool {
		return (self::isExceeded('chrome-ip', getIp(), self::LIMIT_CHROME_IP) === FALSE);
	}

	public static function hitChrome(): void {

		self::hit('chrome-ip', getIp(), self::WINDOW_CHROME);

	}

	/**
	 * Une session de plus peut-elle s'ouvrir d'office pour ce poste sur la démo ? Chacune écrit une ligne de
	 * session, une ligne de journal et le compte de démonstration : un robot qui ne garde pas son cookie en ouvrirait
	 * une par requête. Sans Redis rien n'est compté et la session s'ouvre.
	 */
	public static function acceptDemoSession(): bool {
		return (self::increment('demo-session-ip', getIp(), self::WINDOW_DEMO_SESSION) <= self::LIMIT_DEMO_SESSION_IP);
	}

	public static function isExceeded(string $scope, string $subject, int $limit): bool {

		if(\Cache::isDisabled()) {
			return FALSE;
		}

		return (int)\Cache::redis()->get(self::key($scope, $subject)) >= $limit;

	}

	public static function count(string $scope, string $subject): int {

		if(\Cache::isDisabled()) {
			return 0;
		}

		return (int)\Cache::redis()->get(self::key($scope, $subject));

	}

	/**
	 * Une tentative de plus. La fenêtre part de la première tentative et ne se prolonge pas aux
	 * suivantes, sinon un flux régulier maintiendrait le refus indéfiniment.
	 */
	public static function hit(string $scope, string $subject, int $window): void {

		self::increment($scope, $subject, $window);

	}

	/**
	 * Une tentative de plus, ou `$value` d'un coup quand un seul geste en compte plusieurs, et le compte qu'elle atteint,
	 * 0 sans Redis. L'expiration se pose à la création de la clé, quand le compte n'atteint que ce qui vient d'y entrer.
	 */
	public static function increment(string $scope, string $subject, int $window, int $value = 1): int {

		if(\Cache::isDisabled()) {
			return 0;
		}

		$key = self::key($scope, $subject);
		$count = \Cache::redis()->increment($key, $value);

		if($count === $value) {
			\Cache::redis()->setTimeout($key, $window);
		}

		return $count;

	}

	public static function clear(string $scope, string $subject): void {

		if(\Cache::isDisabled()) {
			return;
		}

		\Cache::redis()->delete(self::key($scope, $subject));

	}

	private static function key(string $scope, string $subject): string {
		return self::PREFIX.$scope.'-'.$subject;
	}

	/**
	 * Un identifiant ou une adresse e-mail se compare sans la casse, et ne s'écrit pas en clair
	 * dans une clé de cache.
	 */
	private static function subjectLogin(string $login): string {
		return hash('sha256', mb_strtolower(trim($login)));
	}

}
?>
