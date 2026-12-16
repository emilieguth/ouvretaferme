<?php
return new class extends \data\UpgradeLib {

	/*
	 * La table neuve des demandes d'archive. Aucune table existante ne change : le code d'avant ne la lit pas.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'portabilityRequest') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'portabilityRequest') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
				// chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['portability\\Request' => $base] + $redirected);

				try {
					new \ModuleAdministration('portability\\Request')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
