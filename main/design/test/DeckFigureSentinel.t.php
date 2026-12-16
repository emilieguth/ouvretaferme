<?php
namespace design;

/**
 * Test-sentinelle : un chiffre de carte s'écrit par `\main\DesignUi::getDeckFigure()`, jamais par une
 * balise `util-deck-figure` écrite à la main.
 *
 * Le helper tient la seule forme de ce chiffre : l'intitulé en `util-deck-key`, puis la valeur en
 * `util-deck-value` et ses annotations, dans une `util-deck-figure` que range `util-deck-figures`. Écrit à la main, le
 * chiffre se recopie d'une carte à l'autre, jusqu'à une copie privée du helper dans un fichier d'écran.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui ouvre
 * une balise dont la première classe est exactement `util-deck-figure`, et non `util-deck-figures`, que
 * d'autres attributs précèdent `class` ou non, et la nomme par la fonction qui l'écrit. Aucun n'est
 * excusé.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe passée par une variable, une autre
 * classe posée avant `util-deck-figure`, un attribut assemblé avant `class` dans la même balise, et un
 * chiffre écrit ailleurs qu'en PHP.
 *
 * Lancement : dev/test package=design file=DeckFigureSentinel
 */
class DeckFigureSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	public function init() {

		foreach($this->getPhpTokens(['util-deck-figure']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('deckFigureHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les balises dont la première classe est `util-deck-figure`, par la fonction de premier niveau qui
	 * les écrit et leur ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute
	 * fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/<[a-z]+ [^>]*class=\\\\?["\']util-deck-figure[ \\\\"\']/', $token[1]) !== 1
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

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="util-deck-figure"><span class="util-deck-key">'.$key.'</span><span class="util-deck-value">'.$value.'</span></div>';
				$t->main = \main\DesignUi::getDeckFigure($key, $value);
			});
			class A {
				public function getCard() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<div class="util-deck-figure">';
					$h = "<div id=\"chiffre\" class=\"util-deck-figure {$class}\">";
					$h = '<div class="util-deck-figure'.($class === '' ? '' : ' '.$class).'">';
				}
				public function help() {
					$h = '<div class="util-deck-figures">';
					$h = '<span class="util-deck-key">';
					$h = '<div class="'.$class.' util-deck-figure">';
					$h = s("util-deck-figure");
				}
			}
			echo '<div class=\'util-deck-figure\'>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getCard', 9], ['getCard', 10], ['getCard', 11], ['{fichier}', 20]], self::findHandWritten($tokens));

	}

	public function testDeckFigure(): void {

		$this->assertDeclared('deckFigureHandWritten', [], 'chiffre de carte écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDeckFigure($key, $value, $annotations), qui pose util-deck-key, util-deck-value puis une util-annotation par ligne)');

	}

}
?>
