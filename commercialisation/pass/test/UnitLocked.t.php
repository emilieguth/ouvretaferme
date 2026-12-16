<?php
namespace pass;

/**
 * Un abonnement fige la quantité de chaque produit, pas son unité : l'unité d'un produit ne change pas tant qu'un
 * abonnement qui le contient a des livraisons à faire (`product\Product::properties()`, étape `unit.pass`), ni par
 * l'API, ni par la modification rapide de l'onglet Variantes. Le reste du produit se modifie, un produit neuf prend
 * son unité, et l'abonnement terminé rend l'unité libre.
 *
 * L'offre : 30 € pour six livraisons à la demande, faites le jour du geste, d'une courgette au kilo et de deux salades.
 *
 * Lancement : dev/test package=pass file=UnitLocked
 */
class UnitLockedTest extends PassFixtureTest {

	public function testApiRefused(): void {

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$eProduct = $this->getProduct();

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['unit'], 'unit' => $this->getUnitBunch()['id']], get: ['id' => $eProduct['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['Product::unit.pass'], array_column($response['body'], 'code'));
		$this->assertTrue($this->getUnitStored($eProduct)->is($this->getUnitKg()), 'l\'unité en base n\'a pas changé');

	}

	public function testQuickRefused(): void {

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$eProduct = $this->getProduct();

		$action = $this->runQuick($eProduct, 'unit', (string)$this->getUnitBunch()['id']);

		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue($action->getFailWatch()->has('Product::unit.pass'), json_encode($action->getFailWatch()->get()));
		$this->assertTrue($this->getUnitStored($eProduct)->is($this->getUnitKg()), 'l\'unité en base n\'a pas changé');

	}

	/**
	 * Le formulaire renvoie l'unité avec le reste : la même unité passe, et le nom change.
	 */
	public function testOtherPropertiesAccepted(): void {

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$eProduct = $this->getProduct();

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['name', 'unit'], 'name' => 'Courgette renommée', 'unit' => $this->getUnitKg()['id']], get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals('Courgette renommée', $response['body']['name'] ?? NULL);

	}

	/**
	 * Le contrôle ne lit que les abonnements qui contiennent le produit : un produit hors de tout contenu change
	 * d'unité, même quand la structure a des abonnements en cours.
	 */
	public function testProductOutsideAccepted(): void {

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$eProductOutside = $this->createProduct('Poireau hors abonnement');

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['unit'], 'unit' => $this->getUnitBunch()['id']], get: ['id' => $eProductOutside['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertTrue($this->getUnitStored($eProductOutside)->is($this->getUnitBunch()));

	}

	/**
	 * Un produit neuf ne se construit pas toujours sous `for: 'create'` (`amap\ContractProductLib::createFromNewProduct()`,
	 * PropertyList par défaut) : sans id, il n'est dans aucun abonnement et prend son unité.
	 */
	public function testNewProductWithoutCreate(): void {

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'profile' => \product\Product::PLANT,
		]);

		$fw = new \FailWatch();

		$eProduct->build(['unit'], ['unit' => (string)$this->getUnitBunch()['id']]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eProduct['unit']->is($this->getUnitBunch()));

	}

	/**
	 * Les six livraisons faites, l'abonnement est terminé et l'unité se change.
	 */
	public function testDoneAccepted(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		foreach($this->getDeliveries($ePass) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'témoin : la dernière faite, l\'abonnement est terminé');

		$eProduct = $this->getProduct();

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['unit'], 'unit' => $this->getUnitBunch()['id']], get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertTrue($this->getUnitStored($eProduct)->is($this->getUnitBunch()));

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function getUnitStored(\product\Product $e): \product\Unit {

		return \product\Product::model()
			->select(['unit'])
			->whereId($e['id'])
			->get()['unit'];

	}

	// La modification rapide de l'unité (onglet Variantes), par la route que `ProductPage::quick()` déclare, jouée par
	// l'administratrice de la structure du décor
	private function runQuick(\product\Product $eProduct, string $property, string $value): \Action {

		$eUserBefore = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$input = ['id' => (string)$eProduct['id'], 'property' => $property, $property => $value];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@module/product/Product/doQuick'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline($eUserBefore);
			\structure\MemberLib::clearCache();
		}

		throw new \Exception('doQuick n\'a levé aucune action');

	}

}
?>
