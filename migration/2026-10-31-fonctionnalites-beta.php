<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne seule : l'allumage de la structure 7, que porte le `.md`, ne vaut que pour la
	 * production de Ouvretaferme, et une autre installation n'a aucune structure ouverte d'avance.
	 * betaMarketDevice, posée ici à l'origine, n'y est plus : 2026-11-17-caisse-beta-appareil-retiree la retire,
	 * et un script qui la reposerait la rendrait à chaque data/upgrade.
	 */

	/**
	 * Une base de démonstration peut exister sans porter le schéma commun, tant qu'elle n'a pas été
	 * reconstruite : elle n'a alors aucune table structureFeature à compléter, et sa reconstruction la
	 * créera depuis le .yml, colonne comprise.
	 *
	 * @return string[]
	 */
	private function getBasesWithFeature(): array {
		return array_values(array_filter($this->getBases(), fn(string $base) => \data\SchemaLib::hasTable($base, 'structureFeature')));
	}

	public function check(): bool {

		foreach($this->getBasesWithFeature() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'betaDashboard') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBasesWithFeature() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'betaDashboard') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureFeature` ADD COLUMN betaDashboard TINYINT(1) NOT NULL DEFAULT 0 AFTER hasToolbox, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
