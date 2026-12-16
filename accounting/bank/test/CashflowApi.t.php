<?php
namespace bank;

/**
 * Test bout-en-bout de l'API publique bank\Cashflow (accounting/bank/api/Cashflow_0_1beta.a.php).
 *
 * Lancement : dev/test package=bank file=CashflowApi
 */
class CashflowApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CashflowModel();
	}

	private Cashflow $eCashflowFixture;

	public function setUp(): void {

		parent::setUp();

		// \Test garde l'objet d'une méthode à l'autre : le mouvement meurt avec la transaction.
		$this->eCashflowFixture = new Cashflow();

	}

	/**
	 * Le mouvement du fichier, posé sur un compte et un relevé qui n'appartiennent qu'à lui : les cas
	 * qui filtrent la liste par compte ne voient alors que lui.
	 */
	private function eCashflow(): Cashflow {

		if($this->eCashflowFixture->empty()) {
			$this->eCashflowFixture = $this->createCashflow();
		}

		return $this->eCashflowFixture;

	}

	private function createCashflow(string $status = Cashflow::WAITING): Cashflow {

		$eBankAccount = BankFixtureTest::createBankAccount();

		$eCashflow = new Cashflow([
			'date' => date('Y-m-d'),
			'bookingDate' => date('Y-m-d'),
			'type' => Cashflow::DEBIT,
			'amount' => -42.00,
			'memo' => 'TEST API mouvement bancaire',
			'fitid' => 'TEST-'.uniqid(),
			'account' => $eBankAccount,
			'import' => BankFixtureTest::createImport($eBankAccount),
			'status' => $status,
		]);

		CashflowLib::create($eCashflow);

		return CashflowLib::getById($eCashflow['id']);

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'cashflowList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	/** Les mouvements supprimés restent en base mais ne sortent jamais de l'API. */
	public function testDeletedAreNeverReturned(): void {

		$cashflowIds = [$this->createCashflow()['id'], $this->createCashflow()['id']];
		$eCashflowDeleted = $this->createCashflow(Cashflow::DELETED);

		$response = $this->callApi('GET', 'cashflowList', get: ['limit' => 500]);

		$this->assertEquals(200, $response['status']);

		$listIds = array_column($response['body']['list'], 'id');
		sort($listIds);

		$this->assertEquals($cashflowIds, $listIds, 'les deux mouvements vivants, sans le supprimé');

		foreach($response['body']['list'] as $cashflow) {
			$this->assertFalse($cashflow['status'] === Cashflow::DELETED);
		}

		$responseDeleted = $this->callApi('GET', 'cashflowList', get: ['status' => Cashflow::DELETED, 'limit' => 500]);

		$this->assertEquals(200, $responseDeleted['status']);
		$this->assertEquals(0, $responseDeleted['body']['count'], 'le filtre sur le statut ne les rouvre pas');

		$this->assertEquals(404, $this->callApi('GET', 'cashflow/{id}', get: ['id' => $eCashflowDeleted['id']])['status'], 'un mouvement supprimé ne se lit pas non plus par son identifiant');

	}

	public function testListFilters(): void {

		$eCashflow = $this->eCashflow();

		// Sur son propre compte : le filtre de compte doit l'écarter.
		$this->createCashflow();

		$response = $this->callApi('GET', 'cashflowList', get: [
			'account' => $eCashflow['account']['id'],
			'type' => $eCashflow['type'],
			'dateFrom' => $eCashflow['date'],
			'dateTo' => $eCashflow['date'],
			'limit' => 100
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eCashflow['id']], array_column($response['body']['list'], 'id'), 'le seul mouvement du compte filtré');

		foreach($response['body']['list'] as $cashflow) {
			$this->assertEquals($eCashflow['account']['id'], $cashflow['account']);
			$this->assertEquals($eCashflow['type'], $cashflow['type']);
		}

	}

	public function testRead(): void {

		$eCashflow = $this->eCashflow();

		$this->assertTrue($eCashflow->notEmpty());

		$response = $this->callApi('GET', 'cashflow/{id}', get: ['id' => $eCashflow['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eCashflow['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals($eCashflow['amount'], $response['body']['amount'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('suggestedThirdParty', $response['body']));

	}

	/**
	 * Les rapprochements accompagnent le mouvement lu par son identifiant, jamais la liste : un
	 * relevé de 500 lignes n'a pas à traîner derrière lui toutes leurs contreparties.
	 */
	public function testReadEmbedsReconciliations(): void {

		$eCashflow = $this->eCashflow();

		// Un rapprochement se noue par un règlement, une vente ou une caisse, que ce fichier n'a pas à
		// monter : ce qui se vérifie ici est la forme de la réponse, et la ligne suffit à l'obtenir.
		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::CASH,
			'amount' => $eCashflow['amount'],
			'paidAt' => $eCashflow['date'],
			'paymentMethod' => BankFixtureTest::createTransferMethod($this->eStructure),
		]);

		ReconciliationLib::create($eReconciliation);

		$response = $this->callApi('GET', 'cashflow/{id}', get: ['id' => $eCashflow['id']]);

		$this->assertEquals(200, $response['status']);

		$cReconciliation = $response['body']['reconciliations'] ?? NULL;

		$this->assertTrue(is_array($cReconciliation), 'le mouvement porte ses rapprochements');

		$this->assertEquals(1, count($cReconciliation ?? []), 'le seul rapprochement posé, et rien du parc');

		// Le premier suffit : ce qui se vérifie ici est la forme, pas le contenu
		$reconciliation = $cReconciliation[0] ?? [];

		$this->assertTrue(array_key_exists('source', $reconciliation));
		$this->assertTrue(array_key_exists('amount', $reconciliation));
		// Le rattachement est porté par le mouvement qui les contient
		$this->assertFalse(array_key_exists('cashflow', $reconciliation));

		$list = $this->callApi('GET', 'cashflowList', get: ['limit' => 20]);

		foreach($list['body']['list'] as $cashflow) {
			$this->assertFalse(array_key_exists('reconciliations', $cashflow));
		}

	}

	/**
	 * Les annotations accompagnent le mouvement lu par son identifiant, dans l'ordre du fil, avec le
	 * nom de leur auteur et leurs dates, et jamais la liste.
	 */
	public function testReadEmbedsAnnotations(): void {

		$eCashflow = $this->eCashflow();

		$response = $this->callApi('GET', 'cashflow/{id}', get: ['id' => $eCashflow['id']]);
		$this->assertEquals([], $response['body']['annotations'] ?? NULL, 'sans annotation, un tableau vide');

		foreach(['Vu avec le cabinet', 'Facture à retrouver'] as $text) {
			$eAnnotation = new Annotation(['cashflow' => $eCashflow, 'text' => $text]);
			AnnotationLib::create($eAnnotation);
		}

		$response = $this->callApi('GET', 'cashflow/{id}', get: ['id' => $eCashflow['id']]);

		$this->assertEquals(200, $response['status']);

		$annotations = $response['body']['annotations'] ?? [];

		$this->assertEquals(['Vu avec le cabinet', 'Facture à retrouver'], array_column($annotations, 'text'), 'les deux annotations, de la plus ancienne à la plus récente');
		$this->assertEquals(['id', 'text', 'author', 'createdAt', 'updatedAt'], array_keys($annotations[0] ?? []), 'la forme d\'une annotation');
		$this->assertEquals(['firstName', 'lastName'], array_keys($annotations[0]['author'] ?? []), 'de l\'auteur, seul le nom sort');

		$list = $this->callApi('GET', 'cashflowList', get: ['limit' => 20]);

		foreach($list['body']['list'] as $cashflow) {
			$this->assertFalse(array_key_exists('annotations', $cashflow));
		}

	}

	/** Un rapprochement n'est pas une ressource : il n'a pas de route à lui. */
	public function testReconciliationRoutesAreNotExposed(): void {

		$list = $this->callApi('GET', 'bankReconciliationList', get: []);
		$read = $this->callApi('GET', 'bankReconciliation/{id}', get: ['id' => 1]);

		$this->assertEquals('unknown_route', $list['body'][0]['code'] ?? NULL);
		$this->assertEquals('unknown_route', $read['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'cashflow/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/** Un mouvement naît d'un import bancaire, jamais d'un appel API. */
	public function testWriteRoutesAreNotExposed(): void {

		$create = $this->callApi('POST', 'cashflow', body: []);
		$delete = $this->callApi('DELETE', 'cashflow/{id}', get: ['id' => 1]);

		$this->assertEquals('unknown_route', $create['body'][0]['code'] ?? NULL);
		$this->assertEquals('method_not_allowed', $delete['body'][0]['code'] ?? NULL);

	}

}
?>
