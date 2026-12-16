<?php
namespace preaccounting;

/**
 * Génération FEC des caisses en mode « livre des recettes » (isCashReceipts), sur la structure de
 * référence #7, dont l'exercice du jour est basculé en recettes dans la transaction de la méthode.
 *
 * Le fichier lisait deux lignes de caisse d'une structure, la seule de la copie de production
 * tenue en recettes, et s'arrêtait net dans `init()` quand elle n'y était plus. Le régime est un
 * attribut de l'exercice, que `setAccountingMode()` écrit en base : c'est là que l'export et l'import
 * le lisent, et le rollback le restaure. Le décor est celui de FecCashTest.
 *
 * Pour chaque encaissement posé, importé au livre journal puis régénéré, on vérifie :
 *   - aucune contrepartie de trésorerie (aucune ligne classe 5) : c'est la signature du
 *     livre des recettes, on ne book que produits + TVA collectée ;
 *   - encaissement : tout au crédit, débit nul, total crédit = TTC ;
 *   - somme des lignes 445* = caisse.vat (ventilation TVA par taux) ;
 *   - non-régression : concordance compte par compte avec les journal\Operation de même hash.
 *
 * L'assujettissement à la TVA n'est pas basculé avec le régime : l'export lit la TVA sur la ligne de
 * caisse, pas sur la configuration, et `Structure::conf()` mémoïse sans purge possible.
 *
 * Lancement : dev/test package=preaccounting file=FecCashReceipts
 */
class FecCashReceiptsTest extends FecFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

	}

	public function testSellSaleVat55(): void {

		$this->checkReceiptCase($this->createCashSellSale(14.00, 5.5));

	}

	public function testSellSaleVat20(): void {

		$this->checkReceiptCase($this->createCashSellSale(36.00, 20.0));

	}

	public function testSellSaleWithoutVat(): void {

		$eCash = $this->createCashSellSale(20.00, 0.0);

		$this->assertEquals(0.0, round($eCash['vat'], 2), 'la ligne à 0 % ne porte pas de TVA');

		$this->checkReceiptCase($eCash);

	}

	/**
	 * Une vente à deux taux, encaissée d'un seul règlement : l'import en caisse pose une ligne par taux
	 * (`SuggestionLib::importCreateFromRatios()`, sur `PaymentTransactionLib::getRatios()`), et chacune
	 * s'exporte pour elle-même. Une ligne unique qui porterait les deux taux n'existe pas dans le
	 * produit, et son export ne trouverait que les articles du taux qu'elle déclare.
	 */
	public function testSellSaleMultiVat(): void {

		$eSale = $this->createSaleWithItems([[60.00, 5.5], [40.00, 20.0]]);
		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);

		$this->assertEquals(2, count($eSale['vatByRate']), 'la vente porte deux taux');

		// La ventilation lit les articles de la vente, que l'écran de caisse rattache avant elle
		$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);

		$amounts = \payment\PaymentTransactionLib::getRatios($eSale, $ePayment);
		$vatRates = array_column($amounts, 'vatRate');
		sort($vatRates);

		$this->assertEquals([5.5, 20.0], $vatRates, 'l\'encaissement se ventile en une ligne de caisse par taux');

		$cCash = [];

		foreach($amounts as $amount) {

			$cCash[] = $this->createCashSelling($eSale, $ePayment, $amount['amountIncludingVat'], $amount['vatRate'], [
				'amountExcludingVat' => $amount['amountExcludingVat'],
				'vat' => $amount['vat'],
			]);

		}

		foreach($cCash as $eCash) {
			$this->checkReceiptCase($eCash);
		}

	}

	/** L'encaissement d'une facture suit le même chemin que celui d'une vente. */
	public function testSellInvoice(): void {

		$eSale = $this->createSaleWithItems([[48.70, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);
		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);

		$this->checkReceiptCase($this->createCashSelling($eInvoice, $ePayment, 48.70, 5.5));

	}

	// -------------------------------------------------------------------------

	/** Une vente à un seul taux, soldée d'un règlement que la ligne de caisse encaisse. */
	private function createCashSellSale(float $amountIncludingVat, float $vatRate): \cash\Cash {

		$eSale = $this->createSaleWithItems([[$amountIncludingVat, $vatRate]]);
		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);

		return $this->createCashSelling($eSale, $ePayment, $amountIncludingVat, $vatRate);

	}

	private function checkReceiptCase(\cash\Cash $eCash): void {

		$this->assertTrue($this->getFinancialYear()->isCashReceipts(), 'l\'exercice du jour est en livre des recettes');
		$this->assertTrue($eCash->notEmpty(), 'la ligne de caisse est posée');

		$this->importCash();

		$eCash = $this->getCashForFec($eCash['id']);
		$id = $eCash['id'];

		$fec = $this->generateCash($eCash);
		$this->assertTrue(count($fec) > 0, 'ligne #'.$id.' génère des lignes');

		$ttc = round($eCash['amountIncludingVat'], 2);
		$totals = $this->totals($fec);

		foreach($fec as $line) {
			$label = (string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			$this->assertFalse(str_starts_with($label, '5'), 'ligne #'.$id.' : aucune ligne classe 5 attendue en recettes (vu '.$label.')');
		}

		$this->assertEquals(0.0, $totals['debit'], 'ligne #'.$id.' recettes : débit nul (pas de contrepartie caisse)');
		$this->assertEquals($ttc, $totals['credit'], 'ligne #'.$id.' recettes : produits + TVA collectée = TTC');

		$vat = round($eCash['vat'] ?? 0, 2);
		$this->assertTrue(abs($vat - $this->vatTotal($fec)) <= 0.01, 'ligne #'.$id.' TVA ≈ caisse.vat (caisse '.$vat.' vs FEC '.$this->vatTotal($fec).')');

		$this->assertMatchesJournal($eCash, $fec);

	}

}
?>
