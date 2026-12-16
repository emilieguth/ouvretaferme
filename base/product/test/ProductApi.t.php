<?php
namespace product;

/**
 * Test bout-en-bout de l'API publique product\Product (base/product/api/Product_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=product file=ProductApi
 */
class ProductApiTest extends \dev\ApiTest {

	// 'vat' est exposé/attendu en API comme le libellé texte (cf ProductSetting::getVatApi()), pas l'entier stocké en base.
	const VAT = 'FR_VAT_NORMAL';

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	protected function getCreateBody(array $override = []): array {

		return array_merge([
			'unit' => NULL, 'name' => 'Test API Product', 'category' => NULL, 'profile' => 'other',
			'reference' => NULL, 'compositionVisibility' => NULL, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => TRUE, 'private' => FALSE, 'proOrPrivate' => NULL,
			'proPrice' => 15.0, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => NULL,
			'privatePriceDiscount' => NULL, 'vat' => self::VAT, 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		], $override);

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'productList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	/**
	 * Un contenant de famille ne sort jamais de l'API.
	 *
	 * Il ne se vend pas et le contrat n'a aucun champ pour dire ce qu'il est : rendu tel quel il
	 * porte un prix et un stock, indiscernable d'un produit ordinaire pour l'intégrateur qui lit
	 * la liste. Mesuré le 2026-09-08 avant correction : 24 contenants sur les 518 lignes de la
	 * structure 7.
	 *
	 * Le retrait est posé sur getNewModel() et non sur getList(), donc les cinq verbes le
	 * partagent : la lecture d'un contenant par son id doit rendre 404, et sa suppression aussi,
	 * sans quoi un DELETE effacerait la tête d'une famille que la liste ne montre pas.
	 */
	public function testFamilyHeadIsNeverExposed(): void {

		$response = $this->callApi('POST', 'product', body: $this->getCreateBody(['name' => 'Produit de famille']));
		$this->assertEquals(201, $response['status']);

		$productId = $response['body']['id'];

		// Le geste réel : le produit devient sa première variante, un contenant naît autour.
		$eProductPrincipal = \product\VariantLib::enable(\product\ProductLib::getById($productId));
		$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes se sont activées');

		$principalId = $eProductPrincipal['id'];

		// La liste ne le donne pas, la variante si. 500 est le plafond du cadriciel
		// (framework/core/Api.php:503) ; au-delà la réponse ne porte pas de clé `list`.
		$ids = [];

		for($start = 1; $start < 2000; $start += 500) {

			$response = $this->callApi('GET', 'productList', get: ['start' => $start, 'limit' => 500]);
			$this->assertEquals(200, $response['status']);

			$page = array_column($response['body']['list'], 'id');
			$ids = array_merge($ids, $page);

			if($page === []) {
				break;
			}

		}

		$this->assertFalse(in_array($principalId, $ids), 'le contenant ne sort pas de la liste');
		$this->assertTrue(in_array($productId, $ids), 'sa variante, si : le retrait ne prend pas la famille entière');

		// Et les verbes qui portent un id le refusent aussi.
		$this->assertEquals(404, $this->callApi('GET', 'product/{id}', get: ['id' => $principalId])['status'], 'lecture refusée');
		$this->assertEquals(404, $this->callApi('DELETE', 'product/{id}', get: ['id' => $principalId])['status'], 'suppression refusée');

		// Le contrôle dans l'autre sens : la variante reste lisible par son id.
		$this->assertEquals(200, $this->callApi('GET', 'product/{id}', get: ['id' => $productId])['status'], 'la variante reste lisible');

	}

	/**
	 * Une structure qui n'a aucune famille voit quand même ses produits.
	 *
	 * getNewModel() écarte les contenants par `whereId('NOT IN', $ids)`. Sur une liste vide, le
	 * cadriciel rend `(0)` comme condition entière (framework/core/Module.php:1236-1240), pour
	 * `NOT IN` comme pour `IN` : le filtre ne se relâche pas, il vide le résultat. Mesuré le
	 * 2026-09-09 avant le `if:` — 27 échecs sur ce fichier, 17 sur ProductVignetteApi, et aucune
	 * structure de la base de dev ne portant alors de famille, l'API produit répondait 404 partout.
	 *
	 * Le cas ne se joue plus tout seul : product/configure/variantFixture donne une famille à la
	 * structure 7, donc une liste non vide, et masque le défaut. Ce test la retire le temps de sa
	 * transaction. Il sait échouer : sans le `if:`, il rend 404.
	 */
	public function testReadSurvivesStructureWithoutFamily(): void {

		Product::model()
			->whereStructure($this->eStructure)
			->whereVariants('>', 0)
			->update(['variants' => 0]);

		$created = $this->callApi('POST', 'product', body: $this->getCreateBody());

		$this->assertEquals(201, $created['status']);

		$response = $this->callApi('GET', 'product/{id}', get: ['id' => $created['body']['id']]);

		$this->assertEquals(200, $response['status'], 'la lecture par id survit');
		$this->assertEquals(200, $this->callApi('GET', 'productList', get: ['start' => 1, 'limit' => 20])['status'], 'la liste aussi');

	}

	/**
	 * Le produit rend `variantOf` et `priceMode`, ce qui dit à l'appelant s'il peut en écrire le prix :
	 * hors famille, tous deux null ; sur une variante, l'identifiant du principal et le régime de la
	 * famille, lu sur le principal, la colonne de la variante restant à sa valeur par défaut.
	 * Rendus par la lecture comme par l'écriture, qui partagent l'élément exporté.
	 */
	public function testFamilyRendered(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());

		$this->assertEquals(201, $create['status'], 'POST');
		$this->assertTrue(array_key_exists('variantOf', $create['body']) and array_key_exists('priceMode', $create['body']), 'rendus à la création');
		$this->assertEquals([NULL, NULL], [$create['body']['variantOf'] ?? NULL, $create['body']['priceMode'] ?? NULL], 'hors famille, à la création');

		foreach([Product::SHARED, Product::VARIANT] as $priceMode) {

			$id = $this->callApi('POST', 'product', body: $this->getCreateBody())['body']['id'];

			$eProductPrincipal = VariantLib::enable(ProductLib::getById($id), $priceMode);
			$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes se sont activées en '.$priceMode);

			$this->assertEquals(Product::VARIANT, Product::model()->whereId($id)->getValue('priceMode'), 'la colonne de la variante garde son défaut en '.$priceMode);

			$read = $this->callApi('GET', 'product/{id}', get: ['id' => $id]);

			$this->assertEquals([$eProductPrincipal['id'], $priceMode], [$read['body']['variantOf'] ?? NULL, $read['body']['priceMode'] ?? NULL], 'GET en '.$priceMode);

			$update = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['name'], 'name' => 'Variante'], get: ['id' => $id]);

