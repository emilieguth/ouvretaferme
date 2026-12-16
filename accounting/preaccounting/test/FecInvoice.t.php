<?php
namespace preaccounting;

/**
 * Génération FEC des factures (`FecInvoiceLib`).
 *
 * Comme les ventes, une facture ne porte pas de `accountingHash` : le seul contrôle possible sur elle
 * est l'AUTO-COHÉRENCE des écritures régénérées — équilibre débit = crédit, chaque côté égal au TTC de
 * la facture, et les comptes 445* portant sa TVA.
 *
 * Le cas déroulait huit factures de la copie de production (18353, 18354, 18355…), choisies pour être
 * FINAL et réglées hors caisse, plus une neuvième pour le mode « livre des recettes ». Un rechargement
 * de la base les déplaçait toutes, et rien n'obligeait la production à en garder du même profil. Le cas
 * pose désormais ses factures, une par jeu d'articles du décor : chacun des taux français, le 0 %
 * compris, deux taux, trois articles d'un même taux, trois taux, et un centime, qui est là pour
 * l'arrondi.
 *
 * Ce que le cas ne couvre toujours pas : la reprise d'acompte (`generateDepositTakeover`) et la facture
 * DEPOSIT, avec sa TVA à réguler en 4191. Le décor sait poser un acompte (`createInvoiceDeposit()`),
 * c'est la ventilation qui reste à décrire ; jusque-là, ces deux chemins sont hors de ce fichier.
 *
 * Lancement : dev/test package=preaccounting file=FecInvoice
 */
class FecInvoiceTest extends FecFixtureTest {

	/** La facture du cas de bascule : un seul taux, le TTC est alors lisible sans ventilation. */
	private const ITEMS_SIMPLE = [[48.70, 5.5]];

	public function testInvoicesAreSelfConsistent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach($this->getItemSets() as $label => $items) {

			$eInvoice = $this->createInvoiceForFec($items);

			$this->assertSelfConsistent($this->generateInvoice($eInvoice), $eInvoice['priceIncludingVat'], $eInvoice['vat'] ?? 0, 'facture '.$label);

		}

	}

	public function testCashReceiptsDropsCustomerCounterpart(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoice = $this->createInvoiceForFec(self::ITEMS_SIMPLE);

		$priceIncludingVat = round($eInvoice['priceIncludingVat'], 2);

		// Référence à l'engagement : la contrepartie client, au débit, vaut le TTC.
		$this->assertEquals($priceIncludingVat, $this->totals($this->generateInvoice($eInvoice))['debit'], 'engagement : débit (client) = TTC');

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$totals = $this->totals($this->generateInvoice($eInvoice));

		$this->assertEquals(0.0, $totals['debit'], 'recettes : aucune contrepartie client au débit');
		$this->assertEquals($priceIncludingVat, $totals['credit'], 'recettes : produits + TVA = TTC');

	}

	/** Une facture finale sur une vente réglée hors caisse, relue telle que `FecInvoiceLib` la ventile. */
	private function createInvoiceForFec(array $items): \selling\Invoice {

		return $this->getInvoiceForFec($this->createInvoice($this->createSaleWithItems($items))['id']);

	}

}
?>
