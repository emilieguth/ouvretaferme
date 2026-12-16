<?php
namespace design;

/**
 * Test-sentinelle : un cadre de deck sans tête, toujours ouvert, s'écrit par `\main\DesignUi::getDeckFold()`, jamais
 * par un `<div class="util-deck … util-deck-open">` écrit à la main et suivi aussitôt de son pli `util-deck-fold`.
 *
 * La forme relevée est l'ouverture du cadre en chaînes, un `div` dont la classe commence par util-deck et porte
 * util-deck-open, avec ou sans autre classe ni attribut, puis l'ouverture du pli : dans la même instruction, ou dans
 * l'instruction suivante qui ajoute à la même variable une chaîne commençant par `<div class="util-deck-fold"`. Rien
 * ne s'écrit entre les deux, donc le cadre n'a pas de tête. Ce qui s'insère dans les chaînes (une variable, un appel)
 * n'écrit qu'une valeur d'attribut ou de classe, mais posé entre le cadre et le pli, il est une tête.
 *
 * Hors de la forme et non relevé : un deck dont une tête (getDeckHead(), getDeckHeadVisual(), une ligne de titre)
 * précède le pli, un deck replié, un util-deck-slot, et un cadre de rangs sans pli.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une ouverture de cadre posée dans une variable puis ajoutée,
 * une classe util-deck-open posée par une condition dans une autre instruction, un pli ouvert sous une condition, une
 * balise écrite entre guillemets doubles avec une variable interpolée, le cadre écrit dans un gabarit HTML ou en
 * JavaScript, un cadre et son pli écrits par deux `echo` ou ajoutés à une propriété (`$this->h`), un pli dont la balise
 * porte un attribut avant sa classe ou une classe de plus, un cadre dont util-deck n'est pas la première classe ou
 * touche une valeur insérée sans espace (`util-deck'.$class.'`), et un second cadre écrit à la main dans une fonction
 * déjà déclarée.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles, la page du design system comprise,
 * hors du fichier du helper et des tests, et nomme chaque cas par la fonction qui l'écrit.
 *
 * Lancement : dev/test package=design file=DeckFoldSentinel
 */
class DeckFoldSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	/**
	 * Les cadres écrits à la main, par `chemin:fonction`, avec leur raison. Cliquet : la liste ne fait que descendre.
	 */
	const HAND_WRITTEN = [];

	private const FRAME = '<div\b[^<>]*\bclass="util-deck(?=[ "])[^"]*\butil-deck-open\b[^"]*"[^<>]*>';

	private const FOLD = '<div class="util-deck-fold"';

	/**
	 * Le nombre de fichiers lus, pour prouver que la lecture a eu lieu.
	 */
	private int $read = 0;

	public function init() {

		foreach($this->getPhpTokens(['util-deck-open']) as $file => $tokens) {

			if($file === self::HELPER or str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->read++;

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('deckFoldHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les cadres écrits à la main, par la fonction de premier niveau qui les écrit et la ligne de leur ouverture. Une
	 * vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	protected static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];
		$seen = [];

		foreach($tokens as $position => $token) {

			$string = self::getString($token);

			if($string === NULL or str_contains($string, 'util-deck-open') === FALSE) {
				continue;
			}

			$start = self::getStatementStart($tokens, $position);

			if(isset($seen[$start])) {
				continue;
			}

			$seen[$start] = TRUE;
			$end = self::getStatementEnd($tokens, $position);
			$text = self::joinStrings($tokens, $start, $end - 1);

			$isFrame = (
				preg_match('/'.self::FRAME.preg_quote(self::FOLD, '/').'/', $text) === 1 or
				(preg_match('/'.self::FRAME.'$/', $text) === 1 and self::isFoldNext($tokens, $start, $end))
			);

			if($isFrame === FALSE) {
				continue;
			}

			$function = '{fichier}';

			foreach($functions as [$open, $close]) {
				if($position > $open and $position < $close) {
					$function = self::getFunctionName($tokens, $open);
				}
			}

			$found[] = [$function, $token[2]];

		}

		return $found;

	}

	/**
	 * L'instruction qui suit celle qui finit en `$end` ajoute à la même variable une chaîne qui ouvre le pli.
	 */
	private static function isFoldNext(array $tokens, int $start, int $end): bool {

		if(($tokens[$start][0] ?? NULL) !== T_VARIABLE or in_array($tokens[$start + 1][0] ?? NULL, ['=', T_CONCAT_EQUAL], TRUE) === FALSE) {
			return FALSE;
		}

		$next = $end + 1;

		return (
			($tokens[$next][0] ?? NULL) === T_VARIABLE and
			$tokens[$next][1] === $tokens[$start][1] and
			($tokens[$next + 1][0] ?? NULL) === T_CONCAT_EQUAL and
			str_starts_with(self::getString($tokens[$next + 2] ?? [NULL]) ?? '', self::FOLD)
		);

	}

	/**
	 * La position du premier jeton de l'instruction qui contient `$position`.
	 */
	private static function getStatementStart(array $tokens, int $position): int {

		for($previous = $position - 1; $previous >= 0; $previous--) {

			if(in_array($tokens[$previous][0], [';', '{', '}', T_OPEN_TAG], TRUE)) {
				return $previous + 1;
			}

		}

		return 0;

	}

	/**
	 * La position du `;` qui clôt l'instruction qui contient `$position`.
	 */
	private static function getStatementEnd(array $tokens, int $position): int {

		$count = count($tokens);

		for($next = $position; $next < $count; $next++) {

			if($tokens[$next][0] === ';') {
				return $next;
			}

		}

		return $count - 1;

	}

	/**
	 * Le texte des chaînes de `$from` à `$to` compris, chaque autre jeton que la concaténation (une variable, un
	 * appel) laissant à sa place un octet nul. Dans une classe ou un attribut, il n'écrit qu'une valeur, et
	 * l'expression du cadre l'admet ; entre le cadre et le pli, il est ce qui les sépare, une tête par exemple.
	 */
	private static function joinStrings(array $tokens, int $from, int $to): string {

		$text = '';

		for($i = $from; $i <= $to; $i++) {
			$text .= self::getString($tokens[$i]) ?? ($tokens[$i][0] === '.' ? '' : "\0");
		}

		return $text;

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function getRows() {
					$h .= '<div class="util-deck util-deck-open">';
						$h .= '<div class="util-deck-fold">'.$rows.'</div>';
					$h .= '</div>';
				}
				public function getList() {
					return '<div class="util-deck util-deck-3 util-deck-open mb-2"><div class="util-deck-fold">'.$rows.'</div></div>';
				}
				public function getSorted() {
					$h = '<div id="'.$id.'" class="util-deck util-deck-open" onrender="Sort.open(this)">';

						// Les rangs se trient
						$h .= '<div class="util-deck-fold" data-sort-url="/sort">';
						foreach($c as $e) {
							$h .= $this->getRow($e);
						}
						$h .= '</div>';
					$h .= '</div>';
				}
				public function getSmall() {
					$h .= '<div class="util-deck '.$size.' util-deck-open">';
						$h .= '<div class="util-deck-fold">';
						$h .= '</div>';
					$h .= '</div>';
				}
				public function outOfForm() {
					$h .= '<div class="util-deck util-deck-open">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title);
						$h .= '<div class="util-deck-fold">'.$rows.'</div>';
					$h .= '</div>';
					$h .= '<div class="util-deck">';
						$h .= '<div class="util-deck-fold">'.$rows.'</div>';
					$h .= '</div>';
					$h .= '<div class="util-deck-slot util-deck-open">';
						$h .= '<div class="util-deck-fold">'.$rows.'</div>';
					$h .= '</div>';
					$h .= '<div class="util-deck util-deck-open">';
						$other .= '<div class="util-deck-fold">'.$rows.'</div>';
					$h .= '</div>';
					$h .= '<div class="util-deck util-deck-open">';
						if($open) {
							$h .= '<div class="util-deck-fold">'.$rows.'</div>';
						}
					$h .= '</div>';
					$h .= '<div class="util-deck util-deck-open">'.$head.'<div class="util-deck-fold">'.$rows.'</div></div>';
					$h .= '<div class="util-deck util-deck-open util-deck-band-doors">';
						$h .= '<div class="util-deck-band">'.$band.'</div>';
					$h .= '</div>';
					$h .= \main\DesignUi::getDeckFold($rows, 'util-deck-sm');
				}
			}
			PHP);

		$this->assertEquals([['getRows', 4], ['getList', 9], ['getSorted', 12], ['getSmall', 23]], self::findHandWritten($tokens));

	}

	public function testDeckFold(): void {

		$this->assertTrue($this->read > 0, 'aucun fichier PHP lu : le relevé n\'a rien regardé');
		$this->assertDeclared('deckFoldHandWritten', self::HAND_WRITTEN, 'cadre de deck sans tête écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDeckFold($body, $class, $attributes, $foldAttributes), qui pose le cadre util-deck util-deck-open et son pli)');

	}

}
?>
