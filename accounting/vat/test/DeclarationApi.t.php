<?php
namespace vat;

/**
 * Test bout-en-bout de l'API publique vat\Declaration (accounting/vat/api/Declaration_0_1beta.a.php).
 *
 * Lancement : dev/test package=vat file=DeclarationApi
 */
class DeclarationApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DeclarationModel();
	}

	private Declaration $eDeclarationFixture;

	public function setUp(): void {

		parent::setUp();

		// \Test garde l'objet d'une méthode à l'autre : la déclaration meurt avec la transaction.
		$this->eDeclarationFixture = new Declaration();

	}

	/**
	 * La déclaration du fichier, sur un exercice qui n'appartient qu'à elle : le filtre par exercice ne
	 * retient alors qu'elle, et les années que la structure hôte occupe déjà restent libres.
	 */
	private function eDeclaration(): Declaration {

		if($this->eDeclarationFixture->empty()) {
			$this->eDeclarationFixture = $this->createDeclaration();
		}

		return $this->eDeclarationFixture;

	}

	private function createDeclaration(): Declaration {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '2096-01-01',
			'endDate' => '2096-12-31',
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => \financialYear\FinancialYear::ANNUALLY,
		]);

		\financialYear\FinancialYear::model()->insert($eFinancialYear);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		// `createdBy` et `updatedBy` viennent de l'utilisateur en ligne, que la ligne de commande n'a pas,
		// et la colonne n'accepte pas NULL.
		$eUser = $this->getUser();

		$eDeclaration = new Declaration([
			'financialYear' => $eFinancialYear,
			'from' => '2096-01-01',
			'to' => '2096-12-31',
			'limit' => '2097-05-05',
			'cerfa' => Declaration::CA12A,
			'cerfaYear' => 2096,
			'data' => ['0010' => 0],
			'status' => Declaration::DECLARED,
			'createdBy' => $eUser,
			'updatedBy' => $eUser,
		]);

		Declaration::model()->insert($eDeclaration);

		return Declaration::model()
			->select(['id', 'financialYear', 'status', 'cerfa', 'from', 'to'])
			->whereId($eDeclaration['id'])
			->get();

	}

	/** Un membre de la structure hôte, auteur de la déclaration posée. */
	private function getUser(): \user\User {

		$eMember = \structure\Member::model()
			->select(['user'])
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		return $eMember->notEmpty() ? $eMember['user'] : new \user\User();

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'vatDeclarationList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testListFilters(): void {

		$eDeclaration = $this->eDeclaration();

		$response = $this->callApi('GET', 'vatDeclarationList', get: [
			'financialYear' => $eDeclaration['financialYear']['id'],
			'limit' => 100,
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count'], 'le filtre par exercice retient la seule déclaration posée');

		foreach($response['body']['list'] as $declaration) {
			$this->assertEquals($eDeclaration['financialYear']['id'], $declaration['financialYear']);
		}

		// Contrôle du contrôle : un filtre ignoré rendrait le même compte sur un exercice inexistant
		$responseAucun = $this->callApi('GET', 'vatDeclarationList', get: ['financialYear' => 999999999]);

		$this->assertEquals(0, $responseAucun['body']['count']);

	}

	public function testRead(): void {

		$eDeclaration = $this->eDeclaration();

		$response = $this->callApi('GET', 'vatDeclaration/{id}', get: ['id' => $eDeclaration['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eDeclaration['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals($eDeclaration['cerfa'], $response['body']['cerfa'] ?? NULL);

		// Les cases du formulaire sortent telles quelles, sous leur identifiant
		$this->assertTrue(is_array($response['body']['data'] ?? NULL), 'le contenu du formulaire accompagne la déclaration');

		// La photo de la comptabilité au moment de l'enregistrement ne regarde que le recalcul
		$this->assertFalse(array_key_exists('collectedData', $response['body']));
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('createdBy', $response['body']));

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'vatDeclaration/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une déclaration se construit à partir du journal, jamais d'un corps de requête : l'enregistrer
	 * passe des écritures, ce qu'un POST ne doit pas pouvoir déclencher.
	 */
	public function testWriteRoutesAreNotExposed(): void {

		$create = $this->callApi('POST', 'vatDeclaration', body: []);
		$update = $this->callApi('PUT', 'vatDeclaration/{id}', get: ['id' => 1], body: []);
		$delete = $this->callApi('DELETE', 'vatDeclaration/{id}', get: ['id' => 1]);

		$this->assertEquals('unknown_route', $create['body'][0]['code'] ?? NULL);
		$this->assertEquals('method_not_allowed', $update['body'][0]['code'] ?? NULL);
		$this->assertEquals('method_not_allowed', $delete['body'][0]['code'] ?? NULL);

	}

}
?>
