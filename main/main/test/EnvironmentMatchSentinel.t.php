<?php
namespace main;

/**
 * Les environnements d'installation, et ce que chaque fichier du dépôt en suppose.
 *
 * Une installation se déclare par une clé de `Lime::setUrls()` dans main/Lime.s.php : dev, prod, et
 * celles qui servent des données copiées ou jetables, comme la démo. Un `match(LIME_ENV)` qui oublie
 * l'une d'elles lève une UnhandledMatchError sur cette installation seulement, que ni la dev ni la
 * production ne verront jamais. Chaque `match(LIME_ENV)` nomme donc chaque clé, sans bras `default`,
 * qui choisirait en silence pour l'installation suivante.
 *
 * Un environnement se nomme par sa constante, ENV_DEV et ENV_PROD de framework/lime.php, ENV_DEMO et les
 * suivantes de main/Lime.s.php, jamais par sa chaine : chercher la constante rend alors tout ce qui dépend
 * d'une installation. Ce que ce test ne voit pas, et qui se convertit à la main : la comparaison d'une
 * variable qui porte LIME_ENV (`self::$mode !== ENV_PROD`, framework/dev/lib/ErrorPhp.l.php), un
 * `assertEquals(ENV_DEV, LIME_ENV)`, les deux branches d'un ternaire, une chaine ou un nowdoc qui recopie
 * une ligne de source, les scripts de .claude/, que les sentinelles ne parcourent pas, et tout fichier
 * qui n'est pas du PHP.
 *
 * Le verrou de l'instance (`MainSetting::cutOff()`) n'appartient qu'au secret.c.php de l'installation,
 * qui n'est pas suivi par git : un appel dans un fichier suivi couperait toutes les installations qui
 * le chargent, ou ferait croire coupée une installation dont le secret ne l'a pas posé.
 *
 * Lancement : dev/test package=main file=EnvironmentMatchSentinel
 */
class EnvironmentMatchSentinelTest extends \Test {

	public function testEveryMatchNamesEveryEnvironment(): void {

		$environments = $this->getEnvironments();

		$this->assertTrue(in_array('dev', $environments, TRUE) and in_array('prod', $environments, TRUE), 'main/Lime.s.php ne déclare plus dev et prod par Lime::setUrls(), la lecture des clés est à reprendre dans ce test : '.implode(', ', $environments));

		$constants = $this->getConstants();
		$breaches = [];
		$stale = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			$code = file_get_contents($path);

			if(str_contains($code, 'LIME_ENV') === FALSE) {
				continue;
			}

			foreach($this->getMatches(\dev\SentinelLib::getTokens($code), $constants) as [$line, $named, $hasDefault]) {

				$missing = array_diff($environments, $named);

				if($missing !== []) {
					$breaches[] = $file.':'.$line.' sans '.implode(', ', $missing);
				}

				$unknown = array_diff($named, $environments);

				if($unknown !== []) {
					$stale[] = $file.':'.$line.' nomme '.implode(', ', $unknown);
				}

				if($hasDefault) {
					$breaches[] = $file.':'.$line.' avec un bras default';
				}

			}

		}

