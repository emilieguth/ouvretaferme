<?php
namespace preaccounting;

class RatioPaymentLib extends RatioLib {

	public function __construct(\payment\Payment $ePayment, ?string $accountNumber) {

		$this->byVat[0] = [
			'vatRate' => 0.0,
			'amountIncludingVat' => $ePayment['amountIncludingVat'],
			'amountExcludingVat' => $ePayment['amountIncludingVat'],
			'part' => 1,
			'vat' => 0.0,
			'splitByPayments' => [
				$ePayment['id'] => [
					'payment' => $ePayment,
					'amountIncludingVat' => $ePayment['amountIncludingVat'],
					'amountExcludingVat' => $ePayment['amountIncludingVat'],
					'vat' => 0.0,
					'splitByAccounts' => [
						$accountNumber => [
							'account' => $accountNumber,
							'description' => NULL,
							'amountExcludingVat' => $ePayment['amountIncludingVat'],
							'vat' => 0.0
						]
					]
				]
			]
		];

	}

}

?>
