<?php
namespace pass;

/**
 * Ce que les routes de la vente et de la facture ne peuvent plus faire sur un abonnement.
 *
 * - une vente de livraison n'entre dans Livré et n'en sort que par `DeliveryLib` : ses propres transitions vers Livré,
 *   Annulé, Brouillon et sa suppression sont refusées, sur le web comme sur l'API, qui lisent les mêmes `accept*` ;
 * - « Livré » joué deux fois, par la fiche, la liste de préparation puis la page de la vente, ne livre qu'une fois ;
 * - la vente de souscription et sa facture restent telles quelles : ni copie, ni avoir, ni annulation, ni régénération.
 *
 * Lancement : dev/test package=pass file=Freeze
 */
class FreezeTest extends PassFixtureTest {

	public function testDeliverySaleRoutes(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$date = $this->getDeliveries($ePass)->first()['date'];
		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $date));

		$eDelivery = $this->getDeliveries($ePass)->first();
		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);

		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus']);

		// Les gardes de `sale:doUpdate*Collection` et de `PATCH sale/{id}/<action>`
		$this->assertFalse($eSale->acceptStatusDelivered());
		$this->assertFalse($eSale->acceptStatusCanceled());
		$this->assertFalse($eSale->acceptStatusDraft());
		$this->assertFalse($eSale->acceptDelete());
		$this->assertFalse($eSale->acceptUpdateCustomer());
		$this->assertFalse($eSale->acceptUpdateDeliveredAt());

		// Ni ligne ajoutée (`item:create*`, `POST sale/{id}/item`), ni ligne modifiée ou retirée
		$this->assertFalse($eSale->acceptCreateItems());

		$eItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->get();
		$eItem['sale'] = $eSale;

		$this->assertFalse($eItem->acceptWrite());

		// Préparé reste un geste de la vente, et la ramène à Confirmé
		$this->assertTrue($eSale->acceptStatusPrepared());

	}

	// L'interrupteur « Préparé » d'un article passe sur une livraison, dont le contenu et le prix restent verrouillés
	public function testDeliveryItemPrepared(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$date = $this->getDeliveries($ePass)->first()['date'];
		DeliveryLib::createSales($this->eStructure, $date);

		$eSale = \selling\SaleLib::getById($this->getDeliveries($ePass)->first()['sale']['id']);
		$eItem = \selling\Item::model()
			->select(['id', 'number', 'prepared'])
			->whereSale($eSale)
			->get();

		$this->assertFalse($eItem['prepared']);

		$action = $this->runPage('selling/item', 'doUpdatePrepared', 'POST', ['id' => $eItem['id'], 'prepared' => '1']);
		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		$this->assertTrue(\selling\ItemLib::getById($eItem['id'], ['prepared'])['prepared']);

		$action = $this->runPage('selling/item', 'doUpdate', 'POST', ['id' => $eItem['id'], 'number' => '9']);
		$this->assertTrue($action instanceof \NotExpectedAction, 'le contenu reste celui de la souscription : '.get_class($action));

		$this->assertEquals($eItem['number'], \selling\ItemLib::getById($eItem['id'], ['number'])['number']);

	}

	public function testDoneTwiceByEachEntry(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$date = $this->getDeliveries($ePass)->first()['date'];
		DeliveryLib::createSales($this->eStructure, $date);

		$eDelivery = $this->getDeliveries($ePass)->first();

		// La fiche : la livraison par son identifiant
		$eDeliveryFiche = DeliveryLib::getById($eDelivery['id'], Delivery::getSelection());
		$eDeliveryFiche['pass'] = PassLib::getById($ePass['id'], Pass::getSelection());

		// La liste de préparation : les livraisons de la date
		$eDeliveryDate = DeliveryLib::getByDate($this->eStructure, $date)->find(fn(Delivery $e) => $e->is($eDelivery))->first();

		// La page de la vente : la livraison de la vente
		$eDeliverySale = DeliveryLib::getForSale(\selling\SaleLib::getById($eDelivery['sale']['id']));

		// Les trois ont été lues avant la première écriture, comme trois onglets ouverts
		$this->assertTrue($eDeliveryFiche->acceptDone());
		$this->assertTrue($eDeliveryDate->acceptDone());
		$this->assertTrue($eDeliverySale->acceptDone());

		$this->assertTrue(DeliveryLib::done($eDeliveryFiche));
		$this->assertFalse(DeliveryLib::done($eDeliveryDate));
		$this->assertFalse(DeliveryLib::done($eDeliverySale));

		$this->assertEquals(1, Delivery::model()
			->wherePass($ePass)
			->whereStatus(Delivery::DONE)
			->count());

		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus']);

		// Une seule vente pour la livraison
		$this->assertEquals(1, \selling\Sale::model()
			->whereProfile(\selling\Sale::PASS)
			->whereCustomer($ePass['customer'])
			->count());

		// Et l'inverse : une seule remise à livrer
		$this->assertTrue(DeliveryLib::undo($eDeliveryDate));
		$this->assertFalse(DeliveryLib::undo($eDeliverySale));

	}

	public function testSubscriptionFrozen(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($eSale->isPassSubscription());
		$this->assertFalse($eSale->acceptStatusConfirmed());
		$this->assertFalse($eSale->acceptStatusCanceled());
		$this->assertFalse($eSale->acceptDelete());
		$this->assertFalse($eSale->acceptUpdateCustomer());

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection());

		$this->assertTrue($eInvoice->isPassSubscription());
		$this->assertFalse($eInvoice->acceptRegenerate());
		$this->assertFalse($eInvoice->acceptCreditNote());
		$this->assertFalse($eInvoice->acceptStatusCanceled());
		$this->assertFalse($eInvoice->acceptDelete());

		// Une génération qui a planté il y a deux heures la remet en attente, jamais au brouillon (`InvoiceLib::failGeneration()`)
		\selling\Invoice::model()->update($eInvoice, [
			'status' => \selling\Invoice::CONFIRMED,
			'generation' => \selling\Invoice::PROCESSING,
			'generationAt' => date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - 2 hours'))
		]);

		\selling\InvoiceLib::failGeneration(\selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection()));

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection());

		$this->assertEquals(\selling\Invoice::CONFIRMED, $eInvoice['status']);
		$this->assertEquals(\selling\Invoice::WAITING, $eInvoice['generation']);
		$this->assertFalse($eInvoice->acceptDelete());

		// Le produit de l'offre ne se vend que par la souscription
		$eProduct = \product\ProductLib::getById($eOffer['product']['id'], \product\Product::getSelection());

		$this->assertEquals(\product\Product::PASS, $eProduct['profile']);
		$this->assertFalse($eProduct->acceptSell());

	}

	// La facture d'acompte d'une souscription réglée en plusieurs fois est figée comme sa facture finale
	public function testDepositFrozen(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		$eInvoice = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereDepositSale($ePass['sale'])
			->get();

		$this->assertTrue($eInvoice->isPassSubscription());
		$this->assertFalse($eInvoice->acceptRegenerate());
		$this->assertFalse($eInvoice->acceptCreditNote());
		$this->assertFalse($eInvoice->acceptStatusCanceled());
		$this->assertFalse($eInvoice->acceptDelete());

	}

}
?>
