<?php
namespace data;

/**
 * Les règles d'anonymisation, que lisent la copie nocturne de la démonstration (`\structure\DemoLib`)
 * et l'export d'une copie de structure (`\portability\ExportLib`) pour ne rien emporter en clair
 * qui nomme une personne ou porte un secret.
 *
 * Le contrat tient dans `AnonymizeSetting` et dans le `Data.o.php` de chaque package qui déclare ses
 * propres colonnes (`getAnonymizeRules()`) : chaque colonne d'un type qui peut porter une donnée
 * personnelle ou un secret y a sa règle, et `AnonymizeSentinel` fait échouer toute colonne ajoutée sans
 * règle. Ce Lib ne connaît aucune colonne par son nom : il lit la déclaration et le schéma.
 *
 * Il compose et il lit, il n'écrit rien : ses expressions se posent dans le `SELECT` ou l'`UPDATE` de
 * l'appelant, qui garde seul la décision d'écrire et la base où il écrit.
 */
class AnonymizeLib {

	use \Notifiable;

	/**
	 * Les types de propriété qui se déclarent : ce sont ceux qui peuvent porter un texte libre, une
	 * adresse, un jeton, une position ou une adresse de page (`fqn`, que les boutiques et les groupes
	 * forment sur leur nom). Les autres (identifiants, délégués, dates, montants, enums, booléens) ne
	 * disent en général rien d'une personne et se gardent, sauf quand une règle de `getRules()` en
	 * nomme une, comme une date de naissance.
	 */
	const TYPES_DECLARED = ['text', 'editor', 'json', 'email', 'url', 'ipv', 'binary', 'sid', 'point', 'polygon', 'fqn'];

	/**
	 * Les motifs qu'aucune colonne gardée en clair ne doit plus porter hors de la 7 et des comptes
	 * gardés, en expression régulière de MySQL, et un exemple de chacun pour la ligne témoin. Une
	 * colonne en `KEEP` qui en porte un a été mal classée, sauf si sa règle l'accepte.
	 *
	 * L'adresse ne commence qu'en tête ou après un caractère qui ne peut pas en faire partie : sans
	 * cette borne, le moteur reprend la suite de caractères à chacune de ses positions, et une liste
	 * de quelques milliers d'identifiants dépasse la limite de temps de MySQL, qui arrête la requête.
	 */
	const RESIDUES = [
		AnonymizeSetting::RESIDUE_EMAIL => ['(^|[^[:alnum:]._%+-])[[:alnum:]._%+-]+@[[:alnum:].-]+\\.[[:alpha:]]{2,}', 'paul.martin@exemple.fr'],
		AnonymizeSetting::RESIDUE_PHONE => ['(^|[^0-9])(0|\\+33 ?)[1-9]([ .-]?[0-9]{2}){4}([^0-9]|$)', 'Appeler le 06 12 34 56 78 avant'],
		AnonymizeSetting::RESIDUE_IBAN => ['FR[0-9]{2}( ?[0-9A-Z]){23}', 'FR76 3000 6000 0112 3456 7890 189'],
		AnonymizeSetting::RESIDUE_SIRET => ['(^|[^0-9])[0-9]{14}([^0-9]|$)', 'SIRET 00000000100010'],
	];

	/**
	 * La partie non numérique d'un compte se remplace sur au plus ce nombre de caractères, chacun tiré
	 * d'un octet de SHA-512 : une valeur plus longue ressort raccourcie. Un caractère par octet, et non
	 * un morceau converti en base 36 d'un coup, dont le premier chiffre est presque toujours 1 ou 2.
	 */
	private const ACCOUNT_SUFFIX_MAX = 32;

	/** Les caractères d'une empreinte de compte. */
	private const ACCOUNT_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

	/**
	 * La partie non numérique d'un compte se remplace sur au moins ce nombre de caractères : sur un ou
	 * deux, 36 ou 1 296 valeurs possibles, une structure aux centaines de comptes de tiers en verrait
	 * deux se confondre presque à chaque sel, et le tirage échouerait.
	 */
	private const ACCOUNT_SUFFIX_MIN = 4;

