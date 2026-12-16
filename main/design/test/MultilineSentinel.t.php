<?php
namespace design;

/**
 * Test-sentinelle : un texte saisi sur plusieurs lignes s'écrit par `\util\TextUi::multiline()`, jamais
 * par un `nl2br(encode(…))` écrit à la main.
 *
 * Le helper tient l'ordre qui protège la page : échapper d'abord, puis poser les retours à la ligne,
 * sans quoi les `<br />` seraient échappés avec le texte, ou le texte ne le serait pas. Cet ordre ne
 * s'écrit ainsi qu'à un seul endroit, et une copie qui se réécrit le perd sans qu'aucun contrôle le voie.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper, présentation comme module, un
 * élément pouvant rendre son adresse en HTML. Il prend chaque appel `nl2br(` dont le premier
 * argument commence par `encode(`, et le nomme par la fonction qui l'écrit. Une forme qui doit rester
 * écrite à la main se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : la forme inversée `encode(nl2br(…))`, un
 * `nl2br()` posé sur une variable déjà passée par `encode()` plus haut, ou sur un texte échappé par une
 * autre fonction ; les autres `nl2br(` du dépôt sont de cette sorte ou enveloppent un texte déjà HTML.
 *
 * Lancement : dev/test package=design file=MultilineSentinel
 */
class MultilineSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Text.u.php';

	/**
	 * Les `nl2br(encode(…))` écrits à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['nl2br']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('multilineHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les `nl2br(encode(` écrits à la main, par la fonction de premier niveau qui les écrit et leur ligne.
	 * Une vue est une closure, nommée `{closure}`, et un appel hors de toute fonction est nommé `{fichier}`.
	 * Une méthode qui s'appellerait `nl2br` n'est pas la fonction de PHP, d'où l'appel précédé de `->`,
	 * `?->` ou `::` écarté.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
				strcasecmp(ltrim($token[1], '\\'), 'nl2br') !== 0 or
				in_array($tokens[$position - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], TRUE) or
				($tokens[$position + 1][1] ?? NULL) !== '(' or
				in_array($tokens[$position + 2][0] ?? NULL, [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
				strcasecmp(ltrim($tokens[$position + 2][1], '\\'), 'encode') !== 0 or
				($tokens[$position + 3][1] ?? NULL) !== '('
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

		$this->assertEquals([['{closure}', 3], ['getAddress', 9], ['getAddress', 9], ['{fichier}', 16]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = nl2br(encode($data->text));
				$t->main = \util\TextUi::multiline($data->text);
			});
			class A {
				public function getAddress() {
					$items = array_map(function($item) { return $item; }, []);
					return nl2br( encode($this['address'])).\nl2br(\encode($this['city']));
				}
				public function help() {
					$this->nl2br(encode($text));
					return nl2br($html).s("nl2br(encode(\$text))");
				}
			}
			echo NL2BR(Encode($text));
			PHP)));

	}

	public function testMultiline(): void {

		$this->assertDeclared('multilineHandWritten', self::HAND_WRITTEN, 'texte sur plusieurs lignes écrit à la main (le code fait foi : l\'écrire par \\util\\TextUi::multiline($text), qui échappe puis pose les retours à la ligne et rend une chaîne vide pour NULL, ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qui doit rester écrite à la main)');

	}

}
?>
