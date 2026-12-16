<?php
namespace taxReturn;

/**
 * Les feuillets 2147 et 2148 de la 2143 (FixedAsset2143Lib) depuis des mouvements, des lignes du registre et des
 * cessions posés à la main, les ventes à l'exportation du 2146 et les cessions de reproducteurs du 2146-bis.
 * Fonctions pures, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2143FixedAsset
 */
class Form2143FixedAssetTest extends \Test {

	/** Chaque compte va sur la ligne de sa case brute au 2144, et une mise en service vire le bien en cours sans le sortir. */
	public function testAssets(): void {

		$amounts = FixedAsset2143Lib::getAssetAmounts([
			'2154' => $this->movement(20000.0, debit: 8000.0, credit: 3000.0),
			'2311' => $this->movement(0.0, debit: 5000.0, credit: 5000.0),
			'28154' => $this->movement(-12000.0, credit: 2000.0),
			'401' => $this->movement(-700.0),
		], ['2311' => 5000.0], TRUE, TRUE);

		$this->assertEquals(['start' => 20000.0, 'revaluation' => 0.0, 'increase' => 8000.0, 'transfer' => 0.0, 'decrease' => 3000.0, 'end' => 25000.0], $amounts['AP'], '2154 va sur la ligne du matériel');
		$this->assertEquals(['start' => 0.0, 'revaluation' => 0.0, 'increase' => 5000.0, 'transfer' => 5000.0, 'decrease' => 0.0, 'end' => 0.0], $amounts['AZ'], 'la mise en service est un virement et non une sortie de l\'immobilisation en cours');

		$entered = array_fill_keys([...Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS, ...Form2143_2026Lib::FIXED_ASSETS_TRANSFERS], NULL);
		$entered['2143-KW'] = 500;
		$entered['2143-VMY'] = 300;

		$assets = FixedAsset2143Lib::computeAssets($amounts, $entered);

		$this->assertEquals(['revaluation' => '2143-KW', 'transfer' => '2143-VMY'], $assets['entries']['AP'], 'les saisies de la ligne du matériel');
		$this->assertEquals(['start' => 20000, 'revaluation' => 500, 'increase' => 7500, 'transfer' => 300, 'decrease' => 2700, 'end' => 25000], $assets['rows']['AP'], 'la réévaluation sort des acquisitions et le virement saisi des sorties, la fin ne bouge pas');
		$this->assertEquals([20000, 500, 7500, 2700, 25000], [$assets['cases']['KV'], $assets['cases']['KW'], $assets['cases']['KX'], $assets['cases']['MY'], $assets['cases']['MZ']], 'les cases de la ligne du matériel');
		$this->assertEquals(FALSE, array_key_exists('NA', $assets['cases']), 'la valeur d\'origine des biens réévalués reste vide');
		$this->assertEquals([20000, 500, 12500, 2700, 25000], [$assets['cases']['LQ'], $assets['cases']['LR'], $assets['cases']['LS'], $assets['cases']['NU'], $assets['cases']['NV']], 'le total des immobilisations corporelles');
		$this->assertEquals($assets['tangible'], $assets['total'], 'sans immobilisation incorporelle ni financière, le total général égale le corporel');
		$this->assertEquals([], $assets['exceeds'], 'des saisies dans les mouvements de la ligne ne se signalent pas');

		$entered['2143-KW'] = 9000;
		$entered['2143-VMY'] = 3500;

		$assets = FixedAsset2143Lib::computeAssets($amounts, $entered);

		$this->assertEquals([
			'KX' => ['type' => 'revaluation', 'entered' => 9000, 'available' => 8000],
			'MY' => ['type' => 'transfer', 'entered' => 3500, 'available' => 3000],
		], $assets['exceeds'], 'une réévaluation plus grande que les acquisitions et un virement plus grand que les sorties se signalent sous la case qu\'ils rendent négative');
		$this->assertEquals([-1000, -500], [$assets['cases']['KX'], $assets['cases']['MY']], 'et ces cases sont bien négatives');

	}

