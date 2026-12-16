<?php
namespace amap;

/**
 * Le retrait `commercialisation/amap/migration/2026-11-26-amap-ventes-depuis-la-livraison-retrait.php`, qui
 * reprend les contrats sans délai, rend `amapContract.saleDelay` obligatoire et retire `saleDaysBefore`.
 *
 * Ce qui s'y prouve :
 * 1. un contrat sans délai reçoit `saleDaysBefore` plus l'avance de l'ouverture de son AMAP, 3 sans avance,
 *    255 au plus, un délai posé ne change pas, puis la colonne part et le délai devient obligatoire à 6 ;
 * 2. rejoué, il ne change rien, et la reprise du 2026-11-25, rejouée après lui comme le fait la fin d'une
 *    mise en production, se dit jouée sans rien écrire ;
 * 3. sur une base où une seule de ses deux écritures de schéma reste à faire, il reste à jouer et la fait,
 *    y compris depuis une session sans mode strict, dont il rend le mode ;
 * 4. sans `saleDelay`, il reste à jouer, refuse et ne retire rien.
 *
 * Non éprouvé ici : le refus quand `amap\Contract` déclare encore `saleDaysBefore`, le module en place ne
 * pouvant le redéclarer le temps d'un cas.
 *
 * Le script change le schéma, qu'aucune transaction n'annule : chaque cas le joue sur une base jetable,
 * créée puis supprimée par le cas, où les trois tables qu'il lit portent les seules colonnes que nomment
 * le retrait et la reprise du 2026-11-25, et où le package `user` est rattaché le temps du cas,
 * `getBases()` lisant sa base.
 *
 * Lancement : dev/test package=amap file=ContractSaleDelayRetireScript
 */
class ContractSaleDelayRetireScriptTest extends \Test {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-26-amap-ventes-depuis-la-livraison-retrait.php';
	const SCRIPT_FILL = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-25-amap-ventes-depuis-la-livraison.php';

	// Les contrats de la base jetable, par ce qu'ils éprouvent
	const ADVANCE = 1;
	const WITHOUT_ADVANCE = 2;
	const WITHOUT_CONFIGURATION = 3;
	const POSED = 4;
	const CEILING = 5;

	public function testRetireFillsThenDrops(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'l\'ancienne colonne en base : le retrait reste à jouer');

			$script->run();

			$this->assertEquals([
				self::ADVANCE => 7,
				self::WITHOUT_ADVANCE => 5,
				self::WITHOUT_CONFIGURATION => 5,
				self::POSED => 9,
				self::CEILING => 255,
			], $this->readDelays($base), 'les délais repris ne valent pas saleDaysBefore plus l\'avance de l\'AMAP, 3 sans avance, 255 au plus, ou un délai posé a changé');

