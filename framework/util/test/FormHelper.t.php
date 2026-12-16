<?php
namespace util;

class FormHelperTest extends \Test {

	/**
	 * Le champ de fichier reste caché dans son bouton, même quand l'appelant lui passe une classe : un champ
	 * visible doublerait le bouton.
	 */
	public function testFileButtonKeepsTheFieldHidden() {

		$h = new FormUi()->fileButton('file', 'Joindre', ['class' => 'charter-file', 'accept' => 'application/pdf']);

		$this->assertEquals(1, preg_match('/<input[^>]*type="file"[^>]*>/', $h, $match), 'le bouton ne porte pas de champ de fichier');
		$this->assertEquals(1, preg_match('/class="[^"]*\bhide\b[^"]*"/', $match[0]), 'le champ de fichier n\'est plus caché');
		$this->assertEquals(1, preg_match('/class="[^"]*\bcharter-file\b[^"]*"/', $match[0]), 'la classe passée par l\'appelant est perdue');

	}

	/**
	 * L'adresse de la croix qui vide la recherche est échappée : elle porte souvent plusieurs paramètres.
	 */
	public function testSearchSubmitEscapesTheResetUrl() {

		$h = new FormUi()->searchSubmit('/liste?a=1&b=2', TRUE);

		$this->assertTrue(str_contains($h, 'href="/liste?a=1&amp;b=2"'), 'l\'adresse de la croix n\'est pas échappée');

	}

	/**
	 * Le bouton de fichier pose ses attributs échappés sur le label, et sa classe rejoint btn : un second
	 * attribut class serait ignoré.
	 */
	public function testFileButtonCarriesItsLabelAttributes() {

		$h = new FormUi()->fileButton('file', 'Joindre', [], 'btn-secondary', ['class' => 'deposit', 'data-url' => '/a?x=1&y="2"']);

		$this->assertEquals(1, preg_match('/^<label [^>]*>/', $h, $match), 'le bouton n\'est pas un label');
		$this->assertEquals(1, preg_match_all('/\bclass="/', $match[0]), 'le label porte plusieurs attributs class');
		$this->assertTrue(str_contains($match[0], 'class="btn btn-secondary deposit"'), 'la classe du label est perdue');
		$this->assertTrue(str_contains($match[0], 'data-url="/a?x=1&amp;y=&quot;2&quot;"'), 'l\'attribut du label n\'est pas échappé');

	}

	/**
	 * La rangée pose ce qui précède le bouton et ce qui suit le total, et une croix qui nomme la valeur
	 * retenue devient un bouton à contour.
	 */
	public function testSearchSubmitPlacesItsParts() {

		$h = new FormUi()->searchSubmit('/liste', TRUE, 1234, before: '<i>avant</i>', resetLabel: 'a@example.org', after: '<i>après</i>');

		$this->assertEquals(1, preg_match('/^<div class="util-search-submit"><i>avant<\/i><[^>]+>.*<a href="\/liste" class="btn btn-outline-primary">a@example\.org <svg.*<span class="util-counter util-counter-solid">'.preg_quote(TextUi::number(1234), '/').'<\/span><i>après<\/i><\/div>$/s', $h), 'la rangée ne pose pas ses parties dans l\'ordre, ou son total n\'est pas le nombre rendu');

	}

	/**
	 * La raison porte sa classe et son id échappé, et la note se pose sous le libellé, avant la raison.
	 */
	public function testRadioOptionCarriesItsReasonAttributes() {

		$this->assertEquals('<div class="field-radio-group-label">A</div><div class="util-annotation">Note</div><div class="field-radio-group-reason color-warning" id="r&quot;1">B</div>', FormUi::radioOption('A', 'B', 'color-warning', 'r"1', 'Note'));
		$this->assertEquals('<div class="field-radio-group-label">A</div><div class="field-radio-group-reason">B</div>', FormUi::radioOption('A', 'B'));

	}

}
?>
