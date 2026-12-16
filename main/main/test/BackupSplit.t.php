<?php
namespace main;

/**
 * Le dump unique de la nuit (`BackupLib::dumpDatabase()`, décidé le 2026-11-26) prend la base commune et toutes les
 * bases de structure en un seul instantané, puis se découpe en un fichier par base, chacun de la forme d'un dump de
 * cette seule base : les archives, leurs enveloppes et la restauration n'en voient rien.
 *
 * Hors production, les dumps s'impriment au lieu de tourner : le découpage se joue donc sur un flux fourni. Le flux
 * écrit ici recopie la sortie de `mysqldump --databases` 8.4 relevée sur la dev le 2026-11-26, vues comprises, que
 * mysqldump écrit après toutes les tables sous un second `USE` de chaque base. Un dump réel de la dev, sans données,
 * se découpe ensuite et se compare au dump de chaque base seule. Le lancement se joue avec un mysqldump de
 * substitution, comme dans `BackupDumpTest`, et la réservation qui départage 3 h 17 et 4 h sur le Redis de la dev, à
 * une date qu'aucune nuit de la dev n'atteint.
 *
 * Lancement : dev/test package=main file=BackupSplit
 */
class BackupSplitTest extends \Test {

	const BASES = ['ouvretaferme', 'structure_7', 'structure_22'];

	const DUMPED_AT = '2031-02-03 03:17:00';

	private string $directory;
	private string $path;
	private array $keys;

	public function setUp() {

		parent::setUp();

		// Un nom tiré au sort : ce répertoire passe en tête du PATH, personne ne doit pouvoir l'avoir garni.
		$this->directory = sys_get_temp_dir().'/backup-split-'.bin2hex(random_bytes(8)).'/';
		$this->path = getenv('PATH');

		mkdir($this->directory, 0700);

		$this->setClock(self::DUMPED_AT);

		$this->keys = [BackupLib::getTogetherKey('2031-02-02'), BackupLib::getTogetherKey('2031-02-03'), BackupLib::getTogetherKey('2031-02-04')];
		foreach($this->keys as $key) {
			\Cache::redis()->delete($key);
		}

	}

	public function tearDown() {

		foreach($this->keys as $key) {
			\Cache::redis()->delete($key);
		}

		putenv('PATH='.$this->path);

		foreach(glob($this->directory.'*') as $file) {
			unlink($file);
		}

		rmdir($this->directory);

		parent::tearDown();

	}

	/**
	 * Avec gtid_mode=ON, mysqldump coupe le journal binaire de sa session après l'en-tête et le rétablit en tête du
	 * pied. La forme est déduite de mysqldump 8.4 : la dev tourne sans GTID.
	 */
	private function getHeader(string $base, bool $isGtid = FALSE): string {

		return "-- MySQL dump 10.13  Distrib 8.4.13, for Linux (x86_64)\n".
			"--\n".
			"-- Host: localhost    Database: ".$base."\n".
			"-- ------------------------------------------------------\n".
			"-- Server version\t8.4.13-0ubuntu0.26.04.2\n".
			"\n".
			"/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n".
			"/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n".
			"/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n".
			"/*!50503 SET NAMES utf8mb4 */;\n".
			"/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;\n".
			"/*!40103 SET TIME_ZONE='+00:00' */;\n".
			"/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;\n".
			"/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;\n".
			"/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n".
			"/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;\n".
			($isGtid ? "SET @MYSQLDUMP_TEMP_LOG_BIN = @@SESSION.SQL_LOG_BIN;\n".
				"SET @@SESSION.SQL_LOG_BIN= 0;\n".
				"\n--\n-- GTID state at the beginning of the backup \n--\n\n".
				"SET @@GLOBAL.GTID_PURGED=/*!80000 '+'*/ '3e11fa47-71ca-11e1-9e33-c80aa9429562:1-5417';\n" : "");

	}

