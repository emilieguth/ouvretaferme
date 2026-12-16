<?php
namespace data;

/**
 * Lit dans le source d'un script de migration les constantes que `UpgradeLib` lui laisse redéclarer, sans
 * l'exécuter. Mycelium lit ainsi le clone miroir d'OTF, qu'il ne charge pas, et cette classe y est copiée
 * telle quelle : elle ne dépend pas de Lime, ne lit ni le disque ni l'heure, tout lui est passé.
 *
 * Une valeur ne se lit que littérale, entre apostrophes ou NULL, déclarée dans la classe du fichier :
 * une expression, une autre constante ou des guillemets se liraient autrement ici et dans PHP, et l'écran
 * de Mycelium dirait d'un script autre chose que ce que `data/upgrade` en fait.
 */
class UpgradeDeclarationLib {

	const CONSTANTS = ['IRREVERSIBLE', 'NOT_BEFORE', 'SERVERS'];

	/**
	 * `SERVERS` se rend tel qu'écrit : ses mots sont ceux du format à étapes, que cette classe ne connait pas,
	 * et `UpgradeLib::readServers()` les lit.
	 *
	 * @return array{IRREVERSIBLE: ?string, NOT_BEFORE: ?string, SERVERS: ?string}
	 */
	public static function read(string $source): array {

		$declaration = array_fill_keys(self::CONSTANTS, NULL);

		$tokens = array_values(array_filter(
			token_get_all($source),
			fn($token) => is_array($token) === FALSE or in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE) === FALSE
		));

		$depth = 0;

		foreach($tokens as $position => $token) {

			[$type, $text] = is_array($token) ? [$token[0], $token[1]] : [NULL, $token];

			if($text === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
			} else if($text === '}') {
				$depth--;
			}

			if($type !== T_CONST) {
				continue;
			}

			$end = $position + 1;

			while($end < count($tokens) and $tokens[$end] !== ';') {
				$end++;
			}

			$statement = array_slice($tokens, $position + 1, $end - $position - 1);

			// Une déclaration groupée (`const A = 'a', IRREVERSIBLE = 'x';`) ne se lirait que par son premier nom.
			if(in_array(',', $statement, TRUE)) {

				foreach($statement as $part) {
					if(is_array($part) and in_array($part[1], self::CONSTANTS, TRUE)) {
						throw new \Exception($part[1].' must be declared alone');
					}
				}

				continue;

			}

			// Le nom est le dernier mot avant `=` : un type peut le précéder (`const string IRREVERSIBLE`).
			$equal = $position + 1;

			while($equal < count($tokens) and $tokens[$equal] !== '=' and $tokens[$equal] !== ';') {
				$equal++;
			}

			$name = is_array($tokens[$equal - 1]) ? $tokens[$equal - 1][1] : '';

			if(in_array($name, self::CONSTANTS, TRUE) === FALSE) {
				continue;
			}

			if($depth !== 1) {
				throw new \Exception($name.' must be declared in the class of the script');
			}

			$value = [];

			for($i = $equal + 1; $i < count($tokens) and $tokens[$i] !== ';'; $i++) {
				$value[] = $tokens[$i];
			}

			if(count($value) !== 1) {
				throw new \Exception($name.' must be a literal value');
			}

			$declaration[$name] = self::readLiteral($name, $value[0]);

		}

		return $declaration;

	}

	private static function readLiteral(string $name, mixed $token): ?string {

		if(is_array($token) and $token[0] === T_STRING and strtoupper($token[1]) === 'NULL') {
			return NULL;
		}

		if(
			is_array($token) === FALSE or
			$token[0] !== T_CONSTANT_ENCAPSED_STRING or
			str_starts_with($token[1], '\'') === FALSE
		) {
			throw new \Exception($name.' must be NULL or a string between single quotes');
		}

		$value = str_replace(['\\\\', '\\\''], ['\\', '\''], substr($token[1], 1, -1));

		if($value === '') {
			throw new \Exception($name.' must not be empty, NULL says there is nothing');
		}

		if(
			$name === 'NOT_BEFORE' and
			preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) !== 1
		) {
			throw new \Exception('NOT_BEFORE must be written YYYY-MM-DD HH:MM');
		}

		return $value;

	}

}
?>
