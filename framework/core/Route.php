<?php

/**
 * Generic access class
 */
abstract class Route {

	use Notifiable;


	/**
	 * All registered routes
	 */
	private static array $routes = [];

	/**
	 * Request build by constructor
	 */
	protected ?string $request;

	/**
	 * Requested with?
	 */
	protected static ?string $requestedWith = NULL;

	/**
	 * Origin of the request
	 */
	protected static ?string $requestedOrigin = NULL;

	/**
	 * Force context
	 */
	protected static ?string $requestedContext = 'new';

	/**
	 * Request method (GET, POST...)
	 */
	protected static ?string $requestMethod = NULL;

	/**
	 * Memory given back by the first shutdown function, see reserveMemory()
	 */
	private static ?string $reserve = NULL;

	/**
	 * Register a list of routes
	 *
	 * @param array $routes
	 */
	public function register(array $routes) {
		self::$routes += $routes;
	}

	/**
	 * Returns selected page class
	 *
	 * @return string Class name
	 */
	public function run() {

		// Clean inputs
		array_utf8($_GET);
		array_utf8($_POST);
		array_utf8($_REQUEST);

		// Handle fatal errors
		$this->handleErrors();

		// Build compatible pages from the request
		Page::run($this->request, TRUE);

	}

	/**
	 * The memory limit still holds during shutdown functions: a process that may die on it reserves
	 * enough memory to log the error and report it afterwards.
	 */
	public static function reserveMemory(int $bytes): void {
		self::$reserve = str_repeat(' ', $bytes);
	}

	/**
	 * `$method` choisit les routes d'une autre méthode que celle de la requête : la page où mène une redirection se
	 * lit sous GET, quelle que soit la méthode du geste qui la lève.
	 */
	public static function getCompatiblePages(string $request, bool $redirect = FALSE, ?string $method = NULL): array {

		// Look for compatible route
		$requestChunk = explode('/', rtrim($request, '/'));
		$requestSize = count($requestChunk);
		$requestSlash = (substr($request, -1) === '/');

		$pages = [];

		$routes = self::$routes[$method ?? Route::getRequestMethod()] ?? [];

		foreach($routes as $name => $route) {

			$routeSize = count($route['route']);
			$routeSlash = (substr($name, -1) === '/');

			if($routeSize !== $requestSize) {
				continue;
			}

			$requestCompatible = TRUE;
			$requestInput = [];

			for($i = 0; $i < $routeSize; $i++) {

				$routePart = $route['route'][$i];
				$requestPart = $requestChunk[$i];

				$trailingRouteIndex = strpos($routePart, ':');
				$trailingRequestIndex = strpos($requestPart, ':');
				$trailingRoutePart = '';
				$trailingRequestPart = '';

				if($trailingRouteIndex !== FALSE) {
					$trailingRoutePart = substr($routePart, $trailingRouteIndex);
				}
				if($trailingRequestIndex !== FALSE) {
					$trailingRequestPart = substr($requestPart, $trailingRequestIndex);
				}

				if($trailingRequestPart !== $trailingRoutePart) {
					$requestCompatible = FALSE;
					break;
				}

				if($routePart !== '' and $routePart[0] === '{') {

					if($trailingRequestIndex !== FALSE) {
						$key = substr($routePart, 1, strpos($routePart, '}') - 1);
						$value = substr($requestPart, 0, -strlen($trailingRequestPart));
					} else {
						$key = substr($routePart, 1, -1);
						$value = $requestPart;
					}

					if(strpos($key, '@') !== FALSE) {

						[$key, $cast] = explode('@', $key, 2);

						$requestCompatible = Filter::check($cast, $value);

					} else {
						$requestCompatible = TRUE;
					}

					$requestInput[$key] = $value;

				} else {
					$requestCompatible = ($routePart === $requestPart);
				}

				if($requestCompatible === FALSE) {
					break;
				}

			}

			if($requestCompatible === TRUE) {

				$priority = $route['priority'];

				if($requestSlash !== $routeSlash and $redirect) {
;
					if($requestSlash) {
						$rewrite = rtrim(LIME_REQUEST_PATH, '/').LIME_REQUEST_ARGS;
					} else {
						$rewrite = LIME_REQUEST_PATH.'/'.LIME_REQUEST_ARGS;
					}

					$priority += 100;

				} else {
					$rewrite = NULL;
				}

				$pages[$priority] = [
					$route['request'],
					$name,
					$requestInput,
					$rewrite
				];

			}

		}

		return $pages;

	}

	public static function getRequestedWith(): ?string {
		return self::$requestedWith;
	}

