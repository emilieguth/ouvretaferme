<?php
namespace preaccounting;

/**
 * Le découpage par période de `RatioTransactionLib` (`splitPeriods`), que la clôture lit pour reporter une facture
 * reçue ligne par ligne : chaque compte garde la part de chaque période de ses lignes, celle de la ligne (BG-26),
 * sinon celle de la facture (BG-14), sinon aucune. Le découpage ne change rien à ce que reçoit un compte.
 *
 * La facture du décor, à 20 %, vit en mémoire : un bien en 2154 à 1 000,00 HT sans période propre, une livraison en
 * 6241 à 50,00 HT dont 30,00 entrent dans la valeur du bien, et un abonnement en 607 à 200,00 HT, soit 1 250,00 HT et
 * 1 500,00 TTC. La part de livraison paie la prestation de sa ligne : elle garde la période de la livraison, même
 * versée au compte du bien.
 *
 * Lancement : dev/test package=preaccounting file=RatioTransactionPeriod
 */
class RatioTransactionPeriodTest extends FecFixtureTest {

	private const HEADER = ['2026-01-01', '2026-12-31'];
	private const DELIVERY = ['2026-06-01', '2026-06-30'];
	private const SUBSCRIPTION = ['2026-07-01', '2027-06-30'];

	public function testSplitByPeriods(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->getInvoicing(self::HEADER);

		$this->assertEquals([
			'2154' => ['2026-01-01|2026-12-31' => 1000.00, '2026-06-01|2026-06-30' => 30.00],
			'6241' => ['2026-06-01|2026-06-30' => 20.00],
			'607' => ['2026-07-01|2027-06-30' => 200.00],
		], $this->getPeriodsByAccount(new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitPeriods: TRUE)), 'le bien sous la période de la facture, la part de livraison sous celle de sa ligne, l\'abonnement sous la sienne');

