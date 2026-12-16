<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les refus d'accès d'un compte connecté : la table neuve `securityRefusal`, que le code d'avant ne connaît pas.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'securityRefusal') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'securityRefusal') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur chacune
				// des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['security\\Refusal' => $base] + $redirected);

				try {
					new \ModuleAdministration('security\\Refusal')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
