<?php
namespace portability;

/**
 * Écrit en SQL ce que `ExportLib::exportPortability()` envoie : la base commune dans un fichier, la base
 * de la structure dans l'autre, chacune avec la création de ses tables.
 *
 * Rien de ce qu'une ligne porte n'entre tel quel dans une instruction : une chaîne s'écrit en hexadécimal sous
 * `CONVERT(… USING utf8mb4)`, une valeur binaire en hexadécimal, un nombre seulement sous la forme d'un nombre,
 * et un nom de table ou de colonne seulement sous celle d'un identifiant. Le fichier se charge donc à
 * l'identique quels que soient le `sql_mode` et l'échappement du client qui le lit.
 */
class SqlLib {

	// Les lignes d'une instruction INSERT, assez pour que le chargement ne paie pas un aller-retour par ligne,
	// assez peu pour tenir sous le `max_allowed_packet` par défaut de MySQL.
	const INSERT_LINES = 200;

	// Les types que l'export lit en nombre (`ExportLib::getExpression()`), écrits tels quels sous la forme
	// d'un nombre. Tout autre type s'écrit en chaîne.
	const NUMERIC_TYPES = ['bool', 'decimal', 'element32', 'float32', 'int8', 'int16', 'int24', 'int32', 'int64', 'serial32'];

	private const NUMBER = '/^-?[0-9]+(\.[0-9]+)?(e[-+]?[0-9]+)?$/i';
	private const HEX = '/^[0-9A-F]*$/i';
	private const IDENTIFIER = '/^[A-Za-z][A-Za-z0-9_]*$/';

	/** @var array<string, resource> */
	private array $handles = [];

	private array $modules = [];

	public function __construct(string $fileCommon, string $fileStructure) {

		foreach([ExportLib::BASE_COMMON => $fileCommon, ExportLib::BASE_STRUCTURE => $fileStructure] as $base => $file) {

			$handle = fopen($file, 'xb');

			if($handle === FALSE) {
				throw new \Exception('The file '.basename($file).' cannot be created');
			}

			chmod($file, 0640);

			$this->handles[$base] = $handle;

			$this->write($base, '-- '.basename($file)."\n".'SET NAMES utf8mb4;'."\n".'SET FOREIGN_KEY_CHECKS = 0;'."\n\n");

		}

	}

	/**
	 * La création de chaque table emportée, lue par la connexion de l'export. Le
	 * compteur `AUTO_INCREMENT` ne part pas : sur une table de la base commune, il dirait combien de comptes ou
	 * de structures porte l'installation.
	 */
	public function begin(array $head, \structure\Structure $eStructure): void {

		$this->modules = $head['modules'];

		$pdo = \structure\Structure::model()->pdo();
		$models = ExportLib::getModules();

		foreach($this->modules as $module => $declaration) {

			$m = $models[$module];

			$table = self::getIdentifier($declaration['table']);
			$database = ($declaration['base'] === ExportLib::BASE_COMMON) ? $m->getDatabase() : \structure\StructureSetting::getDatabaseName($eStructure);

			$create = $pdo->select('SHOW CREATE TABLE '.$pdo->api->field($database).'.'.$pdo->api->field($table), \PDO::FETCH_NUM)->fetch()[1];

			$create = preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $create, 1);
			$create = preg_replace('/ AUTO_INCREMENT=[0-9]+/', '', $create);

			$this->write($declaration['base'], $create.";\n\n");

		}

		// Les lignes entrent en une transaction, ouverte après les créations de tables, dont chacune valide d'office
		// la transaction en cours : un client qui s'arrête sur une erreur ferme sa connexion, et MySQL annule alors
		// toutes les lignes du fichier.
		foreach(array_keys($this->handles) as $base) {
			$this->write($base, 'START TRANSACTION;'."\n\n");
		}

	}

	public function send(string $part): void {

		[$module, $lines] = json_decode($part, TRUE, 512, JSON_THROW_ON_ERROR);

		$declaration = $this->modules[$module] ?? throw new \Exception('Module '.$module.' is not in the head');

		$table = '`'.self::getIdentifier($declaration['table']).'`';
		$fields = implode(', ', array_map(fn(array $column) => '`'.self::getIdentifier($column[0]).'`', $declaration['columns']));

		foreach(array_chunk($lines, self::INSERT_LINES) as $chunk) {

			$rows = [];

			foreach($chunk as $line) {

				if(count($line) !== count($declaration['columns'])) {
					throw new \Exception('A line of '.$module.' does not follow its columns');
				}

				$values = [];

				foreach($declaration['columns'] as $position => $column) {
					$values[] = self::getValue($column, $line[$position]);
				}

				$rows[] = '('.implode(', ', $values).')';

			}

			$this->write($declaration['base'], 'INSERT INTO '.$table.' ('.$fields.') VALUES'."\n".implode(",\n", $rows).";\n\n");

		}

	}

	/**
	 * Valide la transaction de chaque fichier, une fois l'export lu en entier.
	 */
	public function end(): void {

		foreach(array_keys($this->handles) as $base) {
			$this->write($base, 'COMMIT;'."\n");
		}

	}

	public function close(): void {

		foreach($this->handles as $handle) {
			fclose($handle);
		}

		$this->handles = [];

	}

	/**
	 * @param array{0: string, 1: string, 2: string} $column La propriété, son type et son rôle dans l'export
	 */
	public static function getValue(array $column, ?string $value): string {

		[, $type, $role] = $column;

		if($value === NULL) {
			return 'NULL';
		}

		if($role === ExportLib::ROLE_HEX) {

			if(preg_match(self::HEX, $value) !== 1) {
				throw new \Exception('A binary value of type '.$type.' is not hexadecimal');
			}

			return ($value === '') ? "X''" : '0x'.$value;

		}

		if(in_array($type, self::NUMERIC_TYPES, TRUE)) {

			if(preg_match(self::NUMBER, $value) !== 1) {
				throw new \Exception('A value of type '.$type.' is not a number');
			}

			return $value;

		}

		return ($value === '') ? "''" : 'CONVERT(0x'.bin2hex($value).' USING utf8mb4)';

	}

	private static function getIdentifier(string $name): string {

		if(preg_match(self::IDENTIFIER, $name) !== 1) {
			throw new \Exception('A table or column name is not an identifier');
		}

		return $name;

	}

	private function write(string $base, string $content): void {

		if(fwrite($this->handles[$base], $content) === FALSE) {
			throw new \Exception('The '.$base.' file cannot be written');
		}

	}

}
?>
