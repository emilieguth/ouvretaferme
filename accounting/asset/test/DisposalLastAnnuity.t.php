<?php
namespace asset;

/**
 * La sortie d'un bien dans l'exercice où finit son plan linéaire (`AmortizationLib::computeLinearAmortizationUntil()`).
 * La dotation de sortie est l'amortissement de la période d'utilisation dans l'exercice, au taux du plan
 * (BOI-BIC-AMT-20-10 § 250) : la dernière annuité, réduite aux jours qui restaient jusqu'à la fin du plan, se
 * proratise sur ces jours, et une sortie après la fin du plan la dote entière. Le jour de sortie n'est pas compté
 * (`getDayOfCommercialYear()`) : une sortie le dernier jour du plan dote donc 179 jours sur 180.
 *
 * Le bien de référence vaut 1 200, résiduelle 200, mis en service le 01/07/2024 : 36 mois au comptable, dont le plan
 * finit le 30/06/2027 sur une dernière annuité de 166,67, et 60 mois au fiscal, dont le plan finit le 30/06/2029 sur
 * une dernière annuité de 120. Chaque date se lit par `computeAmortizationUntil()`, puis par la sortie écrite au
 * journal : 6811 au comptable, 145 au fiscal, où la sortie après la fin du plan comptable dote le dérogatoire seul.
 *
 * Sur F5, exercices civils de 2024 à 2029, au réel. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=asset file=DisposalLastAnnuity
 */
class DisposalLastAnnuityTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const REFERENCE = [
		'value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
		'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
	];

	/**
	 * Au comptable, le 31/03/2027 tombe avant la fin du plan, le 30/06 en est le dernier jour, le 01/07 le lendemain, le
	 * 30/09 après la fin dans le même exercice, le 31/12 la clôture. Le plan de l'exercice reste 166,67.
	 */
	public function testEconomicPlanEnd(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), self::REFERENCE);

		$this->assertEquals(
			['2024-01' => 166.67, '2025-01' => 333.33, '2026-01' => 333.33, '2027-01' => 166.67],
			array_filter($this->readPlan($eAsset, 'amortizationValue')),
			'le plan comptable ne change pas'
		);

		$expected = ['2027-03-31' => 83.34, '2027-06-30' => 165.74, '2027-07-01' => 166.67, '2027-09-30' => 166.67, '2027-12-31' => 166.67];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'la dotation comptable jusqu\'à chaque date');

		foreach($expected as $endedDate => $amount) {
			$this->assertEquals($amount, $this->dispose(self::REFERENCE, ['2024', '2025', '2026'], $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');
		}

	}

	/**
	 * Au fiscal, aux mêmes moments du plan de 60 mois : le 31/03/2029, le 30/06, le 01/07, le 30/09 et le 31/12. Le
	 * plan comptable est soldé depuis 2027 : la sortie dote au 145 la période fiscale seule.
	 */
	public function testFiscalPlanEnd(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), self::REFERENCE);

		$this->assertEquals(
			['2024-01' => 120.0, '2025-01' => 240.0, '2026-01' => 240.0, '2027-01' => 240.0, '2028-01' => 240.0, '2029-01' => 120.0],
			$this->readPlan($eAsset, 'fiscalAmortizationValue'),
			'le plan fiscal ne change pas'
		);

		$expected = ['2029-03-31' => 60.0, '2029-06-30' => 119.33, '2029-07-01' => 120.0, '2029-09-30' => 120.0, '2029-12-31' => 120.0];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'fiscal'), 'la dotation fiscale jusqu\'à chaque date');

		foreach($expected as $endedDate => $amount) {

			$journal = $this->dispose(self::REFERENCE, ['2024', '2025', '2026', '2027', '2028'], $endedDate);

			$this->assertEquals([$amount, 0.0], [$journal['145 credit'], $journal['6811 debit']], 'vendu le '.$endedDate.' : 145 doté de la période fiscale, sans dotation aux amortissements');

		}

	}

	/**
	 * Les témoins ne bougent pas : au milieu du plan fiscal, le prorata reste celui de l'annuité pleine (60 au 31/03/2026,
	 * 119,33 au 30/06, 240 au 31/12) ; un plan de 36 mois mis en service le 01/01/2025 finit le 31/12/2027 sur une
	 * annuité pleine de 400, et sa sortie au 30/06/2027 dote 198,89.
	 */
	public function testWitnesses(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), self::REFERENCE);

		$this->assertEquals(
			['2026-03-31' => 60.0, '2026-06-30' => 119.33, '2026-12-31' => 240.0],
			$this->readUntil($eAsset, ['2026-03-31', '2026-06-30', '2026-12-31'], 'fiscal'),
			'milieu du plan fiscal'
		);

		$aligned = ['value' => 1200.0, 'economicDuration' => 36, 'fiscalDuration' => 36, 'acquisitionDate' => '2025-01-01', 'startDate' => '2025-01-01'];
		$eAsset = self::asset($this->findFinancialYearByYear('2025'), $aligned);

		$this->assertEquals(['2025-01' => 400.0, '2026-01' => 400.0, '2027-01' => 400.0], $this->readPlan($eAsset, 'amortizationValue'), 'plan qui finit un 31/12');
		$this->assertEquals(['2027-06-30' => 198.89, '2027-12-31' => 400.0], $this->readUntil($eAsset, ['2027-06-30', '2027-12-31'], 'economic'), 'plan qui finit un 31/12, sortie au 30/06 et au 31/12');
		$this->assertEquals(198.89, $this->dispose($aligned, ['2025', '2026'], '2027-06-30')['6811 debit'], 'plan qui finit un 31/12, 6811 de la sortie au 30/06');

	}

	/**
	 * Un plan de 6 mois des deux côtés, mis en service le 01/03/2026, finit le 31/08 dans son premier exercice : 1 200 en
	 * une période de 180 jours. Le 31 est ramené au 30 par l'année commerciale : une sortie le 31/08 dote le plan entier.
	 */
	public function testShortPlan(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$short = ['value' => 1200.0, 'economicDuration' => 6, 'fiscalDuration' => 6, 'acquisitionDate' => '2026-03-01', 'startDate' => '2026-03-01'];
		$eAsset = self::asset($this->findFinancialYearByYear('2026'), $short);

		$this->assertEquals(['2026-01' => 1200.0], $this->readPlan($eAsset, 'amortizationValue'), 'le plan tient dans l\'exercice');

		$expected = ['2026-05-31' => 600.0, '2026-08-31' => 1200.0, '2026-10-31' => 1200.0, '2026-12-31' => 1200.0];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'au comptable');
		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'fiscal'), 'au fiscal');

		foreach($expected as $endedDate => $amount) {
			$this->assertEquals($amount, $this->dispose($short, [], $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');
		}

	}

	/**
	 * Une fiche reprise au 01/01/2025, 60 mois depuis le 01/07/2022 et 600 déjà amortis : son plan finit le 30/06/2027
	 * sur une dernière annuité de 120.
	 */
	public function testResumedPlan(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$expected = ['2027-03-31' => 60.0, '2027-06-30' => 119.33, '2027-09-30' => 120.0];

		$eAsset = $this->assetResumed();

		$this->assertEquals(['2025-01' => 240.0, '2026-01' => 240.0, '2027-01' => 120.0], $this->readPlan($eAsset, 'amortizationValue'), 'le plan de la fiche reprise');
		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'la dotation jusqu\'à chaque date');

		foreach($expected as $endedDate => $amount) {

			$eAsset = $this->assetResumed();

			foreach(['2025', '2026'] as $year) {
				$this->close($eAsset, $year);
			}

			$this->assertEquals($amount, $this->disposeAsset($eAsset, $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');

		}

	}

	/**
	 * Un exercice 2027 de 18 mois, du 01/01/2027 au 30/06/2028 : le plan comptable du bien de référence y finit le
	 * 30/06/2027, sur 166,67.
	 */
	public function testLongFinancialYear(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		// Sans `FinancialYearLib::delete()` : 2028 vient du décor, sans écriture ni document, et la suppression de
		// l'écran n'aurait rien à y relever.
		\financialYear\FinancialYear::model()->delete($this->findFinancialYearByYear('2028'));
		// Sans build() : il vérifierait qu'aucun exercice ne suit la clôture déplacée (endDate.next) et que l'exercice
		// ne dépasse pas 24 mois (endDate.intervalMax) ; 2028 retiré et 18 mois, le décor tient les deux.
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2027'), ['endDate' => '2028-06-30']);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), self::REFERENCE);

		$this->assertEquals(['2024-01' => 166.67, '2025-01' => 333.33, '2026-01' => 333.33, '2027-01' => 166.67], array_filter($this->readPlan($eAsset, 'amortizationValue')), 'le plan comptable ne change pas');

		$expected = ['2027-06-30' => 165.74, '2027-12-31' => 166.67, '2028-06-30' => 166.67];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'la dotation jusqu\'à chaque date');

		foreach($expected as $endedDate => $amount) {
			$this->assertEquals($amount, $this->dispose(self::REFERENCE, ['2024', '2025', '2026'], $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');
		}

	}

	/**
	 * Un exercice 2027 de 9 mois, du 01/01 au 30/09/2027 : le plan comptable du bien de référence y finit le 30/06/2027,
	 * sur 166,67.
	 */
	public function testShortFinancialYear(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		// Sans build() : endDate.next refuse de déplacer la clôture d'un exercice suivi, et startDate.previous le début
		// d'un exercice précédé ; le décor déplace les deux bornes ensemble, sans trou ni chevauchement.
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2027'), ['endDate' => '2027-09-30']);
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2028'), ['startDate' => '2027-10-01']);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), self::REFERENCE);

		$this->assertEquals(['2024-01' => 166.67, '2025-01' => 333.33, '2026-01' => 333.33, '2027-01' => 166.67], array_filter($this->readPlan($eAsset, 'amortizationValue')), 'le plan comptable ne change pas');

		$expected = ['2027-03-31' => 83.34, '2027-06-30' => 165.74, '2027-09-30' => 166.67];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'la dotation jusqu\'à chaque date');

		foreach($expected as $endedDate => $amount) {
			$this->assertEquals($amount, $this->dispose(self::REFERENCE, ['2024', '2025', '2026'], $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');
		}

	}

	/**
	 * Un plan de 84 mois, au taux à décimales de 100 / 7 %, mis en service le 01/07/2023 : 1 000 amortis en 71,43, six
	 * annuités de 142,86, puis 71,41 jusqu'au 30/06/2030. Les jours de la dernière annuité sont déduits de 71,41 × 360 /
	 * 142,857 = 179,96, donc 180 : une sortie le dernier jour du plan dote 71,41 × 179 / 180 = 71,01, le lendemain
	 * l'annuité entière.
	 */
	public function testSevenYearPlan(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears(['2023', '2024', '2028', '2029', '2030']);

		$sevenYears = ['value' => 1000.0, 'economicDuration' => 84, 'fiscalDuration' => 84, 'acquisitionDate' => '2023-07-01', 'startDate' => '2023-07-01'];
		$eAsset = self::asset($this->findFinancialYearByYear('2023'), $sevenYears);

		$this->assertEquals(
			['2023-01' => 71.43, '2024-01' => 142.86, '2025-01' => 142.86, '2026-01' => 142.86, '2027-01' => 142.86, '2028-01' => 142.86, '2029-01' => 142.86, '2030-01' => 71.41],
			$this->readPlan($eAsset, 'amortizationValue'),
			'le plan comptable ne change pas'
		);

		$expected = ['2030-06-30' => 71.01, '2030-07-01' => 71.41];

		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'economic'), 'au comptable');
		$this->assertEquals($expected, $this->readUntil($eAsset, array_keys($expected), 'fiscal'), 'au fiscal');

		foreach($expected as $endedDate => $amount) {
			$this->assertEquals($amount, $this->dispose($sevenYears, ['2023', '2024', '2025', '2026', '2027', '2028', '2029'], $endedDate)['6811 debit'], 'vendu le '.$endedDate.' : 6811 de la sortie');
		}

	}

	/**
	 * Une première période qui n'est pas la dernière garde les jours qu'elle couvre, sans les déduire de son montant :
	 * 10 sur 36 mois, mis en service le 15/06/2024, reçoit 10 × 100 / 3 % × 196 / 360 = 1,81 pour 196 jours. Vendu le
	 * 05/07/2024, après 20 jours, il dote 1,81 × 20 / 196 = 0,18. Déduits de 1,81, les jours seraient 195.
	 */
	public function testFirstPeriodSmallBase(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears();

		$small = ['value' => 10.0, 'economicDuration' => 36, 'fiscalDuration' => 36, 'acquisitionDate' => '2024-06-15', 'startDate' => '2024-06-15'];
		$eAsset = self::asset($this->findFinancialYearByYear('2024'), $small);

		$this->assertEquals(1.81, $this->readPlan($eAsset, 'amortizationValue')['2024-01'], 'la première période');
		$this->assertEquals(['2024-07-05' => 0.18], $this->readUntil($eAsset, ['2024-07-05'], 'economic'), 'au comptable');
		$this->assertEquals(['2024-07-05' => 0.18], $this->readUntil($eAsset, ['2024-07-05'], 'fiscal'), 'au fiscal');
		$this->assertEquals(0.18, $this->dispose($small, [], '2024-07-05')['6811 debit'], 'vendu le 05/07/2024 : 6811 de la sortie');

	}

	/**
	 * Les exercices civils `$years`, de 2024 à 2029 sans argument. F5 porte 2025 clos, 2026 et 2027 ouverts : les autres
	 * copient 2027, avec le plan comptable dupliqué, et 2025 est rouvert.
	 */
	private function useYears(array $years = ['2024', '2028', '2029']): void {

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');

		foreach($years as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN,
				'taxSystem' => $eFinancialYearModel['taxSystem'], 'incomeTax' => $eFinancialYearModel['incomeTax'],
				'createdBy' => $this->getUser(),
			] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType']));

			// Sans build() : les valeurs recopiées de 2027 l'ont passé à sa création, seules les dates changent, et elles
			// ne chevauchent aucun exercice de F5 (startDate.overlap, endDate.overlap).
			\financialYear\FinancialYear::model()->insert($eFinancialYear);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		}

		// Sans build() ni `FinancialYearLib::reopen()`, qui garde la date de clôture : le décor veut 2025 comme un exercice
		// jamais clos, pour y doter la fiche.
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** La fiche reprise de `testResumedPlan()`. */
	private function assetResumed(): Asset {

		$eAsset = self::asset($this->findFinancialYearByYear('2025'), ['value' => 1200.0, 'economicDuration' => 60, 'fiscalDuration' => 60, 'acquisitionDate' => '2025-01-01', 'startDate' => '2025-01-01']);

		// Sans build() : la reprise d'une fiche passe par l'import, que ce décor n'a pas ; les dates d'avant la reprise et
		// le cumul repris sont posés tels quels.
		Asset::model()->update($eAsset, ['startDate' => '2022-07-01', 'acquisitionDate' => '2022-07-01', 'resumeDate' => '2025-01-01', 'economicAmortization' => 600.0, 'endDate' => '2027-06-30']);

		return AssetLib::getById($eAsset['id']);

	}

	/** La clôture d'un exercice pour la seule fiche, comme `AssetLib::amortizeAll()` l'écrit. */
	private function close(Asset $eAsset, string $year): void {

		AmortizationLib::amortize($this->findFinancialYearByYear($year), AssetLib::getById($eAsset['id']), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: FALSE);

	}

	/** Une fiche neuve, close sur `$years`, puis vendue à `$endedDate` : ce que le journal de la sortie porte. */
	private function dispose(array $profile, array $years, string $endedDate): array {

		$eAsset = self::asset($this->findFinancialYearByYear(mb_substr($profile['startDate'], 0, 4)), $profile);

		foreach($years as $year) {
			$this->close($eAsset, $year);
		}

		return $this->disposeAsset($eAsset, $endedDate);

	}

	/** La vente au prix de 500 à `$endedDate`, et le 145 et la dotation aux amortissements que le journal date de ce jour. */
	private function disposeAsset(Asset $eAsset, string $endedDate): array {

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 500.0], simulate: FALSE);

		$journal = ['145 credit' => 0.0, '6811 debit' => 0.0];

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if($eOperation['date'] !== $endedDate) {
				continue;
			}

			if(str_starts_with($eOperation['accountLabel'], (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS) and $eOperation['type'] === \journal\OperationElement::CREDIT) {
				$journal['145 credit'] = round($journal['145 credit'] + (float)$eOperation['amount'], 2);
			} else if(str_starts_with($eOperation['accountLabel'], '6811') and $eOperation['type'] === \journal\OperationElement::DEBIT) {
				$journal['6811 debit'] = round($journal['6811 debit'] + (float)$eOperation['amount'], 2);
			}

		}

		return $journal;

	}

	/** Une colonne du plan (`computeTable()`), par mois d'ouverture de l'exercice. */
	private function readPlan(Asset $eAsset, string $column): array {

		$plan = [];

		foreach(AmortizationLib::computeTable(AssetLib::getById($eAsset['id'])) as $period) {
			$plan[mb_substr($period['financialYear']['startDate'], 0, 7)] = round((float)$period[$column], 2);
		}

		return $plan;

	}

	/** La dotation du plan `$type` de l'ouverture de l'exercice à chaque date. */
	private function readUntil(Asset $eAsset, array $dates, string $type): array {

		$eAsset = AssetLib::getById($eAsset['id']);

		$until = [];

		foreach($dates as $date) {
			$until[$date] = AmortizationLib::computeAmortizationUntil($eAsset, $date, $type);
		}

		return $until;

	}

}
?>