	/**
	 * Les modules d'une des deux familles de bases, par classe.
	 *
	 * La famille se lit dans `StructureSetting::getPackages()` : un package qui y figure vit dans
	 * `structure_<id>`, tous les autres dans la base commune. Un module sans `model()` (élément sans
	 * table) n'a rien à anonymiser.
	 *
	 * @return array<string, \ModuleModel>
	 */
	public static function getModels(bool $structure): array {

		$packagesStructure = \structure\StructureSetting::getPackages();

		$models = [];

		foreach(array_keys(\Package::getList()) as $package) {

			if(in_array($package, $packagesStructure) !== $structure) {
				continue;
			}

			foreach(glob(\Package::getPath($package).'/module/*.m.php') as $file) {

				$class = $package.'\\'.basename($file, '.m.php');

				if(class_exists($class) === FALSE or method_exists($class, 'model') === FALSE) {
					continue;
				}

				$models[$class] = $class::model();

			}

		}

		ksort($models);

		return $models;

	}

	/**
	 * La règle de chaque colonne, par module puis par propriété : celles de `AnonymizeSetting::RULES`,
	 * et celles que chaque package fermé déclare dans son `Data.o.php`, absent de la version publique.
	 *
	 * @return array<string, array<string, array>>
	 */
	public static function getRules(): array {

		$rules = array_merge(AnonymizeSetting::RULES, ...self::notify('getAnonymizeRules'));
		ksort($rules);

		return $rules;

	}

	/**
	 * Les modules dont les lignes partent, sous la forme `[portée, raison]`, ou
	 * `[portée, raison, types de média]`, déclarés comme les règles.
	 *
	 * @return array<string, array>
	 */
	public static function getModulesTruncate(): array {

		$modules = array_merge(AnonymizeSetting::MODULES_TRUNCATE, ...self::notify('getAnonymizeTruncate'));
		ksort($modules);

		return $modules;

	}

	/**
	 * La colonne qui fait foi pour `REFERENCE`, `[module, propriété]`, déclarée par le package qui la
	 * porte. Vide dans la version publique, qui n'a aucune règle `REFERENCE`.
	 *
	 * @return string[]
	 */
	public static function getReference(): array {
		return self::notify('getAnonymizeReference')[0] ?? [];
	}

