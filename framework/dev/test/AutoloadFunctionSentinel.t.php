<?php
namespace dev;

/**
 * Aucune fonction libre dans un fichier que l'autoloader charge pour une classe.
 *
 * PHP n'autoloade que les classes : une fonction déclarée à côté d'une classe n'existe qu'une fois
 * cette classe chargée, et son appel dépend donc de qui l'a chargée avant lui. La dev charge plus de
 * classes que la production (la notification `loadConf` de `framework/core/Route.php` en est un
 * exemple), si bien qu'un appel vert en dev peut lever « Call to undefined function » en production
 * sur le premier chemin qui n'a rien chargé avant lui. La fonction devient une méthode statique de
 * la classe du fichier, que l'appel charge lui-même (cas-vus, « Une fonction libre n'existe qu'après
 * sa classe »).
 *
 * Lancement : dev/test package=dev file=AutoloadFunctionSentinel
 */
class AutoloadFunctionSentinelTest extends \Test {

	/**
	 * Les fichiers que l'autoloader de `framework/core/Function.php` charge, par le type qu'il passe
	 * à `Package::getFile()`, inventaire de ce type vers le motif du chemin que `Package::getFile()`
	 * lui fait lire. Une ligne par type : un type neuf de l'autoloader se déclare ici.
	 */
	const AUTOLOADED = [
		'setting' => '#^[^/]+/[^/]+/[^/]+\.s\.php$#',
		'lib' => '#/lib/[^/]+\.l\.php$#',
		'observer-lib' => '#/lib/[^/]+\.o\.php$#',
		'ui' => '#/ui/[^/]+\.u\.php$#',
		'observer-ui' => '#/ui/[^/]+\.o\.php$#',
		'test' => '#/test/[^/]+\.t\.php$#',
		'module' => '#/module/[^/]+\.m\.php$#',
		'element' => '#/module/[^/]+\.e\.php$#',
		'api' => '#/api/[^/]+\.a\.php$#',
		// Un gabarit se lit dans view/<Xxx>.php, à côté des vues .v.php que seule la page charge
		'template' => '#/view/[^/.]+\.php$#',
	];

	/**
	 * Les lignes des fonctions nommées déclarées hors d'une classe, d'une interface, d'un trait ou
	 * d'une énumération. Une closure n'a pas de nom, `use function` n'en déclare pas.
	 *
	 * @return int[]
	 */
	private function scan(string $code): array {

		$lines = [];
		$stack = [];
		$pendingClass = FALSE;
		$previous = NULL;

		$tokens = array_values(array_filter(
			token_get_all($code),
			fn($token) => is_array($token) === FALSE or in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE) === FALSE
		));

		foreach($tokens as $position => $token) {

			$type = is_array($token) ? $token[0] : $token;

			if(
				in_array($type, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], TRUE) and
				$previous !== T_DOUBLE_COLON
			) {
				$pendingClass = TRUE;
			} else if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$stack[] = $pendingClass;
				$pendingClass = FALSE;
			} else if($type === '}') {
				array_pop($stack);
			} else if($type === T_FUNCTION and $previous !== T_USE and in_array(TRUE, $stack, TRUE) === FALSE) {

				$next = $tokens[$position + 1] ?? NULL;

				// Une fonction qui rend une référence : PHP lit son `&` comme un jeton à lui
				if(is_array($next) and $next[0] === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG) {
					$next = $tokens[$position + 2] ?? NULL;
				}

				if(is_array($next) and $next[0] === T_STRING) {
					$lines[] = $token[2];
				}

			}

			$previous = $type;

		}

		return $lines;

	}

	/** Le scanner trouve chaque fonction libre, et ni une méthode, ni une closure, ni un import. */
	public function testScannerFindsFreeFunction(): void {

		$lines = $this->scan(<<<'PHP'
			<?php
			namespace fixture;
			use function strlen;
			function a() {}
			function &b() {}
			class Fixture {
				public static function c() {
					$d = function() {};
					$e = new class { function f() {} };
					return Fixture::class;
				}
			}
			$g = fn() => 1;
			$h = array_map(function($i) { return "{$i}"; }, []);
			function j() {
				$k = static function() {};
			}
			enum Kind { case A; public function l() {} }
			interface Shape { function m(); }
			trait Mixin { function n() {} }
			$o = <<<EOT
			function p() {}
			EOT;
			if(TRUE) {
				function q() {}
			}
			PHP);

		$this->assertEquals([4, 5, 15, 25], $lines, 'les quatre fonctions libres sont trouvées, rien d\'autre');

	}

	/** Chaque type que l'autoloader passe à `Package::getFile()` est déclaré, et rien d'autre. */
	public function testAutoloadedTypesAreDeclared(): void {

		$source = file_get_contents(SentinelLib::getRoot().'/framework/core/Function.php');

		preg_match_all('#Package::getFile\([^;]*?, \'([a-z-]+)\', \$package\)#', $source, $matches);

		$types = array_unique($matches[1]);

		$missing = array_diff($types, array_keys(self::AUTOLOADED));
		$stale = array_diff(array_keys(self::AUTOLOADED), $types);

		$this->assertTrue($types !== [], 'aucun appel à Package::getFile() lu dans framework/core/Function.php, le motif de lecture est à revoir');
		$this->assertEquals([], array_values($missing), 'type chargé par l\'autoloader, à déclarer dans AUTOLOADED avec le chemin que Package::getFile() lui fait lire : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'type déclaré dans AUTOLOADED que l\'autoloader ne charge plus, à retirer : '.implode(', ', $stale));

	}

	public function testNoFreeFunction(): void {

		$found = [];

		foreach(SentinelLib::getFiles('.php') as $relative => $path) {

			$autoloaded = array_filter(self::AUTOLOADED, fn(string $pattern) => preg_match($pattern, $relative) === 1);

			if($autoloaded === []) {
				continue;
			}

			foreach($this->scan(file_get_contents($path)) as $line) {
				$found[] = $relative.':'.$line;
			}

		}

		$this->assertEquals([], $found, 'fonction libre dans un fichier chargé par l\'autoloader, qui n\'existe qu\'une fois sa classe chargée, à écrire en méthode statique de cette classe : '.implode(', ', $found));

	}

}
?>
