<?php
namespace design;

/**
 * Test-sentinelle : la tête d'un groupe de rangs s'écrit par `\main\DesignUi::getStackGroup()`, en rang ou en
 * intertitre (`layout: 'title'`), jamais par un `util-table-group` écrit à la main, ni par ses états
 * `util-table-group-fold`, `-open`, `-full` et son geste `-toggle`.
 *
 * Les rangs d'un groupe, `util-table-group-sub`, s'écrivent par l'appelant (`getStackGroup()` le dit), et
 * `util-table-groups`, `-rule` et `-band` sont le groupe de colonnes, un autre composant : le motif ne les compte pas.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=StackGroupSentinel
 */
class StackGroupSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'stackGroupHandWritten';

	const WORD = 'util-table-group';

	const PATTERN = '/(?<![\w.-])util-table-group(-fold|-open|-full|-toggle)?(?![\w-])/';

	const MESSAGE = 'tête de groupe écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getStackGroup($label, $count, $open, $annotation, $layout, $class, $attributes), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas)';

	const HAND_WRITTEN = [
		// La première ligne de données d'une culture à plusieurs usages, qui ouvre son groupe : un rang de tableau et non
		// une tête à libellé, qui attend la fonction du rang (getStackRow())
		'production/work/ui/Routine.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getStackGroup($title, NULL, layout: 'title');
			$h .= '<div class="util-table-title util-table-group">'.$title.'</div>';
			$h .= '<div class="util-table-title util-table-group util-table-group-fold">';
			$h .= '<a class="util-table-group-toggle">';
			$class = ' util-table-group';
			$h .= "<div class=\"util-table-row util-table-group-full {$class}\">";
			$h .= '<div class="util-table-row util-table-group-sub">';
			$h .= '<div class="util-table-head util-table-groups">';
			$h .= '<style>.util-table-group-open { }</style>';
			// <div class="util-table-group">
			PHP), self::PATTERN));

	}

}
?>
