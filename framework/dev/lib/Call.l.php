<?php
namespace dev;

/**
 * Les noms que des lignes de PHP appellent et que leur arbre ne définit pas, et les citations mortes
 * de leurs commentaires.
 *
 * Joué dans l'arbre même qu'il juge : l'autoload du cadriciel y charge les classes **de cet arbre**,
 * et un nom se juge par `class_exists()`, `method_exists()` et la réflexion, jamais par une recherche
 * de déclaration dans le texte. Une méthode héritée (`ShopLogoUi::getCamera`, définie dans `MediaUi`)
 * ne se trouve dans aucun fichier qui porte le nom de la classe appelée, et seul PHP sait la
 * rattacher. Une constante se juge comme une méthode : `7c2e8810d` a poussé
 * `Member::ACCESS => self::urlAccess($eStructure)` sans la constante, que seul un autre lot déclarait,
 * et toute page de structure levait.
 *
 * Entrée de `run()` : `[<chemin> => [<ligne>, …] | TRUE]`, chemins relatifs au dossier courant, qui
 * est la racine de l'arbre jugé ; `TRUE` lit toutes les lignes du fichier. Sortie :
 * `['absents' => [<appel>, …], 'morts' => [<appel>, …], 'dynamiques' => [<verdict>, …]]`, où un appel est
 * `['nom' => '<Classe>' | '<Classe::methode>' | '<Classe::CONSTANTE>', 'fichier' => '<chemin>', 'ligne' => <n>, 'cause' => '<texte>']`,
 * et un verdict celui d'un `$var::methode(` (`judgeDynamic()`) : `variable`, `methode`, `fichier`,
 * `ligne`, `statut` (`garanti`, `non résolu`, `vérifié` ou `nommé`), `classes`, `manquantes`. Un appel
 * nommé est aussi un absent, marqué `'dynamique' => TRUE`. Les clés restent celles que lisent les
 * appelants, en français, et les descriptions internes des appels les suivent.
 *
 * `runFromEnvironment()` lit la même entrée en JSON dans le fichier que nomme `OTF_CALLS`, et écrit la
 * sortie dans celui que nomme `OTF_CALLS_OUTPUT` : c'est la forme d'un appelant qui lance ce contrôle
 * dans une copie de l'arbre, où la sortie standard porte les avertissements du démarrage.
 * `OTF_CALLS_EXTENSIONS` nomme un JSON `{"classes": […], "methodes": […]}` en minuscules, des classes
 * et méthodes qu'un autre PHP déclare (Imagick dans un conteneur) : sans lui,
 * `\Imagick::pingImageBlob()` passait pour une méthode définie nulle part.
 *
 * ⚠️ Ce fichier ne déclare que `CallLib`. Un appelant le charge par `require` depuis une copie avant de
 * juger un arbre qui porte aussi `framework/dev/lib/Call.l.php` : une seconde classe déclarée ici
 * serait chargée de nouveau par `loadSecondary()` et lèverait « Cannot declare class » (vérifié par
 * `framework/dev/test/Call.t.php`).
 */
class CallLib {

