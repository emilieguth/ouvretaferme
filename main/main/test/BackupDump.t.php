<?php
namespace main;

/**
 * Les dumps nocturnes lisent le compte MySQL là où l'application le lit, et ne le montrent à
 * personne.
 *
 * Trois lignes de la crontab de production passaient le mot de passe en argument de mysqldump : il
 * se lisait dans la liste des processus pendant chaque dump, et cron le recopiait chaque nuit dans le
 * journal du système. mysqldump le reçoit désormais dans un fichier d'options qui n'existe que sur
 * un descripteur.
 *
 * Le lancement se joue pour de vrai, avec un mysqldump de substitution en tête du PATH, qui écrit
 * ses arguments, son environnement et ce qu'il lit sur le descripteur : ce qui s'éprouve est ce que
 * le processus reçoit, que la lecture de la commande ne prouve pas. La forme du fichier d'options
 * se fait relire par `my_print_defaults`, l'outil de MySQL qui le lit comme mysqldump, et un dump
 * réel de la base de dev, sans ses données, prouve la chaîne entière. Les mots de passe éprouvés
 * sont factices, celui de la dev n'est jamais lu par le test.
 *
 * Lancement : dev/test package=main file=BackupDump
 */
class BackupDumpTest extends \Test {

	const PASSWORD = 'f4ux # "mot" \\de\\ p4sse';
	const SERVER = ['login' => 'sauvegarde', 'password' => self::PASSWORD, 'host' => 'localhost', 'port' => 3306];

	private string $directory;
	private string $path;

	public function setUp(): void {

		// Un nom tiré au sort : ce répertoire passe en tête du PATH, personne ne doit pouvoir l'avoir garni.
		$this->directory = sys_get_temp_dir().'/backup-dump-'.bin2hex(random_bytes(8));
		$this->path = getenv('PATH');

		mkdir($this->directory, 0700);

	}

	public function tearDown(): void {

		putenv('PATH='.$this->path);

		foreach(glob($this->directory.'/*') as $file) {
			unlink($file);
		}

		rmdir($this->directory);

	}

	/**
	 * Lance `runDump()` sur un mysqldump de substitution qui sort en `$code`, et rend le code reçu,
	 * les arguments, l'environnement et le fichier d'options que le processus a vus, puis le dump.
	 */
	private function runSubstitute(int $code): array {

		file_put_contents(
			$this->directory.'/mysqldump',
			"#!/bin/sh\nprintf '%s\\n' \"\$@\" > ".$this->directory."/arguments\nenv > ".$this->directory."/environment\ncat /dev/fd/3 > ".$this->directory."/defaults\necho dump\necho erreur >&2\nexit ".$code."\n"
		);
		chmod($this->directory.'/mysqldump', 0755);

		putenv('PATH='.$this->directory.':/usr/bin:/bin');

		$result = BackupLib::runDump(BackupLib::getDumpCommand('structure_7', ['--single-transaction']), BackupLib::getDumpDefaults(self::SERVER), $this->directory.'/dump.sql');

		return [
			$result,
			file_get_contents($this->directory.'/arguments'),
			file_get_contents($this->directory.'/environment'),
			file_get_contents($this->directory.'/defaults'),
			file_get_contents($this->directory.'/dump.sql'),
		];

	}

