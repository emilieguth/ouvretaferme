<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le niveau de départ d'un stagiaire, objectif par objectif, dans la table neuve
	 * `learningObjectiveAnswer`, son cran dans la colonne `rating`. Elle naît vide : aucune reprise.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningObjectiveAnswer', 'rating') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'learningObjectiveAnswer')) {
				continue;
			}

			// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
			// chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['learning\\ObjectiveAnswer' => $base] + $redirected);

			try {
				new \ModuleAdministration('learning\\ObjectiveAnswer')->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
