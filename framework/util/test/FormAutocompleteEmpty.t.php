<?php
namespace util;

/**
 * Le message d'une autocomplétion sans résultat (`data-autocomplete-empty`) : celui du cadriciel par défaut, celui
 * de l'appelant quand il en pose un par `$d->attributes`.
 */
class FormAutocompleteEmptyTest extends \Test {

	public function testDefault() {

		$this->assertTrue(str_contains($this->getField([]), ' data-autocomplete-empty="'.encode(s("Aucun résultat !")).'"'), 'le message du cadriciel');

	}

	public function testCustom() {

		$html = $this->getField(['data-autocomplete-empty' => 'Aucun légume ne correspond à {value}']);

		$this->assertTrue(str_contains($html, ' data-autocomplete-empty="Aucun légume ne correspond à {value}"'), 'le message de l\'appelant');
		$this->assertFalse(str_contains($html, encode(s("Aucun résultat !"))), 'et pas celui du cadriciel');

	}

	private function getField(array $attributes): string {

		return new FormUi()->dynamicField(new \plant\Plant(), 'name', function(\PropertyDescriber $d) use ($attributes) {
			$d->field = 'autocomplete';
			$d->autocompleteUrl = '/plant/plant:query';
			$d->autocompleteBody = ['structure' => 7];
			$d->autocompleteResults = fn($e) => ['value' => 1, 'itemText' => 'Carotte', 'itemHtml' => 'Carotte'];
			$d->attributes = ['id' => 'plant-name'] + $attributes;
		});

	}

}
