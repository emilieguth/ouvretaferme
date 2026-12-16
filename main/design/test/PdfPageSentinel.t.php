<?php
namespace design;

/**
 * Test-sentinelle : le format d'une page de PDF s'écrit par `\main\PdfUi::getPage()`, jamais par une
 * règle `@page` écrite à la main dans du PHP.
 *
 * Le helper tient la seule forme de cette règle : une page A4 par défaut ou d'un autre format, en
 * portrait ou en paysage, nommée ou non, avec ou sans marge. Écrite à la main, la règle se recopie d'un document à l'autre, perd son format ou sa marge
 * d'une copie à l'autre, et une correction du helper ne l'atteint pas.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui
 * contient `@page`, en majuscules comme en minuscules, et la nomme par la fonction qui l'écrit. Un commentaire n'est pas une chaîne et ne
 * compte pas. Aucune n'est excusée : le ticket de caisse et la page nommée du plan passent par le helper.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une règle `@page` écrite dans une feuille CSS,
 * où une feuille de package règle légitimement sa page, le helper ne servant qu'au PHP ; une règle
 * écrite dans un script, comme celle que `main/main/nodejs/pdf.js` injecte pour la page d'un ticket ;
 * et une règle coupée entre deux chaînes après `@`.
 *
 * Lancement : dev/test package=design file=PdfPageSentinel
 */
class PdfPageSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Pdf.u.php';

	public function init() {

		foreach($this->getPhpTokens(['@page']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('pdfPageHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les chaînes qui contiennent `@page`, par la fonction de premier niveau qui les écrit et leur ligne.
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
				preg_match('/@page(?![\w-])/i', $token[1]) !== 1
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
			new AdaptativeView('pdf', function($data, $t) {
				$t->main = '<style>@page { size: A4; margin: 1cm; }</style>';
				$t->main = \main\PdfUi::getPage('1cm');
			});
			class A {
				public function getPdf() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '@page { size: portrait; }';
					$h = "@page {$name} { size: A4 landscape; }";
					$h = "<style>@page{size:A4}</style>";
					$h = '@PAGE { size: A4; }';
				}
				public function help() {
					// la règle `@page` l'emporte sur Puppeteer
					/* @page plan-print */
					/** Le @page vit ici */
					$h = '@media print { body { margin: 0; } }';
					$h = '@pages';
					$h = '@page-break';
				}
			}
			echo '<style>@page :first { margin: 0; }</style>';
			?>
			<style>@page { size: A4; }</style>
			PHP);

		$this->assertEquals([['{closure}', 3], ['getPdf', 9], ['getPdf', 10], ['getPdf', 11], ['getPdf', 12], ['{fichier}', 23], ['{fichier}', 25]], self::findHandWritten($tokens));

	}

	public function testPdfPage(): void {

		$this->assertDeclared('pdfPageHandWritten', [], 'règle @page écrite à la main (le code fait foi : l\'écrire par \\main\\PdfUi::getPage($margin, $landscape, $size, $name), qui pose le format, l\'orientation, la marge et le nom de la page)');

	}

}
?>
