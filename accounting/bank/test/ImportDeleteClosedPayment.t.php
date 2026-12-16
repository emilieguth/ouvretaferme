<?php
namespace bank;

/**
 * Un import bancaire dont un rapprochement touche un règlement clos ne se supprime plus.
 *
 * `ImportLib::delete()` emporte les mouvements de l'import et, avant eux, leurs rapprochements
 * (`ReconciliationLib::deleteByCashflow()`). Or le panneau de rapprochement ne propose jamais
 * d'annuler un rapprochement dont le règlement est clos (`Reconciliation::acceptDelete()`), et
 * depuis que l'annulation détache un règlement préexistant au lieu de le supprimer (lot 7), la
 * suppression d'un import passait sur ces règlements clos en leur retirant leur mouvement, là où
 * l'exception de `PaymentLib::delete()` la faisait tomber par accident. La règle d'état vit dans
 * `Import::acceptDelete()`, sur `nPaymentClosed` que `ImportLib::countPaymentClosed()` calcule en
 * deux requêtes, une par base, et que `ImportLib::delete()` pose lui-même avant de refuser par
 * `NotExpectedAction` : aucune page ne supprime un import aujourd'hui, le Lib est le seul point
 * d'entrée. Copie de dev du 23/09/2026 : 1 680 rapprochements sur règlement clos, 474 imports.
 *
 * Le règlement se clôt par `PaymentLib::close()`, ce que fait l'export comptable
 * (`PaymentAccountingLib::setImported()`) : un règlement passé en comptabilité ne bouge plus.
 *
 * Lancement : dev/test package=bank file=ImportDeleteClosedPayment
 */
class ImportDeleteClosedPaymentTest extends BankFixtureTest {

	const AMOUNT = 31.70;

	/** L'import du mouvement d'un rapprochement du décor : `createCashflow()` pose un import par mouvement. */
	private function getImportOf(Reconciliation $eReconciliation): Import {

		return ImportLib::getById($eReconciliation['cashflow']['import']['id']);

	}

