<?php
namespace asset;

/**
 * Deux plans que l'écran lit et que leur calcul ne posait pas.
 *
 * La période de sortie d'un plan dégressif (`AmortizationLib::computeTable()`) porte le taux linéaire et le taux
 * dégressif du plan, que la fiche affiche à côté du taux retenu (`AssetUi`).
 *
 * Une subvention dont la reprise de l'exercice est déjà écrite, par la cession d'un bien qu'elle finance datée de
 * l'exercice suivant (`AssetLib::amortizeBeforeDisposal()`), garde à l'aperçu de clôture son plan, sans écriture à
 * passer (`AmortizationLib::simulateGrants()`), et l'écran de clôture ne l'annonce pas (`RegisterUi::listGrantsForClosing()`).
 *
 * Sur F5 : 2025 clos, 2026 et 2027 ouverts.
 *
 * Lancement : dev/test package=asset file=DisposalRatesRecoveredGrant
 */
class DisposalRatesRecoveredGrantTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** 6 000 en dégressif sur 60 mois, mis en service le 01/01/2024 et repris en 2025, vendu le 30/06/2027. */
	public function testDegressiveDisposalPeriodKeepsRates(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2025'), [
			'value' => 6000.0,
			'economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE,
			'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01',
		]);

		$plan = $this->findPeriod(AmortizationLib::computeTable($eAsset), '2027-01-01');

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 1000.0], simulate: FALSE);

		$disposal = $this->findPeriod(AmortizationLib::computeTable(AssetLib::getById($eAsset['id'])), '2027-01-01');

		$this->assertEquals(
			[$plan['linearRate'], $plan['degressiveRate'], $plan['rate']],
			[$disposal['linearRate'] ?? NULL, $disposal['degressiveRate'] ?? NULL, $disposal['rate']],
			'la période de sortie garde les taux du plan'
		);

	}

	/**
	 * Une subvention de 1 200 qui finance un bien de 1 200 sur cinq ans, mis en service le 01/01/2026, vendu le
	 * 30/06/2027 avant la clôture de 2026 : la cession écrit la reprise de 2026, et l'aperçu de la clôture de 2026
	 * garde le plan de la subvention, sans écriture.
	 */
	public function testRecoveredGrantKeepsItsTable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAssetGrant = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000']);
		$eAsset = self::asset($eFinancialYear);

		// Par le Lib : c'est lui qui initialise la part déjà reprise
		AllocationLib::create(new Allocation([
			'grant' => $eAssetGrant,
			'asset' => $eAsset,
			'amount' => 1200.0,
			'createdBy' => $this->getUser(),
		]));

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 500.0], simulate: FALSE);

		$this->assertTrue(AllocationLib::hasClosingRecoveryIn(AssetLib::getById($eAssetGrant['id']), $eFinancialYear), 'la cession a écrit la reprise de 2026');

		$cAssetGrant = AssetLib::getGrantsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAssetGrant));
		AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrant);

		$eAssetGrantSimulated = $cAssetGrant->first();
		$period = $this->findPeriod($eAssetGrantSimulated['table'], '2026-01-01');

		$this->assertEquals(
			[TRUE, 240.0, 0, []],
			[$eAssetGrantSimulated['isRecovered'], round($period['amortizationValue'], 2), $eAssetGrantSimulated['operations']->count(), $eAssetGrantSimulated['closingPeriod']],
			'la subvention garde son plan de 2026, sans écriture à passer ni période à annoncer'
		);

		// Une subvention sans reprise écrite annonce la période de son plan, celle que la clôture écrit
		$eAssetGrantOther = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000']);

		$cAssetGrantOther = AssetLib::getGrantsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAssetGrantOther));
		AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrantOther);

		$eAssetGrantOtherSimulated = $cAssetGrantOther->first();

		$this->assertEquals(
			[FALSE, $this->findPeriod($eAssetGrantOtherSimulated['table'], '2026-01-01'), 2],
			[$eAssetGrantOtherSimulated['isRecovered'], $eAssetGrantOtherSimulated['closingPeriod'], $eAssetGrantOtherSimulated['operations']->count()],
			'la subvention sans reprise écrite annonce sa période de 2026 et ses deux écritures'
		);

	}

	/**
	 * Les requêtes de l'aperçu de clôture (`ClosingLib::getChecksData()`) à 1, 3 et 6 subventions, dont celle reprise
	 * par la cession de `testRecoveredGrantKeepsItsTable()`. Chaque subvention de plus coûte le même nombre de requêtes,
	 * sans le double calcul de son plan (`simulateGrants()`, une lecture de ses affectations de moins).
	 */
	public function testClosingQueriesPerGrant(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAssetGrant = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000']);
		$eAsset = self::asset($eFinancialYear);

		AllocationLib::create(new Allocation([
			'grant' => $eAssetGrant,
			'asset' => $eAsset,
			'amount' => 1200.0,
			'createdBy' => $this->getUser(),
		]));

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 500.0], simulate: FALSE);

		$count = function(int $added) use($eFinancialYear): int {

			for($i = 0; $i < $added; $i++) {
				self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000']);
			}

			$eFinancialYearRead = $this->findFinancialYearByYear('2026');

			return $this->countQueries(fn() => \financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYearRead));

		};

		// Le premier passage charge les réglages de la structure et du plan comptable, que les suivants trouvent en mémoire
		$count(0);

		$queriesOne = $count(0);
		$queriesThree = $count(2);
		$queriesSix = $count(3);

		$this->assertEquals(
			[3, 3],
			[($queriesThree - $queriesOne) / 2, ($queriesSix - $queriesThree) / 3],
			'trois requêtes par subvention de plus, de 3 à 6 comme de 1 à 3 ('.$queriesOne.', '.$queriesThree.', '.$queriesSix.')'
		);

	}

	private function findPeriod(array $table, string $start): array {

		foreach($table as $period) {
			if($period['financialYear']['startDate'] === $start) {
				return $period;
			}
		}

		$this->assertTrue(FALSE, 'le tableau a une ligne ouverte le '.$start);

		return [];

	}

}
?>
