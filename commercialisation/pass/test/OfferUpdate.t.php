<?php
namespace pass;

/**
 * « Modifier l'abonnement » et « Archiver » depuis la console (lot S2-9e), par les routes que le navigateur appelle :
 *
 * - les livraisons (forme, nombre, rythme, dates) changent tant qu'aucun abonnement de l'offre n'a été souscrit,
 *   résilié compris, et un envoi forgé ne les change plus ensuite ;
 * - renommer l'offre renomme son produit d'abonnement, et les ventes et avoirs déjà émis gardent leur nom ;
 * - une offre archivée ne se renouvelle pas, se réactive tant qu'un abonné peut y démarrer, et reste dans la console
 *   avec ses abonnés en cours ; une date fermée qui ne porte plus que des livraisons à annuler n'a pas de tuile.
 *
 * L'horloge est le dimanche 29 novembre 2026.
 *
 * Lancement : dev/test package=pass file=OfferUpdate
 */
class OfferUpdateTest extends PassFixtureTest {

	const TODAY = '2026-11-29';

	public function testDeliveriesWithoutPass(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();

		$this->assertEquals(['name', 'type', 'deliveries', 'frequency', 'weekday', 'dates', 'startsStartAt', 'startsEndAt', 'startsDelay', 'price', 'paymentMode', 'shops'], $this->getPanelProperties($eOffer), 'le panneau ouvre les livraisons et le mode de règlement');

		$action = $this->postUpdate($eOffer, [
			'name' => 'Panier renommé',
			'type' => Offer::DATES,
			'deliveries' => '2',
			'frequency' => '',
			'dates' => ['2026-12-10', '2026-12-24'],
			'price' => '18.50',
		], [$this->getProduct()['id'] => '3']);

		$this->assertTrue($action instanceof \ReloadAction, get_class($action));

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals(['Panier renommé', 2, NULL, NULL, ['2026-12-10', '2026-12-24'], 18.5], [$eOffer['name'], $eOffer['deliveries'], $eOffer['frequency'], $eOffer['weekday'], $eOffer['dates'], $eOffer['price']], 'sans abonnement, les livraisons changent avec le reste');
		$this->assertEquals([$this->getProduct()['id'] => 3.0], $this->getContent($eOffer), 'le contenu est remplacé');
		$this->assertEquals('Panier renommé', \product\ProductLib::getById($eOffer['product']['id'])['name'], 'le produit d\'abonnement est renommé');

	}

