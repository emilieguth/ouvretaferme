<?php
namespace pass;

/**
 * Les ventes d'une livraison d'abonnement (`Sale::PASS`) rejoignent les lectures des ventes livrées : l'historique
 * du client (`SaleLib::getByCustomers()` et ses décomptes) et la page du jour qu'ouvre le chiffre des prochaines
 * livraisons (`SaleLib::getByDeliveredDay()`), qui laisse la souscription dehors comme ce chiffre. Le client y lit
 * une livraison sans son montant (`OrderUi::getTotal()`), et sa souscription sans date de livraison
 * (`OrderUi::getDeliveredAt()`).
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=SaleReading
 */
class SaleReadingTest extends PassFixtureTest {

	public function testCustomerHistory(): void {

		[$ePass, $eSaleDelivery] = $this->createDeliverySale();

		$sales = \selling\SaleLib::getByCustomers(new \Collection([$ePass['customer']['id'] => $ePass['customer']]))->getIds();

		$this->assertTrue(in_array($eSaleDelivery['id'], $sales), 'la livraison est dans l\'historique du client');
		$this->assertTrue(in_array($ePass['sale']['id'], $sales), 'la souscription aussi, elle est facturée au client');

		// Chaque vente de l'historique mène à sa page `/commande/{id}`, qui s'ouvre au client connecté
		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline($this->getUser());

			$this->assertTrue(\selling\SaleLib::getById($eSaleDelivery['id'])->canCustomer(), 'le client ouvre la page de sa livraison');
			$this->assertTrue(\selling\SaleLib::getById($eSaleDelivery['id'])->canAccess());

			\user\ConnectionLib::setOnline(new \user\User());

			$this->assertFalse(\selling\SaleLib::getById($eSaleDelivery['id'])->canCustomer(), 'personne d\'autre');

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	// Le client lit sa livraison sans montant à régler : la souscription l'a réglée, et son historique les additionne
	public function testCustomerTotal(): void {

		[$ePass, $eSaleDelivery] = $this->createDeliverySale();

		$this->assertEquals("Compris dans l'abonnement", \selling\OrderUi::getTotal($eSaleDelivery));

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals(\selling\SaleUi::getTotal($eSaleSubscription, displayIncludingTaxes: FALSE), \selling\OrderUi::getTotal($eSaleSubscription), 'la souscription garde son montant');
		$this->assertTrue(str_contains(\selling\OrderUi::getTotal($eSaleSubscription), '€'));

	}

	// La souscription naît livrée le jour où elle est prise, ce jour n'est pas une livraison pour le client
	public function testCustomerDeliveredAt(): void {

		[$ePass] = $this->createDeliverySale();

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals('', \selling\OrderUi::getDeliveredAt($eSaleSubscription));

		$eSaleOrdinary = new \selling\Sale([
			'pass' => new Pass(),
			'duplicateOf' => new \selling\Sale(),
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => $eSaleSubscription['deliveredAt'],
			'priceExcludingVat' => 10.0,
		]);

		$this->assertEquals(\util\DateUi::numeric($eSaleSubscription['deliveredAt']), \selling\OrderUi::getDeliveredAt($eSaleOrdinary), 'une vente ordinaire garde sa date');

		$eSaleOrdinary['preparationStatus'] = \selling\Sale::CONFIRMED;
		$eSaleOrdinary['deliveredAt'] = NULL;

		$this->assertEquals(s("Non planifiée"), \selling\OrderUi::getDeliveredAt($eSaleOrdinary));

	}

	public function testDeliveredDay(): void {

		[$ePass, $eSaleDelivery] = $this->createDeliverySale();

		$cSale = \selling\SaleLib::getByDeliveredDay($this->eStructure, $eSaleDelivery['deliveredAt']);

		$this->assertTrue($cSale->offsetExists($eSaleDelivery['id']), 'la livraison est dans les ventes du jour');

		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);
		$cSale = \selling\SaleLib::getByDeliveredDay($this->eStructure, $eSaleSubscription['deliveredAt']);

		$this->assertFalse($cSale->offsetExists($eSaleSubscription['id']), 'la souscription n\'est jamais une vente du jour');

	}

	// Une souscription, puis la vente de sa première livraison, comme « Créer les ventes » de la liste de préparation
	private function createDeliverySale(): array {

		$ePass = $this->subscribe($this->createOffer());

		$date = $this->getDeliveries($ePass)->first()['date'];

		DeliveryLib::createSales($this->eStructure, $date);

		$eDelivery = $this->getDeliveries($ePass)->first();

		return [$ePass, \selling\SaleLib::getById($eDelivery['sale']['id'])];

	}

}
?>
