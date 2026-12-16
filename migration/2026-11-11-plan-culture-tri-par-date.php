<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'structureMember', 'viewSeriesSort'), "'harvest'") === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'structureMember', 'viewSeriesSort');

			if(str_contains($type, "'harvest'")) {
				continue;
			}

			// Chaque membre existant prend l'ordre par espèce par le défaut de la colonne : c'est celui qu'il lisait.
			// Une base de dev porte déjà la colonne à deux valeurs, d'un premier passage du lot : elle reçoit la troisième.
			if($type === '') {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember ADD COLUMN viewSeriesSort ENUM(\'plant\', \'start\', \'harvest\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'plant\' AFTER viewSeries, ALGORITHM=INSTANT');
			} else {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember MODIFY viewSeriesSort ENUM(\'plant\', \'start\', \'harvest\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'plant\'');
			}

		}

	}

};
?>
