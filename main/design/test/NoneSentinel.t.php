<?php
namespace design;

/**
 * Test-sentinelle : une cellule sans valeur s'écrit par `\util\TextUi::none()`, jamais par un tiret
 * grisé écrit à la main.
 *
 * Le helper tient la seule forme de cette valeur : un tiret cadratin dans `util-none`. Écrite à la
 * main, elle a pris trois glyphes d'un écran à l'autre, le trait d'union, le tiret demi-cadratin et
 * le tiret cadratin, pour dire la même chose.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper, présentation comme module. Il
 * prend toute chaîne qui pose un `<span>` dont la classe porte `util-none` ou `color-muted`, son
 * ancienne classe, et qui ne contient qu'un tiret, sous l'un de ces glyphes ou de leurs entités, et la
 * nomme par la fonction qui l'écrit.
 * Aucun n'est excusé : un tiret demandé pour un écran, comme celui des adhésions ou du prévisionnel,
 * passe aussi par le helper.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un tiret grisé par une autre balise, comme
 * une cellule `<td class="color-muted">-</td>`, par une autre classe ou par un style, un `<span>`
 * coupé par une concaténation, un tiret écrit sans `<span>`, une cellule laissée vide, que le
 * helper remplit aussi, et un tiret écrit par un script, comme celui du prévisionnel (`forecast.js`).
 *
 * Lancement : dev/test package=design file=NoneSentinel
 */
class NoneSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Text.u.php';

	public function init() {

		foreach($this->getPhpTokens(['color-muted', 'util-none']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('noneHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les tirets grisés écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne.
	 * Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée
	 * `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/<span class=\\\\?["\'][^"\']*\b(color-muted|util-none)\b[^"\']*["\']>\s*(-|–|—|&mdash;|&ndash;)\s*<\/span>/u', $token[1]) !== 1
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

		$this->assertEquals([['{closure}', 3], ['getCell', 9], ['getCell', 9], ['getCell', 10], ['help', 15], ['{fichier}', 18]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<span class="color-muted">-</span>';
				$t->main = \util\TextUi::none();
			});
			class A {
				public function getCell() {
					$items = array_map(function($item) { return $item; }, []);
					return '<td><span class="color-muted">—</span></td>'.'<span class="color-muted"> – </span>';
					return "<span class=\"text-sm color-muted\">&mdash;</span>";
				}
				public function help() {
					return '<span class="color-muted">'.$value.'</span>';
					return '<span class="color-muted">-1</span>'.s("color-muted");
					return '<span class="util-none">—</span>';
				}
			}
			echo '<span class="color-muted">&ndash;</span>';
			PHP)));

	}

	public function testNone(): void {

		$this->assertDeclared('noneHandWritten', [], 'tiret grisé écrit à la main (le code fait foi : écrire une cellule sans valeur par \\util\\TextUi::none(), qui rend un tiret cadratin dans util-none)');

	}

}
?>
