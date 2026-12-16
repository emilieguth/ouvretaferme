<?php
namespace design;

/**
 * Test-sentinelle : une entrée de liste en util-deck s'écrit par `\main\DesignUi::getDeckEntry()`, jamais par un lien
 * `<a href="…" class="util-deck">` écrit à la main autour d'un seul `getDeckHead()` que getDeckEntry() rendrait à
 * l'identique.
 *
 * La forme relevée est exactement celle du helper : la balise ouvrante en chaînes, son seul `href` et la classe
 * util-deck sans modificateur, avec ou sans `data-ajax-download data-waiter` ; puis un seul ajout à la même variable,
 * l'appel de getDeckHead() avec l'icône, le domaine, le titre, la phrase s'il y en a, la flèche `chevron-right` ou
 * `pencil` en littéral, et `more` pour seul argument nommé de plus ; puis `</a>`. Ce qui se calcule entre la balise et
 * la tête dans d'autres variables ne compte pas. La balise, la tête et `</a>` concaténés dans une seule instruction se
 * relèvent aussi.
 *
 * Tout le reste est hors de la forme et ne se relève pas : un modificateur de classe ou un accent, un attribut de plus,
 * un bloc `div`, une tête visuelle (getDeckHeadVisual()), un aside, un `after`, un `large`, une bande ou une flèche
 * absente, un deuxième ajout à la variable avant `</a>`, ou un ajout posé sous une condition.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une tête calculée d'abord dans une variable puis ajoutée, une
 * flèche passée par une variable, une balise fermée par une condition (`$isInFuture ? '</div>' : '</a>'`), une entrée
 * rendue directement par `return '<a…>'.getDeckHead(…).'</a>';`, une balise écrite entre guillemets doubles avec une
 * variable interpolée, et le lien écrit dans un gabarit HTML ou en JavaScript.
 *
 * Elle relève aussi une tête dont le titre est NULL ou dont le texte est un tableau, que getDeckEntry() ne prend pas :
 * le dépôt n'en compte aucune, et une telle tête se déclare dans HAND_WRITTEN avec sa raison.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles, hors du fichier du helper, de la page
 * du design system et des tests, et nomme chaque cas par la fonction qui l'écrit.
 *
 * Lancement : dev/test package=design file=DeckEntrySentinel
 */
