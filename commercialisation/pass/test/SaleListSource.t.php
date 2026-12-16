<?php
namespace pass;

/**
 * L'abonnement des ventes de la liste des ventes (`PassLib::fillBySales()`), sous `ePassSource` : celui qu'une
 * livraison livre et celui qu'une souscription souscrit, avec son offre et ce que la souscription a réglé
 * (`PaymentLib::fillSettledByPasses()`). Les abonnements livrés et souscrits se lisent en une fois : le nombre de
 * requêtes ne grandit ni avec les livraisons de la liste, ni avec la souscription qui y figure à côté d'elles.
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=SaleListSource
 */
class SaleListSourceTest extends PassFixtureTest {

	public function testSourceOfDeliveriesAndSubscription(): void {

		[$ePass, $sales] = $this->createDeliverySales();

		$cSale = $this->getSales([$ePass['sale']['id'], ...$sales]);

		PassLib::fillBySales($cSale);

		// La référence : l'abonnement relu seul, réglé seul
		$ePassExpected = PassLib::getById($ePass['id']);
		PaymentLib::fillSettledByPasses(new \Collection([$ePassExpected['id'] => $ePassExpected]));

		foreach($cSale as $eSale) {

			$ePassSource = $eSale['ePassSource'];
			$label = $eSale->isPassSubscription() ? 'la souscription' : 'la livraison #'.$eSale['id'];

			$this->assertTrue($ePassSource->is($ePass), $label.' porte son abonnement');
			$this->assertEquals('Panier du décor', $ePassSource['offer']['name'], $label.' nomme son offre');
			$this->assertEquals(Offer::SUBSCRIPTION, $ePassSource['offer']['paymentMode'], $label.' lit le mode de règlement');
			$this->assertEquals($ePassExpected['paid'], $ePassSource['paid'], $label.' : réglé');
			$this->assertEquals($ePassExpected['due'], $ePassSource['due'], $label.' : dû');
			$this->assertEquals($ePassExpected['overpaid'], $ePassSource['overpaid'], $label.' : trop-perçu');

		}

		$eSaleSubscription = $cSale[$ePass['sale']['id']];
		$this->assertEquals(Offer::SUBSCRIPTION, $eSaleSubscription['pass']['offer']['paymentMode'], 'la souscription porte le mode de règlement de son offre');

	}

	public function testQueriesDoNotGrowWithTheList(): void {

		[$ePass, $sales] = $this->createDeliverySales();

		$cSaleOne = $this->getSales([$sales[0]]);
		$cSaleAll = $this->getSales([$ePass['sale']['id'], ...$sales]);
		$cSaleOrdinary = $this->getSales([$this->createSale()['id']]);

		$one = $this->countQueries(fn() => PassLib::fillBySales($cSaleOne));
		$all = $this->countQueries(fn() => PassLib::fillBySales($cSaleAll));

		$this->assertEquals($one, $all, 'deux livraisons et la souscription lisent autant qu\'une livraison seule');

		$none = $this->countQueries(fn() => PassLib::fillBySales($cSaleOrdinary));

		$this->assertEquals(0, $none, 'aucune requête sans vente d\'abonnement');

	}

	// Une souscription et ses ventes des deux premières livraisons
	private function createDeliverySales(): array {

		$ePass = $this->subscribe($this->createOffer());

		$dates = [];

		foreach($this->getDeliveries($ePass) as $eDelivery) {
			$dates[] = $eDelivery['date'];
		}

		DeliveryLib::createSales($this->eStructure, $dates[0]);
		DeliveryLib::createSales($this->eStructure, $dates[1]);

		$sales = [];

		foreach($this->getDeliveries($ePass) as $eDelivery) {
			if($eDelivery['sale']->notEmpty()) {
				$sales[] = $eDelivery['sale']['id'];
			}
		}

		if($this->assertDecorPresent(count($sales) === 2, 'deux livraisons avec leur vente') === FALSE) {
			return [$ePass, []];
		}

		return [$ePass, $sales];

	}

	// Les ventes comme la liste les lit
	private function getSales(array $ids): \Collection {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId('IN', $ids)
			->getCollection(index: 'id');

	}

}
?>