	private function getFooter(bool $isGtid = FALSE): string {

		return ($isGtid ? "SET @@SESSION.SQL_LOG_BIN = @MYSQLDUMP_TEMP_LOG_BIN;\n" : "").
			"/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;\n".
			"\n".
			"/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n".
			"/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;\n".
			"/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;\n".
			"/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n".
			"/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;\n".
			"/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n".
			"/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n".
			"\n".
			"-- Dump completed on 2031-02-03  3:41:12\n";

	}

	/**
	 * L'ouverture d'une base, la première fois avec sa création, la seconde, pour ses vues, sans elle.
	 */
	private function getOpening(string $base, bool $isFirst): string {

		return "\n--\n-- Current Database: `".$base."`\n--\n\n".
			($isFirst ? "CREATE DATABASE /*!32312 IF NOT EXISTS*/ `".$base."` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;\n\n" : "").
			"USE `".$base."`;\n";

	}

	private function getTable(string $table, string $rows): string {

		return "\n--\n-- Table structure for table `".$table."`\n--\n\n".
			"DROP TABLE IF EXISTS `".$table."`;\n".
			"/*!40101 SET @saved_cs_client     = @@character_set_client */;\n".
			"/*!50503 SET character_set_client = utf8mb4 */;\n".
			"CREATE TABLE `".$table."` (\n".
			"  `id` int NOT NULL AUTO_INCREMENT,\n".
			"  `name` varchar(50) DEFAULT NULL,\n".
			"  PRIMARY KEY (`id`)\n".
			") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;\n".
			"/*!40101 SET character_set_client = @saved_cs_client */;\n".
			"\n--\n-- Dumping data for table `".$table."`\n--\n\n".
			"LOCK TABLES `".$table."` WRITE;\n".
			"/*!40000 ALTER TABLE `".$table."` DISABLE KEYS */;\n".
			"INSERT INTO `".$table."` VALUES ".$rows.";\n".
			"/*!40000 ALTER TABLE `".$table."` ENABLE KEYS */;\n".
			"UNLOCK TABLES;\n";

	}

	private function getTemporaryView(): string {

		return "\n--\n-- Temporary view structure for view `userView`\n--\n\n".
			"DROP TABLE IF EXISTS `userView`;\n".
			"/*!50001 DROP VIEW IF EXISTS `userView`*/;\n".
			"SET @saved_cs_client     = @@character_set_client;\n".
			"/*!50503 SET character_set_client = utf8mb4 */;\n".
			"/*!50001 CREATE VIEW `userView` AS SELECT \n 1 AS `id`*/;\n".
			"SET character_set_client = @saved_cs_client;\n";

	}

	private function getFinalView(): string {

		return "\n--\n-- Final view structure for view `userView`\n--\n\n".
			"/*!50001 DROP VIEW IF EXISTS `userView`*/;\n".
			"/*!50001 SET @saved_cs_client          = @@character_set_client */;\n".
			"/*!50001 SET character_set_client      = utf8mb4 */;\n".
			"/*!50001 CREATE ALGORITHM=UNDEFINED */\n".
			"/*!50013 DEFINER=`otf`@`localhost` SQL SECURITY DEFINER */\n".
			"/*!50001 VIEW `userView` AS select `user`.`id` AS `id` from `user` */;\n".
			"/*!50001 SET character_set_client      = @saved_cs_client */;\n";

	}

	/**
	 * Ce que chaque base porte entre son ouverture et le pied : une donnée qui ressemble à une ligne de structure, et
	 * une ligne vide en fin de valeur, ne doivent rien changer au découpage.
	 */
	private function getBodies(): array {

		return [
			'ouvretaferme' => [$this->getTable('user', "(1,'-- Current Database: `structure_50`'),(2,'Anatole')").$this->getTemporaryView(), $this->getFinalView()],
			'structure_7' => [$this->getTable('sale', "(1,'USE `ouvretaferme`;'),(2,'a\\n\\n--')"), ''],
			'structure_22' => [$this->getTable('sale', "(1,'Croc'),(2,'Pomme')"), ''],
		];

	}