	/**
	 * Rend le processus à la ligne de commande, pour la passe de tests : un test qui joue une requête ajax et ne
	 * rend pas la main laisserait les classes suivantes hors des gardes réservées aux tests.
	 */
	public static function resetRequestedWith(): void {

		// PHP_SAPI vient du processus et non de la requête, comme pour Clock::set()
		if(LIME_ENV !== ENV_DEV or PHP_SAPI !== 'cli') {
			throw new Exception('Requested with can only be reset by a test');
		}

		self::$requestedWith = 'cli';

	}

	public static function getRequestedOrigin(): ?string {
		return self::$requestedOrigin;
	}

	public static function getRequestedContext(): string {
		return self::$requestedContext;
	}

	public static function getRequestMethod(): string {
		return self::$requestMethod;
	}

	/**
	 * Loads package.c.php, Lime.s.php, asset.c.php, route.c.php
	 */
	protected function loadConf(string $request) {

		require_once Lime::getPath().'/package.c.php';

		// Lime.s.php charge le secret.c.php de la machine, qui déclare l'environnement
		require Lime::getPath().'/Lime.s.php';

		if(LIME_ENV !== ENV_DEV and is_file(Lime::getPath().'/asset.c.php')) {
			require_once Lime::getPath().'/asset.c.php';
		}

		// Hors dev, route.c.php est lu tel qu'il a été déployé et rien n'est à régénérer : il part dans le
		// commit qui ajoute ou déplace une page, sinon la production ignore l'adresse nouvelle ou l'envoie
		// à l'ancien package.
		if(LIME_ENV === ENV_DEV) {

			require_once Lime::getPath('framework').'/dev/lib/Package.l.php';

			try {

				// Ces constructions dépendent de Lime::getApps() défini dans Lime.s.php : à faire après
				$libPackage = new dev\PackageLib($request);

				if($libPackage->isBuilt() === FALSE) {
					$libPackage->build();
				}

			} catch(Exception $e) {

			}

		}

		require_once Lime::getPath().'/route.c.php';

		if(LIME_ENV === ENV_DEV) {
			self::notify('loadConf');
		}

	}

	protected function handleErrors() {

		// Une erreur non rattrapée écrit chemins et arguments dans la réponse, quel que soit le php.ini du serveur
		if(LIME_ENV !== ENV_DEV and PHP_SAPI !== 'cli') {
			ini_set('display_errors', '0');
		}

		// Start error handler
		set_error_handler(function($code, $message, $file, $line) {
			\dev\ErrorPhpLib::handle(dev\Error::PHP, $code, $message, $file, $line);
			error_clear_last();
		});

		// Handle exceptions
		set_exception_handler(function($e) {

			// Une connexion perdue annule seule sa transaction, et l'erreur d'origine reste à enregistrer
			try {
				ModuleModel::rollBackEverything();
			}
			catch(Exception) {
			}

			dev\ErrorPhpLib::handle($e);

			(new StatusAction(500))->run();

			// PHP sort en code 0 quand un gestionnaire a pris l'exception : un cron, un script de
			// configure ou une passe de tests arrêtés là passeraient pour réussis auprès de qui ne lit
			// que le code. 255 est celui que PHP rend sans gestionnaire, et sur une erreur fatale.
			// Le SAPI décide, pas Route::getRequestedWith() : en dev, une requête HTTP peut se dire cli.
			if(PHP_SAPI === 'cli') {
				exit(255);
			}

		});

		// Shutdown function for errors
		register_shutdown_function(function() {

			self::$reserve = NULL;

			$lastError = error_get_last();

			if($lastError) {
				dev\ErrorPhpLib::handle(dev\Error::PHP, $lastError['type'], $lastError['message'], $lastError['file'], $lastError['line']);
			}

		});

		// Shutdown function that send default content type if no action has been thrown
		register_shutdown_function(function() {

			if(Action::ran() === 0) {
				new VoidAction()->run();
			}

		});

	}

}

/**
 * Run lime in http mode
 */
class HttpRoute extends Route {

