<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une adhésion neuve ouvre l'assistant de la frise d'Ajouter une série allumé. Les adhésions existantes gardent leur
	 * position (`migration/2026-12-10-assistant-serie-par-defaut.md`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSeriesAssistant') !== '1') {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSeriesAssistant') !== '1') {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember
					ALTER COLUMN viewSeriesAssistant SET DEFAULT 1,
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
