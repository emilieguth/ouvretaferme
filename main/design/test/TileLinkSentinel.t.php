<?php
namespace design;

/**
 * Test-sentinelle : une tuile-lien s'écrit par `\main\DesignUi::getTileLink()`, jamais par un `util-tile-link` ni un
 * `util-tile-link-add` écrits à la main dans un attribut class. La fonction pose la balise, a ou label, la tuile qui
 * ajoute sous `$add`, les états `selected` et `disabled`, ses classes en plus et ses attributs.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« une util-tile-link par geste ») : le motif ne relève que la classe d'une valeur de class, en tête de chaîne ou
 * juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui d'`ActionBarSentinel`. Une
 * classe passée comme valeur (`'util-tile-link'` seule dans sa chaîne) est relevée aussi, et se déclare. Un texte qui
 * s'ouvre sur la classe et ne porte ensuite que des mots, sans ponctuation jusqu'à sa fin, se lit comme une valeur de
 * class et se relève : la ponctuation qui le coupe l'écarte (« util-tile-link fait d'une tuile un lien, … »). Le bloc
 * `util-tile` sans tuile-lien n'est pas ce composant et passe ; la grille qui range les tuiles-liens est gardée par
 * `TilesSentinel`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. La tuile-lien écrite dans
 * une chaîne de JavaScript lui échappe, comme une classe que plus de 59 caractères de classes précèdent dans sa
 * valeur : elles restent à la relecture.
 *
 * Lancement : dev/test package=design file=TileLinkSentinel
 */
class TileLinkSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'tileLinkHandWritten';

	const WORD = 'util-tile-link';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-tile-link(?:-add)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'tuile-lien écrite à la main : passer par \\main\\DesignUi::getTileLink(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [];

	/**
	 * Le motif entre par la valeur de class : la classe qu'il relève commence après `\K`, et c'est là que le mot que le
	 * relevé cherche dans les fichiers doit commencer, comme le socle le veut d'une garde arrière.
	 */
	public function testWordFiltersForThePattern(): void {

		$class = strstr(static::PATTERN, '\K');

		$this->assertTrue($class !== FALSE and str_starts_with(substr($class, 2), static::WORD), 'accorder WORD ('.static::WORD.') au début de la classe que PATTERN relève après \K ('.static::PATTERN.'), sans quoi le relevé écarte les fichiers qui l\'écrivent');

	}

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 6, 7], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<a href="'.$url.'" class="util-tile util-tile-link">';
			$h .= '<label class="util-tile util-tile-link selected">';
			$h .= '<a class="util-tile util-tile-link util-tile-link-add">';
			$attributes = ['class' => 'util-tile util-tile-link-add'];
			$h .= "<a class=\"util-tile util-tile-link {$class}\" {$attributes}>";
			$h .= '<div class="'.$class.' util-tile-link">';
			$h .= \main\DesignUi::getTileLink('a', $content, attributes: ['href' => $url]);
			$t->qs('.util-tile-link.selected');
			$index = ['DesignUi::getTileLink() + util-tile-link · .selected'];
			$h .= s("Des cases au doigt, une util-tile-link par geste.");
			$h .= '<div class="util-tile util-tile-wide">';
			$h .= '<div class="util-tile-linked">';
			// <a class="util-tile util-tile-link">
			PHP), self::PATTERN));

	}

}
?>