	/**
	 * Le flux de `mysqldump --databases`, et le dump de chaque base seule, tel que mysqldump l'écrit.
	 */
	private function getStream(bool $isGtid = FALSE): array {

		$stream = $this->getHeader(self::BASES[0], $isGtid);
		$expected = [];

		foreach($this->getBodies() as $base => [$tables]) {
			$stream .= $this->getOpening($base, TRUE).$tables;
		}

		foreach($this->getBodies() as $base => [$tables, $views]) {
			$stream .= $this->getOpening($base, FALSE).$views;
			$expected[$base] = $this->getHeader($base, $isGtid).$tables.$views.$this->getFooter($isGtid);
		}

		return [$stream.$this->getFooter($isGtid), $expected];

	}

	private function split(string $stream, array $bases = self::BASES): ?string {

		$input = fopen('php://memory', 'w+');
		fwrite($input, $stream);
		rewind($input);

		try {
			BackupLib::splitDump($input, $this->directory, $bases);
			return NULL;
		} catch(\Exception $e) {
			return $e->getMessage();
		} finally {
			fclose($input);
		}

	}

	private function getWritten(): array {

		return array_map(basename(...), glob($this->directory.'*.sql'));

	}

	public function testEachDatabaseIsWrittenAsADumpOfItsOwn(): void {

		[$stream, $expected] = $this->getStream();

		$this->assertEquals(NULL, $this->split($stream));

		foreach($expected as $base => $content) {

			$file = $this->directory.$base.'.sql';

			$this->assertEquals($content, file_get_contents($file), $base.' : l\'en-tête qui nomme la base, ses tables, ses vues, le pied, sans les lignes qui ouvrent la base');
			$this->assertEquals(0600, fileperms($file) & 0777, $base.' : le dump n\'est lisible que de son compte');

		}

		$this->assertEquals(['ouvretaferme.sql', 'structure_22.sql', 'structure_7.sql'], $this->getWritten(), 'un fichier par base, et rien d\'autre');

	}

	public function testGtidFooterGoesToEachDatabase(): void {

		[$stream, $expected] = $this->getStream(TRUE);

		$this->assertEquals(NULL, $this->split($stream));

		foreach($expected as $base => $content) {
			$this->assertEquals($content, file_get_contents($this->directory.$base.'.sql'), $base.' : le journal binaire que l\'en-tête coupe est rétabli dans le pied de chaque fichier, pas du dernier seul');
		}

	}

	public function testPreviousSplitIsReplacedNotRewritten(): void {

		[$stream, $expected] = $this->getStream();

		file_put_contents($this->directory.'target', 'cible');
		symlink($this->directory.'target', $this->directory.'structure_7.sql');

		$this->assertEquals(NULL, $this->split($stream));

		$this->assertFalse(is_link($this->directory.'structure_7.sql'), 'un lien posé au nom d\'un fichier du découpage est retiré, pas suivi');
		$this->assertEquals('cible', file_get_contents($this->directory.'target'), 'et sa cible n\'est pas écrite');
		$this->assertEquals($expected['structure_7'], file_get_contents($this->directory.'structure_7.sql'));

		unlink($this->directory.'target');

	}

	public function testTruncatedStreamLeavesNothing(): void {

		[$stream] = $this->getStream();

		$cuts = [
			'dans l\'en-tête' => strpos($stream, 'SET NAMES'),
			'au milieu d\'une ligne de données' => strpos($stream, 'Anatole'),
			'juste après le USE d\'une base' => strpos($stream, "USE `structure_22`;\n") + strlen("USE `structure_22`;\n"),
			'dans le pied' => strpos($stream, '/*!40101 SET SQL_MODE=@OLD_SQL_MODE'),
			'au milieu de la dernière ligne' => strlen($stream) - 5,
			'avant le dernier saut de ligne' => strlen($stream) - 1,
		];

		foreach($cuts as $where => $length) {

			$error = $this->split(substr($stream, 0, $length));

			$this->assertTrue($error !== NULL, 'un flux coupé '.$where.' lève');
			$this->assertEquals([], $this->getWritten(), 'et ne laisse aucun fichier, coupé '.$where);

		}

		$this->assertTrue(str_contains((string)$this->split(''), 'truncated'), 'un flux vide lève comme un flux tronqué');

	}

