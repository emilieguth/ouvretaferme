<?php
declare(strict_types = 1);

// La version de PHP pour laquelle le cadriciel s'écrit. Il refuse de démarrer sous une plus ancienne.
define('LIME_PHP', '8.6');

if(version_compare(PHP_VERSION, LIME_PHP, '<')) {
	http_response_code(500);
	exit('PHP '.LIME_PHP.' or newer is required, PHP '.PHP_VERSION.' is running');
}

// Current time
define("LIME_TIME", hrtime(TRUE));

// Configuration
mb_internal_encoding('UTF-8');
ignore_user_abort(TRUE);

// Path to Lime
define('LIME_DIRECTORY', realpath( __DIR__.'/..'));

// Les environnements que le cadriciel distingue lui-même. LIME_ENV se compare à ces constantes, jamais à une
// chaine, pour que chaque usage d'un environnement se retrouve par son nom. Une application déclare les siens
// de la même façon, avant de définir LIME_ENV.
define('ENV_DEV', 'dev');
define('ENV_PROD', 'prod');

/**
 * Lime main configuration class
 *
 */
class Lime {

	/*
	 * Site URL (protocol + host + port)
	 */
	private static ?string $url = NULL;

	/*
	 * Site host
	 */
	private static ?string $host = NULL;

	/*
	 * Site domain
	 */
	private static ?string $domain = NULL;

	/*
	 * Site protocol
	 */
	private static ?string $protocol = NULL;

	/*
	 * Site port
	 */
	private static ?int $port = NULL;

	/*
	 * Site name
	 */
	private static ?string $name = NULL;

	/*
	 * Hosts served by the application besides the site host, each with its own session
	 */
	private static array $sessionHosts = [];

	/**
	 * Registered apps
	 *
	 * @var array
	 */
	private static array $apps = [];

	/**
	 * Sibling apps for internal builds
	 *
	 * @var array
	 */
	private static array $siblings = [];

	/**
	 * Remote key value
	 *
	 * @var array
	 */
	private static array $remoteKey = [];

	/**
	 * La clé d'un nom que rien n'a posé, que seul le lanceur de tests fournit (`setRemoteKeyFallback()`).
	 */
	private static ?Closure $remoteKeyFallback = NULL;

	/**
	 * Validity of a remote signature, in seconds
	 *
	 * @var int
	 */
	const REMOTE_LIFETIME = 300;
	const REMOTE_SCHEME = 'Signature ';

	/**
	 * Bounds of a signed JSON body : depth as json_decode() counts it, elements counted at every level
	 */
	const REMOTE_DEPTH = 8;
	const REMOTE_ELEMENTS = 1000;

	/**
	 * Get the path for the given app, main by default, which holds the configuration of the installation
	 *
	 * @param string $app
	 */
	public static function getPath(string $app = 'main'): string {
		return LIME_DIRECTORY.'/'.$app;
	}


	/**
	 * Set apps
	 *
	 * @param array $apps
	 */
	public static function setApps(array $apps): void {
		self::$apps = $apps;
	}

	/**
	 * Get apps
	 *
	 * @return array
	 */
	public static function getApps(): array {
		return self::$apps;
	}

	/**
	 * Set siblings
	 *
	 * @param array $siblings
	 */
	public static function setSiblings(array $siblings): void {
		self::$siblings = $siblings;
	}

	/**
	 * Set remoteKey
	 *
	 * @param string $name
	 * @param ?string $value
	 */
	public static function setRemoteKey(string $name, ?string $value): void {
		self::$remoteKey[$name] = $value;
	}

	/**
	 * Get siblings
	 *
	 * @return array
	 */
	public static function getSiblings(): array {
		return self::$siblings;
	}

	/**
	 * Get remoteKey
	 *
	 * @return ?string
	 */
	public static function getRemoteKey(string $name): ?string {

		// Une clé posée à NULL reste absente, repli ou non : un test la retire ainsi pour faire échouer un rendu.
		if(array_key_exists($name, self::$remoteKey) or self::$remoteKeyFallback === NULL) {
			return self::$remoteKey[$name] ?? NULL;
		}

		return (self::$remoteKeyFallback)($name);

	}

	/**
	 * Une clé pour chaque nom que rien n'a posé, le temps d'un lancement de tests.
	 *
	 * Un secret tiré de `main/secret-example.c.php` ne porte aucune clé de route, et le code qui signe
	 * (les PDF, l'avatar) lève sans elle. Seul `\dev\TestLib::run()` pose ce repli et le retire en
	 * sortant : hors des tests, une clé absente reste absente, et sa route reste fermée. Une clé posée,
	 * NULL compris, passe avant le repli.
	 *
	 * @return ?Closure Le repli d'avant
	 */
	public static function setRemoteKeyFallback(?Closure $fallback): ?Closure {

		// PHP_SAPI vient du processus et non de la requête, comme pour Clock::set()
		if(LIME_ENV !== ENV_DEV or PHP_SAPI !== 'cli') {
			throw new Exception('Remote key fallback can only be set by a test');
		}

		$before = self::$remoteKeyFallback;
		self::$remoteKeyFallback = $fallback;

		return $before;

	}

