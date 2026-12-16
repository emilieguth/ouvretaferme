<?php
namespace bank;

/**
 * L'import des ventes écrit le règlement découpé par `ReconciliationLib::createForPayment()` comme tout
 * règlement rapproché, un par un : dans les quatre régimes, la vente de caisse de 30 € réglée par trois
 * virements de 10 € s'importe en trois pièces de 10 €, et le groupé de son marché n'entre pas.
 *
 * Le décor est celui de l'export (`FecFixtureTest`), qui pose le régime de l'exercice du jour et un
 * compte bancaire portant les opérations.
 *
 * Lancement : dev/test package=bank file=ReconciliationPaymentSplitRegime
 */
class ReconciliationPaymentSplitRegimeTest extends \preaccounting\FecFixtureTest {

	/** Le mode du décor est le virement : seul le rapprochement bancaire éclate un marché de ce mode. */
	protected function getMethod(): \payment\Method {

		return $this->getMethodTransfer();

	}

	private ?bool $hasVatBefore = NULL;

	/**
	 * Le rollback rend l'assujettissement en base, pas celui que la structure connectée mémoïse : la
	 * valeur lue avant le premier régime y est remise, sans quoi les fichiers suivants la liraient.
	 */
	public function tearDown(): void {

		if($this->hasVatBefore !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatBefore;
			$this->hasVatBefore = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Sans `build()`, qui demanderait le reste des réglages de TVA : seul compte ici l'assujettissement, que
	 * le cas fait varier et que `tearDown()` rend avec la transaction.
	 */
	private function setHasVat(bool $hasVat): void {

		$this->hasVatBefore ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	public function testImport(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setReconciliationGapMax(3.0);

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$eSaleMarket = $this->createMarket([30.0], \Clock::date());
			$this->setMarketItemsAccount($eSaleMarket);

			$ePayment = ReconciliationLib::getPendingPayment($this->getMarketSalePayments($eSaleMarket)[0]);

			$cCashflow = new \Collection();

			foreach([1, 2, 3] as $position) {
				$eCashflow = $this->createCashflowOnBankAccount(Cashflow::CREDIT, 10.0, 'Virement du décor '.$position);
				$cCashflow[$eCashflow['id']] = $eCashflow;
			}

			\proof\CashflowLib::fillCommission($cCashflow);

			$fw = new \FailWatch();

			ReconciliationLib::createForPayment($ePayment, $cCashflow);

			$this->assertTrue($fw->ok(), $label.' : le geste est accepté, refus '.json_encode($fw->get()));

			$this->setAdminOnline();

			\preaccounting\ImportLib::do($this->getStructureAccounting(), 'sale', substr(\Clock::date(), 0, 7).'-01', new \cash\Register());

			$cPayment = \payment\Payment::model()
				->select(\payment\Payment::getSelection())
				->whereSale($ePayment['sale'])
				->sort(['id' => SORT_ASC])
				->getCollection();

			$this->assertEquals(3, $cPayment->count(), $label.' : trois règlements');

			// En comptabilité complète la pièce débite la banque du règlement, au livre des recettes elle
			// n'écrit que la recette
			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => ['bank' => 10.0, 'balance' => 0.0],
				\financialYear\FinancialYear::CASH_RECEIPTS => ['bank' => 0.0, 'balance' => -10.0],
			};

			foreach($cPayment as $ePaymentSplit) {

				if($this->assertTrue($ePaymentSplit['accountingHash'] !== NULL, $label.' : le règlement '.$ePaymentSplit['id'].' est importé') === FALSE) {
					continue;
				}

				$aggregated = $this->aggregateOperations($ePaymentSplit['accountingHash']);

				$this->assertEquals($expected['bank'], $this->sumFromClass($aggregated, '512'), $label.' : la banque de la pièce');
				$this->assertEquals(-10.0, round(array_sum(array_filter($aggregated, fn($amount, $account) => \account\AccountLabelLib::isFromClass((string)$account, '512') === FALSE, ARRAY_FILTER_USE_BOTH)), 2), $label.' : la pièce reçoit 10 €');
				$this->assertEquals($expected['balance'], round(array_sum($aggregated), 2), $label.' : le solde de la pièce');

			}

			$this->assertTrue($this->getMarketPaymentGroup($eSaleMarket)['accountingHash'] === NULL, $label.' : le groupé du marché n\'est pas importé');

		});

	}

}
?>