	public function testMissingDatabaseLeavesNothing(): void {

		[$stream] = $this->getStream();

		$error = $this->split($stream, [...self::BASES, 'structure_84']);

		$this->assertEquals('The stream lacks database structure_84.', $error, 'une base attendue que le flux ne porte pas lève, nommée');
		$this->assertEquals([], $this->getWritten(), 'et les bases trouvées ne restent pas');

	}

	public function testUnexpectedDatabaseLeavesNothing(): void {

		[$stream] = $this->getStream();

		$error = $this->split($stream, ['ouvretaferme', 'structure_22']);

		$this->assertEquals('The stream holds database structure_7, which was not asked for.', $error, 'une base que l\'appelant ne nomme pas lève avant d\'écrire quoi que ce soit à son nom');
		$this->assertEquals([], $this->getWritten());

		$error = $this->split(str_replace('`structure_7`', '`../structure_7`', $stream), self::BASES);

		$this->assertTrue(str_contains((string)$error, '../structure_7'), 'un nom lu dans le flux ne désigne jamais un fichier : '.$error);
		$this->assertFalse(file_exists(dirname($this->directory).'/structure_7.sql'), 'rien n\'est écrit hors du dossier');

	}

	public function testOpeningOtherThanMysqldumpLeavesNothing(): void {

		[$stream] = $this->getStream();

		foreach([
			'sans USE' => str_replace("USE `structure_7`;\n", "USE `structure_22`;\n", $stream),
			'sans la ligne -- qui la précède' => str_replace("\n--\n-- Current Database: `structure_22`", "\n-- Current Database: `structure_22`", $stream),
			'un dump d\'une seule base' => $this->getHeader('structure_7').$this->getBodies()['structure_7'][0].$this->getFooter(),
		] as $case => $content) {

			$this->assertTrue($this->split($content) !== NULL, 'un flux '.$case.' lève');
			$this->assertEquals([], $this->getWritten(), 'et ne laisse aucun fichier, '.$case);

		}

	}

	/**
	 * Le mysqldump de substitution écrit ses arguments, puis le flux donné, et sort en `$code`.
	 */
	private function runSubstitute(string $stream, int $code): ?string {

		file_put_contents($this->directory.'stream', $stream);
		file_put_contents(
			$this->directory.'mysqldump',
			"#!/bin/sh\nprintf '%s\\n' \"\$@\" > ".$this->directory."arguments\ncat /dev/fd/3 > /dev/null\ncat ".$this->directory."stream\nexit ".$code."\n"
		);
		chmod($this->directory.'mysqldump', 0755);

		putenv('PATH='.$this->directory.':/usr/bin:/bin');

		try {
			BackupLib::runTogether(BackupLib::getDatabasesDumpCommand(self::BASES, ['--single-transaction']), BackupLib::getDumpDefaults(['login' => 'sauvegarde', 'password' => 'f4ux', 'host' => 'localhost']), $this->directory, self::BASES);
			return NULL;
		} catch(\Exception $e) {
			return $e->getMessage();
		} finally {
			putenv('PATH='.$this->path);
		}

	}

	public function testDumpTogetherIsSplitAsItRuns(): void {

		[$stream, $expected] = $this->getStream();

		$this->assertEquals(NULL, $this->runSubstitute($stream, 0));
		$this->assertEquals("--defaults-extra-file=/dev/fd/3\n--single-transaction\n--databases\nouvretaferme\nstructure_7\nstructure_22\n", file_get_contents($this->directory.'arguments'), 'un seul mysqldump, toutes les bases après --databases');
		$this->assertEquals($expected['structure_22'], file_get_contents($this->directory.'structure_22.sql'), 'sa sortie est découpée');

	}

