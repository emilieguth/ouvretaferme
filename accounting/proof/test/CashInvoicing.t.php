<?php
namespace proof;

/**
 * Une dépense de caisse qui règle une facture électronique reçue est justifiée par cette facture (R-106),
 * comme l'opération bancaire qui en est rapprochée (`CashflowLib::getReceivedInvoicingSql()`) :
 * - elle ne se propose à aucun justificatif du même montant, ni pour un reste à couvrir, et la liste à la main la
 *   range parmi les lignes déjà traitées, où le rattachement reste permis ;
 * - ses écritures sont justifiées et portent leur pièce, sans leur numéro ;
 * - le remboursement d'un avoir émis, de même source, reste à justifier ;
 * - annuler le rapprochement de son justificatif ne la rend pas à justifier, ni l'opération bancaire rapprochée
 *   d'une facture reçue.
 *
 * Les lignes viennent de `\cash\SuggestionLib::import()`, comme dans le produit.
 *
 * Lancement : dev/test package=proof file=CashInvoicing
 */
class CashInvoicingTest extends ProofFixtureTest {

	const AMOUNT = 83.47;

	const JUSTIFIED = ['filtre' => TRUE, 'étiquette' => TRUE, 'balance' => 0.0, 'clôture' => TRUE];

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testAReceivedInvoicingLineIsNotProposed(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCash = $this->importInvoicing(\invoicing\Invoicing::IN);
		$eCashManual = $this->createManualCash();

		$eProof = $this->readProof(self::AMOUNT);

		$this->assertEquals([$eCashManual['id']], $this->getProposed($eProof), 'seule la dépense saisie à la main est proposée au justificatif du même montant');

		// Par le Lib, sans build() : une proposition écrite avant la règle, qu'aucun formulaire ne pose
		SuggestionLib::create(new Suggestion([
			'proof' => $eProof,
			'source' => Suggestion::CASH,
			'cashflow' => new \bank\Cashflow(),
			'cash' => $eCash,
			'hash' => NULL,
		]));

		$this->match();

		$this->assertEquals([$eCashManual['id']], $this->getProposed($eProof), 'la tâche retire une proposition restée sur la ligne de la facture reçue');

		$cCash = CashLib::getCandidates($eProof, new \Search(['text' => '']));

		$this->assertEquals(
			[$eCash['id'] => FALSE, $eCashManual['id'] => TRUE],
			[$eCash['id'] => $cCash[$eCash['id']]['untreated'] ?? 'absente', $eCashManual['id'] => $cCash[$eCashManual['id']]['untreated'] ?? 'absente'],
			'la liste à la main range la ligne de la facture reçue parmi les lignes déjà traitées'
		);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'le rattachement à la main reste permis');

