<?php
namespace preaccounting;

/**
 * La ventilation par taux d'un règlement partiel (RatioTransactionLib), sur un document positif et sur un avoir.
 *
 * Un règlement partiel est réparti entre les taux du document au prorata de leur TTC : c'est ce que déclare
 * l'encaissement à la plateforme agréée (`\invoicing\EventLib`, fr:212) et ce que le livre des recettes
 * comptabilise. Les montants attendus sont posés à la main, montant du taux × règlement / TTC du document,
 * arrondi au centime, et non relus dans ce que rend le code.
 *
 * Un avoir se compte en négatif, ses remboursements aussi : un remboursement de 5,02 € sur un avoir de 20,08 € est
 * ventilé pour 5,02 €, sans trop-perçu, et non comme s'il soldait l'avoir, ce que donnaient des comparaisons écrites
 * pour un document positif (`RatioTransactionLib::isOverpaid()`).
 *
 * Régimes : la ventilation par taux ne lit ni le mode de tenue ni l'assujettissement. `isCashReceipt` ne choisit
 * qu'un compte, et seulement avec un plan (`getAccountFromItem()`) : chaque cas est rejoué sous les deux valeurs.
 * Une structure non assujettie facture à un seul taux nul, sans TVA (relevé sur les factures de la base de dev) :
 * le premier cas la joue aussi. Aucune écriture en base : sans plan, `splitByAccounts()` sort immédiatement.
 *
 * Lancement : dev/test package=preaccounting file=RatioTransactionSign
 */
class RatioTransactionSignTest extends \Test {

	/**
	 * Le document de vente que lit la ventilation, ses montants posés à la main : un décor sans base, que `build()`
	 * n'a pas à valider puisque rien n'est écrit, et dont le test veut exactement les valeurs.
	 */
	private function getSale(float $paymentAmount, array $vatByRate): \selling\Sale {

		return new \selling\Sale([
			'id' => 1,
			'taxes' => \selling\Sale::INCLUDING,
			'priceIncludingVat' => round(array_sum(array_column($vatByRate, 'amountIncludingVat')), 2),
			'priceExcludingVat' => round(array_sum(array_column($vatByRate, 'amountExcludingVat')), 2),
			'paymentAmount' => $paymentAmount,
			'overpaidAllocation' => NULL,
			'overpaidAllocationAmount' => NULL,
			'vatByRate' => $vatByRate,
			'cItem' => new \Collection(),
		]);

	}

	private function getRate(float $vatRate, float $amountIncludingVat, float $vat): array {

		return [
			'vatRate' => $vatRate,
			'amount' => $amountIncludingVat,
			'vat' => $vat,
			'amountExcludingVat' => round($amountIncludingVat - $vat, 2),
			'amountIncludingVat' => $amountIncludingVat,
		];

	}

	/**
	 * Le règlement ventilé par taux, comme le lit la déclaration de l'encaissement (`\invoicing\EventLib`).
	 *
	 * @return array<string, array{amountIncludingVat: float, vat: float}>
	 */
	private function getSplit(\selling\Sale $eSale, float $amount, bool $isCashReceipt): array {

		$ePayment = new \payment\Payment([
			'id' => 10,
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'method' => new \payment\Method(),
		]);

		$ratiosByVat = new RatioTransactionLib($eSale, isCashReceipt: $isCashReceipt, cPayment: new \Collection([$ePayment]))
			->filter($ePayment, new \payment\Method())
			->getByVat();

		$split = [];

		foreach($ratiosByVat as $vatRate => $ratioByVat) {
			$split[(string)$vatRate] = [
				'amountIncludingVat' => round($ratioByVat['splitByPayments'][10]['amountIncludingVat'], 2),
				'vat' => round($ratioByVat['splitByPayments'][10]['vat'], 2),
			];
		}

		return $split;

	}

	/**
	 * Vente de 100,00 € TTC à 5,5 % (5,21 € de TVA), réglée 60,00 € : le règlement porte 60,00 € et
	 * 5,21 × 60 / 100 = 3,126, soit 3,13 € de TVA. La même vente d'une structure non assujettie, à 0 %, porte 60,00 €
	 * sans TVA.
	 */
	public function testPositiveOneRate(): void {

		foreach([FALSE, TRUE] as $isCashReceipt) {

			$eSale = $this->getSale(60.00, [$this->getRate(5.5, 100.00, 5.21)]);

			$this->assertEquals([
				'5.5' => ['amountIncludingVat' => 60.00, 'vat' => 3.13],
			], $this->getSplit($eSale, 60.00, $isCashReceipt), 'un taux, isCashReceipt '.var_export($isCashReceipt, TRUE));

			// Non assujettie : un taux nul, sans TVA
			$eSale = $this->getSale(60.00, [$this->getRate(0.0, 100.00, 0.0)]);

			$this->assertEquals([
				'0' => ['amountIncludingVat' => 60.00, 'vat' => 0.00],
			], $this->getSplit($eSale, 60.00, $isCashReceipt), 'non assujettie, isCashReceipt '.var_export($isCashReceipt, TRUE));

		}

	}

