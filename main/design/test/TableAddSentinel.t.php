<?php
namespace design;

/**
 * Test-sentinelle : le lien qui finit une `util-table`, pour y ajouter un rang ou montrer les suivants, s'écrit par
 * `\main\DesignUi::getTableAdd()`, jamais par un `util-table-add` écrit à la main.
 *
 * La saisie que le lien ouvre à sa place, `util-table-add-entry`, et ses gestes, `util-table-add-actions`, s'écrivent
 * à l'écran, leurs champs suivant les colonnes de la table : le motif ne les compte pas. Il ne compte pas non plus
 * `util-table-add-icon`, qui ne s'écrit que dans le lien.
 *
 * La page du design system est lue aussi, et ses textes citent la classe : le motif ne relève que celle qui finit un
 * attribut ou une chaîne, seule ou suivie d'autres classes.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=TableAddSentinel
 */
class TableAddSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'tableAddHandWritten';

	const WORD = 'util-table-add';

	const PATTERN = '/(?<![\w.-])util-table-add(?![\w-])[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$)/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'lien d\'ajout d\'une table écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getTableAdd($label, $icon, $attributes, $class))';

	const HAND_WRITTEN = [];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getTableAdd($label, 'plus-lg', ['data-aid-admin-add']);
			$h .= '<a class="util-table-row util-table-add" data-dropdown="bottom-start">';
			$h .= '<a class="util-table-row util-table-add planning-harvest-time-add'.($left ? '' : ' hide').'">';
			$h .= '<a '.attrs(['class' => 'util-table-row util-table-add']).'>';
			$class = ' util-table-add';
			$h .= "<a class=\"util-table-row util-table-add {$class}\">";
			$h .= '<a class="'.$class.' util-table-add"><div>';
			$h .= "<a class='util-table-row util-table-add' data-dropdown='bottom-start'>";
			$h .= $form->openAjax($url, ['class' => 'util-table-row util-table-add-entry hide']);
			$h .= '<div class="util-table-add-actions util-table-add-actions-below">';
			$t->qs('.amap-contract-tunnel-pick > :is(.util-table-add, .util-table-add-entry)');
			$h .= s("util-table-add, que rend getTableAdd(), fait de la dernière ligne le geste ; util-table-add garde le survol.");
			$index = ['util-table-add · DesignUi::getTableAdd()'];
			// <a class="util-table-add">
			PHP), self::PATTERN));

	}

}
?>