		$eProofCash = CashLib::getByCash($eCash)->first();
		$this->assertTrue(CashLib::remainsJustified($eProofCash), 'détaché, le panneau n\'annonce pas une ligne de nouveau à justifier');

	}

	public function testAPartlyCoveredReceivedInvoicingLineIsNotProposed(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCash = $this->importInvoicing(\invoicing\Invoicing::IN);
		$eCashManual = $this->createManualCash();

		$this->assertTrue($this->attachCash($this->readProof(50.0), $eCash)->ok(), 'contrôle du décor : un justificatif de 50 € se rattache à la ligne de la facture reçue');
		$this->assertTrue($this->attachCash($this->readProof(50.0), $eCashManual)->ok(), 'contrôle du décor : un autre à la dépense saisie à la main');

		$this->assertEquals([$eCashManual['id']], $this->getProposed($this->readProof(round(self::AMOUNT - 50.0, 2))), 'seule la dépense saisie à la main est proposée pour son reste');

	}

	public function testAnIssuedCreditNoteLineStaysProposed(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCash = $this->importInvoicing(\invoicing\Invoicing::OUT, type: 381);

		$this->assertEquals([\cash\Cash::INVOICING, \cash\Cash::DEBIT], [$eCash['source'], $eCash['type']], 'contrôle du décor : le remboursement d\'un avoir émis sort de la caisse');
		$this->assertEquals([$eCash['id']], $this->getProposed($this->readProof(self::AMOUNT)), 'la règle ne vaut que pour une facture reçue');

	}

	public function testTheRuleOnlyReadsALineImportedFromAnInvoicing(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCash = $this->importInvoicing(\invoicing\Invoicing::IN);

		$isJustified = fn() => \cash\Cash::model()
			->whereId($eCash)
			->where(CashLib::getReceivedInvoicingSql('m1.id', 's'))
			->exists();

		$this->assertTrue($isJustified(), 'contrôle du décor : la facture reçue justifie la ligne importée de son règlement');

		// Sans CashLib : aucun geste ne change la source d'une ligne, que la règle doit pourtant lire
		\cash\Cash::model()->update($eCash, ['source' => \cash\Cash::BUY_MANUAL]);

		$this->assertFalse($isJustified(), 'la même ligne, d\'une autre source, n\'est pas le règlement de la facture');

	}

	public function testDetachingFromAReconciledCashflow(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->assertTrue($this->remainsJustifiedOnceDetached(\invoicing\Invoicing::IN), 'rapprochée d\'une facture reçue, l\'opération bancaire reste justifiée sans son justificatif');
		$this->assertFalse($this->remainsJustifiedOnceDetached(\invoicing\Invoicing::OUT, type: 381), 'rapprochée d\'un avoir émis, elle sera de nouveau à justifier');

	}

	/**
	 * L'import en comptabilité numérote les écritures d'après l'opération du cahier, ce qui les justifie déjà sans
	 * valoir pièce : la facture reçue doit suffire aussi quand ce numéro manque, dans chaque régime. Une comptabilité
	 * se tient à l'engagement ou en trésorerie, un livre des recettes en trésorerie seulement.
	 */
	public function testTheEntriesOfAReceivedInvoicingLineAreJustified(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$this->setRegime($accountingMode, $accountingType, $hasVat);

				$this->checkEntriesJustified($accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie'));

			}

		});

	}

	private function checkEntriesJustified(string $regime): void {

		$eCash = $this->importInvoicing(\invoicing\Invoicing::IN);

		$eStructure = \structure\Structure::getConnected();
		$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();

		$this->setAdminOnline();
		\cash\CashLib::validateUntilDate($this->getRegister(), $eCash['date']);
		\preaccounting\ImportLib::do($eStructure, 'cash', substr($eCash['date'], 0, 7).'-01', $this->getRegister());
		$this->connectAs(\structure\Role::FULL);

		$eCash = \cash\CashLib::getById($eCash['id']);
		$hash = $eCash['accountingHash'];

		if($this->assertDiffer(NULL, $hash, $regime.' : contrôle du décor, la ligne est importée en comptabilité') === FALSE) {
			return;
		}

		$this->assertFalse(\invoicing\Invoicing::model()->whereAccountingHash($hash)->exists(), $regime.' : la facture ne porte pas l\'empreinte des écritures de son règlement');

		$mOperation = \journal\Operation::model()->whereHash($hash);
		$this->assertEquals([\cash\CashUi::getName($eCash)], array_values(array_unique($mOperation->getColumn('document'))), $regime.' : l\'import numérote chaque écriture d\'après l\'opération du cahier');

		$this->assertEquals(self::JUSTIFIED, $this->readJustified($hash), $regime.' : numérotées, les écritures sont justifiées au livre journal, dans la balance et à la clôture');
		$this->assertEquals([$hash], OperationLib::getHashesWithProof([$hash]), $regime.' : et la facture reçue est leur pièce (R-117)');

		// Sans OperationLib : seul compte ici le groupe sans numéro, que la saisie permet de vider
		\journal\Operation::model()
			->whereHash($hash)
			->update(['document' => NULL]);

		$this->assertEquals(self::JUSTIFIED, $this->readJustified($hash), $regime.' : sans numéro, la facture reçue les justifie encore');

		$this->assertTrue($this->attachCash($this->readProof(50.0), $eCash)->ok(), $regime.' : contrôle du décor, un justificatif de 50 € se rattache à la ligne');
		$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), $regime.' : la facture reçue justifie le groupe entier, quel que soit le justificatif');

	}

	/**
	 * Le régime du décor, écrit en base pour la durée de la transaction. Sans `build()` : l'écran de l'exercice refuserait
	 * de changer la tenue d'un exercice qui porte des écritures, et le cas ne lit que la tenue et l'assujettissement.
	 */
	private function setRegime(string $accountingMode, string $accountingType, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

	/**
	 * Le groupe vu par chacun de ses lecteurs : le filtre du livre journal, l'étiquette de ses écritures, la part non
	 * justifiée de la balance et le point de clôture.
	 */
	private function readJustified(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation);

		return [
			'filtre' => OperationLib::applyWithoutProof(new \journal\OperationModel())->whereHash($hash)->exists() === FALSE,
			'étiquette' => in_array(FALSE, $cOperation->getColumn('isJustified'), TRUE) === FALSE,
			'balance' => round(array_sum(OperationLib::applyControlledWithoutProof(new \journal\OperationModel())->whereHash($hash)->getColumn('amount')), 2),
			'clôture' => \journal\Operation::model()
				->whereHash($hash)
				->where(\journal\OperationLib::getMissingDocumentSql(\structure\Structure::getConnected()))
				->exists() === FALSE,
		];

	}

	private function getRegister(): \cash\Register {
		return $this->once('register', fn() => $this->createRegisterOpen(1000.0, hasAccounts: TRUE));
	}

	/** Ce que le panneau d'annulation dit d'une opération bancaire rapprochée de cette facture et d'un justificatif. */
	private function remainsJustifiedOnceDetached(string $direction, int $type = 380): bool {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -self::AMOUNT, 'Virement de la facture');

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => \bank\CashflowLib::getById($eCashflow['id']),
			'source' => \bank\Reconciliation::INVOICING,
			'invoicing' => $this->createInvoicing($direction, $type),
			'paymentMethod' => \bank\BankFixtureTest::createTransferMethod($this->eStructure),
			'amount' => -self::AMOUNT,
		]));

		$this->assertTrue($this->attachCashflow($this->readProof(self::AMOUNT), $eCashflow)->ok(), 'contrôle du décor : le justificatif se rapproche de l\'opération');

		return CashflowLib::remainsJustified(CashflowLib::getByCashflow($eCashflow)->first());

	}

	private function createInvoicing(string $direction, int $type): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => $type,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => $this->getThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'vatByRate' => [['vatRate' => 0.0, 'amount' => self::AMOUNT, 'vat' => 0.0]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eLine = new \invoicing\Line([
			'invoicing' => $eInvoicing,
			'identifier' => '1',
			'name' => 'Fournitures',
			'description' => '',
			'netPriceExcludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'vatRate' => 0.0,
			'accountNumber' => self::ACCOUNT_PURCHASE,
		]);

		\invoicing\Line::model()->insert($eLine);

		return $eInvoicing;

	}

	/** La ligne de caisse que l'import du règlement d'une facture électronique écrit. */
	private function importInvoicing(string $direction, int $type = 380): \cash\Cash {

		$eInvoicing = $this->createInvoicing($direction, $type);

		$eMethod = $this->getRegister()['paymentMethod'];

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'cashStatus' => \payment\Payment::WAITING,
			'paidAt' => \Clock::date(),
		]);

		\payment\Payment::model()->insert($ePayment);

		\cash\SuggestionLib::import($this->getRegister(), \cash\Cash::INVOICING, $ePayment['id']);

		$eCash = \cash\Cash::model()
			->select('id')
			->whereRegister($this->getRegister())
			->wherePayment($ePayment)
			->get();

		if($eCash->empty()) {
			throw new \Exception('le règlement de la facture du décor n\'entre pas au cahier');
		}

		return \cash\CashLib::getById($eCash['id']);

	}

	private function createManualCash(): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $this->getRegister(),
			'date' => \Clock::date(),
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BUY_MANUAL,
			'amountIncludingVat' => self::AMOUNT,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Achat saisi à la main',
		]);

		\cash\CashLib::create($eCash); // Sans build(), comme `createCashForProof()`, à la date du jour que porte le justificatif

		return $eCash;

	}

	/** Un justificatif d'achat déposé puis lu du jour avec ce montant. */
	private function readProof(float $amount): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::INVOICE;
		$eProof['direction'] = Proof::IN;
		$eProof['amount'] = $amount;
		$eProof['date'] = \Clock::date();
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'amount', 'date', 'currency']);

		return $this->reload($eProof);

	}

	private function getProposed(Proof $eProof): array {

		return SuggestionLib::getByProof($eProof)
			->find(fn(Suggestion $eSuggestion) => ($eSuggestion['source'] === Suggestion::CASH and $eSuggestion['status'] === Suggestion::PROPOSED))
			->makeArray(fn(Suggestion $eSuggestion) => $eSuggestion['cash']['id']);

	}

	private function match(): void {

		MatchLib::treatByTask(new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $this->eStructure['id'],
			'tries' => 0,
		]));

	}

}
?>
