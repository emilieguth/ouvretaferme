<?php
namespace vat;

/**
 * Les factures citées par une première demande de remboursement de 3519 (R-86) : ce que la demande retient d'un
 * justificatif d'achat, la proposition des cinq plus fortes TVA de la période, le choix aligné sous verrou, et le
 * justificatif cité, qui ne se supprime plus tant que la demande le cite.
 *
 * Lancement : dev/test package=vat file=DeclarationProof
 */
class DeclarationProofTest extends \proof\ProofFixtureTest {

	public function testInvoiceNeedsTheFiveValues(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);

		$this->assertEquals([
			'thirdPartyName' => 'Garage Martin',
			'number' => '4412',
			'date' => '2026-08-02',
			'amount' => 1200.0,
			'vat' => 200.0,
		], array_diff_key(DeclarationProofLib::getInvoice($eProof), ['proof' => TRUE]), 'la facture retient les cinq valeurs, la TVA sommée par taux');

		$eProof = $this->depositInvoice('Garage Martin', '4413', '2026-08-02', 1200.0, [150.0, 50.25]);
		$this->assertEquals(200.25, DeclarationProofLib::getInvoice($eProof)['vat'], 'deux taux');

		foreach([
			'sans numéro' => fn(\proof\Proof $eProof) => $eProof['number'] = NULL,
			'sans fournisseur' => fn(\proof\Proof $eProof) => $eProof['thirdPartyName'] = NULL,
			'sans TVA' => fn(\proof\Proof $eProof) => $eProof['vatByRate'] = [],
			'avoir' => fn(\proof\Proof $eProof) => $eProof['vatByRate'] = [['rate' => 20.0, 'base' => -100.0, 'amount' => -20.0]],
			'vente' => fn(\proof\Proof $eProof) => $eProof['direction'] = \proof\Proof::OUT,
			'en dollars' => fn(\proof\Proof $eProof) => $eProof['currency'] = 'USD',
			'à la corbeille' => fn(\proof\Proof $eProof) => $eProof['status'] = \proof\Proof::DELETED,
			'autre document' => fn(\proof\Proof $eProof) => $eProof['nature'] = \proof\Proof::OTHER,
		] as $case => $change) {

			$eProofChanged = clone $eProof;
			$change($eProofChanged);

			$this->assertEquals(NULL, DeclarationProofLib::getInvoice($eProofChanged), $case.', le justificatif ne se retient pas');

		}

	}

	public function testSuggestsTheFiveHighestVatOfThePeriod(): void {

		$this->connectAs(\structure\Role::FULL);

		$proofIds = [];

		foreach([10.0, 60.0, 30.0, 50.0, 20.0, 40.0] as $position => $vat) {
			$proofIds[$vat] = $this->depositInvoice('Fournisseur '.$position, 'F-'.$position, '2026-12-1'.$position, $vat * 6, [$vat])['id'];
		}

		$this->depositInvoice('Fournisseur hors période', 'F-9', '2026-11-30', 6000.0, [1000.0]);

		// Sans build() : la nature se corrige par la fiche, et ce cas ne regarde que la proposition
		$eProofOther = $this->depositInvoice('Fournisseur du devis', 'D-1', '2026-12-15', 6000.0, [1000.0]);
		\proof\Proof::model()->update($eProofOther, ['nature' => \proof\Proof::OTHER]);

		$suggested = DeclarationProofLib::getSuggested(new Declaration(['from' => '2026-12-01', 'to' => '2026-12-31']));

		$this->assertEquals(
			[$proofIds[60.0], $proofIds[50.0], $proofIds[40.0], $proofIds[30.0], $proofIds[20.0]],
			array_map(fn(array $invoice) => $invoice['proof']['id'], $suggested),
			'les cinq plus fortes TVA de la période, de la plus forte à la plus faible'
		);

	}

	public function testSynchronizesTheChosenInvoices(): void {

		$this->connectAs(\structure\Role::FULL);

		$eDeclaration = $this->createDeclaration();

		$eProof1 = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);
		$eProof2 = $this->depositInvoice('Coopérative du Pré', 'F-2026-118', '2026-12-14', 600.0, [100.0]);

		$fw = $this->synchronize($eDeclaration, [$eProof1['id'], $eProof2['id']]);

		$this->assertTrue($fw->ok(), 'deux factures choisies : '.json_encode($fw->get()));
		$this->assertEquals([$eProof1['id'], $eProof2['id']], DeclarationProofLib::getByDeclaration($eDeclaration)->getKeys(), 'les deux lignes, par justificatif');

		// Sans build() : la correction d'un justificatif passe par son écran, et ce cas ne regarde que la valeur figée
		\proof\Proof::model()->update($eProof1, ['thirdPartyName' => 'Garage Martin et fils']);

		$this->assertEquals('Garage Martin', DeclarationProofLib::getByDeclaration($eDeclaration)[$eProof1['id']]['thirdPartyName'], 'la demande garde ce qu\'elle a déclaré');

		$fw = $this->synchronize($eDeclaration, [$eProof2['id']]);

		$this->assertTrue($fw->ok(), 'une facture retirée');
		$this->assertEquals([$eProof2['id']], DeclarationProofLib::getByDeclaration($eDeclaration)->getKeys(), 'la facture retirée ne se cite plus');

		$this->assertTrue($this->synchronize($eDeclaration, [])->has('DeclarationProof::proof.empty'), 'aucune facture');
		$this->assertTrue($this->synchronize($eDeclaration, [1, 2, 3, 4, 5, 6])->has('DeclarationProof::proof.maximum'), 'six factures');
		$this->assertTrue($this->synchronize($eDeclaration, [$eProof2['id'], 999999999])->has('DeclarationProof::proof.invoice'), 'un justificatif inconnu de la structure');

		$eProofSale = $this->depositInvoice('Client', 'V-1', '2026-12-14', 600.0, [100.0], \proof\Proof::OUT);
		$this->assertTrue($this->synchronize($eDeclaration, [$eProofSale['id']])->has('DeclarationProof::proof.invoice'), 'une facture de vente');

		// Sans build() : la nature se corrige par la fiche, et ce cas ne regarde que le choix refusé
		$eProofOther = $this->depositInvoice('Fournisseur du devis', 'D-1', '2026-12-14', 600.0, [100.0]);
		\proof\Proof::model()->update($eProofOther, ['nature' => \proof\Proof::OTHER]);
		$this->assertTrue($this->synchronize($eDeclaration, [$eProofOther['id']])->has('DeclarationProof::proof.invoice'), 'un autre document');

		$this->assertEquals([$eProof2['id']], DeclarationProofLib::getByDeclaration($eDeclaration)->getKeys(), 'un choix refusé laisse la demande telle quelle');

	}

	public function testNotFirstAnymoreForgetsTheInvoices(): void {

		$this->connectAs(\structure\Role::FULL);

		$eDeclaration = $this->createDeclaration();
		$eProof = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);

		$this->synchronize($eDeclaration, [$eProof['id']]);

		// La demande ne s'enregistre qu'une fois la période de la déclaration finie (Declaration::acceptRefund())
		$this->setClock('2027-01-10 10:00:00');

		$eDeclaration['refundFirst'] = FALSE;
		$eDeclaration['refundAmount'] = 1000;
		$eDeclaration['refundMethod'] = Declaration::IMPUTATION;

		DeclarationLib::updateRefund($eDeclaration, ['refundFirst', 'refundMethod', 'refundAmount']);

		$this->assertTrue(DeclarationProofLib::getByDeclaration($eDeclaration)->empty(), 'une demande qui n\'est plus la première ne cite plus de facture');
		$this->assertTrue($this->reload($eProof)->acceptDelete(), 'et le justificatif se supprime de nouveau');

	}

	public function testDeclaredProofIsNotDeleted(): void {

		$this->connectAs(\structure\Role::FULL);

		$eDeclaration = $this->createDeclaration();
		$eProof = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);

		$this->assertTrue($this->reload($eProof)->acceptDelete(), 'contrôle du décor : le justificatif libre se supprime');

		$this->synchronize($eDeclaration, [$eProof['id']]);

		$this->assertTrue($this->reload($eProof)['declared'], 'la demande le cite');
		$this->assertFalse($this->reload($eProof)->acceptDelete(), 'cité par la demande, il ne se supprime pas');

		$eProofOther = $this->depositInvoice('Coopérative du Pré', 'F-2026-118', '2026-12-14', 600.0, [100.0]);
		$this->synchronize($eDeclaration, [$eProofOther['id']]);

		$this->assertTrue($this->reload($eProof)->acceptDelete(), 'retiré de la demande, il se supprime de nouveau');

	}

	/**
	 * La suppression a contrôlé le justificatif avant qu'une demande le cite : le Lib relit la citation sous verrou.
	 */
	public function testProofDeclaredAfterTheCheckIsNotDeleted(): void {

		$this->connectAs(\structure\Role::FULL);

		$eDeclaration = $this->createDeclaration();
		$eProof = $this->reload($this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]));

		$this->assertTrue($eProof->acceptDelete(), 'contrôle du décor : le justificatif libre se supprime');

		$this->synchronize($eDeclaration, [$eProof['id']]);

		$fw = new \FailWatch();
		\proof\ProofLib::delete($eProof);

		$this->assertTrue($fw->has('Proof::delete.declared'), 'cité entre le contrôle et la suppression, il est refusé');
		$this->assertEquals(\proof\Proof::ACTIVE, $this->reload($eProof)['status'], 'et reste à sa place');

	}

	/**
	 * Qui détache sans demander la disparition du document, comme le remplacement d'un procès-verbal
	 * d'affectation, laisse en place le justificatif qu'une demande cite, sans refus.
	 */
	public function testDeclaredProofIsKeptWithoutRefusal(): void {

		$this->connectAs(\structure\Role::FULL);

		$eDeclaration = $this->createDeclaration();
		$eProof = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);
		$eProofFree = $this->depositInvoice('Coopérative du Pré', 'F-2026-118', '2026-12-14', 600.0, [100.0]);

		$this->synchronize($eDeclaration, [$eProof['id']]);

		$fw = new \FailWatch();
		\proof\ProofLib::deleteIfFree($eProof);
		\proof\ProofLib::deleteIfFree($eProofFree);

		$this->assertTrue($fw->ok(), 'aucun refus');
		$this->assertEquals(\proof\Proof::ACTIVE, $this->reload($eProof)['status'], 'le justificatif cité reste à sa place');
		$this->assertTrue($this->reload($eProofFree)->empty() or $this->reload($eProofFree)['status'] === \proof\Proof::DELETED, 'le justificatif libre est supprimé');

	}

	/**
	 * Le menu d'un justificatif donne la raison du refus de suppression : elle suit acceptDelete(), dans l'ordre où
	 * ProofLib::delete() refuse, et nomme la demande la plus récente qui le déclare.
	 */
	public function testDeleteRefusalFollowsAcceptDelete(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProofFree = $this->reload($this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]));

		$this->assertTrue($eProofFree->acceptDelete(), 'contrôle du décor : le justificatif libre se supprime');
		$this->assertEquals(NULL, $eProofFree->getDeleteRefusal(), 'libre, il n\'a aucune raison de refus');
		$this->assertTrue($eProofFree['cDeclarationProof']->empty(), 'et aucune demande ne le déclare');

		$eDeclarationOld = $this->createDeclaration();
		$eProofDeclared = $this->depositInvoice('Coopérative du Pré', 'F-2026-118', '2026-12-14', 600.0, [100.0]);
		$this->synchronize($eDeclarationOld, [$eProofDeclared['id']]);

		$eDeclaration = $this->createDeclaration('2026-11-01', '2026-11-30');
		$this->synchronize($eDeclaration, [$eProofDeclared['id']]);

		$eProofDeclared = $this->reload($eProofDeclared);

		$this->assertFalse($eProofDeclared->acceptDelete(), 'déclaré, il ne se supprime pas');
		$this->assertEquals('declared', $eProofDeclared->getDeleteRefusal(), 'et le menu dit pourquoi');
		$this->assertEquals($eDeclaration['id'], $eProofDeclared['cDeclarationProof']->first()['declaration']['id'], 'en nommant la demande la plus récente');

		$eProofBoth = $this->depositInvoice('Garage Martin', '4413', '2026-08-03', 240.0, [40.0]);
		$this->synchronize($eDeclaration, [$eProofDeclared['id'], $eProofBoth['id']]);
		// À une opération bancaire et non à une écriture, qui recevrait le numéro en pièce : la pièce passe avant le
		// rattachement (`documented`), et le cas éprouve le rattachement contre la déclaration
		$this->assertTrue($this->attachCashflow($this->reload($eProofBoth), $this->createBankCashflow(\bank\Cashflow::DEBIT, -240.0, 'Garage Martin'))->ok(), 'contrôle du décor : le justificatif déclaré se rattache');

		$eProofBoth = $this->reload($eProofBoth);

		$this->assertFalse($eProofBoth->acceptDelete(), 'rattaché et déclaré, il ne se supprime pas');
		$this->assertEquals('attached', $eProofBoth->getDeleteRefusal(), 'le rattachement passe en premier, comme dans ProofLib::delete()');

		$eProofAttached = $this->reload($this->depositOk());
		$this->assertTrue($this->attachOperation($eProofAttached, $this->createOperationGroup(14.0, 'Écriture du justificatif rattaché'))->ok(), 'contrôle du décor : le justificatif se rattache');

		$eProofAttached = $this->reload($eProofAttached);

		$this->assertFalse($eProofAttached->acceptDelete(), 'rattaché, il ne se supprime pas');
		$this->assertEquals('attached', $eProofAttached->getDeleteRefusal(), 'et le menu dit pourquoi');

	}

	public function testDeletedDeclarationFreesTheProof(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->depositInvoice('Garage Martin', '4412', '2026-08-02', 1200.0, [200.0]);

		$eDeclaration = $this->createDeclaration();
		$this->synchronize($eDeclaration, [$eProof['id']]);

		DeclarationLib::delete($eDeclaration);

		$this->assertTrue(DeclarationProofLib::getByDeclaration($eDeclaration)->empty(), 'la demande supprimée ne laisse aucune facture');
		$this->assertTrue($this->reload($eProof)->acceptDelete(), 'et le justificatif se supprime de nouveau');

		$eDeclaration = $this->createDeclaration();
		$this->synchronize($eDeclaration, [$eProof['id']]);

		DeclarationProofLib::deleteByFinancialYear($this->getFinancialYear());

		$this->assertTrue(DeclarationProofLib::getByDeclaration($eDeclaration)->empty(), 'l\'exercice supprimé emporte les factures de ses demandes');

	}

	/**
	 * Un justificatif d'achat déposé, dont les valeurs sont posées sans `build()` : la lecture les pose de la même façon,
	 * et ce cas ne regarde que ce qu'une demande en retient.
	 *
	 * @param float[] $vats Une TVA par taux
	 */
	private function depositInvoice(string $thirdPartyName, string $number, string $date, float $amount, array $vats, string $direction = \proof\Proof::IN): \proof\Proof {

		$eProof = $this->depositOk();

		\proof\Proof::model()->update($eProof, [
			'direction' => $direction,
			'thirdPartyName' => $thirdPartyName,
			'number' => $number,
			'date' => $date,
			'amount' => $amount,
			'vatByRate' => array_map(fn(float $vat) => ['rate' => 20.0, 'base' => $vat * 5, 'amount' => $vat], $vats),
			'currency' => 'EUR',
		]);

		return \proof\Proof::model()
			->select(DeclarationProofLib::PROOF_PROPERTIES)
			->whereId($eProof['id'])
			->get();

	}

	/**
	 * Une 3519 de décembre au brouillon, posée sans `build()` : son panneau n'écrit que la demande, et ce cas ne regarde que
	 * les factures qu'elle cite.
	 */
	private function createDeclaration(string $from = '2026-12-01', string $to = '2026-12-31'): Declaration {

		$eDeclaration = new Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => '2027-01-24',
			'status' => Declaration::DRAFT,
			'cerfa' => Declaration::CA3,
			'cerfaYear' => 2026,
			'financialYear' => $this->getFinancialYear(),
			'data' => ['0705' => 1000, '8002' => 1000],
			'refundFirst' => TRUE,
			'refundBankAccount' => new \bank\BankAccount(),
		]);

		DeclarationLib::create($eDeclaration);

		return $eDeclaration;

	}

	private function synchronize(Declaration $eDeclaration, array $proofIds): \FailWatch {

		$fw = new \FailWatch();

		DeclarationProofLib::synchronizeDeclaration($eDeclaration, $proofIds);

		return $fw;

	}

}
?>
