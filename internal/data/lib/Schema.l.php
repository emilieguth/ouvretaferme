<?php
namespace data;

/**
 * Lire et changer un schéma par son nom de base, pour ce que le cadriciel ne sait pas faire : il recrée
 * une table, il n'engendre aucun `ALTER`. Les `doNN` des bases `structure_<id>` (`MigrateLib`) et les
 * scripts de la base commune (`UpgradeLib`) s'y adressent, et chacun dit par ces lectures s'il a déjà
 * été joué, MySQL n'ayant ni `ADD COLUMN IF NOT EXISTS` ni `ADD INDEX IF NOT EXISTS`.
 */
Class SchemaLib {

	/**
	 * Les écarts antérieurs à `MigrationSchemaSentinel`, avec la raison de chacun.
	 *
	 * ⚠️ **Cette déclaration ne se compare pas dans les deux sens**, contrairement à celles des
	 * sentinelles de `framework/dev/test/`. Elle ne décrit pas le code, qui est le même partout, mais
	 * l'état d'une base, qui diffère d'une machine à l'autre : une entrée absente ici veut seulement
	 * dire que cette machine-là a déjà joué la migration, ce qui n'est pas une dette à résorber.
	 * Elle ne peut donc qu'écarter un écart présent, jamais en exiger un.
	 *
	 * Un écart ne s'ajoute ici que s'il est antérieur au 2026-09-17. Tout ce qui arrive après passe
	 * par `migration/`, qui est la seule réponse à la question « que dois-je jouer ».
	 */
	const HERITAGE = [
		// Colonne retirée du schéma et laissée en base : le cadriciel n'a pas de retrait de colonne,
		// `rebuild()` recrée la table et ne recopie que les colonnes communes.
		'structureConfiguration' => ['vatFrequency'],
		// Tables déclarées et jamais créées sur cette base : leur paquet n'y a pas encore tourné.
		'adminAccountingStructure' => [],
		'sumup' => [],
	];

	/**
	 * Les valeurs d'enum que le schéma déclare et que la base n'a jamais eu à porter, avec la raison.
	 *
	 * Mêmes règles que `HERITAGE` : la déclaration ne se compare que dans un sens, parce qu'elle
	 * décrit l'état d'une base et non le code. Une entrée n'a sa place ici que si **aucune migration
	 * ne peut la résoudre**, c'est-à-dire si la valeur n'est jamais écrite dans cette colonne. Tout
	 * le reste est une migration à jouer, et c'est ce que le contrôle doit dire.
	 */
	const ENUM_HERITAGE = [
		// Déclarée depuis `4d299a1f2`, la création du paquet, et jamais installée : la colonne porte
		// `delivery-note` et `order-form` (36 380 et 1 467 lignes au 2026-09-29), et rien d'autre.
		// `Pdf::INVOICE` ne désigne pas une ligne de `sellingPdf`, c'est le type de rendu que
		// `PdfUi` reçoit pour composer une facture, dont le contenu vit en `PdfContent` par
		// `PdfLib::generateDocument()`. Aucune écriture ne peut donc porter la valeur, et
		// `PdfLib::delete()` la refuse explicitement. Il n'y a rien à jouer, seulement à déclarer.
		'sellingPdf.type' => ['invoice'],
	];

	/*
	 * Le schéma lu pendant `read()`, NULL en dehors : les tables par base, puis les lignes de `SHOW COLUMNS` et
	 * les index par table. `$lowerCaseTableNames` se lit à la première table.
	 */
	private static ?array $tables = NULL;
	private static ?array $columns = NULL;
	private static ?array $indexes = NULL;
	private static ?int $lowerCaseTableNames = NULL;

	/**
	 * Joue `$reader` en lisant chaque table une fois : une liste de tables par base, un `SHOW COLUMNS` et un
	 * `SHOW INDEX` par table. Rien ne se garde au-delà : le schéma change entre deux appels, et une lecture
	 * qui se dit à jour ne peut pas rendre celui d'avant. Une écriture par `exec()` pendant la lecture oublie
	 * tout ce qui a été lu, mais une écriture par un autre chemin (`ModuleAdministration`, `pdo()->exec()`)
	 * n'oublie rien : `$reader` ne fait que lire le schéma, jamais l'écrire.
	 */
	public static function read(\Closure $reader): mixed {

		if(self::$tables !== NULL) {
			return $reader();
		}

		self::forget();

		try {
			return $reader();
		} finally {
			self::$tables = NULL;
			self::$columns = NULL;
			self::$indexes = NULL;
			self::$lowerCaseTableNames = NULL;
		}

	}

	private static function forget(): void {

		self::$tables = [];
		self::$columns = [];
		self::$indexes = [];

	}

	/*
	 * Le mémo ne rend la même réponse que le `LIKE` d'origine que pour un nom sans joker (`_`, `%`, `\`) et en
	 * ASCII, chaque lecture suivant la casse de MySQL : un nom de table se compare avec sa casse, un nom de colonne
	 * sans, ce que `strtolower()` rend en ASCII. Un autre nom passe par la requête.
	 */
	private static function isPlain(string $name): bool {
		return preg_match('/^[A-Za-z0-9]+$/', $name) === 1;
	}

	public static function exec(string $query): void {

		\structure\Structure::model()->pdo()->exec($query);

		if(self::$tables !== NULL) {
			self::forget();
		}

	}

	public static function hasDatabase(string $base): bool {

		$database = \structure\Structure::model()->pdo();

		return $database->select('SHOW DATABASES LIKE \''.$base.'\'')->fetch() !== FALSE;

	}

	/**
	 * TRUE quand la base a été construite avec le schéma commun, et non seulement créée : toute base
	 * construite porte la table des utilisateurs, et une base sans elle n'a reçu que ce que des scripts
	 * y ont posé un par un.
	 */
	public static function hasCommonSchema(string $base): bool {

		return (self::hasDatabase($base) and self::hasTable($base, \user\User::model()->getTable()));

	}

	public static function hasTable(string $base, string $table): bool {

		$database = \structure\Structure::model()->pdo();

		if(self::$tables !== NULL and self::isPlain($table)) {

			self::$lowerCaseTableNames ??= (int)$database->selectUnique('SELECT @@lower_case_table_names');

			// Ailleurs que sur 0, MySQL range ou compare les noms de tables sans leur casse : la liste ne se relit
			// plus à l'identique.
			if(self::$lowerCaseTableNames === 0) {

				if(array_key_exists($base, self::$tables) === FALSE) {
					self::$tables[$base] = array_fill_keys($database->select('SHOW TABLES FROM '.$database->api->field($base))->fetchAll(\PDO::FETCH_COLUMN), TRUE);
				}

				return array_key_exists($table, self::$tables[$base]);

			}

		}

		return $database->select('SHOW TABLES FROM '.$database->api->field($base).' LIKE \''.$table.'\'')->fetch() !== FALSE;

	}

	/*
	 * Les lectures qui suivent rendent « absent » sur une table absente : un `check()` y lit une table
	 * qu'un script précédent installe, donc le script reste à jouer, alors que `SHOW COLUMNS` et `SHOW INDEX`
	 * lèveraient.
	 */
	public static function hasColumn(string $base, string $table, string $column): bool {

		return self::getColumn($base, $table, $column) !== [];

	}

	public static function isNullable(string $base, string $table, string $column): bool {

		$row = self::getColumn($base, $table, $column);

		return ($row !== [] and $row['Null'] === 'YES');

	}

	public static function getColumnType(string $base, string $table, string $column): string {

		$row = self::getColumn($base, $table, $column);

		// Un `check()` y lit une colonne qu'un script précédent installe : absente, elle ne porte aucune des
		// valeurs qu'il cherche, donc le script reste à jouer.
		return ($row === []) ? '' : $row['Type'];

	}

	public static function getColumnDefault(string $base, string $table, string $column): ?string {

		$row = self::getColumn($base, $table, $column);

		// Absente, la colonne rend NULL, qui se lit aussi « sans défaut » : un `check()` qui attend un défaut
		// reste à jouer, mais un `check()` qui en retire un se tient pour joué, ce qui vaut puisque la table que
		// posera son `.yml` n'en portera pas.
		return ($row === []) ? NULL : $row['Default'];

	}

	/**
	 * La ligne de `SHOW COLUMNS` de la colonne, vide quand la table ou la colonne manque.
	 */
	private static function getColumn(string $base, string $table, string $column): array {

		if(self::hasTable($base, $table) === FALSE) {
			return [];
		}

		$database = \structure\Structure::model()->pdo();

		if(self::$columns !== NULL and self::isPlain($column)) {

			$key = $base.'.'.$table;

			if(array_key_exists($key, self::$columns) === FALSE) {

				self::$columns[$key] = [];

				$rs = $database->select('SHOW COLUMNS FROM '.$database->api->field($base).'.'.$database->api->field($table));

				while($row = $rs->fetch()) {
					self::$columns[$key][strtolower($row['Field'])] = $row;
				}

			}

			return self::$columns[$key][strtolower($column)] ?? [];

		}

		$row = $database->select('SHOW COLUMNS FROM '.$database->api->field($base).'.'.$database->api->field($table).' LIKE \''.$column.'\'')->fetch();

		return ($row === FALSE) ? [] : $row;

	}

	public static function hasIndex(string $base, string $table, string $index): bool {

		// MySQL compare les noms d'index sans tenir compte de la casse.
		return array_key_exists(strtolower($index), array_change_key_case(self::getIndexes($base, $table)));

	}

	/**
	 * Les index de la table par nom, `PRIMARY` compris, chacun avec ses colonnes dans l'ordre de l'index.
	 *
	 * Un script retire un index par ses colonnes et non par son nom : le cadriciel nomme un index d'après sa
	 * clé dans le `.yml`, ou son rang dans une liste (`ModuleAdministration`), si bien qu'un même index porte
	 * des noms différents selon l'histoire de chaque base.
	 *
	 * @return array<string, string[]>
	 */
	public static function getIndexes(string $base, string $table): array {

		if(self::hasTable($base, $table) === FALSE) {
			return [];
		}

		if(self::$indexes === NULL) {
			return self::readIndexes($base, $table);
		}

		return self::$indexes[$base.'.'.$table] ??= self::readIndexes($base, $table);

	}

	private static function readIndexes(string $base, string $table): array {

		return array_map(fn(array $index) => array_values($index['fields']), \structure\Structure::model()->pdo()->manager->getIndexes($base, $table));

	}

	public static function countRows(string $base, string $table): int {

		$database = \structure\Structure::model()->pdo();

		return (int)$database->selectUnique('SELECT COUNT(*) FROM '.$database->api->field($base).'.'.$database->api->field($table));

	}

	/**
	 * Les modèles de la base commune, par fichier de module depuis la racine du dépôt.
	 *
	 * Les paquets de structure sont écartés : leurs tables vivent dans `structure_<id>` et se migrent
	 * seules. La liste vient de `StructureSetting`, qui évolue, et non d'une copie faite ici.
	 *
	 * @return array<string, \ModuleModel>
	 */
	public static function getCommonModels(): array {

		$packagesStructure = \structure\StructureSetting::getPackages();

		$models = [];

		foreach(glob(LIME_DIRECTORY.'/*/*/module/*.m.php') as $path) {

			$file = substr($path, strlen(LIME_DIRECTORY) + 1);

			if(preg_match('#^[^/]+/([^/]+)/module/([A-Za-z0-9]+)\.m\.php$#', $file, $match) !== 1) {
				continue;
			}

			[, $package, $entity] = $match;

			if(in_array($package, $packagesStructure)) {
				continue;
			}

			$class = '\\'.$package.'\\'.$entity;

			if(class_exists($class) === FALSE or method_exists($class, 'model') === FALSE) {
				continue;
			}

			$models[$file] = $class::model();

		}

		return $models;

	}

	/**
	 * Ce que `$models` déclarent et que leur base n'a pas (`compareSchema()`), lu en une requête par base :
	 * une par table coûterait une requête par module à chaque lecture.
	 *
	 * @param \ModuleModel[] $models
	 * @return string[]
	 */
	public static function getMissing(array $models): array {

		$database = \structure\Structure::model()->pdo();

		$real = [];

		foreach(array_unique(array_map(fn(\ModuleModel $model) => $model->getDatabase(), $models)) as $base) {

			foreach($database->query('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.columns WHERE TABLE_SCHEMA = '.$database->quote($base)) as $row) {
				$real[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row['COLUMN_TYPE'];
			}

		}

		return self::compareSchema($models, $real);

	}

	/**
	 * Les tables, les colonnes et les valeurs d'enum que `$models` déclarent et que `$real`, le type de
	 * chaque colonne installée par table et par nom, ne porte pas, en `table`, `table.colonne` et
	 * `table.colonne:valeur`, hors héritage. Une valeur d'enum compte parce qu'un élargissement est une
	 * migration comme une autre, que le nom des colonnes ne voit pas. Seul ce qui manque se voit : ni un
	 * index, ni une colonne retirée que la base garde, ni une nullabilité ou un type changés.
	 *
	 * @param \ModuleModel[] $models
	 * @return string[]
	 */
	public static function compareSchema(array $models, array $real): array {

		$missing = [];

		foreach($models as $model) {

			$table = $model->getTable();

			if(array_key_exists($table, $real) === FALSE) {

				if(array_key_exists($table, self::HERITAGE) === FALSE) {
					$missing[] = $table;
				}

				continue;

			}

			foreach($model->getProperties() as $property) {

				if(array_key_exists($property, $real[$table]) === FALSE) {
					$missing[] = $table.'.'.$property;
					continue;
				}

				// Le cadriciel n'installe en `enum(...)` que les enums : un `set` devient un masque de bits.
				if($model->getPropertyType($property) !== 'enum' or str_starts_with($real[$table][$property], 'enum(') === FALSE) {
					continue;
				}

				// `information_schema` rend le type tel que MySQL l'a stocké, soit enum('a','b') : les valeurs
				// se relisent entre apostrophes, une apostrophe interne étant doublée.
				preg_match_all("/'((?:[^']|'')*)'/", $real[$table][$property], $match);

				$installed = array_map(fn(string $value) => str_replace("''", "'", $value), $match[1]);

				foreach(array_diff($model->getPropertyEnum($property), $installed, self::ENUM_HERITAGE[$table.'.'.$property] ?? []) as $value) {
					$missing[] = $table.'.'.$property.':'.$value;
				}

			}

		}

		sort($missing);

		return $missing;

	}

	/**
	 * L'envers de `compareSchema()` : les tables et les colonnes que `$real` porte et qu'aucun de `$models` ne
	 * déclare, en `table` et `table.colonne`. Une colonne retirée que la base garde par `HERITAGE` n'en est pas.
	 *
	 * @param \ModuleModel[] $models
	 * @return string[]
	 */
	public static function compareExtra(array $models, array $real): array {

		$declared = [];

		foreach($models as $model) {
			$declared[$model->getTable()] = $model->getProperties();
		}

		$extra = [];

		foreach($real as $table => $columns) {

			if(array_key_exists($table, $declared) === FALSE) {
				$extra[] = $table;
				continue;
			}

			foreach(array_diff(array_keys($columns), $declared[$table], self::HERITAGE[$table] ?? []) as $column) {
				$extra[] = $table.'.'.$column;
			}

		}

		sort($extra);

		return $extra;

	}

}
