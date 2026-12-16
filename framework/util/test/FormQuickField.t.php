<?php
namespace util;

class ProbeQuickField extends \user\User {
}

class ProbeQuickFieldUi {

	public static function p(string $property): \PropertyDescriber {

		return \user\User::model()->describer($property, [
			'firstName' => s("Prénom"),
		]);

	}

}

/**
 * Le champ d'une modification rapide que l'application rend elle-même (`UtilSetting::setQuickFieldResolver()`) : sans
 * closure, ou quand elle rend NULL, `FormUi::quick()` rend son propre formulaire, sans rien changer ; quand elle rend un
 * champ, il le rend tel quel, et la closure reçoit de quoi poster ce que son formulaire poste.
 */
class FormQuickFieldTest extends \Test {

	public function tearDown() {

		UtilSetting::setQuickFieldResolver(NULL);
		unset($_POST['list'], $_POST['season']);

		parent::tearDown();

	}

	public function testWithoutResolverTheFormStaysTheSame() {

		UtilSetting::setQuickFieldResolver(NULL);
		$without = new FormUi()->quick($this->getElement(), 'firstName');

		UtilSetting::setQuickFieldResolver(fn() => NULL);
		$withNull = new FormUi()->quick($this->getElement(), 'firstName');

		$this->assertEquals($this->getStable($without), $this->getStable($withNull), 'une closure qui rend NULL laisse le formulaire à l\'octet');

	}

	public function testAResolverFieldIsRenderedAsIs() {

		$received = NULL;

		UtilSetting::setQuickFieldResolver(function(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden) use(&$received) {
			$received = [$e, $property, $d, $url, $hidden];
			return '<div data-quick-own>'.encode($e['firstName']).'</div>';
		});

		$eProbe = $this->getElement();

		$this->assertEquals('<div data-quick-own>Anatole</div>', new FormUi()->quick($eProbe, 'firstName'));

		[$eReceived, $property, $d, $url, $hidden] = $received;

		$this->assertTrue($eReceived->is($eProbe), 'la closure reçoit l\'élément');
		$this->assertEquals('firstName', $property);
		$this->assertEquals('Prénom', $d->label, 'la closure reçoit le describer de la propriété');
		$this->assertEquals('/@module/util/ProbeQuickField/doQuick', $url);
		$this->assertEquals(['id' => 1, 'property' => 'firstName'], $hidden);

	}

	public function testAResolverReturningNullKeepsTheForm() {

		$calls = 0;

		UtilSetting::setQuickFieldResolver(function() use(&$calls) {
			$calls++;
			return NULL;
		});

		$withNull = new FormUi()->quick($this->getElement(), 'firstName');

		UtilSetting::setQuickFieldResolver(NULL);

		$this->assertEquals(1, $calls, 'la closure est demandée une fois');
		$this->assertEquals($this->getStable(new FormUi()->quick($this->getElement(), 'firstName')), $this->getStable($withNull));

	}

	/**
	 * Ce que poste le formulaire de `FormUi::quick()` (son action, puis ses champs cachés dans l'ordre, argument de
	 * `post-list` compris) est ce que la closure reçoit, pour que son rendu poste à `doQuick` la même chose.
	 */
	public function testTheResolverReceivesWhatTheFormPosts() {

		$_POST['list'] = 'season';
		$_POST['season'] = '2027';

		$received = NULL;

		UtilSetting::setQuickFieldResolver(function(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden) use(&$received) {
			$received = [$url, $hidden];
			return NULL;
		});

		$html = new FormUi()->quick($this->getElement(), 'firstName');

		preg_match('/data-ajax-form="([^"]+)"/', $html, $action);
		preg_match_all('/<input [^>]*type="hidden"[^>]*>/', $html, $inputs);

		$posted = [];

		foreach($inputs[0] as $input) {
			preg_match('/ name="([^"]+)"/', $input, $name);
			preg_match('/ value="([^"]*)"/', $input, $value);
			$posted[] = [$name[1], $value[1]];
		}

		[$url, $hidden] = $received;

		$this->assertEquals($action[1], $url, 'la même action');
		$this->assertEquals([['id', '1'], ['property', 'firstName'], ['season', '2027']], $posted, 'les champs cachés du formulaire');
		$this->assertEquals($posted, array_map(fn($name) => [$name, (string)$hidden[$name]], array_keys($hidden)), 'la même liste, dans le même ordre');

	}

	/**
	 * Le rendu sans les identifiants que `FormUi` tire de `uniqid()`, différents d'un rendu à l'autre
	 */
	private function getStable(string $html): string {
		return preg_replace('/ id="field-[0-9a-f]+"/', '', $html);
	}

	private function getElement(): ProbeQuickField {

		return new ProbeQuickField([
			'id' => 1,
			'firstName' => 'Anatole',
		]);

	}

}
?>
