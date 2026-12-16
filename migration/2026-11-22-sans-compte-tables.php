<?php
return new class extends \data\UpgradeLib {

	private const MODULES = [
		'network\\Person' => 'networkPerson',
		'network\\Producer' => 'networkProducer',
		'network\\ProducerPerson' => 'networkProducerPerson',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::MODULES as $table) {

				if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach(self::MODULES as $module => $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					continue;
				}

				// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
				// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules([$module => $base] + $redirected);

				try {
					new \ModuleAdministration($module)->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
