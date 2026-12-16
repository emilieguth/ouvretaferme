<?php
namespace preaccounting;

class RatioWalletLib extends RatioLib {

	public function __construct(\payment\Wallet $eWallet, string $accountNumber) {

		if($eWallet['cashflow']->notEmpty()) {
			$eWallet['method'] = $eWallet['cashflow']['suggestedMethod'];
		} else {
			$eWallet['method'] = new \payment\Method();
		}

		$this->byVat[0] = [
			'vatRate' => 0.0,
			'amountIncludingVat' => $eWallet['amount'],
			'amountExcludingVat' => $eWallet['amount'],
			'part' => 1,
			'vat' => 0.0,
			'splitByPayments' => [
				$eWallet['id'] => [
					'payment' => new \payment\Payment(),
					'wallet' => $eWallet,
					'amountIncludingVat' => $eWallet['amount'],
					'amountExcludingVat' => $eWallet['amount'],
					'vat' => 0.0,
					'splitByAccounts' => [
						$accountNumber => [
							'account' => $accountNumber,
							'description' => NULL,
							'amountExcludingVat' => $eWallet['amount'],
							'vat' => 0.0
						]
					]
				]
			]
		];

	}

}

?>
