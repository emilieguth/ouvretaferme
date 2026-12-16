<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La colonne shop de amapProducer et son index unique, qui nommaient la boutique d\'un rattachement producteur sans AMAP, vides en production au comptage du 2026-12-08';

	/*
	 * Le rattachement producteur sans AMAP portait ses livraisons sur une boutique de la structure qui livre, dans
	 * `shop`, unique. Le code ne le crée ni ne le lit plus, et `amap.yml` ne déclare plus la colonne : le script la
	 * retire avec son index, après le compte qui prouve qu'aucune ligne ne la porte.
	 */
	const COLUMNS = ['shop'];

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'shop')) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un rattachement.
		if(\amap\Producer::model()->hasProperty('shop')) {
			throw new \Exception('amap\Producer déclare encore shop : rien n\'est retiré');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'shop') === FALSE) {
				continue;
			}

			$rows = (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapProducer` WHERE shop IS NOT NULL');

			if($rows > 0) {
				throw new \Exception($base.'.amapProducer porte '.$rows.' rattachement(s) sur une boutique : rien n\'est retiré');
			}

			// L'index se reconnaît à sa colonne : son nom vient de son rang dans le .yml, qui n'est pas le même sur chaque base.
			foreach(\data\SchemaLib::getIndexes($base, 'amapProducer') as $index => $columns) {
				if($columns === self::COLUMNS) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapProducer` DROP INDEX `'.$index.'`, ALGORITHM=INPLACE, LOCK=NONE');
				}
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapProducer` DROP COLUMN `shop`, ALGORITHM=INSTANT');

		}

	}

};
?>
