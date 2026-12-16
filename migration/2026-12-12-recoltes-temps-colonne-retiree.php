<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le choix de chaque membre d\'afficher la colonne Temps de l\'écran Récoltes, colonne viewPlanningHarvestTime de structureMember sur la base commune, que plus rien ne lit depuis 2026-12-12-recoltes-temps-sans-interrupteur';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningHarvestTime')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne la lit à chaque lecture d'un membre.
		if(\structure\Member::model()->hasProperty('viewPlanningHarvestTime')) {
			throw new \Exception('structure\Member still declares viewPlanningHarvestTime, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningHarvestTime')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` DROP COLUMN `viewPlanningHarvestTime`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
