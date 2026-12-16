<?php
namespace overview;

/**
 * Le libellé que le bilan détaillé donne à un compte, que l'écran montre quand le plan ne nomme pas ce
 * numéro (BalanceSheetModelUi::getAccountDescription()). C'est le nom que l'écran montrait : celui de
 * la ligne d'à-nouveau de l'exercice affiché, à défaut celui de sa première écriture par date puis par
 * identifiant, à défaut le même choix sur l'exercice comparé. Jamais le plus petit libellé, qui préfère
 * une pièce datée « 01/03 … » au nom d'un prêt.
 *
 * Sur F5, où 2026 et 2027 sont ouverts : 2027 se compare à 2026. Chaque cas pose ses comptes sous un numéro que le décor ne porte
 * pas, pour ne lire que ce qu'il écrit.
 *
 * Lancement : dev/test package=overview file=BalanceSheetDescription
 */
class BalanceSheetDescriptionTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DEBTOR = '46700091';
	const DEBTOR_OTHER = '46700092';
	const DEBTOR_PREVIOUS = '46700093';
	const SUPPLIER = '40100000';
	const BANK = '51200000';

	public function testOpeningLineNamesTheAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createOpening($eFinancialYear, self::DEBTOR, 'Prêt consenti à la coopérative', 1000.0);
		$this->createLine($eFinancialYear, '2026-01-02', self::DEBTOR, '01/02 remboursement partiel', 100.0, \journal\Operation::CREDIT);

		$this->assertEquals('Prêt consenti à la coopérative', $this->getDescription($eFinancialYear, new \financialYear\FinancialYear(), 'currentAssets', self::DEBTOR), 'l\'à-nouveau nomme le compte, même devant un libellé plus petit');

	}

	public function testFirstLineByDateNamesTheAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Écrite d'abord, datée après : l'ordre d'écriture ne décide pas
		$this->createLine($eFinancialYear, '2026-03-05', self::DEBTOR, 'Avance sur récolte', 200.0, \journal\Operation::DEBIT);
		$this->createLine($eFinancialYear, '2026-03-01', self::DEBTOR, 'Zones humides, avance', 300.0, \journal\Operation::DEBIT);

		$this->assertEquals('Zones humides, avance', $this->getDescription($eFinancialYear, new \financialYear\FinancialYear(), 'currentAssets', self::DEBTOR), 'la première écriture par date nomme le compte');

		// Deux écritures du même jour : la première écrite l'emporte
		$this->createLine($eFinancialYear, '2026-03-01', self::DEBTOR_OTHER, 'Zéphyr, première écrite', 200.0, \journal\Operation::DEBIT);
		$this->createLine($eFinancialYear, '2026-03-01', self::DEBTOR_OTHER, 'Abeille, seconde écrite', 300.0, \journal\Operation::DEBIT);

		$this->assertEquals('Zéphyr, première écrite', $this->getDescription($eFinancialYear, new \financialYear\FinancialYear(), 'currentAssets', self::DEBTOR_OTHER), 'à date égale, la première écrite nomme le compte');

	}

	public function testDisplayedFinancialYearNamesTheAccountBeforeTheComparedOne(): void {

		$eFinancialYear = $this->financialYearByYear('2027');
		$eFinancialYearComparison = $this->financialYearByYear('2026');

		$this->createLine($eFinancialYearComparison, '2026-06-01', self::DEBTOR, 'Avance de l\'exercice comparé', 400.0, \journal\Operation::DEBIT);
		$this->createLine($eFinancialYear, '2027-06-01', self::DEBTOR, 'Zinc, avance de l\'exercice affiché', 500.0, \journal\Operation::DEBIT);
		$this->createLine($eFinancialYearComparison, '2026-06-01', self::DEBTOR_PREVIOUS, 'Avance soldée avant l\'exercice affiché', 600.0, \journal\Operation::DEBIT);

		$this->assertEquals('Zinc, avance de l\'exercice affiché', $this->getDescription($eFinancialYear, $eFinancialYearComparison, 'currentAssets', self::DEBTOR), 'l\'exercice affiché nomme le compte avant l\'exercice comparé');
		$this->assertEquals('Avance soldée avant l\'exercice affiché', $this->getDescription($eFinancialYear, $eFinancialYearComparison, 'currentAssets', self::DEBTOR_PREVIOUS), 'sans écriture dans l\'exercice affiché, l\'exercice comparé nomme le compte');

	}

	public function testThirdPartiesOfACollectiveAccountShareItsFirstLine(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createLine($eFinancialYear, '2026-01-01', self::SUPPLIER, 'Zygène, facture la plus ancienne', 700.0, \journal\Operation::CREDIT, $this->createThirdParty());
		$this->createLine($eFinancialYear, '2026-12-01', self::SUPPLIER, '01/12 facture récente', 800.0, \journal\Operation::CREDIT, $this->createThirdParty());

		$this->assertEquals('Zygène, facture la plus ancienne', $this->getDescription($eFinancialYear, new \financialYear\FinancialYear(), 'debts', self::SUPPLIER), 'la première écriture du compte collectif, tous tiers confondus, nomme le compte');

	}

	private function getDescription(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $category, string $accountLabel): ?string {

		[$data] = BalanceSheetLib::getData($eFinancialYear, $eFinancialYearComparison, isDetailed: TRUE);

		return $data[$category][$accountLabel]['description'];

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur du décor '.uniqid(),
		]);

		// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createOpening(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, string $description, float $amount): void {

		$this->createPiece($eFinancialYear, $eFinancialYear['startDate'], $accountLabel, $description, $amount, \journal\Operation::DEBIT, new \thirdParty\ThirdParty(), TRUE);

	}

	private function createLine(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, string $description, float $amount, string $type, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): void {

		$this->createPiece($eFinancialYear, $date, $accountLabel, $description, $amount, $type, $eThirdParty, FALSE);

	}

	/**
	 * Une ligne sur $accountLabel et sa contrepartie en banque, sous le libellé « Contrepartie » qui ne
	 * nomme aucun compte du cas. Le numéro de compte est la classe à trois chiffres, seule assurée
	 * d'exister dans le plan de comptes du décor.
	 *
	 * Sans build() : il ne construit pas isOpening, que seule l'ouverture pose, et c'est lui que le choix
	 * du libellé lit. Le cas éprouve ce choix, pas la saisie.
	 */
	private function createPiece(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, string $description, float $amount, string $type, \thirdParty\ThirdParty $eThirdParty, bool $isOpening): void {

		$hash = \journal\OperationLib::generateHash($isOpening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode($isOpening ? \journal\JournalSetting::JOURNAL_CODE_OD_BILAN : \journal\JournalSetting::JOURNAL_CODE_OD);

		$lines = [
			[$accountLabel, $type, $description, $eThirdParty],
			[self::BANK, ($type === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, 'Contrepartie', new \thirdParty\ThirdParty()],
		];

		foreach($lines as [$label, $lineType, $lineDescription, $eLineThirdParty]) {

			\journal\OperationLib::create(new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'account' => \account\AccountLib::askByClass(mb_substr($label, 0, 3)),
				'accountNumber' => mb_substr($label, 0, 3),
				'accountLabel' => $label,
				'thirdParty' => $eLineThirdParty,
				'date' => $date,
				'documentDate' => $date,
				'paymentDate' => NULL,
				'description' => $lineDescription,
				'document' => 'Pièce du décor',
				'amount' => $amount,
				'type' => $lineType,
				'hash' => $hash,
				'isOpening' => $isOpening,
			]));

		}

	}

}
?>
