<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'L\'option retenue pour chaque membre qui affichait les semaines de semis, de plantation et de récolte sur le plan d\'assolement, colonne viewSoilTasks de structureMember sur la base commune';

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilTasks')) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un membre.
		if(\structure\Member::model()->hasProperty('viewSoilTasks')) {
			throw new \Exception('structure\Member still declares viewSoilTasks, nothing is dropped');
		}

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSoilTasks')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` DROP COLUMN `viewSoilTasks`, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
