<?php
namespace design;

/**
 * La carte de component.css (`design/socle`) range chaque règle dans la famille de son conteneur, et compte en blocs
 * les suites de règles qu'aucune autre famille n'interrompt. Chaque cas écrit sa propre feuille : celle du dépôt
 * change plusieurs fois par jour.
 *
 * Lancement : dev/test package=design file=Socle
 */
class SocleTest extends \Test {

	public function testContainerKeepsBlock(): void {

		$families = self::getFamilies('.a { color: red; } .a .b { color: red; } .a-x { color: red; } .a .btn { color: red; } .c { color: red; }');

		$this->assertEquals(['a', 'c'], array_keys($families), 'une règle posée dans .a appartient à a, quel que soit son sujet');
		$this->assertEquals([4], array_map(count(...), $families['a']), 'a en un bloc de 4 règles');
		$this->assertEquals([1], array_map(count(...), $families['c']), 'c en un bloc');

	}

	public function testInterruptedFamily(): void {

		$families = self::getFamilies('.c { color: red; } .a { color: red; } .c .d { color: red; }');

		$this->assertEquals([1, 1], array_map(count(...), $families['c']), 'c coupé en deux blocs par a');

	}

	public function testFamily(): void {

		$this->assertEquals('b', SocleLib::getFamily(['.b .a']), 'le conteneur, pas le sujet');
		$this->assertEquals('util-tile', SocleLib::getFamily(['.is-open.util-tile .btn']), 'une classe d\'état ne fait pas de famille');
		$this->assertEquals('is', SocleLib::getFamily(['.is-open']), 'sauf quand elle est seule');
		$this->assertEquals('util-annotation', SocleLib::getFamily([':where(.util-annotation) button']), 'la classe d\'un :where()');
		$this->assertEquals('util-list', SocleLib::getFamily(['body[data-template~="x"] .util-list-cards']), 'un ~= d\'attribut n\'est pas un combinateur');
		$this->assertEquals('util-list', SocleLib::getFamily([':where(.util-list) > :not(.util-table-x) td']), 'la classe d\'un :not() nomme ce que la règle exclut');
		$this->assertEquals('util-list', SocleLib::getFamily([':not(.util-table-x) > :where(.util-list) td']), 'un :not() en tête ne prend pas la famille au :where() qui le suit');
		$this->assertEquals(SocleLib::ELEMENT, SocleLib::getFamily(['table:not(.util-table-x) > tr td']), 'une règle dont seul un :not() porte une classe n\'a pas de conteneur');
		$this->assertEquals(SocleLib::ELEMENT, SocleLib::getFamily(['table > tr']), 'une règle sans classe');

	}

	public function testSingularAndPlural(): void {

		$families = self::getFamilies('.util-tiles { display: grid; } .util-tile { color: red; } .util-actions { color: red; }');

		$this->assertEquals(['util-tile', 'util-actions'], array_keys($families), 'util-tiles rejoint util-tile ; util-actions, sans singulier, reste seule');
		$this->assertEquals(['tabs', 'tab'], array_keys(self::getFamilies('.tabs { display: flex; } .tab { color: red; }')), 'hors util-*, le singulier et le pluriel restent deux familles');
		$this->assertEquals([2], array_map(count(...), $families['util-tile']), 'la grille et sa tuile en un bloc');

	}

	public function testNestedMedia(): void {

		$rules = SocleLib::getRules(".a {\n\tcolor: red;\n\t@media (min-width: 576px) {\n\t\tcolor: blue;\n\t}\n}\n.a .b {\n\tcolor: red;\n}");
		$families = SocleLib::getFamilies($rules);

		$this->assertEquals([3], array_map(count(...), $families['a']), 'un @media imbriqué reste dans le bloc de sa règle');
		$this->assertEquals([2, 4, 8], array_column($rules, 'line'), 'chaque règle à la ligne de sa première déclaration');

	}

	public function testFragmentPairs(): void {

		$rules = SocleLib::getRules('.a { margin: 0; } .a .x { margin: 0; } .b { margin-top: 1px; } .c { color: red; } .b .d { margin: 0; } .a { margin: 1px; }');
		$families = SocleLib::getFamilies($rules);
		$fragments = SocleLib::getFragments($rules, $families['a']);

		$this->assertEquals(1, count($fragments), 'le bloc de deux règles est le principal');

		$this->assertEquals(
			[['.a', '.b']],
			array_map(fn(array $pair) => [$pair[1], $pair[3]], $fragments[0]['pairs']),
			'seule .b est franchie à même spécificité sur une propriété de même racine'
		);

	}

	public function testSpecificity(): void {

		$this->assertEquals([0, 0, 1], SocleLib::getSpecificity(':where(.x) a'), ':where() pèse zéro');
		$this->assertEquals([1, 1, 0], SocleLib::getSpecificity('.a:not(.b, #c)'), ':not() pèse son argument le plus lourd');
		$this->assertEquals([0, 1, 2], SocleLib::getSpecificity('a.b::before'), 'un pseudo-élément pèse un élément');
		$this->assertEquals([0, 2, 1], SocleLib::getSpecificity('tr:nth-child(2n) .x'), 'une pseudo-classe pèse une classe');
		$this->assertEquals([0, 2, 1], SocleLib::getSpecificity('li:nth-child(2n of .x)'), ':nth-child() pèse aussi ce qui suit of');

	}

	private static function getFamilies(string $css): array {
		return SocleLib::getFamilies(SocleLib::getRules($css));
	}

}
?>
