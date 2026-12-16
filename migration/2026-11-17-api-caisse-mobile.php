<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'apiClient', 'isOfficial') === FALSE or
				\data\SchemaLib::isNullable($base, 'apiAccessToken', 'reference') === FALSE or
				\data\SchemaLib::isNullable($base, 'apiAuthCode', 'reference') === FALSE or
				\data\SchemaLib::hasTable($base, 'apiRateLimitUser') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'apiClient', 'isOfficial') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiClient ADD COLUMN isOfficial tinyint(1) NOT NULL DEFAULT 0 AFTER isPersonal, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::isNullable($base, 'apiAccessToken', 'reference') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAccessToken MODIFY reference int unsigned NULL');
			}

			if(\data\SchemaLib::isNullable($base, 'apiAuthCode', 'reference') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.apiAuthCode MODIFY reference int unsigned NULL');
			}

			if(\data\SchemaLib::hasTable($base, 'apiRateLimitUser') === FALSE) {

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
				// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['api\\RateLimitUser' => $base] + $redirected);

				try {
					new \ModuleAdministration('api\\RateLimitUser')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
