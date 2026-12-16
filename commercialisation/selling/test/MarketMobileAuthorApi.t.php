<?php
namespace selling;

/**
 * Qui signe ce que la caisse mobile écrit sous le jeton officiel d'une personne (`ApiData::OFFICIAL_SCOPE_PREFIXES`,
 * main/Lime.s.php). Un jeton obtenu par OAuth connecte sa personne (`ApiData::getUserActing()`) : une colonne d'auteur
 * remplie par défaut (`SPECIAL(user)`, `ConnectionLib::getOnline()`) et une ligne d'historique sans auteur passé la
 * portent, sur chaque route d'écriture de ces usages. Le ticket passe encore la personne au Lib, qui l'emploie aussi
 * depuis le poste de caisse du web, sous un autre compte que celui en ligne.
 *
 * L'inventaire range chaque route d'écriture de ces usages :
 * - PLAYED, jouée ici, ses auteurs relus en base ;
 * - LIB, éprouvée ici par le Lib que la route appelle, la route ne faisant que lui passer la personne : le ticket
 *   rend un PDF, qu'un test ne rend pas ;
 * - READ, signée d'après la lecture du code, citée en commentaire ;
 * - le nom d'un autre test, qui relit déjà ses auteurs ;
 * - NONE, la route n'écrit ni colonne d'auteur ni ligne d'historique.
 *
 * Lancement : dev/test package=selling file=MarketMobileAuthorApi
 */
class MarketMobileAuthorApiTest extends MarketMobileFixtureTest {

	const PLAYED = 'played';
	const LIB = 'lib';
	const READ = 'read';
	const NONE = 'none';

	const KEY = '3f9a2c7e-5b14-4d8e-9a6f-0c2e8b4d1f37';

	const EMAIL = 'zztest.auteur.api@example.org';