			$this->assertFalse(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore'), 'saleDaysBefore reste en base');
			$this->assertFalse(\data\SchemaLib::isNullable($base, 'amapContract', 'saleDelay'), 'saleDelay reste facultatif');
			$this->assertEquals('6', \data\SchemaLib::getColumnDefault($base, 'amapContract', 'saleDelay'), 'saleDelay n\'a pas 6 pour défaut, celui du schéma');
			$this->assertTrue($script->check(), 'joué, le retrait se dit joué');

		});

	}

	public function testReplayAndTheFillAfterChangeNothing(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);

			$script = require self::SCRIPT;
			$script->run();

			$delays = $this->readDelays($base);

			$script->run();

			$this->assertEquals($delays, $this->readDelays($base), 'rejoué, le retrait a changé un délai');
			$this->assertTrue($script->check(), 'rejoué, le retrait ne se dit plus joué');

			$scriptFill = require self::SCRIPT_FILL;

			$this->assertTrue($scriptFill->check(), 'après le retrait, la reprise du 2026-11-25 reste à jouer');

			$scriptFill->run();

			$this->assertEquals($delays, $this->readDelays($base), 'la reprise du 2026-11-25, rejouée après le retrait, a changé un délai');

		});

	}

	public function testRunMakesTheDelayRequiredWithoutTheOldColumn(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('UPDATE `'.$base.'`.amapContract SET saleDelay = 4 WHERE saleDelay IS NULL');
			$this->exec('ALTER TABLE `'.$base.'`.amapContract DROP COLUMN saleDaysBefore');

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'saleDelay encore facultatif : le retrait reste à jouer');

			// Une session sans mode strict, où MySQL refuse de rendre une colonne obligatoire sur place.
			$mode = (string)Contract::model()->pdo()->selectUnique('SELECT @@SESSION.sql_mode');
			$this->exec('SET SESSION sql_mode = \'NO_ENGINE_SUBSTITUTION\'');

			try {
				$script->run();
				$modeAfter = Contract::model()->pdo()->selectUnique('SELECT @@SESSION.sql_mode');
			} finally {
				$this->exec('SET SESSION sql_mode = '.Contract::model()->pdo()->quote($mode));
			}

			$this->assertEquals('NO_ENGINE_SUBSTITUTION', $modeAfter, 'le retrait ne rend pas son mode à la session');
			$this->assertFalse(\data\SchemaLib::isNullable($base, 'amapContract', 'saleDelay'), 'saleDelay reste facultatif');
			$this->assertTrue($script->check(), 'joué, le retrait se dit joué');

		});

	}

	public function testRunDropsTheOldColumnWithTheDelayRequired(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('UPDATE `'.$base.'`.amapContract SET saleDelay = 4 WHERE saleDelay IS NULL');
			$this->exec('ALTER TABLE `'.$base.'`.amapContract MODIFY saleDelay TINYINT UNSIGNED NOT NULL DEFAULT 6');

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'saleDaysBefore encore en base : le retrait reste à jouer');

			$script->run();

			$this->assertFalse(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore'), 'saleDaysBefore reste en base');
			$this->assertTrue($script->check(), 'joué, le retrait se dit joué');

		});

	}

	public function testRunRefusesWithoutTheDelay(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('ALTER TABLE `'.$base.'`.amapContract DROP COLUMN saleDelay');

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'sans saleDelay, le retrait se dit joué');
			$this->assertTrue(str_contains($this->readRefusal($script), 'saleDelay is missing'), 'sans saleDelay, le retrait ne refuse pas');
			$this->assertTrue(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore'), 'sans saleDelay, le retrait a effacé saleDaysBefore');

			// Sans aucune des deux colonnes, le retrait reste à jouer, pour que data/upgrade lève au lieu de passer.
			$this->exec('ALTER TABLE `'.$base.'`.amapContract DROP COLUMN saleDaysBefore');

			$this->assertFalse($script->check(), 'sans saleDelay ni saleDaysBefore, le retrait se dit joué');
			$this->assertTrue(str_contains($this->readRefusal($script), 'saleDelay is missing'), 'sans saleDelay ni saleDaysBefore, le retrait ne refuse pas');

		});

	}

	private function readRefusal(\data\UpgradeLib $script): string {

		try {
			$script->run();
		} catch(\Exception $e) {
			return $e->getMessage();
		}

		return 'rien';

	}

	/**
	 * La base jetable, créée vide, rattachée au package `user` le temps du cas, puis supprimée. Une base
	 * laissée par un cas interrompu est supprimée avant d'être recréée.
	 */
	private function onScratch(\Closure $test): void {

		$base = \user\User::model()->getDatabase().'_sale_delay_retire';
		$packages = \Database::getPackages();

		$this->exec('DROP DATABASE IF EXISTS `'.$base.'`');
		$this->exec('CREATE DATABASE `'.$base.'`');

		try {

			\Database::setPackage('user', $base);
			\ModuleModel::resetDatabases();

			$test($base);

		} finally {

			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();

			$this->exec('DROP DATABASE `'.$base.'`');

		}

	}

	/**
	 * Les trois tables dans l'état d'avant le retrait, avec les colonnes que nomment les deux scripts. Elles
	 * s'écrivent en SQL : `saleDelay` facultatif et `saleDaysBefore` ensemble ne sont l'état d'aucun `.yml`, et
	 * aucun module ne lit cette base.
	 */
	private function seed(string $base): void {

		$this->exec('CREATE TABLE `'.$base.'`.amapProducer (id INT UNSIGNED NOT NULL PRIMARY KEY, amap INT UNSIGNED NOT NULL)');
		$this->exec('CREATE TABLE `'.$base.'`.amapConfiguration (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, amap INT UNSIGNED NOT NULL, orderStartDays TINYINT UNSIGNED DEFAULT NULL)');
		$this->exec('CREATE TABLE `'.$base.'`.amapContract (id INT UNSIGNED NOT NULL PRIMARY KEY, producer INT UNSIGNED NOT NULL, changeDelay TINYINT UNSIGNED DEFAULT 3, saleDelay TINYINT UNSIGNED DEFAULT NULL, saleDaysBefore TINYINT UNSIGNED NOT NULL DEFAULT 3)');

		// Une AMAP par contrat : 5 jours d'avance, aucune avance, aucune configuration, 14 jours d'avance pour le plafond.
		$this->exec('INSERT INTO `'.$base.'`.amapConfiguration (amap, orderStartDays) VALUES (101, 5), (102, NULL), (104, 5), (105, 14)');
		$this->exec('INSERT INTO `'.$base.'`.amapProducer (id, amap) VALUES (1, 101), (2, 102), (3, 103), (4, 104), (5, 105)');
		$this->exec('INSERT INTO `'.$base.'`.amapContract (id, producer, saleDelay, saleDaysBefore) VALUES
			('.self::ADVANCE.', 1, NULL, 2),
			('.self::WITHOUT_ADVANCE.', 2, NULL, 2),
			('.self::WITHOUT_CONFIGURATION.', 3, NULL, 2),
			('.self::POSED.', 4, 9, 2),
			('.self::CEILING.', 5, NULL, 255)');

	}

	/**
	 * @return array<int, int>
	 */
	private function readDelays(string $base): array {

		$delays = [];

		foreach(Contract::model()->pdo()->query('SELECT id, saleDelay FROM `'.$base.'`.amapContract ORDER BY id') as $row) {
			$delays[(int)$row['id']] = (int)$row['saleDelay'];
		}

		return $delays;

	}

	private function exec(string $query): void {
		Contract::model()->pdo()->exec($query);
	}

}
?>
