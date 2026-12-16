<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les points de retrait que chaque producteur avait choisis dans chaque AMAP, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'points')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un producteur.
		if(\amap\Producer::model()->hasProperty('points')) {
			throw new \Exception('amap\Producer still declares points, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'points')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapProducer` DROP COLUMN `points`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
