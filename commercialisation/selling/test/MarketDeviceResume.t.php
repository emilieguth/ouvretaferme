<?php
namespace selling;

/**
 * Le gérant reprend ou écarte une vente mise de côté (chantier caisse, lot L2c). La reprise rejoue le contenu reçu
 * par le chemin de l'envoi, bornée au marché que porte la mise de côté, et ne se fait que sur un marché qui vend,
 * pour un service rendu, un marché rouvert ou un numéro réutilisé. L'écartement vaut pour tout motif. Chaque issue
 * se pose une fois, signée.
 *
 * Les reprises concurrentes sont éprouvées par le banc B4 du lot.
 *
 * Lancement : dev/test package=selling file=MarketDeviceResume
 */
class MarketDeviceResumeTest extends MarketDeviceFixtureTest {

	const KEY = '5c6d7e8f-9a0b-4c1d-8e2f-3a4b5c6d7e8f';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function getInput(int $sequence, array $input = []): array {

		return $input + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:00:00',
		];

	}

	/** Un envoi mis de côté sur un marché qui vend encore : le service a été rendu avant qu'il arrive. */
	protected function setAsideAfterReturn(Sale $eSaleMarket, array $input = [], ?string $secret = NULL): MarketDeviceSetAside {

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, $input), $secret);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $eSale['eMarketDeviceSetAside'];

	}

	protected function getSetAside(MarketDeviceSetAside $e): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereId($e)
			->get();

	}

	protected function countSales(Sale $eSaleMarket): int {
		return Sale::model()->whereMarketParent($eSaleMarket)->count();
	}

	protected function resume(MarketDeviceSetAside $e): array {

		$fw = new \FailWatch();

		$eSale = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $e['id']]), \user\ConnectionLib::getOnline());

		return [$eSale, $fw];

	}

	public function testResumeCreatesTheSaleOnce(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket);

		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $eMarketDeviceSetAside['reason']);
		$this->assertEquals(0, $this->countSales($eSaleMarket));

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'la vente est créée');

		$eSaleResumed = Sale::model()
			->select(['preparationStatus', 'paymentStatus', 'priceIncludingVat', 'marketDevice', 'marketSequence', 'marketSeal', 'marketSoldAt', 'createdBy'])
			->whereId($eSale)
			->get();

		$this->assertEquals(Sale::DELIVERED, $eSaleResumed['preparationStatus']);
		$this->assertEquals(Sale::PAID, $eSaleResumed['paymentStatus']);
		$this->assertEquals(3.0, $eSaleResumed['priceIncludingVat']);
		$this->assertEquals($eMarketDeviceSetAside['marketDevice']['id'], $eSaleResumed['marketDevice']['id'], 'la vente porte le service');
		$this->assertEquals(NULL, $eSaleResumed['marketSequence'], 'ni numéro');
		$this->assertEquals(NULL, $eSaleResumed['marketSeal'], 'ni sceau');
		$this->assertEquals(\Clock::date().' 10:00:00', $eSaleResumed['marketSoldAt'], 'l\'heure de l\'appareil');
		$this->assertEquals($this->getAdmin()['id'], $eSaleResumed['createdBy']['id'], 'l\'auteur du service');

		$eMarketDeviceSetAsideResumed = $this->getSetAside($eMarketDeviceSetAside);

		$this->assertEquals(MarketDeviceSetAside::RESUMED, $eMarketDeviceSetAsideResumed['status']);
		$this->assertEquals($eSale['id'], $eMarketDeviceSetAsideResumed['sale']['id']);
		$this->assertTrue($eMarketDeviceSetAsideResumed['handledAt'] !== NULL);

		$eSaleMarketTotal = Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eSaleMarket)
			->get();

		$this->assertEquals(1, $eSaleMarketTotal['marketSales'], 'le marché compte la vente reprise');
		$this->assertEquals(3.0, $eSaleMarketTotal['priceIncludingVat']);

		[$eSaleAgain, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::handled'), 'la seconde reprise est refusée');
		$this->assertTrue($eSaleAgain->empty());
		$this->assertEquals(1, $this->countSales($eSaleMarket), 'une seule vente');

		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));
		$this->assertEquals([], \securing\SignatureControlLib::controlHmac($this->eStructure, \securing\Signature::MARKET_DEVICE_SET_ASIDE), 'la chaîne des mises de côté tient');

	}

	/**
	 * Une bouteille et sa consigne reprise, à prix unitaire négatif : la reprise rejoue la règle des signes de l'envoi,
	 * qui juge les quantités et les règlements et non le prix unitaire, et la vente entre au total du marché.
	 */
	public function testResumeAcceptsANegativeUnitPrice(): void {

		$eSaleMarket = $this->openMarket();

		$eItemBottle = $this->createItemParent($eSaleMarket, 'Bouteille', 5.5, TRUE, 2.45);
		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 20.0, FALSE, -0.15);

		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket, [
			'items' => [
				['parent' => $eItemBottle['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => 24500, 'unitPriceInitial' => NULL, 'price' => 490, 'packaging' => NULL],
				['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -30, 'packaging' => NULL],
			],
			'payments' => [['method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH)['id'], 'amount' => 460]],
		]);

		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $eMarketDeviceSetAside['reason']);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'la vente est créée');

		$this->assertEquals(4.6, Sale::model()->whereId($eSale)->getValue('priceIncludingVat'));

		$eSaleMarketTotal = Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eSaleMarket)
			->get();

		$this->assertEquals(1, $eSaleMarketTotal['marketSales']);
		$this->assertEquals(4.6, $eSaleMarketTotal['priceIncludingVat'], 'le marché compte la vente reprise');

	}

	/**
	 * Le ticket sorti sur l'appareil (lot L5a) se lit sur la ligne que la reprise verrouille, jamais sur celle que la
	 * route a chargée : un acte reçu après ce chargement fait naitre la vente fermée.
	 */
	public function testResumeReadsTheTicketUnderLock(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket);

		$this->assertFalse($eMarketDeviceSetAside['ticket'], 'la route a chargé la mise de côté sans acte');

		MarketDeviceSetAsideLib::ticket(new MarketDeviceSetAside(['id' => $eMarketDeviceSetAside['id']]));

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue(SaleLib::getById($eSale['id'])['closed'], 'la vente reprise nait fermée');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	/**
	 * La reprise juge le client à l'instant de la reprise, comme l'envoi : un client désactivé depuis est retiré et
	 * tracé, un client absorbé suit sa fiche conservée, un client valide est posé.
	 */
	public function testResumeJudgesTheCustomer(): void {

		$eCustomerInactive = $this->createCustomerIndividual();
		$eCustomerMerged = $this->createCustomerIndividual();
		$eCustomerKept = $this->createCustomerIndividual();
		$eCustomerValid = $this->createCustomerIndividual();

		$cases = [
			'désactivé' => [$eCustomerInactive, NULL, 'Customer #'.$eCustomerInactive['id'].' inactive'],
			'absorbé' => [$eCustomerMerged, $eCustomerKept['id'], 'Customer #'.$eCustomerMerged['id'].' merged #'.$eCustomerKept['id']],
			'valide' => [$eCustomerValid, $eCustomerValid['id'], NULL],
		];

		$eMarketDeviceSetAsides = [];

		foreach($cases as $case => [$eCustomer]) {
			$eMarketDeviceSetAsides[$case] = $this->setAsideAfterReturn($this->openMarket(), ['customer' => $eCustomer['id']]);
		}

		$this->disableCustomer($eCustomerInactive);
		$this->mergeCustomer($eCustomerKept, $eCustomerMerged);

		foreach($cases as $case => [, $customer, $comment]) {

			[$eSale, $fw] = $this->resume($eMarketDeviceSetAsides[$case]);

			$this->assertTrue($fw->ok() and $eSale->exists(), $case.' : '.json_encode($fw->get()));

			$eSaleResumed = Sale::model()
				->select(['customer'])
				->whereId($eSale)
				->get();

			$this->assertEquals($customer, $eSaleResumed['customer']->empty() ? NULL : $eSaleResumed['customer']['id'], $case);

			$comments = History::model()
				->join(Event::model(), 'm1.event = m2.id')
				->where('m2.fqn', 'IN', ['sale-customer-dropped', 'sale-customer-changed'])
				->where('m1.sale', $eSale['id'])
				->getColumn(new \Sql('m1.comment', 'text'));

			$this->assertEquals(($comment === NULL) ? [] : [$comment], $comments, $case.', la trace');

		}

	}

	/**
	 * La reprise borne l'heure de l'appareil par l'arrivée de la mise de côté, pas par l'instant de la reprise. Un
	 * appareil en avance de six heures marque J+1 04:00 une vente faite à J 22:00 et arrivée alors : reprise à J+2,
	 * elle se date de son arrivée et se règle à J. Une vente de nuit arrivée après elle garde son heure.
	 */
	public function testResumeBoundsSoldAtByTheArrival(): void {

		$cases = [
			'appareil en avance' => ['2026-10-10 22:00:00', '2026-10-11 04:00:00', '2026-10-10 22:00:00'],
			'vente de nuit arrivée le matin' => ['2026-10-11 09:00:00', '2026-10-11 01:00:00', '2026-10-11 01:00:00'],
		];

		foreach($cases as $case => [$receivedAt, $soldAt, $expected]) {

			$this->setClock($receivedAt);

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);
			$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket, ['soldAt' => $soldAt]);

			// `createdAt` vient de NOW() en base et non de l'horloge du test : l'arrivée se pose ici, à l'instant où
			// l'envoi a eu lieu sous l'horloge figée, ce qu'aucun Lib n'a à fabriquer
			MarketDeviceSetAside::model()->update($eMarketDeviceSetAside, ['createdAt' => $receivedAt]);

			$this->setClock('2026-10-12 10:00:00');

			[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

			$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));

			$this->assertEquals(
				['soldAt' => $expected, 'marketSoldAt' => $soldAt],
				Sale::model()->select(['soldAt', 'marketSoldAt'])->whereId($eSale)->get()->extracts(['soldAt', 'marketSoldAt']),
				$case
			);

			$paidAt = \payment\Payment::model()
				->whereSale($eSale)
				->getColumn('paidAt');

			$this->assertEquals([substr($expected, 0, 10)], array_map(fn(string $value) => substr($value, 0, 10), $paidAt), $case.' : le règlement suit le jour retenu');

		}

	}

	public function testDismissIsSignedOnceAndClosesTheResume(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket);

		$fw = new \FailWatch();

		MarketDeviceSetAsideLib::dismiss($this->getSetAside($eMarketDeviceSetAside), \user\ConnectionLib::getOnline());

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eMarketDeviceSetAsideDismissed = $this->getSetAside($eMarketDeviceSetAside);

		$this->assertEquals(MarketDeviceSetAside::DISMISSED, $eMarketDeviceSetAsideDismissed['status']);
		$this->assertTrue($eMarketDeviceSetAsideDismissed['sale']->empty());

		$fw = new \FailWatch();

		MarketDeviceSetAsideLib::dismiss($this->getSetAside($eMarketDeviceSetAside), \user\ConnectionLib::getOnline());

		$this->assertTrue($fw->has('MarketDeviceSetAside::handled'), 'l\'écartement ne se pose qu\'une fois');

		[, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::handled'), 'une vente écartée ne se reprend pas');
		$this->assertEquals(0, $this->countSales($eSaleMarket));
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	/** Un sceau faux s'écarte seulement : rien ne prouve que la vente vient de l'appareil. */
	public function testSealInvalidIsRefusedByTheLib(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1), str_repeat('0', 64));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(MarketDeviceSetAside::SEAL_INVALID, $eSale['eMarketDeviceSetAside']['reason']);

		[$eSaleResumed, $fw] = $this->resume($eSale['eMarketDeviceSetAside']);

		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), json_encode($fw->get()));
		$this->assertTrue($eSaleResumed->empty());
		$this->assertEquals(0, $this->countSales($eSaleMarket));
		$this->assertEquals(MarketDeviceSetAside::WAITING, $this->getSetAside($eSale['eMarketDeviceSetAside'])['status']);

	}

	/** Le contenu ne désigne que des articles du marché de la mise de côté, jamais d'un autre ni d'une autre structure. */
	public function testParentOutsideTheMarketIsRefused(): void {

		$eSaleMarketOther = $this->openMarket();

		$cases = [
			'article d\'un autre marché' => $this->getItemParent($eSaleMarketOther['id'])['id'],
			'article d\'une autre structure' => Item::model()
				->whereStructure('!=', $this->eStructure)
				->whereProfile(Item::MARKET)
				->getValue('id'),
		];

		foreach($cases as $case => $parent) {

			$this->assertTrue($parent !== NULL, $case.' : la base en porte un');

			$eSaleMarket = $this->openMarket();

			$item = [
				'parent' => $parent,
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			];

			$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket, ['items' => [$item]]);

			[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

			$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), $case.' : '.json_encode($fw->get()));
			$this->assertTrue($eSale->empty(), $case);
			$this->assertEquals(0, $this->countSales($eSaleMarket), $case);
			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarketOther)->count(), $case.' : rien sur l\'autre marché');

		}

	}

	/** Le contenu ne règle que par un moyen de la caisse de la structure du marché, jamais par celui d'une autre structure. */
	public function testMethodOfAnotherStructureIsRefused(): void {

		$method = \payment\Method::model()
			->whereStructure('!=', $this->eStructure)
			->getValue('id');

		$this->assertTrue($method !== NULL, 'la base porte un moyen de règlement d\'une autre structure');

		$eSaleMarket = $this->openMarket();

		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket, [
			'payments' => [['method' => $method, 'amount' => 300]],
		]);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), json_encode($fw->get()));
		$this->assertTrue($eSale->empty());
		$this->assertEquals(0, $this->countSales($eSaleMarket));
		$this->assertEquals(MarketDeviceSetAside::WAITING, $this->getSetAside($eMarketDeviceSetAside)['status']);

	}

	/** La vente reprise entre dans les totaux : sur un marché clos, elle est refusée, et peut être écartée. */
	public function testResumeOnAClosedMarketIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDeviceSetAside = $this->setAsideAfterReturn($eSaleMarket);

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), json_encode($fw->get()));
		$this->assertTrue($eSale->empty());
		$this->assertEquals(0, $this->countSales($eSaleMarket));

		$fw = new \FailWatch();

		MarketDeviceSetAsideLib::dismiss($this->getSetAside($eMarketDeviceSetAside), \user\ConnectionLib::getOnline());

		$this->assertTrue($fw->ok(), 'l\'écartement vaut sur tout marché');

	}

}
?>
