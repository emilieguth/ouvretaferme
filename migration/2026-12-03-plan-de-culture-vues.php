<?php
return new class extends \data\UpgradeLib {
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesHidden') === FALSE or
				\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesTables') === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Aucun membre n'a de vue masquée, et Récoltes et Temps de travail s'ouvrent sur toutes leurs colonnes
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesHidden') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember ADD COLUMN viewSeriesHidden json DEFAULT NULL AFTER viewSeriesSort, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesTables') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember ADD COLUMN viewSeriesTables json DEFAULT NULL AFTER viewSeriesHidden, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
