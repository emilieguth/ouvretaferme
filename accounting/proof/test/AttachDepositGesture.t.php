<?php
namespace proof;

/**
 * « Déposer un justificatif » dans la roue d'une opération bancaire (demandé le 2026-12-12) : le geste ouvre le
 * panneau de rattachement de cette opération, dont la zone de dépôt envoie le fichier à `proof:doCreate`, puis
 * rattache le seul justificatif déposé par `proof:doAttachCashflow`.
 *
 * `$_FILES` ne se simule pas (`is_uploaded_file()`) : le dépôt appelle le Lib comme `doCreate` le fait depuis le
 * panneau, sans lecture (`ProofLib::isReadAtDeposit()`), et le rattachement exécute la page pour de vrai. Tout vit
 * dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=AttachDepositGesture
 */
class AttachDepositGestureTest extends ProofFixtureTest {

	public function testTheGestureDepositsAndAttaches(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -48.30, 'Dépôt depuis la roue de l\'opération');
		$eCashflow['cProofCashflow'] = new \Collection();

		$this->connectAuthor();

		$gestures = new \ReflectionMethod(ProofUi::class, 'getElementGestures')->invoke(new ProofUi(), $eCashflow);
		$deposit = array_filter($gestures, fn(array $gesture) => $gesture['deposit']);

		$this->assertEquals([new ProofUi()->getAttachUrl($eCashflow)], array_values(array_map(fn(array $gesture) => $gesture['attributes']['data-url'], $deposit)), 'l\'opération porte un geste de dépôt, qui ouvre le panneau de rattachement de cette opération, où vit la zone de dépôt');

		// Le dépôt du panneau, tel que `doCreate` le fait avec `attach` : `createDeposit()` passe par `build()`
		$eProof = new Proof();

		ProofLib::createDeposit($eProof, self::getPdf(), ['fileName' => 'roue-operation.pdf'], read: ProofLib::isReadAtDeposit(TRUE));

		$this->assertTrue($eProof->exists(), 'le fichier est déposé');
		$this->assertFalse(CashflowLib::exists($eProof, $eCashflow), 'déposé, il n\'est pas encore rattaché');

		$action = $this->runPage('doAttachCashflow', 'POST', ['cashflow' => (string)$eCashflow['id'], 'proof' => [(string)$eProof['id']]], 'proof/proof');

		$this->assertTrue($action instanceof \ReloadAction, 'le rattachement aboutit');
		$this->assertTrue(CashflowLib::exists($eProof, $eCashflow), 'le justificatif déposé est rattaché à l\'opération');

	}

	/** Sans le geste de rattachement, pas de dépôt : la zone vit dans son panneau. */
	public function testNoDepositOnADeletedOperation(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.40, 'Opération supprimée');
		$eCashflow['cProofCashflow'] = new \Collection();
		$eCashflow['status'] = \bank\Cashflow::DELETED;

		$this->connectAuthor();

		$gestures = new \ReflectionMethod(ProofUi::class, 'getElementGestures')->invoke(new ProofUi(), $eCashflow);

		$this->assertEquals('', new ProofUi()->getAttachUrl($eCashflow), 'contrôle du décor : une opération supprimée ne se rattache pas');
		$this->assertEquals([], array_filter($gestures, fn(array $gesture) => $gesture['deposit']), 'et ne se dépose pas');

	}

}
?>
