<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapContractExclusion') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapContractExclusion') === FALSE) {

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la
				// redirection la fait créer dans chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['amap\\ContractExclusion' => $base] + $redirected);

				try {
					new \ModuleAdministration('amap\\ContractExclusion')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
