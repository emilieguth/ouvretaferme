<?php
namespace design;

/**
 * Test-sentinelle : une option de `radios()` qui porte une raison sous son libellé s'écrit par
 * `\util\FormUi::radioOption()`, jamais par la paire de `div` écrite à la main.
 *
 * Le helper tient la seule forme de cette option : le libellé dans `field-radio-group-label`, puis la
 * raison dans `field-radio-group-reason`, deux classes que `form.css` met en page ensemble. Écrite à
 * la main, la paire se recopie d'un formulaire à l'autre, et un écart de balise ou de classe passe
 * inaperçu jusqu'à ce que l'option se mette en page autrement que ses voisines.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper et des tests, dont l'attendu
 * écrit le rendu du helper. Il prend toute chaîne qui contient `<div class="field-radio-group-label">`
 * et la nomme par la fonction qui l'écrit, et n'en admet aucun : le helper pose aussi une classe ou un
 * id sur la raison et une util-annotation sous le libellé, donc aucun formulaire n'a de raison de
 * l'écrire à la main.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux ou
 * passée par une variable, une classe de plus ou un autre attribut posé avant `class`, un libellé
 * posé par une autre balise que `div`, et une raison écrite sans libellé.
 *
 * Lancement : dev/test package=design file=RadioOptionSentinel
 */
class RadioOptionSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Form.u.php';

	public function init() {

		foreach($this->getPhpTokens(['field-radio-group-label']) as $file => $tokens) {

			if($file === self::HELPER or str_ends_with($file, '.t.php')) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('radioOptionHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les options écrites à la main, par la fonction de premier niveau qui les écrit et leur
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
				preg_match('/<div class=\\\\?["\']field-radio-group-label\\\\?["\']>/', $token[1]) !== 1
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

		$this->assertEquals([['{closure}', 3], ['getValues', 9], ['getValues', 10], ['{fichier}', 17]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="field-radio-group-label">'.s("Oui").'</div><div class="field-radio-group-reason">'.s("Tout de suite").'</div>';
				$t->main = \util\FormUi::radioOption(s("Oui"), s("Tout de suite"));
			});
			class A {
				public function getValues() {
					$items = array_map(function($item) { return $item; }, []);
					return '<div class="field-radio-group-label">'.$label.'</div><div class="field-radio-group-reason" id="reason">';
					return "<div class=\"field-radio-group-label\">{$label}</div>";
				}
				public function help() {
					return '<div class="field-radio-group-reason">'.s("field-radio-group-label").'</div>';
					return '<div class="'.$class.'">';
				}
			}
			echo '<div class="field-radio-group-label">';
			PHP)));

	}

	public function testRadioOption(): void {

		$this->assertDeclared('radioOptionHandWritten', [], 'option de radios() écrite à la main (le code fait foi : l\'écrire par \\util\\FormUi::radioOption($label, $reason, $class, $id, $annotation), qui pose le libellé, la note sous lui, puis la raison avec sa classe et son id)');

	}

}
?>
