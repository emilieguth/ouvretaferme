<?php
namespace design;

/**
 * Test-sentinelle : un bloc d'accueil s'écrit par `\main\DesignUi::getWelcome()`, jamais par une
 * balise `util-welcome` écrite à la main.
 *
 * Le helper tient la seule forme de ce bloc : le titre sur toute la largeur, puis le texte et ses
 * boutons d'un côté, la mascotte de l'autre, dans `util-welcome-title`, `util-welcome-text` et
 * `util-welcome-mascot`. Le titre et la mascotte sont facultatifs, plusieurs mascottes se rangent en
 * groupe, et le titre passe en h1 quand il est celui de la page. Écrit à la main, l'accueil se recopie
 * d'un écran à l'autre et perd une de ses parties d'une copie à l'autre.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui ouvre
 * une balise dont la première classe est `util-welcome`, que d'autres attributs précèdent `class` ou
 * non, et la nomme par la fonction qui l'écrit. Aucun n'est excusé.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe passée par une variable, une autre
 * classe posée avant `util-welcome`, un attribut assemblé avant `class` dans la même balise, un
 * accueil écrit ailleurs qu'en PHP.
 *
 * Lancement : dev/test package=design file=WelcomeSentinel
 */
class WelcomeSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	public function init() {

		foreach($this->getPhpTokens(['util-welcome']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('welcomeHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les balises dont la première classe est `util-welcome`, par la fonction de premier niveau qui les
	 * écrit et leur ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute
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
				preg_match('/<[a-z]+ [^>]*class=\\\\?["\']util-welcome[ \\\\"\']/', $token[1]) !== 1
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
				$t->main = '<div class="util-welcome">'.$text.'</div>';
				$t->main = \main\DesignUi::getWelcome($title, $text, $mascot);
			});
			class A {
				public function getHead() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<div class="util-welcome mb-3">';
					$h = "<div id=\"accueil\" class=\"util-welcome {$class}\">";
					$h = '<div class="util-welcome'.($class === '' ? '' : ' '.$class).'">';
				}
				public function help() {
					$h = '<div class="util-welcome-text">';
					$h = '<div class="util-welcome-mascot learning-friends">';
					$h = '<div class="'.$class.' util-welcome">';
					$h = s("util-welcome");
				}
			}
			echo '<section class=\'util-welcome\'>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getHead', 9], ['getHead', 10], ['getHead', 11], ['{fichier}', 20]], self::findHandWritten($tokens));

	}

	public function testWelcome(): void {

		$this->assertDeclared('welcomeHandWritten', [], 'accueil écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getWelcome($title, $text, $mascot, $buttons, $class, $heading), qui pose le titre, le texte, ses boutons et la mascotte ou le groupe de mascottes)');

	}

}
?>
