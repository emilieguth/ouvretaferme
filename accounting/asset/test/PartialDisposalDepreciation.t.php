<?php
namespace asset;

/**
 * La dépréciation d'un bien cédé en partie (chantier cession-immo, lot L10, décision 23).
 *
 * Seule la part cédée de la dépréciation devient sans objet : la sortie la reprend, et la part conservée
 * garde le reste (PCG art. 1212-29 et PCG art. 214-17, CGI art. 39, 1, 5°). La règle vaut pour tout
 * bien. Un titre la reprend au 7866, en résultat financier, et la valeur nette de la part cédée en est
 * diminuée. Un corporel la reprend au 7816, et le plan de sa part conservée s'amortit sur une base que
 * sa dépréciation abaisse.
 *
 * Cas chiffré du titre (16/10/2026) : 1 000 €, déprécié de 300 €, moitié vendue 400 €.
 * La sortie reprend 150 € au 7866, le résultat est de 400 − (500 − 150) = 50 €, et la part conservée
 * reste à 500 €, dépréciée de 150 €, soit 350 € de valeur nette.
 *
 * Décor : F1, celui de `SaleFixtureTest`, 2025 clos, où la dépréciation se constate.
 *
 * Lancement : dev/test package=asset file=PartialDisposalDepreciation
 */
class PartialDisposalDepreciationTest extends SaleFixtureTest {

	public function testTitleRecoversOnlyThePartDisposed(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '261',
			'accountLabel' => \account\AccountLabelLib::pad('261'),
			'description' => 'Titres 261',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

		$this->createDepreciation($eAsset, $eFinancialYearClosed, 300.0);

		$input = $this->input([
			'amountSold' => '400',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

		$cOperationSimulated = AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 500.0, $input, simulate: TRUE, sale: TRUE);
		$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, 400.0);

		$this->assertEquals(150.0, (float)$this->findByClass($cOperationSimulated, '7866')['amount'], 'le panneau ne reprend que la moitié de la dépréciation');
		$this->assertEquals([350.0, 50.0], [$disposal['netValue'], $disposal['result']], 'et le résultat vaut 400 − (500 − 150)');

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 500.0, $input, simulate: FALSE, sale: TRUE);

		$this->assertEquals([
			'26100000 '.\journal\Operation::CREDIT.' 500.00',
			'29610000 '.\journal\Operation::DEBIT.' 150.00',
			'66710000 '.\journal\Operation::DEBIT.' 500.00',
			'78660000 '.\journal\Operation::CREDIT.' 150.00',
		], $this->describeDisposal($eAsset), 'la sortie écrit la moitié du titre et la moitié de sa dépréciation');

