<?php
namespace design;

/**
 * Test-sentinelle : un geste icône et libellé s'écrit par `\main\DesignUi::getGestureLabel()`, jamais
 * par une icône suivie d'un libellé `hide-xs-down` écrit à la main.
 *
 * Le helper tient la seule forme de ce libellé : l'icône, puis une espace et le texte dans un span
 * qui disparaît sous 576 px, quand l'icône se comprend seule. Recopiée, la forme a perdu son espace
 * ou en a gagné une seconde d'un écran à l'autre, et seul l'écart du `.btn` en flex le cachait :
 * hors d'un bouton, la même chaîne colle le libellé à l'icône ou l'en écarte deux fois.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper et de la page du design system,
 * qui le présente. Il prend toute chaîne qui ouvre un `<span class="hide-xs-down">`, précédé ou non
 * d'espaces, juste après un appel `\Asset::icon(…)`, et la nomme par la fonction qui l'écrit. Une forme qui ne rend pas
 * exactement la sortie du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une icône rendue par un autre helper ou
 * posée par l'instruction d'avant, un libellé masqué par une autre classe, et un span ouvert dans
 * la même chaîne que ce qui le précède.
 *
 * Lancement : dev/test package=design file=GestureLabelSentinel
 */
class GestureLabelSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';
	const PRESENTATION = 'main/design/ui/Design.u.php';

	/**
	 * Les libellés de geste écrits à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['hide-xs-down']) as $file => $tokens) {

			if($file === self::HELPER or $file === self::PRESENTATION) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('gestureLabelHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les libellés écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne.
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
				$token[0] !== T_CONSTANT_ENCAPSED_STRING or
				preg_match('/^[\'"]\s*<span class=\\\\?["\']hide-xs-down\\\\?["\']>/', $token[1]) !== 1 or
				self::followsIcon($tokens, $position) === FALSE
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
	 * La chaîne en `$position` est-elle concaténée juste après un appel `\Asset::icon(…)` ?
	 */
	private static function followsIcon(array $tokens, int $position): bool {

		if(
			($tokens[$position - 1][1] ?? NULL) !== '.' or
			($tokens[$position - 2][1] ?? NULL) !== ')'
		) {
			return FALSE;
		}

		$depth = 0;

		for($index = $position - 2; $index >= 0; $index--) {

			$depth += match($tokens[$index][1]) {
				')' => 1,
				'(' => -1,
				default => 0
			};

			if($depth === 0) {
				break;
			}

		}

		return (
			strcasecmp($tokens[$index - 1][1] ?? '', 'icon') === 0 and
			($tokens[$index - 2][0] ?? NULL) === T_DOUBLE_COLON and
			strcasecmp(ltrim($tokens[$index - 3][1] ?? '', '\\'), 'Asset') === 0
		);

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getButton', 9], ['getButton', 10], ['getButton', 11], ['{fichier}', 18]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a>'.\Asset::icon('plus-circle').'<span class="hide-xs-down"> '.s("Créer").'</span></a>';
				$t->main = '<a>'.\main\DesignUi::getGestureLabel('plus-circle', s("Créer")).'</a>';
			});
			class A {
				public function getButton() {
					$items = array_map(function($item) { return $item; }, []);
					return \Asset::icon('share', ['class' => 'x']).'<span class="hide-xs-down">'.s("Partager").'</span>';
					return Asset::icon($icon).'<span class="hide-xs-down">  '.$label.'</span>';
					return \Asset::icon(self::getName('x')).' <span class="hide-xs-down">'.$label.'</span>';
				}
				public function help() {
					return '<span class="hide-xs-down">'.s("Seul").'</span>';
					return self::getIcon().'<span class="hide-xs-down"> '.$label.'</span>'.s("hide-xs-down");
				}
			}
			echo \Asset::icon('x').'<span class="hide-xs-down"> Texte</span>';
			PHP)));

	}

	public function testGestureLabel(): void {

		$this->assertDeclared('gestureLabelHandWritten', self::HAND_WRITTEN, 'libellé de geste écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getGestureLabel($icon, $label), qui pose l\'icône puis le libellé masqué sous 576 px, ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qui ne rend pas exactement la sortie du helper)');

	}

}
?>
