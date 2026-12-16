<?php
namespace design;

/**
 * Test-sentinelle : la roue d'une liste d'actions s'écrit par `\main\DesignUi::getGear()`, jamais par un
 * bouton `dropdown-toggle` écrit à la main autour de l'icône `gear-fill`, et les trois points des actions
 * complémentaires d'une tête d'écran par `\main\DesignUi::getMoreActions()`, qui rend son bouton autour de
 * l'icône `three-dots-vertical`, sans `dropdown-toggle` ni sa flèche.
 *
 * Le helper tient la seule forme de chacun, `btn btn-color-primary` pour la roue et `btn btn-only-icon
 * btn-outline-secondary` pour les trois points, un `button` dont la liste s'ouvre dessous, calée sur son bord
 * droit, suivi de sa `dropdown-list` et de son titre facultatif. Écrite à la main, la roue se recopie, change
 * de couleur ou de sens d'une copie à l'autre, et une correction du helper ne l'atteint pas.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne constante
 * dont l'attribut `class` porte `dropdown-toggle`, suivie aussitôt de `.` puis de
 * `\Asset::icon('gear-fill')`, et la nomme par la fonction qui l'écrit. Elle prend de même toute chaîne dont
 * la classe porte `btn`, suivie des trois points, en toute couleur et flèche ou non. L'onglet-menu d'une
 * rangée d'onglets, un `tab-item` sans `btn`, est un autre objet. Elle n'en admet aucun : le helper pose
 * aussi la classe de la liste, son placement, les attributs du bouton et sa couleur, et
 * `\main\DesignUi::getGearPlaceholder()` la place d'une roue absente.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un bouton dont une variable coupe la balise entre
 * sa classe et l'icône (`'class="dropdown-toggle btn '.$btn.'">'`, ou le `onrender` des trois points de
 * `production/map/ui/Scene.u.php:getMore`), la chaîne qui précède l'icône ne portant plus la classe, une
 * icône passée par une variable, et une roue écrite dans un fichier JavaScript.
 *
 * Lancement : dev/test package=design file=GearSentinel
 */
class GearSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	public function init() {

		foreach($this->getPhpTokens(['gear-fill', 'three-dots-vertical']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('gearHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les roues écrites à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une vue
	 * est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if($token[0] !== T_CONSTANT_ENCAPSED_STRING) {
				continue;
			}

			$handWritten = match(self::getIcon(array_slice($tokens, $position + 1, 6))) {
				'gear-fill' => self::hasClass($token[1], 'dropdown-toggle'),
				'three-dots-vertical' => self::hasClass($token[1], 'btn'),
				default => FALSE
			};

			if($handWritten === FALSE) {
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
	 * L'attribut `class` de la chaîne porte-t-il cette classe ?
	 */
	private static function hasClass(string $string, string $class): bool {
		return preg_match('/class=\\\\?["\'][^"\']*(?<![\w-])'.preg_quote($class, '/').'(?![\w-])/', $string) === 1;
	}

	/**
	 * L'icône que posent les six jetons qui suivent la chaîne, quand ils forment `.\Asset::icon('<icône>')`,
	 * sinon NULL.
	 */
	private static function getIcon(array $tokens): ?string {

		if(count($tokens) < 6) {
			return NULL;
		}

		[$concat, $class, $colon, $method, $parenthesis, $icon] = $tokens;

		if(
			$concat[0] !== '.' or
			in_array($class[1], ['\Asset', 'Asset'], TRUE) === FALSE or
			$colon[0] !== T_DOUBLE_COLON or
			$method[1] !== 'icon' or
			$parenthesis[0] !== '(' or
			$icon[0] !== T_CONSTANT_ENCAPSED_STRING
		) {
			return NULL;
		}

		return substr($icon[1], 1, -1);

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a class="dropdown-toggle btn btn-readonly btn-xs">'.\Asset::icon('gear-fill').'</a>';
				$t->main = \main\DesignUi::getGear($items);
			});
			class A {
				public function getMenu() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<a data-dropdown="bottom-end" class="btn btn-color-primary dropdown-toggle">'.\Asset::icon('gear-fill').'</a>';
					$h = '<button type="button" data-dropdown="bottom-end" class="dropdown-toggle btn btn-sm">'.Asset::icon("gear-fill").'</button>';
					$h = "<a class=\"btn dropdown-toggle\">".\Asset::icon('gear-fill')."</a>";
				}
				public function help() {
					$h = '<a data-dropdown="bottom-end" class="dropdown-toggle btn '.$btn.'">'.\Asset::icon('gear-fill').'</a>';
					$h = '<a class="btn dropdown-toggle">'.\Asset::icon('three-dots-vertical').'</a>';
					$h = '<a data-dropdown="bottom-end" class="tab-item">'.\Asset::icon('three-dots-vertical').'</a>';
					$h = '<a class="btn btn-color-primary">'.\Asset::icon('three-dots-vertical').'</a>';
					$h = '<a class="btn dropdown-toggle-split">'.\Asset::icon('gear-fill').'</a>';
					$h = '<a class="btn btn-outline-primary">'.\Asset::icon('gear-fill').'</a>';
					$h = '<a class="btn dropdown-toggle">'.' '.\Asset::icon('gear-fill').'</a>';
				}
			}
			class B {
				public function getMore() {
					$h = '<button type="button" data-dropdown="bottom-end" class="btn btn-color-primary">'.\Asset::icon('three-dots-vertical').'</button>';
					$h = '<a class="btn btn-form dropdown-toggle" data-dropdown="bottom-end">'.\Asset::icon('three-dots-vertical').'</a>';
				}
			}
			echo '<span class="dropdown-toggle btn not-visible">'.\Asset::icon('gear-fill').'</span>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getMenu', 9], ['getMenu', 10], ['getMenu', 11], ['help', 15], ['help', 17], ['getMore', 25], ['getMore', 26], ['{fichier}', 29]], self::findHandWritten($tokens));

	}

	public function testGear(): void {

		$this->assertDeclared('gearHandWritten', [], 'roue écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getGear($items, $title, $class, $listClass, $placement, $attributes, $onDark), ou par \\main\\DesignUi::getMoreActions($items, $title) pour les trois points d\'une tête d\'écran, qui posent le bouton et sa dropdown-list ; la place d\'une roue absente par \\main\\DesignUi::getGearPlaceholder())');

	}

}
?>