	/**
	 * Le client MySQL manque à un poste dont PHP tourne dans un conteneur sans lui.
	 */
	private function hasBinary(string $binary): bool {

		foreach(explode(':', $this->path) as $directory) {

			if(is_executable($directory.'/'.$binary)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public function testCommandNamesNoAccount(): void {

		$this->assertEquals(
			['mysqldump', '--defaults-extra-file=/dev/fd/3', '--single-transaction', 'structure_7'],
			BackupLib::getDumpCommand('structure_7', ['--single-transaction']),
			'le fichier d\'options en premier argument, comme mysqldump l\'exige, puis les options et la base, sans compte ni mot de passe'
		);

	}

	public function testProcessReceivesPasswordOnDescriptorOnly(): void {

		[$code, $arguments, $environment, $defaults, $dump] = $this->runSubstitute(0);

		$this->assertEquals(0, $code, 'le code de sortie de mysqldump remonte');
		$this->assertEquals("--defaults-extra-file=/dev/fd/3\n--single-transaction\nstructure_7\n", $arguments, 'les arguments du processus');
		$this->assertFalse(str_contains($arguments, 'p4sse'), 'aucun argument ne porte le mot de passe');
		$this->assertFalse(str_contains($environment, 'p4sse'), 'l\'environnement ne porte pas le mot de passe');
		$this->assertFalse(str_contains($environment, 'HOME='), 'l\'environnement ne porte pas HOME, qui ferait lire le fichier d\'options d\'un compte');
		$this->assertEquals(BackupLib::getDumpDefaults(self::SERVER), $defaults, 'le fichier d\'options arrive entier sur le descripteur 3');
		$this->assertEquals("dump\n", $dump, 'la sortie de mysqldump est le fichier du dump, sans sa sortie d\'erreur');
		$this->assertEquals(0600, fileperms($this->directory.'/dump.sql') & 0777, 'le dump n\'est lisible que de son compte');

	}

	public function testPreviousDumpIsReplacedNotRewritten(): void {

		$file = $this->directory.'/dump.sql';

		file_put_contents($this->directory.'/target', 'cible');
		symlink($this->directory.'/target', $file);

		$this->runSubstitute(0);

		$this->assertFalse(is_link($file), 'un lien posé au nom du dump est retiré, pas suivi');
		$this->assertEquals('cible', file_get_contents($this->directory.'/target'), 'et sa cible n\'est pas écrite');

		$reader = fopen($file, 'r');

		$this->runSubstitute(0);

		$this->assertEquals("dump\n", stream_get_contents($reader), 'un lecteur du dump de la veille garde celui de la veille');
		$this->assertTrue(fstat($reader)['ino'] !== stat($file)['ino'], 'le dump suivant est un fichier neuf');

		fclose($reader);

	}

	public function testFailureCodeIsReturned(): void {

		[$code] = $this->runSubstitute(2);

		$this->assertEquals(2, $code, 'l\'échec de mysqldump remonte avec son code');

	}

	/**
	 * `my_print_defaults` rend chaque option telle que mysqldump la reçoit, une par ligne.
	 */
	public function testDefaultsAreReadBackByMysql(): void {

		if($this->assertDecorPresent($this->hasBinary('my_print_defaults'), 'my_print_defaults, livré avec le client MySQL, est installé là où PHP tourne') === FALSE) {
			return;
		}

		$process = proc_open(
			['my_print_defaults', '--defaults-file=/dev/fd/3', '--show', 'client'],
			[0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w'], 3 => ['pipe', 'r']],
			$pipes
		);

		fwrite($pipes[3], BackupLib::getDumpDefaults(self::SERVER));
		fclose($pipes[3]);

		$output = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		proc_close($process);

		$this->assertEquals(
			"--user=sauvegarde\n--password=".self::PASSWORD."\n--host=localhost\n",
			$output,
			'un mot de passe à dièse, guillemets, barres obliques inverses et espaces est relu tel quel, et le port n\'est pas transmis'
		);

	}

	public function testLineBreakIsRefused(): void {

		foreach(["\n", "\r"] as $break) {

			$message = NULL;

			try {
				BackupLib::getDumpDefaults(['password' => 'f4ux'.$break.'result-file=/tmp/ecrit'] + self::SERVER);
			} catch(\Exception $e) {
				$message = $e->getMessage();
			}

			$this->assertTrue($message !== NULL, 'une valeur à saut de ligne, qui ouvrirait une seconde ligne d\'options, est refusée');
			$this->assertFalse(str_contains((string)$message, 'f4ux'), 'et le refus ne recopie pas la valeur');

		}

	}

	public function testRealDumpAuthenticates(): void {

		if($this->assertDecorPresent($this->hasBinary('mysqldump'), 'mysqldump est installé là où PHP tourne') === FALSE) {
			return;
		}

		$file = $this->directory.'/real.sql';

		$code = BackupLib::dump(\user\User::model()->getDatabase(), $file, ['--no-data', '--single-transaction']);

		$this->assertEquals(0, $code, 'mysqldump ouvre la base commune de dev avec le compte que l\'application emploie');
		$this->assertTrue(str_contains(file_get_contents($file), 'CREATE TABLE `user`'), 'et rend la structure de ses tables');

	}

	public function testNightlyDumpWritesNothingOutsideProduction(): void {

		$file = $this->directory.'/nightly.sql';

		ob_start();
		$code = BackupLib::dumpNightly('structure_7', $file);
		$output = ob_get_clean();

		$this->assertEquals(0, $code, 'hors production, le dump compte pour réussi');
		$this->assertFalse(is_file($file), 'et n\'écrit aucun fichier');
		$this->assertEquals('mysqldump --defaults-extra-file=/dev/fd/3 --single-transaction structure_7 > '.$file."\n", $output, 'la commande s\'imprime');

	}

	public function testCrontabCarriesNoAccount(): void {

		foreach(['prod', 'dev'] as $environment) {

			$crontab = file_get_contents(LIME_DIRECTORY.'/main/main/conf/crontab/'.$environment);

			$this->assertEquals(0, preg_match('~mysqldump|password=|username=~', $crontab), 'la crontab '.$environment.' ne nomme ni mysqldump, ni compte, ni mot de passe');

			foreach(['main/cron/backup:database', 'company/cron/backup'] as $action) {
				$this->assertEquals(1, preg_match_all('~ '.preg_quote($action, '~').'$~m', $crontab), 'la crontab '.$environment.' lance '.$action.' une fois, sans argument');
			}

		}

	}

}
?>
