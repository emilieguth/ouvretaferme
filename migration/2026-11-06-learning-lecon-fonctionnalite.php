<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : une leçon sans clé garde NULL, et se lit comme avant.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningLesson', 'feature') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningLesson', 'feature') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningLesson ADD COLUMN feature VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL AFTER mandatory, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
