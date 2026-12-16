<?php
namespace design;

/**
 * Test-sentinelle : une fiche util-record se pose par \main\DesignUi::getRecord() (décidé le 2026-12-03, pas B4
 * du socle).
 *
 * Deux règles, sur le modèle de FigureFamilySentinel :
 * - `recordHandWritten` compte, fichier par fichier, les fiches `util-record` écrites à la main dans un attribut
 *   `class`, hors de la fonction elle-même (`main/main/ui/Design.u.php`) et des tests, qui lisent le balisage
 *   de leur écran. L'existant est pris sur `origin/main` le 2026-12-04 : 44 fiches dans 33 fichiers hors de la
 *   page du design system, par
 *   git grep -n -P "class=\\\\?[\"'][^\"'>]*?\butil-record(?![\w-])" origin/main -- '*.php' ':!framework/*' ':!*.t.php' ':!main/main/ui/Design.u.php' ':!main/design/ui/Design.u.php'
 *   Le compte est à zéro depuis que le talon util-record-stub passe par `layout: 'stub'`, la page du
 *   design system comprise : aucun fichier ne s'y déclare.
 * - `recordSocleInClass`, déclarée vide : une classe de la famille passée par la classe libre de getRecord(),
 *   `getRecord($content, class: 'util-record-label-wide')`. La forme passe par `layout`, l'ajustement par `fit`.
 *
 * Ce que ces deux règles ne voient pas, et qui reste à la relecture :
 * - une classe posée hors d'un attribut `class` écrit dans le source (`attrs(['class' => 'util-record'])`) ;
 * - un appel dont la classe libre est une variable (`getRecord($content, class: $class)`) ;
 * - une classe de la famille dans une chaîne interpolée (`"util-record-label-wide {$margin}"`).
 *
 * Lancement : dev/test package=design file=RecordFamilySentinel
 */
class RecordFamilySentinelTest extends \dev\SentinelTest {

	const RULE_HAND_WRITTEN = 'recordHandWritten';

	const RULE_SOCLE_IN_CLASS = 'recordSocleInClass';

	/**
	 * La fonction elle-même, qui écrit la famille pour tous.
	 */
	const FUNCTIONS = 'main/main/ui/Design.u.php';

	const SOCLE_IN_CLASS = [];