	/** Le fonds agricole s'amortit en 28071, d'après son compte 2071 ; 2807 amortit le fonds commercial. */
	public function testAmortizationFund(): void {

		$amortizations = FixedAsset2143Lib::computeAmortizations([
			'28071000' => $this->movement(-400.0, credit: 100.0),
			'28070000' => $this->movement(-900.0),
		], [
			'dotations' => ['28071000' => 100.0],
			'transfers' => [],
		]);

		$this->assertEquals([400, 100, 0, 500], [$amortizations['cases']['RA'], $amortizations['cases']['RB'], $amortizations['cases']['RC'], $amortizations['cases']['RD']], '28071 va en fonds agricole');
		$this->assertEquals([900, 0, 0, 900], [$amortizations['cases']['PE'], $amortizations['cases']['PF'], $amortizations['cases']['PG'], $amortizations['cases']['PH']], '2807 va avec les autres immobilisations incorporelles');

	}

	/**
	 * N43-21 : le prix des cessions de reproducteurs passe de GZ à FL et leur valeur comptable de GL à GC, sans
	 * déplacer plus que la ligne qui cède ne porte.
	 */
	public function testBreedingTransfers(): void {

		$taxReturn = TaxReturnLib::compute([
			'70110000' => -30000.0,
			'75700000' => -1800.0,
			'65700000' => 1301.0,
		], FALSE, [], Form2143_2026Lib::class, TRUE, TRUE, ['HP' => 1800.0, 'HQ' => 1301.0]);

		$this->assertEquals([1800, 0, 1301, 0], [$taxReturn['cases']['FL'], $taxReturn['cases']['GZ'], $taxReturn['cases']['GC'], $taxReturn['cases']['GL']], 'le prix en FL, la valeur comptable en GC');
		$this->assertEquals([1800, 1301], [$taxReturn['cases']['HP'], $taxReturn['cases']['HQ']], 'HP et HQ les détaillent');
		$this->assertEquals(31800, $taxReturn['cases']['FY'], 'le total des produits d\'exploitation ne bouge pas');

		$taxReturn = TaxReturnLib::compute([
			'70110000' => -30000.0,
			'75700000' => -500.0,
		], FALSE, [], Form2143_2026Lib::class, TRUE, TRUE, ['HP' => 1800.0]);

		$this->assertEquals([500, 0, 500], [$taxReturn['cases']['FL'], $taxReturn['cases']['GZ'], $taxReturn['cases']['HP']], 'un prix au registre plus grand que GZ ne déplace que ce que GZ porte');
		$this->assertEquals(['HP' => 500.0], $taxReturn['transfers'], 'et le montant déplacé se lit pour le contrôle');

	}

	/** Le cadre A lit les comptes 28 : les dotations en augmentation, une ligne qui ne se boucle pas et un 2817 sont relevés. */
	public function testAmortizations(): void {

		$amortizations = FixedAsset2143Lib::computeAmortizations([
			'28154' => $this->movement(-12000.0, debit: 1500.0, credit: 2000.0),
			'2841' => $this->movement(-3000.0, credit: 1000.0),
			'28171' => $this->movement(-100.0),
			'2154' => $this->movement(20000.0),
		], [
			'dotations' => ['28154' => 2000.0],
			'transfers' => [],
		]);

		$this->assertEquals(['opening' => 12000, 'increase' => 2000, 'decrease' => 1500, 'closing' => 12500], $amortizations['rows'][ProvisionLib::TECHNICAL], '28154 amortit les installations techniques');
		$this->assertEquals(['opening' => 3000, 'increase' => 0, 'decrease' => 0, 'closing' => 4000], $amortizations['rows'][Form2143_2026Lib::BREEDING], '2841 crédité sans dotation en face');
		$this->assertEquals([Form2143_2026Lib::BREEDING => 1000.0], $amortizations['unmatched'], 'seule la ligne des reproducteurs ne se boucle pas');
		$this->assertEquals(['QG' => 1000], FixedAsset2143Lib::getAmortizationGaps($amortizations), 'l\'écart se signale sous la fin d\'exercice de sa ligne');
		$this->assertEquals(['28171'], $amortizations['improvements'], 'un amortissement des améliorations du fonds est relevé');
		$this->assertEquals(100, $amortizations['rows'][ProvisionLib::OTHER_TANGIBLE]['opening'], 'et va avec les autres immobilisations corporelles');
		$this->assertEquals([15100, 2000, 1500, 16600], [$amortizations['cases']['QP'], $amortizations['cases']['QR'], $amortizations['cases']['QS'], $amortizations['cases']['QT']], 'le total des immobilisations corporelles');
		$this->assertEquals([15100, 2000, 1500, 16600], [$amortizations['cases']['UA'], $amortizations['cases']['UB'], $amortizations['cases']['UC'], $amortizations['cases']['UD']], 'le total général');

	}

