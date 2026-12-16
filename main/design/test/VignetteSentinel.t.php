<?php
namespace design;

/**
 * Test-sentinelle : une vignette s'écrit par `\main\DesignUi::getVignette()`, jamais par un `util-vignette` écrit à la
 * main dans un attribut class. La fonction pose la vignette autour de l'image puis du texte, la balise que nomme `$tag`,
 * la coupe d'une ellipse que pose `$truncate` et ses classes en plus.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« util-vignette pose une image à gauche et le texte à droite ») : le motif ne relève que la classe d'une valeur de
 * class, en tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui de
 * `CheckListSentinel`. Une classe passée comme valeur (`'util-vignette'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte où la classe vient après moins de 60 caractères de mots, et que suivent jusqu'à sa fin des mots
 * sans accent ni ponctuation, se lit comme une valeur de class et se relève : une ponctuation ou une lettre accentuée
 * l'écarte.
 *
 * Le motif relève la classe nue et sa coupe `util-vignette-truncate`, écrites avec la classe ou seules : une coupe
 * passée à getVignette() par `$class` plutôt que par `$truncate` se relève donc aussi. `util-vignettes` et
 * `util-vignettes-stack`, qui rangent des vignettes à la suite ou les font se chevaucher, sont des conteneurs et
 * passent, comme leur variable (`--util-vignettes-stack-ring`) et un sélecteur (`.util-vignette`).
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La vignette écrite dans une
 * chaîne de JavaScript lui échappe, comme une classe que plus de 59 caractères de classes précèdent dans sa valeur :
 * elles restent à la relecture.
 *
 * Lancement : dev/test package=design file=VignetteSentinel
 */
class VignetteSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'vignetteHandWritten';

	const WORD = 'util-vignette';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-vignette(?:-truncate)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'vignette écrite à la main : passer par \\main\\DesignUi::getVignette(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// Un réseau prend la vignette, les autres groupes gardent leur carte community-member : la classe se choisit
		// dans la balise, et la ramener à getVignette() demande de trancher community-member, un autre lot
		'base/structure/ui/StructureCommunity.u.php' => 1,
		// La fiche des vignettes nomme la classe de son composant ('class' => 'util-vignette'), et celle des aperçus
		// la cite parmi ce qu'elle n'est pas, sans rendre de vignette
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
			$h = '<div class="util-vignette">';
			$h .= '<div class="util-vignette mb-1">';
			$h .= '<span class="util-vignette util-vignette-truncate">';
			$h .= '<a href="'.$url.'" class="util-card util-vignette">';
			$attributes = ['class' => 'util-vignette'];
			$h .= "<div class=\"util-vignette {$class}\">";
			$h .= '<div class="'.$class.' util-vignette">';
			$h .= '<div class="'.($network ? 'util-vignette' : 'community-member').'">';
			$h .= \main\DesignUi::getVignette('div', $image, $content, class: 'util-vignette-truncate');
			$h .= "<b class='util-vignette'>{$image}{$name}</b>";
			$h .= \main\DesignUi::getVignette('div', $image, $content, 'mb-1', truncate: TRUE);
			$h .= '<div class="util-vignettes mt-1">';
			$h .= '<span class="util-vignettes-stack util-vignettes-stack-start">';
			$h .= '<div class="util-deck-summary util-vignettes">';
			$t->qs('.util-vignette > .util-vignette-truncate');
			$style = '--util-vignettes-stack-ring: var(--background)';
			$index = ['DesignUi::getVignette(truncate: TRUE) + util-vignette + util-vignette-truncate'];
			$h .= s("util-vignette pose une image à gauche et le texte à droite, centrés l'un sur l'autre.");
			$h .= '<div class="util-vignetted">';
			// <div class="util-vignette">
			PHP), self::PATTERN));

	}

}
?>
