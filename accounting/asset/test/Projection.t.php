<?php
namespace asset;

/**
 * La simulation des amortissements (chantier cession-immo, lot L12) : les dotations des six exercices
 * qui partent de l'exercice consulté, pour les immobilisations à l'actif à sa clôture.
 *
 * Chaque montant se juge contre le plan de la fiche (`computeTable()`), où la dotation enregistrée
 * remplace l'annuité, et `hasProjection()`, qui décide de l'entrée du menu, contre la simulation
 * calculée : les deux disent la même chose dans chaque cas.
 *
 * Décor : F1, à l'engagement, 2026 et 2027 ouverts, sans fiche d'immobilisation (`SaleFixtureTest`).
 * Les exercices 2028 à 2031 sont fabriqués par `getNextFinancialYearForPlan()`.
 *
 * Lancement : dev/test package=asset file=Projection
 */
class ProjectionTest extends SaleFixtureTest {

	private const ACCOUNT_LABEL = '21540000';

	private function getProjection(\financialYear\FinancialYear $eFinancialYear): array {

		return AmortizationLib::getProjection($eFinancialYear, AmortizationLib::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);

	}

	/** Les montants d'une fiche dans la simulation, NULL quand elle n'y figure pas. */
	private function getAmounts(array $projection, Asset $eAsset): ?array {

		foreach($projection['accounts'] as $account) {

			if($account['cAsset']->offsetExists($eAsset['id'])) {
				return $account['cAsset'][$eAsset['id']]['projection'];
			}

		}

		return NULL;

	}

	/** Le plan de la fiche, ramené aux exercices de la simulation. */
	private function getPlan(array $projection, Asset $eAsset): array {

		$starts = array_map(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['startDate'], $projection['periods']);
		$amounts = array_fill(0, count($starts), 0.0);

		foreach(AmortizationLib::computeTable(AssetLib::getById($eAsset['id'])) as $period) {

			$index = array_search($period['financialYear']['startDate'], $starts, TRUE);

			if($index !== FALSE) {
				$amounts[$index] = round($amounts[$index] + $period['amortizationValue'], 2);
			}

		}

		return $amounts;

	}

	/** La dotation économique enregistrée pour la fiche sur l'exercice. */
	private function getBooked(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return round((float)Amortization::model()
			->select(['amount'])
			->whereAsset($eAsset)
			->whereFinancialYear($eFinancialYear)
			->whereType(Amortization::ECONOMIC)
			->getCollection()
			->sum('amount'), 2);

	}

	/** Le menu ne s'affiche que s'il y a quelque chose à montrer, et la page refuse sinon. */
	private function assertMenuMatchesProjection(\financialYear\FinancialYear $eFinancialYear, string $case): void {

		$projection = $this->getProjection($eFinancialYear);

		$this->assertEquals(
			($projection['accounts'] !== []),
			AmortizationLib::hasProjection($eFinancialYear),
			$case.' : l\'entrée du menu suit la simulation calculée'
		);

	}

	public function testPeriodsStartFromTheFinancialYearAndLastSixYears(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertEquals(
			['2026-01-01', '2027-01-01', '2028-01-01', '2029-01-01', '2030-01-01', '2031-01-01'],
			array_map(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['startDate'], $projection['periods']),
			'l\'exercice consulté, l\'exercice 2027 ouvert, puis quatre exercices de douze mois'
		);

		$this->assertEquals([], $projection['accounts'], 'sans fiche, aucun compte');
		$this->assertFalse(AmortizationLib::hasProjection($this->eFinancialYear()), 'sans fiche, ni menu ni page');

	}

