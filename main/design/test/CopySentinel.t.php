<?php
namespace design;

/**
 * Test-sentinelle : un lien qui copie dans le presse-papiers s'écrit par `\util\TextUi::copy()`, jamais
 * par un `data-copy-selector` écrit à la main.
 *
 * Le helper tient la seule forme de ce geste : le sélecteur de ce qui se copie, le message qui confirme
 * la copie et la classe, échappés, puis l'icône du presse-papiers et le libellé. Écrit à la main, le
 * lien recopie ces attributs sans les échapper, et un sélecteur ou un message porteur d'un guillemet
 * casse le balisage sans que rien le signale.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper et des tests. Il prend toute
 * chaîne qui contient `data-copy-selector=`, ou l'ancien `onclick="doCopy(`, qui ne copie plus depuis
 * que l'écouteur de window lit `data-copy-selector`, quelle que soit la balise qui la porte, et la
 * nomme par la fonction qui l'écrit, et n'en admet aucun : le helper rend aussi un span ou un pre et
 * pose les attributs de l'élément, son id ou le data-ajax d'un clic qui poste en copiant, donc aucun
 * écran n'a de raison de l'écrire à la main.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un `data-copy-selector` posé en JavaScript,
 * assemblé en plusieurs morceaux ou passé dans un tableau d'attributs
 * (`['data-copy-selector' => '#url']`), et un autre geste de copie que `doCopy()`.
 *
 * La seconde règle porte sur le message qui confirme la copie : il nomme ce que le bouton copie,
 * « Lien copié », « Adresse copiée », sans point d'exclamation, qu'un texte du produit ne porte pas.
 * Dans les mêmes fichiers, hors des tests, elle relève toute chaîne du second argument de
 * `TextUi::copy()` qui porte un « ! », et toute chaîne du code qui écrit « copié ! » ou « copiée ! »,
 * ce qui couvre le message passé par une fonction intermédiaire (`getCopyBox()`, `getCreatedBanner()`)
 * et le `data-message` d'une copie écrite par un autre geste. Elle n'en admet aucun. Ce qu'elle ne voit pas : un message sans le mot « copié » qui passe par une variable,
 * un message passé en argument nommé après un autre argument nommé, et un message qui ne nomme pas
 * ce qu'il copie (« Copié » seul), qui restent à la relecture.
 *
 * Lancement : dev/test package=design file=CopySentinel
 */
class CopySentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Text.u.php';

	public function init() {

		foreach($this->getPhpTokens(['data-copy-selector', 'doCopy', 'TextUi::copy', 'copié']) as $file => $tokens) {

			// Un test éprouve la sortie du helper en la comparant au balisage attendu, qu'il écrit en clair
			if($file === self::HELPER or str_ends_with($file, '.t.php')) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('copyHandWritten', $file, $function, $line);
			}

			foreach(self::findExclaimed($tokens) as [$function, $line]) {
				$this->addFoundKey('copyMessageExclaimed', $file, $function, $line);
			}

		}

	}

	/**
	 * Les éléments qui copient écrits à la main, par la fonction de premier niveau qui les écrit et leur
	 * ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée
	 * `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/data-copy-selector=\\\\?["\']|onclick=\\\\?["\']doCopy\(/', $token[1]) !== 1
			) {
				continue;
			}

			$found[] = [self::getFunctionAt($tokens, $functions, $position), $token[2]];

		}

		return $found;

	}

	/**
	 * Les messages de copie qui portent un point d'exclamation, par la fonction de premier niveau qui les
	 * écrit et leur ligne : une chaîne du second argument de `TextUi::copy()` qui porte un « ! », et toute
	 * chaîne qui écrit « copié ! », au singulier ou au pluriel, quel que soit l'appel qui la porte.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findExclaimed(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$positions = [];

		foreach($tokens as $position => $token) {

			$string = self::getString($token);

			if($string !== NULL and preg_match('/copié(e)?(s)?\s*!/iu', $string) === 1) {
				$positions[$position] = TRUE;
			}

			if(
				$token[0] !== T_STRING or
				strtolower($token[1]) !== 'copy' or
				($tokens[$position - 1][0] ?? NULL) !== T_DOUBLE_COLON or
				preg_match('/(^|\\\\)TextUi$/i', $tokens[$position - 2][1] ?? '') !== 1 or
				($tokens[$position + 1][0] ?? NULL) !== '('
			) {
				continue;
			}

			// Le second argument, entre la première et la deuxième virgule hors des parenthèses imbriquées
			$closing = \dev\SentinelLib::getClosing($tokens, $position + 1);
			$argument = 0;
			$depth = 0;

			for($i = $position + 2; $i < $closing and $argument < 2; $i++) {

				if(in_array($tokens[$i][0], ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
					$depth++;
				} else if(in_array($tokens[$i][0], [')', ']', '}'], TRUE)) {
					$depth--;
				} else if($tokens[$i][0] === ',' and $depth === 0) {
					$argument++;
				} else if($argument === 1 and str_contains(self::getString($tokens[$i]) ?? '', '!')) {
					$positions[$i] = TRUE;
				}

			}

		}

		ksort($positions);

		$found = [];

		foreach(array_keys($positions) as $position) {
			$found[] = [self::getFunctionAt($tokens, $functions, $position), $tokens[$position][2]];
		}

		return $found;

	}

	/**
	 * La fonction de premier niveau qui contient le jeton en $position. Une vue est une closure, nommée
	 * `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 */
	private static function getFunctionAt(array $tokens, array $functions, int $position): string {

		foreach($functions as [$start, $end]) {
			if($position > $start and $position < $end) {
				return self::getFunctionName($tokens, $start);
			}
		}

		return '{fichier}';

	}

	public function testDetector(): void {

		$this->assertEquals([['{closure}', 3], ['getLink', 9], ['getLink', 10], ['help', 15], ['{fichier}', 18]], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<a data-copy-selector="#url" data-message="'.s("Copié !").'" class="btn">'.s("Copier").'</a>';
				$t->main = \util\TextUi::copy('#url', s("Copié !"), s("Copier"), 'btn');
			});
			class A {
				public function getLink() {
					$items = array_map(function($item) { return $item; }, []);
					return '<span data-copy-selector="#key">';
					return "<pre data-copy-selector=\"#code-{$id}\">";
				}
				public function help() {
					return '<a data-selector="#url">'.s("data-copy-selector désigne ce qui se copie");
					return '<a '.$attribute.'="#url">';
					return '<a onclick="doCopy(this)" data-selector="#url">';
				}
			}
			echo '<a data-copy-selector=\'#url\'>';
			PHP)));

	}

	public function testDetectorExclaimed(): void {

		$this->assertEquals([['{closure}', 3], ['getLink', 9], ['getLink', 11], ['getLink', 13], ['getLink', 14], ['{fichier}', 22]], self::findExclaimed(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = \util\TextUi::copy('#url', s("Copié !"), s("Copier"), 'btn');
				$t->main = \util\TextUi::copy('#url', s("Lien copié"), s("Copier !"), 'btn');
			});
			class A {
				public function getLink() {
					$items = array_map(function($item) { return $item; }, []);
					return TextUi::copy('#url', s("C'est fait !"), s("Copier"));
					return TextUi::copy(
						'#'.f($id, 'a !'), $done ? s("Lien copié") : s("Bravo !"),
						s("Copier"));
					return $this->getCreatedBanner('key', $jwt, s("Clé copiée !"));
					return '<a data-message="'.encode(s("Adresses copiées!")).'">';
				}
				public function help() {
					return TextUi::copy('#url', $message, s("Copier"));
					return TextUi::copy('#url', s("Code copié"), s("Copier")).s("Attention !");
					return Other::copy('#url', s("Fait !"));
				}
			}
			echo s("Lien copié !");
			PHP)));

	}

	public function testCopy(): void {

		$this->assertDeclared('copyHandWritten', [], 'élément qui copie écrit à la main (le code fait foi : l\'écrire par \\util\\TextUi::copy($selector, $message, $label, $class, $icon, $tag, $attributes), qui échappe le sélecteur, le message, la classe et les attributs, et rend un a, un span ou un pre)');

	}

	public function testCopyMessage(): void {

		$this->assertDeclared('copyMessageExclaimed', [], 'message de copie qui porte un point d\'exclamation (retirer le « ! » : le message nomme ce que le bouton copie, « Lien copié », « Adresse copiée », « Code copié », sans point d\'exclamation, voir la fiche copy de /design)');

	}

}
?>
