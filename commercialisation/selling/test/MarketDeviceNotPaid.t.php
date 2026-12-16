<?php
namespace selling;

/**
 * La vente que l'appareil met en paiement différé (chantier caisse, lot L3c-client, sous-lot différé-serveur),
 * envoyée sur le moment par le vendeur, hors de sa file. Elle naît sur le marché et en sort dans la même
 * transaction : livrée, sans règlement, ni service, ni numéro, ni sceau, au nom d'un client que la structure
 * reconnait. Un refus n'écrit rien, et l'appareil garde la vente.
 *
 * Lancement : dev/test package=selling file=MarketDeviceNotPaid
 */
class MarketDeviceNotPaidTest extends MarketDeviceFixtureTest {

	const KEY = '3a4b5c6d-7e8f-4a9b-8c0d-1e2f3a4b5c6d';
	const KEY_OTHER = '8e1f4b2a-6c3d-4e7f-9a1b-2c4d6e8f0a13';

	const SELLER = 'decor.f1.planning@example.org';
	const ADMIN_FOREIGN = 'decor.f2.admin@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	/** Le corps du différé par défaut : l'article du marché à 3 €, au nom de `$eCustomer`, que `$more` complète. */
	protected function getBody(Sale $eSaleMarket, Customer $eCustomer, array $more = []): array {

		return $more + [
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

	protected function sendNotPaid(Sale $eSaleMarket, mixed $body, \user\User $eUser = new \user\User()): Sale {
		return MarketLib::createNotPaidFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $body, $eUser->empty() ? $this->getAdmin() : $eUser);
	}

	/** Les ventes de la structure : un différé réussi sort du marché, un refus n'en écrit aucune. */
	protected function countSales(): int {
		return Sale::model()->whereStructure($this->eStructure)->count();
	}

	protected function getMarketTotals(Sale $eSaleMarket): array {

		return Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eSaleMarket)
			->get()
			->extracts(['marketSales', 'priceIncludingVat']);

	}

	/** Un refus nommé, rien d'écrit. */
	protected function assertRefused(string $fail, Sale $eSaleMarket, mixed $body, string $case, \user\User $eUser = new \user\User()): void {

		$sales = $this->countSales();

		$fw = new \FailWatch();

		$eSale = $this->sendNotPaid($eSaleMarket, $body, $eUser);

		$this->assertTrue($eSale->empty(), $case.' : aucune vente rendue');
		$this->assertTrue($fw->has($fail), $case.' : '.json_encode($fw->get()));
		$this->assertEquals($sales, $this->countSales(), $case.' : aucune vente écrite');

	}

	public function testNotPaidSaleLeavesTheMarket(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$totals = $this->getMarketTotals($eSaleMarket);

		$fw = new \FailWatch();

		$eSale = $this->sendNotPaid($eSaleMarket, $this->getBody($eSaleMarket, $eCustomer));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists());

		$eSaleWritten = Sale::model()
			->select(['profile', 'marketParent', 'marketDevice', 'marketSequence', 'marketSeal', 'type', 'taxes', 'customer', 'preparationStatus', 'priceIncludingVat', 'securedAt'])
			->whereId($eSale)
			->get();

