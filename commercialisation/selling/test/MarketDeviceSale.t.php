<?php
namespace selling;

/**
 * La vente envoyée entière par un appareil de caisse (chantier caisse, lot L2b) : son en-tête, ses lignes et ses
 * règlements arrivent ensemble, scellés sous le secret que l'appareil a tiré à la prise de son service, et
 * s'écrivent en une vente livrée et réglée. Ce qui ne peut pas devenir cette vente est mis de côté entier, sous le
 * motif qui le dit.
 *
 * Les refus de forme (400) sont dans `MarketDeviceInput`, le renvoi d'un numéro déjà reçu dans `MarketDevice`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceSale
 */
class MarketDeviceSaleTest extends MarketDeviceFixtureTest {

	const KEY = '7c1f4a92-3e5b-4d8a-b0c6-2f9e8d7a6b51';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(array $properties = []): Sale {
		return $this->createMarket($properties + ['preparationStatus' => Sale::SELLING]);
	}

	protected function post(Sale $eSaleMarket, array $input, ?string $secret = NULL): array {
		return $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $input, $secret));
	}

	protected function getInput(int $sequence, array $input = []): array {

		return $input + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		];

	}

	/** Une ligne de l'article du marché à 3 €, au prix posé : le prix unitaire est celui que l'appareil déduit. */
	protected function getItem(Sale $eSaleMarket, int $number, int $unitPrice, int $price): array {

		return [
			'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
			'locked' => Item::PRICE,
			'number' => $number,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'price' => $price,
			'packaging' => NULL,
		];

	}

	/** Le motif de la mise de côté d'une réponse 202. */
	protected function assertSetAside(string $reason, array $response, string $case): void {

		$this->assertEquals(202, $response['status'], $case.' : '.json_encode($response['body']));
		$this->assertEquals($reason, $response['body']['setAside']['reason'] ?? NULL, $case);

	}

	protected function countWritten(Sale $eSaleMarket): array {

		return [
			'ventes' => Sale::model()->whereMarketParent($eSaleMarket)->count(),
			'alertes' => MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(),
			'mises de côté' => MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(),
		];

	}

	/**
	 * Les octets que l'appareil scelle, figés ici pour que l'appareil (lot L3) reprenne le même vecteur : un ordre
	 * de clés, une valeur nulle ou un entier qui changerait dans la forme rendrait faux le sceau de chaque vente.
	 */
	public function testCanonicalVector(): void {

		$content = [
			'payments' => [['amount' => 500, 'method' => 12], ['method' => 3, 'amount' => 180]],
			'items' => [
				['parent' => 98765, 'locked' => Item::PRICE, 'number' => 15000, 'unitPrice' => 32000, 'unitPriceInitial' => NULL, 'price' => 480, 'packaging' => NULL],
				['packaging' => 5000, 'parent' => 98766, 'locked' => Item::NUMBER, 'number' => 2000, 'unitPrice' => 125000, 'unitPriceInitial' => 150000, 'price' => 250],
			],
			'round' => FALSE,
			'discountValue' => 50,
			'discountPercent' => 0,
			'soldAt' => '2026-10-10 09:41:00',
			'chainHash' => NULL,
			'sequence' => 7,
			'key' => '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35',
			'market' => 1234,
		];

		$this->assertEquals(
			'{"market":1234,"key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sequence":7,"chainHash":null,"soldAt":"2026-10-10 09:41:00","discountPercent":0,"discountValue":50,"round":false,'.
			'"items":[{"parent":98765,"locked":"price","number":15000,"unitPrice":32000,"unitPriceInitial":null,"price":480,"packaging":null},'.
			'{"parent":98766,"locked":"number","number":2000,"unitPrice":125000,"unitPriceInitial":150000,"price":250,"packaging":5000}],'.
			'"payments":[{"method":12,"amount":500},{"method":3,"amount":180}]}',
			MarketDeviceLib::getCanonical($content),
			'les clés sont reposées dans leur ordre, quel que soit celui du contenu'
		);

		$this->assertEquals('6f16733d03f70248af92782a3ee6c75d9612148b4cd179fd7c6f7ca1567e4747', MarketDeviceLib::seal(str_repeat('0123456789abcdef', 4), $content));

		$this->assertTrue(MarketDeviceLib::isCanonical($content));

		$contentMore = $content;
		$contentMore['items'][1]['name'] = 'Carottes';

		$this->assertFalse(MarketDeviceLib::isCanonical($contentMore), 'un libellé de plus n\'est pas la forme scellée');

	}

	/**
	 * Le vecteur figé d'une vente avec client : `customer` entre `round` et `items`, et une vente sans client garde
	 * le sceau de testCanonicalVector(), la clé étant omise et non posée à `null`.
	 */
	public function testCanonicalVectorWithCustomer(): void {

		$content = [
			'payments' => [['amount' => 500, 'method' => 12], ['method' => 3, 'amount' => 180]],
			'items' => [
				['parent' => 98765, 'locked' => Item::PRICE, 'number' => 15000, 'unitPrice' => 32000, 'unitPriceInitial' => NULL, 'price' => 480, 'packaging' => NULL],
				['packaging' => 5000, 'parent' => 98766, 'locked' => Item::NUMBER, 'number' => 2000, 'unitPrice' => 125000, 'unitPriceInitial' => 150000, 'price' => 250],
			],
			'customer' => 42,
			'round' => FALSE,
			'discountValue' => 50,
			'discountPercent' => 0,
			'soldAt' => '2026-10-10 09:41:00',
			'chainHash' => NULL,
			'sequence' => 7,
			'key' => '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35',
			'market' => 1234,
		];

		$this->assertEquals(
			'{"market":1234,"key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sequence":7,"chainHash":null,"soldAt":"2026-10-10 09:41:00","discountPercent":0,"discountValue":50,"round":false,"customer":42,'.
			'"items":[{"parent":98765,"locked":"price","number":15000,"unitPrice":32000,"unitPriceInitial":null,"price":480,"packaging":null},'.
			'{"parent":98766,"locked":"number","number":2000,"unitPrice":125000,"unitPriceInitial":150000,"price":250,"packaging":5000}],'.
			'"payments":[{"method":12,"amount":500},{"method":3,"amount":180}]}',
			MarketDeviceLib::getCanonical($content),
			'le client entre l\'arrondi et les lignes'
		);

		$secret = str_repeat('0123456789abcdef', 4);

		$this->assertEquals('0d4f91de3b127389a0a7a459c5b9c7bae763b00f3850f5618bbd7df3f1f44fc5', MarketDeviceLib::seal($secret, $content));
		$this->assertTrue(MarketDeviceLib::isCanonical($content));

		$contentWithout = $content;
		unset($contentWithout['customer']);

		$this->assertEquals('6f16733d03f70248af92782a3ee6c75d9612148b4cd179fd7c6f7ca1567e4747', MarketDeviceLib::seal($secret, $contentWithout), 'sans client, le sceau d\'avant le client');
		$this->assertTrue(MarketDeviceLib::isCanonical($contentWithout));

		foreach(['null' => NULL, 'zéro' => 0, 'négatif' => -1, 'chaîne' => '42'] as $case => $customer) {
			$this->assertFalse(MarketDeviceLib::isCanonical(['customer' => $customer] + $content), 'client '.$case);
		}

	}

	/**
	 * Le vecteur figé d'une vente annulée (lot R16) : `canceled` entre le client et les lignes, et seule la valeur
	 * `true` est canonique. Sans la clé, le sceau reste celui de testCanonicalVectorWithCustomer().
	 */
	public function testCanonicalVectorWithCanceled(): void {

		$content = [
			'payments' => [['amount' => 500, 'method' => 12], ['method' => 3, 'amount' => 180]],
			'items' => [
				['parent' => 98765, 'locked' => Item::PRICE, 'number' => 15000, 'unitPrice' => 32000, 'unitPriceInitial' => NULL, 'price' => 480, 'packaging' => NULL],
				['packaging' => 5000, 'parent' => 98766, 'locked' => Item::NUMBER, 'number' => 2000, 'unitPrice' => 125000, 'unitPriceInitial' => 150000, 'price' => 250],
			],
			'canceled' => TRUE,
			'customer' => 42,
			'round' => FALSE,
			'discountValue' => 50,
			'discountPercent' => 0,
			'soldAt' => '2026-10-10 09:41:00',
			'chainHash' => NULL,
			'sequence' => 7,
			'key' => '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35',
			'market' => 1234,
		];

		$this->assertEquals(
			'{"market":1234,"key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sequence":7,"chainHash":null,"soldAt":"2026-10-10 09:41:00","discountPercent":0,"discountValue":50,"round":false,"customer":42,"canceled":true,'.
			'"items":[{"parent":98765,"locked":"price","number":15000,"unitPrice":32000,"unitPriceInitial":null,"price":480,"packaging":null},'.
			'{"parent":98766,"locked":"number","number":2000,"unitPrice":125000,"unitPriceInitial":150000,"price":250,"packaging":5000}],'.
			'"payments":[{"method":12,"amount":500},{"method":3,"amount":180}]}',
			MarketDeviceLib::getCanonical($content),
			'l\'annulation entre le client et les lignes'
		);

		$secret = str_repeat('0123456789abcdef', 4);

		$this->assertEquals('19a907cc2c7fcb7980f23fd6f82f93e01db9b22f6b0f93373c5a63dde24106ff', MarketDeviceLib::seal($secret, $content));
		$this->assertTrue(MarketDeviceLib::isCanonical($content));

		$contentWithout = $content;
		unset($contentWithout['canceled']);

		$this->assertEquals('0d4f91de3b127389a0a7a459c5b9c7bae763b00f3850f5618bbd7df3f1f44fc5', MarketDeviceLib::seal($secret, $contentWithout), 'sans annulation, le sceau d\'avant elle');

		foreach(['faux' => FALSE, 'null' => NULL, 'zéro' => 0, 'un' => 1, 'chaîne' => '1'] as $case => $canceled) {
			$this->assertFalse(MarketDeviceLib::isCanonical(['canceled' => $canceled] + $content), 'annulation '.$case);
		}

	}

	/**
	 * L'API n'envoie que des ventes encaissées : une vente annulée, scellée comme l'appareil la scelle, est refusée
	 * sans rien écrire.
	 */
	public function testCanceledIsRefusedByTheApi(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$response = $this->post($eSaleMarket, $this->getInput(1, ['canceled' => TRUE]));

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['Sale::market.canceled'], array_column($response['body'], 'code'));
		$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));
		$this->assertEquals(0, MarketDevice::model()->whereKey(self::KEY)->getValue('sequence'));

	}

	/**
	 * La vente arrive livrée et réglée au nom de celui qui a pris le service, et non du compte en ligne sous lequel
	 * l'API s'exécute : la vente, son passage à livrée et ses trois lignes d'historique le nomment. Le compte en
	 * ligne est un autre utilisateur le temps de l'envoi, sans quoi rien ne les distinguerait.
	 */
	public function testSaleIsWrittenDeliveredAndPaidUnderTheServiceOwner(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eUser = $this->getAdmin();

		$input = $this->seal($eSaleMarket, $this->getInput(1, [
			'discountValue' => 50,
			'items' => [$this->getItem($eSaleMarket, 20000, 30000, 600)],
			'payments' => [
				['method' => $this->getMethod()['id'], 'amount' => 400],
				['method' => $this->getMethod()['id'], 'amount' => 150],
			],
		]));

		\user\ConnectionLib::setOnline($this->getUser());

		try {
			$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $input);
		} finally {
			$this->setAdminOnline();
		}

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(TRUE, $response['body']['selling'] ?? NULL, 'le marché vend encore');

		$eSale = Sale::model()
			->select(Sale::getSelection())
			->whereMarketParent($eSaleMarket)
			->get();

		$this->assertEquals(Sale::DELIVERED, $eSale['preparationStatus']);
		$this->assertEquals(5.5, $eSale['priceIncludingVat'], '6 € moins 50 centimes de remise');
		$this->assertEquals($input['marketSeal'], $eSale['marketSeal']);
		$this->assertEquals($eUser['id'], $eSale['createdBy']['id']);
		$this->assertEquals($eUser['id'], $eSale['statusBy']['id']);

		$cItem = Item::model()
			->select(['parent', 'number', 'unitPrice', 'price'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals(1, $cItem->count());
		$this->assertEquals([2.0, 3.0, 6.0], [$cItem->first()['number'], $cItem->first()['unitPrice'], $cItem->first()['price']]);

		$cPayment = \payment\Payment::model()
			->select(['amountIncludingVat', 'status', 'paidAt'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals([4.0, 1.5], $cPayment->getColumn('amountIncludingVat'), 'les règlements que l\'appareil a scellés, sans règlement par défaut');
		$this->assertEquals([\payment\Payment::PAID, \payment\Payment::PAID], $cPayment->getColumn('status'));

		$users = History::model()
			->select(['user'])
			->whereSale($eSale)
			->getCollection()
			->getColumnCollection('user')
			->getIds();

		$this->assertEquals(3, count($users), 'création, brouillon et livraison');
		$this->assertEquals([$eUser['id']], array_values(array_unique($users)), 'chaque ligne d\'historique nomme le porteur');

		$this->assertEquals(1, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'));
		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/** La signature du passage à livrée porte les données finales : sceau, heure de l'appareil, document et règlements. */
	public function testSignatureCarriesTheSealedSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$response = $this->post($eSaleMarket, $this->getInput(1));
		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eSale = Sale::model()
			->select(Sale::getSelection())
			->whereMarketParent($eSaleMarket)
			->get();

		$eSignature = \securing\Signature::model()
			->select(['data'])
			->whereSource(\securing\Signature::SALE)
			->whereReference($eSale['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eSignature->notEmpty(), 'la vente livrée est signée');

		$data = unserialize($eSignature['data']);

		$this->assertEquals($eSale['marketSeal'], $data['marketSeal'] ?? NULL);
		$this->assertEquals($eSale['marketSoldAt'], $data['marketSoldAt'] ?? NULL);
		$this->assertEquals($eSale['document'], $data['document'] ?? NULL);
		$this->assertEquals([\Clock::date()], array_map(fn(string $paidAt) => substr($paidAt, 0, 10), $data['paymentPaidAt'] ?? []));
		$this->assertEquals(\payment\Payment::PAID, $data['paymentMethods'][0]['status'] ?? NULL, 'les règlements sont payés avant la signature');

		ob_start();
		SaleLib::controlSignatures($this->eStructure, $eSale);
		$output = ob_get_clean();

		$this->assertFalse(str_contains($output, '*'), 'la signature se recalcule : '.$output);

	}

	/** Une vente arrivée le lendemain du marché se règle encore le jour où elle a eu lieu. */
	public function testPaymentIsDatedOnTheDayOfTheSale(): void {

		$this->setClock('2026-10-13 08:00:00');

		$eSaleMarket = $this->openMarket(['deliveredAt' => '2026-10-10']);
		$this->takeService($eSaleMarket, self::KEY);

		$response = $this->post($eSaleMarket, $this->getInput(1, ['soldAt' => '2026-10-10 11:20:00']));
		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$paidAt = \payment\Payment::model()
			->join(Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $eSaleMarket['id'])
			->getColumn(new \Sql('m1.paidAt'));

		$this->assertEquals(['2026-10-10'], array_map(fn(string $value) => substr($value, 0, 10), $paidAt));

	}

	/**
	 * Un sceau qui ne se recalcule pas met l'envoi de côté sans lever d'alerte au nom de l'appareil : un faux sceau,
	 * le sceau d'une autre vente, la même vente scellée sous un autre numéro ou sous un autre secret.
	 */
	public function testSealInvalidIsSetAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$sealOfFirst = $this->seal($eSaleMarket, $this->getInput(1))['marketSeal'];

		$cases = [
			'sceau quelconque' => [$this->getInput(2, ['marketSeal' => str_repeat('a', 64)]), NULL],
			'sceau d\'un autre numéro' => [$this->getInput(3, ['marketSeal' => $sealOfFirst]), NULL],
			'autre secret' => [$this->getInput(4), hash('sha256', 'autre')],
		];

		$setAsides = 0;

		foreach($cases as $case => [$input, $secret]) {

			$response = $this->post($eSaleMarket, $input, $secret);

			$this->assertSetAside(MarketDeviceSetAside::SEAL_INVALID, $response, $case);
			$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => ++$setAsides], $this->countWritten($eSaleMarket), $case);

		}

		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure), 'chaque mise de côté se contrôle juste');

	}

	/** La même vente renvoyée sous le même sceau rend la vente reçue, sans rien écrire de plus. */
	public function testSameSealSentAgainGivesTheSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$first = $this->post($eSaleMarket, $this->getInput(1));
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$again = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(200, $again['status'], json_encode($again['body']));
		$this->assertEquals($first['body']['id'], $again['body']['id']);
		$this->assertEquals(TRUE, $again['body']['selling'] ?? NULL, 'le rejeu dit aussi que le marché vend');
		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Un montant que le binaire ne tombe pas juste, 4,35 € : le transtypage seul rendrait 434 centimes au lieu de
	 * 435, et la vente que l'appareil a bien calculée serait mise de côté, puis son renvoi pris pour une autre.
	 */
	public function testAmountNotExactInBinaryIsAccepted(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$input = $this->getInput(1, [
			'items' => [$this->getItem($eSaleMarket, 10000, 43500, 435)],
			'payments' => [['method' => $this->getMethod()['id'], 'amount' => 435]],
		]);

		$first = $this->post($eSaleMarket, $input);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));
		$this->assertEquals(4.35, Sale::model()->whereId($first['body']['id'])->getValue('priceIncludingVat'));

		$again = $this->post($eSaleMarket, $input);
		$this->assertEquals(200, $again['status'], json_encode($again['body']));
		$this->assertEquals($first['body']['id'], $again['body']['id']);

		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Le calcul du serveur ne rend pas celui de l'appareil, ce qui se voit avant toute écriture : un centime d'écart
	 * sur une ligne, un arrondi que la structure n'a pas activé. Des règlements qui ne soldent pas le total ne se
	 * voient qu'une fois la vente écrite, dont le rollBack() emporterait la transaction du test : ce cas est dans
	 * `MarketDeviceAtomic`.
	 */
	public function testMismatchIsSetAside(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', FALSE);

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eMethod = $this->getMethod();

		$cases = [
			'prix unitaire faux d\'un centime' => $this->getInput(1, [
				'items' => [$this->getItem($eSaleMarket, 10000, 30000, 301)],
				'payments' => [['method' => $eMethod['id'], 'amount' => 301]],
			]),
			'arrondi sans arrondi de caisse' => $this->getInput(2, [
				'round' => TRUE,
			]),
		];

		$setAsides = 0;

		foreach($cases as $case => $input) {

			$response = $this->post($eSaleMarket, $input);

			$this->assertSetAside(MarketDeviceSetAside::MISMATCH, $response, $case);
			$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => ++$setAsides], $this->countWritten($eSaleMarket), $case);

		}

	}

	/**
	 * Un article à prix unitaire négatif, une consigne reprise, se vend avec les autres : sa ligne est négative, la
	 * quantité et le règlement restent positifs. C'est la vente relevée en production le 2026-11-18, une bouteille à
	 * 2,45 € et sa consigne à -0,15 €, deux fois, en espèces, qui partait de côté.
	 */
	public function testNegativeUnitPriceLineIsAccepted(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eItemBottle = $this->createItemParent($eSaleMarket, 'Bouteille', 5.5, TRUE, 2.45);
		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 20.0, FALSE, -0.15);

		$input = $this->getInput(1, [
			'items' => [
				['parent' => $eItemBottle['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => 24500, 'unitPriceInitial' => NULL, 'price' => 490, 'packaging' => NULL],
				['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -30, 'packaging' => NULL],
			],
			'payments' => [['method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH)['id'], 'amount' => 460]],
		]);

		$response = $this->post($eSaleMarket, $input);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(4.6, Sale::model()->whereId($response['body']['id'])->getValue('priceIncludingVat'));

		$cItem = Item::model()
			->select(['number', 'unitPrice', 'price'])
			->whereSale($response['body']['id'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals([[2.0, 2.45, 4.9], [2.0, -0.15, -0.3]], $cItem->makeArray(fn(Item $eItem) => [$eItem['number'], $eItem['unitPrice'], $eItem['price']]));
		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Une consigne reprise seule fait une vente à total négatif, que l'appareil règle en rendant l'argent : le
	 * règlement prend le signe du total. C'est la vente relevée par le glaçon du 2026-11-19, une consigne à -0,15 €
	 * rendue en espèces, qui partait de côté pour un écart de calcul. Un règlement de l'autre signe que le total reste
	 * un écart, sur une vente à total négatif comme sur une autre.
	 */
	public function testNegativeTotalSaleIsAccepted(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 5.5, FALSE, -0.15);
		$item = ['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -15, 'packaging' => NULL];

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		$eMethodCheck = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK);

		$response = $this->post($eSaleMarket, $this->getInput(1, [
			'items' => [$item],
			'payments' => [['method' => $eMethodCash['id'], 'amount' => -15]],
		]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eSale = Sale::model()
			->select(['priceIncludingVat', 'preparationStatus'])
			->whereId($response['body']['id'])
			->get();

		$this->assertEquals([-0.15, Sale::DELIVERED], [$eSale['priceIncludingVat'], $eSale['preparationStatus']]);

		$payments = \payment\Payment::model()
			->select(['amountIncludingVat', 'status'])
			->whereSale($response['body']['id'])
			->getCollection()
			->makeArray(fn(\payment\Payment $ePayment): array => [$ePayment['amountIncludingVat'], $ePayment['status']]);

		$this->assertEquals([[-0.15, \payment\Payment::PAID]], $payments);
		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

		$response = $this->post($eSaleMarket, $this->getInput(2, [
			'items' => [$item],
			'payments' => [
				['method' => $eMethodCash['id'], 'amount' => -50],
				['method' => $eMethodCheck['id'], 'amount' => 35],
			],
		]));

		$this->assertSetAside(MarketDeviceSetAside::MISMATCH, $response, 'règlement positif sous un total négatif');
		$this->assertEquals(['ventes' => 1, 'alertes' => 0, 'mises de côté' => 1], $this->countWritten($eSaleMarket));

	}

	/** Avec l'arrondi de caisse, le total arrondi se règle par les montants que l'appareil a posés. */
	public function testRoundIsAcceptedWhenTheStructureRounds(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$response = $this->post($eSaleMarket, $this->getInput(1, [
			'round' => TRUE,
			'items' => [$this->getItem($eSaleMarket, 10000, 30700, 307)],
			'payments' => [['method' => $this->getMethod()['id'], 'amount' => 300]],
		]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eSale = Sale::model()
			->select(['priceIncludingVat', 'paymentStatus'])
			->whereMarketParent($eSaleMarket)
			->get();

		$this->assertEquals(3.0, $eSale['priceIncludingVat']);

	}

	/** Un article qui n'est pas du marché, d'une autre structure compris, met l'envoi de côté avant toute écriture. */
	public function testItemUnknownIsSetAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eSaleMarketOther = $this->openMarket();

		$cases = [
			'article d\'un autre marché' => $this->getItemParent($eSaleMarketOther['id'])['id'],
			'article d\'une autre structure' => Item::model()
				->whereStructure('!=', $this->eStructure)
				->whereProfile(Item::MARKET)
				->getValue('id'),
		];

		$setAsides = 0;

		foreach($cases as $case => $parent) {

			if($parent === NULL) {
				$this->assertTrue(FALSE, $case.' : la base n\'en porte aucun');
				continue;
			}

			$item = $this->getItem($eSaleMarket, 10000, 30000, 300);
			$item['parent'] = $parent;

			$response = $this->post($eSaleMarket, $this->getInput(++$setAsides, ['items' => [$item]]));

			$this->assertSetAside(MarketDeviceSetAside::ITEM_UNKNOWN, $response, $case);
			$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => $setAsides], $this->countWritten($eSaleMarket), $case);

		}

	}

	/**
	 * Un moyen supprimé, ou d'une autre structure, met l'envoi de côté. Un moyen désactivé reste accepté : l'appareil
	 * a pu encaisser hors ligne avant que le gérant le désactive.
	 */
	public function testMethodDeletedIsSetAsideAndInactiveIsAccepted(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eMethodInactive = $this->createMethod('Moyen désactivé du décor', \payment\Method::INACTIVE);
		$eMethodDeleted = $this->createMethod('Moyen supprimé du décor', \payment\Method::DELETED);

		$methodForeign = \payment\Method::model()
			->whereStructure('!=', $this->eStructure)
			->whereStatus(\payment\Method::ACTIVE)
			->getValue('id');

		$this->assertTrue($methodForeign !== NULL, 'la base porte un moyen d\'une autre structure');

		$cases = [
			'moyen supprimé' => $eMethodDeleted['id'],
			'moyen d\'une autre structure' => $methodForeign,
		];

		$sequence = 0;

		foreach($cases as $case => $method) {

			$response = $this->post($eSaleMarket, $this->getInput(++$sequence, ['payments' => [['method' => $method, 'amount' => 300]]]));

			$this->assertSetAside(MarketDeviceSetAside::METHOD_DELETED, $response, $case);
			$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => $sequence], $this->countWritten($eSaleMarket), $case);

		}

		$response = $this->post($eSaleMarket, $this->getInput(++$sequence, ['payments' => [['method' => $eMethodInactive['id'], 'amount' => 300]]]));

		$this->assertEquals(201, $response['status'], 'moyen désactivé : '.json_encode($response['body']));

	}

	protected function createMethod(string $name, string $status): \payment\Method {

		$fw = new \FailWatch();

		// Comme la page de création (method.p.php), qui pose le mode créé par la structure
		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
		]);

		// Un mode naît actif : la suppression ne vaut que pour un mode qui existe (Method::properties(), status.deleted)
		$eMethod->build(\payment\MethodLib::getPropertiesCreate(), ['name' => $name, 'customerType' => \payment\Method::ALL, 'status' => \payment\Method::ACTIVE], new \PropertyList('create'));

		\payment\MethodLib::create($eMethod);

		$eMethod['status'] = $status;

		\payment\MethodLib::update($eMethod, ['status']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $eMethod;

	}

	/** Un service pris par un autre utilisateur de la structure n'envoie rien sous le jeton, pas même une mise de côté. */
	public function testOtherOwnerIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY, eUser: $this->getUser());

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(403, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_not_owner', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/** Un service sans secret, pris avant le scellement, ne prouve aucun envoi : 412, rien n'est gardé. */
	public function testServiceWithoutSecretIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		// Écrit sans le Lib : sa prise exige un secret, et c'est un service d'avant le lot que le cas éprouve
		$eMarketDevice = new MarketDevice([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'key' => self::KEY,
			'secret' => NULL,
			'user' => $this->getAdmin(),
		]);

		MarketDevice::model()->insert($eMarketDevice);

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_unsealed', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

		// La même clé reprise avec un secret ne scelle pas le service après coup : qui la connait en prendrait sinon
		// la file
		$taken = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]);

		$this->assertEquals(412, $taken['status'], json_encode($taken['body']));
		$this->assertEquals('market_device_key_taken', $taken['body'][0]['code'] ?? NULL);
		$this->assertEquals(NULL, MarketDeviceLib::getSecret($eMarketDevice), 'le service reste sans secret');

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_unsealed', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(['ventes' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Une mise de côté écrite avant le lot ne garde que l'en-tête de la vente, sous l'empreinte d'alors : le
	 * contrôle la vérifie telle qu'elle a été signée, et voit encore une retouche.
	 */
	public function testSetAsideWrittenBeforeTheLotIsStillChecked(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDevice['market'] = $eSaleMarket;
		$eMarketDevice['pending'] = 0;

		$content = [
			'key' => self::KEY,
			'sequence' => 1,
			'chainHash' => NULL,
			'soldAt' => \Clock::date().' 08:15:00',
		];

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'marketDevice' => $eMarketDevice,
			'sequence' => 1,
			'content' => $content,
			'reason' => MarketDeviceSetAside::AFTER_CLOSE,
			'user' => $this->getAdmin(),
		]);

		MarketDeviceSetAsideLib::create($eMarketDeviceSetAside);

		$this->assertEquals(hash('sha256', json_encode($content)), MarketDeviceSetAside::model()->whereId($eMarketDeviceSetAside)->getValue('sha256'), 'l\'empreinte est celle du lot L2a');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

		// Sans le Lib : la mise de côté ne se modifie jamais, et c'est la retouche faite hors de lui que le contrôle doit voir
		MarketDeviceSetAside::model()
			->whereId($eMarketDeviceSetAside)
			->update(['content' => ['soldAt' => \Clock::date().' 07:00:00'] + $content]);

		$this->assertEquals([$eMarketDeviceSetAside['id']], array_keys(MarketDeviceSetAsideLib::controlSignatures($this->eStructure)));

	}

	/**
	 * Le secret ne sort jamais : ni de la prise, ni de son renvoi, ni de la lecture du service, ni du journal de
	 * l'API. La même clé reprise sous un autre secret est refusée sans rien changer au service.
	 */
	public function testSecretNeverLeaves(): void {

		$eSaleMarket = $this->openMarket();
		$secret = $this->getSecret(self::KEY);

		$logBefore = (int)\api\Log::model()->getValue(new \Sql('MAX(id)', 'int'));

		$body = ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $secret];

		$first = $this->callApi('POST', 'marketDevice', body: $body);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$again = $this->callApi('POST', 'marketDevice', body: $body);
		$this->assertEquals(200, $again['status'], json_encode($again['body']));

		$read = $this->callApi('GET', 'marketDevice/{id}', get: ['id' => $first['body']['id']]);
		$this->assertEquals(200, $read['status'], json_encode($read['body']));

		foreach(['prise' => $first, 'renvoi' => $again, 'lecture' => $read] as $case => $response) {
			$this->assertFalse(str_contains(json_encode($response['body']), $secret), $case.' : le secret n\'est pas rendu');
			$this->assertFalse(array_key_exists('secret', $response['body']), $case);
		}

		$responses = \api\Log::model()
			->select(['responseBody'])
			->whereId('>', $logBefore)
			->getCollection()
			->getColumn('responseBody');

		$this->assertTrue(count($responses) >= 3, 'les trois appels sont journalisés');
		$this->assertFalse(str_contains(json_encode($responses), $secret), 'ni dans le journal de l\'API');

		$taken = $this->callApi('POST', 'marketDevice', body: ['secret' => hash('sha256', 'autre')] + $body);

		$this->assertEquals(412, $taken['status'], json_encode($taken['body']));
		$this->assertEquals('market_device_key_taken', $taken['body'][0]['code'] ?? NULL);
		$this->assertEquals($secret, MarketDeviceLib::getSecret(new MarketDevice(['id' => $first['body']['id']])), 'le secret du service ne change pas');

		$this->assertFalse(in_array('secret', MarketDevice::getSelection()), 'aucune lecture courante ne charge le secret');
		$this->assertTrue(in_array('secret', MarketDeviceElement::getSelection()), 'la colonne existe bien');

	}

	/**
	 * Q2 (décision du 18/10) : une vente envoyée par un appareil ne se remet pas en cours, ni livrée ni
	 * annulée, ni par le web ni par l'API, alors qu'une vente encaissée en ligne et un marché confirmé le peuvent
	 * toujours. Le web interroge Sale::acceptStatusDraft() par `validate()` sur la collection postée
	 * (`doUpdateDraftCollection`), l'API par `market/{id}/draft` pour le marché ; `sale/{id}/draft` ne connait pas
	 * les ventes de caisse.
	 */
	public function testDeviceSaleDoesNotGoBackToDraft(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eSaleDelivered = $this->sendFromDevice($eSaleMarket, $this->getInput(1));
		$eSaleCanceled = $this->sendFromDevice($eSaleMarket, $this->getInput(2));

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSaleCanceled['id'])]), Sale::CANCELED);

		$eSaleOnline = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']), acceptDeviceEngaged: TRUE);
		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSaleOnline['id'])]), Sale::CANCELED);

		$cases = [
			'livrée par l\'appareil' => [$eSaleDelivered, Sale::DELIVERED, FALSE],
			'annulée après son envoi' => [$eSaleCanceled, Sale::CANCELED, FALSE],
			'encaissée en ligne puis annulée' => [$eSaleOnline, Sale::CANCELED, TRUE],
		];

		foreach($cases as $case => [$eSale, $status, $accepted]) {

			$eSale = SaleLib::getById($eSale['id']);

			$this->assertEquals($status, $eSale['preparationStatus'], $case);
			$this->assertEquals($accepted, $eSale->acceptStatusDraft(), $case);

			// La route demande aussi canWrite, qui tient au compte et non à l'état de la vente
			try {
				new \Collection([$eSale])->validate('acceptStatusDraft');
				$validated = TRUE;
			} catch(\NotExpectedAction) {
				$validated = FALSE;
			}

			$this->assertEquals($accepted, $validated, $case.', doUpdateDraftCollection');

		}

		// La route des ventes ne lit que les ventes hors caisse (api/Sale_0_1beta.a.php, profil SALE) : une vente de
		// caisse n'y existe pas, qu'elle vienne d'un appareil ou non
		foreach([$eSaleDelivered, $eSaleCanceled, $eSaleOnline] as $eSale) {

			$draft = $this->callApi('PATCH', 'sale/{id}/draft', get: ['id' => $eSale['id']]);

			$this->assertEquals(404, $draft['status'], json_encode($draft['body']));

		}

		$eSaleMarketConfirmed = $this->createMarket(['preparationStatus' => Sale::CONFIRMED]);

		$draft = $this->callApi('PATCH', 'market/{id}/draft', get: ['id' => $eSaleMarketConfirmed['id']]);

		$this->assertEquals(200, $draft['status'], 'le marché confirmé revient en brouillon : '.json_encode($draft['body']));

	}

}
?>
