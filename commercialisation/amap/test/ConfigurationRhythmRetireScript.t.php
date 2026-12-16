<?php
namespace amap;

/**
 * Le retrait `commercialisation/amap/migration/2026-11-26-amap-rythme-du-bureau-retrait.php`, qui retire
 * `amapConfiguration.frequency` et `weeks`.
 *
 * Ce qui s'y prouve :
 * 1. sur une base qui porte les deux colonnes vides, le compte d'avant l'accord dit qu'il n'y a rien à perdre,
 *    le retrait reste à jouer, retire les deux colonnes sans toucher aux autres ni aux lignes, puis se dit joué,
 *    le compte dit `DEJA JOUEE`, et rejoué il ne change rien ;
 * 2. une valeur posée dans une colonne se compte, et le compte le dit par les mots qui arrêtent l'étape 1 ;
 * 3. sur une base où une seule colonne reste, le retrait reste à jouer, le compte dit l'autre absente en gardant
 *    les mots qui arrêtent ou laissent passer l'étape 1, et le retrait retire celle qui reste.
 *
 * Non éprouvé ici : le refus quand `amap\Configuration` déclare encore une des colonnes, le module en place ne
 * pouvant la redéclarer le temps d'un cas.
 *
 * Le script change le schéma, qu'aucune transaction n'annule : chaque cas le joue sur une base jetable, créée
 * puis supprimée par le cas, où `amapConfiguration` porte les deux colonnes retirées et deux colonnes qui
 * restent, et où le package `user` est rattaché le temps du cas, `getBases()` lisant sa base.
 *
 * Lancement : dev/test package=amap file=ConfigurationRhythmRetireScript
 */
class ConfigurationRhythmRetireScriptTest extends \Test {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-26-amap-rythme-du-bureau-retrait.php';

	public function testRetireDropsBothColumnsAndKeepsTheRest(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);

			$script = require self::SCRIPT;

			$this->assertEquals('AUCUNE VALEUR, 0 frequency, 0 weeks'."\n", $script->describe(), 'deux colonnes vides : le compte ne dit pas qu\'il n\'y a rien à perdre');
			$this->assertFalse($script->check(), 'les deux colonnes en base : le retrait reste à jouer');

			$script->run();

			$this->assertFalse(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'frequency'), 'frequency reste en base');
			$this->assertFalse(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'weeks'), 'weeks reste en base');
			$this->assertEquals([1 => 'monday', 2 => 'friday', 3 => NULL], $this->readDays($base), 'le retrait a changé une autre colonne ou une ligne');
			$this->assertTrue($script->check(), 'joué, le retrait ne se dit pas joué');
			$this->assertEquals('DEJA JOUEE'."\n", $script->describe(), 'joué, le compte ne dit pas DEJA JOUEE');

			$script->run();

			$this->assertEquals([1 => 'monday', 2 => 'friday', 3 => NULL], $this->readDays($base), 'rejoué, le retrait a changé une ligne');
			$this->assertTrue($script->check(), 'rejoué, le retrait ne se dit plus joué');

		});

	}

	public function testAValueIsCountedAsLost(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('UPDATE `'.$base.'`.amapConfiguration SET frequency = \'biweekly\' WHERE id = 1');
			$this->exec('UPDATE `'.$base.'`.amapConfiguration SET weeks = \'[1, 3]\' WHERE id IN (2, 3)');

			$script = require self::SCRIPT;

			$this->assertEquals('VALEURS A PERDRE, 1 frequency, 2 weeks'."\n", $script->describe(), 'une valeur posée ne se compte pas comme perdue');

		});

	}

	public function testRunDropsTheColumnThatRemains(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('UPDATE `'.$base.'`.amapConfiguration SET weeks = \'[2]\' WHERE id = 3');
			$this->exec('ALTER TABLE `'.$base.'`.amapConfiguration DROP COLUMN frequency');

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'weeks encore en base : le retrait reste à jouer');
			$this->assertEquals('VALEURS A PERDRE, frequency absente, 1 weeks'."\n", $script->describe(), 'une colonne retirée ne se dit pas absente, ou celle qui reste ne se compte pas');

			$script->run();

			$this->assertFalse(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'weeks'), 'weeks reste en base');
			$this->assertTrue($script->check(), 'joué, le retrait ne se dit pas joué');

		});

	}

	public function testAHalfPlayedBaseWithoutValueSaysSo(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('ALTER TABLE `'.$base.'`.amapConfiguration DROP COLUMN weeks');

			$script = require self::SCRIPT;

			$this->assertEquals('AUCUNE VALEUR, 0 frequency, weeks absente'."\n", $script->describe(), 'une colonne retirée sans valeur dans l\'autre ne dit pas qu\'il n\'y a rien à perdre');

		});

	}

	/**
	 * La base jetable, créée vide, rattachée au package `user` le temps du cas, puis supprimée. Une base
	 * laissée par un cas interrompu est supprimée avant d'être recréée.
	 */
	private function onScratch(\Closure $test): void {

		$base = \user\User::model()->getDatabase().'_rhythm_retire';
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
	 * La table dans l'état d'avant le retrait, avec les types de la production. Elle s'écrit en SQL : les deux
	 * colonnes ne sont plus dans le `.yml`, et aucun module ne lit cette base.
	 */
	private function seed(string $base): void {

		$this->exec('CREATE TABLE `'.$base.'`.amapConfiguration (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, amap INT UNSIGNED NOT NULL, frequency ENUM(\'weekly\', \'biweekly\', \'monthly\', \'weeks\') DEFAULT NULL, weeks JSON DEFAULT NULL, day ENUM(\'monday\', \'tuesday\', \'wednesday\', \'thursday\', \'friday\', \'saturday\', \'sunday\') DEFAULT NULL, UNIQUE KEY amap (amap))');
		$this->exec('INSERT INTO `'.$base.'`.amapConfiguration (id, amap, day) VALUES (1, 101, \'monday\'), (2, 102, \'friday\'), (3, 103, NULL)');

	}

	/**
	 * @return array<int, ?string>
	 */
	private function readDays(string $base): array {

		$days = [];

		foreach(Configuration::model()->pdo()->query('SELECT id, day FROM `'.$base.'`.amapConfiguration ORDER BY id') as $row) {
			$days[(int)$row['id']] = $row['day'];
		}

		return $days;

	}

	private function exec(string $query): void {
		Configuration::model()->pdo()->exec($query);
	}

}
?>
