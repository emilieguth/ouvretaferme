<?php
namespace proof;

/**
 * « Corriger le tiers », « Corriger le type » et « Mettre à la corbeille » sur plusieurs justificatifs à la fois
 * (chantier pieces-justificatives, lot ecritures-par-lot) :
 * - la vérification range chaque pièce en traitée ou ignorée avec sa raison, et, pour une correction, avec sa
 *   valeur avant et après, sans rien écrire ;
 * - une pièce corrigée l'est comme depuis sa fiche : la propriété, le bit de `edited` et le journal de la
 *   correction ; une pièce mise à la corbeille aussi, avec son journal ;
 * - une pièce qui porte des écritures est ignorée, et la corbeille ignore aussi une pièce rapprochée.
 *
 * Aucune de ces actions ne lit le régime de la structure : elles ne passent pas par `eachRegime()`.
 *
 * Lancement : dev/test package=proof file=BatchCorrect
 */
class BatchCorrectTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testCorrectThirdParty(): void {

		if($this->requireAccount(self::ACCOUNT_PURCHASE) === FALSE) {
			return;
		}

		$eThirdPartyBefore = $this->createThirdPartyByName('Fournisseur lu du décor '.uniqid());
		$eThirdPartyAfter = $this->createThirdPartyByName('Fournisseur corrigé du décor '.uniqid());

		$eProofTreated = $this->createProof($eThirdPartyBefore);
		$eProofUnchanged = $this->createProof($eThirdPartyAfter);
		$eProofWritten = $this->createProof($eThirdPartyBefore);

		$this->assertEquals([], array_column($this->attachOperation($eProofWritten, $this->createPurchaseGroup(120.0, $eThirdPartyBefore))->get(), 1), 'le décor porte une écriture');

		$ids = [$eProofTreated['id'], $eProofUnchanged['id'], $eProofWritten['id']];

		$checked = CorrectBatchLib::check($this->getStructureFull(), CorrectBatchLib::getByIds($ids), 'thirdParty', (string)$eThirdPartyAfter['id']);

