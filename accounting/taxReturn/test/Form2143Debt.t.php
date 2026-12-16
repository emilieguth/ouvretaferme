<?php
namespace taxReturn;

/**
 * La 2150 de la 2143 (Debt2143Lib), depuis les comptes des cases du bilan, des fiches d'emprunt et des saisies : aucune
 * requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Debt
 */
class Form2143DebtTest extends \Test {

	/**
	 * Chaque compte va à la ligne de la case du bilan qui le range, et le brut des deux cadres additionne exactement ces
	 * cases. Sans fiche ni saisie, tout va à un an au plus, et la ligne le signale.
	 */
	public function testGross(): void {

		$accounts = $this->getAccounts([
			'BH' => ['26700000' => 400.0, '27100000' => 50.0, '27640000' => 30.0],
			'BF' => ['27400000' => 1000.0],
			'BZ' => ['41100000' => 2500.0, '41600000' => 300.0],
			'CD' => ['42100000' => 20.0, '43100000' => 40.0, '44566000' => 900.0, '44400000' => 60.0, '44100000' => 700.0, '45510000' => 80.0, '46700000' => 10.0, '40100000' => 15.0],
			'CJ' => ['48600000' => 120.0],
			'DP' => ['16400000' => -5000.0, '16430000' => -600.0],
			'DQ' => ['51200000' => -250.0],
			'DR' => ['16100000' => -100.0, '16300000' => -200.0, '45520000' => -3000.0, '16880000' => -45.0],
			'DT' => ['40100000' => -1800.0],
			'DV' => ['42100000' => -700.0, '43100000' => -1200.0, '44571000' => -350.0, '44700000' => -90.0],
			'DW' => ['40400000' => -2200.0, '26900000' => -500.0],
			'DX' => ['45500000' => -4000.0, '46700000' => -75.0],
			'DY' => ['48700000' => -160.0],
		]);

		$debts = Debt2143Lib::compute(Debt2143Lib::getAmounts($accounts, [], []), $this->getEntered([]));

		$this->assertEquals([
			'6A' => 400, '6D' => 1030, '6G' => 50, '6J' => 300, '6K' => 2500, '6L' => 20, '6M' => 40, '6N' => 900, '6O' => 60,
			'6P' => 700, '6Q' => 80, '6R' => 25, '6S' => 120,
		], array_intersect_key($debts['cases'], array_flip(Form2143_2026Lib::RECEIVABLES)));

		$this->assertEquals([
			'VA' => 100, 'VB' => 200, 'VC' => 850, 'VD' => 5000, 'VE' => 3045, 'VF' => 1800, 'VG' => 700, 'VH' => 1200, 'VJ' => 350,
			'VK' => 90, 'VL' => 2700, 'VM' => 4000, 'VN' => 75, 'VP' => 160,
		], array_intersect_key($debts['cases'], array_flip(Form2143_2026Lib::DEBTS)), 'les emprunts à court terme (1643) vont en VC, les intérêts courus du 168 en VE, le 269 en VL');

		$this->assertEquals(6225, $debts['cases']['6T'], 'le brut du cadre A égale les cases du bilan qu\'il détaille');
		$this->assertEquals(6225, $debts['cases']['6U']);
		$this->assertEquals(0, $debts['cases']['6V']);
		$this->assertEquals(20270, $debts['cases']['VQ'], 'le brut du cadre B égale les cases du bilan qu\'il détaille');
		$this->assertEquals(20270, $debts['cases']['VR']);

		$this->assertTrue($debts['rows']['VF']['isDefault'], 'une dette sans fiche ni saisie va à un an au plus, signalée');
		$this->assertFalse(Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts([]), [], []), $this->getEntered([]))['rows']['VF']['isDefault'], 'une ligne vide n\'a rien à signaler');
		$this->assertFalse(Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['DR' => ['16880000' => 50.0]]), [], []), $this->getEntered([]))['rows']['VE']['isDefault'], 'une dette au solde débiteur n\'a pas d\'échéance à répartir');

	}

	/**
	 * Les versements restant à effectuer sur titres non libérés sont des dettes sur immobilisations : en DW au 2145, en
	 * VL à la 2150.
	 */
	public function testUnpaidShares(): void {

		foreach(['26900000', '27900000'] as $accountLabel) {

			$this->assertEquals('DW', TaxReturnLib::getCase($accountLabel, -100.0, Form2143_2026Lib::class), $accountLabel.' au 2145');

			$debts = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['DW' => [$accountLabel => -100.0]]), [], []), $this->getEntered([]));
			$this->assertEquals(100, $debts['cases']['VL'], $accountLabel.' à la 2150');

		}

	}

	/**
	 * Un emprunt qui a une fiche donne ses trois échéances, et la ligne n'est au défaut que pour ce que la fiche ne couvre
	 * pas.
	 */
	public function testLoans(): void {

		$loans = ['16400000' => ['closing' => 100000.0, 'oneYear' => 90000.0, 'fiveYears' => 50000.0]];

		$covered = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['DP' => ['16400000' => -100000.0]]), [], $loans), $this->getEntered([]));

		$this->assertEquals(['gross' => 100000, 'short' => 10000, 'medium' => 40000, 'long' => 50000], array_intersect_key($covered['rows']['VD'], array_flip(['gross', 'short', 'medium', 'long'])));
		$this->assertFalse($covered['rows']['VD']['isDefault'], 'la fiche couvre tout le solde');
		$this->assertEquals(['EC' => 10000, 'ED' => 90000], array_intersect_key($covered['cases'], ['EC' => TRUE, 'ED' => TRUE]));

		$uncovered = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['DP' => ['16400000' => -100500.0, '16420000' => -2000.0]]), [], $loans), $this->getEntered([]));

		$this->assertEquals(12500, $uncovered['rows']['VD']['short'], 'le solde qu\'aucune fiche ne couvre va à un an au plus');
		$this->assertTrue($uncovered['rows']['VD']['isDefault']);

		$amounts = Debt2143Lib::getAmounts($this->getAccounts(['DP' => ['16400000' => -80000.0]]), [], $loans);
		$this->assertEquals(['16400000' => ['line' => 'VD', 'balance' => 80000.0, 'remaining' => 100000.0]], $amounts['loanExceeds'], 'une fiche qui doit plus que le compte');

		$exceeding = Debt2143Lib::compute($amounts, $this->getEntered([]));
		$this->assertEquals(['gross' => 80000, 'short' => 8000, 'medium' => 32000, 'long' => 40000], array_intersect_key($exceeding['rows']['VD'], array_flip(['gross', 'short', 'medium', 'long'])), 'les échéances de la fiche se rapportent au solde du compte, qui reste le brut du bilan');
		$this->assertFalse($exceeding['rows']['VD']['isDefault'], 'la fiche couvre tout le solde');
		$this->assertEquals([], $exceeding['exceeds'], 'une fiche qui doit plus que le compte ne fait pas dépasser le brut');

		// Une part saisie répartit ce que les fiches ne couvrent pas : recopier la part de la fiche se signale dès qu'elle
		// dépasse ce reste, même quand le brut la contiendrait encore
		$partial = Debt2143Lib::getAmounts($this->getAccounts(['DP' => ['16400000' => -100500.0]]), [], $loans);
		$this->assertEquals(['covered' => 100000, 'uncovered' => 500], array_intersect_key(Debt2143Lib::compute($partial, $this->getEntered([]))['rows']['VD'], ['covered' => TRUE, 'uncovered' => TRUE]));

		$copied = Debt2143Lib::compute($partial, $this->getEntered(['2143-VD3' => 600]));
		$this->assertEquals(['VD' => ['beyond' => 600, 'gross' => 100500, 'covered' => 100000]], $copied['exceeds']);
		$this->assertEquals(9900, $copied['rows']['VD']['short'], 'la part des fiches à un an au plus reste comptée');

		$split = Debt2143Lib::compute($partial, $this->getEntered(['2143-VD3' => 200, '2143-VD4' => 300]));
		$this->assertEquals([], $split['exceeds']);
		$this->assertEquals(['short' => 10000, 'medium' => 40200, 'long' => 50300], array_intersect_key($split['rows']['VD'], array_flip(['short', 'medium', 'long'])));

		$settled = Debt2143Lib::getAmounts($this->getAccounts([]), [], $loans);
		$this->assertEquals(['16400000' => ['line' => 'VD', 'balance' => 0.0, 'remaining' => 100000.0]], $settled['loanExceeds'], 'une fiche sur un compte soldé se signale');

	}

	/**
	 * Les emprunts participatifs (1641) ont leur case au bilan, EE, et vont avec les autres emprunts en VD.
	 */
	public function testParticipatingLoans(): void {

		$this->assertEquals('EE', TaxReturnLib::getCase('16410000', -2000.0, Form2143_2026Lib::class));

		$debts = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['EE' => ['16410000' => -2000.0]]), [], []), $this->getEntered([]));
		$this->assertEquals(2000, $debts['cases']['VD']);
		$this->assertEquals(2000, $debts['cases']['VQ']);

	}

	/**
	 * La part des dettes à plus d'un an saisie au bilan se compare à ED, qui porte le même périmètre.
	 */
	public function testBeyondGap(): void {

		$debts = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts(['DX' => ['45500000' => -4000.0]]), [], []), $this->getEntered(['2143-VM3' => 1000, '2143-VM4' => 2500]));

		$this->assertEquals([], Debt2143Lib::getBeyondGap($debts, NULL), 'rien tant que la part n\'est pas saisie au bilan');
		$this->assertEquals([], Debt2143Lib::getBeyondGap($debts, 3500.0));
		$this->assertEquals([], Debt2143Lib::getBeyondGap($debts, 3500.4), 'au centime près, l\'euro de la 2150 suffit');
		$this->assertEquals(['computed' => 3500, 'entered' => 3000], Debt2143Lib::getBeyondGap($debts, 3000.0));

	}

	/**
	 * Une part saisie au-delà d'un an se retire de la part à un an au plus, une saisie à zéro répond aussi et retire la
	 * marque, et une part plus grande que le brut se signale.
	 */
	public function testEntries(): void {

		$amounts = Debt2143Lib::getAmounts($this->getAccounts([
			'BZ' => ['41100000' => 1000.0],
			'DT' => ['40100000' => -1800.0],
			'DX' => ['45500000' => -4000.0],
		]), [], []);

		$debts = Debt2143Lib::compute($amounts, $this->getEntered(['2143-6K3' => 300, '2143-VF3' => 0, '2143-VM3' => 1000, '2143-VM4' => 2500]));

		$this->assertEquals(['gross' => 1000, 'short' => 700, 'long' => 300], array_intersect_key($debts['rows']['6K'], array_flip(['gross', 'short', 'long'])));
		$this->assertFalse($debts['rows']['6K']['isDefault']);
		$this->assertEquals(1800, $debts['rows']['VF']['short']);
		$this->assertFalse($debts['rows']['VF']['isDefault'], 'une part saisie à zéro dit que la structure a répondu');
		$this->assertEquals(['gross' => 4000, 'short' => 500, 'medium' => 1000, 'long' => 2500], array_intersect_key($debts['rows']['VM'], array_flip(['gross', 'short', 'medium', 'long'])));
		$this->assertEquals(['6U' => 700, '6V' => 300, 'VR' => 2300, 'CQ' => 0, 'CR' => 300, 'EC' => 2300, 'ED' => 3500], array_intersect_key($debts['cases'], array_flip(['6U', '6V', 'VR', 'CQ', 'CR', 'EC', 'ED'])));
		$this->assertEquals([], $debts['exceeds']);

		$exceeded = Debt2143Lib::compute($amounts, $this->getEntered(['2143-VF4' => 2000]));
		$this->assertEquals(['VF' => ['beyond' => 2000, 'gross' => 1800, 'covered' => 0]], $exceeded['exceeds']);

	}

	/**
	 * La part à un an au plus des immobilisations financières fait CQ, celle au-delà des créances de l'actif circulant
	 * CR, et les mouvements de l'exercice les renvois des prêts et des emprunts, intérêts courus exceptés.
	 */
	public function testNotes(): void {

		$amounts = Debt2143Lib::getAmounts(
			$this->getAccounts(['BF' => ['27400000' => 1000.0], 'BZ' => ['41100000' => 500.0]]),
			[
				'27400000' => ['opening' => 600.0, 'debit' => 700.0, 'credit' => 300.0],
				'16400000' => ['opening' => -5000.0, 'debit' => 1200.0, 'credit' => 8000.0],
				'16880000' => ['opening' => -40.0, 'debit' => 40.0, 'credit' => 55.0],
				'16480000' => ['opening' => -10.0, 'debit' => 10.0, 'credit' => 12.0],
				'51200000' => ['opening' => 0.0, 'debit' => 9000.0, 'credit' => 8000.0],
			],
			[]
		);

		$debts = Debt2143Lib::compute($amounts, $this->getEntered(['2143-6D3' => 400, '2143-6K3' => 100, '2143-6Y' => 250, '2143-VU' => 3000]));

		$this->assertEquals(['6W' => 700, '6X' => 300, 'VS' => 8000, 'VT' => 1200], $amounts['cases']);
		$this->assertEquals(['6D' => 1000, '6E' => 600, '6F' => 400], array_intersect_key($debts['cases'], ['6D' => TRUE, '6E' => TRUE, '6F' => TRUE]), 'une créance de l\'actif immobilisé porte ses deux échéances sous leur code');
		$this->assertEquals(600, $debts['cases']['CQ'], 'les prêts à un an au plus');
		$this->assertEquals(100, $debts['cases']['CR'], 'les créances clients au-delà d\'un an, sans les prêts');
		$this->assertEquals(['2143-6Y' => 250, '2143-VU' => 3000], array_intersect_key($debts['cases'], array_flip(Form2143_2026Lib::DEBTS_ASSOCIATES)));

	}

	public function testEmpty(): void {

		$debts = Debt2143Lib::compute(Debt2143Lib::getAmounts($this->getAccounts([]), [], []), $this->getEntered([]));

		$this->assertEquals([0], array_values(array_unique($debts['cases'])));
		$this->assertEquals([], $debts['exceeds']);

	}

	/** Les comptes de chaque case que lit la 2150, comme TaxReturnLib::compute() les rend. */
	private function getAccounts(array $accounts): array {
		return array_replace(array_fill_keys(array_keys(Form2143_2026Lib::DEBTS_BY_CASE), []), $accounts);
	}

	/** Les saisies de la 2150, comme la case à renseigner les rend, vides sauf celles données. */
	private function getEntered(array $entered): array {
		return array_replace(array_fill_keys(array_merge(Form2143_2026Lib::RECEIVABLES_ENTRIES, Form2143_2026Lib::DEBTS_ENTRIES, Form2143_2026Lib::DEBTS_ASSOCIATES), NULL), $entered);
	}

}
?>
