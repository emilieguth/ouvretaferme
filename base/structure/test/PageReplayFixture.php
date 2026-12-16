<?php
namespace structure;

/**
 * Une route rejouée dans le processus du test, comme `HttpRoute` l'exécute pour un navigateur : l'utilisateur posé
 * connecté, la méthode HTTP, `$_GET`, `$_POST` et `$_REQUEST`, puis `Page::execute()` sur la page et l'action
 * nommées. Repris du rejeu de `base/portability/test/RequestRight.t.php`, que les bancs d'attaque partagent.
 *
 * Le rejeu rend ce que la page a levé, une `\Action` ou toute autre erreur, sans l'exécuter : une `ViewAction` n'est
 * jamais rendue, une `RedirectAction` jamais suivie. Ce qui se juge est donc ce que la page a décidé, et ce qu'elle a
 * écrit en base, que le test relit.
 *
 * Il ne reprend pas `executePage()` de `selling\MarketDeviceFixtureTest`, qui juge aussi la réponse que lit
 * l'appareil de caisse et ne rend qu'une `\Action` : un banc doit recevoir toute erreur levée, une `TypeError` comme
 * un refus, pour séparer ce qu'il ne sait pas juger de ce que la page refuse. Le nom diffère pour la même raison, le
 * banc de `selling` héritant des deux.
 *
 * Un trait, pour les tests qui n'ont pas le même parent. Il vit hors d'un `.t.php`, que le lanceur instancierait
 * (`TestLib::browse()`) : chaque fichier qui en fait `use` le charge d'abord par `require_once`.
 */
trait PageReplayFixture {

	/**
	 * Les gestes de `ModulePage` qui lisent un élément désigné par son identifiant, le formulaire de modification compris,
	 * servis sans verbe d'écriture : un banc d'attaque les rejoue quand il le déclare (`replaysReads()`), et
	 * `AttackBenchSentinel` compte ceux qu'aucun banc ne juge.
	 */
	private static array $gesturesRead = ['read', 'update'];

	/** L'élément que le dernier rejeu a chargé (`$data->e` d'une `ModulePage`), quoi qu'il ait levé ensuite. */
	private ?\Element $elementReplayed = NULL;

	/**
	 * Les routes que déclare chaque fichier de page de `$files`, telles que le routeur les voit : le fichier est
	 * inclus, puis la liste des pages enregistrées se lit sur `Page`. Une route s'y lit par sa page, son nom, ses
	 * méthodes HTTP, et pour une `ModulePage` son module et le geste qui l'a posée (`doUpdate`, `write`, `quick`…),
	 * que donne la méthode de `ModulePage` dans laquelle sa fonction est écrite, avec les variables que cette fonction
	 * reçoit du geste (`validate`, `propertiesAllowed`…), et la fonction que la route exécute : celle de la page pour une
	 * `Page` nue ou un `->post()`, celle que le geste a bâtie pour une `ModulePage`.
	 *
	 * Une fonction que `ModulePage` bâtit sans geste reconnu lève : sa route sortirait sans geste, comme une route
	 * `->post()` écrite dans la page, et ne serait jamais rejouée.
	 *
	 * @param string[] $files Chemins relatifs à la racine du dépôt
	 * @return array<int, array{file: string, request: string, name: string, methods: ?array, type: string, gesture: ?string, module: ?string, class: string, variables: array, closure: \Closure}>
	 */
	protected function getPageRoutes(array $files): array {

		$gestures = $this->getModulePageGestures();
		$moduleFile = new \ReflectionClass(\ModulePage::class)->getFileName();

		$pagesProperty = new \ReflectionProperty(\Page::class, 'pages');

		$routes = [];

		foreach($files as $file) {

			$request = \Package::getPackageFromPath(LIME_DIRECTORY.'/'.$file).'/'.\Package::getFileFromPath(LIME_DIRECTORY.'/'.$file);
			$path = \Package::getFileFromUri($request, 'page');

			if($path === NULL) {
				throw new \Exception('Page '.$request.' introuvable depuis '.$file);
			}

			\Page::includeFile($path);

			foreach($pagesProperty->getValue()[$path] ?? [] as $page) {

				$create = new \ReflectionFunction($page['create'])->getClosureUsedVariables()['create'];
				$owner = new \ReflectionFunction($page['create'])->getClosureThis();

				$gesture = NULL;
				$module = NULL;

				if($owner instanceof \ModulePage) {

					$line = new \ReflectionFunction($create)->getStartLine();

					foreach($gestures as $name => [$start, $end]) {

						if($line >= $start and $line <= $end) {
							$gesture = $name;
							break;
						}

					}

					if($gesture === NULL and new \ReflectionFunction($create)->getFileName() === $moduleFile) {
						throw new \Exception('Route '.$request.':'.$page['name'].' bâtie par ModulePage, ligne '.$line.' de '.basename($moduleFile).', hors de tout geste reconnu (getModulePageGestures())');
					}

					// `read()` et `remote()` bâtissent leur fonction par la même méthode, que le type de la page sépare
					if($gesture === 'read' and $page['type'] === 'remote') {
						$gesture = 'remote';
					}

					$module = new \ReflectionProperty(\ModulePage::class, 'module')->getValue($owner);

				}

				$routes[] = [
					'file' => $file,
					'request' => $request,
					'name' => $page['name'],
					'methods' => $page['request'],
					'type' => $page['type'],
					'gesture' => $gesture,
					'module' => $module,
					'class' => get_class($owner),
					'variables' => ($owner instanceof \ModulePage) ? new \ReflectionFunction($create)->getClosureUsedVariables() : [],
					'closure' => $create,
				];

			}

		}

		return $routes;

	}