			$this->assertEquals(200, $update['status'], 'PUT en '.$priceMode);
			$this->assertEquals([$eProductPrincipal['id'], $priceMode], [$update['body']['variantOf'] ?? NULL, $update['body']['priceMode'] ?? NULL], 'PUT en '.$priceMode);

		}

	}

	/**
	 * La règle que `priceMode` annonce : sur une variante d'une famille en prix commun, chaque champ de
	 * prix que la documentation nomme est refusé seul et ignoré dans un corps complet ; en prix par
	 * variante, il s'écrit.
	 */
	public function testPriceWritableFollowsPriceMode(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody(['proPrice' => 15.0]));
		$id = $create['body']['id'];

		$eProductPrincipal = VariantLib::enable(ProductLib::getById($id), Product::SHARED);
		$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes se sont activées');

		foreach(['pro', 'proPrice', 'proPriceInitial', 'proPackaging', 'proStep', 'private', 'privatePrice', 'privatePriceInitial', 'privateStep', 'discountable'] as $property) {

			$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => [$property], $property => NULL], get: ['id' => $id]);

			$this->assertEquals([400, 'property_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], $property.' seul, en prix commun');

		}

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['pro', 'proPrice', 'proPriceInitial', 'private', 'privatePrice', 'privatePriceInitial'], 'pro' => TRUE, 'proPrice' => 99.0, 'proPriceInitial' => NULL, 'private' => FALSE, 'privatePrice' => NULL, 'privatePriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'le groupe des canaux, en prix commun');

		// Le corps complet tel que GET le rend : le nom s'écrit, le prix relu passe. Un autre prix, que la
		// route n'écrit pas, est refusé depuis le 05/12, au lieu d'être ignoré derrière un 200.
		$body = $this->callApi('GET', 'product/{id}', get: ['id' => $id])['body'];
		$response = $this->callApi('PUT', 'product/{id}', body: ['name' => 'Variante renommée', 'proPrice' => 99.0] + $body, get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_written'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'corps complet, un autre prix commun');

		$response = $this->callApi('PUT', 'product/{id}', body: ['name' => 'Variante renommée'] + $body, get: ['id' => $id]);

		$this->assertEquals([200, 'Variante renommée'], [$response['status'], $response['body']['name'] ?? NULL], 'corps complet, en prix commun');

		$this->assertEquals(15.0, Product::model()->whereId($id)->getValue('proPrice'), 'rien n\'est écrit en prix commun');

		VariantLib::separatePrices($eProductPrincipal);

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['pro', 'proPrice', 'proPriceInitial', 'private', 'privatePrice', 'privatePriceInitial'], 'pro' => TRUE, 'proPrice' => 21.0, 'proPriceInitial' => NULL, 'private' => FALSE, 'privatePrice' => NULL, 'privatePriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals([200, Product::VARIANT, 21.0], [$response['status'], $response['body']['priceMode'] ?? NULL, $response['body']['proPrice'] ?? NULL], 'le groupe des canaux, en prix par variante');

		foreach(['proPackaging', 'proStep', 'privateStep', 'discountable'] as $property) {

			$value = ($property === 'discountable') ? FALSE : NULL;
			$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => [$property], $property => $value], get: ['id' => $id]);

			$this->assertEquals(200, $response['status'], $property.' seul, en prix par variante');

		}

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('Test API Product', $create['body']['name'] ?? NULL);
		$this->assertEquals(self::VAT, $create['body']['vat'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'product/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('Test API Product', $read['body']['name'] ?? NULL);

		// PUT remplace la totalité des propriétés retournées par ProductLib::getPropertiesUpdate('api')
		// pour ce profil ('other', hors COMPOSITION) : contrairement à getPropertiesCreate(), la liste
		// inclut 'profile'/'distribution'/'pro'/'private' et remplace proPriceDiscount/privatePriceDiscount
		// par proPriceInitial/privatePriceInitial (mapping fait par ProductLib::getPropertiesUpdate() quand
		// $origin === 'api'), et ajoute 'discountable'/'proStep'/'privateStep' (absents de la création).
		$update = $this->callApi('PUT', 'product/{id}', body: [
			'profile' => 'other', 'distribution' => 'production', 'pro' => TRUE, 'private' => FALSE,
			'name' => 'Test API Product 2', 'category' => NULL, 'reference' => NULL, 'unit' => NULL,
			'plant' => NULL, 'variety' => NULL, 'ingredients' => NULL, 'frozen' => NULL, 'packaging' => NULL,
			'allergens' => NULL, 'origin' => NULL, 'additional' => NULL, 'description' => NULL,
			'organic' => 'no', 'qualities' => [],
			'proPrice' => 20.0, 'proPriceInitial' => NULL, 'proPackaging' => NULL, 'proStep' => NULL,
			'privatePrice' => NULL, 'privatePriceInitial' => NULL, 'privateStep' => NULL,
			'vat' => self::VAT, 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL,
			'discountable' => TRUE
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Product 2', $update['body']['name'] ?? NULL);
		$this->assertEquals(20.0, $update['body']['proPrice'] ?? NULL);

		$delete = $this->callApi('DELETE', 'product/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'product/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	/**
	 * Product_0_1betaApi::getStandalonePropertiesUpdate() groupe chaque canal avec ses prix : un PUT
	 * standalone doit pouvoir mettre à jour un champ hors groupe seul (ici 'name'), sans toucher aux
	 * champs déjà en base (ex. 'proPrice').
	 */
	public function testStandaloneUpdateSingleField(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());
		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'product/{id}', body: [
			'properties' => ['name'],
			'name' => 'Test API Product Renamed Alone'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Product Renamed Alone', $update['body']['name'] ?? NULL);
		// proPrice n'a pas été touché par le PUT standalone (seul 'name' était dans 'properties')
		$this->assertEquals($create['body']['proPrice'] ?? NULL, $update['body']['proPrice'] ?? NULL);

	}

	/**
	 * 'pro' fait partie du groupe du canal pro, dont les trois champs se mettent à jour ensemble : un PUT
	 * standalone qui n'en cite qu'un seul doit être rejeté, cf ModuleApi::validateStandalonePropertiesUpdate().
	 */
	public function testStandaloneUpdateGroupPartialIsRejected(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());
		$id = $create['body']['id'];

		$response = $this->callApi('PUT', 'product/{id}', body: [
			'properties' => ['pro'],
			'pro' => FALSE
		], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('property_together', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les deux canaux s'écrivent chacun avec ses prix, seul ou avec l'autre, et celui que le corps ne
	 * nomme pas reste tel qu'il est en base.
	 */
	public function testStandaloneUpdateChannelGroups(): void {

		$id = $this->createWithChannels(15.0, 8.0);

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['pro', 'proPrice', 'proPriceInitial'], 'pro' => TRUE, 'proPrice' => 20.0, 'proPriceInitial' => 25.0], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'le canal pro seul : '.json_encode($response['body']));
		$this->assertEquals(['pro' => TRUE, 'private' => TRUE, 'proPrice' => 20.0, 'privatePrice' => 8.0, 'proPriceInitial' => 25.0], $this->readChannels($id), 'le canal pro écrit, le canal particulier intact');

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['private', 'privatePrice', 'privatePriceInitial'], 'private' => FALSE, 'privatePrice' => 9.0, 'privatePriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'le canal particulier seul : '.json_encode($response['body']));
		$this->assertEquals(['pro' => TRUE, 'private' => FALSE, 'proPrice' => 20.0, 'privatePrice' => NULL, 'proPriceInitial' => 25.0], $this->readChannels($id), 'le canal particulier fermé efface son prix, le canal pro intact');

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['pro', 'proPrice', 'proPriceInitial', 'private', 'privatePrice', 'privatePriceInitial'], 'pro' => FALSE, 'proPrice' => NULL, 'proPriceInitial' => NULL, 'private' => TRUE, 'privatePrice' => 7.0, 'privatePriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'les deux canaux ensemble : '.json_encode($response['body']));
		$this->assertEquals(['pro' => FALSE, 'private' => TRUE, 'proPrice' => NULL, 'privatePrice' => 7.0, 'proPriceInitial' => NULL], $this->readChannels($id), 'les deux canaux écrits ensemble');

		foreach([['pro', 'proPrice'], ['private', 'privatePriceInitial'], ['proPrice', 'privatePrice']] as $properties) {

			$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => $properties] + array_fill_keys($properties, NULL), get: ['id' => $id]);

			$this->assertEquals([400, 'property_together'], [$response['status'], $response['body'][0]['code'] ?? NULL], implode(', ', $properties).' sans le reste de son canal');

		}

	}

	/**
	 * Le canal que le corps n'écrit pas se lit en base : fermer le seul canal qui a un prix laisse l'autre
	 * ouvert sans prix, et se refuse sans rien écrire, dans les deux sens.
	 */
	public function testStandaloneUpdateChannelKeepsAPrice(): void {

		$id = $this->createWithChannels(NULL, 8.0);

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['private', 'privatePrice', 'privatePriceInitial'], 'private' => FALSE, 'privatePrice' => NULL, 'privatePriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals([400, 'Product::proOrPrivatePrice.empty'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'le canal particulier fermé sans prix pro : '.json_encode($response['body']));
		$this->assertEquals(['pro' => TRUE, 'private' => TRUE, 'proPrice' => NULL, 'privatePrice' => 8.0, 'proPriceInitial' => NULL], $this->readChannels($id), 'rien n\'est écrit');

		$id = $this->createWithChannels(15.0, NULL);

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['pro', 'proPrice', 'proPriceInitial'], 'pro' => FALSE, 'proPrice' => NULL, 'proPriceInitial' => NULL], get: ['id' => $id]);

		$this->assertEquals([400, 'Product::proOrPrivatePrice.empty'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'le canal pro fermé sans prix particulier : '.json_encode($response['body']));
		$this->assertEquals(['pro' => TRUE, 'private' => TRUE, 'proPrice' => 15.0, 'privatePrice' => NULL, 'proPriceInitial' => NULL], $this->readChannels($id), 'rien n\'est écrit');

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['private', 'privatePrice', 'privatePriceInitial'], 'private' => TRUE, 'privatePrice' => 10.0, 'privatePriceInitial' => 9.0], get: ['id' => $id]);

		$this->assertEquals([400, 'Product::privatePriceInitial.discount'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'un prix barré inférieur au prix : '.json_encode($response['body']));
		$this->assertEquals(NULL, $this->readChannels($id)['privatePrice'], 'rien n\'est écrit');

	}

	/**
	 * Un prix barré inférieur au prix se refuse avec le message de l'étape `discount`, sur chaque canal.
	 * Sans entrée sous ce nom dans AlertUi, l'appelant ne reçoit que le message générique du cadriciel.
	 */
	public function testDiscountRefusedWithMessage(): void {

		$id = $this->createWithChannels(15.0, 8.0);

		$expected = "Le prix de base doit être plus élevé que le prix remisé";

		foreach([
			'pro' => ['pro' => TRUE, 'proPrice' => 15.0, 'proPriceInitial' => 12.0],
			'private' => ['private' => TRUE, 'privatePrice' => 8.0, 'privatePriceInitial' => 6.0],
		] as $channel => $values) {

			$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => array_keys($values)] + $values, get: ['id' => $id]);

			$this->assertEquals(
				[400, 'Product::'.$channel.'PriceInitial.discount', $expected],
				[$response['status'], $response['body'][0]['code'] ?? NULL, $response['body'][0]['message'] ?? NULL],
				'le prix barré '.$channel.' inférieur au prix : '.json_encode($response['body'])
			);

		}

		$this->assertEquals(['pro' => TRUE, 'private' => TRUE, 'proPrice' => 15.0, 'privatePrice' => 8.0, 'proPriceInitial' => NULL], $this->readChannels($id), 'rien n\'est écrit');

	}

	/**
	 * `build()` juge le canal que la liste n'écrit pas sur l'élément chargé. Chargé avant qu'une autre écriture
	 * retire le prix de ce canal, il le croit encore là : ProductLib::update() rejuge la règle sur la ligne
	 * verrouillée, et seulement là où `build()` a construit `proOrPrivatePrice`.
	 */
	public function testChannelRecheckedUnderLock(): void {

		$id = $this->createWithChannels(15.0, 8.0);

		// Sur un élément à jour, `build()` refuse lui-même, avant le Lib
		$fw = new \FailWatch();

		$eProductFresh = ProductLib::getById($id);
		$eProductFresh->build(['pro', 'proPrice', 'proPriceInitial', 'private', 'privatePrice', 'privatePriceInitial', 'proOrPrivatePrice'], ['pro' => FALSE, 'proPrice' => NULL, 'proPriceInitial' => NULL, 'private' => TRUE, 'privatePrice' => NULL, 'privatePriceInitial' => NULL], new \PropertyList('update', 'api'));

		$this->assertTrue($fw->has('Product::proOrPrivatePrice.empty'), 'build() refuse deux canaux sans prix : '.json_encode($fw->get()));

		$eProductStale = ProductLib::getById($id);

		// L'écriture concurrente : le canal particulier perd son prix, ce que l'écran accepte tant que le canal pro a le sien
		$eProductOther = ProductLib::getById($id);
		$eProductOther['privatePrice'] = NULL;
		ProductLib::update($eProductOther, ['privatePrice']);

		$fw = new \FailWatch();

		// Comme ModuleApi::update() sur un PUT qui ne nomme qu'un canal : `proOrPrivatePrice` se construit, et le Lib
		// reçoit la liste du corps, sans lui
		$properties = ['pro', 'proPrice', 'proPriceInitial'];
		$eProductStale->build([...$properties, 'proOrPrivatePrice'], ['pro' => TRUE, 'proPrice' => NULL, 'proPriceInitial' => NULL], new \PropertyList('update', 'api'));

		$this->assertTrue($fw->ok(), 'build() voit encore le prix particulier : '.json_encode($fw->get()));

		ProductLib::update($eProductStale, $properties);

		$this->assertTrue($fw->has('Product::proOrPrivatePrice.empty'), 'la règle se rejuge sous verrou : '.json_encode($fw->get()));
		$this->assertEquals(['pro' => TRUE, 'private' => TRUE, 'proPrice' => 15.0, 'privatePrice' => NULL, 'proPriceInitial' => NULL], $this->readChannels($id), 'rien n\'est écrit');

		// Sans `proOrPrivatePrice` construit (saisie rapide d'un prix, import), la revérification ne part pas
		$fw = new \FailWatch();

		$eProductQuick = ProductLib::getById($id);
		$eProductQuick->build(['proPrice'], ['proPrice' => NULL], new \PropertyList('update', 'api'));
		ProductLib::update($eProductQuick, ['proPrice']);

		$this->assertTrue($fw->ok(), 'une liste sans proOrPrivatePrice n\'est pas rejugée : '.json_encode($fw->get()));
		$this->assertEquals(NULL, $this->readChannels($id)['proPrice'], 'la saisie rapide écrit comme avant');

	}

	private function createWithChannels(?float $proPrice, ?float $privatePrice): int {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody(['pro' => TRUE, 'proPrice' => $proPrice, 'private' => TRUE, 'privatePrice' => $privatePrice]));

		$this->assertEquals(201, $create['status'], 'le produit à deux canaux se crée : '.json_encode($create['body']));

		return $create['body']['id'];

	}

	private function readChannels(int $id): array {

		return Product::model()
			->select(['pro', 'private', 'proPrice', 'privatePrice', 'proPriceInitial'])
			->whereId($id)
			->get()
			->extracts(['pro', 'private', 'proPrice', 'privatePrice', 'proPriceInitial']);

	}

	/**
	 * Un panier créé par l'API garde la visibilité qu'on lui a donnée, et la rend en lecture : c'est
	 * elle qui dit si son contenu est communiqué aux clients de la structure, quand l'API, elle, le
	 * rend toujours (cf selling\Item_0_1betaApi). Sur tout autre profil, 'compositionVisibility.check'
	 * la remet à NULL.
	 */
	public function testReadCompositionVisibility(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody([
			'name' => 'Test API Panier',
			'profile' => 'composition',
			'compositionVisibility' => 'private',
			'pro' => FALSE,
			'private' => TRUE,
			'proPrice' => NULL,
			'privatePrice' => 20.0
		]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('private', $create['body']['compositionVisibility'] ?? NULL);

		$read = $this->callApi('GET', 'product/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals('private', $read['body']['compositionVisibility'] ?? NULL);

		// Le contrôle sait trouver : sur un produit ordinaire, la visibilité n'a pas de sens
		$other = $this->callApi('POST', 'product', body: $this->getCreateBody(['compositionVisibility' => 'private']));

		$this->assertEquals(201, $other['status']);
		$this->assertTrue(array_key_exists('compositionVisibility', $other['body']));
		$this->assertEquals(NULL, $other['body']['compositionVisibility']);

	}

	/**
	 * Un panier doit dire si son contenu est communiqué aux clients : le formulaire web en fait un champ
	 * requis, et 'compositionVisibility.check' refuse la valeur vide sur ce profil. L'échec porte un
	 * message, faute de quoi l'appelant reçoit un code sans explication et l'écran web un bandeau vide.
	 */
	public function testCreateCompositionRequiresVisibility(): void {

		$response = $this->callApi('POST', 'product', body: $this->getCreateBody([
			'name' => 'Test API Panier sans visibilité',
			'profile' => 'composition',
			'compositionVisibility' => NULL,
			'pro' => FALSE,
			'private' => TRUE,
			'proPrice' => NULL,
			'privatePrice' => 20.0
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Product::compositionVisibility.profile', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(($response['body'][0]['message'] ?? NULL) !== NULL);

	}

	/**
	 * 'compositionVisibility' fait partie de ProductLib::getPropertiesCreate() mais est explicitement
	 * exclu de getPropertiesUpdate() quand $origin === 'api' (ProductLib::getPropertiesUpdate()) :
	 * doit être rejeté en standalone, pas silencieusement accepté.
	 */
	public function testStandaloneUpdateUnknownPropertyIsRejected(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());
		$id = $create['body']['id'];

		$response = $this->callApi('PUT', 'product/{id}', body: [
			'properties' => ['compositionVisibility'],
			'compositionVisibility' => 'public'
		], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('property_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * `preparationDays` est une colonne que la ressource ne rend pas, mais connaît : comme un champ lu qui ne
	 * se modifie pas, elle est ignorée dans un corps complet, et refusée comme non modifiable quand elle est
	 * nommée seule dans `properties`, jamais comme une propriété qui n'existe pas.
	 */
	public function testColumnNotRenderedIsKnown(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody() + ['preparationDays' => 3]);

		$this->assertEquals(201, $create['status'], 'POST');

		$id = $create['body']['id'];

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['name'], 'name' => 'Courge', 'preparationDays' => 3], get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'PUT partiel, dans le corps');

		$response = $this->callApi('PUT', 'product/{id}', body: ['properties' => ['preparationDays'], 'preparationDays' => 3], get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'PUT partiel, nommée');

		$this->assertEquals(NULL, Product::model()->whereId($id)->getValue('preparationDays'), 'rien n\'est écrit');

	}

	/**
	 * stockLast est embarqué en objet complet (balance/quantity), pas juste son id comme toute
	 * propriété déléguée par défaut — cf Product_0_1betaApi::getSelection()/correlation 'stockLast'.
	 */
	public function testStockLastEmbedded(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());
		$id = $create['body']['id'];

		$this->assertTrue(array_key_exists('stockLast', $create['body']));
		$this->assertEquals(NULL, $create['body']['stockLast']);

		$eProduct = Product::model()->select('id', 'structure')->whereId($id)->get();
		StockLib::enable($eProduct);
		// set() d'abord : stock démarre à NULL après enable(), un premier increment() dessus
		// calculerait NULL + 12.5 = NULL en SQL (balance/quantity resteraient NULL, cf write()).
		StockLib::set($eProduct, 0.0);
		StockLib::increment($eProduct, 12.5);

		$read = $this->callApi('GET', 'product/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(12.5, $read['body']['stockLast']['balance'] ?? NULL);
		$this->assertEquals(12.5, $read['body']['stockLast']['quantity'] ?? NULL);

	}

	/**
	 * Un objet JSON n'a pas d'ordre : `stockLast`, que la route n'écrit pas, renvoyé avec ses clés dans un autre
	 * ordre que la lecture, porte la même valeur et passe. Une autre valeur dans le même objet reste refusée.
	 */
	public function testUpdateAcceptsReadObjectInAnyKeyOrder(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody());
		$id = $create['body']['id'];

		$eProduct = Product::model()->select('id', 'structure')->whereId($id)->get();
		StockLib::enable($eProduct);
		StockLib::set($eProduct, 0.0);
		StockLib::increment($eProduct, 12.5);

		$read = $this->callApi('GET', 'product/{id}', get: ['id' => $id])['body'];

		$this->assertTrue(count($read['stockLast']) > 1, 'la lecture rend un objet de plusieurs clés');

		// Le PUT renvoie la lecture, plus les deux champs qu'il exige sans que la lecture les rende
		$body = $read + ['proOrPrivatePrice' => NULL, 'discountable' => TRUE];
		$body['stockLast'] = array_reverse($read['stockLast'], TRUE);

		$this->assertTrue(array_keys($read['stockLast']) !== array_keys($body['stockLast']), 'les clés sont permutées');

		$update = $this->callApi('PUT', 'product/{id}', body: $body, get: ['id' => $id]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));

		$body['stockLast']['quantity'] = 99.0;

		$refused = $this->callApi('PUT', 'product/{id}', body: $body, get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_written'], [$refused['status'], $refused['body'][0]['code'] ?? NULL]);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'product/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationError(): void {

		// profile 'other' requiert 'distribution' (Product::build(), callback 'distribution.prepare')
		$response = $this->callApi('POST', 'product', body: $this->getCreateBody(['distribution' => NULL]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/**
	 * La correlation 'vignette' doit rendre une URL du bon média : un ProductVignetteUi mal choisi
	 * (ToolVignetteUi n'a ni le même répertoire ni les mêmes formats) produit une URL vers un fichier
	 * qui n'existe pas, sans que rien ne le signale.
	 */
	public function testVignetteUrl(): void {

		$productId = $this->callApi('POST', 'product', body: $this->getCreateBody())['body']['id'];

		$image = new \Imagick();
		$image->newImage(600, 600, new \ImagickPixel('#4a7c2f'));
		$image->setImageFormat('jpeg');
		$content = base64_encode($image->getImageBlob());
		$image->clear();

		$this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $productId], body: ['content' => $content]);

		$response = $this->callApi('GET', 'product/{id}', get: ['id' => $productId]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(str_contains($response['body']['vignette'], 'product-vignette/'));

	}

}
?>
