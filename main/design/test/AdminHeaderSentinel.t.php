<?php
namespace design;

/**
 * Test-sentinelle : l'en-tête d'une page d'administration se pose par `\main\AdminUi::getHeader()`,
 * jamais par un `admin-navigation` écrit à la main.
 *
 * Le helper rend la seule forme de cet en-tête : la navigation de l'administration, puis ce que la
 * page y ajoute, sa sous-navigation ou sa recherche, dans une enveloppe que admin.css habille et que
 * stick-xs étend à toute la largeur de l'écran sur téléphone. Une enveloppe recopiée diverge au premier changement du helper
 * sans que rien ne le signale ailleurs qu'à l'écran.
 *
 * Le relevé lit les fichiers de présentation suivis par git, hors du fichier du helper, et prend
 * toute chaîne qui pose `admin-navigation` dans un attribut `class`, nommée par la méthode qui
 * l'écrit. Une enveloppe d'une autre forme que celle du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe passée par un tableau
 * d'attributs, une valeur de `class` coupée par une concaténation avant `admin-navigation`, et une
 * enveloppe écrite en JavaScript.
 *
 * Lancement : dev/test package=design file=AdminHeaderSentinel
 */
class AdminHeaderSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Admin.u.php';

	/**
	 * Les en-têtes d'administration écrits à la main, par `chemin:méthode`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['admin-navigation']) as $file => $tokens) {

			if(self::isPresentation($file) === FALSE or $file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$method, $line]) {
				$this->addFoundKey('adminHeaderHandWritten', $file, $method, $line);
			}

		}

	}

	/**
	 * Les en-têtes écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une
	 * vue est une closure, nommée `{closure}`, et un nom de classe cité dans une phrase n'en écrit pas,
	 * d'où l'attribut `class=` exigé.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$found = [];

		foreach(self::getFunctions($tokens) as [$start, $end]) {

			$method = self::getFunctionName($tokens, $start);

			foreach(array_slice($tokens, $start, $end - $start + 1) as $token) {
				if(
					in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) and
					preg_match('/class=\\\\?["\'][^"\']*\badmin-navigation\b/', $token[1]) === 1
				) {
					$found[] = [$method, $token[2]];
				}
			}

		}

		return $found;

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getHeader', 9]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->header = '<div class="admin-navigation stick-xs">'.$data->nav.'</div>';
				$t->header = new \main\AdminUi()->getHeader('user');
			});
			class A {
				public function getHeader() {
					$items = array_map(function($item) { return $item; }, []);
					return "<div class=\"admin-navigation\">";
				}
				public function help() {
					return s("admin-navigation tient la navigation");
				}
			}
			PHP)));

	}

	public function testAdminHeader(): void {

		$this->assertDeclared('adminHeaderHandWritten', self::HAND_WRITTEN, 'en-tête d\'administration écrit à la main (le code fait foi : le poser par \\main\\AdminUi::getHeader($selection, $more), $more portant la sous-navigation ou la recherche de la page, ou déclarer dans HAND_WRITTEN, avec sa raison, un en-tête d\'une autre forme que celle du helper)');

	}

}
?>
