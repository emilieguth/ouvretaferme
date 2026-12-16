<?php
namespace dev;

/**
 * Lancement : dev/test package=dev file=Try
 *
 * `testRun()` joue dev/try dans une copie jetable du dépôt, sur les seuls cas qui s'arrêtent avant la
 * passe de sentinelles : elle dure plusieurs minutes, et un test ne lance pas une passe de sentinelles.
 * Les étapes qui la précèdent se jugent une à une (`testSyntaxAndCalls()`).
 */
class TryTest extends \Test {

	public function testBase(): void {

		ob_start();
		$dash = TryLib::run('-x');
		$unknown = TryLib::run('no-such-reference-for-dev-try');
		$output = ob_get_clean();

		$this->assertEquals(2, $dash, 'une référence qui commence par - serait lue par git comme une option');
		$this->assertEquals(2, $unknown, 'une référence inconnue refuse avant toute étape');
		$this->assertTrue(str_contains($output, 'Amont : ') === FALSE, 'aucune étape ne commence : '.$output);

	}

	public function testTrustRepository(): void {

		$saved = getenv('GIT_CONFIG_COUNT');

		try {

			putenv('GIT_CONFIG_COUNT=2');
			$this->assertEquals(NULL, TryLib::trustRepository('/srv/depot'));
			$this->assertEquals(['3', 'safe.directory', '/srv/depot'], [getenv('GIT_CONFIG_COUNT'), getenv('GIT_CONFIG_KEY_2'), getenv('GIT_CONFIG_VALUE_2')], 'les entrées déjà posées restent, la nouvelle vient à leur suite');

			putenv('GIT_CONFIG_COUNT=abc');
			$this->assertEquals('GIT_CONFIG_COUNT=\'abc\' n\'est pas un nombre', TryLib::trustRepository('/srv/depot'));

		} finally {

			putenv('GIT_CONFIG_KEY_2');
			putenv('GIT_CONFIG_VALUE_2');
			putenv($saved === FALSE ? 'GIT_CONFIG_COUNT' : 'GIT_CONFIG_COUNT='.$saved);

		}

	}

	public function testDeclaredClasses(): void {

		$this->assertEquals(['Lot', 'Shape', 'Kind'], TryLib::getDeclaredClasses(<<<'CODE'
<?php
abstract class Base {}
final class Lot extends Base {}
interface Shape {}
enum Kind: string {}
$name = Lot::class;
$anonymous = new class {};
CODE), 'une classe abstraite, Foo::class et une classe anonyme ne se cherchent pas dans les tests');

	}

	/**
	 * S6 : le retrait d'un dossier de copies ne suit aucun lien.
	 */
	public function testRemoveKeepsLinkTargets(): void {

		$witness = sys_get_temp_dir().'/otf-try-witness-'.bin2hex(random_bytes(4));
		mkdir($witness);
		file_put_contents($witness.'/kept', 'x');

		$directory = TestCloneLib::getFile('s6');
		mkdir($directory.'/sub', 0700, TRUE);
		symlink($witness, $directory.'/sub/link');
		symlink($witness.'/kept', $directory.'/file-link');

		TestCloneLib::remove($directory);
		TestCloneLib::remove($witness);

		$this->assertFalse(file_exists($directory), 'le dossier se retire');
		$this->assertTrue(is_file($witness.'/kept'), 'le dossier et le fichier pointés par les liens restent');
		$this->assertTrue(is_dir($witness), 'un chemin hors du préfixe est laissé');

		unlink($witness.'/kept');
		rmdir($witness);

	}

	/**
	 * S7 : le balayage ne retire que les vrais dossiers des processus morts, à soi, en 0700.
	 */
	public function testSweep(): void {

		$root = realpath(sys_get_temp_dir());
		$dead = 4194999;

		$this->assertFalse(is_dir('/proc/'.$dead), 'le pid choisi pour un processus mort ne doit pas exister');

		$paths = [
			'dead' => $root.'/'.TestCloneLib::PREFIX.$dead.'-aa01',
			'open' => $root.'/'.TestCloneLib::PREFIX.$dead.'-aa02',
			'alive' => $root.'/'.TestCloneLib::PREFIX.posix_getppid().'-aa03',
			'link' => $root.'/'.TestCloneLib::PREFIX.$dead.'-aa04',
		];

		$witness = $root.'/otf-try-witness-'.bin2hex(random_bytes(4));
		mkdir($witness);

		mkdir($paths['dead'], 0700);
		chmod($paths['dead'], 0700);
		mkdir($paths['open'], 0755);
		chmod($paths['open'], 0755);
		mkdir($paths['alive'], 0700);
		chmod($paths['alive'], 0700);
		symlink($witness, $paths['link']);

		TestCloneLib::sweep();

		$this->assertEquals(
			['dead' => FALSE, 'open' => TRUE, 'alive' => TRUE, 'link' => TRUE],
			array_map(fn(string $path) => (file_exists($path) or is_link($path)), $paths),
			'seul le dossier en 0700 d\'un pid mort part ; un dossier ouvert, un pid vivant et un lien restent'
		);

		$this->assertTrue(is_dir($witness), 'la cible du lien reste');

		rmdir($paths['open']);
		rmdir($paths['alive']);
		unlink($paths['link']);
		rmdir($witness);

	}

