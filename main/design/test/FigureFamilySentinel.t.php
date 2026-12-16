<?php
namespace design;

/**
 * Test-sentinelle : un chiffre et son intitulé n'ont qu'une famille, `util-figure`, et elle se pose par
 * ses fonctions.
 *
 * Décidé le 2026-10-01, réponse cliquée « util-figure (Recommandé) » : `util-figure*`
 * survit, la variation de `util-metric*` y entre sous le nom `util-figure-variation`, et les
 * écrans qui emploient encore `util-metric*` se rendent sur une ligne qu'on réécrit. La convention
 * est dans le skill `ui`, sa démonstration sur la page du design system (`util-figure-variation`).
 *
 * La sentinelle lit chaque fichier PHP du dépôt et relève les lignes qui portent `util-metric`,
 * nom entier ou préfixe d'une classe assemblée (`'util-metric-variation-'.$direction`). L'existant
 * est déclaré par fichier, en nombre de lignes, et ne peut que baisser. Il est pris sur
 * `origin/main` à `f6d00526b` le 2026-10-01, jamais sur l'arbre de travail :
 * `git grep -c "util-metric" origin/main -- '*.php'` rend 16 fichiers et 69 lignes, dont les 6 de
 * la page du design system, retirées par le lot qui pose cette sentinelle. Restent 63 lignes dans
 * 15 fichiers. Les deux fichiers de test déclarés lisent le balisage de leur écran et se rendent
 * avec lui.
 *
 * La déclaration est vide depuis le 2026-10-29, quand les trois derniers écrans sont passés à
 * `util-figure` et que les règles `.util-metric-*` ont quitté component.css : toute ligne qui porte
 * la famille est désormais refusée.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une feuille de package qui cible la famille, à rendre avec l'écran qu'elle habille ;
 * - une classe dont le préfixe lui-même est assemblé (`'util-'.$family.'-value'`), aucune sur
 *   `origin/main` ;
 * - une règle `.util-metric-*` remise dans une feuille, que la famille a quittée quand sa déclaration
 *   s'est vidée.
 *
 * Deux règles gardent la porte des fonctions, `\main\DesignUi::getFigure()` et `getFigures()` (décidé le
 * 2026-12-03, pas B1 du socle), puis `getFiguresLine()` et `getFiguresLineItem()` pour les chiffres en
 * ligne (pas B1b, même jour) :
 * - `figureHandWritten` compte, fichier par fichier, les tuiles `util-figure` et les rangées
 *   `util-figures` écrites à la main dans un attribut `class`, et de même les rangées `util-figures-line`
 *   et leurs chiffres `util-figures-line-item` : une famille, un compteur. Hors des fonctions elles-mêmes
 *   (`main/main/ui/Design.u.php`) et des tests, qui lisent le balisage de leur écran. L'existant est pris
 *   sur l'arbre du 2026-12-03 ; le compte ne peut que baisser, à mesure que les écrans passent par les
 *   fonctions. La page du design system y entre avec ce que les fonctions ne savent pas encore rendre :
 *   variation, colonne de jours, tuile choisie qui attend un geste ; et en ligne,
 *   le graphique util-bars, la paire util-figures-line-pair, l'intitulé en tête, l'annotation, la borne
 *   de largeur et le chiffre choisi qui attend un geste.
 *   Le 2026-12-05 (zero-figure, Z4a et Z4b-1), les fonctions prennent `more`, `attributes`, `class`, les tons
 *   `info` et `negative`, une valeur et un intitulé facultatifs et la cible sans jauge : 15 poses passent
 *   par elles et le compte tombe de 56 à 41.
 *   Le 2026-12-06 (Z4d), getFigures() prend `attributes`, et les cinq tuiles de saisie de la série passent par
 *   getFigures(), getFigureQuick() et getFigure() : le compte tombe à 36.
 *   Le 2026-12-06 (Z4c), 9 des 13 poses de la page du design system passent par les fonctions, et les 4 qu'aucun
 *   écran n'employait quittent le socle avec leur démonstration : la tuile en colonne d'une bande de jours, la tuile
 *   ou le chiffre choisi qui attend un geste, la borne de largeur d'une rangée en ligne. Le compte baisse de 13.
 *   Le 2026-12-06 (Z4b-2), les 23 poses de la comptabilité, de la vente et du connecteur SumUp passent
 *   par les fonctions : le compte tombe à 0, et la liste reste déclarée vide.
 *   Les chiffres en ligne sont entrés le 2026-12-03 sur origin/main à `f9b54f72ec` : 88 poses dans
 *   22 fichiers et la page du design system, que la vitrine fait passer de 18 à 8.
 * - `figureSocleInClass`, déclarée vide : une classe de la famille passée à une fonction par sa classe
 *   libre, `getFigures($tiles, 'util-figures-3')`, `getFiguresLine($items, 'util-figures-line-card')` ou
 *   `getFigure(…, class: 'util-figure-muted')`. Le ton d'une tuile ou d'un chiffre en ligne passe par
 *   `tone`, la disposition d'une rangée par `layout` ; leur classe libre ne porte qu'une classe du
 *   package ou un utilitaire (`getFiguresLineItem(…, class: 'hide-xs-down')`).
 *   Seules les classes de CLASS_ONLY passent par l'argument nommé `class:` de getFigure() et de
 *   getFigureQuick(), faute d'argument qui les porte : `util-figure-top-plain` (2026-12-06, Z4d). La règle
 *   ne vérifie pas que `labelTop` l'accompagne : sans lui, la classe reste sans effet.
 *
 * Ce que ces deux règles ne voient pas, et qui reste à la relecture :
 * - une classe posée hors d'un attribut `class` écrit dans le source (`attrs(['class' => 'util-figure'])`) ;
 * - un appel dont la classe libre est une variable (`getFigures($tiles, $class)`).
 * - une classe de la famille dans une chaîne interpolée (`"util-figures-3 {$margin}"`), ou dans un ternaire
 *   dont une branche est une constante de classe (`$a ? Foo::BAR : 'util-figures-3'`).
 *
 * Lancement : dev/test package=design file=FigureFamilySentinel
 */
