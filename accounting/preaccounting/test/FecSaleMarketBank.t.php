<?php
namespace preaccounting;

/**
 * Un marché réglé par virement sort une seule fois à l'export des ventes, par ses ventes de caisse.
 *
 * Un marché clos porte deux fois le même argent : un règlement groupé par mode, et le règlement de
 * chacune de ses ventes de caisse. `PaymentMarketLib::getSplit()` décide lequel des deux l'export
 * porte : le groupé tant que rien n'est pris, les ventes de caisse une à une dès qu'une d'elles l'est
 * au cahier de caisse ou en banque, et d'office sur un mode de `MethodLib::BANK`, dont le groupé
 * n'est pas traité. `FecSaleLib` saute alors le groupé (`paymentsExcluded`) et exporte les ventes de
 * caisse que `remaining` porte, la rapprochée comprise : `remaining` ne lit que le cahier
 * (`m1.cash IS NULL`), et c'est voulu, un règlement rapproché en banque n'a pas de ligne de caisse
 * qui l'exporterait à sa place.
 *
 * Le cas au cahier est tenu par `cash/test/SumupMarket`. Celui-ci tient le mode bancaire, que le
 * cahier ne connaît pas : `MethodLib::getForCash()` en écarte les modes de `MethodLib::BANK`, et le
 * décor paie par virement.
 *
 * Lancement : dev/test package=preaccounting file=FecSaleMarketBank
 */
class FecSaleMarketBankTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	const FIRST = 12.00;
	const SECOND = 8.00;

	/** Le mode du décor est le virement : seul le rapprochement bancaire éclate un marché de ce mode. */
	protected function getMethod(): \payment\Method {

		return $this->getMethodTransfer();

	}

	/** Un marché clos de deux ventes de caisse réglées par virement, dont les articles portent un compte. */
	private function createMarketOfTwo(): \selling\Sale {

		$eSaleMarket = $this->createMarket([self::FIRST, self::SECOND], \Clock::date());

		$this->setMarketItemsAccount($eSaleMarket);

		return $eSaleMarket;

	}

	/** Le marché et ses ventes de caisse, par identifiant, dans l'ordre de leur création. */
	private function getFamily(\selling\Sale $eSaleMarket): array {

		$ids = \selling\SaleLib::getByParent($eSaleMarket, FALSE)->getIds();
		sort($ids);

		return ['market' => $eSaleMarket['id'], 'sales' => $ids];

	}

	/**
	 * L'export des ventes du jour, avec les filtres de l'écran, réduit aux lignes du marché du décor et
	 * de ses ventes de caisse : la structure hôte peut porter d'autres ventes du jour.
	 */
	private function export(\selling\Sale $eSaleMarket): array {

		$family = $this->getFamily($eSaleMarket);
		$ids = array_merge([$family['market']], $family['sales']);

		$search = $this->getSearch();
		$search->set('from', \Clock::date());
		$search->set('to', \Clock::date());

		[$fec, ] = new FecSaleLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $search,
		)->generate();

		return array_values(array_filter($fec, fn($line) => in_array($line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID], $ids, TRUE)));

	}

	/** Les ventes que les lignes exportées portent, sans doublon, triées. */
	private function getExportedSales(array $fec): array {

		$ids = array_values(array_unique(array_column($fec, FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID)));
		sort($ids);

		return $ids;

	}

	/** Les lignes d'une seule vente. */
	private function getLinesOf(array $fec, int $saleId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $saleId));

	}

	/** La classe de compte des lignes débitées d'une vente : sa contrepartie. */
	private function getCounterpartClasses(array $lines): array {

		$classes = [];

		foreach($lines as $line) {

			if($line[FecLib::FEC_COLUMN_DEBIT] > 0) {
				$classes[] = substr((string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], 0, 3);
			}

		}

		return array_values(array_unique($classes));

	}

	/**
	 * Le rapprochement par le chemin du produit, `build()` puis `create()` sur le même élément : c'est
	 * `build()` qui traverse l'étape `reconcilable`, celle qui refuse de rapprocher les deux côtés d'un
	 * même marché.
	 */
	private function reconciliate(int $paymentId): void {

		$ePayment = \payment\PaymentLib::getById($paymentId);

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Virement du marché du décor');

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		if($this->assertTrue($fw->ok(), 'le rapprochement du décor passe build()') === FALSE) {
			return;
		}

		\bank\ReconciliationLib::create($eReconciliation);

	}

	/**
	 * La règle : un marché neuf réglé par virement sort par ses ventes de caisse, une pièce chacune,
	 * et son groupé ne sort pas.
	 */
	public function testBankMarketExportsByItsSalesFromTheStart(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		$family = $this->getFamily($eSaleMarket);

		$fec = $this->export($eSaleMarket);

		$this->assertEquals($family['sales'], $this->getExportedSales($fec), 'le marché sort par ses ventes de caisse, sans son groupé');
		$this->assertEquals(['debit' => self::FIRST + self::SECOND, 'credit' => self::FIRST + self::SECOND], $this->totals($fec), 'et pour tout son argent');

	}

	/** Une vente de caisse rapprochée en banque change sa contrepartie, et rien d'autre : le marché ne sort toujours qu'une fois. */
	public function testMarketSplitByBankExportsOnce(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		$family = $this->getFamily($eSaleMarket);

		[$reconciled, $other] = $family['sales'];
		[$paymentReconciled, ] = $this->getMarketSalePayments($eSaleMarket);

		$before = $this->totals($this->export($eSaleMarket));

		$this->reconciliate($paymentReconciled);

		$split = \payment\PaymentMarketLib::getSplit($this->eStructure, \Clock::date(), \Clock::date());

		$this->assertTrue(in_array($this->getMarketPaymentGroup($eSaleMarket)['id'], $split['groups'], TRUE), 'le groupé reste éclaté');
		$this->assertEquals($this->getMarketSalePayments($eSaleMarket), array_values(array_intersect($this->getMarketSalePayments($eSaleMarket), $split['remaining'])), 'et les deux ventes de caisse restent à exporter, la rapprochée comprise');

		$fec = $this->export($eSaleMarket);

		$this->assertEquals($family['sales'], $this->getExportedSales($fec), 'chaque vente de caisse sort, le groupé plus');
		$this->assertEquals($before, $this->totals($fec), 'le même argent, une seule fois');

		$this->assertEquals(['debit' => self::FIRST, 'credit' => self::FIRST], $this->totals($this->getLinesOf($fec, $reconciled)), 'la vente rapprochée sort pour son montant');
		$this->assertEquals(['debit' => self::SECOND, 'credit' => self::SECOND], $this->totals($this->getLinesOf($fec, $other)), 'l\'autre pour le sien');

		$this->assertEquals([\account\AccountSetting::BANK_ACCOUNT_CLASS], $this->getCounterpartClasses($this->getLinesOf($fec, $reconciled)), 'la vente rapprochée a la banque pour contrepartie');
		$this->assertEquals([(string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS], $this->getCounterpartClasses($this->getLinesOf($fec, $other)), 'l\'autre le compte d\'attente, comme un règlement encore sans trace');

	}

	/**
	 * Sur l'écran d'import, une vente de caisse rapprochée porte le nom du client de son marché, et non
	 * « Anonyme » : elle n'a pas de client à elle (relevé le 2026-10-02 sur trois ventes d'une
	 * structure, rapprochées d'une même remise carte). Réglée en entier, elle n'est pas partielle.
	 */
	public function testReconciledMarketSaleIsNamedByItsMarket(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		[$paymentReconciled, ] = $this->getMarketSalePayments($eSaleMarket);

		$this->reconciliate($paymentReconciled);

		$from = substr(\Clock::date(), 0, 7).'-01';

		$ePayment = ResumeLib::getPayments($this->getStructureAccounting(), 'sale', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e['id'] === $paymentReconciled, limit: 1, clone: FALSE, default: new \payment\Payment());

		if($this->assertTrue($ePayment->notEmpty(), 'la vente de caisse rapprochée est sur l\'écran du mois') === FALSE) {
			return;
		}

		$this->assertTrue($ePayment['sale']['customer']->empty(), 'la vente de caisse n\'a pas de client à elle');

		$eCustomerMarket = \selling\CustomerLib::getById($eSaleMarket['customer']['id']);

		$this->assertEquals($eCustomerMarket->getName(), $ePayment->getElement()->getAccountingCustomer()->getName(), 'elle porte le nom du client du marché');

		[, , , $customer] = new SaleUi()->computeReferenceAmountDateCustomer($ePayment, \bank\BankSetting::DEFAULT_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC, FALSE, TRUE);

		$this->assertTrue($customer !== '', 'la colonne du client se rend');
		$this->assertFalse($ePayment['partial'], 'réglée en entier, elle n\'est pas partielle');

	}

	/**
	 * Un marché rapproché par ses ventes de caisse le montre sur son règlement groupé, qui ne porte
	 * lui-même rien : ce qui reste à rapprocher à ses ventes de caisse (relevé
	 * le 2026-10-02, marché n°911 d'une structure sans picto alors que trois de ses quatre
	 * ventes par carte étaient rapprochées).
	 */
	public function testMarketShowsItsReconciledSales(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		[$paymentReconciled, ] = $this->getMarketSalePayments($eSaleMarket);

		$loadMarket = fn() => \selling\SaleLib::getById($eSaleMarket['id']);
		$getGroup = fn(\selling\Sale $eSale) => $eSale['cPayment']->find(fn($ePayment) => $ePayment['id'] === $this->getMarketPaymentGroup($eSaleMarket)['id'], limit: 1, clone: FALSE, default: new \payment\Payment());

		$eSale = $loadMarket();
		$ePaymentGroup = $getGroup($eSale);

		$this->assertEquals(NULL, $ePaymentGroup['marketSalesHandled'], 'avant tout rapprochement, aucune vente de caisse n\'est traitée');
		$this->assertFalse(str_contains(\payment\PaymentTransactionUi::getSinglePaymentMethodName($ePaymentGroup, $eSale['cPayment'], $eSale), \util\TextUi::money(self::SECOND)), 'et le marché ne dit rien');

		$this->reconciliate($paymentReconciled);

		$eSale = $loadMarket();
		$ePaymentGroup = $getGroup($eSale);

		$this->assertEquals(self::FIRST, $ePaymentGroup['marketSalesBank'], 'la vente de caisse rapprochée compte en banque');
		$this->assertEquals(self::SECOND, $ePaymentGroup['marketSalesLeft'], 'l\'autre reste à rapprocher');

		$payment = \payment\PaymentTransactionUi::getSinglePaymentMethodName($ePaymentGroup, $eSale['cPayment'], $eSale);

		$this->assertTrue(str_contains($payment, \util\TextUi::money(self::SECOND)), 'le groupé dit ce qui reste à rapprocher à ses ventes de caisse : '.$payment);

	}

	/**
	 * Les règlements sans trace suivent le même partage : le groupé n'y entre jamais, les ventes de
	 * caisse y entrent tant qu'elles ne sont pas rapprochées. Sans quoi le même argent serait réclamé
	 * deux fois à l'écran.
	 */
	public function testPendingPaymentsFollowTheSplit(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$groupId = $this->getMarketPaymentGroup($eSaleMarket)['id'];
		[$paymentReconciled, $paymentOther] = $this->getMarketSalePayments($eSaleMarket);

		$pending = fn() => ResumeLib::getPendingPayments($this->eStructure, \Clock::date(), \Clock::date())->getIds();

		$this->assertTrue(in_array($groupId, $pending(), TRUE) === FALSE, 'avant : le groupé n\'est pas un règlement sans trace');
		$this->assertEquals([$paymentReconciled, $paymentOther], array_values(array_intersect([$paymentReconciled, $paymentOther], $pending())), 'avant : ses deux ventes de caisse en sont');

		$this->reconciliate($paymentReconciled);

		$this->assertTrue(in_array($groupId, $pending(), TRUE) === FALSE, 'après : le groupé n\'en est toujours pas un');
		$this->assertTrue(in_array($paymentReconciled, $pending(), TRUE) === FALSE, 'après : la vente de caisse rapprochée n\'en est pas un non plus');
		$this->assertTrue(in_array($paymentOther, $pending(), TRUE), 'après : celle qui reste en est un');

	}

}
?>
