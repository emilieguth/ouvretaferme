<?php
namespace preaccounting;

/**
 * Un marché est une vente au comptant, quelle que soit la tenue (`FecLib::isSpotSale()`) : ni le marché ni
 * ses ventes de caisse ne passent par un compte de tiers. À l'engagement son produit entre avec son
 * encaissement, exactement comme en trésorerie, à l'import comme à l'export, par la banque comme par le
 * cahier, et aucun règlement de marché n'attend une pièce de tiers qui ne s'écrira jamais.
 *
 * Chaque cas se joue sous les deux tenues de la comptabilité complète, la trésorerie servant de
 * référence, et au livre des recettes, qui n'a jamais de pièce de tiers.
 *
 * Le décor emprunte les deux derniers exercices de la structure hôte, comme `CrossFinancialYear`.
 *
 * Lancement : dev/test package=preaccounting file=MarketSpot
 */
class MarketSpotTest extends FecFixtureTest {

	/**
	 * La vente de caisse d'un marché éclaté, réglée par un virement rapproché en banque : avant la règle,
	 * son règlement attendait pour toujours la pièce de tiers d'un marché que l'import à l'engagement ne
	 * sélectionne pas. Il entre le mois de son mouvement, le produit et sa TVA contre la banque.
	 */
	public function testBankSettlementCarriesTheRevenue(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setHasVat($hasVat);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => $hasVat
					? ['70700000' => -11.37, '44571000' => -0.63, '51200000' => 12.00]
					: ['70700000' => -12.00, '51200000' => 12.00],
				\financialYear\FinancialYear::CASH_RECEIPTS => $hasVat
					? ['70000000' => -11.37, '44571000' => -0.63]
					: ['70000000' => -12.00],
			};

