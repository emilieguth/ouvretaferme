<?php
namespace bank;

/**
 * Un règlement de vente payé par plusieurs virements se rapproche de plusieurs opérations bancaires
 * depuis le règlement (`ReconciliationLib::createForPayment()`) : il se découpe en un règlement du même
 * mode par opération, et chacun se rapproche de la sienne.
 *
 * Le cas d'origine est une vente de caisse de 30 € réglée par trois virements de 10 €. Les ventes, le
 * marché, les règlements et les opérations sont posés par le décor bancaire, dans la transaction de la
 * méthode. L'écart toléré est posé à 3 € par chaque cas qui en dépend.
 *
 * Lancement : dev/test package=bank file=ReconciliationPaymentSplit
 */
class ReconciliationPaymentSplitTest extends BankFixtureTest {

	const GAP = 3.0;

	/** La vente de caisse d'un marché clos, réglée par le mode du décor, et son règlement relu comme la page le lit. */
	private function createMarketPayment(float $amount): \payment\Payment {

		$eSale = $this->createMarketSale($amount, \Clock::date());

		return ReconciliationLib::getPendingPayment(\payment\PaymentTransactionLib::getAll($eSale)->first()['id']);

	}

	/** Une vente livrée réglée par le mode du décor, et son règlement relu comme la page le lit. */
	private function createSalePayment(float $amount): \payment\Payment {

		$eSale = $this->createSaleForExport($amount, \Clock::date());

		return ReconciliationLib::getPendingPayment(\payment\PaymentTransactionLib::getAll($eSale)->first()['id']);

	}

	/** Des opérations créditrices du compte du décor, une par montant, datées du jour et relues avec leur commission. */
	private function createCashflows(array $amounts): \Collection {

		$cCashflow = new \Collection();

		foreach($amounts as $position => $amount) {
			$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $amount, 'Virement du décor '.$position);
			$cCashflow[$eCashflow['id']] = $eCashflow;
		}

		\proof\CashflowLib::fillCommission($cCashflow);

