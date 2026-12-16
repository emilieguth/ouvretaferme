<?php
namespace asset;

/**
 * La dépréciation d'un bien qui porte une valeur résiduelle, et la révision de durée qui suit une dépréciation.
 *
 * La dépréciation se mesure sur la valeur nette comptable (PCG art. 214-5 et 214-6), qui compte la valeur résiduelle :
 * c'est le plafond de la dotation et le chiffre du panneau. Le plan, lui, n'amortit que la base, valeur moins
 * résiduelle : après une dotation, il repart de la valeur nette moins la résiduelle, bornée à zéro, et la résiduelle ne
 * se révise pas d'office (décidé le 2026-12-04, aucun texte ne tranche). Un bien amortissable dont seule la résiduelle
 * reste se déprécie encore, sans que sa durée se change (décidé le 2026-12-05).
 *
 * Sur F5 : 2025 clos, 2026 et 2027 ouverts ; 2028 à 2030 copient 2027 dans la transaction du test. Montants posés à la
 * main dans chaque cas.
 *
 * Lancement : dev/test package=asset file=DepreciationResidual
 */
class DepreciationResidualTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const YEARS = ['2026', '2027', '2028', '2029', '2030'];

	/**
	 * 1 200, valeur résiduelle 200, douze mois depuis le 01/01/2026 : la clôture 2026 dote 1 000 et le plan est soldé,
	 * la valeur nette comptable reste 200.
	 *
	 * Fin 2027, le plafond de dotation est 200, pas 0. Une dotation de 150 passe au 6816, le segment qu'elle ouvre part
	 * de 0 (0 − 150, borné) et le registre dit 50. Fin 2028, une reprise de 100 laisse le segment à 0 et le registre à
	 * 150. Mis au rebut le 30/06/2029, la fiche sort pour cette valeur nette, le plan ne dotant plus rien.
	 *
	 * Au livre des recettes, la clôture n'écrit rien et la dépréciation y est refusée (`Depreciation::acceptWrite()`) :
	 * le plafond se lit encore, le reste du scénario n'a pas lieu.
	 */
	public function testFullyAmortizedWithResidualEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, elle n'aurait pas de plan.
			$this->setRegimes(\financialYear\FinancialYear::ACCOUNTING, $hasVat);
			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 12, 'fiscalDuration' => 12]);
			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
			$this->setRegimes($accountingMode, $hasVat);

			$eFinancialYear2027 = $this->findFinancialYearByYear('2027');
			$eAsset = AssetLib::getById($eAsset['id']);

			$this->assertEquals(200.0, DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear2027), $regime.' : le plafond de dotation fin 2027 est la valeur nette comptable, résiduelle comprise');

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eDepreciation = new Depreciation(['asset' => $eAsset, 'financialYear' => $eFinancialYear2027]);
				$this->assertFalse($eDepreciation->acceptWrite(), $regime.' : le livre des recettes refuse la dépréciation');

				return;

			}

			$this->assertEquals([TRUE, FALSE], [$eAsset->acceptDepreciate(), $eAsset->acceptRevise()], $regime.' : seule la résiduelle reste, la dépréciation s\'ouvre et le changement de durée reste fermé');

			$this->assertTrue($this->buildDotation($eAsset, $eFinancialYear2027, 200.01)->has('Depreciation::amount.ceiling'), $regime.' : une dotation au-delà de la valeur nette comptable est refusée');

			$fw = $this->buildDotation($eAsset, $eFinancialYear2027, 150.0);

			$this->assertTrue($fw->ko() === FALSE, $regime.' : une dotation de 150 passe, lu : '.json_encode($fw->get()));

			$eAsset = AssetLib::getById($eAsset['id']);

			$this->assertEquals(0.0, $this->readSegmentBase($eAsset, $eFinancialYear2027), $regime.' : le segment ouvert par la dotation part de 0, la borne écarte 150');

			AssetLib::amortizeAll($eFinancialYear2027);

			$this->assertEquals(['2027' => 150.0], $this->readDebitByYear($eAsset, '6816'), $regime.' : la clôture 2027 dote 150 au 6816');
			$this->assertEquals(50.0, round($this->readRegisterRow($eAsset, $eFinancialYear2027)['netFinancialValue'], 2), $regime.' : le registre 2027 dit 1 200 − 1 000 − 150');

			$eFinancialYear2028 = $this->findFinancialYearByYear('2028');
			$eAsset = AssetLib::getById($eAsset['id']);

			$this->assertEquals(150.0, DepreciationLib::getRecoverableAmount($eAsset, $eFinancialYear2028), $regime.' : les 150 du 29 sont reprenables fin 2028');

			DepreciationLib::create(new Depreciation([
				'asset' => $eAsset,
				'financialYear' => $eFinancialYear2028,
				'amount' => 100.0,
				'way' => Depreciation::RECOVERY,
				'type' => DepreciationLib::getTypeToRecover($eAsset),
				'reason' => 'Décor',
			]));

			$eAsset = AssetLib::getById($eAsset['id']);

			$this->assertEquals(0.0, $this->readSegmentBase($eAsset, $eFinancialYear2028), $regime.' : la reprise laisse le segment à 0, les 50 restants au 29 portent encore sur la résiduelle');

			AssetLib::amortizeAll($eFinancialYear2028);

			$this->assertEquals(150.0, round($this->readRegisterRow($eAsset, $eFinancialYear2028)['netFinancialValue'], 2), $regime.' : le registre 2028 dit 1 200 − 1 000 − 50');
			$this->assertEquals(150.0, AssetLib::getNetValue(AssetLib::getById($eAsset['id'])), $regime.' : la fiche dit la même valeur nette fin 2028');

			$vncRegister = round($this->readRegisterRow($eAsset, $eFinancialYear2028)['netFinancialValue'], 2);

			AssetLib::dispose(AssetLib::getById($eAsset['id']), [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => '2029-06-30',
			], simulate: FALSE);

			// Le plan ne dote plus rien en 2029, le segment étant à 0 : ce qui sort est la valeur nette du registre de 2028.
			$this->assertEquals($vncRegister, AssetLib::getNetValue(AssetLib::getById($eAsset['id'])), $regime.' : mis au rebut en 2029, la fiche sort pour la valeur nette du registre de 2028');

		});

	}

	/**
	 * Un bien soldé sans valeur résiduelle n'a plus rien au bilan : ni dépréciation ni changement de durée.
	 */
	public function testFullyAmortizedWithoutResidual(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = self::asset($eFinancialYear2026, ['value' => 1200.0, 'economicDuration' => 12, 'fiscalDuration' => 12]);
		AssetLib::amortizeAll($eFinancialYear2026);

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals([FALSE, FALSE], [$eAsset->acceptDepreciate(), $eAsset->acceptRevise()], 'rien ne reste au bilan');

	}

	/**
	 * Dépréciation de 100 fin 2026, durée changée ensuite, sur 1 200, valeur résiduelle 200, 36 mois depuis le
	 * 01/01/2026 : 333,33 en 2026, puis le segment de la dépréciation part de 666,67 − 100 = 566,67. À la fin du plan,
	 * le cumul des amortissements plus le 29 égale la base, 1 000, quelle que soit l'année du changement de durée.
	 *
	 * Changée en 2027, la révision tombe dans le même exercice que le segment de la dépréciation, qui donne la base
	 * (`RevisionLib::getForBase()`). Changée en 2028, la base est celle que la page pose (`revision.p.php`).
	 *
	 * Le panneau de révision montre la valeur nette comptable à l'ouverture de l'exercice, résiduelle et 29 compris, et
	 * la base qui repart à part.
	 *
	 * Comptabilité complète seule : la dépréciation est refusée au livre des recettes (`Depreciation::acceptWrite()`).
	 */
	public function testDurationChangedAfterDepreciation(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();
		$this->setRegimes(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		foreach(['2027' => [766.67, 566.67], '2028' => [483.33, 283.33]] as $year => [$netValueExpected, $segmentBaseExpected]) {

			$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

			$eAsset = self::asset($eFinancialYear2026, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 36]);
			$eAsset = AssetLib::getById($eAsset['id']);

			$fw = $this->buildDotation($eAsset, $eFinancialYear2026, 100.0);

			$this->assertTrue($fw->ko() === FALSE, 'durée changée en '.$year.' : la dépréciation de 100 passe, lu : '.json_encode($fw->get()));

			$eFinancialYear = $this->findFinancialYearByYear($year);
			$eAsset = AssetLib::getById($eAsset['id']);

			$this->assertEquals(
				[$netValueExpected, $segmentBaseExpected],
				[RevisionLib::getNetValueAt($eAsset, $eFinancialYear), RevisionLib::getSegmentBaseAt($eAsset, $eFinancialYear)],
				'durée changée en '.$year.' : valeur nette comptable et base qui repart, à l\'ouverture de l\'exercice'
			);

			// Les valeurs que la page pose elle-même (`revision.p.php`), puis la saisie par build().
			$eRevision = new Revision([
				'asset' => $eAsset,
				'type' => Revision::DURATION,
				'date' => $eFinancialYear['startDate'],
				'financialYear' => $eFinancialYear,
				'amortizableBase' => RevisionLib::getSegmentBaseAt($eAsset, $eFinancialYear),
				'durationOld' => (int)$eAsset['economicDuration'],
			]);

			$fw = new \FailWatch();

			$eRevision->build(RevisionLib::getPropertiesCreate(), ['durationNew' => 48, 'reason' => 'Usure']);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('révision du décor refusée : '.json_encode($fw->get())));

			RevisionLib::create($eRevision);

			$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));
			$cumulated = (float)end($table)['amortizationValueCumulated'];

			$this->assertEquals(1000.0, round($cumulated + 100.0, 2), 'durée changée en '.$year.' : à la fin du plan, cumul des amortissements et 29 font la base, sans la dépasser');

		}

	}

	/**
	 * La colonne « VNC fin » du plan de la fiche dit la valeur nette comptable, comme le registre : valeur résiduelle et
	 * 29 compris (`AssetLib::getNetValueFrom()`). Sur 1 200, valeur résiduelle 200 : soldé en douze mois, la fin 2026
	 * dit 200 ; sur 36 mois, 1 200 − 333,33 = 866,67 ; sur 36 mois déprécié de 100 fin 2026, 766,67.
	 */
	public function testPlanNetValueCountsResidual(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		foreach([[12, 0.0, 200.0], [36, 0.0, 866.67], [36, 100.0, 766.67]] as [$duration, $dotation, $expected]) {

			$eAsset = self::asset($eFinancialYear2026, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => $duration, 'fiscalDuration' => $duration]);

			if($dotation > 0) {
				$fw = $this->buildDotation(AssetLib::getById($eAsset['id']), $eFinancialYear2026, $dotation);
				$this->assertTrue($fw->ko() === FALSE, 'la dépréciation du décor passe, lu : '.json_encode($fw->get()));
			}

			$this->assertEquals($expected, $this->readPlanNetValue(AssetLib::getById($eAsset['id']), '2026'), $duration.' mois, déprécié de '.$dotation.' : « VNC fin » 2026 du plan de la fiche');

		}

	}

	/**
	 * La colonne « VNC fin » de l'exercice, telle que la fiche la reçoit (`index.p.php`).
	 */
	private function readPlanNetValue(Asset $eAsset, string $year): float {

		foreach(AmortizationLib::computeTable($eAsset) as $period) {

			if(substr($period['financialYear']['startDate'], 0, 4) === $year) {
				return DepreciationLib::getNetValueAtPeriodEnd($eAsset, $period);
			}

		}

		throw new \Exception('aucune période '.$year.' au plan');

	}

	/**
	 * Une dotation saisie comme la page la poste (`depreciation.p.php`) : la fiche et l'exercice posés, puis build(), et
	 * l'écriture si build() n'a rien refusé. Rend le FailWatch, que le cas lit pour un montant refusé.
	 */
	private function buildDotation(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): \FailWatch {

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['endDate'],
			'way' => Depreciation::DOTATION,
		]);

		$fw = new \FailWatch();

		$eDepreciation->build(DepreciationLib::getPropertiesCreate(), ['amount' => $amount, 'type' => Depreciation::NORMAL, 'reason' => 'Sinistre']);

		if($fw->ko() === FALSE) {
			DepreciationLib::create($eDepreciation);
		}

		return $fw;

	}

	/** La base du segment que la dépréciation de l'exercice a ouvert. */
	private function readSegmentBase(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$eRevision = RevisionLib::getByFinancialYearForAsset($eAsset, $eFinancialYear, Revision::DEPRECIATION);

		$this->assertTrue($eRevision->notEmpty(), 'la dépréciation de l\'exercice ouvert le '.$eFinancialYear['startDate'].' a ouvert un segment');

		return (float)$eRevision['amortizableBase'];

	}

	/** Le débit d'une classe de compte que le journal porte pour la fiche, par année. */
	private function readDebitByYear(Asset $eAsset, string $class): array {

		$years = [];

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if(str_starts_with($eOperation['accountLabel'], $class) and $eOperation['type'] === \journal\OperationElement::DEBIT) {
				$year = mb_substr($eOperation['date'], 0, 4);
				$years[$year] = round(array_key_exists($year, $years) ? $years[$year] + (float)$eOperation['amount'] : (float)$eOperation['amount'], 2);
			}

		}

		return $years;

	}

	/**
	 * Les exercices 2028 à 2030, copies de 2027, avec le plan comptable dupliqué par
	 * `AccountLib::duplicateForFinancialYear()`. Tout vit dans la transaction du test.
	 */
	private function addYears(): void {

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');

		foreach(['2028', '2029', '2030'] as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN,
				'incomeTax' => NULL,
				'createdBy' => $this->getUser(),
			] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType', 'taxSystem']));

			// Sans build() : les valeurs recopiées de 2027 l'ont passé à sa création, seules les dates changent, et elles
			// ne chevauchent aucun exercice de F5 (startDate.overlap, endDate.overlap).
			\financialYear\FinancialYear::model()->insert($eFinancialYear);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose sur les cinq exercices à chaque tour,
	 * comme `RegisterNetValueTest::setRegimes()`. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	private function setRegimes(string $accountingMode, bool $hasVat): void {

		foreach(self::YEARS as $year) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), [
				'accountingMode' => $accountingMode,
				'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
			]);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, '2026-01-01');

	}

	/** La ligne de la fiche au registre de l'exercice, lue comme le registre la lit. */
	private function readRegisterRow(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		foreach(AmortizationLib::getByFinancialYear($eFinancialYear, 'asset') as $row) {
			if($row['id'] === $eAsset['id']) {
				return $row;
			}
		}

		$this->assertTrue(FALSE, 'la fiche '.$eAsset['id'].' figure au registre de l\'exercice ouvert le '.$eFinancialYear['startDate']);

		return [];

	}

}
?>
