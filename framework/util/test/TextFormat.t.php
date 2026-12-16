<?php
namespace util;

class TextFormatTest extends \Test {

	/**
	 * Un montant dont la partie coupée vaut exactement la moitié s'arrondit loin de zéro, comme round() et
	 * l'arrondi fiscal à l'euro. Les cas tombent tous sur un milieu, là où l'arrondi au pair rendrait autre chose.
	 */
	public function testMoneyRoundsHalfUp() {

		$this->assertEquals("1\u{A0}241\u{A0}€", TextUi::money(1240.5, precision: 0), 'à l\'euro, 1 240,50 € donne 1 241 €');
		$this->assertEquals("-1\u{A0}241\u{A0}€", TextUi::money(-1240.5, precision: 0), 'à l\'euro, un négatif s\'éloigne de zéro');
		$this->assertEquals("0,13\u{A0}€", TextUi::money(0.125, precision: 2), 'au centime, 0,125 donne 0,13 et non 0,12');
		$this->assertEquals("-0,13\u{A0}€", TextUi::money(-0.125, precision: 2), 'au centime, -0,125 donne -0,13');

	}

	/**
	 * Un pourcentage s'écrit avec le séparateur décimal de la langue, la plus petite valeur affichable comprise,
	 * sans décimale quand la valeur arrondie est entière, et ses milliers séparés comme ceux d'un montant.
	 */
	public function testPcWritesTheLanguageSeparator() {

		$this->assertEquals('<span style="white-space: nowrap">12,3 %</span>', TextUi::pc(12.34, 1), 'une décimale, à la virgule');
		$this->assertEquals('<span style="white-space: nowrap">50 %</span>', TextUi::pc(50.0, 1), 'une valeur entière ne prend pas de décimale');
		$this->assertEquals('<span style="white-space: nowrap">50,00 %</span>', TextUi::pc(50.0, 2, fixed: TRUE), 'des décimales fixes gardent leurs zéros');
		$this->assertEquals('<span style="white-space: nowrap">0,0 %</span>', TextUi::pc(0, 1, fixed: TRUE), 'un zéro exact à décimales fixes');
		$this->assertEquals('<span style="white-space: nowrap">&lt; 0,1 %</span>', TextUi::pc(0.04, 1, fixed: TRUE), 'la borne à décimales fixes');
		$this->assertEquals('<span style="white-space: nowrap">&lt; 0,1 %</span>', TextUi::pc(0.04, 1), 'la borne d\'une part qui s\'arrondit à zéro, à la virgule');
		$this->assertEquals('<span style="white-space: nowrap">&lt; 1 %</span>', TextUi::pc(0.2), 'la borne à la précision 0');
		$this->assertEquals('<span style="white-space: nowrap">0 %</span>', TextUi::pc(0), 'un zéro exact ne prend pas la borne');
		$this->assertEquals('<span style="white-space: nowrap">0 %</span>', TextUi::pc(0.0, 1), 'un zéro exact ne prend pas la borne, à la virgule');
		$this->assertEquals('<span style="white-space: nowrap">38 %</span>', TextUi::pc(37.6), 'à la précision 0, l\'arrondi au plus proche');
		$this->assertEquals("<span style=\"white-space: nowrap\">1\u{A0}500 %</span>", TextUi::pc(1500), 'les milliers se séparent comme dans un montant');

	}

	/**
	 * Un nombre, un montant et un pourcentage séparent leurs milliers par l'espace insécable U+00A0, que la police du
	 * produit dessine assez large pour qu'elle se voie derrière un « 1 ». L'anglais garde sa virgule.
	 */
	public function testThousandsTakeTheNoBreakSpace() {

		$this->assertEquals("1\u{A0}411", TextUi::number(1411), 'un compte');
		$this->assertEquals("1\u{A0}234\u{A0}567,50", TextUi::number(1234567.5), 'deux groupes et des décimales');
		$this->assertEquals("1\u{A0}234\u{A0}567,50\u{A0}€", TextUi::money(1234567.5), 'un montant, son symbole compris');
		$this->assertEquals('999', TextUi::number(999), 'sous mille, aucun séparateur');

		$langSaved = \L::getLang();

		try {

			\L::setLang('en_US');

			$this->assertEquals('1,411', TextUi::number(1411), 'l\'anglais garde sa virgule');
			$this->assertEquals('€1,234.50', TextUi::money(1234.5), 'dans un montant aussi');

		} finally {
			\L::setLang($langSaved);
		}

	}

