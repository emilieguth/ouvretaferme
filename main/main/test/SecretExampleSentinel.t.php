<?php
namespace main;

/**
 * Test-sentinelle : `main/secret-example.c.php` ne pose que ce qu'il faut pour démarrer une installation.
 *
 * **De quoi c'est l'inventaire.** Les instructions de l'exemple de secret, contre `STATEMENTS`. L'exemple part avec
 * le code publié, et chaque installation neuve le recopie : il ne porte ni clé d'un service tiers, ni secret entre
 * serveurs, ni réglage d'un package fermé, ni ligne laissée en commentaire pour qu'on la décommente (décidé le
 * 2026-12-09). Ce qui manque à une installation pour un service se dit là où le service se règle, jamais ici.
 *
 * La déclaration fait foi pour ce qui s'ajoute : une instruction ajoutée à l'exemple se retire. Une instruction
 * déclarée que l'exemple ne pose plus se remet d'abord dans l'exemple si sa raison tient encore, et ne se retire de
 * `STATEMENTS` qu'ensuite.
 *
 * Ce qu'il ne voit pas : un commentaire qui décrit un réglage en prose, sans l'écrire, et une instruction logée
 * dans l'expression d'une instruction admise (une closure appelée dans la valeur de la clé Mapbox).
 *
 * Lancement : dev/test package=main file=SecretExampleSentinel
 */
class SecretExampleSentinelTest extends \Test {

	const EXAMPLE = 'main/secret-example.c.php';

	/**
	 * Les seules instructions de l'exemple, chacune avec ce qui la rend nécessaire.
	 */
	const STATEMENTS = [
		'define:LIME_ENV' => 'l\'environnement de la machine, que main/Lime.s.php lit dès le chargement du secret',
		'Database::addServer' => 'la connexion à la base, sans laquelle rien ne démarre',
		'RedisCache::addServer:default' => 'le cache, sans lequel rien ne démarre',
		'require_once:/package.c.php' => 'la déclaration des packages, que les réglages qui suivent attendent',
		'map\\MapSetting::$mapboxToken' => 'la clé Mapbox, laissée en exemple, sans laquelle la cartographie ne s\'affiche pas',
	];

	public function testExampleStaysMinimal(): void {

		$found = self::getStatements(file_get_contents(LIME_DIRECTORY.'/'.self::EXAMPLE));

		$this->assertEquals([], $found['unreadable'], 'Instruction de '.self::EXAMPLE.' que la sentinelle ne sait pas lire : l\'écrire comme les autres, en commençant par sa classe, ou la retirer de l\'exemple : '.implode(', ', $found['unreadable']));
		$this->assertEquals([], $found['commented'], 'Instruction laissée en commentaire dans '.self::EXAMPLE.', que l\'exemple ne porte plus (décidé le 2026-12-09) : la retirer, et dire ce réglage là où son package se règle : '.implode(', ', $found['commented']));
		$added = array_keys(array_diff_key($found['statements'], self::STATEMENTS));
		$this->assertEquals([], $added, 'Instruction ajoutée à '.self::EXAMPLE.', qui ne pose que la base, l\'environnement, Redis, les packages et Mapbox (décidé le 2026-12-09) : la retirer de l\'exemple et dire le réglage sur sa propriété, dans le .s.php qui le lit ; la déclaration fait foi : '.implode(', ', $added));

		$twice = array_keys(array_filter($found['statements'], fn(int $count) => $count > 1));
		$this->assertEquals([], $twice, 'Instruction posée plus d\'une fois dans '.self::EXAMPLE.', où chacune n\'a qu\'une place : retirer la seconde : '.implode(', ', $twice));

		$gone = array_keys(array_diff_key(self::STATEMENTS, $found['statements']));
		$this->assertEquals([], $gone, 'Instruction de STATEMENTS que '.self::EXAMPLE.' ne pose plus. D\'abord la remettre dans l\'exemple si sa raison dans STATEMENTS tient encore (une installation ne démarre pas sans la base, Redis, l\'environnement ni les packages) ; sinon seulement, la retirer de STATEMENTS : '.implode(', ', $gone));

	}

	public function testDetector(): void {

		$example = implode("\n", [
			'<?php',
			'// L\'environnement.',
			'define(\'LIME_ENV\', ENV_DEV);',
			'Database::addServer([',
			'	\'name\' => \'ouvretaferme\',',
			']);',
			'\\map\\MapSetting::$mapboxToken = \'[TOKEN]\';',
			'Lime::setRemoteKey(\'selling\', \'[KEY]\');',
			'if(class_exists(\\mail\\MailSetting::class)) { \\mail\\MailSetting::$devSendOnly = [\'[EMAIL]\']; }',
			'// \\session\\SessionLib::setTabEnabled(TRUE);',
			'// define(\'API_TUTORIAL_FAQ\', \'[KEY]\');',
			'$key = 1;',
			'	Lime::setRemoteKey(\'head\', \'[KEY]\');',
			'define(\'X\', 1); Lime::setRemoteKey(\'aid\', \'[KEY]\');',
			'/* \\user\\TabLib::setWorkstationUser(NULL); */',
			'if(TRUE) { \\map\\MapSetting::$mapboxToken = \'x\'; Lime::setRemoteKey(\'blocked\', \'k\'); }',
			'require_once Lime::getPath().\'/package.c.php\';',
			'require_once __DIR__.\'/secret-local.c.php\';',
			'?>',
		]);

		$found = self::getStatements($example);

		$this->assertEquals(['define:LIME_ENV', 'Database::addServer', 'map\\MapSetting::$mapboxToken', 'Lime::setRemoteKey:selling', 'if', 'mail\\MailSetting::$devSendOnly', 'Lime::setRemoteKey:head', 'define:X', 'Lime::setRemoteKey:aid', 'Lime::setRemoteKey:blocked', 'require_once:/package.c.php', 'require_once:/secret-local.c.php'], array_keys($found['statements']), 'instructions lues, un nom posé compris, une instruction indentée, la seconde d\'une ligne ou d\'un bloc aussi, et le chemin d\'un require_once');
		$this->assertEquals(2, $found['statements']['map\\MapSetting::$mapboxToken'], 'une instruction posée deux fois se compte deux fois');
		$this->assertEquals(2, $found['statements']['if'], 'chaque bloc compte comme une instruction, sa condition pouvant poser un réglage');
		$this->assertEquals([self::EXAMPLE.':10 session\\SessionLib::setTabEnabled', self::EXAMPLE.':11 define:API_TUTORIAL_FAQ', self::EXAMPLE.':15 user\\TabLib::setWorkstationUser'], $found['commented'], 'instructions en commentaire, en bloc aussi, la prose laissée');
		$this->assertEquals([self::EXAMPLE.':12'], $found['unreadable'], 'instruction qui ne commence pas par une classe');

	}

