<?php
namespace pass;

/**
 * L'état d'une souscription dans les commandes de son client, « Toutes mes commandes » des particuliers, « Mes commandes »
 * des professionnels et « Mes dernières commandes » de l'espace client : celui de l'abonnement (`PassLib::fillStatusBySales()`,
 * sous `ePassStatus`), et non celui de la vente, livrée le jour où elle est prise. Une commande ordinaire garde le sien,
 * une souscription d'une structure fermée au package aussi, et un avoir n'a pas de date de livraison. La forme de
 * chaque état se juge dans Chrome.
 * L'état se lit en une requête pour toute la liste, et aucune quand la liste n'a pas de souscription.
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=OrderListStatus
 */
class OrderListStatusTest extends PassFixtureTest {

	public function testStatusOfEachPass(): void {

		[$ePassActive, $ePassCanceled, $ePassClosed] = $this->createPasses();
		$eSaleOrdinary = $this->createSale(properties: ['preparationStatus' => \selling\Sale::CONFIRMED]);

		[$data, $h] = $this->renderView('selling/order', '/commandes/particuliers', []);

		$this->assertEquals(Pass::ACTIVE, $this->inList($data->cSale, $ePassActive['sale'])['ePassStatus']['status'], 'en cours');
		$this->assertEquals(Pass::CANCELED, $this->inList($data->cSale, $ePassCanceled['sale'])['ePassStatus']['status'], 'résilié');
		$this->assertEquals(Pass::CLOSED, $this->inList($data->cSale, $ePassClosed['sale'])['ePassStatus']['status'], 'terminé');
		$this->assertTrue($this->inList($data->cSale, $eSaleOrdinary)['ePassStatus']->empty(), 'une commande ordinaire n\'a pas d\'abonnement');
		$this->assertFalse($this->inList($data->cSale, $eSaleOrdinary)->offsetExists('ePassSource'), 'ni la source de la liste du producteur');
		$this->assertTrue($h !== '', 'la vue rend la liste');

	}

	public function testClosedStructure(): void {

		$ePass = $this->subscribe($this->createOffer());

		$cSale = \selling\SaleLib::getByCustomers(new \Collection([$this->getCustomer()]));

		$this->assertTrue($this->inList($cSale, $ePass['sale'])['ePassStatus']->empty(), 'une structure fermée au package garde l\'état de la vente');

	}

	// L'avoir d'une résiliation se dit « Avoir », sans date de livraison, et garde son montant négatif dans la liste
	public function testCreditNote(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->cancel($ePass);

		$eSaleCredit = PaymentLib::getCreditNotes(\selling\SaleLib::getById($ePass['sale']['id']))->first();

		if($this->assertDecorPresent($eSaleCredit->notEmpty(), 'la résiliation a son avoir') === FALSE) {
			return;
		}

		[$data, $h] = $this->renderView('selling/order', '/commandes/particuliers', []);

		$eSaleCredit = $this->inList($data->cSale, $eSaleCredit);

		$this->assertTrue($eSaleCredit->isCreditNote(), 'témoin : la liste lit l\'avoir');
		$this->assertTrue($eSaleCredit['ePassStatus']->empty(), 'un avoir ne dit pas l\'état de l\'abonnement');
		$this->assertEquals('', \selling\OrderUi::getDeliveredAt($eSaleCredit), 'sans date de livraison');
		$this->assertTrue($h !== '', 'la vue rend la liste');

	}

	// L'accueil lit les cinq dernières commandes par la même lecture
	public function testHome(): void {

		[, $ePassCanceled] = $this->createPasses();

		$cSale = $this->runOpen(fn() => \selling\SaleLib::getByCustomers(new \Collection([$this->getCustomer()]), limit: 5));

		$this->assertEquals(Pass::CANCELED, $this->inList($cSale, $ePassCanceled['sale'])['ePassStatus']['status'], 'l\'accueil dit la résiliation');

	}

	// La page des commandes d'un client pro lit l'état de même : une souscription ne se prend plus qu'au nom d'un
	// particulier (`Pass::customer.private`), mais la dev en garde de clients pro, que la page montre
	public function testProCustomer(): void {

		$ePass = $this->subscribe($this->createOffer());
		$this->cancel($ePass);

		// L'état que le produit ne fabrique plus : le client passé pro après sa souscription, sans `build()`, qui le refuserait
		\selling\Customer::model()->update($this->getCustomer(), ['type' => \selling\Customer::PRO]);

		[$data, $h] = $this->renderView('selling/order', '/commandes/professionnels/{structure}', ['structure' => (string)$this->eStructure['id']]);

		$this->assertEquals(Pass::CANCELED, $this->inList($data->cSale, $ePass['sale'])['ePassStatus']['status'], 'la souscription d\'un client pro');
		$this->assertTrue($h !== '', 'la vue rend la liste');

	}

	public function testQueries(): void {

		$this->createPasses();
		$eSaleOrdinary = $this->createSale(properties: ['preparationStatus' => \selling\Sale::CONFIRMED]);

		$cSaleAll = $this->getSales(\selling\SaleLib::getByCustomers(new \Collection([$this->getCustomer()]))->getIds());
		$cSaleOrdinary = $this->getSales([$eSaleOrdinary['id']]);

		$this->assertEquals(1, $this->countQueries(fn() => $this->runOpen(fn() => PassLib::fillStatusBySales($cSaleAll))), 'une requête pour trois souscriptions');
		$this->assertEquals(0, $this->countQueries(fn() => $this->runOpen(fn() => PassLib::fillStatusBySales($cSaleOrdinary))), 'aucune sans souscription');

	}

	// Trois souscriptions du client du décor : en cours, résiliée, terminée
	private function createPasses(): array {

		$ePassActive = $this->subscribe($this->createOffer());
		$ePassCanceled = $this->subscribe($this->createOffer(['name' => 'Panier résilié']));
		$ePassClosed = $this->subscribe($this->createOffer(['name' => 'Panier terminé']));

		$this->cancel($ePassCanceled);

		// Un abonnement se termine à sa dernière livraison faite, des semaines après la souscription : l'état seul est posé
		Pass::model()->update(new Pass(['id' => $ePassClosed['id']]), ['status' => Pass::CLOSED]);

		return [$ePassActive, $ePassCanceled, $ePassClosed];

	}

	private function cancel(Pass $ePass): void {

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Motif du producteur',
			'cancelEnd' => 0,
		])), 'témoin : résilié');

	}

	// La vente dans la liste, que la page lit dans l'ordre des commandes et sans les indexer
	private function inList(\Collection $cSale, \selling\Sale $eSale): \selling\Sale {
		return $cSale->find(fn(\selling\Sale $e) => $e->is($eSale))->first() ?? new \selling\Sale();
	}

	// Les ventes comme la liste les lit
	private function getSales(array $ids): \Collection {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId('IN', $ids)
			->getCollection(index: 'id');

	}

	// La page du client du décor, la structure ouverte au package
	protected function renderView(string $page, string $name, array $input): array {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\user\ConnectionLib::setOnline($this->getUser());
			return parent::renderView($page, $name, $input);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
?>