	/**
	 * Les lignes de chaque méthode publique de `ModulePage` qui pose une route, pour reconnaître le geste d'une route
	 * à la ligne où sa fonction est écrite. `read()` et `remote()` font bâtir la leur par `elementCallback()`, privée,
	 * qui se lit comme le geste `read`.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	private function getModulePageGestures(): array {

		$gestures = [];

		foreach(new \ReflectionClass(\ModulePage::class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {

			if($method->getDeclaringClass()->getName() === \ModulePage::class) {
				$gestures[$method->getName()] = [$method->getStartLine(), $method->getEndLine()];
			}

		}

		$method = new \ReflectionMethod(\ModulePage::class, 'elementCallback');
		$gestures['read'] = [$method->getStartLine(), $method->getEndLine()];

		return $gestures;

	}

	/**
	 * La route est un `->get()` hors des gestes de `ModulePage`, qui charge lui-même ce qu'il lit : un banc la rejoue
	 * quand il le déclare (`getGetRoutes()`), et `AttackBenchSentinel` compte celles qu'aucun banc ne juge. Un
	 * `match('get')` et un `remote()` ne sont pas de ce type.
	 */
	private static function isGet(array $route): bool {
		return ($route['gesture'] === NULL and $route['type'] === 'get');
	}

	/**
	 * Joue la route `$name` de la page `$request` (`selling/sale`) au nom de `$eUser`, sans structure ouverte, et
	 * rend ce qu'elle lève. L'état du processus est rendu ensuite : utilisateur, méthode HTTP, superglobales, bases
	 * connectées, tampon de sortie, structure ouverte par le test.
	 *
	 * `$address` porte ce que la route lit dans son adresse (`GET()`) quand elle reçoit un POST : la date d'une boutique
	 * publique, la subvention d'une recherche de fiches. Comme sous PHP (`request_order` à `GP`), le corps l'emporte sur
	 * l'adresse dans `$_REQUEST`.
	 *
	 * `$server` pose des variables de `$_SERVER` le temps du rejeu, un en-tête (`HTTP_AUTHORIZATION`) ou l'adresse
	 * (`REQUEST_URI`), NULL en retirant une ; `$body` est le corps brut que la page lit sur `php://input`
	 * (`ReplayBodyStream`), pour une route qu'un agent appelle sans formulaire.
	 *
	 * Une route qui finit sans lever d'action rend `ReplayWithoutActionException`, qui porte ce qu'elle a écrit sur la
	 * sortie : un script servi par `echo` (`/shop/public/embed-full.js`) ne se distingue que par là d'un refus par `return`.
	 */
	protected function replayPage(string $request, string $name, string $method, \user\User $eUser, array $input, array $address = [], array $server = [], ?string $body = NULL): \Throwable {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$packages = \Database::getPackages();

		// La structure que le test a ouverte se rouvre après le rejeu, la page refermant la sienne
		$eStructureConnected = Structure::hasConnected() ? Structure::getConnected() : new Structure();

		$eUserOnlineInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial, $serverInitial] = [$_GET, $_POST, $_REQUEST, $_SERVER];
		[$_GET, $_POST, $_REQUEST] = ($method === 'POST') ? [$address, $input, $input + $address] : [$input + $address, [], $input + $address];

