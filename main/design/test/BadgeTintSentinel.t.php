<?php
namespace design;

/**
 * Test-sentinelle : une teinte de marque qui est une donnée, comme la couleur d'un groupe de clients,
 * passe par `\util\ColorUi::getBadgeStyle()` en PHP, ou par `setBadgeTint()` de lime.js en JS, qui
 * posent avec elle `--badge-ink` et `--badge-edge`.
 *
 * Une teinte saisie peut être aussi claire que #FFEB3B ou #FFFFFF. Composée par le seul `color-mix()`
 * de component.css, l'encre d'une telle marque tombe sous 4,5:1 (2,75:1 mesuré dans Chrome le 01/12
 * sur #FFEB3B) et le liseré du survol sous 3:1. Les deux helpers calculent au rendu une encre et une
 * teinte assombries qui tiennent ces seuils, sans couleur relative (voir `RelativeColorSentinel`).
 *
 * Ce qu'elle refuse, dans les fichiers que git suit, hors tests :
 * - en PHP, `--badge-tint:` suivi d'autre chose que `var(--`, une concaténation ou un littéral ;
 * - en JS, `setProperty('--badge-tint'`.
 * Une pose en jeton (`--badge-tint: var(--accounting)`) reste libre : ce n'est pas une donnée.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une teinte posée par une autre écriture
 * (`style.cssText`, un attribut `style` bâti en JS, `--badge-tint` dans une variable PHP qu'on
 * concatène plus loin).
 *
 * Lancement : dev/test package=design file=BadgeTintSentinel
 */
class BadgeTintSentinelTest extends \dev\SentinelTest {

	const RULE = 'badgeTint';

	/**
	 * Les deux helpers, seuls à poser --badge-tint d'une valeur calculée.
	 */
	const HELPERS = [
		'framework/util/ui/Color.u.php',
		'framework/util/static/js/lime.js',
	];

	/**
	 * Les fichiers qui posent encore une teinte saisie sans helper, par nombre de lignes.
	 */
	const DECLARED = [
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(in_array($file, self::HELPERS, TRUE) or str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findPhpPoses(file_get_contents($path)));

		}

		foreach(\dev\SentinelLib::getFiles('.js') as $file => $path) {

			if(in_array($file, self::HELPERS, TRUE)) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findJsPoses(file_get_contents($path)));

		}

	}

	/**
	 * Les lignes où `--badge-tint:` reçoit autre chose qu'un jeton `var(--…)`.
	 *
	 * @return int[]
	 */
	private static function findPhpPoses(string $php): array {
		return self::findLines('/--badge-tint:\s*+(?!var\(--)/', $php);
	}

	/**
	 * Les lignes où `--badge-tint` est posée par `setProperty()`.
	 *
	 * @return int[]
	 */
	private static function findJsPoses(string $js): array {
		return self::findLines('/setProperty\(\s*[\'"]--badge-tint[\'"]/', $js);
	}

	/**
	 * @return int[]
	 */
	private static function findLines(string $pattern, string $text): array {

		preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

		$found = [];

		foreach($matches[0] as [, $offset]) {
			$found[] = substr_count($text, "\n", 0, $offset) + 1;
		}

		return array_values(array_unique($found));

	}

	public function testDetectors(): void {

		$php = <<<'PHP'
			$h = '<span class="badge" style="--badge-tint: '.$eGroup['color'].'">';
			$h = '<span class="badge" style="--badge-tint: #FFEB3B">';
			$h = '<span class="badge" style="--badge-tint: var(--accounting)">';
			$h = '<span class="badge" style="'.\util\ColorUi::getBadgeStyle($eGroup['color']).'">';
			$h = '<span class="badge" style="--badge-tint:'.encode($color).'">';
			$h = '<span class="badge" style="--badge-tint:var(--primary)">';
			PHP;

		$this->assertEquals([1, 2, 5], self::findPhpPoses($php));

		$js = <<<'JS'
			node.style.setProperty('--badge-tint', color);
			setBadgeTint(node, color);
			node.style.setProperty( "--badge-tint", color);
			node.style.setProperty('--badge-ink', ink);
			JS;

		$this->assertEquals([1, 3], self::findJsPoses($js));

	}

	public function testBadgeTint(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'une teinte de marque saisie se pose par \util\ColorUi::getBadgeStyle() (setBadgeTint() en JS), qui pose avec elle --badge-ink et --badge-edge : sur une teinte claire, l\'encre composée par color-mix() tombe sous 4,5:1. Cf. #design-marks du design system');
	}

}
?>
