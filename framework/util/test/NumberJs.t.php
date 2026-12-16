<?php
namespace util;

/**
 * `visibleThousands()` (`framework/util/static/js/number.js`) écrit dans le navigateur les milliers comme
 * `TextUi::number()`, `money()` et `pc()` côté serveur : l'espace insécable U+00A0, à la place de l'espace fine
 * insécable U+202F que le français d'Intl y met. Une langue qui sépare ses milliers par un autre signe garde son texte.
 */
class NumberJsTest extends \Test {

	public function testThousandsTakeTheNoBreakSpace(): void {

		$read = $this->evalNode('
			const source = require("fs").readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/number.js').', "utf8");
			const visibleThousands = new Function(source + "; return visibleThousands;")();

			process.stdout.write(JSON.stringify({
				intl: new Intl.NumberFormat("fr-FR").format(1411),
				number: visibleThousands(new Intl.NumberFormat("fr-FR").format(1411)),
				decimals: visibleThousands((1234567.5).toLocaleString("fr-FR", {minimumFractionDigits: 2})),
				money: visibleThousands(new Intl.NumberFormat("fr-FR", {style: "currency", currency: "EUR"}).format(-1234.5)),
				small: visibleThousands(new Intl.NumberFormat("fr-FR").format(999)),
				english: visibleThousands(new Intl.NumberFormat("en-US").format(1411)),
				englishMoney: visibleThousands(new Intl.NumberFormat("en-US", {style: "currency", currency: "EUR"}).format(1234.5))
			}));
		');

		$this->assertEquals("1\u{202F}411", $read['intl'], 'le français d\'Intl met l\'espace fine insécable entre les milliers, ce que le helper corrige');
		$this->assertEquals("1\u{A0}411", $read['number'], 'un compte, comme TextUi::number()');
		$this->assertEquals("1\u{A0}234\u{A0}567,50", $read['decimals'], 'deux groupes et des décimales');
		$this->assertEquals("-1\u{A0}234,50\u{A0}€", $read['money'], 'un montant négatif, l\'espace devant le symbole inchangée');
		$this->assertEquals('999', $read['small'], 'sous mille, aucun séparateur');
		$this->assertEquals('1,411', $read['english'], 'l\'anglais garde sa virgule');
		$this->assertEquals('€1,234.50', $read['englishMoney'], 'dans un montant aussi');

	}

	/**
	 * `formatNumber()` et `money()` de lime.js écrivent un nombre comme `TextUi::money()` : les milliers groupés par
	 * U+00A0, l'arrondi au plus loin de zéro, et un nombre nul une fois arrondi sans signe. Avant Intl, le signe d'un
	 * nombre entre -0,01 et -0,09 passait dans ses décimales : « -0,-9 ».
	 */
	public function testFormatNumberLikeTheServer(): void {

		$lime = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/lime.js');
		$functions = '';

		foreach(['formatNumber', 'money'] as $name) {

			if($this->assertTrue(preg_match('/\nfunction '.$name.'\(.*?\n}\n/s', $lime, $match) === 1, 'lime.js déclare '.$name.'()') === FALSE) {
				return;
			}

			$functions .= $match[0];

		}

		$cases = [
			[-0.01, 2, '-0,01'],
			[-0.01, 0, '0'],
			[-0.09, 2, '-0,09'],
			[-0.09, 0, '0'],
			[-0.004, 2, '0,00'],
			[-1.5, 2, '-1,50'],
			[-1.5, 0, '-2'],
			[-1234.5, 2, "-1\u{A0}234,50"],
			[-1234.5, 0, "-1\u{A0}235"],
			[0, 2, '0,00'],
			[0, 0, '0'],
			[1234.5, 2, "1\u{A0}234,50"],
			[1234.5, 0, "1\u{A0}235"],
			[1234567.891, 2, "1\u{A0}234\u{A0}567,89"],
		];

		$read = $this->evalNode('
			const source = require("fs").readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/number.js').', "utf8");
			const {formatNumber, money} = new Function(source + '.json_encode($functions).' + "; return {formatNumber, money};")();
			const cases = '.json_encode($cases).';

			process.stdout.write(JSON.stringify({
				numbers: cases.map(([value, precision]) => formatNumber(value, precision)),
				money: cases.map(([value, precision]) => money(value, precision))
			}));
		');

		if($read === NULL) {
			return;
		}

		foreach($cases as $position => [$value, $precision, $expected]) {
			$this->assertEquals($expected, $read['numbers'][$position], 'formatNumber('.$value.', '.$precision.')');
			$this->assertEquals($expected."\u{A0}€", $read['money'][$position], 'money('.$value.', '.$precision.')');
		}

	}

}
?>