	public function testExchangeFile(): void {

		$file = TestCloneLib::getFile('exchange.json');
		$link = TestCloneLib::getFile('exchange-link.json');
		symlink('/etc/hostname', $link);

		$this->assertEquals(
			[TRUE, FALSE, FALSE, FALSE],
			[TestCloneLib::isExchangeFile($file), TestCloneLib::isExchangeFile($link), TestCloneLib::isExchangeFile('/etc/hostname'), TestCloneLib::isExchangeFile(dirname($file).'/../'.basename(dirname($file)).'/exchange.json')],
			'seul un fichier du dossier du processus, qui n\'est pas un lien, s\'échange'
		);

		unlink($link);

	}

	public function testSyntaxAndCalls(): void {

		$directory = TestCloneLib::getFile('steps');
		mkdir($directory, 0700);

		file_put_contents($directory.'/TrySyntax.l.php', "<?php\nnamespace reference;\n\nclass TrySyntaxLib {\n\tpublic static function run( {\n}\n?>\n");
		file_put_contents($directory.'/TryFine.l.php', "<?php\nnamespace reference;\n\nclass TryFineLib {\n}\n?>\n");
		file_put_contents($directory.'/TryCall.l.php', "<?php\nnamespace reference;\n\nclass TryCallLib {\n\n\tpublic static function run(): void {\n\t\t\\reference\\TryMissingLib::run();\n\t\t\\dev\\TryLib::getDeclaredClasses('');\n\t}\n\n}\n?>\n");

		ob_start();
		$syntax = TryLib::checkSyntax(['TrySyntax.l.php', 'TryFine.l.php', 'notes.md'], $directory);
		$calls = TryLib::checkCalls([$directory.'/TryCall.l.php' => [7, 8]]);
		$output = ob_get_clean();

		TestCloneLib::remove($directory);

		$this->assertEquals(1, count($syntax), 'seul le fichier mal écrit refuse : '.$output);
		$this->assertTrue(str_starts_with($syntax[0] ?? '', 'php -l : TrySyntax.l.php : '), $output);
		$this->assertEquals(['appels : '.$directory.'/TryCall.l.php:7 appelle reference\TryMissingLib (classe absente)'], $calls, 'la classe absente refuse, l\'appel juste passe : '.$output);

	}

	public function testRun(): void {

		$clone = TestCloneLib::create(TestUpstreamLib::resolve('HEAD') ?? '');

		if($this->assertDecorPresent($clone !== NULL, 'la copie de HEAD se fait') === FALSE) {
			return;
		}

		try {

			// La copie joue le cadriciel de cet arbre, non commité compris : dev/try n'est peut-être pas
			// encore dans HEAD. Commité dans la copie, il ne fait pas partie de ce qui s'essaie.
			$patch = TestCloneLib::getFile('framework.patch');
			file_put_contents($patch, (string)SentinelLib::getGitOutput('diff', '--binary', '--no-renames', 'HEAD', '--', 'framework/'));

			if(filesize($patch) > 0) {
				$this->assertTrue(SentinelLib::getGitOutput('-C', $clone, 'apply', '--binary', $patch) !== NULL, 'le cadriciel de l\'arbre s\'applique sur la copie');
				SentinelLib::getGitOutput('-C', $clone, 'add', '--all');
				SentinelLib::getGitOutput('-C', $clone, '-c', 'user.name=dev-try', '-c', 'user.email=dev-try@localhost', 'commit', '--quiet', '--all', '--no-verify', '--message', 'cadriciel de l\'arbre');
			}

			[$code, $output] = $this->play($clone);
			$this->assertEquals([0, TryLib::GREEN], [$code, $this->getLast($output)], 'sans modification : '.$output);

			file_put_contents($clone.'/base/reference/lib/TryCall.l.php', "<?php\nnamespace reference;\n\nclass TryCallLib {\n}\n?>\n");

			[$code, $output] = $this->play($clone);
			$this->assertEquals(1, $code, 'un fichier neuf non suivi refuse d\'emblée : '.$output);
			$this->assertTrue(str_contains($output, '  base/reference/lib/TryCall.l.php'), 'le fichier non suivi est nommé : '.$output);

		} finally {
			TestCloneLib::remove($clone);
		}

	}

	/**
	 * @return array{0: int, 1: string}
	 */
	private function play(string $clone): array {
		return TryLib::execute([PHP_BINARY, $clone.'/framework/lime.php', '-e', LIME_ENV, 'dev/try', 'base=HEAD'], $clone);
	}

	private function getLast(string $output): string {

		$lines = explode("\n", trim($output));

		return end($lines);

	}

}
?>