			foreach($this->getTenues($accountingMode) as $accountingType) {

				$label = 'banque, '.$accountingMode.' '.$accountingType.' '.($hasVat ? 'assujettie' : 'non assujettie');

				$this->setTenue($this->getFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::OPEN);

				$readyBefore = $this->countReadyPayments(\Clock::date());

				$ePayment = $this->createMarketSalePaidByBank(\Clock::date(), \Clock::date());

				$this->assertEquals(NULL, $this->getScreenIgnoredReason($ePayment), $label.' : l\'écran du mois propose le règlement sans attente');
				$this->assertEquals($readyBefore + 1, $this->countReadyPayments(\Clock::date()), $label.' : la frise le compte parmi les règlements prêts à s\'importer');

				$this->import('sale', $this->getMonth(\Clock::date()));

				$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

				if($this->assertDiffer(NULL, $paymentHash, $label.' : le règlement de la vente de caisse entre') === FALSE) {
					continue;
				}

				$this->assertEquals($expected, $this->aggregateOperations($paymentHash), $label.' : le produit et sa TVA contre la banque, sans compte de tiers');

			}

		});

	}

	/**
	 * L'export écrit ce que l'import écrit : à l'engagement, le marché réglé par chèque sort par son
	 * règlement groupé et le marché réglé par virement par ses ventes de caisse, ligne pour ligne comme en
	 * trésorerie. Avant la règle, chacun sortait en pièce de tiers, le dû porté au 411.
	 */
	public function testExportWritesTheMarketAsInCashAccounting(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setHasVat($hasVat);

			$label = 'export, '.$accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$eSaleMarketCheck = $this->createMarket([20.00], \Clock::date(), $this->getMethodCheck());
			$this->setMarketItemsAccount($eSaleMarketCheck);

			$ePayment = $this->createMarketSalePaidByBank(\Clock::date(), \Clock::date());
			$eSaleMarketTransfer = \selling\SaleLib::getById(\selling\SaleLib::getById($ePayment['sale']['id'])['marketParent']['id']);

			$exports = [];

			foreach($this->getTenues($accountingMode) as $accountingType) {

				$this->setTenue($this->getFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::OPEN);

				$exports[$accountingType] = [
					'chèque' => $this->aggregateFec($this->export($eSaleMarketCheck)),
					'virement' => $this->aggregateFec($this->export($eSaleMarketTransfer)),
				];

				foreach($exports[$accountingType] as $method => $aggregate) {

					$this->assertDiffer([], $aggregate, $label.' '.$accountingType.' : le marché réglé par '.$method.' sort à l\'export');
					$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' '.$accountingType.' : le marché réglé par '.$method.' ne porte rien au 411 : '.json_encode($aggregate));

				}

			}

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(
					$exports[\financialYear\FinancialYear::CASH],
					$exports[\financialYear\FinancialYear::ACCRUAL],
					$label.' : l\'engagement exporte les deux marchés comme la trésorerie'
				);

			}

		});

	}

	/**
	 * D19 ne joue pas pour un marché. Une vente ordinaire d'un exercice clos se constate en créance à sa
	 * clôture, et son règlement de l'exercice suivant solde le 411. Un marché n'est jamais une créance :
	 * encaissé dans un exercice à l'engagement, par le cahier pour son règlement groupé ou par la banque
	 * pour une vente de caisse, il porte son produit contre la trésorerie.
	 */
	public function testPreviousYearMarketCarriesItsRevenueWhenCollected(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setHasVat($hasVat);

			$accountingType = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			};

			$label = 'exercice précédent clos, '.$accountingMode.' '.$accountingType.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setTenue($this->getFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::OPEN);
			$this->setTenue($this->getPreviousFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::CLOSE);

			// Le cahier, par le règlement groupé : il s'écrit par `generateMarketLines()`, qui n'a jamais connu de tiers, le cas tient l'acquis
			$eSaleMarket = $this->createMarket([20.00], $this->getPreviousDate(), $this->getMethod());
			$this->setMarketItemsAccount($eSaleMarket);

			$eCash = $this->createCashSelling($eSaleMarket, $this->getMarketPaymentGroup($eSaleMarket), 20.00, $hasVat ? 5.5 : 0.0);

			$this->importCash();

			$cashHash = \cash\CashLib::getById($eCash['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $cashHash, $label.' : la ligne de caisse du marché entre') !== FALSE) {

				$aggregate = $this->aggregateOperations($cashHash);

				$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : la caisse ne solde aucun 411 : '.json_encode($aggregate));
				$this->assertEquals($hasVat ? -18.96 : -20.00, $this->sumFromClass($aggregate, '70'), $label.' : la caisse porte le produit du marché : '.json_encode($aggregate));
				$this->assertMatchesJournal($this->getCashForFec($eCash['id']), $this->generateCash($this->getCashForFec($eCash['id'])));

			}

			// Le cahier, par une vente de caisse d'un marché éclaté : la seule ligne de marché que le cahier écrit comme une vente
			$eSaleMarketSplit = $this->createMarket([12.00, 8.00], $this->getPreviousDate(), $this->getMethod());
			$this->setMarketItemsAccount($eSaleMarketSplit);

			$ePaymentSale = \payment\PaymentLib::getById($this->getMarketSalePayments($eSaleMarketSplit)[0]);

			$eCashSale = $this->createCashSelling(\selling\SaleLib::getById($ePaymentSale['sale']['id']), $ePaymentSale, 12.00, $hasVat ? 5.5 : 0.0);

			$this->importCash();

			$cashSaleHash = \cash\CashLib::getById($eCashSale['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $cashSaleHash, $label.' : la ligne de caisse de la vente de caisse entre') !== FALSE) {

				$aggregate = $this->aggregateOperations($cashSaleHash);

				$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : la caisse ne solde aucun 411 pour la vente de caisse : '.json_encode($aggregate));
				$this->assertEquals($hasVat ? -11.37 : -12.00, $this->sumFromClass($aggregate, '70'), $label.' : la caisse porte le produit de la vente de caisse : '.json_encode($aggregate));
				$this->assertMatchesJournal($this->getCashForFec($eCashSale['id']), $this->generateCash($this->getCashForFec($eCashSale['id'])));

			}

			// La banque, par une vente de caisse
			$ePayment = $this->createMarketSalePaidByBank($this->getPreviousDate(), \Clock::date());

			$this->assertEquals(NULL, $this->getScreenIgnoredReason($ePayment), $label.' : l\'écran du mois propose le règlement de la vente de caisse');

			$this->import('sale', $this->getMonth(\Clock::date()));

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $paymentHash, $label.' : le règlement de la vente de caisse entre') !== FALSE) {

				$aggregate = $this->aggregateOperations($paymentHash);

				$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : la banque ne solde aucun 411 : '.json_encode($aggregate));
				$this->assertEquals($hasVat ? -11.37 : -12.00, $this->sumFromClass($aggregate, '70'), $label.' : la banque porte le produit de la vente de caisse : '.json_encode($aggregate));

			}

		});

	}

	/**
	 * Les portes de l'engagement, une à une, sur un marché que tout le reste désignerait : daté d'un
	 * exercice à l'engagement ouvert, sans règlement passé sans lui, ou porteur d'une empreinte qui n'est
	 * celle d'aucun règlement. La vente ordinaire du même état est le témoin : elle passe chaque porte.
	 */
	public function testAccrualGatesRefuseAMarket(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setTenue($this->getFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);
		// Un exercice à l'engagement clos a constaté tout ce qu'il ne recevra plus : la constatation tient à
		// sa tenue, sans trace à semer (FecLib::isAccruedAtClosing())
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CLOSE);

		$eFinancialYear = $this->getFinancialYear();

		foreach([\selling\Sale::SALE => TRUE, \selling\Sale::MARKET => FALSE, \selling\Sale::SALE_MARKET => FALSE] as $profile => $expected) {

			$eSale = new \selling\Sale(['profile' => $profile, 'deliveredAt' => \Clock::date(), 'accountingHash' => NULL, 'cPayment' => new \Collection()]);
			$eSaleImported = new \selling\Sale(['profile' => $profile, 'deliveredAt' => \Clock::date(), 'accountingHash' => 'empreinte-du-decor', 'cPayment' => new \Collection()]);
			$eSalePrevious = new \selling\Sale(['profile' => $profile, 'deliveredAt' => $this->getPreviousDate(), 'accountingHash' => NULL, 'cPayment' => new \Collection()]);

			$this->assertEquals($expected, FecLib::acceptAccrualDocument($eSale), $profile.' : sort en pièce de tiers à l\'export');
			$this->assertEquals($expected, FecLib::acceptAccrualImport($eSale), $profile.' : fait attendre ses règlements jusqu\'à sa pièce de tiers');
			$this->assertEquals($expected, FecLib::isAccrualImported($eSaleImported), $profile.' : tenu pour entré à l\'engagement sur une empreinte que ne partage aucun règlement');
			$this->assertEquals($expected, FecLib::isAccruedAtClosing($eSalePrevious), $profile.' : constaté à la clôture de son exercice');
			$this->assertEquals($expected, FecLib::acceptSettlement($eSalePrevious, $eFinancialYear), $profile.' : son règlement solde un compte de tiers');

		}

	}

	/** @return array<string> Les tenues qu'un mode autorise : le livre des recettes n'a que la trésorerie. */
	private function getTenues(string $accountingMode): array {

		return match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
			\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
		};

	}

	/**
	 * Un marché clos de deux ventes de caisse réglées par virement, dont la première est rapprochée d'un
	 * mouvement bancaire, ce qui éclate le marché (`PaymentMarketLib::getSplit()`) : son règlement, relu.
	 * Le rapprochement passe par `build()` puis `create()`, comme le produit.
	 */
	private function createMarketSalePaidByBank(string $deliveredAt, string $paidAt): \payment\Payment {

		$eSaleMarket = $this->createMarket([12.00, 8.00], $deliveredAt, $this->getMethodTransfer());
		$this->setMarketItemsAccount($eSaleMarket);

		$ids = \selling\SaleLib::getByParent($eSaleMarket, FALSE)->getIds();
		sort($ids);

		$ePayment = \payment\Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereSale($ids[0])
			->whereMethod($this->getMethodTransfer())
			->get();

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Virement du marché du décor', $paidAt);

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::SALE, 'payment' => $ePayment]);
		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethodTransfer()['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);
		\bank\ReconciliationLib::create($eReconciliation);

		return \payment\PaymentLib::getById($ePayment['id']);

	}

	/**
	 * L'export des ventes du jour avec les filtres de l'écran, réduit aux lignes d'un marché et de ses
	 * ventes de caisse : la structure hôte peut porter d'autres ventes du jour.
	 */
	private function export(\selling\Sale $eSaleMarket): array {

		$ids = array_merge([$eSaleMarket['id']], \selling\SaleLib::getByParent($eSaleMarket, FALSE)->getIds());

		$search = clone $this->getSearch();
		$search->set('from', \Clock::date());
		$search->set('to', \Clock::date());

		[$fec, ] = new FecSaleLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $search,
		)->generate();

		return array_values(array_filter($fec, fn($line) => in_array($line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID], $ids, TRUE)));

	}

	/** Les règlements de ventes du mois d'une date que la frise de l'import annonce prêts. */
	private function countReadyPayments(string $date): int {

		$month = substr($date, 0, 7);

		$cPaymentSale = ResumeLib::countNotImportedPayments($this->getStructureAccounting(), [$month], 'sale', \invoicing\Invoicing::OUT, accrual: $this->getFinancialYear()->isAccrualEnabled());

		return $cPaymentSale->offsetExists($month) ? $cPaymentSale[$month]['count'] : 0;

	}

	/** Le motif d'attente que l'écran du mois du règlement pose sur lui. */
	private function getScreenIgnoredReason(\payment\Payment $ePayment): ?string {

		$this->setAdminOnline();

		$from = $this->getMonth($ePayment['paidAt']);

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'sale', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::OUT);

		ImportLib::applyIgnoredReasons($cPayment);

		return $cPayment->find(fn($ePaymentScreen) => $ePaymentScreen->is($ePayment), limit: 1, default: new \payment\Payment(['ignoredReason' => 'absent de l\'écran']))['ignoredReason'];

	}

	/** L'exercice qui s'achève la veille de celui du jour. */
	private function getPreviousFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getFinancialYearForDate($this->getPreviousDate(), \financialYear\FinancialYearLib::getAll());

	}

	/** Le 15 du dernier mois de l'exercice précédent. */
	private function getPreviousDate(): string {

		return date('Y-m-15', strtotime($this->getFinancialYear()['startDate'].' - 1 DAY'));

	}

	private function requirePreviousFinancialYear(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->assertTrue($this->getPreviousFinancialYear()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice qui précède celui du jour');

	}

	/**
	 * La tenue et le statut d'un exercice, écrits en base. Un tableau et non l'élément, comme
	 * `setAccountingMode()` ; le cache de `FinancialYearLib` ne participe pas au rollback.
	 */
	private function setTenue(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, string $accountingType, string $status): void {

		// Sans build() : les valeurs sont des constantes du module, et le décor veut un exercice clos sans dérouler la clôture
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'status' => $status]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getMonth(string $date): string {

		return substr($date, 0, 7).'-01';

	}

	private function import(string $type, string $from): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister());

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor pose un booléen déjà typé, il n'y a ni saisie ni borne à valider
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
