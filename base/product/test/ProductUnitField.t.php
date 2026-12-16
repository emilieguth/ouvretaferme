<?php
namespace product;

/**
 * Le champ d'unité de vente du formulaire d'un produit.
 *
 * À la création, l'unité que le type propose est la copie de la structure, celle que la liste du champ porte
 * (`UnitLib::getByStructure()`). La ligne du référentiel commun n'y est jamais : le champ restait sur « < Non applicable > »
 * pendant que les prix disaient « / kg », et le produit partait sans unité. À la modification comme à la création, la
 * liste appelle `Product.changeUnit()`, qui réécrit les textes d'unité quand on la change.
 *
 * La règle du type est `ProductLib::getDefaultUnit()`, que l'import d'une commande lit aussi. Un produit construit sans
 * unité, hors de la page, prend le kilo de la structure (`ProductLib::create()`). `UnitLib::getByStructureAndFqns()` lit
 * plusieurs unités de la structure par leur fqn.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=product file=ProductUnitField
 */
class ProductUnitFieldTest extends \catalog\CatalogFixtureTest {

	const ON_CHANGE = 'onchange="Product.changeUnit(this, &quot;product-unit&quot;)"';

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	/** Les données que la page rend à sa vue. */
	private function get(string $route, array $get): \stdClass {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $route), new \stdClass());
		} catch(\ViewAction $action) {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		} finally {
			while(ob_get_level() > $level) {
				ob_end_clean();
			}
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception($route.' n\'a pas rendu sa vue');

	}

	public function testTheUnitOfAProfileIsTheOneOfTheList() {

		$profiles = [
			Product::PLANT => 'kg',
			Product::FOOD => 'unit',
			Product::PRODUCT => 'unit',
			Product::COMPOSITION => 'unit',
			Product::BASKET => 'unit',
		];

		foreach($profiles as $profile => $fqn) {

			$data = $this->get('product/product:create', ['structure' => $this->eStructure['id'], 'profile' => $profile]);
			$eProduct = $data->e;

			$this->assertEquals($this->getUnit($fqn)['id'], $eProduct['unit']['id'], $profile.' : la copie de la structure');
			$this->assertTrue($eProduct['cUnit']->find(fn($eUnit) => $eUnit->is($eProduct['unit']))->notEmpty(), $profile.' : une unité de la liste du champ');

			$select = new \util\FormUi()->dynamicField($eProduct, 'unit');
			$this->assertEquals(1, preg_match('/<option value="'.$eProduct['unit']['id'].'"[^>]* selected/', $select), $profile.' : la liste choisit l\'unité');
			$this->assertTrue(str_contains(ProductUi::getUnit($eProduct, price: TRUE), ' / '.encode($eProduct['unit']['singular'])), $profile.' : le prix dit la même unité');

		}

	}

	public function testUpdateRewritesTheUnitTexts() {

		$eProduct = $this->createProduct('Produit du champ d\'unité', ['unit' => $this->getUnitKg()]);

		$data = $this->get('product/product:update', ['id' => $eProduct['id']]);
		$body = new ProductUi()->update($data->e)->body;

		$this->assertEquals(1, substr_count($body, self::ON_CHANGE), 'la liste des unités appelle changeUnit()');
		$this->assertEquals(1, preg_match('/<select[^>]*name="unit"[^>]*'.preg_quote(self::ON_CHANGE, '/').'|<select[^>]*'.preg_quote(self::ON_CHANGE, '/').'[^>]*name="unit"/', $body), 'sur le champ de l\'unité');

	}

	/** La règle que la page lit est celle de `ProductLib::getDefaultUnit()`, que l'import d'une commande lit aussi. */
	public function testDefaultUnitByProfile(): void {

		$profiles = [
			Product::PLANT => 'kg',
			Product::FOOD => 'unit',
			Product::PRODUCT => 'unit',
			Product::COMPOSITION => 'unit',
			Product::BASKET => 'unit',
		];

		foreach($profiles as $profile => $fqn) {
			$this->assertEquals($this->getUnit($fqn)['id'], ProductLib::getDefaultUnit($this->eStructure, $profile)['id'], $profile.' : la copie de la structure');
		}

		foreach([Product::OTHER, Product::SERVICE, NULL] as $profile) {
			$this->assertTrue(ProductLib::getDefaultUnit($this->eStructure, $profile)->empty(), ($profile ?? 'sans type').' : aucune unité');
		}

	}

	/** Un produit construit sans unité prend le kilo de la structure, et non la ligne du référentiel que pose le schéma. */
	public function testCreateWithoutUnitTakesTheKiloOfTheStructure(): void {

		$eProduct = $this->createWithoutUnit('Produit sans unité');

		$this->assertEquals($this->getUnitKg()['id'], $this->readUnit($eProduct)['id'], 'le kilo de la structure');
		$this->assertTrue($this->readUnit($eProduct)['structure']->is($this->eStructure), 'et non celui du référentiel commun');

		$eProductEmpty = $this->createWithoutUnit('Produit à l\'unité vide', ['unit' => new Unit()]);

		$this->assertTrue($this->readUnit($eProductEmpty)->empty(), 'une unité posée vide reste vide');

		// Les frais de livraison, la cotisation d'une AMAP ou un abonnement posent `'unit' => NULL` : un produit sans unité
		$eProductNull = $this->createWithoutUnit('Produit à l\'unité nulle', ['unit' => NULL]);

		$this->assertTrue($this->readUnit($eProductNull)->empty(), 'une unité posée à NULL reste vide');

	}

	public function testByStructureAndFqns(): void {

		$cUnit = UnitLib::getByStructureAndFqns($this->eStructure, ['kg', 'one']);

		$fqns = array_keys($cUnit->getArrayCopy());
		sort($fqns);

		$this->assertEquals(['kg', 'one'], $fqns, 'indexées par fqn');
		$this->assertEquals($this->getUnitKg()['id'], $cUnit['kg']['id']);
		$this->assertEquals($this->getUnitPiece()['id'], $cUnit['one']['id']);
		$this->assertTrue(UnitLib::getByStructureAndFqns($this->eStructure, [])->empty(), 'aucun fqn, aucune unité');

	}

	private function createWithoutUnit(string $name, array $properties = []): Product {

		$eProduct = new Product($properties + [
			'structure' => $this->eStructure,
			'status' => Product::ACTIVE,
			'profile' => Product::OTHER,
			'distribution' => Product::PRODUCTION,
			'name' => $name,
			'vat' => $this->getVat(),
			'organic' => Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => FALSE,
		]);

		ProductLib::create($eProduct);

		return $eProduct;

	}

	private function readUnit(Product $eProduct): Unit {

		return Product::model()
			->select(['unit' => ['id', 'structure']])
			->whereId($eProduct['id'])
			->get()['unit'];

	}

}
?>
