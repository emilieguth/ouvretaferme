<?php
namespace financialYear;

/**
 * Le rapprochement des amortissements cumulés du registre avec les comptes 28x du journal.
 *
 * Le contrôle du brut ne suffit pas : deux registres portant les mêmes valeurs d'acquisition
 * peuvent différer entièrement sur ce qui a été amorti, et c'est alors la valeur nette du bilan qui
 * est fausse. Cas réel à l'origine du contrôle : une structure dont les fiches avaient été reprises
 * avec les cumuls de l'exercice précédent, 26 686,41 € d'écart sur sept comptes, invisible parce
 * que seul le brut était rapproché.
 *
 * Lancement : dev/test package=financialYear file=ClosingAmortizationCheck
 */
class ClosingAmortizationCheckTest extends \account\AccountingTest {

	/**
	 * Sans aucune écriture 28x sur l'exercice, `getAmortizationDiscrepancies()` ne rapproche rien et
	 * se tait : ces cas éprouvent le rapprochement, pas cette garde. Un à-nouveau sur la classe 218,
	 * qu'aucun cas ne lit, lui donne de quoi rapprocher.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->createAmortizationOperation($this->eFinancialYear(), '28180000', 500.0);

	}

	private function eFinancialYear(): FinancialYear {

		return FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/** Une écriture d'amortissement au crédit du 28x, comme un à-nouveau en poserait une. */
	private function createAmortizationOperation(FinancialYear $eFinancialYear, string $accountLabel, float $amount): void {

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => mb_substr($accountLabel, 0, 4),
			'accountLabel' => $accountLabel,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test amortissements cumulés',
			'document' => 'Test amortissements cumulés',
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'isOpening' => TRUE,
			'vatRate' => 0,
		]);

	}

	/**
	 * Une fiche de 10 000 € reprise à l'ouverture de l'exercice, qui porte 4 000 € au registre :
	 * `AssetLib::create()` calcule le cumul repris sur le plan théorique, deux ans d'un plan de cinq.
	 */
	private function createAsset(string $accountLabel = '21540000'): \asset\Asset {

		$eFinancialYear = $this->eFinancialYear();

		return \asset\AssetFixtureTest::asset($eFinancialYear, [
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'value' => 10000.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'description' => 'TEST cumul '.uniqid(),
		]);

	}

	/**
	 * Les écarts se mesurent en relatif sur la classe 215, la seule que ces fiches touchent : un cas
	 * ne suppose rien de ce que l'exercice porte avant lui.
	 */
	private function gap215(): float {

		$discrepancies = \asset\AssetLib::getAmortizationDiscrepancies($this->eFinancialYear());

		return round($discrepancies['215']['gap'] ?? 0.0, 2);

	}

	public function testRegisterWithoutJournalIsReported(): void {

		$before = $this->gap215();

		$this->createAsset();

		$this->assertEquals(round($before + 4000.0, 2), $this->gap215(), 'un cumul au registre sans écriture creuse l\'écart');

	}

	public function testJournalWithoutRegisterIsReported(): void {

		$before = $this->gap215();

		$this->createAmortizationOperation($this->eFinancialYear(), '28154000', 2500.0);

		$this->assertEquals(round($before - 2500.0, 2), $this->gap215(), 'une écriture sans cumul au registre creuse l\'écart en sens inverse');

	}

	/** Le témoin : registre et journal qui disent la même chose ne remontent rien. */
	public function testMatchingRegisterAndJournalAreSilent(): void {

		$before = $this->gap215();

		$this->createAsset();
		$this->createAmortizationOperation($this->eFinancialYear(), '28154000', 4000.0);

		$this->assertEquals($before, $this->gap215(), 'un cumul couvert par son écriture ne creuse aucun écart');

	}

	/**
	 * Sous le seuil d'un euro, l'arrondi ne fait pas sonner le contrôle.
	 *
	 * Sur la classe 213, qu'aucun autre cas ne mouvemente : l'écart s'y lit en absolu.
	 */
	public function testRoundingIsIgnored(): void {

		$eFinancialYear = $this->eFinancialYear();

		$this->createAsset('21300000');

		$this->createAmortizationOperation($eFinancialYear, '28130000', 4000.40);

		$discrepancies = \asset\AssetLib::getAmortizationDiscrepancies($eFinancialYear);

		$this->assertEquals(FALSE, isset($discrepancies['213']), 'quarante centimes ne font pas un écart');

	}

	/** Le témoin du seuil : deux euros, eux, sonnent. */
	public function testGapAboveThresholdIsReported(): void {

		$eFinancialYear = $this->eFinancialYear();

		$this->createAsset('21300000');

		$this->createAmortizationOperation($eFinancialYear, '28130000', 4002.00);

		$discrepancies = \asset\AssetLib::getAmortizationDiscrepancies($eFinancialYear);

		$this->assertEquals(-2.0, round($discrepancies['213']['gap'] ?? 0.0, 2), 'deux euros font un écart');

	}

}
?>
