<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'viveaUnsure') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Une colonne à zéro par défaut, posée à sa place du .yml : aucune ligne ne se réécrit
			if(\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'viveaUnsure') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningDateEnrollment ADD COLUMN viveaUnsure TINYINT(1) NOT NULL DEFAULT 0 AFTER vivea, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
