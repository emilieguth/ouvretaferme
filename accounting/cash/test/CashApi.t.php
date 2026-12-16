<?php
namespace cash;

/**
 * Test bout-en-bout de l'API publique cash\Cash (accounting/cash/api/Cash_0_1beta.a.php).
 *
 * Une écriture ne se crée pas par l'API : chaque cas ouvre son cahier sur un mode de paiement neuf et y
 * pose ses écritures par `CashLib`, comme `RegisterFixtureTest` dont ce fichier ne peut pas hériter.
 *
 * Lancement : dev/test package=cash file=CashApi
 */
class CashApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CashModel();
	}

	const ACCOUNT_REGISTER = '5113';
	const ACCOUNT_REGISTER_BANK = '5121';
	const ACCOUNT_PURCHASE = '601';
	const ACCOUNT_PURCHASE_OTHER = '606';
	const ACCOUNT_OWNER = '108';

	/**
	 * Un cahier ouvert par son solde initial, sans lequel `CashLib::create()` refuse toute écriture. Ses
	 * comptes posés décident si une dépense porte un compte, donc si elle reçoit le traitement sans
	 * justificatif.
	 */
	private function createRegister(bool $hasAccounts = FALSE): Register {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode de caisse de l\'API '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod); // Sans build() : il demanderait un nom, ici unique, le cas ne lisant pas le mode.

		$eRegister = new Register([
			'paymentMethod' => $eMethod,
			'hasAccounts' => $hasAccounts,
			'accountNumber' => $hasAccounts ? self::ACCOUNT_REGISTER : NULL,
			'bankAccountNumber' => $hasAccounts ? self::ACCOUNT_REGISTER_BANK : NULL,
		]);

		RegisterLib::create($eRegister); // Sans build() : il vérifierait que le mode est un mode de la structure sans cahier, ce qu'est un mode neuf, et que les comptes vont avec hasAccounts.

		$this->createCash($eRegister, Cash::INITIAL, Cash::CREDIT, 100.0);

		return RegisterLib::getById($eRegister['id']);

	}

	/** Une écriture du jour `$date`, par défaut le premier que le cahier accepte. */
	private function createCash(Register $eRegister, string $source, string $type, float $amount, ?string $date = NULL, ?string $accountNumber = NULL): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date ?? CashUi::getFirstDate(),
			'type' => $type,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'accountNumber' => $accountNumber,
		]);

		CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents ; la source et la date, que la page contrôle à part (`Register::acceptOperation()`, `build(['date'])`), sont justement importées dans certains cas.

		return Cash::model()
			->select(['id', 'register', 'type', 'source', 'status', 'date', 'amountIncludingVat'])
			->whereId($eCash['id'])
			->get();

	}

	/**
	 * Une dépense du jour en brouillon, marquée « justificatif manquant », passée en charge sans TVA ou,
	 * sur un compte de l'exploitant, traitée « pas une charge ».
	 * Le jour la place dans un exercice ouvert, où le plan se lit. Vide quand la structure ne porte pas
	 * l'exercice ou les comptes du cas.
	 */
	private function createMissingCash(string $accountNumber = self::ACCOUNT_PURCHASE, bool $isWithoutProof = TRUE): Cash {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		if($this->assertTrue($eFinancialYear->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice qui contient le jour du test') === FALSE) {
			return new Cash();
		}

		foreach([self::ACCOUNT_PURCHASE, self::ACCOUNT_PURCHASE_OTHER, self::ACCOUNT_OWNER] as $class) {
			if($this->assertTrue(\account\AccountLib::askByClass($class, $eFinancialYear)->notEmpty(), 'le plan de la structure '.static::STRUCTURE.' porte le compte '.$class) === FALSE) {
				return new Cash();
			}
		}

		$eCash = CashLib::getById($this->createCash($this->createRegister(TRUE), Cash::BUY_MANUAL, Cash::DEBIT, 24.0, \Clock::date())['id']);

		$eCash['accountNumber'] = $accountNumber;
		$eCash['amountExcludingVat'] = 24.0;
		$eCash['vatRate'] = 0.0;
		$eCash['vat'] = 0.0;
		$eCash['proofStatus'] = Cash::MISSING;
		$eCash['proofReason'] = Cash::LOST;
		$eCash['isWithoutProof'] = $isWithoutProof;

		CashLib::update($eCash, ['accountNumber', 'amountExcludingVat', 'vatRate', 'vat', 'proofStatus', 'proofReason', 'isWithoutProof']); // Sans build() : le choix du traitement se pose à l'écran, éprouvé par WithoutProof ; ici seule compte la ligne déjà passée en charge.

		return CashLib::getById($eCash['id']);

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'cashList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testListFilters(): void {

		$eRegister = $this->createRegister();
		$eCash = $this->createCash($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		// Chacune ne diffère de l'écriture cherchée que par un filtre : la source, puis le type.
		$this->createCash($eRegister, Cash::OTHER, Cash::DEBIT, 30.0);
		$this->createCash($eRegister, Cash::BUY_MANUAL, Cash::CREDIT, 40.0);

		$response = $this->callApi('GET', 'cashList', get: [
			'register' => $eRegister['id'],
			'type' => $eCash['type'],
			'source' => $eCash['source'],
			'dateFrom' => $eCash['date'],
			'dateTo' => $eCash['date'],
			'limit' => 100
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count'], 'les deux voisines et le solde initial ne passent pas les filtres');
		$this->assertEquals([$eCash['id']], array_column($response['body']['list'], 'id'));

		foreach($response['body']['list'] as $cash) {
			$this->assertEquals($eRegister['id'], $cash['register']);
			$this->assertEquals($eCash['type'], $cash['type']);
			$this->assertEquals($eCash['source'], $cash['source']);
			$this->assertEquals($eCash['date'], $cash['date']);
		}

	}

	public function testRead(): void {

		$eCash = $this->createCash($this->createRegister(), Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		$response = $this->callApi('GET', 'cash/{id}', get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eCash['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals($eCash['amountIncludingVat'], $response['body']['amountIncludingVat'] ?? NULL);
		$this->assertTrue(array_key_exists('vatAutoLiquidation', $response['body']) and $response['body']['vatAutoLiquidation'] === FALSE, 'la lecture rend la case de TVA autoliquidée, ici décochée');
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('accountingHash', $response['body']));

	}

	/**
	 * Le statut de justificatif n'entre dans le contrat qu'avec la porte des justificatifs, comme la
	 * colonne de l'écran. Les justificatifs étant ouverts à toute structure comptable, seul le côté ouvert
	 * s'y éprouve.
	 */
	public function testProofStatusFollowsProofGate(): void {

		$eCash = $this->createCash($this->createRegister(), Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		$response = $this->callApi('GET', 'cash/{id}', get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($this->eStructure->acceptProof(), array_key_exists('proofStatus', $response['body']));

	}

	/** Une écriture prend sa place dans la suite du cahier : elle ne se crée pas par l'API. */
	public function testCreateRouteIsNotExposed(): void {

		$response = $this->callApi('POST', 'cash', body: []);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

	/** Ce qui vient d'une vente ou d'un import ne se modifie pas depuis l'API. */
	public function testUpdateRejectsImported(): void {

		$eCash = $this->createCash($this->createRegister(), Cash::SELL_SALE, Cash::CREDIT, 50.0);

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => []], get: ['id' => $eCash['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une écriture validée ne rouvre ni son montant, ni sa date, ni son motif (CGI, art. 286, I, 3° bis) : refusée en
	 * entier quand rien ne lui manque, refusée champ par champ quand elle se rapproche encore.
	 */
	public function testUpdateRejectsValid(): void {

		$eRegister = $this->createRegister();
		// Une ligne validée sans compte reçoit encore le sien (`Cash::acceptAccountCompletion()`) : celle-ci le porte
		$eCashBuy = $this->createCash($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0, accountNumber: '601');
		$eCashBank = $this->createCash($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		CashLib::validateUntilDate($eRegister, $eCashBank['date']);

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['amountIncludingVat'], 'amountIncludingVat' => 25.0], get: ['id' => $eCashBuy['id']]);

		$this->assertEquals(412, $response['status'], 'la dépense validée ne se modifie plus : '.json_encode($response['body']));
		$this->assertEquals('accept_update', $response['body'][0]['code'] ?? NULL);

		foreach(['amountIncludingVat' => 35.0, 'date' => CashUi::getFirstDate(), 'description' => 'Versement corrigé'] as $property => $value) {

			$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => [$property], $property => $value], get: ['id' => $eCashBank['id']]);

			$this->assertEquals(400, $response['status'], 'le versement validé ne rouvre pas '.$property.' : '.json_encode($response['body']));
			$this->assertEquals('property_not_allowed', $response['body'][0]['code'] ?? NULL, $property.' est connue, refusée comme non modifiable');

		}

	}

	/** Une écriture validée ne se supprime pas : seul le brouillon part. */
	public function testDeleteRejectsValid(): void {

		$eRegister = $this->createRegister();
		$eCash = $this->createCash($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		CashLib::validateUntilDate($eRegister, $eCash['date']);

		$this->assertEquals(Cash::VALID, Cash::model()->select('status')->whereId($eCash['id'])->getValue('status'));

		$response = $this->callApi('DELETE', 'cash/{id}', get: ['id' => $eCash['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_delete', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Le traitement sans justificatif (R-93, R-100b) est le jugement d'une personne sur une pièce
	 * manquante : il ne se choisit pas par l'API (L3-36). Tant que le justificatif manque, ni le compte
	 * ni la TVA ne changent par l'API, et le refus le dit (L3-39) ; le reste de la ligne se modifie.
	 */
	public function testAChargeWithoutProofKeepsItsTreatment(): void {

		$eCash = $this->createMissingCash();

		if($eCash->empty()) {
			return;
		}

		$response = $this->callApi('GET', 'cash/{id}', get: ['id' => $eCash['id']]);

		$this->assertEquals(Cash::MISSING, $response['body']['proofStatus'] ?? NULL, 'la lecture dit que le justificatif manque');
		$this->assertFalse(array_key_exists('isWithoutProof', $response['body']), 'le traitement ne se lit ni ne s\'écrit par l\'API');

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['vatRate'], 'vatRate' => 20], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'une TVA ne se déduit pas d\'une charge sans justificatif : '.json_encode($response['body']));
		$this->assertEquals('Cash::vatRate.missingProof', $response['body'][0]['code'] ?? NULL);

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['vat'], 'vat' => 4.0], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'ni par le montant de TVA : '.json_encode($response['body']));
		$this->assertEquals('Cash::vat.missingProof', $response['body'][0]['code'] ?? NULL);

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['amountExcludingVat'], 'amountExcludingVat' => 20.0], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'ni par le montant HT : '.json_encode($response['body']));
		$this->assertEquals('Cash::amountExcludingVat.missingProof', $response['body'][0]['code'] ?? NULL);

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['amountIncludingVat'], 'amountIncludingVat' => 30.0], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'ni par le TTC seul (L3-42) : '.json_encode($response['body']));
		$this->assertEquals('Cash::amountIncludingVat.missingProof', $response['body'][0]['code'] ?? NULL);

		foreach([self::ACCOUNT_OWNER, self::ACCOUNT_PURCHASE_OTHER] as $accountNumber) {

			$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['accountNumber'], 'accountNumber' => $accountNumber], get: ['id' => $eCash['id']]);

			$this->assertEquals(400, $response['status'], 'la charge garde son compte, '.$accountNumber.' compris : '.json_encode($response['body']));
			$this->assertEquals('Cash::accountNumber.missingProof', $response['body'][0]['code'] ?? NULL);

		}

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals([self::ACCOUNT_PURCHASE, TRUE, 24.0, 0.0, 0.0], [$eCash['accountNumber'], $eCash['isWithoutProof'], $eCash['amountExcludingVat'], $eCash['vatRate'], $eCash['vat']], 'la ligne garde sa charge sans TVA');

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['accountNumber', 'amountIncludingVat', 'amountExcludingVat', 'vatRate', 'vat', 'description'], 'accountNumber' => self::ACCOUNT_PURCHASE, 'amountIncludingVat' => 24.0, 'amountExcludingVat' => 24.0, 'vatRate' => 0, 'vat' => 0, 'description' => 'Graines'], get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status'], 'le motif se modifie, le compte et les montants renvoyés tels quels aussi : '.json_encode($response['body']));

	}

	/** Une ligne traitée « pas une charge » ne passe pas en charge par l'API (L3-39). */
	public function testANotChargeStaysOutOfCharges(): void {

		$eCash = $this->createMissingCash(self::ACCOUNT_OWNER, FALSE);

		if($eCash->empty()) {
			return;
		}

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['accountNumber'], 'accountNumber' => self::ACCOUNT_PURCHASE], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'le compte de l\'exploitant ne devient pas une charge : '.json_encode($response['body']));
		$this->assertEquals('Cash::accountNumber.missingProof', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(self::ACCOUNT_OWNER, CashLib::getById($eCash['id'])['accountNumber'], 'la ligne garde son compte');

	}

	/**
	 * Un justificatif rattaché après coup lève la pièce manquante et la marque de la ligne
	 * (`proof\CashLib::create()`, L3-38) : la ligne justifiée retrouve sa TVA et tout compte.
	 */
	public function testAChargeJustifiedLaterIsFree(): void {

		$eCash = $this->createMissingCash();

		if($eCash->empty()) {
			return;
		}

		// Les deux écritures de `proof\CashLib::create()` sur la ligne, sans monter de justificatif
		CashLib::updateProofStatus(new Cash([
			'id' => $eCash['id'],
			'proofStatus' => NULL,
		]));
		CashLib::unmarkWithoutProof(new Cash([
			'id' => $eCash['id'],
		]));

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['vatRate'], 'vatRate' => 20], get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status'], 'justifiée, elle déduit sa TVA : '.json_encode($response['body']));

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['accountNumber'], 'accountNumber' => self::ACCOUNT_OWNER], get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status'], 'justifiée, elle quitte la classe 6 : '.json_encode($response['body']));

	}

	/**
	 * Le justificatif manque sans traitement choisi : la TVA attend la pièce comme sur une ligne traitée
	 * (L3-39), et revient dès que la marque est retirée.
	 */
	public function testAnUntreatedLineTakesNoVat(): void {

		$eCash = $this->createCash($this->createRegister(TRUE), Cash::BUY_MANUAL, Cash::DEBIT, 20.0, \Clock::date());

		CashLib::updateProofStatus(new Cash([
			'id' => $eCash['id'],
			'proofStatus' => Cash::MISSING,
			'proofReason' => Cash::LOST,
		]));

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['vatRate'], 'vatRate' => 20.0], get: ['id' => $eCash['id']]);

		$this->assertEquals(400, $response['status'], 'sans pièce, pas de taux : '.json_encode($response['body']));
		$this->assertEquals('Cash::vatRate.missingProof', $response['body'][0]['code'] ?? NULL);

		CashLib::updateProofStatus(new Cash([
			'id' => $eCash['id'],
			'proofStatus' => NULL,
		]));

		$response = $this->callApi('PUT', 'cash/{id}', body: ['properties' => ['vatRate'], 'vatRate' => 20.0], get: ['id' => $eCash['id']]);

		$this->assertEquals(200, $response['status'], 'la marque retirée, le taux se modifie : '.json_encode($response['body']));

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'cash/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