		$this->assertEquals(
			$this->getTotalsByAccount(new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE)),
			$this->getTotalsByAccount(new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitPeriods: TRUE)),
			'chaque compte reçoit le même hors taxes, découpé ou non'
		);

		// Sans période de facture, une ligne sans la sienne n'a pas de période
		$this->assertEquals([
			'2154' => ['' => 1000.00, '2026-06-01|2026-06-30' => 30.00],
			'6241' => ['2026-06-01|2026-06-30' => 20.00],
			'607' => ['2026-07-01|2027-06-30' => 200.00],
		], $this->getPeriodsByAccount(new RatioTransactionLib($this->getInvoicing([NULL, NULL]), $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitPeriods: TRUE)), 'le bien sans période');

		try {
			new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitAssets: TRUE, splitPeriods: TRUE);
			$this->assertTrue(FALSE, 'les deux découpages ensemble sont refusés');
		} catch(\InvalidArgumentException) {
			$this->assertTrue(TRUE, 'les deux découpages ensemble sont refusés');
		}

	}

	/**
	 * Des lignes au prorata qui ne tombe pas juste : 100,00 HT en trois lignes de 33,33, 33,33 et 33,34 sur trois
	 * périodes d'un même compte. Le découpage garde la somme du compte au centime.
	 */
	public function testRoundingKeepsTheAccountTotal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$cLine = new \Collection();

		foreach([[1, 33.33, '2026-01-01'], [2, 33.33, '2026-02-01'], [3, 33.34, '2026-03-01']] as [$id, $amount, $start]) {
			$cLine[$id] = $this->line($id, $amount, '607', [$start, '2027-01-31']);
		}

		$eInvoicing = $this->invoicing($cLine, 100.00, [NULL, NULL]);

		$periods = $this->getPeriodsByAccount(new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitPeriods: TRUE));

		$this->assertEquals(['2026-01-01|2027-01-31' => 33.33, '2026-02-01|2027-01-31' => 33.33, '2026-03-01|2027-01-31' => 33.34], $periods['607'], 'chaque période sa ligne');
		$this->assertEquals(100.00, round(array_sum($periods['607']), 2), 'la somme du compte au centime');

	}

	/**
	 * Un règlement d'un tiers en trésorerie : deux lignes de 50,00 HT sur deux périodes, 120,00 TTC, 40,00 réglés. Le
	 * compte reçoit 100,00 / 3 = 33,33, et chaque période 16,665 arrondi à 16,67 : la seconde prend le reste, 16,66,
	 * pour que la somme des périodes garde celle du compte.
	 */
	public function testLastPeriodTakesTheRest(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->invoicing(new \Collection([
			1 => $this->line(1, 50.00, '607', ['2026-01-01', '2026-12-31']),
			2 => $this->line(2, 50.00, '607', ['2027-01-01', '2027-12-31']),
		]), 100.00, [NULL, NULL]);

		$cPayment = new \Collection([1 => new \payment\Payment(['id' => 1, 'amountIncludingVat' => 40.00])]);

		$ratio = new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: $cPayment, isAccrual: FALSE, splitPeriods: TRUE);

		// Le règlement seul : le reste dû forme une entrée à part (`splitByPayments()`)
		$byVat = $ratio->getByVat();
		$byPayment = reset($byVat)['splitByPayments'];
		$byAccount = reset($byPayment[1]['splitByAccounts']);

		$this->assertEquals([33.33, [16.67, 16.66]], [$byAccount['amountExcludingVat'], array_column($byAccount['periods'], 'amountExcludingVat')], 'la seconde période prend le reste du compte');

		// Les lignes dans l'autre ordre : le reste suit les dates, pas les lignes
		$eInvoicing = $this->invoicing(new \Collection([
			1 => $this->line(1, 50.00, '607', ['2027-01-01', '2027-12-31']),
			2 => $this->line(2, 50.00, '607', ['2026-01-01', '2026-12-31']),
		]), 100.00, [NULL, NULL]);

		$byVat = new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: $cPayment, isAccrual: FALSE, splitPeriods: TRUE)->getByVat();
		$byPayment = reset($byVat)['splitByPayments'];
		$byAccount = reset($byPayment[1]['splitByAccounts']);

		$this->assertEquals(['2026-01-01|2026-12-31' => 16.67, '2027-01-01|2027-12-31' => 16.66], array_map(fn(array $period) => $period['amountExcludingVat'], $byAccount['periods']), 'la dernière période par ses dates prend le reste, quel que soit l\'ordre des lignes');

	}

	private function getInvoicing(array $header): \invoicing\Invoicing {

		$eLineAsset = $this->line(1, 1000.00, '2154', [NULL, NULL]);
		$eLineDelivery = $this->line(2, 50.00, '6241', self::DELIVERY);
		$eLineSubscription = $this->line(3, 200.00, '607', self::SUBSCRIPTION);

		$eLineDelivery['cLineShare'] = new \Collection([new \invoicing\LineShare(['lineAsset' => $eLineAsset, 'amount' => 30.00])]);

		return $this->invoicing(new \Collection([1 => $eLineAsset, 2 => $eLineDelivery, 3 => $eLineSubscription]), 1250.00, $header);

	}

	/** Sans base : la ventilation ne lit que ce que la facture et ses lignes portent. */
	private function invoicing(\Collection $cLine, float $amountExcludingVat, array $header): \invoicing\Invoicing {

		$vat = round($amountExcludingVat * 0.2, 2);

		return new \invoicing\Invoicing([
			'direction' => \invoicing\Invoicing::IN,
			'type' => 380,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'F-PERIODES',
			'date' => \Clock::date(),
			'deposits' => [],
			'periodStartDate' => $header[0],
			'periodEndDate' => $header[1],
			'priceExcludingVat' => $amountExcludingVat,
			'priceIncludingVat' => round($amountExcludingVat + $vat, 2),
			'netPriceIncludingVat' => round($amountExcludingVat + $vat, 2),
			'paymentAmount' => 0.0,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => $amountExcludingVat, 'vat' => $vat]],
			'cLine' => $cLine,
		]);

	}

	private function line(int $id, float $amountExcludingVat, string $accountNumber, array $period): \invoicing\Line {

		return new \invoicing\Line([
			'id' => $id,
			'identifier' => (string)$id,
			'subtype' => NULL,
			'name' => 'Ligne '.$id,
			'netPriceExcludingVat' => $amountExcludingVat,
			'vatRate' => 20.0,
			'accountNumber' => $accountNumber,
			'dictionaryNature' => NULL,
			'periodStartDate' => $period[0],
			'periodEndDate' => $period[1],
			'item' => new \selling\Item(),
			'cLineShare' => new \Collection(),
		]);

	}

	/** @return array<string, array<string, float>> par compte, le hors taxes de chaque période, `début|fin` */
	private function getPeriodsByAccount(RatioTransactionLib $ratio): array {

		$periods = [];

		foreach($ratio->getByVat() as $byVat) {
			foreach($byVat['splitByPayments'] as $byPayment) {
				foreach($byPayment['splitByAccounts'] as $byAccount) {
					foreach($byAccount['periods'] as $key => $period) {
						$periods[(string)$byAccount['account']][$key] = round(($periods[(string)$byAccount['account']][$key] ?? 0.0) + $period['amountExcludingVat'], 2);
					}
				}
			}
		}

		return $periods;

	}

	private function getTotalsByAccount(RatioTransactionLib $ratio): array {

		$totals = [];

		foreach($ratio->getByVat() as $byVat) {
			foreach($byVat['splitByPayments'] as $byPayment) {
				foreach($byPayment['splitByAccounts'] as $byAccount) {
					$totals[(string)$byAccount['account']] = round(($totals[(string)$byAccount['account']] ?? 0.0) + $byAccount['amountExcludingVat'], 2);
				}
			}
		}

		return $totals;

	}

}
?>
