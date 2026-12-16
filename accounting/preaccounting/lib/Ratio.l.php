<?php
namespace preaccounting;

/**
 * byVat[vatRate]: [
 * 	'vatRate' => ...,
 * 	'amountIncludingVat' => ...,
 * 	'amountExcludingVat' => ..,
 * 	'part' => 0.???,
 * 	'vat' => ...,
 * 	'splitByPayments' => []
 * ]
 *
 * splitByPayemnts[]X: .
 * 'payment' => $payment['payment'] ?? new \payment\Payment(),
 * 'amountIncludingVat' => $amountIncludingVat,
 * 'amountExcludingVat' => round($amountIncludingVat - $vat, 2),
 * 'vat' => $vat,
 */
class RatioLib {

	protected array $byVat = [];
	protected array $overpayment = [];

	public function getByVat(): array {
		return $this->byVat;
	}

	public function getOverpayment(): array {
		return $this->overpayment;
	}

	/**
	 * Le compte du pourboire à un taux : le dernier compte de produit que le règlement `$paymentId` y écrit, sinon celui
	 * qu'un autre règlement de la pièce y écrit, ce qu'un remboursement qui ne vend rien demande, et le compte des
	 * ventes à défaut. La banque (`FecLib::mergeTipLines()`) et le cahier (`cash\SuggestionLib`) le lisent ici, pour
	 * que le pourboire aille au même compte par les deux chemins.
	 */
	public function getTipAccount(float $vatRate, ?int $paymentId = NULL): string {

		$accountPayment = NULL;
		$accountOther = NULL;

		foreach($this->byVat as $ratio) {

			if(round($ratio['vatRate'], 2) !== round($vatRate, 2)) {
				continue;
			}

			foreach($ratio['splitByPayments'] as $id => $byPayment) {

				// Une part qui ne vend rien, celle d'un remboursement, n'a pas de découpage par compte
				if(($byPayment['splitByAccounts'] ?? []) === []) {
					continue;
				}

				$account = (string)last($byPayment['splitByAccounts'])['account'];

				if($id === $paymentId) {
					$accountPayment = $account;
				} else {
					$accountOther = $account;
				}

			}

		}

		return $accountPayment ?? $accountOther ?? (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS;

	}

}

?>
