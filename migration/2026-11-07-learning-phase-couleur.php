<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : une phase sans couleur garde NULL, et se lit neutre comme avant.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningPhase', 'color') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningPhase', 'color') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningPhase ADD COLUMN color ENUM(\'production\', \'commercialisation\', \'accounting\', \'settings\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER summary, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
