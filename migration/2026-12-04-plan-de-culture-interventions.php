<?php
return new class extends \data\UpgradeLib {
	/*
	 * Séries montre en petits points sur la frise les autres interventions des séries, pour les actions, trois au plus, que
	 * chaque membre garde sur son adhésion (`viewSeriesActions`). NULL vaut une liste vide : aucune reprise.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesActions') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesActions') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSeriesActions JSON NULL AFTER viewSeriesColumns, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
