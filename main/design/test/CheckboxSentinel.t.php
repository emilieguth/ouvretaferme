<?php
namespace design;

/**
 * Test-sentinelle : la case qu'une zone entière coche s'écrit par `\main\DesignUi::getCheckbox()`, jamais par un
 * `util-checkbox` écrit à la main dans un attribut class. La fonction pose la balise, div ou label, la classe, ses
 * classes en plus et ses attributs, autour du contenu que l'appelant a rendu.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« la case util-checkbox se pose en tête à gauche ») : le motif ne relève que la classe d'une valeur de class, en
 * tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui de
 * `RowsSentinel`. Une classe passée comme valeur (`'util-checkbox'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte où la classe vient après moins de 60 caractères de mots, et que suivent jusqu'à sa fin des mots
 * sans accent ni ponctuation, se lit comme une valeur de class et se relève : une ponctuation ou une lettre accentuée
 * l'écarte (« la case util-checkbox se pose en tête à gauche, … »).
 *
 * Le motif ne relève que la classe nue : util-checkbox n'a pas de modificateur. `util-checkbox-select`, posée sur la
 * case d'une ligne pour la barre des éléments cochés, et `util-checkbox-baseline`, posée sur le label d'une case à
 * pastille, sont d'autres composants, que l'appelant passe à FormUi pour le champ ou son label, et passent, comme la
 * variable `--util-checkbox-select-tint`. `FormUi::checkboxes()` ne pose pas util-checkbox : le contrat de ses groupes,
 * se vider, est celui de `\util\CheckboxesEmptyTest`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La case écrite dans une
 * chaîne de JavaScript lui échappe, comme une classe que plus de 59 caractères de classes précèdent dans sa valeur :
 * elles restent à la relecture.
 *
 * Lancement : dev/test package=design file=CheckboxSentinel
 */
class CheckboxSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'checkboxHandWritten';

	const WORD = 'util-checkbox';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-checkbox(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'case util-checkbox écrite à la main : passer par \\main\\DesignUi::getCheckbox(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// La fiche de la case nomme la classe de son composant ('class' => 'util-checkbox'), sans rendre de case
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

		$this->assertEquals([2, 3, 4, 5, 6, 7, 8, 9], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<label class="util-checkbox">';
			$h .= '<div class="util-table-header util-checkbox">';
			$h .= '<div class="util-checkbox planning-grid-box">';
			$attributes = ['class' => 'util-checkbox'];
			$h .= "<div class=\"util-checkbox {$class}\">";
			$h .= '<div class="'.$class.' util-checkbox">';
			$h .= '<span class="util-checkbox"></span>';
			$h .= '<td class="td-min-content"><label class="util-checkbox">'.$form->inputCheckbox('batch[]').'</label></td>';
			$h .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox('batch[]', $id), 'util-table-header');
			$h .= $form->inputCheckbox(NULL, '1', ['class' => 'util-checkbox-select']);
			$h .= $form->inputCheckbox(NULL, '1', ['class' => 'util-checkbox-select batch-all', 'style' => '--util-checkbox-select-tint: var(--success)']);
			$attributes = ['callbackFieldAttributes' => ['class' => 'util-checkbox-baseline']];
			$h .= '<td class="td-checkbox">';
			$t->qs('.util-table-row > .util-checkbox label');
			$index = ['DesignUi::getCheckbox() + util-checkbox'];
			$h .= s("l'en-tête part, la case util-checkbox se pose en tête à gauche, la cellule suit.");
			$h .= '<div class="util-checkboxes">';
			// <label class="util-checkbox">
			PHP), self::PATTERN));

	}

}
?>
