<?php
namespace design;

/**
 * Test-sentinelle : un bouton qui ouvre le choix d'un fichier s'écrit par `\util\FormUi::fileButton()`,
 * jamais par un `<label class="btn …">` écrit à la main autour d'un champ de fichier caché.
 *
 * Le helper tient la seule forme de ce bouton : le label en `btn`, l'icône et le libellé, puis le champ de
 * fichier en `hide`, que le clic sur le label ouvre. Écrit à la main, le bouton se recopie d'un écran à
 * l'autre sans passer par le helper qui le nomme.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors de la page du design system, qui présente le bouton, et
 * hors du helper lui-même (`FUNCTIONS`).
 * Il prend toute chaîne constante qui ouvre un `label` dont la première classe est `btn`, et la nomme
 * par la fonction qui l'écrit. Un label dont le rendu s'écarte de celui du helper se déclare avec sa
 * raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux avant
 * `btn` ou passée par une variable, un autre attribut posé avant `class`, une chaîne entre guillemets
 * doubles qui interpole, un bouton écrit ailleurs qu'en PHP, et un bouton écrit à la main dans une
 * fonction déjà déclarée, que sa clé `chemin:fonction` couvre avec celui qui l'est. À l'inverse, elle
 * compte tout label en `btn`, qu'il enveloppe un champ de fichier ou non.
 *
 * Lancement : dev/test package=design file=FileButtonSentinel
 */
class FileButtonSentinelTest extends \dev\SentinelTest {

	const EXCLUDED = [
		'main/design/ui/Design.u.php',
	];

	/**
	 * La fonction elle-même, qui écrit le bouton pour tous, par `chemin:fonction` : le reste de son
	 * fichier reste lu.
	 */
	const FUNCTIONS = 'framework/util/ui/Form.u.php:fileButton';

	/**
	 * Les labels écrits à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['<label']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE)) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				if($file.':'.$function !== self::FUNCTIONS) {
					$this->addFoundKey('fileButtonHandWritten', $file, $function, $line);
				}
			}

		}

	}

	/**
	 * Les labels écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une vue
	 * est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				$token[0] !== T_CONSTANT_ENCAPSED_STRING or
				preg_match('/<label class=\\\\?["\']btn[ \\\\"\']/', $token[1]) !== 1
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

		$this->assertEquals([['{closure}', 3], ['getAdd', 9], ['getAdd', 10], ['getAdd', 11], ['{fichier}', 19]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<label class="btn btn-outline-primary">'.$form->file('file', ['class' => 'hide']).'</label>';
				$t->main = $form->fileButton('file', s("Ajouter un fichier"));
			});
			class A {
				public function getAdd() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<label class="btn '.$class.'">';
					$h .= '<label class=\'btn btn-primary\' data-drop-primary>';
					$h .= "<label class=\"btn btn-outline-primary\">";
				}
				public function help() {
					$h = '<label class="btn-group">';
					$h = '<label class="'.$class.' btn">';
					$h = '<label for="file" class="btn">';
				}
			}
			echo '<label class="btn">';
			PHP)));

	}

	public function testFileButton(): void {

		$this->assertDeclared('fileButtonHandWritten', self::HAND_WRITTEN, 'bouton de fichier écrit à la main (le code fait foi : l\'écrire par \\util\\FormUi::fileButton($name, $label, $attributes, $class, $labelAttributes), qui pose le label btn avec ses attributs, le libellé et le champ de fichier en hide, ou déclarer dans HAND_WRITTEN, avec sa raison, un label dont le rendu s\'écarte de celui du helper)');

	}

}
?>