	/**
	 * Build environment
	 */
	public function __construct() {

		// Rien de la requête ne se lit avant ce refus, ni l'application, ni la page : une requête forgée les
		// désigne justement
		if(self::isQueryForged(SERVER('QUERY_STRING', 'string', ''))) {
			http_response_code(400);
			exit;
		}

		ob_start();

		// Get access
		if(server_exists('HTTP_X_REQUESTED_WITH')) {

			$requestedWith = SERVER('HTTP_X_REQUESTED_WITH');

			// Le client ne décide pas du mode ligne de commande : il ouvrirait les pages
			// ->cli() et ->cron(), qui ne portent aucun contrôle d'accès
			self::$requestedWith = ($requestedWith === 'cli') ? 'http' : $requestedWith;

			if(self::$requestedWith === 'ajax') {
				self::$requestedOrigin = SERVER('HTTP_X_REQUESTED_ORIGIN', '?string');
			}

			self::$requestedContext = SERVER('HTTP_X_REQUESTED_CONTEXT', ['new', 'reuse'], 'new');

		} else {
			self::$requestedWith = 'http';
		}

		// Defines current host
		define("LIME_HOST", $_SERVER['HTTP_HOST'] ?? Lime::getHost());

		$request = GET('limeName');
		$request = ltrim($request, '/');

		str_utf8($request);

		define('LIME_PAGE_REQUESTED', $request);

		// Get required configuration files
		$this->loadConf($request);

		// Clean GET and REQUEST arrays
		unset($_GET['limeName'], $_REQUEST['limeName']);
		unset($_GET['limeMode'], $_REQUEST['limeMode']);
		// limeApp et limeEnv ne sont les arguments d'aucune page : posés par un vhost que nginx n'a pas relu,
		// ils entreraient dans la charge que signe une route ->remote() (Lime::getRemotePayload()) et la
		// feraient refuser
		unset($_GET['limeApp'], $_REQUEST['limeApp']);
		unset($_GET['limeEnv'], $_REQUEST['limeEnv']);

		// Save request
		$limeRequest = SERVER('REQUEST_URI');

		if(str_contains($limeRequest, '?')) {
			$position = strpos($limeRequest, '?');
			$limeRequestArgs = substr($limeRequest, $position);
			$limeRequestPath = substr($limeRequest, 0, $position);
		} else {
			$limeRequestArgs = '';
			$limeRequestPath = $limeRequest;
		}

		define('LIME_URL', Lime::getProtocol().'://'.LIME_HOST.$limeRequest);
		define('LIME_REQUEST', $limeRequest);
		define('LIME_REQUEST_PATH', $limeRequestPath);
		define('LIME_REQUEST_ARGS', $limeRequestArgs);

		// Save request method
		self::$requestMethod = SERVER('REQUEST_METHOD', 'string', 'GET');

		if(in_array(Route::getRequestMethod(), ['GET', 'POST', 'DELETE', 'PATCH', 'OPTIONS', 'HEAD', 'PUT']) === FALSE) {
			header("HTTP/1.0 405 Method Not Allowed");
			exit;
		}

		$this->request = $request;

	}

	/**
	 * Le vhost pose `limeName` une fois après les arguments du client, et
	 * `limeName=$1` recopie le chemin demandé : un `&` dans le chemin y ajoute une occurrence, que `$_GET`
	 * retient puisqu'elle vient en dernier. Chaque clé se compte morceau par morceau, lue par `parse_str()`
	 * comme PHP la lit (`limeName[]`, `%6CimeName`), puis doit être une chaîne dans ce que PHP rend de la
	 * chaîne entière, qui efface une clé trop imbriquée. `limeAccess` ne vient jamais d'une requête web.
	 */
	public static function isQueryForged(string $query): bool {

		$counts = ['limeName' => 0, 'limeAccess' => 0];

		// PHP sépare les arguments sur chacun des caractères de arg_separator.input
		$separators = preg_quote(ini_get('arg_separator.input'), '/');

		foreach(preg_split('/['.$separators.']/', $query) as $segment) {

			parse_str($segment, $argument);

			$name = array_key_first($argument);

			if($name !== NULL and array_key_exists($name, $counts)) {
				$counts[$name]++;
			}

		}

		if($counts['limeAccess'] > 0) {
			return TRUE;
		}

		parse_str($query, $arguments);

		return (
			$counts['limeName'] !== 1 or
			is_string($arguments['limeName'] ?? NULL) === FALSE
		);

	}

}

/**
 * Run lime in cli mode
 *
 * Une ligne de commande que la route refuse sort en code 2, comme un refus de dev/test : rien n'a
 * tourné, et le code 0 la ferait passer pour réussie auprès de qui ne lit que le code de sortie.
 */
class CliRoute extends Route {

	private ?string $env = NULL;

