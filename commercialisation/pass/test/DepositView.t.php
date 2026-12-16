<?php
namespace pass;

/**
 * La fiche d'une facture d'acompte d'abonnement et celle de son avoir montrent ce qu'elles facturent, un montant par
 * taux de TVA, et non les articles de la vente d'abonnement (`InvoiceUi::getDepositItems()`) : l'avoir de 15 € montrait
 * sous lui l'offre à 30 €. Le test ne rend pas l'écran, jugé dans Chrome ; il garde ce que ce tableau lit dans la donnée
 * que la route `/facture/{id}` prépare pour la vue : le profil d'acompte, `vatByRate` qui fait le montant de la
 * facture et non celui de la vente, et pour l'avoir l'acompte qu'il annule dans `cInvoiceCorrected`.
 *
 * L'offre : 30 € pour six livraisons à la demande, en deux échéances de 15 €.
 *
 * Lancement : dev/test package=pass file=DepositView
 */
class DepositViewTest extends PassFixtureTest {

	public function testCreditNoteShowsTheDeposit(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePass = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePass);
		PassLib::fillDepositsToCancel($ePass);

		if($this->assertDecorPresent($ePass['cInvoiceDepositCancel']->count() === 1, 'l\'acompte de la 1re échéance, proposé à l\'annulation') === FALSE) {
			return;
		}

		$eInvoiceDeposit = $ePass['cInvoiceDepositCancel']->first();

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceDeposit['depositPayment'], NULL), 'annulé');

		$eInvoiceCredit = \selling\Invoice::model()
			->select('id')
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		if($this->assertDecorPresent($eInvoiceCredit->notEmpty(), 'l\'avoir de l\'acompte') === FALSE) {
			return;
		}

		$this->assertEquals(30.0, $eSale['priceIncludingVat'], 'la vente d\'abonnement, 30 €');

		$eInvoiceCredit = $this->getInvoiceShown($eInvoiceCredit);

		$this->assertTrue($eInvoiceCredit->isDeposit(), 'l\'avoir est une facture d\'acompte');
		$this->assertEquals(-15.0, array_sum(array_column($eInvoiceCredit['vatByRate'], 'amount')), 'l\'avoir montre l\'acompte annulé, pas la vente');
		$this->assertEquals([$eInvoiceDeposit['id']], $eInvoiceCredit['cInvoiceCorrected']->getIds(), 'et nomme l\'acompte qu\'il annule');

		$eInvoiceDeposit = $this->getInvoiceShown($eInvoiceDeposit);

		$this->assertTrue($eInvoiceDeposit->isDeposit());
		$this->assertEquals(15.0, array_sum(array_column($eInvoiceDeposit['vatByRate'], 'amount')), 'l\'acompte montre son montant, pas la vente');

	}

	// La facture telle que la route `/facture/{id}` la prépare pour la vue
	private function getInvoiceShown(\selling\Invoice $eInvoice): \selling\Invoice {

		$action = $this->runPage('selling/invoice', '/facture/{id}', 'GET', ['id' => (string)$eInvoice['id']]);

		return $this->getViewData($action)->e;

	}

}
?>
