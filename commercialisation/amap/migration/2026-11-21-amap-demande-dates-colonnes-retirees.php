<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les demandes de dates que les producteurs d\'AMAP avaient faites au bureau, le jour où le bureau les avait vues et qui les avait vues, sur la base commune et la démonstration';

	const COLUMNS = ['datesRequestedAt', 'datesSeenAt', 'datesSeenBy'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapProducer', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture d'un producteur.
		foreach(self::COLUMNS as $column) {

			if(\amap\Producer::model()->hasProperty($column)) {
				throw new \Exception('amap\Producer still declares '.$column.', nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			$drops = [];

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapProducer', $column)) {
					$drops[] = 'DROP COLUMN `'.$column.'`';
				}

			}

			if($drops !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapProducer` '.implode(', ', $drops).', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