	public function testLinearFollowsThePlan(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 240.0, 0.0], $this->getAmounts($projection, $eAsset), '1 200 € sur cinq ans à partir du 1er janvier 2026');
		$this->assertEquals($this->getPlan($projection, $eAsset), $this->getAmounts($projection, $eAsset), 'les montants sont ceux du plan de la fiche');
		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 240.0, 0.0], $projection['totals'], 'le total des dotations');
		$this->assertEquals([self::ACCOUNT_LABEL], array_column($projection['accounts'], 'accountLabel'), 'un compte par numéro de compte entier');
		$this->assertFalse($projection['hasExcess'], 'aucun dérogatoire');
		$this->assertFalse($projection['isBeforeResume'], 'aucune reprise');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'linéaire');

	}

	public function testDisposedDuringTheFinancialYearKeepsItsBookedAmountOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(), sale: TRUE);

		$projection = $this->getProjection($this->eFinancialYear());
		$amounts = $this->getAmounts($projection, $eAsset);
		$booked = $this->getBooked($eAsset, $this->eFinancialYear());

		$this->assertTrue($booked > 0.0, 'la sortie a doté la fiche jusqu\'au '.self::ENDED_DATE.', sinon le test ne démontre rien');
		$this->assertEquals([$booked, 0.0, 0.0, 0.0, 0.0, 0.0], $amounts, 'la dotation de la sortie, puis plus rien');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'sortie pendant l\'exercice');

	}

	public function testAcquiredInTheFinancialYearAndStartedAfterIt(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2026-10-01', 'startDate' => '2027-01-01']);
		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertEquals([0.0, 240.0, 240.0, 240.0, 240.0, 240.0], $this->getAmounts($projection, $eAsset), 'acquise en 2026 et mise en service en 2027, la fiche est en place et s\'amortit à partir de 2027');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'mise en service après l\'exercice');

	}

	public function testAcquiredAfterTheCloseIsAbsent(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearPrevious = $this->financialYearByYear('2025');

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2026-02-01', 'startDate' => '2026-02-01']);

		$this->assertEquals(NULL, $this->getAmounts($this->getProjection($eFinancialYearPrevious), $eAsset), 'aucune acquisition à venir n\'est supposée');
		$this->assertTrue($this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset) !== NULL, 'la fiche entre dans la simulation de l\'exercice de son acquisition');

		$this->assertMenuMatchesProjection($eFinancialYearPrevious, 'acquise après la clôture');

	}

	public function testWithoutAcquisitionDateFallsBackOnTheStartDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		// Sans build() : la saisie refuse une date d'achat vide, que portent les fiches posées avant ce
		// champ et que le parc garde.
		$eAsset['acquisitionDate'] = NULL;
		AssetLib::update($eAsset, ['acquisitionDate']);

		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 240.0, 0.0], $this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset), 'la mise en service tient lieu de date d\'achat');

	}

	public function testWhatDoesNotAmortizeIsAbsent(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetWithout = $this->createAsset(input: ['economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT, 'description' => 'Sans amortissement']);
		$eAssetLand = $this->createAsset(input: ['accountNumber' => '211', 'accountLabel' => '21100000', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT, 'description' => 'Terrain']);

		$eAssetWaiting = $this->createAsset(input: ['description' => 'En cours']);
		$eAssetResidual = $this->createAsset(input: ['residualValue' => 1200.0, 'description' => 'Valeur résiduelle entière']);

		// Sans build() : une immobilisation en cours naît d'une écriture au 23, que la saisie d'une
		// fiche ne pose pas.
		$eAssetWaiting['status'] = Asset::WAITING;
		AssetLib::update($eAssetWaiting, ['status']);

		// Sans build() : le formulaire de création ne saisit pas de subvention, le test la pose entière.
		$eAssetGrant = new Asset([
			'accountNumber' => '131',
			'accountLabel' => \account\AccountLabelLib::pad('131'),
			'value' => 1200.0,
			'residualValue' => 0.0,
			'description' => 'Subvention',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => TRUE,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $this->eFinancialYear()['startDate'],
			'startDate' => $this->eFinancialYear()['startDate'],
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);
		AssetLib::create($eAssetGrant);

		$projection = $this->getProjection($this->eFinancialYear());

		foreach([[$eAssetWithout, 'une fiche sans amortissement'], [$eAssetLand, 'un terrain'], [$eAssetWaiting, 'une immobilisation en cours'], [$eAssetGrant, 'une subvention'], [$eAssetResidual, 'une fiche sans base à amortir']] as [$eAsset, $case]) {
			$this->assertEquals(NULL, $this->getAmounts($projection, $eAsset), $case.' n\'est pas dans la simulation');
		}

		$this->assertEquals([], $projection['accounts'], 'aucun compte');
		$this->assertFalse(AmortizationLib::hasProjection($this->eFinancialYear()), 'ni menu ni page');

	}

	public function testCashReceiptsHasNoProjection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createAsset();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$this->assertEquals(
				$accountingMode === \financialYear\FinancialYear::ACCOUNTING,
				AmortizationLib::hasProjection($this->eFinancialYear()),
				$accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : au livre des recettes, aucune dotation ne s\'enregistre'
			);

		});

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);

	}

	/**
	 * La dotation enregistrée fait foi, et une révision de durée est prospective (PCG art. 214-14) : la
	 * clôture de 2026 fige sa colonne, la révision de 2027 ne déplace que les suivantes.
	 */
	public function testClosingFixesTheYearAndARevisionMovesTheNextOnes(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::amortizeAll($this->eFinancialYear());

		$booked = $this->getBooked($eAsset, $this->eFinancialYear());
		$before = $this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset);

		$this->assertEquals(240.0, $booked, 'la clôture dote l\'annuité');
		$this->assertEquals($booked, $before[0], 'la colonne de l\'exercice est la dotation enregistrée');

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-06-30');
		$eAssetRevised = AssetLib::getById($eAsset['id']);

		$eRevision = new Revision([
			'asset' => $eAssetRevised,
			'type' => Revision::DURATION,
			'date' => $eFinancialYearNext['startDate'],
			'financialYear' => $eFinancialYearNext,
			'amortizableBase' => RevisionLib::getAmortizableBaseAt($eAssetRevised, $eFinancialYearNext),
			'durationOld' => (int)$eAssetRevised['economicDuration'],
		]);

		$fw = new \FailWatch();
		$eRevision->build(RevisionLib::getPropertiesCreate(), ['durationNew' => '36', 'reason' => 'Usure plus rapide']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('révision refusée : '.json_encode($fw->get())));

		RevisionLib::create($eRevision);

		$after = $this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset);

		$this->assertEquals($before[0], $after[0], 'la révision ne touche pas l\'exercice clos');
		$this->assertEquals([480.0, 480.0, 0.0, 0.0, 0.0], array_slice($after, 1), 'les 960 € restants sur les deux ans qui restent');

	}

	public function testExcessIsFlaggedAndNotSummed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['fiscalDuration' => 36, 'isExcess' => TRUE]);
		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertTrue(AssetLib::getById($eAsset['id'])['isExcess'], 'la fiche porte un dérogatoire, sinon le test ne démontre rien');
		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 240.0, 0.0], $this->getAmounts($projection, $eAsset), 'seul l\'amortissement économique est simulé');
		$this->assertTrue($projection['hasExcess'], 'la simulation dit que le dérogatoire n\'y est pas');

	}

	/**
	 * Un exercice antérieur à la reprise : le cumul repris est un bloc sans répartition par exercice,
	 * la dotation de l'exercice n'est pas dans la fiche.
	 */
	public function testFinancialYearBeforeTheResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearPrevious = $this->financialYearByYear('2025');

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 480.0]);
		$projection = $this->getProjection($eFinancialYearPrevious);

		$this->assertTrue($projection['isBeforeResume'], 'l\'exercice 2025 précède la reprise du 1er janvier 2026');
		$this->assertEquals('2026-01-01', $projection['resumeDate'], 'la date de la reprise');
		$this->assertEquals(array_slice($this->getPlan($projection, $eAsset), 1), array_slice($this->getAmounts($projection, $eAsset), 1), 'les exercices suivants restent calculés');

		$this->assertMenuMatchesProjection($eFinancialYearPrevious, 'exercice antérieur à la reprise');

		// La page 6 du dossier de gestion simule depuis l'exercice qui suit, pour les biens en place à
		// la clôture de celui qu'elle présente : la reprise est alors atteinte.
		$this->assertFalse(
			AmortizationLib::getProjection($this->eFinancialYear(), AmortizationLib::PROJECTION_FINANCIAL_YEARS - 1, $eFinancialYearPrevious['endDate'])['isBeforeResume'],
			'depuis l\'exercice de la reprise, la simulation ne la précède plus'
		);

	}

	/** Une reprise en cours d'exercice compte depuis l'ouverture de l'exercice, pas depuis sa clôture. */
	public function testResumeDuringTheFinancialYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 480.0]);

		// Sans build() : la saisie n'accepte qu'une reprise au premier jour d'un exercice ouvert, mais
		// la simulation lit la fiche et non la saisie. Une colonne de l'exercice en partie hors de la
		// fiche ne s'affiche jamais sans le dire, quel que soit le chemin qui a posé la date.
		$eAsset['resumeDate'] = '2026-06-01';
		AssetLib::update($eAsset, ['resumeDate']);

		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertTrue($projection['isBeforeResume'], 'la reprise est postérieure à l\'ouverture de l\'exercice');
		$this->assertEquals('2026-06-01', $projection['resumeDate'], 'la date de la reprise');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'reprise pendant l\'exercice');

	}

	public function testResumeOnTheFirstDayIsNotBefore(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createAsset(input: ['acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 480.0]);
		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertFalse($projection['isBeforeResume'], 'une reprise au premier jour laisse l\'exercice entier dans la fiche');
		$this->assertEquals([240.0, 240.0, 240.0, 0.0, 0.0, 0.0], $projection['totals'], 'les 720 € restants sur les trois ans qui restent');

	}

	/** Une fiche reprise après la fin nominale de son plan solde dans l'exercice de reprise le reste que son cumul laisse. */
	public function testResumedAfterThePlanEndKeepsItsRemainder(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2021-01-01', 'startDate' => '2021-01-01', 'resumeDate' => '2026-01-01']);

		$this->assertTrue($eAsset['endDate'] < $this->eFinancialYear()['startDate'], 'le plan nominal finit avant l\'exercice');
		$this->assertEquals(1200.0, $eAsset['economicAmortization'], 'la création reprend le cumul du plan, qui couvre la base');
		$this->assertFalse(AmortizationLib::hasProjection($this->eFinancialYear()), 'un plan achevé et repris en entier n\'a plus rien à doter');
		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'reprise après la fin du plan, sans reste');

		// Sans build() : la création recalcule le cumul repris d'après le plan, alors qu'un cumul
		// déclaré peut s'en écarter (`AssetLib::getResumedWithRemainder()`), et c'est son reste que
		// l'exercice de reprise solde.
		$eAsset['economicAmortization'] = 900.0;
		AssetLib::update($eAsset, ['economicAmortization']);

		$this->assertTrue(AmortizationLib::hasProjection($this->eFinancialYear()), 'le reste à amortir ouvre la simulation');

		$projection = $this->getProjection($this->eFinancialYear());

		$this->assertEquals([300.0, 0.0, 0.0, 0.0, 0.0, 0.0], $this->getAmounts($projection, $eAsset), 'les 300 € restants sur l\'exercice de reprise');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'reprise après la fin du plan, avec un reste');

	}

	/** Une dépréciation qui ramène la valeur nette à zéro éteint le plan, et le reste du cumul repris n'a plus rien à doter. */
	public function testDepreciatedAfterThePlanEndHasNothingLeft(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2021-01-01', 'startDate' => '2021-01-01', 'resumeDate' => '2026-01-01']);

		// Sans build() : la création recalcule le cumul repris d'après le plan, alors qu'un cumul
		// déclaré peut s'en écarter (`AssetLib::getResumedWithRemainder()`).
		$eAsset['economicAmortization'] = 900.0;
		AssetLib::update($eAsset, ['economicAmortization']);

		// Sans passer par la dépréciation : seule sa révision, qui fixe la base du segment, entre
		// dans le plan, et le test la veut à zéro.
		RevisionLib::create(new Revision([
			'asset' => $eAsset,
			'type' => Revision::DEPRECIATION,
			'date' => $this->eFinancialYear()['startDate'],
			'financialYear' => $this->eFinancialYear(),
			'amortizableBase' => 0.0,
		]));

		$this->assertEquals(NULL, $this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset), 'la fiche n\'est pas dans la simulation');
		$this->assertFalse(AmortizationLib::hasProjection($this->eFinancialYear()), 'ni menu ni page');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'reprise après la fin du plan, dépréciée en entier');

	}

	/** Un compte qui ne s'amortit pas reste hors de la simulation, même saisi avec un mode d'amortissement. */
	public function testLandWithALinearModeIsAbsent(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['accountNumber' => '211', 'accountLabel' => '21100000', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT, 'description' => 'Terrain']);

		// Sans build() : la saisie refuse un mode d'amortissement sur un terrain, alors qu'une fiche
		// importée ou antérieure à cette règle peut en porter un.
		$eAsset['economicMode'] = Asset::LINEAR;
		$eAsset['fiscalMode'] = Asset::LINEAR;
		AssetLib::update($eAsset, ['economicMode', 'fiscalMode']);

		$this->assertEquals(NULL, $this->getAmounts($this->getProjection($this->eFinancialYear()), $eAsset), 'le terrain n\'est pas dans la simulation');
		$this->assertFalse(AmortizationLib::hasProjection($this->eFinancialYear()), 'ni menu ni page');

		$this->assertMenuMatchesProjection($this->eFinancialYear(), 'terrain en linéaire');

	}

	/** L'exercice où mène une reprise : le sien au premier jour, le suivant en cours d'exercice, aucun au-delà des exercices créés. */
	public function testFinancialYearResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertEquals($this->financialYearByYear('2026')['id'], AmortizationLib::getFinancialYearResume('2026-01-01')['id'], 'une reprise au premier jour mène à son exercice');
		$this->assertEquals($this->financialYearByYear('2027')['id'], AmortizationLib::getFinancialYearResume('2026-06-01')['id'], 'une reprise en cours d\'exercice mène au suivant');
		$this->assertTrue(AmortizationLib::getFinancialYearResume('2027-06-01')->empty(), 'sans exercice suivant, aucun');
		$this->assertTrue(AmortizationLib::getFinancialYearResume('2035-01-01')->empty(), 'hors des exercices, aucun');

	}

	/** Les fiches en place se comptent qu'elles s'amortissent ou non, ce qui sépare « aucune fiche » de « tout est amorti ». */
	public function testCountInPlace(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearPrevious = $this->financialYearByYear('2025');

		$this->assertEquals(0, AssetLib::countInPlace($this->eFinancialYear(), $this->eFinancialYear()['endDate']), 'le décor n\'a aucune fiche');

		$this->createAsset(input: ['acquisitionDate' => '2021-01-01', 'startDate' => '2021-01-01', 'description' => 'Amorti en 2025']);
		$this->createAsset(input: ['accountNumber' => '211', 'accountLabel' => '21100000', 'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT, 'description' => 'Terrain']);
		$this->createAsset(input: ['acquisitionDate' => '2026-02-01', 'startDate' => '2026-02-01', 'description' => 'Acquis en 2026']);

		$this->assertEquals(3, AssetLib::countInPlace($this->eFinancialYear(), $this->eFinancialYear()['endDate']), 'le bien amorti et le terrain comptent avec le reste');
		$this->assertEquals(2, AssetLib::countInPlace($eFinancialYearPrevious, $eFinancialYearPrevious['endDate']), 'un bien acquis après la clôture n\'est pas en place');

	}

	/** Le PDF quitte l'écran : il porte seul ce qu'il simule et sur quoi la simulation repose. */
	public function testPdfCarriesTheTitleAndTheHypotheses(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createAsset(input: ['fiscalDuration' => 36, 'isExcess' => TRUE]);

		$eStructure = $this->getStructure();
		$html = new PdfUi()->getProjection($eStructure, $this->getProjection($eStructure['eFinancialYear']));

		$this->assertTrue(str_contains($html, 'en place au 31/12/2026'), 'le titre est daté de la clôture');
		$this->assertTrue(str_contains($html, 'jusqu\'en 2031'), 'les hypothèses courent jusqu\'au dernier exercice');
		$this->assertTrue(str_contains($html, 'Les amortissements dérogatoires n\'y figurent pas.'), 'le dérogatoire absent est dit');
		$this->assertFalse(str_contains($html, 'est celle qui a été enregistrée'), 'un exercice ouvert n\'a pas de dotation enregistrée à signaler');

		$hypotheses = AmortizationUi::getProjectionHypotheses($this->getProjection($this->financialYearByYear('2025')));

		$this->assertTrue(in_array('La dotation de l\'exercice 2025 est celle qui a été enregistrée.', $hypotheses, TRUE), 'un exercice clos le dit');

	}

}
?>
