<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningSearch') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Chaque membre existant part sans recherche retenue, ce qu'il avait en ouvrant le planning.
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningSearch') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember ADD COLUMN viewPlanningSearch json DEFAULT NULL AFTER viewPlanningReminders, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
