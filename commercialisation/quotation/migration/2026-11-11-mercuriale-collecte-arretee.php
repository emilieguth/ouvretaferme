<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'quotationCollect', 'arrestedAt') === FALSE or
				\data\SchemaLib::hasTable($base, 'quotationCollectStructure') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'quotationCollect', 'arrestedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCollect
					ADD COLUMN arrestedAt DATETIME DEFAULT NULL AFTER closedAt,
					ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'quotationCollectStructure') === FALSE) {

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la
				// redirection la fait créer dans chacune des bases de `getBases()`, démonstration comprise.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['quotation\\CollectStructure' => $base] + $redirected);

				try {
					new \ModuleAdministration('quotation\\CollectStructure')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
