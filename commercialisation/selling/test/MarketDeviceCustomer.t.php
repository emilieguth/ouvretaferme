<?php
namespace selling;

/**
 * Le client d'une vente envoyée par l'appareil (chantier caisse, lot L3c-client). La vente est déjà encaissée quand
 * elle arrive : son client ne la fait jamais refuser. Un client absorbé par une fusion est suivi jusqu'à sa fiche
 * conservée, un client inactif, professionnel, collectif, supprimé ou d'une autre structure est retiré, et l'écart
 * se trace dans l'historique de la vente, dans sa transaction. Une vente de caisse reste au prix particulier et à la
 * remise de l'appareil, quel que soit son client.
 *
 * Changer ensuite le client d'une vente scellée trace l'ancien, relu sous verrou, et la remise d'un client ne
 * s'applique qu'à une vente de caisse en cours.
 *
 * Le client se relit toujours en base, sur la vente, ses lignes et ses règlements, après l'écriture : l'élément
 * rendu par le Lib porterait la valeur d'une étape de build() même si l'écriture en avait posé une autre.
 *
 * Lancement : dev/test package=selling file=MarketDeviceCustomer
 */
class MarketDeviceCustomerTest extends MarketDeviceFixtureTest {

	const KEY = '7f3b9d21-4c6e-4a8f-b2d5-1e9c7a3f5b80';

	/** Un id qu'aucun client ne porte, assez haut pour ne jamais être tiré en dev. */
	const CUSTOMER_UNKNOWN = 2000000000;

