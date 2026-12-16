<?php
namespace vat;

/**
 * La TVA en attente d'une comptabilité d'engagement exigible au règlement : ce que portent le 44588
 * (collectée, en attente d'encaissement) et le 44589 (déductible, en attente de paiement) à une date.
 * Elle n'entre dans aucun calcul de la déclaration, qui ne la lit qu'à sa bascule
 * (VatLib::getPendingFlipOperations()) : l'écran de contrôle la montre, rien de plus.
 */
class PendingLib {

	/**
	 * Les soldes des deux comptes d'attente à une date, à-nouveaux de l'exercice compris, chacun dans
	 * son sens normal : créditeur pour la TVA collectée, débiteur pour la TVA déductible. Un solde dans
	 * l'autre sens sort négatif.
	 *
	 * Rend un tableau vide quand il n'y a rien à montrer : porte close, ou deux soldes nuls.
	 *
	 * Les clés sont des noms et non les numéros de compte : PHP ferait d'une clé « 44588 » un entier.
	 *
	 * @return array{collected: float, deductible: float}|array{}
	 */
	public static function getBalances(\financialYear\FinancialYear $eFinancialYear, string $date): array {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return [];
		}

		// Débit moins crédit, par compte : un sous-compte ouvert sous un compte d'attente se range
		// sous lui
		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -1 * amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate('<=', $date)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_PENDING_CLASS.'%'),
			)
			->group('accountLabel')
			->getCollection();

		$balances = [
			'collected' => 0.0,
			'deductible' => 0.0,
		];

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_SELL_PENDING_CLASS)) {
				$balances['collected'] -= $eOperation['amount'];
			} else {
				$balances['deductible'] += $eOperation['amount'];
			}

		}

		$balances = array_map(fn(float $balance) => round($balance, 2), $balances);

		if(array_filter($balances) === []) {
			return [];
		}

		return $balances;

	}

}
?>
