<?php
namespace preaccounting;

/**
 * Le taux qu'une ligne de TVA rattachée donne à son écriture d'origine, à l'import au livre journal.
 *
 * La précomptabilité porte le taux sur la ligne de TVA. Le recalculer par le quotient de la TVA sur la
 * base, deux montants arrondis au centime, se trompe sur une petite base : une vente de 0,28 € TTC à
 * 5,5 % donne 0,27 € et 0,01 €, soit 3,7 %, et le taux légal le plus proche est 2,1 %.
 *
 * Lancement : dev/test package=preaccounting file=ImportLinkedVatRate
 */
class ImportLinkedVatRateTest extends FecFixtureTest {

	/** Une vente de quelques centimes saisie au cahier entre au journal au taux de sa ligne de caisse. */
	public function testSmallSaleKeepsItsVatRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eCash = $this->createCashWithVat(\cash\Cash::SELL_MANUAL, \cash\Cash::CREDIT, 0.28, 5.5, self::ACCOUNT_SALE);

		$this->assertEquals([0.27, 0.01], [$eCash['amountExcludingVat'], $eCash['vat']], 'la ligne de caisse porte 0,27 € de base et 0,01 € de TVA');

		$this->importCash();

		$eCashImported = $this->getCashForFec($eCash['id']);

		if($this->assertDiffer(NULL, $eCashImported['accountingHash'], 'la ligne de caisse entre au journal') === FALSE) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'amount', 'vatRate', 'operation'])
			->whereHash($eCashImported['accountingHash'])
			->getCollection();

		$eOperationSale = $cOperation->find(fn($e) => str_starts_with($e['accountLabel'], self::ACCOUNT_SALE))->first();
		$eOperationVat = $cOperation->find(fn($e) => str_starts_with($e['accountLabel'], \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT))->first();

		if($this->assertTrue($eOperationSale->notEmpty() and $eOperationVat->notEmpty(), 'la pièce porte le produit et sa TVA') === FALSE) {
			return;
		}

		$this->assertEquals(5.5, (float)$eOperationSale['vatRate'], 'le produit prend le taux de la ligne de caisse, pas le quotient de deux montants arrondis');
		$this->assertTrue($eOperationVat['operation']->is($eOperationSale), 'la TVA est rattachée au produit');

	}

}
?>