	private function reloadPayment(mixed $id): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereId($id)
			->get();

	}

	private function countPaymentClosed(Import $eImport): int {

		$eImport['nPaymentClosed'] = ImportLib::countPaymentClosed($eImport);

		return $eImport['nPaymentClosed'];

	}

	public function testClosedPaymentRefusesDelete(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eReconciliation = $this->createSaleReconciled(self::AMOUNT);
		$ePayment = $eReconciliation['payment'];
		$eImport = $this->getImportOf($eReconciliation);

		$this->assertEquals(0, $this->countPaymentClosed($eImport), 'décor posé : le règlement rapproché est encore ouvert');

		\payment\PaymentLib::close($ePayment);

		$this->assertTrue($this->reloadPayment($ePayment['id'])['closed'], 'décor posé : le règlement est clos');

		$this->assertEquals(1, $this->countPaymentClosed($eImport), 'l\'import porte un rapprochement sur un règlement clos');
		$this->assertFalse($eImport->acceptDelete(), 'et ne se supprime plus');

		try {
			ImportLib::delete($eImport);
			$this->assertFail('la suppression de l\'import n° '.$eImport['id'].' est passée malgré le règlement clos n° '.$ePayment['id']);
		} catch(\NotExpectedAction) {
			$this->assertPass();
		}

		$this->assertTrue(ImportLib::getById($eImport['id'])->notEmpty(), 'l\'import est toujours là');
		$this->assertEquals(1, Cashflow::model()->whereImport($eImport)->count(), 'son mouvement aussi');
		$this->assertTrue($this->getReconciliation($eReconciliation['id'])->notEmpty(), 'et le rapprochement');

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		if($this->assertTrue($ePaymentAfter['cashflow']->notEmpty(), 'le règlement clos garde un mouvement')) {
			$this->assertEquals($eReconciliation['cashflow']['id'], $ePaymentAfter['cashflow']['id'], 'le sien');
		}
		$this->assertTrue($ePaymentAfter['closed'], 'et reste clos');

	}

	/** Deux mouvements sur le même import : un seul règlement clos suffit à refuser, et le compte le nomme. */
	public function testOneClosedPaymentAmongTwoRefusesDelete(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eReconciliationClosed = $this->createSaleReconciled(self::AMOUNT);
		$eReconciliationOpen = $this->createSaleReconciled(self::AMOUNT + 1);
		$eImport = $this->getImportOf($eReconciliationClosed);

		// Par le modèle : aucun geste du produit ne déplace un mouvement d'un import à l'autre, un import pose ses mouvements
		$eCashflowOpen = $eReconciliationOpen['cashflow'];
		$eCashflowOpen['import'] = $eImport;
		Cashflow::model()->select('import')->update($eCashflowOpen);

		$this->assertEquals(2, Cashflow::model()->whereImport($eImport)->count(), 'décor posé : les deux mouvements sont sur le même import');

		\payment\PaymentLib::close($eReconciliationClosed['payment']);

		$this->assertEquals(1, $this->countPaymentClosed($eImport), 'un seul des deux règlements est clos');
		$this->assertFalse($eImport->acceptDelete(), 'et l\'import ne se supprime plus');

	}

	/**
	 * Un rapprochement de caisse ne porte pas de règlement : la première requête l'écarte, sans quoi la liste
	 * des identifiants passée à la base commune porterait un NULL. Le rapprochement s'écrit par le modèle, réduit
	 * à sa forme (source CASH, règlement vide) : le cahier de caisse qu'il désignerait n'apporte rien au compte.
	 */
	public function testCashReconciliationWithoutPaymentIsIgnored(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eReconciliation = $this->createSaleReconciled(self::AMOUNT);
		$eImport = $this->getImportOf($eReconciliation);

		$eCashflowCash = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT + 2, 'Remise de caisse du décor bancaire');
		$eCashflowCash['import'] = $eImport;
		Cashflow::model()->select('import')->update($eCashflowCash);

		$eReconciliationCash = new Reconciliation([
			'cashflow' => $eCashflowCash,
			'source' => Reconciliation::CASH,
			'payment' => new \payment\Payment(),
			'amount' => self::AMOUNT + 2,
			'paidAt' => \Clock::date(),
		]);

		Reconciliation::model()->insert($eReconciliationCash);

		$this->assertEquals(2, Reconciliation::model()->whereCashflow('IN', Cashflow::model()->select('id')->whereImport($eImport)->getSql())->count(), 'décor posé : deux rapprochements sur l\'import, dont un sans règlement');

		$this->assertEquals(0, $this->countPaymentClosed($eImport), 'le rapprochement de caisse ne compte pas, le règlement de la vente est ouvert');

		\payment\PaymentLib::close($eReconciliation['payment']);

		$this->assertEquals(1, $this->countPaymentClosed($eImport), 'le règlement clos de la vente compte, et lui seul');

	}

	public function testOpenPaymentDeletesAndDetaches(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eReconciliation = $this->createSaleReconciled(self::AMOUNT);
		$ePayment = $eReconciliation['payment'];
		$eImport = $this->getImportOf($eReconciliation);

		$this->assertFalse($eReconciliation['isPaymentCreated'], 'décor posé : le règlement existait avant le rapprochement');
		$this->assertEquals(0, $this->countPaymentClosed($eImport), 'décor posé : aucun règlement clos');
		$this->assertTrue($eImport->acceptDelete(), 'l\'import se supprime');

		ImportLib::delete($eImport);

		$this->assertTrue(ImportLib::getById($eImport['id'])->empty(), 'l\'import a disparu');
		$this->assertEquals(0, Cashflow::model()->whereImport($eImport)->count(), 'ses mouvements aussi');
		$this->assertTrue($this->getReconciliation($eReconciliation['id'])->empty(), 'et le rapprochement');

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentAfter->notEmpty(), 'le règlement ouvert est toujours là');
		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'détaché de son mouvement');
		$this->assertEquals(\payment\Payment::PAID, $ePaymentAfter['status'], 'et toujours payé');

	}

	/** Un import sans aucun rapprochement : le compte est nul sans lire la base commune. */
	public function testImportWithoutReconciliationDeletes(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor bancaire');
		$eImport = ImportLib::getById($eCashflow['import']['id']);

		$this->assertEquals(0, $this->countPaymentClosed($eImport), 'aucun rapprochement, aucun règlement clos');
		$this->assertTrue($eImport->acceptDelete(), 'l\'import se supprime');

		ImportLib::delete($eImport);

		$this->assertTrue(ImportLib::getById($eImport['id'])->empty(), 'l\'import a disparu');

	}

	/** La règle ne se devine pas : sans `nPaymentClosed` posé, `acceptDelete()` lève au lieu de rendre vrai. */
	public function testAcceptDeleteExpectsCount(): void {

		$eImport = new Import(['id' => 1]);

		try {
			$eImport->acceptDelete();
			$this->assertFail('acceptDelete() a répondu sans nPaymentClosed');
		} catch(\ElementException) {
			$this->assertPass();
		}

	}

}
?>