	/**
	 * Un nombre, un montant ou un pourcentage que l'arrondi aux décimales affichées ramène à zéro s'écrit sans signe,
	 * -0.0 compris : « -0,00 » se lirait comme une dette sur une facture. Le serveur écrit ainsi ce que formatNumber() et
	 * money() écrivent au navigateur. Un pourcentage garde sa borne « < 0,01 % ».
	 */
	public function testZeroHasNoSign() {

		$values = [-0.0, -0.004, -0.005, 0.004, -0.01];

		$numbers = [
			'NULL' => ['0', '-0,004', '-0,005', '0,004', '-0,01'],
			0 => ['0', '0', '0', '0', '0'],
			1 => ['0,0', '0,0', '0,0', '0,0', '0,0'],
			2 => ['0,00', '0,00', '-0,01', '0,00', '-0,01'],
		];

		foreach($numbers as $precision => $expected) {
			foreach($values as $position => $value) {
				$this->assertEquals($expected[$position], TextUi::number($value, $precision === 'NULL' ? NULL : $precision), 'number('.$value.', '.$precision.')');
			}
		}

		$this->assertEquals('0', TextUi::number(-0.0001, NULL), 'sans précision, au-delà des trois décimales d\'ICU');
		$this->assertEquals('0', TextUi::number(-0.0005, NULL), 'sans précision, la demi-unité qu\'ICU arrondit au pair');
		$this->assertEquals('-0,002', TextUi::number(-0.0015, NULL), 'sans précision, la demi-unité qu\'ICU arrondit au pair loin de zéro');
		$this->assertEquals('0,00', TextUi::number(-0.004), 'la précision automatique d\'un décimal, deux décimales');

		$moneys = [
			'NULL' => ['0,00', '-0,004', '-0,005', '0,004', '-0,01'],
			0 => ['0', '0', '0', '0', '0'],
			2 => ['0,00', '0,00', '-0,01', '0,00', '-0,01'],
		];

		foreach($moneys as $precision => $expected) {
			foreach($values as $position => $value) {
				$this->assertEquals($expected[$position]."\u{A0}€", TextUi::money($value, precision: $precision === 'NULL' ? NULL : $precision), 'money('.$value.', '.$precision.')');
			}
		}

		$pcs = [
			0 => ['0', '&lt; 1', '&lt; 1', '&lt; 1', '&lt; 1'],
			1 => ['0', '&lt; 0,1', '&lt; 0,1', '&lt; 0,1', '&lt; 0,1'],
			2 => ['0', '&lt; 0,01', '-0,01', '&lt; 0,01', '-0,01'],
		];

		foreach($pcs as $precision => $expected) {
			foreach($values as $position => $value) {
				$this->assertEquals('<span style="white-space: nowrap">'.$expected[$position].' %</span>', TextUi::pc($value, $precision), 'pc('.$value.', '.$precision.')');
			}
		}

		$this->assertEquals('<span style="white-space: nowrap">0,00 %</span>', TextUi::pc(-0.0, 2, fixed: TRUE), 'un zéro négatif à décimales fixes');

	}

	/**
	 * Un texte saisi s'échappe avant que ses retours à la ligne deviennent des <br />, sans quoi ceux-ci seraient
	 * échappés avec lui, ou le balisage saisi passerait tel quel.
	 */
	public function testMultilineEscapesThenBreaks() {

		$this->assertEquals("&lt;b&gt;Livrer&lt;/b&gt;<br />\nSonner", TextUi::multiline("<b>Livrer</b>\nSonner"));

	}

	/**
	 * Une coupure permise après chaque barre oblique, posée sur le texte déjà échappé : le balisage saisi ne
	 * passe pas, une esperluette ne devient pas une entité cassée, et les retours à la ligne restent ceux de
	 * multiline(), sans `<wbr>` dans leur `<br />`.
	 */
	public function testBreakableEscapesThenBreaks() {

		$this->assertEquals('Beaulieu/<wbr>Journiac/<wbr>Lanobre', TextUi::breakable('Beaulieu/Journiac/Lanobre'), 'une coupure après chaque barre oblique');
		$this->assertEquals('&lt;b&gt;Tauves&lt;/<wbr>b&gt; &amp; Bagnols', TextUi::breakable('<b>Tauves</b> & Bagnols'), 'le texte est échappé avant la coupure');
		$this->assertEquals("Beaulieu/<wbr><br />\nLanobre", TextUi::breakable("Beaulieu/\nLanobre"), 'le retour à la ligne garde son <br /> intact');
		$this->assertEquals('', TextUi::breakable(NULL), 'NULL rend une chaîne vide, comme multiline()');

	}

	public function testNonBreaking() {

		$this->assertEquals("12,5\u{A0}kg\u{A0}en\u{A0}vrac", TextUi::nonBreaking('12,5 kg en vrac'));

	}

	/**
	 * Les attributs du bouton de copie sont échappés : un sélecteur ou un message qui porte un guillemet ne sort
	 * pas de son attribut, et doCopy() lit ce qu'on lui a donné.
	 */
	public function testCopyEscapesItsAttributes() {

		$h = TextUi::copy('[data-id="12"]', 'Copié "ici"', 'Copier', 'btn btn-xs btn-outline-primary', icon: FALSE);

		$this->assertEquals('<a data-copy-selector="[data-id=&quot;12&quot;]" data-message="Copié &quot;ici&quot;" class="btn btn-xs btn-outline-primary">Copier</a>', $h);

	}

	/**
	 * Le bouton de copie se rend aussi en span ou en pre, avec ses attributs échappés, et refuse une autre
	 * balise : doCopy() ne se pose que sur un élément qu'on clique.
	 */
	public function testCopyTakesItsTagAndAttributes() {

		$h = TextUi::copy('#code', 'Copié', 'AB', 'code', FALSE, 'pre', ['id' => 'code"1', 'class' => 'wide']);

		$this->assertEquals('<pre data-copy-selector="#code" data-message="Copié" class="code wide" id="code&quot;1">AB</pre>', $h);

		try {
			TextUi::copy('#code', 'Copié', 'AB', tag: 'script');
			$this->assertFail('une balise inconnue est acceptée');
		} catch(\Exception $e) {
			$this->assertException($e, 'Unknown tag script');
		}

	}

}
?>
