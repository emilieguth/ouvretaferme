<?php
namespace catalog;

/**
 * Le script `commercialisation/catalog/migration/2026-12-08-catalogue-groupes-table-retiree.php` supprime la table
 * `catalogRelation` et les colonnes `parent`, `parentName`, `parentCategory` et `parentKeptAt` de `catalogOffer`. Il
 * refuse sans rien supprimer tant qu'une offre parente, une relation ou une valeur des trois autres colonnes reste,
 * puis supprime, et un second passage ne fait rien.
 *
 * Son refus sur un code qui déclare encore l'entité ou une colonne ne s'éprouve pas ici : le code du dépôt ne les
 * déclare plus.
 *
 * Le cas joue sur une base jetable, créée puis supprimée par lui, où le package `user` est rattaché le temps du cas,
 * `getBases()` lisant sa base.
 *
 * Lancement : dev/test package=catalog file=GroupTableDropped
 */
class GroupTableDroppedTest extends \Test {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/catalog/migration/2026-12-08-catalogue-groupes-table-retiree.php';

	const COLUMNS = ['parent', 'parentName', 'parentCategory', 'parentKeptAt'];

	public function testRefusedOnAParentThenDroppedOnce(): void {

		$base = \user\User::model()->getDatabase().'_group_table_dropped';
		$packages = \Database::getPackages();

		$this->exec('DROP DATABASE IF EXISTS `'.$base.'`');
		$this->exec('CREATE DATABASE `'.$base.'`');

		try {

			\Database::setPackage('user', $base);
			\ModuleModel::resetDatabases();

			$script = require self::SCRIPT;

			// L'état d'avant le script, en SQL : aucun module ne déclare plus ni la table ni les colonnes.
			$this->exec('CREATE TABLE `'.$base.'`.catalogRelation (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent INT UNSIGNED NOT NULL, child INT UNSIGNED NOT NULL)');
			$this->exec('CREATE TABLE `'.$base.'`.catalogOffer (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent TINYINT(1) NOT NULL DEFAULT 0, parentName VARCHAR(255) DEFAULT NULL, parentCategory INT UNSIGNED DEFAULT NULL, parentKeptAt DATETIME DEFAULT NULL)');
			$this->exec('INSERT INTO `'.$base.'`.catalogOffer (parent) VALUES (0), (1)');

			$this->assertFalse($script->check(), 'la table et les colonnes sont là, et le script se dit joué');

			$this->assertRefused($script, $base, 'Parent offers remain', 'une offre parente reste');

			$this->exec('UPDATE `'.$base.'`.catalogOffer SET parent = 0');
			$this->exec('INSERT INTO `'.$base.'`.catalogRelation (parent, child) VALUES (2, 1)');
			$this->assertRefused($script, $base, 'Relations remain', 'une relation reste');
			$this->exec('DELETE FROM `'.$base.'`.catalogRelation');

			foreach(['parentName' => '\'Groupe\'', 'parentCategory' => '1', 'parentKeptAt' => 'NOW()'] as $column => $value) {
				$this->exec('UPDATE `'.$base.'`.catalogOffer SET `'.$column.'` = '.$value.' WHERE id = 1');
				$this->assertRefused($script, $base, 'catalogOffer.'.$column, 'la colonne '.$column.' porte une valeur');
				$this->exec('UPDATE `'.$base.'`.catalogOffer SET `'.$column.'` = NULL');
			}

			$script->run();

			$this->assertFalse(\data\SchemaLib::hasTable($base, 'catalogRelation'), 'la table catalogRelation reste');

			foreach(self::COLUMNS as $column) {
				$this->assertFalse(\data\SchemaLib::hasColumn($base, 'catalogOffer', $column), 'la colonne '.$column.' reste');
			}

			$this->assertTrue($script->check(), 'tout est supprimé, et le script se dit à jouer');
			$this->assertEquals(2, $this->count('SELECT COUNT(*) FROM `'.$base.'`.catalogOffer'), 'les offres ont disparu avec les colonnes');

			// Un second passage ne trouve plus rien à supprimer et ne lève pas.
			$script->run();

			$this->assertTrue($script->check(), 'le second passage a changé la base');
			$this->assertEquals(2, $this->count('SELECT COUNT(*) FROM `'.$base.'`.catalogOffer'), 'le second passage a touché les offres');

			// La reprise après un ALTER tombé : la table est partie, une colonne reste.
			foreach(self::COLUMNS as $column) {

				$this->exec('ALTER TABLE `'.$base.'`.catalogOffer ADD COLUMN `'.$column.'` INT UNSIGNED DEFAULT NULL');
				$this->assertFalse($script->check(), 'la colonne '.$column.' reste seule, et le script se dit joué');

				$script->run();

				$this->assertFalse(\data\SchemaLib::hasColumn($base, 'catalogOffer', $column), 'la reprise laisse la colonne '.$column);
				$this->assertTrue($script->check(), 'la reprise sur '.$column.' laisse le script à jouer');

			}

		} finally {

			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();

			$this->exec('DROP DATABASE `'.$base.'`');

		}

	}

	private function assertRefused(object $script, string $base, string $reason, string $case): void {

		try {
			$script->run();
			$this->assertFail('run() supprime alors que '.$case);
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), $reason), 'le refus ne dit pas que '.$case.' : '.$e->getMessage());
		}

		$this->assertTrue(\data\SchemaLib::hasTable($base, 'catalogRelation'), 'le refus a supprimé la table alors que '.$case);

		foreach(self::COLUMNS as $column) {
			$this->assertTrue(\data\SchemaLib::hasColumn($base, 'catalogOffer', $column), 'le refus a supprimé la colonne '.$column.' alors que '.$case);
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
