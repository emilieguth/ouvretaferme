<?php
namespace design;

/**
 * Test-sentinelle : une liste cochée s'écrit par `\main\DesignUi::getCheckList()`, jamais par un `util-check-list`
 * écrit à la main dans un attribut class. La fonction pose la liste, un point par coche puis un point par croix, le
 * modificateur que nomme `$layout` et ses classes en plus, et ne rend rien sans point ni croix.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« util-check-list-no, une croix rouge à la place de la coche ») : le motif ne relève que la classe d'une valeur de
 * class, en tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui de
 * `RowsSentinel`. Une classe passée comme valeur (`'util-check-list'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte où la classe vient après moins de 60 caractères de mots, et que suivent jusqu'à sa fin des mots
 * sans accent ni ponctuation, se lit comme une valeur de class et se relève : une ponctuation ou une lettre accentuée
 * l'écarte.
 *
 * Le motif relève la classe nue, la croix `util-check-list-no` et les colonnes `util-check-list-columns`, écrites avec
 * la classe ou seules : un point exclu écrit à la main, et des colonnes passées à getCheckList() par `$class` plutôt que
 * par `$layout`, se relèvent donc aussi. `util-check-list-scope`, qui donne la forme de la liste cochée aux listes à
 * puces d'un texte écrit dans l'éditeur, est un autre composant et passe, comme les variables de la coche
 * (`--check-disc-size`) et un sélecteur (`.util-check-list`).
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La liste écrite dans une
 * chaîne de JavaScript lui échappe, comme une classe que plus de 59 caractères de classes précèdent dans sa valeur :
 * elles restent à la relecture.
 *
 * Lancement : dev/test package=design file=CheckListSentinel
 */
class CheckListSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'checkListHandWritten';

	const WORD = 'util-check-list';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-check-list(?:-no|-columns)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'liste cochée écrite à la main : passer par \\main\\DesignUi::getCheckList(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// La fiche de la liste cochée nomme la classe de son composant ('class' => 'util-check-list'), sans rendre de liste
		'main/design/ui/Design.u.php' => 1,
	];

	/**
	 * Le motif entre par la valeur de class : la classe qu'il relève commence après `\K`, et c'est là que le mot que le
	 * relevé cherche dans les fichiers doit commencer, comme le socle le veut d'une garde arrière.
	 */
	public function testWordFiltersForThePattern(): void {

		$class = strstr(static::PATTERN, '\K');

		$this->assertTrue($class !== FALSE and str_starts_with(substr($class, 2), static::WORD), 'accorder WORD ('.static::WORD.') au début de la classe que PATTERN relève après \K ('.static::PATTERN.'), sans quoi le relevé écarte les fichiers qui l\'écrivent');

	}

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 6, 7, 8, 9, 10, 11], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<ul class="util-check-list">';
			$h .= '<ul class="util-check-list mb-3">';
			$h .= '<li class="util-check-list-no">'.$point.'</li>';
			$h .= '<ul class="util-check-list util-check-list-columns">';
			$attributes = ['class' => 'util-check-list'];
			$h .= "<ul class=\"util-check-list {$class}\">";
			$h .= '<ul class="'.$class.' util-check-list">';
			$h .= '<ul class="obligations-points util-check-list">';
			$h .= \main\DesignUi::getCheckList($points, class: 'util-check-list-columns');
			$h .= "<li class='util-check-list-no'>{$point}</li>";
			$h .= \main\DesignUi::getCheckList($points, $excluded, 'columns', 'mb-0');
			$h .= '<div class="block-section-recap util-check-list-scope">';
			$classes = [BlockTypeLib::RECAP => 'block-section-recap util-check-list-scope'];
			$h .= '<div class="util-check-list-scope" style="max-width: var(--reading-width);">';
			$t->qs('.util-check-list > li.util-check-list-no');
			$style = '--check-disc-size: 0.7rem';
			$index = ['DesignUi::getCheckList() + util-check-list · util-check-list-no'];
			$h .= s("util-check-list-no, une croix rouge à la place de la coche, pour ce qui est exclu.");
			$h .= '<ul class="util-check-lists">';
			// <ul class="util-check-list">
			PHP), self::PATTERN));

	}

}
?>
