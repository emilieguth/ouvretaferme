<?php
namespace pass;

/**
 * « Fermer une date » et « Rouvrir » (lot S1-f) :
 *
 * - chaque livraison à faire de la date fermée passe à la première date libre de son abonné après elle, et retient
 *   la date qu'elle quitte ; la vente déjà créée la suit, une livraison faite reste ;
 * - une date fermée n'est plus proposée en première livraison, ni par « Décaler », et la suite d'un nouvel abonné la
 *   saute sans changer son nombre de livraisons ;
 * - sur une liste de dates, la livraison passe à la date suivante de la liste, même déjà prise, et une date qu'aucune
 *   date à venir de la liste ne suit ne peut pas être fermée, la dernière comme une date passée suivie de dates passées ;
 * - une date passée se ferme vers une date d'aujourd'hui ou plus tard, et une date fermée ne l'est pas deux fois ;
 * - « Rouvrir » ramène les livraisons reportées, sauf celles qu'on a décalées ou livrées depuis ;
 * - une souscription ou un « Décaler » construits avant la fermeture sont refusés sous le verrou de l'offre ;
 * - les routes ferment et rouvrent une date, rendent l'alerte d'une date qui ne peut plus être fermée, et restent
 *   fermées hors des structures du package ;
 * - depuis la liste de préparation, la date se ferme pour les offres du jour qui le peuvent, et le panneau nomme les
 *   autres.
 *
 * L'horloge est le dimanche 29 novembre 2026, et l'offre à rythme livre chaque jeudi.
 *
 * Lancement : dev/test package=pass file=CloseDate
 */
class CloseDateTest extends PassFixtureTest {

	const TODAY = '2026-11-29';

	const RHYTHM = [
		'name' => 'Panier du jeudi',
		'type' => Offer::DATES,
		'deliveries' => 6,
		'frequency' => Offer::W1,
		'weekday' => 4,
		'dates' => NULL,
		'price' => 30.0,
	];

	const LIST = [
		'name' => 'Colis des fêtes',
		'type' => Offer::DATES,
		'deliveries' => 2,
		'frequency' => NULL,
		'weekday' => NULL,
		'dates' => ['2026-12-19', '2026-12-24'],
		'price' => 20.0,
	];

