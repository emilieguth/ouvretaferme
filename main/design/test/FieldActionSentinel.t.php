<?php
namespace design;

/**
 * Test-sentinelle : un lien d'action posé sous un champ s'écrit par `\util\FormUi::getFieldAction()`,
 * jamais par un `<div class="field-action">` écrit à la main.
 *
 * Le helper tient la seule forme de ce bloc : le `div` de la classe `field-action`, que `form.css` met
 * en page sous le champ, une classe propre à l'écran s'il en faut une, puis les liens. Écrit à la
 * main, le bloc se recopie d'un formulaire à l'autre sans passer par le helper qui le nomme.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui
 * ouvre un `div` dont la première classe est `field-action`, et la nomme par la fonction qui l'écrit. Un bloc dont le rendu s'écarte de celui du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux,
 * passée par une variable ou interpolée juste après `field-action`, une autre classe posée avant
 * `field-action`, un autre attribut ou plus d'une espace avant `class`, un bloc posé par une autre
 * balise que `div` ou écrit ailleurs qu'en PHP, et un bloc écrit à la main dans une fonction déjà
 * déclarée, que sa clé `chemin:fonction` couvre avec celui qui l'est.
 *
 * Lancement : dev/test package=design file=FieldActionSentinel
 */
class FieldActionSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Form.u.php';

	/**
	 * Les blocs écrits à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['field-action']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('fieldActionHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les blocs écrits à la main, par la fonction de premier niveau qui les écrit et leur
	 * ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée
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
				preg_match('/<div class=\\\\?["\']field-action[ \\\\"\']/', $token[1]) !== 1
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

		$this->assertEquals([['{closure}', 3], ['getField', 9], ['getField', 10], ['{fichier}', 17]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="field-action"><a data-action="repeat">'.s("Répéter").'</a></div>';
				$t->main = \util\FormUi::getFieldAction('<a data-action="repeat">'.s("Répéter").'</a>');
			});
			class A {
				public function getField() {
					$items = array_map(function($item) { return $item; }, []);
					return '<div class="field-action cultivation-periods-field">'.$link.'</div>';
					return "<div class=\"field-action\">{$link}</div>";
				}
				public function help() {
					return '<div class="field-actions">'.s("field-action").'</div>';
					return '<div class="'.$class.' field-action">';
				}
			}
			echo '<div class=\'field-action\'>';
			PHP)));

	}

	public function testFieldAction(): void {

		$this->assertDeclared('fieldActionHandWritten', self::HAND_WRITTEN, 'lien d\'action sous un champ écrit à la main (le code fait foi : l\'écrire par \\util\\FormUi::getFieldAction($text, $class), qui pose le div field-action et la classe de l\'écran, ou déclarer dans HAND_WRITTEN, avec sa raison, un bloc dont le rendu s\'écarte de celui du helper)');

	}

}
?>
