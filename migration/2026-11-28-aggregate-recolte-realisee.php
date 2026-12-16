<?php
return new class extends \data\UpgradeLib {

	/**
	 * La projection de la bibliothèque de cultures (`aggregateCultivation`) reçoit le début et le nombre de semaines de
	 * la récolte réalisée, à côté de ceux du prévisionnel. Nulles pour toutes les lignes existantes : la projection de
	 * la nuit suivante reconstruit la table et les remplit.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'aggregateCultivation', 'harvestDoneFrom') === FALSE or
				\data\SchemaLib::hasColumn($base, 'aggregateCultivation', 'harvestDoneCount') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'aggregateCultivation', 'harvestDoneFrom') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.aggregateCultivation ADD COLUMN harvestDoneFrom smallint DEFAULT NULL AFTER harvestWeeks, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'aggregateCultivation', 'harvestDoneCount') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.aggregateCultivation ADD COLUMN harvestDoneCount smallint unsigned DEFAULT NULL AFTER harvestDoneFrom, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
