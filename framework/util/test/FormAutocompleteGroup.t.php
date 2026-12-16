<?php
namespace util;

/**
 * La croix qui vide une autocomplétion (`a.autocomplete-empty`) se pose dans l'input-group de son champ, prepend ou non :
 * `form.css` ne la dessine qu'au bout d'un groupe, et hors de lui elle passe sous le champ. Le contrat est le balisage
 * que lit la feuille, que l'œil ne distingue pas d'un groupe posé deux fois.
 */
class FormAutocompleteGroupTest extends \Test {

	public function testWithoutPrepend() {

		$html = $this->getField(NULL);

		$this->assertEquals(1, substr_count($html, '<div class="input-group'), 'sans prepend, le champ n\'a pas son input-group');
		$this->assertTrue((bool)preg_match('/^<div class="input-group[^>]*><input [^>]*data-autocomplete-items[^>]*><a class="autocomplete-empty"[^>]*>.*?<\/a><\/div><div class="autocomplete-items /s', $html), 'sans prepend, le champ et sa croix ne sont pas seuls dans le groupe, la liste après lui');

	}

	public function testWithPrepend() {

		$html = $this->getField('#');

		$this->assertEquals(1, substr_count($html, '<div class="input-group'), 'avec un prepend, le groupe se pose deux fois ou pas du tout');
		$this->assertTrue((bool)preg_match('/^<div class="input-group[^>]*><span class="input-group-addon"[^>]*>#<\/span><input [^>]*><a class="autocomplete-empty"/s', $html), 'avec un prepend, l\'addon, le champ et la croix ne se suivent pas dans le groupe');

	}

	public function testTextUnchanged() {

		$html = new FormUi()->dynamicField(new \plant\Plant(), 'name', function(\PropertyDescriber $d) {
			$d->prepend = NULL;
		});

		$this->assertTrue(str_contains($html, '<input '), 'le nom d\'une espèce ne rend plus un champ texte');
		$this->assertFalse(str_contains($html, 'input-group'), 'un champ texte sans prepend prend un input-group');

	}

	private function getField(?string $prepend): string {

		return new FormUi()->dynamicField(new \plant\Plant(), 'name', function(\PropertyDescriber $d) use ($prepend) {
			$d->field = 'autocomplete';
			$d->prepend = $prepend;
			$d->autocompleteUrl = '/plant/plant:query';
			$d->autocompleteBody = ['structure' => 7];
			$d->autocompleteResults = fn($e) => ['value' => 1, 'itemText' => 'Carotte', 'itemHtml' => 'Carotte'];
			$d->attributes = ['id' => 'plant-name'];
		});

	}

}
?>
