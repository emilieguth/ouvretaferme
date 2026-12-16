<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'learningCourse', 'checks') === FALSE or
				\data\SchemaLib::hasTable($base, 'learningRequirement') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'checks') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD COLUMN checks int unsigned NOT NULL DEFAULT \'0\' AFTER prerequisites, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'learningRequirement')) {
				continue;
			}

			// `init()` crée la table dans la base de son modèle, toujours la base commune : la
			// redirection la fait créer dans chacune des bases de `getBases()`, démonstration comprise.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['learning\\Requirement' => $base] + $redirected);

			try {
				new \ModuleAdministration('learning\\Requirement')->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
