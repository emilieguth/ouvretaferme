<?php
namespace design;

/**
 * Test-sentinelle : la liste plate, des rangs sans colonnes de bureau qui gardent leur forme de carte à toutes les
 * largeurs, s'écrit par `\main\DesignUi::getStack()`, jamais par un `util-table-stack-flat` écrit à la main.
 *
 * Un tableau à colonnes qui passe en cartes au téléphone n'est pas ce composant : il pose `util-table-stack` et
 * `util-list-cards` sur son table ou sa util-table, forme voulue, que `ListCardsSentinel` garde. Le motif ne compte
 * donc que la variante plate.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=TableStackFlatSentinel
 */
class TableStackFlatSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'tableStackFlatHandWritten';

	// Le tri des fichiers lit util-table-stack, que portent aussi les tableaux à colonnes : la liste plate n'ayant aucune
	// écriture à la main, un tri sur la variante ne retiendrait aucun fichier, et le relevé ne prouverait pas sa lecture.
	const WORD = 'util-table-stack';

	const PATTERN = '/(?<![\w.-])util-table-stack-flat(?![\w-])/';

	const MESSAGE = 'liste plate écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getStack($rows, $class), ses rangs par getStackRow() et getStackGroup())';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getStack($rows, 'util-table-stack-grid');
			$h .= '<div class="util-table util-table-stack util-table-stack-flat">'.$rows.'</div>';
			$h .= "<div class=\"util-table util-table-stack util-table-stack-flat {$class}\">";
			$class = 'util-table util-table-stack-flat';
			$h .= attrs(['class' => 'util-table-stack-flat']);
			$h .= '<table class="util-table-stack util-list-cards">';
			$h .= '<div class="util-table util-table-stack util-table-stack-flat-grid">';
			$h .= '<style>.util-table-stack-flat > .util-table-row { }</style>';
			// <div class="util-table-stack-flat">
			PHP), self::PATTERN));

	}

}
?>