	/**
	 * Le nombre de fichiers PHP lus, pour prouver que la lecture a eu lieu : à zéro, les règles seraient
	 * vertes sans avoir rien regardé.
	 */
	private int $read = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_starts_with($file, 'framework/') or str_ends_with($file, '.t.php') or $file === self::FUNCTIONS) {
				continue;
			}

			$this->read++;

			$source = (string)file_get_contents($path);

			$this->addFound(self::RULE_HAND_WRITTEN, $file, self::findHandWritten($source));
			$this->addFound(self::RULE_SOCLE_IN_CLASS, $file, self::findSocleInClass($source));

		}

	}

	/**
	 * Les lignes qui posent une fiche `util-record` dans un attribut `class`, une fois par pose. Les autres
	 * classes de la famille (`util-record-list`, `util-record-item`) ne comptent pas.
	 *
	 * @return int[]
	 */
	public static function findHandWritten(string $source): array {

		$lines = [];

		foreach(explode("\n", $source) as $index => $line) {

			$count = preg_match_all('/class=\\\\?["\'][^"\'>]*?\butil-record(?![\w-])/', $line);

			for($i = 0; $i < $count; $i++) {
				$lines[] = $index + 1;
			}

		}

		return $lines;

	}

	/**
	 * Les lignes d'un appel littéral de getRecord() qui passe une classe de la famille par sa classe libre, le
	 * cinquième argument ou `class:`. Le contenu, premier argument, porte légitimement les classes de la fiche
	 * (`util-record-main`, `util-record-list`), d'où la lecture argument par argument.
	 *
	 * @return int[]
	 */
	public static function findSocleInClass(string $source): array {

		$tokens = token_get_all($source);
		$lines = [];

		foreach($tokens as $position => $token) {

			if(
				is_array($token) === FALSE or
				$token[1] !== 'getRecord' or
				self::isDesignCall($tokens, $position) === FALSE
			) {
				continue;
			}

			foreach(self::getFreeClass($tokens, $position + 1) as [$value, $line]) {
				if(preg_match('/\butil-record\b/', $value) === 1) {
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
	 * Les chaînes littérales de la classe libre d'un appel dont `$position` pointe la parenthèse ouvrante :
	 * l'argument nommé `class`, ou le cinquième quand aucun argument n'est nommé avant lui, avec la ligne de
	 * chaque chaîne.
	 *
	 * @return list<array{0: string, 1: int}>
	 */
	private static function getFreeClass(array $tokens, int $position): array {

		if(($tokens[$position] ?? NULL) !== '(') {
			return [];
		}

		$strings = [];
		$depth = 0;
		$argument = 0;
		$name = NULL;
		$expectName = TRUE;

		for($i = $position; $i < count($tokens); $i++) {

			$token = $tokens[$i];
			$text = is_array($token) ? $token[1] : $token;

			if(in_array($text, ['(', '[', '{'], TRUE)) {
				$depth++;
				continue;
			}

			if(in_array($text, [')', ']', '}'], TRUE)) {
				$depth--;
				if($depth === 0) {
					break;
				}
				continue;
			}

			if($depth === 1 and $text === ',') {
				$argument++;
				$name = NULL;
				$expectName = TRUE;
				continue;
			}

			if(is_array($token) and $token[0] === T_WHITESPACE) {
				continue;
			}

			if($depth === 1 and $expectName) {
				$expectName = FALSE;
				if(is_array($token) and in_array($token[0], [T_STRING, T_CLASS], TRUE) and ($tokens[$i + 1] ?? NULL) === ':') {
					$name = $text;
					$i++;
					continue;
				}
			}

			$isFree = ($name === 'class' or ($name === NULL and $argument === 4));

			if($isFree and is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING) {
				$strings[] = [$text, $token[2]];
			}

		}

		return $strings;

	}

	public function testDetectors(): void {

		$code = <<<'PHP'
			<?php
			$h .= '<div class="util-record util-record-branches util-record-label-wide mb-2">';
			$h .= '<ul class="util-record-list">'.$items.'</ul>';
			$h .= '<article id="x" class="util-record util-record-stub"><div class="util-record util-record-branches">';
			$h .= \main\DesignUi::getRecord('<ul class="util-record-list"></ul>', fit: 'wide', class: 'mb-2');
			$h .= \main\DesignUi::getRecord($record, class: 'util-record-label-wide mb-2');
			$h .= \main\DesignUi::getRecord($record, 'plain', 'narrow', [], 'util-record-label-wide');
			$h .= DesignUi::getRecord($record, class: $selected ? 'util-record-plain' : 'mb-2');
			$h .= DesignUi::getRecord($record, 'branches', 'wide', ['id' => 'util-record-x'], 'mb-2');
			$h .= $other->getRecord($record, class: 'util-record-foot-narrow');
			PHP;

		$code = str_replace("\t", '', $code);

		$this->assertEquals([2, 4, 4], self::findHandWritten($code));
		$this->assertEquals([6, 7, 8], self::findSocleInClass($code));

	}

	public function testRecordHandWritten(): void {

		$this->assertTrue($this->read >= 1000, 'les fichiers PHP ne se lisent plus ('.$this->read.' lus, plus de 4 000 le 2026-12-03) : aucune fiche écrite à la main ne paraîtrait');

		$this->assertRatchet(self::RULE_HAND_WRITTEN, [], 'fiche util-record écrite à la main (le code fait foi : la poser par \\main\\DesignUi::getRecord(), démontrée sur la page du design system, le talon par layout: \'stub\')');

	}

	public function testRecordSocleInClass(): void {

		$this->assertRatchet(self::RULE_SOCLE_IN_CLASS, self::SOCLE_IN_CLASS, 'classe de la famille util-record passée par la classe libre de getRecord() (passer la forme par layout et l\'ajustement par fit ; la classe libre ne porte que la marge ou une classe du package)');

	}

}
?>