	/**
	 * Build environment
	 */
	public function __construct() {

		self::$requestedWith = 'cli';

		/*
		 * Get all arguments
		 */
		$args = array_slice(SERVER('argv', 'array'), 1);

		// Defines current host
		define("LIME_HOST", NULL);

		if(empty($args)) {
			$this->getHelp();
		}

		$param = NULL;
		$run = NULL;

		$_SERVER['constants'] = [];

		foreach($args as $position => $arg) {

			if($param !== NULL) {

				switch($param) {

					case 'env' :
						$this->env = $arg;
						break;

					case 'constant' :
						$constant = $this->getArgument($arg, FALSE);
						if($constant !== NULL) {
							foreach($constant as $name => $value) {
								define($name, $value);
								$_SERVER['constants'][$name] = $value;
							}
						} else {
							$this->getHelp();
						}
						break;

					default :
						break(2);

				}

				$param = NULL;

			} else {

				switch($arg) {

					case '-e' :
						$param = 'env';
						break;

					case '-c' :
						$param = 'constant';
						break;

					case '-r' :
						$position++;
						$run = $args[$position];
						break(2);

					default :
						break(2);

				}

			}

		}

		$this->extractArguments($args, $position);

		// Save request
		$request = $args[$position];

		str_utf8($request);

		define('LIME_PAGE_REQUESTED', $request);

		define('LIME_REQUEST_PATH', '/'.$request);
		define('LIME_REQUEST_ARGS', ($_GET ? '?'.http_build_query($_GET) : ''));
		define('LIME_REQUEST', LIME_REQUEST_PATH.LIME_REQUEST_ARGS);

		// Save request method
		self::$requestMethod = 'GET';

		// Get required configuration files
		$this->loadConf($request);

		// L'environnement est celui que déclare le secret.c.php de la machine, et -e le redit : une
		// commande écrite pour la production et lancée sur un poste de dev, ou l'inverse, s'arrête là
		if($this->env !== LIME_ENV) {
			echo "Error: -e ".($this->env ?? '?')." does not match the environment of this machine\n";
			exit(2);
		}

		$this->request = $request;

		if($run) {

			eval('class Php {
				public function run() {
					'.$run.'
				}
			}');

			Page::doInit('cli');

			$object = new Php;
			$object->run();
			exit;

		}

	}


	/**
	 * Extract get and request arguments
	 *
	 * @param array $args
	 * @param int $position
	 */
	private function extractArguments(array $args, int $position) {

		$args = array_slice($args, $position + 1);

		foreach($args as $arg) {

			if($arg === "") {
				continue;
			}

			$argument = $this->getArgument($arg, TRUE);

			if($argument !== NULL) {
				$_GET = array_merge_recursive($_GET, $argument);
				$_REQUEST = array_merge_recursive($_REQUEST, $argument);
			} else {
				echo "Error: Page arguments must have the following syntax: name=value ('".$arg."' found)\n";
				exit(2);
			}

		}

	}


	/**
	 * Get argument name and value
	 */
	private function getArgument(string $string, bool $withArrays): ?array {

		if(preg_match("/^([a-z0-9\_\-".($withArrays ? '\\[\\]' : '')."]+)=(.*)$/si", $string, $match) ) {

			$name = $match[1];
			$value = $match[2];

			$first = substr($value, 0, 1);
			$last = substr($value, -1);

			if(
				$first === $last and
				($first === '"' or $first === '\'')
			) {

				$value = substr($value, 1, -1);
				$value = stripcslashes($value);

			}

			if(strpos($name, '[')) {

				if(preg_match('/^([a-z0-9\_\-]+)(\[[a-z0-9\_\-]+\])+$/si', $name, $list) > 0) {

					$names = explode('[', str_replace(']', '', $name));

					$arg = [];
					$currentArg = &$arg;

					foreach(array_slice($names, 0, -1) as $name) {
						$currentArg[$name] = [];
						$currentArg = &$currentArg[$name];
					}

					$currentArg[last($names)] = $value;

					return $arg;

				} else {
					echo "Error: Invalid argument name: ".$name."\n";
					exit(2);
				}

			} else {
				return [$name => $value];
			}

		} else {
			return NULL;
		}

	}


	/**
	 * Need help
	 */
	private function getHelp() {

		echo "Usage: php lime.php [options] [page] [arguments]\n\n".
		"[options]\n".
		"	-e env\n".
		"		Environment of this machine, as declared by secret.c.php (required)\n".
		"	-r 'phpCode'\n".
		"		Run PHP code\n".
		"	-c NAME=VALUE\n".
		"		Define a PHP constant\n".
		"[page]\n".
		"	Page to run\n".
		"[arguments]\n".
		"	name=value\n".
		"		Add GET arguments to the page\n\n".
		"";

		exit(2);

	}

}
?>
