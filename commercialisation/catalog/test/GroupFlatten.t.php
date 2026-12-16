<?php
namespace catalog;

/**
 * Le script qui aplatissait les groupes de produits (`commercialisation/catalog/migration/2026-12-07-catalogue-groupes-aplatis.php`)
 * reste au dépôt sans le code qui aplatit, parti avec le schéma des groupes. `data/upgrade` rappelle son `check()` à
 * chaque passage : il se dit joué sur une base sans colonne `parent` comme sur une base sans offre parente, et son
 * `run()` refuse sans rien écrire sur une base qui en porte encore une.
 *
 * Le cas joue sur une base jetable, créée puis supprimée par lui, où le package `user` est rattaché le temps du cas,
 * `getBases()` lisant sa base.
 *
 * Lancement : dev/test package=catalog file=GroupFlatten
 */
class GroupFlattenTest extends \Test {

	const NAME = '2026-12-07-catalogue-groupes-aplatis';

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/catalog/migration/'.self::NAME.'.php';

	public function testPlayedWithoutGroupsAndRefusedWithOne(): void {

		$base = \user\User::model()->getDatabase().'_group_flatten';
		$packages = \Database::getPackages();

		$this->exec('DROP DATABASE IF EXISTS `'.$base.'`');
		$this->exec('CREATE DATABASE `'.$base.'`');

		try {

			\Database::setPackage('user', $base);
			\ModuleModel::resetDatabases();

			$script = require self::SCRIPT;

			// Les états d'avant et d'après le retrait, en SQL : aucun module ne les déclare plus.
			$this->exec('CREATE TABLE `'.$base.'`.catalogOffer (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY)');
			$this->assertTrue($script->check(), 'sans colonne parent, le script est à jouer');

			$this->exec('ALTER TABLE `'.$base.'`.catalogOffer ADD COLUMN parent TINYINT(1) NOT NULL DEFAULT 0');
			$this->exec('INSERT INTO `'.$base.'`.catalogOffer (parent) VALUES (0)');
			$this->assertTrue($script->check(), 'sans offre parente, le script est à jouer');

			$this->exec('INSERT INTO `'.$base.'`.catalogOffer (parent) VALUES (1)');
			$this->assertFalse($script->check(), 'une offre parente reste, et le script se dit joué');

			try {
				$script->run();
				$this->assertFail('run() aplatit sans le code qui aplatit');
			} catch(\Exception $e) {
				$this->assertTrue(str_contains($e->getMessage(), 'b34436fb34'), 'le refus ne nomme pas le commit qui sait aplatir');
			}

			$this->assertEquals(1, $this->count('SELECT COUNT(*) FROM `'.$base.'`.catalogOffer WHERE parent = 1'), 'le refus a écrit');

		} finally {

			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();

			$this->exec('DROP DATABASE `'.$base.'`');

		}

	}

	private function exec(string $query): void {
		Offer::model()->pdo()->exec($query);
	}

	private function count(string $query): int {
		return (int)Offer::model()->pdo()->selectUnique($query);
	}

}
?>
