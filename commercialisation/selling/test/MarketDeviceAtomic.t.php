<?php
namespace selling;

/**
 * Ce qu'un envoi d'appareil écrit tient ensemble ou pas du tout (chantier caisse, lots L1, L2a et L2b) : la vente,
 * ses lignes, ses règlements et l'avancée de l'appareil s'écrivent dans une seule transaction
 * (`MarketLib::createFromMarket()`), et un interblocage ne laisse ni ligne ni maillon, puis rend 409.
 *
 * Ce contrat ne se voit pas dans la transaction de décor des autres classes : elle tient lieu de celle qu'on
 * éprouve, et l'annulation emporte tout, `rollBack()` remettant la pile à zéro quel que soit l'étage. Chaque cas
 * rend donc d'abord la transaction de `setUp()`, encore vide, et écrit son décor pour de bon, comme
 * `securing\SignatureLock` : un marché, son produit et l'espèce de celui-ci, un appareil. Il les retire dans un
 * `finally`, avec ce que le cas a pu écrire, puis recompte que rien n'est resté. Les maillons que le cas signe restent :
 * une chaîne signée ne fait que s'allonger, et en retirer un pendant qu'une autre session la prolonge la romprait.
 *
 * L'échec vient de la base et non d'une couture du code : un déclencheur refuse l'écriture de cet appareil-là, et
 * de lui seul, pour ne pas gêner les sessions qui partagent la base de dev. Il lève soit une erreur ordinaire, soit
 * le code 1213 d'un interblocage, que `Database::handleFailure()` traduit en `\DeadLockException` comme pour un
 * vrai.
 *
 * Lancement : dev/test package=selling file=MarketDeviceAtomic
 */
