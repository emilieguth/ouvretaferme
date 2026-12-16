<?php
namespace catalog;

/**
 * Les écritures de l'API qui reçoivent un produit, tirées de la spécification que le générateur publie
 * (\dev\ApiDocLib::buildOpenApiSpec()), et ce que chacune fait d'un produit que son écran ne propose pas :
 * un produit inactif, et un produit fermé au type de la vente (particuliers ou professionnels).
 *
 * Relevé le 2026-12-01 : POST catalogOffer prenait un produit inactif ou réservé à l'autre
 * clientèle, quand l'écran du catalogue ne propose que ceux de ProductLib::getForType(). Corrigé par
 * Offer::product.offerable, qui lit getForType().
 *
 * Un champ reçoit un produit quand la spécification le décrit comme l'identifiant d'un élément `Product`,
 * à tout niveau du corps. Les listes d'articles que la spécification ne décrit pas (UNDESCRIBED) se
 * déclarent à part, et le test rougit le jour où elle les décrit.
 *
 * Le test est rouge sur une écriture qui reçoit un produit sans être déclarée dans ROUTES ou UNDESCRIBED,
 * sur une déclaration que la spécification ne porte plus, et, pour chaque route jouée, sur une réponse qui
 * n'est pas celle qu'elle déclare, refus comme acceptation : une route déclarée « accepte » qui se met à
 * refuser rougit aussi, pour que la déclaration suive le correctif.
 *
 * Lancement : dev/test package=catalog file=ProductAdmissionApi
 */
class ProductAdmissionApiTest extends CatalogFixtureTest {

	const REFUSED = 'refusé';
	const ACCEPTED = 'accepté';

	/**
	 * Par route : la réponse à un produit inactif et à un produit fermé au type de la vente, ou la raison pour
	 * laquelle la route n'est pas jouée.
	 */
	const ROUTES = [
		'POST catalogOffer product' => ['inactive' => self::REFUSED, 'type' => self::REFUSED],
		// Grid::product.sellable ne charge qu'un produit actif ; un prix personnalisé ne juge pas la clientèle du produit
		'POST customerPrice product' => ['inactive' => self::REFUSED, 'type' => self::ACCEPTED],
		// Item::product.loaded admet un produit inactif (Product::getManipulable()) et ne lit pas le type de la
		// vente ; l'écran d'ajout propose les produits de SaleLib::getForSale(), actifs et du type de la vente
		'POST saleItem product' => ['inactive' => self::ACCEPTED, 'type' => self::ACCEPTED],
		'PATCH sale/{id}/addProducts productsList[].product' => ['inactive' => self::ACCEPTED, 'type' => self::ACCEPTED],
		'POST compositionItem product' => 'non joué : la même construction Item::product.loaded que POST saleItem, sur une vente de composition',
		'PATCH composition/{id}/addProducts productsList[].product' => 'non joué : la même construction Item::product.loaded que POST saleItem, sur une vente de composition',
		'POST product duplicateOf' => 'hors typologie : la fiche dont le nouveau produit copie la présentation, aucune vente ne reçoit ce produit',
	];

	/** Les listes d'articles qui portent un produit sans que la spécification les décrive, chacune avec ce qu'elle fait. */
	const UNDESCRIBED = [
		'POST sale productsList' => ['inactive' => self::ACCEPTED, 'type' => self::ACCEPTED],
		'POST composition productsList' => 'non joué : la même construction Item::product.loaded que POST saleItem, sur une vente de composition',
		'POST market productsList' => 'non joué : la même construction Item::product.loaded que POST saleItem, sur un marché',
	];

	private array $spec;

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	public function testRoutesAreDeclared(): void {

		$found = $this->getProductFields();

		$this->assertEquals([], array_values(array_diff($found, array_keys(self::ROUTES))), 'écriture qui reçoit un produit sans être déclarée dans ROUTES');
		$this->assertEquals([], array_values(array_diff(array_keys(self::ROUTES), $found)), 'déclaration de ROUTES que la spécification ne porte plus');

		foreach(array_keys(self::UNDESCRIBED) as $key) {

			[$method, $route, $field] = explode(' ', $key);

			$schema = $this->getBodySchema($method, $route);

			$this->assertTrue(array_key_exists($field, $schema['properties'] ?? []), $key.' : la route publie encore ce champ');
			$this->assertFalse(isset($schema['properties'][$field]['items']), $key.' : la spécification le décrit désormais, il sort de UNDESCRIBED');

		}

	}

	public function testInactiveAndOutOfType(): void {

		$eProductInactive = $this->createProduct('Produit inactif '.uniqid(), ['status' => \product\Product::INACTIVE]);
		$eProductPro = $this->createProduct('Produit des professionnels '.uniqid(), ['private' => FALSE, 'privatePrice' => NULL]);

		$players = $this->getPlayers();

		foreach(self::ROUTES + self::UNDESCRIBED as $key => $expected) {

			if(is_string($expected)) {
				$this->assertTrue(str_starts_with($expected, 'non joué : ') or str_starts_with($expected, 'hors typologie : '), $key.' : une route non jouée dit pourquoi');
				$this->assertFalse(isset($players[$key]), $key.' : la route se joue, sa déclaration le dit');
				continue;
			}

			$this->assertTrue(isset($players[$key]), $key.' : déclarée jouée sans geste');

			if(isset($players[$key]) === FALSE) {
				continue;
			}

			foreach(['inactive' => $eProductInactive, 'type' => $eProductPro] as $case => $eProduct) {

				$response = $players[$key]($eProduct);

				if($response['status'] >= 200 and $response['status'] < 300) {
					$observed = self::ACCEPTED;
				} else if($response['status'] >= 400 and $response['status'] < 500) {
					$observed = self::REFUSED;
				} else {
					$observed = 'réponse '.$response['status'];
				}

				$this->assertEquals($expected[$case], $observed, $key.', '.$case.' : '.json_encode($response['body']));

			}

		}

	}

