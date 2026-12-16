<?php
namespace taxReturn;

/**
 * La 2065 avec la 2033 d'une société au réel simplifié hors bénéfice agricole, à l'impôt sur les sociétés, sous le plan
 * général (audit du 08/12/2026, n° 11) : getData2033() de bout en bout, depuis l'exercice et ses écritures. La
 * correspondance du plan général est couverte sans base par Form2033 ; ce fichier vérifie que l'exercice la choisit.
 *
 * Le décor est l'exercice 2026 de F5 (`FixtureLib`), passé à ce régime dans la transaction d'AccountingTest. Chaque cas
 * compare la liasse avant et après ses pièces, sans dépendre des soldes du décor.
 *
 * Lancement : dev/test package=taxReturn file=Form2033TaxSystemGeneral
 */
class Form2033TaxSystemGeneralTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * build() dirait si le régime se choisit encore sur cet exercice : le test veut seulement un exercice à ce régime,
	 * quel que soit l'état qui en aurait permis la saisie.
	 */
	public function setUp(): void {

		parent::setUp();

		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2026'), [
			'taxSystem' => \financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL,
			'incomeTax' => \financialYear\FinancialYear::IS,
			'plan' => \financialYear\FinancialYear::GENERAL,
		]);

		// getAll() garde les exercices lus pour la requête, que rien ne change d'ordinaire en cours de route
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La transaction annule le régime posé : les exercices gardés pour la requête ne doivent pas lui survivre.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'exercice choisit la 2065 avec la 2033, et un exercice clos en 2026 se lit sur le millésime 2026 avec son bandeau. */
	public function testForm(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(TaxReturnLib::FORM_2065_2033, TaxReturnLib::getForm($eFinancialYear), 'au réel simplifié hors bénéfice agricole, à l\'IS');
		$this->assertEquals(FALSE, $eFinancialYear->isAgriculturalPlan(), 'sous le plan général');
		$this->assertEquals(TaxReturnLib::VERSION_AHEAD, TaxReturnLib::getVersionGap($eFinancialYear, TaxReturnLib::FORM_2065_2033), 'le millésime 2027 n\'est pas encore paru');

	}

	/**
	 * Au plan général, 604 est un achat d'études et de prestations, une charge externe, et 6284 des frais de
	 * recrutement, pas une cotisation (S33-2, S33-7).
	 */
	public function testGeneralPlan(): void {

		$before = $this->getData()['taxReturn']['cases'];

		$this->createPiece([
			[\journal\Operation::DEBIT, '604', 100.0],
			[\journal\Operation::DEBIT, '6284', 30.0],
			[\journal\Operation::DEBIT, '6281', 40.0],
			[\journal\Operation::CREDIT, '512', 170.0],
		]);

		$data = $this->getData();
		$after = $data['taxReturn']['cases'];

		$this->assertEquals(FALSE, $data['isEmpty'], 'la liasse se calcule');
		$this->assertEquals(0, $after['238'] - $before['238'], '604 quitte les approvisionnements');
		$this->assertEquals(170, $after['242'] - $before['242'], 'pour les charges externes, avec 6281 et 6284');
		$this->assertEquals(40, $after['260'] - $before['260'], 'seul 6281 est une cotisation');
		$this->assertEquals(170, $after['264'] - $before['264'], 'les charges d\'exploitation');
		$this->assertEquals([], array_intersect(['60400000', '62840000', '62810000'], array_map(strval(...), array_keys($data['taxReturn']['unclassified']))), 'aucun de ces comptes n\'est non classé');

	}

	private function getData(): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		// L'identité de la liasse lit le nom et le SIRET de la structure
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		return TaxReturnLib::getData2033($eStructure, $eFinancialYear, \structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate']));

	}

	/**
	 * Une pièce sur l'exercice 2026 de F5, une ligne par [type, compte, montant].
	 */
	private function createPiece(array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$type, $accountNumber, $amount]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'date' => '2026-06-15',
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'description' => 'Charges externes',
				'type' => $type,
				'amount' => $amount,
			]);

		}

	}

}
?>
