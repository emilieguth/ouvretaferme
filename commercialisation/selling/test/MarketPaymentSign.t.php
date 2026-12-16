<?php
namespace selling;

/**
 * Les règlements d'une vente de la caisse en ligne (chantier caisse, lot G1c) : aucun ne va contre le signe du total,
 * ni posé par « Compléter », ni accepté par « Vente payée » ou par l'API, un écart sur un total nul ou négatif se dit
 * sans parler de dépassement ni de ce que le client doit, et la page pose ce qui restera sur la cagnotte.
 *
 * Lancement : dev/test package=selling file=MarketPaymentSign
 */
class MarketPaymentSignTest extends MarketDeviceFixtureTest {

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

	/** Une vente en cours de la caisse en ligne, d'un article par prix de `$prices`, sans règlement. */
	private function createSaleOnline(Sale $eSaleMarket, array $prices, Customer $eCustomer = new Customer()): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.$fw);

		foreach($prices as $position => $price) {

			$eItemParent = $this->createItemParent($eSaleMarket, 'Article '.$position.' '.uniqid(), 5.5, TRUE, $price);

			$create = $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $eSale['id'],
				'parent' => $eItemParent['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => $price,
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

			$this->assertEquals(201, $create['status'], json_encode($create['body']));

		}

		if($eCustomer->notEmpty()) {
			SaleLib::updateCustomer(SaleLib::getById($eSale['id']), $eCustomer);
		}

		$eSale = SaleLib::getById($eSale['id']);

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
		}

		return SaleLib::getById($eSale['id']);

	}

	private function getMethodByFqn(string $fqn): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, $fqn);
	}

	/** Le montant du règlement par le moyen `$fqn` réécrit comme le crayon de l'écran (`payment/payment:quick`). */
	private function rewriteAmount(Sale $eSale, string $fqn, float $amount): void {

		$fw = new \FailWatch();

		$ePayment = \payment\PaymentMarketLib::getByMethod(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSale['id'])), $this->getMethodByFqn($fqn));
		$ePayment['sale'] = SaleLib::getById($eSale['id']);

		$properties = new \PropertyList('update');
		$ePayment->build(['amountIncludingVat'], ['amountIncludingVat' => $amount], $properties);
		\payment\PaymentLib::update($ePayment, $properties->getBuilt());

		$this->assertTrue($fw->ok(), 'montant réécrit : '.$fw);

	}

	/** Les règlements de la vente, montant par fqn du moyen, ceux à zéro compris. */
	private function getPayments(Sale $eSale): array {

		$payments = [];

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			$payments[] = [$ePayment['method']['fqn'], $ePayment['amountIncludingVat']];
		}

		return $payments;

	}

	/** Ce que « Vente payée » répond à la vente : la clé de son refus, ou NULL quand la vente est payée. */
	private function pay(Sale $eSale): ?string {

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		if($fw->ok()) {

			$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente acceptée est payée');

			return NULL;

		}

		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente refusée reste en cours');

		return $fw->getLast();

	}

	/**
	 * Une vente à 1 € que les espèces règlent à 2 € : « Compléter » sur la carte bancaire ne pose pas -1 €, et une carte
	 * négative posée à la main ne fait pas une vente payée, ni en ligne ni par l'API (glaçon du 19/11, vente 999922120).
	 */
	public function testPositiveTotalRefusesNegativePayment(): void {

		if($this->assertDecorPresent($this->getMethodByFqn(\payment\MethodLib::CARD)->notEmpty(), 'la structure F2 règle par carte bancaire') === FALSE) {
			return;
		}

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createSaleOnline($eSaleMarket, [1.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::CASH));
		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, 2.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::CARD));

		$this->assertEquals([[\payment\MethodLib::CASH, 2.0], [\payment\MethodLib::CARD, 0.0]], $this->getPayments($eSale), 'la carte s\'arrête à zéro, pas à -1 €');
		$this->assertEquals('selling\Market::inconsistencyTotalExcess', $this->pay($eSale), 'l\'excédent des espèces est refusé');

		$this->rewriteAmount($eSale, \payment\MethodLib::CARD, -1.0);

		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSale), 'une carte négative ne règle pas la vente');

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSale['id']]);

		$this->assertEquals(400, $pay['status'], json_encode($pay['body']));
		$this->assertEquals('Market::paymentNegative', $pay['body'][0]['code'] ?? NULL, 'l\'API refuse de même');

		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, 1.0);
		$this->rewriteAmount($eSale, \payment\MethodLib::CARD, 0.0);

		$this->assertEquals(NULL, $this->pay($eSale), 'la vente corrigée est payée');

	}

	/** Une consigne seule, à total négatif : aucun règlement positif, ni complété ni posé à la main. */
	public function testNegativeTotalRefusesPositivePayment(): void {

		if($this->assertDecorPresent($this->getMethodByFqn(\payment\MethodLib::CARD)->notEmpty(), 'la structure F2 règle par carte bancaire') === FALSE) {
			return;
		}

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createSaleOnline($eSaleMarket, [-3.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::CASH));

		$this->assertEquals([[\payment\MethodLib::CASH, -3.0]], $this->getPayments($eSale), 'les espèces rendent la consigne');

		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, -4.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::CARD));

		$this->assertEquals([[\payment\MethodLib::CASH, -4.0], [\payment\MethodLib::CARD, 0.0]], $this->getPayments($eSale), 'la carte s\'arrête à zéro, pas à +1 €');

		$this->rewriteAmount($eSale, \payment\MethodLib::CARD, 1.0);

		$this->assertEquals('selling\Market::paymentPositive', $this->pay($eSale), 'une carte positive ne règle pas la consigne');

		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, -3.0);
		$this->rewriteAmount($eSale, \payment\MethodLib::CARD, 0.0);

		$this->assertEquals(NULL, $this->pay($eSale), 'la consigne rendue en espèces est payée');

	}

	/**
	 * Un écart sur un total nul ou négatif ne dit ni que les règlements dépassent ni que le client doit régler la
	 * totalité : l'avoir ramené à 0 du glaçon du 19/11 (vente 999921286) disait « dépasse » sous ses règlements. Un total
	 * positif garde ses deux messages.
	 */
	public function testNotPositiveTotalMismatch(): void {

		$eSaleMarket = $this->openMarket();
		$eMethodCash = $this->getMethodByFqn(\payment\MethodLib::CASH);

		$eSaleZero = $this->createSaleOnline($eSaleMarket, [3.0, -3.0]);

		$this->assertEquals(0.0, SaleLib::getById($eSaleZero['id'])['priceIncludingVat'], 'la vente ramenée à zéro');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleZero['id']), $eMethodCash);

		$this->rewriteAmount($eSaleZero, \payment\MethodLib::CASH, -1.0);
		$this->assertEquals('selling\Market::inconsistencyTotalMismatch', $this->pay($eSaleZero), 'un total nul sur des règlements négatifs');

		$this->rewriteAmount($eSaleZero, \payment\MethodLib::CASH, 1.0);
		$this->assertEquals('selling\Market::inconsistencyTotalMismatch', $this->pay($eSaleZero), 'un total nul sur des règlements positifs');

		$eSaleNegative = $this->createSaleOnline($eSaleMarket, [-3.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleNegative['id']), $eMethodCash);

		$this->rewriteAmount($eSaleNegative, \payment\MethodLib::CASH, -2.0);
		$this->assertEquals('selling\Market::inconsistencyTotalMismatch', $this->pay($eSaleNegative), 'une consigne que les espèces rendent en partie');

		$this->rewriteAmount($eSaleNegative, \payment\MethodLib::CASH, -4.0);
		$this->assertEquals('selling\Market::inconsistencyTotalMismatch', $this->pay($eSaleNegative), 'une consigne que les espèces rendent au-delà');

		$eSalePositive = $this->createSaleOnline($eSaleMarket, [3.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSalePositive['id']), $eMethodCash);

		$this->rewriteAmount($eSalePositive, \payment\MethodLib::CASH, 2.0);
		$this->assertEquals('selling\Market::inconsistencyTotal', $this->pay($eSalePositive), 'le client doit encore');

		$this->rewriteAmount($eSalePositive, \payment\MethodLib::CASH, 4.0);
		$this->assertEquals('selling\Market::inconsistencyTotalExcess', $this->pay($eSalePositive), 'les règlements dépassent');

	}

	/**
	 * La page pose sur la vente ce qui restera sur la cagnotte après son débit (`MarketLib::applyWallet()`), débitrice
	 * comprise, et rien quand la vente ne débite pas la cagnotte ou l'a déjà débitée (glaçon du 19/11, vente 999920608).
	 */
	public function testWalletLeft(): void {

		$eSaleMarket = $this->openMarket();

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, 20.0);

		$eCustomer = CustomerLib::getById($eCustomer['id']);
		$eMethodWallet = $this->getMethodByFqn(\payment\MethodLib::WALLET);

		$eSale = $this->createSaleOnline($eSaleMarket, [24.6], $eCustomer);

		$left = function() use($eSale): ?float {
			$eSaleRead = SaleLib::getById($eSale['id'], Sale::getSelection() + ['cPayment' => \payment\PaymentTransactionLib::delegateBySale()]);
			MarketLib::applyWallet($eSaleRead);
			return $eSaleRead['walletLeft'];
		};

		$this->assertEquals(NULL, $left(), 'aucun règlement par la cagnotte');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodWallet);

		$this->assertEquals(-4.6, $left(), 'la cagnotte de 20 € réglant 24,60 € finit débitrice de 4,60 €');

		$this->rewriteAmount($eSale, \payment\MethodLib::WALLET, 5.0);

		$this->assertEquals(15.0, $left(), 'la cagnotte réglant 5 € garde 15 €');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::CASH));

		$this->assertEquals(NULL, $this->pay($eSale), 'la vente est payée');
		$this->assertEquals(NULL, $left(), 'une cagnotte déjà débitée ne se redit pas');

	}

	/**
	 * Le règlement par carte SumUp de la vente, à `$amount`, payé au TPE : il ne se modifie ni ne se retire plus. Le
	 * total de la vente reste celui de ses articles, ce que donne une vente dont le vendeur retire un article après le
	 * passage de la carte.
	 */
	private function chargeAtReader(Sale $eSale, float $amount): void {

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD));
		$this->rewriteAmount($eSale, \payment\MethodLib::SUMUP_CARD, $amount);

		$ePayment = \payment\PaymentMarketLib::getByMethod(\payment\PaymentTransactionLib::getAll(SaleLib::getById($eSale['id'])), $this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD));

		// Sans le Lib : l'état que seul le retour de SumUp pose (`\sumup\ReaderCheckoutLib::succeedPayment()`), sans appel
		// à SumUp ; build() n'aurait rien à vérifier sur des valeurs posées par leurs constantes
		\payment\Payment::model()->update($ePayment, [
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
			'externalId' => 'decor-g1g-'.$ePayment['id'],
			'updatable' => FALSE,
		]);

	}

	/**
	 * Une carte de 8 € payée au TPE sur une vente qui ne vaut plus que 5 € (lot G1g, décidé le 2026-11-19) : « Compléter »
	 * sur les espèces pose -3 €, que « Vente payée » accepte, et la caisse du marché compte la carte et les espèces
	 * rendues. Sur une consigne à -1 €, les espèces rendent 9 €.
	 */
	public function testChargedExcessIsRenderedInCash(): void {

		if($this->assertDecorPresent($this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD)->notEmpty(), 'la structure F2 règle par carte SumUp') === FALSE) {
			return;
		}

		$eSaleMarket = $this->openMarket();
		$eMethodCash = $this->getMethodByFqn(\payment\MethodLib::CASH);

		$eSale = $this->createSaleOnline($eSaleMarket, [5.0]);
		$this->chargeAtReader($eSale, 8.0);

		$this->assertEquals('selling\Market::inconsistencyTotalExcess', $this->pay($eSale), 'la carte seule dépasse le total');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, -3.0]], $this->getPayments($eSale), 'les espèces rendent les 3 € de trop');

		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, -5.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, -3.0]], $this->getPayments($eSale), 'les espèces complétées reviennent au trop-payé');

		$this->assertEquals(NULL, $this->pay($eSale), 'la vente est payée');

		\payment\PaymentMarketLib::updateAggregation(SaleLib::getById($eSaleMarket['id']));

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, -3.0]], $this->getPayments(SaleLib::getById($eSaleMarket['id'])), 'la caisse du marché compte la carte et les espèces rendues');

		$eSaleRefund = $this->createSaleOnline($eSaleMarket, [-1.0]);
		$this->chargeAtReader($eSaleRefund, 8.0);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleRefund['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, -9.0]], $this->getPayments($eSaleRefund), 'les espèces rendent la carte et la consigne');
		$this->assertEquals(NULL, $this->pay($eSaleRefund), 'la consigne est payée');

	}

	/**
	 * Le trop-payé d'une carte au TPE ne se rend qu'en espèces, et pas au-delà : les refus de G1c restent pour tout le
	 * reste, une carte qui n'est pas passée au TPE et se corrige, et une vente qui porte la cagnotte.
	 */
	public function testChargedExcessRefusals(): void {

		if($this->assertDecorPresent($this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD)->notEmpty() and $this->getMethodByFqn(\payment\MethodLib::CHECK)->notEmpty(), 'la structure F2 règle par carte SumUp et par chèque') === FALSE) {
			return;
		}

		$eSaleMarket = $this->openMarket();
		$eMethodCash = $this->getMethodByFqn(\payment\MethodLib::CASH);
		$eMethodCheck = $this->getMethodByFqn(\payment\MethodLib::CHECK);

		$eSale = $this->createSaleOnline($eSaleMarket, [5.0]);
		$this->chargeAtReader($eSale, 8.0);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCheck);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CHECK, 0.0]], $this->getPayments($eSale), 'le chèque s\'arrête à zéro');

		$this->rewriteAmount($eSale, \payment\MethodLib::CHECK, -3.0);
		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSale), 'un chèque ne rend pas le trop-payé');

		$this->rewriteAmount($eSale, \payment\MethodLib::CHECK, 1.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CHECK, 1.0], [\payment\MethodLib::CASH, -3.0]], $this->getPayments($eSale), 'les espèces s\'arrêtent au trop-payé');
		$this->assertEquals('selling\Market::inconsistencyTotalExcess', $this->pay($eSale), 'le chèque reste en trop');

		$this->rewriteAmount($eSale, \payment\MethodLib::CASH, -4.0);
		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSale), 'des espèces au-delà du trop-payé');

		$eSaleCard = $this->createSaleOnline($eSaleMarket, [5.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCard['id']), $this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD));
		$this->rewriteAmount($eSaleCard, \payment\MethodLib::SUMUP_CARD, 8.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCard['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, 0.0]], $this->getPayments($eSaleCard), 'une carte qui n\'est pas passée au TPE se corrige');

		$this->rewriteAmount($eSaleCard, \payment\MethodLib::CASH, -3.0);
		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSaleCard), 'et ne se rend pas en espèces');

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, 20.0);

		$eSaleWallet = $this->createSaleOnline($eSaleMarket, [5.0], CustomerLib::getById($eCustomer['id']));
		$this->chargeAtReader($eSaleWallet, 8.0);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleWallet['id']), $this->getMethodByFqn(\payment\MethodLib::WALLET));
		$this->rewriteAmount($eSaleWallet, \payment\MethodLib::WALLET, 1.0);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleWallet['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::WALLET, 1.0], [\payment\MethodLib::CASH, 0.0]], $this->getPayments($eSaleWallet), 'la cagnotte garde sa règle');

		// La cagnotte à zéro laisse la somme tomber juste : seule sa présence écarte le rendu en espèces
		$this->rewriteAmount($eSaleWallet, \payment\MethodLib::WALLET, 0.0);
		$this->rewriteAmount($eSaleWallet, \payment\MethodLib::CASH, -3.0);
		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSaleWallet), 'la cagnotte reste hors du rendu en espèces');

		$eSaleSent = $this->createSaleOnline($eSaleMarket, [5.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleSent['id']), $this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD));
		$this->rewriteAmount($eSaleSent, \payment\MethodLib::SUMUP_CARD, 8.0);

		// Sans le Lib : un règlement que la caisse ne retouche plus (`Payment::acceptMarketUpdate()` faux) sans être payé,
		// par la forme la plus courte, et non l'état d'une carte envoyée au TPE, qui garde `updatable` et porte un envoi ;
		// build() n'aurait rien à vérifier sur une constante
		\payment\Payment::model()
			->whereSale($eSaleSent)
			->whereMethod($this->getMethodByFqn(\payment\MethodLib::SUMUP_CARD))
			->update(['updatable' => FALSE]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleSent['id']), $eMethodCash);

		$this->assertEquals([[\payment\MethodLib::SUMUP_CARD, 8.0], [\payment\MethodLib::CASH, 0.0]], $this->getPayments($eSaleSent), 'un règlement figé et non payé ne fait rien rendre');

		$this->rewriteAmount($eSaleSent, \payment\MethodLib::CASH, -3.0);
		$this->assertEquals('selling\Market::paymentNegative', $this->pay($eSaleSent), 'et les espèces ne le rendent pas');

	}

}
?>
