<?php
namespace selling;

/**
 * L'envoi d'un appareil qui ne peut pas devenir une vente (chantier caisse, lot L2a) : le marché ne vend plus, ou
 * le service a été rendu. Depuis le lot L2b, la vente est mise de côté entière, sous sa forme scellée, et signée,
 * hors des totaux, sans numéro de document, et l'API répond 202. Le même envoi renvoyé rend la même ligne. Le motif
 * se fixe sur le service relu sous son verrou. Les motifs que le contenu de la vente lève sont éprouvés dans
 * `MarketDeviceSale`.
 *
 * La clôture validée pendant l'envoi, qui défait la vente déjà insérée, est éprouvée dans `MarketDeviceAtomic`,
 * dont le décor survit à l'annulation.
 *
 * Lancement : dev/test package=selling file=MarketDeviceSetAside
 */
class MarketDeviceSetAsideTest extends MarketDeviceFixtureTest {

	const KEY = '6a7b8c9d-0e1f-4a2b-8c3d-4e5f6a7b8c9d';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché clos, où l'appareil a pris son service pendant la vente. */
	protected function closedMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		return [SaleLib::getById($eSaleMarket['id']), $eMarketDevice];

	}

	protected function getInput(int $sequence, ?string $chainHash = NULL, array $more = []): array {

		return $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => $chainHash,
			'soldAt' => \Clock::date().' 08:15:00',
		];

	}

	protected function post(Sale $eSaleMarket, array $input): array {
		return $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $input));
	}

	protected function getDocumentSales(): int {

		return Configuration::model()
			->whereStructure($this->eStructure)
			->getValue('documentSales');

	}

	protected function getSignatures(): int {

		return \securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE_SET_ASIDE)
			->count();

	}

	protected function getDevice(MarketDevice $eMarketDevice): array {

		return MarketDevice::model()
			->select(['status', 'sequence', 'chainHash', 'pending'])
			->whereId($eMarketDevice)
			->get()
			->extracts(['status', 'sequence', 'chainHash', 'pending']);

	}

	public function testSendAfterCloseIsSetAside(): void {

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		$documentSales = $this->getDocumentSales();
		$signatures = $this->getSignatures();

		$chainHash = MarketDeviceLib::chain(NULL, 1);

		$response = $this->post($eSaleMarket, $this->getInput(1, $chainHash));

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $response['body']['setAside']['reason'] ?? NULL);
		$this->assertEquals(1, $response['body']['setAside']['marketSequence'] ?? NULL);
		$this->assertEquals(FALSE, $response['body']['selling'] ?? NULL, 'le poste apprend que le marché ne vend plus');

		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente');
		$this->assertEquals($documentSales, $this->getDocumentSales(), 'aucun numéro de document tiré');
		$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
		$this->assertEquals($signatures + 1, $this->getSignatures(), 'un maillon');

		$eMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereId($response['body']['setAside']['id'])
			->get();

		$input = $this->seal($eSaleMarket, $this->getInput(1, $chainHash));

		// La forme scellée, relue par getCanonical(), MySQL rendant les clés d'un json dans son ordre à lui
		$this->assertEquals(MarketDeviceLib::getCanonical([
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'sequence' => 1,
			'chainHash' => $chainHash,
			'soldAt' => \Clock::date().' 08:15:00',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => $input['items'],
			'payments' => $input['payments'],
		]), MarketDeviceLib::getCanonical($eMarketDeviceSetAside['content']), 'la vente est gardée entière');
		$this->assertEquals($eMarketDevice['id'], $eMarketDeviceSetAside['marketDevice']['id']);

		$this->assertEquals(['status' => MarketDevice::OPEN, 'sequence' => 1, 'chainHash' => $chainHash, 'pending' => 0], $this->getDevice($eMarketDevice), 'le service ouvert avance, sans quoi il ne pourrait pas être rendu');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	public function testSameSendGivesTheSameLine(): void {

		[$eSaleMarket] = $this->closedMarket();

		$first = $this->post($eSaleMarket, $this->getInput(1));
		$signatures = $this->getSignatures();

		$cases = [
			'renvoi' => $this->getInput(1),
			'file différente' => $this->getInput(1, more: ['pending' => 5]),
			'champ en trop' => $this->getInput(1, more: ['note' => 'glissé par un tiers']),
		];

		foreach($cases as $case => $input) {

			$response = $this->post($eSaleMarket, $input);

			$this->assertEquals(202, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals($first['body']['setAside']['id'], $response['body']['setAside']['id'] ?? NULL, $case.' : la même ligne');

		}

		$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
		$this->assertEquals($signatures, $this->getSignatures(), 'sans second maillon');
		$this->assertTrue(array_key_exists('note', MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->getValue('content')) === FALSE, 'le champ en trop n\'est pas gardé');

		$other = $this->post($eSaleMarket, $this->getInput(1, MarketDeviceLib::chain(NULL, 1)));

		$this->assertEquals(202, $other['status'], json_encode($other['body']));
		$this->assertTrue($other['body']['setAside']['id'] !== $first['body']['setAside']['id'], 'le même numéro avec un autre maillon est une autre ligne');
		$this->assertEquals(2, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());

	}

	/**
	 * Un numéro mis de côté sur un marché fini, puis renvoyé une fois le marché remis en vente, ne devient pas une
	 * vente : l'encaissement serait à la fois hors des totaux et dedans. Le renvoi rend la mise de côté déjà
	 * gardée, même sous un autre maillon, et le numéro suivant devient bien une vente. Seul un marché terminé se
	 * remet en vente, un marché clos ne se rouvre pas.
	 */
	public function testSetAsideSequenceDoesNotBecomeASale(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		SaleLib::updatePreparationStatus(SaleLib::getById($eSaleMarket['id']), Sale::DELIVERED);

		$first = $this->post($eSaleMarket, $this->getInput(1));
		$this->assertEquals(202, $first['status'], json_encode($first['body']));

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);
		$this->assertEquals(200, $open['status'], 'le marché est remis en vente : '.json_encode($open['body']));

		$documentSales = $this->getDocumentSales();
		$signatures = $this->getSignatures();

		$cases = [
			'renvoi' => $this->getInput(1),
			'autre maillon' => $this->getInput(1, MarketDeviceLib::chain(NULL, 1)),
		];

		foreach($cases as $case => $input) {

			$response = $this->post($eSaleMarket, $input);

			$this->assertEquals(202, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals($first['body']['setAside']['id'], $response['body']['setAside']['id'] ?? NULL, $case.' : la mise de côté déjà gardée');

		}

		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente');
		$this->assertEquals($documentSales, $this->getDocumentSales(), 'aucun numéro de document tiré');
		$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
		$this->assertEquals($signatures, $this->getSignatures(), 'sans second maillon');
		$this->assertEquals(1, $this->getDevice($eMarketDevice)['sequence'], 'le service n\'avance pas une seconde fois');

		$next = $this->post($eSaleMarket, $this->getInput(2));

		$this->assertEquals(201, $next['status'], 'le numéro suivant est une vente du marché remis en vente : '.json_encode($next['body']));
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

	}

	/**
	 * L'anonymisation garde `content` tel quel (KEEP de selling\\MarketDeviceSetAside dans commercialisation/selling/lib/Data.o.php),
	 * ce qui ne vaut que pour des ids, des nombres, une heure et des empreintes, sans donnée personnelle ni libellé.
	 * Une clé de plus, à quelque niveau que ce soit, se rejuge là-bas.
	 */
	public function testContentKeepsTheSameKeys(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$content = MarketDeviceLib::buildContent(
			new MarketDevice(['key' => self::KEY]),
			new Sale(['marketParent' => $eSaleMarket, 'marketSequence' => 1, 'marketChainHash' => NULL, 'marketSoldAt' => \Clock::date().' 08:15:00']),
			$this->seal($eSaleMarket, $this->getInput(1))
		);

		$message = 'buildContent() a changé de clés. Rejuger le KEEP de content dans commercialisation/selling/lib/Data.o.php (selling\\MarketDeviceSetAside), puis ce test : une donnée personnelle y resterait en clair sur une copie anonymisée, et l\'effacer ferait échouer le contrôle d\'empreinte';

		$this->assertEquals(['market', 'key', 'sequence', 'chainHash', 'soldAt', 'discountPercent', 'discountValue', 'round', 'items', 'payments'], array_keys($content), $message);
		$this->assertEquals(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging'], array_keys($content['items'][0]), $message);
		$this->assertEquals(['method', 'amount'], array_keys($content['payments'][0]), $message);

		// Le client n'entre que par son id, comme `customer` des ventes : le KEEP vaut encore
		$contentWithCustomer = MarketDeviceLib::buildContent(
			new MarketDevice(['key' => self::KEY]),
			new Sale(['marketParent' => $eSaleMarket, 'marketSequence' => 1, 'marketChainHash' => NULL, 'marketSoldAt' => \Clock::date().' 08:15:00']),
			$this->seal($eSaleMarket, $this->getInput(1, more: ['customer' => 12]))
		);

		$this->assertEquals(['market', 'key', 'sequence', 'chainHash', 'soldAt', 'discountPercent', 'discountValue', 'round', 'customer', 'items', 'payments'], array_keys($contentWithCustomer), $message);
		$this->assertTrue(MarketDeviceLib::isCanonical($contentWithCustomer), 'la mise de côté avec client est canonique');
		$this->assertEquals(
			MarketDeviceSetAsideLib::getSha256($contentWithCustomer),
			MarketDeviceSetAsideLib::getSha256(array_reverse($contentWithCustomer, TRUE)),
			'son empreinte ne dépend pas de l\'ordre des clés relu en base'
		);

	}

	public function testSendWithoutServiceIsRefused(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_no_service', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count());

	}

	/**
	 * Le service rendu est figé : l'envoi qui arrive encore, marché ouvert ou non, est mis de côté sous
	 * SERVICE_RETURNED, et seule l'heure du dernier passage bouge.
	 */
	public function testSendAfterReturnIsSetAsideAndTheServiceStaysFrozen(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$this->send($eSaleMarket, 1);
		$this->returnService($eMarketDevice, 1);

		$before = $this->getDevice($eMarketDevice);

		$response = $this->post($eSaleMarket, $this->getInput(2));

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $response['body']['setAside']['reason'] ?? NULL, 'le marché vend encore, c\'est le service qui est rendu');

		$this->assertEquals($before, $this->getDevice($eMarketDevice), 'la séquence signée au rendu ne bouge pas');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure), 'le contrôle du service reste juste');

	}

	/**
	 * P1, dans l'ordre où l'appelant a lu le service ouvert et un marché fini : le rendu est validé en base
	 * entre-temps. Le motif se fixe sous le verrou de l'appareil, quel que soit l'état du marché.
	 */
	public function testReasonIsReadOnTheServiceUnderLock(): void {

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		$eMarketDeviceRead = MarketDeviceLib::getByKey($eSaleMarket, self::KEY);
		$eMarketDeviceRead['market'] = $eSaleMarket;
		$eMarketDeviceRead['pending'] = 0;

		$this->assertTrue($eMarketDeviceRead->isOpen() and $eMarketDeviceRead->acceptSetAside(), 'l\'appelant lit un service ouvert sur un marché fini');

		$this->returnService($eMarketDevice, 0);

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'marketParent' => $eSaleMarket,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'marketSoldAt' => NULL,
		]);

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'marketDevice' => $eMarketDeviceRead,
			'sequence' => 1,
			'content' => MarketDeviceLib::buildContent($eMarketDeviceRead, $eSale, $this->seal($eSaleMarket, $this->getInput(1))),
			'reason' => NULL,
			'user' => $this->getAdmin(),
		]);

		$before = $this->getDevice($eMarketDevice);

		MarketDeviceSetAsideLib::create($eMarketDeviceSetAside);

		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $eMarketDeviceSetAside['reason']);
		$this->assertEquals($before, $this->getDevice($eMarketDevice), 'l\'élément périmé ne fait pas avancer le service rendu');
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure));

	}

	/** La reprise, avec le même élément périmé : receive() relit le service sous verrou et ne l'avance pas. */
	public function testReceiveDoesNotMoveAReturnedService(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eSale = $this->send($eSaleMarket, 2);

		$eMarketDeviceRead = $eSale['marketDevice'];
		$this->assertTrue($eMarketDeviceRead->isOpen());

		$this->returnService($eMarketDevice, 2);

		$before = $this->getDevice($eMarketDevice);

		$eSale['marketSequence'] = 3;

		MarketDeviceLib::receive($eMarketDeviceRead, $eSale, NULL);

		$this->assertEquals($before, $this->getDevice($eMarketDevice));
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure));

	}

	/**
	 * Écrites sans le Lib : le plafond se juge sur un compte, et 500 envois signés un par un ne prouveraient rien
	 * de plus que des lignes posées d'un coup, qu'aucune règle du module n'a à valider.
	 */
	protected function fill(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $number, int $from = 1): void {

		$cMarketDeviceSetAside = new \Collection();

		for($sequence = $from; $sequence < $from + $number; $sequence++) {

			$cMarketDeviceSetAside[] = new MarketDeviceSetAside([
				'structure' => $this->eStructure,
				'market' => $eSaleMarket,
				'marketDevice' => $eMarketDevice,
				'sequence' => $sequence,
				'reason' => MarketDeviceSetAside::AFTER_CLOSE,
				'content' => ['key' => $eMarketDevice['key'], 'sequence' => $sequence, 'chainHash' => NULL, 'soldAt' => NULL],
				'sha256' => hash('sha256', (string)$sequence),
			]);

		}

		MarketDeviceSetAside::model()->insert($cMarketDeviceSetAside);

	}

	public function testSetAsideIsCappedByDevice(): void {

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		$this->fill($eSaleMarket, $eMarketDevice, SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE);

		$response = $this->post($eSaleMarket, $this->getInput(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE + 1));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_set_aside_limit', $response['body'][0]['code'] ?? NULL, 'la vente reste dans l\'appareil');
		$this->assertEquals(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
		$this->assertEquals(0, $this->getDevice($eMarketDevice)['sequence'], 'l\'appareil n\'avance pas sur un refus');

	}

	/** Une mise de côté reprise ou écartée par le gérant rouvre la place : le renvoi que l'appareil gardait passe. */
	public function testHandledSetAsideFreesTheCap(): void {

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		$this->fill($eSaleMarket, $eMarketDevice, SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE);

		$input = $this->getInput(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE + 1);

		$this->assertEquals(412, $this->post($eSaleMarket, $input)['status'], 'le plafond est atteint');

		MarketDeviceSetAside::model()
			->whereMarketDevice($eMarketDevice)
			->whereSequence(1)
			->update(['status' => MarketDeviceSetAside::DISMISSED]);

		$response = $this->post($eSaleMarket, $input);

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE + 1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'le renvoi est mis de côté à la place libérée');

	}

	public function testSetAsideIsCappedByMarket(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$perDevice = SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_MARKET / SellingSetting::MARKET_DEVICE_OPEN;

		$this->assertTrue($perDevice < SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE, 'chaque appareil reste sous son propre plafond');

		$cMarketDevice = new \Collection();

		for($number = 1; $number <= SellingSetting::MARKET_DEVICE_OPEN; $number++) {
			$cMarketDevice[] = $this->takeService($eSaleMarket, sprintf('%08x-0000-4000-8000-000000000000', $number));
		}

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

		foreach($cMarketDevice as $eMarketDevice) {
			$this->fill($eSaleMarket, $eMarketDevice, $perDevice);
		}

		$response = $this->post($eSaleMarket, $this->getInput($perDevice + 1, more: ['key' => sprintf('%08x-0000-4000-8000-000000000000', 1)]));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_set_aside_limit', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_MARKET, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());

	}

	/** Le contrôle voit un contenu retouché en base, que son empreinte signée ne rend plus. */
	public function testControlSeesATamperedContent(): void {

		[$eSaleMarket] = $this->closedMarket();

		$response = $this->post($eSaleMarket, $this->getInput(1));
		$id = $response['body']['setAside']['id'];

		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

		$content = MarketDeviceSetAside::model()
			->whereId($id)
			->getValue('content');

		$cases = [
			'un montant' => array_replace_recursive($content, ['payments' => [['amount' => 1]]]),
			'une ligne de plus' => array_replace($content, ['items' => [...$content['items'], $content['items'][0]]]),
			'une clé retirée' => array_diff_key($content, ['round' => TRUE]),
			'une clé de ligne ajoutée' => array_replace_recursive($content, ['items' => [['name' => 'Tomates']]]),
		];

		foreach($cases as $case => $contentTampered) {

			// Sans le Lib : la mise de côté ne se modifie jamais, et c'est la retouche faite hors de lui que le contrôle doit voir
			MarketDeviceSetAside::model()
				->whereId($id)
				->update(['content' => $contentTampered]);

			$this->assertEquals([$id], array_keys(MarketDeviceSetAsideLib::controlSignatures($this->eStructure)), $case);

		}

	}

	/** Les demandes de notification du marché en file, qu'un passage du runner n'a pas encore traitées. */
	protected function countNotifications(Sale $eSaleMarket): int {

		return \queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::MARKET_DEVICE_SET_ASIDE))
			->whereElement($eSaleMarket['id'])
			->count();

	}

	/**
	 * Une mise de côté prévient les gérants une fois validée. Un renvoi rejoué et un envoi refusé au plafond n'ont
	 * rien écrit, et ne demandent rien.
	 */
	public function testSetAsideQueuesTheNotificationOnlyWhenWritten(): void {

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		$this->assertEquals(0, $this->countNotifications($eSaleMarket));

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(1, $this->countNotifications($eSaleMarket), 'la mise de côté demande la notification');

		$this->clearNotifications($eSaleMarket);

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(0, $this->countNotifications($eSaleMarket), 'un renvoi rejoué ne demande rien');

		$this->fill($eSaleMarket, $eMarketDevice, SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE - 1, 2);

		$response = $this->post($eSaleMarket, $this->getInput(SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE + 1));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals(0, $this->countNotifications($eSaleMarket), 'un refus au plafond ne demande rien');

	}

	/**
	 * La notification va aux administrateurs seuls, sur toute structure qui tient des marchés : la déclaration est
	 * écrite en entier, et un vendeur qui n'administre pas la voit verrouillée.
	 */
	public function testNotificationIsForAdministrators(): void {

		$declaration = \notification\NotificationLib::getType(NotificationLib::MARKET_DEVICE_SET_ASIDE);

		$this->assertEquals('admin', $declaration['right']);
		$this->assertEquals('hasMarket', $declaration['feature']);
		$this->assertFalse($declaration['pilotage'], 'hors offre Pilotage');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		// Toutes les fonctionnalités que les types déclarent, pour que chacun se juge, et les marchés seuls
		$features = array_fill_keys(array_diff(\structure\Feature::model()->getProperties(), ['id', 'structure']), FALSE);
		$features['hasMarket'] = TRUE;

		$eStructure->conf(\structure\Feature::class)->merge($features);

		foreach([
			'administrateur' => [TRUE, FALSE],
			'vendeur' => [FALSE, TRUE]
		] as $case => [$admin, $locked]) {

			$eMember = new \structure\Member([
				'id' => 1,
				'notifications' => [],
				'role' => new \structure\Role([
					'admin' => $admin,
					'accounting' => \structure\Role::DENIED,
					'selling' => TRUE,
					'planning' => \structure\Role::DENIED,
					'productionAnalyze' => FALSE,
					'productionObserve' => FALSE,
					'commercialisationAnalyze' => FALSE,
				])
			]);

			$this->assertEquals($locked, \notification\NotificationLib::getSettings($eStructure, $eMember)[NotificationLib::MARKET_DEVICE_SET_ASIDE]['locked'], $case);

		}

	}

	protected function clearNotifications(Sale $eSaleMarket): void {

		$cTask = \queue\Task::model()
			->select(['id'])
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::MARKET_DEVICE_SET_ASIDE))
			->whereElement($eSaleMarket['id'])
			->getCollection();

		foreach($cTask as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

	}

	protected function send(Sale $eSaleMarket, int $sequence): Sale {

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence));

		$this->assertTrue($fw->ok(), 'l\'envoi est accepté : '.json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'l\'envoi est une vente');

		return $eSale;

	}

}
?>
