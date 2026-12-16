<?php
namespace dev;

/**
 * Lancement : dev/test package=dev file=Call
 */
class CallTest extends \Test {

	/**
	 * Juge un fichier écrit pour le cas, toutes ses lignes ou celles qu'on nomme, et le retire.
	 */
	private function judge(string $code, array|bool $lines = TRUE, array $extensions = ['classes' => [], 'methodes' => []]): array {

		$file = tempnam(sys_get_temp_dir(), 'otf-call-');
		file_put_contents($file, "<?php\nnamespace dev;\n\n".$code."\n?>\n");

		try {
			return CallLib::run([$file => $lines], $extensions);
		} finally {
			unlink($file);
		}

	}

	private function getNames(array $calls): array {
		return array_map(fn(array $call) => $call['nom'].' ('.$call['cause'].')', $calls);
	}

	public function testAbsent(): void {

		$output = $this->judge(<<<'CODE'
\dev\NoSuchThingLib::run();
\dev\TestDiffLib::noSuchMethod();
$value = \dev\TestDiffLib::NO_SUCH_CONSTANT;
\dev\TestDiffLib::readPatch('');
$queue = new \queue\TaskPostponed();
CODE);

		$this->assertEquals([
			'dev\NoSuchThingLib (classe absente)',
			'dev\TestDiffLib::noSuchMethod (méthode absente)',
			'dev\TestDiffLib::NO_SUCH_CONSTANT (constante absente)',
		], $this->getNames($output['absents']), 'une classe, une méthode et une constante absentes sont nommées ; un appel juste et une classe secondaire (\queue\TaskPostponed, déclarée dans Queue.l.php) passent');

		$this->assertEquals([4, 5, 6], array_column($output['absents'], 'ligne'));

	}

	public function testTooShort(): void {

		$output = $this->judge('\dev\TestDiffLib::readPatch();');

		$this->assertEquals(1, count($output['absents']));
		$this->assertEquals('dev\TestDiffLib::readPatch', $output['absents'][0]['methode']);
		$this->assertEquals('0 argument(s) passé(s), 1 obligatoire(s)', $output['absents'][0]['cause']);
		$this->assertEquals(TRUE, $output['absents'][0]['refus'], 'un appel positionnel sur une ligne refuse');

	}

	public function testDeadQuote(): void {

		$output = $this->judge(<<<'CODE'
// \dev\NoSuchThingLib::run() est cité, \dev\TestDiffLib::readPatch() aussi.
$a = 1;
CODE);

		$this->assertEquals([], $output['absents']);
		$this->assertEquals(['dev\NoSuchThingLib (classe absente)'], $this->getNames($output['morts']), 'une citation en commentaire se juge à part, et seule celle qui ne se résout pas est morte');

	}

	public function testLines(): void {

		$output = $this->judge("\\dev\\NoSuchThingLib::run();\n\\dev\\NoSuchOtherLib::run();", [5]);

		$this->assertEquals(['dev\NoSuchOtherLib (classe absente)'], $this->getNames($output['absents']), 'seules les lignes nommées se jugent');

	}

	public function testExtensions(): void {

		$output = $this->judge('\dev\FakeExtensionClass::anything();', TRUE, ['classes' => ['dev\fakeextensionclass'], 'methodes' => []]);

		$this->assertEquals([], $output['absents'], 'une classe qu\'un autre PHP déclare ne se juge pas');

		$output = $this->judge('\dev\FakeExtensionClass::anything();');

		$this->assertEquals(['dev\FakeExtensionClass (classe absente)'], $this->getNames($output['absents']), 'run() repart des extensions qu\'il reçoit, sans garder celles du passage précédent');

	}

	public function testDynamic(): void {

		$output = $this->judge(<<<'CODE'
function guaranteed() {
	$class = \dev\TestDiffLib::class;
	$class::model();
}
function unresolved(string $class) {
	$class::readPatch('');
}
function checked() {
	$class = \dev\TestDiffLib::class;
	$class::readPatch('');
}
function named() {
	$class = \dev\TestDiffLib::class;
	$class::noSuchMethod();
}
CODE);

		$this->assertEquals(['garanti', 'non résolu', 'vérifié', 'nommé'], array_column($output['dynamiques'], 'statut'));
		$this->assertEquals(['dev\TestDiffLib::noSuchMethod (méthode absente, sur une classe que $class peut désigner)'], $this->getNames($output['absents']), 'seul un appel nommé est un absent');
		$this->assertEquals(TRUE, $output['absents'][0]['dynamique']);

	}

	/**
	 * Un appelant charge ce fichier par `require` avant de juger un arbre qui porte aussi le sien :
	 * une seconde classe déclarée ici serait chargée de nouveau par `loadSecondary()`.
	 */
	public function testConfiguration(): void {

		$method = new \ReflectionMethod(CallLib::class, 'isConfiguration');

		$this->assertEquals([
			'main/secret.c.php' => TRUE,
			'main/secret-example.c.php' => TRUE,
			'main/main/lib/Secret.l.php' => FALSE,
		], array_map(fn(string $path) => $method->invoke(NULL, $path), [
			'main/secret.c.php' => 'main/secret.c.php',
			'main/secret-example.c.php' => 'main/secret-example.c.php',
			'main/main/lib/Secret.l.php' => 'main/main/lib/Secret.l.php',
		]), 'aucun parcours ne lit la configuration de l\'installation, et seulement elle');

	}

	public function testSingleClass(): void {

		$classes = [];
		$tokens = token_get_all(file_get_contents(LIME_DIRECTORY.'/framework/dev/lib/Call.l.php'));

		foreach($tokens as $position => $token) {
			if(is_array($token) and in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], TRUE) and is_array($tokens[$position + 2] ?? NULL) and $tokens[$position + 2][0] === T_STRING) {
				$classes[] = $tokens[$position + 2][1];
			}
		}

		$this->assertEquals(['CallLib'], $classes, 'framework/dev/lib/Call.l.php ne déclare que CallLib');

	}

}
?>
