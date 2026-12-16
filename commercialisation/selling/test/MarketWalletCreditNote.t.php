<?php
namespace selling;

/**
 * L'avoir d'une vente de caisse payée en cagnotte (chantier caisse, lot cagnotte-en-ligne, S3 à S5 et D6) : l'avoir du
 * bureau rend à la cagnotte ce qu'elle a payé, jamais plus que l'avoir, et pas à une cagnotte fermée depuis. Une fois
 * payé, il ne revient plus en cours, et la vente garde son client.
 *
 * La vente d'origine se règle en ligne : son règlement en cagnotte se pose par le Lib des règlements, au montant que
 * le cas fixe. La caisse en ligne règle aussi par la cagnotte, au montant que le vendeur écrit
 * (`testOnlineSaleTakesTheWallet()`), une vente payée garde ses règlements (`testPaidWalletNeverMoves()`), et le
 * recrédit de l'avoir ne se réécrit pas (`testWalletCreditStaysBounded()`).
 *
 * Lancement : dev/test package=selling file=MarketWalletCreditNote
 */
class MarketWalletCreditNoteTest extends MarketDeviceFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private function openMarket(): Sale {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		return SaleLib::getById($eSaleMarket['id']);

	}

	private function getItemMarket(Sale $eSaleMarket): Item {

		return Item::model()
			->select(['id'])
			->whereSale($eSaleMarket)
			->get();

	}

	/** Un particulier dont la cagnotte s'ouvre avec `$balance`, comme sa fiche le fait. */
	private function createCustomerWallet(float $balance): Customer {

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, $balance);

		return CustomerLib::getById($eCustomer['id']);

	}

	private function getBalance(Customer $eCustomer): ?float {
		return Customer::model()->whereId($eCustomer['id'])->getValue('wallet');
	}

	/** Le moyen de la cagnotte de la structure du décor. */
	private function getMethodWallet(): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);
	}

	/** Une vente en cours de la caisse en ligne à `$eCustomer`, d'un article à `$price`, sans règlement. */
	private function createSaleOnline(Sale $eSaleMarket, Customer $eCustomer, float $price): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.$fw);

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => $price,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		SaleLib::updateCustomer(SaleLib::getById($eSale['id']), $eCustomer);

		$eSale = SaleLib::getById($eSale['id']);

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
		}

		return SaleLib::getById($eSale['id']);

	}

	/**
	 * Une vente en ligne de 12 € à `$eCustomer`, réglée `$wallet` en cagnotte et le reste en espèces, puis payée comme
	 * le bouton « Vente payée ».
	 */
	private function createSalePaid(Sale $eSaleMarket, Customer $eCustomer, float $wallet): Sale {

		$fw = new \FailWatch();

		$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, 12.0);

		// Hors build() : le décor pose la part de la cagnotte au montant fixé par le cas, que la caisse en ligne n'écrit
		// qu'en complétant ce qui reste dû ou en reprenant le montant d'un autre règlement
		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => $this->getMethodWallet(),
			'amountIncludingVat' => $wallet,
			'status' => \payment\Payment::NOT_PAID,
		]));

		if($wallet < 12.0) {
			\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		}

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->ok(), 'la vente est payée : '.$fw);

		return SaleLib::getById($eSale['id']);

	}

	/** L'avoir du bureau, avec l'article de la vente repris à `$unitPrice`. */
	private function createCreditNote(Sale $eSaleMarket, Sale $eSale, float $unitPrice): Sale {

		$properties = [
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $this->getProduct()['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => $unitPrice,
			'unitPriceDiscount' => '',
			'number' => 1,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = ['deliveredAt' => \Clock::date()];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();

		$eSaleCreditNote = SaleLib::buildCreditNote(SaleLib::getById($eSale['id']), $input);

		$this->assertTrue($fw->ok(), 'l\'avoir se construit : '.$fw);

		SaleLib::creditNote($eSaleCreditNote);

		$this->assertTrue($fw->ok(), 'l\'avoir est créé : '.$fw);

		return SaleLib::getById($eSaleCreditNote['id']);

	}

	/** Les règlements de la vente, montant par fqn du moyen, ceux à zéro compris. */
	private function getPayments(Sale $eSale): array {

		$payments = [];

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			$payments[] = [$ePayment['method']['fqn'] ?? 'default', $ePayment['amountIncludingVat'], $ePayment['status']];
		}

		return $payments;

	}

	public function testCreditNoteGivesBackTheWalletPart(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 12.0);

		$this->assertEquals(8.0, $this->getBalance($eCustomer), 'la vente débite la cagnotte');

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, -12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote), 'l\'avoir porte la part en cagnotte, et rien d\'autre');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir est payé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'l\'avoir payé recrédite la cagnotte');

		$this->assertFalse(SaleLib::getById($eSaleCreditNote['id'])->acceptUpdateCustomer(), 'l\'avoir payé en cagnotte garde son client');
		$this->assertFalse(SaleLib::getById($eSale['id'])->acceptUpdateCustomer(), 'la vente payée en cagnotte garde son client');

		$eSaleCreditNote = SaleLib::getById($eSaleCreditNote['id']);
		$eSaleCreditNote['cPayment'] = \payment\PaymentTransactionLib::getAll($eSaleCreditNote);

		$this->assertFalse($eSaleCreditNote->acceptStatusDraft(), 'l\'avoir qui a recrédité la cagnotte ne revient pas en cours (S3)');

	}

	public function testWholeDebitGoesUnderZeroAndComesBack(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(3.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 12.0);

		$this->assertEquals(-9.0, $this->getBalance($eCustomer), 'la vente payée au-delà du solde passe la cagnotte sous zéro');

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir est payé : '.$fw);
		$this->assertEquals(3.0, $this->getBalance($eCustomer), 'l\'avoir rend la cagnotte à son solde d\'avant la vente');

	}

	public function testCreditNoteIsBoundedByItsTotal(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);

		$this->assertEquals(13.0, $this->getBalance($eCustomer));

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 4.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, -4.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote), 'un avoir de 4 € ne rend que 4 € à la cagnotte, qui en avait payé 7');

	}

	public function testCreditNoteGivesBackOnlyTheWalletPart(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$cPaymentWallet = \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->find(fn(\payment\Payment $ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::WALLET);

		$this->assertEquals(-7.0, $cPaymentWallet->sum('amountIncludingVat'), 'la cagnotte retrouve les 7 € qu\'elle a payés, pas les 5 € réglés en espèces');

	}

	/**
	 * Le recrédit de l'avoir ne se réécrit pas au bureau (S1), et « Vente payée » le rejuge (S5) : un règlement en
	 * cagnotte porté à 7 € sur un avoir de 4 €, complété de 3 € en espèces pour que la somme tombe juste, ne se paie
	 * pas.
	 */
	public function testRaisedCreditIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 4.0);

		$ePaymentWallet = \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->first();

		$this->assertFalse($ePaymentWallet->acceptMarketRewrite(), 'le montant du recrédit ne se change pas à la main');

		// La route du montant le refuse (`acceptMarketRewrite()`) : l'écriture passe ici par le Lib pour éprouver la
		// garde de « Vente payée », qui reste la seule à voir aussi les lignes de l'avoir changer
		$ePaymentWallet['sale'] = $eSaleCreditNote;
		$ePaymentWallet['amountIncludingVat'] = -7.0;
		\payment\PaymentLib::update($ePaymentWallet, ['amountIncludingVat']);

		\payment\PaymentTransactionLib::createForTransaction($eSaleCreditNote, new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH),
			'amountIncludingVat' => 3.0,
			'status' => \payment\Payment::NOT_PAID
		]));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Market::walletCredit'), 'l\'avoir ne rend pas 7 € : '.$fw);
		$this->assertEquals(13.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus'], 'l\'avoir reste en cours');

	}

	/**
	 * S5 : l'unicité de l'avoir ne se juge qu'à sa création, et un avoir en cours dont le total remonte laisse en créer
	 * un second. Le premier ne rend alors que ce que le second n'a pas déjà rendu.
	 */
	public function testSecondCreditNoteGivesBackOnlyWhatIsLeft(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 12.0);

		$eSaleFirst = $this->createCreditNote($eSaleMarket, $eSale, 4.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, -4.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleFirst));

		// Le vendeur retire la ligne du premier avoir, dont le total remonte à zéro : l'article est de nouveau à rendre
		ItemLib::delete(ItemLib::getBySale($eSaleFirst)->first());

		$eSaleSecond = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, -12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleSecond), 'le second avoir rend toute la cagnotte');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleSecond['id']));

		$this->assertTrue($fw->ok(), 'le second avoir est payé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer));

		Sale::model()->update($eSaleFirst, ['priceIncludingVat' => -4.0]);

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleFirst['id']));

		$this->assertTrue($fw->has('Market::walletCredit'), 'le premier avoir ne rend pas une seconde fois : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');

	}

	/** Une vente payée garde ses règlements : un mode encaissé ne devient pas la cagnotte, ni la cagnotte payée un autre mode. */
	public function testPaidWalletNeverMoves(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		$eMethodWallet = $this->getMethodWallet();

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);
		$ePaymentWallet = $cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['method']->is($eMethodWallet))->first();
		$ePaymentCash = $cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['method']->is($eMethodCash))->first();

		$payments = $this->getPayments($eSale);

		$fw = new \FailWatch();
		$this->assertFalse(\payment\PaymentMarketLib::replaceMethod($eSale, $ePaymentCash, $eMethodCash, $eMethodWallet, \Clock::date().' 11:05:00', $this->getAdmin(), new MarketDevice()));
		$this->assertTrue($fw->has('Payment::method.replaceWallet'), 'les espèces ne deviennent pas la cagnotte après coup : '.$fw);

		$fw = new \FailWatch();
		\payment\PaymentMarketLib::updateMethod($eSale, $ePaymentWallet, $eMethodCash);
		$this->assertTrue($fw->has('Payment::notUpdatable'), 'la cagnotte payée ne devient pas un autre mode : '.$fw);

		$this->assertEquals($payments, $this->getPayments($eSale), 'les règlements de la vente payée sont intacts');
		$this->assertEquals(13.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');

	}

	/**
	 * La caisse en ligne règle par la cagnotte comme avant le poste de caisse : le menu du mode d'un règlement la pose à
	 * sa place, l'ajout d'un mode la pose pour ce qui reste dû, son montant se réécrit, et « Vente payée » la débite. Les
	 * gestes passent par le Lib que les pages `selling/market:doUpdatePaymentMethod` et `payment/payment:quick`
	 * appellent.
	 */
	public function testOnlineSaleTakesTheWallet(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		$eMethodWallet = $this->getMethodWallet();

		$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, 12.0);

		\payment\PaymentMarketLib::fillMethod($eSale, $eMethodCash);
		$ePaymentCash = \payment\PaymentTransactionLib::getAll($eSale)->first();

		$fw = new \FailWatch();
		\payment\PaymentMarketLib::updateMethod(SaleLib::getById($eSale['id']), $ePaymentCash, $eMethodWallet);
		$this->assertTrue($fw->ok(), 'le menu du mode pose la cagnotte : '.$fw);
		$this->assertEquals([[\payment\MethodLib::WALLET, 12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'les espèces deviennent la cagnotte');

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->ok(), 'la vente est payée : '.$fw);
		$this->assertEquals([[\payment\MethodLib::WALLET, 12.0, \payment\Payment::PAID]], $this->getPayments($eSale), 'le règlement en cagnotte est payé');
		$this->assertEquals(8.0, $this->getBalance($eCustomer), 'la cagnotte est débitée des 12 € de la vente');

		$eSaleOther = $this->createSaleOnline($eSaleMarket, $eCustomer, 5.0);

		\payment\PaymentMarketLib::fillMethod($eSaleOther, $eMethodWallet);

		$this->assertTrue($fw->ok(), 'l\'ajout d\'un mode pose la cagnotte : '.$fw);
		$this->assertEquals([[\payment\MethodLib::WALLET, 5.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleOther), 'la cagnotte règle ce qui reste dû');

		$ePaymentWallet = \payment\PaymentTransactionLib::getAll($eSaleOther)->first();

		$this->assertTrue($ePaymentWallet->acceptMarketRewrite(), 'le montant de la cagnotte se réécrit');

		$this->rewriteAmount($ePaymentWallet, 2.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, 2.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleOther), 'la cagnotte prend 2 € de la vente');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleOther['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::WALLET, 2.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 3.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleOther), 'les espèces règlent le reste');

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleOther['id']));

		$this->assertTrue($fw->ok(), 'la seconde vente est payée : '.$fw);
		$this->assertEquals(6.0, $this->getBalance($eCustomer), 'la cagnotte est débitée des 2 € écrits par le vendeur');

	}

	/**
	 * Une vente que la cagnotte règle seule et dont le total baisse ne reçoit pas de règlement négatif au mode par défaut,
	 * qui rendrait en espèces ce que la cagnotte a payé : « Vente payée » refuse l'excédent jusqu'à ce que le vendeur
	 * corrige le montant de la cagnotte.
	 */
	public function testLowerTotalKeepsTheWalletExcess(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', new \payment\Method(['id' => $eMethodCash['id']]));

		$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, 12.0);
		$eItemSecond = $this->createItemParent($eSaleMarket, 'Second article', 5.5, TRUE, 4.0);

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $eItemSecond['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 4.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSale = SaleLib::getById($eSale['id']);

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
		}

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodWallet());

		$this->assertEquals([[\payment\MethodLib::WALLET, 16.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'la cagnotte règle les 16 €');

		$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $delete['status'], json_encode($delete['body']));
		$this->assertEquals(12.0, SaleLib::getById($eSale['id'])['priceIncludingVat'], 'le total baisse à 12 €');
		$this->assertEquals([[\payment\MethodLib::WALLET, 16.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'aucun règlement négatif au mode par défaut');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->has('Market::inconsistencyTotalExcess'), 'l\'excédent de la cagnotte est refusé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'la cagnotte n\'est pas débitée');

		$fw = new \FailWatch();

		$this->rewriteAmount(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSale['id']))->first(), 12.0);

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->ok(), 'la vente corrigée est payée : '.$fw);
		$this->assertEquals(8.0, $this->getBalance($eCustomer), 'la cagnotte est débitée des 12 € corrigés');

	}

	/**
	 * Sur une vente qui porte la cagnotte, l'autre règlement s'arrête à zéro quand le total baisse, à la main comme au
	 * changement d'article, et un avoir s'arrête à zéro de l'autre côté : un règlement de sens contraire rendrait par un
	 * autre mode ce que la cagnotte a payé.
	 */
	public function testLowerTotalStopsTheOtherLineAtZero(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

		$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, 12.0);
		$eItemSecond = $this->createItemParent($eSaleMarket, 'Second article', 5.5, TRUE, 4.0);

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $eItemSecond['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 4.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$eSale = SaleLib::getById($eSale['id']);

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
		}

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodWallet());
		$this->rewriteAmount(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSale['id']))->first(), 14.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::WALLET, 14.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 2.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'la cagnotte règle 14 € des 16 €, les espèces le reste');

		$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $delete['status'], json_encode($delete['body']));
		$this->assertEquals([[\payment\MethodLib::WALLET, 14.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'le total à 12 € ramène les espèces à zéro, pas à -2 €');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::WALLET, 14.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'l\'ajout des espèces à la main s\'arrête aussi à zéro');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->has('Market::inconsistencyTotalExcess'), 'l\'excédent de la cagnotte est refusé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'la cagnotte n\'est pas débitée');

		$eSalePaid = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);
		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSalePaid, 4.0);

		// Hors build() : le recrédit de l'avoir de -4 € porté à -6 €, que ni l'écran ni build() ne réécrivent
		// (`acceptMarketRewrite()`), pour éprouver la borne de l'autre côté de zéro
		$ePaymentCredit = \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->first();
		$ePaymentCredit['amountIncludingVat'] = -6.0;
		\payment\Payment::model()->update($ePaymentCredit, $ePaymentCredit->extracts(['amountIncludingVat']));

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCreditNote['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::WALLET, -6.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote), 'sur l\'avoir, les espèces s\'arrêtent à zéro, pas à +2 €');

	}

	/**
	 * Une vente payée par la cagnotte dont le total passe sous zéro quand on retire l'article et qu'il ne reste que la
	 * consigne reprise : l'autre règlement s'arrête à zéro et le mode par défaut n'est pas créé, sans quoi la caisse
	 * rendrait en espèces ce que la cagnotte a payé, et « Vente payée » refuse l'excédent.
	 */
	public function testNegativeTotalKeepsTheWalletExcess(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', new \payment\Method(['id' => $eMethodCash['id']]));

		$eItemArticle = $this->createItemParent($eSaleMarket, 'Bouteille', 5.5, TRUE, 15.0);

		$items = [];

		// La consigne à -3 € est l'article de la vente, la bouteille à 15 € s'y ajoute : 12 € à payer
		foreach(['wallet', 'mixed'] as $case) {

			$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, -3.0);

			$create = $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $eSale['id'],
				'parent' => $eItemArticle['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => 15.0,
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

			$this->assertEquals(201, $create['status'], json_encode($create['body']));

			$eSale = SaleLib::getById($eSale['id']);

			foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
				\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
			}

			$this->assertEquals(12.0, SaleLib::getById($eSale['id'])['priceIncludingVat']);

			$items[$case] = [$eSale, $create['body']['id']];

		}

		[$eSaleWallet, $itemWallet] = $items['wallet'];
		[$eSaleMixed, $itemMixed] = $items['mixed'];

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleWallet['id']), $this->getMethodWallet());

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleMixed['id']), $this->getMethodWallet());
		$this->rewriteAmount(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSaleMixed['id']))->first(), 10.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleMixed['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::WALLET, 12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleWallet), 'la cagnotte règle les 12 €');
		$this->assertEquals([[\payment\MethodLib::WALLET, 10.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 2.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleMixed), 'la cagnotte règle 10 €, les espèces 2 €');

		foreach([$itemWallet, $itemMixed] as $item) {
			$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $item]);
			$this->assertEquals(200, $delete['status'], json_encode($delete['body']));
		}

		$this->assertEquals(-3.0, SaleLib::getById($eSaleWallet['id'])['priceIncludingVat'], 'le total passe à -3 €');
		$this->assertEquals([[\payment\MethodLib::WALLET, 12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleWallet), 'aucun règlement en espèces de -15 €');
		$this->assertEquals([[\payment\MethodLib::WALLET, 10.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleMixed), 'les espèces s\'arrêtent à zéro, pas à -13 €');

		foreach([$eSaleWallet, $eSaleMixed] as $eSale) {

			$fw = new \FailWatch();

			MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

			$this->assertTrue($fw->has('Market::inconsistencyTotalMismatch'), 'l\'excédent de la cagnotte est refusé : '.$fw);

		}

		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'la cagnotte n\'est pas débitée');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleWallet['id']), $this->getMethodWallet());

		$this->assertEquals([[\payment\MethodLib::WALLET, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleWallet), 'compléter par la cagnotte ne la passe pas en recrédit à -3 €');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleWallet['id']), $this->getMethodWallet());

		$this->assertEquals([[\payment\MethodLib::WALLET, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleWallet), 'un second clic non plus');

	}

	/**
	 * Un avoir dont les règlements rendent plus que son total : « Vente payée » dit que les règlements ne correspondent
	 * pas au total, ni excédent ni somme que le client devrait régler.
	 */
	public function testCreditNoteExcessIsAMismatch(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);
		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 6.0);

		// Hors build() : 1 € d'espèces rendu en plus du recrédit, l'état que laisse un avoir dont le total remonte après
		// que ses espèces ont été arrêtées à zéro
		\payment\PaymentTransactionLib::createForTransaction($eSaleCreditNote, new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH),
			'amountIncludingVat' => -1.0,
			'status' => \payment\Payment::NOT_PAID,
		]));

		$this->assertEquals(-6.0, SaleLib::getById($eSaleCreditNote['id'])['priceIncludingVat']);
		$this->assertEquals(-7.0, round(\payment\PaymentTransactionLib::getAll($eSaleCreditNote)->sum('amountIncludingVat'), 2));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Market::inconsistencyTotalMismatch'), 'l\'avoir rend trop : '.$fw);

	}

	/**
	 * Compléter par la cagnotte une vente que les espèces règlent déjà au-delà ne crée pas de recrédit hors avoir : la
	 * cagnotte reste à zéro et « Vente payée » refuse l'excédent des espèces.
	 */
	public function testWalletFillNeverGoesAgainstTheSale(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eSale = $this->createSaleOnline($eSaleMarket, $eCustomer, 10.0);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		$this->rewriteAmount(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSale['id']))->first(), 12.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodWallet());

		$this->assertEquals([[\payment\MethodLib::CASH, 12.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::WALLET, 0.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSale), 'la cagnotte ne rend pas 2 €');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->has('Market::inconsistencyTotalExcess'), 'l\'excédent des espèces est refusé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');

	}

	/**
	 * Le recrédit de l'avoir ne change ni de mode ni de montant, même par l'ajout d'un mode, et la borne de l'avoir tient
	 * quand un autre règlement devient la cagnotte : « Vente payée » refuse d'y rendre plus que ce que l'origine a payé.
	 */
	public function testWalletCreditStaysBounded(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);
		$eMethodWallet = $this->getMethodWallet();

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);
		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 4.0);

		$ePaymentCredit = \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->first();

		$this->assertTrue($ePaymentCredit->isWalletCredit());
		$this->assertFalse($ePaymentCredit->acceptMarketRewrite(), 'le recrédit ne se réécrit pas à la main');

		$fw = new \FailWatch();
		\payment\PaymentMarketLib::updateMethod(SaleLib::getById($eSaleCreditNote['id']), $ePaymentCredit, $eMethodCash);
		$this->assertTrue($fw->has('Payment::method.replaceWallet'), 'le recrédit ne devient pas des espèces : '.$fw);

		// Hors build() : une ligne d'espèces de -1 € sur l'avoir de -4 €, pour que l'ajout de la cagnotte ait un montant
		// à réécrire, que ni l'écran ni build() ne posent sur une ligne déjà juste
		\payment\PaymentTransactionLib::createForTransaction($eSaleCreditNote, new \payment\Payment([
			'method' => $eMethodCash,
			'amountIncludingVat' => -1.0,
			'status' => \payment\Payment::NOT_PAID,
		]));

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCreditNote['id']), $eMethodWallet);

		$this->assertEquals([[\payment\MethodLib::WALLET, -4.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, -1.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote), 'l\'ajout de la cagnotte ne réécrit pas le recrédit');

		// Les espèces de l'avoir deviennent la cagnotte, qui rendrait 5 € pour 4 € dus
		\payment\PaymentMarketLib::deleteMethod(SaleLib::getById($eSaleCreditNote['id']), $ePaymentCredit);

		$ePaymentCash = \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->first();
		$this->rewriteAmount($ePaymentCash, -5.0);

		$fw = new \FailWatch();
		\payment\PaymentMarketLib::updateMethod(SaleLib::getById($eSaleCreditNote['id']), \payment\PaymentTransactionLib::getAll($eSaleCreditNote)->first(), $eMethodWallet);
		$this->assertTrue($fw->ok(), 'les espèces deviennent la cagnotte : '.$fw);

		// Hors build(), comme dans `testRaisedCreditIsRefused()` : 1 € d'espèces pour que la somme tombe juste
		\payment\PaymentTransactionLib::createForTransaction($eSaleCreditNote, new \payment\Payment([
			'method' => $eMethodCash,
			'amountIncludingVat' => 1.0,
			'status' => \payment\Payment::NOT_PAID,
		]));

		$this->assertEquals([[\payment\MethodLib::WALLET, -5.0, \payment\Payment::NOT_PAID], [\payment\MethodLib::CASH, 1.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Market::walletCredit'), 'l\'avoir ne rend pas 5 € : '.$fw);
		$this->assertEquals(13.0, $this->getBalance($eCustomer), 'le solde ne bouge pas');
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus'], 'l\'avoir reste en cours');

	}

	/**
	 * La caisse en ligne propose la cagnotte à une vente à total négatif seulement quand elle peut la recréditer : sur
	 * l'avoir d'une vente qu'elle a payée, pas sur celui d'une vente réglée en espèces.
	 */
	public function testNegativeSaleOffersWalletOnlyWhenCredited(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(20.0);

		$eMethodWallet = $this->getMethodWallet();

		$eSaleWallet = $this->createSalePaid($eSaleMarket, $eCustomer, 7.0);
		$eSaleCreditWallet = $this->createCreditNote($eSaleMarket, $eSaleWallet, 4.0);

		$eSaleCash = $this->createSaleOnline($eSaleMarket, $eCustomer, 12.0);
		\payment\PaymentMarketLib::fillMethod($eSaleCash, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCash['id']));
		$eSaleCreditCash = $this->createCreditNote($eSaleMarket, SaleLib::getById($eSaleCash['id']), 12.0);

		$eSaleDraft = $this->createSaleOnline($eSaleMarket, $eCustomer, 5.0);

		$this->assertTrue(\payment\MethodLib::getForMarketSale(SaleLib::getById($eSaleDraft['id']))->offsetExists($eMethodWallet['id']), 'vente à total positif');
		$this->assertTrue(\payment\MethodLib::getForMarketSale(SaleLib::getById($eSaleCreditWallet['id']))->offsetExists($eMethodWallet['id']), 'avoir d\'une vente payée en cagnotte');
		$this->assertFalse(\payment\MethodLib::getForMarketSale(SaleLib::getById($eSaleCreditCash['id']))->offsetExists($eMethodWallet['id']), 'avoir d\'une vente payée en espèces');

	}

	/** Le montant d'un règlement réécrit comme l'écriture rapide de l'écran (`payment/payment:quick`). */
	private function rewriteAmount(\payment\Payment $ePayment, float $amount): void {

		$fw = new \FailWatch();

		$ePayment['sale'] = SaleLib::getById($ePayment['sale']['id']);

		$properties = new \PropertyList('update');
		$ePayment->build(['amountIncludingVat'], ['amountIncludingVat' => $amount], $properties);
		\payment\PaymentLib::update($ePayment, $properties->getBuilt());

		$this->assertTrue($fw->ok(), 'montant réécrit : '.$fw);

	}

	public function testDisabledWalletIsNotReopened(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(12.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 12.0);

		$this->assertEquals(0.0, $this->getBalance($eCustomer));

		\payment\WalletLib::disable(CustomerLib::getById($eCustomer['id']));

		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte vide se ferme');

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$payments = $this->getPayments($eSaleCreditNote);

		// La structure du décor n'a pas de moyen par défaut à la caisse : l'avoir reste à régler par le vendeur
		$this->assertEquals([], $payments, 'aucune ligne en cagnotte sur l\'avoir : '.json_encode($payments));
		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	public function testWalletDisabledAfterTheCreditNoteRefusesThePayment(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(12.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 12.0);

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 12.0);

		$this->assertEquals([[\payment\MethodLib::WALLET, -12.0, \payment\Payment::NOT_PAID]], $this->getPayments($eSaleCreditNote));

		\payment\WalletLib::disable(CustomerLib::getById($eCustomer['id']));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Market::walletDisabled'), 'l\'avoir ne se paie pas sur une cagnotte fermée : '.$fw);
		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte n\'est pas rouverte');
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus'], 'l\'avoir reste en cours');

	}

}
?>
