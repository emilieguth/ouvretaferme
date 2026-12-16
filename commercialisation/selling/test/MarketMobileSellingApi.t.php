<?php
namespace selling;

/**
 * Les clients et les ventes que lit et écrit la caisse mobile, sous le jeton officiel d'une personne
 * (`ApiData::OFFICIAL_SCOPE_PREFIXES`, main/Lime.s.php). Le vendeur du décor vend sans gérer : il fait par
 * l'API ce que la page lui permet, et chaque geste que la page réserve à qui gère la structure lui est
 * refusé (`ModuleApi::validateGesture()`, `ApiData::validateManage()` pour une lecture), puis accepté à
 * l'administrateur, pour que le refus juge le droit.
 *
 * Lancement : dev/test package=selling file=MarketMobileSellingApi
 */
class MarketMobileSellingApiTest extends MarketMobileFixtureTest {

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	/** Un client de F2, que le jeton nommant F1 ne doit pas trouver. */
	private function createCustomerForeign(): Customer {

		$eCustomer = new Customer([
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => 'Point de vente de F2 '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		$this->inStructure($eCustomer['structure'], fn() => CustomerLib::create($eCustomer));

		return $eCustomer;

	}

	public function testTheSellerListsTheCustomersOfTheStructureOnly(): void {

		$eUser = $this->getSeller(self::SELLER);

		$eCustomer = $this->getCustomerOther();
		$eCustomerForeign = $this->createCustomerForeign();

		$response = $this->callAs($eUser, 'GET', 'customerList', get: ['ids' => [$eCustomer['id'], $eCustomerForeign['id']]]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([$eCustomer['id']], array_column($response['body']['list'], 'id'), 'le client de F1 sort, celui de F2 non');

		$response = $this->callAs($eUser, 'GET', 'customerList');

		$this->assertEquals(Customer::model()->whereStructure($this->eStructure)->count(), $response['body']['count'], 'la liste compte les clients de F1, et eux seuls');

		$this->assertEquals(200, $this->callAs($eUser, 'GET', 'customer/{id}', get: ['id' => $eCustomer['id']])['status'], 'le client de F1 se lit');
		$this->assertRefused('not_found', 404, $this->callAs($eUser, 'GET', 'customer/{id}', get: ['id' => $eCustomerForeign['id']]), 'celui de F2 n\'existe pas pour ce jeton');

	}

	/**
	 * La catégorie et le nom ne suffisent pas à créer un point de vente : l'API demande chaque propriété que la
	 * création construit (`CustomerLib::getPropertiesDefault()`), les deux pays renseignés, les autres à `null`. La
	 * modification, elle, ne porte que les propriétés que nomme `properties`.
	 */
	public function testTheSellerCreatesAndUpdatesAPointOfSale(): void {

		$eUser = $this->getSeller(self::SELLER);

		$response = $this->callAs($eUser, 'POST', 'customer', body: [
			'category' => Customer::COLLECTIVE,
			'name' => 'Marché du jeudi',
		]);

		$this->assertEquals(400, $response['status'], 'la catégorie et le nom seuls ne suffisent pas');
		$this->assertEquals(
			['Customer::firstName.missing', 'Customer::lastName.missing', 'Customer::commercialName.missing', 'Customer::legalName.missing', 'Customer::deliveryCountry.missing', 'Customer::invoiceCountry.missing', 'Customer::walletEnabled.missing'],
			array_column($response['body'], 'code'),
			'il manque les autres propriétés de la création'
		);

		$response = $this->callAs($eUser, 'POST', 'customer', body: [
			'category' => Customer::COLLECTIVE,
			'name' => 'Marché du jeudi',
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => NULL,
			'legalName' => NULL,
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
			'walletEnabled' => FALSE,
		]);

		$this->assertEquals(201, $response['status'], 'le point de vente est créé : '.json_encode($response['body']));

		$eCustomer = CustomerLib::getById($response['body']['id']);

		$this->assertEquals(
			[$this->eStructure['id'], Customer::PRIVATE, Customer::COLLECTIVE, 'Marché du jeudi'],
			[$eCustomer['structure']['id'], $eCustomer['type'], $eCustomer['destination'], $eCustomer['name']],
			'un point de vente de F1'
		);

		$response = $this->callAs($eUser, 'PUT', 'customer/{id}', get: ['id' => $eCustomer['id']], body: [
			'properties' => ['name'],
			'name' => 'Marché du vendredi',
		]);

		$this->assertEquals(200, $response['status'], 'le vendeur le renomme : '.json_encode($response['body']));
		$this->assertEquals('Marché du vendredi', CustomerLib::getById($eCustomer['id'])['name']);

	}

	/** Ce que la page des clients réserve à qui gère la structure : la suppression, les groupes, les prix personnalisés. */
	public function testTheSellerDoesNotDoWhatTheCustomerPagesReserveToTheManager(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eCustomer = $this->getCustomerOther();

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'DELETE', 'customer/{id}', get: ['id' => $eCustomer['id']]), 'le vendeur ne supprime pas un client');
		$this->assertTrue(CustomerLib::getById($eCustomer['id'])->notEmpty(), 'le client est toujours là');

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'GET', 'customerGroupList'), 'ni ne lit les groupes de clients');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'GET', 'customerPriceList'), 'ni les prix personnalisés');

		$this->assertEquals(200, $this->callAs($eUserAdmin, 'GET', 'customerGroupList')['status'], 'l\'administrateur lit les groupes');
		$this->assertEquals(200, $this->callAs($eUserAdmin, 'GET', 'customerPriceList')['status'], 'et les prix personnalisés');

		$response = $this->callAs($eUserAdmin, 'DELETE', 'customer/{id}', get: ['id' => $eCustomer['id']]);

		$this->assertTrue(in_array($response['status'], [200, 204], TRUE), 'l\'administrateur supprime le client : '.json_encode($response['body']));
		$this->assertTrue(CustomerLib::getById($eCustomer['id'])->empty(), 'le client n\'est plus là');

	}

	public function testATokenServesOnlyTheScopesItWasIssuedWith(): void {

		$eUser = $this->getSeller(self::SELLER);

		\api\ApiSetting::$devScopes = self::SCOPES;

		$this->assertRefused('scope_not_allowed', 403, $this->callAs($eUser, 'GET', 'customerList'), 'un jeton émis sans les clients ne les lit pas');
		$this->assertRefused('scope_not_allowed', 403, $this->callAs($eUser, 'GET', 'saleList'), 'ni les ventes');

		\api\ApiSetting::$devScopes = [...self::SCOPES_OFFICIAL, 'commercialisation.shops:read'];

		$this->assertRefused('scope_not_allowed', 403, $this->callAs($eUser, 'GET', 'catalogList'), 'un usage hors de ceux de la caisse reste fermé, même si le client le gagnait');

	}

	public function testTheSellerReadsAndWritesTheSalesOfTheStructure(): void {

		$eUser = $this->getSeller(self::SELLER);

		$eSale = $this->createSale($this->getCustomerOther(), ['preparationStatus' => Sale::DRAFT]);
		$eItem = $this->createItem($eSale)->first();

		$response = $this->callAs($eUser, 'GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([$eItem['id']], array_column($response['body']['items'], 'id'), 'la vente sort avec sa ligne');

		$this->assertEquals(200, $this->callAs($eUser, 'GET', 'saleItem/{id}', get: ['id' => $eItem['id']])['status'], 'la ligne se lit seule');

		$response = $this->callAs($eUser, 'PUT', 'saleItem/{id}', get: ['id' => $eItem['id']], body: ['properties' => ['name'], 'name' => 'Panier du jeudi']);

		$this->assertEquals(200, $response['status'], 'le vendeur modifie la ligne : '.json_encode($response['body']));
		$this->assertEquals('Panier du jeudi', Item::model()->select(['name'])->whereId($eItem['id'])->get()['name']);

		$eSaleForeign = $this->createSale($this->createCustomerForeign(), ['structure' => \structure\StructureLib::getById(\structure\FixtureLib::F2), 'preparationStatus' => Sale::DRAFT]);

		$this->assertRefused('not_found', 404, $this->callAs($eUser, 'GET', 'sale/{id}', get: ['id' => $eSaleForeign['id']]), 'une vente de F2 n\'existe pas pour ce jeton');

	}

	/** Ce que les pages des ventes réservent à qui gère la structure, refusé au vendeur puis accepté à l'administrateur. */
	public function testTheSellerDoesNotDoWhatTheSalePagesReserveToTheManager(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eSale = $this->createSale($this->getCustomerOther(), ['preparationStatus' => Sale::CONFIRMED]);

		$this->assertEquals(200, $this->callAs($eUserSeller, 'GET', 'invoiceList')['status'], 'le vendeur lit les factures');
		$this->assertEquals(200, $this->callAs($eUserSeller, 'GET', 'paymentMethodList')['status'], 'et les moyens de paiement');

		// Un point de vente ne se facture pas (Customer::acceptInvoice()) : la facture porte une vente livrée d'un particulier
		$eSaleDelivered = $this->createSale($this->getCustomer());
		$this->createItem($eSaleDelivered);

		$invoice = [
			'customer' => $eSaleDelivered['customer']['id'],
			'sales' => [$eSaleDelivered['id']],
			'date' => date('Y-m-d'),
			'dueDate' => date('Y-m-d', strtotime('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT,
		];

		$method = ['name' => 'Chèque cadeau'];

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'POST', 'invoice', body: $invoice), 'il ne facture pas');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'POST', 'paymentMethod', body: $method), 'n\'ajoute pas de moyen de paiement');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'GET', 'sellingConfiguration'), 'ne lit pas les réglages des ventes');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PATCH', 'sale/{id}/orderForm', get: ['id' => $eSale['id']]), 'ne fait pas de bon de commande');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PATCH', 'sale/{id}/sendOrderForm', get: ['id' => $eSale['id']]), 'et ne l\'envoie pas');

		$response = $this->callAs($eUserAdmin, 'POST', 'invoice', body: $invoice);

		$this->assertEquals(201, $response['status'], 'l\'administrateur facture : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'POST', 'paymentMethod', body: $method);

		$this->assertEquals(201, $response['status'], 'ajoute un moyen de paiement : '.json_encode($response['body']));
		$this->assertEquals(200, $this->callAs($eUserAdmin, 'GET', 'sellingConfiguration')['status'], 'lit les réglages');

		$response = $this->callAs($eUserAdmin, 'PATCH', 'sale/{id}/orderForm', get: ['id' => $eSale['id']]);

		$this->assertTrue($response['status'] !== 403, 'le bon de commande ne lui est pas refusé : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'PATCH', 'sale/{id}/sendOrderForm', get: ['id' => $eSale['id']]);

		$this->assertTrue($response['status'] !== 403, 'ni son envoi : '.json_encode($response['body']));

	}

	/**
	 * Les réglages de la caisse, que la page Réglages de la caisse ne montre qu'à qui gère la structure
	 * (`sellingMarketSettings()`, commercialisation/selling/page/market.p.php).
	 */
	public function testTheSellerDoesNotWriteTheMarketSettings(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$body = ['properties' => ['marketSaleClosing', 'marketRound'], 'marketSaleClosing' => 45, 'marketRound' => TRUE];

		$getValues = fn() => Configuration::model()
			->select(['marketSaleClosing', 'marketRound'])
			->whereStructure($this->eStructure)
			->get()
			->extracts(['marketSaleClosing', 'marketRound']);

		$valuesBefore = $getValues();

		$this->assertTrue($valuesBefore !== ['marketSaleClosing' => 45, 'marketRound' => TRUE], 'le décor ne porte pas déjà les valeurs écrites');

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PUT', 'sellingConfiguration', body: $body), 'le vendeur ne règle pas la caisse');
		$this->assertEquals($valuesBefore, $getValues(), 'rien n\'est écrit');

		$response = $this->callAs($eUserAdmin, 'PUT', 'sellingConfiguration', body: $body);

		$this->assertEquals(200, $response['status'], 'l\'administrateur règle la caisse : '.json_encode($response['body']));
		$this->assertEquals([45, TRUE], [$response['body']['marketSaleClosing'], $response['body']['marketRound']], 'la réponse rend les réglages écrits');
		$this->assertEquals(['marketSaleClosing' => 45, 'marketRound' => TRUE], $getValues(), 'écrits en base');

		$response = $this->callAs($eUserAdmin, 'GET', 'marketConfiguration');

		$this->assertEquals([45, TRUE], [$response['body']['marketSaleClosing'], $response['body']['marketRound']], 'la caisse lit les réglages écrits à l\'ouverture');

	}

	/**
	 * Une structure au pays non vérifié ne règle pas sa caisse, et ce refus ne se dit qu'à qui la gère : le droit se juge
	 * avant le pays (`Configuration_0_1betaApi::load()`).
	 */
	public function testTheSellerIsRefusedBeforeTheCountry(): void {

		// Sans build() : la vérification du pays est un geste de l'administration, et le test n'éprouve que l'ordre des refus
		\structure\Structure::model()
			->whereId($this->eStructure)
			->update(['verifiedCountry' => FALSE]);

		$body = ['properties' => ['marketSaleClosing'], 'marketSaleClosing' => 45];

		$this->assertRefused('Structure::notVerified', 400, $this->callAs($this->getDecorUser(self::ADMIN), 'PUT', 'sellingConfiguration', body: $body), 'l\'administrateur lit le refus du pays');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($this->getSeller(self::SELLER), 'PUT', 'sellingConfiguration', body: $body), 'le vendeur, celui de son droit');

	}

	/**
	 * La nature d'autoconsommation et son compte de contrepartie, que la fiche du client réserve à qui
	 * gère la structure, ne s'écrivent pas par le jeton d'une personne qui ne fait que vendre.
	 *
	 * CustomerLib::getPropertiesUpdate() ne les construit que si Customer::assertAccountingNature()
	 * répond vrai, et son canManage() est pesé pour la personne du jeton, connectée par l'API : le vendeur
	 * est refusé, l'administrateur les écrit comme sur la fiche (décidé le 2026-11-29).
	 */
	public function testTheSellerDoesNotWriteTheAccountingNature(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eCustomer = CustomerLib::getById($this->getCustomer()['id']);

		$this->assertTrue($eCustomer->acceptAccountingNature(), 'la structure tient sa comptabilité et le client peut porter une nature');
		$this->assertTrue(CustomerLib::hasSelfConsumptionProductAccount($eCustomer), 'le compte de produit d\'autoconsommation est ouvert');

		$values = [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => '108',
		];

		foreach($values as $property => $value) {
			$response = $this->callAs($eUserSeller, 'PUT', 'customer/{id}', get: ['id' => $eCustomer['id']], body: ['properties' => [$property], $property => $value]);
			$this->assertRefused('property_not_allowed', 400, $response, 'vendeur : '.$property.' n\'est pas écrite');
		}

		$eCustomerAfter = Customer::model()
			->select(['accountingNature', 'accountingAccountNumber'])
			->whereId($eCustomer['id'])
			->get();

		$this->assertEquals(NULL, $eCustomerAfter['accountingNature'], 'la nature reste vide en base');
		$this->assertEquals(NULL, $eCustomerAfter['accountingAccountNumber'], 'et le compte de contrepartie aussi');

		// La nature n'est plus refusée par son nom : elle est construite, et bute sur la règle de la fiche, qui veut un
		// tiers rattaché au client, absent du décor
		$response = $this->callAs($eUserAdmin, 'PUT', 'customer/{id}', get: ['id' => $eCustomer['id']], body: ['properties' => array_keys($values)] + $values);

		$this->assertEquals([400, 'Customer::accountingNature.thirdParty'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'administrateur : la nature est construite comme sur la fiche, '.json_encode($response['body']));

	}

}
?>
