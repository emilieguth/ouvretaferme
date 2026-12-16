<?php
namespace asset;

/**
 * Une dépréciation ne touche pas le plan d'amortissement fiscal.
 *
 * Comptablement, une dépréciation abaisse la base amortissable de façon prospective
 * (PCG art. 214-17) : le plan repart de la valeur nette diminuée. Fiscalement, le plan n'est pas
 * modifié, l'amortissement continue de courir sur la base d'origine. L'écart entre l'annuité
 * fiscale, restée haute, et l'annuité comptable, abaissée, passe chaque année du 29 au 28 (avis
 * CNC 2006-12, sous PCG, art. 214-18) : le 28 rejoint le fiscal sans dérogatoire. Avant ce transfert,
 * l'écart allait au 145 et déduisait la dépréciation une seconde fois.
 *
 * Lancement : dev/test package=asset file=FiscalDepreciation
 */
class FiscalDepreciationTest extends AssetFixtureTest {

	public function setUp(): void {

		parent::setUp();

		// La révision compagne et la dépréciation horodatent au nom de l'utilisateur connecté ; en CLI
		// il n'y en a pas.
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	private function eAssetCreated(): Asset {

		$eAsset = new Asset([
			'createdBy' => $this->getUser(),
			'isGrant' => FALSE,
			// La dépréciation ne doit pas l'ouvrir
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'accountLabel' => '21540000',
			'accountNumber' => '215',
			'description' => 'Tracteur test dépréciation fiscale',
			'value' => 10000.0,
			'residualValue' => 0.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'acquisitionVat' => TRUE,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'status' => Asset::ONGOING,
		]);

		Asset::model()->insert($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	private function eDepreciationCreated(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): Depreciation {

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Sinistre, expertise du 12/06',
		]);

		DepreciationLib::create($eDepreciation);

		return $eDepreciation;

	}

	/**
	 * Le témoin dérogatoire reste fermé sur une dépréciation, quand les modes et les durées sont identiques des deux
	 * côtés : le transfert annuel du 29 au 28 rend au comptable l'annuité du plan d'origine (avis CNC 2006-12), et les
	 * deux plans ne divergent plus. Avant, la dépréciation l'ouvrait, et le 145 dotait l'écart qu'elle avait déjà
	 * déduit : la même perte de valeur se déduisait deux fois.
	 */
	public function testDepreciationLeavesExcessFlag(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');

		$eAsset = $this->eAssetCreated();

		$this->assertEquals(FALSE, $eAsset['isExcess'], 'la fiche n\'est pas dérogatoire par son profil');

		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 1500.0);

		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'la dépréciation ne l\'ouvre pas');

	}

	/**
	 * La valeur nette fiscale au registre, sur l'exercice qui suit la décision. 10 000 € sur 5 ans, 2 000 € par an ;
	 * 1 500 € de dépréciation au 31/12/2025 font repartir le plan de 4 500 € sur 3 ans, 1 500 € par an, et le
	 * transfert de 2026 passe 2 000 − 1 500 = 500 € du 29 au 28. Cumul au 28 : 2 000 + 2 000 + 1 500 + 500 = 6 000 €,
	 * dérogatoire nul, 29 à 1 500 − 500 = 1 000 €. La VNC vaut 10 000 − 6 000 − 1 000 = 3 000 € et la VNF
	 * 10 000 − 6 000 = 4 000 € : la dépréciation ne se retranche pas de la VNF, et rien ne la déduit une seconde fois.
	 */
	public function testFiscalNetValueDoesNotSubtractTheDepreciationTwice(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated();
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, 1500.0);

		$amortizations = AmortizationLib::getByFinancialYear($eFinancialYear2026, 'asset');
		$line = array_find($amortizations, fn($a) => $a['id'] === $eAsset['id']);

		$this->assertDiffer(NULL, $line, 'la fiche figure au registre');

		$this->assertEquals(6000.0, round($line['economic']['endFinancialYearValue'], 2), 'cumul au 28, transfert compris');
		$this->assertEquals(0.0, round($line['excess']['endFinancialYearValue'], 2), 'aucun dérogatoire');
		$this->assertEquals(1000.0, round($line['depreciation']['endFinancialYearValue'], 2), 'le 29 net du transfert');
		$this->assertEquals(500.0, round($line['depreciation']['currentFinancialYearRecovery'], 2), 'le transfert est une reprise du 29');

		$this->assertEquals(3000.0, round($line['netFinancialValue'], 2), 'la VNC retranche la dépréciation');
		$this->assertEquals(4000.0, round($line['fiscalNetValue'], 2), 'la VNF ne retranche que ce qui a été déduit');

		$this->assertEquals(
			round($line['acquisitionValue'] - $line['economic']['endFinancialYearValue'] - $line['excess']['endFinancialYearValue'], 2),
			round($line['fiscalNetValue'], 2),
			'valeur d\'origine moins les amortissements réellement déduits'
		);

	}

	private function eAsset(string $mode, float $value, int $duration, string $startDate, \Collection $cRevision = new \Collection(), bool $isExcess = TRUE, \Collection $cDepreciation = new \Collection()): Asset {

		return new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => $value, 'residualValue' => 0.0,
			'economicMode' => $mode, 'economicDuration' => $duration, 'economicDurationScale' => 'month',
			'fiscalMode' => $mode, 'fiscalDuration' => $duration, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => $startDate, 'startDate' => $startDate,
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => $isExcess, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'cAmortization' => new \Collection(), 'cRevision' => $cRevision, 'cDepreciation' => $cDepreciation,
		]);

	}

	private function eRevision(string $type, string $date, float $amortizableBase, ?int $durationOld = NULL, ?int $durationNew = NULL): Revision {

		return new Revision([
			'type' => $type,
			'depreciation' => new Depreciation(),
			'date' => $date,
			'amortizableBase' => $amortizableBase,
			'durationOld' => $durationOld,
			'durationNew' => $durationNew,
		]);

	}

	private function byYear(array $table): array {

		$byYear = [];

		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		return $byYear;

	}

	/**
	 * Le cas de référence, calculé à la main, le même que DepreciationPlanTest côté comptable.
	 * 10 000 € sur 60 mois depuis le 01/01/2024, soit 2 000 €/an. Dépréciation de 1 500 € décidée
	 * au 31/12/2025, effet au 01/01/2026 : le plan comptable repart de 4 500 € sur 36 mois, soit
	 * 1 500 €/an, quand le plan fiscal garde ses 2 000 €/an jusqu'au bout.
	 */
	public function testFiscalPlanIgnoresDepreciation(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4500.0),
		]);

		$byYear = $this->byYear(AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 60, '2024-01-01', $cRevision)));

		$this->assertEquals(2000.0, $byYear['2024']['amortizationValue'], 'exercice intact des deux côtés');
		$this->assertEquals(2000.0, $byYear['2024']['fiscalAmortizationValue'], '');

		$this->assertEquals(1500.0, $byYear['2026']['amortizationValue'], 'le plan comptable est abaissé');
		$this->assertEquals(2000.0, $byYear['2026']['fiscalAmortizationValue'], 'le plan fiscal ne l\'est pas');
		$this->assertEquals(2000.0, $byYear['2027']['fiscalAmortizationValue'], '');
		$this->assertEquals(2000.0, $byYear['2028']['fiscalAmortizationValue'], '');

	}

	/**
	 * L'écart entre les deux plans passe du 29 au 28, exercice par exercice, et son cumul vaut exactement la
	 * dépréciation : 2 000 € du plan d'origine moins 1 500 € du plan déprécié, 500 € en 2026, 2027 et 2028. Le 145 ne
	 * dote rien, puisque le comptable, transfert compris, suit le fiscal. Avant, le même écart se dotait au 145, et la
	 * dépréciation déjà déduite se déduisait une seconde fois par le dérogatoire.
	 */
	public function testGapBecomesTransfer(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4500.0),
		]);

		$cDepreciation = new \Collection([
			new Depreciation(['amount' => 1500.0, 'nonDeductible' => 0.0, 'way' => Depreciation::DOTATION, 'type' => Depreciation::NORMAL, 'date' => '2025-12-31']),
		]);

		$byYear = $this->byYear(AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 60, '2024-01-01', $cRevision, cDepreciation: $cDepreciation)));

		$this->assertEquals(0.0, $byYear['2024']['depreciationTransfer'], 'rien avant la décision');
		$this->assertEquals(0.0, $byYear['2025']['depreciationTransfer'], 'ni sur l\'exercice de la décision');

		$this->assertEquals(500.0, $byYear['2026']['depreciationTransfer'], 'puis l\'écart chaque année');
		$this->assertEquals(500.0, $byYear['2027']['depreciationTransfer'], '');
		$this->assertEquals(500.0, $byYear['2028']['depreciationTransfer'], '');

		$excessCumulated = 0.0;
		$economicCumulated = 0.0;
		$transferCumulated = 0.0;
		$fiscalCumulated = 0.0;

		foreach($byYear as $period) {
			$excessCumulated += ($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0);
			$economicCumulated += $period['amortizationValue'];
			$transferCumulated += $period['depreciationTransfer'];
			$fiscalCumulated += $period['fiscalAmortizationValue'] ?? 0;
		}

		$this->assertEquals(0.0, round($excessCumulated, 2), 'le 145 ne dote rien');
		$this->assertEquals(1500.0, round($transferCumulated, 2), 'les transferts cumulés valent la dépréciation');
		$this->assertEquals(8500.0, round($economicCumulated, 2), 'le plan comptable amortit la valeur brute moins la dépréciation');
		$this->assertEquals(10000.0, round($economicCumulated + $transferCumulated, 2), 'le 28 reçoit toute la valeur brute');
		$this->assertEquals(10000.0, round($fiscalCumulated, 2), 'le plan fiscal amortit toute la valeur brute');

	}

	/**
	 * Sans dépréciation, rien ne bouge : c'est la garantie que la correction ne réécrit pas le plan
	 * des fiches existantes, dont aucune n'est dérogatoire par ses seules dates.
	 */
	public function testPlanWithoutDepreciationIsUnchanged(): void {

		$byYear = $this->byYear(AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 60, '2024-01-01')));

		foreach(['2024', '2025', '2026', '2027', '2028'] as $year) {
			$this->assertEquals(2000.0, $byYear[$year]['amortizationValue'], 'annuité comptable de '.$year);
			$this->assertEquals(2000.0, $byYear[$year]['fiscalAmortizationValue'] ?? 0, 'annuité fiscale de '.$year);
			$this->assertEquals(0.0, $byYear[$year]['excessDotation'], 'aucun dérogatoire en '.$year);
		}

	}

	/**
	 * Le dégressif suit la même règle : son annuité se calcule sur la valeur nette restante, et
	 * c'est le compteur de dépréciation qui l'abaisse. Le plan fiscal ne le tient pas.
	 */
	public function testDegressiveFiscalPlanIgnoresDepreciation(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4000.0),
		]);

		$byYear = $this->byYear(AmortizationLib::computeTable($this->eAsset(Asset::DEGRESSIVE, 10000.0, 60, '2024-01-01', $cRevision)));

		$this->assertEquals(TRUE, $byYear['2026']['fiscalAmortizationValue'] > $byYear['2026']['amortizationValue'], 'le fiscal dote plus que le comptable');
		$this->assertEquals(TRUE, ($byYear['2026']['excessDotation'] ?? 0) > 0, 'l\'écart part en dérogatoire');

	}

}
?>
