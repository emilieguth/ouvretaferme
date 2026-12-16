<?php
namespace design;

/**
 * Test-sentinelle : un rang, un tbody, un thead ou un tfoot de tableau ne se positionne que déclaré, avec ce qui
 * garde ses filets dans Firefox.
 *
 * Dans un tableau aux bordures fusionnées (`border-collapse: collapse`, le défaut du socle), Firefox peint le fond
 * des cellules d'un rang ou d'une section positionnés par-dessus la bordure fusionnée (bug 688556 de Mozilla) : le
 * filet de rang ou celui de l'en-tête disparaît, sans erreur, et Chrome le peint. Mesuré dans Firefox 159 le
 * 2026-12-01 (lot bordures-firefox, chantier design-system) : un `tr` en `position: relative` sous un fond perd tous
 * ses filets, un `thead` collant perd le sien selon la place du tableau au demi-pixel près, et une cellule collante
 * (`td-sticky-first`) ne perd rien. Le socle garde ses formes de deux façons : il sépare les bordures du tableau
 * (`border-collapse: separate`, le bloc qui suit `util-table-row-open` dans `component.css`), ou il pose le filet en
 * image de fond, que le bug n'atteint pas (`thead.thead-sticky`, `reboot.css`).
 *
 * Le relevé lit les feuilles suivies par git. Il prend toute règle qui pose `position: relative`, `sticky`,
 * `absolute` ou `fixed` et dont un sélecteur finit sur un `tr`, un `tbody`, un `thead` ou un `tfoot` nommé par
 * son type, y compris parmi les éléments d'un `:where()` ou d'un `:is()` de tête. Les feuilles se lisent par
 * `\dev\CssLib::parseRules()`. Chaque cas se déclare par `chemin:sélecteur`, précédé du `@media` qui l'enveloppe,
 * avec ce qui garde ses filets ou la raison pour laquelle il n'en a pas à garder.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un rang nommé par une classe seule (`.util-table-row-open`), que rien ne désigne comme un rang ;
 * - un rang positionné par un attribut `style` ou par le script.
 *
 * Lancement : dev/test package=design file=PositionedRowSentinel
 */
class PositionedRowSentinelTest extends \dev\SentinelTest {

	const RULE = 'positionedRow';

