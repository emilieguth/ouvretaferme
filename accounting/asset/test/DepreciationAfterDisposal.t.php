<?php
namespace asset;

/**
 * Pas de dépréciation datée du jour de la sortie d'un bien ni d'après (chantier cession-immo, lot L14).
 *
 * À la date de cession, la dépréciation se solde (PCG art. 1212-29) ; après elle, le bien n'est plus à
 * l'actif, et aucune clôture ne le teste plus (PCG art. 214-15). La reprise de sortie ne porte donc que
 * la provision des clôtures précédentes, comme dans l'exemple du BOI-BIC-PROV-50-20140416 § 80 : un titre
 * de 1 000 €, déprécié de 300 € à la clôture 2025, puis de 100 € de plus à la saisie de 2026, vendu
 * 800 € le 30/06/2026, reprend 300 € à la sortie, et la dotation de 2026 n'existe plus.
 *
 * Décor : F1, celui de `SaleFixtureTest`, 2025 clos.
 *
 * Lancement : dev/test package=asset file=DepreciationAfterDisposal
 */
class DepreciationAfterDisposalTest extends SaleFixtureTest {

	private const VALUE = 1000.0;
	private const PRICE = 800.0;
	private const DEPRECIATION_CLOSED = 300.0;
	private const DEPRECIATION_YEAR = 100.0;

	// ----- La cession -----

	public function testEachRegimeDisposalDeletesTheDepreciationOfTheYear(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYearClosed) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche et ses dépréciations se posent en comptabilité complète : le livre des recettes refuse la
			// dépréciation (`Depreciation::acceptWrite()`).
			$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = $this->createTitle();
			$this->createDepreciation($eAsset, $eFinancialYearClosed, self::DEPRECIATION_CLOSED);
			$this->createDepreciation($eAsset, $this->eFinancialYear(), self::DEPRECIATION_YEAR);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			if($isAccounting) {

				$cOperationSimulated = AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->titleInput(), simulate: TRUE);

