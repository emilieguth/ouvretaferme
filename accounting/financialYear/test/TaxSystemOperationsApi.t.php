<?php
namespace financialYear;

/**
 * `PUT financialYear/{id}` suit la même règle que le formulaire (`TaxSystemOperations`) : `build()` est le seul
 * passage, et l'étape `taxSystem.operations` y refuse un changement de régime sur un exercice qui porte des écritures,
 * sauf entre les deux réels. L'API compte elle-même les écritures (`nOperation`) avant de construire.
 *
 * Les exercices sont posés en 1914 et 1916, loin des exercices de la structure de référence, et la transaction du
 * harnais les annule. Lancement : dev/test package=financialYear file=TaxSystemOperationsApi
 */
class TaxSystemOperationsApiTest extends \dev\ApiTest {

	const DESCRIPTION = 'Écriture du décor du régime figé';

	protected function getTransactionModel(): \ModuleModel {
		return new FinancialYearModel();
	}

	public function tearDown(): void {

		parent::tearDown();

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** La création refuse au-delà de deux exercices ouverts : le cas libère une place. */
	private function closeOpenFinancialYears(): void {

		// Sans ClosingLib::closeFinancialYear(), qui joue écritures, reports et documents quand le cas ne veut que libérer une place d'exercice ouvert
		foreach(FinancialYearLib::getOpenFinancialYears() as $eFinancialYear) {
			FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::CLOSE]);
		}

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function create(string $year, string $taxSystem, string $accountingType = FinancialYear::CASH): int {

		$this->closeOpenFinancialYears();

		$created = $this->callApi('POST', 'financialYear', body: [
			'taxSystem' => $taxSystem,
			'incomeTax' => ($taxSystem === FinancialYear::MICRO_BA) ? NULL : FinancialYear::IR,
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => $accountingType,
			'plan' => FinancialYear::AGRICULTURAL,
		]);

		$this->assertEquals(201, $created['status'], 'décor : l\'exercice '.$year.' se crée');

		return $created['body']['id'];

	}

	/**
	 * Une écriture dans l'exercice, sans OperationLib : le cas ne veut que le compte que l'API relit, et une saisie
	 * complète demanderait sa contrepartie, qui n'est pas son objet.
	 */
	private function createOperation(int $id): void {

		$eOperation = new \journal\Operation([
			'financialYear' => new FinancialYear(['id' => $id]),
			'date' => FinancialYearLib::getById($id)['startDate'],
			'accountNumber' => '70111',
			'accountLabel' => \account\AccountLabelLib::pad('70111'),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => self::DESCRIPTION,
			'type' => \journal\Operation::CREDIT,
			'amount' => 100.0,
			'vatRate' => 0.0,
			'isOpening' => FALSE,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'paymentMethod' => new \payment\Method(),
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	// Une écriture fige le type de comptabilité : la route ne l'écrit plus, et n'accepte que celui de l'exercice
	private function update(int $id, string $taxSystem, string $accountingType = FinancialYear::CASH): array {

		return $this->callApi('PUT', 'financialYear/{id}', body: [
			'taxSystem' => $taxSystem,
			'incomeTax' => ($taxSystem === FinancialYear::MICRO_BA) ? NULL : FinancialYear::IR,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => $accountingType,
		], get: ['id' => $id]);

	}

	public function testAnOperationFreezesTheTaxSystem(): void {

		$id = $this->create('1914', FinancialYear::MICRO_BA);
		$this->createOperation($id);

		$refused = $this->update($id, FinancialYear::BA_REEL_SIMPLIFIE);

		$this->assertEquals(400, $refused['status'], 'le micro-BA ne passe pas au réel avec une écriture');
		$this->assertEquals('FinancialYear::taxSystem.operations', $refused['body'][0]['code'] ?? NULL, 'refusé par son nom');

		$read = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $id]);
		$this->assertEquals(FinancialYear::MICRO_BA, $read['body']['taxSystem'] ?? NULL, 'le régime enregistré n\'a pas bougé');

	}

	/**
	 * Une écriture enregistrée entre le comptage de la page et l'enregistrement : `build()` a admis le changement sur
	 * un compte à zéro, `update()` le relit sous verrou et le refuse.
	 */
	public function testAnOperationRecordedSinceTheCountIsSeen(): void {

		$id = $this->create('1914', FinancialYear::MICRO_BA);

		$eFinancialYear = FinancialYearLib::getById($id);
		$eFinancialYear['nOperation'] = 0;
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		$fw = new \FailWatch();

		$eFinancialYear->build(['taxSystem', 'incomeTax'], ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IR], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'sans écriture au comptage, le changement est admis ('.$fw.')');

		$this->createOperation($id);

		FinancialYearLib::update($eFinancialYear, ['taxSystem', 'incomeTax']);

		$this->assertTrue($fw->has('FinancialYear::operationsRecorded'), 'l\'écriture enregistrée depuis le comptage le refuse');
		$this->assertEquals(FinancialYear::MICRO_BA, FinancialYearLib::getById($id)['taxSystem'], 'le régime enregistré n\'a pas bougé');

	}

	public function testWithoutOperationTheTaxSystemChanges(): void {

		$id = $this->create('1914', FinancialYear::MICRO_BA);

		$this->assertEquals(200, $this->update($id, FinancialYear::BA_REEL_SIMPLIFIE)['status'], 'sans écriture, le micro-BA passe au réel');

	}

	public function testBetweenRealsStaysOpen(): void {

		$id = $this->create('1916', FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::ACCRUAL);
		$this->createOperation($id);

		$this->assertEquals(200, $this->update($id, FinancialYear::BA_REEL_NORMAL, FinancialYear::ACCRUAL)['status'], 'le réel simplifié passe au réel normal avec une écriture');

		$read = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $id]);
		$this->assertEquals(FinancialYear::BA_REEL_NORMAL, $read['body']['taxSystem'] ?? NULL, 'et l\'écrit');

	}

	/**
	 * Le réel normal impose l'engagement (`accountingType.reelNormal`), et une écriture fige le type : un réel
	 * simplifié tenu en trésorerie ne passe donc pas au réel normal, au lieu d'y rester en trésorerie (glaçon G1,
	 * gestion#C4). Le refus renvoie à l'exercice suivant, le type ne se choisissant plus dans celui-ci.
	 */
	public function testBetweenRealsRefusesTheCashBasis(): void {

		$id = $this->create('1917', FinancialYear::BA_REEL_SIMPLIFIE);
		$this->createOperation($id);

		$response = $this->update($id, FinancialYear::BA_REEL_NORMAL);

		$this->assertEquals(400, $response['status'], 'le réel normal en trésorerie est refusé');
		$this->assertEquals('FinancialYear::taxSystem.accrualFrozen', $response['body'][0]['code'] ?? NULL, 'par son nom');
		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, FinancialYearLib::getById($id)['taxSystem'], 'le régime enregistré n\'a pas bougé');

	}

}
?>
