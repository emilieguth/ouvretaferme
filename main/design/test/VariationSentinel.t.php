<?php
namespace design;

/**
 * Test-sentinelle : une pastille de variation s'écrit par `\main\DesignUi::getVariation()`, jamais par une
 * `util-variation` ou l'un de ses modificateurs écrits à la main.
 *
 * La fonction tient la seule correspondance entre le sens d'un écart pour qui lit (bon, mauvais, neutre, au-dessus ou
 * au-dessous d'une référence) et le modificateur qui le teinte. Écrite à la main, chaque écran refaisait cette
 * correspondance à sa façon, jusqu'à une paire de teintes propre à la mercuriale (`quotation-chip-above`).
 *
 * Le motif prend la classe et ses modificateurs, `util-variation-` assemblé avec un sens compris, mais pas
 * `util-figure-variation`, que le tiret qui la précède écarte.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=VariationSentinel
 */
class VariationSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'variationHandWritten';

	const WORD = 'util-variation';

	const PATTERN = '/(?<![\w.-])util-variation(?!\w)/';

	const MESSAGE = 'pastille de variation écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getVariation($text, $tone, $attributes))';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getVariation('+12 %', 'good');
			$h .= '<span class="util-variation">'.$text.'</span>';
			$h .= '<span class="util-variation util-variation-'.($gap > 0 ? 'up' : 'down').'">';
			$h .= "<span class=\"util-variation {$class}\">";
			$direction = 'util-variation-neutral';
			$h .= '<div class="util-figure-variation util-figure-variation-up">';
			$h .= '<style>.util-variation { }</style>';
			$h .= '<span style="--variation-above: red">';
			// <span class="util-variation">
			PHP), self::PATTERN));

	}

}
?>
