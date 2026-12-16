<?php
namespace bank;

/**
 * La page d'une opération bancaire demande à l'écriture de chaque mouvement si elle accepte encore
 * d'être modifiée (`CashflowUi::getGestures()`, `Operation::acceptWrite()`), sur l'écriture que charge
 * la sélection de `OperationCashflow`. Chaque colonne que la règle lit doit donc y être : le
 * rattachement à une déclaration de TVA, ajouté à la règle sans l'être à la sélection, a fait tomber
 * la liste des opérations, qui posait alors la question, en production le 2026-10-12 sur
 * /banque/operations, avec « Undefined array key "vatDeclaration" ».
 *
 * Lancement : dev/test package=bank file=CashflowOperationSelection
 */
class CashflowOperationSelectionTest extends BankFixtureTest {

	public function testListSelectionCarriesWhatAcceptWriteReads(): void {

		$eCashflowAllocated = $this->createAllocatedCashflow(-42.00);

		$eCashflow = Cashflow::model()
			->select(Cashflow::getSelection())
			->whereId($eCashflowAllocated['id'])
			->get();

		$cOperationCashflow = $eCashflow->extractNotReconciliatedCashflowOperations();

		$this->assertTrue($cOperationCashflow->notEmpty(), 'le mouvement du décor porte ses écritures');
		$this->assertTrue($cOperationCashflow->first()['operation']->acceptWrite(), 'une écriture saisie, ni numérotée ni déclarée, accepte encore d\'être modifiée');

	}

}
?>