	public function testDumpTogetherFailureLeavesNothing(): void {

		[$stream] = $this->getStream();

		$error = $this->runSubstitute($stream, 2);

		$this->assertEquals('mysqldump, code 2', $error, 'un code d\'échec lève, même sous un flux entier');
		$this->assertEquals([], $this->getWritten(), 'et le découpage ne reste pas');

		$error = $this->runSubstitute(substr($stream, 0, strpos($stream, 'Croc')), 0);

		$this->assertTrue(str_starts_with((string)$error, 'mysqldump, code 0, The stream ends before the footer'), 'un flux tronqué lève, avec le code de mysqldump : '.$error);
		$this->assertEquals([], $this->getWritten());

	}

	public function testRealDumpSplitsIntoSingleDumps(): void {

		$bases = [\user\User::model()->getDatabase(), ...array_slice(BackupLib::getStructureDatabases(), 0, 2)];

		if($this->assertDecorPresent(count($bases) === 3, 'la dev porte au moins deux bases de structure') === FALSE) {
			return;
		}

		$hasMysqldump = FALSE;

		foreach(explode(':', $this->path) as $directory) {
			$hasMysqldump = ($hasMysqldump or is_executable($directory.'/mysqldump'));
		}

		if($this->assertDecorPresent($hasMysqldump, 'mysqldump est installé là où PHP tourne') === FALSE) {
			return;
		}

		$defaults = BackupLib::getDumpDefaults(\Database::SERVER('user'));
		$options = ['--no-data', '--single-transaction'];

		BackupLib::runTogether(BackupLib::getDatabasesDumpCommand($bases, $options), $defaults, $this->directory, $bases);

		// L'heure de fin, et un compteur que la dev peut faire avancer entre les deux dumps
		$normalize = fn(string $dump) => preg_replace(['~^-- Dump completed on .*$~m', '~ AUTO_INCREMENT=\d+~'], ['', ''], $dump);

		foreach($bases as $base) {

			$this->assertEquals(0, BackupLib::runDump(BackupLib::getDumpCommand($base, $options), $defaults, $this->directory.'single.sql'), 'mysqldump rend '.$base.' seule');
			$this->assertEquals($normalize(file_get_contents($this->directory.'single.sql')), $normalize(file_get_contents($this->directory.$base.'.sql')), $base.' : la part du dump unique est le dump de la base seule');

		}

	}

	public function testStructureDatabasesExist(): void {

		$bases = BackupLib::getStructureDatabases();

		if($this->assertDecorPresent($bases !== [], 'la dev porte des bases de structure') === FALSE) {
			return;
		}

		$this->assertEquals([], array_values(array_filter($bases, fn(string $base) => \data\SchemaLib::hasDatabase($base) === FALSE)), 'seules des bases qui existent sont listées, sans quoi mysqldump échoue en entier');
		$this->assertFalse(in_array(\user\User::model()->getDatabase(), $bases, TRUE), 'la base commune n\'en est pas');

	}

	public function testNightlyDumpIsOneCommandOutsideProduction(): void {

		ob_start();
		$failures = BackupLib::dumpDatabase();
		$printed = explode("\n", trim(ob_get_clean()));

		$this->assertEquals([], $failures);
		$this->assertEquals(
			implode(' ', BackupLib::getDatabasesDumpCommand([\user\User::model()->getDatabase(), ...BackupLib::getStructureDatabases()], ['--single-transaction'])).' > '.BackupLib::LOCAL_BACKUP_DIR.BackupLib::LOCAL_STRUCTURES_DUMP_DIR.BackupLib::LOCAL_SPLIT_DIR,
			$printed[0],
			'hors production, le dump unique de la base commune et des bases de structure s\'imprime'
		);
		$this->assertEquals(3, count($printed), 'suivi de ses deux témoins');

	}

