<?php
namespace media;

/**
 * Une base chargée d'une copie d'avant le 2026-12-08 porte encore des médias du type `association-document` :
 * `migration/2026-12-08-association-medias-retires.php` les retire avec leurs fichiers, quel que soit leur statut,
 * et `migration/2026-12-08-association-table-retiree.php`, qui le suit dans l'ordre des noms et refusait sur eux,
 * retire ensuite la valeur de l'énumération et la table.
 *
 * Ce qui s'y prouve :
 * 1. le script des médias se range avant celui de la table, dans l'ordre où `data/upgrade` les joue ;
 * 2. sur la base d'une copie d'avant le retrait, le script de la table refuse sans rien écrire, celui des médias
 *    retire les trois médias du type et leurs fichiers, sans toucher à un média d'un autre type, puis celui de la
 *    table se joue, et les deux se disent joués ;
 * 3. un hash d'une autre forme, d'où le chemin du fichier sortirait du dossier du type, arrête le script avant
 *    tout retrait.
 *
 * Décor : une base et un dossier de stockage créés pour le test et supprimés à la fin de chaque méthode, sans
 * transaction, `CREATE DATABASE` et `ALTER TABLE` la validant. La base porte la table `media` de la base commune,
 * avec la valeur du type ajoutée à son énumération, et la table `associationHistory`. La base commune y est
 * rattachée le temps de la méthode : la base de dev n'a plus la valeur, et elle ne s'y repose pas.
 *
 * Lancement : dev/test package=media file=AssociationDocumentRetired
 */
class AssociationDocumentRetiredTest extends \Test {

	// Hors des identifiants de la base de dev, comme ceux de data/test/SchemaRead.t.php
	const STRUCTURE_BASE = 99999105;

	const TYPE = 'association-document';

	const HASHES = [
		'active' => 'zzassodocactive0001f',
		'deleted' => 'zzassodocdeleted001f',
		'searching' => 'zzassodocsearch0001f',
	];

	const HASH_OTHER = 'zzassodocgallery001j';

	private string $base;
	private string $directory;
	private string $basePath;
	private array $packages;

	public function setUp(): void {

		$this->base = \structure\StructureSetting::getDatabaseName(new \structure\Structure(['id' => self::STRUCTURE_BASE]));
		$this->packages = \Database::getPackages();
		$this->basePath = \storage\StorageSetting::$basePath;

		$pdo = \structure\Structure::model()->pdo();
		$base = $pdo->api->field($this->base);
		$common = $pdo->api->field(Media::model()->getDatabase());

		$pdo->exec('DROP DATABASE IF EXISTS '.$base);
		$pdo->exec('CREATE DATABASE '.$base);
		$pdo->exec('CREATE TABLE '.$base.'.media LIKE '.$common.'.media');
		$pdo->exec('CREATE TABLE '.$base.'.associationHistory (id INT UNSIGNED NOT NULL AUTO_INCREMENT, document INT UNSIGNED NULL, PRIMARY KEY (id))');

		// La valeur s'ajoute en fin de liste, comme l'avait la base d'avant le retrait.
		$type = \data\SchemaLib::getColumnType($this->base, 'media', 'type');
		$pdo->exec('ALTER TABLE '.$base.'.media MODIFY COLUMN type '.substr($type, 0, -1).','.$pdo->quote(self::TYPE).') CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');

		$this->directory = sys_get_temp_dir().'/otf-association-document-'.getmypid();
		mkdir($this->directory.'/'.self::TYPE, 0700, TRUE);
		mkdir($this->directory.'/gallery', 0700, TRUE);

		// Hors de Media::model() : le type n'est plus déclaré par le module, qui le refuserait.
		foreach(self::HASHES as $status => $hash) {
			$pdo->exec('INSERT INTO '.$base.'.media (updatedAt, type, status, hash) VALUES (\'2026-12-01 00:00:00\', '.$pdo->quote(self::TYPE).', '.$pdo->quote($status).', '.$pdo->quote($hash).')');
			file_put_contents($this->directory.'/'.self::TYPE.'/'.$hash.'.pdf', 'reçu');
			file_put_contents($this->directory.'/'.self::TYPE.'/'.$hash.'.pdf.txt', 'fiche');
		}

		$pdo->exec('INSERT INTO '.$base.'.media (updatedAt, type, status, hash) VALUES (\'2026-12-01 00:00:00\', \'gallery\', \'active\', '.$pdo->quote(self::HASH_OTHER).')');
		file_put_contents($this->directory.'/gallery/'.self::HASH_OTHER.'.jpg', 'photo');

		\storage\StorageSetting::$basePath = $this->directory;

		\Database::setPackage('user', $this->base);
		\Database::addBase($this->base, \Database::getServerByBase(Media::model()->getDatabase()));
		\ModuleModel::resetDatabases();

	}

