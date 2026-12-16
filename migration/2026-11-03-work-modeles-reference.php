<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le référentiel n'a aucun écrivain, et ses lignes gardent leurs ids, que `categories` cite : elles se
	 * recopient donc en SQL. Une base dont `workAction` et `workCategory` sont déjà parties dans les bases
	 * de structure n'a que le référentiel à recevoir.
	 */
	private const COLUMNS = [
		'Action' => 'name, favorite, fqn, short, color, pace, soil, categories, series, status',
		'Category' => 'name, fqn, position',
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(array_keys(self::COLUMNS) as $name) {

				if(\data\SchemaLib::hasTable($base, 'referenceWork'.$name) === FALSE) {
					return FALSE;
				}

				if(\data\SchemaLib::hasTable($base, 'work'.$name) === FALSE) {
					continue;
				}

				if($this->countModels($base, $name) > 0 or $this->isStructureNullable($base, $name)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $name => $columns) {

				$this->createTable($base, $name);

				if(\data\SchemaLib::hasTable($base, 'work'.$name)) {
					$this->moveModels($base, $name, $columns);
				}

			}

		}

	}

	private function createTable(string $base, string $name): void {

		if(\data\SchemaLib::hasTable($base, 'referenceWork'.$name)) {
			return;
		}

		$module = 'reference\\Work'.$name;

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

	private function moveModels(string $base, string $name, string $columns): void {

		$from = '`'.$base.'`.`work'.$name.'`';
		$to = '`'.$base.'`.`referenceWork'.$name.'`';

		$models = $this->countModels($base, $name);

		if($models > 0) {

			if(\data\SchemaLib::countRows($base, 'referenceWork'.$name) === 0) {
				\data\SchemaLib::exec('INSERT INTO '.$to.' (id, '.$columns.') SELECT id, '.$columns.' FROM '.$from.' WHERE structure IS NULL');
			}

			if(\data\SchemaLib::countRows($base, 'referenceWork'.$name) !== $models) {
				throw new \Exception($to.' does not hold the '.$models.' models of '.$from.', nothing is deleted');
			}

			\data\SchemaLib::exec('DELETE FROM '.$from.' WHERE structure IS NULL');

		}

		if($this->isStructureNullable($base, $name)) {
			\data\SchemaLib::exec('ALTER TABLE '.$from.' MODIFY COLUMN structure '.\data\SchemaLib::getColumnType($base, 'work'.$name, 'structure').' NOT NULL, ALGORITHM=INPLACE, LOCK=NONE');
		}

	}

	private function countModels(string $base, string $name): int {

		return (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`work'.$name.'` WHERE structure IS NULL');

	}

	private function isStructureNullable(string $base, string $name): bool {

		return \structure\Structure::model()->pdo()->select('SHOW COLUMNS FROM `'.$base.'`.`work'.$name.'` LIKE \'structure\'')->fetch()['Null'] === 'YES';

	}

};
?>