		$this->assertEquals(NULL, $checked['refusal'], 'le lot se juge pièce par pièce');
		$this->assertEquals([$eProofTreated['id']], array_keys($checked['treated']), 'la pièce à corriger est traitée');
		$this->assertTrue($checked['treated'][$eProofTreated['id']]['before']->is($eThirdPartyBefore), 'avec son tiers avant');
		$this->assertTrue($checked['treated'][$eProofTreated['id']]['after']->is($eThirdPartyAfter), 'et après');
		$this->assertEquals([
			$eProofUnchanged['id'] => CorrectBatchLib::UNCHANGED,
			$eProofWritten['id'] => CorrectBatchLib::WRITTEN,
		], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), 'chaque pièce ignorée avec sa raison');
		$this->assertTrue(WritingLib::getProof($eProofTreated['id'])['thirdParty']->is($eThirdPartyBefore), 'la vérification n\'écrit rien');

		$corrected = CorrectBatchLib::write($this->getStructureFull(), $ids, 'thirdParty', (string)$eThirdPartyAfter['id']);

		$this->assertEquals([$eProofTreated['id']], $corrected['corrected'], 'la pièce est corrigée');
		$this->assertEquals([$eProofUnchanged['id'], $eProofWritten['id']], array_keys($corrected['ignored']), 'les autres sont ignorées');

		$eProofCorrected = WritingLib::getProof($eProofTreated['id']);

		$this->assertTrue($eProofCorrected['thirdParty']->is($eThirdPartyAfter), 'le tiers corrigé');
		$this->assertTrue($eProofCorrected['edited']->value(Proof::THIRD_PARTY), 'qu\'une relecture ne réécrit plus');
		$this->assertEquals(1, $this->countCorrections($eProofTreated), 'la correction au journal des actions');
		$this->assertTrue(WritingLib::getProof($eProofWritten['id'])['thirdParty']->is($eThirdPartyBefore), 'la pièce écrite garde son tiers');

	}

	public function testCorrectNature(): void {

		$eThirdParty = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());

		$eProofIn = $this->createProof($eThirdParty);
		$eProofOut = $this->createProof($eThirdParty, Proof::OUT);

		// Un bulletin de paie ne se pose que sur une pièce d'achat
		$checked = CorrectBatchLib::check($this->getStructureFull(), CorrectBatchLib::getByIds([$eProofIn['id'], $eProofOut['id']]), 'nature', Proof::PAYSLIP);

		$this->assertEquals([$eProofIn['id']], array_keys($checked['treated']), 'la pièce d\'achat est traitée');
		$this->assertEquals(['reason' => CorrectBatchLib::DIRECTION, 'before' => Proof::INVOICE, 'after' => Proof::PAYSLIP], $checked['ignored'][$eProofOut['id']], 'la pièce de vente est ignorée, avec sa nature avant et après');

		$corrected = CorrectBatchLib::write($this->getStructureFull(), [$eProofIn['id'], $eProofOut['id']], 'nature', Proof::RECEIPT);

		$this->assertEquals([$eProofIn['id'], $eProofOut['id']], $corrected['corrected'], 'un ticket se pose dans les deux sens');
		$this->assertEquals(Proof::RECEIPT, WritingLib::getProof($eProofIn['id'])['nature'], 'la nature corrigée');
		$this->assertTrue(WritingLib::getProof($eProofIn['id'])['edited']->value(Proof::NATURE), 'qu\'une relecture ne réécrit plus');
		$this->assertEquals(1, $this->countCorrections($eProofIn), 'la correction au journal des actions');

	}

	public function testCorrectRefusals(): void {

		$cProof = CorrectBatchLib::getByIds([$this->createProof($this->createThirdPartyByName('Fournisseur du décor '.uniqid()))['id']]);

		$this->assertEquals(CorrectBatchLib::BATCH_VALUE, CorrectBatchLib::getBatchRefusal($cProof, 'nature', 'inconnue'), 'une nature qui n\'existe pas');
		$this->assertEquals(CorrectBatchLib::BATCH_VALUE, CorrectBatchLib::getBatchRefusal($cProof, 'thirdParty', '0'), 'un tiers qui n\'existe pas');
		$this->assertEquals(CorrectBatchLib::BATCH_EMPTY, CorrectBatchLib::getBatchRefusal(new \Collection(), 'nature', Proof::RECEIPT), 'sans pièce');

		try {
			CorrectBatchLib::check($this->getStructureFull(), $cProof, 'payer', 'associate');
			$refused = FALSE;
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'une donnée que la liste ne montre pas ne se corrige pas en masse');

	}

	public function testTrash(): void {

		if($this->requireAccount(self::ACCOUNT_PURCHASE) === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());

		$eProofTreated = $this->createProof($eThirdParty);
		$eProofWritten = $this->createProof($eThirdParty);
		$eProofAttached = $this->createProof($eThirdParty);

		$this->assertEquals([], array_column($this->attachOperation($eProofWritten, $this->createPurchaseGroup(120.0, $eThirdParty))->get(), 1), 'le décor porte une écriture');
		$this->assertEquals([], array_column($this->attachCashflow($eProofAttached, $this->createBankCashflow(\bank\Cashflow::DEBIT, -120.0, 'Paiement du décor '.uniqid()))->get(), 1), 'le décor se rapproche');

		$ids = [$eProofTreated['id'], $eProofWritten['id'], $eProofAttached['id']];

		$checked = TrashBatchLib::check($this->getStructureFull(), TrashBatchLib::getByIds($ids));

		$this->assertEquals([$eProofTreated['id']], $checked['treated'], 'la pièce libre est traitée');
		$this->assertEquals([
			$eProofWritten['id'] => TrashBatchLib::WRITTEN,
			$eProofAttached['id'] => TrashBatchLib::ATTACHED,
		], $checked['ignored'], 'chaque pièce ignorée avec sa raison');
		$this->assertEquals(Proof::ACTIVE, WritingLib::getProof($eProofTreated['id'])['status'], 'la vérification n\'écrit rien');

		$trashed = TrashBatchLib::write($this->getStructureFull(), $ids);

		$this->assertEquals([$eProofTreated['id']], $trashed['trashed'], 'la pièce libre va à la corbeille');
		$this->assertEquals(Proof::DELETED, WritingLib::getProof($eProofTreated['id'])['status'], 'comme depuis la fiche');
		$this->assertTrue(\securing\Log::model()->whereProof($eProofTreated)->whereEvent(\securing\LogSetting::EVENT_PROOF_TRASH)->exists(), 'avec son journal');
		$this->assertEquals(Proof::ACTIVE, WritingLib::getProof($eProofWritten['id'])['status'], 'la pièce écrite reste');
		$this->assertEquals(Proof::ACTIVE, WritingLib::getProof($eProofAttached['id'])['status'], 'la pièce rapprochée reste');

	}

	/**
	 * Les droits sont ceux de la fiche : un rôle qui voit la comptabilité sans la tenir ne corrige rien, et ne
	 * met à la corbeille que ce que `canDelete()` lui ouvre, ses propres dépôts.
	 */
	public function testRightsAreThoseOfTheFiche(): void {

		if($this->requireAccount(self::ACCOUNT_PURCHASE) === FALSE) {
			return;
		}

		$eThirdPartyBefore = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());
		$eThirdPartyAfter = $this->createThirdPartyByName('Fournisseur corrigé '.uniqid());

		$eProofCorrected = $this->createProof($eThirdPartyBefore);
		$eProofTrashed = $this->createProof($eThirdPartyBefore);

		$this->connectAs(\structure\Role::LIMITED);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$corrected = CorrectBatchLib::write($eStructure, [$eProofCorrected['id']], 'thirdParty', $eThirdPartyAfter['id']);

		$eProofFiche = WritingLib::getProof($eProofTrashed['id']);
		$deletable = ($eProofFiche->canDelete() and $eProofFiche->acceptDelete());

		$trashed = TrashBatchLib::write($eStructure, [$eProofTrashed['id']]);

		$this->connectAuthor();

		$this->assertEquals([$eProofCorrected['id'] => CorrectBatchLib::LOCKED], $corrected['ignored'], 'la correction est fermée à ce rôle');
		$this->assertTrue(WritingLib::getProof($eProofCorrected['id'])['thirdParty']->is($eThirdPartyBefore), 'sans rien écrire');
		$this->assertEquals(0, $this->countCorrections($eProofCorrected), 'ni journal');

		$this->assertEquals($deletable ? [$eProofTrashed['id']] : [], $trashed['trashed'], 'la corbeille suit canDelete() de la fiche');
		$this->assertEquals($deletable ? Proof::DELETED : Proof::ACTIVE, WritingLib::getProof($eProofTrashed['id'])['status'], 'et l\'état de la pièce aussi');

	}

	/** Une facture telle que la lecture la laisse, posée par `ProofLib::update()` comme `ReadLib::write()`. */
	private function createProof(\thirdParty\ThirdParty $eThirdParty, string $direction = Proof::IN): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::INVOICE;
		$eProof['direction'] = $direction;
		$eProof['number'] = 'F-'.uniqid();
		$eProof['thirdParty'] = $eThirdParty;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 120.0;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'thirdParty', 'date', 'amount', 'currency']);

		return $eProof;

	}

	private function countCorrections(Proof $eProof): int {

		return \securing\Log::model()
			->whereProof($eProof)
			->whereEvent(\securing\LogSetting::EVENT_PROOF_CORRECT)
			->count();

	}

}
?>
