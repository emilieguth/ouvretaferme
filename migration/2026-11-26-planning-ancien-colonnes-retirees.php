<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les vues de l\'ancien planning retenues pour chaque membre (vue choisie, filtres de la semaine, année affichée, personne du quotidien), colonnes viewPlanning, viewPlanningAction, viewPlanningPlant, viewPlanningUser, viewPlanningYear et viewPlanningUserDaily de structureMember sur la base commune';

	const COLUMNS = ['viewPlanning', 'viewPlanningAction', 'viewPlanningPlant', 'viewPlanningUser', 'viewPlanningYear', 'viewPlanningUserDaily'];

	const INDEXES = ['structureMember_index_structure_viewPlanningAction', 'structureMember_index_structure_viewPlanningPlant'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {
				if(\data\SchemaLib::hasColumn($base, 'structureMember', $column)) {
					return FALSE;
				}
			}

			foreach(self::INDEXES as $index) {
				if(\data\SchemaLib::hasIndex($base, 'structureMember', $index)) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture d'un membre.
		foreach(self::COLUMNS as $column) {
			if(\structure\Member::model()->hasProperty($column)) {
				throw new \Exception('structure\Member still declares '.$column.', nothing is dropped');
			}
		}

		foreach($this->getBases() as $base) {

			// Les index d'abord : une colonne retirée d'un index composite le laisserait en double de celui sur structure.
			foreach(self::INDEXES as $index) {
				if(\data\SchemaLib::hasIndex($base, 'structureMember', $index)) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` DROP INDEX `'.$index.'`, ALGORITHM=INPLACE, LOCK=NONE');
				}
			}

			foreach(self::COLUMNS as $column) {
				if(\data\SchemaLib::hasColumn($base, 'structureMember', $column)) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` DROP COLUMN `'.$column.'`, ALGORITHM=INSTANT');
				}
			}

		}

	}

};
?>