		$this->assertEquals(Sale::SALE, $eSaleWritten['profile']);
		$this->assertTrue($eSaleWritten['marketParent']->empty(), 'hors du marché');
		$this->assertTrue($eSaleWritten['marketDevice']->empty(), 'sans service');
		$this->assertEquals(NULL, $eSaleWritten['marketSequence'], 'sans numéro');
		$this->assertEquals(NULL, $eSaleWritten['marketSeal'], 'sans sceau');
		$this->assertEquals(Sale::PRIVATE, $eSaleWritten['type']);
		$this->assertEquals(Sale::INCLUDING, $eSaleWritten['taxes']);
		$this->assertEquals($eCustomer['id'], $eSaleWritten['customer']['id'], 'le client relu en base');
		$this->assertEquals(Sale::DELIVERED, $eSaleWritten['preparationStatus']);
		$this->assertEquals(3.0, $eSaleWritten['priceIncludingVat'], 'le total vu par le vendeur');
		$this->assertTrue($eSaleWritten['securedAt'] !== NULL, 'sécurisée au passage à livrée');

		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->count(), 'aucun règlement');
		$this->assertEquals([$eCustomer['id']], array_values(array_unique(Item::model()->whereSale($eSale)->getColumn('customer')->getIds())), 'les lignes au nom du client');
		$this->assertEquals(0, Item::model()->whereSale($eSale)->where('parent IS NOT NULL')->count(), 'les lignes quittent les articles du marché');

		$this->assertEquals($totals, $this->getMarketTotals($eSaleMarket), 'les totaux du marché ne bougent pas');
		$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service n\'avance pas');

	}

	/**
	 * L'arrondi automatique de la structure ne retouche pas le total que l'appareil envoie : une vente à 3,37 €
	 * envoyée sans arrondi reste à 3,37 €.
	 */
	public function testRoundAutoKeepsTheTotalSent(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRoundAuto', TRUE);

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$body = $this->getBody($eSaleMarket, $this->createCustomerIndividual(), ['total' => 337]);
		$body['items'][0]['unitPrice'] = 33700;
		$body['items'][0]['price'] = 337;

		$fw = new \FailWatch();

		$eSale = $this->sendNotPaid($eSaleMarket, $body);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(3.37, Sale::model()->whereId($eSale)->getValue('priceIncludingVat'), 'le total envoyé par l\'appareil');

	}

	/**
	 * Le différé prend l'heure où la vente a été commencée sur l'appareil, sous la borne d'une vente encaissée
	 * (Sale::properties()) : le jour du marché au plus tôt, son arrivée au plus tard, et son arrivée sans heure.
	 */
	public function testNotPaidSaleKeepsWhenItWasStarted(): void {

		$this->setClock('2026-10-11 09:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$cases = [
			'commencée avant l\'envoi' => ['2026-10-11 08:51:00', '2026-10-11 08:51:00'],
			'à venir' => ['2026-10-11 09:00:01', '2026-10-11 09:00:00'],
			'antérieure au jour du marché' => ['2026-10-09 23:59:59', '2026-10-11 09:00:00'],
			'absente' => [NULL, '2026-10-11 09:00:00'],
		];

		foreach($cases as $case => [$createdAt, $expected]) {

			$fw = new \FailWatch();

			$eSale = $this->sendNotPaid($eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ($createdAt === NULL) ? [] : ['createdAt' => $createdAt]));

			$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));
			$this->assertEquals($expected, Sale::model()->select(['createdAt'])->whereId($eSale['id'])->getValue('createdAt'), $case);

		}

		$this->assertRefused('Sale::createdAt.check', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ['createdAt' => 'ce matin']), 'illisible');

	}

	/** La caisse ne vend pas aux clients professionnels : le différé d'un client pro est refusé, rien ne s'écrit. */
	public function testProCustomerIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual(['type' => Customer::PRO, 'commercialName' => 'Caisse Pro '.uniqid(), 'discount' => 10]);

		$this->assertRefused('Sale::customer.marketPro', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), 'professionnel');

	}

	/** Le différé n'encaisse rien : il ne retire pas le client qu'il ne reconnait pas, il le refuse, sous un seul message. */
	public function testUnusableCustomerIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerInactive = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomerInactive);

		$eCustomerMerged = $this->createCustomerIndividual();
		$this->mergeCustomer($this->createCustomerIndividual(), $eCustomerMerged);

		$eCustomerForeign = Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eCustomerForeign->notEmpty(), 'un client d\'une autre structure que celle du test') === FALSE) {
			return;
		}

		$body = $this->getBody($eSaleMarket, new Customer(['id' => 0]));
		unset($body['customer']);

		$this->assertRefused('Sale::customer.required', $eSaleMarket, $body, 'absent');

		$cases = [
			'désactivé' => $eCustomerInactive,
			'absorbé' => $eCustomerMerged,
			'd\'une autre structure' => $eCustomerForeign,
			'collectif' => $this->getCustomerOther(),
		];

		foreach($cases as $case => $eCustomer) {
			$this->assertRefused('Sale::customer.required', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), $case);
		}

	}

	public function testServiceAndMarketAreJudged(): void {

		$eCustomer = $this->createCustomerIndividual();

		$eSaleMarket = $this->openMarket();
		$this->assertRefused('MarketDevice::service.required', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), 'sans service');

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);
		$this->assertRefused('MarketDevice::key.returned', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), 'service rendu');

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, \user\UserLib::getByEmail(self::SELLER));
		$this->assertRefused('MarketDevice::service.required', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ['key' => self::KEY_OTHER]), 'service d\'un autre compte');

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		// Un marché clôturé ne vend plus, et le refus tombe au marché avant de juger la vente (MarketDevice::acceptSend())
		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$this->assertRefused('Sale::canNotSell', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), 'marché clôturé');

	}

	/** Un corps écrit pour la file n'est pas un différé : il porte un encaissement ou une place dans la chaîne. */
	public function testFormOfTheQueueIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$cases = [
			'règlements' => ['payments' => [['method' => $this->getMethod()['id'], 'amount' => 300]]],
			'sceau' => ['marketSeal' => str_repeat('ab', 32)],
			'numéro' => ['marketSequence' => 1],
		];

		foreach($cases as $case => $more) {
			$this->assertRefused('Sale::market.notPaidForm', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, $more), $case);
		}

		$this->assertRefused('Sale::market.notPaidTotal', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ['total' => '300']), 'total en chaîne');
		$this->assertRefused('Sale::market.notPaidTotal', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ['total' => -1]), 'total négatif');

		$body = $this->getBody($eSaleMarket, $eCustomer);
		unset($body['total']);

		$this->assertRefused('Sale::market.notPaidTotal', $eSaleMarket, $body, 'sans total');
		$this->assertRefused('MarketDevice::key.required', $eSaleMarket, 'illisible', 'corps qui n\'est pas un tableau');
		$this->assertRefused('Sale::market.customer', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer, ['customer' => (string)$eCustomer['id']]), 'client en chaîne');

	}

	/**
	 * Les écarts qui se voient avant d'écrire. Un total faux se voit sur la vente écrite, dans la transaction, et son
	 * rollBack() défait aussi celle du test : il est dans `MarketDeviceAtomic`, sur un décor validé pour de bon.
	 */
	public function testMismatchIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$eSaleMarketOther = $this->openMarket();

		$body = $this->getBody($eSaleMarket, $eCustomer);
		$body['items'][0]['parent'] = $this->getItemParent($eSaleMarketOther['id'])['id'];

		$this->assertRefused('Sale::market.notPaidMismatch', $eSaleMarket, $body, 'article d\'un autre marché');

		$body = $this->getBody($eSaleMarket, $eCustomer);
		$body['items'][0]['price'] = 301;

		$this->assertRefused('Sale::market.notPaidMismatch', $eSaleMarket, $body, 'ligne qui ne se recalcule pas');

	}

	/** Sans clé d'idempotence, le même envoi crée deux ventes ; la seconde, sécurisée, s'annule et ne se supprime pas. */
	public function testDuplicateIsCanceled(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$body = $this->getBody($eSaleMarket, $eCustomer);

		$fw = new \FailWatch();

		$eSaleFirst = $this->sendNotPaid($eSaleMarket, $body);
		$eSaleSecond = $this->sendNotPaid($eSaleMarket, $body);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSaleFirst->exists() and $eSaleSecond->exists());
		$this->assertTrue($eSaleFirst->is($eSaleSecond) === FALSE, 'deux ventes');

		$eSaleDuplicate = SaleLib::getById($eSaleSecond['id']);

		$this->assertFalse($eSaleDuplicate->acceptDelete(), 'sécurisée, elle ne se supprime pas');

		$eSaleDuplicate->build(['preparationStatus'], ['preparationStatus' => Sale::CANCELED], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'l\'annulation est acceptée : '.json_encode($fw->get()));

		SaleLib::update($eSaleDuplicate, ['preparationStatus']);

		$this->assertEquals(Sale::CANCELED, Sale::model()->whereId($eSaleSecond)->getValue('preparationStatus'));
		$this->assertEquals(Sale::DELIVERED, Sale::model()->whereId($eSaleFirst)->getValue('preparationStatus'), 'la première reste due');

	}

	public function testSchoolIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$eStructure = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'producerType' => \structure\Structure::SCHOOL,
		]);

		try {

			// Sans build() : l'étape `producerType.type` refuse SCHOOL, qu'aucun formulaire ne propose parce qu'une
			// ferme école naît de la copie de sa source. C'est cet état que le test éprouve
			\structure\StructureLib::update($eStructure, ['producerType']);

			$this->forgetProducerType();

			$this->assertRefused('Sale::market.write', $eSaleMarket, $this->getBody($eSaleMarket, $eCustomer), 'ferme école');

		} finally {
			$this->forgetProducerType();
		}

	}

	/** La catégorie d'une structure est retenue par processus (`Structure::producerType()`). */
	protected function forgetProducerType(): void {
		new \ReflectionProperty(\structure\Structure::class, 'producerType')->setValue(NULL, []);
	}

	/**
	 * La route, par le routeur : la vente créée, puis deux refus qui ne gagnent pas la transaction, dont le rollBack()
	 * défairait aussi celle du test.
	 */
	public function testRouteAnswersWithTheSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$action = $this->executePage('doSendNotPaid', [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($this->getBody($eSaleMarket, $eCustomer)),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->eSale->exists());
		$this->assertEquals(Sale::SALE, Sale::model()->whereId($data->eSale)->getValue('profile'));

		$sales = $this->countSales();

		$action = $this->executePage('doSendNotPaid', [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($this->getBody($eSaleMarket, $eCustomer, ['total' => '300'])),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \FailAction, 'un refus suit la chaîne d\'erreur : '.get_class($action));
		$this->assertEquals($sales, $this->countSales());

		$action = $this->executePage('doSendNotPaid', [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($this->getBody($eSaleMarket, $eCustomer)),
		], new \user\User());

		$this->assertTrue($action instanceof \FailAction, 'session perdue : '.get_class($action));
		$this->assertEquals($sales, $this->countSales(), 'session perdue : rien d\'écrit');

	}

	/**
	 * La route s'arrête au marché, avant la Lib : au drapeau pour une structure qui n'y est pas, au droit de vendre
	 * pour un membre qui ne l'a pas. Chaque refus se prouve sur un compte qui passe l'autre garde.
	 */
	public function testRouteIsClosedOutsideTheFlagAndTheRight(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2.', autre que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomerIndividual();

		$eSaleMarketForeign = $this->createMarketOnline(['structure' => $eStructureForeign]);

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eUserSeller = \user\UserLib::getByEmail(self::SELLER);
		$eUserForeign = \user\UserLib::getByEmail(self::ADMIN_FOREIGN);

		if($this->assertDecorPresent($eUserSeller->notEmpty() and $eUserForeign->notEmpty(), self::SELLER.' et '.self::ADMIN_FOREIGN) === FALSE) {
			return;
		}

		try {

			\user\ConnectionLib::setOnline($eUserForeign);
			$this->forgetMemoization();

			$this->assertTrue(SaleLib::getById($eSaleMarketForeign['id'])->canWrite(), 'le gérant vend sur sa structure hors drapeau');
			$this->assertFalse($this->getMarketWithChoice($eSaleMarketForeign)->acceptMarketDeviceSession(), 'une vente en ligne garde ce marché sur l\'ancienne caisse');

			\user\ConnectionLib::setOnline($eUserSeller);
			$this->forgetMemoization();

			$this->assertFalse(SaleLib::getById($eSaleMarket['id'])->canWrite(), 'le membre du planning ne vend pas');
			$this->assertTrue($this->getMarketWithChoice($eSaleMarket)->acceptMarketDeviceSession(), 'sur un marché tenu par un poste');

		} finally {
			$this->setAdminOnline();
		}

		// validate() lève NotAllowedAction sur un `can*` refusé, NotExpectedAction sur un `accept*` : la classe dit
		// quelle garde de la route a refusé, là où la Lib refuserait aussi, plus loin, faute de service
		$cases = [
			'hors drapeau' => [$eSaleMarketForeign, $eUserForeign, \NotExpectedAction::class],
			'sans droit de vendre' => [$eSaleMarket, $eUserSeller, \NotAllowedAction::class],
		];

		foreach($cases as $case => [$eSaleMarketSent, $eUser, $refusal]) {

			$sales = Sale::model()->whereMarketParent($eSaleMarketSent)->count();

			$action = $this->executePage('doSendNotPaid', [
				'market' => $eSaleMarketSent['id'],
				'sale' => json_encode($this->getBody($eSaleMarket, $eCustomer)),
			], $eUser);

			$this->assertEquals($refusal, get_class($action), $case.' : refusé par la garde de la route');
			$this->assertEquals($sales, Sale::model()->whereMarketParent($eSaleMarketSent)->count(), $case.' : aucune vente sur le marché');
			$this->assertEquals(0, Sale::model()->whereStructure($eSaleMarketSent['structure'])->whereCustomer($eCustomer)->count(), $case.' : aucune vente au client');

		}

	}

}
?>