	const ROUTES = [
		'commercialisation.market' => [
			'POST market' => self::PLAYED,
			'DELETE market/{id}' => self::NONE,
			'PATCH market/{id}/confirm' => self::PLAYED,
			'PATCH market/{id}/draft' => self::PLAYED,
			'PATCH market/{id}/open' => self::PLAYED,
			'PATCH market/{id}/close' => self::PLAYED,
			'PATCH market/{id}/prices' => self::NONE,
			'POST marketDevice' => 'MarketMobileApi',
			'PATCH marketDevice/{id}/return' => self::PLAYED,
			'PATCH marketDevice/{id}/lost' => 'MarketMobileLostApi',
			// MarketDevice_0_1beta.a.php, replacePayment : `PaymentMarketLib::replaceMethod()` reçoit la personne du
			// jeton, qui signe `payment-method-replaced` (PaymentMarket.l.php, `HistoryLib::createByElement(…, $eUser, …)`)
			'PATCH marketDevice/{id}/replacePayment' => self::READ,
			'POST marketSale' => self::PLAYED,
			'DELETE marketSale/{id}' => self::NONE,
			'PATCH marketSale/{id}/customer' => self::PLAYED,
			'PATCH marketSale/{id}/discount' => self::NONE,
			'PATCH marketSale/{id}/dissociate' => 'MarketMobileNotPaidApi',
			'PATCH marketSale/{id}/pay' => self::PLAYED,
			'PATCH marketSale/{id}/payment' => self::PLAYED,
			'DELETE marketSale/{id}/payment' => self::NONE,
			'PATCH marketSale/{id}/round' => self::NONE,
			'PATCH marketSale/{id}/ticket' => self::LIB,
			'POST marketSale/notPaid' => 'MarketMobileNotPaidApi',
			'POST marketSaleItem' => self::NONE,
			'DELETE marketSaleItem/{id}' => self::NONE,
			// MarketSaleUnsealed_0_1beta.a.php : la déclaration et sa reprise à la main passent la personne du jeton à
			// `MarketDeviceSetAsideLib`, qui pose `user` et `handledBy`
			'POST marketSaleUnsealed' => self::READ,
			'POST marketSaleUnsealed/{id}/manual' => self::READ,
		],
		'commercialisation.customers' => [
			// `walletEnabled` à la création ouvre la cagnotte (CustomerLib::create(), WalletLib::enable())
			'POST customer' => self::PLAYED,
			'PUT customer/{id}' => self::NONE,
			'DELETE customer/{id}' => self::NONE,
			'POST customerGroup' => self::NONE,
			'PUT customerGroup/{id}' => self::NONE,
			'DELETE customerGroup/{id}' => self::NONE,
			'POST customerPrice' => self::NONE,
			'PUT customerPrice/{id}' => self::NONE,
			'DELETE customerPrice/{id}' => self::NONE,
		],
		'commercialisation.sales' => [
			'POST invoice' => self::PLAYED,
			'POST invoice/deposit' => self::PLAYED,
			'PUT invoice/{id}' => self::NONE,
			'DELETE invoice/{id}' => self::NONE,
			'PATCH invoice/{id}/cancel' => self::PLAYED,
			'PATCH invoice/{id}/confirm' => self::NONE,
			'PATCH invoice/{id}/neverPaid' => self::NONE,
			'PATCH invoice/{id}/payments' => self::PLAYED,
			'PATCH invoice/{id}/regenerate' => self::NONE,
			'PATCH invoice/{id}/remind' => self::NONE,
			'PATCH invoice/{id}/send' => self::PLAYED,
			'POST paymentMethod' => self::NONE,
			'PUT paymentMethod/{id}' => self::NONE,
			'DELETE paymentMethod/{id}' => self::NONE,
			'POST sale' => self::PLAYED,
			'PUT sale/{id}' => self::NONE,
			'DELETE sale/{id}' => self::NONE,
			'PATCH sale/{id}/addProducts' => self::NONE,
			'PATCH sale/{id}/draft' => self::PLAYED,
			'PATCH sale/{id}/confirm' => self::PLAYED,
			'PATCH sale/{id}/prepare' => self::PLAYED,
			'PATCH sale/{id}/deliver' => self::PLAYED,
			'PATCH sale/{id}/cancel' => self::PLAYED,
			// L'historique du changement de client n'est écrit que pour une vente de caisse scellée
			// (`SaleLib::updateCustomer()`), que cette route refuse
			'PATCH sale/{id}/customer' => self::NONE,
			'PATCH sale/{id}/deliveryNote' => self::NONE,
			'PATCH sale/{id}/sendDeliveryNote' => self::NONE,
			'PATCH sale/{id}/orderForm' => self::NONE,
			'PATCH sale/{id}/sendOrderForm' => self::NONE,
			'PATCH sale/{id}/neverPaid' => self::NONE,
			'PATCH sale/{id}/payments' => self::PLAYED,
			'POST saleItem' => self::NONE,
			'PUT saleItem/{id}' => self::NONE,
			'DELETE saleItem/{id}' => self::NONE,
			'PUT sellingConfiguration' => self::NONE,
		],
		'commercialisation.products' => [
			'POST composition' => self::PLAYED,
			'PUT composition/{id}' => self::NONE,
			'DELETE composition/{id}' => self::NONE,
			'PATCH composition/{id}/addProducts' => self::NONE,
			'POST compositionItem' => self::NONE,
			'PUT compositionItem/{id}' => self::NONE,
			'DELETE compositionItem/{id}' => self::NONE,
			'POST product' => self::NONE,
			'PUT product/{id}' => self::NONE,
			'DELETE product/{id}' => self::NONE,
			// La photo est un média, dont `media\Media.user` n'est pas une colonne d'auteur de l'écriture
			'PUT product/{id}/vignette' => self::NONE,
			'DELETE product/{id}/vignette' => self::NONE,
			'PATCH product/{id}/enableStock' => self::NONE,
			'PATCH product/{id}/disableStock' => self::NONE,
			'PATCH product/{id}/stock' => self::PLAYED,
			'POST productCategory' => self::NONE,
			'PUT productCategory/{id}' => self::NONE,
			'DELETE productCategory/{id}' => self::NONE,
			'POST unit' => self::NONE,
			'PUT unit/{id}' => self::NONE,
			'DELETE unit/{id}' => self::NONE,
		],
		'production.library' => [
			'POST plant' => self::NONE,
			'PUT plant/{id}' => self::NONE,
			'DELETE plant/{id}' => self::NONE,
			'PUT plant/{id}/vignette' => self::NONE,
			'DELETE plant/{id}/vignette' => self::NONE,
			'POST plantSize' => self::NONE,
			'PUT plantSize/{id}' => self::NONE,
			'DELETE plantSize/{id}' => self::NONE,
			'POST plantVariety' => self::NONE,
			'PUT plantVariety/{id}' => self::NONE,
			'DELETE plantVariety/{id}' => self::NONE,
			'POST supplier' => self::NONE,
			'PUT supplier/{id}' => self::NONE,
			'DELETE supplier/{id}' => self::NONE,
		],
	];

