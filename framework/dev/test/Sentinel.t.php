<?php
namespace dev;

/**
 * Base des tests-sentinelles qui portent les règles de `CLAUDE.md` et de `.claude/rules/code.md`.
 *
 * Une sentinelle relève ses occurrences une fois, dans `init()`, par règle, puis chaque méthode
 * `test*` confronte une règle à sa déclaration par `assertRatchet()`. Une règle que le dépôt
 * respecte déjà se déclare vide : toute occurrence la fait échouer. Une règle qu'il enfreint
 * encore déclare sa dette, fichier par fichier : elle ne peut que baisser.
 *
 * Chaque détecteur a son test sur un code en ligne, qui prouve qu'il trouve la forme fautive et
 * laisse passer ses voisines légitimes : un détecteur qui ne trouve rien rendrait la règle verte
 * pour de mauvaises raisons.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class SentinelTest extends \Test {

	/**
	 * Les occurrences relevées, par règle, sous la forme `chemin:ligne`.
	 * @var array<string, string[]>
	 */
	private array $found = [];

	/**
	 * Les cas relevés une à une, par règle, sous la forme `chemin:clé => ligne`, pour les règles dont
	 * chaque cas porte sa propre raison (une route, une méthode).
	 * @var array<string, array<string, int>>
	 */
	private array $foundByKey = [];

	/**
	 * @param int[] $lines
	 */
	protected function addFound(string $rule, string $file, array $lines): void {

		foreach($lines as $line) {
			$this->found[$rule][] = $file.':'.$line;
		}

	}

	/**
	 * @param array<string, int> $declared
	 */
	protected function assertRatchet(string $rule, array $declared, string $message): void {

		$result = SentinelLib::compare($this->found[$rule] ?? [], $declared);

		$counts = SentinelLib::getNewCounts($this->found[$rule] ?? [], $declared);

		$this->assertEquals([], $result['new'], $message.' ('.$this->getDeclarationName($declared).') : '.implode(' · ', SentinelLib::explainNew($result['new'], $this->getDeclarationFile(), $counts, $declared, $this->getDeclarationConstant($declared))));
		$this->assertEquals([], $result['stale'], 'dette résorbée, baisser la déclaration de la règle « '.$message.' » : '.implode(' · ', SentinelLib::explainStale($result['stale'])));

	}

	/**
	 * La constante qui porte une déclaration, et le fichier qui la déclare, pour que le message d'un
	 * cliquet nomme où écrire sans qu'on ouvre le test. Une déclaration passée par une expression et
	 * non par une constante se nomme d'après le fichier seul.
	 */
	private function getDeclarationName(array $declared): string {
		return ($this->getDeclarationConstant($declared) ?? 'déclaration').' de '.$this->getDeclarationFile();
	}

	private function getDeclarationConstant(array $declared): ?string {

		$class = new \ReflectionClass(static::class);
		// Deux constantes de même valeur, dont toutes les déclarations vides, ne se départagent pas.
		$names = array_keys($class->getConstants(), $declared, TRUE);

		return ($declared !== [] and count($names) === 1) ? $names[0] : NULL;

	}

	private function getDeclarationFile(): string {
		return substr(new \ReflectionClass(static::class)->getFileName(), strlen(SentinelLib::getRoot()) + 1);
	}

	protected function addFoundKey(string $rule, string $file, string $key, int $line): void {
		$this->foundByKey[$rule][$file.':'.$key] = $line;
	}

	/**
	 * Confronte les cas relevés à une déclaration `chemin:clé => raison`, dans les deux sens.
	 *
	 * Un compte par fichier ne dit pas quel cas est excusé, et laisse passer un échange : un cas
	 * corrigé et un cas neuf du même fichier gardent le même nombre. Une raison vide est refusée.
	 * Comme pour `SentinelLib::compare()`, une déclaration qui désigne un fichier présent sur le
	 * disque mais que git ne suit pas dort, au lieu d'être périmée chez son auteur, et celle qui désigne
	 * un fichier que l'export a retiré dort dans la copie publiée.
	 *
	 * @param array<string, string> $declared
	 */
	protected function assertDeclared(string $rule, array $declared, string $message): void {

		$found = $this->foundByKey[$rule] ?? [];
		ksort($found);

		$new = [];
		$counts = [];

		foreach($found as $key => $line) {

			if(array_key_exists($key, $declared) === FALSE) {
				$new[] = $key.' (ligne '.$line.')';
				$counts[$key] = 1;
			}

		}

		$stale = [];

		foreach(array_diff_key($declared, $found) as $key => $reason) {

			$path = strtok($key, ':');

			if(SentinelLib::getTracked() !== NULL and is_file(SentinelLib::getRoot().'/'.$path) and isset(SentinelLib::getTracked()[$path]) === FALSE) {
				continue;
			}

			if(SentinelLib::isRemovedByExport($path)) {
				continue;
			}

			$stale[] = $key;

		}

		$this->assertEquals([], $new, $message.' ('.$this->getDeclarationName($declared).') : '.implode(' · ', SentinelLib::explainNew($new, $this->getDeclarationFile(), $counts, $declared, $this->getDeclarationConstant($declared))));
		$this->assertEquals([], $stale, 'déclaré pour la règle « '.$message.' » sans plus rien désigner, retirer la déclaration : '.implode(' · ', $stale));
		$this->assertEquals([], array_keys($declared, '', TRUE), 'déclaration sans raison pour la règle « '.$message.' », écrire ce qui justifie le cas : '.implode(' · ', array_keys($declared, '', TRUE)));

	}

	/**
	 * Les jetons de chaque fichier PHP du dépôt, par son chemin depuis la racine.
	 *
	 * Les sentinelles elles-mêmes sont écartées : leurs fixtures portent volontairement la forme
	 * fautive, dans des chaînes que les règles sur le texte liraient.
	 *
	 * `$words` borne la passe aux fichiers dont le source écrit l'un d'eux, sans égard à la casse, que
	 * PHP ignore dans un nom de fonction, et `$suffix` à ceux dont le nom finit ainsi : découper un
	 * fichier coûte une trentaine de fois plus que le lire, et une règle n'a rien à trouver dans un
	 * fichier qu'elle écarte ensuite.
	 */
	protected function getPhpTokens(array $words = [], string $suffix = '.php'): \Generator {

		foreach(SentinelLib::getFiles($suffix) as $file => $path) {

			if(fnmatch('*Sentinel*.t.php', basename($file))) {
				continue;
			}

			$code = file_get_contents($path);

			if($words !== [] and self::containsWord($code, $words) === FALSE) {
				continue;
			}

			yield $file => SentinelLib::getTokens($code);

		}

	}

	private static function containsWord(string $code, array $words): bool {

		foreach($words as $word) {

			if(stripos($code, $word) !== FALSE) {
				return TRUE;
			}

		}

		return FALSE;

	}

	protected static function isPresentation(string $file): bool {
		return (str_ends_with($file, '.u.php') or str_ends_with($file, '.v.php'));
	}

	/**
	 * Les fonctions de premier niveau d'un source, par la position de leur accolade ouvrante et de leur
	 * accolade fermante : une méthode de classe, ou la closure d'une vue.
	 *
	 * @return array<array{int, int}>
	 */
	protected static function getFunctions(array $tokens): array {

		$functions = [];
		$depth = 0;
		$pending = FALSE;
		$opened = NULL;

		foreach($tokens as $position => [$type]) {

			if($opened === NULL and in_array($type, [T_FUNCTION, T_FN], TRUE)) {
				$pending = ($type === T_FUNCTION);
			}

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {

				if($pending) {
					$opened = [$position, $depth];
					$pending = FALSE;
				}

				$depth++;

			} else if($type === '}') {

				$depth--;

				if($opened !== NULL and $depth === $opened[1]) {
					$functions[] = [$opened[0], $position];
					$opened = NULL;
				}

			} else if($type === ';' and $pending) {
				// Une méthode abstraite ou d'interface n'a pas de corps.
				$pending = FALSE;
			}

		}

		return $functions;

	}

	/**
	 * Le nom de la fonction dont l'accolade ouvrante est à $brace, le dernier nom qui suit `function`
	 * avant elle. Une closure n'en a pas et se nomme `{closure}`.
	 *
	 * Le nom se lit sur le texte du jeton et non sur `T_STRING` : hors de `TOKEN_PARSE`, une méthode
	 * qui porte un mot réservé (`list`, `print`, `new`) sort sous le jeton de ce mot.
	 */
	protected static function getFunctionName(array $tokens, int $brace): string {

		for($position = $brace; $position >= 0; $position--) {

			if($tokens[$position][0] !== T_FUNCTION) {
				continue;
			}

			for($next = $position + 1; $next < $brace; $next++) {
				if(
					is_array($tokens[$next]) and
					$tokens[$next][0] !== T_WHITESPACE and
					preg_match('/^[a-z_][a-z0-9_]*$/i', $tokens[$next][1]) === 1
				) {
					return $tokens[$next][1];
				}
				if($tokens[$next][0] === '(') {
					break;
				}
			}

			return '{closure}';

		}

		return '{closure}';

	}

	/**
	 * Le texte à traduire de chaque appel à `s()` et `p()` : le premier argument, et le second pour
	 * `p()`, morceaux concaténés recousus.
	 *
	 * @return array<int, array{0: int, 1: string}>
	 */
	protected static function findTexts(array $tokens): array {

		$texts = [];

		foreach($tokens as $i => [$type, $text]) {

			if(
				$type !== T_STRING or
				($text !== 's' and $text !== 'p') or
				($tokens[$i + 1][0] ?? NULL) !== '(' or
				in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], TRUE)
			) {
				continue;
			}

			$closing = SentinelLib::getClosing($tokens, $i + 1);
			$arguments = ($text === 's') ? 1 : 2;

			$argument = 0;
			$depth = 0;
			$pieces = [];

			for($j = $i + 2; $j < $closing and $argument < $arguments; $j++) {

				$token = $tokens[$j];

				if(in_array($token[0], ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
					$depth++;
				} else if(in_array($token[0], [')', ']', '}'], TRUE)) {
					$depth--;
				} else if($token[0] === ',' and $depth === 0) {
					$argument++;
					continue;
				}

				$string = self::getString($token);

				if($string === NULL) {
					continue;
				}

				$pieces[$argument] ??= [$token[2], ''];
				$pieces[$argument][1] .= match($token[0] === T_CONSTANT_ENCAPSED_STRING ? $token[1][0] : NULL) {
					'\'' => str_replace('\\\'', '\'', $string),
					'"' => str_replace('\\"', '"', $string),
					NULL => $string,
				};

			}

			array_push($texts, ...array_values($pieces));

		}

		return $texts;

	}

	/**
	 * Le texte d'un jeton de chaîne, sans ses guillemets. Les chaînes interpolées arrivent en
	 * morceaux (`T_ENCAPSED_AND_WHITESPACE`), sans guillemets.
	 */
	protected static function getString(array $token): ?string {

		return match($token[0]) {
			T_CONSTANT_ENCAPSED_STRING => substr($token[1], 1, -1),
			T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML => $token[1],
			default => NULL,
		};

	}

	/**
	 * Arrête la sentinelle quand la ressource hors du code qu'elle lit manque ici : git, une
	 * commande, une base injoignable. Ses déclarations ne sont alors ni vraies ni fausses, et un
	 * échec ferait chercher dans le code un défaut qui n'y est pas. Dans `init()`, aucun test ne
	 * part ; dans une méthode, elle s'arrête et les suivantes ne partent pas.
	 *
	 * Une base joignable mais en retard n'est pas une ressource absente : la sentinelle le dit par
	 * un échec qui nomme ce qu'il faut jouer. La passe imprime la sentinelle à part, avec la raison,
	 * et son code de sortie reste 0 : seule la ligne Total dit qu'une sentinelle n'a rien vérifié.
	 */
	protected function notApplicable(string $reason): never {
		throw new NotApplicableException($reason);
	}

}
?>
