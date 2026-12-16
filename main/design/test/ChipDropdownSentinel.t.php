<?php
namespace design;

/**
 * Test-sentinelle : un jeton qui ouvre une liste s'écrit par `\main\DesignUi::getChipDropdown()`, ou par
 * `getChipPanel()` quand il ouvre un panneau de réglages, jamais par un `<a class="util-chip"
 * data-dropdown="…">` écrit à la main suivi de sa liste.
 *
 * Les deux helpers tiennent la seule forme de ce jeton : le lien `util-chip`, son état, la liste qui le
 * suit en frère immédiat, et pour `getChipDropdown()` son titre facultatif, ce qui précède les valeurs,
 * ses items `dropdown-item`, l'option choisie en `selected` et les gestes du pied de liste. Écrit à la
 * main, le jeton se recopie d'un filtre à l'autre sans passer par le helper qui le nomme. Aucun n'est
 * admis : un panneau dont le contenu n'est pas une liste de valeurs passe par `getChipPanel()`, qui en
 * reçoit le contenu rendu.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), la page du design system comprise, hors des deux helpers
 * (`FUNCTIONS`).
 * Il prend toute chaîne entre guillemets simples qui ouvre un `a` dont la
 * première classe est `util-chip`, quand une chaîne de la même instruction porte `data-dropdown`, et
 * la nomme par la fonction qui l'écrit.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux
 * avant `util-chip` ou passée par une variable, un autre attribut posé avant `class`, un jeton posé
 * sur une autre balise que `a`, un `data-dropdown` posé dans une autre instruction que celle qui ouvre
 * le jeton ou après un `;` écrit dans une chaîne de la même instruction, une chaîne entre guillemets
 * doubles qui interpole, un heredoc ou un nowdoc, et un jeton écrit ailleurs qu'en PHP. À l'inverse, un
 * `data-dropdown` posé sur un autre élément de la même instruction compte le jeton à tort.
 *
 * Lancement : dev/test package=design file=ChipDropdownSentinel
 */
class ChipDropdownSentinelTest extends \dev\SentinelTest {

	/**
	 * Les fonctions qui écrivent le jeton pour tous, par `chemin:fonction` : le reste de leur fichier
	 * reste lu.
	 */
	const FUNCTIONS = [
		'main/main/ui/Design.u.php:getChipDropdown',
		'main/main/ui/Design.u.php:getChipPanel',
	];

	public function init() {

		foreach($this->getPhpTokens(['util-chip']) as $file => $tokens) {

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				if(in_array($file.':'.$function, self::FUNCTIONS, TRUE) === FALSE) {
					$this->addFoundKey('chipDropdownHandWritten', $file, $function, $line);
				}
			}

		}

	}

	/**
	 * Les jetons écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une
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
				preg_match('/<a class=\\\\?["\']util-chip[ \\\\"\']/', $token[1]) !== 1 or
				self::hasDropdown($tokens, $position) === FALSE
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

	/**
	 * Une chaîne de l'instruction ouverte en `$position` porte-t-elle `data-dropdown` ?
	 */
	private static function hasDropdown(array $tokens, int $position): bool {

		for($next = $position; $next < count($tokens) and $tokens[$next][1] !== ';'; $next++) {
			if($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING and str_contains($tokens[$next][1], 'data-dropdown')) {
				return TRUE;
			}
		}

		return FALSE;

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getFilter', 9], ['getFilter', 10], ['{fichier}', 20]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a class="util-chip is-active" data-dropdown="bottom-start">'.$season.'</a>';
				$t->main = \main\DesignUi::getChipDropdown($season, $options, TRUE);
			});
			class A {
				public function getFilter() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<a class="util-chip'.($active ? ' is-active' : '').'" data-dropdown="bottom-end">'.s("Changer").'</a>';
					$h .= '<a class=\'util-chip place-chip\'
						data-dropdown="bottom-start">';
				}
				public function help() {
					$h = '<a class="util-chip">'.s("Bio").'</a>';
					$h = '<a class="util-chips" data-dropdown="bottom-start">';
					$h = '<a class="'.$class.' util-chip" data-dropdown="bottom-start">';
					$h = '<a class="btn" data-dropdown="bottom-start">'.s("util-chip").'</a>';
				}
			}
			echo '<a class="util-chip" data-dropdown="bottom-start">';
			PHP)));

	}

	public function testChipDropdown(): void {

		$this->assertDeclared('chipDropdownHandWritten', [], 'jeton à liste écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getChipDropdown($label, $options, $active, $title, $state, $clear, $more, $placement, $attributes, $before), qui pose le jeton util-chip, sa liste et ses items, un filet pour une valeur NULL, les attributs d\'un item en cinquième élément, ce qui précède les valeurs et les gestes du pied de liste avec leurs attributs, ou par \\main\\DesignUi::getChipPanel($label, $content, $active, $placement, $attributes, $listAttributes) pour un panneau de réglages dont l\'appelant rend le contenu)');

	}

}
?>
