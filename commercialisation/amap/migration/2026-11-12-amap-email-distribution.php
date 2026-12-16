<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'remindDistributionDays') === FALSE or
				\data\SchemaLib::hasColumn($base, 'amapDistribution', 'distributionEmailedAt') === FALSE or
				\data\SchemaLib::hasTable($base, 'amapRemindStop') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'remindDistributionDays') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapConfiguration
					ADD COLUMN remindDistributionDays TINYINT UNSIGNED DEFAULT NULL AFTER emailForm,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapDistribution', 'distributionEmailedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapDistribution
					ADD COLUMN distributionEmailedAt DATETIME DEFAULT NULL AFTER dutyAlertEmailedAt,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'amapRemindStop') === FALSE) {

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la
				// redirection la fait créer dans chacune des bases de `getBases()`, démonstration comprise.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['amap\\RemindStop' => $base] + $redirected);

				try {
					new \ModuleAdministration('amap\\RemindStop')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
