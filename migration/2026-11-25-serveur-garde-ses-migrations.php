<?php
return new class extends \data\UpgradeLib {

	private const MODULE = 'migration\\History';
	private const TABLE = 'migrationHistory';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE)) {
				continue;
			}

			// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
			// fait créer dans chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules([self::MODULE => $base] + $redirected);

			try {
				new \ModuleAdministration(self::MODULE)->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
