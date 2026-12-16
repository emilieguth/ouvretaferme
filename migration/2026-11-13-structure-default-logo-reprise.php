<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le script se reconnaît à ce qu'aucune structure ne porte un autre dessin que celui que ses productions et son
	 * type décident : une reprise interrompue reste donc à jouer. La démonstration n'est pas reprise ici, elle se
	 * reconstruit depuis la base commune, colonne comprise.
	 */
	public function check(): bool {

		$base = \structure\Structure::model()->getDatabase();

		if(\data\SchemaLib::hasColumn($base, 'structure', 'defaultLogo') === FALSE) {
			return FALSE;
		}

		$productions = $this->getProductions();

		foreach($this->getStructures() as $eStructure) {
			if($this->getDefaultLogo($eStructure, $productions) !== $eStructure['defaultLogo']) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/*
	 * Un producteur reçoit sa production chargée avec celles de tout le parc : `check()` se joue à chaque lecture de
	 * l'état des migrations, sur toutes les structures.
	 */
	private function getDefaultLogo(\structure\Structure $eStructure, array $productions): string {

		if($eStructure['type'] === \structure\Structure::PRODUCER) {
			return \structure\StructureLib::getDefaultLogoByProduction($productions[$eStructure['id']] ?? new \structure\Production());
		}

		return \structure\StructureLib::getDefaultLogo($eStructure);

	}

	/**
	 * La production qui donne son dessin à chaque producteur, par identifiant de structure.
	 *
	 * @return array<int, \structure\Production>
	 */
	private function getProductions(): array {

		$cProduction = \structure\StructureLib::applyDefaultLogoProduction(new \structure\ProductionModel()->select(['structure', 'fqn']))->getCollection();

		$productions = [];

		foreach($cProduction as $eProduction) {
			if(array_key_exists($eProduction['structure']['id'], $productions) === FALSE) {
				$productions[$eProduction['structure']['id']] = $eProduction;
			}
		}

		return $productions;

	}

	public function run(): void {

		// Une ligne à la fois, sans transaction autour : la table des structures reste libre pendant la reprise.
		foreach($this->getStructures() as $eStructure) {
			\structure\StructureLib::synchronizeDefaultLogo($eStructure);
		}

	}

	private function getStructures(): \Collection {

		return new \structure\StructureModel()
			->select(['id', 'type', 'communityType', 'defaultLogo'])
			->getCollection();

	}

};
?>
