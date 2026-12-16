<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Shop (commercialisation/shop/api/Shop_0_1beta.a.php).
 *
 * Le cœur de ce que ce test vérifie est la double appartenance : la structure de référence possède
 * ses propres boutiques et participe à au moins une boutique collective tenue par une autre
 * structure. Les deux sortent de shopList, avec des droits qui ne sont pas les mêmes.
 *
 * Lancement : dev/test package=shop file=ShopApi
 */
class ShopApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	/**
	 * Les boutiques vivent dans la base commune : celles de la structure de référence comme celles de
	 * la seconde structure du décor se posent dans la transaction du test.
	 */
	private function createShop(\structure\Structure $eStructure, bool $shared): Shop {

		// `createdBy` se date de l'utilisateur en ligne, que la colonne exige
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eShop = new Shop([
			'name' => 'Boutique API '.uniqid(),
			'fqn' => 'test-api-shop-'.uniqid(),
			'structure' => $eStructure,
			'type' => Shop::PRIVATE,
			'shared' => $shared,
			'hasPoint' => FALSE
		]);

		// La boutique est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eShop) {

			// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides, et éprouve ce qu'on fait de la boutique, pas sa saisie
			ShopLib::create($eShop);

			return Shop::model()
				->select(Shop::getSelection())
				->whereId($eShop['id'])
				->get();

		});

	}

	/** Une boutique personnelle que la structure de référence possède. */
	private function getOwnedShop(): Shop {
		return $this->createShop($this->eStructure, FALSE);
	}

	/** Une boutique collective de la seconde structure du décor, que la structure de référence a rejointe. */
	private function getJoinedShop(): Shop {

		$eShop = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->joinAsProducer($eShop, $this->eStructure);

		return $eShop;

	}

	public function testList(): void {

		$this->getOwnedShop();

		$response = $this->callApi('GET', 'shopList');

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

	}

	/** Les boutiques possédées sortent avec le rôle de propriétaire. */
	public function testListRoleOwner(): void {

		$eShop = $this->getOwnedShop();

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('owner', $response['body']['role']);

	}

	/** Une boutique rejointe se lit, et se signale comme telle. */
	public function testReadJoinedShop(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('participant', $response['body']['role']);
		$this->assertEquals(TRUE, $response['body']['shared']);

	}

	public function testCreatedByIsNeverExposed(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertFalse(array_key_exists('createdBy', $response['body']));

	}

	/** Une boutique d'une structure tierce, non rejointe, n'existe pas pour le jeton. */
	public function testReadForeignShop(): void {

		$eShop = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), FALSE);

		$this->assertFalse(in_array($eShop['id'], ShopLib::getVisibleIdsByStructure($this->eStructure)), 'la boutique de la seconde structure est visible de la structure de référence');

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(404, $response['status']);

	}

	public function testUpdateOwnedShop(): void {

		$eShop = $this->getOwnedShop();

		$response = $this->callApi('PUT', 'shop/{id}', [
			'properties' => ['name'],
			'name' => 'Boutique modifiée par API'
		], get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('Boutique modifiée par API', $response['body']['name']);

	}

	/**
	 * La liste des clients à qui la boutique se limite, posée par l'API avec un client de la structure et un d'une autre :
	 * l'écriture va au bout, garde le premier et écarte le second (`CustomerLib::buildCollection()`), comme l'écran.
	 */
	public function testUpdateRestrictionsDiscardsForeignCustomer(): void {

		$eShop = $this->getOwnedShop();

		$eCustomer = $this->createCustomer($this->eStructure);
		$eCustomerForeign = $this->createCustomer(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		$response = $this->callApi('PUT', 'shop/{id}', [
			'properties' => ['limitCustomers'],
			'limitCustomers' => [$eCustomer['id'], $eCustomerForeign['id']],
		], get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eCustomer['id']], Shop::model()->select(['limitCustomers'])->whereId($eShop['id'])->get()['limitCustomers'], 'le client de la structure est gardé, celui de l\'autre écarté');

	}

	/** Un client particulier de la structure, sans compte. */
	private function createCustomer(\structure\Structure $eStructure): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => 'API '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il jugerait le nom et l'adresse saisis, que le test fixe à des valeurs valides
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/**
	 * Une boutique supprimée ne s'écrit plus, et c'est son état qui le dit, donc un accept*. L'API ne la
	 * trouve déjà pas, son modèle écartant le statut supprimé : la garde d'état vaut pour le jour où une
	 * route la trouverait.
	 */
	public function testUpdateDeletedShopIsRefused(): void {

		$eShop = $this->getOwnedShop();
		$eShop['status'] = Shop::DELETED;

		// Sans ShopLib::delete() : une boutique sans créneau s'efface de la base au lieu de passer au statut supprimé, et c'est le statut que le cas éprouve
		Shop::model()
			->select(['status'])
			->update($eShop);

		$this->assertFalse($eShop->acceptUpdate(), 'une boutique supprimée accepte encore une modification');
		$this->assertFalse($eShop->assertUpdate(), 'une boutique supprimée se propose encore à la modification');
		$this->assertFalse(new Department(['shop' => $eShop])->acceptUpdate(), 'le rayon d\'une boutique supprimée accepte encore une modification');
		$this->assertFalse(new Share(['shop' => $eShop])->acceptDelete(), 'le partage d\'une boutique supprimée accepte encore un retrait');

		$response = $this->callApi('PUT', 'shop/{id}', [
			'properties' => ['name'],
			'name' => 'Tentative sur une boutique supprimée'
		], get: ['id' => $eShop['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/** Un participant lit la boutique collective mais ne l'écrit pas : elle est à son animateur. */
	public function testUpdateJoinedShopIsRefused(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('PUT', 'shop/{id}', [
			'properties' => ['name'],
			'name' => 'Tentative de renommage'
		], get: ['id' => $eShop['id']]);

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code']);

	}

	/** La liste des participants est réservée à l'animateur. */
	public function testSharesListOnJoinedShopIsRefused(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}/sharesList', get: ['id' => $eShop['id']]);

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('accept_read', $response['body'][0]['code']);

	}

	public function testDepartmentsListOnJoinedShopIsRefused(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}/departmentsList', get: ['id' => $eShop['id']]);

		$this->assertEquals(403, $response['status']);

	}

	/** L'étal d'une boutique collective se lit par tous ceux qui y vendent. */
	public function testRangesListOnJoinedShop(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}/rangesList', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	/** Les créneaux d'une boutique collective se lisent par ses producteurs. */
	public function testDatesListOnJoinedShop(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('GET', 'shop/{id}/datesList', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));

	}

	public function testListFilterShared(): void {

		$this->getOwnedShop();
		$this->getJoinedShop();

		$response = $this->callApi('GET', 'shopList', get: ['shared' => 1]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, count($response['body']['list']), 'la boutique personnelle passe le filtre, ou la boutique rejointe en sort');

		foreach($response['body']['list'] as $eShop) {
			$this->assertEquals(TRUE, $eShop['shared']);
		}

	}

	/** Les champs propres au partage n'apparaissent que sur une boutique collective. */
	public function testSharedFieldsOnPersonalShop(): void {

		$eShop = $this->getOwnedShop();

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertFalse(array_key_exists('sharedGroup', $response['body']));

	}

	/**
	 * Les réglages de l'animateur ne sortent que pour lui : un participant lit la boutique collective
	 * comme son écran la lui montre, sans e-mails de suivi, ni partage de la vente, ni les clients et
	 * groupes autorisés, qui sont ceux de l'animateur. La même boutique est relue par l'animateur, pour
	 * que seul le rôle départage les deux réponses.
	 */
	public function testOwnerSettingsAreHiddenFromParticipant(): void {

		$eShop = $this->getJoinedShop();

		$settings = ['emailNewSale', 'emailEndDate', 'limitCustomers', 'limitGroups', 'sharedGroup', 'sharedExport'];

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('participant', $response['body']['role']);
		$this->assertEquals([], array_values(array_intersect($settings, array_keys($response['body']))), 'shop/{id} du participant');

		$response = $this->callApi('GET', 'shopList', get: ['ids' => [$eShop['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eShop['id']], array_column($response['body']['list'], 'id'), 'shopList rend la boutique rejointe');
		$this->assertEquals([], array_values(array_intersect($settings, array_keys($response['body']['list'][0]))), 'shopList du participant');

		$tokenInitial = \api\ApiSetting::$devAccessToken;

		try {

			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($eShop['structure']['id']);

			$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
		}

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('owner', $response['body']['role']);
		$this->assertEquals($settings, array_values(array_intersect($settings, array_keys($response['body']))), 'shop/{id} de l\'animateur');

	}

}
?>
