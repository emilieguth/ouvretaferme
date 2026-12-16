<?php
namespace design;

/**
 * Le socle des sentinelles qui gardent un composant du design system derrière sa fonction de `\main\DesignUi` :
 * chacune nomme la classe de son composant (`PATTERN`) et relève, fichier par fichier, les chaînes du PHP qui
 * l'écrivent encore à la main. L'existant se déclare par fichier, en nombre de lignes (`HAND_WRITTEN`), et ne peut
 * que baisser ; vide, la déclaration refuse toute écriture à la main.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles, hors de la fonction elle-même
 * (`main/main/ui/Design.u.php`), de la page du design system, qui écrit le composant à la main pour le montrer, et
 * des tests, qui lisent le balisage de leur écran. Une sentinelle dont la page montre le composant par sa fonction
 * redéfinit `EXCLUDED` pour lire aussi la page. Le motif refuse un point ou un tiret devant la classe : un
 * sélecteur (`.util-drag-handle`) et une variable CSS (`--util-brushed-color`) ne l'écrivent pas. Le motif lit la
 * chaîne après `normalize()`, qui ramène deux écritures d'un attribut à ce que lisent toutes les filles.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe assemblée en morceaux (`'util-'.$name`) ou
 * passée par une variable, le composant écrit en JS, une tabulation échappée (`\t`) entre deux classes d'une chaîne
 * entre guillemets doubles, un `class` qu'une fin de ligne sépare de son signe égal ou de son guillemet, et la clé
 * `'data-class'` d'un tableau d'attributs, dont la valeur se lit seule.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class ComponentHandWrittenSentinelTest extends \dev\SentinelTest {

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
		'main/design/ui/Design.u.php',
	];

	/**
	 * Les fichiers qu'une sentinelle écarte en plus, chacun avec sa raison : un fichier qui nomme la classe sans écrire
	 * le composant, comme un libellé qui la cite.
	 */
	const EXCLUDED_COMPONENT = [];

	/**
	 * Le nombre de fichiers que le relevé avait à parcourir, compté avant le filtre du mot, pour prouver que la
	 * lecture a eu lieu : à zéro, la règle serait verte sans avoir rien regardé. Un dépôt où aucun fichier
	 * n'écrit le mot tient la règle, il ne rend pas le relevé aveugle.
	 */
	private int $read = 0;

	public function init() {

		$this->read = count(array_filter(array_keys(\dev\SentinelLib::getFiles('.php')), fn(string $file) => self::isRead($file)));

		foreach($this->getPhpTokens([static::WORD]) as $file => $tokens) {

			if(self::isRead($file) === FALSE) {
				continue;
			}

			$this->addFound(static::RULE, $file, self::findLines($tokens, static::PATTERN));

		}

	}

	protected static function isRead(string $file): bool {

		return (
			in_array($file, static::EXCLUDED, TRUE) === FALSE and
			in_array($file, static::EXCLUDED_COMPONENT, TRUE) === FALSE and
			str_ends_with($file, '.t.php') === FALSE
		);

	}

	/**
	 * Les lignes des chaînes, constantes ou interpolées, qui portent la classe du composant, une fois par chaîne.
	 *
	 * @return int[]
	 */
	protected static function findLines(array $tokens, string $pattern): array {

		$lines = [];

		foreach($tokens as [$type, $text, $line]) {

			if(
				($type === T_CONSTANT_ENCAPSED_STRING or $type === T_ENCAPSED_AND_WHITESPACE) and
				preg_match($pattern, self::normalize($text)) === 1
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * La chaîne telle que les motifs la lisent. La valeur d'un attribut dont le nom finit par `-class` (`data-class`,
	 * `data-ajax-class`) se vide : elle ne pose aucune classe sur l'élément, et un motif qui entre par `class="` ou
	 * qui lit la classe partout la relèverait. Les blancs autour du signe égal de `class` se retirent :
	 * `class = "util-x"` se lit `class="util-x"`, la seule écriture que connaissent les motifs qui entrent par la
	 * valeur de class. La ligne rendue reste celle du jeton, que la normalisation ne change pas. Aucun remplacement ne
	 * franchit une fin de ligne : `normalize()` lit la chaîne ligne par ligne (décidé le 2026-12-14).
	 */
	protected static function normalize(string $text): string {

		$text = preg_replace('/(?<=-class)([ \t]*=[ \t]*\\\\?["\'])[^"\'\\\\\n]*/', '$1', $text);

		return preg_replace('/(?<![\w-])class[ \t]*=[ \t]*(?=\\\\?["\'])/', 'class=', $text);

	}

	/**
	 * La classe sur laquelle la sentinelle éprouve `normalize()` : la première que `PATTERN` écrit en toutes lettres,
	 * après `\K` ou après sa garde arrière, seule ou suivie de la première branche du groupe qui la prolonge
	 * (`util-` puis `info`), et que le motif relève dans `class="…"`. Une fille dont le motif ne l'écrit pas ainsi la
	 * redéfinit.
	 */
	protected static function getSample(): string {

		preg_match('/(?:\\\\K|^\/\(\?<!\[[^\]]*\]\))(util-[\w-]*)(?:\((?:\?:)?([\w-]+)[|)])?/', static::PATTERN, $match);

		foreach([$match[1] ?? '', ($match[1] ?? '').($match[2] ?? '')] as $sample) {

			if($sample !== '' and preg_match(static::PATTERN, '<div class="'.$sample.'">') === 1) {
				return $sample;
			}

		}

		return '';

	}

	/**
	 * Le relevé ne découpe que les fichiers qui écrivent `WORD` : chaque classe que `PATTERN` relève doit donc le
	 * contenir. Un mot désaccordé du motif viderait le relevé, et la règle passerait verte sans rien relever, ce que
	 * le compte des fichiers à parcourir ne voit pas. Chaque motif s'ouvre sur sa garde arrière puis sur la classe en
	 * toutes lettres, que le mot doit commencer, ou pose `\K` devant le mot : une fille qui choisit `\K` redéfinit ce
	 * contrôle pour que le mot commence la classe qui suit `\K`. Le contrôle lit le texte du motif, pas ce qu'il
	 * reconnaît : un quantificateur ou une alternative posés juste après le mot lui échapperaient.
	 */
	public function testWordFiltersForThePattern(): void {

		$class = preg_replace('/^\/\(\?<!\[[^\]]*\]\)/', '', static::PATTERN);

		$this->assertTrue(str_starts_with($class, static::WORD), 'accorder WORD ('.static::WORD.') au début de la classe que PATTERN relève ('.static::PATTERN.'), sans quoi le relevé écarte les fichiers qui l\'écrivent');

	}

	/**
	 * Le témoin des deux écritures que `normalize()` ramène, joué par chaque fille sur sa propre classe : un
	 * `class = "…"` à blancs se relève comme `class="…"`, un `data-class="…"` ou un `data-ajax-class="…"` ne se relève
	 * pas, entre guillemets simples comme échappés.
	 */
	public function testClassValueForms(): void {

		$sample = static::getSample();

		$this->assertTrue($sample !== '', 'aucune classe de PATTERN ('.static::PATTERN.') relevée dans class="…" : redéfinir getSample()');

		$this->assertEquals([2, 3, 4, 5], self::findLines(\dev\SentinelLib::getTokens(<<<PHP
			<?php
			\$h = '<div class="{$sample}">';
			\$h = '<div class = "{$sample}">';
			\$h = "<div class =\\"mb-1 {$sample}\\">";
			\$h = '<div id="a" class\t= "{$sample}">';
			\$h = '<div data-class="{$sample}">';
			\$h = "<div data-class = \\"{$sample} mb-1\\">";
			\$h = '<a data-ajax-class="{$sample}" href="/">';
			PHP), static::PATTERN), $sample.' sous PATTERN');

	}

	public function testHandWritten(): void {

		$this->assertTrue($this->read > 0, 'aucun fichier PHP à parcourir : le relevé n\'a rien regardé');
		$this->assertRatchet(static::RULE, static::HAND_WRITTEN, static::MESSAGE);

	}

}
?>
