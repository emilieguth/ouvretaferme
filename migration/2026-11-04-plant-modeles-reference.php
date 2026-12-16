<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le référentiel n'a aucun écrivain à part ses scripts de révision et le cron des critères, et ses lignes gardent leurs
	 * ids, que 1,2 million de copies et les projections citent : elles se recopient donc en SQL, et les citations restent
	 * telles quelles. Seule `toolboxCompositionSpecies` se réécrit, parce qu'une colonne ne peut pas viser deux tables.
	 */
	private const COLUMNS = 'name, fqn, aliases, tagsAccepted, color, family, storage, cycle, organ, usageVegetable, usageFruit, usageSmallFruit, usageFlower, usageAromatic, usageMushroom, usageField, status, criteria, createdAt';
	private const MODELS = 'structure IS NULL';

	/*
	 * Un id de modèle ne doit jamais coïncider avec celui d'une copie : `NoteTargetLib::getByIds()` et le plan de
	 * composition lisent les deux tables sur la même valeur, et prendraient l'un pour l'autre. Les modèles déplacés gardent
	 * leurs ids, uniques puisqu'ils viennent de la table des copies ; les suivants partent de ce plancher, loin devant elle.
	 */
	private const ID_FLOOR = 1000000000;

	/*
	 * Ce que `referencePlant` ne porte pas ou exige : une valeur posée sur un modèle se perdrait au DELETE, et un vide
	 * ferait échouer l'INSERT sur une colonne obligatoire.
	 */
	private const LOST = [
		'reference' => 'reference IS NOT NULL',
		'vignette' => 'vignette IS NOT NULL',
		'plantsSafetyMargin' => 'plantsSafetyMargin IS NOT NULL',
		'seedsSafetyMargin' => 'seedsSafetyMargin IS NOT NULL',
		'crateWeight' => 'crateWeight IS NOT NULL',
		'fqn' => 'fqn IS NULL OR LENGTH(fqn) != CHAR_LENGTH(fqn)',
		'storage' => 'storage IS NULL',
	];

	// Les colonnes retypées vers `reference\Plant` : une valeur qui ne viserait pas un modèle lirait un élément vide.
	private const RETYPED = [
		['plant', 'reference'],
		['referencePlantVariety', 'plant'],
		['referencePlantVarietyName', 'plant'],
		['referencePlantPathogen', 'plant'],
		['aggregateCalendar', 'plant'],
		['aggregateCompositionItem', 'plant'],
		['aggregateCultivation', 'plant'],
		['aggregateCultivationVariety', 'plant'],
		['aggregatePrice', 'plant'],
		['aggregateSale', 'plant'],
		['aggregateSaleTotal', 'plant'],
		['aggregateVegetableSpecies', 'plant'],
		['quotation', 'plant'],
		['toolboxFertilizationCrop', 'plant'],
	];

	// Les colonnes qui restent vers `plant\Plant` : une valeur qui viserait un modèle lirait un élément vide après le DELETE.
	private const KEPT = [
		['plantForecast', 'plant'],
		['plantSize', 'plant'],
		['plantVariety', 'plant'],
		['sequenceCrop', 'plant'],
		['sequenceFlow', 'plant'],
		['sequenceSlice', 'plant'],
		['seriesCultivation', 'plant'],
		['seriesTask', 'plant'],
		['seriesTimesheet', 'plant'],
		['seriesRepeat', 'plant'],
		['seriesSlice', 'plant'],
		['product', 'plant'],
		['productStockBookmark', 'plant'],
		['structureMember', 'viewPlanningPlant'],
		['analyzeReport', 'plant'],
	];

	private const SPECIES_UNIQUE = 'toolboxCompositionSpecies_unique_1';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'referencePlant') === FALSE or
				$this->getNextId($base) < self::ID_FLOOR
			) {
				return FALSE;
			}

			// `plant` part dans les bases de structure, et ce script se relit encore après son départ.
			if(
				\data\SchemaLib::hasTable($base, 'plant') and
				($this->countModels($base) > 0 or str_contains($this->getStructureColumn($base), 'NOT NULL') === FALSE)
			) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasTable($base, 'toolboxCompositionSpecies') and
				(
					\data\SchemaLib::hasColumn($base, 'toolboxCompositionSpecies', 'plantReference') === FALSE or
					\data\SchemaLib::hasIndex($base, 'toolboxCompositionSpecies', self::SPECIES_UNIQUE) === FALSE
				)
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Toutes les bases sont contrôlées avant la première écriture, qui ne se reprendrait pas sur un refus de la suivante.
		foreach($this->getBases() as $base) {
			$this->refuse($base);
		}

		foreach($this->getBases() as $base) {

			// La table neuve se remplit dès sa création : vide, elle ferait naître une structure sans aucune espèce
			// (`PlantLib::duplicateForStructure()`), sans erreur. L'ALTER plus long passe donc avant elle.
			$this->prepareSpecies($base);
			$this->createTable($base);

			if(\data\SchemaLib::hasTable($base, 'plant')) {
				$this->copyModels($base);
				$this->moveSpecies($base);
				$this->deleteModels($base);
				$this->closeStructure($base);
			}

			if($this->getNextId($base) < self::ID_FLOOR) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`referencePlant` AUTO_INCREMENT = '.self::ID_FLOOR.', ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	private function refuse(string $base): void {

		if(\data\SchemaLib::hasTable($base, 'plant') === FALSE or $this->countModels($base) === 0) {
			return;
		}

		$from = '`'.$base.'`.`plant`';

		// `plant_unique_0 (structure, name)` ne protège pas une structure NULL, et la table neuve refuse les doublons.
		foreach(['fqn', 'name COLLATE utf8mb4_general_ci'] as $column) {

			$duplicates = $this->count('SELECT COUNT(*) FROM (SELECT 1 FROM '.$from.' WHERE '.self::MODELS.' GROUP BY '.$column.' HAVING COUNT(*) > 1) t');

			if($duplicates > 0) {
				throw new \Exception($from.' has '.$duplicates.' duplicate values of '.$column.' among its models, nothing is written');
			}

		}

		foreach(self::LOST as $column => $condition) {

			$lost = $this->count('SELECT COUNT(*) FROM '.$from.' WHERE '.self::MODELS.' AND '.$condition);

			if($lost > 0) {
				throw new \Exception($from.' has '.$lost.' models that fail on '.$column.' ('.$condition.'), nothing is written');
			}

		}

		foreach(self::RETYPED as [$table, $column]) {

			if($this->hasColumn($base, $table, $column) === FALSE) {
				continue;
			}

			$other = $this->count('
				SELECT COUNT(*)
				FROM `'.$base.'`.`'.$table.'` t
				LEFT JOIN '.$from.' p ON p.id = t.`'.$column.'`
				WHERE t.`'.$column.'` IS NOT NULL AND (p.id IS NULL OR p.structure IS NOT NULL)
			');

			if($other > 0) {
				throw new \Exception($table.'.'.$column.' has '.$other.' rows that do not cite a model, nothing is written');
			}

		}

		foreach(self::KEPT as [$table, $column]) {

			if($this->hasColumn($base, $table, $column) === FALSE) {
				continue;
			}

			$models = $this->count('
				SELECT COUNT(*)
				FROM `'.$base.'`.`'.$table.'` t
				INNER JOIN '.$from.' p ON p.id = t.`'.$column.'`
				WHERE p.structure IS NULL
			');

			if($models > 0) {
				throw new \Exception($table.'.'.$column.' has '.$models.' rows that cite a model and would read nothing, nothing is written');
			}

		}

		if(\data\SchemaLib::hasTable($base, 'toolboxCompositionSpecies')) {
			$this->refuseSpecies($base);
		}

	}

	/*
	 * Chaque ligne cite un modèle ou une espèce propre, sans référence, de la structure de son plan. Une autre ligne
	 * resterait dans `plant` sans que personne ne l'ait voulu.
	 */
	private function refuseSpecies(string $base): void {

		$total = $this->count('SELECT COUNT(*) FROM `'.$base.'`.`toolboxCompositionSpecies` WHERE plant IS NOT NULL');

		$models = $this->count('
			SELECT COUNT(*)
			FROM `'.$base.'`.`toolboxCompositionSpecies` s
			INNER JOIN `'.$base.'`.`plant` p ON p.id = s.plant
			WHERE p.structure IS NULL
		');

		$owned = $this->count('
			SELECT COUNT(*)
			FROM `'.$base.'`.`toolboxCompositionSpecies` s
			INNER JOIN `'.$base.'`.`toolboxCompositionPlan` c ON c.id = s.plan
			INNER JOIN `'.$base.'`.`plant` p ON p.id = s.plant
			WHERE p.structure = c.structure AND p.reference IS NULL
		');

		if($models + $owned !== $total) {
			throw new \Exception('toolboxCompositionSpecies has '.$total.' rows for '.$models.' models and '.$owned.' owned species, nothing is written');
		}

	}

	private function createTable(string $base): void {

		if(\data\SchemaLib::hasTable($base, 'referencePlant')) {
			return;
		}

		// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
		// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
		$redirected = \ModuleModel::getRedirectedModules();
		\ModuleModel::redirectModules(['reference\\Plant' => $base] + $redirected);

		try {
			new \ModuleAdministration('reference\\Plant')->init();
		} finally {
			\ModuleModel::redirectModules($redirected);
		}

	}

	private function prepareSpecies(string $base): void {

		if(\data\SchemaLib::hasTable($base, 'toolboxCompositionSpecies') === FALSE) {
			return;
		}

		if(\data\SchemaLib::hasColumn($base, 'toolboxCompositionSpecies', 'plantReference') === FALSE) {
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`toolboxCompositionSpecies` ADD `plantReference` int unsigned DEFAULT NULL AFTER `plant`, MODIFY `plant` int unsigned DEFAULT NULL');
		}

	}

	private function copyModels(string $base): void {

		$models = $this->countModels($base);

		if($models === 0) {
			return;
		}

		$from = '`'.$base.'`.`plant`';
		$to = '`'.$base.'`.`referencePlant`';

		if(\data\SchemaLib::countRows($base, 'referencePlant') === 0) {
			\data\SchemaLib::exec('INSERT INTO '.$to.' (id, '.self::COLUMNS.') SELECT id, '.self::COLUMNS.' FROM '.$from.' WHERE '.self::MODELS);
		}

		if(\data\SchemaLib::countRows($base, 'referencePlant') !== $models) {
			throw new \Exception($to.' does not hold the '.$models.' models of '.$from.', nothing is deleted');
		}

	}

	private function moveSpecies(string $base): void {

		if(\data\SchemaLib::hasTable($base, 'toolboxCompositionSpecies') === FALSE) {
			return;
		}

		$table = '`'.$base.'`.`toolboxCompositionSpecies`';

		$total = \data\SchemaLib::countRows($base, 'toolboxCompositionSpecies');

		\data\SchemaLib::exec('
			UPDATE '.$table.' s
			INNER JOIN `'.$base.'`.`referencePlant` r ON r.id = s.plant
			SET s.plantReference = s.plant, s.plant = NULL
		');

		$alone = $this->count('SELECT COUNT(*) FROM '.$table.' WHERE (plant IS NULL) != (plantReference IS NOT NULL)');

		if($alone > 0 or \data\SchemaLib::countRows($base, 'toolboxCompositionSpecies') !== $total) {
			throw new \Exception($table.' has '.$alone.' rows without exactly one of plant and plantReference, nothing is deleted');
		}

		if(\data\SchemaLib::hasIndex($base, 'toolboxCompositionSpecies', self::SPECIES_UNIQUE) === FALSE) {
			\data\SchemaLib::exec('ALTER TABLE '.$table.' ADD UNIQUE KEY `'.self::SPECIES_UNIQUE.'` (`plan`, `plantReference`, `name`)');
		}

	}

	private function deleteModels(string $base): void {

		if($this->countModels($base) > 0) {
			\data\SchemaLib::exec('DELETE FROM `'.$base.'`.`plant` WHERE '.self::MODELS);
		}

	}

	private function closeStructure(string $base): void {

		if(str_contains($this->getStructureColumn($base), 'NOT NULL') === FALSE) {
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`plant` MODIFY `structure` int unsigned NOT NULL, ALGORITHM=INPLACE, LOCK=NONE');
		}

	}

	private function getStructureColumn(string $base): string {

		$create = \structure\Structure::model()->pdo()->select('SHOW CREATE TABLE `'.$base.'`.`plant`')->fetch()['Create Table'];

		preg_match('/`structure` [^\n]*/', $create, $match);

		return $match[0];

	}

	// `SHOW CREATE TABLE` rend la valeur à jour, là où `information_schema.TABLES` rend celle de son cache.
	private function getNextId(string $base): int {

		$create = \structure\Structure::model()->pdo()->select('SHOW CREATE TABLE `'.$base.'`.`referencePlant`')->fetch()['Create Table'];

		return preg_match('/AUTO_INCREMENT=([0-9]+)/', $create, $match) ? (int)$match[1] : 1;

	}

	private function countModels(string $base): int {

		return $this->count('SELECT COUNT(*) FROM `'.$base.'`.`plant` WHERE '.self::MODELS);

	}

	private function hasColumn(string $base, string $table, string $column): bool {

		return \data\SchemaLib::hasTable($base, $table) and \data\SchemaLib::hasColumn($base, $table, $column);

	}

	private function count(string $query): int {

		return (int)\structure\Structure::model()->pdo()->selectUnique($query);

	}

};
?>