	/**
	 * Un 28 nu se lit au 2148 comme un 28 global, avec les autres immobilisations corporelles, comme au 2144 : les zéros
	 * ne départagent pas 28 et 280 (audit du 14/10/2026, confirmé le 03/11/2026).
	 */
	public function testAmortizationsBare(): void {

		$amortizations = FixedAsset2143Lib::computeAmortizations([
			'28000000' => $this->movement(-700.0),
			'28050000' => $this->movement(-300.0),
		], [
			'dotations' => [],
			'transfers' => [],
		]);

		$this->assertEquals(700, $amortizations['rows'][ProvisionLib::OTHER_TANGIBLE]['opening'], '28 nu, avec les autres corporelles');
		$this->assertEquals(300, $amortizations['rows'][ProvisionLib::INTANGIBLE]['opening'], 'un 2805 reste incorporel');

	}

	/**
	 * La fin d'exercice des lignes du 2148 se compare à la part des comptes 28 de la case du 2144 qui les reçoit, à
	 * un euro près, les deux côtés s'arrondissant chacun de leur côté (audit du 03/11/2026).
	 */
	public function testAmortizationsClosingGaps(): void {

		$amortizations = FixedAsset2143Lib::computeAmortizations([
			'28154000' => $this->movement(-12000.0),
			'28171000' => $this->movement(-400.0),
			'28180000' => $this->movement(-600.0),
		], [
			'dotations' => [],
			'transfers' => [],
		]);

		$accounts = array_fill_keys(['AC', 'AE', 'AI', 'AK', 'AM', 'AO', 'AQ', 'AS', 'AU', 'AW', 'AY'], []);
		$accounts['AQ'] = ['28154000' => -12000.4];
		$accounts['AM'] = ['28171000' => -400.0];
		$accounts['AS'] = ['28180000' => -600.0, '29180000' => -50.0];

		$this->assertEquals([], FixedAsset2143Lib::getAmortizationsClosingGaps($amortizations['rows'], $accounts), 'le 2144 reprend le 2148, AM et AS ensemble, sans les dépréciations');

		$accounts['AQ'] = ['28154000' => -10000.0];
		$accounts['AS'] = ['28180000' => -598.6];

		$this->assertEquals(['AQ' => ['amortizations' => 12000, 'balanceSheet' => 10000]], FixedAsset2143Lib::getAmortizationsClosingGaps($amortizations['rows'], $accounts), 'deux mille euros d\'écart en AQ, un euro en AS n\'en est pas un');

	}

