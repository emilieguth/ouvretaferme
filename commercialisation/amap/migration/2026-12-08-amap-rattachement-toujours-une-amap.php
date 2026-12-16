<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un rattachement `amapProducer` appartient de nouveau toujours à une AMAP : `amap` redevient obligatoire, comme
	 * avant `2026-11-27-amap-abonnement-sans-amap.php`. Les abonnements d'une structure hors AMAP vivent dans le
	 * package pass, et le code ne crée ni ne lit plus de rattachement sans AMAP.
	 *
	 * Une ligne sans AMAP, ou qui nomme une boutique, ferait échouer la contrainte ou perdrait sa boutique sans que
	 * personne le sache : le script les compte d'abord et lève sans rien changer s'il en trouve. `shop` reste en
	 * base jusqu'au script qui la retire, d'où la garde sur la colonne.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::isNullable($base, 'amapProducer', 'amap')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::isNullable($base, 'amapProducer', 'amap') === FALSE) {
				continue;
			}

			$where = \data\SchemaLib::hasColumn($base, 'amapProducer', 'shop') ? 'amap IS NULL OR shop IS NOT NULL' : 'amap IS NULL';

			$rows = (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapProducer` WHERE '.$where);

			if($rows > 0) {
				throw new \Exception($base.'.amapProducer porte '.$rows.' rattachement(s) sans AMAP ou sur une boutique : rien n\'est modifié');
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapProducer` MODIFY `amap` int unsigned NOT NULL, ALGORITHM=INPLACE, LOCK=NONE');

		}

	}

};
?>
