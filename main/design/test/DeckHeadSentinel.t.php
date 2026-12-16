<?php
namespace design;

/**
 * Test-sentinelle : la tête d'une carte s'écrit par `\main\DesignUi::getDeckHead()`, ou par
 * `\main\DesignUi::getDeckHeadVisual()` quand elle n'a pas d'icône ronde, jamais par une balise `div`
 * ou `a` `util-deck-head` écrite à la main.
 *
 * Le helper tient la seule forme de cette tête : l'icône ronde dans la couleur de son domaine, ou ce que
 * l'appelant pose à sa place, une poignée de tri par exemple, puis le corps, en `div` ou en lien, avec son
 * surtitre, son `util-deck-title`, un `p` par phrase et ce qui les suit, puis l'aside, ce qui le
 * suit, la flèche et le chevron d'un dépliable s'il y en a, en `util-deck-head-toggle` quand la tête entière bascule.
 * Écrite à la main, la tête se recopie d'une carte à l'autre et change d'ordre ou de balise d'une
 * copie à l'autre.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier du helper. Il prend toute chaîne dont
 * l'attribut `class` porte `util-deck-head`, à n'importe quelle place, dans une balise `div` ou `a`,
 * et la nomme par la fonction qui l'écrit. La balise se lit dans la chaîne, ou dans les chaînes qui la
 * précèdent dans la même instruction quand un attribut assemblé, un `id` calculé ou une bascule passée
 * en variable, se pose avant `class`. Une tête qui demande ce que le helper ne pose pas lui ajoute un
 * argument, `HAND_WRITTEN` restant vide.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe passée par une variable, une tête
 * écrite ailleurs qu'en PHP, une balise HTML d'un gabarit dont un attribut est écrit par `<?php … ?>`
 * avant `class`, et un titre ou un aside écrit à la main puis passé au helper par `$visual` ou `after`.
 *
 * Lancement : dev/test package=design file=DeckHeadSentinel
 */
class DeckHeadSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	/**
	 * Les têtes écrites à la main, par `chemin:fonction`, avec leur raison.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['util-deck-head']) as $file => $tokens) {

			if($file === self::HELPER) {
				continue;
			}

			foreach(self::findHandWritten($tokens) as [$function, $line]) {
				$this->addFoundKey('deckHeadHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les balises `div` et `a` dont la classe porte `util-deck-head`, par la fonction de premier niveau
	 * qui les écrit et leur ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute
	 * fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				self::isString($token) === FALSE or
				preg_match('/class=\\\\?["\']([^"\'\\\\]*\s)?util-deck-head[\s\\\\"\']/', $token[1], $match, PREG_OFFSET_CAPTURE) !== 1 or
				in_array(self::getOpenTag($tokens, $position, $match[0][1]), ['div', 'a'], TRUE) === FALSE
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

	private static function isString(array $token): bool {
		return in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE);
	}

	/**
	 * La balise encore ouverte avant l'attribut `class` trouvé à `$offset` dans la chaîne `$position` : le
	 * texte des chaînes qui la précèdent dans la même instruction, celui de la chaîne jusqu'à `$offset`, et
	 * dans ce texte la dernière balise ouverte sans `>`. Ce qui s'insère entre deux chaînes (une variable,
	 * un appel) ne compte pas : il n'écrit qu'une valeur d'attribut ou un attribut entier.
	 */
	private static function getOpenTag(array $tokens, int $position, int $offset): ?string {

		$before = substr($tokens[$position][1], 0, $offset);

		// Dans une chaîne à variables, les accolades d'une interpolation ne ferment aucune instruction
		$interpolated = ($tokens[$position][0] === T_ENCAPSED_AND_WHITESPACE);

		for($previous = $position - 1; $previous >= 0; $previous--) {

			$token = $tokens[$previous];

			if(in_array($token[0], ['"', T_START_HEREDOC, T_END_HEREDOC], TRUE)) {
				$interpolated = !$interpolated;
			}

			if(
				($interpolated === FALSE and in_array($token[0], [';', '{', '}'], TRUE)) or
				in_array($token[0], [T_OPEN_TAG, T_CLOSE_TAG], TRUE)
			) {
				break;
			}

			if(self::isString($token)) {
				$before = $token[1].$before;
			}

		}

		return (preg_match('/<([a-z]+)[^<>]*$/i', $before, $match) === 1) ? strtolower($match[1]) : NULL;

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="util-deck-head"><div class="util-deck-body"><div class="util-deck-title">'.$title.'</div></div></div>';
				$t->main = \main\DesignUi::getDeckHead($icon, $domain, $title);
			});
			class A {
				public function getCard() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<div class="util-deck-head">';
					$h = "<div id=\"tete\" class=\"util-deck-head {$class}\">";
					$h = '<div class="util-deck-head'.($class === '' ? '' : ' '.$class).'">';
				}
				public function help() {
					$h = '<a class="util-deck-head" '.$toggle.'>';
					$h = '<div class="util-deck-header">';
					$h = '<div class="util-deck-body">';
					$h = '<div class="'.$class.' util-deck-head">';
					$h = s("util-deck-head");
				}
				public function assembled() {
					$h = '<div id="group-'.$group.'" class="util-deck-head">';
					$h = '<a '.$toggle.' class="util-deck-head">';
					$h = "<div id=\"{$id}\" class=\"util-deck-head\">";
					$h = '<div class="util-card util-deck-head">';
					$h = '<span class="util-deck-head">';
					$h = '<div>'.$text.' class="util-deck-head"';
					$h = '<div title="';
					$h = s('class="util-deck-head" se lit');
					$h = "<div id=\"{$id}\" ".'class="util-deck-head">';
					$h = '<a title="';
					$h = <<<HTML
						{$a} class="util-deck-head">
						HTML;
				}
			}
			echo '<div class=\'util-deck-head\'>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getCard', 9], ['getCard', 10], ['getCard', 11], ['help', 14], ['assembled', 21], ['assembled', 22], ['assembled', 23], ['assembled', 24], ['assembled', 29], ['{fichier}', 36]], self::findHandWritten($tokens));

	}

	public function testDeckHead(): void {

		$this->assertDeclared('deckHeadHandWritten', self::HAND_WRITTEN, 'tête de carte écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getDeckHead($icon, $domain, $title, $text, $arrow, $aside, kicker:, more:, after:, url:, heading:, large:, arrowUrl:, fold:, attributes:, titleAttributes:, asideAttributes:, arrowAttributes:, chevronAttributes:, toggle:), qui pose l\'icône ronde, le corps, l\'aside, ce qui le suit, la flèche et le chevron d\'un dépliable, la tête entière en bascule par toggle, ou par \\main\\DesignUi::getDeckHeadVisual($visual, …) quand la tête n\'a pas d\'icône ronde)');

	}

}
?>
