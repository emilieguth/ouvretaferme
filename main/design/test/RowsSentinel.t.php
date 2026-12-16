<?php
namespace design;

/**
 * Test-sentinelle : une liste de rangs s'écrit par `\main\DesignUi::getRows()`, et chacun de ses rangs par
 * `\main\DesignUi::getRow()`, jamais par un `util-rows` ni un `util-row` écrits à la main dans un attribut class.
 * getRows() pose la liste, le modificateur que nomme `$layout`, ses classes en plus et ses attributs ; getRow() pose la
 * balise, div, a, summary ou label, l'état `util-row-selected` sous `$selected`, ses classes en plus et ses attributs.
 *
 * La page du design system est lue aussi, ses démonstrations passant par les fonctions, et ses textes citent les
 * classes (« des util-rows en tête de util-sheet-body ») : le motif ne relève que la classe d'une valeur de class, en
 * tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui
 * d'`ActionBarSentinel`. Une classe passée comme valeur (`'util-rows'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte où la classe vient après moins de 60 caractères de mots, et que suivent jusqu'à sa fin des mots
 * sans accent ni ponctuation, se lit comme une valeur de class et se relève : une ponctuation ou une lettre accentuée
 * l'écarte (« util-rows-truncate, posée avec util-rows, … »).
 *
 * Le motif relève les classes nues et leurs modificateurs, `util-rows-flush`, `util-rows-nav`, `util-rows-truncate`,
 * `util-rows-columns` et `util-row-selected`, écrits avec la classe ou seuls : un modificateur passé à getRows() par
 * `$class` plutôt que par `$layout`, ou l'état passé à getRow() par `$class` plutôt que par `$selected`, se relève
 * donc aussi. Les cellules d'un rang (`util-row-title`, `util-row-span`) ne sont pas le composant et passent.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La liste ou le rang écrits
 * dans une chaîne de JavaScript lui échappent, comme une classe que plus de 59 caractères de classes précèdent dans sa
 * valeur : ils restent à la relecture.
 *
 * Lancement : dev/test package=design file=RowsSentinel
 */
class RowsSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'rowsHandWritten';

	const WORD = 'util-row';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-row(?:s(?:-flush|-nav|-truncate|-columns)?|-selected)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'liste ou rang écrits à la main : passer par \\main\\DesignUi::getRows() ou getRow(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elles ne rendent pas';

	const HAND_WRITTEN = [
		// Les droits d'une demande de clé, un pli par domaine : la liste est le corps du pli, sa classe passée à
		// getFold() (contentClass), et getRows() poserait un second conteneur entre le pli et ses rangs
		'framework/api/ui/ClientRequest.u.php' => 2,
		// La classe citée comme valeur dans les renvois « pas pour » de l'index, aux fiches tiles et board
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
			$h = '<div class="util-rows util-rows-flush mb-1">';
			$h .= '<div id="rangs" class="util-rows">';
			$h .= '<a href="'.$url.'" class="util-row">';
			$attributes = ['class' => 'util-row util-row-selected'];
			$h .= "<div class=\"util-row {$class}\">";
			$h .= '<div class="'.$class.' util-row">';
			$h .= '<summary class="util-row util-deck-accent-todo">';
			$fold = ['contentClass' => 'util-rows mt-0 mb-1'];
			$h .= \main\DesignUi::getRows($rows, '', 'mb-1 util-rows-truncate');
			$h .= \main\DesignUi::getRow('div', $cells, ' util-row-selected');
			$h .= \main\DesignUi::getRows($rows, 'flush', 'mb-1');
			$h .= \main\DesignUi::getRow('a', $cells, attributes: ['href' => $url]);
			$h .= '<span class="util-row-title">';
			$h .= '<div class="util-rows-flushy">';
			$t->qs('.util-rows > .util-row');
			$index = ['DesignUi::getRows() · DesignUi::getRow() + util-rows · util-row'];
			$h .= s("util-rows-truncate, posée avec util-rows, tient chaque rang sur une ligne.");
			$h .= s("Des util-rows en tête de util-sheet-body perdent leur filet.");
			$h .= '<div class="util-rowspan">';
			// <div class="util-rows">
			PHP), self::PATTERN));

	}

}
?>
