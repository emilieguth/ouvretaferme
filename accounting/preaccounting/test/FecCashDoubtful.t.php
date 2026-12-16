<?php
namespace preaccounting;

/**
 * Les fonds qu'un litige Stripe retient puis rend s'écrivent au 416, clients douteux ou litigieux, contre la caisse :
 * débit du 416 quand Stripe retient, crédit quand il rend (chantier stripe, lot A, bout 2).
 *
 * Le cahier porte ces lignes en opération libre (`Cash::OTHER`) au compte 416, sans TVA. Ce test fixe qu'elles
 * trouvent ce compte au plan de la structure et s'équilibrent dans les deux régimes : en comptabilité d'engagement
 * contre le compte du cahier, au livre des recettes contre la classe de caisse. Ce que l'import en écrit est éprouvé
 * par `cash/test/StripeLedger.t.php`.
 *
 * L'assujettissement à la TVA n'entre pas dans le parcours : les fonds retenus ne portent pas de taxe, et la ligne
 * est écrite sans.
 *
 * Lancement : dev/test package=preaccounting file=FecCashDoubtful
 */
class FecCashDoubtfulTest extends FecFixtureTest {

	public function testDisputeAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$doubtful = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS);

		foreach([\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			$this->setRegime($accountingMode);

			// Le cahier écrit son compte dans les deux tenues
			$register = \account\AccountLabelLib::pad($this->getRegister()['accountNumber']);

			foreach([\cash\Cash::DEBIT => 'fonds retenus', \cash\Cash::CREDIT => 'fonds rendus'] as $type => $label) {

				$label = $accountingMode.' / '.$label;

				$eCash = $this->createCash(\cash\Cash::OTHER, $type, 30.0, [
					'accountNumber' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS,
					'amountExcludingVat' => 30.0,
					'vat' => 0.0,
					'vatRate' => 0.0,
				]);

				$fec = $this->generateCash($eCash);

				$sign = ($type === \cash\Cash::DEBIT) ? 1 : -1;

				$this->assertEquals(['debit' => 30.0, 'credit' => 30.0], $this->totals($fec), $label.' : l\'écriture est équilibrée');
				$this->assertEquals(0.0, $this->vatTotal($fec), $label.' : sans TVA');
				$this->assertEquals([$doubtful => $sign * 30.0, $register => -1 * $sign * 30.0], $this->aggregateFec($fec), $label.' : au 416 contre la caisse');

			}

		}

	}

}
?>
