<?php
return new class extends \data\UpgradeLib {

	/*
	 * La table neuve des codes envoyés par e-mail à un compte, commune à tous leurs usages (télécharger une archive,
	 * demander la suppression du compte). Aucune table existante ne change.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'userMailCode') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'userMailCode') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
				// chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['user\\MailCode' => $base] + $redirected);

				try {
					new \ModuleAdministration('user\\MailCode')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
