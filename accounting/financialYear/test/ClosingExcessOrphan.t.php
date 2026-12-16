<?php
namespace financialYear;

/**
 * Le contrôle du 145 orphelin : un solde d'amortissements dérogatoires qu'aucune fiche ne sait
 * mouvementer ne sera jamais repris — le compte ne bouge que par les fiches.
 *
 * Cas réel à l'origine du contrôle : une comptabilité importée avec 1 048,28 € au 145 en
 * à-nouveau, et des fiches reprises sans ventilation du dérogatoire (une structure du parc).
 *
 * Lancement : dev/test package=financialYear file=ClosingExcessOrphan
 */
class ClosingExcessOrphanTest extends \account\AccountingTest {

	private function eFinancialYear(): FinancialYear {

		return FinancialYearLib::getCurrentOpenFinancialYear();

	}

	private function createExcessOperation(FinancialYear $eFinancialYear, float $amount): void {

		$eOperationTemplate = \journal\Operation::model()
			->select(['id', 'journalCode' => ['id']])
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_DESC])
			->get();

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eOperationTemplate['journalCode']['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::EXCESS_AMORTIZATION_CLASS),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test à-nouveau dérogatoire',
			'document' => 'Test à-nouveau dérogatoire',
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'isOpening' => TRUE,
			'vatRate' => 0,
		]);

	}

	private function createAsset(array $values): \asset\Asset {

		$eFinancialYear = $this->eFinancialYear();

		$e = new \asset\Asset($values + [
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 6000.0,
			'residualValue' => 0.0,
			'description' => 'TEST orphelin',
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($e);

		return $e;

	}

	/**
	 * La base de test n'est pas vierge : la structure de référence porte un 145 réel (une reprise
	 * manuelle de 2,27 € sans à-nouveau en face). Le test se mesure donc en relatif.
	 */
	public function testBalanceWithoutFicheIsOrphan(): void {

		$eFinancialYear = $this->eFinancialYear();

		$baseline = \asset\AssetLib::getOrphanExcessBalance($eFinancialYear);

		$this->createExcessOperation($eFinancialYear, 1048.28);

		$this->assertEquals(round($baseline + 1048.28, 2), \asset\AssetLib::getOrphanExcessBalance($eFinancialYear), 'un solde 145 sans fiche est orphelin');

	}

	public function testExcessFicheAdoptsTheBalance(): void {

		$eFinancialYear = $this->eFinancialYear();
		$this->createExcessOperation($eFinancialYear, 1048.28);
		$this->createAsset(['isExcess' => TRUE, 'fiscalDuration' => 36]);

		$this->assertEquals(0.0, \asset\AssetLib::getOrphanExcessBalance($eFinancialYear), 'une fiche en dérogatoire adopte le solde');

	}

	public function testResumedStockAdoptsTheBalance(): void {

		$eFinancialYear = $this->eFinancialYear();
		$this->createExcessOperation($eFinancialYear, 1048.28);
		$this->createAsset(['excessAmortization' => 250.0, 'resumeDate' => $eFinancialYear['startDate']]);

		$this->assertEquals(0.0, \asset\AssetLib::getOrphanExcessBalance($eFinancialYear), 'un solde repris sur une fiche adopte le solde');

	}

}
?>
