<?php
namespace selling;

/**
 * La cagnotte d'une vente envoyée par l'appareil (chantier caisse, lot cagnotte-en-ligne) : elle se débite à la
 * réception, sous le verrou de la fiche du client, du montant que le vendeur a choisi, jusque sous zéro quand il a
 * débité la totalité. Une cagnotte fermée depuis le choix, ou un client retiré de la vente, ne se débite pas : la vente
 * se met de côté (WALLET_REFUSED) sans rien écrire au solde, comme une vente de l'API réglée par la cagnotte. Une
 * vente mise de côté pour un autre motif ne se reprend pas sur une cagnotte fermée depuis.
 *
 * Lancement : dev/test package=selling file=MarketDeviceWallet
 */
class MarketDeviceWalletTest extends MarketDeviceFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const KEY = '9e2d4b71-3c8a-4f05-b6e1-7a2c5d9f0b38';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	/** L'envoi de la vente par défaut de 3 € au client `$eCustomer`, réglée par `$payments` comme l'appareil la scelle. */
	protected function getInput(int $sequence, Customer $eCustomer, array $payments): array {

		return [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:20:00',
			'customer' => $eCustomer['id'],
			'payments' => $payments,
		];

	}

	/** Un particulier dont la cagnotte s'ouvre avec `$balance`, comme sa fiche le fait. */
	protected function createCustomerWallet(float $balance): Customer {

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, $balance);

		return CustomerLib::getById($eCustomer['id']);

	}

	/** La cagnotte fermée par la structure, comme sa fiche le fait, ce qui demande un solde à zéro. */
	protected function disableWallet(Customer $eCustomer): void {

		$fw = new \FailWatch();

		\payment\WalletLib::disable(CustomerLib::getById($eCustomer['id']));

		$this->assertTrue($fw->ok(), 'la cagnotte du décor se ferme : '.$fw);

	}

	protected function getBalance(Customer $eCustomer): ?float {
		return Customer::model()->whereId($eCustomer['id'])->getValue('wallet');
	}

	protected function countMovements(Customer $eCustomer): int {
		return \payment\Wallet::model()->whereCustomer($eCustomer)->count();
	}

	protected function getMethodWallet(): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);
	}

	protected function getMethodCash(): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
	}

	/** Les règlements de la vente, moyen, montant et état, dans leur ordre d'écriture. */
	protected function getPayments(Sale $eSale): array {

		return \payment\Payment::model()
			->select(['amountIncludingVat', 'status', 'method' => ['fqn']])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\payment\Payment $ePayment): array => [$ePayment['method']['fqn'], $ePayment['amountIncludingVat'], $ePayment['status']]);

	}

	/** L'envoi par la session de l'appareil, seule à débiter une cagnotte (`MarketLib::sendFromMarketDevice()`). */
	protected function send(Sale $eSaleMarket, array $input): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, $input), $this->getAdmin(), acceptWallet: TRUE);

		$this->assertTrue($fw->ok(), 'aucun refus : '.$fw);

		return $eSale;

	}

	protected function assertSetAside(Sale $eSaleMarket, Sale $eSale, string $case): void {

		$this->assertTrue($eSale['eMarketDeviceSetAside']->notEmpty(), $case.' : la vente est mise de côté');
		$this->assertEquals(MarketDeviceSetAside::WALLET_REFUSED, MarketDeviceSetAside::model()->whereId($eSale['eMarketDeviceSetAside'])->getValue('reason'), $case);
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), $case.' : aucune vente n\'entre dans le marché');

	}

	/** La cagnotte règle une part de la vente, le reste en espèces, et le solde baisse de cette part. */
	public function testWalletIsDebitedAtReception(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(10.0);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 200],
			['method' => $this->getMethodCash()['id'], 'amount' => 100],
		]));

		$this->assertTrue($eSale->exists(), 'la vente est reçue');
		$this->assertEquals([
			[\payment\MethodLib::WALLET, 2.0, \payment\Payment::PAID],
			[\payment\MethodLib::CASH, 1.0, \payment\Payment::PAID],
		], $this->getPayments($eSale));
		$this->assertEquals(8.0, $this->getBalance($eCustomer));
		$this->assertEquals(2, $this->countMovements($eCustomer), 'l\'ouverture puis le débit');

	}

	/** La cagnotte de 2 € règle 3 € et passe sous zéro : le vendeur a payé la vente sous le bloc du solde. */
	public function testWholeDebitGoesUnderZero(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(2.0);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]));

		$this->assertTrue($eSale->exists(), 'la vente est reçue');
		$this->assertEquals([[\payment\MethodLib::WALLET, 3.0, \payment\Payment::PAID]], $this->getPayments($eSale));
		$this->assertEquals(-1.0, $this->getBalance($eCustomer));

	}

	/** La structure ferme la cagnotte entre le choix du vendeur et la réception : rien ne la rouvre. */
	public function testDisabledWalletSetsAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(0.0);
		$this->disableWallet($eCustomer);

		$movements = $this->countMovements($eCustomer);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]));

		$this->assertSetAside($eSaleMarket, $eSale, 'cagnotte fermée');
		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');
		$this->assertEquals($movements, $this->countMovements($eCustomer), 'aucun mouvement');

	}

	/**
	 * Une vente annulée ne débite rien, mais son règlement en cagnotte s'écrit comme les autres : sur une cagnotte
	 * fermée, elle se met de côté au lieu d'échouer à l'écriture du règlement.
	 */
	public function testCanceledSaleOnDisabledWalletSetsAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(0.0);
		$this->disableWallet($eCustomer);

		$input = $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]) + ['canceled' => TRUE];

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, $input), $this->getAdmin(), acceptCanceled: TRUE, acceptWallet: TRUE);

		$this->assertTrue($fw->ok(), 'aucun refus : '.$fw);
		$this->assertSetAside($eSaleMarket, $eSale, 'vente annulée sur une cagnotte fermée');
		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	/**
	 * L'API n'a aucun solde sous les yeux : une vente qu'elle envoie réglée par la cagnotte se met de côté, avant le
	 * service rendu, pour ne jamais devenir reprenable.
	 */
	public function testApiSaleSetsAside(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(10.0);

		$input = $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]);

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $input);

		$this->assertTrue($fw->ok(), 'aucun refus : '.$fw);
		$this->assertSetAside($eSaleMarket, $eSale, 'vente de l\'API');
		$this->assertEquals(10.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');

		$this->returnService($eMarketDevice, 1);

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(2, $eCustomer, $input['payments']));

		$this->assertSetAside($eSaleMarket, $eSale, 'vente de l\'API après le service rendu');

	}

	/** Le client est retiré de la vente à la réception, ici inactif : la cagnotte de personne ne se débite. */
	public function testRemovedCustomerSetsAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(10.0);
		$this->disableCustomer($eCustomer);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]));

		$this->assertSetAside($eSaleMarket, $eSale, 'client inactif');
		$this->assertEquals(10.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');
		$this->assertEquals(1, $this->countMovements($eCustomer), 'l\'ouverture seule');

	}

	/**
	 * Une vente à total négatif, une consigne reprise seule, se règle en rendant l'argent, jamais en créditant la
	 * cagnotte : seul l'avoir d'une vente qu'elle a payée la recrédite. L'appareil refuse ce montant, le serveur aussi.
	 */
	public function testNegativeWalletOnSaleSetsAside(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerWallet(10.0);
		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 5.5, FALSE, -0.15);

		$eSale = $this->send($eSaleMarket, [
			'items' => [['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -15, 'packaging' => NULL]],
		] + $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => -15],
		]));

		$this->assertSetAside($eSaleMarket, $eSale, 'cagnotte créditée par une vente');
		$this->assertEquals(10.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');
		$this->assertEquals(1, $this->countMovements($eCustomer), 'l\'ouverture seule');

	}

	/**
	 * Une vente reçue après la fermeture du poste se met de côté sans toucher à la cagnotte, puis ne se reprend pas
	 * une fois la cagnotte fermée : la reprise rejoue le jugement de l'envoi.
	 */
	public function testResumeRefusesDisabledWallet(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);

		$eCustomer = $this->createCustomerWallet(0.0);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $eCustomer, [
			['method' => $this->getMethodWallet()['id'], 'amount' => 300],
		]));

		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, MarketDeviceSetAside::model()->whereId($eSale['eMarketDeviceSetAside'])->getValue('reason'));

		$this->disableWallet($eCustomer);

		$fw = new \FailWatch();

		$eSaleResumed = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $eSale['eMarketDeviceSetAside']['id']]), \user\ConnectionLib::getOnline());

		$this->assertTrue($fw->has('MarketDeviceSetAside::resumeWallet'), 'la reprise se refuse : '.$fw);
		$this->assertTrue($eSaleResumed->empty());
		$this->assertEquals(MarketDeviceSetAside::WAITING, MarketDeviceSetAside::model()->whereId($eSale['eMarketDeviceSetAside'])->getValue('status'), 'la vente reste à régler');
		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	/**
	 * Retour du 2026-11-13 : depuis la caisse, la cagnotte s'active sans solde initial. Le panneau ouvert avec l'origine
	 * de la caisse ne propose pas le solde, et l'activation ignore celui qu'un POST forgé porterait. Depuis le bureau,
	 * le panneau garde son champ et l'activation son solde.
	 */
	public function testEnableFromMarketDeviceStartsAtZero(): void {

		$getData = fn(\Action $action): \stdClass => new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$eCustomerDevice = $this->createCustomerIndividual();
		$eCustomerBureau = $this->createCustomerIndividual();

		$panelDevice = $getData($this->executePage('/payment/wallet:enable', ['structure' => $this->eStructure['id'], 'customer' => $eCustomerDevice['id'], 'origin' => 'marketDevice'], $this->getAdmin(), 'GET'));
		$panelBureau = $getData($this->executePage('/payment/wallet:enable', ['structure' => $this->eStructure['id'], 'customer' => $eCustomerBureau['id']], $this->getAdmin(), 'GET'));

		$this->assertEquals(FALSE, $panelDevice->allowBalance, 'depuis la caisse, le panneau ne propose pas le solde initial');
		$this->assertEquals('marketDevice', $panelDevice->origin, 'le formulaire reçoit l\'origine à reposter');
		$this->assertEquals(TRUE, $panelBureau->allowBalance, 'depuis le bureau, le panneau garde son champ');

		$this->executePage('/payment/wallet:doEnable', ['id' => $eCustomerDevice['id'], 'balance' => '25', 'origin' => 'marketDevice'], $this->getAdmin());
		$this->executePage('/payment/wallet:doEnable', ['id' => $eCustomerBureau['id'], 'balance' => '25'], $this->getAdmin());

		$this->assertEquals(0.0, $this->getBalance($eCustomerDevice), 'un solde posté avec l\'origine de la caisse est ignoré');
		$this->assertEquals(1, $this->countMovements($eCustomerDevice));
		$this->assertEquals(25.0, $this->getBalance($eCustomerBureau), 'le bureau garde le solde initial');

	}

}
?>