		$eAssetDisposed = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetDisposed, AssetLib::getDisposalFinancialYear($eAssetDisposed));

		$this->assertEquals([350.0, 50.0], [$eAssetDisposed['netValue'], $eAssetDisposed['disposalResult']], 'la fiche cédée dit le même résultat que le panneau');

		$eAssetKept = $this->getKept($eAsset);
		AssetLib::prepareSummary($eAssetKept, AssetLib::getDisposalFinancialYear($eAssetKept));

		$this->assertEquals(
			[500.0, 150.0, 350.0],
			[(float)$eAssetKept['value'], $eAssetKept->getDepreciationBalance(), $eAssetKept['netValue']],
			'la part conservée garde le reste de la dépréciation'
		);

		$this->assertEquals(300.0, $this->getRegisterDepreciationAtOpening($eAsset, $eAssetKept), 'les deux fiches rendent au registre le 296 de l\'ouverture');

	}

	/**
	 * Un tracteur de 10 000 € sur dix ans, mis en service le 01/01/2023, dont 3 000 € sont amortis à
	 * l'ouverture de 2026. Déprécié de 1 400 € à la clôture de 2025, il s'amortit de 800 € par an sur les
	 * 84 mois qui restent, au lieu des 1 000 € du plan d'origine. On en cède la moitié au 30/06/2026.
	 *
	 * La période de sortie compte 179 jours de l'année commerciale, comme son annuité : elle transfère
	 * (1 000 − 800) × 179 / 360 = 99,44 € du 29 au 28 (avis CNC 2006-12), sur le bien encore entier. La
	 * sortie reprend la moitié de ce qui reste, (1 400 − 99,44) / 2 = 650,28 €, et la part conservée garde
	 * l'autre moitié, avec la moitié du transfert, 49,72 €. Son plan s'arrête à son brut moins la part de
	 * dépréciation que le 28 n'a pas encore reçue, 5 000 − (700 − 49,72) = 4 349,72 €.
	 */
	public function testTangibleRecoversOnlyThePartDisposed(): void {

		$eAsset = $this->createTractorHalfDisposed();

		if($eAsset->empty()) {
			return;
		}

		$entries = array_values(array_filter($this->describeDisposal($eAsset), fn(string $entry) => str_starts_with($entry, '29') or str_starts_with($entry, '78')));

		$transfer = round(round(1000.0 * 179 / 360, 2) - round(800.0 * 179 / 360, 2), 2);
		$recovered = round((1400.0 - $transfer) / 2, 2);

		$this->assertEquals([
			'29154000 '.\journal\Operation::DEBIT.' '.number_format($recovered, 2, '.', ''),
			'29154000 '.\journal\Operation::DEBIT.' '.number_format($transfer, 2, '.', ''),
			'78160000 '.\journal\Operation::CREDIT.' '.number_format($recovered, 2, '.', ''),
		], $entries, 'la période de sortie transfère au 28, et la sortie ne reprend au 7816 que la moitié de ce qui reste');

		$eAssetKept = $this->getKept($eAsset);

		$this->assertEquals(round(700.0 - $transfer / 2, 2), $eAssetKept->getDepreciationBalance(), 'la part conservée garde l\'autre moitié');
		$this->assertEquals(round($transfer / 2, 2), $eAssetKept['cAmortization']->find(fn($e) => $e['type'] === Amortization::TRANSFER)->sum('amount'), 'avec la moitié du transfert de la période de sortie');

		$table = AmortizationLib::computeTable($eAssetKept);

		$this->assertEquals(round(5000.0 - 700.0 + $transfer / 2, 2), (float)end($table)['amortizationValueCumulated'], 'et son plan s\'arrête à son brut moins la dépréciation que le 28 n\'a pas reçue, 5 000 − (700 − 49,72)');

		$transfers = array_sum(array_column($table, 'depreciationTransfer'));

		$this->assertEquals(round(700.0 - $transfer / 2, 2), round($transfers, 2), 'ses transferts à venir soldent son 29');
		// Le dernier exercice qui reçoit une annuité : la dépréciation reçue met la part conservée en
		// dérogatoire, et le plan fiscal, qui l'ignore, peut ajouter des exercices sans annuité comptable.
		$tableEconomic = array_filter($table, fn(array $period) => $period['amortizationValue'] > 0);

		$this->assertEquals('2032-12-31', end($tableEconomic)['financialYear']['endDate'], 'à la fin de la durée du bien, cédé en cours de mois');

		$this->assertEquals(1400.0, $this->getRegisterDepreciationAtOpening($eAsset, $eAssetKept), 'les deux fiches rendent au registre le 29 de l\'ouverture');

	}

	/**
	 * Le tracteur a les mêmes modes et durées des deux côtés. Sa dépréciation ne le met plus en dérogatoire : le
	 * transfert annuel au 28 rend au comptable l'annuité du plan d'origine (avis CNC 2006-12). La part conservée qui
	 * en reçoit la moitié reste hors du dérogatoire, comme lui. Avant, elle y entrait, et son 145 dotait la
	 * dépréciation une seconde fois.
	 */
	public function testKeptAssetStaysOutOfExcess(): void {

		$eAsset = $this->createTractorHalfDisposed();

		if($eAsset->empty()) {
			return;
		}

		$eAssetKept = $this->getKept($eAsset);

		$transfer = round(round(1000.0 * 179 / 360, 2) - round(800.0 * 179 / 360, 2), 2);

		$this->assertEquals(round(700.0 - $transfer / 2, 2), $eAssetKept->getDepreciationBalance(), 'la part conservée porte la moitié de la dépréciation, moins la moitié du transfert');
		$this->assertFalse($eAssetKept->isExcessProfile(), 'ses deux plans ne divergent pas par leurs modes');
		$this->assertFalse($eAssetKept['isExcess'], 'ni par sa dépréciation');

	}

	/**
	 * La part conservée reçoit la dépréciation sur l'exercice clos où la fiche d'origine l'a écrite, et le 29
	 * reste rattaché à la fiche d'origine : c'est l'exercice clos qui retient la part conservée (lot L20).
	 */
	public function testKeptAssetWithADepreciationOfAClosedYearIsNotDeletable(): void {

		$eAsset = $this->createTractorHalfDisposed();

		if($eAsset->empty()) {
			return;
		}

		$eAssetKept = $this->getKept($eAsset);

		$this->assertFalse(AssetLib::hasAmortization($eAssetKept), 'la part conservée n\'a encore aucune dotation enregistrée');
		$this->assertFalse($eAssetKept->acceptDelete(), 'sa dépréciation, arrêtée à la clôture de 2025, la retient');

	}

	/**
	 * Le même cas sur un exercice 2025 rouvert (lot L21) : aucun mouvement n'est plus sur un exercice clos, et le 29
	 * de 2025 reste au journal, rattaché à la fiche d'origine. C'est lui qui retient la part conservée, pour sa
	 * suppression comme pour sa modification entière.
	 */
	public function testKeptAssetOfAReopenedYearIsNotDeletable(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		// Sans FinancialYearLib::reopen() : la réouverture défait aussi les écritures de clôture, dont le cas ne lit
		// rien. Seul compte le statut de l'exercice, qu'isClosedForAsset() lit en base.
		\financialYear\FinancialYear::model()->update($eFinancialYearClosed, ['status' => \financialYear\FinancialYear::OPEN]);
		$eFinancialYearClosed['status'] = \financialYear\FinancialYear::OPEN;

		$eAsset = $this->createAsset(input: [
			'value' => 10000.0,
			'acquisitionDate' => '2023-01-01',
			'startDate' => '2023-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => $this->eFinancialYear()['startDate'],
			'economicAmortization' => 3000.0,
		]);

		$this->createDepreciation($eAsset, $eFinancialYearClosed, 1400.0);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYearClosed, AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$this->assertEquals(2, $cOperation->count(), 'le 29 de 2025 est au journal de la fiche d\'origine');

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 5000.0, $this->input([
			'amountSold' => '3000',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), simulate: FALSE, sale: TRUE);

		$eAssetKept = $this->getKept($eAsset);

		$this->assertFalse(DepreciationLib::isBooked($eAssetKept), 'aucun 29 n\'est rattaché à la part conservée');
		$this->assertFalse($eAssetKept->acceptDelete(), 'celui de la fiche d\'origine la retient');
		$this->assertFalse($eAssetKept->acceptUpdateAll(), 'et la fige');

	}

	/**
	 * Le même tracteur, déprécié de nouveau de 100 € à la clôture de l'exercice de la cession, sur sa part
	 * conservée : son plan s'arrête alors à 5 000 − (700 − 49,72) − 100, la moitié du transfert de la période de
	 * sortie étant déjà au 28 (`testTangibleRecoversOnlyThePartDisposed()`).
	 */
	public function testKeptAssetDepreciatedInTheDisposalYear(): void {

		$eAsset = $this->createTractorHalfDisposed();

		if($eAsset->empty()) {
			return;
		}

		$this->createDepreciation($this->getKept($eAsset), $this->eFinancialYear(), 100.0);

		$table = AmortizationLib::computeTable($this->getKept($eAsset));

		$transfer = round(round(1000.0 * 179 / 360, 2) - round(800.0 * 179 / 360, 2), 2);

		$this->assertEquals(round(5000.0 - 700.0 + $transfer / 2 - 100.0, 2), (float)end($table)['amortizationValueCumulated'], 'la dépréciation de l\'exercice s\'ajoute à celle que la part conservée a reçue');
		// Le dernier exercice qui reçoit une annuité : la dépréciation rend la fiche dérogatoire, et le plan
		// fiscal, qui l'ignore, peut ajouter des exercices sans annuité comptable.
		$tableEconomic = array_filter($table, fn(array $period) => $period['amortizationValue'] > 0);

		$this->assertEquals('2032-12-31', end($tableEconomic)['financialYear']['endDate'], 'sans allonger le plan');

	}

	/**
	 * Un titre de 1 000 € déprécié de 300 € à la clôture de l'exercice même où l'on en vend la moitié. La
	 * part cédée sort avant cette clôture, qui ne la teste plus (PCG art. 214-15) : sa moitié de la dotation
	 * disparaît avec la sortie (lot L14), et la clôture ne dote que les 150 € de la part conservée.
	 */
	public function testDepreciationOfTheDisposalYearIsWrittenOnce(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '261',
			'accountLabel' => \account\AccountLabelLib::pad('261'),
			'description' => 'Titres 261',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

		$this->createDepreciation($eAsset, $this->eFinancialYear(), 300.0);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 500.0, $this->input([
			'amountSold' => '400',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), simulate: FALSE, sale: TRUE);

		$eAssetKept = $this->getKept($eAsset);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$written = [];

		foreach(AssetLib::getAssetsByFinancialYear($this->eFinancialYear()) as $eAssetRegister) {

			if(in_array($eAssetRegister['id'], [$eAsset['id'], $eAssetKept['id']], TRUE)) {
				$written[$eAssetRegister['id']] = round(DepreciationLib::write($this->eFinancialYear(), $eAssetRegister, $eJournalCode, simulate: TRUE)
					->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], '29'))
					->sum(fn($e) => (float)$e['amount']), 2);
			}

		}

		$this->assertEquals([$eAsset['id'] => 0.0, $eAssetKept['id'] => 150.0], $written, 'seule la part conservée dote sa part de la dépréciation de l\'exercice');

	}

	/**
	 * Une cession le 15/06 ou le 30/06, sur un exercice qui se clôt le 30/06, d'un bien de dix ans mis en
	 * service le 01/07/2023 : il reste 84 mois au plan de la part conservée, qui finit le 30/06/2033 avec le
	 * bien. Le compte ne lit pas l'exercice : la révision de la scission est datée du jour de la cession, et
	 * le mois qu'elle entame compte pour entier, quel que soit le jour où l'exercice se clôt.
	 */
	public function testMonthsRemainingAfterADisposalInTheLastMonthOfTheFinancialYear(): void {

		$eAsset = new Asset([
			'startDate' => '2023-07-01',
			'economicDuration' => 120,
		]);

		// Le 31 compte pour le premier du mois suivant en année commerciale (`getDayOfCommercialYear()`), et une
		// cession au premier du mois n'entame pas encore ce mois : le 31/05 laisse juin entier à la part
		// conservée, et le 01/07 lui laisse juillet.
		foreach([
			'2026-05-31' => 85,
			'2026-06-15' => 84,
			'2026-06-30' => 84,
			'2026-07-01' => 84,
		] as $date => $expected) {

			$eRevision = new Revision([
				'type' => Revision::DEPRECIATION,
				'depreciation' => new Depreciation(),
				'date' => $date,
				'durationNew' => NULL,
			]);

			$this->assertEquals($expected, RevisionLib::getMonthsRemaining($eAsset, $eRevision), 'cession le '.$date.' : le mois entamé compte pour entier');

		}

	}

	/**
	 * Le plan de la part conservée finit à la fin de la durée du bien quand l'exercice clôt le 30 juin
	 * et que la cession tombe dans son dernier mois. Le décor ne porte que des exercices calendaires :
	 * le test pose un exercice de six mois après le dernier, et le plan fabrique les suivants sur le
	 * même rythme, du 1er juillet au 30 juin. Le bien, mis en service quatre ans avant la fin de
	 * l'exercice court pour dix ans, doit finir six ans après elle.
	 */
	public function testKeptAssetPlanEndsWithTheAssetOnAFinancialYearClosingInJune(): void {

		$eFinancialYearTemplate = \financialYear\FinancialYearLib::getLastFinancialYear();

		$startDate = date('Y-m-d', strtotime($eFinancialYearTemplate['endDate'].' + 1 DAY'));
		$endDate = date('Y-m-d', strtotime($startDate.' + 6 MONTH - 1 DAY'));

		// Hors Lib et hors build(), comme dans DegressivePlanTest::testShortFinancialYearIsProrated() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, que le calcul d'un plan ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice suit le dernier, dure six mois pleins, et son régime est recopié d'un exercice qui a déjà passé build().
		$eFinancialYearShort = new \financialYear\FinancialYear(
			['startDate' => $startDate, 'endDate' => $endDate]
			+ $eFinancialYearTemplate->extracts(['status', 'accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		\financialYear\FinancialYear::model()->insert($eFinancialYearShort);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$assetStartDate = date('Y-m-d', strtotime($endDate.' + 1 DAY - 4 YEAR'));
		$assetEndDate = date('Y-m-d', strtotime($endDate.' + 6 YEAR'));

		foreach([mb_substr($endDate, 0, 8).'15', $endDate] as $disposalDate) {

			$eAssetKept = new Asset([
				'accountLabel' => '21540000', 'accountNumber' => '215',
				'value' => 5000.0, 'residualValue' => 0.0,
				'economicMode' => Asset::LINEAR, 'economicDuration' => 120, 'economicDurationScale' => 'month',
				'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 120, 'fiscalDurationScale' => 'month',
				'acquisitionDate' => $assetStartDate, 'startDate' => $assetStartDate,
				'resumeDate' => $disposalDate, 'endedDate' => NULL, 'isExcess' => FALSE,
				'economicAmortization' => 2000.0, 'fiscalAmortization' => 2000.0, 'reintegratedAmortization' => 0.0,
				'cAmortization' => new \Collection(),
				'cRevision' => new \Collection([
					new Revision([
						'type' => Revision::DEPRECIATION,
						'depreciation' => new Depreciation(),
						'date' => $disposalDate,
						'amortizableBase' => 2500.0,
						'durationOld' => NULL,
						'durationNew' => NULL,
					]),
				]),
			]);

			$table = array_filter(AmortizationLib::computeTable($eAssetKept), fn($period) => $period['amortizationValue'] > 0);

			$this->assertEquals($assetEndDate, end($table)['financialYear']['endDate'], 'cession le '.$disposalDate.' : le plan finit avec le bien');

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un bien de 1 000 € à 100 € de valeur résiduelle, déprécié de 500 € à la clôture de 2025, dont on cède
	 * 150 € de valeur d'acquisition, soit 15 %, valeur résiduelle comprise. La sortie reprend 75 € de
	 * dépréciation, exactement la part que le registre attribue à la fiche d'origine, et la part conservée
	 * garde le reste, au centime.
	 */
	public function testDisposedShareWithAResidualValue(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		$eAsset = $this->createAsset(input: [
			'value' => 1000.0,
			'residualValue' => 100.0,
			'acquisitionDate' => '2023-01-01',
			'startDate' => '2023-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => $this->eFinancialYear()['startDate'],
			'economicAmortization' => 270.0,
		]);

		$this->createDepreciation($eAsset, $eFinancialYearClosed, 500.0);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 150.0, $this->input([
			'amountSold' => '100',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), simulate: FALSE, sale: TRUE);

		$recovered = 0.0;

		foreach($this->describeDisposal($eAsset) as $entry) {
			if(str_starts_with($entry, '7816')) {
				$recovered = (float)mb_substr($entry, mb_strrpos($entry, ' ') + 1);
			}
		}

		$eAssetKept = $this->getKept($eAsset);

		$disposed = 0.0;

		foreach(AssetLib::getAssetsByFinancialYear($this->eFinancialYear()) as $eAssetRegister) {
			if($eAssetRegister->is($eAsset)) {
				$disposed = DepreciationLib::getRegisterAmounts($eAssetRegister, $this->eFinancialYear())['startFinancialYearValue'];
			}
		}

		// 900 € de base, 270 € amortis : 630 € sur 84 mois au plan d'origine, 130 € une fois les 500 € dépréciés. La
		// période de sortie, 179 jours, transfère la différence de ses deux annuités au 28 (avis CNC 2006-12).
		$transfer = round(round(630.0 * 12 / 84 * 179 / 360, 2) - round(130.0 * 12 / 84 * 179 / 360, 2), 2);

		$this->assertEquals(round((500.0 - $transfer) * 0.15, 2), $recovered, 'la sortie reprend 15 % de ce que le transfert laisse au 29');
		$this->assertEquals($disposed, round($recovered + $transfer * 0.15, 2), 'la part que le registre attribue à la fiche d\'origine, transfert compris');
		$this->assertEquals(round(500.0 - $transfer, 2), round($recovered + $eAssetKept->getDepreciationBalance(), 2), 'et la part conservée garde le reste');

	}

	private function createTractorHalfDisposed(): Asset {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return new Asset();
		}

		$eAsset = $this->createAsset(input: [
			'value' => 10000.0,
			'acquisitionDate' => '2023-01-01',
			'startDate' => '2023-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => $this->eFinancialYear()['startDate'],
			'economicAmortization' => 3000.0,
		]);

		$this->createDepreciation($eAsset, $eFinancialYearClosed, 1400.0);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 5000.0, $this->input([
			'amountSold' => '3000',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), simulate: FALSE, sale: TRUE);

		return $eAsset;

	}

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

	private function getKept(Asset $eAsset): Asset {

		return Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset)
			->get();

	}

	/** Les écritures de la sortie rattachées à la fiche, hors du produit de la vente. */
	private function describeDisposal(Asset $eAsset): array {

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection();

		$cOperation = new \Collection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if(
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], ['2', '6671']) or
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], ['7816', '7866'])
			) {
				$cOperation[] = $eOperation;
			}

		}

		return $this->describeEntries($cOperation);

	}

	/** Le solde des dépréciations à l'ouverture de l'exercice de la cession, au registre des deux fiches. */
	private function getRegisterDepreciationAtOpening(Asset $eAsset, Asset $eAssetKept): float {

		$opening = 0.0;

		foreach(AssetLib::getAssetsByFinancialYear($this->eFinancialYear()) as $eAssetRegister) {

			if(in_array($eAssetRegister['id'], [$eAsset['id'], $eAssetKept['id']], TRUE)) {
				$opening += DepreciationLib::getRegisterAmounts($eAssetRegister, $this->eFinancialYear())['startFinancialYearValue'];
			}

		}

		return round($opening, 2);

	}

}
?>
