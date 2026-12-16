<?php
namespace design;

/**
 * Test-sentinelle : le geste principal d'un en-tête s'écrit par `\main\DesignUi::getCreateButton()`, ou
 * par `\main\DesignUi::getActionButton()` quand il ne dit pas une création, jamais par un
 * `<a class="btn btn-secondary">` écrit à la main autour de `getGestureLabel()` ou de `getActionLabel()`.
 *
 * Le helper tient la seule forme de ce bouton : le lien en `btn btn-secondary`, ses attributs échappés,
 * puis l'icône et le mot de `getActionLabel()`, qui le garde à toutes les largeurs. Écrit à la main,
 * le bouton se recopie d'un en-tête à l'autre sans passer par le helper qui le nomme.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes). Il prend toute chaîne entre guillemets simples qui finit
 * une balise de classe `btn btn-secondary`, suivie de la concaténation d'un appel à
 * `\main\DesignUi::getGestureLabel()` ou `\main\DesignUi::getActionLabel()`, et la nomme par la
 * fonction qui l'écrit. Aucun n'est excusé : un geste qui dépose, signe, envoie ou prend passe par
 * `getActionButton()`.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux,
 * passée par une variable ou complétée d'une autre classe, un attribut assemblé après `class` dans la
 * même balise, une chaîne entre guillemets doubles qui interpole, un libellé passé par une variable
 * avant d'être concaténé, un libellé appelé autrement que par `\main\DesignUi`, et un bouton
 * écrit ailleurs qu'en PHP.
 *
 * Lancement : dev/test package=design file=CreateButtonSentinel
 */
class CreateButtonSentinelTest extends \dev\SentinelTest {

	public function init() {

		foreach($this->getPhpTokens(['getGestureLabel', 'getActionLabel']) as $file => $tokens) {

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('createButtonHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les boutons écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une
	 * vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée
	 * `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				$token[0] !== T_CONSTANT_ENCAPSED_STRING or
				preg_match('/class=\\\\?["\']btn btn-secondary\\\\?["\'][^>]*>["\']$/', $token[1]) !== 1 or
				in_array(array_column(array_slice($tokens, $position + 1, 4), 1), [
					['.', '\main\DesignUi', '::', 'getGestureLabel'],
					['.', '\main\DesignUi', '::', 'getActionLabel']
				], TRUE) === FALSE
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

		$this->assertEquals([['{closure}', 3], ['getHeader', 9], ['getHeader', 10], ['getHeader', 11], ['{fichier}', 20]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a href="/sale:create" class="btn btn-secondary">'.\main\DesignUi::getGestureLabel('plus-circle', s("Nouvelle vente")).'</a>';
				$t->main = \main\DesignUi::getCreateButton('/sale:create', s("Nouvelle vente"));
			});
			class A {
				public function getHeader() {
					$items = array_map(function($item) { return $item; }, []);
					return '<a href="'.$url.'" class="btn btn-secondary" data-ajax-class="Ajax.Query">'.\main\DesignUi::getGestureLabel('plus-circle', $label).'</a>';
					return '<a href="'.$url.'" class=\'btn btn-secondary\'>'.\main\DesignUi::getGestureLabel('person-plus', $label).'</a>';
					return '<a href="'.$url.'" class="btn btn-secondary">'.\main\DesignUi::getActionLabel('pen', $label).'</a>';
				}
				public function help() {
					return '<a href="'.$url.'" class="btn btn-primary">'.\main\DesignUi::getGestureLabel('plus-circle', $label).'</a>';
					return '<a href="'.$url.'" class="btn btn-secondary">'.\Asset::icon('plus-circle').'</a>';
					return '<a href="'.$url.'" class="btn btn-secondary">'.s("btn btn-secondary").'</a>';
					return '<a data-dropdown="bottom-end" class="btn btn-secondary dropdown-toggle">'.\main\DesignUi::getGestureLabel('plus-circle', $label).'</a>';
				}
			}
			echo '<a class="btn btn-secondary">'.\main\DesignUi::getGestureLabel('plus-circle', $label).'</a>';
			PHP)));

	}

	public function testCreateButton(): void {

		$this->assertDeclared('createButtonHandWritten', [], 'geste principal d\'un en-tête écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getCreateButton($url, $label, $icon, $attributes), qui pose le lien btn btn-secondary, ses attributs et getActionLabel(), ou par \\main\\DesignUi::getActionButton($label, $icon, $attributes) pour un geste qui ne dit pas une création)');

	}

}
?>