class FigureFamilySentinelTest extends \dev\SentinelTest {

	const RULE = 'figureFamily';

	const RETIRED = 'util-metric';

	const DECLARED = [];

	const RULE_HAND_WRITTEN = 'figureHandWritten';

	const RULE_SOCLE_IN_CLASS = 'figureSocleInClass';

	/**
	 * Les fonctions elles-mêmes, qui écrivent la famille pour tous.
	 */
	const FUNCTIONS = 'main/main/ui/Design.u.php';

	const HAND_WRITTEN = [];

	const SOCLE_IN_CLASS = [];

	/**
	 * Les classes de la famille qu'aucun argument ne porte, et qui passent donc par la classe libre d'une
	 * tuile : l'intitulé en tête en retrait d'une valeur qui porte seule le gras, décidé le 2026-12-06 sans
	 * changer la signature des fonctions.
	 */
	const CLASS_ONLY = ['util-figure-top-plain'];

	/**
	 * Le nombre de fichiers PHP lus, pour prouver que la lecture a eu lieu : à zéro, la règle
	 * serait verte sans avoir rien regardé.
	 */
	private int $read = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			// Les sentinelles nomment la famille pour la déclarer (ABSENT de DesignSystemSentinel,
			// et ce fichier) : les lire ferait de chaque déclaration un emploi.
			if(fnmatch('*Sentinel*.t.php', basename($file))) {
				continue;
			}

			$this->read++;

			$source = (string)file_get_contents($path);

			$this->addFound(self::RULE, $file, self::findLines($source));

			if(str_starts_with($file, 'framework/') or str_ends_with($file, '.t.php') or $file === self::FUNCTIONS) {
				continue;
			}