	public function tearDown(): void {

		\Database::setPackages($this->packages);
		\ModuleModel::resetDatabases();

		\storage\StorageSetting::$basePath = $this->basePath;

		$pdo = \structure\Structure::model()->pdo();
		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));

		foreach(['/'.self::TYPE, '/gallery'] as $subdirectory) {
			array_map(unlink(...), glob($this->directory.$subdirectory.'/*'));
			rmdir($this->directory.$subdirectory);
		}

		rmdir($this->directory);

	}

	public function testChainOnACopyBeforeTheRetirement(): void {

		$this->assertEquals([$this->base], new class extends \data\UpgradeLib {
			public function check(): bool { return TRUE; }
			public function run(): void {}
			public function read(): array { return $this->getBases(); }
		}->read(), 'la base du test tient lieu de base commune');

		$scripts = \data\UpgradeLib::getScripts([LIME_DIRECTORY.'/migration']);
		$names = array_keys($scripts);

		$medias = $scripts['2026-12-08-association-medias-retires'];
		$table = $scripts['2026-12-08-association-table-retiree'];

		$this->assertEquals(array_search('2026-12-08-association-medias-retires', $names, TRUE) + 1, array_search('2026-12-08-association-table-retiree', $names, TRUE), 'le script des médias se joue juste avant celui de la table');

		$this->assertFalse($medias->check(), 'trois médias du type restent à retirer');
		$this->assertFalse($table->check(), 'la valeur et la table restent à retirer');

		$refused = FALSE;

		try {
			$table->run();
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'sans le script des médias, le retrait de la table refuse');
		$this->assertTrue(\data\SchemaLib::hasTable($this->base, 'associationHistory'), 'et ne retire rien');

		ob_start();
		$medias->run();
		ob_end_clean();

		$this->assertTrue($medias->check(), 'le script des médias se dit joué');
		$this->assertEquals([self::HASH_OTHER], $this->getHashes(), 'seul le média d\'un autre type reste');
		$this->assertEquals([], glob($this->directory.'/'.self::TYPE.'/*'), 'les fichiers et les fiches du type ont quitté le stockage');
		$this->assertTrue(is_file($this->directory.'/gallery/'.self::HASH_OTHER.'.jpg'), 'le fichier de l\'autre type reste');

		ob_start();
		$medias->run();
		$table->run();
		ob_end_clean();

		$this->assertTrue($table->check(), 'le retrait de la table se joue ensuite');
		$this->assertFalse(\data\SchemaLib::hasTable($this->base, 'associationHistory'), 'la table est retirée');
		$this->assertFalse(str_contains(\data\SchemaLib::getColumnType($this->base, 'media', 'type'), '\''.self::TYPE.'\''), 'la valeur est retirée de l\'énumération');
		$this->assertTrue($medias->check(), 'sans la valeur, le script des médias se dit toujours joué');

	}

	public function testHashOfAnotherFormStopsEverything(): void {

		$pdo = \structure\Structure::model()->pdo();
		$pdo->exec('UPDATE '.$pdo->api->field($this->base).'.media SET hash = \'../../gallery/zzzzzf\' WHERE hash = '.$pdo->quote(self::HASHES['searching']));

		$scripts = \data\UpgradeLib::getScripts([LIME_DIRECTORY.'/migration']);

		$refused = FALSE;

		try {
			$scripts['2026-12-08-association-medias-retires']->run();
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le script refuse');
		$this->assertEquals(4, count($this->getHashes()), 'aucune ligne n\'est retirée');
		$this->assertEquals(6, count(glob($this->directory.'/'.self::TYPE.'/*')), 'aucun fichier du type n\'est retiré');

	}

	private function getHashes(): array {

		$pdo = \structure\Structure::model()->pdo();

		return $pdo->select('SELECT hash FROM '.$pdo->api->field($this->base).'.media ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);

	}

}
?>
