<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les colonnes de l'écran Séries se cochent une à une, et le choix de chaque membre se garde sur son adhésion
	 * (`viewSeriesColumns`). La colonne seule dit si le script est joué : un membre qui décoche ensuite tout ne doit pas
	 * retrouver ses anciennes colonnes au prochain `data/upgrade`. La reprise ne se joue donc qu'avec l'ajout.
	 *
	 * La reprise traduit les deux réglages qu'elle remplace : la ligne sous le nom de la série (`viewPlanningField`,
	 * variétés, assolement ou rien) et la seule colonne de chiffres (`viewPlanningArea`). NULL vaut variétés et linéaire,
	 * le défaut de ces deux réglages : un membre qui ne les a jamais changés garde NULL.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesColumns') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesColumns')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSeriesColumns JSON NULL AFTER viewPlanningOrder, ALGORITHM=INSTANT');

			// Les valeurs en base des deux enums sont celles des constantes de Member : variety, soil, series ; area, length, total, weekly
			\data\SchemaLib::exec('
				UPDATE `'.$base.'`.`structureMember`
				SET viewSeriesColumns = IF(viewPlanningField = \'series\', JSON_ARRAY(viewPlanningArea), JSON_ARRAY(viewPlanningField, viewPlanningArea))
				WHERE NOT (viewPlanningField = \'variety\' AND viewPlanningArea = \'length\')
			');

		}

	}

};
?>