		foreach($server as $variable => $value) {

			if($value === NULL) {
				unset($_SERVER[$variable]);
			} else {
				$_SERVER[$variable] = $value;
			}

		}

		$data = new \stdClass();
		$data->eUserOnline = $eUser;
		// Comme `main\PageLib` à l'ouverture de toute page : une route qui le lit (`ShopPublic::validateLogged()`) prendrait sinon le compte connecté pour un anonyme
		$data->isLogged = \user\ConnectionLib::isLogged();
		$data->logInExternal = NULL;
		$data->browserObsolete = FALSE;

		Structure::resetConnected();

		$level = ob_get_level();
		ob_start();

		try {

			$execute = fn() => \Page::execute([[$request, $name, [], NULL]], $data);

			if($body === NULL) {
				$execute();
			} else {
				ReplayBodyStream::serve($body, $execute);
			}

			$thrown = new ReplayWithoutActionException($request.':'.$name.' n\'a levé aucune action', ob_get_contents());

		} catch(\Throwable $e) {
			$thrown = $e;
		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			$this->elementReplayed = (($data->e ?? NULL) instanceof \Element) ? $data->e : NULL;

			[$_GET, $_POST, $_REQUEST, $_SERVER] = [$getInitial, $postInitial, $requestInitial, $serverInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserOnlineInitial);
			\dev\ErrorPhpLib::resetHiddenParameters();

			$this->resetModels();

			StructureLib::disconnectDatabase($packages);

			if($eStructureConnected->notEmpty()) {
				Structure::setConnected($eStructureConnected);
			}

		}