class DeckEntrySentinelTest extends \dev\SentinelTest {

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
		'main/design/ui/Design.u.php',
	];

	/**
	 * Les entrées écrites à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	private const OPENING = '/^<a href="[^"<>]*" class="util-deck"(?: data-ajax-download data-waiter)?>$/';

	private const ARGUMENTS = ['icon', 'domain', 'title', 'text', 'arrow'];

	/**
	 * Le nombre de fichiers lus, pour prouver que la lecture a eu lieu.
	 */
	private int $read = 0;

	public function init() {

		foreach($this->getPhpTokens(['util-deck']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE) or str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->read++;

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('deckEntryHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les entrées écrites à la main, par la fonction de premier niveau qui les écrit et la ligne de leur balise
	 * ouvrante. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est nommée
	 * `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	protected static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			$string = self::getString($token);

			if($string === NULL or preg_match('/class="util-deck"(?: data-ajax-download data-waiter)?>$/', $string) !== 1) {
				continue;
			}

			$start = self::getStatementStart($tokens, $position);

			if(
				preg_match(self::OPENING, self::joinStrings($tokens, $start, $position)) !== 1 or
				($tokens[$start][0] ?? NULL) !== T_VARIABLE or
				in_array($tokens[$start + 1][0] ?? NULL, ['=', T_CONCAT_EQUAL], TRUE) === FALSE
			) {
				continue;
			}

			$isEntry = ($tokens[$position + 1][0] === ';')
				? self::isEntryAfter($tokens, $position + 2, $tokens[$start][1])
				: self::isEntryInline($tokens, $position + 1);

			if($isEntry === FALSE) {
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
	 * Le texte des chaînes de `$from` à `$to` compris, ce qui s'insère entre elles (une variable, un appel) ne comptant
	 * pas : il n'écrit qu'une valeur d'attribut.
	 */
	private static function joinStrings(array $tokens, int $from, int $to): string {

		$text = '';

		for($i = $from; $i <= $to; $i++) {
			$text .= self::getString($tokens[$i]) ?? '';
		}

		return $text;

	}

	/**
	 * La balise seule dans son instruction : les instructions qui suivent, au même niveau d'accolades, ajoutent une
	 * seule fois à `$variable`, par l'appel de la tête, puis la ferment par `$variable .= '</a>';`.
	 */
	private static function isEntryAfter(array $tokens, int $position, string $variable): bool {

		$depth = 0;
		$heads = 0;
		$count = count($tokens);

		for($i = $position; $i < $count; $i++) {

			$type = $tokens[$i][0];

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
				continue;
			}

			if($type === '}') {

				if($depth === 0) {
					return FALSE;
				}

				$depth--;
				continue;

			}

			if($type !== T_VARIABLE or $tokens[$i][1] !== $variable or ($tokens[$i + 1][0] ?? NULL) !== T_CONCAT_EQUAL or self::getStatementStart($tokens, $i) !== $i) {
				continue;
			}

			if($depth > 0) {
				return FALSE;
			}

			if(self::getString($tokens[$i + 2]) === '</a>' and $tokens[$i + 3][0] === ';') {
				return ($heads === 1);
			}

			$end = self::getHeadEnd($tokens, $i + 2);

			if($end === NULL or $tokens[$end + 1][0] !== ';' or $heads > 0) {
				return FALSE;
			}

			$heads++;
			$i = $end + 1;

		}

		return FALSE;

	}

	/**
	 * La balise, la tête et `</a>` dans la même instruction : `'…class="util-deck">'.getDeckHead(…).'</a>';`.
	 */
	private static function isEntryInline(array $tokens, int $position): bool {

		if($tokens[$position][0] !== '.') {
			return FALSE;
		}

		$end = self::getHeadEnd($tokens, $position + 1);

		return (
			$end !== NULL and
			$tokens[$end + 1][0] === '.' and
			self::getString($tokens[$end + 2]) === '</a>' and
			$tokens[$end + 3][0] === ';'
		);

	}

	/**
	 * Quand l'expression qui commence en `$position` est un appel de `DesignUi::getDeckHead()` que getDeckEntry()
	 * rendrait, la position de sa parenthèse fermante ; NULL sinon.
	 */
	private static function getHeadEnd(array $tokens, int $position): ?int {

		$name = $position;

		if(in_array($tokens[$name][0], [T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_STRING], TRUE) === FALSE or ($tokens[$name + 1][0] ?? NULL) !== T_DOUBLE_COLON) {
			return NULL;
		}

		$call = $name + 2;

		if(strtolower($tokens[$call][1]) !== 'getdeckhead' or ($tokens[$call + 1][0] ?? NULL) !== '(') {
			return NULL;
		}

		$close = \dev\SentinelLib::getClosing($tokens, $call + 1);

		$arguments = [];
		$argument = [];
		$depth = 0;

		for($i = $call + 2; $i < $close; $i++) {

			$type = $tokens[$i][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			}

			if($type === ',' and $depth === 0) {
				$arguments[] = $argument;
				$argument = [];
				continue;
			}

			$argument[] = $tokens[$i];

		}

		if($argument !== []) {
			$arguments[] = $argument;
		}

		$named = [];
		$positional = TRUE;

		foreach($arguments as $index => $argument) {

			if(count($argument) > 2 and $argument[0][0] === T_STRING and $argument[1][0] === ':') {
				$named[$argument[0][1]] = array_slice($argument, 2);
				$positional = FALSE;
			} else if($positional and isset(self::ARGUMENTS[$index])) {
				$named[self::ARGUMENTS[$index]] = $argument;
			} else {
				return NULL;
			}

		}

		if(
			array_diff(array_keys($named), [...self::ARGUMENTS, 'more']) !== [] or
			isset($named['icon'], $named['domain'], $named['title'], $named['arrow']) === FALSE or
			count($named['arrow']) !== 1 or
			in_array(self::getString($named['arrow'][0]), ['chevron-right', 'pencil'], TRUE) === FALSE
		) {
			return NULL;
		}

		return $close;

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function getEntries() {
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
					$h .= '</a>';
					$h .= '<a href="/forum/profile:home" class="util-deck">';
						$h .= DesignUi::getDeckHead('house-fill', 'settings', s("Mon accueil"), $text, 'pencil');
					$h .= '</a>';
					$h .= '<a href="'.$url.'" class="util-deck" data-ajax-download data-waiter>';
						$h .= \main\DesignUi::getDeckHead('download', 'accounting', $title, arrow: 'chevron-right', more: $figures);
					$h .= '</a>';
					$h .= '<a href="'.$url.'" class="util-deck">'.\main\DesignUi::getDeckHead('leaf', 'production', $title, '', "chevron-right").'</a>';
				}
				public function getCard() {
					$h = '<a href="'.self::url($e).'" class="util-deck">';
						$figures = '<div class="util-deck-figures">';
						if($e['closed']) {
							$figures .= \main\DesignUi::getDeckFigure(s("Statut"), s("Arrêtée"));
						}
						$figures .= '</div>';
						$h .= \main\DesignUi::getDeckHead('file-earmark-text', 'accounting', $title, '', 'chevron-right', more: $figures);
					$h .= '</a>';
				}
				public function outOfForm() {
					$h = '<a href="'.$url.'" class="util-deck util-deck-lg">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck" data-ajax="'.$url.'">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right', $aside);
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right', large: TRUE);
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, $arrow);
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text);
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHeadVisual($logo, $title, $text, 'chevron-right');
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
						$h .= '<div class="util-deck-band">'.$band.'</div>';
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						if($open) {
							$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
						}
					$h .= '</a>';
					$h = '<div class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
					$h .= '</div>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= $head;
					$h .= '</a>';
					$h = '<a href="'.$url.'" class="util-deck">';
						$h .= \main\DesignUi::getDeckHead('shop', 'commercialisation', $title, $text, 'chevron-right');
					$h .= $future ? '</div>' : '</a>';
					$h .= \main\DesignUi::getDeckEntry($url, 'shop', 'commercialisation', $title, $text, more: $figures);
				}
			}
			PHP);

		$this->assertEquals([['getEntries', 4], ['getEntries', 7], ['getEntries', 10], ['getEntries', 13], ['getCard', 16]], self::findHandWritten($tokens));

	}

	public function testDeckEntry(): void {

		$this->assertTrue($this->read > 0, 'aucun fichier PHP lu : le relevé n\'a rien regardé');
		$this->assertDeclared('deckEntryHandWritten', self::HAND_WRITTEN, 'entrée de liste en util-deck écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDeckEntry($url, $icon, $domain, $title, $text, $download, $edit, more:), qui pose le lien, sa classe, la tête et son chevron ou son crayon)');

	}

}
?>