			$this->addFound(self::RULE_HAND_WRITTEN, $file, self::findHandWritten($source));
			$this->addFound(self::RULE_SOCLE_IN_CLASS, $file, self::findSocleInClass($source));

		}

	}

	/**
	 * Les lignes d'un source qui portent la famille en retrait, une fois chacune.
	 *
	 * @return int[]
	 */
	public static function findLines(string $source): array {

		$lines = [];

		foreach(explode("\n", $source) as $index => $line) {

			if(str_contains($line, self::RETIRED)) {
				$lines[] = $index + 1;
			}

		}

		return $lines;

	}

	/**
	 * Les lignes qui posent une tuile `util-figure`, une rangée `util-figures`, une rangée `util-figures-line`
	 * ou un chiffre `util-figures-line-item` dans un attribut `class`, une fois par attribut : une ligne qui
	 * en pose deux compte deux fois. Les autres classes de la famille (`util-figure-value`,
	 * `util-figures-line-card`) ne comptent pas, la tuile ou la rangée qui les porte étant déjà comptée.
	 *
	 * @return int[]
	 */
	public static function findHandWritten(string $source): array {

		$lines = [];

		foreach(explode("\n", $source) as $index => $line) {

			$count = preg_match_all('/class=\\\\?["\'][^"\'>]*?\butil-figures?(?:-line(?:-item)?)?(?![\w-])/', $line);

			for($i = 0; $i < $count; $i++) {
				$lines[] = $index + 1;
			}

		}

		return $lines;

	}

	/**
	 * Les lignes d'un appel littéral de getFigure(), getFigureQuick(), getFigures(), getFiguresLine() ou getFiguresLineItem()
	 * qui passe une classe de la famille par sa classe libre : le deuxième argument ou `class:` d'une
	 * rangée, et pour une tuile ou un chiffre, `class:` ou `tone`. Une classe du package ou un utilitaire
	 * passent par `class:`.
	 *
	 * @return int[]
	 */
	public static function findSocleInClass(string $source): array {

		$tokens = token_get_all($source);
		$lines = [];

		foreach($tokens as $position => $token) {

			if(
				is_array($token) === FALSE or
				in_array($token[1], ['getFigure', 'getFigureQuick', 'getFigures', 'getFiguresLine', 'getFiguresLineItem'], TRUE) === FALSE or
				self::isDesignCall($tokens, $position) === FALSE
			) {
				continue;
			}

			foreach(self::getArguments($tokens, $position + 1) as $argument => [$name, $value, $line]) {

				$isRow = match($token[1]) {
					'getFigures', 'getFiguresLine' => TRUE,
					'getFigure', 'getFigureQuick', 'getFiguresLineItem' => FALSE,
				};

				$isFree = $isRow ?
					($name === 'class' or ($name === NULL and $argument === 1)) :
					($name === 'class' or $name === 'tone' or ($name === NULL and $argument === 3));

				// Une tuile seule et sa classe nommée : ni une rangée, ni un chiffre en ligne, ni le ton
				$isPlain = (in_array($token[1], ['getFigure', 'getFigureQuick'], TRUE) and $name === 'class');
				$value = $isPlain === FALSE ? $value : preg_replace('/(?<![\w-])(?:'.implode('|', array_map(preg_quote(...), self::CLASS_ONLY)).')(?![\w-])/', '', $value);

				if($isFree and preg_match('/\butil-figures?\b/', $value) === 1) {
					$lines[] = $line;
				}

			}

		}

		return $lines;

	}

	/**
	 * Le nom qui précède `::` est `DesignUi`, seul ou qualifié.
	 */
	private static function isDesignCall(array $tokens, int $position): bool {

		$previous = $tokens[$position - 1] ?? NULL;
		$class = $tokens[$position - 2] ?? NULL;

		return (
			is_array($previous) and $previous[0] === T_DOUBLE_COLON and
			is_array($class) and in_array(ltrim($class[1], '\\'), ['DesignUi', 'main\\DesignUi'], TRUE)
		);

	}

	/**
	 * Les arguments d'un appel dont `$position` pointe la parenthèse ouvrante : pour chacun, son nom quand
	 * il est nommé, le texte de ses chaînes littérales, et la ligne où il commence.
	 *
	 * @return list<array{0: ?string, 1: string, 2: int}>
	 */
	private static function getArguments(array $tokens, int $position): array {

		if(($tokens[$position] ?? NULL) !== '(') {
			return [];
		}

		$arguments = [];
		$depth = 0;
		$current = NULL;

		for($i = $position; $i < count($tokens); $i++) {

			$token = $tokens[$i];
			$text = is_array($token) ? $token[1] : $token;

			if(in_array($text, ['(', '[', '{'], TRUE)) {
				$depth++;
				if($depth === 1) {
					$current = [NULL, '', 0];
					continue;
				}
			} else if(in_array($text, [')', ']', '}'], TRUE)) {
				$depth--;
				if($depth === 0) {
					$arguments[] = $current;
					break;
				}
			} else if($text === ',' and $depth === 1) {
				$arguments[] = $current;
				$current = [NULL, '', 0];
				continue;
			}

			if($depth !== 1 or $current === NULL) {
				if($current !== NULL and is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING) {
					$current[1] .= $token[1];
				}
				continue;
			}

			if(is_array($token) and $token[0] === T_WHITESPACE) {
				continue;
			}

			// Un argument nommé commence par son nom suivi de « : », hors d'un ternaire déjà ouvert.
			if($current[1] === '' and $current[0] === NULL and is_array($token) and in_array($token[0], [T_STRING, T_CLASS], TRUE) and self::nextIsColon($tokens, $i)) {
				$current[0] = $text;
				$current[2] = $token[2];
				$i = self::skipColon($tokens, $i);
				continue;
			}

			if(is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING) {
				$current[1] .= $token[1];
			}

			if($current[2] === 0 and is_array($token)) {
				$current[2] = $token[2];
			}

		}

		return $arguments;

	}

	private static function nextIsColon(array $tokens, int $position): bool {

		for($i = $position + 1; $i < count($tokens); $i++) {
			if(is_array($tokens[$i]) and $tokens[$i][0] === T_WHITESPACE) {
				continue;
			}
			return $tokens[$i] === ':';
		}

		return FALSE;

	}

	private static function skipColon(array $tokens, int $position): int {

		for($i = $position + 1; $tokens[$i] !== ':'; $i++) {
		}

		return $i;

	}

	public function testDetectors(): void {

		$code = <<<'PHP'
			<?php
			$h .= '<div class="util-figure-value">12</div>';
			$h .= '<div class="util-metric-label">'.$label.'</div><div class="util-metric-value">12</div>';
			$h .= '<div class="util-metric-variation '.($direction ? 'util-metric-variation-'.$direction : '').'">';
			$h .= '<div class="util-figure-variation util-figure-variation-up">';
			$h .= '<div class="synthesis-metric">';
			PHP;

		$this->assertEquals([3, 4], self::findLines(str_replace("\t", '', $code)));

	}

	public function testFigureFamily(): void {

		$this->assertTrue($this->read >= 1000, 'les fichiers PHP ne se lisent plus ('.$this->read.' lus, plus de 4 000 le 2026-10-01) : aucun emploi de '.self::RETIRED.' ne paraîtrait');

		$this->assertRatchet(self::RULE, self::DECLARED, 'ligne qui emploie la famille '.self::RETIRED.', en retrait (le code fait foi : écrire le chiffre en util-figure, util-figure-value, util-figure-label et util-figure-variation, démontrés sur la page du design system ; un fichier neuf ne se déclare pas, et un fichier déjà déclaré ne monte pas)');

	}

	public function testDetectorsFunctions(): void {

		$code = <<<'PHP'
			<?php
			$h .= '<div class="util-figures util-figures-2">';
			$h .= '<a href="/x" class="util-figure'.($selected ? ' util-figure-selected' : '').'"><div class="util-figure-value">12</div></a>';
			$h .= '<div class="util-figures-line"><div class="util-figure-label">x</div></div>';
			$h .= '<div class="util-figure"></div><div class="util-figure"></div>';
			$h .= \main\DesignUi::getFigures($tiles, 'mb-2', layout: '3');
			$h .= \main\DesignUi::getFigures($tiles, 'util-figures-3 mb-2');
			$h .= \main\DesignUi::getFigures($tiles, class: 'util-figures-overflow');
			$h .= \main\DesignUi::getFigure('1', s("Un"), NULL, 'muted');
			$h .= \main\DesignUi::getFigure('1', s("Un"), class: 'mb-2');
			$h .= \main\DesignUi::getFigure('1', s("Un"), tone: $selected ? 'util-figure-selected' : '');
			$h .= DesignUi::getFigures([DesignUi::getFigure('1', s("Un"))], layout: 'overflow');
			$h .= $other->getFigures($tiles, 'util-figures-3');
			$h .= '<div class="util-figures-line util-figures-line-card"><a class="util-figures-line-item util-figure-selected">';
			$h .= '<div class="util-figures-line-pair"><div class="util-figures-lines"></div></div>';
			$h .= \main\DesignUi::getFiguresLine($items, 'mb-2', layout: 'card');
			$h .= \main\DesignUi::getFiguresLine($items, 'util-figures-line-card');
			$h .= \main\DesignUi::getFiguresLineItem('1', s("Un"), tone: 'util-figure-selected');
			$h .= \main\DesignUi::getFiguresLineItem('1', s("Un"), class: 'mb-2');
			$h .= \main\DesignUi::getFigure('1', s("Un"), class: 'util-figure-muted hide-xs-down');
			PHP;

		$code = str_replace("\t", '', $code);

		$this->assertEquals([2, 3, 4, 5, 5, 14, 14], self::findHandWritten($code));
		$this->assertEquals([7, 8, 11, 17, 18, 20], self::findSocleInClass($code));

		// CLASS_ONLY passe par la classe nommée d'une tuile seule, jamais par une rangée, un chiffre en ligne ou le ton
		$code = <<<'PHP'
			<?php
			$h .= \main\DesignUi::getFigureQuick($quick, s("Un"), labelTop: TRUE, class: 'util-figure-top-plain series-write-tile');
			$h .= \main\DesignUi::getFigure('1', s("Un"), labelTop: TRUE, class: 'util-figure-top-plain');
			$h .= \main\DesignUi::getFigure('1', s("Un"), class: 'util-figure-top-plain util-figure-muted');
			$h .= \main\DesignUi::getFigures($tiles, 'util-figure-top-plain');
			$h .= \main\DesignUi::getFigure('1', s("Un"), tone: 'util-figure-top-plain');
			$h .= \main\DesignUi::getFiguresLineItem('1', s("Un"), class: 'util-figure-top-plain');
			$h .= \main\DesignUi::getFigure('1', s("Un"), labelTop: TRUE, class: 'util-figure-top-plainer');
			PHP;

		$this->assertEquals([4, 5, 6, 7, 8], self::findSocleInClass(str_replace("\t", '', $code)));

	}

	public function testFigureHandWritten(): void {

		$this->assertRatchet(self::RULE_HAND_WRITTEN, self::HAND_WRITTEN, 'tuile util-figure, rangée util-figures ou chiffre en ligne util-figures-line écrits à la main (le code fait foi : les poser par \\main\\DesignUi::getFigure() et getFigures(), getFiguresLineItem() et getFiguresLine(), démontrés sur la page du design system ; un fichier neuf ne se déclare pas, et un fichier déjà déclaré ne monte pas)');

	}

	public function testFigureSocleInClass(): void {

		$this->assertRatchet(self::RULE_SOCLE_IN_CLASS, self::SOCLE_IN_CLASS, 'classe de la famille util-figure passée à getFigure(), getFigures(), getFiguresLine() ou getFiguresLineItem() par leur classe libre (le code fait foi : le ton d\'une tuile ou d\'un chiffre en ligne passe par tone, la disposition d\'une rangée par layout, la carte par layout: \'card\', et la classe libre d\'une rangée ne garde que la marge et les classes du package)');

	}

}
?>
