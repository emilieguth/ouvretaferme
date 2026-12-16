<?php
namespace main;

/**
 * Le dossier d'arrivée du serveur de sauvegarde, que le secret de la production nomme avec le compte et l'hôte
 * (`MainSetting::$backupServer['directory']`), entre dans chaque commande envoyée à ce serveur.
 *
 * Seules les commandes s'éprouvent : en dev, `BackupLib::exec()` les imprime au lieu de les lancer. Le réglage est
 * remis tel qu'il était à la fin de chaque méthode.
 *
 * Lancement : dev/test package=main file=BackupDirectory
 */
class BackupDirectoryTest extends \Test {

	const DIRECTORY = '/srv/otf-backup/';

	private array $backupServer = [];

	public function setUp() {

		parent::setUp();

		$this->backupServer = MainSetting::$backupServer;
		$this->setClock('2026-11-26 04:15:00');

	}

	public function tearDown() {

		MainSetting::$backupServer = $this->backupServer;

		parent::tearDown();

	}

	/**
	 * Ce que les étapes de la nuit envoient au serveur de sauvegarde, une commande par ligne imprimée, ou l'exception
	 * qui les a arrêtées.
	 */
	private function getSent(): array|\Exception {

		ob_start();

		try {

			BackupLib::backupDatabase();
			BackupLib::backupStorage();
			BackupLib::backupStructures();
			BackupLib::getFreeSpace();
			BackupLib::checkDiskSpace();
			BackupLib::checkPreviousBackups();
			BackupLib::cleanDatabase();
			BackupLib::cleanStorage();

		} catch(\Exception $e) {
			ob_end_clean();
			return $e;
		}

		$lines = explode("\n", trim(ob_get_clean()));

		return array_values(array_filter($lines, fn(string $line) => str_contains($line, 'compte@serveur')));

	}

	public function testEveryCommandTakesTheDirectory(): void {

		MainSetting::$backupServer = ['user' => 'compte', 'hostname' => 'serveur', 'directory' => self::DIRECTORY];

		$sent = $this->getSent();

		if($this->assertTrue(is_array($sent), 'les étapes de la nuit s\'impriment en dev') === FALSE) {
			return;
		}

		// backupDatabase, backupStorage, backupStructures, getFreeSpace, checkDiskSpace, checkPreviousBackups, et le ls de chacun des deux nettoyages
		$this->assertEquals(8, count($sent), 'une commande envoyée par étape : '.implode(' · ', $sent));

		$outside = array_values(array_filter($sent, fn(string $line) => str_contains($line, self::DIRECTORY) === FALSE or str_contains($line, BackupLib::SERVER_BACKUP_DIR)));
		$this->assertEquals([], $outside, 'chaque commande envoyée nomme le dossier du réglage, et lui seul');

	}

	public function testAMissingDirectoryIsTheDefault(): void {

		// La forme du secret de la production avant le dossier : le tableau entier, sans lui
		MainSetting::$backupServer = ['user' => 'compte', 'hostname' => 'serveur'];

		$this->assertEquals(BackupLib::SERVER_BACKUP_DIR, BackupLib::getServerDirectory());

		$sent = $this->getSent();

		if($this->assertTrue(is_array($sent), 'un secret sans dossier ne lève pas') === FALSE) {
			return;
		}

		$outside = array_values(array_filter($sent, fn(string $line) => str_contains($line, BackupLib::SERVER_BACKUP_DIR) === FALSE));
		$this->assertEquals([], $outside, 'chaque commande envoyée nomme le dossier par défaut');

	}

	public function testTheDefaultIsDeclared(): void {

		$properties = new \ReflectionClass(MainSetting::class)->getDefaultProperties();

		$this->assertEquals(BackupLib::SERVER_BACKUP_DIR, $properties['backupServer']['directory'], 'MainSetting::$backupServer porte le dossier par défaut');

	}

	public function testUnsafeDirectoriesAreRefused(): void {

		$refused = [
			'srv/otf-backup/' => 'un chemin relatif',
			'/srv/otf-backup' => 'sans la barre finale, que les commandes ne rajoutent pas',
			'/srv/otf backup/' => 'une espace, qui couperait la commande en deux',
			'/srv/../etc/' => 'un ..',
			'/srv/otf-backup/;id/' => 'un point-virgule, qui enchainerait une commande',
			'/srv/$(id)/' => 'une substitution de commande',
			"/srv/otf-backup/\n" => 'un saut de ligne',
			'/srv/Otf-backup/' => 'une majuscule',
			'/' => 'la racine',
			'//' => 'un nom vide',
		];

		foreach($refused as $directory => $reason) {

			try {
				BackupLib::checkServerDirectory($directory);
				$this->assertFail('dossier accepté malgré '.$reason.' : '.$directory);
			} catch(\Exception $e) {
				$this->assertTrue(str_contains($e->getMessage(), 'backupServer directory'), 'refusé, '.$reason);
			}

		}

		foreach([self::DIRECTORY, BackupLib::SERVER_BACKUP_DIR] as $directory) {
			$this->assertEquals($directory, BackupLib::checkServerDirectory($directory));
		}

	}

	public function testAnUnsafeSettingSendsNothing(): void {

		MainSetting::$backupServer = ['user' => 'compte', 'hostname' => 'serveur', 'directory' => '/srv/otf-backup/ ; id ; /'];

		ob_start();

		try {
			BackupLib::backupStructures();
			$this->assertFail('un dossier refusé ne laisse rien partir');
		} catch(\Exception) {
			$this->assertPass();
		}

		$this->assertEquals('', ob_get_clean(), 'aucune commande n\'est imprimée avant le refus');

	}

}
?>
