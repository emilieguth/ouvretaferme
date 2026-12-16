<?php
namespace financialYear;

/**
 * Au livre des recettes, l'exercice se termine le 31 décembre de l'année où il commence (CGI art.
 * 64 bis), et l'API suit la même règle que le panneau : `POST financialYear` construit les dates et
 * refuse sous `endDate.civilYear`, `PUT financialYear/{id}` ne les construit jamais et refuse sous
 * `accountingMode.civilYear` en lisant les dates enregistrées (décision du 07/10/2026).
 *
 * `CashReceiptsCivilYear` couvre les mêmes règles hors de l'API.
 *
 * Les exercices sont posés en 1910 et 1912, loin des exercices de la structure de référence, et la
 * transaction du harnais les annule.
 *
 * Lancement : dev/test package=financialYear file=CashReceiptsCivilYearApi
 */
class CashReceiptsCivilYearApiTest extends \dev\ApiTest {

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

	private function getBody(string $startDate, string $endDate, string $accountingMode): array {

		return [
			'taxSystem' => FinancialYear::MICRO_BA,
			'incomeTax' => NULL,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
		];

	}

	public function testCreateIsBounded(): void {

		$this->closeOpenFinancialYears();

		$refused = $this->callApi('POST', 'financialYear', body: $this->getBody('1910-04-01', '1911-03-31', FinancialYear::CASH_RECEIPTS));

		$this->assertEquals(400, $refused['status'], 'un livre des recettes à cheval sur deux années ne se crée pas');
		$this->assertEquals('FinancialYear::endDate.civilYear', $refused['body'][0]['code'] ?? NULL);

		$created = $this->callApi('POST', 'financialYear', body: $this->getBody('1910-04-01', '1910-12-31', FinancialYear::CASH_RECEIPTS));

		$this->assertEquals(201, $created['status'], 'l\'année de création finit le 31 décembre');
		$this->assertEquals(FinancialYear::CASH_RECEIPTS, $created['body']['accountingMode'] ?? NULL);

	}

	public function testUpdateReadsStoredDates(): void {

		$this->closeOpenFinancialYears();

		$created = $this->callApi('POST', 'financialYear', body: $this->getBody('1912-04-01', '1913-03-31', FinancialYear::ACCOUNTING));
		$this->assertEquals(201, $created['status'], 'décor : un exercice décalé en comptabilité complète');

		$body = $this->getBody('1912-04-01', '1913-03-31', FinancialYear::CASH_RECEIPTS);
		unset($body['startDate'], $body['endDate'], $body['plan']);

		$refused = $this->callApi('PUT', 'financialYear/{id}', body: $body, get: ['id' => $created['body']['id']]);

		$this->assertEquals(400, $refused['status'], 'le PUT ne fait pas passer un exercice décalé au livre des recettes');
		$this->assertEquals('FinancialYear::accountingMode.civilYear', $refused['body'][0]['code'] ?? NULL);

		$read = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $created['body']['id']]);
		$this->assertEquals(FinancialYear::ACCOUNTING, $read['body']['accountingMode'] ?? NULL, 'la tenue enregistrée n\'a pas bougé');

	}

}
