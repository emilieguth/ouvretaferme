<?php
namespace util;

class ProbeQuickRefusal extends \user\User {
}

class ProbeQuickRefusalUi {

	public static function p(string $property): \PropertyDescriber {

		return \user\User::model()->describer($property, [
			'firstName' => s("Prénom"),
		]);

	}

}

/**
 * Une modification rapide refusée et ce qu'elle poste. Le refus d'une propriété (`<propriété>.<étape>`) se pose sous son
 * champ, ce qui demande un `data-wrapper` au nom de la propriété dans le formulaire de `FormUi::quick()` : sans lui,
 * `Lime.Alert` le rend dans le bandeau de la page. Un argument posé pour un seul geste par
 * `Element::setQuickAttribute()`, liste commune à tous les éléments, se retire par NULL et ne part plus avec les
 * modifications rapides rendues après lui.
 */
class FormQuickRefusalTest extends \Test {

	public function tearDown() {

		UtilSetting::setQuickFieldResolver(NULL);
		\Element::setQuickAttribute('season', NULL);
		\Element::setQuickAttribute('origin', NULL);

		parent::tearDown();

	}

	public function testTheFieldCarriesItsWrapper() {

		UtilSetting::setQuickFieldResolver(NULL);

		$html = new FormUi()->quick($this->getElement(), 'firstName');

		$this->assertTrue(preg_match('/<div data-wrapper="firstName">.*name="firstName"/s', $html) === 1, 'le champ vit dans le data-wrapper de sa propriété');

	}

	public function testANullAttributeLeavesTheList() {

		$eProbe = $this->getElement();

		\Element::setQuickAttribute('season', 2027);
		\Element::setQuickAttribute('origin', 'synthesis');

		$this->assertTrue(str_contains($eProbe->getQuickAttributes('firstName'), 'post-list="season,origin"'), 'les deux arguments posés');

		\Element::setQuickAttribute('origin', NULL);

		$attributes = $eProbe->getQuickAttributes('firstName');

		$this->assertTrue(str_contains($attributes, 'post-list="season"'), 'l\'argument retiré quitte post-list');
		$this->assertFalse(str_contains($attributes, 'post-origin'), 'et ne se poste plus');

		\Element::setQuickAttribute('season', NULL);

		$this->assertFalse(str_contains($eProbe->getQuickAttributes('firstName'), 'post-list'), 'sans argument, aucune liste');

	}

	private function getElement(): ProbeQuickRefusal {

		return new ProbeQuickRefusal([
			'id' => 1,
			'firstName' => 'Anatole',
		]);

	}

}
?>
