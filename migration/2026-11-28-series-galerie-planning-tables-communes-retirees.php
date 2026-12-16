<?php
return new class extends \data\UpgradeLib {

	const TABLES = ['series', 'seriesComment', 'seriesCultivation', 'seriesHarvest', 'seriesHistory', 'seriesPlace', 'seriesRepeat', 'seriesSlice', 'seriesTask', 'seriesTimesheet', 'galleryPhoto', 'planningDue', 'planningReminder'];

	// `do337` recopie les lignes telles quelles : une base qui ne porte aucune des dernières lignes communes de sa structure
	// n'a pas reçu la copie. Une ligne se reconnaît à son identifiant et à sa date, une base créée vide après la recopie
	// numérotant depuis 1 dans les tables où le parc entier compte encore peu de lignes (rappels, photos, répétitions).
	const SAMPLE = 50;

	// La colonne lue avec l'identifiant, par table ; `seriesSlice`, sans date, ne sert pas de preuve.
	const PROOF = [
		'series' => 'createdAt',
		'seriesTask' => 'createdAt',
		'seriesTimesheet' => 'createdAt',
		'seriesHarvest' => 'createdAt',
		'seriesCultivation' => 'createdAt',
		'seriesPlace' => 'createdAt',
		'seriesComment' => 'createdAt',
		'seriesRepeat' => 'createdAt',
		'seriesHistory' => 'date',
		'galleryPhoto' => 'createdAt',
		'planningDue' => 'createdAt',
		'planningReminder' => 'createdAt',
	];

	const IRREVERSIBLE = 'Les treize tables communes des séries, des photos et du planning, avec leurs lignes, sur la base commune et la démonstration';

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

		// `do337` recopie ces tables dans la base de chaque structure : avant lui, elles sont la seule copie.
		if(\data\MigrateLib::VERSION < 337) {
			throw new \Exception('MigrateLib::VERSION is '.\data\MigrateLib::VERSION.', under 337 which copies these tables into the structure databases, nothing is deleted');
		}

		// `data/upgrade` joue les scripts avant les `doNN` : sur un parc en retard, ce script refuserait donc
		// toujours, et la suite n'atteindrait jamais la recopie qu'il attend.
		\data\MigrateLib::all();

		// Toutes les structures sont contrôlées avant le premier DROP, qui ne se reprendrait pas sur un refus de la suivante.
		['missing' => $missing, 'rows' => $rows] = $this->compare(first($this->getBases()));

		foreach($rows as $table => ['common' => $common, 'bases' => $bases, 'different' => $different]) {
			echo $table.' : '.$common.' lignes communes, '.$bases.' dans les bases de ces structures, '.$different.' structures dont le compte diffère'."\n";
		}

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
	 * Les structures qui portent une ligne commune sans l'avoir dans leur base, et les comptes de chaque table.
	 *
	 * Une structure manque sous la version 3370, sans l'une des tables, ou quand sa base ne porte aucun des
	 * derniers identifiants communs de ses tables. Les comptes divergent légitimement depuis la recopie, chaque
	 * ligne écrite ou supprimée depuis ne vivant que dans la base : ils se rendent sans refuser, l'égalité au
	 * moment de la copie étant celle que `do337` a vérifiée. Une structure supprimée n'a plus rien à lire. En dev,
	 * une structure sans base est ignorée, une copie anonymisée n'en portant qu'une partie ; ailleurs, elle refuse.
	 *
	 * @return array{missing: string[], rows: array<string, array{common: int, bases: int, different: int}>}
	 */
	private function compare(string $base): array {

		$database = \structure\Structure::model()->pdo();

		$countsByStructure = [];
		$rows = [];

		foreach(self::TABLES as $table) {

			$rows[$table] = ['common' => 0, 'bases' => 0, 'different' => 0];

			if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
				continue;
			}

			$counts = $database
				->select('SELECT structure, COUNT(*) FROM `'.$base.'`.`'.$table.'` WHERE structure IS NOT NULL GROUP BY structure')
				->fetchAll(\PDO::FETCH_KEY_PAIR);

			foreach($counts as $id => $count) {
				$countsByStructure[(int)$id][$table] = (int)$count;
			}

		}

		$missing = [];

		foreach($countsByStructure as $id => $counts) {

			$eStructure = \structure\StructureLib::getById($id, ['id', 'version']);

			if($eStructure->empty()) {
				continue;
			}

			$structureBase = \structure\StructureSetting::getDatabaseName($eStructure);

			if(\data\SchemaLib::hasDatabase($structureBase) === FALSE) {

				if(LIME_ENV !== ENV_DEV) {
					$missing[] = '#'.$id.' (no database)';
				}

				continue;

			}

			if($eStructure['version'] < 3370) {
				$missing[] = '#'.$id.' (version '.$eStructure['version'].')';
				continue;
			}

			$tablesAbsent = array_filter(array_keys($counts), fn(string $table) => \data\SchemaLib::hasTable($structureBase, $table) === FALSE);

			if($tablesAbsent !== []) {
				$missing[] = '#'.$id.' ('.implode(', ', $tablesAbsent).')';
				continue;
			}

			$copied = FALSE;

			foreach($counts as $table => $count) {

				$inBase = \data\SchemaLib::countRows($structureBase, $table);

				$rows[$table]['common'] += $count;
				$rows[$table]['bases'] += $inBase;

				if($inBase !== $count) {
					$rows[$table]['different']++;
				}

				if($copied === FALSE and $inBase > 0 and array_key_exists($table, self::PROOF)) {
					$copied = $this->hasCopy($base, $structureBase, $table, $id);
				}

			}

			if($copied === FALSE) {
				$missing[] = '#'.$id.' (no common row in its database)';
			}

		}

		return ['missing' => $missing, 'rows' => $rows];

	}

	/**
	 * TRUE quand la base de la structure porte au moins une des dernières lignes communes de la table, même identifiant et
	 * même date. Deux requêtes, une par base : une requête ne lit jamais la base commune et celle d'une structure ensemble.
	 */
	private function hasCopy(string $base, string $structureBase, string $table, int $id): bool {

		$database = \structure\Structure::model()->pdo();
		$column = self::PROOF[$table];

		$common = $database
			->select('SELECT id, `'.$column.'` FROM `'.$base.'`.`'.$table.'` WHERE structure = '.$id.' ORDER BY id DESC LIMIT '.self::SAMPLE)
			->fetchAll(\PDO::FETCH_KEY_PAIR);

		if($common === []) {
			return FALSE;
		}

		$copied = $database
			->select('SELECT id, `'.$column.'` FROM `'.$structureBase.'`.`'.$table.'` WHERE id IN ('.implode(', ', array_map(intval(...), array_keys($common))).')')
			->fetchAll(\PDO::FETCH_KEY_PAIR);

		foreach($copied as $copiedId => $value) {

			if($value !== NULL and $value === $common[$copiedId]) {
				return TRUE;
			}

		}

		return FALSE;

	}

};
?>
