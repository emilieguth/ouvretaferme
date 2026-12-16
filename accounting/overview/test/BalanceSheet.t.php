<?php
namespace overview;

/**
 * Tests d'intégration du bilan comptable (BalanceSheetLib::getData) sur F5 (`FixtureLib`), dont
 * l'exercice 2025 est clos sur six pièces du décor (capital, une immobilisation amortie, un apport en
 * compte courant d'associé, achats, ventes, dotation), et 2026 ouvert sur son à-nouveau, résultat non
 * affecté. Les valeurs attendues chiffrent ces pièces.
 *
 * L'immobilisation acquise en 2025 est reprise en à-nouveau en 2026 : un bilan qui cumulerait les
 * immobilisations depuis l'origine la compterait deux fois, ce que montre la lecture de 2026.
 *
 * Le test tourne dans la tenue du décor de F5, la trésorerie, et ne la fait pas varier : le bilan
 * ne la lit pas.
 *
 * Lancement : dev/test package=overview file=BalanceSheet
 */
class BalanceSheetTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Exercice de référence */
	const YEAR = '2025';
	/** Exercice suivant (pour la continuité clôture/ouverture) */
	const NEXT_YEAR = '2026';
	/** Tolérance d'arrondi sur la continuité de l'actif (centimes : net AssetLib vs net OD Bilan) */
	const CONTINUITY_TOLERANCE = 0.50;

	// Valeurs de l'exercice 2025 du décor. Mettre à NULL pour ignorer une assertion donnée.
	const EXPECTED_ACTIF = 26000.00; // immobilisation nette 10 000 + banque 16 000
	const EXPECTED_PASSIF = 26000.00;
	const EXPECTED_IMMO_NET = 10000.00;
	const EXPECTED_CAPITAUX = 23000.00; // capitaux propres : capital 20 000 + résultat, le compte courant d'associé étant une dette
	const EXPECTED_RESULTAT = 3000.00; // ventes 9 000 - achats 4 000 - dotation 2 000
	// Concordance immos ↔ grand-livre (exercice clos) : soldes des comptes 2xx / 28x
	const EXPECTED_IMMO_BRUT = 12000.00;
	const EXPECTED_IMMO_AMORT = 2000.00;

	/**
	 * Total net d'un ensemble de catégories, à partir des totaux calculés par getData.
	 * On s'appuie sur $totals (recalculé en fin de formatOperations sur les classes à 3 chiffres,
	 * après merge des immos et injection du résultat) — c'est ce que l'UI affiche.
	 */
	private function netTotal(array $totals, array $categories): float {

		$total = 0.0;

		foreach($categories as $category) {
			$total += $totals[$category]['currentNet'];
		}

		return round($total, 2);

	}

	/**
	 * Invariant fondamental : sur l'exercice de référence, Total Actif net == Total Passif net.
	 * C'est l'invariant qui a sauté lors du double comptage des immobilisations (fenêtre vs cumul).
	 */
	public function testBilanEquilibre(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[, $totals] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE);

		$actif = $this->netTotal($totals, ['fixedAssets', 'currentAssets']);
		$passif = $this->netTotal($totals, ['equity', 'provisions', 'debts']);

		$this->assertEquals($actif, $passif, 'Bilan '.self::YEAR.' équilibré (actif net == passif net)');

	}

	/**
	 * Continuité : le bilan d'ouverture de l'exercice N+1 (à-nouveau) reproduit la clôture de N.
	 *
	 * - Actif : égalité (tolérance d'arrondi) — toujours vrai, l'actif se reporte tel quel.
	 * - Passif : selon que le résultat N est AFFECTÉ ou non, l'ouverture intègre ou exclut le report
	 *   à nouveau. Les deux états sont comptablement valides, donc l'écart ouverture/clôture vaut soit
	 *   ~0 (affecté), soit ~|résultat N| (non affecté). On tolère les deux ; tout autre écart = vraie
	 *   anomalie d'à-nouveau.
	 */
	public function testContinuiteOuvertureCloture(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eFinancialYearNext = $this->financialYearByYear(self::NEXT_YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[, $totalsCloture] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE);
		[, $totalsOuverture] = BalanceSheetLib::getData($eFinancialYearNext, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$actifCloture = $this->netTotal($totalsCloture, ['fixedAssets', 'currentAssets']);
		$actifOuverture = $this->netTotal($totalsOuverture, ['fixedAssets', 'currentAssets']);

		$this->assertTrue(
			abs($actifCloture - $actifOuverture) <= self::CONTINUITY_TOLERANCE,
			'Actif : ouverture '.self::NEXT_YEAR.' ('.$actifOuverture.') ≈ clôture '.self::YEAR.' ('.$actifCloture.')'
		);

		$passifCloture = $this->netTotal($totalsCloture, ['equity', 'provisions', 'debts']);
		$passifOuverture = $this->netTotal($totalsOuverture, ['equity', 'provisions', 'debts']);
		$result = IncomeStatementLib::computeResult($eFinancialYear);

		$ecart = abs($passifOuverture - $passifCloture);

		$this->assertTrue(
			$ecart <= self::CONTINUITY_TOLERANCE
				or abs($ecart - abs($result)) <= self::CONTINUITY_TOLERANCE,
			'Passif : ouverture '.self::NEXT_YEAR.' ('.$passifOuverture.') == clôture '.self::YEAR.' ('.$passifCloture.') à l\'affectation du résultat '.self::YEAR.' près'
		);

	}

	/**
	 * Valeurs ancrées : verrouille les totaux connus de l'exercice de référence.
	 * Détecte une erreur qui décalerait actif ET passif de la même façon (invisible à l'équilibre seul).
	 */
	public function testValeursConnues(): void {

		if(self::EXPECTED_ACTIF === NULL) {
			$this->assertPass(); // valeurs non renseignées : rien à vérifier pour l'instant
			return;
		}

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[$balanceSheetData, $totals] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE);

		$immoNet = round($totals['fixedAssets']['currentNet'], 2);
		$capitaux = round($totals['equity']['currentNet'], 2);
		$actif = $this->netTotal($totals, ['fixedAssets', 'currentAssets']);
		$passif = $this->netTotal($totals, ['equity', 'provisions', 'debts']);

		$resultat = round(
			($balanceSheetData['equity'][\account\AccountSetting::PROFIT_RESULT_CLASS]['currentNet'] ?? 0)
			+ ($balanceSheetData['equity'][\account\AccountSetting::LOSS_RESULT_CLASS]['currentNet'] ?? 0),
			2
		);

		$this->assertEquals((float)self::EXPECTED_ACTIF, $actif, 'Total actif net '.self::YEAR);
		$this->assertEquals((float)self::EXPECTED_PASSIF, $passif, 'Total passif net '.self::YEAR);

		if(self::EXPECTED_IMMO_NET !== NULL) {
			$this->assertEquals((float)self::EXPECTED_IMMO_NET, $immoNet, 'Immobilisations nettes '.self::YEAR);
		}
		if(self::EXPECTED_CAPITAUX !== NULL) {
			$this->assertEquals((float)self::EXPECTED_CAPITAUX, $capitaux, 'Capitaux propres '.self::YEAR);
		}
		if(self::EXPECTED_RESULTAT !== NULL) {
			$this->assertEquals((float)self::EXPECTED_RESULTAT, $resultat, 'Résultat '.self::YEAR);
		}

	}

	/**
	 * Le second exercice est le seul où la fenêtre et le cumul depuis l'origine se séparent : son
	 * à-nouveau reprend l'immobilisation de 2025, qu'une lecture en cumul compterait une seconde fois.
	 */
	public function testSecondExerciceSansDoubleComptage(): void {

		$eFinancialYearNext = $this->financialYearByYear(self::NEXT_YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[, $totals] = BalanceSheetLib::getData($eFinancialYearNext, $eEmpty, isDetailed: FALSE);

		$actif = $this->netTotal($totals, ['fixedAssets', 'currentAssets']);
		$passif = $this->netTotal($totals, ['equity', 'provisions', 'debts']);

		$this->assertEquals($actif, $passif, 'Bilan '.self::NEXT_YEAR.' équilibré (actif net == passif net)');
		$this->assertEquals((float)self::EXPECTED_IMMO_NET, round($totals['fixedAssets']['currentNet'], 2), 'Immobilisations nettes '.self::NEXT_YEAR.', reprises une fois');
		$this->assertEquals((float)self::EXPECTED_ACTIF, $actif, 'Total actif net '.self::NEXT_YEAR.', celui de la clôture '.self::YEAR);

	}

	/**
	 * Concordance immos ↔ grand-livre (exercice CLOS). Doctrine : le bilan tombe sur la balance
	 * des comptes. Sur un exercice clôturé, AssetLib::getDataForBalanceSheet lit le journal ; on
	 * vérifie qu'il reproduit à l'euro près les soldes des comptes 2xx (brut) et 28x (amort),
	 * SOMME PAR CLASSE comprise — le mapping 28xx→2xx (Asset.l.php) ne doit pas droper un
	 * amortissement dont la classe brut serait absente de la fenêtre.
	 *
	 * Réservé au clos : sur un exercice OUVERT, l'écart registre/journal = dotation de l'année
	 * non encore écriturée (écriture d'inventaire passée à la clôture), ce qui est normal.
	 */
	public function testConcordanceImmoGrandLivre(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		if($this->assertDecorPresent($eFinancialYear->isClosed(), 'l\'exercice '.self::YEAR.' clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$assetData = \asset\AssetLib::getDataForBalanceSheet($eFinancialYear, new \financialYear\FinancialYear(), isOpening: FALSE);

		$brutRegistre = 0.0;
		$amortRegistre = 0.0;
		foreach($assetData as $line) {
			$brutRegistre += $line['currentBrut'];
			$amortRegistre += $line['currentDepreciation'];
		}
		$brutRegistre = round($brutRegistre, 2);
		$amortRegistre = round($amortRegistre, 2);

		[$brutLedger, $amortLedger] = $this->immoLedgerTotals($eFinancialYear);

		$this->assertEquals($brutLedger, $brutRegistre, 'Immo brut : registre AssetLib == soldes comptes 2xx');
		$this->assertEquals($amortLedger, $amortRegistre, 'Immo amort : registre AssetLib == soldes comptes 28x');

		if(self::EXPECTED_IMMO_BRUT !== NULL) {
			$this->assertEquals((float)self::EXPECTED_IMMO_BRUT, $brutLedger, 'Immo brut figé '.self::YEAR);
		}
		if(self::EXPECTED_IMMO_AMORT !== NULL) {
			$this->assertEquals((float)self::EXPECTED_IMMO_AMORT, $amortLedger, 'Immo amort figé '.self::YEAR);
		}

	}

	/**
	 * Soldes du grand-livre, lus indépendamment d'AssetLib (sans groupement par classe), sur la
	 * fenêtre de l'exercice : brut = comptes 2xx hors 28x (débiteur), amort = comptes 28x (créditeur).
	 */
	private function immoLedgerTotals(\financialYear\FinancialYear $eFinancialYear): array {

		$cBrut = \journal\Operation::model()
			->select(['amount' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float')])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			->getCollection();

		$brut = 0.0;
		foreach($cBrut as $eLine) {
			$brut += (float)$eLine['amount'];
		}

		$cAmort = \journal\Operation::model()
			->select(['amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float')])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			->getCollection();

		$amort = 0.0;
		foreach($cAmort as $eLine) {
			$amort += (float)$eLine['amount'];
		}

		return [round($brut, 2), round($amort, 2)];
	}

}
?>