	public static function isDeclaredType(string $type): bool {

		foreach(self::TYPES_DECLARED as $prefix) {

			if(str_starts_with($type, $prefix)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les propriétés d'un module qui doivent porter une règle.
	 *
	 * @return string[]
	 */
	public static function getPropertiesDeclared(\ModuleModel $model): array {

		return array_values(array_filter(
			$model->getProperties(),
			fn(string $property) => self::isDeclaredType($model->getPropertyType($property))
		));

	}

	/**
	 * Ce qui remplace chaque propriété nommée d'une table, par propriété, à poser dans un `SELECT`
	 * comme dans un `UPDATE` : la copie de la démonstration y lit ce qu'elle insère à la place de la
	 * valeur d'origine. `$rules` porte la règle à appliquer à chacune, sous la forme de `getRules()`,
	 * et `KEEP` ne s'y nomme pas. Une valeur `NULL` reste `NULL`.
	 *
	 * Rien n'est écrit ici : la base se lit pour son schéma seul, une fois par table, et une colonne
	 * non nullable d'un type sans valeur vide lève, comme dans l'export.
	 *
	 * @return array<string, string>
	 */
	public static function getExpressions(string $database, string $table, string $class, array $rules, string $salt, array $references): array {

		$columnsInfo = self::getColumnsInfo($database, $table);
		$columns = array_keys($columnsInfo);

		$expressions = [];

		foreach($rules as $property => $rule) {

			$expression = self::getExpression($database, $table, $class, $property, $rule, $columns, $columnsInfo[$property], $salt, $references);

			$expressions[$property] = 'IF('.self::field($property).' IS NULL, NULL, '.$expression.')';

		}

		return $expressions;

	}

	public static function getExpression(string $database, string $table, string $class, string $property, array $rule, array $columns, array $info, string $salt, array $references): string {

		[$name, , $label] = $rule + [2 => NULL];

		$field = self::field($property);
		$number = self::getRowNumber($columns, $field, $salt);

		return match($name) {
			AnonymizeSetting::FAKE => self::limit("CONCAT(".self::quote($label).", ' ', ".$number.")", $info),
			AnonymizeSetting::FAKE_SLUG => self::limit("CONCAT(".self::quote($label).", '-', ".$number.")", $info),
			AnonymizeSetting::FAKE_EMAIL => self::getFakeEmail($class, $table, $number),
			AnonymizeSetting::FAKE_PHONE => "CONCAT('063998', LPAD(MOD(".$number.", 10000), 4, '0'))",
			AnonymizeSetting::CLEAR, AnonymizeSetting::SECRET => self::getEmpty($database.'.'.$table.'.'.$property, $field, $info, $number),
			AnonymizeSetting::ACCOUNT => self::getAccount($field, $salt, $info),
			AnonymizeSetting::REFERENCE => self::getReferenceExpression($field, $label, $references, $info, $number),
			AnonymizeSetting::FAKE_HASH => self::getFakeHash($field, $salt),
		};

	}

	/**
	 * Ce qui numérote une ligne dans une valeur fictive : son `id`, ou, pour un module qui n'en a pas
	 * (`shop\Redirect`), un nombre tiré de l'empreinte salée de la valeur remplacée.
	 */
	private static function getRowNumber(array $columns, string $field, string $salt): string {

		if(in_array('id', $columns)) {
			return 'id';
		}

		return 'CONV(LEFT(SHA2(CONCAT('.self::quote($salt).', '.$field.'), 256), 12), 16, 10)';

	}

	private static function getFakeEmail(string $class, string $table, string $number): string {

		if(array_key_exists($class, AnonymizeSetting::FAKE_EMAIL_OF)) {
			[$property, $classOf] = AnonymizeSetting::FAKE_EMAIL_OF[$class];
			return "CONCAT(".self::quote($classOf::model()->getTable()).", ".self::field($property).", '@example.invalid')";
		}

		return "CONCAT(".self::quote($table).", ".$number.", '@example.invalid')";

	}

	/**
	 * La valeur vide d'une colonne : `NULL` si elle l'accepte, sinon celle de son type. Une colonne
	 * d'un index unique reçoit le numéro de sa ligne, une valeur vide unique ne pouvant se poser qu'une
	 * fois ; une position, l'origine, dans le système de coordonnées de la colonne. Un autre type sans
	 * valeur vide (une date) arrête l'export plutôt que d'inventer une valeur.
	 */
	public static function getEmpty(string $name, string $field, array $info, string $number): string {

		if($info['nullable']) {
			return 'NULL';
		}

		$isText = in_array($info['type'], ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob']);

		if($isText and $info['unique']) {
			return ($info['type'] === 'char') ? 'LPAD('.$number.', '.$info['length'].", '0')" : 'CAST('.$number.' AS CHAR)';
		} else if($isText) {
			return "''";
		} else if($info['type'] === 'json') {
			return 'JSON_ARRAY()';
		} else if($info['type'] === 'point') {
			return 'ST_SRID(POINT(0, 0), ST_SRID('.$field.'))';
		} else {
			throw new \Exception($name.' : colonne '.$info['type'].' non nullable, sans valeur vide à lui donner');
		}

	}

	/**
	 * Les chiffres de tête, puis une empreinte salée de la valeur entière, en majuscules et en base 36,
	 * à la longueur de ce qu'elle remplace et sur au moins `ACCOUNT_SUFFIX_MIN` caractères. La casse
	 * est ignorée, comme le fait la collation des colonnes : deux écritures d'un même compte donnent la
	 * même empreinte. La valeur se lit en utf8mb4, une colonne en ascii refusant de se mêler au sel.
	 */
	private static function getAccount(string $field, string $salt, array $info): string {

		$value = 'CONVERT('.$field.' USING utf8mb4)';
		$digits = "IFNULL(REGEXP_SUBSTR(".$value.", '^[0-9]+'), '')";
		$hash = "SHA2(CONCAT(".self::quote($salt).", UPPER(".$value.")), 512)";

		$characters = [];

		for($character = 0; $character < self::ACCOUNT_SUFFIX_MAX; $character++) {
			$characters[] = 'SUBSTRING('.self::quote(self::ACCOUNT_ALPHABET).', MOD(CONV(SUBSTRING('.$hash.', '.($character * 2 + 1).', 2), 16, 10), 36) + 1, 1)';
		}

		$suffix = 'LEFT(CONCAT('.implode(', ', $characters).'), GREATEST(CHAR_LENGTH('.$value.') - CHAR_LENGTH('.$digits.'), '.self::ACCOUNT_SUFFIX_MIN.'))';

		return 'IF('.$value." REGEXP '^[0-9]*$', ".$field.', '.self::limit('CONCAT('.$digits.', '.$suffix.')', $info).')';

	}

	private static function getReferenceExpression(string $field, string $label, array $references, array $info, string $number): string {

		$fake = self::limit("CONCAT(".self::quote($label).", ' ', ".$number.")", $info);

		if($references === []) {
			return $fake;
		}

		return 'IF('.$field.' IN ('.implode(', ', array_map(self::quote(...), $references)).'), '.$field.', '.$fake.')';

	}

	/**
	 * Les 19 premiers caractères remplacés par une empreinte salée de leur valeur, la suite gardée.
	 */
	private static function getFakeHash(string $field, string $salt): string {
		return 'IF('.$field." = '', ".$field.', CONCAT(LEFT(SHA2(CONCAT('.self::quote($salt).', LEFT('.$field.', 19)), 256), 19), SUBSTRING('.$field.', 20)))';
	}

	private static function limit(string $expression, array $info): string {
		return $info['length'] === NULL ? $expression : 'LEFT('.$expression.', '.$info['length'].')';
	}

	/**
	 * Les libellés du plan comptable de référence, lus avant toute réécriture.
	 *
	 * @return string[]
	 */
	public static function getReferenceValues(string $databaseCommon): array {

		$reference = self::getReference();

		if($reference === []) {
			return [];
		}

		[$class, $property] = $reference;

		return self::pdo()
			->select('SELECT DISTINCT '.self::field($property).' FROM '.self::table($databaseCommon, $class::model()->getTable()).' WHERE '.self::field($property).' IS NOT NULL')
			->fetchAll(\PDO::FETCH_COLUMN);

	}

	/**
	 * @return array<string, array{nullable: bool, type: string, length: ?int, unique: bool, prefix: ?int}>
	 */
	public static function getColumnsInfo(string $database, string $table): array {

		// Par colonne d'un index unique, la longueur que l'index en retient, 0 pour la colonne entière
		$unique = self::pdo()
			->select(
				'SELECT COLUMN_NAME, MIN(IFNULL(SUB_PART, 0)) FROM information_schema.STATISTICS'
				.' WHERE TABLE_SCHEMA = '.self::quote($database).' AND TABLE_NAME = '.self::quote($table).' AND NON_UNIQUE = 0'
				.' GROUP BY COLUMN_NAME'
			)
			->fetchAll(\PDO::FETCH_KEY_PAIR);

		$columns = [];

		foreach(
			self::pdo()->select(
				'SELECT COLUMN_NAME, IS_NULLABLE, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS'
				.' WHERE TABLE_SCHEMA = '.self::quote($database).' AND TABLE_NAME = '.self::quote($table)
			)->fetchAll(\PDO::FETCH_NUM) as [$column, $nullable, $type, $length]
		) {
			$columns[$column] = [
				'nullable' => ($nullable === 'YES'),
				'type' => strtolower($type),
				// Une colonne de texte long dit une longueur en octets qui ne borne rien d'utile ici
				'length' => in_array(strtolower($type), ['char', 'varchar']) ? (int)$length : NULL,
				'unique' => array_key_exists($column, $unique),
				'prefix' => (array_key_exists($column, $unique) and (int)$unique[$column] > 0) ? (int)$unique[$column] : NULL,
			];
		}

		return $columns;

	}

	public static function pdo(): \Database {
		return \user\User::model()->pdo();
	}

	public static function quote(string $value): string {
		return self::pdo()->quote($value);
	}

	public static function field(string $name): string {
		return self::pdo()->api->field($name);
	}

	public static function table(string $database, string $table): string {
		return self::field($database).'.'.self::field($table);
	}

}
?>
