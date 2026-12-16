<?php
namespace proof;

/**
 * R-19b (glaçon 1, G1-2) : au rattachement, le numéro du justificatif comble la référence de pièce
 * des écritures qui n'en portent pas, celles du groupe rattaché comme celles issues de l'opération
 * bancaire ou de la ligne de caisse rattachée. Il ne remplace jamais une référence (R-19), et laisse
 * une écriture validée telle qu'elle est. Un numéro saisi ou lu après le rattachement comble de même
 * la référence vide (G2-2). Au détachement, le numéro recopié quitte les écritures, une référence
 * saisie ou une écriture validée reste, et le panneau dit avant le geste si le groupe restera justifié
 * (décidé le 2026-11-13).
 *
 * Lancement : dev/test package=proof file=DocumentFill
 */
class DocumentFillTest extends ProofFixtureTest {

	const NUMBER = 'FA-2026-42';

	public function testOperationGroupReceivesTheNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'les deux écritures du groupe prennent le numéro');

		$cOperation = \journal\Operation::model()
			->select(['date', 'documentDate'])
			->whereHash($hash)
			->getCollection();

		$this->assertEquals($cOperation->getColumn('date'), $cOperation->getColumn('documentDate'), 'la date de pièce suit celle de l\'écriture, comme à la saisie');

	}

	public function testExistingDocumentIsKept(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->setDocument($hash, 0, 'PIECE-1');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals(['PIECE-1', self::NUMBER], $this->getDocuments($hash), 'la référence saisie reste, la ligne vide prend le numéro');

	}

	public function testProofWithoutNumberChangesNothing(): void {

		$eProof = $this->depositOk();
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([NULL, NULL], $this->getDocuments($hash), 'sans numéro, aucune référence ne se pose');

	}

	public function testValidatedOperationIsLeftAlone(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		// Sans OperationLib : la validation numérote toutes les écritures de l'exercice, seule compte ici
		// une écriture numérotée, que rien ne modifie plus.
		\journal\Operation::model()
			->whereHash($hash)
			->update(['number' => 1]);

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([NULL, NULL], $this->getDocuments($hash), 'une écriture validée ne reçoit pas le numéro');

	}

	/**
	 * La sélection de `WritingLib::updateMissingDocument()` doit porter tout ce que lit `acceptWrite()` : le
	 * rattachement à une déclaration de TVA, ajouté à la règle sans l'être à cette sélection, levait « Undefined
	 * array key "vatDeclaration" » en production le 2026-10-12.
	 */
	public function testDeclaredOperationIsLeftAlone(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		// Sans OperationLib : seul le dépôt d'une déclaration rattache, et il valide en même temps, ce qui
		// cacherait le rattachement derrière le numéro. Aucune clé étrangère ne contrôle l'identifiant posé.
		\journal\Operation::model()
			->whereHash($hash)
			->update(['vatDeclaration' => 1]);

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([NULL, NULL], $this->getDocuments($hash), 'une écriture prise par une déclaration de TVA ne reçoit pas le numéro');

	}

	public function testCashflowOperationsReceiveTheNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de ficelle');
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->linkCashflow($eCashflow, $hash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'les écritures de l\'opération bancaire prennent le numéro');

	}

	public function testCashOperationsReceiveTheNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->linkCash($eCash, $hash);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'les écritures de la ligne de caisse prennent le numéro');

	}

	public function testNumberAfterAttachFillsTheGroup(): void {

		$eProof = $this->depositOk();
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->setDocument($hash, 0, 'PIECE-1');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');
		$this->assertEquals(['PIECE-1', NULL], $this->getDocuments($hash), 'contrôle du décor : sans numéro, rien ne se pose au rattachement');

		$this->number($eProof, self::NUMBER);

		$this->assertEquals(['PIECE-1', self::NUMBER], $this->getDocuments($hash), 'le numéro saisi après le rattachement comble la ligne vide et laisse la référence saisie (G2-2)');

		$this->assertFalse($this->reload($eProof)->acceptCorrectProperty('number'), 'rattaché, le numéro posé ne se corrige plus');

	}

	public function testNumberAfterAttachFillsCashflowAndCash(): void {

		$eProof = $this->depositOk();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de ficelle');
		$hashCashflow = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCashflow($eCashflow, $hashCashflow);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);
		$hashCash = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement à l\'opération passe');
		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement à la ligne de caisse passe');

		$this->number($eProof, self::NUMBER);

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hashCashflow), 'les écritures de l\'opération bancaire prennent le numéro venu après');
		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hashCash), 'celles de la ligne de caisse aussi');

	}

	public function testDetachEraseTheCopiedNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');
		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'contrôle du décor : le groupe a reçu le numéro');

		$eProofOperation = $this->getProofOperation($eProof, $hash);

		$this->assertFalse(OperationLib::remainsJustified($eProofOperation), 'le panneau annonce que le groupe sera de nouveau à justifier');

		OperationLib::delete($eProofOperation);

		$this->assertEquals([NULL, NULL], $this->getDocuments($hash), 'le numéro recopié quitte les écritures');
		$this->assertFalse($this->isJustified($hash), 'le groupe est de nouveau à justifier');

	}

	public function testDetachKeepsTheTypedNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->setDocument($hash, 0, 'PIECE-1');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		$eProofOperation = $this->getProofOperation($eProof, $hash);

		$this->assertTrue(OperationLib::remainsJustified($eProofOperation), 'le panneau annonce que la pièce saisie justifie encore le groupe');

		OperationLib::delete($eProofOperation);

		$this->assertEquals(['PIECE-1', NULL], $this->getDocuments($hash), 'la référence saisie reste, le numéro recopié part');
		$this->assertTrue($this->isJustified($hash), 'la pièce saisie justifie encore le groupe');

	}

	public function testDetachLeavesAValidatedOperation(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le rattachement passe');

		// Sans OperationLib : la validation numérote toutes les écritures de l'exercice, seule compte ici
		// une écriture numérotée après avoir reçu le numéro du justificatif.
		\journal\Operation::model()
			->whereHash($hash)
			->update(['number' => 1]);

		$eProofOperation = $this->getProofOperation($eProof, $hash);

		$this->assertTrue(OperationLib::remainsJustified($eProofOperation), 'le panneau annonce que le numéro d\'une écriture validée reste');

		OperationLib::delete($eProofOperation);

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'une écriture validée garde sa pièce');

	}

	public function testDetachEraseFromCashflowAndCash(): void {

		$eProof = $this->depositNumbered(self::NUMBER);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de ficelle');
		$hashCashflow = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCashflow($eCashflow, $hashCashflow);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);
		$hashCash = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement à l\'opération passe');
		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement à la ligne de caisse passe');

		$eProofCashflow = CashflowLib::getByCashflow($eCashflow)->first();
		$eProofCash = CashLib::getByCash($eCash)->first();

		$this->assertFalse(CashflowLib::remainsJustified($eProofCashflow), 'le panneau de l\'opération annonce qu\'elle sera de nouveau à justifier');
		$this->assertFalse(CashLib::remainsJustified($eProofCash), 'celui de la ligne de caisse aussi');

		CashflowLib::delete($eProofCashflow);
		CashLib::delete($eProofCash);

		$this->assertEquals([NULL, NULL], $this->getDocuments($hashCashflow), 'détaché de l\'opération, le numéro quitte ses écritures');
		$this->assertEquals([NULL, NULL], $this->getDocuments($hashCash), 'détaché de la ligne de caisse aussi');
		$this->assertTrue(CashflowLib::applyToJustify(new \bank\CashflowModel())->whereId($eCashflow)->exists(), 'l\'opération revient dans la liste à justifier');

	}

	public function testDetachRefillsFromTheProofThatStays(): void {

		$eProof = $this->depositNumbered(self::NUMBER);
		$eProofOther = $this->depositNumbered(self::NUMBER.'-B');
		$eProofSame = $this->depositNumbered(self::NUMBER);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$hashSame = $this->createOperationGroup(25.0, 'Achat de corde');

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : le premier rattachement passe');
		$this->assertTrue($this->attachOperation($eProofOther, $hash)->ok(), 'contrôle du décor : le second aussi');
		$this->assertTrue($this->attachOperation($eProof, $hashSame)->ok(), 'contrôle du décor : le premier sur le second groupe');
		$this->assertTrue($this->attachOperation($eProofSame, $hashSame)->ok(), 'contrôle du décor : un justificatif du même numéro sur le second groupe');
		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hash), 'contrôle du décor : le premier numéro est resté');

		$eProofOperation = $this->getProofOperation($eProof, $hash);

		$this->assertTrue(OperationLib::remainsJustified($eProofOperation), 'le panneau annonce que le groupe reste justifié');

		OperationLib::delete($eProofOperation);

		$this->assertEquals([self::NUMBER.'-B', self::NUMBER.'-B'], $this->getDocuments($hash), 'le justificatif resté comble la pièce vidée');

		OperationLib::delete($this->getProofOperation($eProof, $hashSame));

		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hashSame), 'un justificatif resté du même numéro le garde');

	}

	public function testMovingACashLineKeepsTheNumber(): void {

		$eProof = $this->depositNumbered(self::NUMBER);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);
		$hashCash = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement à la ligne de caisse passe');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de ficelle');

		CashLib::moveToCashflow($eCash, $eCashflow);

		$this->assertTrue(CashflowLib::getByCashflow($eCashflow)->notEmpty(), 'contrôle du décor : le justificatif a suivi la ligne vers l\'opération');
		$this->assertEquals([self::NUMBER, self::NUMBER], $this->getDocuments($hashCash), 'le rapprochement de la ligne n\'est pas un détachement, le numéro reste');

	}

	/** Le numéro tel que la fiche le corrige : `build()` puis `ProofLib::update()`. */
	private function number(Proof $eProof, string $number): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->reload($eProof);

		$fw = new \FailWatch();

		$l = new \PropertyList();
		$eProof->build(['number'], ['number' => $number], $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('correction refusée : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

	}

	private function depositNumbered(string $number): Proof {

		$eProof = $this->depositOk();
		$eProof['number'] = $number;

		ProofLib::update($eProof, ['number']);

		return $eProof;

	}

	private function setDocument(string $hash, int $position, string $document): void {

		$cOperation = \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		// Sans build() : la référence d'une écriture du décor, posée comme la saisie l'aurait laissée.
		\journal\Operation::model()
			->whereId($cOperation->getIds()[$position])
			->update(['document' => $document]);

	}

	private function getProofOperation(Proof $eProof, string $hash): Operation {

		return Operation::model()
			->select(['id', 'proof', 'hash'])
			->whereProof($eProof)
			->whereHash($hash)
			->get();

	}

	private function isJustified(string $hash): bool {
		return (OperationLib::applyWithoutProof(new \journal\OperationModel())->whereHash($hash)->exists() === FALSE);
	}

	private function getDocuments(string $hash): array {

		return \journal\Operation::model()
			->select('document')
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\journal\Operation $eOperation) => $eOperation['document']);

	}

}
?>
