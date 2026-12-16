<?php
return new class extends \data\UpgradeLib {

	const TABLES = ['toolboxCompositionPlan', 'toolboxCompositionSpecies', 'toolboxCompositionFormula', 'toolboxCompositionWeek', 'toolboxCompositionLine', 'toolboxEquipment', 'toolboxEquipmentReading', 'toolboxGauge', 'toolboxMaintenance', 'toolboxMaintenanceConfiguration', 'toolboxMaintenanceDone', 'toolboxRain', 'toolboxWaterConfiguration', 'toolboxWaterMeter', 'toolboxWaterReading', 'toolboxFavorite'];

	// Les tailles, semaines et lignes d'un plan de paniers suivent leur plan, et `toolboxFavorite` n'a plus de lecteur depuis le
	// lot 8-6c1 (1/3) : aucune n'est recopiée par structure, donc aucune ne se contrôle structure par structure.
	const TABLES_UNCHECKED = ['toolboxCompositionFormula', 'toolboxCompositionWeek', 'toolboxCompositionLine', 'toolboxFavorite'];

	const IRREVERSIBLE = 'Les seize tables communes de la boite à outils, avec leurs lignes, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// `do320` recopie ces tables dans la base de chaque structure : avant lui, elles sont la seule copie.
		if(\data\MigrateLib::VERSION < 320) {
			throw new \Exception('MigrateLib::VERSION is '.\data\MigrateLib::VERSION.', under 320 which copies these tables into the structure databases, nothing is deleted');
		}

		// `data/upgrade` joue les scripts avant les `doNN` : sur un parc en retard, ce script refuserait donc
		// toujours, et la suite n'atteindrait jamais la recopie qu'il attend.
		\data\MigrateLib::all();

		// Toutes les structures sont contrôlées avant le premier DROP, qui ne se reprendrait pas sur un refus de la suivante.
		$missing = $this->getMissing(first($this->getBases()));

		if($missing !== []) {
			throw new \Exception('Structures still read these common tables: '.implode(', ', array_slice($missing, 0, 20)).(count($missing) > 20 ? ' and '.(count($missing) - 20).' others' : '').', nothing is deleted');
		}

		// La démonstration recopie ces modules dans ses propres bases de structure (`DemoLib::createTables()`) :
		// ses tables communes ne sont lues par rien, et sa reconstruction ne les repose pas.
		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`'.$table.'`');
				}

			}

		}

	}

	/**
	 * Les structures qui portent encore une ligne commune sans l'avoir dans leur base : sous la version 3200,
	 * ou sans la table. Les lignes divergent légitimement depuis la recopie, elles ne se comptent donc pas.
	 * Une structure supprimée n'a plus rien à lire. En dev, une structure sans base est ignorée, une copie
	 * anonymisée n'en portant qu'une partie ; ailleurs, elle refuse.
	 *
	 * @return string[]
	 */
	private function getMissing(string $base): array {

		$tablesByStructure = [];

		foreach(array_diff(self::TABLES, self::TABLES_UNCHECKED) as $table) {

			if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
				continue;
			}

			$ids = \structure\Structure::model()->pdo()
				->select('SELECT DISTINCT structure FROM `'.$base.'`.`'.$table.'` WHERE structure IS NOT NULL')
				->fetchAll(\PDO::FETCH_COLUMN);

			foreach($ids as $id) {
				$tablesByStructure[(int)$id][] = $table;
			}

		}

		$missing = [];

		foreach($tablesByStructure as $id => $tables) {

			$eStructure = \structure\StructureLib::getById($id, ['id', 'version']);

			if($eStructure->empty()) {
				continue;
			}

			$database = \structure\StructureSetting::getDatabaseName($eStructure);

			if(\data\SchemaLib::hasDatabase($database) === FALSE) {

				if(LIME_ENV !== ENV_DEV) {
					$missing[] = '#'.$id.' (no database)';
				}

				continue;

			}

			if($eStructure['version'] < 3200) {
				$missing[] = '#'.$id.' (version '.$eStructure['version'].')';
				continue;
			}

			foreach($tables as $table) {

				if(\data\SchemaLib::hasTable($database, $table) === FALSE) {
					$missing[] = '#'.$id.' ('.$table.')';
				}

			}

		}

		return $missing;

	}

};
?>