	const EVENTS = ['sale-customer-dropped', 'sale-customer-changed'];

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function getInput(int $sequence, array $more = []): array {

		return $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:15:00',
		];

	}

	/** Un envoi que la caisse reçoit en vente. */
	protected function receive(Sale $eSaleMarket, array $input, string $case = ''): Sale {

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $input);

		$this->assertTrue($fw->ok(), $case.' : aucun refus, '.json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), $case.' : la vente est reçue');

		return $eSale;

	}

	/** Le client relu en base sur la vente, ses lignes et ses règlements, NULL pour aucun. */
	protected function getCustomers(Sale $eSale): array {

		$customer = fn(\Element $e): ?int => $e['customer']->empty() ? NULL : $e['customer']['id'];

		return [
			'vente' => $customer(Sale::model()->select(['customer'])->whereId($eSale)->get()),
			'lignes' => array_values(array_unique(Item::model()->select(['customer'])->whereSale($eSale)->getCollection()->makeArray($customer))),
			'règlements' => array_values(array_unique(\payment\Payment::model()->select(['customer'])->whereSale($eSale)->getCollection()->makeArray($customer))),
		];

	}

	protected function assertCustomer(?int $customer, Sale $eSale, string $case): void {

		$this->assertEquals([
			'vente' => $customer,
			'lignes' => [$customer],
			'règlements' => [$customer],
		], $this->getCustomers($eSale), $case);

	}

	/** Les lignes d'historique du lot sur la vente, dans leur ordre d'écriture. */
	protected function getTrace(Sale $eSale): array {

		$events = Event::model()
			->whereFqn('IN', self::EVENTS)
			->getColumn('id');

		$this->assertEquals(2, count($events), 'les deux événements de la migration 2026-10-19-caisse-client-historique');

		$cHistory = History::model()
			->select(['comment', 'event' => ['fqn']])
			->whereSale($eSale)
			->whereEvent('IN', $events)
			->sort(['id' => SORT_ASC])
			->getCollection();

		return $cHistory->makeArray(fn(History $eHistory): array => [$eHistory['event']['fqn'], $eHistory['comment']]);

	}

	public function testValidCustomerIsSet(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomer['id']]));

		$this->assertCustomer($eCustomer['id'], $eSale, 'client posé');
		$this->assertEquals(Sale::PRIVATE, Sale::model()->whereId($eSale)->getValue('type'));
		$this->assertEquals([], $this->getTrace($eSale), 'rien à tracer');

	}

	/**
	 * Un client professionnel remisé : la caisse vend à des particuliers (lot R20), il est retiré comme un point de
	 * vente collectif, et la vente garde le prix particulier et la remise de l'appareil.
	 */
	public function testProCustomerKeepsTheDeviceSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual(['type' => Customer::PRO, 'commercialName' => 'Caisse Pro '.uniqid(), 'discount' => 10]);

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomer['id']]));

		$this->assertCustomer(NULL, $eSale, 'client professionnel retiré');
		$this->assertEquals([['sale-customer-dropped', 'Customer #'.$eCustomer['id'].' pro']], $this->getTrace($eSale));

		$this->assertEquals(
			['type' => Sale::PRIVATE, 'taxes' => Sale::INCLUDING, 'discountPercent' => 0, 'priceIncludingVat' => 3.0],
			Sale::model()->select(['type', 'taxes', 'discountPercent', 'priceIncludingVat'])->whereId($eSale)->get()->extracts(['type', 'taxes', 'discountPercent', 'priceIncludingVat'])
		);

		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'aucun écart de calcul');

	}

	public function testMergedCustomerIsFollowed(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerA = $this->createCustomerIndividual();
		$eCustomerK = $this->createCustomerIndividual();
		$eCustomerL = $this->createCustomerIndividual();

		$this->mergeCustomer($eCustomerK, $eCustomerA);

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomerA['id']]), 'un saut');

		$this->assertCustomer($eCustomerK['id'], $eSale, 'la fiche conservée');
		$this->assertEquals([['sale-customer-changed', 'Customer #'.$eCustomerA['id'].' merged #'.$eCustomerK['id']]], $this->getTrace($eSale));

		// K est absorbée à son tour : A pointe encore K, que rien ne repointe
		$this->mergeCustomer($eCustomerL, $eCustomerK);

		$eSale = $this->receive($eSaleMarket, $this->getInput(2, ['customer' => $eCustomerA['id']]), 'deux sauts');

		$this->assertCustomer($eCustomerL['id'], $eSale, 'la dernière fiche conservée');
		$this->assertEquals([['sale-customer-changed', 'Customer #'.$eCustomerA['id'].' merged #'.$eCustomerL['id']]], $this->getTrace($eSale));

	}

	/** La fusion ne demande pas que la fiche conservée reste active ni qu'elle soit un particulier. */
	public function testUnusableKeptCustomerIsDropped(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerA = $this->createCustomerIndividual();
		$eCustomerK = $this->createCustomerIndividual();

		$this->mergeCustomer($eCustomerK, $eCustomerA);
		$this->disableCustomer($eCustomerK);

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomerA['id']]), 'fiche conservée inactive');

		$this->assertCustomer(NULL, $eSale, 'fiche conservée inactive');
		$this->assertEquals([['sale-customer-dropped', 'Customer #'.$eCustomerA['id'].' merged #'.$eCustomerK['id'].' inactive']], $this->getTrace($eSale));

		$eCustomerB = $this->createCustomerIndividual();
		$eCustomerCollective = $this->createCustomerIndividual([
			'destination' => Customer::COLLECTIVE,
			'name' => 'Point de vente du décor '.uniqid(),
		]);

		$this->mergeCustomer($eCustomerCollective, $eCustomerB);

		$eSale = $this->receive($eSaleMarket, $this->getInput(2, ['customer' => $eCustomerB['id']]), 'fiche conservée collective');

		$this->assertCustomer(NULL, $eSale, 'fiche conservée collective');
		$this->assertEquals([['sale-customer-dropped', 'Customer #'.$eCustomerB['id'].' merged #'.$eCustomerCollective['id'].' collective']], $this->getTrace($eSale));

	}

	/**
	 * Rien dans le schéma n'interdit un cycle sur mergedTo, A → K et K → A. La chaîne s'arrête sur la fiche déjà vue,
	 * et la vente part anonyme au lieu de boucler.
	 */
	public function testMergeCycleEndsAnonymous(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerA = $this->createCustomerIndividual();
		$eCustomerK = $this->createCustomerIndividual();

		$this->mergeCustomer($eCustomerK, $eCustomerA);

		$eCustomerK['status'] = Customer::INACTIVE;
		$eCustomerK['mergedTo'] = $eCustomerA;

		// Sans le Lib : merge() refuse de conserver une fiche absorbée (CustomerMergeLib::merge()), donc ni build()
		// ni le Lib ne posent un cycle, que la lecture doit pourtant savoir traverser
		Customer::model()->select(['status', 'mergedTo'])->update($eCustomerK);

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomerA['id']]), 'cycle');

		$this->assertCustomer(NULL, $eSale, 'cycle');
		$this->assertEquals([['sale-customer-dropped', 'Customer #'.$eCustomerA['id'].' unknown']], $this->getTrace($eSale));

	}

	/** Aucun refus, aucun nom : le commentaire ne porte que l'id reçu et une raison, et l'id n'est écrit nulle part ailleurs. */
	public function testUnusableCustomerIsDropped(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerInactive = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomerInactive);

		$eCustomerDeleted = $this->createCustomerIndividual();
		CustomerLib::delete($eCustomerDeleted);

		$eCustomerCollective = $this->getCustomerOther();

		$eCustomerForeign = Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eCustomerForeign->notEmpty(), 'un client d\'une autre structure que celle du test') === FALSE) {
			return;
		}

		$cases = [
			'désactivé' => [$eCustomerInactive['id'], 'inactive'],
			'supprimé' => [$eCustomerDeleted['id'], 'unknown'],
			'd\'une autre structure' => [$eCustomerForeign['id'], 'unknown'],
			'inconnu' => [self::CUSTOMER_UNKNOWN, 'unknown'],
			'collectif' => [$eCustomerCollective['id'], 'collective'],
		];

		$sequence = 0;

		foreach($cases as $case => [$customer, $reason]) {

			$eSale = $this->receive($eSaleMarket, $this->getInput(++$sequence, ['customer' => $customer]), $case);

			$this->assertCustomer(NULL, $eSale, $case);
			$this->assertEquals([['sale-customer-dropped', 'Customer #'.$customer.' '.$reason]], $this->getTrace($eSale), $case);

		}

	}

	/** Le rejeu compare le sceau stocké : le client réactivé ne fait pas changer la vente déjà reçue. */
	public function testReplayAfterReactivationKeepsTheSameSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomer);

		$input = $this->seal($eSaleMarket, $this->getInput(1, ['customer' => $eCustomer['id']]));

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, $input, $this->getAdmin());

		$this->assertTrue($fw->ok() and $eSale->exists(), json_encode($fw->get()));

		$eCustomer['status'] = Customer::ACTIVE;

		// Sans build() : il n'aurait vérifié que l'appartenance du statut à son enum, posé ici par sa constante, et
		// la structure du décor accepte de nouveaux clients (acceptUpdateStatus())
		CustomerLib::update($eCustomer, ['status']);

		$eSaleReplayed = MarketLib::createFromMarket($eSaleMarket, $input, $this->getAdmin());

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($eSale['id'], $eSaleReplayed['id'], 'la même vente');
		$this->assertTrue($eSaleReplayed['replayed']);
		$this->assertCustomer(NULL, $eSale, 'toujours anonyme');
		$this->assertEquals(1, count($this->getTrace($eSale)), 'une seule trace');

	}

	/**
	 * Une vente mise de côté n'est pas écrite, sa trace non plus. Le cas où la vente est défaite après son écriture,
	 * dans sa transaction, est dans `MarketDeviceAtomic`.
	 */
	public function testSetAsideWritesNoTrace(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomer);

		$history = History::model()->whereStructure($this->eStructure)->count();

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, [
			'customer' => $eCustomer['id'],
			'items' => [['parent' => $this->getItemParent($eSaleMarket['id'])['id'], 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 301, 'packaging' => NULL]],
		]));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(MarketDeviceSetAside::MISMATCH, $eSale['eMarketDeviceSetAside']['reason'] ?? NULL);
		$this->assertEquals($history, History::model()->whereStructure($this->eStructure)->count(), 'aucune ligne d\'historique');

	}

	/**
	 * La vente passée en anonyme se rattache par « Changer de client », la route même, dont le build() remplace
	 * l'ancien client sur l'élément avant SaleLib::updateCustomer(). La trace garde l'ancien client relu en base, et
	 * la règle de lecture de l'historique rend le contenu scellé, que le sceau stocké authentifie.
	 */
	public function testSealedContentIsRebuiltFromTheTrace(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerSealed = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomerSealed);

		$eCustomerB = $this->createCustomerIndividual();
		$eCustomerC = $this->createCustomerIndividual();

		$eSale = $this->receive($eSaleMarket, $this->getInput(1, ['customer' => $eCustomerSealed['id']]));

		foreach([$eCustomerB, $eCustomerC] as $eCustomer) {

			$action = $this->executePage('doUpdateCustomer', ['id' => $eSale['id'], 'customer' => $eCustomer['id']], $this->getAdmin(), page: 'selling/sale');

			$this->assertTrue($action instanceof \ReloadAction, 'le client est changé : '.get_class($action));

		}

		$this->assertCustomer($eCustomerC['id'], $eSale, 'le dernier client posé');

		$this->assertEquals([
			['sale-customer-dropped', 'Customer #'.$eCustomerSealed['id'].' inactive'],
			['sale-customer-changed', 'Customer none'],
			['sale-customer-changed', 'Customer #'.$eCustomerB['id']],
		], $this->getTrace($eSale));

		$this->assertEquals(
			Sale::model()->whereId($eSale)->getValue('marketSeal'),
			MarketDeviceLib::seal($this->getSecret(self::KEY), $this->rebuildContent($eSale)),
			'le contenu rebâti est celui que l\'appareil a scellé'
		);

	}

	/** La forme scellée d'une vente sans arrondi, rebâtie de la vente écrite et de la règle de lecture de `SaleLib::updateCustomer()`. */
	protected function rebuildContent(Sale $eSale): array {

		$eSaleWritten = Sale::model()
			->select(['marketParent', 'marketDevice' => ['key'], 'marketSequence', 'marketChainHash', 'marketSoldAt', 'discountPercent', 'discountValue', 'customer'])
			->whereId($eSale)
			->get();

		$trace = $this->getTrace($eSale);

		if($trace === []) {
			$customer = $eSaleWritten['customer']->empty() ? NULL : $eSaleWritten['customer']['id'];
		} else {
			$customer = preg_match('/^Customer #([0-9]+)/', $trace[0][1], $match) ? (int)$match[1] : NULL;
		}

		$content = [
			'market' => $eSaleWritten['marketParent']['id'],
			'key' => $eSaleWritten['marketDevice']['key'],
			'sequence' => $eSaleWritten['marketSequence'],
			'chainHash' => $eSaleWritten['marketChainHash'],
			'soldAt' => $eSaleWritten['marketSoldAt'],
			'discountPercent' => $eSaleWritten['discountPercent'],
			'discountValue' => (int)round($eSaleWritten['discountValue'] * 100),
			'round' => FALSE,
		];

		if($customer !== NULL) {
			$content['customer'] = $customer;
		}

		$content['items'] = Item::model()
			->select(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(Item $eItem): array => MarketDeviceLib::getContentItem($eItem));

		$content['payments'] = \payment\Payment::model()
			->select(['method', 'amountIncludingVat'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\payment\Payment $ePayment): array => [
				'method' => $ePayment['method']['id'],
				'amount' => (int)round($ePayment['amountIncludingVat'] * 100),
			]);

		return $content;

	}

	/** Une vente reçue est payée : rattachée à un client remisé, elle garde son total et sa remise. */
	public function testDiscountIsNotAppliedToAReceivedSale(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eSale = $this->receive($eSaleMarket, $this->getInput(1));

		$before = $this->getTotal($eSale);

		SaleLib::updateCustomer(SaleLib::getById($eSale['id']), $this->getCustomer());

		$this->assertEquals($before, $this->getTotal($eSale), 'remise et total inchangés');
		$this->assertCustomer($this->getCustomer()['id'], $eSale, 'client posé');
		$this->assertEquals([['sale-customer-changed', 'Customer none']], $this->getTrace($eSale));

	}

	/** En ligne : la remise du client s'applique à une vente en cours, jamais à une vente payée. */
	public function testDiscountIsAppliedOnlyToASaleInProgress(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleDraft = $this->createOnlineSale($eSaleMarket);

		SaleLib::updateCustomer(SaleLib::getById($eSaleDraft['id']), $this->getCustomer());

		$this->assertEquals(25, $this->getTotal($eSaleDraft)['discountPercent'], 'en cours, la remise du client s\'applique');

		$eSalePaid = $this->createOnlineSale($eSaleMarket);
		$this->payOnlineSale($eSalePaid);

		$before = $this->getTotal($eSalePaid);

		SaleLib::updateCustomer(SaleLib::getById($eSalePaid['id']), $this->getCustomer());

		$this->assertEquals($before, $this->getTotal($eSalePaid), 'payée, remise et total inchangés');
		$this->assertEquals([], $this->getTrace($eSalePaid), 'une vente sans sceau ne se trace pas');

	}

	/** Une vente chargée en cours puis payée avant l'appel : l'état se juge sur la ligne relue sous verrou. */
	public function testDiscountIsJudgedUnderLock(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleOnline = $this->createOnlineSale($eSaleMarket);
		$eSaleLoaded = SaleLib::getById($eSaleOnline['id']);

		$this->payOnlineSale($eSaleOnline);

		$this->assertEquals(Sale::DRAFT, $eSaleLoaded['preparationStatus'], 'l\'élément de l\'appelant croit la vente en cours');

		$before = $this->getTotal($eSaleOnline);

		SaleLib::updateCustomer($eSaleLoaded, $this->getCustomer());

		$this->assertEquals($before, $this->getTotal($eSaleOnline), 'remise et total inchangés');

	}

	/** La fusion passe vente par vente par SaleLib::updateCustomer() : une vente payée n'y prend pas la remise. */
	public function testDiscountIsNotAppliedByAMerge(): void {

		$eSaleMarket = $this->openMarket();

		$eCustomerMerged = $this->createCustomerIndividual();

		$eSaleOnline = $this->createOnlineSale($eSaleMarket);

		SaleLib::updateCustomer(SaleLib::getById($eSaleOnline['id']), $eCustomerMerged);

		$this->payOnlineSale($eSaleOnline);

		$before = $this->getTotal($eSaleOnline);

		$this->mergeCustomer($this->getCustomer(), $eCustomerMerged);

		$this->assertCustomer($this->getCustomer()['id'], $eSaleOnline, 'la vente suit la fiche conservée');
		$this->assertEquals($before, $this->getTotal($eSaleOnline), 'remise et total inchangés');

	}

	protected function getTotal(Sale $eSale): array {

		return Sale::model()
			->select(['discountPercent', 'priceIncludingVat'])
			->whereId($eSale)
			->get()
			->extracts(['discountPercent', 'priceIncludingVat']);

	}

	/** Un encaissement en ligne, en cours, avec l'article du marché, forme de `MarketSaleLock`. */
	protected function createOnlineSale(Sale $eSaleMarket): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente en ligne refusée : '.json_encode($fw->get()));

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 12.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL,
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		return SaleLib::getById($eSale['id']);

	}

	protected function payOnlineSale(Sale $eSale): void {

		$payment = $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $this->getMethod()['id']], get: ['id' => $eSale['id']]);
		$this->assertEquals(200, $payment['status'], json_encode($payment['body']));

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSale['id']]);
		$this->assertEquals(200, $pay['status'], json_encode($pay['body']));

		$this->assertEquals(Sale::DELIVERED, Sale::model()->whereId($eSale)->getValue('preparationStatus'), 'la vente est payée');

	}

	/** S1 par l'API : un client désactivé laisse la vente reçue, en 201, sans client. */
	public function testApiReceivesTheSaleWithoutAnInactiveCustomer(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomer);

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, ['customer' => $eCustomer['id']])));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(NULL, $response['body']['customer'] ?? NULL, 'la vente rendue est sans client');
		$this->assertCustomer(NULL, new Sale(['id' => $response['body']['id']]), 'en base');

	}

	/** S3 par l'API : le client d'une autre structure n'est écrit que dans le commentaire de la trace. */
	public function testApiReceivesTheSaleWithoutAForeignCustomer(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomerForeign = Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eCustomerForeign->notEmpty(), 'un client d\'une autre structure que celle du test') === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, ['customer' => $eCustomerForeign['id']])));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eSale = new Sale(['id' => $response['body']['id']]);

		$this->assertCustomer(NULL, $eSale, 'en base');
		$this->assertEquals([['sale-customer-dropped', 'Customer #'.$eCustomerForeign['id'].' unknown']], $this->getTrace($eSale));

	}

	/**
	 * Une grille du décor, au client ou au groupe. Sans build() : il aurait vérifié les prix, le produit et le client
	 * postés par le formulaire de la grille, alors que le décor fixe lui-même ces valeurs ; l'écriture passe quand
	 * même par le Lib, qui synchronise la famille du produit.
	 */
	protected function createGrid(Customer|CustomerGroup $eTarget, \product\Product $eProduct, float $price, ?float $priceInitial = NULL, array $priceSteps = []): void {

		$fw = new \FailWatch();

		GridLib::create(new Grid([
			'structure' => $this->eStructure,
			'customer' => ($eTarget instanceof Customer) ? $eTarget : new Customer(),
			'group' => ($eTarget instanceof CustomerGroup) ? $eTarget : new CustomerGroup(),
			'product' => $eProduct,
			'price' => $price,
			'priceInitial' => $priceInitial,
			'priceSteps' => $priceSteps,
		]));

		$this->assertTrue($fw->ok(), 'la grille du décor est créée : '.json_encode($fw->get()));

	}

	/**
	 * L3c-grille : la grille que l'appareil reçoit au choix d'un client est celle de la caisse en ligne, la grille du
	 * client avant celle de ses groupes, et parmi ses groupes le prix le plus bas. Un article dont le client n'a pas
	 * de grille n'est pas dans la réponse, qui ne porte par article que prix, prix barré, paliers et leurs textes.
	 */
	public function testGridOfTheCustomerIsReceived(): void {

		$eSaleMarket = $this->openMarket();

		$eItemOwn = $this->createItemParent($eSaleMarket, 'Grille du client', 5.5, TRUE, 3.0);
		$eItemGroup = $this->createItemParent($eSaleMarket, 'Grille du groupe', 5.5, TRUE, 3.0);
		$eItemNone = $this->getItemParent($eSaleMarket['id']);

		$cCustomerGroup = new \Collection();

		foreach(['A', 'B'] as $name) {

			$eCustomerGroup = new CustomerGroup([
				'name' => 'Groupe de grille '.$name.' '.uniqid(),
				'type' => Customer::PRIVATE,
				'structure' => $this->eStructure,
			]);

			CustomerGroupLib::create($eCustomerGroup);

			$cCustomerGroup[] = $eCustomerGroup;

		}

		$eCustomer = $this->createCustomerIndividual(['groups' => $cCustomerGroup->getIds()]);

		$eProductOwn = Item::model()->select(['product'])->whereId($eItemOwn)->get()['product'];
		$eProductGroup = Item::model()->select(['product'])->whereId($eItemGroup)->get()['product'];

		$this->createGrid($eCustomer, $eProductOwn, 2.2, 2.6, [['from' => 4, 'price' => 1.8]]);
		$this->createGrid($cCustomerGroup->first(), $eProductOwn, 1.5);
		$this->createGrid($cCustomerGroup->first(), $eProductGroup, 2.5);
		$this->createGrid($cCustomerGroup->last(), $eProductGroup, 2.4);

		$grid = $this->requestGrid($eSaleMarket, $eCustomer);

		if($this->assertTrue(is_array($grid), 'la route rend sa vue : '.(is_array($grid) ? '' : get_class($grid))) === FALSE) {
			return;
		}

		$entries = array_column($grid, NULL, 'parent');

		$this->assertEquals([$eItemOwn['id'], $eItemGroup['id']], array_keys($entries), 'les articles à grille, et eux seuls');
		$this->assertFalse(array_key_exists($eItemNone['id'], $entries), 'l\'article sans grille n\'est pas dans la réponse');

		$this->assertEquals([2.2, 2.6, [['from' => 4, 'price' => 1.8]]], [(float)$entries[$eItemOwn['id']]['unitPrice'], (float)$entries[$eItemOwn['id']]['unitPriceInitial'], $entries[$eItemOwn['id']]['steps']], 'la grille du client gagne sur celle du groupe');
		$this->assertEquals([2.4, NULL, []], [(float)$entries[$eItemGroup['id']]['unitPrice'], $entries[$eItemGroup['id']]['unitPriceInitial'], $entries[$eItemGroup['id']]['steps']], 'parmi les groupes, le prix le plus bas, sans les paliers du produit');

		foreach($entries as $parent => $entry) {
			$this->assertEquals(['parent', 'unitPrice', 'unitPriceInitial', 'steps', 'volumes'], array_keys($entry), 'l\'article '.$parent.' ne porte que les clés prévues');
			$this->assertEquals(count($entry['steps']), count(array_filter($entry['volumes'], is_string(...))), 'l\'article '.$parent.' a un texte par palier');
		}

		$this->assertEquals([], $this->requestGrid($eSaleMarket, $this->createCustomerIndividual()), 'un client sans grille reçoit une liste vide');

	}

	/**
	 * L3c-grille, G1 et G3 : la route ne rend une grille que pour un particulier actif de la structure du marché, sur
	 * une caisse ouverte de la structure du drapeau, à qui peut y vendre. Chaque refus se prouve sur un compte qui
	 * passe les autres gardes.
	 */
	public function testGridIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		$eCustomer = $this->createCustomerIndividual();

		$eCustomerInactive = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomerInactive);

		$eCustomerMerged = $this->createCustomerIndividual();
		$this->mergeCustomer($eCustomer, $eCustomerMerged);

		$eCustomerForeign = Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$eUserSeller = \user\UserLib::getByEmail('decor.f1.planning@example.org');
		$eUserForeign = \user\UserLib::getByEmail('decor.f2.admin@example.org');

		if($this->assertDecorPresent($eCustomerForeign->notEmpty() and $eStructureForeign->notEmpty() and $eUserSeller->notEmpty() and $eUserForeign->notEmpty(), 'un client d\'une autre structure, la structure '.\structure\FixtureLib::F2.' et ses comptes') === FALSE) {
			return;
		}

		$customers = [
			'désactivé' => $eCustomerInactive['id'],
			'absorbé par une fusion' => $eCustomerMerged['id'],
			'd\'une autre structure' => $eCustomerForeign['id'],
			'collectif' => $this->getCustomerOther()['id'],
			'inconnu' => self::CUSTOMER_UNKNOWN,
		];

		foreach($customers as $case => $customer) {

			$action = $this->requestGrid($eSaleMarket, $customer);

			if($this->assertTrue($action instanceof \FailAction, $case.' : refusé') === FALSE) {
				continue;
			}

			$this->assertEquals(['Sale::customer.check'], array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get(), 1), $case);

		}

		$eSaleMarketClosed = $this->createMarket(['preparationStatus' => Sale::DRAFT]);
		$eSaleMarketForeign = $this->createMarketOnline(['structure' => $eStructureForeign]);

		// validate() lève NotAllowedAction sur un `can*` refusé, NotExpectedAction sur un `accept*` ou un `is*`
		$routes = [
			'caisse qui n\'est pas ouverte' => [$eSaleMarketClosed, $this->getAdmin(), \NotExpectedAction::class],
			'hors drapeau' => [$eSaleMarketForeign, $eUserForeign, \NotExpectedAction::class],
			'sans droit de vendre' => [$eSaleMarket, $eUserSeller, \NotAllowedAction::class],
		];

		foreach($routes as $case => [$eSaleMarketAsked, $eUser, $refusal]) {
			$action = $this->requestGrid($eSaleMarketAsked, $eCustomer, $eUser);
			$this->assertEquals($refusal, is_array($action) ? 'array' : get_class($action), $case);
		}

		$action = $this->executePage('grid', ['market' => $eSaleMarket['id'], 'customer' => $eCustomer['id']], new \user\User(), 'GET');

		$this->assertEquals(['MarketDevice::disconnected'], ($action instanceof \FailAction) ? array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get(), 1) : get_class($action), 'sans session, le refus que l\'appareil lit');

	}

	/**
	 * Le client ajouté depuis le panneau du client de l'appareil (R16, D1) : un particulier, quelle que soit la
	 * catégorie postée, rendu au champ du panneau au lieu d'une redirection vers sa fiche.
	 */
	public function testCreateFromMarketDevice(): void {

		$action = $this->executePage('doCreate', [
			'structure' => $this->eStructure['id'],
			'origin' => 'field',
			'category' => Customer::PRO,
			'firstName' => 'Lucie',
			'lastName' => 'Marchand',
			'commercialName' => 'Marchand SARL',
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'vatApplication' => Customer::NORMAL,
		], $this->getAdmin(), page: 'selling/customer');

		$this->assertTrue($action instanceof \ViewAction, 'le client revient au champ : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$eCustomer = Customer::model()
			->select(['type', 'destination', 'name', 'structure'])
			->whereId($data->e['id'])
			->get();

		$this->assertEquals(Customer::PRIVATE, $eCustomer['type'], 'une catégorie postée ne change rien');
		$this->assertEquals(Customer::INDIVIDUAL, $eCustomer['destination']);
		$this->assertTrue($eCustomer['structure']->is($this->eStructure));
		$this->assertEquals('Lucie MARCHAND', $eCustomer['name']);

		$action = $this->executePage('doCreate', [
			'structure' => $this->eStructure['id'],
			'category' => Customer::PRO,
			'commercialName' => 'Marchand Fils',
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'vatApplication' => Customer::NORMAL,
		], $this->getAdmin(), page: 'selling/customer');

		$this->assertTrue($action instanceof \RedirectAction, 'hors du poste de caisse, la création mène à la fiche : '.get_class($action));

	}

	/** La recherche du panneau propose l'ajout, qui garde l'origine du poste de caisse sur son lien. */
	public function testQueryOffersTheCreationFromMarketDevice(): void {

		$action = $this->executePage('query', [
			'structure' => $this->eStructure['id'],
			'query' => 'zzz-aucun-client',
			'new' => '1',
			'origin' => 'field',
		], $this->getAdmin(), page: 'selling/customer');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->hasNew);

		$create = CustomerUi::getAutocompleteCreate($this->eStructure, $data->origin);

		$this->assertEquals('/selling/customer:create?structure='.$this->eStructure['id'].'&origin=field', $create['link']);

	}

}
?>