	/**
	 * Sign a remote URL, so that the key never travels and only opens that exact document.
	 *
	 * La clé d'un paquet vaut pour tout le parc et voyage en clair dans la chaîne de requête, donc
	 * dans les journaux d'accès du serveur : ce qu'elle ouvre, elle l'ouvre à qui l'a lue, sur
	 * n'importe quel identifiant. La signature lie l'autorisation aux paramètres demandés et à
	 * l'instant, et la clé reste sur le serveur.
	 *
	 * @param string $name Name of the key
	 * @param string $url Absolute or relative URL, without any remoteKey argument
	 * @return string The same URL, with its signature appended
	 */
	public static function signRemote(string $name, string $url): string {
		return $url.(str_contains($url, '?') ? '&' : '?').'remoteKey='.self::getRemoteSignature($name, $url, NULL);
	}

	/**
	 * Sign a request for a ->remoteHeader() route, for a client that is not a browser
	 *
	 * @param string $name Name of the key
	 * @param string $url Absolute or relative URL, without any remoteKey argument
	 * @param string $method GET or POST, as the route declares it
	 * @param string $body Raw JSON body of a POST request, sent byte for byte as signed
	 * @return string Value of the Authorization header
	 */
	public static function signRemoteHeader(string $name, string $url, string $method = 'GET', string $body = ''): string {

		$signed = match($method) {
			'GET' => NULL,
			'POST' => $body
		};

		if($signed === NULL and $body !== '') {
			throw new Exception('A GET request has no body');
		}

		return self::REMOTE_SCHEME.self::getRemoteSignature($name, $url, $signed);

	}

	/**
	 * @param ?string $body NULL for a GET request, the raw body for a POST request
	 * @return string The signature, as `<time>-<hmac>`
	 */
	private static function getRemoteSignature(string $name, string $url, ?string $body): string {

		$key = self::getRemoteKey($name);

		if($key === NULL or $key === '') {
			throw new Exception('Missing remote key \''.$name.'\'');
		}

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $get);

		$time = \Clock::machine();