	/** Un geste par route jouée, sur une clientèle de particuliers : le produit des professionnels lui est fermé. */
	private function getPlayers(): array {

		$item = fn(\product\Product $eProduct) => [
			'product' => $eProduct['id'],
			'nature' => \selling\Item::GOOD,
			'organic' => \selling\Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => \selling\Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 3.0,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 5.5
		];

		$createSale = fn(array $productsList) => $this->callApi('POST', 'sale', body: [
			'customer' => $this->getCustomerOther()['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'productsList' => $productsList
		]);

		$getSale = function() use($createSale): int {

			return $this->once('sale', function() use($createSale) {

				$create = $createSale([]);
				$this->assertEquals(201, $create['status'], 'la vente du décor est créée');

				return $create['body']['id'];

			});

		};

		$getCatalog = function(): int {

			return $this->once('catalog', function() {

				$create = $this->callApi('POST', 'catalog', body: [
					'name' => 'Catalogue des particuliers '.uniqid(),
					'type' => Catalog::PRIVATE,
					'availability' => Catalog::CUSTOM
				]);
				$this->assertEquals(201, $create['status'], 'le catalogue du décor est créé');

				return $create['body']['id'];

			});

		};

		return [
			'POST catalogOffer product' => fn(\product\Product $eProduct) => $this->callApi('POST', 'catalogOffer', body: [
				'catalog' => $getCatalog(), 'product' => $eProduct['id'], 'price' => 3.0, 'priceInitial' => NULL,
				'packaging' => NULL, 'promotion' => Offer::NONE, 'promotionCustom' => NULL,
				'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
			]),
			'POST customerPrice product' => fn(\product\Product $eProduct) => $this->callApi('POST', 'customerPrice', body: [
				'customer' => $this->getCustomer()['id'], 'group' => NULL, 'product' => $eProduct['id'], 'price' => 4.0, 'priceInitial' => NULL
			]),
			'POST saleItem product' => fn(\product\Product $eProduct) => $this->callApi('POST', 'saleItem', body: ['sale' => $getSale()] + $item($eProduct)),
			'PATCH sale/{id}/addProducts productsList[].product' => fn(\product\Product $eProduct) => $this->callApi('PATCH', 'sale/{id}/addProducts', body: ['productsList' => [$item($eProduct)]], get: ['id' => $getSale()]),
			'POST sale productsList' => fn(\product\Product $eProduct) => $createSale([$item($eProduct)]),
		];

	}

	/** Chaque champ d'écriture que la spécification décrit comme l'identifiant d'un élément `Product`, sous la forme « MÉTHODE route champ ». */
	private function getProductFields(): array {

		$fields = [];

		foreach($this->getSpec()['paths'] as $path => $operations) {

			foreach(['post', 'put', 'patch'] as $method) {

				if(isset($operations[$method]['requestBody']) === FALSE) {
					continue;
				}

				foreach($this->findProduct($this->getBodySchema(strtoupper($method), substr($path, 1)), '', 0) as $field) {
					$fields[] = strtoupper($method).' '.substr($path, 1).' '.$field;
				}

			}

		}

		sort($fields);

		return $fields;

	}

	private function findProduct(array $schema, string $prefix, int $depth): array {

		if($depth > 3) {
			return [];
		}

		$found = [];

		foreach($schema['oneOf'] ?? [$schema] as $branch) {

			$branch = $this->resolve($branch);

			foreach($branch['properties'] ?? [] as $name => $property) {

				if(str_contains($property['description'] ?? '', 'élément `Product`.')) {
					$found[] = $prefix.$name;
				}

				$property = $this->resolve($property);

				if(isset($property['items'])) {
					$found = array_merge($found, $this->findProduct($this->resolve($property['items']), $prefix.$name.'[].', $depth + 1));
				} else if(isset($property['properties'])) {
					$found = array_merge($found, $this->findProduct($property, $prefix.$name.'.', $depth + 1));
				}

			}

		}

		return array_values(array_unique($found));

	}

	private function getBodySchema(string $method, string $route): array {
		return $this->resolve($this->getSpec()['paths']['/'.$route][strtolower($method)]['requestBody']['content']['application/json']['schema'] ?? []);
	}

	private function getSpec(): array {

		if(isset($this->spec) === FALSE) {

			$libModule = new \dev\ModuleLib();
			$libModule->load();

			$this->spec = \dev\ApiDocLib::buildOpenApiSpec(\dev\ApiDocLib::getExposedModules(), $libModule);

		}

		return $this->spec;

	}

	private function resolve(mixed $schema): array {

		if(is_array($schema) === FALSE) {
			return [];
		}

		if(isset($schema['$ref'])) {
			return $this->getSpec()['components']['schemas'][substr($schema['$ref'], strlen('#/components/schemas/'))] ?? [];
		}

		return $schema;

	}

}
?>
