<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasTable($base, 'referenceMapDecorUpload') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'referenceMapDecorUpload')) {
				continue;
			}

			// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
			// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['reference\\MapDecorUpload' => $base] + $redirected);

			try {
				new \ModuleAdministration('reference\\MapDecorUpload')->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
