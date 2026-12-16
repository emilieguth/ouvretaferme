<?php
namespace proof;

/**
 * La fiche d'un justificatif range ses rattachements par groupe d'écritures (lot V2, bout 4) : une
 * opération bancaire ventilée sur deux groupes apparaît sous chacun, une ligne de caisse importée sous
 * le groupe de son versement, et un rattachement qui n'a encore aucune écriture attend l'import. Le
 * nombre de requêtes ne dépend pas du nombre de rattachements.
 *
 * Lancement : dev/test package=proof file=OperationGroups
 */
class OperationGroupsTest extends ProofFixtureTest {

	public function testACashflowOnTwoGroupsAppearsUnderBoth(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -40.0, 'Achat ventilé');

		$hashFirst = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$hashSecond = $this->createOperationGroup(15.0, 'Achat de piquets');

		$this->linkCashflow($eCashflow, $hashFirst);
		$this->linkCashflow($eCashflow, $hashSecond);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement passe');

		$eProof = $this->fill($eProof);

		$hashes = [$hashFirst, $hashSecond];
		sort($hashes);

		$this->assertEquals($hashes, $this->getHashes($eProof), 'les deux groupes de l\'opération bancaire');
		$this->assertEquals(0, $eProof['cProofCashflowPending']->count(), 'importée, elle n\'attend rien');

		foreach($eProof['cOperationGroup'] as $eOperationGroup) {
			$this->assertEquals([$eCashflow['id']], $eOperationGroup['cProofCashflow']->getColumnCollection('cashflow')->getIds(), 'chaque groupe porte l\'opération bancaire, pour la détacher depuis sa ligne');
		}

	}

	public function testAnImportedCashLineAppearsUnderItsGroup(): void {

		$eProof = $this->depositOk();
		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);
		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');

		$this->linkCash($eCash, $hash);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement passe');

		$eProof = $this->fill($eProof);

		$this->assertEquals([$hash], $this->getHashes($eProof), 'le groupe du versement de la ligne');
		$this->assertEquals([$eCash['id']], $eProof['cOperationGroup'][$hash]['cProofCash']->getColumnCollection('cash')->getIds(), 'le groupe porte la ligne de caisse');
		$this->assertEquals(0, $eProof['cProofCashPending']->count(), 'importée, elle n\'attend rien');

	}

	public function testWithoutEntriesTheLinkWaitsForTheImport(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat non importé');
		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement de l\'opération passe');
		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rattachement de la ligne passe');

		$eProof = $this->fill($eProof);

		$this->assertEquals([], $this->getHashes($eProof), 'aucun groupe');
		$this->assertEquals([$eCashflow['id']], $eProof['cProofCashflowPending']->getColumnCollection('cashflow')->getIds(), 'l\'opération bancaire attend l\'import');
		$this->assertEquals([$eCash['id']], $eProof['cProofCashPending']->getColumnCollection('cash')->getIds(), 'la ligne de caisse attend l\'import');

	}

	public function testTheQueriesDoNotGrowWithTheLinks(): void {

		$eProofOne = $this->depositOk();
		$this->attachGroupedCashflow($eProofOne, 10.0);

		$eProofThree = $this->depositOk();
		$this->attachGroupedCashflow($eProofThree, 11.0);
		$this->attachGroupedCashflow($eProofThree, 12.0);
		$this->attachGroupedCashflow($eProofThree, 13.0);

		$eProofOne = $this->reload($eProofOne);
		$eProofThree = $this->reload($eProofThree);

		ProofLib::fillLinks(new \Collection([$eProofOne, $eProofThree]));

		$queriesOne = $this->countQueries(fn() => ProofLib::fillOperationGroups($eProofOne));
		$queriesThree = $this->countQueries(fn() => ProofLib::fillOperationGroups($eProofThree));

		$this->assertEquals(3, $eProofThree['cOperationGroup']->count(), 'contrôle du décor : trois groupes');
		$this->assertEquals($queriesOne, $queriesThree, 'autant de requêtes pour un rattachement que pour trois');

	}

	private function attachGroupedCashflow(Proof $eProof, float $amount): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat du décor');
		$hash = $this->createOperationGroup($amount, 'Achat du décor');

		$this->linkCashflow($eCashflow, $hash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement passe');

	}

	/** Le justificatif tel que la fiche le lit. */
	private function fill(Proof $eProof): Proof {

		$eProof = $this->reload($eProof);

		ProofLib::fillLinks(new \Collection([$eProof]));
		ProofLib::fillOperationGroups($eProof);

		return $eProof;

	}

	private function getHashes(Proof $eProof): array {

		$hashes = $eProof['cOperationGroup']->getColumn('hash');
		sort($hashes);

		return $hashes;

	}

}
