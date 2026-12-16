<?php
namespace preaccounting;

/**
 * Génération FEC des ventes (`FecSaleLib`).
 *
 * Une vente ne porte pas de `accountingHash` — le rapprochement au journal passe par FecCash et
 * FecPayment —, donc le seul contrôle possible sur elle est l'AUTO-COHÉRENCE des écritures régénérées :
 * équilibre débit = crédit, chaque côté égal au TTC de la vente, et les comptes 445* portant sa TVA.
 *
 * Le cas déroulait huit ventes de la copie de production (563, 586, 611…), choisies pour être réglées
 * hors caisse, plus une neuvième datée dans un exercice pour le mode « livre des recettes ». Rien ne
 * garantissait leur forme : une vente encaissée en caisse ne produit aucune ligne ici, et un
 * rechargement de la base les déplaçait toutes. Le cas pose désormais ses ventes, une par jeu
 * d'articles du décor : chacun des taux français, le 0 % compris, deux taux, trois articles d'un même
 * taux, trois taux, et un centime, qui est là pour l'arrondi.
 *
 * Le mode « livre des recettes » se pose sur l'exercice du jour plutôt qu'en mémoire : la bascule est
 * annulée avec le reste par la transaction de la méthode, là où l'ancienne forme reposait sur un
 * `finally` pour défaire ce qu'elle avait mis dans le cache du Lib.
 *
 * Lancement : dev/test package=preaccounting file=FecSale
 */
class FecSaleTest extends FecFixtureTest {

	/** La vente du cas de bascule : un seul taux, le TTC est alors lisible sans ventilation. */
	private const ITEMS_SIMPLE = [[48.70, 5.5]];

	public function testSalesAreSelfConsistent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach($this->getItemSets() as $label => $items) {

			$eSale = $this->getSaleForFec($this->createSaleWithItems($items)['id']);

			$this->assertSelfConsistent($this->generateSale($eSale), $eSale['priceIncludingVat'], $eSale['vat'] ?? 0, 'vente '.$label);

		}

	}

	public function testCashReceiptsDropsCustomerCounterpart(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eSale = $this->getSaleForFec($this->createSaleWithItems(self::ITEMS_SIMPLE)['id']);

		$priceIncludingVat = round($eSale['priceIncludingVat'], 2);

		// Référence à l'engagement : la contrepartie client, au débit, vaut le TTC.
		$this->assertEquals($priceIncludingVat, $this->totals($this->generateSale($eSale))['debit'], 'engagement : débit (client) = TTC');

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$totals = $this->totals($this->generateSale($eSale));

		$this->assertEquals(0.0, $totals['debit'], 'recettes : aucune contrepartie client au débit');
		$this->assertEquals($priceIncludingVat, $totals['credit'], 'recettes : produits + TVA = TTC');

	}

}
?>
