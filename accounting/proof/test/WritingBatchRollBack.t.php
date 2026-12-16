<?php
namespace proof;

/**
 * Une pièce que la saisie refuse au moment de l'écrire, dans « Créer les écritures » par lot (chantier
 * pieces-justificatives, lot ecritures-par-lot) : `WritingBatchLib::writeProof()` annule sa transaction, la rend
 * ignorée avec le refus de la saisie, et ne laisse aucune transaction ouverte.
 *
 * Le refus vient de l'enregistrement, après la bascule d'autoliquidation que la trame écrit sur la pièce : le
 * payeur nommé n'existe pas (`Operation::thirdParty.unknown`), ce que la vérification ne lit pas. `rollBack()`
 * remet la pile à 0 quel que soit l'étage (`framework/core/Module.php`) : la transaction du test et son décor
 * sont défaits avec la pièce, d'où `CLOSED_BY_TEST`, la classe à part et l'unique pièce du lot, la dernière
 * écriture du cas (précédent : `accounting/cash/test/ReconciliateRollBack.t.php`). Ce qui se prouve donc : rien
 * de la pièce ne reste, ni sa bascule, ni son journal, ni une écriture, et rien ne reste ouvert. F1 est assujettie
 * et tenue à l'engagement, le seul régime où une pièce s'écrit avec sa TVA ; les quatre sont dans `WritingBatch`.
 *
 * Lancement : dev/test package=proof file=WritingBatchRollBack
 */
class WritingBatchRollBackTest extends ProofFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	public function testRefusedProofIsRolledBack(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$this->connectAuthor();

		$eThirdParty = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());

		// Une facture sans TVA facturée, que la trame en autoliquidation bascule
		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::INVOICE;
		$eProof['direction'] = Proof::IN;
		$eProof['number'] = 'F-'.uniqid();
		$eProof['thirdParty'] = $eThirdParty;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 100.0;
		$eProof['vatByRate'] = [['rate' => 0, 'base' => 100.0, 'amount' => 0.0]];
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'thirdParty', 'date', 'amount', 'vatByRate', 'currency']);

		$fw = new \FailWatch();

		$ePattern = new \journal\Pattern();
		$ePattern->build(\journal\PatternLib::getPropertiesCreate('fromOperations'), [
			'name' => 'Trame du décor '.uniqid(),
			'privateShare' => NULL,
			'privateAccountNumber' => NULL,
			'privateAccountLabel' => NULL,
			'accountNumber' => ['606'],
			'accountLabel' => [\account\AccountLabelLib::pad('606')],
			'description' => [NULL],
			'type' => [\journal\Operation::DEBIT],
			'amountMode' => [\journal\PatternLine::FULL],
			'amountValue' => [NULL],
			'amountFixed' => [NULL],
			'vatRate' => ['20'],
			'vatCoefficient' => ['100'],
			'vatRule' => [\journal\PatternLine::VAT_AUTO_LIQUIDATION],
			'lineId' => [''],
		]);

		$this->assertEquals([], array_column($fw->get(), 1), 'la trame du décor est acceptée');

		\journal\PatternLib::create($ePattern);
		$ePattern = \journal\PatternLib::getById($ePattern['id']);

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$eThirdPartyGone = new \thirdParty\ThirdParty(['id' => 999999999]);

		$checked = WritingBatchLib::check($eStructure, WritingBatchLib::getByIds([$eProof['id']]), $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyGone);

		$this->assertEquals([$eProof['id']], array_keys($checked['treated']), 'contrôle du décor : la vérification la laisse passer');
		$this->assertFalse(WritingLib::getProof($eProof['id'])->isAutoLiquidated(), 'contrôle du décor : la pièce n\'est pas encore basculée');

		$written = WritingBatchLib::write($eStructure, [$eProof['id']], $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyGone);

		$this->assertEquals([], $written['written'], 'rien ne s\'écrit');
		$this->assertEquals([$eProof['id'] => ['reason' => WritingBatchLib::REFUSED, 'fails' => ['Operation::thirdParty.unknown']]], $written['ignored'], 'la pièce est ignorée avec le refus de la saisie');
		$this->assertEquals(0, array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack')), 'aucune transaction ne reste ouverte');

		// La transaction entière est défaite : la pièce, sa bascule et son journal avec elle
		$this->assertTrue(WritingLib::getProof($eProof['id'])->empty(), 'la pièce et sa bascule sont défaites');
		$this->assertFalse(\journal\Operation::model()->whereDocument($eProof['number'])->exists(), 'aucune écriture');
		$this->assertFalse(\securing\Log::model()->whereProof($eProof)->exists(), 'aucun journal de la pièce');

	}

}
?>
