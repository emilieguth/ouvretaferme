<?php
namespace asset;

/**
 * Les deux bornes que la date de reprise pose à une fiche.
 *
 * - La sortie ne se date pas avant la reprise (`Asset::endedDate.beforeResume`) : la fiche n'a pas de plan avant
 *   cette date, où son cumul repris s'arrête, et la sortie doterait en négatif la période qui sépare les deux dates.
 * - À la création, un bien mis en service dans un exercice clôturé exige une date de reprise
 *   (`Asset::startDate.closed`) : la clôture a écrit les dotations sans lui, et il sortirait sans l'annuité de cet
 *   exercice. Le livre des recettes n'écrit aucune dotation et ne propose pas la reprise : il n'exige rien. Une fiche
 *   existante reste modifiable telle qu'elle a été saisie.
 *
 * Sur F5, exercice 2025 clos, 2026 et 2027 ouverts et jamais clôturés.
 *
 * Lancement : dev/test package=asset file=ResumeDateGuard
 */
class ResumeDateGuardTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Mise en service en 2023, reprise au 01/01/2027 : une sortie au 30/06/2026, dans un exercice ouvert, est refusée ;
	 * le jour même de la reprise est admis.
	 */
	public function testDisposalBeforeResumeIsRefused(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		if($this->assertDecorPresent($this->isOpenNeverClosed($eFinancialYear) and $this->isOpenNeverClosed($eFinancialYearNext), 'les exercices 2026 et 2027 ouverts et jamais clôturés sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eFinancialYearNext) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : le livre des recettes ne propose pas la reprise.
			$this->setRegimes([$eFinancialYear, $eFinancialYearNext], \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2027'), [
				'value' => 1200.0,
				'acquisitionDate' => '2023-01-01',
				'startDate' => '2023-01-01',
				'resumeDate' => '2027-01-01',
			]);

			$this->setRegimes([$eFinancialYear, $eFinancialYearNext], $accountingMode, $hasVat);

			$this->assertEquals(
				'asset\\Asset::endedDate.beforeResume',
				$this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->scrapInput('2026-06-30'), simulate: FALSE)),
				$regime.' : une sortie datée avant la reprise est refusée, par un message rattaché au champ'
			);

			$this->assertEquals(0, \journal\OperationAsset::model()->whereAsset($eAsset)->count(), $regime.' : la sortie refusée n\'écrit rien');

			$this->assertEquals(
				NULL,
				$this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->scrapInput('2027-01-01'), simulate: FALSE)),
				$regime.' : une sortie datée du jour de la reprise est admise'
			);

		});

	}

	/** Une fiche sans reprise sort à toute date d'un exercice ouvert. */
	public function testDisposalWithoutResumeIsAccepted(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($this->isOpenNeverClosed($eFinancialYear), 'l\'exercice 2026 ouvert et jamais clôturé sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0]);

		$this->assertEquals(NULL, $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->scrapInput('2026-06-30'), simulate: FALSE)), 'la fiche sans reprise sort');

	}

	/**
	 * Mise en service le 01/03/2025, dans l'exercice clôturé : la création sans date de reprise est refusée en
	 * comptabilité complète, admise au livre des recettes.
	 */
	public function testStartInClosedYearRequiresResume(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty() and $eFinancialYearClosed['status'] === \financialYear\FinancialYear::CLOSE, 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegimes([$eFinancialYear], $accountingMode, $hasVat);

			$fw = $this->build(['acquisitionDate' => '2025-03-01', 'startDate' => '2025-03-01']);

			$this->assertEquals(
				$accountingMode === \financialYear\FinancialYear::ACCOUNTING,
				$fw->has('Asset::startDate.closed'),
				$regime.' : sans reprise, la mise en service dans l\'exercice clôturé est refusée en comptabilité complète, admise au livre des recettes'
			);

		});

	}

	/** Les témoins de la création : avec la reprise, en service dans un exercice ouvert, ou sans plan d'amortissement. */
	public function testStartInClosedYearAcceptedCases(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')['status'] === \financialYear\FinancialYear::CLOSE, 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->setRegimes([$eFinancialYear], \financialYear\FinancialYear::ACCOUNTING, TRUE);

		$fw = $this->build(['acquisitionDate' => '2025-03-01', 'startDate' => '2025-03-01', 'resumeDate' => '2026-01-01']);
		$this->assertFalse($fw->has('Asset::startDate.closed'), 'avec la reprise au 01/01/2026, la fiche est admise');
		$this->assertTrue($fw->ok(), 'et rien d\'autre ne la refuse : '.$fw);

		$fw = $this->build(['acquisitionDate' => '2026-03-01', 'startDate' => '2026-03-01']);
		$this->assertTrue($fw->ok(), 'mise en service dans l\'exercice ouvert, la fiche est admise sans reprise : '.$fw);

		$fw = $this->build([
			'accountNumber' => '211',
			'accountLabel' => '21100000',
			'acquisitionDate' => '2025-03-01',
			'startDate' => '2025-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);
		$this->assertFalse($fw->has('Asset::startDate.closed'), 'un terrain, sans plan d\'amortissement, est admis sans reprise');

	}

	/**
	 * La transformation d'une immobilisation en cours n'a pas de reprise dans le formulaire (`RegisterUi`) : sa
	 * mise en service dans l'exercice clos ne tombe pas sur `startDate.closed`, un message qui renverrait à un bloc
	 * absent, mais sur le refus de la date d'acquisition à la création (`InProgressTest::testRejectClosedFinancialYear()`).
	 */
	public function testInProgressTransformationIsNotAskedForResume(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')['status'] === \financialYear\FinancialYear::CLOSE, 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->setRegimes([$eFinancialYear], \financialYear\FinancialYear::ACCOUNTING, TRUE);

		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;

		$input = $this->getInput(['acquisitionDate' => '2025-03-01', 'startDate' => '2025-03-01']);

		// L'élément de la page de création porte l'immobilisation en cours lue par son identifiant
		// (`getCreateElement()`, asset/page/index.p.php) : l'étape ne lit que sa présence
		$eAsset = new Asset(['eAssetInProgress' => new Asset(['id' => 1])]);

		$fw = new \FailWatch();
		$eAsset->build(AssetLib::getPropertiesCreate(), $input);

		$this->assertFalse($fw->has('Asset::startDate.closed'), 'la transformation ne demande pas de reprise : '.$fw);

		$eAsset = new Asset(['eAssetInProgress' => new Asset()]);

		$fw = new \FailWatch();
		$eAsset->build(AssetLib::getPropertiesCreate(), $input);

		$this->assertTrue($fw->has('Asset::startDate.closed'), 'témoin, la création seule la demande');

	}

	/** Une fiche existante, en service dans l'exercice clôturé sans reprise, reste modifiable. */
	public function testExistingAssetStaysUpdatable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')['status'] === \financialYear\FinancialYear::CLOSE, 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setRegimes([$eFinancialYear], \financialYear\FinancialYear::ACCOUNTING, TRUE);

		\structure\Structure::getConnected()['eFinancialYear'] = $this->findFinancialYearByYear('2026');

		$input = $this->getInput(['acquisitionDate' => '2025-03-01', 'startDate' => '2025-03-01']);

		// Sans build() : la fiche saisie avant que la création exige la reprise, que `startDate.closed` refuse désormais
		$eAsset = new Asset($input + [
			'resumeDate' => NULL,
			'isGrant' => FALSE,
			'status' => Asset::ONGOING,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'createdBy' => $this->getUser(),
		]);
		unset($eAsset['economicDurationScale'], $eAsset['fiscalDurationScale']);
		AssetLib::create($eAsset);

		$eAsset = AssetLib::getById($eAsset['id']);

		$fw = new \FailWatch();

		$eAsset->build(AssetLib::getPropertiesUpdate(), ['description' => 'Décor modifié'] + $input);

		$this->assertFalse($fw->has('Asset::startDate.closed'), 'la modification ne refuse pas la fiche existante : '.$fw);

	}

	/** La saisie du formulaire de création, construite sur l'exercice 2026 comme sur le web, et ce qu'elle refuse. */
	private function build(array $input): \FailWatch {

		$eStructure = \structure\Structure::getConnected();
		$eStructure['eFinancialYear'] = $this->findFinancialYearByYear('2026');

		$fw = new \FailWatch();

		new Asset()->build(AssetLib::getPropertiesCreate(), $this->getInput($input));

		return $fw;

	}

	/** La saisie de `AssetFixtureTest::asset()`, sans reprise. */
	private function getInput(array $input): array {

		return $input + [
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'acquisitionVat' => TRUE,
			'value' => 1200.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'fiscalMode' => Asset::LINEAR,
			'description' => 'Décor',
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
		];

	}

	private function scrapInput(string $endedDate): array {

		return [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $endedDate,
		];

	}

	private function isOpenNeverClosed(\financialYear\FinancialYear $eFinancialYear): bool {

		return ($eFinancialYear->notEmpty() and $eFinancialYear['status'] === \financialYear\FinancialYear::OPEN and $eFinancialYear->hasClosed() === FALSE);

	}

	/** Le refus que la sortie lève, NULL quand elle passe, comme `SaleFixtureTest::getRefusal()`. */
	private function getRefusal(\Closure $write): ?string {

		try {
			$write();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			return is_string($fail) ? $fail : $fail->getLast();
		}

		return NULL;

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `ClosingDisposalNetValueTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	private function setRegimes(array $financialYears, string $accountingMode, bool $hasVat): void {

		foreach($financialYears as $eFinancialYear) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
			\financialYear\FinancialYear::model()->update($eFinancialYear, [
				'accountingMode' => $accountingMode,
				'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
			]);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $financialYears[0]['startDate']);

	}

}
?>
