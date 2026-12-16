<?php
namespace financialYear;

/**
 * `importFec step=bank` signale une banque numérotée dont le compte ne porte aucun à-nouveau, quand les
 * à-nouveaux de l'exercice ouvert portent une banque sur un autre sous-compte de 512
 * (`RepriseLib::getBankIncoherences()`). Constat d'une reprise ISTEA : à-nouveau sur 51210000, banque
 * connectée sur 512, son grand livre sans à-nouveau.
 *
 * L'exercice est posé en 2098, une année que le décor F1 ne porte pas, et la transaction le retire.
 * Les banques ne sont pas écrites : la fonction ne lit que leur identifiant et leur numéro.
 *
 * Lancement : dev/test package=financialYear file=RepriseBank
 */
class RepriseBankTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		// Sans build() ni FinancialYearLib::create() : build() refuserait un exercice ouvert de plus à côté
		// de ceux du décor, et create() écrirait en base commune pour rien
		$this->eFinancialYear = new FinancialYear([
			'startDate' => '2098-01-01',
			'endDate' => '2098-12-31',
			'status' => FinancialYear::OPEN,
			'accountingType' => FinancialYear::CASH,
			'taxSystem' => FinancialYear::MICRO_BA,
			'legalCategory' => 1000,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($this->eFinancialYear);

	}

	/** Un à-nouveau équilibré : le compte au débit, le résultat en face. */
	private function createOpening(string $accountLabel, float $amount): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode('OD');

		foreach([[$accountLabel, \journal\Operation::DEBIT], ['12000000', \journal\Operation::CREDIT]] as [$label, $type]) {

			// Sans build() : le décor pose l'à-nouveau tel que l'ouverture l'écrit, sans passer par la saisie
			$eOperation = new \journal\Operation([
				'financialYear' => $this->eFinancialYear,
				'date' => '2098-01-01',
				'occurredAt' => '2098-01-01',
				'accountNumber' => substr($label, 0, 3),
				'accountLabel' => $label,
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'documentDate' => '2098-01-01',
				'description' => 'À nouveau',
				'type' => $type,
				'amount' => $amount,
				'isOpening' => TRUE,
			]);

			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function getBanks(array $accountNumbers): \Collection {

		$cBankAccount = new \Collection();

		foreach($accountNumbers as $id => $accountNumber) {
			$cBankAccount[$id] = new \bank\BankAccount(['id' => $id, 'accountNumber' => $accountNumber]);
		}

		return $cBankAccount;

	}

	public function testBankWithoutItsOpeningIsReported(): void {

		$this->createOpening('51210000', 17248.45);

		$incoherences = RepriseLib::getBankIncoherences($this->eFinancialYear, $this->getBanks([1 => '512']));

		$this->assertEquals(1, count($incoherences), 'la banque sur 512 sans à-nouveau, face à un à-nouveau sur 5121, se signale');
		$this->assertTrue(str_starts_with($incoherences[0], 'banque #1 sur 512 sans à-nouveau, à-nouveaux de banque sur 5121 (17 248,45)'), 'le signalement nomme la banque, son compte, celui des à-nouveaux et leur montant, rendu : '.$incoherences[0]);

	}

	public function testBankOnTheOpeningAccountIsCoherent(): void {

		$this->createOpening('51210000', 17248.45);

		$this->assertEquals([], RepriseLib::getBankIncoherences($this->eFinancialYear, $this->getBanks([1 => '5121'])), 'la banque sur 5121 tient son à-nouveau de 51210000');

	}

	public function testUnconnectedAccountBesideACoherentBankIsNotReported(): void {

		$this->createOpening('51200000', 500.0);
		$this->createOpening('51220000', 80.0);

		$this->assertEquals([], RepriseLib::getBankIncoherences($this->eFinancialYear, $this->getBanks([1 => '512'])), 'un sous-compte que la structure n\'a pas connecté ne rend pas incohérente la banque qui tient son à-nouveau');

	}

	public function testBankWithoutNumberIsLeftToStepBank(): void {

		$this->createOpening('51210000', 17248.45);

		$this->assertEquals([], RepriseLib::getBankIncoherences($this->eFinancialYear, $this->getBanks([1 => NULL])), 'une banque sans numéro se rattache par step=bank, elle n\'est pas jugée ici');

	}

	public function testOrphanAtZeroIsNotReported(): void {

		$this->createOpening('51210000', 0.0);

		$this->assertEquals([], RepriseLib::getBankIncoherences($this->eFinancialYear, $this->getBanks([1 => '512'])), 'un à-nouveau nul ne désigne aucune banque');

	}

}