	// Les dates fermées qui ne sont plus des dates de livraison partent avec l'ancienne forme
	public function testClosedDatesKept(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();

		// Écrit sans DeliveryLib::closeDate() : l'offre n'a aucun abonné à reporter
		Offer::model()->update($eOffer, ['closedDates' => ['2026-12-10', '2026-12-24']]);

		$this->assertTrue($this->postUpdate($eOffer, [
			'name' => 'Panier du décor',
			'type' => Offer::DATES,
			'deliveries' => '2',
			'frequency' => '',
			'dates' => ['2026-12-17', '2026-12-24'],
			'price' => '30',
		]) instanceof \ReloadAction);

		$this->assertEquals(['2026-12-24'], $this->loadOffer($eOffer)['closedDates'], 'la liste garde la date fermée qu\'elle livre encore');

		$this->assertTrue($this->postUpdate($eOffer, ['name' => 'Panier du décor', 'type' => Offer::COUNT, 'deliveries' => '3', 'frequency' => '', 'price' => '30']) instanceof \ReloadAction);

		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates'], 'un nombre de livraisons n\'a pas de date fermée');

	}

	// Un produit du contenu sorti du catalogue reste dans l'offre qui le contient, sans entrer dans une autre
	public function testContentProductRetired(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$this->subscribe($eOffer);
		$eOfferOther = $this->createOffer(['name' => 'Panier sans ce produit'], [$this->getProductContent()['id'] => 1]);
		$this->subscribe($eOfferOther);

		$eProductRetired = $this->getProduct();

		// Écrit sans ProductLib : seul compte que le produit ne se vend plus aux particuliers
		\product\Product::model()->update($eProductRetired, ['privatePrice' => NULL]);

		// Le panneau rendu comme la vue le rend : un prix particulier vide ne l'empêche pas de s'ouvrir
		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/offer', 'update', 'GET', ['id' => (string)$eOffer['id']])));
		$this->assertTrue(new OfferUi()->update($data->e, $data->cProduct, $data->products, $data->period) instanceof \Panel, 'le panneau s\'ouvre');

		$this->assertTrue($this->postUpdate($eOffer, ['name' => 'Panier renommé', 'price' => '30']) instanceof \ReloadAction, 'l\'offre qui le contient s\'enregistre');
		$this->assertEquals('Panier renommé', $this->loadOffer($eOffer)['name']);

		$action = $this->postUpdate($eOfferOther, ['name' => 'Panier sans ce produit', 'price' => '30'], [$eProductRetired['id'] => '1']);
		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue($action->getFailWatch()->has('OfferProduct::product.owned'), 'il n\'entre pas dans une autre offre');

	}

	// Souscrit avant que le producteur le décoche, un produit du contenu sans prix particulier est figé à zéro
	public function testSubscribeContentProductWithoutPrice(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$eProductRetired = $this->getProduct();

		// Écrit sans ProductLib : seul compte que le produit ne se vend plus aux particuliers
		\product\Product::model()->update($eProductRetired, ['privatePrice' => NULL]);

		// L'offre relue en base, comme la route de souscription la lit
		$ePass = $this->subscribe($this->loadOffer($eOffer));

		$unitPrices = [];

		foreach(PassLib::getProducts($ePass) as $ePassProduct) {
			$unitPrices[$ePassProduct['product']['id']] = $ePassProduct['unitPrice'];
		}

		$this->assertEquals([$eProductRetired['id'] => 0.0, $this->getProductContent()['id'] => 4.0], $unitPrices, 'le produit sans prix est figé à zéro');
		$this->assertEquals([0.0, 30.0], PassLib::getTotals($ePass, PassLib::getProducts($ePass)), 'il ne prend aucune part du prix');

	}

	/**
	 * La recherche du contenu du panneau se garde comme son enregistrement : la structure du décor, sans la
	 * fonctionnalité Abonnements, ne crée plus d'offre et modifie encore la sienne.
	 */
	public function testContentSearchFromPanel(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$eProduct = $this->getProductContent();

		if($this->assertDecorPresent($this->eStructure->acceptContracts() === FALSE, 'une structure du décor sans la fonctionnalité Abonnements') === FALSE) {
			return;
		}

		$input = ['structure' => (string)$this->eStructure['id'], 'id' => (string)$eOffer['id']];

		$action = $this->runOpen(fn() => $this->runPage('pass/offer', 'addProduct', 'POST', $input + ['product' => (string)$eProduct['id']]));
		$this->assertTrue($action instanceof \ViewAction, 'le panneau ajoute un produit : '.get_class($action));
		$this->assertTrue($this->getViewData($action)->eProduct->is($eProduct));

		// Par son numéro : l'index plein texte ne voit pas un produit créé dans la transaction du test
		$action = $this->runOpen(fn() => $this->runPage('pass/offer', 'queryProduct', 'POST', $input + ['query' => '#'.$eProduct['id']]));
		$this->assertTrue($action instanceof \ViewAction, 'le panneau cherche un produit : '.get_class($action));
		$this->assertEquals([$eProduct['id']], $this->getViewData($action)->cProduct->getIds());

		// Témoins : le tunnel, sans offre, se garde comme la création ; une offre archivée ne se modifie pas
		$action = $this->runOpen(fn() => $this->runPage('pass/offer', 'addProduct', 'POST', ['structure' => (string)$this->eStructure['id'], 'product' => (string)$eProduct['id']]));
		$this->assertFalse($action instanceof \ViewAction, 'le tunnel reste fermé : '.get_class($action));

		$this->assertTrue($this->postStatus($eOffer, Offer::ARCHIVED) instanceof \ReloadAction);
		$action = $this->runOpen(fn() => $this->runPage('pass/offer', 'addProduct', 'POST', $input + ['product' => (string)$eProduct['id']]));
		$this->assertFalse($action instanceof \ViewAction, 'une offre archivée reste fermée : '.get_class($action));

	}

	public function testDeliveriesFrozenWithPass(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$this->subscribe($eOffer);

		$this->assertDeliveriesFrozen($eOffer, 'un abonné en cours');

	}

	// Le mode de règlement se fige au premier abonné, comme les livraisons : un envoi forgé ne le change pas
	public function testPaymentModeFrozenWithPass(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();

		// Sans abonné, le panneau poste aussi les livraisons de l'offre
		$input = ['name' => 'Panier du décor', 'type' => Offer::DATES, 'deliveries' => '6', 'frequency' => Offer::W1, 'weekday' => '2', 'price' => '30'];

		$this->assertTrue($this->postUpdate($eOffer, $input + ['paymentMode' => Offer::WALLET]) instanceof \ReloadAction);
		$this->assertEquals(Offer::WALLET, $this->loadOffer($eOffer)['paymentMode'], 'sans abonné, le mode change');

		$this->assertTrue($this->postUpdate($eOffer, $input + ['paymentMode' => Offer::SUBSCRIPTION]) instanceof \ReloadAction);

		$this->subscribe($this->loadOffer($eOffer));

		$this->assertFalse(in_array('paymentMode', $this->getPanelProperties($eOffer), TRUE), 'le panneau ferme le mode');

		$this->assertTrue($this->postUpdate($eOffer, ['name' => 'Panier renommé', 'price' => '30', 'paymentMode' => Offer::WALLET]) instanceof \ReloadAction);

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals(Offer::SUBSCRIPTION, $eOffer['paymentMode'], 'le mode reste celui de la souscription');
		$this->assertEquals('Panier renommé', $eOffer['name'], 'témoin : le reste s\'enregistre');

	}

	public function testDeliveriesFrozenWithCanceledPassOnly(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		// Écrit sans PassLib::cancel() : seul compte qu'un abonnement résilié reste un abonnement souscrit
		Pass::model()->update($ePass, ['status' => Pass::CANCELED, 'canceledAt' => \Clock::datetime()]);

		$this->assertDeliveriesFrozen($eOffer, 'un abonnement résilié seul');

	}

	// La souscription et l'avoir copient le nom du produit sur leurs lignes : renommer l'offre ne les touche pas
	public function testNameFrozenOnIssuedSales(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::cancel($this->getDelivery($ePass, 3)));
		$eSaleCredit = \selling\SaleLib::getById($this->getDelivery($ePass, 3)['creditNote']['id']);

		$this->assertTrue($this->postUpdate($eOffer, ['name' => 'Carnet renommé', 'price' => '30']) instanceof \ReloadAction);

		$this->assertEquals('Carnet renommé', \product\ProductLib::getById($eOffer['product']['id'])['name'], 'le produit est renommé');
		$this->assertEquals(['Panier du décor'], array_values(array_unique($this->getItems($ePass['sale'])->getColumn('name'))), 'la souscription garde son nom');
		$this->assertEquals(['Panier du décor'], array_values(array_unique($this->getItems($eSaleCredit)->getColumn('name'))), 'l\'avoir émis garde son nom');
		$this->assertTrue(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']->notEmpty(), 'la souscription est facturée');

		// Témoin : un avoir émis après le renommage prend le nom nouveau
		$this->assertTrue(DeliveryLib::cancel($this->getDelivery($ePass, 4)));
		$eSaleCreditAfter = \selling\SaleLib::getById($this->getDelivery($ePass, 4)['creditNote']['id']);
		$this->assertEquals(['Carnet renommé'], array_values(array_unique($this->getItems($eSaleCreditAfter)->getColumn('name'))));

	}

	public function testArchiveAndReactivate(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$this->subscribe($eOffer);

		$action = $this->postStatus($eOffer, Offer::ARCHIVED);
		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals(Offer::ARCHIVED, $this->loadOffer($eOffer)['status']);

		$this->assertTrue($this->postUpdate($eOffer, ['name' => 'Archivée modifiée', 'price' => '30']) instanceof \ReloadAction === FALSE, '« Modifier » est fermé sur une offre archivée');
		$this->assertEquals('Panier du décor', $this->loadOffer($eOffer)['name']);

		$this->assertTrue($this->postStatus($eOffer, Offer::ACTIVE) instanceof \ReloadAction, 'réactivée');
		$this->assertEquals(Offer::ACTIVE, $this->loadOffer($eOffer)['status']);

	}

	public function testReactivateRefused(): void {

		$this->setClock(self::TODAY);

		$eOfferList = $this->createOffer(['deliveries' => 2, 'frequency' => '', 'weekday' => NULL, 'dates' => ['2026-12-01', '2026-12-08']]);
		$eOfferRhythm = $this->createOffer(['startsEndAt' => '2026-12-08']);
		$eOfferCount = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3]);

		foreach([$eOfferList, $eOfferRhythm, $eOfferCount] as $eOffer) {
			$this->assertTrue($this->postStatus($eOffer, Offer::ARCHIVED) instanceof \ReloadAction);
		}

		$this->setClock('2026-12-09');

		foreach(['liste aux dates passées' => $eOfferList, 'rythme à la période close' => $eOfferRhythm] as $label => $eOffer) {

			$this->assertFalse($this->loadOffer($eOffer)->acceptReactivate(), $label);

			$action = $this->postStatus($eOffer, Offer::ACTIVE);

			$this->assertTrue($action instanceof \FailAction, $label.' : '.get_class($action));
			$this->assertTrue($action->getFailWatch()->has('Offer::status.reactivate'), $label);
			$this->assertEquals(Offer::ARCHIVED, $this->loadOffer($eOffer)['status'], $label.' : rien n\'est écrit');

		}

		$this->assertTrue($this->postStatus($eOfferCount, Offer::ACTIVE) instanceof \ReloadAction, 'témoin : un nombre de livraisons se réactive toujours');

	}

	// Une offre archivée ne se renouvelle pas, par l'archivage de la route
	public function testArchivedNotRenewed(): void {

		$this->setClock(self::TODAY);

		// La fonctionnalité Abonnements, que `acceptSubscribe()` exige, écrite sans build() comme dans RenewTest::setUp() :
		// l'interrupteur refuse une structure hors de `PassSetting::STRUCTURES`, refus qui n'est pas le sujet
		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 1]);
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL]);

		$this->assertTrue(DeliveryLib::done($this->getDelivery($ePass, 1)), 'le carnet est livré');
		$this->assertTrue($this->getRenewable($ePass)->acceptRenew(), 'témoin : le carnet terminé se renouvelle');

		$this->assertTrue($this->postStatus($eOffer, Offer::ARCHIVED) instanceof \ReloadAction);
		$this->assertFalse($this->getRenewable($ePass)->acceptRenew(), 'archivée, l\'offre ne se renouvelle pas');

	}

	/**
	 * La console garde sous les actives une offre archivée qui a des abonnés en cours, range les autres dans le pli, et
	 * une date fermée de l'archivée qui ne porte plus que la livraison restée dessus, rien à faire, n'a pas de tuile
	 * (C1 de S2-9a). Une autre livraison à faire ce jour-là lui rendrait sa tuile, qui compterait les deux lignes
	 * (`DeliveryDate::testNextDateWithClosedOffer()`).
	 */
	public function testConsoleArchived(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);
		$eOfferEmpty = $this->createOffer(['name' => 'Panier sans abonné']);

		$date = $this->getDelivery($ePass, 2)['date'];

		// Écrit sans DeliveryLib::closeDate(), qui reporterait la livraison : la date fermée garde la sienne, comme
		// celle d'un abonnement résilié qui y reste
		Offer::model()->update($eOffer, ['closedDates' => [$date]]);

		$this->assertEquals(['open' => 1, 'done' => 0, 'closed' => 0], DeliveryLib::getNextDates($this->eStructure, new \Collection(), 100)[$date] ?? [], 'témoin : la livraison reste sur la date fermée, à faire sans l\'offre');

		$this->assertTrue($this->postStatus($eOffer, Offer::ARCHIVED) instanceof \ReloadAction);
		$this->assertTrue($this->postStatus($eOfferEmpty, Offer::ARCHIVED) instanceof \ReloadAction);

		$data = $this->getConsoleData();

		$this->assertTrue($data->cOffer->offsetExists($eOffer['id']), 'l\'archivée qui a un abonné en cours reste dans la console');
		$this->assertTrue($data->ccPass[$eOffer['id']]->offsetExists($ePass['id']), 'avec son abonné');
		$this->assertFalse($data->cOffer->offsetExists($eOfferEmpty['id']));
		$this->assertTrue($data->cOfferArchived->offsetExists($eOfferEmpty['id']), 'l\'archivée sans abonné va dans le pli');
		$this->assertFalse($data->cOfferArchived->offsetExists($eOffer['id']));

		$this->assertEquals(['open' => 0, 'done' => 0, 'closed' => 1], $data->nextDates[$date] ?? [], 'la date fermée d\'une offre archivée garde sa tuile, pour la livraison à annuler');
		$this->assertEquals(['open' => 1, 'done' => 0, 'closed' => 0], $data->nextDates[$this->getDelivery($ePass, 3)['date']] ?? [], 'témoin : elle compte les autres livraisons de l\'archivée');

	}

	// Un abonnement souscrit fige les livraisons : un envoi forgé change le nom, le prix et le contenu, rien d'autre
	private function assertDeliveriesFrozen(Offer $eOffer, string $label): void {

		$this->assertEquals(['name', 'startsStartAt', 'startsEndAt', 'startsDelay', 'price', 'shops'], $this->getPanelProperties($eOffer), $label.' : le panneau ferme les livraisons');

		$action = $this->postUpdate($eOffer, [
			'name' => 'Panier renommé',
			'type' => Offer::COUNT,
			'deliveries' => '12',
			'frequency' => Offer::W2,
			'weekday' => '5',
			'price' => '45',
		], [$this->getProduct()['id'] => '2']);

		$this->assertTrue($action instanceof \ReloadAction, $label.' : '.get_class($action));

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals([Offer::DATES, 6, Offer::W1, 2], [$eOffer['type'], $eOffer['deliveries'], $eOffer['frequency'], $eOffer['weekday']], $label.' : les livraisons ne changent pas');
		$this->assertEquals(['Panier renommé', 45.0], [$eOffer['name'], $eOffer['price']], $label.' : le nom et le prix changent');
		$this->assertEquals([$this->getProduct()['id'] => 2.0], $this->getContent($eOffer), $label.' : le contenu change');

	}

	/**
	 * `offer:doUpdate` comme le panneau le poste : le nom, le démarrage vide, le prix, le mode de règlement à la
	 * souscription que les tuiles cochent par défaut, et le contenu, celui de l'offre quand `$numbers` est vide.
	 */
	private function postUpdate(Offer $eOffer, array $input, array $numbers = []): \Action {

		if($numbers === []) {
			foreach($this->loadOffer($eOffer)['cOfferProduct'] as $eOfferProduct) {
				$numbers[$eOfferProduct['product']['id']] = (string)$eOfferProduct['number'];
			}
		}

		return $this->runOpen(fn() => $this->runPage('pass/offer', 'doUpdate', 'POST', [
			'id' => (string)$eOffer['id'],
			'startsStartAt' => '',
			'startsEndAt' => '',
			'startsDelay' => '',
			'products' => array_map(strval(...), array_keys($numbers)),
			'number' => $numbers,
		] + $input + [
			'paymentMode' => Offer::SUBSCRIPTION,
		]));

	}

	// Les propriétés que le panneau « Modifier l'abonnement » rend, telles que le cadriciel les a construites
	private function getPanelProperties(Offer $eOffer): array {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/offer', 'update', 'GET', ['id' => (string)$eOffer['id']])))->properties;
	}

	private function postStatus(Offer $eOffer, string $status): \Action {

		return $this->runOpen(fn() => $this->runPage('pass/offer', 'doUpdateStatus', 'POST', [
			'id' => (string)$eOffer['id'],
			'status' => $status,
		]));

	}

	private function getContent(Offer $eOffer): array {

		$content = [];

		foreach($eOffer['cOfferProduct'] as $eOfferProduct) {
			$content[$eOfferProduct['product']['id']] = $eOfferProduct['number'];
		}

		return $content;

	}

	private function getDelivery(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	// L'abonnement tel que sa fiche le lit pour « Renouveler » (`PassLib::fillRenew()`)
	private function getRenewable(Pass $ePass): Pass {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillRenew($ePass);

		return $ePass;

	}

	private function getConsoleData(): \stdClass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/index', '/ferme/{id}/abonnements', 'GET', ['id' => (string)$this->eStructure['id']])));
	}

}
?>
