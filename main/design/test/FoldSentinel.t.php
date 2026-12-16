<?php
namespace design;

/**
 * Test-sentinelle : un rang `util-fold-row` s'écrit par `\main\DesignUi::getFoldRow()`, jamais à la main.
 *
 * La classe et le geste vont ensemble. La feuille replie le rang sous 768 px sur sa seule classe, et le geste
 * de `MainFoldEntry` (`fold.js`), qui l'ouvre, lit la même classe : un rang qui la porte sans que le fichier soit
 * chargé garde ses prix masqués au téléphone, sans rien pour les ouvrir. Le helper pose la classe et charge le
 * script dans le même appel, c'est donc le seul endroit qui l'écrit.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`, `vendor` et
 * les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui écrit la classe : dans un
 * attribut `class=`, en guillemets simples, doubles, échappés pour PHP ou encodés pour HTML, ou dans une chaîne
 * faite seulement de noms de classes, comme celles qu'on concatène à un attribut ou qu'on passe à `'class' =>`.
 * Un texte qui la nomme, comme une annotation de /design, n'est pas relevé. Il nomme le cas par la fonction qui
 * l'écrit. Aucun n'est excusé.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en morceaux (`'util-fold-'.$suffix`),
 * une classe passée par une variable ou une constante qui ne la contient pas en entier, et une classe posée en
 * JavaScript, que `fold.js` ne pose pas.
 *
 * Lancement : dev/test package=design file=FoldSentinel
 */
class FoldSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	public function init() {

		foreach($this->getPhpTokens(['util-fold-row']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('foldRowHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les chaînes qui écrivent la classe, par la fonction de premier niveau qui les écrit et leur ligne. Une vue
	 * est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				self::writesClass($token) === FALSE
			) {
				continue;
			}

			$function = '{fichier}';

			foreach($functions as [$start, $end]) {
				if($position > $start and $position < $end) {
					$function = self::getFunctionName($tokens, $start);
				}
			}

			$found[] = [$function, $token[2]];

		}

		return $found;

	}

	private static function writesClass(array $token): bool {

		$class = '(?<![a-z0-9_-])util-fold-row(?![a-z0-9_-])';

		if(preg_match('/class\s*=\s*(?:\\\\?["\']|&quot;|&#0?39;)[^"\'<>]*'.$class.'/', $token[1]) === 1) {
			return TRUE;
		}

		$value = ($token[0] === T_CONSTANT_ENCAPSED_STRING) ? substr($token[1], 1, -1) : $token[1];

		// Une chaîne faite seulement de noms de classes, entière ou fermant l'attribut qu'elle complète.
		return (preg_match('/^\s*(?:[a-z0-9_-]+\s+)*'.$class.'(?:\s+[a-z0-9_-]+)*\s*(?:$|(?:\\\\?["\']|&quot;|&#0?39;)(?:[\s>\/]|$))/', $value) === 1);

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getRow', 8], ['getRow', 9], ['getRow', 10], ['getRow', 11], ['getRow', 12], ['getRow', 13], ['{fichier}', 22]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="util-table-row util-fold util-fold-row">';
				$t->main = \main\DesignUi::getFoldRow($head, $contents);
			});
			class A {
				public function getRow() {
					$h = '<div class="util-table-row util-fold-row'.($open ? ' util-fold-open' : '').'">';
					$h = '<div class="'.$class.' util-fold-row">';
					$h = "<div class=\"util-fold util-fold-row {$class}\">";
					$h = '<div class=&quot;util-fold-row&quot;>';
					$attributes = ['class' => 'util-table-row util-fold util-fold-row'];
					$h = '<div class="util-table-row util-fold'.($open ? ' util-fold-open' : '').' util-fold-row">';
				}
				public function help() {
					$h = s("util-fold-row replie chaque rang d'une grille de saisie");
					$h = '<div class="util-fold-row-head util-fold util-fold-rows">';
					$h = '<span class="util-fold-chevron">';
				}
			}
			?>
			<div class="util-table-row util-fold util-fold-row">
			PHP)));

	}

	public function testFoldRow(): void {

		$this->assertDeclared('foldRowHandWritten', [], 'rang util-fold-row écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getFoldRow(), qui pose la classe et charge le geste de MainFoldEntry)');

	}

}
?>
