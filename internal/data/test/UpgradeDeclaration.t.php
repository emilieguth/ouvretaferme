<?php
namespace data;

/**
 * `UpgradeDeclarationLib` lit dans le source d'un script les constantes que `data/upgrade` lit en PHP, et
 * refuse toute forme que les deux lectures ne liraient pas pareil.
 *
 * Lancement : dev/test package=data file=UpgradeDeclaration
 */
class UpgradeDeclarationTest extends \Test {

	public function testReadsLiteralConstants(): void {

		$this->assertEquals(['IRREVERSIBLE' => NULL, 'NOT_BEFORE' => NULL, 'SERVERS' => NULL], UpgradeDeclarationLib::read($this->getScript('')), 'sans déclaration, les défauts de UpgradeLib');

		$this->assertEquals(
			['IRREVERSIBLE' => 'La colonne d\'origine part avec ses valeurs \\ toutes.', 'NOT_BEFORE' => '2026-11-10 06:00', 'SERVERS' => NULL],
			UpgradeDeclarationLib::read($this->getScript('const IRREVERSIBLE = \'La colonne d\\\'origine part avec ses valeurs \\\\ toutes.\'; const NOT_BEFORE = \'2026-11-10 06:00\';')),
			'apostrophe et barre échappées comme PHP les lit'
		);

		$this->assertEquals(['IRREVERSIBLE' => NULL, 'NOT_BEFORE' => NULL, 'SERVERS' => NULL], UpgradeDeclarationLib::read($this->getScript('public const IRREVERSIBLE = null; // const NOT_BEFORE = \'x\';')), 'NULL en minuscules, une constante en commentaire ne compte pas');

		$this->assertEquals(['IRREVERSIBLE' => NULL, 'NOT_BEFORE' => NULL, 'SERVERS' => NULL], UpgradeDeclarationLib::read($this->getScript('const TABLE = \'a\'.\'b\';')), 'une autre constante n\'est pas lue');

		$this->assertEquals(['IRREVERSIBLE' => 'x', 'NOT_BEFORE' => '2026-11-10 06:00', 'SERVERS' => NULL], UpgradeDeclarationLib::read($this->getScript('const string IRREVERSIBLE = \'x\'; public const ?string NOT_BEFORE = \'2026-11-10 06:00\';')), 'une constante typée se lit comme PHP la lit');

		// Telle qu'écrite : ses mots se lisent par `UpgradeLib::readServers()`, que cette classe n'appelle pas
		$this->assertEquals('production, bac à sable', UpgradeDeclarationLib::read($this->getScript('const SERVERS = \'production, bac à sable\';'))['SERVERS']);
		$this->assertEquals('ailleurs', UpgradeDeclarationLib::read($this->getScript('const SERVERS = \'ailleurs\';'))['SERVERS']);

	}

	public function testMatchesWhatPhpReads(): void {

		$source = $this->getScript('const string IRREVERSIBLE = \'Tout part \\\\ d\\\'un coup.\'; const NOT_BEFORE = \'2026-11-10 06:00\'; const SERVERS = \'production, démo\';');
		$file = tempnam(sys_get_temp_dir(), 'declaration-');
		file_put_contents($file, $source);

		try {
			$script = require $file;
		} finally {
			unlink($file);
		}

		$this->assertEquals(
			['IRREVERSIBLE' => $script->getIrreversible(), 'NOT_BEFORE' => $script->getNotBefore(), 'SERVERS' => implode(', ', $script->getServers())],
			UpgradeDeclarationLib::read($source),
			'la lecture du source et celle de PHP disent la même chose'
		);

	}

	public function testRefusesWhatIsNotLiteral(): void {

		foreach([
			'const IRREVERSIBLE = \'a\'.\'b\';' => 'IRREVERSIBLE must be a literal value',
			'const IRREVERSIBLE = self::TEXT;' => 'IRREVERSIBLE must be a literal value',
			'const IRREVERSIBLE = "La colonne $x";' => 'IRREVERSIBLE must be a literal value',
			'const IRREVERSIBLE = "La colonne part";' => 'IRREVERSIBLE must be NULL or a string between single quotes',
			'const IRREVERSIBLE = TRUE;' => 'IRREVERSIBLE must be NULL or a string between single quotes',
			'const IRREVERSIBLE = \'\';' => 'IRREVERSIBLE must not be empty, NULL says there is nothing',
			'const NOT_BEFORE = \'2026-11-10\';' => 'NOT_BEFORE must be written YYYY-MM-DD HH:MM',
			'const NOT_BEFORE = 12;' => 'NOT_BEFORE must be NULL or a string between single quotes',
			'const AUTRE = \'y\', IRREVERSIBLE = \'x\';' => 'IRREVERSIBLE must be declared alone',
			'const SERVERS = \'\';' => 'SERVERS must not be empty, NULL says there is nothing',
			'const SERVERS = [\'production\'];' => 'SERVERS must be a literal value',
			'const string NOT_BEFORE = \'2026-11-10 06:00\', AUTRE = \'y\';' => 'NOT_BEFORE must be declared alone',
		] as $constants => $message) {

			try {
				UpgradeDeclarationLib::read($this->getScript($constants));
				$this->assertFail($constants.' doit être refusé');
			} catch(\Exception $e) {
				$this->assertException($e, $message);
			}

		}

	}

	public function testRefusesAConstantOutsideTheClass(): void {

		try {
			UpgradeDeclarationLib::read('<?php'."\n".'const IRREVERSIBLE = \'x\';'."\n".'return new class extends \data\UpgradeLib {};'."\n");
			$this->assertFail('une constante hors de la classe doit être refusée');
		} catch(\Exception $e) {
			$this->assertException($e, 'IRREVERSIBLE must be declared in the class of the script');
		}

	}

	private function getScript(string $constants): string {
		return '<?php'."\n".'return new class extends \data\UpgradeLib {'."\n\t".$constants."\n".'	public function check(): bool { return TRUE; }'."\n".'	public function run(): void {}'."\n".'};'."\n";
	}

}
?>
