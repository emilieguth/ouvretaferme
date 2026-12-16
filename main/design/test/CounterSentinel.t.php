<?php
namespace design;

/**
 * Test-sentinelle : un compteur s'écrit par `\main\DesignUi::getCounter()`, jamais par un `util-counter` écrit à la
 * main dans un attribut class. La fonction rend toujours un span, pose la teinte que nomme `$tone`, ses classes en plus
 * et ses attributs, et laisse à l'appelant l'espace qui le précède et la condition qui le retire à zéro.
 *
 * La page du design system est lue aussi, et ses textes citent la classe (« son compte en util-counter ») : le motif
 * ne relève que la classe d'une valeur de class, en tête de chaîne ou juste après `class="`, que seules d'autres
 * classes précèdent et suivent, comme celui de `RowsSentinel`. Une classe passée comme valeur (`'util-counter'` seule
 * dans sa chaîne) est relevée aussi, et se déclare. Un texte où la classe vient après moins de 60 caractères de mots,
 * et que suivent jusqu'à sa fin des mots sans accent ni ponctuation, se lit comme une valeur de class et se relève :
 * une ponctuation ou une lettre accentuée l'écarte (« un util-counter dans l'onglet »).
 *
 * Le motif relève la classe nue et ses teintes, `util-counter-solid` et `util-counter-danger`, écrites avec la classe
 * ou seules : une teinte passée à getCounter() par `$class` plutôt que par `$tone` se relève donc aussi. Une variable
 * CSS (`--util-counter-gap`) et un sélecteur (`.util-counter`) ne l'écrivent pas et passent.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Le compteur écrit dans une
 * chaîne de JavaScript lui échappe, comme les quatre que créent lime.js, cartography.js, seriesSelector.js et
 * seriesSheet.js, et une classe que plus de 59 caractères de classes précèdent dans sa valeur : ils restent à la
 * relecture. `CounterBadgeSentinel` garde à part le nombre posé dans un badge.
 *
 * Lancement : dev/test package=design file=CounterSentinel
 */
class CounterSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'counterHandWritten';

	const WORD = 'util-counter';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-counter(?:-solid|-danger)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'compteur écrit à la main : passer par \\main\\DesignUi::getCounter(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// Des formes que getCounter() ne rend pas. framework/util n'importe rien de main/ : la barre de lot et le total
		// d'une recherche gardent leur compteur
		'framework/util/ui/Batch.u.php' => 1,
		'framework/util/ui/Form.u.php' => 1,
		// La page du design system cite la classe comme valeur, dans la fiche counters et dans le renvoi « pas pour »
		// de la fiche marks
		'main/design/ui/Design.u.php' => 2,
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
			$h = '<span class="util-counter">'.$n.'</span>';
			$h .= '<span id="compte" class="util-counter util-counter-solid">';
			$h .= '<h4>'.$title.' <span class="batch-group-count util-counter"></span></h4>';
			$h .= ' · <span'.($late ? ' class="util-counter util-counter-danger"' : '').'>';
			$attributes = ['class' => 'util-counter'];
			$h .= "<span class=\"util-counter {$class}\">";
			$h .= '<span class="'.$class.' util-counter">';
			$h .= '<small class="util-counter-solid">';
			$h .= \main\DesignUi::getCounter($n, '', 'util-counter-danger');
			$h .= \main\DesignUi::getCounter($n, class: 'ml-1 util-counter-solid');
			$h .= \main\DesignUi::getCounter($n, 'solid', 'batch-item-count');
			$h .= \main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-contains' => 'count']);
			$h .= '<span class="util-counter-gap">';
			$t->qs('#date-tab-points .util-counter')->innerHtml($n);
			$style = '--util-counter-gap: 0';
			$index = ['util-chips + util-chip is-link + util-counter'];
			$h .= s("chacun avec son compte en util-counter, le choisi en is-active.");
			$h .= s("un util-counter dans l'onglet");
			$h .= '<span class="util-counters">';
			// <span class="util-counter">
			PHP), self::PATTERN));

	}

}
?>