	const NAMES = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_STATIC];

	/**
	 * @var array{classes: string[], methodes: string[]}
	 */
	private static array $extensions = ['classes' => [], 'methodes' => []];

	// Les mémoïsations d'un passage, que run() vide : chacune dépend de l'arbre et des lignes jugées.
	private static array $classes = [];
	private static array $factoryFiles = [];
	private static ?array $defined = NULL;
	private static ?array $called = NULL;

	/**
	 * Lit l'entrée et les extensions dans les fichiers que nomme l'environnement, et y écrit la sortie.
	 */
	public static function runFromEnvironment(): void {

		$input = json_decode(file_get_contents(getenv('OTF_CALLS')), TRUE);
		$extensions = (getenv('OTF_CALLS_EXTENSIONS') === FALSE) ? ['classes' => [], 'methodes' => []] : json_decode(file_get_contents(getenv('OTF_CALLS_EXTENSIONS')), TRUE);

		file_put_contents(getenv('OTF_CALLS_OUTPUT'), json_encode(self::run($input['lignes'], $extensions)));

	}

	/**
	 * @param array<string, int[]|true> $linesByPath
	 * @param array{classes: string[], methodes: string[]} $extensions
	 */
	public static function run(array $linesByPath, array $extensions = ['classes' => [], 'methodes' => []]): array {

		self::$extensions = $extensions;
		self::$classes = [];
		self::$factoryFiles = [];
		self::$defined = NULL;
		self::$called = NULL;

		$absentCalls = [];
		$deadQuotes = [];
		$dynamics = [];

		foreach($linesByPath as $path => $lines) {

			if(is_file($path) === FALSE) {
				continue;
			}

			if(is_array($lines)) {
				$lines = array_fill_keys($lines, TRUE);
			}

			['code' => $code, 'objets' => $objects, 'dynamiques' => $dynamicCalls, 'commentaires' => $comments, 'declarees' => $declared, 'jetons' => $tokens] = self::read($path, $lines);

			foreach($dynamicCalls as $call) {

				$verdict = self::judgeDynamic($call, $path, $declared, $tokens);
				$dynamics[] = $verdict;

				// Seul un appel nommé est un absent : un appel non résolu se juge chez l'appelant, qui seul sait
				// ce que l'arbre de travail porte de plus que les lignes lues.
				foreach($verdict['manquantes'] as $missing) {
					$absentCalls[] = [
						'nom' => $missing['classe'].'::'.$call['methode'],
						'fichier' => $path,
						'ligne' => $call['ligne'],
						'cause' => $missing['cause'].', sur une classe que '.$call['variable'].' peut désigner',
						'dynamique' => TRUE,
					];
				}

			}

			foreach($code as $call) {
				$verdict = self::judge($call, $path, $declared, FALSE) ?? self::judgeArguments($call, $path);
				if($verdict !== NULL) {
					$absentCalls[] = $verdict;
				}
			}

			foreach($objects as $call) {
				if(self::isKnownMethod($call['methode'], $path, $linesByPath) === FALSE) {
					$absentCalls[] = [
						'nom' => '->'.$call['methode'],
						'fichier' => $path,
						'ligne' => $call['ligne'],
						'cause' => 'méthode définie nulle part',
					];
				}
			}

			foreach($comments as $call) {
				$verdict = self::judge($call, $path, $declared, TRUE);
				if($verdict !== NULL) {
					$deadQuotes[] = $verdict;
				}
			}

		}

		return ['absents' => $absentCalls, 'morts' => $deadQuotes, 'dynamiques' => $dynamics];

	}

	/**
	 * Le nom complet d'une classe telle que PHP la résout à cet endroit du fichier.
	 *
	 * Une classe ne retombe jamais sur l'espace global : `new Exception()` dans `namespace selling;`
	 * cherche `selling\Exception`, et c'est ce que l'appel lèverait en production.
	 */
	private static function resolve(string $name, string $namespace, array $alias): string {

		if(str_starts_with($name, '\\')) {
			return substr($name, 1);
		}

		if(str_starts_with($name, 'namespace\\')) {
			return ltrim($namespace.'\\'.substr($name, 10), '\\');
		}

		$segments = explode('\\', $name, 2);
		$head = strtolower($segments[0]);

		if(isset($alias[$head])) {
			return $alias[$head].(isset($segments[1]) ? '\\'.$segments[1] : '');
		}

		return ltrim($namespace.'\\'.$name, '\\');

	}

	/**
	 * Ce que la classe ne permet pas d'appeler, ou NULL quand l'appel se résout.
	 *
	 * Le chargement d'une classe peut lever (un parent absent, une interface absente) : c'est alors la
	 * cause qui est rendue, puisque l'appel lèverait la même chose en production.
	 */
	private static function check(string $class, ?string $method, ?string $constant = NULL): ?string {

		try {

			if(array_key_exists($class, self::$classes) === FALSE) {
				self::$classes[$class] = (class_exists($class) or interface_exists($class) or trait_exists($class) or self::loadSecondary($class));
				// Une classe d'une extension que seul le conteneur charge ne se juge pas ici.
				if(self::$classes[$class] === FALSE and in_array(strtolower(ltrim($class, '\\')), self::$extensions['classes'], TRUE)) {
					self::$classes[$class] = NULL;
				}
			}

			// NULL : la classe dépend d'une bibliothèque embarquée, et le contrôle ne peut rien en dire.
			if(self::$classes[$class] === NULL) {
				return NULL;
			}

			if(self::$classes[$class] === FALSE) {
				return 'classe absente';
			}

			// `__callStatic()` et `__call()` répondent à tout nom : le contrôle n'a alors rien à opposer à l'appel.
			if($method !== NULL and method_exists($class, $method) === FALSE and method_exists($class, '__callStatic') === FALSE and method_exists($class, '__call') === FALSE) {
				return 'méthode absente';
			}

			// La réflexion lit aussi un cas d'enum, une constante héritée d'un parent ou d'une interface, et
			// une constante privée ou protégée, que `defined()` ne voit pas depuis l'extérieur de sa classe.
			if($constant !== NULL and new \ReflectionClass($class)->hasConstant($constant) === FALSE) {
				return 'constante absente';
			}

		} catch(\Throwable $error) {

			// Une bibliothèque embarquée (`League\OAuth2\…`) se charge par le `require` de son autoload,
			// que l'application fait au moment de s'en servir et que le contrôle ne fait pas : une dépendance
			// hors des paquets du dépôt qui manque au chargement ne dit rien du commit.
			if(
				preg_match('/"([^"]+)" not found/', $error->getMessage(), $missing) === 1 and
				\Package::exists(explode('\\', ltrim($missing[1], '\\'))[0]) === FALSE
			) {
				self::$classes[$class] = NULL;
				return NULL;
			}

			self::$classes[$class] = FALSE;
			return 'chargement en échec ('.$error->getMessage().')';

		}

		return NULL;

	}

	/**
	 * Charge une classe déclarée dans un fichier de son paquet qui ne porte pas son nom.
	 *
	 * L'autoload ne trouve que la classe principale d'un fichier : `\queue\TaskPostponed` vit dans
	 * `framework/queue/lib/Queue.l.php` et n'existe qu'une fois `QueueLib` chargée. Sans ce repli, le
	 * verdict dépendait de l'ordre du passage, un appel passant quand un autre avait chargé le fichier
	 * plus tôt. Le contrôle accepte alors une classe que l'application ne résout qu'à travers sa voisine,
	 * ce qui est la convention du dépôt pour les classes secondaires et non un défaut du commit.
	 */
	private static function loadSecondary(string $class): bool {

		$segments = explode('\\', ltrim($class, '\\'));

		if(count($segments) !== 2 or \Package::exists($segments[0]) === FALSE) {
			return FALSE;
		}

		[$package, $short] = $segments;
		$declaration = '/^namespace\s+'.preg_quote($package, '/').'\s*;.*^\s*(?:(?:abstract|final|readonly)\s+)*(?:class|interface|trait|enum)\s+'.preg_quote($short, '/').'\b/ims';

		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\Package::getPath($package), \FilesystemIterator::SKIP_DOTS));

		foreach($files as $file) {

			if(
				$file->getExtension() !== 'php' or
				self::isConfiguration(substr($file->getPathname(), strlen(LIME_DIRECTORY) + 1)) or
				preg_match($declaration, file_get_contents($file->getPathname())) !== 1
			) {
				continue;
			}

			require_once $file->getPathname();

			if(class_exists($class, FALSE) or interface_exists($class, FALSE) or trait_exists($class, FALSE)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La configuration de l'installation, `main/secret.c.php` et ses modèles, depuis la racine : elle
	 * porte les clés de l'installation et ne se lit pas, même en mémoire, par aucun parcours.
	 */
	private static function isConfiguration(string $path): bool {
		return (preg_match('/^main\/secret[^\/]*\.c\.php$/', $path) === 1);
	}

	/**
	 * La méthode appelée sur l'instance que crée `new Classe(…)`, quand l'expression s'y enchaîne.
	 *
	 * @param int $rang Le rang du jeton qui suit le nom de la classe.
	 */
	private static function getChainedMethod(\Closure $tokenAt, int $rank, ?int &$opening = NULL): ?string {

		if($tokenAt($rank)[0] !== '(') {
			return NULL;
		}

		$open = 0;

		do {

			$type = $tokenAt($rank)[0];

			if($type === NULL) {
				return NULL;
			}

			if($type === '(') {
				$open++;
			} else if($type === ')') {
				$open--;
			}

			$rank++;

		} while($open > 0);

		if(in_array($tokenAt($rank)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and $tokenAt($rank + 1)[0] === T_STRING and $tokenAt($rank + 2)[0] === '(') {
			$opening = $rank + 2;
			return $tokenAt($rank + 1)[1];
		}

		return NULL;

	}

	/**
	 * Le jeton de rang `$rang` est-il dans le corps d'une fermeture, `fn() =>` ou `function() {` ?
	 * `$this` y désigne ce que l'appelant lie, et l'ORM lie le module : `or()` exécute chaque
	 * fermeture par `->call($this)` (`framework/core/Module.php`), donc `fn() => $this->whereX()`
	 * se résout sur le module et non sur la classe qui l'écrit. On remonte les jetons en sautant
	 * les groupes fermés ; une fonction nommée arrête la remontée.
	 */
	private static function isInClosure(\Closure $tokenAt, int $rank): bool {

		$level = 0;
		$arrow = TRUE;

		for($rank--; $rank >= 0; $rank--) {

			$type = $tokenAt($rank)[0];

			if($type === NULL) {
				return FALSE;
			}

			if(in_array($type, [')', ']', '}'], TRUE)) {
				$level++;
				continue;
			}

			if(in_array($type, ['(', '['], TRUE)) {
				if($level > 0) {
					$level--;
				} else {
					// On sort d'un groupe ouvert : la virgule ou le point-virgule vu dedans ne borne pas la flèche du dessus.
					$arrow = TRUE;
				}
				continue;
			}

			if(in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {

				if($level > 0) {
					$level--;
					continue;
				}

				// Accolade ouvrante qui nous contient : celle d'une fonction se lit derrière `)` et un éventuel `use (…)` ou type de retour.
				$before = $rank - 1;

				while(in_array($tokenAt($before)[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_STATIC, '?', ':', '|'], TRUE)) {
					$before--;
				}

				for($turn = 0; $turn < 2 and $tokenAt($before)[0] === ')'; $turn++) {

					$closed = 0;

					do {
						$t = $tokenAt($before)[0];
						if($t === NULL) {
							return FALSE;
						}
						if($t === ')') {
							$closed++;
						} else if($t === '(') {
							$closed--;
						}
						$before--;
					} while($closed > 0);

					if($tokenAt($before)[0] === T_USE) {
						$before--;
						continue;
					}

					break;

				}

				if($tokenAt($before)[0] === '&') {
					$before--;
				}

				if($tokenAt($before)[0] === T_FUNCTION) {
					return TRUE;
				}

				if($tokenAt($before)[0] === T_STRING and $tokenAt($before - 1)[0] === T_FUNCTION) {
					return FALSE;
				}

				$arrow = TRUE;
				continue;

			}

			if($level > 0) {
				continue;
			}

			if($type === ',' or $type === ';') {
				$arrow = FALSE;
				continue;
			}

			if($type === T_FN and $arrow) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Si la flèche au rang donné suit `->package(…)`, dont le `__call()` (`PackageInstruction`,
	 * `framework/core/Instruction.php`) envoie au navigateur une méthode JS du paquet : le nom appelé est
	 * alors défini dans un `.js`, que le contrôle ne lit pas.
	 */
	private static function isOnPackage(\Closure $tokenAt, int $rank): bool {

		if($tokenAt($rank - 1)[0] !== ')') {
			return FALSE;
		}

		$closed = 0;
		$rank--;

		do {

			$type = $tokenAt($rank)[0];

			if($type === NULL) {
				return FALSE;
			}

			if($type === ')') {
				$closed++;
			} else if($type === '(') {
				$closed--;
			}

			$rank--;

		} while($closed > 0);

		return ($tokenAt($rank)[0] === T_STRING and $tokenAt($rank)[1] === 'package' and in_array($tokenAt($rank - 1)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE));

	}

	/**
	 * Les méthodes que le cadriciel garantit sur toute classe de module : `$module::model()` ou
	 * `$module::getSelection()` se lisent sur n'importe quel module, et le contrôle n'a rien à y opposer
	 * (accounting/company et accounting/preaccounting, 7 appels sur 7, mesurés le 2026-10-20). Les noms
	 * sont ceux de `framework/core` (`Data.php`, `Module.php`), pas un préfixe : `getPropertiesShare()`
	 * est une méthode des classes de communauté, que le contrôle doit juger.
	 */
	private static function isGuaranteed(string $method): bool {

		$name = strtolower($method);

		return in_array($name, ['model', 'fail', 'getselection', 'getproperties', 'getpropertiescreate', 'getpropertiesupdate'], TRUE);

	}

	/**
	 * Les jetons significatifs d'une source, `[type, texte, ligne]`, au même rang que ceux que lit
	 * `read()`, et ses doc-comments rangés sous le rang du jeton qui les suit.
	 *
	 * @return array{0: list<array>, 1: array<int, string>}
	 */
	private static function getSignificant(string $source): array {

		$significant = [];
		$documentations = [];
		$line = 1;

		foreach(token_get_all($source) as $token) {

			$type = is_array($token) ? $token[0] : $token;
			$text = is_array($token) ? $token[1] : $token;

			if($type === T_DOC_COMMENT) {
				$documentations[count($significant)] = $text;
			} else if(in_array($type, [T_WHITESPACE, T_COMMENT], TRUE) === FALSE) {
				$significant[] = [$type, $text, $line];
			}

			$line += substr_count($text, "\n");

		}

		return [$significant, $documentations];

	}

	/**
	 * Le rang du jeton qui ferme celui qu'on désigne (`(`, `[`, `{`, `#[`), ou NULL.
	 */
	private static function getClosing(array $tokens, int $rank): ?int {

		$depth = 0;
		$count = count($tokens);

		for($position = $rank; $position < $count; $position++) {

			$type = $tokens[$position][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
				if($depth === 0) {
					return $position;
				}
			}

		}

		return NULL;

	}

	/**
	 * Le rang où s'arrête l'expression qui commence à `$debut` : le `;` ou la `,` de son niveau, ou la
	 * fermante qui la contient.
	 */
	private static function getExpressionEnd(array $tokens, int $start, array $separators = [';']): int {

		$depth = 0;
		$count = count($tokens);

		for($position = $start; $position < $count; $position++) {

			$type = $tokens[$position][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				if($depth === 0) {
					return $position;
				}
				$depth--;
			} else if($depth === 0 and in_array($type, $separators, TRUE)) {
				return $position;
			}

		}

		return $count;

	}

	/**
	 * Les morceaux d'une suite de jetons coupée sur un séparateur de son niveau, sans les morceaux vides
	 * (la virgule finale d'un tableau ou d'un `match`).
	 */
	private static function split(array $tokens, string $separator): array {

		$parts = [];
		$start = 0;
		$count = count($tokens);

		while($start < $count) {
			$end = self::getExpressionEnd($tokens, $start, [$separator]);
			if($end > $start) {
				$parts[] = array_slice($tokens, $start, $end - $start);
			}
			$start = $end + 1;
		}

		return $parts;

	}

	/**
	 * Les fonctions d'un fichier, nommées ou fermetures : le rang de `function`, leurs paramètres, leur
	 * corps et les variables qu'une fermeture capture par `use`. Une fonction fléchée n'en est pas une
	 * ici : elle lit les variables de la fonction qui la contient.
	 */
	private static function getScopes(array $tokens): array {

		$scopes = [];
		$count = count($tokens);

		for($rank = 0; $rank < $count; $rank++) {

			if($tokens[$rank][0] !== T_FUNCTION) {
				continue;
			}

			$position = $rank + 1;

			if(($tokens[$position][0] ?? NULL) === '&') {
				$position++;
			}

			$named = (($tokens[$position][0] ?? NULL) === T_STRING);

			if($named) {
				$position++;
			}

			if(($tokens[$position][0] ?? NULL) !== '(') {
				continue;
			}

			$parametersEnd = self::getClosing($tokens, $position);

			if($parametersEnd === NULL) {
				continue;
			}

			$captures = [];
			$following = $parametersEnd + 1;

			if(($tokens[$following][0] ?? NULL) === T_USE and ($tokens[$following + 1][0] ?? NULL) === '(') {

				$capturesEnd = self::getClosing($tokens, $following + 1) ?? $following + 1;

				for($capture = $following + 2; $capture < $capturesEnd; $capture++) {
					if($tokens[$capture][0] === T_VARIABLE) {
						$captures[] = $tokens[$capture][1];
					}
				}

				$following = $capturesEnd + 1;

			}

			while(isset($tokens[$following]) and in_array($tokens[$following][0], ['{', ';'], TRUE) === FALSE) {
				$following++;
			}

			$body = NULL;

			if(isset($tokens[$following]) and $tokens[$following][0] === '{') {
				$body = [$following, self::getClosing($tokens, $following) ?? $count];
			}

			$scopes[] = [
				'fonction' => $rank,
				'parametres' => [$position, $parametersEnd],
				'corps' => $body,
				'fermeture' => $named === FALSE,
				'captures' => $captures,
			];

		}

		return $scopes;

	}

	/**
	 * La fonction la plus intérieure dont le corps contient ce rang, ou celle du fichier entier hors de
	 * toute fonction.
	 */
	private static function getScope(array $scopes, int $rank, int $count): array {

		$retained = ['fonction' => NULL, 'parametres' => NULL, 'corps' => [-1, $count], 'fermeture' => FALSE, 'captures' => []];

		foreach($scopes as $scope) {
			if($scope['corps'] !== NULL and $scope['corps'][0] < $rank and $rank < $scope['corps'][1] and $scope['corps'][0] > $retained['corps'][0]) {
				$retained = $scope;
			}
		}

		return $retained;

	}

	/**
	 * Le nom complet d'une classe écrite dans un contexte (`espace`, `alias`, `classe` courante), ou NULL
	 * quand elle ne se connaît qu'à l'exécution.
	 */
	private static function getNamedClass(string $name, array $context): ?string {

		$lower = strtolower($name);

		if($lower === 'self' or $lower === 'static') {
			return $context['classe'];
		}

		if($lower === 'parent') {

			try {
				$parent = ($context['classe'] !== NULL and class_exists($context['classe'])) ? get_parent_class($context['classe']) : FALSE;
			} catch(\Throwable) {
				$parent = FALSE;
			}

			return ($parent === FALSE) ? NULL : $parent;

		}

		return self::resolve($name, $context['espace'], $context['alias']);

	}

	/**
	 * L'espace de noms et les imports d'un fichier, lus hors de toute classe.
	 */
	private static function getFileContext(array $tokens): array {

		$namespace = '';
		$alias = [];
		$depth = 0;
		$count = count($tokens);

		for($rank = 0; $rank < $count; $rank++) {

			$type = $tokens[$rank][0];

			if(in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$depth++;
			} else if($type === '}') {
				$depth--;
			} else if($type === T_NAMESPACE and in_array($tokens[$rank + 1][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED], TRUE)) {
				$namespace = $tokens[$rank + 1][1];
			} else if($type === T_USE and $depth === 0 and in_array($tokens[$rank + 1][0] ?? NULL, [T_FUNCTION, T_CONST], TRUE) === FALSE) {

				$next = $rank + 1;

				while(in_array($tokens[$next][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {

					$imported = ltrim($tokens[$next][1], '\\');
					$segments = explode('\\', $imported);
					$short = end($segments);
					$next++;

					if(($tokens[$next][0] ?? NULL) === T_AS) {
						$short = $tokens[$next + 1][1];
						$next += 2;
					}

					$alias[strtolower($short)] = $imported;

					if(($tokens[$next][0] ?? NULL) !== ',') {
						break;
					}

					$next++;

				}

			}

		}

		return ['espace' => $namespace, 'alias' => $alias];

	}

	/**
	 * Les classes que rend une fabrique `Classe::methode()`, lues sur sa déclaration : le parent que nomme
	 * son `@return class-string<Parent>`, sinon les chaînes et les `X::class` de ses `return`, `match`
	 * imbriqués compris (`StructureUi::getClass()`). NULL dès qu'un `return` rend autre chose.
	 */
	private static function getFactoryClasses(string $class, string $method, int $depth): ?array {

		try {
			$reflection = new \ReflectionMethod($class, $method);
		} catch(\Throwable) {
			return NULL;
		}

		$file = $reflection->getFileName();

		if($file === FALSE) {
			return NULL;
		}

		if(isset(self::$factoryFiles[$file]) === FALSE) {
			[$tokens] = self::getSignificant(file_get_contents($file));
			self::$factoryFiles[$file] = [$tokens, self::getFileContext($tokens)];
		}

		[$tokens, $context] = self::$factoryFiles[$file];
		$context['classe'] = $reflection->getDeclaringClass()->getName();

		$documentation = $reflection->getDocComment();

		if($documentation !== FALSE and preg_match('/@return\s+class-string<\s*([^>\s]+)\s*>/', $documentation, $parent) === 1) {
			$named = self::getNamedClass($parent[1], $context);
			return ($named === NULL) ? NULL : [['classe' => $named]];
		}

		foreach(self::getScopes($tokens) as $scope) {

			$name = $tokens[$scope['fonction'] + 1][1] ?? '';

			if($scope['corps'] === NULL or strtolower($name) !== strtolower($method) or $tokens[$scope['fonction']][2] < $reflection->getStartLine() or $tokens[$scope['fonction']][2] > $reflection->getEndLine()) {
				continue;
			}

			$classes = [];

			for($rank = $scope['corps'][0] + 1; $rank < $scope['corps'][1]; $rank++) {

				if($tokens[$rank][0] !== T_RETURN) {
					continue;
				}

				$end = self::getExpressionEnd($tokens, $rank + 1);
				$returned = self::getExpressionClasses(array_slice($tokens, $rank + 1, $end - $rank - 1), $context, $depth + 1);

				if($returned === NULL) {
					return NULL;
				}

				array_push($classes, ...$returned);
				$rank = $end;

			}

			return ($classes === []) ? NULL : $classes;

		}

		return NULL;

	}

	/**
	 * Les classes qu'une expression peut valoir, quand elle se lit sur place : une chaîne littérale, un
	 * `X::class`, un `new X()`, une classe anonyme (son parent et les méthodes de son corps), un `match`
	 * dont chaque bras se lit, ou une fabrique (`getFactoryClasses()`). NULL sinon.
	 *
	 * @return list<array{classe: string}|array{parent: ?string, methodes: list<string>}>|null
	 */
	private static function getExpressionClasses(array $expression, array $context, int $depth = 0): ?array {

		if($depth > 4) {
			return NULL;
		}

		while(count($expression) >= 2 and $expression[0][0] === '(' and self::getClosing($expression, 0) === count($expression) - 1) {
			$expression = array_slice($expression, 1, -1);
		}

		$count = count($expression);

		if($count === 0) {
			return NULL;
		}

		[$type, $text] = $expression[0];

		if($count === 1 and $type === T_CONSTANT_ENCAPSED_STRING) {
			$value = ltrim(str_replace('\\\\', '\\', substr($text, 1, -1)), '\\');
			return (preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $value) === 1) ? [['classe' => $value]] : NULL;
		}

		if($count === 3 and in_array($type, self::NAMES, TRUE) and $expression[1][0] === T_DOUBLE_COLON and $expression[2][0] === T_CLASS) {
			$class = self::getNamedClass($text, $context);
			return ($class === NULL) ? NULL : [['classe' => $class]];
		}

		if($type === T_NEW and ($expression[1][0] ?? NULL) === T_CLASS) {

			$parent = NULL;
			$opening = NULL;

			for($rank = 2; $rank < $count; $rank++) {

				if($expression[$rank][0] === T_EXTENDS and in_array($expression[$rank + 1][0] ?? NULL, self::NAMES, TRUE)) {
					$parent = self::getNamedClass($expression[$rank + 1][1], $context);
				}

				if($expression[$rank][0] === '{') {
					$opening = $rank;
					break;
				}

			}

			if($opening === NULL or self::getClosing($expression, $opening) !== $count - 1) {
				return NULL;
			}

			$methods = [];

			for($rank = $opening; $rank < $count - 1; $rank++) {
				if($expression[$rank][0] === T_FUNCTION and ($expression[$rank + 1][0] ?? NULL) === T_STRING) {
					$methods[] = strtolower($expression[$rank + 1][1]);
				}
			}

			return [['parent' => $parent, 'methodes' => $methods]];

		}

		if($type === T_NEW and in_array($expression[1][0] ?? NULL, self::NAMES, TRUE) and ($count === 2 or (($expression[2][0] ?? NULL) === '(' and self::getClosing($expression, 2) === $count - 1))) {
			$class = self::getNamedClass($expression[1][1], $context);
			return ($class === NULL) ? NULL : [['classe' => $class]];
		}

		if($type === T_MATCH) {

			$subjectEnd = (($expression[1][0] ?? NULL) === '(') ? self::getClosing($expression, 1) : NULL;

			if($subjectEnd === NULL or ($expression[$subjectEnd + 1][0] ?? NULL) !== '{' or self::getClosing($expression, $subjectEnd + 1) !== $count - 1) {
				return NULL;
			}

			$classes = [];

			foreach(self::split(array_slice($expression, $subjectEnd + 2, $count - $subjectEnd - 3), ',') as $arm) {

				$arrow = self::getExpressionEnd($arm, 0, [T_DOUBLE_ARROW]);

				if($arrow >= count($arm)) {
					return NULL;
				}

				$returned = self::getExpressionClasses(array_slice($arm, $arrow + 1), $context, $depth + 1);

				if($returned === NULL) {
					return NULL;
				}

				array_push($classes, ...$returned);

			}

			return ($classes === []) ? NULL : $classes;

		}

		if(in_array($type, self::NAMES, TRUE) and ($expression[1][0] ?? NULL) === T_DOUBLE_COLON and ($expression[2][0] ?? NULL) === T_STRING and ($expression[3][0] ?? NULL) === '(' and self::getClosing($expression, 3) === $count - 1) {
			$class = self::getNamedClass($text, $context);
			return ($class === NULL) ? NULL : self::getFactoryClasses($class, $expression[2][1], $depth);
		}

		// `$e->getCerfaClass()` : une fabrique sur un objet, dont la classe se lit comme celle d'un
		// `$var::` (`Declaration $e`, `$this`).
		if($type === T_VARIABLE and ($expression[1][0] ?? NULL) === T_OBJECT_OPERATOR and ($expression[2][0] ?? NULL) === T_STRING and ($expression[3][0] ?? NULL) === '(' and self::getClosing($expression, 3) === $count - 1) {

			if($text === '$this') {
				$receivers = ($context['classe'] === NULL) ? NULL : [['classe' => $context['classe']]];
			} else {
				$receivers = isset($context['receveur']) ? ($context['receveur'])($text) : NULL;
			}

			if($receivers === NULL) {
				return NULL;
			}

			$classes = [];

			foreach($receivers as $receiver) {

				$returned = isset($receiver['classe']) ? self::getFactoryClasses($receiver['classe'], $expression[2][1], $depth) : NULL;

				if($returned === NULL) {
					return NULL;
				}

				array_push($classes, ...$returned);

			}

			return $classes;

		}

		return NULL;

	}

	/**
	 * Les classes des éléments d'une liste littérale (`[A::class, B::class]`, `array(…)`), ou NULL.
	 */
	private static function getElementClasses(array $expression, array $context): ?array {

		$count = count($expression);

		if($count >= 2 and $expression[0][0] === '[' and self::getClosing($expression, 0) === $count - 1) {
			$inside = array_slice($expression, 1, -1);
		} else if($count >= 3 and $expression[0][0] === T_ARRAY and $expression[1][0] === '(' and self::getClosing($expression, 1) === $count - 1) {
			$inside = array_slice($expression, 2, -1);
		} else {
			return NULL;
		}

		$classes = [];

		foreach(self::split($inside, ',') as $element) {

			$arrow = self::getExpressionEnd($element, 0, [T_DOUBLE_ARROW]);

			if($arrow < count($element)) {
				$element = array_slice($element, $arrow + 1);
			}

			$returned = self::getExpressionClasses($element, $context);

			if($returned === NULL) {
				return NULL;
			}

			array_push($classes, ...$returned);

		}

		return ($classes === []) ? NULL : $classes;

	}

	/**
	 * Les classes que la variable d'un `$var::methode(` peut désigner au rang `$before`, quand chacune
	 * de ses sources se lit dans la fonction qui l'appelle : une affectation que `getExpressionClasses()` lit, un
	 * `foreach` sur une liste littérale, un paramètre typé (`Sale|Invoice $e`) ou déclaré
	 * `class-string<Parent>`, un `@var class-string<Parent>`, ou `$this`. NULL dès qu'une source ne se lit
	 * pas, ou qu'aucune n'est trouvée : la classe ne se connaît alors qu'à l'exécution.
	 */
	private static function getVariableClasses(string $variable, int $before, array $tokens, array $documentations, array $scopes, array $context, int $depth = 0): ?array {

		if($variable === '$this') {
			return ($context['classe'] === NULL) ? NULL : [['classe' => $context['classe']]];
		}

		$scope = self::getScope($scopes, $before, count($tokens));
		$classes = [];
		$found = FALSE;

		// Le receveur d'une fabrique appelée sur un objet se lit par les mêmes sources.
		$context['receveur'] = fn(string $receiver) => ($receiver === $variable or $depth >= 4) ? NULL : self::getVariableClasses($receiver, $before, $tokens, $documentations, $scopes, $context, $depth + 1);

		// Une affectation dans une fonction imbriquée ne touche pas la variable de celle-ci.
		$nestedScopes = array_filter($scopes, fn($other) => ($other['corps'] !== NULL and $other['corps'][0] > $scope['corps'][0] and $other['corps'][1] < $scope['corps'][1]));

		$unreadable = FALSE;

		$addClasses = function(?array $returned) use (&$classes, &$found, &$unreadable): void {
			$found = TRUE;
			if($returned === NULL) {
				$unreadable = TRUE;
			} else {
				array_push($classes, ...$returned);
			}
		};

		$pattern = '/@(?:param|var)\s+(?:\??)class-string<\s*([^>\s]+)\s*>\s+'.preg_quote($variable, '/').'\b/';

		if($scope['parametres'] !== NULL) {

			for($rank = $scope['parametres'][0] + 1; $rank < $scope['parametres'][1]; $rank++) {

				if($tokens[$rank][0] !== T_VARIABLE or $tokens[$rank][1] !== $variable) {
					continue;
				}

				$types = [];
				$position = $rank - 1;

				while($position > $scope['parametres'][0] and in_array($tokens[$position][0], [',', '(', ']', T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY], TRUE) === FALSE) {
					if(in_array($tokens[$position][0], self::NAMES, TRUE) or in_array($tokens[$position][0], [T_ARRAY, T_CALLABLE], TRUE)) {
						$types[] = $tokens[$position][1];
					}
					$position--;
				}

				$documentation = NULL;

				for($position = $scope['fonction']; $position >= 0; $position--) {
					if(isset($documentations[$position])) {
						$documentation = $documentations[$position];
						break;
					}
					if($position !== $scope['fonction'] and in_array($tokens[$position][0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY], TRUE) === FALSE) {
						break;
					}
				}

				$namedClasses = [];
				$scalar = FALSE;

				foreach($types as $type) {
					$lower = strtolower(ltrim($type, '\\'));
					if($lower === 'null' or $lower === 'false') {
						continue;
					}
					if(in_array($lower, ['string', 'object', 'mixed', 'int', 'float', 'bool', 'array', 'callable', 'iterable', 'true'], TRUE)) {
						$scalar = TRUE;
						continue;
					}
					$namedClasses[] = self::getNamedClass($type, $context);
				}

				if($documentation !== NULL and preg_match($pattern, $documentation, $parent) === 1) {
					$named = self::getNamedClass($parent[1], $context);
					$addClasses(($named === NULL) ? NULL : [['classe' => $named]]);
				} else if($scalar or $namedClasses === [] or in_array(NULL, $namedClasses, TRUE)) {
					$addClasses(NULL);
				} else {
					$addClasses(array_map(fn($namedClass) => ['classe' => $namedClass], $namedClasses));
				}

			}

		}

		foreach($documentations as $rank => $documentation) {
			if($rank > $scope['corps'][0] and $rank <= $before and preg_match($pattern, $documentation, $parent) === 1) {
				$named = self::getNamedClass($parent[1], $context);
				return ($named === NULL) ? NULL : [['classe' => $named]];
			}
		}

		for($rank = $scope['corps'][0] + 1; $rank < $before; $rank++) {

			foreach($nestedScopes as $nestedScope) {
				if($rank >= $nestedScope['fonction'] and $rank <= $nestedScope['corps'][1]) {
					$rank = $nestedScope['corps'][1];
					continue 2;
				}
			}

			$type = $tokens[$rank][0];

			if($type === T_FOREACH and ($tokens[$rank + 1][0] ?? NULL) === '(') {

				$end = self::getClosing($tokens, $rank + 1) ?? $rank + 1;
				$asRank = self::getExpressionEnd($tokens, $rank + 2, [T_AS]);

				if($asRank >= $end or $tokens[$end - 1][0] !== T_VARIABLE or $tokens[$end - 1][1] !== $variable) {
					continue;
				}

				$list = array_slice($tokens, $rank + 2, $asRank - $rank - 2);

				// La liste peut être nommée dans la même fonction : `$classes = [A::class, B::class]`.
				if(count($list) === 1 and $list[0][0] === T_VARIABLE) {
					$elements = NULL;
					for($position = $scope['corps'][0] + 1; $position < $rank; $position++) {
						if($tokens[$position][0] === T_VARIABLE and $tokens[$position][1] === $list[0][1] and ($tokens[$position + 1][0] ?? NULL) === '=') {
							$listEnd = self::getExpressionEnd($tokens, $position + 2);
							$elements = self::getElementClasses(array_slice($tokens, $position + 2, $listEnd - $position - 2), $context);
						}
					}
					$addClasses($elements);
				} else {
					$addClasses(self::getElementClasses($list, $context));
				}

				continue;

			}

			if($type !== T_VARIABLE or $tokens[$rank][1] !== $variable or in_array($tokens[$rank - 1][0] ?? NULL, [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE)) {
				continue;
			}

			$next = $tokens[$rank + 1][0] ?? NULL;

			if($next === '=') {
				$end = self::getExpressionEnd($tokens, $rank + 2);
				$addClasses(self::getExpressionClasses(array_slice($tokens, $rank + 2, $end - $rank - 2), $context));
				$rank = $end;
			} else if(in_array($next, [T_CONCAT_EQUAL, T_COALESCE_EQUAL, T_PLUS_EQUAL], TRUE)) {
				$addClasses(NULL);
			}

		}

		// Une fermeture lit la variable qu'elle capture dans la fonction qui la contient.
		if($found === FALSE and $scope['fermeture'] and in_array($variable, $scope['captures'], TRUE) and $depth < 4) {
			return self::getVariableClasses($variable, $scope['fonction'], $tokens, $documentations, $scopes, $context, $depth + 1);
		}

		if($found === FALSE or $unreadable) {
			return NULL;
		}

		return $classes;

	}

	/**
	 * Le verdict d'un `$var::methode(` : `garanti` (le cadriciel le contrôle sur tout module), `non résolu`
	 * (la classe ne se lit pas sur place), `vérifié` (chaque classe possible porte la méthode) ou `nommé`,
	 * avec les classes qui ne le contrôlent pas.
	 */
	private static function judgeDynamic(array $call, string $path, array $declared, array $tokens): array {

		$verdict = [
			'variable' => $call['variable'],
			'methode' => $call['methode'],
			'fichier' => $path,
			'ligne' => $call['ligne'],
			'classes' => [],
			'manquantes' => [],
		];

		if(self::isGuaranteed($call['methode'])) {
			return $verdict + ['statut' => 'garanti'];
		}

		if($call['classes'] === NULL) {
			return $verdict + ['statut' => 'non résolu'];
		}

		// Une classe que le fichier déclare lui-même (un test) ne se charge pas : sa méthode se lit dans le texte.
		$declaredHere = FALSE;

		foreach($tokens as $rank => $tokenAt) {
			if($tokenAt[0] === T_FUNCTION and strtolower($tokens[$rank + 1][1] ?? '') === strtolower($call['methode'])) {
				$declaredHere = TRUE;
			}
		}

		foreach($call['classes'] as $possible) {

			if(isset($possible['methodes'])) {

				$verdict['classes'][] = 'class@anonymous'.($possible['parent'] === NULL ? '' : ' extends '.$possible['parent']);

				if(in_array(strtolower($call['methode']), $possible['methodes'], TRUE)) {
					continue;
				}

				if($possible['parent'] === NULL) {
					$verdict['manquantes'][] = ['classe' => 'class@anonymous', 'cause' => 'méthode absente'];
					continue;
				}

				$class = $possible['parent'];

			} else {
				$class = $possible['classe'];
				$verdict['classes'][] = $class;
			}

			if(isset($declared[strtolower($class)])) {
				if($declaredHere === FALSE) {
					$verdict['manquantes'][] = ['classe' => $class, 'cause' => 'méthode absente'];
				}
				continue;
			}

			$cause = self::check($class, $call['methode']);

			// Une chaîne qui ne désigne aucune classe d'un paquet du dépôt ne se juge pas ici.
			if($cause === 'classe absente' and \Package::exists(explode('\\', $class)[0]) === FALSE) {
				return $verdict + ['statut' => 'non résolu'];
			}

			if($cause !== NULL) {
				$verdict['manquantes'][] = ['classe' => $class, 'cause' => $cause];
			}

		}

		return $verdict + ['statut' => ($verdict['manquantes'] === []) ? 'vérifié' : 'nommé'];

	}

	/**
	 * Les appels que portent les lignes retenues d'un fichier : ceux du code qui nomment une classe, ceux
	 * qui appellent une méthode sur un objet, ceux qui appellent une méthode sur une classe tenue par une
	 * variable (`$var::methode(`), et ceux des commentaires.
	 *
	 * @return array{code: list<array>, objets: list<array>, dynamiques: list<array>, commentaires: list<array>, declarees: array<string, TRUE>, jetons: list<array>}
	 */
	private static function read(string $path, array|bool $lines): array {

		$code = [];
		$objects = [];
		$dynamics = [];
		$comments = [];

		$retained = fn(int $line) => ($lines === TRUE or isset($lines[$line]));

		$source = file_get_contents($path);
		$rawTokens = token_get_all($source);

		$namespace = '';
		$alias = [];
		$depth = 0;

		// Pile des classes ouvertes, avec la profondeur de leur corps : `self::`, `static::` et `parent::`
		// ne se résolvent que par elles. Un trait n'y entre pas, `self` y désignant la classe qui l'emploie.
		$classes = [];
		$expected = NULL;

		// Une classe anonyme entre aussi dans la pile, sans nom : `self::` et `parent::` y désignent
		// elle-même et la classe qu'elle étend, jamais la classe qui la déclare.
		$anonymous = FALSE;

		// Un test déclare ses classes d'appoint dans son propre fichier, que l'autoload ne sait pas
		// placer : elles se résolvent par cette liste.
		$declared = [];

		$significant = [];

		foreach($rawTokens as $position => $token) {
			if(is_array($token) === FALSE or in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE) === FALSE) {
				$significant[] = $position;
			}
		}

		$tokenAt = function(int $rank) use ($rawTokens, $significant): array {
			$position = $significant[$rank] ?? NULL;
			if($position === NULL) {
				return [NULL, '', 0];
			}
			$token = $rawTokens[$position];
			return is_array($token) ? $token : [$token, $token, 0];
		};

		$nextLine = 1;
		$rank = -1;

		foreach($rawTokens as $position => $token) {

			$text = is_array($token) ? $token[1] : $token;
			$start = $nextLine;
			$nextLine += substr_count($text, "\n");

			if(is_array($token) and $token[0] === T_WHITESPACE) {
				continue;
			}

			if(is_array($token) and in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {

				foreach(explode("\n", $text) as $offset => $piece) {

					if($retained($start + $offset) === FALSE) {
						continue;
					}

					preg_match_all('/(\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*)::([A-Za-z_][A-Za-z0-9_]*)\s*\(|new\s+(\\\\?[A-Z][A-Za-z0-9_\\\\]*)\s*\(/', $piece, $matches, PREG_SET_ORDER);

					foreach($matches as $match) {
						$comments[] = [
							'classe' => ($match[3] ?? '') !== '' ? $match[3] : $match[1],
							'methode' => ($match[3] ?? '') !== '' ? NULL : $match[2],
							'ligne' => $start + $offset,
							'espace' => $namespace,
							'alias' => $alias,
							'classeCourante' => $classes === [] ? NULL : end($classes)['nom'],
						];
					}

				}

				continue;

			}

			$rank++;
			$type = is_array($token) ? $token[0] : $token;
			$line = $start;

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {

				$depth++;

				if($expected !== NULL or $anonymous) {
					$classes[] = ['nom' => $expected, 'profondeur' => $depth];
					$expected = NULL;
					$anonymous = FALSE;
				}

				continue;

			}

			if($type === '}') {

				if($classes !== [] and end($classes)['profondeur'] === $depth) {
					array_pop($classes);
				}

				$depth--;
				continue;

			}

			if($type === T_NAMESPACE and in_array($tokenAt($rank + 1)[0], [T_STRING, T_NAME_QUALIFIED], TRUE)) {
				$namespace = $tokenAt($rank + 1)[1];
				$alias = [];
				continue;
			}

			// Un `use` d'import ne se lit qu'hors de toute classe et de toute fonction : dans un corps de
			// classe il emploie un trait, et après une fermeture il capture des variables.
			if($type === T_USE and $classes === [] and $depth === 0) {

				$next = $rank + 1;

				if(in_array($tokenAt($next)[0], [T_FUNCTION, T_CONST], TRUE)) {
					continue;
				}

				while(in_array($tokenAt($next)[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {

					$imported = ltrim($tokenAt($next)[1], '\\');
					$segments = explode('\\', $imported);
					$name = end($segments);
					$next++;

					if($tokenAt($next)[0] === T_AS) {
						$name = $tokenAt($next + 1)[1];
						$next += 2;
					}

					$alias[strtolower($name)] = $imported;

					if($tokenAt($next)[0] !== ',') {
						break;
					}

					$next++;

				}

				continue;

			}

			if(in_array($type, [T_CLASS, T_INTERFACE, T_ENUM], TRUE) and $tokenAt($rank + 1)[0] === T_STRING and $tokenAt($rank - 1)[0] !== T_DOUBLE_COLON) {
				$expected = ltrim($namespace.'\\'.$tokenAt($rank + 1)[1], '\\');
				$declared[strtolower($expected)] = TRUE;
				continue;
			}

			if($type === T_CLASS and $tokenAt($rank - 1)[0] === T_NEW) {
				$anonymous = TRUE;
				continue;
			}

			if($type === T_TRAIT) {
				$expected = NULL;
				continue;
			}

			if($retained($line) === FALSE) {
				continue;
			}

			$currentClass = $classes === [] ? NULL : end($classes)['nom'];

			// `$var::methode(` : la classe est dans une variable, et se résout après la lecture du fichier
			// (`getVariableClasses()`). `$this->e::` ou `self::$x::` n'en sont pas.
			if($type === T_VARIABLE and $tokenAt($rank + 1)[0] === T_DOUBLE_COLON and $tokenAt($rank + 2)[0] === T_STRING and $tokenAt($rank + 3)[0] === '(' and in_array($tokenAt($rank - 1)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, '$'], TRUE) === FALSE) {

				$dynamics[] = [
					'variable' => $text,
					'methode' => $tokenAt($rank + 2)[1],
					'ligne' => $line,
					'rang' => $rank,
					'contexte' => ['espace' => $namespace, 'alias' => $alias, 'classe' => $currentClass],
				];

				continue;

			}

			// `$this->methode(` dans une classe nommée : le récepteur est la classe qui s'exécute, et la
			// méthode se juge sur elle comme un `static::`, héritage, `__call()` et classe abstraite compris.
			// Jugée par son nom seul, elle passait dès qu'une autre classe la déclarait : 803552971 appelait
			// `$this->acceptTerminalPayment()` dans `Invoice`, que seul `Sale` déclare, et les factures ont
			// levé en production. Dans une fermeture, `$this` est ce que l'appelant lie (`or()` de l'ORM
			// lie le module), et la méthode retombe sur le jugement par son nom seul, plus bas.
			if(
				in_array($type, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and
				$tokenAt($rank - 1)[0] === T_VARIABLE and $tokenAt($rank - 1)[1] === '$this' and
				in_array($tokenAt($rank - 2)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, '$'], TRUE) === FALSE and
				$tokenAt($rank + 1)[0] === T_STRING and $tokenAt($rank + 2)[0] === '(' and
				$currentClass !== NULL and
				self::isInClosure($tokenAt, $rank - 1) === FALSE
			) {

				$code[] = [
					'classe' => 'static',
					'methode' => $tokenAt($rank + 1)[1],
					'ouvrante' => $rank + 2,
					'ligne' => $line,
					'espace' => $namespace,
					'alias' => $alias,
					'classeCourante' => $currentClass,
				];

				continue;

			}

			// `$objet->methode(` : la classe du récepteur ne se connaît qu'à l'exécution, la méthode se
			// juge donc par son nom seul (`isKnownMethod()`).
			if(in_array($type, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and $tokenAt($rank + 1)[0] === T_STRING and $tokenAt($rank + 2)[0] === '(' and self::isOnPackage($tokenAt, $rank) === FALSE) {

				$objects[] = [
					'methode' => $tokenAt($rank + 1)[1],
					'ligne' => $line,
				];

				continue;

			}

			// `Classe::methode(`, `Classe::CONSTANTE`, `Classe::class`, `Classe::$propriete`.
			// `$data->e::getSelection()` appelle sur la classe d'une valeur : `e` y est une propriété.
			if(in_array($type, self::NAMES, TRUE) and $tokenAt($rank + 1)[0] === T_DOUBLE_COLON and in_array($tokenAt($rank - 1)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE) === FALSE) {

				[$afterType, $member] = $tokenAt($rank + 2);
				$isCalled = ($afterType === T_STRING and $tokenAt($rank + 3)[0] === '(');

				$code[] = [
					'classe' => $text,
					'methode' => $isCalled ? $member : NULL,
					'constante' => ($afterType === T_STRING and $isCalled === FALSE and strtolower($member) !== 'class') ? $member : NULL,
					'ouvrante' => $isCalled ? $rank + 3 : NULL,
					'ligne' => $line,
					'espace' => $namespace,
					'alias' => $alias,
					'classeCourante' => $currentClass,
				];

				continue;

			}

			// `new Classe`, `new Classe()->methode(`, `extends Classe`, `implements A, B`. Une classe
			// anonyme et `new $variable` ne nomment rien.
			if(in_array($type, [T_NEW, T_EXTENDS, T_IMPLEMENTS], TRUE)) {

				$next = $rank + 1;

				while(in_array($tokenAt($next)[0], self::NAMES, TRUE)) {

					$opening = NULL;

					$code[] = [
						'classe' => $tokenAt($next)[1],
						'methode' => $type === T_NEW ? self::getChainedMethod($tokenAt, $next + 1, $opening) : NULL,
						'ouvrante' => $opening,
						'ligne' => $line,
						'espace' => $namespace,
						'alias' => $alias,
						'classeCourante' => $currentClass,
					];

					if($type === T_NEW or $tokenAt($next + 1)[0] !== ',') {
						break;
					}

					$next += 2;

				}

			}

		}

		[$tokens, $documentations] = self::getSignificant($source);

		foreach($code as $position => $call) {
			$code[$position]['arguments'] = ($call['ouvrante'] ?? NULL) === NULL ? NULL : self::getArguments($tokens, $call['ouvrante']);
		}

		if($dynamics !== []) {

			$scopes = self::getScopes($tokens);

			foreach($dynamics as $position => $call) {
				$dynamics[$position]['classes'] = self::isGuaranteed($call['methode']) ? [] : self::getVariableClasses($call['variable'], $call['rang'], $tokens, $documentations, $scopes, $call['contexte']);
			}

		}

		return ['code' => $code, 'objets' => $objects, 'dynamiques' => $dynamics, 'commentaires' => $comments, 'declarees' => $declared, 'jetons' => $tokens];

	}

	/**
	 * Ce qu'une citation en commentaire ne permet pas d'appeler, ou NULL quand elle se résout.
	 *
	 * Un commentaire n'obéit pas aux règles de résolution de PHP : il écrit `main\PageLib` pour la classe
	 * absolue, `ModulePage` pour celle du cadriciel, et `Structure::getSelection()` pour une classe d'un
	 * autre paquet, sans `use`. Un nom court se cherche donc dans l'espace du fichier, dans l'espace
	 * global, puis dans chaque paquet comme l'autoload le placerait, et la citation se résout dès qu'un
	 * de ces candidats porte la méthode citée.
	 *
	 * @return array{classe: string, cause: string}|null
	 */
	private static function checkQuote(string $name, ?string $method, string $namespace, array $alias): ?array {

		if(str_contains($name, '\\')) {
			$candidates = [ltrim($name, '\\')];
		} else {
			$candidates = [self::resolve($name, $namespace, $alias), $name];
			foreach(array_keys(\Package::getList()) as $package) {
				$candidates[] = $package.'\\'.$name;
			}
		}

		$first = NULL;

		foreach($candidates as $candidate) {

			$cause = self::check($candidate, $method);

			if($cause === NULL) {
				return NULL;
			}

			if($cause !== 'classe absente' and $first === NULL) {
				$first = ['classe' => $candidate, 'cause' => $cause];
			}

		}

		if($first !== NULL) {
			return $first;
		}

		// Une classe que l'autoload ne sait pas placer n'est pas une classe du dépôt : `new FormData()` est
		// du JS, `Module` un mot de la phrase. Seuls les suffixes qu'il range (`Lib`, `Ui`, `Setting`…)
		// désignent une classe qui devrait exister.
		if(preg_match('/(Lib|Ui|Setting|Template|Page|Crud|Api|Model)$/', $name) === 0) {
			return NULL;
		}

		return ['classe' => $candidates[0], 'cause' => 'classe absente'];

	}

	/**
	 * La classe qu'un appel du code désigne, telle que PHP la résout à cet endroit, ou NULL quand elle ne
	 * se connaît qu'à l'exécution (`self::` dans un trait ou une classe anonyme, `parent::` sans parent).
	 */
	private static function getCalledClass(array $call): ?string {

		$name = $call['classe'];

		if(in_array(strtolower($name), ['self', 'static', 'parent'], TRUE) === FALSE) {
			return self::resolve($name, $call['espace'], $call['alias']);
		}

		if($call['classeCourante'] === NULL) {
			return NULL;
		}

		if(strtolower($name) !== 'parent') {
			return $call['classeCourante'];
		}

		try {
			$parentClass = class_exists($call['classeCourante']) ? get_parent_class($call['classeCourante']) : FALSE;
		} catch(\Throwable) {
			$parentClass = FALSE;
		}

		return $parentClass === FALSE ? NULL : $parentClass;

	}

	/**
	 * Le verdict d'un appel lu, ou NULL quand il se résout ou que le contrôle n'a rien à en dire.
	 */
	private static function judge(array $call, string $path, array $declared, bool $isComment): ?array {

		$name = $call['classe'];

		if(in_array(strtolower($name), ['self', 'static', 'parent'], TRUE)) {

			$class = self::getCalledClass($call);

			if($class === NULL) {
				return NULL;
			}

		} else if($isComment) {

			// Une classe du dépôt commence par une majuscule : `php::testFlag` ou `e::id` dans une phrase ne
			// citent rien.
			$segments = explode('\\', $name);

			if(ctype_upper(substr(end($segments), 0, 1)) === FALSE) {
				return NULL;
			}

			$verdict = self::checkQuote($name, $call['methode'], $call['espace'], $call['alias']);

			if($verdict === NULL) {
				return NULL;
			}

			return self::getVerdict($verdict['classe'], $verdict['cause'], $call, $path);

		} else {
			$class = self::resolve($name, $call['espace'], $call['alias']);
		}

		$cause = self::check($class, $call['methode'], $call['constante'] ?? NULL);

		if($cause === NULL) {
			return NULL;
		}

		// `static::` dans une classe abstraite désigne la classe fille qui s'exécute, et c'est elle qui
		// déclare la constante ou la méthode : `CerfaLib` lit `static::COLLECTED_LINES`, que chaque
		// formulaire déclare.
		if(strtolower($name) === 'static' and $cause !== 'classe absente' and new \ReflectionClass($class)->isAbstract()) {
			return NULL;
		}

		// Seule une classe déclarée dans le fichier que l'autoload ne sait pas placer, celle d'appoint d'un
		// test, échappe au jugement. Celle d'un Lib se juge comme les autres : c'est la classe que désigne
		// son `self::`, et 523e6dde4 a retiré la méthode `hasDatabase()` de `MigrateLib` en laissant ses `self::` derrière.
		if($cause === 'classe absente' and isset($declared[strtolower($class)])) {
			return NULL;
		}

		// Une classe hors des paquets du dépôt n'est pas placée par l'autoload du cadriciel : une
		// bibliothèque embarquée (`MaxMind\Db\Reader\Util`) ou une classe du noyau (`MemCacheCache`) se
		// chargent par un `require` que le contrôle ne suit pas, et il n'a pas à en juger.
		if($cause === 'classe absente' and \Package::exists(explode('\\', $class)[0]) === FALSE) {
			return NULL;
		}

		return self::getVerdict($class, $cause, $call, $path);

	}

	/**
	 * Les arguments qu'un appel passe, comptés au niveau de sa parenthèse ouvrante, ou NULL quand
	 * l'expression ne se ferme pas, ou qu'elle est un callable de première classe (`Classe::m(...)`).
	 *
	 * Une chaîne, une fermeture ou un tableau passés en argument ne comptent que pour un, leurs virgules
	 * étant plus profondes. Le compte ne vaut que pour la forme positionnelle : un `...$liste` ou un
	 * argument nommé le rendent incertain, et l'appelant l'imprime alors sans refuser.
	 *
	 * @return array{nombre: int, etale: bool, nomme: bool, lignes: int}|null
	 */
	private static function getArguments(array $tokens, int $opening): ?array {

		$closing = self::getClosing($tokens, $opening);

		if($closing === NULL) {
			return NULL;
		}

		if($closing === $opening + 2 and $tokens[$opening + 1][0] === T_ELLIPSIS) {
			return NULL;
		}

		$count = 0;
		$empty = TRUE;
		$isSpread = FALSE;
		$isNamed = FALSE;
		$depth = 0;

		for($position = $opening + 1; $position < $closing; $position++) {

			$type = $tokens[$position][0];

			if($depth === 0 and $type === ',') {
				$count += $empty ? 0 : 1;
				$empty = TRUE;
				continue;
			}

			if($depth === 0 and $empty) {
				if($type === T_ELLIPSIS) {
					$isSpread = TRUE;
				} else if(($tokens[$position + 1][0] ?? NULL) === ':' and in_array($type, ['?', ':'], TRUE) === FALSE) {
					$isNamed = TRUE;
				}
			}

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			}

			$empty = FALSE;

		}

		return [
			'nombre' => $count + ($empty ? 0 : 1),
			'etale' => $isSpread,
			'nomme' => $isNamed,
			'lignes' => $tokens[$closing][2] - $tokens[$opening][2] + 1,
		];

	}

	/**
	 * Un appel qui passe moins d'arguments que sa méthode n'en exige, ou NULL.
	 *
	 * Décidé le 2026-11-17 : f75eea80e a rendu obligatoire un quatrième paramètre de `SumupUi::getPromotionMarket()` pendant
	 * qu'un autre lot y ajoutait deux appels à trois arguments, et la production a levé « Too few
	 * arguments » sur la vente de marché et la caisse. La méthode existait, le contrôle des noms n'avait
	 * rien à dire. La signature se lit par la réflexion dans l'arbre du commit, une méthode héritée
	 * comprise ; une méthode servie par `__call()` ou `__callStatic()` ne se juge pas. Un appel étalé,
	 * nommé ou écrit sur plusieurs lignes se rend avec `refus` faux : son compte est sûr pour la forme
	 * positionnelle, mais le contrôle ne refuse que ce qu'il lit sans interprétation.
	 */
	private static function judgeArguments(array $call, string $path): ?array {

		if($call['methode'] === NULL or ($call['arguments'] ?? NULL) === NULL) {
			return NULL;
		}

		$class = self::getCalledClass($call);

		if($class === NULL) {
			return NULL;
		}

		try {

			if(method_exists($class, $call['methode']) === FALSE) {
				return NULL;
			}

			$method = new \ReflectionMethod($class, $call['methode']);

		} catch(\Throwable) {
			return NULL;
		}

		$required = $method->getNumberOfRequiredParameters();
		$arguments = $call['arguments'];

		if($arguments['nombre'] >= $required) {
			return NULL;
		}

		$parameters = array_map(
			fn(\ReflectionParameter $parameter) => ($parameter->isVariadic() ? '...' : '').'$'.$parameter->getName().($parameter->isOptional() ? ' = …' : ''),
			$method->getParameters()
		);

		if($arguments['etale']) {
			$doubt = 'appel étalé par ...';
		} else if($arguments['nomme']) {
			$doubt = 'argument nommé';
		} else if($arguments['lignes'] > 1) {
			$doubt = 'appel écrit sur '.$arguments['lignes'].' lignes';
		} else {
			$doubt = NULL;
		}

		$declaring = $method->getDeclaringClass();
		$file = $declaring->getFileName();

		return array_merge(self::getVerdict($class, 'méthode absente', $call, $path), [
			'cause' => $arguments['nombre'].' argument(s) passé(s), '.$required.' obligatoire(s)',
			'arite' => TRUE,
			'methode' => $declaring->getName().'::'.$method->getName(),
			'passes' => $arguments['nombre'],
			'requis' => $required,
			'signature' => $method->getName().'('.implode(', ', $parameters).')',
			'declaration' => $file === FALSE ? NULL : ltrim(str_replace(getcwd(), '', $file), '/'),
			'refus' => $doubt === NULL,
			'doute' => $doubt,
		]);

	}

	/**
	 * Un nom qui ne se résout pas, tel que l'appelant l'imprime : la méthode ou la constante quand c'est
	 * elle qui manque, la classe seule sinon, puisque c'est alors son fichier qui manque.
	 */
	private static function getVerdict(string $class, string $cause, array $call, string $path): array {

		$name = match($cause) {
			'méthode absente' => $class.'::'.$call['methode'],
			'constante absente' => $class.'::'.$call['constante'],
			default => $class,
		};

		// La classe et ses parentes, en noms courts : l'appelant ne retient un appel resté sur une ligne que le
		// commit ne touche pas que si l'une d'elles est la classe qui perd la méthode.
		$lineage = [];

		try {
			for($current = class_exists($class) ? $class : FALSE; $current !== FALSE; $current = get_parent_class($current)) {
				$lineage[] = substr(strrchr('\\'.$current, '\\'), 1);
			}
		} catch(\Throwable) {
		}

		return [
			'nom' => $name,
			'fichier' => $path,
			'ligne' => $call['ligne'],
			'cause' => $cause,
			'lignee' => $lineage,
		];

	}

	/**
	 * Une méthode appelée sur un objet, dont le contrôle ne connaît pas la classe : son nom doit être défini
	 * quelque part, ou déjà appelé ailleurs.
	 *
	 * Le récepteur d'un `$t->js()->toast(` n'a pas de type que la lecture des jetons puisse établir, et
	 * c'est par là qu'est passé a2424c6af, en production avec une méthode que seul l'arbre d'un autre
	 * chantier définissait. Le nom suffit à fermer ce cas : une méthode qu'aucun fichier ne déclare,
	 * qu'aucune classe chargée ne porte et que rien d'autre n'appelle ne peut répondre qu'à un `__call()`,
	 * et un `__call()` déjà servi se voit à un autre appel du même nom. Une méthode existante appelée sur
	 * le mauvais objet passe, elle demanderait le type.
	 *
	 * L'index lit toute la copie une fois, en texte : les noms déclarés par `function` ou par un alias de
	 * trait, et les noms appelés hors des lignes que le contrôle juge, qui ne peuvent pas s'attester elles-mêmes. Un fichier lu en
	 * entier, au contrôle de la tête, s'attesterait de même par ses propres appels : seuls les autres
	 * fichiers le peuvent.
	 */
	private static function isKnownMethod(string $method, string $path, array $linesByPath): bool {

		if(self::$defined === NULL) {

			self::$defined = [];
			self::$called = [];

			foreach(get_declared_classes() as $class) {
				foreach(get_class_methods($class) as $name) {
					self::$defined[strtolower($name)] = TRUE;
				}
			}

			foreach(self::$extensions['methodes'] as $name) {
				self::$defined[$name] = TRUE;
			}

			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator('.', \FilesystemIterator::SKIP_DOTS));

			foreach($files as $file) {

				if(str_ends_with($file->getFilename(), '.php') === FALSE) {
					continue;
				}

				$readPath = substr($file->getPathname(), 2);

				if(self::isConfiguration($readPath)) {
					continue;
				}

				$text = file_get_contents($file->getPathname());

				preg_match_all('/function\s+&?([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $text, $matches);

				foreach($matches[1] as $name) {
					self::$defined[strtolower($name)] = TRUE;
				}

				// Un alias de trait (`use T { a as b; }`) définit `b` sans `function b(`. L'import d'une classe
				// (`use A as B;`) n'en est pas un, son `use` ouvre la même instruction.
				preg_match_all('/(?<=[{;])\s*(?:[A-Za-z0-9_\\\\]+::)?[A-Za-z_][A-Za-z0-9_]*\s+as\s+(?:(?:public|protected|private)\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*;/', $text, $matches);

				foreach($matches[1] as $name) {
					self::$defined[strtolower($name)] = TRUE;
				}

				$judgedLines = $linesByPath[$readPath] ?? [];

				if($judgedLines === TRUE) {
					$kept = $text;
				} else {
					$kept = implode("\n", array_diff_key(explode("\n", $text), array_flip(array_map(fn($line) => $line - 1, $judgedLines))));
				}

				preg_match_all('/(?:->|\?->)\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $kept, $matches);

				foreach($matches[1] as $name) {
					self::$called[strtolower($name)][$readPath] = ($judgedLines === TRUE);
				}

			}

		}

		$name = strtolower($method);

		if(isset(self::$defined[$name])) {
			return TRUE;
		}

		foreach(self::$called[$name] ?? [] as $readPath => $whole) {
			if($readPath !== $path or $whole === FALSE) {
				return TRUE;
			}
		}

		return FALSE;

	}

}
?>
