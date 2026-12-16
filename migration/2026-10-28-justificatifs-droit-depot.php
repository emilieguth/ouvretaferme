<?php
return new class extends \data\UpgradeLib {

	/**
	 * Une base de démonstration peut exister sans porter le schéma commun, tant qu'elle n'a pas été
	 * reconstruite : elle n'a alors aucune table structureRole à compléter, et sa reconstruction la
	 * créera depuis le .yml, colonne comprise.
	 *
	 * @return string[]
	 */
	private function getBasesWithRole(): array {
		return array_values(array_filter($this->getBases(), fn(string $base) => \data\SchemaLib::hasTable($base, 'structureRole')));
	}

	public function check(): bool {

		foreach($this->getBasesWithRole() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureRole', 'accountingProof') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBasesWithRole() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureRole', 'accountingProof') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureRole ADD COLUMN accountingProof tinyint(1) NOT NULL DEFAULT \'1\' AFTER accounting, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
