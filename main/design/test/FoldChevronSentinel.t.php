<?php
namespace design;

/**
 * Test-sentinelle : le chevron d'un pli s'écrit par `\main\DesignUi::getFoldChevron()`, jamais par un
 * `util-fold-chevron` écrit à la main, qu'il suive la tête d'un pli (`util-fold-head`), le lien d'un groupe de
 * tableau (`tbody-group-toggle`, `util-table-group-toggle`) ou la tête propre à un écran.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Le chevron créé en
 * JavaScript (`seriesSheet.js`) reste à la relecture.
 *
 * Lancement : dev/test package=design file=FoldChevronSentinel
 */
class FoldChevronSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'foldChevronHandWritten';

	const WORD = 'util-fold-chevron';

	const PATTERN = '/(?<![\w.-])util-fold-chevron(?![\w-])/';

	const MESSAGE = 'chevron de pli écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getFoldChevron(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'il ne rend pas)';

	const HAND_WRITTEN = [
		// La rubrique repliée de FormUi : framework/util ne dépend pas de main, il n'appelle pas DesignUi
		'framework/util/ui/Form.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<button type="button" class="util-fold-head">'.$label.\main\DesignUi::getFoldChevron().'</button>';
			$h .= '<span class="util-fold-chevron">'.\Asset::icon('chevron-down').'</span>';
			$h .= '<a class="tbody-group-toggle">'.$title.'<span class="util-fold-chevron">'.\Asset::icon('chevron-down').'</span></a>';
			$h .= "<span class=\"util-fold-chevron {$class}\">";
			$h .= '<span class="util-fold-chevron block-plan-fold" data-block-plan-fold>';
			$h .= '<span class="util-fold-chevrons">';
			$h .= '<style>.util-fold-chevron { }</style>';
			$h .= '<span style="--util-fold-chevron-size: 1rem">';
			// <span class="util-fold-chevron">
			PHP), self::PATTERN));

	}

}
?>
