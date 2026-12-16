<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les objectifs d'une formation deviennent une liste, une ligne par objectif dans la table neuve
	 * `learningObjective`. Le texte `learningCourse.objectives` reste en base, lu tant que
	 * `learningCourse.objectivesListedAt` est vide : elle l'est partout au déploiement, la table naît vide.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'learningObjective') === FALSE or
				\data\SchemaLib::hasColumn($base, 'learningCourse', 'objectivesListedAt') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'objectivesListedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningCourse` ADD COLUMN `objectivesListedAt` datetime DEFAULT NULL, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'learningObjective') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
				// chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['learning\\Objective' => $base] + $redirected);

				try {
					new \ModuleAdministration('learning\\Objective')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
