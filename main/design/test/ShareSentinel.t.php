<?php
namespace design;

/**
 * Test-sentinelle : une répartition en rangées s'écrit par `\main\DesignUi::getShare()`, ses rangées par
 * `getShareRow()`, son total par `getShareTotal()` et sa phrase de reste par `getShareRest()`, jamais par une
 * `util-share` écrite à la main, ni par ses rangées, ses pistes et ses variantes (`util-share-row`, `-label`, `-detail`,
 * `-value`, `-legend`, `-rest`, `-total`, `-inline`, `-thin`).
 *
 * La piste que deux parts partagent sous un curseur, `util-share-range-*`, est un autre composant, rendu par
 * `\main\ShareRangeUi::get()` : le motif ne la compte pas.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=ShareSentinel
 */
class ShareSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'shareHandWritten';

	const WORD = 'util-share';

	const PATTERN = '/(?<![\w.-])util-share(-row|-label|-detail|-value|-legend|-rest|-total|-inline|-thin)?(?![\w-])/';

	const MESSAGE = 'répartition écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getShare($rows, $inline, $thin, $class, $attributes), getShareRow(), getShareTotal() et getShareRest())';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getShare($rows, inline: TRUE, class: 'util-card');
			$h .= '<div class="util-card util-share">';
			$h .= '<div class="util-share-row">';
			$h .= '<div class="util-share-value color-danger-on-light">= '.$total.'</div>';
			$h .= "<div class=\"util-share util-share-inline {$class}\">";
			$h .= '<p class="util-share-rest">'.$text.'</p>';
			$h .= '<div class="util-share util-share-thin">';
			$h .= '<div class="util-share-range util-share-range-compact">';
			$h .= '<span class="util-share-range-percents">';
			$h .= '<style>.util-share-row { }</style>';
			// <div class="util-share-row">
			PHP), self::PATTERN));

	}

}
?>