	private ?array $devSendOnly = NULL;
	private array $hashes = [];

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	public function tearDown(): void {

		if($this->devSendOnly !== NULL) {
			\mail\MailSetting::$devSendOnly = $this->devSendOnly;
			$this->devSendOnly = NULL;
		}

		\util\CurlLib::setLocked(FALSE);

		// Le fichier du PDF s'écrit dans le stockage, que l'annulation de la transaction ne retire pas
		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\PdfContentUi()->getBasenameByHash($hash));
		}

		$this->hashes = [];

		parent::tearDown();

	}

	/** Chaque route d'écriture ouverte au jeton officiel est rangée, et l'inventaire n'en nomme aucune autre. */
	public function testRoutesInventory(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			\ApiRoute::setVersion('0.1beta');

			foreach(\dev\ApiDocLib::getExposedModules() as $module) {
				\ApiRoute::expose($module);
			}

			$declared = $property->getValue();

		} finally {
			$property->setValue(NULL, $routes);
		}

		$found = [];

		foreach($declared as $requestMethod => $routesForMethod) {

			if($requestMethod === 'GET') {
				continue;
			}

			foreach($routesForMethod as $route => $routeInfo) {

				[$usage] = explode(':', $routeInfo['scope']);

				if(array_key_exists($usage, self::ROUTES)) {
					$found[$usage][] = $requestMethod.' '.$route;
				}

			}

		}

		$this->assertEquals(array_keys(self::ROUTES), array_values(array_filter(
			array_map(fn(string $prefix) => rtrim($prefix, ':'), \ApiData::OFFICIAL_SCOPE_PREFIXES),
			fn(string $usage) => array_key_exists($usage, self::ROUTES)
		)), 'l\'inventaire suit les usages du jeton officiel');

		foreach(self::ROUTES as $usage => $kinds) {

			$expected = array_keys($kinds);
			sort($expected);

			$routesFound = $found[$usage] ?? [];
			sort($routesFound);

			$this->assertEquals($expected, $routesFound, 'les routes d\'écriture de '.$usage.' ouvertes au jeton officiel');

		}

	}

	/**
	 * Le marché, de son brouillon à sa clôture, avec une vente encaissée en ligne et un panier vide annulé à la
	 * clôture.
	 */
	public function testTheMarketIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getSeller(self::SELLER);

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'POST', 'market', body: [
			'customer' => $this->getCustomerOther()['id'],
			'deliveredAt' => \Clock::date(),
			'source' => 'sale-direct',
			'catalogs' => [],
			'productsList' => [$this->getItemBody()],
			'preparationStatus' => Sale::DRAFT,
		]);

		$this->assertEquals(201, $response['status'], 'POST market : '.json_encode($response['body']));

		$market = $response['body']['id'];

		$this->assertSaleSignedBy($eUser, $market, ['createdBy', 'statusBy'], 'POST market');
		$this->assertHistorySignedBy($eUser, $after, ['sale-created', 'sale-draft'], 'POST market');

		foreach([['confirm', 'sale-confirmed'], ['draft', 'sale-draft'], ['confirm', 'sale-confirmed'], ['open', 'sale-selling']] as [$action, $event]) {

			$route = 'market/{id}/'.$action;

			$after = $this->getLastHistory();

			$this->resetStatusBy($market);

			$response = $this->callAs($eUser, 'PATCH', $route, get: ['id' => $market]);

			$this->assertEquals(200, $response['status'], 'PATCH '.$route.' : '.json_encode($response['body']));
			$this->assertSaleSignedBy($eUser, $market, ['statusBy'], 'PATCH '.$route);
			$this->assertHistorySignedBy($eUser, $after, [$event], 'PATCH '.$route);

		}

		// Une vente encaissée en ligne, et un panier resté vide que la clôture annule
		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'POST', 'marketSale', body: ['market' => $market]);

		$this->assertEquals(201, $response['status'], 'POST marketSale en ligne : '.json_encode($response['body']));

		$sale = $response['body']['id'];

		$this->assertSaleSignedBy($eUser, $sale, ['createdBy', 'statusBy'], 'POST marketSale en ligne');
		$this->assertHistorySignedBy($eUser, $after, ['sale-created', 'sale-draft'], 'POST marketSale en ligne');

		$item = $this->callAs($eUser, 'GET', 'market/{id}', get: ['id' => $market])['body']['items'][0];

		$this->assertEquals(201, $this->callAs($eUser, 'POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL,
		])['status'], 'la vente porte une ligne');

		$this->assertEquals(200, $this->callAs($eUser, 'PATCH', 'marketSale/{id}/payment', get: ['id' => $sale], body: [
			'method' => \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first()['id'],
		])['status'], 'et un règlement');

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(200, $response['status'], 'PATCH marketSale/{id}/pay : '.json_encode($response['body']));
		$this->assertSaleSignedBy($eUser, $sale, ['statusBy'], 'PATCH marketSale/{id}/pay');
		$this->assertHistorySignedBy($eUser, $after, ['sale-delivered'], 'PATCH marketSale/{id}/pay');

		$basket = $this->callAs($eUser, 'POST', 'marketSale', body: ['market' => $market])['body']['id'];

		$this->resetStatusBy($basket);

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'PATCH', 'market/{id}/close', get: ['id' => $market], body: ['marketDevices' => []]);

		$this->assertEquals(200, $response['status'], 'PATCH market/{id}/close : '.json_encode($response['body']));
		$this->assertSaleSignedBy($eUser, $market, ['statusBy', 'closedBy'], 'PATCH market/{id}/close, le marché');
		$this->assertSaleSignedBy($eUser, $sale, ['closedBy'], 'PATCH market/{id}/close, la vente encaissée');
		$this->assertSaleSignedBy($eUser, $basket, ['statusBy'], 'PATCH market/{id}/close, le panier vide annulé');
		$this->assertHistorySignedBy($eUser, $after, ['sale-delivered', 'sale-canceled'], 'PATCH market/{id}/close');

	}

	/**
	 * La vente qu'un poste envoie, son client changé puis son ticket envoyé, et le service rendu. Le ticket passe par le
	 * Lib que la route appelle, sans son PDF.
	 */
	public function testTheSaleOfADeviceIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getSeller(self::SELLER);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, eUser: $eUser);

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		]));

		$this->assertEquals(201, $response['status'], 'POST marketSale d\'un poste : '.json_encode($response['body']));

		$sale = $response['body']['id'];

		$this->assertSaleSignedBy($eUser, $sale, ['createdBy', 'statusBy'], 'POST marketSale d\'un poste');
		$this->assertHistorySignedBy($eUser, $after, ['sale-created', 'sale-delivered'], 'POST marketSale d\'un poste');

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'PATCH', 'marketSale/{id}/customer', get: ['id' => $sale], body: [
			'customer' => $this->createCustomerIndividual()['id'],
		]);

		$this->assertEquals(200, $response['status'], 'PATCH marketSale/{id}/customer : '.json_encode($response['body']));
		$this->assertHistorySignedBy($eUser, $after, ['sale-customer-changed'], 'PATCH marketSale/{id}/customer');

		$after = $this->getLastHistory();

		$this->assertTrue(MarketLib::sendTicketContent(SaleLib::getById($sale), self::EMAIL, NULL, $eUser), 'le ticket part');

		$this->assertSaleSignedBy($eUser, $sale, ['closedBy'], 'PATCH marketSale/{id}/ticket, par le Lib');
		$this->assertHistorySignedBy($eUser, $after, ['sale-ticket-sent'], 'PATCH marketSale/{id}/ticket, par le Lib');

		$response = $this->callAs($eUser, 'PATCH', 'marketDevice/{id}/return', get: ['id' => $eMarketDevice['id']], body: ['sequence' => 1, 'pending' => 0]);

		$this->assertEquals(200, $response['status'], 'PATCH marketDevice/{id}/return : '.json_encode($response['body']));

		$eMarketDeviceReturned = MarketDevice::model()
			->select(['returnedBy'])
			->whereId($eMarketDevice['id'])
			->get();

		$this->assertTrue($eMarketDeviceReturned['returnedBy']->is($eUser), 'PATCH marketDevice/{id}/return : returnedBy');

	}

	/** Une vente hors caisse créée puis menée de brouillon à livrée, une autre annulée, et une composition créée. */
	public function testTheSaleIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getSeller(self::SELLER);

		$after = $this->getLastHistory();

		$sale = $this->postSale($eUser);

		$this->assertSaleSignedBy($eUser, $sale, ['createdBy', 'statusBy'], 'POST sale');
		$this->assertHistorySignedBy($eUser, $after, ['sale-created', 'sale-draft'], 'POST sale');

		$after = $this->getLastHistory();

		// Un panier n'est le produit d'aucune espèce ni d'aucune unité : c'est le contenant que ses compositions remplissent
		$response = $this->callAs($eUser, 'POST', 'composition', body: [
			'product' => $this->createProduct('Panier de la caisse', [
				'profile' => \product\Product::COMPOSITION,
				'plant' => NULL,
				'unit' => NULL,
				'private' => TRUE,
				'privatePrice' => 12.0,
				'pro' => FALSE,
				'proPrice' => NULL,
			])['id'],
			'deliveredAt' => date('Y-m-d', \Clock::shift('+7 days')),
			'productsList' => [$this->getItemBody()],
		]);

		$this->assertEquals(201, $response['status'], 'POST composition : '.json_encode($response['body']));
		$this->assertSaleSignedBy($eUser, $response['body']['id'], ['createdBy', 'statusBy'], 'POST composition');
		$this->assertHistorySignedBy($eUser, $after, ['sale-created'], 'POST composition');

		foreach(['confirm' => 'sale-confirmed', 'draft' => 'sale-draft', 'prepare' => 'sale-prepared', 'deliver' => 'sale-delivered'] as $action => $event) {

			$route = 'sale/{id}/'.$action;

			$after = $this->getLastHistory();

			$this->resetStatusBy($sale);

			$response = $this->callAs($eUser, 'PATCH', $route, get: ['id' => $sale]);

			$this->assertEquals(200, $response['status'], 'PATCH '.$route.' : '.json_encode($response['body']));
			$this->assertSaleSignedBy($eUser, $sale, ['statusBy'], 'PATCH '.$route);
			$this->assertHistorySignedBy($eUser, $after, [$event], 'PATCH '.$route);

		}

		// Une vente s'annule confirmée, pas en brouillon
		$sale = $this->postSale($eUser);

		$this->assertEquals(200, $this->callAs($eUser, 'PATCH', 'sale/{id}/confirm', get: ['id' => $sale])['status'], 'la vente à annuler est confirmée');

		$this->resetStatusBy($sale);

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'PATCH', 'sale/{id}/cancel', get: ['id' => $sale]);

		$this->assertEquals(200, $response['status'], 'PATCH sale/{id}/cancel : '.json_encode($response['body']));
		$this->assertSaleSignedBy($eUser, $sale, ['statusBy'], 'PATCH sale/{id}/cancel');
		$this->assertHistorySignedBy($eUser, $after, ['sale-canceled'], 'PATCH sale/{id}/cancel');

	}

	/** La facture d'une vente livrée, et la facture d'acompte d'un règlement encaissé d'avance. */
	public function testTheInvoiceCreationIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getDecorUser(self::ADMIN);

		$eCustomer = $this->createCustomerIndividual();

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'POST', 'invoice', body: [
			'customer' => $eCustomer['id'],
			'sales' => [$this->postSaleToInvoice($eUser, $eCustomer, Sale::DELIVERED)],
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('+30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT,
		]);

		$this->assertEquals(201, $response['status'], 'POST invoice : '.json_encode($response['body']));
		$this->assertHistorySignedBy($eUser, $after, ['invoice-created'], 'POST invoice');

		$sale = $this->postSaleToInvoice($eUser, $eCustomer, Sale::CONFIRMED);

		$response = $this->callAs($eUser, 'PATCH', 'sale/{id}/payments', get: ['id' => $sale], body: [
			'payments' => [
				['method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER)['id'], 'status' => \payment\Payment::PAID, 'amountIncludingVat' => 2.0, 'paidAt' => \Clock::date()],
			],
		]);

		$this->assertEquals(200, $response['status'], 'un acompte encaissé : '.json_encode($response['body']));

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'POST', 'invoice/deposit', body: [
			'payment' => $response['body']['payments'][0]['id'],
			'date' => \Clock::date(),
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT,
		]);

		$this->assertEquals(201, $response['status'], 'POST invoice/deposit : '.json_encode($response['body']));
		$this->assertHistorySignedBy($eUser, $after, ['invoice-created'], 'POST invoice/deposit');

	}

	/** L'annulation et l'envoi d'une facture, gestes que l'API réserve à qui gère la structure. */
	public function testTheInvoiceIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getDecorUser(self::ADMIN);

		$eInvoice = $this->createInvoice();

		$after = $this->getLastHistory();

		$response = $this->callAs($eUser, 'PATCH', 'invoice/{id}/cancel', get: ['id' => $eInvoice['id']]);

		$this->assertEquals(200, $response['status'], 'PATCH invoice/{id}/cancel : '.json_encode($response['body']));
		$this->assertHistorySignedBy($eUser, $after, ['invoice-canceled'], 'PATCH invoice/{id}/cancel');

		$eInvoice = $this->createInvoice();

		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [self::EMAIL];
		\util\CurlLib::setLocked(TRUE);

		$after = $this->getLastHistory();

		// Le fournisseur d'e-mails est fermé : son refus remonte en avertissement, que l'envoi n'attend pas
		set_error_handler(fn() => TRUE);

		try {
			$response = $this->callAs($eUser, 'PATCH', 'invoice/{id}/send', get: ['id' => $eInvoice['id']]);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(200, $response['status'], 'PATCH invoice/{id}/send : '.json_encode($response['body']));

		$eInvoiceSent = Invoice::model()
			->select(['closedBy'])
			->whereId($eInvoice['id'])
			->get();

		$this->assertTrue($eInvoiceSent['closedBy']->is($eUser), 'PATCH invoice/{id}/send : closedBy');
		$this->assertHistorySignedBy($eUser, $after, ['invoice-delivered'], 'PATCH invoice/{id}/send');

	}

	/**
	 * Une vente puis une facture réglées par la cagnotte du client : la ligne de débit porte la personne du jeton. La
	 * vente de caisse refuse la cagnotte sous l'API, et la débite à « Vente payée » quand la caisse du web l'a choisie.
	 */
	public function testTheWalletIsSignedByThePersonOfTheToken(): void {

		$eMethodWallet = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eCustomer = $this->createCustomerWallet();

		$sale = $this->postSale($eUserSeller, $eCustomer);

		$after = $this->getLastWallet();

		$response = $this->callAs($eUserSeller, 'PATCH', 'sale/{id}/payments', get: ['id' => $sale], body: [
			'payments' => [
				['method' => $eMethodWallet['id'], 'status' => \payment\Payment::PAID, 'amountIncludingVat' => 2.0, 'paidAt' => \Clock::date()],
			],
		]);

		$this->assertEquals(200, $response['status'], 'PATCH sale/{id}/payments : '.json_encode($response['body']));
		$this->assertWalletSignedBy($eUserSeller, $eCustomer, $after, 'PATCH sale/{id}/payments');

		// Un règlement par la cagnotte déjà posé, à payer, que le même appel passe à payé : il se met à jour, et la ligne
		// naît de la mise à jour
		$sale = $this->postSale($eUserSeller, $eCustomer);

		$payment = ['method' => $eMethodWallet['id'], 'amountIncludingVat' => 1.0, 'paidAt' => \Clock::date()];

		$this->assertEquals(200, $this->callAs($eUserSeller, 'PATCH', 'sale/{id}/payments', get: ['id' => $sale], body: [
			'payments' => [$payment + ['status' => \payment\Payment::NOT_PAID]],
		])['status'], 'PATCH sale/{id}/payments, cagnotte à payer');

		$after = $this->getLastWallet();

		$cPayment = \payment\PaymentTransactionLib::getAll(SaleLib::getById($sale));

		$this->assertEquals(1, $cPayment->count(), 'la vente porte le règlement à payer');

		$payment['id'] = $cPayment->first()['id'];

		$response = $this->callAs($eUserSeller, 'PATCH', 'sale/{id}/payments', get: ['id' => $sale], body: [
			'payments' => [$payment + ['status' => \payment\Payment::PAID]],
		]);

		$this->assertEquals(200, $response['status'], 'PATCH sale/{id}/payments, cagnotte passée à payée : '.json_encode($response['body']));
		$this->assertWalletSignedBy($eUserSeller, $eCustomer, $after, 'PATCH sale/{id}/payments, cagnotte passée à payée');

		$eInvoice = $this->createInvoice($eCustomer);

		$after = $this->getLastWallet();

		$response = $this->callAs($eUserAdmin, 'PATCH', 'invoice/{id}/payments', get: ['id' => $eInvoice['id']], body: [
			'payments' => [
				['method' => $eMethodWallet['id'], 'status' => \payment\Payment::PAID, 'amountIncludingVat' => 3.0, 'paidAt' => \Clock::date()],
			],
		]);

		$this->assertEquals(200, $response['status'], 'PATCH invoice/{id}/payments : '.json_encode($response['body']));
		$this->assertWalletSignedBy($eUserAdmin, $eCustomer, $after, 'PATCH invoice/{id}/payments');

		// La caisse ne règle pas par la cagnotte sous l'API : la route refuse le mode, et n'écrit aucune ligne
		$market = $this->createMarket(['preparationStatus' => Sale::SELLING])['id'];
		$sale = $this->callAs($eUserSeller, 'POST', 'marketSale', body: ['market' => $market])['body']['id'];

		$after = $this->getLastWallet();

		$response = $this->callAs($eUserSeller, 'PATCH', 'marketSale/{id}/payment', get: ['id' => $sale], body: [
			'method' => $eMethodWallet['id'],
		]);

		$this->assertRefused('unknown_method', 404, $response, 'PATCH marketSale/{id}/payment par la cagnotte');
		$this->assertEquals($after, $this->getLastWallet(), 'PATCH marketSale/{id}/payment par la cagnotte : aucune ligne de cagnotte');

		// La cagnotte choisie à la caisse du web reste à débiter jusqu'à « Vente payée », que l'API peut jouer
		$item = $this->callAs($eUserSeller, 'GET', 'market/{id}', get: ['id' => $market])['body']['items'][0];

		$this->assertEquals(201, $this->callAs($eUserSeller, 'POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL,
		])['status'], 'la vente de caisse porte une ligne');

		$this->assertEquals(200, $this->callAs($eUserSeller, 'PATCH', 'marketSale/{id}/customer', get: ['id' => $sale], body: [
			'customer' => $eCustomer['id'],
		])['status'], 'la vente de caisse est au client de la cagnotte');

		\payment\PaymentTransactionLib::createForTransaction(SaleLib::getById($sale), new \payment\Payment([
			'method' => $eMethodWallet,
			'status' => \payment\Payment::NOT_PAID,
			'amountIncludingVat' => 2.0,
		]));

		$after = $this->getLastWallet();

		$response = $this->callAs($eUserSeller, 'PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(200, $response['status'], 'PATCH marketSale/{id}/pay par la cagnotte : '.json_encode($response['body']));
		$this->assertWalletSignedBy($eUserSeller, $eCustomer, $after, 'PATCH marketSale/{id}/pay par la cagnotte');

	}

	public function testTheStockIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getSeller(self::SELLER);

		$eProduct = $this->getProduct();

		\product\StockLib::enable($eProduct);

		$response = $this->callAs($eUser, 'PATCH', 'product/{id}/stock', get: ['id' => $eProduct['id']], body: [
			'quantity' => 12.0,
			'comment' => 'Inventaire de la caisse',
		]);

		$this->assertEquals(200, $response['status'], 'PATCH product/{id}/stock : '.json_encode($response['body']));

		$eStock = \product\Stock::model()
			->select(['createdBy'])
			->whereProduct($eProduct)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eStock['createdBy']->is($eUser), 'PATCH product/{id}/stock : createdBy');

	}

	/** Une ligne de vente au produit du décor, à 2 € les trois. */
	private function getItemBody(): array {

		return [
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 3,
			'price' => NULL,
			'vatRate' => 5.5,
		];

	}

	/** Une vente en brouillon créée par l'API au nom de `$eUser`. */
	private function postSale(\user\User $eUser, Customer $eCustomer = new Customer()): int {

		$response = $this->callAs($eUser, 'POST', 'sale', body: [
			'customer' => ($eCustomer->empty() ? $this->getCustomerOther() : $eCustomer)['id'],
			'deliveredAt' => \Clock::date(),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => [$this->getItemBody()],
		]);

		$this->assertEquals(201, $response['status'], 'POST sale : '.json_encode($response['body']));

		return $response['body']['id'];

	}

	/**
	 * Une facture émise et jamais envoyée, à `$eCustomer` ou à un client qui reçoit les factures à `EMAIL`. Sans build() ni
	 * InvoiceLib::generate(), dont le rendu demande Chrome : le contenu est un PDF minimal.
	 */
	private function createInvoice(Customer $eCustomer = new Customer()): Invoice {

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $eCustomer->empty() ? $this->createCustomerIndividual(['email' => self::EMAIL, 'invoiceEmail' => self::EMAIL]) : $eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'taxes' => Invoice::EXCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 100.0,
			'netPriceIncludingVat' => 100.0,
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('+30 days')),
			'paymentStatus' => Invoice::NOT_PAID,
			'status' => Invoice::GENERATED,
			'content' => PdfLib::generateDocument(\invoicing\FacturxReadTest::getPdf()),
		]);

		Invoice::model()->insert($eInvoice);

		$ePdfContent = $eInvoice['content'];

		PdfContent::model()
			->select('hash')
			->get($ePdfContent);

		$this->hashes[] = $ePdfContent['hash'];

		return $eInvoice;

	}

	/** Un particulier dont la cagnotte est ouverte à 10 €, comme sa fiche le fait. */
	private function createCustomerWallet(): Customer {

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, 10.0);

		return CustomerLib::getById($eCustomer['id']);

	}

	/** La dernière ligne de cagnotte : les suivantes sont celles du geste éprouvé. */
	private function getLastWallet(): int {

		$eWallet = \payment\Wallet::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get();

		return $eWallet->empty() ? 0 : $eWallet['id'];

	}

	/** Le geste a écrit au moins une ligne de cagnotte du client, et chacune porte `$eUser`. */
	private function assertWalletSignedBy(\user\User $eUser, Customer $eCustomer, int $after, string $case): void {

		$cWallet = \payment\Wallet::model()
			->select(['source', 'createdBy'])
			->whereCustomer($eCustomer)
			->whereId('>', $after)
			->getCollection();

		$this->assertTrue($cWallet->notEmpty(), $case.' : une ligne de cagnotte est écrite');

		$wrong = [];

		foreach($cWallet as $eWallet) {
			if($eWallet['createdBy']->is($eUser) === FALSE) {
				$wrong[] = $eWallet['source'].' signé '.($eWallet['createdBy']->empty() ? 'de personne' : '#'.$eWallet['createdBy']['id']);
			}
		}

		$this->assertEquals([], $wrong, $case.' : la cagnotte porte la personne du jeton #'.$eUser['id'].', et non le compte d\'API #'.\user\UserSetting::$apiUserId);

	}

	/** La dernière ligne d'historique : les suivantes sont celles du geste éprouvé. */
	private function getLastHistory(): int {

		$eHistory = History::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get();

		return $eHistory->empty() ? 0 : $eHistory['id'];

	}

	/**
	 * Le dernier auteur d'un état, effacé avant le geste : sans quoi un geste qui ne réécrirait pas `statusBy` le
	 * laisserait à la personne d'un geste précédent, et passerait.
	 */
	private function resetStatusBy(int $sale): void {

		Sale::model()
			->whereId($sale)
			->update(['statusBy' => NULL]);

	}

	/** Un client créé avec sa cagnotte : la ligne d'ouverture porte la personne du jeton. */
	public function testTheWalletOpenedAtCreationIsSignedByThePersonOfTheToken(): void {

		$eUser = $this->getSeller(self::SELLER);

		$after = $this->getLastWallet();

		$response = $this->callAs($eUser, 'POST', 'customer', body: [
			'category' => Customer::PRIVATE,
			'firstName' => 'Jeanne',
			'lastName' => 'Cagnotte',
			'commercialName' => NULL,
			'name' => NULL,
			'legalName' => NULL,
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => NULL,
			'email' => NULL,
			'defaultPaymentMethod' => NULL,
			'phone' => NULL,
			'walletEnabled' => TRUE,
		]);

		$this->assertEquals(201, $response['status'], 'POST customer : '.json_encode($response['body']));
		$this->assertWalletSignedBy($eUser, CustomerLib::getById($response['body']['id']), $after, 'POST customer');

	}

	/** Une vente de `$eCustomer` à facturer, livrée pour une facture, confirmée pour un acompte. */
	private function postSaleToInvoice(\user\User $eUser, Customer $eCustomer, string $preparationStatus): int {

		$response = $this->callAs($eUser, 'POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => \Clock::date(),
			'shipping' => NULL,
			'preparationStatus' => $preparationStatus,
			'productsList' => [$this->getItemBody()],
		]);

		$this->assertEquals(201, $response['status'], 'la vente à facturer : '.json_encode($response['body']));

		return $response['body']['id'];

	}

	/** Chaque colonne d'auteur de `$columns` porte `$eUser`, et non le compte d'API. */
	private function assertSaleSignedBy(\user\User $eUser, int $sale, array $columns, string $case): void {

		$eSale = Sale::model()
			->select($columns)
			->whereId($sale)
			->get();

		foreach($columns as $column) {
			$this->assertEquals($eUser['id'], $eSale[$column]->empty() ? NULL : $eSale[$column]['id'], $case.' : '.$column.' ('.\user\UserSetting::$apiUserId.' est le compte d\'API)');
		}

	}

	/** Le geste a écrit chacun des événements `$events`, et toute ligne d'historique qu'il a écrite porte `$eUser`. */
	private function assertHistorySignedBy(\user\User $eUser, int $after, array $events, string $case): void {

		$cHistory = History::model()
			->select(['user', 'event' => ['fqn']])
			->whereStructure($this->eStructure)
			->whereId('>', $after)
			->getCollection();

		$written = [];
		$wrong = [];

		foreach($cHistory as $eHistory) {

			$written[] = $eHistory['event']['fqn'];

			if($eHistory['user']->is($eUser) === FALSE) {
				$wrong[] = $eHistory['event']['fqn'].' signé '.($eHistory['user']->empty() ? 'de personne' : '#'.$eHistory['user']['id']);
			}

		}

		$this->assertEquals([], array_values(array_diff($events, $written)), $case.' : événements écrits '.json_encode($written));
		$this->assertEquals([], $wrong, $case.' : l\'historique porte la personne du jeton #'.$eUser['id'].', et non le compte d\'API #'.\user\UserSetting::$apiUserId);

	}

}
?>
