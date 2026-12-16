<?php
namespace main;

/**
 * Le témoin du dump de la base commune et de celui des structures : il porte le commit de l'installation qui a fait le
 * dump, et part dans l'archive envoyée au serveur de sauvegarde, pour que la restauration remette le code sur ce commit
 * avant de charger le dump. Le dump unique de la nuit écrit les deux au même instant (`BackupSplitTest`).
 *
 * En dev, le témoin et les archives s'impriment au lieu de s'écrire (`BackupLib::exec()`, `putManifest()`) : ce qui
 * s'éprouve est que l'archive emporte le fichier où le témoin s'écrit. L'écriture elle-même se joue dans un dossier
 * temporaire.
 *
 * Lancement : dev/test package=main file=BackupManifest
 */
class BackupManifestTest extends \Test {

	const DATETIME = '2026-11-26 03:17:00';

	private array $backupServer = [];

	public function setUp() {

		parent::setUp();

		$this->backupServer = MainSetting::$backupServer;
		MainSetting::$backupServer = ['user' => 'compte', 'hostname' => 'serveur', 'directory' => '/srv/otf-backup/'];

		$this->setClock(self::DATETIME);

	}

	public function tearDown() {

		MainSetting::$backupServer = $this->backupServer;

		parent::tearDown();

	}

	/**
	 * Le fichier que chaque ligne `manifest > <fichier>` imprimée annonce, et les lignes de tar.
	 */
	private function read(string $printed): array {

		$manifests = [];
		$archives = [];

		foreach(explode("\n", trim($printed)) as $line) {

			if(str_starts_with($line, 'manifest > ')) {
				$manifests[] = substr($line, strlen('manifest > '));
			} else if(str_starts_with($line, 'tar czf ')) {
				$archives[] = $line;
			}

		}

		return [$manifests, $archives];

	}

	public function testManifestCarriesTheHead(): void {

		$head = HeadLib::get();

		if($this->assertDecorPresent($head['head'] !== NULL, 'le dépôt de cette installation porte un commit lisible par HeadLib') === FALSE) {
			return;
		}

		$this->assertEquals(['head' => $head['head'], 'upstream' => $head['upstream'], 'dumpedAt' => self::DATETIME], BackupLib::getManifest($head, self::DATETIME));

	}

	public function testDatabaseArchiveCarriesTheManifest(): void {

		ob_start();
		$failures = BackupLib::dumpDatabase();
		[$manifests] = $this->read(ob_get_clean());

		$this->assertEquals([], $failures);
		$this->assertEquals([BackupLib::LOCAL_BACKUP_DIR.BackupLib::LOCAL_DATABASE_MANIFEST_FILE, BackupLib::LOCAL_BACKUP_DIR.BackupLib::LOCAL_STRUCTURES_DUMP_DIR.'backup/'.BackupLib::MANIFEST_FILE], $manifests, 'le dump unique écrit le témoin de la base commune à côté d\'elle, et celui des bases de structure dans leur dossier');

		ob_start();
		BackupLib::backupDatabase();
		[, $archives] = $this->read(ob_get_clean());

		if($this->assertEquals(1, count($archives), 'une archive de la base commune') === FALSE) {
			return;
		}

		// tar lit ses noms dans le dossier qui suit -C, jusqu'au renommage
		$this->assertTrue(str_contains($archives[0], ' -C '.BackupLib::LOCAL_BACKUP_DIR.' '.BackupLib::LOCAL_DATABASE_BACKUP_FILE.' '.BackupLib::LOCAL_DATABASE_MANIFEST_FILE.' && mv '), 'l\'archive emporte le dump et son témoin : '.$archives[0]);
		$this->assertTrue(str_starts_with($archives[0], 'tar czf '.BackupLib::LOCAL_BACKUP_DIR.BackupLib::LOCAL_DATABASE_BACKUP_FILE.'.tar.gz.tmp '), 'l\'archive s\'écrit sous un nom temporaire');

	}

	public function testStructuresArchiveCarriesTheManifest(): void {

		ob_start();
		$failures = BackupLib::archiveStructures();
		[$manifests, $archives] = $this->read(ob_get_clean());

		$this->assertEquals([], $failures);

		if($this->assertEquals(1, count($manifests), 'un témoin pour les dumps des structures') === FALSE or $this->assertEquals(1, count($archives), 'une archive des structures') === FALSE) {
			return;
		}

		$directory = BackupLib::LOCAL_BACKUP_DIR.BackupLib::LOCAL_STRUCTURES_DUMP_DIR.'backup/';

		$this->assertEquals($directory.BackupLib::MANIFEST_FILE, $manifests[0], 'le témoin s\'écrit dans le dossier des dumps');
		$this->assertTrue(str_contains($archives[0], '.tmp '.$directory.' && mv '), 'l\'archive emporte ce dossier entier, témoin compris : '.$archives[0]);

		ob_start();
		$failures = BackupLib::archiveStructures(TRUE);
		[$manifests, $archives] = $this->read(ob_get_clean());

		$this->assertEquals([], $failures);
		$this->assertEquals([], $manifests, 'après le dump unique, l\'archive garde le témoin qu\'il a écrit, au même instant que celui de la base commune');
		$this->assertEquals(1, count($archives), 'et emporte le dossier des dumps');

	}

	public function testManifestIsWrittenClosed(): void {

		$directory = sys_get_temp_dir().'/backup-manifest-'.getmypid();
		$file = $directory.'/'.BackupLib::MANIFEST_FILE;

		mkdir($directory, 0700);

		// Le reste d'un essai raté, lisible de tous : le témoin ne doit pas hériter de son mode
		file_put_contents($file.'.tmp', 'tronqué');
		chmod($file.'.tmp', 0644);

		$manifest = BackupLib::getManifest(['head' => str_repeat('a', 40), 'upstream' => str_repeat('b', 40)], self::DATETIME);

		BackupLib::writeManifest($file, $manifest);

		clearstatcache();

		$this->assertEquals(0600, fileperms($file) & 0777, 'le témoin nait fermé aux autres comptes, comme le dump');
		$this->assertEquals($manifest, json_decode(file_get_contents($file), TRUE), 'le témoin se relit entier');
		$this->assertFalse(file_exists($file.'.tmp'), 'le nom temporaire a été renommé');

		unlink($file);
		rmdir($directory);

	}

}
?>