	/** Le cadre B depuis le registre : le mode fiscal choisit la colonne, et un bien sorti reprend les dérogatoires qu'il portait. */
	public function testExcess(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$excess = FixedAsset2143Lib::computeExcess($eFinancialYear, [
			$this->amortization('2154', \asset\Asset::DEGRESSIVE, NULL, 300.0, 0.0, 900.0),
			$this->amortization('2182', \asset\Asset::LINEAR, '2026-06-30', 0.0, 50.0, 400.0),
			$this->amortization('2611', \asset\Asset::DEGRESSIVE, NULL, 120.0, 0.0, 120.0),
		]);

		$this->assertEquals([0, 300, 0, 0, 0, 0, 300], $excess['rows'][ProvisionLib::TECHNICAL], 'un bien au mode dégressif va dans les colonnes du mode dégressif');
		$this->assertEquals([0, 0, 0, 450, 0, 0, -450], $excess['rows'][ProvisionLib::OTHER_TANGIBLE], 'un bien sorti reprend la reprise de l\'exercice et ce qu\'il portait encore');
		$this->assertEquals([120, 0, 0, 0, 0, 0, 120], $excess['rows'][Form2143_2026Lib::PARTICIPATION_COSTS], 'les frais d\'acquisition de titres n\'ont qu\'une colonne de dotations');
		$this->assertEquals([0, 300, 0, 450, 0, 0, -150], [$excess['cases']['2148-G6'], $excess['cases']['G7'], $excess['cases']['G8'], $excess['cases']['G9'], $excess['cases']['H1'], $excess['cases']['H2'], $excess['cases']['H3']], 'le total des immobilisations corporelles');
		$this->assertEquals([420, 450, -30], [$excess['cases']['JK'], $excess['cases']['JL'], $excess['cases']['JM']], 'les totaux non ventilés, le mouvement net retranchant les reprises');
		$this->assertEquals(['dotation' => 420, 'recovery' => 450], $excess['total'], 'le total que le contrôle compare au compte 145');
		$this->assertEquals(FALSE, $excess['isEmpty'], 'le cadre porte des montants');

	}

	/** Le cadre C lit 481 hors 4811 : les dotations au crédit, le net en fin d'exercice. */
	public function testLoanCosts(): void {

		$loanCosts = FixedAsset2143Lib::computeLoanCosts([
			'4816' => $this->movement(900.0, credit: 300.0),
			'481' => $this->movement(100.0, debit: 50.0),
			'4811' => $this->movement(500.0),
		]);

		$this->assertEquals(['A3' => 300, 'A4' => 750], $loanCosts, '4811 reste hors du cadre');

	}

	/** Seule une vente de reproducteur avec son prix entre en HP et HQ, à sa valeur comptable. */
	public function testBreedingDisposals(): void {

		$breeding = FixedAsset2143Lib::getBreedingDisposals([
			$this->disposal('2411', \asset\Asset::SALE, 1200.0, 2000.0, 1000.0),
			$this->disposal('2411', \asset\Asset::SALE, NULL, 800.0, 200.0),
			$this->disposal('2411', \asset\Asset::LOSS, NULL, 500.0, 100.0),
			$this->disposal('2154', \asset\Asset::SALE, 3000.0, 5000.0, 4000.0),
		]);

		$this->assertEquals(['HP' => 1200.0, 'HQ' => 1000.0], $breeding['transfers'], 'le prix et la valeur comptable de la seule vente chiffrée');
		$this->assertEquals(1, count($breeding['unpriced']), 'la vente sans prix est nommée');
		$this->assertEquals('Fiche 2411', $breeding['unpriced'][0]['description'], 'sous sa description');

		$this->assertEquals(['transfers' => [], 'unpriced' => []], FixedAsset2143Lib::getBreedingDisposals([
			$this->disposal('2411', \asset\Asset::SCRAPPING, NULL, 500.0, 500.0),
		]), 'une mise au rebut reste en autres charges');

	}

