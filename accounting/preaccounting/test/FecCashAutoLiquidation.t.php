<?php
namespace preaccounting;

/**
 * Un achat payé en espèces dans un autre pays de l'Union, facturé sans TVA et coché « TVA autoliquidée » au
 * cahier, s'écrit comme l'opération bancaire autoliquidée (`BankLib::getEntries()`) : la charge au débit pour
 * le montant payé, la TVA déductible (445662) au débit et la TVA due (4452) au crédit pour le même montant,
 * la caisse au crédit pour le montant payé. La charge et ses deux lignes de TVA portent la règle
 * `VAT_AUTO_LIQUIDATION`, que la déclaration lit (`RawLib::intracomAcquisitionByNature()`), et le contrôle du
 * régime simplifié la voit comme celle d'une opération bancaire (`VatLib::hasIntracomGoodsIncompatibility()`).
 *
 * Les montants attendus sont ceux de l'exemple de l'avis de droit du lot (100 € payés hors taxes, taux de
 * 20 %, article 283 du CGI, 2 bis, pour la TVA due) : 100,00 au débit de la charge, 20,00 au débit du 445662,
 * 20,00 au crédit du 4452, 100,00 au crédit de la caisse. Au livre des recettes, la forme est la même.
 *
 * Une structure en franchise ne déduit pas cette TVA (article 293 E du CGI, I) : la ligne ne peut pas être
 * autoliquidée, ce que `cash/test/CashAutoLiquidation` éprouve au build. Ici, la boucle des quatre régimes
 * vérifie aussi qu'un achat non coché s'écrit comme avant, avec sa TVA déductible au 44566 ou sans TVA.
 *
 * Lancement : dev/test package=preaccounting file=FecCashAutoLiquidation
 */
class FecCashAutoLiquidationTest extends FecFixtureTest {

	public function testAutoLiquidationAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$charge = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);
		$deductible = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS);
		$due = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS);

		// Le rollback annule l'écriture en base, pas la configuration que la structure connectée garde en mémoire
		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {
			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($charge, $deductible, $due) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				$this->assertEquals($hasVat, \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), \Clock::date()), $label.' : le décor pose l\'assujettissement à la date de la ligne');

				$register = \account\AccountLabelLib::pad($this->getRegister()['accountNumber']);

				// L'achat non coché garde son écriture : TVA déductible au 44566 si la structure est redevable, aucune sinon
				$eCashUsual = $this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 120.00, $hasVat ? 20.0 : 0.0, self::ACCOUNT_PURCHASE);

				$this->assertFalse($eCashUsual['vatAutoLiquidation'], $label.' : un achat saisi sans la case n\'est pas autoliquidé');

				$expectedUsual = $hasVat
					? [$charge => 100.00, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00, $register => -120.00]
					: [$charge => 120.00, $register => -120.00];

				$this->assertEquals($expectedUsual, $this->aggregateFec($this->generateCash($eCashUsual)), $label.' : l\'achat non coché s\'écrit comme avant');

				if($hasVat === FALSE) {
					$this->assertFalse($eCashUsual->acceptVatAutoLiquidation(), $label.' : une structure en franchise ne peut pas autoliquider');
					return;
				}

				$this->assertTrue($eCashUsual->acceptVatAutoLiquidation(), $label.' : une structure redevable peut autoliquider son achat');

				// Sans build(), comme tout le décor du fichier : la saisie de la case s'éprouve dans cash/test (CashAutoLiquidation)
				$eCash = $this->createCash(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 100.00, [
					'amountExcludingVat' => 100.00,
					'vat' => 20.00,
					'vatRate' => 20.0,
					'hasVat' => TRUE,
					'vatAutoLiquidation' => TRUE,
					'accountNumber' => self::ACCOUNT_PURCHASE,
				]);

				$fec = $this->generateCash($eCash);

				$this->assertEquals(['debit' => 120.00, 'credit' => 120.00], $this->totals($fec), $label.' : l\'écriture est équilibrée, la TVA due compensant la TVA déduite');
				$this->assertEquals([$charge => 100.00, $deductible => 20.00, $due => -20.00, $register => -100.00], $this->aggregateFec($fec), $label.' : charge et 445662 au débit, 4452 et caisse au crédit');

				// Les quatre régimes se parcourent dans la même transaction : la base se mesure avant l'import de ce régime
				$search = new \Search(['minDate' => \Clock::date(), 'maxDate' => \Clock::date(), 'financialYear' => new \financialYear\FinancialYear()]);
				$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());
				$baseBefore = \vat\VatLib::getIntracomGoodsBase(\structure\Structure::getConnected(), $eFinancialYear, $search, 2);

				$this->importCash();

				$eCashImported = $this->getCashForFec($eCash['id']);

				$this->assertTrue($eCashImported['accountingHash'] !== NULL, $label.' : l\'import écrit la ligne autoliquidée');

				if($eCashImported['accountingHash'] === NULL) {
					return;
				}

				$cOperation = \journal\Operation::model()
					->select(['id', 'accountLabel', 'type', 'amount', 'vatRule', 'vatRate', 'vatAccountNumber', 'operation'])
					->whereHash($eCashImported['accountingHash'])
					->sort(['id' => SORT_ASC])
					->getCollection();

				$eOperationCharge = $cOperation->first();
				$eOperationRegister = $cOperation->last();

				$written = [];
				$linked = [];

				foreach($cOperation as $eOperation) {

					$written[] = [$eOperation['accountLabel'], $eOperation['type'], (float)$eOperation['amount'], $eOperation['vatRule']];

					if($eOperation['operation']->notEmpty()) {
						$linked[$eOperation['accountLabel']] = $eOperation['operation']->is($eOperationCharge);
					}

				}

				$this->assertEquals([
					[$charge, \journal\Operation::DEBIT, 100.00, \journal\Operation::VAT_AUTO_LIQUIDATION],
					[$deductible, \journal\Operation::DEBIT, 20.00, \journal\Operation::VAT_AUTO_LIQUIDATION],
					[$due, \journal\Operation::CREDIT, 20.00, \journal\Operation::VAT_AUTO_LIQUIDATION],
					[$register, \journal\Operation::CREDIT, 100.00, $eOperationRegister['vatRule']],
				], $written, $label.' : les écritures importées et leur règle de TVA');

				$this->assertEquals(20.0, (float)$eOperationCharge['vatRate'], $label.' : la charge porte le taux, que la déclaration ventile');
				$this->assertEquals(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, $eOperationCharge['vatAccountNumber'], $label.' : la charge garde le 445662 comme compte de TVA, comme une écriture bancaire');

				// Chaque ligne de TVA est rattachée à la charge, dont elle partage la règle (\vat\DevObserverLib::checkVatRules())
				$this->assertEquals([$deductible => TRUE, $due => TRUE], $linked, $label.' : le 445662 et le 4452 sont rattachés à la charge');

				$this->assertEquals(100.0, round(\vat\VatLib::getIntracomGoodsBase(\structure\Structure::getConnected(), $eFinancialYear, $search, 2) - $baseBefore, 2), $label.' : la déclaration lit la base de l\'acquisition intracommunautaire de biens');
				$this->assertTrue(\vat\VatLib::hasIntracomGoodsIncompatibility(\structure\Structure::getConnected(), $eFinancialYear, \vat\Declaration::CA12, $search), $label.' : le 3517-S la signale comme une opération bancaire autoliquidée');

			});
		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
