<?php
namespace design;

/**
 * Test-sentinelle : une rangée de jetons s'écrit par `\main\DesignUi::getChips()`, et chacun de ses jetons par
 * `\main\DesignUi::getChip()`, jamais par un `util-chips` ni un `util-chip` écrits à la main dans un attribut class.
 * getChips() pose la rangée, le modificateur que nomme `$layout` et ses classes en plus ; getChip() pose la balise, a,
 * button ou span, `is-active`, les états que nomme `$states`, ses classes en plus et ses attributs.
 *
 * La page du design system est lue aussi, ses démonstrations passant par les fonctions, et ses textes citent les
 * classes (« une rangée util-chips de jetons is-link ») : le motif ne relève que la classe d'une valeur de class, en
 * tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui de
 * `RowsSentinel`. Une classe passée comme valeur (`'util-chips'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte où la classe vient après moins de 60 caractères de mots, et que suivent jusqu'à sa fin des mots
 * sans accent ni ponctuation, se lit comme une valeur de class et se relève : une ponctuation ou une lettre accentuée
 * l'écarte (« util-chips, une rangée qui passe à la ligne »).
 *
 * Le motif ne relève que les deux classes nues. Les modificateurs de la rangée, `util-chips-lg` et
 * `util-chips-scroll-md-down`, passent : écrits à la main, ils suivent `util-chips`, que le motif relève, et seul un
 * modificateur passé à getChips() par `$class` plutôt que par `$layout` lui échappe. La variable `--util-chip-caret`, qui
 * dessine le chevron, passe aussi. Le jeton qui ouvre une liste ou un panneau relève de `ChipDropdownSentinel`, qui
 * le renvoie à getChipDropdown() ou getChipPanel() : le motif n'écarte que la forme la plus courante de celles que
 * cette sentinelle relève, un `<a class="util-chip` à guillemets doubles, sans attribut ni classe devant, que suit un
 * `data-dropdown` dans la même chaîne et la même balise. Un jeton à liste d'une autre forme (un attribut ou une classe
 * avant `util-chip`, une autre balise que `a`, une chaîne interpolée, quels que soient ses guillemets) se relève ici,
 * et celui dont la classe s'écrit entre guillemets simples, ou dont le `data-dropdown` vient dans une autre chaîne que
 * la classe, se relève ici en plus de `ChipDropdownSentinel`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La rangée ou le jeton écrits
 * dans une chaîne de JavaScript lui échappent, comme une classe que plus de 59 caractères de classes précèdent dans sa
 * valeur, et le jeton à liste écrit en `<a class="util-chip` dans un heredoc ou un nowdoc, que le motif écarte et
 * que `ChipDropdownSentinel` ne lit pas : ils restent à la relecture.
 *
 * Lancement : dev/test package=design file=ChipsSentinel
 */
class ChipsSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'chipsHandWritten';

	const WORD = 'util-chip';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-chips?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))(?!(?<=<a class="util-chip)[ "\'][^<>]*data-dropdown)/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'rangée ou jeton écrits à la main : passer par \\main\\DesignUi::getChips() ou getChip(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elles ne rendent pas';

	const HAND_WRITTEN = [
		// Des rangées de badges ou de boutons, sans un jeton : les secteurs de production d'un profil, ce qu'une structure
		// partage avec un groupe, et les deux rangées de boutons de la recherche de producteurs. getChips() ne porte que
		// des jetons, et une rangée de badges attend son propre composant
		'base/structure/ui/Profile.u.php' => 2,
		'base/structure/ui/StructureCommunity.u.php' => 1,
		'commercialisation/local/ui/Search.u.php' => 2,
		// Les classes citées comme valeurs par la fiche chips et par les renvois « pas pour » des fiches segments, filters
		// et gesturesBar, et le select de FormUi qui prend la forme d'un jeton dans la démonstration de la fiche chips
		'main/design/ui/Design.u.php' => 5,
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

		$this->assertEquals([2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-chips">';
			$h .= '<div class="util-chips mt-2">';
			$h .= '<a href="'.$url.'" class="util-chip is-link">';
			$h .= '<button type="button" class="util-chip is-active">';
			$attributes = ['class' => 'util-chip is-link'];
			$h .= "<span class=\"util-chip {$class}\">";
			$h .= '<div class="'.$class.' util-chips">';
			$h .= '<a class="util-chip is-link" data-ajax="/series/series:filter">';
			$fields = ['class' => 'util-chips mb-1'];
			$h .= '<div class="util-chips mb-2" style="background-color: #373737;">';
			$h .= '<a id="season" class="util-chip" data-dropdown="bottom-start">';
			$h .= '<a class="place-chip util-chip" data-dropdown="bottom-start">';
			$h .= '<span class="util-chip" data-dropdown="bottom-start">';
			$h .= "<a class=\"util-chip {$state}\" data-dropdown=\"bottom-start\">";
			$h .= '<a class="util-chip'.$state.'" data-dropdown="bottom-end">';
			$h .= "<a class='util-chip' data-dropdown='{$placement}'>";
			$h .= \main\DesignUi::getChips($chips, 'lg', 'mb-1');
			$h .= \main\DesignUi::getChip('a', $label, TRUE, ['link'], attributes: ['href' => $url]);
			$h .= '<a class="util-chip is-active" data-dropdown="bottom-start">'.$label.'</a>';
			$caret = 'background-image: var(--util-chip-caret)';
			$h .= '<div class="util-chips-lg">';
			$attributes = ['style' => '--util-chip-height: 2rem'];
			$t->qs('.util-chips > .util-chip');
			$index = ['DesignUi::getChips() · DesignUi::getChip() + util-chips · util-chip'];
			$h .= s("util-chips, une rangée qui passe à la ligne, porte des jetons.");
			// <div class="util-chips">
			PHP), self::PATTERN));

	}

}
?>