	public function testRhythm(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePassFirst = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);
		$ePassSecond = $this->subscribe($eOffer, ['startAt' => '2026-12-10'], $this->getCustomerOther());

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));

		$this->assertEquals(['2026-12-10'], $this->loadOffer($eOffer)['closedDates']);

		$eDelivery = $this->getDeliveries($ePassFirst)->find(fn(Delivery $e) => $e['dateClosed'] === '2026-12-10')->first();
		$this->assertEquals('2027-01-14', $eDelivery['date'], 'le premier abonné passe au jeudi qui suit sa dernière livraison');
		$this->assertEquals('2026-12-10', $eDelivery['dateInitial'], 'la date d\'origine reste, comme « Décaler »');

		$dates = $this->getDeliveries($ePassSecond)->getColumn('date');
		sort($dates);

		$this->assertEquals(
			['2026-12-17', '2026-12-24', '2026-12-31', '2027-01-07', '2027-01-14', '2027-01-21'],
			$dates,
			'le second abonné, qui commençait le 10, passe au 21 janvier'
		);

		$this->assertEquals(6, $this->getDeliveries($ePassFirst)->count(), 'le nombre de livraisons ne change pas');

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals(['2026-12-03', '2026-12-17', '2026-12-24', '2026-12-31'], OfferLib::getStarts($eOffer), 'la date fermée n\'est plus une première livraison');
		$this->assertEquals(
			['2026-12-03', '2026-12-17', '2026-12-24', '2026-12-31', '2027-01-07', '2027-01-14'],
			OfferLib::getDates($eOffer, '2026-12-03'),
			'la suite d\'un nouvel abonné saute la date fermée, six livraisons comprises'
		);

		$eDeliveryMove = $this->getDeliveries($ePassFirst)->first();
		$this->assertFalse(in_array('2026-12-10', DeliveryLib::getMoveDates($eDeliveryMove), TRUE), '« Décaler » ne propose plus la date fermée');

		$this->assertFalse(array_key_exists('2026-12-10', OfferLib::getClosable($eOffer)), 'une date fermée ne l\'est pas deux fois');

	}

	// La première date libre remplit un trou de la suite, et saute une autre date fermée
	public function testTarget(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['date'] === '2026-12-17')->first();
		$eDelivery['date'] = '2027-01-14';
		$this->assertTrue(DeliveryLib::move($eDelivery));

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));
		$this->assertEquals('2026-12-17', $this->getDelivery($ePass, '2026-12-10')['date'], 'le trou du 17 est rempli');

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-24'));
		$this->assertEquals('2027-01-21', $this->getDelivery($ePass, '2026-12-24')['date'], 'le 24 passe après la dernière livraison');

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-03'));
		$this->assertEquals('2027-01-28', $this->getDelivery($ePass, '2026-12-03')['date'], 'les dates prises et fermées sont sautées');

	}

	// V1 et L1 : la vente créée suit sa livraison, une livraison faite reste à sa date
	public function testSaleAndDone(): void {

		$this->setClock('2026-12-03');

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePassFirst = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);
		$ePassSecond = $this->subscribe($eOffer, ['startAt' => '2026-12-03'], $this->getCustomerOther());

		$this->assertEquals(2, DeliveryLib::createSales($this->eStructure, '2026-12-03'));

		$eDeliveryDone = $this->getDelivery($ePassFirst, '2026-12-03', 'date');
		$this->assertTrue(DeliveryLib::done($eDeliveryDone));

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-03'));

		$eDeliveryDone = $this->getDeliveries($ePassFirst)->first();
		$this->assertEquals('2026-12-03', $eDeliveryDone['date'], 'la livraison faite reste');
		$this->assertEquals(Delivery::DONE, $eDeliveryDone['status']);
		$this->assertEquals(NULL, $eDeliveryDone['dateClosed']);

		$eDeliveryMoved = $this->getDelivery($ePassSecond, '2026-12-03');
		$this->assertEquals('2027-01-14', $eDeliveryMoved['date']);
		$this->assertEquals('2027-01-14', \selling\SaleLib::getById($eDeliveryMoved['sale'])['deliveredAt'], 'la vente suit sa livraison');

	}

	// Une date passée qui garde une livraison à faire : la livraison et sa vente ne partent pas avant aujourd'hui
	public function testPastDate(): void {

		$this->setClock('2026-11-12');

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-11-12']);

		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, '2026-11-12'));

		$this->setClock(self::TODAY);

		$this->assertTrue(array_key_exists('2026-11-12', OfferLib::getClosable($this->loadOffer($eOffer))), 'une date passée qui a une livraison à faire se ferme');
		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-11-12'));

		$eDelivery = $this->getDelivery($ePass, '2026-11-12');
		$this->assertTrue($eDelivery['date'] >= self::TODAY, 'la livraison ne passe pas à une date avant aujourd\'hui');
		$this->assertEquals('2026-12-24', $eDelivery['date'], 'le premier jeudi libre de l\'abonné à partir d\'aujourd\'hui');
		$this->assertEquals($eDelivery['date'], \selling\SaleLib::getById($eDelivery['sale'])['deliveredAt'], 'la vente suit sa livraison');

	}

	// Une date déjà fermée n'est pas fermée deux fois, et rien n'est écrit
	public function testClosedTwice(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));

		$dates = $this->getDeliveries($ePass)->getColumn('date');

		$fw = new \FailWatch();

		$this->assertFalse(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));
		$this->assertTrue($fw->has('Offer::closedDates.closed'), 'le refus dit que la date est déjà fermée');
		$this->assertEquals(['2026-12-10'], $this->loadOffer($eOffer)['closedDates']);
		$this->assertEquals($dates, $this->getDeliveries($ePass)->getColumn('date'), 'aucune livraison ne bouge');

	}

	// Une liste : la date suivante de la liste, même prise, et jamais la dernière
	public function testList(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::LIST);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-19']);

		$this->assertEquals(['2026-12-19' => 1], OfferLib::getClosable($eOffer), 'la dernière date de la liste ne peut pas être fermée');

		$fw = new \FailWatch();

		$this->assertFalse(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-24'), 'la liste est épuisée après le 24');
		$this->assertTrue($fw->has('Offer::closedDates.next'));
		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates'], 'rien n\'est écrit');

		$fw = new \FailWatch();

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-19'));
		$this->assertEquals(['2026-12-24', '2026-12-24'], $this->getDeliveries($ePass)->getColumn('date'), 'deux livraisons le 24');

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals(['2026-12-24'], OfferLib::getStarts($eOffer));
		$this->assertEquals(['2026-12-24'], OfferLib::getDates($eOffer, '2026-12-24'));
		$this->assertEquals(['2026-12-24', '2026-12-24'], OfferLib::getDates($eOffer, '2026-12-19'), 'deux dates comptées, la fermée passée au 24');

	}

	// Une liste dont les dates qui suivent sont passées : la date n'est pas proposée, et sa fermeture est refusée sans rien écrire
	public function testListPast(): void {

		$this->setClock('2026-11-01');

		$eOfferPast = $this->createOffer(['name' => 'Colis passés', 'deliveries' => 3, 'dates' => ['2026-11-12', '2026-11-19', '2026-11-26']] + self::LIST);
		$ePassPast = $this->subscribe($eOfferPast, ['startAt' => '2026-11-12']);

		$eOfferNext = $this->createOffer(['name' => 'Colis suivis', 'deliveries' => 3, 'dates' => ['2026-11-12', '2026-11-19', '2026-12-24']] + self::LIST);
		$this->subscribe($eOfferNext, ['startAt' => '2026-11-12'], $this->getCustomerOther());

		$this->setClock(self::TODAY);

		$this->assertEquals([], OfferLib::getClosable($this->loadOffer($eOfferPast)), 'aucune date à venir ne suit les dates de la liste');
		$this->assertEquals(['2026-11-12' => 1, '2026-11-19' => 1], OfferLib::getClosable($this->loadOffer($eOfferNext)), 'le 24 décembre suit les deux dates passées');

		$fw = new \FailWatch();

		$this->assertFalse(DeliveryLib::closeDate($this->getOffers($eOfferPast), '2026-11-12'));
		$this->assertTrue($fw->has('Offer::closedDates.next'));
		$this->assertEquals(NULL, $this->loadOffer($eOfferPast)['closedDates'], 'rien n\'est écrit');
		$this->assertEquals(['2026-11-12', '2026-11-19', '2026-11-26'], $this->getDeliveries($ePassPast)->getColumn('date'), 'aucune livraison ne bouge');

		// Le panneau de la console n'a aucune date à proposer, et ne plante pas
		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'closeDate', 'GET', [
			'structure' => (string)$this->eStructure['id'],
			'offer' => (string)$eOfferPast['id'],
		]));

		$this->assertTrue($action instanceof \ViewAction);

	}

	// O1 : les livraisons reportées reviennent, sauf celle qu'on a décalée depuis
	public function testReopen(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePassFirst = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);
		$ePassSecond = $this->subscribe($eOffer, ['startAt' => '2026-12-03'], $this->getCustomerOther());

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));

		$eDeliveryHand = $this->getDelivery($ePassSecond, '2026-12-10');
		$eDeliveryHand['date'] = '2027-01-21';
		$this->assertTrue(DeliveryLib::move($eDeliveryHand));

		$this->assertEquals([$eOffer['id'] => ['2027-01-14']], DeliveryLib::getReopenDates($this->eStructure, $this->getOffers($eOffer), '2026-12-10'));

		$this->assertTrue(DeliveryLib::reopenDate($this->loadOffer($eOffer), '2026-12-10'));

		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates']);

		$eDelivery = $this->getDeliveries($ePassFirst)->find(fn(Delivery $e) => $e['dateInitial'] === '2026-12-10')->first();
		$this->assertEquals('2026-12-10', $eDelivery['date'], 'la livraison reportée revient');
		$this->assertEquals(NULL, $eDelivery['dateClosed']);

		$eDeliveryHand = $this->getDeliveries($ePassSecond)->find(fn(Delivery $e) => $e['dateInitial'] === '2026-12-10')->first();
		$this->assertEquals('2027-01-21', $eDeliveryHand['date'], 'la livraison décalée à la main reste');

		$this->assertFalse(DeliveryLib::reopenDate($this->loadOffer($eOffer), '2026-12-10'), 'une date rouverte ne l\'est pas deux fois');

	}

	// O1 : une livraison reportée puis marquée livrée reste à sa date, et ne retient plus la date fermée
	public function testReopenDone(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'));

		$eDelivery = $this->getDelivery($ePass, '2026-12-10');
		$this->assertEquals('2027-01-14', $eDelivery['date']);
		$this->assertTrue(DeliveryLib::done($eDelivery));

		$this->assertTrue(DeliveryLib::reopenDate($this->loadOffer($eOffer), '2026-12-10'));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['dateInitial'] === '2026-12-10')->first();
		$this->assertEquals('2027-01-14', $eDelivery['date'], 'la livraison livrée reste où elle est');
		$this->assertEquals(Delivery::DONE, $eDelivery['status']);
		$this->assertEquals(NULL, $eDelivery['dateClosed'], 'elle ne retient plus la date rouverte');
		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates']);

	}

	/**
	 * Une souscription et un « Décaler » construits avant la fermeture : refusés sous le verrou de l'offre.
	 */
	public function testRaces(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-17']);

		$ePassNew = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePassNew->build(PassLib::getPropertiesCreate(), [
			'customer' => $this->getCustomerOther()['id'],
			'startAt' => '2026-12-10',
			'price' => $eOffer['price'],
		], new \PropertyList('create'));

		PassLib::buildPayment($ePassNew, []);

		$this->assertTrue($fw->ok());

		$eDeliveryMove = $this->getDeliveries($ePass)->first();
		$eDeliveryMove['date'] = '2026-12-10';

		$this->assertTrue(DeliveryLib::closeDate($this->getOffers($eOffer), '2026-12-10'), 'une date sans livraison se ferme');

		$this->assertFalse(DeliveryLib::move($eDeliveryMove), '« Décaler » vers une date fermée entre-temps est refusé');
		$this->assertEquals('2026-12-17', $this->getDeliveries($ePass)->first()['date']);

		try {
			PassLib::subscribe($ePassNew);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Pass::startAt.offered'), 'la première livraison choisie est entrée dans les dates fermées');
		$this->assertEquals(1, Pass::model()->whereOffer($eOffer)->count(), 'aucun abonné n\'est écrit');

	}

	// Sur une structure hors du package, aucune route n'écrit
	public function testRoutesRefused(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$this->subscribe($eOffer, ['startAt' => '2026-12-03']);

		$action = $this->runPage('pass/delivery', 'doCloseDate', 'POST', [
			'structure' => (string)$this->eStructure['id'],
			'offer' => (string)$eOffer['id'],
			'date' => '2026-12-10',
		]);

		$this->assertTrue($action instanceof \NotExistsAction);
		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates'], 'rien n\'est écrit');

		$action = $this->runPage('pass/delivery', 'doReopenDate', 'POST', [
			'structure' => (string)$this->eStructure['id'],
			'offer' => (string)$eOffer['id'],
			'date' => '2026-12-10',
		]);

		$this->assertTrue($action instanceof \NotExistsAction);

	}

	// « Fermer la date » puis « Rouvrir » joués par les routes, sur la structure du décor ouverte au package
	public function testRoutes(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-03']);

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'offer' => (string)$eOffer['id'],
			'date' => '2026-12-10',
		];

		// Le panneau annonce la date où passe chaque livraison à faire, celle que la fermeture écrit ensuite
		$cDelivery = DeliveryLib::getCloseReport(DeliveryLib::getByDate($this->eStructure, '2026-12-10'), $this->getOffers($eOffer), '2026-12-10');
		$this->assertEquals(['2027-01-14'], $cDelivery->getColumn('dateTarget'));
		$this->assertEquals([FALSE], $cDelivery->getColumn('taken'));

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doCloseDate', 'POST', $input));

		$this->assertTrue($action instanceof \ReloadAction, 'la date est fermée');
		$this->assertEquals(['2026-12-10'], $this->loadOffer($eOffer)['closedDates']);
		$this->assertEquals('2027-01-14', $this->getDelivery($ePass, '2026-12-10')['date']);

		// Une liste de préparation restée ouverte : son panneau rend l'alerte, comme le second envoi de doCloseDate
		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'closeDate', 'GET', [
			'structure' => (string)$this->eStructure['id'],
			'date' => '2026-12-10',
		]));

		$this->assertTrue($action instanceof \FailAction);
		$this->assertTrue($action->getFailWatch()->has('Offer::closedDates.closed'), 'le panneau dit que la date est déjà fermée');

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doCloseDate', 'POST', $input));

		$this->assertTrue($action instanceof \FailAction);
		$this->assertTrue($action->getFailWatch()->has('Offer::closedDates.closed'), 'un second envoi dit que la date est déjà fermée');

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doReopenDate', 'POST', $input));

		$this->assertTrue($action instanceof \ReloadAction, 'la date est rouverte');
		$this->assertEquals(NULL, $this->loadOffer($eOffer)['closedDates']);

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['dateInitial'] === '2026-12-10')->first();
		$this->assertEquals('2026-12-10', $eDelivery['date'], 'la livraison reportée revient');

	}

	// Une offre du jour qui ne peut pas fermer la date laisse « Fermer la date » aux autres, et garde ses livraisons
	public function testRoutesPartial(): void {

		$this->setClock(self::TODAY);

		$eOfferRhythm = $this->createOffer(self::RHYTHM);
		$ePassRhythm = $this->subscribe($eOfferRhythm, ['startAt' => '2026-12-03']);

		$eOfferList = $this->createOffer(['dates' => ['2026-12-10', '2026-12-17']] + self::LIST);
		$ePassList = $this->subscribe($eOfferList, ['startAt' => '2026-12-10'], $this->getCustomerOther());

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'date' => '2026-12-17',
		];

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', $input)));
		$this->assertTrue($data->closable, 'la liste propose « Fermer la date », l\'offre à rythme pouvant la fermer');

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'closeDate', 'GET', $input)));
		$this->assertEquals([$eOfferRhythm['id']], $data->cOffer->getIds(), 'le panneau ferme l\'offre à rythme');
		$this->assertEquals([$eOfferList['id']], $data->cOfferRefused->getIds(), 'le panneau nomme la liste, sans date après le 17');
		$this->assertEquals([$ePassRhythm['id']], array_values(array_unique($data->cDelivery->getColumnCollection('pass')->getIds())), 'l\'inventaire ne compte que ce qui ferme');

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doCloseDate', 'POST', $input));

		$this->assertTrue($action instanceof \ReloadAction, 'la date est fermée pour l\'offre qui le peut');
		$this->assertEquals(['2026-12-17'], $this->loadOffer($eOfferRhythm)['closedDates']);
		$this->assertEquals(NULL, $this->loadOffer($eOfferList)['closedDates'], 'la liste ne ferme pas la date');
		$this->assertEquals(['2026-12-10', '2026-12-17'], $this->getDeliveries($ePassList)->getColumn('date'), 'les livraisons de la liste restent');

		// Il ne reste que la liste, qui ne peut pas fermer : le second envoi rend son refus
		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doCloseDate', 'POST', $input));

		$this->assertTrue($action instanceof \FailAction);
		$this->assertTrue($action->getFailWatch()->has('Offer::closedDates.next'));

	}

	private function getOffers(Offer $eOffer): \Collection {

		$eOffer = $this->loadOffer($eOffer);

		return new \Collection([$eOffer['id'] => $eOffer]);

	}

	// La livraison d'un abonné qui était, ou qu'une fermeture a quittée, à `$date`
	private function getDelivery(Pass $ePass, string $date, string $property = 'dateClosed'): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e[$property] === $date)->first();
	}

}
?>
