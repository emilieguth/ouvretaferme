<?php
namespace journal;

/**
 * Test bout-en-bout de l'API publique journal\Operation (accounting/journal/api/Operation_0_1beta.a.php).
 *
 * Chaque écriture est posée dans la transaction, ses rattachements à une immobilisation et à un
 * mouvement bancaire compris : la plus récente de la structure ne dit rien de ce que les cas
 * vérifient, et une ligne saisie à la main suffisait à les faire porter sur autre chose.
 *
 * Ce qui se lit sans se poser est le décor comptable de la structure hôte, son exercice ouvert, le
 * journal des achats et un compte de son plan, que `requireDecor()` déclare au premier geste.
 *
 * Lancement : dev/test package=journal file=OperationApi
 */
class OperationApiTest extends \dev\ApiTest {

	/** Le compte de charge des écritures posées. */
	private const ACCOUNT_CHARGE = '627';

	/** Le compte d'immobilisation de la fiche rattachée. */
	private const ACCOUNT_ASSET = '215';

	private Operation $eOperationFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new OperationModel();
	}

	public function setUp(): void {

		parent::setUp();

		// \Test garde l'objet d'une méthode à l'autre : l'écriture meurt avec la transaction.
		$this->eOperationFixture = new Operation();

	}

	/** L'exercice qui porte les écritures du fichier, et les mouvements auxquels elles se rattachent. */
	private function getFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/**
	 * Ce qu'une écriture cite sans que le test puisse le poser : l'exercice ouvert, le journal des
	 * achats et le compte de charge au plan de cet exercice.
	 */
	private function requireDecor(): bool {

		$eFinancialYear = $this->getFinancialYear();

		return (
			$this->assertTrue($eFinancialYear->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice ouvert qui contient le jour du test') and
			$this->assertTrue(\account\AccountLib::askByClass(self::ACCOUNT_CHARGE, $eFinancialYear)->notEmpty(), 'et le compte '.self::ACCOUNT_CHARGE.' à son plan') and
			$this->assertTrue(JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY)->notEmpty(), 'et le journal des achats, que chaque écriture cite')
		);

	}

	/**
	 * L'écriture du fichier : un groupe d'une seule ligne, avec son tiers et son moyen de paiement.
	 * Elle est posée une fois par méthode, la transaction l'emportant à chaque fin.
	 */
	private function eOperation(): Operation {

		if($this->eOperationFixture->empty()) {
			$this->eOperationFixture = $this->createOperation();
		}

		return $this->eOperationFixture;

	}

	/**
	 * Une écriture de charge, posée par le Lib puis complétée de son moyen de paiement.
	 *
	 * `createFromValues()` ne construit pas le moyen de paiement, qui vient du formulaire de saisie ;
	 * `updateByHash()` est le geste du produit qui l'écrit sur un groupe déjà posé, sans le détruire.
	 */
	private function createOperation(bool $withReferences = TRUE, \bank\Cashflow $eCashflow = new \bank\Cashflow(), \asset\Asset $eAsset = new \asset\Asset(), string $type = Operation::DEBIT): Operation {

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => \Clock::date(),
			'accountNumber' => self::ACCOUNT_CHARGE,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE),
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST API écriture de charge',
			'type' => $type,
			'amount' => 42.00,
			'thirdParty' => $withReferences ? $this->createThirdParty()['id'] : NULL,
		], $eCashflow, $eAsset, $eAsset->notEmpty() ? OperationAsset::ADD : NULL);

		if($withReferences) {

			OperationLib::updateByHash(new \Collection([$eOperation]), ['paymentMethod'], [
				'paymentMethod' => \bank\BankFixtureTest::createTransferMethod($this->eStructure)['id'],
			]);

		}

		return OperationLib::getById($eOperation['id']);

	}

	/**
	 * Un tiers neuf : le premier de la structure hôte n'a aucun lien avec les écritures montées ici, et
	 * sa présence n'est pas une prémisse de ce que le fichier mesure.
	 */
	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Tiers de l\'API journal '.uniqid(),
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/** Un mouvement bancaire en attente, sur un compte et un relevé posés par le décor bancaire. */
	private function createCashflow(): \bank\Cashflow {

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();

		$eCashflow = new \bank\Cashflow([
			'date' => \Clock::date(),
			'type' => \bank\Cashflow::DEBIT,
			'amount' => -42.00,
			'memo' => 'TEST API mouvement rattaché',
			'account' => $eBankAccount,
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
			'status' => \bank\Cashflow::WAITING,
		]);

		\bank\CashflowLib::create($eCashflow);

		return $eCashflow;

	}

	/**
	 * Une immobilisation sans amortissement : ce que le cas éprouve est le lien qu'une écriture porte
	 * vers elle, et un plan d'amortissement n'y ajouterait rien.
	 */
	private function createAsset(): \asset\Asset {

		$eFinancialYear = $this->getFinancialYear();

		$eAsset = new \asset\Asset([
			'accountNumber' => self::ACCOUNT_ASSET,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_ASSET),
			'value' => 1200.0,
			'residualValue' => 0.0,
			'description' => 'TEST API immobilisation rattachée',
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \asset\AssetFixtureTest::getUserByStructure($this->eStructure),
		]);

		\asset\AssetLib::create($eAsset);

		return $eAsset;

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'operationList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testListFilters(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = $this->eOperation();

		// Le même jour, sur le même exercice : seul le filtre de type l'écarte.
		$this->createOperation(withReferences: FALSE, type: Operation::CREDIT);

		$response = $this->callApi('GET', 'operationList', get: [
			'financialYear' => $eOperation['financialYear']['id'],
			'type' => $eOperation['type'],
			'dateFrom' => $eOperation['date'],
			'dateTo' => $eOperation['date'],
			'limit' => 100
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eOperation['id']], array_column($response['body']['list'], 'id'), 'l\'écriture posée, sans celle au crédit');

		foreach($response['body']['list'] as $operation) {
			$this->assertEquals($eOperation['type'], $operation['type']);
			$this->assertEquals($eOperation['date'], $operation['date']);
		}

		// Contrôle du contrôle : un filtre ignoré rendrait le même compte sur un exercice inexistant
		$responseAucun = $this->callApi('GET', 'operationList', get: ['financialYear' => 999999999]);

		$this->assertEquals(0, $responseAucun['body']['count']);

	}

	/** Le hash regroupe les lignes d'un même lot : il filtre la liste sans être exposé en sortie. */
	public function testListByHash(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = $this->eOperation();

		$response = $this->callApi('GET', 'operationList', get: ['hash' => $eOperation['hash'], 'limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count'], 'le hash ne retient que l\'écriture posée');

		foreach($response['body']['list'] as $operation) {
			$this->assertEquals($eOperation['id'], $operation['id']);
			$this->assertFalse(array_key_exists('hash', $operation));
		}

	}

	public function testRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = $this->eOperation();

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => $eOperation['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eOperation['id'], $response['body']['id'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('createdBy', $response['body']));

	}

	/** Ce qui qualifie l'écriture est rendu par identifiant, à résoudre sur la ressource dédiée. */
	public function testReadReferences(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = $this->eOperation();

		$this->assertTrue($eOperation['journalCode']->notEmpty(), 'l\'écriture posée porte un journal');
		$this->assertTrue($eOperation['thirdParty']->notEmpty(), 'un tiers');
		$this->assertTrue($eOperation['paymentMethod']->notEmpty(), 'et un moyen de paiement');

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => $eOperation['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eOperation['financialYear']['id'], $response['body']['financialYear'] ?? NULL);
		$this->assertEquals($eOperation['journalCode']['id'], $response['body']['journalCode'] ?? NULL);
		$this->assertEquals($eOperation['thirdParty']['id'], $response['body']['thirdParty'] ?? NULL);
		$this->assertEquals($eOperation['paymentMethod']['id'], $response['body']['paymentMethod'] ?? NULL);

	}

	/** Une écriture sans tiers ni moyen de paiement rend NULL, pas un identifiant vide. */
	public function testReadWithoutOptionalReferences(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = $this->createOperation(withReferences: FALSE);

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => $eOperation['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(NULL, $response['body']['thirdParty']);
		$this->assertEquals(NULL, $response['body']['paymentMethod']);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les rattachements d'une écriture désignée. Le mouvement bancaire tient dans son identifiant, la
	 * table de liaison ne portant qu'un hash interne ; l'immobilisation non, son lien portant le
	 * montant rattaché et ce qu'il dit de l'écriture.
	 */
	public function testReadEmbedsLinks(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$eOperation = $this->createOperation(eAsset: $eAsset);

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => $eOperation['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('assets', $response['body']));
		$this->assertTrue(array_key_exists('cashflows', $response['body']));

		$this->assertEquals(1, count($response['body']['assets']), 'le seul lien posé, et rien du parc');

		$asset = $response['body']['assets'][0];

		$this->assertEquals($eAsset['id'], $asset['asset'] ?? NULL);
		$this->assertEquals($eOperation['amount'], $asset['amount'] ?? NULL, 'le montant rattaché accompagne le lien');
		$this->assertEquals(OperationAsset::ADD, $asset['mode'] ?? NULL, 'et ce que le lien dit de l\'écriture');

	}

	/** Les rattachements d'une écriture rapprochée d'un mouvement bancaire sortent en identifiants. */
	public function testReadEmbedsCashflows(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createCashflow();
		$eOperation = $this->createOperation(eCashflow: $eCashflow);

		$response = $this->callApi('GET', 'operation/{id}', get: ['id' => $eOperation['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eCashflow['id']], $response['body']['cashflows'] ?? NULL, 'le seul mouvement rattaché');

	}

	/** Les rattachements coûtent deux sous-requêtes par ligne : la liste ne les porte pas. */
	public function testListDoesNotEmbedLinks(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eOperation();

		// Rattachées à rien : la liste doit taire les rattachements même vides.
		$this->createOperation(withReferences: FALSE);
		$this->createOperation(withReferences: FALSE);
		$this->createOperation(withReferences: FALSE);
		$this->createOperation(withReferences: FALSE);

		$response = $this->callApi('GET', 'operationList', get: ['limit' => 5]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(5, count($response['body']['list']), 'les cinq écritures posées');

		foreach($response['body']['list'] as $operation) {
			$this->assertFalse(array_key_exists('assets', $operation));
			$this->assertFalse(array_key_exists('cashflows', $operation));
		}

	}

	/** L'écriture n'est pas exposée : une ligne isolée déséquilibrerait le journal. */
	public function testWriteRoutesAreNotExposed(): void {

		$create = $this->callApi('POST', 'operation', body: []);
		$delete = $this->callApi('DELETE', 'operation/{id}', get: ['id' => 1]);

		$this->assertEquals('unknown_route', $create['body'][0]['code'] ?? NULL);
		$this->assertEquals('method_not_allowed', $delete['body'][0]['code'] ?? NULL);

	}

}
?>
