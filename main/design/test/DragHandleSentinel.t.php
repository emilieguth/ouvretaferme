<?php
namespace design;

/**
 * Test-sentinelle : la poignée d'un élément qu'on range en glissant s'écrit par `\main\DesignUi::getDragHandle()`,
 * jamais par un `util-drag-handle` écrit à la main.
 *
 * La poignée du plan de la parcelle (`production/map/ui/Plan.u.php`, `plan-schema-plot-handle`) n'est pas ce
 * composant : elle précède le nom de la parcelle saisie par un glissé natif propre au plan (`plan.js`), et ne
 * porte pas `util-drag-handle`. Elle reste hors de la règle.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=DragHandleSentinel
 */
class DragHandleSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'dragHandleHandWritten';

	const WORD = 'util-drag-handle';

	const PATTERN = '/(?<![\w.-])util-drag-handle(?![\w-])/';

	const MESSAGE = 'poignée de glisser écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDragHandle())';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getDragHandle();
			$h .= '<span class="util-drag-handle block-plan-grip">'.\Asset::icon('grip-vertical').'</span>';
			$h .= attrs(['class' => 'util-drag-handle']);
			$h .= "<span class=\"{$class} util-drag-handle\">";
			$h .= '<table data-sort-handle=".tr-title .util-drag-handle">';
			$h .= '<span class="util-drag-handle-wide">';
			// <span class="util-drag-handle">
			PHP), self::PATTERN));

	}

}
?>
