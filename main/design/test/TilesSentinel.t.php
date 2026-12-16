<?php
namespace design;

/**
 * Test-sentinelle : une grille de tuiles s'écrit par `\main\DesignUi::getTiles()`, jamais par un `util-tiles` écrit à
 * la main dans un attribut class. La fonction pose la grille, les modificateurs que liste `$layout`, toujours dans le
 * même ordre, ses classes en plus et ses attributs, et refuse une combinaison de modificateurs qui ne tient pas.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« util-tiles util-tiles-touch, une util-tile-link par geste ») : le motif ne relève que la classe d'une valeur de
 * class, en tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui
 * d'`ActionBarSentinel`. Une classe passée comme valeur (`'util-tiles'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte qui s'ouvre sur la classe et ne porte ensuite que des mots, sans ponctuation jusqu'à sa fin, se lit
 * comme une valeur de class et se relève : la ponctuation qui le coupe l'écarte (« util-tiles range des tuiles, … »).
 * Le motif ne relève que la classe nue, que portait chacune des grilles écrites à la main avant leur passage par la
 * fonction. Les tuiles-liens qu'elle range sont gardées par `TileLinkSentinel`.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Un modificateur écrit sans
 * `util-tiles` (`util-tiles-touch`, `util-tiles-columns`) lui échappe, comme un modificateur passé à `getTiles()` par
 * `$class` plutôt que par `$layout`, la grille écrite dans une chaîne de JavaScript et une classe que plus de 59
 * caractères de classes précèdent dans sa valeur : ils restent à la relecture.
 *
 * Lancement : dev/test package=design file=TilesSentinel
 */
class TilesSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'tilesHandWritten';

	const WORD = 'util-tiles';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-tiles(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'grille de tuiles écrite à la main : passer par \\main\\DesignUi::getTiles(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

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
			$h = '<div class="util-tiles util-tiles-touch mb-2">';
			$h .= '<div id="grille" class="util-tiles">';
			$attributes = ['class' => 'util-tiles util-tiles-2'];
			$h .= "<div class=\"util-tiles {$class}\">";
			$h .= '<div class="'.$class.' util-tiles">';
			$h .= '<div class="landing-grid util-tiles util-tiles-even">';
			$h .= '<div class="util-tiles-touch">';
			$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal'], 'mb-2');
			$t->qs('.util-tiles > .util-tile');
			$index = ['DesignUi::getTiles() + util-tiles · util-tiles-1'];
			$h .= s("Des cases au doigt (util-tiles util-tiles-touch) dans un menu.");
			$h .= '<div class="util-tile util-tile-wide">';
			// <div class="util-tiles">
			PHP), self::PATTERN));

	}

}
?>
