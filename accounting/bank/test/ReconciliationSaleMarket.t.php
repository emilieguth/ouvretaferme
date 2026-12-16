<?php
namespace bank;

/**
 * Rapprochement bancaire du règlement d'une vente passée en caisse enregistreuse.
 *
 * Une vente saisie dans la caisse porte le profil `selling\Sale::SALE_MARKET` ; la caisse qui la
 * contient porte `MARKET`. Les deux collections de `ReconciliationLib` ne connaissaient que `SALE`
 * et `MARKET`, si bien qu'un règlement par virement encaissé en caisse n'était jamais proposé au
 * rapprochement du mouvement bancaire correspondant.
 *
 * Les ventes, leurs marchés, les règlements et le mouvement bancaire sont posés par le décor de
 * caisse, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=bank file=ReconciliationSaleMarket
 */
class ReconciliationSaleMarketTest extends BankFixtureTest {

	const AMOUNT = 18.60;

	// Des montants qu'aucun autre règlement du jour ne porte : la liste par montant n'en rend que trois
	const MARKET_AMOUNT = 314.56;
	const CASH_FIRST = 41.30;
	const CASH_SECOND = 27.90;
	const CHECK_AMOUNT = 53.70;

	/**
	 * Une vente de caisse encaissée d'un marché clos. Son client est choisi avant la clôture, comme le
	 * vendeur le choisit au ticket (`sale.p.php`, `doUpdateCustomer`) : une vente de caisse naît sans
	 * client, la liste des règlements à rapprocher part de lui, et une vente close ne l'accepte plus.
	 */
	private function createSaleMarket(): \selling\Sale {

		$eSaleMarketParent = $this->createMarketOpen([self::AMOUNT], \Clock::date());

		$eSale = $this->attachCustomer(\selling\SaleLib::getByParent($eSaleMarketParent, FALSE)->first());

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarketParent['id']));

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * Une vente de caisse annulée : restée en brouillon, garnie mais jamais encaissée, elle passe
	 * annulée et close à la clôture automatique de son marché (`MarketLib::closeExpired()`), la clôture
	 * demandée à l'écran étant refusée tant qu'une telle vente est en cours.
	 */
	private function createSaleMarketCanceled(): \selling\Sale {

		$eSaleMarketParent = $this->createMarketOpen([self::AMOUNT], \Clock::date());

		$eSale = \selling\MarketLib::createFromMarket(\selling\SaleLib::getById($eSaleMarketParent['id']));

		$this->createItem(\selling\SaleLib::getById($eSale['id']), self::AMOUNT, \selling\ItemLib::getBySale($eSaleMarketParent)->first());

		$this->attachCustomer($eSale);

		\selling\MarketLib::closeExpired(\selling\SaleLib::getById($eSaleMarketParent['id']));

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function attachCustomer(\selling\Sale $eSale): \selling\Sale {

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale->validate('acceptUpdateCustomer');

		$fw = new \FailWatch();

		$eSale->build(['customer'], ['customer' => $this->getCustomer()['id']], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client de la vente de caisse refusé : '.json_encode($fw->get())));

		\selling\SaleLib::updateCustomer($eSale, $eSale['customer']);

		return $eSale;

	}

	private function createPayment(\selling\Sale $eSale): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $this->eStructure,
			'amountIncludingVat' => $eSale['priceIncludingVat'],
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		// Hors build() : le règlement encaissé au marché est posé tel que la caisse l'a clos, sa validation n'est pas ce que ce fichier éprouve.
		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/**
	 * Un mouvement bancaire non persisté suffit à interroger la liste (`buildCashflow()`), du montant
	 * qui reste à rapprocher.
	 */
	private function buildReconciliation(float $amount): Reconciliation {

		return new Reconciliation([
			'cashflow' => $this->buildCashflow(Cashflow::CREDIT, $amount),
			'amount' => $amount,
			'source' => Reconciliation::SALE,
		]);

	}

	private function listPayments(\selling\Sale $eSale, float $amount): \Collection {

		return ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($eSale['customer']['id']),
			new \thirdParty\ThirdParty(),
			$this->buildReconciliation($amount),
		);

	}

	private function contains(\Collection $cPayment, \payment\Payment $ePayment): bool {

		return $cPayment->find(fn($e) => $e->is($ePayment))->notEmpty();

	}

	/** Le cas qui manquait : le règlement d'une vente de caisse doit être proposé. */
	public function testSaleMarketPaymentIsListed(): void {

		$eSale = $this->createSaleMarket();
		$this->assertTrue($eSale['closed'] and $eSale['preparationStatus'] === \selling\Sale::DELIVERED, 'la vente de caisse du décor est livrée et close');

		$ePayment = $this->createPayment($eSale);

		$this->assertTrue(
			$this->contains($this->listPayments($eSale, $eSale['priceIncludingVat']), $ePayment),
			'le règlement de la vente de caisse est proposé au rapprochement',
		);

	}

	/**
	 * Contrôle du contrôle : la vente classique passait déjà, elle doit continuer de passer.
	 * Sans lui, un test vert ne prouverait pas que la requête sait encore trouver.
	 */
	public function testSalePaymentStillListed(): void {

		$eSale = $this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$this->assertTrue($eSale['preparationStatus'] === \selling\Sale::DELIVERED, 'la vente classique du décor est livrée');

		$ePayment = $this->createPayment($eSale);

		$this->assertTrue(
			$this->contains($this->listPayments($eSale, $eSale['priceIncludingVat']), $ePayment),
			'le règlement de la vente classique reste proposé',
		);

	}

	/**
	 * Une vente de caisse annulée est close elle aussi : sans le statut de livraison dans la
	 * requête, elle serait proposée puis refusée par `Reconciliation::build()`.
	 */
	public function testCanceledSaleMarketPaymentIsNotListed(): void {

		$eSale = $this->createSaleMarketCanceled();
		$this->assertTrue($eSale['closed'] and $eSale['preparationStatus'] === \selling\Sale::CANCELED and $eSale['priceIncludingVat'] > 0, 'la vente de caisse du décor est annulée, close, et d\'un montant positif');

		$ePayment = $this->createPayment($eSale);

		$this->assertTrue(
			$this->contains($this->listPayments($eSale, $eSale['priceIncludingVat']), $ePayment) === FALSE,
			'le règlement d\'une vente de caisse annulée n\'est pas proposé',
		);

	}

	/** Un règlement qui dépasse le reste de plus que l'écart de la structure (3 €) reste écarté, profil de caisse compris. */
	public function testSaleMarketPaymentOverCashflowAmountIsNotListed(): void {

		$eSale = $this->createSaleMarket();
		$ePayment = $this->createPayment($eSale);

		$this->assertTrue(
			$this->contains($this->listPayments($eSale, $eSale['priceIncludingVat'] - 3.01), $ePayment) === FALSE,
			'le règlement dépassant le montant restant à rapprocher est écarté',
		);

	}

	/**
	 * Annuler le rapprochement d'une vente de caisse ne doit pas supprimer son règlement : il a été
	 * saisi en caisse, le rapprochement n'a fait que le relier au mouvement bancaire.
	 */
	public function testDeleteKeepsSaleMarketPayment(): void {

		$this->assertDeleteKeepsPayment($this->createSaleMarket());

	}

	/**
	 * Même exigence pour la caisse elle-même : la branche existait déjà pour MARKET, elle doit
	 * continuer de tenir. C'est le contrôle du contrôle du test précédent.
	 */
	public function testDeleteKeepsMarketPayment(): void {

		$this->assertDeleteKeepsPayment($this->createMarket([self::AMOUNT], \Clock::date()));

	}

	/**
	 * Un marché clos dont le groupé et la vente de caisse portent le même argent, en espèces : une seule
	 * ligne est proposée, celle du groupé, par client comme par montant (décidé le 2026-12-13, sur un marché
	 * dont la structure prenait les deux lignes pour un doublon).
	 */
	public function testCashMarketOffersOnlyItsGroup(): void {

		$eMethodCash = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CASH, 'Espèces');
		$eSaleMarket = $this->createMarket([self::MARKET_AMOUNT], \Clock::date(), $eMethodCash);

		$ePaymentGroup = $this->getGroupByMethod($eSaleMarket, $eMethodCash);
		$ePaymentSale = $this->getSalePaymentsByMethod($eSaleMarket, $eMethodCash)->first();

		if($this->assertDecorPresent($ePaymentGroup->notEmpty() and $ePaymentSale !== NULL and $ePaymentGroup['amountIncludingVat'] === $ePaymentSale['amountIncludingVat'], 'un marché espèces clos, son groupé et sa vente de caisse du même montant') === FALSE) {
			return;
		}

		$this->assertFalse(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $eMethodCash), 'le marché espèces n\'est pas éclaté');

		$cPaymentByCustomer = $this->listMarketPayments(self::MARKET_AMOUNT);
		$this->assertTrue($this->contains($cPaymentByCustomer, $ePaymentGroup), 'par client, le groupé espèces est proposé');
		$this->assertFalse($this->contains($cPaymentByCustomer, $ePaymentSale), 'par client, la vente de caisse espèces ne l\'est pas');

		$cPaymentByAmount = $this->listPaymentsByAmount(self::MARKET_AMOUNT);
		$this->assertTrue($this->contains($cPaymentByAmount, $ePaymentGroup), 'par montant, le groupé espèces est proposé');
		$this->assertFalse($this->contains($cPaymentByAmount, $ePaymentSale), 'par montant, la vente de caisse espèces ne l\'est pas');

	}

	/**
	 * Une vente de caisse espèces déjà rapprochée éclate le mode : le groupé n'est plus proposé, et les autres
	 * ventes de caisse le sont à sa place, sans quoi elles deviendraient introuvables. Le chèque du même
	 * marché, que rien n'a éclaté, reste proposé par son seul groupé.
	 */
	public function testSplitCashModeOffersTheRemainingSales(): void {

		$eMethodCash = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CASH, 'Espèces');
		$eMethodCheck = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CHECK, 'Chèque');

		$eSaleMarket = $this->createMarket([
			[self::CASH_FIRST, $eMethodCash],
			[self::CASH_SECOND, $eMethodCash],
			[self::CHECK_AMOUNT, $eMethodCheck],
		], \Clock::date());

		$cPaymentCash = $this->getSalePaymentsByMethod($eSaleMarket, $eMethodCash);
		$ePaymentGroupCash = $this->getGroupByMethod($eSaleMarket, $eMethodCash);
		$ePaymentGroupCheck = $this->getGroupByMethod($eSaleMarket, $eMethodCheck);
		$ePaymentSaleCheck = $this->getSalePaymentsByMethod($eSaleMarket, $eMethodCheck)->first();

		if($this->assertDecorPresent($cPaymentCash->count() === 2 and $ePaymentGroupCash->notEmpty() and $ePaymentGroupCheck->notEmpty() and $ePaymentSaleCheck !== NULL, 'un marché clos de deux ventes espèces et d\'une vente chèque, avec leurs deux groupés') === FALSE) {
			return;
		}

		$ePaymentCashTaken = $cPaymentCash->first();
		$ePaymentCashLeft = $cPaymentCash->last();

		if($this->assertTrue($this->reconciliate($ePaymentCashTaken), 'la première vente de caisse espèces se rapproche') === FALSE) {
			return;
		}

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $eMethodCash), 'le mode espèces est éclaté');
		$this->assertFalse(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $eMethodCheck), 'le mode chèque ne l\'est pas');

		$cPaymentByCustomer = $this->listMarketPayments(self::CASH_FIRST + self::CASH_SECOND + self::CHECK_AMOUNT);
		$this->assertFalse($this->contains($cPaymentByCustomer, $ePaymentGroupCash), 'par client, le groupé espèces éclaté n\'est plus proposé');
		$this->assertTrue($this->contains($cPaymentByCustomer, $ePaymentCashLeft), 'par client, la vente de caisse espèces restante l\'est');
		$this->assertTrue($this->contains($cPaymentByCustomer, $ePaymentGroupCheck), 'par client, le groupé chèque reste proposé');
		$this->assertFalse($this->contains($cPaymentByCustomer, $ePaymentSaleCheck), 'par client, la vente de caisse chèque ne l\'est pas');

		$this->assertFalse($this->contains($this->listPaymentsByAmount($ePaymentGroupCash['amountIncludingVat']), $ePaymentGroupCash), 'par montant, le groupé espèces éclaté n\'est plus proposé');
		$this->assertTrue($this->contains($this->listPaymentsByAmount(self::CASH_SECOND), $ePaymentCashLeft), 'par montant, la vente de caisse espèces restante l\'est');

		$cPaymentByAmountCheck = $this->listPaymentsByAmount(self::CHECK_AMOUNT);
		$this->assertTrue($this->contains($cPaymentByAmountCheck, $ePaymentGroupCheck), 'par montant, le groupé chèque reste proposé');
		$this->assertFalse($this->contains($cPaymentByAmountCheck, $ePaymentSaleCheck), 'par montant, la vente de caisse chèque ne l\'est pas');

	}

	/**
	 * Contrôle du contrôle : hors des espèces et des chèques, une carte arrive en banque vente par vente, et
	 * la vente de caisse reste proposée à côté du groupé que rien n'a éclaté.
	 */
	public function testCardMarketStillOffersItsSale(): void {

		$eMethodCard = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CARD, 'Carte bancaire');
		$eSaleMarket = $this->createMarket([self::MARKET_AMOUNT], \Clock::date(), $eMethodCard);

		$ePaymentGroup = $this->getGroupByMethod($eSaleMarket, $eMethodCard);
		$ePaymentSale = $this->getSalePaymentsByMethod($eSaleMarket, $eMethodCard)->first();

		if($this->assertDecorPresent($ePaymentGroup->notEmpty() and $ePaymentSale !== NULL, 'un marché carte clos, avec son groupé et sa vente de caisse') === FALSE) {
			return;
		}

		$this->assertFalse(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $eMethodCard), 'le marché carte n\'est pas éclaté');

		$cPaymentByCustomer = $this->listMarketPayments(self::MARKET_AMOUNT);
		$this->assertTrue($this->contains($cPaymentByCustomer, $ePaymentGroup), 'par client, le groupé carte est proposé');
		$this->assertTrue($this->contains($cPaymentByCustomer, $ePaymentSale), 'par client, la vente de caisse carte l\'est aussi');

		$cPaymentByAmount = $this->listPaymentsByAmount(self::MARKET_AMOUNT);
		$this->assertTrue($this->contains($cPaymentByAmount, $ePaymentGroup), 'par montant, le groupé carte est proposé');
		$this->assertTrue($this->contains($cPaymentByAmount, $ePaymentSale), 'par montant, la vente de caisse carte l\'est aussi');

	}

	/** Un marché virement, éclaté d'office (`PaymentMarketLib::getBankSplitCondition()`), propose sa vente de caisse à la place du groupé. */
	public function testTransferMarketStillOffersItsSale(): void {

		$eSaleMarket = $this->createMarket([self::MARKET_AMOUNT], \Clock::date());

		$ePaymentSale = $this->getSalePaymentsByMethod($eSaleMarket, $this->getMethod())->first();

		if($this->assertDecorPresent($ePaymentSale !== NULL, 'un marché virement clos et sa vente de caisse') === FALSE) {
			return;
		}

		$this->assertTrue($this->contains($this->listMarketPayments(self::MARKET_AMOUNT), $ePaymentSale), 'par client, la vente de caisse virement est proposée');
		$this->assertTrue($this->contains($this->listPaymentsByAmount(self::MARKET_AMOUNT), $ePaymentSale), 'par montant, la vente de caisse virement est proposée');

	}

	/** Le règlement groupé du marché sur un mode, vide s'il n'est pas né. */
	private function getGroupByMethod(\selling\Sale $eSaleMarket, \payment\Method $eMethod): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSaleMarket)
			->whereMethod($eMethod)
			->get();

	}

	/**
	 * Les règlements des ventes de caisse d'un marché sur un mode, dans l'ordre de leur création, avec la vente
	 * entière : `PaymentTransactionLib::recalculate()`, que le rapprochement traverse, lit `profile`, `secured`
	 * et `closed` sur la vente du règlement.
	 */
	private function getSalePaymentsByMethod(\selling\Sale $eSaleMarket, \payment\Method $eMethod): \Collection {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $eSaleMarket['id'])
			->where('m1.method', $eMethod)
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	/** Les règlements que le panneau propose pour le point de vente des marchés du décor. */
	private function listMarketPayments(float $amount): \Collection {

		return ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($this->getCustomerCollective()['id']),
			new \thirdParty\ThirdParty(),
			$this->buildReconciliation($amount),
		);

	}

	/** Les règlements que l'écran propose par montant, sans écart : seul le montant exact répond. */
	private function listPaymentsByAmount(float $amount): \Collection {

		return ReconciliationLib::getPaymentCollectionByAmount($this->buildReconciliation($amount), 0.0);

	}

	/**
	 * Le rapprochement par le chemin du produit : `build()` traverse l'étape `reconcilable`, puis `create()`
	 * écrit. Rend FALSE si `build()` le refuse.
	 */
	private function reconciliate(\payment\Payment $ePayment): bool {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Remise du marché du décor');

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $ePayment['method']['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		if($fw->ko()) {
			return FALSE;
		}

		ReconciliationLib::create($eReconciliation);

		return TRUE;

	}

	private function assertDeleteKeepsPayment(\selling\Sale $eSale): void {

		$this->assertTrue($eSale['closed'] and $eSale['preparationStatus'] === \selling\Sale::DELIVERED, 'la vente '.$eSale['profile'].' du décor est livrée et close');

		$ePayment = $this->createPayment($eSale);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $eSale['priceIncludingVat'], 'Test rapprochement vente de caisse');

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'payment' => $ePayment,
			'paymentMethod' => $this->getMethod(),
			'sale' => $eSale,
			'source' => Reconciliation::SALE,
			'amount' => $eSale['priceIncludingVat'],
			'paidAt' => date('Y-m-d'),
		]);

		ReconciliationLib::create($eReconciliation);

		$ePaymentReconciliated = \payment\PaymentLib::getById($ePayment['id']);
		$this->assertTrue($ePaymentReconciliated['cashflow']->notEmpty(), 'le règlement est relié au mouvement bancaire');

		ReconciliationLib::delete(ReconciliationLib::getById($eReconciliation['id']));

		$ePaymentAfterDelete = \payment\PaymentLib::getById($ePayment['id']);

		$this->assertTrue($ePaymentAfterDelete->notEmpty(), 'le règlement de la vente de caisse survit à l\'annulation');
		$this->assertTrue($ePaymentAfterDelete['cashflow']->empty(), 'le règlement est détaché du mouvement bancaire');

	}

}
?>