		$this->assertEquals([], $breaches, 'match(LIME_ENV) qui ne nomme pas chaque installation de Lime::setUrls() ('.implode(', ', $environments).'), ajouter le bras de chacune et retirer le default : '.implode(' · ', $breaches));
		$this->assertEquals([], $stale, 'match(LIME_ENV) dont un bras nomme une installation que Lime::setUrls() ne déclare pas ('.implode(', ', $environments).'), main/Lime.s.php fait foi, corriger ou retirer le bras : '.implode(' · ', $stale));

	}

	public function testEnvironmentIsNeverALiteral(): void {

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			$code = file_get_contents($path);

			if(str_contains($code, 'LIME_ENV') === FALSE and str_contains($code, 'setUrls') === FALSE and str_contains($code, 'setSessionHosts') === FALSE) {
				continue;
			}

			foreach($this->getLiterals(\dev\SentinelLib::getTokens($code)) as [$line, $text]) {
				$found[] = $file.':'.$line.' '.$text;
			}

		}

		$this->assertEquals([], $found, 'Environnement nommé par une chaine face à LIME_ENV (comparaison, bras de match, case de switch, in_array) ou en clé de Lime::setUrls() et Lime::setSessionHosts(), écrire ENV_DEV, ENV_PROD, ENV_DEMO, ENV_SANDBOX ou ENV_YESTERDAY à la place, et pour une installation neuve déclarer d\'abord sa constante dans main/Lime.s.php : '.implode(' · ', $found));

	}

	public function testEnvironmentConstantsAreDeclaredOnce(): void {

		$misplaced = [];
		$names = [];
		$values = [];

		foreach($this->getDeclarations() as [$file, $line, $name, $value]) {

			if(in_array($file, self::DECLARATION_FILES, TRUE) === FALSE) {
				$misplaced[] = $file.':'.$line.' '.$name;
			}

			$names[$name][] = $file.':'.$line;
			$values[$value][] = $file.':'.$line.' '.$name;

		}

		$repeated = [];

		foreach($names as $name => $places) {
			if(count($places) > 1) {
				$repeated[] = $name.' ('.implode(', ', $places).')';
			}
		}

		foreach($values as $value => $places) {
			if(count($places) > 1) {
				$repeated[] = '\''.$value.'\' ('.implode(', ', $places).')';
			}
		}

		$this->assertEquals([], $misplaced, 'Constante d\'environnement déclarée hors de '.implode(' et de ', self::DECLARATION_FILES).', retirer ce define et employer la constante déjà déclarée, ou déplacer la déclaration d\'une installation neuve dans main/Lime.s.php : '.implode(' · ', $misplaced));
		$this->assertEquals([], $repeated, 'Constante d\'environnement déclarée deux fois, ou deux constantes pour la même valeur, ne garder qu\'un define par installation : '.implode(' · ', $repeated));

		$declared = array_keys($values);
		$environments = $this->getEnvironments();

		$undeclared = array_diff($environments, $declared);
		$unused = [];

		foreach(array_diff($declared, $environments) as $value) {
			$unused[] = implode(', ', $values[$value]);
		}

		$this->assertEquals([], $undeclared, 'Installation de Lime::setUrls() sans constante ENV_, main/Lime.s.php fait foi, déclarer sa constante en tête de ce fichier et l\'employer en clé : '.implode(', ', $undeclared));
		$this->assertEquals([], $unused, 'Constante ENV_ dont la valeur n\'est la clé d\'aucune installation de Lime::setUrls(), main/Lime.s.php fait foi, retirer le define ou ajouter la clé de l\'installation : '.implode(' · ', $unused));

	}

	public function testCutOffIsOnlyCalledBySecret(): void {

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			$code = file_get_contents($path);

			if(str_contains($code, 'cutOff') === FALSE) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens($code);

			foreach($tokens as $i => [$type, $text, $line]) {

				if(
					$type === T_STRING and $text === 'cutOff' and
					($tokens[$i - 1][0] ?? NULL) === T_DOUBLE_COLON and
					($tokens[$i + 1][0] ?? NULL) === '('
				) {
					$found[] = $file.':'.$line;
				}

			}

		}

		$this->assertEquals([], $found, 'MainSetting::cutOff() appelé hors du secret.c.php de l\'installation, retirer l\'appel et poser le verrou par une ligne du secret : '.implode(' · ', $found));

	}

	/**
	 * Les deux seuls fichiers qui déclarent une constante d'environnement : le cadriciel pour dev et prod,
	 * qu'il compare lui-même, l'application pour ses propres installations. Les deux sont chargés avant le
	 * secret.c.php, qui peut donc les employer pour définir LIME_ENV.
	 */
	const DECLARATION_FILES = ['framework/lime.php', 'main/Lime.s.php'];

	// Les sources ne changent pas le temps d'un lancement, et chaque match relit les déclarations.
	private ?array $declarations = NULL;

	/**
	 * Chaque `define('ENV_…', '…')` des fichiers suivis : fichier, ligne, nom, valeur.
	 *
	 * @return array<int, array{0: string, 1: int, 2: string, 3: string}>
	 */
	private function getDeclarations(): array {

		if($this->declarations !== NULL) {
			return $this->declarations;
		}

		$declarations = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			$code = file_get_contents($path);

			if(str_contains($code, 'ENV_') === FALSE) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens($code);

			foreach($tokens as $i => [$type, $text, $line]) {

				if(
					$type === T_STRING and $text === 'define' and
					($tokens[$i + 1][0] ?? NULL) === '(' and
					($tokens[$i + 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING and
					str_starts_with(trim($tokens[$i + 2][1], '\'"'), 'ENV_') and
					($tokens[$i + 4][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING
				) {
					$declarations[] = [$file, $line, trim($tokens[$i + 2][1], '\'"'), trim($tokens[$i + 4][1], '\'"')];
				}

			}

		}

		$this->declarations = $declarations;

		return $declarations;

	}

	/**
	 * La valeur de chaque constante d'environnement déclarée, par son nom.
	 *
	 * @return array<string, string>
	 */
	private function getConstants(): array {

		$constants = [];

		foreach($this->getDeclarations() as [, , $name, $value]) {
			$constants[$name] = $value;
		}

		return $constants;

	}

	/**
	 * Les clés du tableau passé à `Lime::setUrls()` dans main/Lime.s.php, par leur valeur. Une clé restée en
	 * chaine se lit encore, pour que ce manquement, que `testEnvironmentIsNeverALiteral()` nomme, ne fasse pas
	 * en plus mentir les autres méthodes sur la liste des installations.
	 */
	private function getEnvironments(): array {

		$tokens = \dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/main/Lime.s.php'));
		$constants = $this->getConstants();
		$environments = [];

		foreach($tokens as $i => [$type, $text]) {

			if($type !== T_STRING or $text !== 'setUrls' or ($tokens[$i - 1][0] ?? NULL) !== T_DOUBLE_COLON) {
				continue;
			}

			$open = $i + 2;
			$close = \dev\SentinelLib::getClosing($tokens, $open);

			for($j = $open + 1; $j < $close; $j++) {

				if($tokens[$j + 1][0] !== T_DOUBLE_ARROW) {
					continue;
				}

				if($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
					$environments[] = trim($tokens[$j][1], '\'"');
				} else if($this->isConstant($tokens[$j])) {
					$environments[] = $constants[ltrim($tokens[$j][1], '\\')] ?? $tokens[$j][1];
				}

			}

		}

		return $environments;

	}

	/**
	 * Chaque `match(LIME_ENV)` du code, avec sa ligne, les environnements que ses bras nomment, par leur
	 * valeur, et s'il a un bras `default`. Une constante ENV_ que personne ne déclare garde son nom, et sort
	 * alors comme une installation inconnue.
	 *
	 * @return array<int, array{0: int, 1: string[], 2: bool}>
	 */
	private function getMatches(array $tokens, array $constants): array {

		$matches = [];
		$count = count($tokens);

		for($i = 0; $i < $count - 4; $i++) {

			if(
				$tokens[$i][0] !== T_MATCH or
				$tokens[$i + 1][0] !== '(' or
				$this->isEnvironment($tokens[$i + 2]) === FALSE or
				$tokens[$i + 3][0] !== ')' or
				$tokens[$i + 4][0] !== '{'
			) {
				continue;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $i + 4);
			$named = [];
			$hasDefault = FALSE;
			$depth = 0;
			$inCondition = TRUE;

			for($j = $i + 5; $j < $close; $j++) {

				$type = $tokens[$j][0];

				if($type === '(' or $type === '[' or $type === '{') {
					$depth++;
				} else if($type === ')' or $type === ']' or $type === '}') {
					$depth--;
				} else if($depth === 0 and $type === T_DOUBLE_ARROW) {
					$inCondition = FALSE;
				} else if($depth === 0 and $type === ',' and $inCondition === FALSE) {
					$inCondition = TRUE;
				} else if($depth === 0 and $inCondition and $type === T_CONSTANT_ENCAPSED_STRING) {
					$named[] = trim($tokens[$j][1], '\'"');
				} else if($depth === 0 and $inCondition and $this->isConstant($tokens[$j])) {
					$named[] = $constants[ltrim($tokens[$j][1], '\\')] ?? $tokens[$j][1];
				} else if($depth === 0 and $inCondition and $type === T_DEFAULT) {
					$hasDefault = TRUE;
				}

			}

			$matches[] = [$tokens[$i][2], $named, $hasDefault];

		}

		return $matches;

	}

	/**
	 * Le jeton est-il la constante LIME_ENV, écrite nue ou depuis la racine (`\LIME_ENV`) ?
	 */
	private function isEnvironment(array $token): bool {
		return (in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) and ltrim($token[1], '\\') === 'LIME_ENV');
	}

	/**
	 * Le jeton est-il une constante d'environnement, écrite nue ou depuis la racine (`\ENV_DEV`) ?
	 */
	private function isConstant(array $token): bool {
		return (in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) and str_starts_with(ltrim($token[1], '\\'), 'ENV_'));
	}

	/**
	 * Chaque chaine littérale qui tient la place d'un environnement, avec sa ligne : opérande d'une
	 * comparaison à LIME_ENV dans les deux ordres, condition d'un bras de `match(LIME_ENV)`, `case` d'un
	 * `switch(LIME_ENV)`, valeur du tableau d'un `in_array(LIME_ENV, […])`, clé du tableau de
	 * `Lime::setUrls()` ou `Lime::setSessionHosts()`.
	 *
	 * @return array<int, array{0: int, 1: string}>
	 */
	private function getLiterals(array $tokens): array {

		$literals = [];
		$count = count($tokens);
		$comparisons = [T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_EQUAL, T_IS_NOT_EQUAL];

		for($i = 0; $i < $count; $i++) {

			[$type, $text] = $tokens[$i];

			if($this->isEnvironment($tokens[$i])) {

				if(in_array($tokens[$i + 1][0] ?? NULL, $comparisons, TRUE) and ($tokens[$i + 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING) {
					$literals[] = [$tokens[$i + 2][2], $tokens[$i + 2][1]];
				}

				if(in_array($tokens[$i - 1][0] ?? NULL, $comparisons, TRUE) and ($tokens[$i - 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING) {
					$literals[] = [$tokens[$i - 2][2], $tokens[$i - 2][1]];
				}

				continue;

			}

			$isSubject = (
				($tokens[$i + 1][0] ?? NULL) === '(' and
				isset($tokens[$i + 2]) and $this->isEnvironment($tokens[$i + 2])
			);

			if(($type === T_MATCH or $type === T_SWITCH) and $isSubject and ($tokens[$i + 3][0] ?? NULL) === ')' and ($tokens[$i + 4][0] ?? NULL) === '{') {

				$close = \dev\SentinelLib::getClosing($tokens, $i + 4);
				$depth = 0;
				// Dans un match, la condition court du début d'un bras à sa flèche ; dans un switch, du `case` à ses deux-points.
				$inCondition = ($type === T_MATCH);

				for($j = $i + 5; $j < $close; $j++) {

					$inner = $tokens[$j][0];

					if($inner === '(' or $inner === '[' or $inner === '{') {
						$depth++;
					} else if($inner === ')' or $inner === ']' or $inner === '}') {
						$depth--;
					} else if($depth !== 0) {
						continue;
					} else if($type === T_MATCH and $inner === T_DOUBLE_ARROW) {
						$inCondition = FALSE;
					} else if($type === T_MATCH and $inner === ',' and $inCondition === FALSE) {
						$inCondition = TRUE;
					} else if($type === T_SWITCH and $inner === T_CASE) {
						$inCondition = TRUE;
					} else if($type === T_SWITCH and ($inner === ':' or $inner === ';')) {
						$inCondition = FALSE;
					} else if($inCondition and $inner === T_CONSTANT_ENCAPSED_STRING) {
						$literals[] = [$tokens[$j][2], $tokens[$j][1]];
					}

				}

			} else if($type === T_STRING and $text === 'in_array' and $isSubject and ($tokens[$i + 3][0] ?? NULL) === ',' and ($tokens[$i + 4][0] ?? NULL) === '[') {

				$close = \dev\SentinelLib::getClosing($tokens, $i + 4);

				for($j = $i + 5; $j < $close; $j++) {
					if($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
						$literals[] = [$tokens[$j][2], $tokens[$j][1]];
					}
				}

			} else if(
				$type === T_STRING and ($text === 'setUrls' or $text === 'setSessionHosts') and
				($tokens[$i - 1][0] ?? NULL) === T_DOUBLE_COLON and
				($tokens[$i + 1][0] ?? NULL) === '(' and ($tokens[$i + 2][0] ?? NULL) === '['
			) {

				$close = \dev\SentinelLib::getClosing($tokens, $i + 2);
				$depth = 0;

				for($j = $i + 3; $j < $close; $j++) {

					$inner = $tokens[$j][0];

					if($inner === '(' or $inner === '[' or $inner === '{') {
						$depth++;
					} else if($inner === ')' or $inner === ']' or $inner === '}') {
						$depth--;
					} else if($depth === 0 and $inner === T_CONSTANT_ENCAPSED_STRING and $tokens[$j + 1][0] === T_DOUBLE_ARROW) {
						$literals[] = [$tokens[$j][2], $tokens[$j][1]];
					}

				}

			}

		}

		return $literals;

	}

}
?>