	public function testFourOClockTakesStructuresWhenTogetherDidNotFinish(): void {

		$file = $this->directory.BackupLib::MANIFEST_FILE;
		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => self::DUMPED_AT]);

		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'sans réservation du dump unique, 4 h refait les bases de structure une à une');
		$this->assertFalse(BackupLib::claimTogether(self::DUMPED_AT), 'et le dump unique qui finit ensuite ne les reprend pas');
		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'un second lancement de 4 h les refait aussi');

	}

	public function testFourOClockArchivesTogetherOnlyWithItsManifest(): void {

		$file = $this->directory.BackupLib::MANIFEST_FILE;

		$this->assertTrue(BackupLib::claimTogether(self::DUMPED_AT), 'le dump unique réserve les bases de structure');
		$this->assertFalse(BackupLib::claimTogether('2031-02-03 03:18:00'), 'une seule fois par nuit');

		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'sans témoin, les renommages ne sont pas finis : 4 h refait les bases une à une');

		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => '2031-02-02 03:17:00']);
		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'le témoin d\'une autre nuit ne vaut pas celui du dump unique');

		file_put_contents($file, '{"dumpedAt"');
		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'un témoin illisible non plus');

		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => self::DUMPED_AT]);
		$this->assertTrue(BackupLib::isDumpedTogether($file, 0), 'le témoin du dump unique, à l\'instant réservé, dispense 4 h des dumps');

		$this->setClock('2031-02-04 04:00:00');
		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'la nuit suivante, la réservation de la veille ne vaut plus');

	}

	public function testTogetherClaimsTheNightOfItsManifest(): void {

		$file = $this->directory.BackupLib::MANIFEST_FILE;
		$dumpedAt = '2031-02-02 23:50:00';

		// Un dump unique relancé à la main avant minuit, qui réserve après
		$this->setClock('2031-02-03 00:20:00');
		$this->assertTrue(BackupLib::claimTogether($dumpedAt), 'le dump relancé réserve les bases de structure');

		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => $dumpedAt]);

		$this->setClock('2031-02-03 04:00:00');
		$this->assertFalse(BackupLib::isDumpedTogether($file, 0), 'sa réservation vaut pour la nuit de son témoin : 4 h n\'archive pas des dumps de la veille avec la base commune du jour');

	}

	public function testFourFifteenWaitsForTheDumpOfTheNight(): void {

		$file = $this->directory.BackupLib::LOCAL_DATABASE_MANIFEST_FILE;

		$this->setClock('2031-02-03 04:15:00');

		$this->assertFalse(BackupLib::isDumpedTonight($file, 0), 'sans témoin, la base commune ne part pas');

		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => '2031-02-02 03:17:00']);
		$this->assertFalse(BackupLib::isDumpedTonight($file, 0), 'le témoin de la veille dit que backup.sql est celui de la veille, ou qu\'il s\'écrit encore');

		file_put_contents($file, '{"dumpedAt"');
		$this->assertFalse(BackupLib::isDumpedTonight($file, 0), 'un témoin illisible non plus');

		BackupLib::writeManifest($file, ['head' => NULL, 'upstream' => NULL, 'dumpedAt' => self::DUMPED_AT]);
		$this->assertTrue(BackupLib::isDumpedTonight($file, 0), 'le témoin de la nuit fait partir l\'archive');

	}

	public function testFourFifteenDoesNotWaitOutsideProduction(): void {

		$backupServer = MainSetting::$backupServer;
		MainSetting::$backupServer = ['user' => 'compte', 'hostname' => 'serveur', 'directory' => '/srv/otf-backup/'];

		$this->setClock('2031-02-03 04:15:00');

		ob_start();

		try {
			$failures = BackupLib::backupDatabase();
		} finally {
			$printed = explode("\n", trim(ob_get_clean()));
			MainSetting::$backupServer = $backupServer;
		}

		$this->assertEquals([], $failures, 'hors production, aucun témoin ne s\'écrit : l\'archive de la base commune n\'attend pas');
		$this->assertEquals(2, count($printed), 'elle s\'imprime, puis son envoi');

	}

}
?>