		return $thrown;

	}

	/** L'élément que le dernier rejeu a chargé, NULL quand la page n'en charge pas par `ModulePage`. */
	protected function getElementReplayed(): ?\Element {
		return $this->elementReplayed;
	}

	/**
	 * Une page interrompue par l'action qu'elle lève peut laisser une requête à moitié posée sur le model partagé d'un
	 * module (`Xxx::model()`), que la lecture suivante du test reprendrait avec ses conditions : un élément relu vide, et
	 * une route suivante refusée pour une raison qui n'est pas la sienne. Chaque model déjà ouvert repart d'une requête nue.
	 */
	private function resetModels(): void {

		foreach(get_declared_classes() as $class) {

			if(is_subclass_of($class, \Element::class) === FALSE or property_exists($class, 'model') === FALSE) {
				continue;
			}

			$property = new \ReflectionProperty($class, 'model');

			if($property->isStatic() and $property->getValue() instanceof \ModuleModel) {
				$property->getValue()->reset();
			}

		}

	}

	/**
	 * Ce qu'un rejeu a levé l'a été depuis `$closure`, ou depuis ce qu'elle appelle : la page a passé ses contrôles et
	 * joué son action. Se lit sur la pile de l'exception, par le fichier et les lignes de la fonction.
	 */
	protected function isThrownFrom(\Throwable $thrown, \Closure $closure): bool {

		$function = new \ReflectionFunction($closure);

		$frames = [['file' => $thrown->getFile(), 'line' => $thrown->getLine()], ...$thrown->getTrace()];

		foreach($frames as $frame) {

			if(
				($frame['file'] ?? NULL) === $function->getFileName() and
				$frame['line'] >= $function->getStartLine() and
				$frame['line'] <= $function->getEndLine()
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le nom court de ce qu'un rejeu a levé, suivi du fichier et de la ligne qui l'ont levé, puis du message d'un refus ou
	 * des codes d'un `FailAction`, que tous ceux de `FailWatch::validate()` lèvent à la même ligne. À lire avant le rejeu
	 * suivant, dont les échecs s'ajouteraient à ces codes (`Fail::log()` les compte pour chaque `FailWatch` encore tenu).
	 */
	protected function describeThrown(\Throwable $thrown): string {

		$text = new \ReflectionClass($thrown)->getShortName().' '.basename($thrown->getFile()).':'.$thrown->getLine();

		if($thrown instanceof \NotAction) {

			$refusal = $this->getRefusedText($thrown);

			if($refusal !== NULL) {
				$text .= ' ('.$refusal.')';
			}

		} else if($thrown instanceof \FailAction) {
			$text .= ' ('.implode(', ', array_map(fn(array $fail) => $fail[0].'\\'.$fail[1], $thrown->getFailWatch()->get())).')';
		} else if($thrown->getMessage() !== '') {
			$text .= ' ('.$thrown->getMessage().')';
		}

		if($thrown instanceof ReplayWithoutActionException) {
			$text .= ' ('.strlen($thrown->output).' octets écrits sur la sortie)';
		}

		return $text;

	}

	/**
	 * Le message d'un refus (`Data does not exist: <module> #<id>`…), ou NULL. Un refus ne porte pas son message sur
	 * l'exception : le cadriciel l'écrit au journal des erreurs à la construction (`NotAction`), et en garde le rendu,
	 * d'où se relit le contrôle refusé.
	 */
	protected function getRefusedText(\NotAction $thrown): ?string {

		$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($thrown) ?? '';

		if(preg_match('/Data (?:does not exist|is unexpected|access is not allowed)[^<\n]*/', preg_replace('/\e\[[0-9;]*m/', '', html_entity_decode(strip_tags($wrong))), $match)) {
			return trim($match[0]);
		}

		return NULL;

	}

}

/**
 * Une route rejouée qui a fini sans lever d'action, avec ce qu'elle a écrit sur la sortie pendant le rejeu.
 */
class ReplayWithoutActionException extends \Exception {

	public function __construct(string $message, public readonly string $output) {
		parent::__construct($message);
	}

}

/**
 * Le corps d'une requête rejouée, servi sur `php://input` le temps du rejeu (`serve()`) : la ligne de commande n'en a
 * pas, et une page le lit par `file_get_contents('php://input')`. Tout autre flux `php://` (`php://memory`, que
 * nyholm ouvre pour le corps d'une réponse PSR-7, `php://temp`, `php://stderr`) s'ouvre par le flux de PHP et se lit à
 * travers celui-ci. `\dev\ApiTestInput` (framework/dev/test/Api.t.php) refuse ces autres flux, d'où celui-ci.
 */
class ReplayBodyStream {

	public $context;

	private static string $body = '';

	/** Le flux de PHP ouvert à la place, pour tout chemin autre que `php://input` */
	private $handle = NULL;

	private int $position = 0;

	public static function serve(string $body, \Closure $replay): mixed {

		self::$body = $body;
		self::register();

		try {
			return $replay();
		} finally {
			stream_wrapper_restore('php');
		}

	}

	private static function register(): void {
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', self::class);
	}

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {

		if($path === 'php://input') {
			$this->position = 0;
			return TRUE;
		}

		stream_wrapper_restore('php');

		try {
			$this->handle = fopen($path, $mode);
		} finally {
			self::register();
		}

		return ($this->handle !== FALSE);

	}

	public function stream_read(int $count): string|false {

		if($this->handle !== NULL) {
			return fread($this->handle, $count);
		}

		$chunk = substr(self::$body, $this->position, $count);
		$this->position += strlen($chunk);

		return $chunk;

	}

	public function stream_write(string $data): int|false {
		return ($this->handle !== NULL) ? fwrite($this->handle, $data) : FALSE;
	}

	public function stream_eof(): bool {
		return ($this->handle !== NULL) ? feof($this->handle) : ($this->position >= strlen(self::$body));
	}

	public function stream_tell(): int|false {
		return ($this->handle !== NULL) ? ftell($this->handle) : $this->position;
	}

	public function stream_seek(int $offset, int $whence): bool {

		if($this->handle !== NULL) {
			return (fseek($this->handle, $offset, $whence) === 0);
		}

		$position = match($whence) {
			SEEK_SET => $offset,
			SEEK_CUR => $this->position + $offset,
			SEEK_END => strlen(self::$body) + $offset,
		};

		if($position < 0) {
			return FALSE;
		}

		$this->position = $position;

		return TRUE;

	}

	public function stream_stat(): array|false {
		return ($this->handle !== NULL) ? fstat($this->handle) : ['size' => strlen(self::$body)];
	}

	public function stream_truncate(int $size): bool {
		return ($this->handle !== NULL) ? ftruncate($this->handle, $size) : FALSE;
	}

	public function stream_flush(): bool {
		return ($this->handle !== NULL) ? fflush($this->handle) : TRUE;
	}

	public function stream_close(): void {

		if($this->handle !== NULL) {
			fclose($this->handle);
		}

	}

}
?>
