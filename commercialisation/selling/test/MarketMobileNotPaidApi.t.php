<?php
namespace selling;

/**
 * Le paiement différé d'une vente de la caisse mobile par l'API (`POST marketSale/notPaid`), qui appelle la fonction
 * du poste de caisse (`doSendNotPaid`, `MarketLib::createNotPaidFromMarketDevice()`) : la vente rendue est celle du
 * web, au nom de la personne du jeton, et un refus ne laisse rien sur le marché. Un total que le serveur ne retrouve
 * pas défait sa transaction, et celle du test avec : ce cas est dans `MarketDeviceAtomic`.
 *
 * Lancement : dev/test package=selling file=MarketMobileNotPaidApi
 */
class MarketMobileNotPaidApiTest extends MarketMobileFixtureTest {

	const KEY = '6b2e9d14-3a7c-4f58-8e1b-5c0d7a9f2e46';
	const KEY_OTHER = 'a41c7e3b-9d25-4b6f-8a0e-1f3c5d7b9e02';

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	/** Le corps par défaut : l'article du marché à 3 €, au nom de `$eCustomer`, que `$more` complète. */
	protected function getBody(Sale $eSaleMarket, Customer $eCustomer, array $more = []): array {

		return $more + [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'customer' => $eCustomer['id'],
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'total' => 300,
		];

	}

	/** Les ventes de la structure : un différé réussi sort du marché, un refus n'en écrit aucune. */
	protected function countSales(): int {
		return Sale::model()->whereStructure($this->eStructure)->count();
	}

	/** Un refus de l'API, rien d'écrit. */
	protected function assertNothingWritten(string $code, int $status, \user\User $eUser, array $body, string $case): void {

		$sales = $this->countSales();

		$this->assertRefused($code, $status, $this->callAs($eUser, 'POST', 'marketSale/notPaid', body: $body), $case);
		$this->assertEquals($sales, $this->countSales(), $case.' : aucune vente écrite');

	}

	/** Les auteurs des événements `$event` de l'historique de la vente. */
	protected function getEventUsers(Sale $eSale, string $event): array {

		return History::model()
			->select(['user'])
			->whereSale($eSale)
			->whereEvent(Event::model()->select('id')->whereFqn($event)->get())
			->getCollection()
			->getColumnCollection('user')
			->getIds();

	}

	public function testNotPaidSaleIsTheOneOfTheWeb(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eCustomer = $this->createCustomerIndividual();

		$totals = Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eSaleMarket)
			->get()
			->extracts(['marketSales', 'priceIncludingVat']);

