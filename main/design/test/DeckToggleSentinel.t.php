<?php
namespace design;

/**
 * Test-sentinelle : la bascule d'une pile s'écrit par `\main\DesignUi::getDeckToggle()`, jamais par un
 * `onclick` qui appelle `classList.toggle("util-deck-open")` écrit à la main.
 *
 * Le helper tient la seule forme de ce geste : l'attribut `onclick`, échappé, qui ouvre et referme le
 * bloc `util-deck`, ou `util-deck-slot` pour un emplacement d'une pile à plusieurs. Écrite à la main, la
 * bascule se recopie d'une pile à l'autre, dans des guillemets qui changent d'une copie à l'autre.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne qui
 * contient `classList.toggle("util-deck-open")`, en guillemets simples ou doubles, échappés pour PHP ou
 * encodés pour HTML (`&quot;`, `&#039;`), et la nomme par la fonction qui l'écrit. Une bascule qui n'a
 * pas la forme du helper se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une bascule écrite dans un fichier JavaScript,
 * dont le dépôt porte des exemples qui ouvrent la pile d'après un état ou un clic voisin, une classe
 * `util-deck-open` passée par une variable, et une bascule écrite à la main dans une fonction déjà
 * déclarée, que sa clé `chemin:fonction` couvre avec celle qui l'est.
 *
 * Lancement : dev/test package=design file=DeckToggleSentinel
 */
class DeckToggleSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	/**
	 * Les bascules écrites à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [
	];

	public function init() {

		foreach($this->getPhpTokens(['util-deck-open']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('deckToggleHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les bascules écrites à la main, par la fonction de premier niveau qui les écrit et leur ligne. Une
	 * vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/classList\.toggle\((?:\\\\?["\']|&quot;|&#0?39;)util-deck-open(?:\\\\?["\']|&quot;|&#0?39;)\)/', $token[1]) !== 1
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

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getHead', 9], ['getHead', 10], ['getHead', 11], ['getHead', 12], ['getHead', 13], ['getHead', 14], ['{fichier}', 21], ['{fichier}', 23]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a class="util-deck-head" '.attr('onclick', 'this.closest(".util-deck").classList.toggle("util-deck-open")').'>';
				$t->main = '<a class="util-deck-head" '.\main\DesignUi::getDeckToggle().'>';
			});
			class A {
				public function getHead() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<a onclick="this.closest(\'.util-deck\').classList.toggle(\'util-deck-open\')">';
					$fold = 'onclick="this.closest(\'.util-deck-slot\').classList.toggle(\'util-deck-open\')"';
					$h = "<a onclick=\"this.closest('.util-deck').classList.toggle('util-deck-open')\">";
					$h = "<a class=\"{$class}\" onclick=\"this.closest('.util-deck').classList.toggle('util-deck-open')\">";
					$h = '<a onclick="this.closest(&quot;.util-deck&quot;).classList.toggle(&quot;util-deck-open&quot;)">';
					$h = '<a onclick="this.closest(&#039;.util-deck&#039;).classList.toggle(&#039;util-deck-open&#039;)">';
				}
				public function help() {
					$h = '<div class="util-deck util-deck-open">';
					$h = '<a onclick="this.closest(\'.util-deck\').classList.add(\'util-deck-open\')">';
				}
			}
			echo '<a onclick=\'this.closest(".util-deck").classList.toggle("util-deck-open")\'>';
			?>
			<a onclick="this.closest('.util-deck').classList.toggle('util-deck-open')">
			PHP)));

	}

	public function testDeckToggle(): void {

		$this->assertDeclared('deckToggleHandWritten', self::HAND_WRITTEN, 'bascule de pile écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDeckToggle($container), qui pose l\'onclick échappé sur util-deck ou util-deck-slot, ou déclarer dans HAND_WRITTEN, avec sa raison, une bascule qui n\'a pas la forme du helper)');

	}

}
?>
