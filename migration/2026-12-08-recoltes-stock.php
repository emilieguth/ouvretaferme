<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'écran Récoltes règle à part ses ventes à venir et son stock, que « Ventes et stock » allumait ensemble : le
	 * membre garde le stock dans sa propre préférence (`viewPlanningStock`). La colonne s'ajoute en place, sans
	 * recopie de la table, et reprend aussitôt le choix des ventes : qui voyait le stock le voit encore.
	 *
	 * Un nouveau membre saisit ses récoltes par espèce (décidé le 2026-12-08) : le défaut de
	 * `viewPlanningHarvestEntry` passe à `plant`, sans reprise, chaque membre existant gardant son choix.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningStock') === FALSE or
				\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewPlanningHarvestEntry') !== 'plant'
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewPlanningStock') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewPlanningStock TINYINT(1) NOT NULL DEFAULT 0 AFTER viewPlanningSales, ALGORITHM=INSTANT');
				\data\SchemaLib::exec('UPDATE `'.$base.'`.`structureMember` SET viewPlanningStock = viewPlanningSales');
			}

			// Le défaut seul change, dans le dictionnaire de la table, sans toucher aux lignes
			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewPlanningHarvestEntry') !== 'plant') {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ALTER COLUMN viewPlanningHarvestEntry SET DEFAULT \'plant\', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
