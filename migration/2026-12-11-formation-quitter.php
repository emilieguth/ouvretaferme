<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningEnrollment', 'canceledAt') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Une colonne vide par défaut, posée après confirmedAt comme dans le .yml : aucune ligne ne se réécrit
			if(\data\SchemaLib::hasColumn($base, 'learningEnrollment', 'canceledAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningEnrollment ADD COLUMN canceledAt DATETIME NULL DEFAULT NULL AFTER confirmedAt, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