	/**
	 * Vente de 120,00 € TTC, 20,00 € à 5,5 % (1,04 € de TVA) et 100,00 € à 20 % (16,67 € de TVA), réglée 30,00 €,
	 * le quart : 5,00 € et 0,26 € de TVA à 5,5 %, 25,00 € et 16,67 / 4 = 4,1675, soit 4,17 € de TVA à 20 %.
	 */
	public function testPositiveTwoRates(): void {

		foreach([FALSE, TRUE] as $isCashReceipt) {

			$eSale = $this->getSale(30.00, [$this->getRate(5.5, 20.00, 1.04), $this->getRate(20.0, 100.00, 16.67)]);

			$this->assertEquals([
				'5.5' => ['amountIncludingVat' => 5.00, 'vat' => 0.26],
				'20' => ['amountIncludingVat' => 25.00, 'vat' => 4.17],
			], $this->getSplit($eSale, 30.00, $isCashReceipt), 'deux taux, isCashReceipt '.var_export($isCashReceipt, TRUE));

		}

	}

	/**
	 * Le dernier taux reçoit ce qui reste du règlement une fois les autres arrondis : 0,30 € moins 0,10 € donne
	 * 0.19999999999999998 en virgule flottante, et le montant ventilé s'arrondit au centime comme les autres taux.
	 * Le montant brut est lu, sans l'arrondi de `getSplit()`.
	 */
	public function testLastRateRounded(): void {

		$eSale = $this->getSale(0.30, [$this->getRate(5.5, 0.10, 0.01), $this->getRate(20.0, 0.20, 0.03)]);

		$ePayment = new \payment\Payment([
			'id' => 10,
			'amountIncludingVat' => 0.30,
			'status' => \payment\Payment::PAID,
			'method' => new \payment\Method(),
		]);

		$ratiosByVat = new RatioTransactionLib($eSale, cPayment: new \Collection([$ePayment]))->getByVat();

		$this->assertTrue(0.20 === $ratiosByVat['20']['splitByPayments'][10]['amountIncludingVat'], 'le dernier taux, au centime');

	}

	/**
	 * La TVA déjà portée par les acomptes (compte 44587) se répartit entre les taux au prorata de leur TTC sur la base du
	 * document, son montant ou, en trop-perçu, son réglé. Avoir de -20,00 € TTC à 20 % (-3,33 € de TVA) remboursé
	 * -5,00 €, le quart, avec 1,00 € de TVA d'acompte : la base reste -20,00 €, le taux porte -3,33 + 1,00 = -2,33 € de
	 * TVA, et le remboursement -2,33 / 4 = -0,5825, soit -0,58 €. Prendre le réglé pour base, comme un document positif
	 * en trop-perçu, compterait l'acompte quatre fois.
	 */
	public function testCreditNoteDepositVatOnItsAmount(): void {

		$eSale = $this->getSale(-5.00, [$this->getRate(20.0, -20.00, -3.33)]);

		$ePayment = new \payment\Payment([
			'id' => 10,
			'amountIncludingVat' => -5.00,
			'status' => \payment\Payment::PAID,
			'method' => new \payment\Method(),
		]);

		$itemDeposit = [
			FecLib::FEC_COLUMN_ACCOUNT_LABEL => \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS,
			FecLib::FEC_COLUMN_DEVISE_AMOUNT => 1.00,
		];

		$ratiosByVat = new RatioTransactionLib($eSale, cPayment: new \Collection([$ePayment]), itemsDeposit: [$itemDeposit])->getByVat();

		$this->assertEquals(-5.00, round($ratiosByVat['20']['splitByPayments'][10]['amountIncludingVat'], 2), 'avoir avec acompte, TTC');
		$this->assertEquals(-0.58, round($ratiosByVat['20']['splitByPayments'][10]['vat'], 2), 'avoir avec acompte, TVA sur la base de l\'avoir');

	}

	/**
	 * Avoir de -20,08 € TTC, -5,08 € à 5,5 % et -15,00 € à 20 % (-2,50 € de TVA), remboursé -5,02 €, le quart :
	 * -1,27 € à 5,5 % et -3,75 € à 20 %, -2,50 / 4 = -0,625, soit -0,63 € de TVA à 20 %. Seuls les TTC et la TVA à
	 * 20 % sont fixés : la TVA à 5,5 % tombe sur un demi-centime.
	 */
	public function testCreditNotePartiallyRefunded(): void {

		foreach([FALSE, TRUE] as $isCashReceipt) {

			$eSale = $this->getSale(-5.02, [$this->getRate(5.5, -5.08, -0.26), $this->getRate(20.0, -15.00, -2.50)]);

			$split = $this->getSplit($eSale, -5.02, $isCashReceipt);

			$this->assertEquals([
				'5.5' => -1.27,
				'20' => -3.75,
			], array_map(fn(array $values) => $values['amountIncludingVat'], $split), 'avoir, TTC par taux, isCashReceipt '.var_export($isCashReceipt, TRUE));

			$this->assertEquals(-0.63, $split['20']['vat'], 'avoir, TVA à 20 %, isCashReceipt '.var_export($isCashReceipt, TRUE));

		}

	}

}
?>
