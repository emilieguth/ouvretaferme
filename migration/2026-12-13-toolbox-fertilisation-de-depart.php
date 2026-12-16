<?php
return new class extends \data\UpgradeLib {

	private const MODULES = [
		'referenceToolboxFertilizationSource' => 'reference\\ToolboxFertilizationSource',
		'referenceToolboxFertilizationCrop' => 'reference\\ToolboxFertilizationCrop',
		'referenceToolboxFertilizationYield' => 'reference\\ToolboxFertilizationYield',
		'referenceToolboxFertilizationMaterial' => 'reference\\ToolboxFertilizationMaterial',
	];

	// Le référentiel du calculateur des besoins en fertilisation, que la production a reçu par un
	// script de `page/configure/` et qu'une installation tirée de la copie publique ne reçoit pas :
	// le script n'est pas publié, et la copie de la démonstration écarte les quatre tables. Le contrôle compte les
	// lignes au lieu de lire le schéma, les tables arrivant créées et vides avec l'archive. Aucune colonne n'est lue :
	// un script plus récent peut en changer sans gêner celui-ci.
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->hasEmptyTable($base)) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if($this->hasEmptyTable($base) === FALSE) {
				continue;
			}

			// `init()` et `seedReference()` visent la base de leur modèle, toujours la base commune : la redirection
			// les fait porter sur chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(array_fill_keys(array_values(self::MODULES), $base) + $redirected);

			try {

				foreach(self::MODULES as $table => $module) {

					if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
						new \ModuleAdministration($module)->init();
					}

				}

				// Le référentiel se repose en entier, comme le fait le script de la production : aucun écran ne saisit
				// ces tables, le fichier figé est tout leur contenu, et une table vide parmi les quatre laisserait le
				// calculateur sans espèce ou sans matière.
				$counts = \toolbox\FertilizationLib::seedReference(\toolbox\FertilizationLib::getReference());

				if($counts['missing'] !== [] or $counts['unused'] !== []) {
					throw new \Exception('Référentiel de fertilisation non écrit, espèces partagées introuvables : '.implode(', ', $counts['missing']).' ; oxydes de la LfL sans place : '.implode(', ', $counts['unused']));
				}

			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

	private function hasEmptyTable(string $base): bool {

		foreach(array_keys(self::MODULES) as $table) {

			if(
				\data\SchemaLib::hasTable($base, $table) === FALSE or
				\data\SchemaLib::countRows($base, $table) === 0
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

};
?>
