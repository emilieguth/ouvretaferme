<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : aucune formation ne tient l'aide avant que l'équipe la désigne par l'API.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'help') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'help') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD COLUMN help TINYINT(1) NOT NULL DEFAULT 0 AFTER featuredAt, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
