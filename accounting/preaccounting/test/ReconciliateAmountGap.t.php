<?php
namespace preaccounting;

/**
 * L'écart de montant d'une facture proposée (`ReconciliateLib::hasAmountGap()`), que la page des
 * rapprochements pose sur chaque suggestion et que la table du bureau comme la liste du téléphone
 * signalent d'un triangle : le critère du montant rempli sans égalité au centime.
 *
 * Aucune écriture en base : les éléments sont montés en mémoire.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateAmountGap
 */
class ReconciliateAmountGapTest extends \Test {

	private function getSuggestion(float $cashflowAmount, float $invoiceAmount, int $reason): Suggestion {

		$eCashflow = new \bank\Cashflow([
			'id' => 1,
			'type' => \bank\Cashflow::CREDIT,
			'amount' => $cashflowAmount,
			'cReconciliation' => new \Collection(),
			'cOperationCashflow' => new \Collection(),
		]);

		$eSuggestion = new Suggestion([
			'id' => 1,
			'cashflow' => $eCashflow,
			'reason' => new \Set($reason),
		]);

		$eSuggestion['reconciliateAmount'] = $invoiceAmount;

		return $eSuggestion;

	}

	public function testOneCentWithAmountCriterion(): void {

		$eSuggestion = $this->getSuggestion(110.89, 110.90, Suggestion::AMOUNT | Suggestion::THIRD_PARTY);

		$this->assertTrue(ReconciliateLib::hasAmountGap($eSuggestion), 'un centime d\'écart, critère du montant rempli');

	}

	public function testEqualAmounts(): void {

		$eSuggestion = $this->getSuggestion(110.90, 110.90, Suggestion::AMOUNT | Suggestion::THIRD_PARTY);

		$this->assertFalse(ReconciliateLib::hasAmountGap($eSuggestion), 'montants égaux');

	}

	public function testGapWithoutAmountCriterion(): void {

		$eSuggestion = $this->getSuggestion(100.00, 110.90, Suggestion::THIRD_PARTY | Suggestion::REFERENCE);

		$this->assertFalse(ReconciliateLib::hasAmountGap($eSuggestion), 'écart sans le critère du montant');

	}

}
?>
