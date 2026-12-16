<?php
namespace design;

/**
 * Test-sentinelle : une ligne de panier s'écrit par `\main\DesignUi::getBasketRow()`, sa tête par `getBasketHead()` et
 * le bloc de ses totaux par `getBasketTotals()`, jamais par un `util-basket-row`, `util-basket-head`,
 * `util-basket-total`, `util-basket-totals` ou `util-basket-icon` écrit à la main, ni par ses variantes
 * `util-basket-row-link`, `-muted` et `-danger`.
 *
 * `util-basket-row-fold` et `util-basket-row-open`, le pli de la ligne qu'on modifie, que l'écran écrit et que la
 * fonction pose par `$fold`, et l'état ouvert, que le script de l'écran pose, ne sont pas rendus par la fonction, et
 * `util-basket-bar` est un autre composant : le motif ne les compte pas.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=BasketRowSentinel
 */
class BasketRowSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'basketRowHandWritten';

	const WORD = 'util-basket';

	const PATTERN = '/(?<![\w.-])util-basket(-row|-head|-total|-totals|-icon|-row-link|-row-muted|-row-danger)(?![\w-])/';

	const MESSAGE = 'ligne de panier écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBasketRow($label, $value, $icon, $sub, $annotation, $total, $tone, $link, $attributes, $class, $labelLink, $iconAttributes, $labelAttributes, $valueAttributes, $fold), getBasketHead($title, $icon, $sub) ou getBasketTotals($rows, $class), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elles ne rendent pas)';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getBasketRow(s("Total"), $value, total: TRUE);
			$h .= '<div class="util-basket-row util-basket-head">';
			$h .= '<span class="util-basket-icon">'.$icon.'</span>';
			$h .= '<div class="util-basket-row util-basket-total">';
			$h .= "<a class=\"{$class} util-basket-row-link\">";
			$h .= '<div class="util-basket-totals entry-receipt-totals">';
			$h .= attrs(['class' => 'util-basket-row-muted']);
			$h .= '<div class="util-basket-row-fold">';
			$h .= '<div class="util-basket-bar">';
			$h .= '<style>.util-basket-row { }</style>';
			// <div class="util-basket-row">
			PHP), self::PATTERN));

	}

}
?>
