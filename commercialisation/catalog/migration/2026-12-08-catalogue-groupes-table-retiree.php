<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La table catalogRelation, qui reliait chaque offre parente d\'un groupe de produits aux offres de ses produits, et les colonnes parent, parentName, parentCategory et parentKeptAt de catalogOffer, sur la base commune';

	const COLUMNS = ['parent', 'parentName', 'parentCategory', 'parentKeptAt'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'catalogRelation')) {
				return FALSE;
			}

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'catalogOffer', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore le module ou une colonne les tiendrait pour manquants : les supprimer sous lui
		// casserait son schéma.
		if(isset(\data\SchemaLib::getCommonModels()['commercialisation/catalog/module/Relation.m.php'])) {
			throw new \Exception('catalog\Relation is still declared, nothing is dropped');
		}

		foreach(self::COLUMNS as $column) {

			if(\catalog\Offer::model()->hasProperty($column)) {
				throw new \Exception('catalog\Offer still declares '.$column.', nothing is dropped');
			}

		}

		$pdo = \catalog\Offer::model()->pdo();

		// Une offre parente qui reste se lirait, sans sa colonne, comme une offre sans produit : elle s'aplatit
		// d'abord, par le code du commit b34436fb34.
		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parent') and
				(int)$pdo->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`catalogOffer` WHERE `parent` = 1') > 0
			) {
				throw new \Exception('Parent offers remain in '.$base.', nothing is dropped: flatten them first');
			}

			// Le script ne supprime que ce qu'il trouve vide : une relation ou un nom de groupe restés diraient qu'une
			// base n'a pas été aplatie comme les autres.
			if(
				\data\SchemaLib::hasTable($base, 'catalogRelation') and
				(int)$pdo->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`catalogRelation`') > 0
			) {
				throw new \Exception('Relations remain in '.$base.'.catalogRelation, nothing is dropped');
			}

			foreach(['parentName', 'parentCategory', 'parentKeptAt'] as $column) {

				if(
					\data\SchemaLib::hasColumn($base, 'catalogOffer', $column) and
					(int)$pdo->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`catalogOffer` WHERE `'.$column.'` IS NOT NULL') > 0
				) {
					throw new \Exception('Values remain in '.$base.'.catalogOffer.'.$column.', nothing is dropped');
				}

			}

		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'catalogRelation')) {
				\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`catalogRelation`');
			}

			// Chaque colonne nommée en clair, pour que le script se lise et se compare au schéma sans le dérouler.
			if(\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parent')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`catalogOffer` DROP COLUMN `parent`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parentName')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`catalogOffer` DROP COLUMN `parentName`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parentCategory')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`catalogOffer` DROP COLUMN `parentCategory`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'catalogOffer', 'parentKeptAt')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`catalogOffer` DROP COLUMN `parentKeptAt`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
