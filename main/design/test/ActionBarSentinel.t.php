<?php
namespace design;

/**
 * Test-sentinelle : une rangée util-action s'écrit par `\main\DesignUi::getActionBar()`, jamais par un `util-action`,
 * un `util-action-fold` ni un `util-action-fold-aside` écrits à la main dans un attribut class. La fonction pose la
 * rangée, ses classes en plus et ses attributs, et sous `$fold` le titre de page long et ses gestes.
 *
 * La page du design system est lue aussi, ses démonstrations passant par la fonction, et ses textes citent la classe
 * (« util-title · util-action », « plutôt que util-action-fold ») : le motif ne relève que la classe d'une valeur de
 * class, en tête de chaîne ou juste après `class="`, que seules d'autres classes précèdent et suivent. Il entre dans la
 * valeur, avance sur ses classes, 60 caractères au plus, jusqu'au mot (`\K` jette ce qui précède) et regarde devant lui
 * que la valeur ne contient plus que des classes avant de se fermer : aucune garde arrière de longueur variable, que
 * les PCRE2 plus anciens ne compilent pas. Un commentaire n'est pas une chaîne, et un sélecteur (`.util-action`) a son point devant.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Lancement : dev/test package=design file=ActionBarSentinel
 */
class ActionBarSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'actionBarHandWritten';

	const WORD = 'util-action';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-action(?:-fold(?:-aside)?)?(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'rangée util-action écrite à la main : passer par \\main\\DesignUi::getActionBar()';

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
			$h = '<div id="barre" class="util-action mb-1">';
			$h .= '<div class="'.$class.' util-action">';
			$attributes = ['class' => 'util-action'];
			$h .= "<div class=\"util-action {$class}\">";
			$h .= '<div class="util-action-fold-aside">';
			$h .= '<div class="util-action util-action-fold mt-2">';
			$h .= \main\DesignUi::getActionBar('<h3>util-action</h3>', $end);
			$t->qs('.util-action > a');
			$index = ['util-title · util-action'];
			$h .= s("Un en-tête d'écran, à prendre plutôt que util-action-fold");
			// <div class="util-action">
			$h .= '<div class="util-actions">';
			PHP), self::PATTERN));

	}

}
?>