				$this->assertEquals(self::DEPRECIATION_CLOSED, (float)$this->findByClass($cOperationSimulated, '7866')['amount'], $regime.' : le panneau ne reprend que la provision de 2025');
				$this->assertEquals(2, DepreciationLib::countByAsset($eAsset), $regime.' : la simulation ne supprime rien');

			}

			AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: $isAccounting);

			$cDepreciation = DepreciationLib::getByAsset($eAsset);

			$this->assertEquals(
				[[$eFinancialYearClosed['endDate'], self::DEPRECIATION_CLOSED]],
				array_values($cDepreciation->makeArray(fn($e) => [$e['date'], (float)$e['amount']])),
				$regime.' : la dotation de 2026, datée après la sortie, est supprimée'
			);

			if($isAccounting) {

				$this->assertEquals([
					'29710000 '.\journal\Operation::DEBIT.' 300.00',
					'78660000 '.\journal\Operation::CREDIT.' 300.00',
				], $this->describeDepreciationEntries($eAsset), $regime.' : la sortie solde les 300 € de 2025, rien de plus');

			}

		});

	}

	/**
	 * Un bien amortissable déprécié à la saisie de 2026 : la dotation a ouvert un segment de plan. La sortie
	 * supprime les deux ensemble, sans quoi le plan de la fiche sortie repartirait d'une base abaissée par un
	 * mouvement qui n'existe plus. La dotation ne fait plus entrer la fiche dans le dérogatoire : le transfert
	 * annuel au 28 rend au comptable l'annuité du plan d'origine (avis CNC 2006-12), et la fiche reste hors du
	 * dérogatoire avant comme après la sortie.
	 */
	public function testDisposalDeletesTheRevisionAndTheExcessOfTheYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$this->createDepreciation($eAsset, $this->eFinancialYear(), self::DEPRECIATION_YEAR);

		$this->assertEquals(1, $this->countDepreciationRevisions($eAsset), 'la dotation de 2026 ouvre un segment de plan');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'sans faire entrer la fiche dans le dérogatoire');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(['thirdParty' => (string)$this->eThirdParty()['id']]), sale: TRUE);

		$this->assertEquals(0, DepreciationLib::countByAsset($eAsset), 'la dotation de 2026 est supprimée');
		$this->assertEquals(0, $this->countDepreciationRevisions($eAsset), 'avec le segment qu\'elle avait ouvert');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'et la fiche sortie n\'est plus en dérogatoire');

	}

	/**
	 * Le titre cédé à moitié, déprécié de 300 € à la saisie de 2026 seulement : la part conservée, restée à
	 * l'actif, garde sa moitié de la dotation de l'année, et la fiche d'origine n'en porte plus rien. La
	 * sortie ne reprend rien, aucune clôture précédente n'ayant déprécié le titre.
	 */
	public function testPartialDisposalKeepsTheKeptShareOfTheYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle();
		$this->createDepreciation($eAsset, $this->eFinancialYear(), 300.0);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(['disposedValue' => '500']), sale: TRUE);

		$this->assertEquals(0, DepreciationLib::countByAsset($eAsset), 'la fiche d\'origine ne porte plus la dotation de 2026');
		$this->assertEquals([], $this->describeDepreciationEntries($eAsset), 'et la sortie ne reprend rien');

		$cDepreciationKept = DepreciationLib::getByAsset($this->getKept($eAsset));

		$this->assertEquals(
			[[$this->eFinancialYear()['endDate'], 150.0]],
			array_values($cDepreciationKept->makeArray(fn($e) => [$e['date'], (float)$e['amount']])),
			'la part conservée garde sa moitié de la dotation de 2026'
		);

	}

	// ----- La saisie sur la fiche -----

	public function testDepreciationIsRefusedFromTheDisposalDate(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		$eAsset = $this->createTitle();
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$disposed = 'asset\\Depreciation::amount.disposed';

		foreach([Depreciation::DOTATION, Depreciation::RECOVERY] as $way) {

			$this->assertEquals($disposed, $this->getBuildRefusal($eAsset, $this->eFinancialYear(), $this->eFinancialYear()['endDate'], $way), $way.' : refusée à la clôture de l\'exercice de la sortie');
			$this->assertEquals($disposed, $this->getBuildRefusal($eAsset, $this->eFinancialYear(), self::ENDED_DATE, $way), $way.' : refusée le jour même de la sortie');
			$this->assertEquals(NULL, $this->getBuildRefusal($eAsset, $eFinancialYearClosed, $eFinancialYearClosed['endDate'], $way), $way.' : acceptée à une clôture d\'avant la sortie');

		}

		$eAssetLoaded = AssetLib::getById($eAsset['id']);
		$eAssetLoaded['recoverableAmount'] = 100.0;

		$this->assertEquals(FALSE, $eAssetLoaded->acceptRecover(), 'la fiche sortie ne propose plus de reprise');

	}

	public function testDepreciationIsAcceptedOnTheKeptPartAndAtTheEndOfThePlan(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle();
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(['disposedValue' => '500']), sale: TRUE);

		$this->assertEquals(NULL, $this->getBuildRefusal($this->getKept($eAsset), $this->eFinancialYear(), $this->eFinancialYear()['endDate'], Depreciation::DOTATION), 'la part conservée se déprécie à la clôture');

		$eAssetEnded = $this->createTitle();

		// Sans build() : le décor pose la fin d'un plan, datée comme une sortie, qu'aucun formulaire ne saisit.
		Asset::model()->update($eAssetEnded, ['status' => Asset::ENDED, 'endedDate' => self::ENDED_DATE]);

		$this->assertEquals(NULL, $this->getBuildRefusal($eAssetEnded, $this->eFinancialYear(), $this->eFinancialYear()['endDate'], Depreciation::DOTATION), 'une fiche au bout de son plan reste à l\'actif');

	}

	// ----- Le décor -----

	private function getFinancialYearClosed(): \financialYear\FinancialYear {

		if($this->requireDecor() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty(), 'l\'exercice 2025 sur la structure '.static::STRUCTURE) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		return $eFinancialYearClosed;

	}

	private function createTitle(): Asset {

		return $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '271',
			'accountLabel' => \account\AccountLabelLib::pad('271'),
			'description' => 'Titres 271',
			'value' => self::VALUE,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

	}

	private function titleInput(array $values = []): array {

		return $this->input($values + [
			'amountSold' => (string)self::PRICE,
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

	private function createDepreciation(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): void {

		// Sans build() : le formulaire de dépréciation borne le montant par la valeur à la clôture, que le décor
		// pose lui-même, et l'exercice clos qu'il vise n'accepte plus de saisie.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Décor',
		]));

	}

	/** Le refus de la saisie, l'élément posé comme le posent les pages `depreciation` et `recovery`. */
	private function getBuildRefusal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $date, string $way): ?string {

		$eAssetLoaded = AssetLib::getById($eAsset['id']);
		$eAssetLoaded['recoverableAmount'] = 100.0;

		$eDepreciation = new Depreciation([
			'asset' => $eAssetLoaded,
			'financialYear' => $eFinancialYear,
			'date' => $date,
			'way' => $way,
		]);

		return $this->getRefusal(function() use($eDepreciation) {

			$fw = new \FailWatch();

			$eDepreciation->build(['amount', 'type', 'reason'], [
				'amount' => '10',
				'type' => Depreciation::NORMAL,
				'reason' => 'Test',
			]);

			$fw->validate();

		});

	}

	private function countDepreciationRevisions(Asset $eAsset): int {

		return Revision::model()
			->whereAsset($eAsset)
			->whereType(Revision::DEPRECIATION)
			->count();

	}

	private function getKept(Asset $eAsset): Asset {

		return Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset)
			->get();

	}

	/** Les lignes du 29 et du 78 rattachées à la fiche : la dépréciation et sa reprise. */
	private function describeDepreciationEntries(Asset $eAsset): array {

		$entries = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection()
			->find(fn($e) => \account\AccountLabelLib::isFromClasses($e['operation']['accountLabel'], ['29', '78']))
			->makeArray(fn($e) => $e['operation']['accountLabel'].' '.$e['operation']['type'].' '.number_format((float)$e['operation']['amount'], 2, '.', ''));

		sort($entries);

		return array_values($entries);

	}

}
?>
