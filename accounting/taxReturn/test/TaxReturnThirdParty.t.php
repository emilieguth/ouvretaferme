<?php
namespace taxReturn;

/**
 * La liasse range-t-elle les comptes collectifs de tiers (401, 404, 411) tiers par tiers, comme le bilan
 * (BalanceSheetLib::getSupplierCustomerBalances()), et non par le solde de leur numéro ?
 *
 * Sur F5, un numéro par cas pour qu'aucun ne lise les écritures d'un autre ni celles du décor : les trois
 * liasses lisent les cases du numéro (`accounts`), et le bilan sert de témoin sur chacun. Les cas en 2027
 * portent une ouverture de trésorerie, en une ligne sans tiers, que le bilan répartit d'après 2026. Le
 * dernier pose l'écriture datée hors de son exercice, que le bilan lit par exercice et la liasse par
 * dates : l'écart est un solde sans tiers.
 *
 * Lancement : dev/test package=taxReturn file=TaxReturnThirdParty
 */
class TaxReturnThirdPartyTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Une ouverture de trésorerie, en une ligne sans tiers, garde le fournisseur débiteur à l'actif. */
	public function testCashOpening(): void {

		$label = '40100091';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyX, -500.0);
		$this->insert('2026', $label, $eThirdPartyY, 300.0);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -200.0, isOpening: TRUE);

		$this->assertSupplier('2026', $label, -500.0, 300.0);
		$this->assertSupplier('2027', $label, -500.0, 300.0);

	}

	/** Une ouverture qui s'écarte de la clôture laisse un solde sans tiers. */
	public function testOpeningGap(): void {

		$label = '40100092';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyX, -500.0);
		$this->insert('2026', $label, $eThirdPartyY, 300.0);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -230.0, isOpening: TRUE);

		$this->assertSupplier('2027', $label, -530.0, 300.0);

	}

	/**
	 * Une écriture datée hors de son exercice est lue par le bilan et par les soldes de la liasse sur
	 * l'exercice qui la porte : sa dette y reste au tiers, sans résidu, et l'exercice de sa date ne la
	 * voit pas.
	 */
	public function testDateOutOfFinancialYear(): void {

		$label = '40100093';
		[$eThirdPartyX] = $this->createThirdParties(1);

		$this->insert('2026', $label, $eThirdPartyX, -50.0, date: '2027-03-15');

		$this->assertSupplier('2026', $label, -50.0, NULL);
		$this->assertEquals(-50.0, array_sum($this->getThirdPartyBalances('2026', $label)), 'la somme du numéro est son solde en 2026, l\'exercice qui porte l\'écriture');

		$eFinancialYear = $this->financialYearByYear('2027');
		$this->assertEquals(FALSE, array_key_exists($label, TaxReturnLib::getThirdPartyBalances($eFinancialYear, TaxReturnLib::getBalances($eFinancialYear))), 'l\'exercice 2027, qui couvre sa date, ne lit pas le numéro');

	}

	/** Deux clients de sens opposés dont le solde du numéro est nul restent une créance et une dette. */
	public function testNullBalance(): void {

		$label = '41100094';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2027', $label, $eThirdPartyX, 80.0);
		$this->insert('2027', $label, $eThirdPartyY, -80.0);

		$accounts = $this->getTaxReturns('2027')[TaxReturnLib::FORM_2139]['accounts'];

		$this->assertEquals([80.0, -80.0], [$accounts['BC'][$label], $accounts['CL'][$label]]);

	}

	/**
	 * L'actif et le passif grandissent du même montant, et rien d'autre ne change : l'écart entre les deux
	 * totaux est celui que la liasse porte sans les tiers.
	 */
	public function testBalanced(): void {

		$label = '41100095';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2027', $label, $eThirdPartyX, 120.0);
		$this->insert('2027', $label, $eThirdPartyY, -45.5);

		$eFinancialYear = $this->financialYearByYear('2027');
		$balances = TaxReturnLib::getBalances($eFinancialYear);
		$thirdPartyBalances = TaxReturnLib::getThirdPartyBalances($eFinancialYear, $balances);

		foreach([Form2139_2026Lib::class, Form2033_2026Lib::class, Form2143_2026Lib::class] as $formClass) {

			$before = TaxReturnLib::compute($balances, formClass: $formClass)['amounts'];
			$after = TaxReturnLib::compute($balances, formClass: $formClass, thirdPartyBalances: $thirdPartyBalances)['amounts'];

			$increase = round($after[$formClass::TOTAL_LIABILITIES] - $before[$formClass::TOTAL_LIABILITIES], 2);

			$this->assertEquals(TRUE, $increase >= 45.5, 'les tiers créditeurs entrent au passif');
			$this->assertEquals($increase, round($after[$formClass::TOTAL_ASSETS] - $before[$formClass::TOTAL_ASSETS], 2), 'et l\'actif grandit d\'autant');

		}

	}

	/**
	 * Le bilan dit le sens de chaque numéro du décor, et la liasse le lit : pour chacun, ses soldes
	 * débiteurs et créditeurs sont ceux de BalanceSheetLib::getSupplierCustomerBalances().
	 */
	public function testMatchesBalanceSheet(): void {

		$label = '40100096';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2027', $label, $eThirdPartyX, -70.0);
		$this->insert('2027', $label, $eThirdPartyY, 20.0);

		$eFinancialYear = $this->financialYearByYear('2027');

		$expected = [];

		foreach(\overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear) as $eOperation) {

			if(in_array(mb_substr($eOperation['accountLabel'], 0, 3), \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES, TRUE)) {

				$amount = round($eOperation['amount'], 2);
				$sense = ($amount > 0) ? 0 : 1;

				$expected[$eOperation['accountLabel']] ??= [0.0, 0.0];
				$expected[$eOperation['accountLabel']][$sense] += $amount;

			}

		}

		$this->assertEquals(TRUE, array_key_exists($label, $expected), 'le décor du test porte un numéro collectif');

		$expected = array_map(fn($senses) => array_values(array_filter(array_map(fn($amount) => round($amount, 2), $senses), fn($amount) => $amount !== 0.0)), $expected);
		$received = array_filter(TaxReturnLib::getThirdPartyBalances($eFinancialYear, TaxReturnLib::getBalances($eFinancialYear)), fn($amounts) => $amounts !== []);

		ksort($expected, SORT_STRING);
		ksort($received, SORT_STRING);

		$this->assertEquals($expected, $received);

	}

	/** Les deux sens d'un fournisseur dans les trois liasses, et ses soldes dans le bilan. */
	private function assertSupplier(string $year, string $label, float $credit, ?float $debit): void {

		$taxReturns = $this->getTaxReturns($year);

		foreach([
			TaxReturnLib::FORM_2139 => ['CK', 'BE'],
			TaxReturnLib::FORM_2065_2033 => ['166', '072'],
			TaxReturnLib::FORM_2143 => ['DT', 'CD'],
		] as $form => [$creditCase, $debitCase]) {

			$accounts = $taxReturns[$form]['accounts'];

			$this->assertEquals($credit, $accounts[$creditCase][$label], 'la dette de '.$label.' en '.$creditCase.' ('.$year.')');
			$this->assertEquals($debit, $accounts[$debitCase][$label] ?? NULL, 'la créance de '.$label.' en '.$debitCase.' ('.$year.')');

		}

	}

	private function getThirdPartyBalances(string $year, string $label): array {

		$eFinancialYear = $this->financialYearByYear($year);

		return TaxReturnLib::getThirdPartyBalances($eFinancialYear, TaxReturnLib::getBalances($eFinancialYear))[$label];

	}

	private function getTaxReturns(string $year): array {

		$eFinancialYear = $this->financialYearByYear($year);
		$hasVat = \structure\ConfigurationLib::getHasVatByDate($this->eStructure, $eFinancialYear['startDate']);

		// L'identité de la liasse lit le nom et le SIRET de la structure
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		return [
			TaxReturnLib::FORM_2139 => TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, $ancillary)['taxReturn'],
			TaxReturnLib::FORM_2065_2033 => TaxReturnLib::getData2033($eStructure, $eFinancialYear, $hasVat)['taxReturn'],
			TaxReturnLib::FORM_2143 => TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, $ancillary)['taxReturn'],
		];

	}

	private function createThirdParties(int $number): array {

		$thirdParties = [];

		for($i = 0; $i < $number; $i++) {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du décor '.uniqid(),
			]);

			// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$thirdParties[] = $eThirdParty;

		}

		return $thirdParties;

	}

	/**
	 * Une ligne seule, débit si le montant est positif. Insertion directe : build() ne construit pas
	 * isOpening, que seule l'ouverture pose. Le bilan par tiers ne lit que les comptes collectifs, une
	 * contrepartie n'y changerait rien.
	 */
	private function insert(string $year, string $label, \thirdParty\ThirdParty $eThirdParty, float $amount, bool $isOpening = FALSE, ?string $date = NULL): void {

		$eFinancialYear = $this->financialYearByYear($year);
		$class = mb_substr($label, 0, 3);

		$date ??= $isOpening ? $eFinancialYear['startDate'] : $year.'-06-15';

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'account' => \account\AccountLib::askByClass($class),
			'accountNumber' => $class,
			'accountLabel' => $label,
			'thirdParty' => $eThirdParty,
			'date' => $date,
			'documentDate' => $date,
			'paymentDate' => NULL,
			'description' => 'Ligne du décor ('.$label.')',
			'document' => 'Décor '.$label,
			'amount' => abs($amount),
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'hash' => \journal\OperationLib::generateHash($isOpening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE),
			'isOpening' => $isOpening,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

}
?>