	/**
	 * Les rangs et les sections positionnés, par `chemin:sélecteur`, avec ce qui garde leurs filets.
	 */
	const DECLARED = [
		'main/main/static/css/reboot.css:thead.thead-sticky' => 'le filet qui ferme l\'en-tête collant est posé en image de fond sur ses cellules (reboot.css), que le bug n\'efface pas',
		'main/main/static/css/reboot.css:.util-overflow thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 450px) .util-overflow-xs thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 576px) .util-overflow-sm thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 576px) .util-overflow-frame thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 768px) .util-overflow-md thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 992px) .util-overflow-lg thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/reboot.css:@media not all and (min-width: 1200px) .util-overflow-xl thead.thead-sticky' => 'l\'en-tête collant dans son conteneur qui défile, fermé par le même filet en image de fond',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) tr:has(a.util-link-cover)' => 'sous 768 px, les tableaux qui portent util-link-cover se lisent en cartes (util-table-stack, util-list-cards) ou n\'ont pas de fond de cellule (table-unstyled) : un tableau resté tableau avec un fond et un filet perdrait ses filets dans Firefox',
		'main/main/static/css/component.css::where(.util-link-cover-wide) :is(tr, .util-table-row):has(a.util-link-cover)' => 'à partir de 768 px, le tableau sépare ses bordures (le bloc qui suit util-table-row-open) ; en dessous, la même raison que tr:has(a.util-link-cover) ; un util-table-row en div n\'est pas un rang de tableau, il n\'a aucune bordure fusionnée que Firefox puisse effacer',
		'main/main/static/css/component.css:@media (min-width: 768px) @media not all and (min-width: 992px) :where(.util-table-stack-md-down) tr:has(a.util-link-cover)' => 'le jumeau de tr:has(a.util-link-cover) jusqu\'à 991 px, tant que util-table-stack-md-down se lit en cartes',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) tr:has(> .util-list-swipe)' => 'le plateau de util-list-swipe ne vit que dans les cartes de util-list-cards au téléphone, où le tableau n\'est plus un tableau',
		'main/main/static/css/component.css:@media (min-width: 768px) @media not all and (min-width: 992px) :where(.util-table-stack-md-down) tr:has(> .util-list-swipe)' => 'le jumeau de tr:has(> .util-list-swipe) jusqu\'à 991 px, tant que la liste est en cartes',
		'main/main/static/css/component.css::is( a.util-table-row[href]:not(.util-table-add), a.util-row[href], :where(.util-link-cover-wide) tr:has(a.util-link-cover[href]), tr.util-table-row-open:has(> .util-table-stack-action > a[href]) ):not(:has(:is(.asset-icon-chevron-right, .asset-icon-arrow-right, .asset-icon-arrow-left, .asset-icon-pencil, .asset-icon-pencil-fill, .asset-icon-plus-circle):not(:is(.btn, .badge) *)))' => 'le rang qui porte le chevron d\'un lien : à partir de 768 px, son tableau sépare ses bordures (le bloc qui suit util-table-row-open) ; en dessous, la même raison que tr:has(a.util-link-cover)',
		'main/analyze/static/css/report.css:@media (min-width: 992px) .report-item-table thead' => 'dette : le filet d\'en-tête de la liste des rapports disparaît dans Firefox (mesuré le 2026-12-01), à reprendre par le package en thead-sticky du socle',
		'production/map/static/css/zone.css:div.zone-printing .zone-table tbody' => 'la liste d\'assolement en PDF, que le Chrome du serveur imprime (PdfTemplate) et qu\'aucun Firefox ne peint',
		'production/map/static/css/zone.css:div.zone-printing .zone-table thead' => 'la liste d\'assolement en PDF, que le Chrome du serveur imprime (PdfTemplate) et qu\'aucun Firefox ne peint',
		'production/sequence/static/css/sequence.css:@media (min-width: 768px) main table.sequence-item thead' => 'dette : aucun tableau ne porte plus sequence-item, règle à retirer par le package',
		'production/toolbox/static/css/composition.css:@media (min-width: 992px) #toolbox-composition-grid > table > thead' => 'la grille sépare ses bordures (border-collapse: separate), que le bug n\'atteint pas',
	];

	/**
	 * Le nombre de feuilles lues, pour prouver que la lecture a eu lieu.
	 */
	private int $read = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			$this->read++;

			foreach(self::findPositioned((string)file_get_contents($path)) as [$selector, $line]) {
				$this->addFoundKey(self::RULE, $file, $selector, $line);
			}

		}

	}

	/**
	 * Les sélecteurs qui positionnent un rang ou une section de tableau, précédés du `@media` qui les enveloppe, avec la
	 * ligne de leur `position`.
	 *
	 * @return array<array{string, int}>
	 */
	public static function findPositioned(string $css): array {

		$found = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			foreach($rule['declarations'] as [$property, $value, $line]) {

				if(strtolower($property) !== 'position' or preg_match('/^(relative|sticky|absolute|fixed)$/i', trim($value)) === 0) {
					continue;
				}

				foreach($rule['selectors'] as $selector) {

					$selector = preg_replace('/\s+/', ' ', trim($selector));

					if(self::isRowOrSection(self::getLastCompound($selector))) {
						$found[] = [trim($rule['media'].' '.$selector), $line];
					}

				}

			}

		}

		return $found;

	}

	/**
	 * Vrai si le composé nomme un rang ou une section par son type. Un `:is()` ou un `:where()` de tête se lit élément
	 * par élément, et un pseudo-élément positionné ne positionne pas son rang.
	 */
	private static function isRowOrSection(string $compound): bool {

		if(str_contains($compound, '::')) {
			return FALSE;
		}

		if(preg_match('/^(tr|tbody|thead|tfoot)($|[.:\[#])/i', $compound) === 1) {
			return TRUE;
		}

		if(preg_match('/^:(?:is|where)\(/i', $compound) === 0) {
			return FALSE;
		}

		$open = strpos($compound, '(');
		$close = self::findClosing($compound, $open);

		foreach(\dev\CssLib::split(substr($compound, $open + 1, $close - $open - 1)) as $element) {
			if(self::isRowOrSection(self::getLastCompound($element))) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le dernier composé d'un sélecteur : ce qui suit le dernier combinateur (espace, `>`, `+`, `~`) hors des
	 * parenthèses et des crochets.
	 */
	private static function getLastCompound(string $selector): string {

		$depth = 0;
		$last = 0;
		$selector = trim($selector);

		foreach(str_split($selector) as $position => $character) {

			if($character === '(' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === ']') {
				$depth--;
			} else if($depth === 0 and in_array($character, [' ', '>', '+', '~'], TRUE)) {
				$last = $position + 1;
			}

		}

		return substr($selector, $last);

	}

	private static function findClosing(string $text, int $open): int {

		$depth = 0;

		for($position = $open; $position < strlen($text); $position++) {

			$depth += match($text[$position]) {
				'(' => 1,
				')' => -1,
				default => 0,
			};

			if($depth === 0) {
				return $position;
			}

		}

		return strlen($text);

	}

	public function testDetectors(): void {

		$css = <<<'CSS'
			/* Un commentaire
			   sur deux lignes. */
			.a tr {
				position: relative;
			}
			@media not all and (min-width: 768px) {
				.b > tbody > tr:has(> td > a.c),
				.d {
					position: relative;
				}
			}
			:is(table).e > tbody > :where(tr:has(a.f)) {
				position: sticky;
			}
			.g thead {
				position: static;
			}
			.h tr > td {
				position: sticky;
			}
			table.i > thead.j {
				top: 0;
				position: sticky;
			}
			.k tr.l::after {
				position: absolute;
			}
			:is(a.m, :where(.n) tr:has(a.o)):not(.p) {
				position: relative;
			}
			.q>TR.r {
				position: relative;
			}
			CSS;

		$this->assertEquals([
			['.a tr', 4],
			['@media not all and (min-width: 768px) .b > tbody > tr:has(> td > a.c)', 9],
			[':is(table).e > tbody > :where(tr:has(a.f))', 13],
			['table.i > thead.j', 23],
			[':is(a.m, :where(.n) tr:has(a.o)):not(.p)', 29],
			['.q>TR.r', 32],
		], self::findPositioned(str_replace("\t", '', $css)));

	}

	public function testPositionedRow(): void {

		$this->assertTrue($this->read >= 100, 'les feuilles ne se lisent plus ('.$this->read.' lues, plus de 300 le 2026-12-01) : aucun rang positionné ne paraîtrait');

		$this->assertDeclared(self::RULE, self::DECLARED, 'rang ou section de tableau positionné, dont Firefox peut effacer les filets sous le fond des cellules (le code fait foi : poser le filet en image de fond, séparer les bordures du tableau comme le bloc de util-table-row-open dans component.css, ou déclarer pourquoi le tableau n\'a pas de filet à garder)');

	}

}
?>
