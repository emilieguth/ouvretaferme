<?php
namespace asset;

/**
 * Ce que la valeur d'acquisition d'une fiche comprend, préparé pour son libellé (`AssetLib::prepareValueVat()`, lot
 * L32 de cession-immo) : TRUE hors taxes, FALSE toutes taxes comprises, NULL sans mention.
 *
 * Sans TVA déductible, aucune 4456 n'est passée et la classe 2 porte le TTC : la TVA non récupérable fait partie du
 * coût du bien (PCG art. 213-8). Une structure non assujettie à la date d'acquisition n'a donc rien déduit, même
 * quand sa fiche dit le contraire (`acquisitionVat`) ; assujettie, ou d'assujettissement inconnu à cette date, c'est
 * la fiche qui dit si la TVA a été déduite.
 *
 * Lancement : dev/test package=asset file=AssetValueVat
 */
class AssetValueVatTest extends AssetFixtureTest {

	/** L'historique de la TVA commence ici : une acquisition antérieure a un assujettissement inconnu */
	const HISTORY_FROM = '2024-01-01';

	public function testValueVatOnExistingAsset(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setDecor($accountingMode, $hasVat) === FALSE) {
				return;
			}

			foreach([TRUE, FALSE, NULL] as $acquisitionVat) {

				$label = $this->describe($accountingMode, $hasVat).', fiche '.var_export($acquisitionVat, TRUE);

				$eAsset = new Asset(['id' => 1, 'acquisitionDate' => '2025-03-01', 'acquisitionVat' => $acquisitionVat]);
				AssetLib::prepareValueVat($this->eStructure, $eAsset);

				$this->assertEquals($hasVat ? $acquisitionVat : FALSE, $eAsset['isValueExcludingVat'], $label.' : à une date connue de l\'historique');

				$eAsset = new Asset(['id' => 1, 'acquisitionDate' => '2020-03-01', 'acquisitionVat' => $acquisitionVat]);
				AssetLib::prepareValueVat($this->eStructure, $eAsset);

				$this->assertEquals($acquisitionVat, $eAsset['isValueExcludingVat'], $label.' : avant l\'historique, la fiche décide');

			}

		});

	}

	public function testValueVatWithoutDate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setDecor($accountingMode, $hasVat) === FALSE) {
				return;
			}

			foreach([TRUE, FALSE, NULL] as $acquisitionVat) {

				$label = $this->describe($accountingMode, $hasVat).', fiche '.var_export($acquisitionVat, TRUE);

				$eAsset = new Asset(['id' => 1, 'acquisitionDate' => NULL, 'acquisitionVat' => $acquisitionVat]);
				AssetLib::prepareValueVat($this->eStructure, $eAsset);

				$this->assertEquals($hasVat ? $acquisitionVat : FALSE, $eAsset['isValueExcludingVat'], $label.' : sans date, l\'exercice décide');

				$eStructureUnknown = clone $this->eStructure;
				$eStructureUnknown['eFinancialYear'] = new \financialYear\FinancialYear(['startDate' => '2020-01-01', 'endDate' => '2020-12-31']);

				$eAsset = new Asset(['id' => 1, 'acquisitionDate' => NULL, 'acquisitionVat' => $acquisitionVat]);
				AssetLib::prepareValueVat($eStructureUnknown, $eAsset);

				$this->assertEquals($acquisitionVat, $eAsset['isValueExcludingVat'], $label.' : sans date, un exercice d\'assujettissement inconnu laisse la fiche décider');

				$eStructureStraddling = clone $this->eStructure;
				$eStructureStraddling['eFinancialYear'] = new \financialYear\FinancialYear(['startDate' => '2023-07-01', 'endDate' => '2024-06-30']);

				$eAsset = new Asset(['id' => 1, 'acquisitionDate' => NULL, 'acquisitionVat' => $acquisitionVat]);
				AssetLib::prepareValueVat($eStructureStraddling, $eAsset);

				$this->assertEquals($hasVat ? $acquisitionVat : FALSE, $eAsset['isValueExcludingVat'], $label.' : sans date, un exercice qui commence avant l\'historique prend la réponse de sa fin');

			}

		});

	}

	/**
	 * Les tranches que lit la saisie (`ConfigurationLib::getHasVatTimeline()`) disent la même chose que
	 * l'assujettissement à une date (`AssetLib::getHasVatAtAcquisition()`) : inconnu avant l'historique, la réponse
	 * de l'historique ensuite.
	 */
	public function testHasVatTimeline(): void {

		$this->setClock('2026-06-15 12:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setDecor($accountingMode, $hasVat) === FALSE) {
				return;
			}

			$label = $this->describe($accountingMode, $hasVat);

			$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($this->eStructure, 'hasVat');

			$this->assertEquals([
				['from' => NULL, 'hasVat' => NULL],
				['from' => self::HISTORY_FROM, 'hasVat' => $hasVat],
			], \structure\ConfigurationLib::getHasVatTimeline($this->eStructure, $cConfigurationHistory), $label.' : une tranche inconnue, puis celle de l\'historique');

			$this->assertEquals(NULL, AssetLib::getHasVatAtAcquisition($this->eStructure, '2020-03-01', $cConfigurationHistory), $label.' : avant l\'historique');
			$this->assertEquals($hasVat, AssetLib::getHasVatAtAcquisition($this->eStructure, self::HISTORY_FROM, $cConfigurationHistory), $label.' : au premier jour de l\'historique');
			$this->assertEquals($hasVat, AssetLib::getHasVatAtAcquisition($this->eStructure, '2025-03-01', $cConfigurationHistory), $label.' : dans l\'historique');

		});

	}

	/**
	 * Sans assujettissement à la date d'achat, la fiche enregistre qu'aucune TVA n'a été déduite, quelle que soit la
	 * réponse postée, ou son absence quand l'écran ne pose pas la question (`Asset::acquisitionVat.notSubject`).
	 */
	public function testAcquisitionVatNotSubject(): void {

		$this->setClock('2026-06-15 12:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setDecor($accountingMode, $hasVat) === FALSE) {
				return;
			}

			foreach(['1' => TRUE, '0' => FALSE, '' => NULL] as $posted => $acquisitionVat) {

				$label = $this->describe($accountingMode, $hasVat).', réponse '.var_export($acquisitionVat, TRUE);

				$eAsset = new Asset();
				$eAsset->build(['acquisitionDate', 'acquisitionVat'], ['acquisitionDate' => '2025-03-01', 'acquisitionVat' => (string)$posted]);

				$this->assertEquals($hasVat ? $acquisitionVat : FALSE, $eAsset['acquisitionVat'], $label.' : dans l\'historique');

				$eAsset = new Asset();
				$eAsset->build(['acquisitionDate', 'acquisitionVat'], ['acquisitionDate' => '2020-03-01', 'acquisitionVat' => (string)$posted]);

				$this->assertEquals($acquisitionVat, $eAsset['acquisitionVat'], $label.' : avant l\'historique, la réponse reste');

			}

			$eAsset = new Asset();
			$eAsset->build(['acquisitionDate', 'acquisitionVat'], ['acquisitionDate' => '2025-03-01']);

			$this->assertEquals($hasVat ? NULL : FALSE, $eAsset['acquisitionVat'], $this->describe($accountingMode, $hasVat).' : question non posée');

		});

	}

	/**
	 * L'exercice ouvert prend la tenue du cas, et l'historique pose l'assujettissement à partir de HISTORY_FROM. Sans
	 * build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
	 */
	private function setDecor(string $accountingMode, bool $hasVat): bool {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return FALSE;
		}

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, self::HISTORY_FROM);

		return TRUE;

	}

	private function describe(string $accountingMode, bool $hasVat): string {
		return $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
	}

}
