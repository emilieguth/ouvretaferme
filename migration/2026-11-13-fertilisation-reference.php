<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Les quatre tables toolboxFertilization* prennent le nom referenceToolboxFertilization* : le code d\'avant le lot ne les trouve plus sous leur ancien nom. Aucune ligne ne bouge, et le renommage inverse les rend.';

	/*
	 * Le référentiel n'a aucune colonne de structure et un seul écrivain, le script qui le repose : ses tables
	 * changent de nom sans qu'une ligne bouge, et les ids que les rendements et les matières citent restent
	 * les mêmes. Chaque module nomme son ancienne table, la nouvelle, et les index que l'ancienne a nommés
	 * d'après elle.
	 */
	private const TABLES = [
		'reference\\ToolboxFertilizationCrop' => ['toolboxFertilizationCrop', 'referenceToolboxFertilizationCrop', ['unique_0']],
		'reference\\ToolboxFertilizationMaterial' => ['toolboxFertilizationMaterial', 'referenceToolboxFertilizationMaterial', []],
		'reference\\ToolboxFertilizationSource' => ['toolboxFertilizationSource', 'referenceToolboxFertilizationSource', ['unique_0']],
		'reference\\ToolboxFertilizationYield' => ['toolboxFertilizationYield', 'referenceToolboxFertilizationYield', ['index_0']],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as [$from, $to, $indexes]) {

				if(\data\SchemaLib::hasTable($base, $from) or \data\SchemaLib::hasTable($base, $to) === FALSE) {
					return FALSE;
				}

				foreach($indexes as $index) {
					if(\data\SchemaLib::hasIndex($base, $to, $from.'_'.$index)) {
						return FALSE;
					}
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Toutes les bases sont contrôlées avant le premier renommage : un refus sur la seconde laisserait la
		// première renommée, et le code d'avant sans ses tables.
		foreach($this->getBases() as $base) {

			foreach(self::TABLES as [$from, $to]) {

				if(\data\SchemaLib::hasTable($base, $from) and \data\SchemaLib::hasTable($base, $to)) {
					throw new \Exception('`'.$base.'`.`'.$from.'` and `'.$to.'` both exist, nothing is renamed');
				}

			}

		}

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $module => [$from, $to, $indexes]) {

				if(\data\SchemaLib::hasTable($base, $from)) {
					\data\SchemaLib::exec('RENAME TABLE `'.$base.'`.`'.$from.'` TO `'.$base.'`.`'.$to.'`');
				} else if(\data\SchemaLib::hasTable($base, $to) === FALSE) {
					$this->createTable($base, $module);
				}

				foreach($indexes as $index) {

					if(\data\SchemaLib::hasIndex($base, $to, $from.'_'.$index)) {
						\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$to.'` RENAME INDEX `'.$from.'_'.$index.'` TO `'.$to.'_'.$index.'`');
					}

				}

			}

		}

	}

	// Une base qui n'a jamais porté le référentiel, comme une copie qui l'écarte, le reçoit vide sous son nouveau nom.
	private function createTable(string $base, string $module): void {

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

};
?>