	/** L'exportation saisie se déduit de la France, et un dépassement se signale sur la ligne à corriger. */
	public function testSales(): void {

		$cases = ['FC' => 5000, 'FF' => 1000, 'FI' => 0, 'FL' => 0, 'FO' => 0, 'FR' => 5800];
		$entered = array_fill_keys(array_column(Form2143_2026Lib::SALES, 1), NULL);

		$sales = TaxReturnLib::getSales2143($cases, ['2143-FB' => 1000] + $entered);

		$this->assertEquals(['france' => 4000, 'export' => 1000, 'total' => 5000], $sales['FC'], 'la France se déduit de l\'exportation');
		$this->assertEquals(['france' => 4800, 'export' => 1000, 'total' => 5800], $sales['FR'], 'la ligne des totaux, rabais compris');
		$this->assertEquals([], TaxReturnLib::getExportExceeds2143($sales), 'aucun dépassement');

		$sales = TaxReturnLib::getSales2143($cases, ['2143-FB' => 6000] + $entered);
		$this->assertEquals(['FC'], TaxReturnLib::getExportExceeds2143($sales), 'une ligne qui dépasse se signale seule, sans le total');

		$sales = TaxReturnLib::getSales2143($cases, ['2143-FB' => 4900, '2143-FE' => 1000] + $entered);
		$this->assertEquals(['FR'], TaxReturnLib::getExportExceeds2143($sales), 'le total se signale quand aucune ligne ne dépasse');

	}

	/** Les cases des feuillets 2147 et 2148 vivent sur la même page que celles de compute() : aucun code ne se répète. */
	public function testCodes(): void {

		$codes = [
			...array_merge(...array_values(Form2143_2026Lib::FIXED_ASSETS)),
			...Form2143_2026Lib::FIXED_ASSETS_TANGIBLE_TOTAL,
			...Form2143_2026Lib::FIXED_ASSETS_TOTAL,
			...array_merge(...array_values(Form2143_2026Lib::AMORTIZATIONS)),
			...array_merge(...array_values(Form2143_2026Lib::AMORTIZATIONS_SUBTOTAL_CODES)),
			...Form2143_2026Lib::AMORTIZATIONS_TOTAL,
			...array_filter(array_merge(...array_values(Form2143_2026Lib::EXCESS))),
			...array_merge(...array_values(Form2143_2026Lib::EXCESS_SUBTOTAL_CODES)),
			...Form2143_2026Lib::EXCESS_TOTAL,
			...Form2143_2026Lib::EXCESS_UNVENTILATED,
			...Form2143_2026Lib::LOAN_COSTS,
		];

		$this->assertEquals([], array_keys(array_filter(array_count_values($codes), fn(int $count) => $count > 1)), 'aucun code ne se répète entre le 2147 et le 2148');

		$cases = TaxReturnLib::compute([], formClass: Form2143_2026Lib::class)['cases'];

		$this->assertEquals([], array_values(array_intersect($codes, array_keys($cases))), 'aucun code du 2147 ni du 2148 ne reprend une case du bilan ou du résultat');

	}

	private function movement(float $opening, float $debit = 0.0, float $credit = 0.0): array {
		return ['opening' => $opening, 'debit' => $debit, 'credit' => $credit];
	}

	private function amortization(string $accountLabel, string $fiscalMode, ?string $endedDate, float $dotation, float $recovery, float $end): array {

		return [
			'asset' => new \asset\Asset([
				'accountLabel' => $accountLabel,
				'fiscalMode' => $fiscalMode,
				'endedDate' => $endedDate,
			]),
			'excess' => [
				'currentFinancialYearAmortization' => $dotation,
				'currentFinancialYearRecovery' => $recovery,
				'endFinancialYearValue' => $end,
			],
		];

	}

	private function disposal(string $accountLabel, string $disposalReason, ?float $price, float $gross, float $economic): array {

		return [
			'type' => 'asset',
			'asset' => 1,
			'accountLabel' => $accountLabel,
			'disposalReason' => $disposalReason,
			'description' => 'Fiche '.$accountLabel,
			'date' => '2026-07-01',
			'price' => $price,
			'gross' => $gross,
			'economic' => $economic,
		];

	}

}
?>
