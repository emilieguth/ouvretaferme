<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une adhésion neuve ouvre le Plan de l'assolement en colonnes étroites. Les adhésions existantes gardent leur
	 * réglage (`migration/2026-12-07-assolement-dense-par-defaut.md`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSoilDensity') !== 'dense') {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSoilDensity') !== 'dense') {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember
					ALTER COLUMN viewSoilDensity SET DEFAULT \'dense\',
					ALGORITHM=INSTANT');
			}

		}

	}

};
?>