class MarketDeviceAtomicTest extends MarketDeviceFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	const KEY = '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35';

	const TRIGGER = 'zzMarketDeviceAtomicAi';

	/**
	 * Les chaînes que le décor peut allonger : celle des mises de côté, et celle des ventes, qu'une vente reçue pour de
	 * bon signe en maillon. Le contrôle de fin de cas les parcourt.
	 */
	const SIGNATURE_SOURCES = [\securing\Signature::MARKET_DEVICE_SET_ASIDE, \securing\Signature::SALE];

	const FAILURE = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::TRIGGER."'";
	const DEADLOCK = "SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = '".self::TRIGGER."'";

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function getDocumentSales(): int {

		return Configuration::model()
			->whereStructure($this->eStructure)
			->getValue('documentSales');

	}

	protected function getDocumentCustomers(): int {

		return Configuration::model()
			->whereStructure($this->eStructure)
			->getValue('documentCustomers');

	}

	protected function getBase(): string {
		return MarketDevice::model()->field(MarketDevice::model()->getDatabase());
	}

	/**
	 * Un déclencheur qui joue `$signal` avant `$event` (INSERT ou UPDATE) sur la table de `$model`, celle des
	 * appareils par défaut, pour la seule ligne qui vérifie `$condition`.
	 */
	protected function setTrigger(string $event, string $condition, string $signal, \ModuleModel $model = new MarketDeviceModel()): void {

		$table = $model->field($model->getDatabase()).'.'.$model->field($model->getTable());

		$this->dropTrigger();

		MarketDevice::model()->pdo()->exec('CREATE TRIGGER '.$this->getBase().'.'.self::TRIGGER.' BEFORE '.$event.' ON '.$table.' FOR EACH ROW BEGIN IF '.$condition.' THEN '.$signal.'; END IF; END');

	}

	protected function dropTrigger(): void {
		MarketDevice::model()->pdo()->exec('DROP TRIGGER IF EXISTS '.$this->getBase().'.'.self::TRIGGER);
	}

	/**
	 * Le décor validé pour de bon, sous la transaction de `setUp()` rendue : un marché du jour et son article, et un
	 * service ouvert quand `$hasService` est vrai, puis le cas, puis le retrait de tout ce qu'il a pu écrire.
	 */
	protected function runOnDecor(bool $hasService, \Closure $case): void {

		// Rien n'est encore écrit dans la transaction de setUp() : la rendre laisse la suite se valider pour de bon
		$this->getTransactionModel()->rollBack();

		$this->cleanKilledDecors();

		$documentSales = $this->getDocumentSales();
		$documentCustomers = $this->getDocumentCustomers();
		$market = NULL;
		$sales = [];
		$setAsides = [];

		$apiLogLast = \api\Log::model()
			->whereReference($this->eStructure['id'])
			->sort(['id' => SORT_DESC])
			->getValue('id') ?? 0;

		$signatureLast = \securing\Signature::model()
			->sort(['id' => SORT_DESC])
			->getValue('id') ?? 0;

		try {

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING], $market);

			$eMarketDevice = new MarketDevice();

			if($hasService) {

				// Écrit sans le Lib : la prise de service signe, et un maillon ne se retire pas d'une chaîne sans la
				// rompre pour la suite. Seul compte ici un service ouvert, que build() n'aurait rien à refuser
				$eMarketDevice = new MarketDevice([
					'structure' => $this->eStructure,
					'market' => $eSaleMarket,
					'key' => self::KEY,
					'secret' => $this->getSecret(self::KEY),
					'user' => $this->getAdmin(),
				]);

				MarketDevice::model()->insert($eMarketDevice);

			}

			$case($eSaleMarket, $eMarketDevice, $documentSales);

		} finally {

			$this->dropTrigger();

			if($market !== NULL) {
				[$sales, $setAsides] = $this->cleanDecor($market);
			}

			$this->cleanTraces($apiLogLast);

			ConfigurationLib::updateProperty($this->eStructure, 'documentSales', $documentSales);
			ConfigurationLib::updateProperty($this->eStructure, 'documentCustomers', $documentCustomers);

			// En dernier : le produit n'a besoin que du retrait des lignes qui le citent, et son échec ne doit pas priver
			// le reste de son retrait
			$this->cleanProducts();

		}

		$this->assertEquals(
			['marché' => 0, 'ventes' => 0, 'articles' => 0, 'historique' => 0, 'appareils' => 0, 'déclencheur' => 0, 'alertes' => 0, 'mises de côté' => 0, 'numéros de document tirés' => 0, 'numéros de client tirés' => 0, 'notifications en file' => 0, 'journal de l\'API' => 0, 'maillons du marché' => 0, 'maillons signés hors du décor' => 0],
			$this->countLeft($market, $sales, $setAsides, $documentSales, $documentCustomers, $apiLogLast, $signatureLast),
			'le décor validé par le cas est retiré en entier'
		);

		foreach(self::SIGNATURE_SOURCES as $source) {
			$this->assertEquals([], $this->controlChain($source, $signatureLast), 'la chaîne '.$source.' tient après le retrait du décor');
		}

	}

	/**
	 * Le décor d'un lancement tué avant la fin de son `finally` reste validé en base, et son service, écrit sans le
	 * Lib, n'a pas de maillon : le contrôle de la chaîne des services de la structure le relève dans toutes les classes
	 * qui le lancent. Un lancement concurrent tient son décor depuis moins d'une heure, que la borne épargne, comptée en
	 * SQL sur l'horloge qui a daté l'appareil. Le décor se retrouve par son appareil, que `cleanDecor()` retire en
	 * dernier : celui des cas `runOnDecor(FALSE, …)`, qui n'en écrivent pas, ne se retrouve pas.
	 */
	protected function cleanKilledDecors(): void {

		$cMarketDevice = MarketDevice::model()
			->select(['market'])
			->whereStructure($this->eStructure)
			->whereKey(self::KEY)
			->whereCreatedAt('<', new \Sql('NOW() - INTERVAL 1 HOUR'))
			->getCollection();

		foreach($cMarketDevice as $eMarketDevice) {
			$this->cleanDecor($eMarketDevice['market']['id']);
		}

	}

	/** Le journal de l'API, que l'envoi écrit hors de la vente. */
	protected function cleanTraces(int $apiLogLast): void {

		$cLog = $this->getApiLogs($apiLogLast)
			->select('id')
			->getCollection();

		foreach($cLog as $eLog) {
			\api\LogLib::delete($eLog);
		}

	}

	protected function getApiLogs(int $apiLogLast): \api\LogModel {

		return \api\Log::model()
			->whereReference($this->eStructure['id'])
			->whereId('>', $apiLogLast)
			->whereRoute('IN', ['marketDevice', 'marketDevice/{id}/return', 'marketDevice/{id}/replacePayment', 'marketSale', 'marketSale/notPaid']);

	}

	/**
	 * Retirés par le modèle : une vente d'appareil et un marché ne se suppriment pas par leur Lib, ni leurs lignes
	 * avec eux, et ni l'appareil, ni l'alerte, ni la mise de côté, ni l'historique n'ont de suppression. Aucune règle de module n'est à tenir sur
	 * un décor. Les maillons des ventes et des mises de côté restent dans leur chaîne. Rend les ventes et les mises de
	 * côté retirées, que l'historique et les maillons citent encore.
	 */
	protected function cleanDecor(int $market): array {

		$cSale = Sale::model()
			->select(['id'])
			->whereMarketParent($market)
			->getCollection();

		$sales = array_merge([$market], $cSale->getIds());

		History::model()->whereSale('IN', $sales)->delete();
		Item::model()->whereSale('IN', $sales)->delete();

		if($cSale->notEmpty()) {
			\payment\Payment::model()->whereSale('IN', $cSale)->delete();
			Sale::model()->whereId('IN', $cSale)->delete();
		}

		$setAsides = MarketDeviceSetAside::model()
			->whereMarket($market)
			->getColumn('id');

		MarketDeviceSetAside::model()->whereMarket($market)->delete();

		// La tâche que la mise de côté met en file pour notifier : son exécution citerait un marché retiré
		$cTask = \queue\Task::model()
			->select('id')
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::MARKET_DEVICE_SET_ASIDE))
			->whereElement($market)
			->getCollection();

		foreach($cTask as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

		MarketDeviceAlert::model()->whereMarket($market)->delete();
		Sale::model()->whereId($market)->delete();

		// En dernier : `cleanKilledDecors()` retrouve un décor par son appareil
		MarketDevice::model()->whereMarket($market)->delete();

		return [$sales, $setAsides];

	}

	/**
	 * Ce que le cas a laissé en base : tout doit être à zéro en fin de méthode. Ses maillons restent, et seul se compte
	 * celui qu'il a signé à tort : sur le marché, ou sur autre chose qu'une vente ou une mise de côté du décor. Ce
	 * dernier compte prend aussi les maillons qu'une autre session signerait sur la même structure pendant le cas.
	 */
	protected function countLeft(int $market, array $sales, array $setAsides, int $documentSales, int $documentCustomers, int $apiLogLast, int $signatureLast): array {

		return [
			'marché' => Sale::model()->whereId($market)->count(),
			'ventes' => Sale::model()->whereMarketParent($market)->count(),
			'articles' => Item::model()->whereSale('IN', $sales)->count(),
			'historique' => History::model()->whereSale('IN', $sales)->count(),
			'appareils' => MarketDevice::model()->whereMarket($market)->count(),
			'déclencheur' => (int)MarketDevice::model()->pdo()->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_NAME = \''.self::TRIGGER.'\'')->fetchColumn(),
			'alertes' => MarketDeviceAlert::model()->whereMarket($market)->count(),
			'mises de côté' => MarketDeviceSetAside::model()->whereMarket($market)->count(),
			'numéros de document tirés' => $this->getDocumentSales() - $documentSales,
			'numéros de client tirés' => $this->getDocumentCustomers() - $documentCustomers,
			'notifications en file' => \queue\Task::model()
				->whereReference($this->eStructure['id'])
				->whereAction(\notification\NotificationLib::getAction(NotificationLib::MARKET_DEVICE_SET_ASIDE))
				->whereElement($market)
				->count(),
			'journal de l\'API' => $this->getApiLogs($apiLogLast)->count(),
			'maillons du marché' => \securing\Signature::model()->whereSource(\securing\Signature::SALE)->whereReference($market)->count(),
			'maillons signés hors du décor' => \securing\Signature::model()
				->select(['source', 'reference'])
				->whereId('>', $signatureLast)
				->getCollection()
				->find(fn(\securing\Signature $e) => match($e['source']) {
					\securing\Signature::SALE => in_array($e['reference'], $sales),
					\securing\Signature::MARKET_DEVICE_SET_ASIDE => in_array($e['reference'], $setAsides),
					default => FALSE,
				} === FALSE)
				->count(),
		];

	}

	protected function getInput(int $sequence): array {

		return [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::datetime(),
		];

	}

	protected function getSignatures(string $source): int {

		return \securing\Signature::model()
			->whereSource($source)
			->count();

	}

	/**
	 * Un poste ouvert engage le marché : la vente créée sans clé y est refusée sous le verrou du marché, et défaite avec
	 * son numéro de document. Ce refus rend la transaction entière, comme celui d'un marché clos, d'où le décor validé.
	 */
	public function testOnlineSaleIsRefusedOnceDeviceEngaged(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$fw = new \FailWatch();
			$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

			$this->assertEquals(['Sale::market.online'], array_column($fw->get(), 1), 'le poste a gagné, la vente en ligne est refusée');
			$this->assertTrue($eSale->empty(), 'aucune vente rendue');
			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente écrite');
			$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document, celui de la vente est rendu');

		});

	}

	public function testSaleIsNotKeptWhenTheDeviceCannotMoveOn(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$this->setTrigger('UPDATE', 'OLD.id = '.(int)$eMarketDevice['id'], self::FAILURE);

			$failed = NULL;

			try {
				$this->sendFromDevice($eSaleMarket, $this->getInput(1));
			} catch(\Throwable $e) {
				$failed = $e->getMessage();
			}

			$this->assertTrue($failed !== NULL and str_contains($failed, self::TRIGGER), 'l\'appareil ne peut pas avancer : '.var_export($failed, TRUE));

			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la vente créée avant l\'échec est annulée avec lui');
			$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'));
			$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document, celui de la vente est rendu');

		});

	}

	/**
	 * P1 et condition 8 de l'architecte : le marché que l'appelant tient vend encore, celui de la base est clos. La
	 * vente insérée est défaite avec son numéro de document, rien n'est reçu sous la transaction, et l'envoi est mis
	 * de côté dans une transaction neuve, où le service avance une seule fois.
	 */
	public function testSaleOnAMarketClosedDuringTheSendIsSetAside(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			// Sans le Lib : MarketLib::close() clôt le marché en entier, quand le cas ne veut que la ligne que la
			// création relit sous verrou
			Sale::model()->update(new Sale(['id' => $eSaleMarket['id']]), ['preparationStatus' => Sale::DELIVERED]);

			$this->assertTrue($eSaleMarket->isMarketSelling(), 'l\'élément de l\'appelant croit le marché ouvert');

			$signatures = $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertFalse($eSale->exists(), 'aucune vente n\'est rendue');
			$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $eSale['eMarketDeviceSetAside']['reason']);
			$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');

			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la vente est défaite');
			$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document, celui de la vente est rendu');
			$this->assertEquals(0, MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(), 'aucune alerte de clôture');
			$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count());
			$this->assertEquals($signatures + 1, $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE), 'un maillon');

			$this->assertEquals(1, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service avance une seule fois, par la mise de côté');

		});

	}

	/**
	 * Lot L2b : des règlements qui ne soldent pas le total ne se voient qu'une fois la vente écrite et relue. La
	 * vente est défaite avec ses lignes, ses règlements et son numéro de document, et l'envoi est mis de côté
	 * entier dans une transaction neuve, où le service avance une seule fois.
	 */
	public function testSaleWhosePaymentsDoNotSettleItIsSetAside(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$signatures = $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE);
			$payments = \payment\Payment::model()->whereStructure($this->eStructure)->count();

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1) + [
				'payments' => [['method' => $this->getMethod()['id'], 'amount' => 299]],
			]);

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertFalse($eSale->exists(), 'aucune vente n\'est rendue');
			$this->assertEquals(MarketDeviceSetAside::MISMATCH, $eSale['eMarketDeviceSetAside']['reason'] ?? NULL);
			$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');

			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la vente est défaite');
			$this->assertEquals($payments, \payment\Payment::model()->whereStructure($this->eStructure)->count(), 'ses règlements aussi');
			$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document, celui de la vente est rendu');
			$this->assertEquals(0, MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(), 'aucune alerte');
			$this->assertEquals($signatures + 1, $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE), 'un maillon');
			$this->assertEquals(1, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service avance une seule fois, par la mise de côté');

		});

	}

	/**
	 * La trace du client retiré s'écrit dans la transaction de la vente : la vente défaite après son écriture
	 * l'emporte avec elle, et l'historique ne garde pas le client d'une vente qui n'existe pas.
	 */
	public function testCustomerTraceIsUndoneWithTheSale(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1) + [
				'customer' => 2000000000,
				'payments' => [['method' => $this->getMethod()['id'], 'amount' => 299]],
			]);

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertEquals(MarketDeviceSetAside::MISMATCH, $eSale['eMarketDeviceSetAside']['reason'] ?? NULL);

			$this->assertEquals(0, History::model()->whereStructure($this->eStructure)->whereComment('Customer #2000000000 unknown')->count(), 'aucune trace');

		});

	}

	/**
	 * Un paiement différé dont la vente écrite ne rend pas le total que le vendeur a vu : la vente, ses lignes et son
	 * numéro de document sont défaits, rien n'est mis de côté, et le service ne bouge pas.
	 */
	public function testNotPaidSaleWhoseTotalDiffersIsUndone(): void {

		$customers = Customer::model()->whereStructure($this->eStructure)->count();

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			// Validé pour de bon comme le reste du décor, et retiré à la fin du cas : la vente refusée ne le cite plus
			$eCustomer = $this->createCustomerIndividual();

			try {
				$this->sendNotPaidWithAWrongTotal($eSaleMarket, $eMarketDevice, $documentSales, $eCustomer);
			} finally {
				CustomerLib::delete($eCustomer);
			}

		});

		$this->assertEquals($customers, Customer::model()->whereStructure($this->eStructure)->count(), 'le client du décor est retiré');

	}

	/**
	 * Le même total faux, envoyé par l'API (`POST marketSale/notPaid`) : le refus est un 400 qui nomme l'écart, et rien
	 * ne reste du marché, ni vente, ni numéro de document, ni mise de côté.
	 */
	public function testNotPaidSaleWhoseTotalDiffersIsUndoneByTheApi(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();

			try {

				$sales = Sale::model()->whereStructure($this->eStructure)->count();

				$response = $this->callApi('POST', 'marketSale/notPaid', [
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
					'total' => 299,
				]);

				$this->assertEquals([400, 'Sale::market.notPaidMismatch'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($response['body']));
				$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');

				$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'la vente est défaite');
				$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document');
				$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'rien n\'est mis de côté');
				$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service ne bouge pas');

			} finally {
				CustomerLib::delete($eCustomer);
			}

		});

	}

	protected function sendNotPaidWithAWrongTotal(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales, Customer $eCustomer): void {

		$sales = Sale::model()->whereStructure($this->eStructure)->count();

		$fw = new \FailWatch();

		$eSale = MarketLib::createNotPaidFromMarketDevice(SaleLib::getById($eSaleMarket['id']), [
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
			'total' => 299,
		], $this->getAdmin());

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('Sale::market.notPaidMismatch'), json_encode($fw->get()));
		$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');

		$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'la vente est défaite');
		$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document, celui de la vente est rendu');
		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'rien n\'est mis de côté');
		$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le service ne bouge pas');

	}

	/**
	 * P1 et condition 4 de l'architecte : le service est rendu par un autre appareil pendant l'envoi, ce que seule
	 * la lecture verrouillante de `createFromMarket()` voit, celle d'avant la transaction l'ayant lu ouvert. La vente
	 * insérée est défaite avec son numéro de document, et l'envoi est mis de côté sous le motif du service rendu,
	 * que le marché vende encore ou non. Le service ne bouge pas : sa séquence a été signée au rendu.
	 */
	public function testSaleOnAServiceReturnedDuringTheSendIsSetAside(): void {

		$cases = [
			'marché qui vend' => FALSE,
			'marché clos en plus' => TRUE,
		];

		foreach($cases as $case => $isClosed) {

			$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) use($case, $isClosed) {

				if($isClosed) {

					// Sans le Lib, pour la même raison que dans testSaleOnAMarketClosedDuringTheSendIsSetAside()
					Sale::model()->update(new Sale(['id' => $eSaleMarket['id']]), ['preparationStatus' => Sale::DELIVERED]);

				}

				$signatures = $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

				$fw = new \FailWatch();

				$eSale = $this->sendWhileTheServiceIsReturned($eSaleMarket, $eMarketDevice, $case);

				$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));
				$this->assertFalse($eSale->exists(), $case.' : aucune vente n\'est rendue');
				$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $eSale['eMarketDeviceSetAside']['reason'] ?? NULL, $case);
				$this->assertFalse(Sale::model()->inTransaction(), $case.' : plus rien n\'est ouvert');

				$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), $case.' : la vente est défaite');
				$this->assertEquals(1, $this->getDocumentSales() - $documentSales, $case.' : seul le marché a tiré un numéro de document, celui de la vente est rendu');
				$this->assertEquals(0, MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(), $case.' : aucune alerte');
				$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), $case.' : une mise de côté');
				$this->assertEquals($signatures + 1, $this->getSignatures(\securing\Signature::MARKET_DEVICE_SET_ASIDE), $case.' : un maillon');

				$eMarketDeviceRead = MarketDevice::model()
					->select(['status', 'sequence'])
					->whereId($eMarketDevice)
					->get();

				$this->assertEquals(MarketDevice::RETURNED, $eMarketDeviceRead['status'], $case);
				$this->assertEquals(0, $eMarketDeviceRead['sequence'], $case.' : la séquence du service rendu ne bouge plus');

				$anomalies = MarketDeviceSetAsideLib::controlSignatures($this->eStructure);
				$this->assertEquals(NULL, $anomalies[$eSale['eMarketDeviceSetAside']['id']] ?? NULL, $case.' : la mise de côté se contrôle juste');

			});

		}

	}

	/**
	 * Envoie la vente 1 pendant qu'un second processus rend le service. Un déclencheur fait attendre l'insertion de
	 * la vente, entre la lecture du service d'avant la transaction et sa lecture verrouillante : le second processus
	 * guette cette attente sur la connexion de ce test, rend le service et valide, ce qu'un déclencheur seul ne
	 * saurait faire, le rollBack() de la vente défaisant tout ce qu'il écrit dans la même transaction.
	 */
	protected function sendWhileTheServiceIsReturned(Sale $eSaleMarket, MarketDevice $eMarketDevice, string $case): Sale {

		$connection = (int)MarketDevice::model()->pdo()->query('SELECT CONNECTION_ID()')->fetchColumn();

		$this->setTrigger('INSERT', 'NEW.marketDevice = '.(int)$eMarketDevice['id'], 'SET @'.self::TRIGGER.' = SLEEP(3)', new SaleModel());

		// Écrit sans le Lib : le rendu signe, et un maillon ne se retire pas d'une chaîne sans la rompre pour la
		// suite. Seul compte ici que le rendu soit validé pendant l'attente, et build() n'aurait rien à refuser
		$code = 'fwrite(STDOUT, "ready\n");
			$deadline = microtime(TRUE) + 20;
			while(microtime(TRUE) < $deadline and \selling\MarketDevice::model()->pdo()->query("SELECT STATE FROM information_schema.PROCESSLIST WHERE ID = '.$connection.'")->fetchColumn() !== "User sleep") {
				usleep(10000);
			}
			if(microtime(TRUE) < $deadline) {
				\selling\MarketDevice::model()->update(new \selling\MarketDevice(["id" => '.(int)$eMarketDevice['id'].']), ["status" => \selling\MarketDevice::RETURNED, "returnedAt" => new \Sql("NOW()")]);
				fwrite(STDOUT, "returned\n");
			}';

		$process = proc_open([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, '-r', $code], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		$ready = fgets($pipes[1]);

		$this->assertEquals("ready\n", $ready, $case.' : le second processus démarre');

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1));

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);

		proc_close($process);

		$this->assertEquals("returned\n", $output, $case.' : le service est rendu pendant l\'attente de l\'insertion, et pas avant '.$errors);

		return $eSale;

	}

	/**
	 * C1 et C4 : un interblocage sous chacune des trois routes rend 409, que l'appareil lit comme « à renvoyer après
	 * une attente », et ne laisse ni ligne ni maillon.
	 */
	public function testDeadlockWhenTakingAServiceAnswers409(): void {

		$this->runOnDecor(FALSE, function(Sale $eSaleMarket) {

			$this->setTrigger('INSERT', 'NEW.market = '.(int)$eSaleMarket['id'], self::DEADLOCK);

			$signatures = $this->getSignatures(\securing\Signature::MARKET_DEVICE);

			$response = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]);

			$this->assertEquals(409, $response['status'], json_encode($response['body']));
			$this->assertEquals('market_device_retry', $response['body'][0]['code'] ?? NULL);
			$this->assertFalse(MarketDevice::model()->inTransaction());
			$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count(), 'aucun service');
			$this->assertEquals($signatures, $this->getSignatures(\securing\Signature::MARKET_DEVICE), 'aucun maillon');

		});

	}

	public function testDeadlockWhenReturningAServiceAnswers409(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice) {

			$this->setTrigger('UPDATE', 'OLD.id = '.(int)$eMarketDevice['id'], self::DEADLOCK);

			$signatures = $this->getSignatures(\securing\Signature::MARKET_DEVICE);

			$response = $this->callApi('PATCH', 'marketDevice/{id}/return', body: ['sequence' => 0, 'pending' => 0], get: ['id' => $eMarketDevice['id']]);

			$this->assertEquals(409, $response['status'], json_encode($response['body']));
			$this->assertEquals('market_device_retry', $response['body'][0]['code'] ?? NULL);
			$this->assertEquals(MarketDevice::OPEN, MarketDevice::model()->whereId($eMarketDevice)->getValue('status'), 'le service reste ouvert');
			$this->assertEquals($signatures, $this->getSignatures(\securing\Signature::MARKET_DEVICE), 'aucun maillon');

		});

	}

	public function testDeadlockWhenSendingASaleAnswers409(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$this->setTrigger('UPDATE', 'OLD.id = '.(int)$eMarketDevice['id'], self::DEADLOCK);

			$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1)));

			$this->assertEquals(409, $response['status'], json_encode($response['body']));
			$this->assertEquals('market_device_retry', $response['body'][0]['code'] ?? NULL);
			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente');
			$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'aucun numéro de document en plus de celui du marché');
			$this->assertEquals(0, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'));

		});

	}

	/**
	 * Le remplacement du mode d'un règlement passe par la même garde : un interblocage sur le règlement d'une vente
	 * reçue rend 409 sans détail, et le règlement garde son mode, sans trace ni maillon de plus.
	 */
	public function testDeadlockWhenReplacingAPaymentAnswers409(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice) {

			$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
			$eMethodCheck = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK);

			if($this->assertDecorPresent($eMethodCash->notEmpty() and $eMethodCheck->notEmpty(), 'les modes espèces et chèque sur la structure du décor') === FALSE) {
				return;
			}

			$signaturesBefore = $this->getSignatures(\securing\Signature::SALE);

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1) + [
				'payments' => [['method' => $eMethodCash['id'], 'amount' => 300]],
			]);

			$this->assertTrue($fw->ok() and $eSale->exists(), 'la vente est reçue : '.json_encode($fw->get()));

			$signatures = $this->getSignatures(\securing\Signature::SALE);

			$this->assertTrue($signatures > $signaturesBefore, 'la vente reçue signe ses maillons');

			$this->setTrigger('UPDATE', 'OLD.sale = '.(int)$eSale['id'], self::DEADLOCK, new \payment\PaymentModel());

			$replacedAt = \Clock::datetime();

			$response = $this->callApi('PATCH', 'marketDevice/{id}/replacePayment', body: [
				'sequence' => 1,
				'from' => $eMethodCash['id'],
				'to' => $eMethodCheck['id'],
				'replacedAt' => $replacedAt,
				'replaceSeal' => MarketDeviceLib::sealReplace($this->getSecret(self::KEY), $eMarketDevice, 1, $eMethodCash['id'], $eMethodCheck['id'], $replacedAt),
			], get: ['id' => $eMarketDevice['id']]);

			$this->assertEquals(409, $response['status'], json_encode($response['body']));
			$this->assertEquals('market_device_retry', $response['body'][0]['code'] ?? NULL);
			$this->assertEquals(['type', 'code', 'message'], array_keys($response['body'][0] ?? []), 'sans data');
			$this->assertFalse(MarketDevice::model()->inTransaction());

			$methods = \payment\Payment::model()
				->select(['method'])
				->whereSale($eSale)
				->getCollection()
				->makeArray(fn(\payment\Payment $e) => $e['method']['id']);

			$this->assertEquals([$eMethodCash['id']], $methods, 'le règlement reste en espèces');
			$this->assertEquals(0, HistoryLib::getPaymentMethodReplacedBySales(new \Collection([$eSale['id'] => $eSale]))->count(), 'aucune trace de remplacement');
			$this->assertEquals($signatures, $this->getSignatures(\securing\Signature::SALE), 'aucun maillon');

		});

	}

	/** Hors de l'API, le même interblocage sort du Lib tel quel : c'est la route seule qui le traduit en 409. */
	public function testDeadlockLeavesTheLibAsItIs(): void {

		$this->runOnDecor(FALSE, function(Sale $eSaleMarket) {

			$this->setTrigger('INSERT', 'NEW.market = '.(int)$eSaleMarket['id'], self::DEADLOCK);

			$caught = NULL;

			try {

				MarketDeviceLib::create(new MarketDevice([
					'structure' => $this->eStructure,
					'market' => $eSaleMarket,
					'key' => self::KEY,
					'secret' => $this->getSecret(self::KEY),
					'user' => $this->getAdmin(),
				]));

			} catch(\Throwable $e) {
				$caught = $e;
			}

			$this->assertTrue($caught instanceof \DeadLockException, $caught === NULL ? 'rien n\'est levé' : get_class($caught));
			$this->assertFalse(MarketDevice::model()->inTransaction(), 'le Lib a rendu sa transaction');

		});

	}

	/** Le différé par défaut, au nom de `$eCustomer`, sous la clé d'envoi `$notPaidKey`. */
	protected function getNotPaidInput(Sale $eSaleMarket, Customer $eCustomer, string $notPaidKey): array {

		return [
			'key' => self::KEY,
			'notPaidKey' => $notPaidKey,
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

	/** L'empreinte que l'envoi de `$input` calcule, construite par les mêmes fonctions que lui. */
	protected function getNotPaidSha256(Sale $eSaleMarket, array $input): string {

		$eMarketDevice = new MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
		]);

		$eMarketDevice->build(['key'], $input, new \PropertyList('create'));

		return MarketDeviceNotPaidLib::getSha256($eSaleMarket, MarketDeviceLib::buildNotPaidContent($eMarketDevice, $input));

	}

	/**
	 * Une seconde connexion, ouverte en transaction, qui pose la ligne de la clé `$notPaidKey` au nom de `$eUser` et la
	 * valide ou non selon `$commit`. Écrite sans le Lib, et sans build() : c'est l'envoi concurrent que le cas simule,
	 * dont la ligne ne se lit pas sur la connexion du test, et ses valeurs sont celles qu'un premier envoi poserait.
	 */
	protected function insertNotPaidKeyElsewhere(Sale $eSaleMarket, string $notPaidKey, string $sha256, \user\User $eUser, bool $commit): \Database {

		$model = MarketDeviceNotPaid::model();

		$database = new \Database('selling');
		$database->beginTransaction();

		$database->exec('INSERT INTO '.$model->field($model->getDatabase()).'.'.$model->field($model->getTable()).' (`structure`, `key`, `sha256`, `sale`, `user`, `createdAt`) VALUES ('.(int)$this->eStructure['id'].', '.$database->quote($notPaidKey).', '.$database->quote($sha256).', '.(int)$eSaleMarket['id'].', '.(int)$eUser['id'].', '.$database->quote(\Clock::datetime()).')');

		if($commit) {
			$database->commit();
		}

		return $database;

	}

	/**
	 * Retirée par le modèle : une clé d'envoi n'a pas de suppression, et le décor validé pour de bon ne doit pas la
	 * laisser derrière lui.
	 */
	protected function deleteNotPaidKey(string $notPaidKey): void {
		MarketDeviceNotPaid::model()->whereKey($notPaidKey)->delete();
	}

	/**
	 * L'envoi de `$input` dans une transaction de l'appelant dont l'instantané est figé avant qu'une autre connexion
	 * valide la ligne de la même clé au nom de `$eUserElsewhere` : une lecture simple de la clé ne la verrait pas, la
	 * lecture verrouillante la trouve. Les sorties d'avant l'insertion valident la transaction vide de l'envoi sans
	 * défaire celle de l'appelant, que le cas rend ensuite.
	 */
	protected function sendAgainstAKeyCommittedElsewhere(Sale $eSaleMarket, array $input, \user\User $eUserElsewhere): Sale {

		$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);
		$sha256 = $this->getNotPaidSha256($eSaleMarketRead, $input);

		Sale::model()->beginTransaction();

		// Une lecture simple en première instruction fige l'instantané de la transaction, sans la ligne
		$this->assertEquals(0, MarketDeviceNotPaid::model()->whereKey($input['notPaidKey'])->count(), 'la clé n\'est pas encore posée');

		$this->insertNotPaidKeyElsewhere($eSaleMarket, $input['notPaidKey'], $sha256, $eUserElsewhere, TRUE);

		try {
			$eSale = MarketLib::createNotPaidFromMarketDevice($eSaleMarketRead, $input, $this->getAdmin());
			$this->assertTrue(Sale::model()->inTransaction(), 'la transaction de l\'appelant reste ouverte');
		} finally {
			Sale::model()->rollBack();
		}

		return $eSale;

	}

	/**
	 * La ligne de la même clé, validée par un autre envoi après que l'instantané de la transaction a été figé : la
	 * lecture verrouillante la trouve et rend la vente de l'autre envoi, sans vente de plus.
	 */
	public function testNotPaidDuplicateKey(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();
			$notPaidKey = bin2hex(random_bytes(16));

			try {

				$sales = Sale::model()->whereStructure($this->eStructure)->count();

				$fw = new \FailWatch();

				$eSale = $this->sendAgainstAKeyCommittedElsewhere($eSaleMarket, $this->getNotPaidInput($eSaleMarket, $eCustomer, $notPaidKey), $this->getAdmin());

				$this->assertTrue($fw->ok(), json_encode($fw->get()));
				$this->assertEquals([$eSaleMarket['id'], TRUE], [$eSale['id'] ?? NULL, $eSale['replayed'] ?? NULL], 'la vente de l\'autre envoi, rendue en renvoi');
				$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente de plus');
				$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document');
				$this->assertEquals(1, MarketDeviceNotPaid::model()->whereKey($notPaidKey)->count(), 'la seule ligne de l\'autre envoi');

			} finally {
				$this->deleteNotPaidKey($notPaidKey);
				CustomerLib::delete($eCustomer);
			}

		});

	}

	/** La même course, la ligne validée au nom d'une autre personne : le conflit, sans vente ni référence. */
	public function testNotPaidDuplicateKeyOtherPerson(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();
			$notPaidKey = bin2hex(random_bytes(16));

			$eUserOther = \user\User::model()
				->select('id')
				->whereEmail('decor.f1.planning@example.org')
				->get();

			if($this->assertDecorPresent($eUserOther->notEmpty(), 'le compte decor.f1.planning@example.org') === FALSE) {
				return;
			}

			try {

				$sales = Sale::model()->whereStructure($this->eStructure)->count();

				$fw = new \FailWatch();

				$eSale = $this->sendAgainstAKeyCommittedElsewhere($eSaleMarket, $this->getNotPaidInput($eSaleMarket, $eCustomer, $notPaidKey), $eUserOther);

				$this->assertTrue($eSale->empty(), 'aucune vente rendue');
				$this->assertEquals(['MarketDeviceNotPaid::keyConflict'], array_column($fw->get(), 1), 'le conflit');
				$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente de plus');

			} finally {
				$this->deleteNotPaidKey($notPaidKey);
				CustomerLib::delete($eCustomer);
			}

		});

	}

	/**
	 * L'insertion de la clé bute sur l'index unique sans qu'aucune ligne validée ne se relise ensuite : un déclencheur
	 * pose la ligne dans la transaction même de l'envoi, à l'insertion de la vente, et le doublon la défait avec elle.
	 * L'envoi est à refaire, 409 `market_sale_not_created` sous l'API, et rien n'est écrit.
	 */
	public function testDuplicateWithNothingToReadIsSentAgain(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();
			$notPaidKey = bin2hex(random_bytes(16));

			$model = MarketDeviceNotPaid::model();

			try {

				$this->setTrigger('INSERT', 'NEW.marketParent = '.(int)$eSaleMarket['id'], 'INSERT INTO '.$model->field($model->getDatabase()).'.'.$model->field($model->getTable()).' (`structure`, `key`, `sha256`, `sale`, `user`, `createdAt`) VALUES ('.(int)$this->eStructure['id'].', \''.$notPaidKey.'\', \''.str_repeat('0', 64).'\', 0, 0, \''.\Clock::datetime().'\')', new SaleModel());

				$fw = new \FailWatch();

				$eSale = MarketLib::createNotPaidFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $this->getNotPaidInput($eSaleMarket, $eCustomer, $notPaidKey), $this->getAdmin());

				$this->assertTrue($eSale->empty(), 'aucune vente rendue');
				$this->assertEquals(['Sale::market.createOnline'], array_column($fw->get(), 1), 'l\'envoi est à refaire');
				$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');
				$this->assertEquals(0, MarketDeviceNotPaid::model()->whereKey($notPaidKey)->count(), 'aucune clé');
				$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la vente est défaite');
				$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document');

			} finally {
				$this->dropTrigger();
				$this->deleteNotPaidKey($notPaidKey);
				CustomerLib::delete($eCustomer);
			}

		});

	}

	/**
	 * Un envoi refusé après l'insertion de sa clé, à la sortie de caisse de la vente, ne laisse pas la clé : elle se
	 * défait avec la vente, et le renvoi de la même clé n'aurait rien à retrouver.
	 */
	public function testRefusedSendLeavesNoKey(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();
			$notPaidKey = bin2hex(random_bytes(16));

			try {

				// La sortie de caisse d'une vente de ce marché, celle de dissociateMarketSale(), après l'insertion de la clé
				$this->setTrigger('UPDATE', 'OLD.marketParent = '.(int)$eSaleMarket['id'].' AND NEW.marketParent IS NULL', self::FAILURE, new SaleModel());

				$failed = NULL;

				try {
					MarketLib::createNotPaidFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $this->getNotPaidInput($eSaleMarket, $eCustomer, $notPaidKey), $this->getAdmin());
				} catch(\Throwable $e) {
					$failed = $e->getMessage();
				}

				$this->assertTrue($failed !== NULL and str_contains($failed, self::TRIGGER), 'la sortie de caisse est refusée : '.var_export($failed, TRUE));
				$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');
				$this->assertEquals(0, MarketDeviceNotPaid::model()->whereKey($notPaidKey)->count(), 'la clé est défaite avec la vente');
				$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la vente est défaite');
				$this->assertEquals(1, $this->getDocumentSales() - $documentSales, 'seul le marché a tiré un numéro de document');

			} finally {
				$this->deleteNotPaidKey($notPaidKey);
				CustomerLib::delete($eCustomer);
			}

		});

	}

	/**
	 * Un premier envoi en cours tient la ligne de configuration de la structure et a posé sa clé sans la valider, et le
	 * marché a été clos depuis : le renvoi attend le verrou, puis rend 409 `market_sale_not_created`, sans rien écrire,
	 * et non le refus du marché clos, que le premier envoi peut encore démentir en validant.
	 */
	public function testReplayWaitsForTheFirstSend(): void {

		$this->runOnDecor(TRUE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$eCustomer = $this->createCustomerIndividual();
			$notPaidKey = bin2hex(random_bytes(16));

			$input = $this->getNotPaidInput($eSaleMarket, $eCustomer, $notPaidKey);

			// Sans la clôture du produit, qui demanderait les services rendus : seul compte que le marché ne vende plus
			Sale::model()->update($eSaleMarket, ['preparationStatus' => Sale::DELIVERED]);

			$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);

			$pdo = Sale::model()->pdo();
			$timeout = (int)$pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();

			$configuration = Configuration::model();
			$database = NULL;

			try {

				$database = $this->insertNotPaidKeyElsewhere($eSaleMarket, $notPaidKey, $this->getNotPaidSha256($eSaleMarketRead, $input), $this->getAdmin(), FALSE);
				$database->query('SELECT id FROM '.$configuration->field($configuration->getDatabase()).'.'.$configuration->field($configuration->getTable()).' WHERE structure = '.(int)$this->eStructure['id'].' FOR UPDATE')->fetchAll();

				$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

				$sales = Sale::model()->whereStructure($this->eStructure)->count();

				$fw = new \FailWatch();

				$eSale = MarketLib::createNotPaidFromMarketDevice($eSaleMarketRead, $input, $this->getAdmin());

				$this->assertTrue($eSale->empty(), 'aucune vente rendue');
				$this->assertEquals(['Sale::market.createOnline'], array_column($fw->get(), 1), 'le renvoi est à refaire, et non refusé');
				$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');
				$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente écrite');

			} finally {
				$database?->rollBack();
				$pdo->exec('SET SESSION innodb_lock_wait_timeout = '.$timeout);
				$this->deleteNotPaidKey($notPaidKey);
				CustomerLib::delete($eCustomer);
			}

		});

	}

	/**
	 * La propriété d'InnoDB dont dépend la lecture de la clé, mesurée et non déduite : la lecture verrouillante de la
	 * configuration fige déjà l'instantané de la transaction, et une lecture simple ne voit pas la ligne qu'une autre
	 * connexion valide ensuite. Seule une lecture verrouillante de la clé, celle de
	 * `MarketDeviceNotPaidLib::getByKeyForUpdate()`, lit la dernière version validée, que le renvoi doit trouver.
	 */
	public function testKeyReadAfterTheLockSeesTheCommit(): void {

		$this->runOnDecor(FALSE, function(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $documentSales) {

			$notPaidKey = bin2hex(random_bytes(16));

			try {

				Sale::model()->beginTransaction();

				Configuration::model()
					->select('id')
					->whereStructure($this->eStructure)
					->getForUpdate();

				$this->insertNotPaidKeyElsewhere($eSaleMarket, $notPaidKey, str_repeat('0', 64), $this->getAdmin(), TRUE);

				$this->assertTrue(MarketDeviceNotPaidLib::getByKey($notPaidKey)->empty(), 'une lecture simple ne voit pas la ligne validée après le verrou');
				$this->assertTrue(MarketDeviceNotPaidLib::getByKeyForUpdate($notPaidKey)->notEmpty(), 'la lecture verrouillante la voit');

			} finally {
				Sale::model()->rollBack();
				$this->deleteNotPaidKey($notPaidKey);
			}

		});

	}

	/**
	 * C3 : seul un interblocage rend 409, en \DeadLockException d'une écriture ou en \PDOException de code 1213 d'une
	 * lecture verrouillante. La transaction ouverte est rendue, ici celle de `setUp()`. Une autre \PDOException n'est
	 * pas un interblocage et passe telle quelle, sans rien rendre.
	 */
	public function testDeadlockExceptionAnswers409(): void {
		$this->assertRetry(new \DeadLockException('Deadlock found when trying to get lock'), TRUE);
	}

	public function testPdoExceptionOfADeadlockAnswers409(): void {

		$exception = new \PDOException('Deadlock found when trying to get lock');
		$exception->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

		$this->assertRetry($exception, TRUE);

	}

	public function testOtherPdoExceptionIsNotCaught(): void {

		$exception = new \PDOException('Lock wait timeout exceeded');
		$exception->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded'];

		$this->assertRetry($exception, FALSE);

		// La transaction de setUp() est restée ouverte : le test la rend lui-même, n'ayant rien écrit
		$this->getTransactionModel()->rollBack();

	}

	protected function assertRetry(\Throwable $exception, bool $isDeadlock): void {

		$this->assertTrue(MarketDevice::model()->inTransaction(), 'la transaction de setUp() tient lieu de celle de l\'écriture');

		$fw = new \FailWatch();

		$caught = NULL;

		try {
			MarketDevice_0_1betaApi::writeOrRetry(fn() => throw $exception);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		if($isDeadlock) {
			$this->assertTrue($caught instanceof \ApiException and $caught->getStatusCode() === 409, $caught === NULL ? 'rien n\'est levé' : get_class($caught));
			$this->assertEquals('market_device_retry', $caught?->getCode());
			$this->assertFalse(MarketDevice::model()->inTransaction(), 'la pile est rendue');
			$this->assertTrue($fw->has('MarketDevice::retry'), 'le Lib pose le refus que la session reçoit et que l\'API traduit');
		} else {
			$this->assertTrue($caught === $exception, 'l\'exception passe telle quelle');
			$this->assertTrue($fw->ok(), 'sans refus');
			$this->assertTrue(MarketDevice::model()->inTransaction(), 'rien n\'est rendu');
		}

	}

}
?>
