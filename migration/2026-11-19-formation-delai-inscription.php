<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : chaque formation reçoit le délai par défaut, la veille. Les inscriptions déjà
	 * reçues restent, seules les nouvelles ferment.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'enrollmentEndDays') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'enrollmentEndDays') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD COLUMN enrollmentEndDays TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER enrollmentPaused, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