	/**
	 * Les instructions d'un exemple de secret, sous une clé faite de leur classe et de leur membre, suivis du nom
	 * qu'elles posent quand elles en prennent un (`Lime::setRemoteKey:selling`), celles qui sont en commentaire, et
	 * celles qui ne se lisent pas. Le découpage suit les jetons PHP et non les lignes : une instruction indentée, la
	 * seconde d'une même ligne ou d'un bloc `if(...) { }` se lit comme les autres. Chaque clé porte le nombre de fois
	 * qu'elle est posée.
	 *
	 * @return array{statements: array<string, int>, commented: list<string>, unreadable: list<string>}
	 */
	public static function getStatements(string $example): array {

		$statements = [];
		$commented = [];
		$unreadable = [];

		$text = '';
		$line = NULL;
		$depth = 0;
		$blocks = 0;

		$close = function() use (&$text, &$line, &$statements, &$unreadable): void {

			if($line !== NULL and trim($text) !== '') {

				$statement = self::getStatement(preg_replace('/\s+/', ' ', trim($text)));

				if($statement === NULL) {
					$unreadable[] = self::EXAMPLE.':'.$line;
				} else {
					$statements[$statement] = ($statements[$statement] ?? 0) + 1;
				}

			}

			$text = '';
			$line = NULL;

		};

		$lineCurrent = 1;

		// token_get_all() et non SentinelLib::getTokens(), qui jette les commentaires que la sentinelle doit lire
		foreach(token_get_all($example) as $token) {

			[$id, $value] = is_array($token) ? [$token[0], $token[1]] : [NULL, $token];

			if(is_array($token)) {
				$lineCurrent = $token[2];
			}

			if(in_array($id, [T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_INLINE_HTML], TRUE)) {
				$text .= ($line === NULL) ? '' : ' ';
				continue;
			}

			if($id === T_COMMENT or $id === T_DOC_COMMENT) {

				foreach(explode("\n", $value) as $offset => $comment) {

					$statement = self::getStatement(trim(preg_replace('#^\s*(//|\#|/?\*+/?)#', '', $comment)));

					if($statement !== NULL) {
						$commented[] = self::EXAMPLE.':'.($lineCurrent + $offset).' '.$statement;
					}

				}

				continue;

			}

			$line ??= $lineCurrent;
			$text .= $value;

			// L'accolade d'un bloc au premier niveau ouvre une suite d'instructions lues une à une. Le bloc compte comme
			// une instruction, `if`, que STATEMENTS ne déclare pas : sa condition peut elle-même poser un réglage
			if($value === '{' and $depth === 0) {
				$blocks++;
				$statements['if'] = ($statements['if'] ?? 0) + 1;
				$text = '';
				$line = NULL;
			} else if($value === '}' and $depth === 0 and $blocks > 0) {
				$blocks--;
				$text = rtrim($text, '}');
				$close();
			} else if(in_array($value, ['(', '[', '{'], TRUE) or $id === T_CURLY_OPEN or $id === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
			} else if(in_array($value, [')', ']', '}'], TRUE)) {
				$depth--;
			} else if($value === ';' and $depth === 0) {
				$close();
			}

		}

		$close();

		return [
			'statements' => $statements,
			'commented' => $commented,
			'unreadable' => $unreadable,
		];

	}

	/**
	 * La clé d'une instruction, ou NULL pour ce qui n'en est pas une. Un `require_once` se nomme par le dernier chemin
	 * littéral qu'il charge.
	 */
	private static function getStatement(string $line): ?string {

		$line = ltrim($line, '\\');

		if(preg_match('/^define\(\'([A-Z_]+)\'/', $line, $match) === 1) {
			return 'define:'.$match[1];
		}

		if(str_starts_with($line, 'require_once ')) {
			return preg_match_all('/\'([^\']*)\'/', $line, $matches) > 0 ? 'require_once:'.end($matches[1]) : 'require_once';
		}

		if(preg_match('/^([A-Za-z\\\\]+::\$?[A-Za-z]+)(?:\(\'([^\']+)\',)?/', $line, $match, PREG_UNMATCHED_AS_NULL) === 1) {
			return $match[2] === NULL ? $match[1] : $match[1].':'.$match[2];
		}

		return NULL;

	}

}
?>
