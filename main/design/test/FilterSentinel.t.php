<?php
namespace design;

/**
 * Test-sentinelle : un filtre s'écrit par les fonctions de `\main\DesignUi`, jamais à la main. La bande par
 * `getFilters()` (util-filters), le filtre et son libellé par `getFilter()` (util-filter, util-filter-label), le rail
 * par `getFilterOptions()` (util-filter-options) et l'option par `getFilterOption()` (util-filter-option).
 *
 * Le pli du rail (util-filter-options-fold) passe par le `$fold` de `getFilterOptions()`, et le relevé le lit aussi.
 * La colonne de côté s'écrit par `getFilterNav()`, en menu, au voile ou à la ligne, et ses intitulés par
 * `getFilterNavTitle()` : le relevé lit l'intitulé (util-filter-options-title), et la colonne par
 * util-filter-options, qu'elle porte. util-filter-options-field, l'habillage en rail d'un champ de FormUi, n'est pas
 * relevé : il relève de son type de champ.
 *
 * Reste déclaré, en nombre de lignes par fichier, le rail du planning (Tab), dont une option ouvre la liste des
 * modes d'affichage.
 *
 * La page du design system n'est pas lue : ses démonstrations écrivent encore la famille à la main pour la montrer,
 * et ses textes citent les classes. Le motif ne relève qu'une classe qui finit un attribut ou une chaîne, seule ou
 * suivie d'autres classes.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=FilterSentinel
 */
class FilterSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'filterHandWritten';

	const WORD = 'util-filter';

	const PATTERN = '/(?<![\w.-])util-filter(?:s|-label|-options|-options-fold|-options-title|-option)?(?![\w-])[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$)/';

	const MESSAGE = 'filtre écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getFilters(), getFilter(), getFilterOptions(), getFilterOption(), getFilterNav() et getFilterNavTitle())';

	const HAND_WRITTEN = [
		// Le rail du planning, dont une option ouvre la liste des modes d'affichage
		'production/planning/ui/Tab.u.php' => 3,
	];

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9, 10, 12, 13, 14], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getFilter(s("Saison"), \main\DesignUi::getFilterOptions($options), inline: TRUE);
			$h .= '<div class="util-filters mb-2">';
			$h .= '<div class="util-filter">';
			$h .= '<div class="util-filter-label">'.s("Densité").'</div>';
			$h .= '<a '.attrs($attributes).' class="util-filter-label">';
			$h .= '<div class="util-filter-options mb-1">';
			$h .= '<a href="'.$url.'" class="util-filter-option'.($selected ? ' is-selected' : '').'">';
			$h .= "<a class='util-filter-option is-selected' data-ajax='{$url}'>";
			$h .= $form->openAjax('/formations', ['class' => 'util-filters learning-filters']);
			$h .= '<div class="util-filter-options-field mt-1">';
			$h .= '<div class="util-filter-options util-filter-options-fold"'.$fold.'>';
			$h .= '<div class="util-filter-options-fold mb-1">';
			$h .= '<div class="util-filter-options-title">'.$title.'</div>';
			$h .= s("un util-filter par groupe, avec son util-filter-label, puis son rail");
			$t->qs('.util-filter a.util-filter-option');
			// <div class="util-filter">
			PHP), self::PATTERN));

	}

}
?>
