<?php
namespace proof;

/**
 * Planche 14, G1-6 et G1-8. L'attribution montre les justificatifs de l'opération même quand aucun
 * ne remplit la grille. Le panneau « Justificatif manquant » dit la TVA que l'écriture déjà faite
 * déduit sans facture (R-103).
 *
 * Lancement : dev/test package=proof file=AllocateProof
 */
class AllocateProofTest extends ProofFixtureTest {

	public function testCashflowsCarryTheirProofs(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -42.0, 'Achat du décor');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -18.0, 'Autre achat du décor');

		$eProof = $this->depositOk();
		$eProofOther = $this->depositOk(self::getImage('png'), 'ticket.png');

		$this->attachCashflow($eProof, $eCashflow)->validate();
		$this->attachCashflow($eProofOther, $eCashflowOther)->validate();

		$this->assertEquals([$eProof['id']], WritingLib::getByCashflows(new \Collection([$eCashflow]))->getIds(), 'l\'opération montre son justificatif, lu ou non');
		$this->assertEquals([$eProof['id'], $eProofOther['id']], WritingLib::getByCashflows(new \Collection([$eCashflow, $eCashflowOther]))->getIds(), 'une attribution groupée montre ceux de chaque opération');

		$h = new ProofUi()->getProofsField(new \util\FormUi(), WritingLib::getByCashflows(new \Collection([$eCashflow])));

		$this->assertTrue(str_contains($h, ProofUi::url($eProof)), 'le nom mène à la fiche');

	}

	public function testMissingPanelSaysWhatTheMarkChanges(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -42.0, 'Achat du décor');
		$eCashflow['vatDeductible'] = \proof\WithoutProofLib::getDeductibleVat(\proof\WithoutProofLib::getOperationsByElement($eCashflow));
		$eCashflow['eOperationVat'] = new \journal\Operation();

		$this->assertEquals(0.0, $eCashflow['vatDeductible'], 'une opération sans écriture ne déduit rien');

		$eCashflow['vatDeductible'] = 20.0;

		$body = new ProofUi()->updateProofStatus($eCashflow)->body;

		$this->assertTrue(str_contains($body, \util\TextUi::money(20.0)), 'une écriture qui déduit de la TVA prend l\'avertissement de R-103, qui la chiffre');

	}

}
?>
