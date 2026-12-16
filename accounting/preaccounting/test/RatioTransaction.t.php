<?php
namespace preaccounting;

/**
 * Répartition d'une vente entre ses règlements (RatioTransactionLib).
 *
 * Le point sensible est la vente SURPAYÉE : le montant vendu ne couvre alors qu'une partie
 * de ce qui a été encaissé, et chaque règlement ne doit porter que sa part au prorata. Le
 * reliquat d'arrondi n'est affecté au dernier règlement que si la collection les porte tous —
 * FecCashLib::generateSellingLines() n'en passe qu'un seul, celui de la caisse à comptabiliser.
 *
 * Aucune écriture en base : avec cAccount vide, splitByAccounts() sort immédiatement.
 *
 * Lancement : dev/test package=preaccounting file=RatioTransaction
 */
class RatioTransactionTest extends \Test {

	/** Vente de 100,00 TTC (95,00 HT + 5,00 de TVA à 5,5 %) encaissée 125,00 en deux fois. */
	private function getSaleOverpaid(): \selling\Sale {

		return new \selling\Sale([
			'id' => 1,
			'taxes' => \selling\Sale::INCLUDING,
			'priceExcludingVat' => 95.00,
			'priceIncludingVat' => 100.00,
			'paymentAmount' => 125.00,
			'overpaidAllocation' => NULL,
			'overpaidAllocationAmount' => NULL,
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.00, 'amountExcludingVat' => 95.00, 'amountIncludingVat' => 100.00],
			],
			'cItem' => new \Collection(),
		]);

	}

	private function getPayment(int $id, float $amount): \payment\Payment {

		return new \payment\Payment([
			'id' => $id,
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'method' => new \payment\Method(),
		]);

	}

	private function getSplit(\selling\Sale $eSale, \Collection $cPayment, int $paymentId): array {

		$ratiosByVat = new RatioTransactionLib($eSale, cPayment: $cPayment)->getByVat();

		return $ratiosByVat['5.5']['splitByPayments'][$paymentId];

	}

	/**
	 * Un seul règlement passé : il ne doit recevoir que sa part (75/125 de 100,00),
	 * et non la totalité du montant vendu.
	 */
	public function testOverpaidSinglePayment(): void {

		$split = $this->getSplit(
			$this->getSaleOverpaid(),
			new \Collection([$this->getPayment(10, 75.00)]),
			10
		);

		$this->assertEquals(60.00, $split['amountIncludingVat']);

	}

	/** Le second règlement de la même vente, passé seul lui aussi. */
	public function testOverpaidOtherSinglePayment(): void {

		$split = $this->getSplit(
			$this->getSaleOverpaid(),
			new \Collection([$this->getPayment(11, 50.00)]),
			11
		);

		$this->assertEquals(40.00, $split['amountIncludingVat']);

	}

	/**
	 * Collection complète : le dernier règlement absorbe le reliquat, la somme des parts
	 * tombe exactement sur le montant vendu.
	 */
	public function testOverpaidAllPayments(): void {

		$eSale = $this->getSaleOverpaid();
		$cPayment = new \Collection([$this->getPayment(10, 75.00), $this->getPayment(11, 50.00)]);

		$first = $this->getSplit($eSale, $cPayment, 10);
		$second = $this->getSplit($eSale, $cPayment, 11);

		$this->assertEquals(60.00, $first['amountIncludingVat']);
		$this->assertEquals(40.00, $second['amountIncludingVat']);
		$this->assertEquals(100.00, round($first['amountIncludingVat'] + $second['amountIncludingVat'], 2));

	}

	/**
	 * Vente partiellement réglée : getPayments() ajoute un reliquat qui n'est porté par aucun
	 * règlement. Filtrer par mode de règlement ne doit pas buter dessus, et le reliquat, qui
	 * n'a pas de mode de règlement, doit sortir du filtre.
	 */
	public function testFilterByMethodPartialPaid(): void {

		$eSale = $this->getSaleOverpaid();
		$eSale['paymentAmount'] = 75.00;

		$eMethod = new \payment\Method(['id' => 3]);

		$ePayment = $this->getPayment(10, 75.00);
		$ePayment['method'] = $eMethod;

		$ratiosByVat = new RatioTransactionLib($eSale, cPayment: new \Collection([$ePayment]))
			->filter(new \payment\Payment(), $eMethod)
			->getByVat();

		$this->assertEquals([10], array_keys($ratiosByVat['5.5']['splitByPayments']));

	}

	/** Sans filtre, le reliquat impayé est conservé. */
	public function testFilterNonePartialPaid(): void {

		$eSale = $this->getSaleOverpaid();
		$eSale['paymentAmount'] = 75.00;

		$ratiosByVat = new RatioTransactionLib($eSale, cPayment: new \Collection([$this->getPayment(10, 75.00)]))
			->filter(new \payment\Payment(), new \payment\Method())
			->getByVat();

		$this->assertEquals(2, count($ratiosByVat['5.5']['splitByPayments']));

	}

	/** Vente réglée à son prix : chaque règlement porte son montant tel quel. */
	public function testPaidSinglePayment(): void {

		$eSale = $this->getSaleOverpaid();
		$eSale['paymentAmount'] = 100.00;

		$split = $this->getSplit($eSale, new \Collection([$this->getPayment(10, 75.00)]), 10);

		$this->assertEquals(75.00, $split['amountIncludingVat']);

	}

	/**
	 * Vente de 14,81 TTC (TVA 0,77 à 5,5 %) réglée 19,64 puis remboursée de 4,83. Le règlement
	 * de 19,64 couvre à lui seul la vente sans être le seul : passé seul, comme le fait
	 * FecCashLib::generateSellingLines(), il porte sa part de TVA et non toute celle de la vente.
	 */
	private function getSaleRefunded(): \selling\Sale {

		return new \selling\Sale([
			'id' => 3,
			'taxes' => \selling\Sale::INCLUDING,
			'priceExcludingVat' => 14.04,
			'priceIncludingVat' => 14.81,
			'paymentAmount' => 14.81,
			'overpaidAllocation' => NULL,
			'overpaidAllocationAmount' => NULL,
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 14.81, 'vat' => 0.77, 'amountExcludingVat' => 14.04, 'amountIncludingVat' => 14.81],
			],
			'cItem' => new \Collection(),
		]);

	}

	public function testRefundedSinglePaymentVat(): void {

		$split = $this->getSplit(
			$this->getSaleRefunded(),
			new \Collection([$this->getPayment(30, 19.64)]),
			30
		);

		$this->assertEquals(19.64, $split['amountIncludingVat']);
		$this->assertEquals(1.02, $split['vat']);
		$this->assertEquals(18.62, $split['amountExcludingVat']);

	}

	/** Les deux règlements ensemble : le dernier prend le reste, et la somme tombe sur la vente. */
	public function testRefundedAllPaymentsVat(): void {

		$eSale = $this->getSaleRefunded();
		$cPayment = new \Collection([$this->getPayment(30, 19.64), $this->getPayment(31, -4.83)]);

		$first = $this->getSplit($eSale, $cPayment, 30);
		$second = $this->getSplit($eSale, $cPayment, 31);

		$this->assertEquals(1.02, $first['vat']);
		$this->assertEquals(-0.25, $second['vat']);
		$this->assertEquals(0.77, round($first['vat'] + $second['vat'], 2));
		$this->assertEquals(14.04, round($first['amountExcludingVat'] + $second['amountExcludingVat'], 2));

	}

	/**
	 * Ventilation par compte d'une vente dont vatByRate porte un taux que les lignes chargées ne
	 * portent pas. C'est le cas d'une facture dont FecCashLib::generateSellingLines() recompose les
	 * lignes depuis les ventes rattachées : l'agrégat par taux survit aux lignes qui l'ont produit.
	 *
	 * Le taux orphelin **fait lever**, il n'est pas laissé de côté. L'écart entre l'agrégat et ses
	 * lignes est une incohérence, et la ventiler en silence donnerait une écriture dont le total ne
	 * s'explique plus. Ce contrat a été posé le 2026-09-03 (`aa0a7ba5e`, « on ne masque pas une
	 * erreur ») en retirant le `continue` que ce test attendait la veille.
	 *
	 * isCashReceipt place tout sur le compte d'achats, ce qui évite de construire un item porteur
	 * d'un compte pour ce seul contrôle.
	 */
	public function testSplitByAccountsVatRateWithoutItem(): void {

		$eSale = new \selling\Sale([
			'id' => 2,
			'profile' => \selling\Sale::SALE,
			'taxes' => \selling\Sale::INCLUDING,
			'priceExcludingVat' => 178.12,
			'priceIncludingVat' => 200.00,
			'paymentAmount' => 200.00,
			'overpaidAllocation' => NULL,
			'overpaidAllocationAmount' => NULL,
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.21],
				['vatRate' => 20, 'amount' => 100.00, 'vat' => 16.67],
			],
			'cItem' => new \Collection([
				new \selling\Item(['vatRate' => 5.5, 'netPriceExcludingVat' => 94.79]),
			]),
		]);

		$raised = FALSE;

		try {

			new RatioTransactionLib(
				$eSale,
				new \Collection([\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS => new \account\Account()]),
				isCashReceipt: TRUE,
				cPayment: new \Collection([$this->getPayment(20, 200.00)]),
			)->getByVat();

		} catch(\IntegrityException) {
			$raised = TRUE;
		}

		$this->assertEquals(TRUE, $raised, 'le taux sans ligne fait lever');

		// Le contrôle sait ne pas trouver : la même vente dont chaque taux porte sa ligne se ventile
		// sans lever, et le taux à 5,5 % atterrit bien sur le compte attendu.
		$eSale['vatByRate'] = [['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.21]];
		$eSale['priceExcludingVat'] = 94.79;
		$eSale['priceIncludingVat'] = 100.00;
		$eSale['paymentAmount'] = 100.00;

		$ratiosByVat = new RatioTransactionLib(
			$eSale,
			new \Collection([\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS => new \account\Account()]),
			isCashReceipt: TRUE,
			cPayment: new \Collection([$this->getPayment(20, 100.00)]),
		)->getByVat();

		$this->assertEquals(
			[\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS],
			array_keys($ratiosByVat['5.5']['splitByPayments'][20]['splitByAccounts']),
			'le taux porté par une ligne est ventilé'
		);

	}

}
