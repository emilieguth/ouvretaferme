<?php
namespace design;

/**
 * Test-sentinelle : l'état vide d'une zone entière s'écrit par `\main\DesignUi::getBlockEmpty()`,
 * jamais par un `<div class="util-block-empty">` ou un `<div class="util-block-cta">` écrit à la main.
 *
 * Le helper tient la seule forme de ce bloc : la classe du vide ou de l'invitation au geste, le titre en
 * `h3`, puis la phrase en `p` et les boutons dans `util-buttons`, l'un et l'autre facultatifs. Écrit à
 * la main, le bloc se recopie d'un écran à l'autre et s'en écarte un peu à chaque copie : une classe de
 * marge en plus, un second paragraphe, un bouton hors de `util-buttons`.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper, de la page du design system,
 * qui nomme les deux classes pour les présenter, et du test qui fixe le rendu du helper. Il prend toute chaîne qui ouvre un `div` dont la
 * première classe est `util-block-empty` ou `util-block-cta`, que d'autres attributs précèdent `class`
 * ou non, et toute alternative dont la première branche est une chaîne qui ne porte que l'une des
 * deux classes, `'util-block-cta' : 'util-block-empty'` comme `'util-block-empty' : 'util-block-cta'`,
 * la place du helper pour ce choix étant `cta: $x`. Il nomme chacun par la fonction qui l'écrit, et
 * n'en admet aucun : le helper pose aussi plusieurs phrases, les attributs du bloc et ce qui suit le
 * geste, donc aucun écran n'a de raison de l'écrire à la main.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en plusieurs morceaux ou
 * passée par une variable, une alternative dont la première branche porte une autre classe que les
 * deux du bloc ou une classe de plus (`'util-block-cta mt-1' : 'util-block-empty'`), un attribut
 * assemblé avant `class` dans la même balise, une autre classe posée avant celle du bloc, et un bloc
 * posé par une autre balise que `div` ou écrit ailleurs qu'en PHP.
 *
 * Lancement : dev/test package=design file=BlockEmptySentinel
 */
class BlockEmptySentinelTest extends \dev\SentinelTest {

	// Le helper, sa démonstration sur /design, et le test qui fixe le rendu du helper
	const EXCLUDED = [
		'main/main/ui/Design.u.php',
		'main/design/ui/Design.u.php',
		'main/main/test/DesignBlock.t.php',
	];

	public function init() {

		foreach($this->getPhpTokens(['util-block-empty', 'util-block-cta']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE)) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('blockEmptyHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les blocs écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne : la
	 * chaîne qui ouvre le bloc, ou la première branche de l'alternative qui choisit sa classe. Une vue
	 * est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or (
					preg_match('/<div [^>]*class=\\\\?["\']util-block-(empty|cta)[ \\\\"\']/', $token[1]) !== 1 and
					self::isAlternative($tokens, $position) === FALSE
				)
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

	/**
	 * Le jeton en `$position` est-il la première branche d'une alternative entre les deux classes du
	 * bloc, une chaîne qui ne porte que l'une d'elles suivie de `:` ?
	 */
	private static function isAlternative(array $tokens, int $position): bool {

		return (
			$tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING and
			preg_match('/^(["\'])util-block-(empty|cta)\1$/', $tokens[$position][1]) === 1 and
			($tokens[$position + 1][0] ?? NULL) === ':'
		);

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getEmpty', 9], ['getEmpty', 10], ['getEmpty', 11], ['help', 16], ['help', 17], ['help', 18], ['{fichier}', 24]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="util-block-empty"><h3>'.s("Aucune vente").'</h3></div>';
				$t->main = \main\DesignUi::getBlockEmpty(s("Aucune vente"));
			});
			class A {
				public function getEmpty() {
					$items = array_map(function($item) { return $item; }, []);
					return '<div class="util-block-cta mt-1">'.$title.'</div>';
					return "<div class=\"util-block-empty\">{$title}</div>";
					return '<div id="loan-reading" class="util-block-cta" '.attr('onrender', 'watch(this)').'>';
				}
				public function help() {
					return '<div class="util-block-empty-list">'.s("util-block-empty").'</div>';
					return '<div class="'.$class.' util-block-empty">';
					return '<div class="'.($cta ? 'util-block-cta' : 'util-block-empty').'">';
					return '<div id="none" class="'.($button === NULL ? 'util-block-empty' : 'util-block-cta').'">';
					$class = $cta ? "util-block-cta" : "util-block-empty";
					return '<div class="'.($cta ? 'util-block-cta mt-1' : 'util-block-empty').'">';
					$classes = ['util-block-empty' => 'vide', 'util-block-cta' => 'appel'];
					return \main\DesignUi::getBlockEmpty($title, cta: $cta);
				}
			}
			echo '<div class=\'util-block-empty\'>';
			PHP)));

	}

	public function testBlockEmpty(): void {

		$this->assertDeclared('blockEmptyHandWritten', [], 'état vide écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBlockEmpty($title, $text, $buttons, $cta, $attributes, $after), qui pose la classe du bloc, le h3, un p par phrase, les boutons dans util-buttons, puis ce qui les suit ; un id, un data-* ou une classe de plus passent par $attributes)');

	}

}
?>
