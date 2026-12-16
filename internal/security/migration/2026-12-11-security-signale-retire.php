<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'L\'heure à laquelle Discord a reçu l\'alerte d\'un balayage, sur chaque événement d\'accès signalé avant le résumé quotidien, sur la base commune';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'securityAccessEvent', 'notifiedAt')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque ouverture de l'écran des accès.
		if(\security\AccessEvent::model()->hasProperty('notifiedAt')) {
			throw new \Exception('security\AccessEvent still declares notifiedAt, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'securityAccessEvent', 'notifiedAt')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`securityAccessEvent` DROP COLUMN `notifiedAt`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