		$response = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $this->getBody($eSaleMarket, $eCustomer));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(['id'], array_keys($response['body']), 'la réponse ne rend que la vente, qui quitte la ressource');

		$eSaleWritten = Sale::model()
			->select(['id', 'structure', 'profile', 'marketParent', 'marketDevice', 'marketSequence', 'marketSeal', 'type', 'customer', 'preparationStatus', 'priceIncludingVat', 'securedAt', 'createdBy', 'statusBy'])
			->whereId($response['body']['id'])
			->get();

		$this->assertTrue($eSaleWritten->notEmpty(), 'la vente rendue existe');
		$this->assertTrue($eSaleWritten['structure']->is($this->eStructure));
		$this->assertEquals(Sale::SALE, $eSaleWritten['profile']);
		$this->assertTrue($eSaleWritten['marketParent']->empty(), 'hors du marché');
		$this->assertTrue($eSaleWritten['marketDevice']->empty(), 'sans service');
		$this->assertEquals([NULL, NULL], [$eSaleWritten['marketSequence'], $eSaleWritten['marketSeal']], 'sans numéro ni sceau');
		$this->assertEquals(Sale::PRIVATE, $eSaleWritten['type']);
		$this->assertTrue($eSaleWritten['customer']->is($eCustomer), 'au nom du client');
		$this->assertEquals(Sale::DELIVERED, $eSaleWritten['preparationStatus']);
		$this->assertEquals(3.0, $eSaleWritten['priceIncludingVat'], 'le total vu par le vendeur');
		$this->assertTrue($eSaleWritten['securedAt'] !== NULL, 'sécurisée au passage à livrée');
		$this->assertTrue($eSaleWritten['createdBy']->is($eUserSeller), 'créée au nom de la personne du jeton');
		$this->assertTrue($eSaleWritten['statusBy']->is($eUserSeller), 'livrée au nom de la personne du jeton');
		$this->assertEquals([$eUserSeller['id']], $this->getEventUsers($eSaleWritten, 'sale-delivered'), 'l\'historique de la livraison nomme la personne du jeton');

		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSaleWritten)->count(), 'aucun règlement');
		$this->assertEquals(0, Item::model()->whereSale($eSaleWritten)->where('parent IS NOT NULL')->count(), 'les lignes quittent les articles du marché');

		$this->assertEquals($totals, Sale::model()->select(['marketSales', 'priceIncludingVat'])->whereId($eSaleMarket)->get()->extracts(['marketSales', 'priceIncludingVat']), 'les totaux du marché ne bougent pas');
		$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service n\'avance pas');

		$response = $this->callAs($eUserSeller, 'GET', 'sale/{id}', get: ['id' => $eSaleWritten['id']]);

		$this->assertEquals(200, $response['status'], 'la vente se relit par sale/{id} : '.json_encode($response['body']));

	}

	/**
	 * La sortie de caisse d'une vente en cours (`PATCH marketSale/{id}/dissociate`) passe par le même Lib que la vente
	 * différée (`MarketLib::dissociateMarketSale()`) : sa livraison porte aussi la personne du jeton, et non le compte
	 * d'API de la session.
	 */
	public function testDissociateIsSignedByThePerson(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eCustomer = $this->createCustomerIndividual();

		$create = $this->callAs($eUserSeller, 'POST', 'marketSale', body: ['market' => $eSaleMarket['id']]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$customer = $this->callAs($eUserSeller, 'PATCH', 'marketSale/{id}/customer', get: ['id' => $create['body']['id']], body: ['customer' => $eCustomer['id']]);

		$this->assertEquals(200, $customer['status'], json_encode($customer['body']));

		$dissociate = $this->callAs($eUserSeller, 'PATCH', 'marketSale/{id}/dissociate', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $dissociate['status'], json_encode($dissociate['body']));

		$eSale = Sale::model()
			->select(['id', 'preparationStatus', 'statusBy'])
			->whereId($create['body']['id'])
			->get();

		$this->assertEquals(Sale::DELIVERED, $eSale['preparationStatus']);
		$this->assertTrue($eSale['statusBy']->is($eUserSeller), 'livrée au nom de la personne du jeton');
		$this->assertEquals([$eUserSeller['id']], $this->getEventUsers($eSale, 'sale-delivered'), 'l\'historique de la livraison nomme la personne du jeton');

	}

	/** Le client n'a aucune tolérance : absent ou d'une autre structure, il est refusé, sans rien écrire. */
	public function testCustomerIsRequired(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eCustomerForeign = Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eCustomerForeign->notEmpty(), 'un client d\'une autre structure que celle du test') === FALSE) {
			return;
		}

		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual());
		unset($body['customer']);

		$this->assertNothingWritten('Sale::customer.required', 400, $eUserSeller, $body, 'client absent');
		$this->assertNothingWritten('Sale::customer.required', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomerForeign), 'client d\'une autre structure');
		$this->assertNothingWritten('Sale::customer.marketPro', 400, $eUserSeller, $this->getBody($eSaleMarket, $this->createCustomerIndividual(['type' => Customer::PRO, 'commercialName' => 'Caisse Pro '.uniqid()])), 'client professionnel');

	}

	/** Une vente que le serveur ne recalcule pas, ou qui porte un encaissement, est refusée avant toute écriture. */
	public function testSaleIsJudged(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eCustomer = $this->createCustomerIndividual();

		$body = $this->getBody($eSaleMarket, $eCustomer);
		$body['items'][0]['price'] = 301;

		$this->assertNothingWritten('Sale::market.notPaidMismatch', 400, $eUserSeller, $body, 'ligne qui ne se recalcule pas');
		$this->assertNothingWritten('Sale::market.notPaidForm', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['payments' => [['method' => $this->getMethod()['id'], 'amount' => 300]]]), 'un règlement');
		$this->assertNothingWritten('Sale::market.notPaidTotal', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['total' => -1]), 'total négatif');

	}

	/** Le service se cherche au nom de la personne du jeton : celui d'un autre ne lui ouvre pas le marché. */
	public function testServiceOfThePerson(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eCustomer = $this->createCustomerIndividual();

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->assertNothingWritten('market_device_no_service', 412, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer), 'sans service');

		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, $eUserAdmin);

		$this->assertNothingWritten('market_device_no_service', 412, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['key' => self::KEY_OTHER]), 'le service d\'un autre compte');

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);
		$this->returnService($eMarketDevice, 0);

		$this->assertNothingWritten('MarketDevice::key.returned', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer), 'service rendu');

	}

	public function testMarketIsJudged(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eCustomer = $this->createCustomerIndividual();

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$body = $this->getBody($eSaleMarket, $eCustomer);
		unset($body['market']);

		$this->assertNothingWritten('missing_market', 400, $eUserSeller, $body, 'sans marché');
		$this->assertNothingWritten('unknown_market', 404, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['market' => $eSaleMarket['id'].'abc']), 'marché illisible');

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$eSaleMarketForeign = $this->createMarketForeign($eStructureForeign, self::KEY_OTHER);

		$this->assertNothingWritten('unknown_market', 404, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['market' => $eSaleMarketForeign['id']]), 'marché d\'une autre structure');

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$this->assertNothingWritten('market_not_selling', 412, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer), 'marché clôturé');

	}

	/** Une clé d'envoi neuve, tirée comme l'appareil la tire : deux lancements du test ne se gênent pas sur l'index unique. */
	protected function getNotPaidKey(): string {
		return bin2hex(random_bytes(16));
	}

	protected function countNotPaidKeys(string $notPaidKey): int {
		return MarketDeviceNotPaid::model()->whereKey($notPaidKey)->count();
	}

	/**
	 * Le même envoi renvoyé sous la même clé rend la réponse du premier, en 200, sans seconde vente ni seconde clé, et
	 * encore après la clôture du marché, que l'appareil ne sait pas avoir reçu son premier envoi.
	 */
	public function testNotPaidKeyAnswersTheFirstSendingAgain(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$notPaidKey = $this->getNotPaidKey();
		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual(), ['notPaidKey' => $notPaidKey]);

		$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals(201, $first['status'], json_encode($first['body']));
		$this->assertEquals(['id', 'notPaidKey'], array_keys($first['body']), 'la vente et la clé reçue');
		$this->assertEquals($notPaidKey, $first['body']['notPaidKey'], 'la clé redite telle qu\'elle est reçue');

		$this->assertEquals(1, $this->countNotPaidKeys($notPaidKey), 'une clé posée');
		$this->assertTrue(MarketDeviceNotPaid::model()->select('sale')->whereKey($notPaidKey)->get()['sale']->is(new Sale(['id' => $first['body']['id']])), 'la clé nomme la vente du premier envoi');

		$sales = $this->countSales();

		$again = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals([200, $first['body']], [$again['status'], $again['body']], 'le renvoi rend la réponse du premier');
		$this->assertEquals($sales, $this->countSales(), 'aucune seconde vente');
		$this->assertEquals(1, $this->countNotPaidKeys($notPaidKey), 'aucune seconde clé');

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$closed = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals([200, $first['body']], [$closed['status'], $closed['body']], 'le renvoi après la clôture rend encore la réponse du premier');
		$this->assertEquals($sales, $this->countSales(), 'aucune vente après la clôture');

	}

	/**
	 * La même clé sous un autre contenu, sur un autre marché ou par une autre personne est un autre envoi : 409, rien
	 * d'écrit, et la vente du premier reste seule sous la clé.
	 */
	public function testNotPaidKeyRefusesAnotherSending(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eSaleMarketOther = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarketOther, self::KEY, NULL, $eUserSeller);

		$eCustomer = $this->createCustomerIndividual();

		$notPaidKey = $this->getNotPaidKey();

		$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => $notPaidKey]));

		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$cases = [
			'un autre client' => [$eUserSeller, $this->getBody($eSaleMarket, $this->createCustomerIndividual(), ['notPaidKey' => $notPaidKey])],
			'un autre total' => [$eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => $notPaidKey, 'discountValue' => 100, 'total' => 200])],
			'un autre marché' => [$eUserSeller, $this->getBody($eSaleMarketOther, $eCustomer, ['notPaidKey' => $notPaidKey])],
			'une autre personne' => [$eUserAdmin, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => $notPaidKey])],
		];

		foreach($cases as $case => [$eUser, $body]) {

			$sales = $this->countSales();

			$response = $this->callAs($eUser, 'POST', 'marketSale/notPaid', body: $body);

			$this->assertRefused('key_conflict', 409, $response, $case);
			$this->assertFalse(array_key_exists('id', $response['body']), $case.' : aucune vente rendue');
			$this->assertEquals($sales, $this->countSales(), $case.' : aucune vente écrite');

		}

		$this->assertEquals(1, $this->countNotPaidKeys($notPaidKey), 'la clé du premier envoi reste seule');

	}

	/**
	 * Ce qui a changé depuis le premier envoi ne se rejuge pas au renvoi : service rendu, client désactivé ou vente
	 * annulée, le renvoi rend la vente du premier, en 200, et n'écrit rien.
	 */
	public function testNotPaidKeyAnswersAfterTheStateChanged(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$changes = [
			'service rendu' => fn(MarketDevice $eMarketDevice, Customer $eCustomer, int $sale) => $this->returnService($eMarketDevice, 0),
			'client désactivé' => fn(MarketDevice $eMarketDevice, Customer $eCustomer, int $sale) => $this->disableCustomer($eCustomer),
			'vente annulée' => fn(MarketDevice $eMarketDevice, Customer $eCustomer, int $sale) => $this->cancelSale($sale),
		];

		foreach($changes as $case => $change) {

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
			$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);
			$eCustomer = $this->createCustomerIndividual();

			$body = $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => $this->getNotPaidKey()]);

			$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

			$this->assertEquals(201, $first['status'], $case.' : '.json_encode($first['body']));

			$change($eMarketDevice, $eCustomer, $first['body']['id']);

			$sales = $this->countSales();

			$again = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

			$this->assertEquals([200, $first['body']], [$again['status'], $again['body']], $case.' : le renvoi rend la réponse du premier');
			$this->assertEquals($sales, $this->countSales(), $case.' : aucune vente écrite');

		}

	}

	/** Annule la vente différée `$sale` comme la page le fait : sécurisée, elle ne se supprime pas. */
	protected function cancelSale(int $sale): void {

		$fw = new \FailWatch();

		$eSale = SaleLib::getById($sale);
		$eSale->build(['preparationStatus'], ['preparationStatus' => Sale::CANCELED], new \PropertyList('update'));

		SaleLib::update($eSale, ['preparationStatus']);

		$this->assertTrue($fw->ok(), 'la vente est annulée : '.json_encode($fw->get()));

	}

	/**
	 * La même personne, membre de deux structures, renvoie le même corps et la même clé sur le marché de la seconde,
	 * sous le jeton de celle-ci : 409, et rien de la première dans la réponse. Défense en profondeur : la structure et
	 * le marché de l'empreinte jugent chacun, ce test ne rougit que si les deux comparaisons sont retirées ensemble.
	 */
	public function testOtherStructureIsAConflict(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		// Hors build() : le décor veut exactement ce rôle de vente seule, que le formulaire des rôles ne pose pas ainsi
		$eRoleForeign = new \structure\Role([
			'name' => 'zzTest caisse',
			'fqn' => NULL,
			'structure' => $eStructureForeign,
			'admin' => FALSE,
			'planning' => \structure\Role::DENIED,
			'selling' => TRUE,
		]);

		\structure\RoleLib::create($eRoleForeign);

		// Hors build(), comme le pose InviteLib::accept()
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUserSeller,
			'structure' => $eStructureForeign,
			'role' => $eRoleForeign,
			'status' => \structure\Member::IN,
		]));

		// Les adhésions de la personne se mémoïsent pour la requête (`MemberLib::getActiveByUser()`), et le premier
		// service les a lues avant celle de F2 : une requête de l'API les relit, comme la suivante les relirait
		\structure\MemberLib::clearCache();

		$eSaleMarketForeign = $this->createMarket(['structure' => $eStructureForeign, 'preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarketForeign, self::KEY, NULL, $eUserSeller);

		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual(), ['notPaidKey' => $this->getNotPaidKey()]);

		$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$sales = Sale::model()->whereStructure($eStructureForeign)->count();

		$foreign = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: ['market' => $eSaleMarketForeign['id']] + $body, structure: $eStructureForeign['id']);

		$this->assertRefused('key_conflict', 409, $foreign, 'la même clé dans une autre structure');
		$this->assertFalse(str_contains(json_encode($foreign['body']), (string)$first['body']['id']), 'rien de la vente de la première structure');
		$this->assertEquals($sales, Sale::model()->whereStructure($eStructureForeign)->count(), 'aucune vente dans la seconde');

	}

	/**
	 * La clé d'API personnelle agit sous l'administrateur qui l'a créée : la clé posée sous le jeton d'un vendeur, et
	 * renvoyée avec le même corps sous cette clé d'API, est un autre envoi.
	 */
	public function testApiKeyIsAnotherPerson(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);
		$this->takeService($eSaleMarket, self::KEY_OTHER);

		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual(), ['notPaidKey' => $this->getNotPaidKey()]);

		$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$sales = $this->countSales();

		$response = $this->callApi('POST', 'marketSale/notPaid', $body);

		$this->assertRefused('key_conflict', 409, $response, 'sous la clé d\'API de l\'administrateur');
		$this->assertFalse(array_key_exists('id', $response['body']), 'aucune vente rendue');
		$this->assertEquals($sales, $this->countSales(), 'aucune vente écrite');

	}

	/** Sans clé, rien ne change : le même envoi renvoyé crée une seconde vente, et la réponse ne porte que la vente. */
	public function testWithoutNotPaidKeyEachSendingCreatesASale(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual());

		$sales = $this->countSales();
		$keys = MarketDeviceNotPaid::model()->whereStructure($this->eStructure)->count();

		$first = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);
		$second = $this->callAs($eUserSeller, 'POST', 'marketSale/notPaid', body: $body);

		$this->assertEquals([201, 201], [$first['status'], $second['status']], json_encode([$first['body'], $second['body']]));
		$this->assertEquals([['id'], ['id']], [array_keys($first['body']), array_keys($second['body'])], 'ni clé ni rien d\'autre que la vente');
		$this->assertTrue($first['body']['id'] !== $second['body']['id'], 'deux ventes');
		$this->assertEquals($sales + 2, $this->countSales());
		$this->assertEquals($keys, MarketDeviceNotPaid::model()->whereStructure($this->eStructure)->count(), 'aucune clé posée');

	}

	/** Une clé qui n'a pas la forme de celle que l'appareil tire est refusée avant toute écriture. */
	public function testNotPaidKeyIsJudged(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$eCustomer = $this->createCustomerIndividual();

		$keys = MarketDeviceNotPaid::model()->whereStructure($this->eStructure)->count();

		$this->assertNothingWritten('MarketDeviceNotPaid::key.hex', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => strtoupper($this->getNotPaidKey())]), 'majuscules');
		$this->assertNothingWritten('MarketDeviceNotPaid::key.hex', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => substr($this->getNotPaidKey(), 2).'zz']), 'une lettre qui n\'est pas hexadécimale');
		$this->assertNothingWritten('MarketDeviceNotPaid::key.check', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => substr($this->getNotPaidKey(), 1)]), '31 caractères');
		$this->assertNothingWritten('MarketDeviceNotPaid::key.string', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => 12345678]), 'un nombre');
		$this->assertNothingWritten('MarketDeviceNotPaid::key.required', 400, $eUserSeller, $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => NULL]), 'null, que l\'appareil croit être une clé');

		$this->assertEquals($keys, MarketDeviceNotPaid::model()->whereStructure($this->eStructure)->count(), 'aucune clé posée');

	}

	/**
	 * Le poste de caisse du web passe par la même fonction (`doSendNotPaid`) : la clé portée dans la vente rend la vente
	 * du premier envoi, et la même clé sous un autre contenu est refusée sous son nom.
	 */
	public function testWebSendingTakesTheNotPaidKey(): void {

		$eUser = $this->getAdmin();

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUser);

		$eCustomer = $this->createCustomerIndividual();

		$notPaidKey = $this->getNotPaidKey();

		$body = $this->getBody($eSaleMarket, $eCustomer, ['notPaidKey' => $notPaidKey]);
		unset($body['market']);

		$send = fn(array $body) => $this->executePage('doSendNotPaid', ['market' => $eSaleMarket['id'], 'sale' => json_encode($body)], $eUser);
		$getSale = fn(\Action $action) => new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eSale['id'];

		$first = $send($body);

		$this->assertTrue($first instanceof \ViewAction, 'premier envoi reçu : '.get_class($first));

		$sales = $this->countSales();

		$again = $send($body);

		$this->assertTrue($again instanceof \ViewAction, 'renvoi reçu : '.get_class($again));
		$this->assertEquals($getSale($first), $getSale($again), 'le renvoi rend la vente du premier');
		$this->assertEquals($sales, $this->countSales(), 'aucune seconde vente');

		$conflict = $send(['customer' => $this->createCustomerIndividual()['id']] + $body);

		$this->assertTrue($conflict instanceof \FailAction, 'la même clé sous un autre client est refusée : '.get_class($conflict));
		$this->assertEquals(
			['MarketDeviceNotPaid::keyConflict'],
			array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($conflict)->get(), 1),
			'refusée sous son nom'
		);
		$this->assertEquals($sales, $this->countSales(), 'aucune vente écrite');

	}

	/** Le droit de la page du poste de caisse : une personne qui ne vend pas ne met rien en paiement différé. */
	public function testOnlyASellerSends(): void {

		$eUser = $this->getDecorUser(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, $eUser);

		$this->assertNothingWritten('user_not_allowed', 403, $eUser, $this->getBody($eSaleMarket, $this->createCustomerIndividual()), 'qui n\'a pas le droit de vente');

	}

}
?>
