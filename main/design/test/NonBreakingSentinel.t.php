<?php
namespace design;

/**
 * Test-sentinelle : une espace insécable posée par le code s'écrit par `\util\TextUi::nonBreaking()`,
 * jamais par un `str_replace(' ', …)` écrit à la main.
 *
 * Le helper tient la seule forme de ce remplacement : chaque espace devient le caractère U+00A0.
 * Écrit à la main, il a pris deux formes d'un écran à l'autre, l'entité `&nbsp;` et le caractère, qui
 * donnent le même DOM dans une page mais pas dans un texte qui n'est pas du HTML, où l'entité
 * s'affiche en clair.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend tout appel à
 * `str_replace()` dont la recherche est une espace seule et le remplacement une espace insécable,
 * sous l'entité `&nbsp;`, le caractère écrit `\u{a0}`, ses octets `\xc2\xa0` ou le caractère tapé tel
 * quel, et le nomme par la fonction qui l'écrit. Un remplacement qui garde une autre forme que celle
 * du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une recherche ou un remplacement passés par
 * une variable ou une constante, une autre fonction de remplacement (`strtr()`, `preg_replace()`),
 * l'entité numérique `&#160;`, et une espace insécable concaténée entre deux morceaux, qui n'est pas
 * un remplacement.
 *
 * Lancement : dev/test package=design file=NonBreakingSentinel
 */
class NonBreakingSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Text.u.php';

	/**
	 * Les espaces insécables posées à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['str_replace']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('nonBreakingHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les remplacements écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne.
	 * Une vue est une closure, nommée `{closure}`, et un appel hors de toute fonction est nommé
	 * `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
				strcasecmp(ltrim($token[1], '\\'), 'str_replace') !== 0 or
				($tokens[$position + 1][1] ?? NULL) !== '(' or
				preg_match('/^([\'"]) \1$/', $tokens[$position + 2][1] ?? '') !== 1 or
				($tokens[$position + 3][1] ?? NULL) !== ',' or
				preg_match('/^(\'&nbsp;\'|"&nbsp;"|"\\\\u\{0*a0\}"|"\\\\xc2\\\\xa0"|([\'"])\x{a0}\2)$/iu', $tokens[$position + 4][1] ?? '') !== 1
			) {
				continue;
			}

			$function = '{fichier}';

			foreach($functions as [$start, $end]) {
				if($position > $start and $position < $end) {
					$function = self::getFunctionName($tokens, $start);
				}
			}

			$found[] = [$function, $token[2]];

		}

		return $found;

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getCell', 9], ['getCell', 10], ['getCell', 11], ['getCell', 11], ['{fichier}', 18]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = str_replace(' ', '&nbsp;', $data->price);
				$t->main = \util\TextUi::nonBreaking($data->price);
			});
			class A {
				public function getCell() {
					$items = array_map(function($item) { return $item; }, []);
					return array_map(fn(string $part) => str_replace(' ', "\u{a0}", $part), $parts);
					return \str_replace(" ", "\xC2\xA0", $value);
					return str_replace(' ', "\u{00a0}", $value).str_replace(' ', ' ', $value);
				}
				public function help() {
					return str_replace(' ', '-', $value).str_replace('  ', '&nbsp;', $value);
					return str_replace($search, '&nbsp;', $value).s("str_replace(' ', '&nbsp;'");
				}
			}
			echo str_replace(' ', "&nbsp;", $value);
			PHP)));

	}

	public function testNonBreaking(): void {

		$this->assertDeclared('nonBreakingHandWritten', self::HAND_WRITTEN, 'espace insécable posée à la main (le code fait foi : l\'écrire par \\util\\TextUi::nonBreaking($text), qui remplace chaque espace par le caractère U+00A0, ou déclarer dans HAND_WRITTEN, avec sa raison, un remplacement qui garde une autre forme que celle du helper)');

	}

}
?>
