<?php
namespace dev;

/**
 * Dans le cadriciel, une méthode qui redéfinit celle d'une classe parente porte `#[\Override]`.
 * PHP refuse alors de charger la classe le jour où la méthode parente est renommée ou retirée,
 * au lieu de laisser la redéfinition devenir une méthode ordinaire que plus rien n'appelle.
 *
 * Le contrôle lit les classes de `framework/` par la réflexion : seule la classe chargée dit ce
 * qu'elle hérite. Il ne regarde ni les tests, ni les `.m.php`, engendrés par
 * `framework/dev/lib/Module.l.php`, ni le reste du produit.
 *
 * Lancement : dev/test package=dev file=OverrideSentinel
 */
class OverrideSentinelTest extends \Test {

	/**
	 * Les fichiers de `framework/` que le contrôle ne charge pas, avec la raison.
	 */
	const SKIPPED = [
		// Bibliothèque tierce (Jaybizzle\CrawlerDetect) recopiée telle quelle, sans chargeur pour son espace de noms.
		'framework/util/lib/Fixtures/Crawlers.php' => 'tiers',
		'framework/util/lib/Fixtures/Exclusions.php' => 'tiers',
		'framework/util/lib/Fixtures/Headers.php' => 'tiers',
	];

	public function testOverridesAreMarked(): void {

		$missing = [];
		$unloaded = [];
		$classes = 0;
		$skipped = [];

		foreach(SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isRead($file) === FALSE) {
				continue;
			}

			$tokens = SentinelLib::getTokens(file_get_contents($path));
			$names = self::getChildClasses($tokens);

			if($names === []) {
				continue;
			}

			if(isset(self::SKIPPED[$file])) {
				$skipped[$file] = TRUE;
				continue;
			}

			foreach($names as $name) {

				$class = self::load($name, $path);

				if($class === NULL) {
					$unloaded[] = $file.' ('.$name.')';
					continue;
				}

				$classes++;

				foreach(self::findMissing($class) as $line => $method) {
					$missing[] = $file.':'.$line.' '.$method;
				}

			}

		}

		$this->assertTrue($classes > 100, 'le contrôle n\'a lu que '.$classes.' classes filles dans framework/, il ne compare plus rien');
		$this->assertEquals([], $missing, 'redéfinition sans #[\Override], à poser sur la ligne qui précède la méthode : '.implode(', ', $missing));
		$this->assertEquals([], $unloaded, 'classe de framework/ que le contrôle ne sait pas charger, donc qu\'il ne lit pas : '.implode(', ', $unloaded));
		$this->assertEquals([], array_keys(array_diff_key(self::SKIPPED, $skipped)), 'entrée de SKIPPED sans classe fille dans son fichier, à retirer');

	}

	public function testDetector(): void {

		$this->assertEquals(['unmarked'], array_values(self::findMissing(new \ReflectionClass(OverrideSentinelChild::class))));
		$this->assertEquals([self::class, OverrideSentinelChild::class], self::getChildClasses(SentinelLib::getTokens(file_get_contents(__FILE__))));

		$this->assertTrue(self::isRead('framework/core/Cache.php'));
		$this->assertFalse(self::isRead('framework/dev/test/OverrideSentinel.t.php'));
		$this->assertFalse(self::isRead('framework/queue/module/Task.m.php'));
		$this->assertFalse(self::isRead('main/Lime.s.php'));

	}

	private static function isRead(string $file): bool {

		return (
			str_starts_with($file, 'framework/') and
			str_ends_with($file, '.t.php') === FALSE and
			str_contains($file, '/test/') === FALSE and
			str_ends_with($file, '.m.php') === FALSE
		);

	}

	/**
	 * Les classes du fichier qui en étendent une autre, avec leur espace de noms.
	 *
	 * @return array<int, string>
	 */
	private static function getChildClasses(array $tokens): array {

		$namespace = SentinelLib::getNamespace($tokens);
		$names = [];

		foreach($tokens as $i => [$type]) {

			if(
				$type === T_CLASS and
				($tokens[$i + 1][0] ?? NULL) === T_STRING and
				($tokens[$i + 2][0] ?? NULL) === T_EXTENDS and
				($tokens[$i - 1][0] ?? NULL) !== T_DOUBLE_COLON
			) {
				$names[] = ($namespace === '' ? '' : $namespace.'\\').$tokens[$i + 1][1];
			}

		}

		return $names;

	}

	/**
	 * Une classe secondaire d'un fichier n'a pas de chargeur : son fichier est requis.
	 */
	private static function load(string $name, string $path): ?\ReflectionClass {

		try {

			if(class_exists($name) === FALSE) {

				require_once $path;

				if(class_exists($name, FALSE) === FALSE) {
					return NULL;
				}

			}

		} catch(\Throwable) {
			return NULL;
		}

		$class = new \ReflectionClass($name);

		return ($class->getFileName() === $path) ? $class : NULL;

	}

	/**
	 * Les méthodes que la classe déclare elle-même, qu'une classe parente déclare aussi, et qui ne
	 * portent pas l'attribut, par ligne. Un constructeur n'est pas une redéfinition, une méthode
	 * privée du parent non plus, et une méthode venue d'un trait se marque dans le trait.
	 *
	 * @return array<int, string>
	 */
	private static function findMissing(\ReflectionClass $class): array {

		$parent = $class->getParentClass();
		$missing = [];

		foreach($class->getMethods() as $method) {

			if(
				$method->getDeclaringClass()->getName() === $class->getName() and
				$method->getFileName() === $class->getFileName() and
				$method->isConstructor() === FALSE and
				$method->isPrivate() === FALSE and
				$parent->hasMethod($method->getName()) and
				$parent->getMethod($method->getName())->isPrivate() === FALSE and
				$method->getAttributes(\Override::class) === []
			) {
				$missing[$method->getStartLine()] = $method->getName();
			}

		}

		return $missing;

	}

}

class OverrideSentinelBase {

	public function marked(): void {
	}

	public function unmarked(): void {
	}

	private function hidden(): void {
	}

}

class OverrideSentinelChild extends OverrideSentinelBase {

	public function __construct() {
	}

	#[\Override]
	public function marked(): void {
	}

	public function unmarked(): void {
	}

	private function hidden(): void {
	}

	public function own(): void {
	}

}