		return $time.'-'.hash_hmac('sha256', self::getRemotePayload($name, parse_url($url, PHP_URL_PATH) ?? '', $get, $time, $body), $key);

	}

	/**
	 * Does the signature carried by the request open this exact path and these exact arguments ?
	 *
	 * @param string $name Name of the key
	 * @param string $path Requested path, without its query string
	 * @param array $get Requested arguments, signature included
	 * @param ?string $body NULL for a GET request, the raw body for a POST request
	 */
	public static function verifyRemote(string $name, string $path, array $get, ?string $body = NULL): bool {

		$key = self::getRemoteKey($name);

		// Une clé absente ouvrait la route : NULL !== NULL est faux, et une requête sans argument
		// remoteKey passait donc le contrôle sur toute installation qui n'avait pas posé la clé.
		if($key === NULL or $key === '') {
			return FALSE;
		}

		$remoteKey = $get['remoteKey'] ?? NULL;

		if(is_string($remoteKey) === FALSE) {
			return FALSE;
		}

		$time = self::getRemoteTime($remoteKey);

		if($time === NULL) {
			return FALSE;
		}

		$signature = substr($remoteKey, strpos($remoteKey, '-') + 1);

		return hash_equals(hash_hmac('sha256', self::getRemotePayload($name, $path, $get, $time, $body), $key), $signature);

	}

	/**
	 * The time carried by a signature `<time>-<hmac>`, if it is well formed and still valid
	 */
	private static function getRemoteTime(string $remoteKey): ?int {

		$position = strpos($remoteKey, '-');

		if($position === FALSE) {
			return NULL;
		}

		$time = substr($remoteKey, 0, $position);

		if(ctype_digit($time) === FALSE) {
			return NULL;
		}

		if(abs(\Clock::machine() - (int)$time) > self::REMOTE_LIFETIME) {
			return NULL;
		}

		return (int)$time;

	}

	/**
	 * Does the signature carried by the Authorization header open this exact path and these exact arguments ?
	 *
	 * Une signature en chaîne de requête reste lisible dans les journaux d'accès cinq minutes durant.
	 * Une route qui passe par l'en-tête refuse donc aussi `remoteKey`, sans quoi l'URL signée l'ouvrirait encore.
	 *
	 * @param string $name Name of the key
	 * @param string $path Requested path, without its query string
	 * @param array $get Requested arguments
	 * @param string $authorization Value of the Authorization header
	 * @param ?string $body NULL for a GET request, the raw body for a POST request
	 */
	public static function verifyRemoteHeader(string $name, string $path, array $get, string $authorization, ?string $body = NULL): bool {

		if(
			array_key_exists('remoteKey', $get) or
			str_starts_with($authorization, self::REMOTE_SCHEME) === FALSE
		) {
			return FALSE;
		}

		$get['remoteKey'] = substr($authorization, strlen(self::REMOTE_SCHEME));

		return self::verifyRemote($name, $path, $get, $body);

	}

	/**
	 * The arguments of a signed POST request, decoded from its JSON body, or NULL if the request is refused
	 *
	 * Le corps se lit après tout ce qui se juge sans lui, signature mal formée ou périmée comprise, pour
	 * qu'une requête sans la clé ne fasse ni lire ni hacher un corps de la taille de `post_max_size`.
	 * Un seul type est admis : un corps de formulaire passerait par `parse_str()`, qui tronque sans
	 * erreur au-delà de `max_input_vars` et de `max_input_nesting_level` et ne vérifie pas l'UTF-8 de
	 * ce qu'il décode, alors que `json_decode()` refuse chacun de ces cas.
	 *
	 * @param string $name Name of the key
	 * @param string $path Requested path, without its query string
	 * @param array $get Requested arguments
	 * @param string $authorization Value of the Authorization header
	 * @param string $contentType Value of the Content-Type header
	 * @param string $contentLength Value of the Content-Length header
	 * @param array $files Uploaded files, which a JSON body cannot carry
	 * @param int $bodyMax Largest body accepted, in bytes
	 * @param \Closure $read Reads at most the given number of bytes of the body
	 */
	public static function verifyRemoteBody(string $name, string $path, array $get, string $authorization, string $contentType, string $contentLength, array $files, int $bodyMax, \Closure $read): ?array {

		if(
			str_starts_with($authorization, self::REMOTE_SCHEME) === FALSE or
			self::getRemoteTime(substr($authorization, strlen(self::REMOTE_SCHEME))) === NULL
		) {
			return NULL;
		}

		// Comparé en entier : un `str_contains()` laisserait passer `multipart/form-data; boundary=application/json`.
		if(strtolower(trim(explode(';', $contentType, 2)[0])) !== 'application/json') {
			return NULL;
		}

		if(
			$files !== [] or
			ctype_digit($contentLength) === FALSE or
			(int)$contentLength > $bodyMax
		) {
			return NULL;
		}

		$body = $read($bodyMax + 1);

		if(
			is_string($body) === FALSE or
			strlen($body) !== (int)$contentLength or
			self::verifyRemoteHeader($name, $path, $get, $authorization, $body) === FALSE
		) {
			return NULL;
		}

		try {
			$arguments = json_decode($body, TRUE, self::REMOTE_DEPTH, JSON_THROW_ON_ERROR);
		} catch(\JsonException) {
			return NULL;
		}

		if(
			is_array($arguments) === FALSE or
			count($arguments, COUNT_RECURSIVE) > self::REMOTE_ELEMENTS
		) {
			return NULL;
		}

		return $arguments;

	}

	/**
	 * What gets signed, built the same way on both sides.
	 *
	 * Les arguments sont triés et réassemblés plutôt que repris tels quels : celui qui signe part
	 * d'une chaîne d'URL et celui qui vérifie part de $_GET, et rien ne garantit que les deux
	 * portent leurs clés dans le même ordre.
	 *
	 * Une requête POST ajoute deux lignes, la méthode et l'empreinte de son corps : la charge d'une
	 * requête GET finit par l'instant, en chiffres seuls, donc aucune des deux ne vaut pour l'autre.
	 *
	 * @param ?string $body NULL for a GET request, the raw body for a POST request
	 */
	private static function getRemotePayload(string $name, string $path, array $get, int $time, ?string $body): string {

		unset($get['remoteKey']);
		ksort($get);

		$payload = $name."\n".$path."\n".http_build_query($get)."\n".$time;

		if($body !== NULL) {
			$payload .= "\nPOST\n".hash('sha256', $body);
		}

		return $payload;

	}

	/**
	 * Set urls for each mode (dev, prod...) and select the right URL according to the current mode
	 *
	 * @param array $urls
	 */
	public static function setUrls(array $urls): void {

		if(isset($urls[LIME_ENV]) === FALSE) {
			throw new Exception("No URL for mode '".LIME_ENV."'");
		}

		self::$url = $urls[LIME_ENV];

		[
			'host' => self::$host,
			'domain' => self::$domain,
			'protocol' => self::$protocol,
			'port' => self::$port,
		] = analyze_url(self::$url);

	}

	/**
	 * Declare, for each mode, the hosts that the application serves under their own session, besides the site host
	 *
	 * Their session cookie is set on the host alone: the browser refuses a cookie set from another domain,
	 * and a cookie set on the domain of such a host would reach every subdomain of a domain that is not ours
	 */
	public static function setSessionHosts(array $hosts): void {
		self::$sessionHosts = $hosts[LIME_ENV] ?? [];
	}

	/**
	 * Tells whether a host is one of the hosts declared by setSessionHosts()
	 */
	public static function isSessionHost(?string $host): bool {
		return in_array($host, self::$sessionHosts, TRUE);
	}

	/**
	 * The host of the virtual host that received the request
	 *
	 * The web server reads it from its own configuration (`server_name`), unlike the `Host` header, which
	 * the client writes and which LIME_HOST reads: a request sent to the site host with another `Host`
	 * would otherwise pass for a request of that host
	 */
	public static function getServerName(): ?string {
		return SERVER('SERVER_NAME', '?string');
	}

	/**
	 * The URL of a host declared by setSessionHosts(), with the protocol and port of the site, or the site URL
	 * for any other host
	 *
	 * Only for an answer to the request being served, never for a link sent later: an email or a job has no
	 * host of its own
	 */
	public static function getHostUrl(?string $host = NULL): ?string {

		$host ??= self::getServerName();

		if(self::isSessionHost($host) === FALSE) {
			return self::$url;
		}

		return self::$protocol.'://'.$host.(self::$port === NULL ? '' : ':'.self::$port);

	}

	/**
	 * Set site name
	 *
	 * @return array
	 */
	public static function setName(string $name): void {
		self::$name = $name;
	}

	/**
	 * Get site name
	 *
	 * @return array
	 */
	public static function getName(): ?string {
		return self::$name;
	}

	/**
	 * Get url
	 *
	 * @return array
	 */
	public static function getUrl(): ?string {
		return self::$url;
	}

	/**
	 * Get host from url
	 *
	 * @return array
	 */
	public static function getHost(): ?string {
		return self::$host;
	}

	/**
	 * The hosts declared by setSessionHosts() for the current mode
	 */
	public static function getSessionHosts(): array {
		return self::$sessionHosts;
	}

	/**
	 * Get domain from url
	 *
	 * @return array
	 */
	public static function getDomain(): ?string {
		return self::$domain;
	}

	/**
	 * Get protocol from url
	 *
	 * @return array
	 */
	public static function getProtocol(): ?string {
		return self::$protocol;
	}

	/**
	 * Get port from url
	 *
	 * @return array
	 */
	public static function getPort(): ?int {
		return self::$port;
	}

	/**
	 * Tells whether a URL stays on the site: an absolute path, or an absolute URL on the site host, one of its subdomains
	 * or a session host (setSessionHosts())
	 */
	public static function isSameSite(string $url): bool {

		// Browsers strip tabs and newlines anywhere in a URL, so "/\t/host" is read as "//host"
		if(preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
			return FALSE;
		}

		if(str_starts_with($url, '/')) {
			// Browsers read "//host" and "/\host" as scheme-relative URLs, hence as another host
			return (preg_match('/^\/[\/\\\\]/', $url) === 0);
		}

		if(preg_match('/^https?:\/\/([a-z0-9\.\-]+)(:[0-9]+)?(?=[\/?#]|$)/i', $url, $match) === 0) {
			return FALSE;
		}

		$host = strtolower($match[1]);

		// A session host is another site of the application, which is matched as a whole: never by its domain
		return (
			$host === self::$host or
			str_ends_with($host, '.'.self::$domain) or
			self::isSessionHost($host)
		);

	}

	/**
	 * Returns a URL requested by the client if it stays on the site, $default otherwise
	 */
	public static function getRedirect(?string $url, string $default = '/'): string {

		if($url === NULL or $url === '' or self::isSameSite($url) === FALSE) {
			return $default;
		}

		return $url;

	}

}

require_once LIME_DIRECTORY.'/framework/core/Function.php';
require_once LIME_DIRECTORY.'/framework/core/Package.php';
require_once LIME_DIRECTORY.'/framework/core/Route.php';
require_once LIME_DIRECTORY.'/framework/core/Page.php';
require_once LIME_DIRECTORY.'/framework/core/Action.php';
require_once LIME_DIRECTORY.'/framework/core/Instruction.php';
require_once LIME_DIRECTORY.'/framework/core/Template.php';
require_once LIME_DIRECTORY.'/framework/core/View.php';
require_once LIME_DIRECTORY.'/framework/core/Module.php';
require_once LIME_DIRECTORY.'/framework/core/Data.php';

if(server_exists('SERVER_NAME')) {
	new HttpRoute()->run();
} else {
	new CliRoute()->run();
}
?>
