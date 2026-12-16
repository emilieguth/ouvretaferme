<?php
namespace design;

/**
 * Test-sentinelle : le coup de pinceau qui borde une bande s'écrit par
 * `\main\DesignUi::getBrushSeparator()`, jamais par un appel à `\Asset::svg()` sur
 * `svg/brush-separator.svg` écrit à la main.
 *
 * Le helper tient la seule forme de ce séparateur : le SVG enveloppé dans `util-separator-top` ou
 * `util-separator-bottom`, que `util-brushed` place et colore. Écrit à la main, le pinceau se recopie
 * d'une page à l'autre et change d'enveloppe d'une copie à l'autre, et la règle qui le place ne
 * l'atteint plus.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne constante
 * qui vaut exactement `svg/brush-separator.svg`, et la nomme par la fonction qui l'écrit. Un pinceau
 * qui s'écarte du rendu du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un chemin assemblé ou passé par une variable,
 * un pinceau posé par une feuille de style ou un fichier JavaScript, et un pinceau écrit à la main dans
 * une fonction déjà déclarée, que sa clé `chemin:fonction` couvre avec celle qui l'est.
 *
 * Lancement : dev/test package=design file=BrushSeparatorSentinel
 */
class BrushSeparatorSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	/**
	 * Les pinceaux écrits à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['brush-separator']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('brushSeparatorHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les pinceaux écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une
	 * vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				$token[0] !== T_CONSTANT_ENCAPSED_STRING or
				in_array($token[1], ['\'svg/brush-separator.svg\'', '"svg/brush-separator.svg"'], TRUE) === FALSE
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
				$t->main = '<div class="util-separator-top">'.\Asset::svg('main', 'svg/brush-separator.svg').'</div>';
				$t->main = \main\DesignUi::getBrushSeparator('top');
			});
			class A {
				public function getFooter() {
					$items = array_map(function($item) { return $item; }, []);
					$h = \Asset::svg('main', 'svg/brush-separator.svg');
					$h = \Asset::svg('main', "svg/brush-separator.svg");
				}
				public function help() {
					$h = s("Le SVG svg/brush-separator.svg borde la bande.");
					$h = \Asset::svg('main', 'svg/'.$name.'.svg');
					$h = \Asset::svg('main', 'svg/brush-separator-light.svg');
				}
			}
			echo \Asset::svg('main', 'svg/brush-separator.svg');
			PHP);

		$this->assertEquals([['{closure}', 3], ['getFooter', 9], ['getFooter', 10], ['{fichier}', 18]], self::findHandWritten($tokens));

	}

	public function testBrushSeparator(): void {

		$this->assertDeclared('brushSeparatorHandWritten', self::HAND_WRITTEN, 'pinceau écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBrushSeparator($position), qui enveloppe le SVG dans util-separator-top ou util-separator-bottom, ou déclarer dans HAND_WRITTEN, avec sa raison, un pinceau dont le rendu s\'écarte de celui du helper)');

	}

}
?>