		return $cCashflow;

	}

	/** Les règlements de la vente, par identifiant croissant : le premier est le règlement d'origine. */
	private function getPayments(\payment\Payment $ePayment): \Collection {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($ePayment['sale'])
			->whereMethod($ePayment['method'])
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getMissing(Cashflow $eCashflow): float {

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		return round($eCashflow->getReconciliationMissing(), 2);

	}

	/** Le geste tel que la page le joue : rend les rapprochements créés et les échecs posés. */
	private function split(\payment\Payment $ePayment, \Collection $cCashflow): array {

		$fw = new \FailWatch();

		$cReconciliation = ReconciliationLib::createForPayment($ePayment, $cCashflow);

		return [$cReconciliation, $fw];

	}

	private function assertSaleSignature(\payment\Payment $ePayment): void {

		$eSale = \selling\SaleLib::getById($ePayment['sale']['id']);

		if($this->assertDecorPresent($eSale['secured'], 'une vente de caisse scellée') === FALSE) {
			return;
		}

		$eSignature = \securing\Signature::model()
			->select(\securing\Signature::getSelection())
			->whereSource(\securing\Signature::SALE)
			->whereReference($eSale['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(serialize(\selling\SaleLib::getSignatureData($eSale)), $eSignature['data'], 'la dernière signature porte les règlements découpés');
		$this->assertEquals(\securing\SignatureLib::getHmac($eSignature), $eSignature['hmac'], 'et son HMAC se recalcule');

	}

	/** Le cas d'origine : trois virements de 10 € soldent le règlement de 30 €, découpé en trois. */
	public function testExact(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createMarketPayment(30.0);
		$cCashflow = $this->createCashflows([10.0, 10.0, 10.0]);

		$eSaleBefore = \selling\SaleLib::getById($ePayment['sale']['id']);

		[$cReconciliation, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));
		$this->assertEquals(3, $cReconciliation->count(), 'un rapprochement par opération');

		$cPayment = $this->getPayments($ePayment);

		$this->assertEquals([10.0, 10.0, 10.0], $cPayment->getColumn('amountIncludingVat'), 'trois règlements de 10 €');
		$this->assertTrue($cPayment->first()->is($ePayment), 'le premier est le règlement d\'origine');
		$this->assertEquals($cCashflow->getIds(), $cPayment->getColumnCollection('cashflow')->getIds(), 'chacun rattaché à son opération, dans l\'ordre');
		$this->assertEquals([\payment\Payment::PAID], array_values(array_unique($cPayment->getColumn('status'))), 'tous payés');
		$this->assertEquals([$ePayment['paidAt']], array_values(array_unique($cPayment->getColumn('paidAt'))), 'à la date du règlement d\'origine');

		foreach($cCashflow as $eCashflow) {
			$this->assertEquals(0.0, $this->getMissing($eCashflow), 'l\'opération '.$eCashflow['memo'].' est soldée');
		}

		$eSaleAfter = \selling\SaleLib::getById($ePayment['sale']['id']);

		$this->assertEquals($eSaleBefore['paymentAmount'], $eSaleAfter['paymentAmount'], 'la vente reste réglée du même montant, sans trop-perçu');
		$this->assertEquals($eSaleBefore['paymentStatus'], $eSaleAfter['paymentStatus'], 'et du même statut');

		$this->assertSaleSignature($ePayment);

	}

	/**
	 * Le groupé du marché reste éclaté : trois règlements du mode au lieu d'un gardent la paire marché-mode
	 * du côté des ventes de caisse (`PaymentMarketLib::getSplit()`), et le groupé ne se rapproche pas.
	 */
	public function testMarketGroupStaysSplit(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createMarketPayment(30.0);
		$eSale = \selling\SaleLib::getById($ePayment['sale']['id']);

		[, $fw] = $this->split($ePayment, $this->createCashflows([10.0, 10.0, 10.0]));

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));

		$eSaleMarket = \selling\SaleLib::getById($eSale['marketParent']['id']);

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $this->getMethod()), 'le marché reste éclaté sur ce mode');
		$this->assertFalse(\payment\PaymentMarketLib::isGroupHandled($eSaleMarket, $this->getMethod()), 'le groupé n\'est pas traité');

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE, 'payment' => $this->getMarketPaymentGroup($eSaleMarket)]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $this->createCashflows([30.0])->first()['id'],
			'payment' => $this->getMarketPaymentGroup($eSaleMarket)['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => 30.0,
		]);

		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'le groupé du marché ne se rapproche plus');

	}

	/** Les opérations ne soldent pas le règlement, de plus que l'écart : le reste devient un règlement en attente. */
	public function testLeftPending(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(35.0);
		$cCashflow = $this->createCashflows([10.0, 10.0, 10.0]);

		[$cReconciliation, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));
		$this->assertEquals(3, $cReconciliation->count(), 'un rapprochement par opération');

		$cPayment = $this->getPayments($ePayment);

		$this->assertEquals([10.0, 10.0, 10.0, 5.0], $cPayment->getColumn('amountIncludingVat'), 'trois règlements rapprochés et un reste de 5 €');
		$this->assertTrue($cPayment->last()['cashflow']->empty(), 'le reste n\'est rattaché à aucune opération');
		$this->assertTrue($cPayment->last()->acceptReconciliateSplit(), 'et se rapproche encore depuis le règlement');

		// Le reste se rapproche ensuite d'une opération de son montant, sans découpe
		$ePaymentLeft = ReconciliationLib::getPendingPayment($cPayment->last()['id']);

		[$cReconciliationLeft, $fwLeft] = $this->split($ePaymentLeft, $this->createCashflows([5.0]));

		$this->assertTrue($fwLeft->ok(), 'le reste se rapproche, refus '.json_encode($fwLeft->get()));
		$this->assertEquals(1, $cReconciliationLeft->count(), 'd\'une seule opération');
		$this->assertEquals(4, $this->getPayments($ePayment)->count(), 'sans nouveau règlement');

	}

	/** Le reste tient sous l'écart : la dernière opération le reçoit, comme au panneau d'une opération. */
	public function testLeftWithinGap(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(32.0);
		$cCashflow = $this->createCashflows([10.0, 10.0, 10.0]);

		[$cReconciliation, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));
		$this->assertEquals([10.0, 10.0, 12.0], $this->getPayments($ePayment)->getColumn('amountIncludingVat'), 'la dernière opération reçoit l\'écart de 2 €');
		$this->assertEquals([10.0, 10.0, 10.0], $cReconciliation->getColumn('amount'), 'chaque opération est rapprochée pour son montant');

		foreach($cCashflow as $eCashflow) {
			$this->assertEquals(0.0, $this->getMissing($eCashflow), 'l\'opération '.$eCashflow['memo'].' est soldée');
		}

	}

	/** Les opérations dépassent le règlement de moins que l'écart : la dernière garde ce qu'il n'a pas couvert. */
	public function testOverWithinGap(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(28.0);
		$cCashflow = $this->createCashflows([10.0, 10.0, 10.0]);

		[, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));
		$this->assertEquals([10.0, 10.0, 8.0], $this->getPayments($ePayment)->getColumn('amountIncludingVat'), 'la dernière opération reçoit le reste du règlement');
		$this->assertEquals(2.0, $this->getMissing($cCashflow->last()), 'et garde 2 € à rapprocher');

	}

	/** Les opérations dépassent le règlement de plus que l'écart, ou l'une d'elles ne recevrait rien : rien ne s'écrit. */
	public function testTooHigh(): void {

		$this->setReconciliationGapMax(self::GAP);

		$cases = [
			[25.0, [10.0, 10.0, 10.0], 'cashflow.tooHigh'],
			[20.0, [10.0, 10.0, 1.0], 'cashflow.settled'],
		];

		foreach($cases as [$amount, $amounts, $fail]) {

			$ePayment = $this->createSalePayment($amount);

			[$cReconciliation, $fw] = $this->split($ePayment, $this->createCashflows($amounts));

			$label = $amount.' € sur '.implode(' + ', $amounts).' €';

			$this->assertTrue($fw->has('Reconciliation::'.$fail), $label.' est refusé ('.$fail.')');
			$this->assertTrue($cReconciliation->empty(), $label.' ne rapproche rien');
			$this->assertEquals([$amount], $this->getPayments($ePayment)->getColumn('amountIncludingVat'), $label.' ne découpe rien');

		}

	}

	/** Une seule opération qui solde le règlement : aucune découpe, c'est le rapprochement d'aujourd'hui. */
	public function testSingle(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(30.0);
		$cCashflow = $this->createCashflows([30.0]);

		[$cReconciliation, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));
		$this->assertEquals(1, $cReconciliation->count(), 'un rapprochement');
		$this->assertEquals([30.0], $this->getPayments($ePayment)->getColumn('amountIncludingVat'), 'le règlement reste entier');
		$this->assertTrue($this->getPayments($ePayment)->first()['cashflow']->is($cCashflow->first()), 'et rattaché à l\'opération');

	}

	/** Aucune opération cochée, une opération débitrice, un règlement déjà rattaché : refusés. */
	public function testRefused(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(30.0);

		[, $fw] = $this->split($ePayment, new \Collection());
		$this->assertTrue($fw->has('Reconciliation::cashflow.selected'), 'aucune opération cochée');

		$eCashflowDebit = $this->createBankCashflow(Cashflow::DEBIT, -10.0, 'Prélèvement du décor');
		\proof\CashflowLib::fillCommission(new \Collection([$eCashflowDebit]));

		[, $fw] = $this->split($ePayment, $this->createCashflows([10.0])->mergeCollection(new \Collection([$eCashflowDebit['id'] => $eCashflowDebit])));
		$this->assertTrue($fw->has('Reconciliation::cashflow.reconcilable'), 'une opération débitrice');

		[, $fw] = $this->split($ePayment, $this->createCashflows([30.0]));
		$this->assertTrue($fw->ok(), 'le règlement se rapproche');

		[$cReconciliation, $fw] = $this->split($ePayment, $this->createCashflows([10.0, 20.0]));
		$this->assertTrue($fw->has('Reconciliation::payment.split'), 'le même règlement, déjà rattaché, est refusé');
		$this->assertTrue($cReconciliation->empty(), 'sans rien rapprocher');

	}

	/** Carte SumUp et carte en ligne ne se rapprochent pas d'une opération bancaire, ni seules ni à plusieurs. */
	public function testCardsRefused(): void {

		foreach([\payment\MethodLib::SUMUP_CARD => 'Carte SumUp', \payment\MethodLib::ONLINE_CARD => 'Carte en ligne'] as $fqn => $name) {

			$ePayment = new \payment\Payment([
				'source' => \payment\Payment::SALE,
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => 30.0,
				'method' => self::createMethodByFqn($this->eStructure, $fqn, $name),
				'cashflow' => new Cashflow(),
				'cash' => new \cash\Cash(),
				'wallet' => new \payment\Wallet(),
			]);

			$this->assertFalse($ePayment->acceptReconciliateSplit(), $name.' est refusée');

		}

	}

	/** Annuler un des rapprochements garde le règlement découpé, détaché de son opération. */
	public function testDeleteKeepsSplit(): void {

		$this->setReconciliationGapMax(self::GAP);

		$ePayment = $this->createSalePayment(30.0);
		$cCashflow = $this->createCashflows([10.0, 20.0]);

		[$cReconciliation, $fw] = $this->split($ePayment, $cCashflow);

		$this->assertTrue($fw->ok(), 'le geste est accepté, refus '.json_encode($fw->get()));

		ReconciliationLib::delete(ReconciliationLib::getById($cReconciliation->last()['id']));

		$cPayment = $this->getPayments($ePayment);

		$this->assertEquals([10.0, 20.0], $cPayment->getColumn('amountIncludingVat'), 'les deux règlements restent');
		$this->assertTrue($cPayment->last()['cashflow']->empty(), 'le second n\'est plus rattaché');
		$this->assertEquals(20.0, $this->getMissing($cCashflow->last()), 'son opération est de nouveau à rapprocher');

	}

	/**
	 * Les opérations proposées : créditrices, à rapprocher, dans les trente jours autour du règlement, d'un
	 * manquant au plus du règlement et de l'écart, dans l'ordre de leurs dates.
	 */
	public function testCashflowsForPayment(): void {

		$ePayment = $this->createSalePayment(30.0);

		$eCashflowEarly = $this->createBankCashflow(Cashflow::CREDIT, 10.0, 'Virement du décor tôt', date('Y-m-d', strtotime(\Clock::date().' - 10 days')));
		$eCashflowToday = $this->createBankCashflow(Cashflow::CREDIT, 10.0, 'Virement du décor du jour');
		$eCashflowGap = $this->createBankCashflow(Cashflow::CREDIT, 33.0, 'Virement du décor à l\'écart');
		$eCashflowHigh = $this->createBankCashflow(Cashflow::CREDIT, 33.01, 'Virement du décor trop haut');
		$eCashflowFar = $this->createBankCashflow(Cashflow::CREDIT, 10.0, 'Virement du décor lointain', date('Y-m-d', strtotime(\Clock::date().' - 31 days')));
		$eCashflowDebit = $this->createBankCashflow(Cashflow::DEBIT, -10.0, 'Prélèvement du décor');

		$cCashflow = ReconciliationLib::getCashflowsForPayment($ePayment, self::GAP);

		$this->assertTrue($cCashflow->offsetExists($eCashflowEarly['id']) and $cCashflow->offsetExists($eCashflowToday['id']), 'les crédits de la fenêtre sont proposés');
		$this->assertTrue($cCashflow->offsetExists($eCashflowGap['id']), 'un crédit qui dépasse le règlement de l\'écart est proposé');
		$this->assertFalse($cCashflow->offsetExists($eCashflowHigh['id']), 'un crédit qui le dépasse de plus est écarté');
		$this->assertFalse($cCashflow->offsetExists($eCashflowFar['id']), 'un crédit hors de la fenêtre est écarté');
		$this->assertFalse($cCashflow->offsetExists($eCashflowDebit['id']), 'un débit est écarté');

		$ids = $cCashflow->getIds();
		$this->assertTrue(array_search($eCashflowEarly['id'], $ids) < array_search($eCashflowToday['id'], $ids), 'dans l\'ordre des dates');

	}

}
?>
