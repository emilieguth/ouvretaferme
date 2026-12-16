<?php
namespace financialYear;

/**
 * Les dotations aux amortissements saisies à la main doivent être signalées avant la clôture.
 *
 * Le défaut qu'on prévient : la clôture appelle amortizeAll(), qui calcule les dotations depuis les
 * fiches d'immobilisation sans jamais regarder le journal. Une dotation déjà saisie à la main n'est
 * donc pas remplacée, elle est doublée — et rien ne le dit, la balance restant équilibrée des deux
 * côtés. Mesuré sur la copie de production : 13 structures concernées, 90 écritures, 201 851 €.
 *
 * Le contrôle repose sur trois filtres, et le test les couvre un par un parce qu'aucun n'est
 * redondant : le lien vers la fiche sépare ce qu'a écrit la clôture de ce qu'a saisi l'utilisateur,
 * isOpening écarte les à-nouveaux générés, la date écarte les à-nouveaux saisis à la main — ceux-là
 * portent isOpening = 0 et sont parfaitement légitimes pour une structure qui arrive avec un
 * historique.
 *
 * Lancement : dev/test package=financialYear file=ManualAmortizationCheck
 */
class ManualAmortizationCheckTest extends \account\AccountingTest {

	private function eFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/**
	 * Le code journal des écritures que ce test pose.
	 *
	 * Il était pris sur la dernière écriture de l'exercice, donc sur ce que les essais manuels y ont
	 * laissé. Le code des opérations diverses existe dans tout plan comptable et ne dépend de rien.
	 */
	private function eJournalCode(): \journal\JournalCode {

		return \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

	}

	/** Une immobilisation posée par le test, plutôt que la dernière du registre. */
	private function createAsset(): \asset\Asset {

		$e = new \asset\Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 3000.0,
			'residualValue' => 0.0,
			'description' => 'TEST dotation manuelle '.uniqid(),
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 36,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 36,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'endDate' => '2026-12-31',
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($e);

		return \asset\AssetLib::getById($e['id']);

	}

	/**
	 * accountNumber est la classe du plan (28, 139) et accountLabel le compte détaillé qui en
	 * dépend : Operation::accountLabel.inconsistency exige que le second commence par le premier.
	 */
	private function createOperation(FinancialYear $eFinancialYear, string $accountNumber, string $accountLabel, string $date, bool $isOpening = FALSE): \journal\Operation {


		return \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $this->eJournalCode()['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'Test dotation manuelle',
			'document' => 'Test dotation manuelle',
			'amount' => 100.00,
			'type' => \journal\Operation::CREDIT,
			'isOpening' => $isOpening,
			'vatRate' => 0,
		]);

	}

	public function testManualAmortizationIsReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$before = \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds();

		// Le cas à attraper : une dotation saisie à la main, en cours d'exercice, sans fiche.
		$eManual = $this->createOperation($eFinancialYear, '28', '28154000', $eFinancialYear['endDate']);

		$after = \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds();

		$this->assertTrue(in_array($eManual['id'], $after), 'la dotation saisie à la main est signalée');
		$this->assertEquals(count($before) + 1, count($after), 'et elle est la seule nouveauté');

	}

	public function testGrantAmortizationIsReportedToo(): void {

		$eFinancialYear = $this->eFinancialYear();

		// Une reprise de subvention (139x) suit le même chemin : amortizeGrant() l'écrit aussi à la
		// clôture, donc une saisie manuelle s'y double de la même façon.
		$eManual = $this->createOperation($eFinancialYear, '139', '13910000', $eFinancialYear['endDate']);

		$this->assertTrue(
			in_array($eManual['id'], \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds()),
			'une reprise de subvention saisie à la main est signalée aussi'
		);

	}

	public function testOpeningEntriesAreNotReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		// Un à-nouveau généré par la clôture précédente porte isOpening = 1.
		$eGenerated = $this->createOperation($eFinancialYear, '28', '28154000', $eFinancialYear['startDate'], isOpening: TRUE);

		// Un à-nouveau saisi à la main porte isOpening = 0 : seule sa date le distingue, et c'est
		// pour lui que le filtre sur startDate existe. C'est le cas d'une structure qui arrive dans
		// l'outil avec un historique d'amortissements — rien à corriger, rien à signaler.
		$eManualOpening = $this->createOperation($eFinancialYear, '28', '28154000', $eFinancialYear['startDate']);

		$reported = \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds();

		$this->assertTrue(in_array($eGenerated['id'], $reported) === FALSE, 'un à-nouveau généré n\'est pas signalé');
		$this->assertTrue(in_array($eManualOpening['id'], $reported) === FALSE, 'un à-nouveau saisi à la main non plus');

	}

	public function testAmortizationLinkedToAnAssetIsNotReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$eAsset = $this->createAsset();

		$eLinked = $this->createOperation($eFinancialYear, '28', '28154000', $eFinancialYear['endDate']);

		// Sans le lien, l'écriture est signalée : on le vérifie avant de le poser, sinon l'assertion
		// finale passerait aussi bien sur une requête qui ne trouve jamais rien.
		$this->assertTrue(
			in_array($eLinked['id'], \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds()),
			'sans lien vers une fiche, l\'écriture est bien signalée'
		);

		\asset\AssetLib::attach(new \journal\OperationAsset([
			'operation' => $eLinked,
			'asset' => $eAsset,
			'amount' => 100.00,
			'mode' => \journal\OperationAsset::MATCH,
		]));

		$this->assertTrue(
			in_array($eLinked['id'], \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear)->getIds()) === FALSE,
			'une fois rattachée à une fiche, elle ne l\'est plus'
		);

	}

}
?>
