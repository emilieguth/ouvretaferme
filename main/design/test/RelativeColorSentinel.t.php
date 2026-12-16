<?php
namespace design;

/**
 * Test-sentinelle : aucune feuille n'écrit une couleur relative, `rgb(from …)`, `color(from …)` ou
 * toute autre fonction de couleur qui part d'une couleur d'origine.
 *
 * Le 01/12, `5d8701bd75` a calculé l'encre et le liseré de chaque marque par
 * `color(from color-mix(…) srgb-linear calc(… max(…)))`, sous un `@supports` de la syntaxe. Dès son
 * déploiement, Ventes, Planning et Banque ont planté au téléphone sous iOS 16, dans Safari comme dans
 * Chrome, qui partagent le même WebKit (signalé sur Discord par deux structures, dont un iPhone X sous
 * iOS 16.7.16). iOS 16.4 et plus reconnaissent la syntaxe, donc le `@supports` les laissait entrer,
 * avec la première implémentation de WebKit. Les pages plantées portaient des centaines de marques,
 * 469 sur Ventes et 200 sur Planning en dev, quand le Plan de culture, qui en porte 2, s'ouvrait.
 * `d5916c9d3` a réservé le bloc à Safari 17.4 et plus, et Ventes s'est rouvert chez la structure qui
 * plantait. Le bloc est ensuite retiré : une marque compose sa teinte brute par `color-mix()`.
 *
 * La syntaxe n'est pas reprise sous une autre condition de `@supports` : le plantage ne se reproduit
 * sur aucun navigateur du poste, et une condition qui écarte les versions fautives ne se vérifie
 * qu'après le déploiement, chez ceux qui plantent.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une couleur relative écrite en JS
 * (`style.setProperty`) ou dans un attribut `style` d'un fichier PHP. Seules les feuilles que git suit
 * sont lues (`\dev\SentinelLib::getFiles()`).
 *
 * Lancement : dev/test package=design file=RelativeColorSentinel
 */
class RelativeColorSentinelTest extends \dev\SentinelTest {

	const RULE = 'relativeColor';

	/**
	 * Les feuilles qui portent encore une couleur relative, par nombre de lignes. Aucune.
	 */
	const DECLARED = [];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {
			$this->addFound(self::RULE, $file, self::findRelativeColors(file_get_contents($path)));
		}

	}

	/**
	 * Les lignes où une fonction de couleur s'ouvre sur `from`. Un commentaire est vidé avant la lecture,
	 * ses sauts de ligne gardés pour que les numéros restent justes.
	 *
	 * @return int[]
	 */
	private static function findRelativeColors(string $css): array {

		$css = preg_replace_callback('/\/\*.*?\*\//s', fn($match) => preg_replace('/[^\n]/', ' ', $match[0]), $css);

		preg_match_all('/(?<![\w-])(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\(\s*from\s/i', $css, $matches, PREG_OFFSET_CAPTURE);

		$found = [];

		foreach($matches[0] as [, $offset]) {
			$found[] = substr_count($css, "\n", 0, $offset) + 1;
		}

		return array_values(array_unique($found));

	}

	public function testDetectors(): void {

		$css = <<<'CSS'
			.a { color: color(from var(--tint) srgb-linear r g b); }
			.b { color: color-mix(in srgb, var(--tint) 66%, black); }
			.c { color: rgb(from red r g b / 50%); }
			/* .d { color: oklch(from red l c h); } */
			@supports (color: color(
				from red srgb r g b)) {}
			.e { background: hsl( from var(--x) h s l); }
			.f { --from: 1; color: color(display-p3 1 0 0); }
			CSS;

		$this->assertEquals([1, 3, 5, 7], self::findRelativeColors($css));

	}

	public function testRelativeColor(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'une couleur relative (rgb(from …), color(from …)…) ne s\'écrit pas : elle a planté Ventes et Planning au téléphone sous iOS 16 le 01/12, même sous un @supports. Composer la teinte par color-mix()');
	}

}
?>
