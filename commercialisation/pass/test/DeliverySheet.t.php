<?php
namespace pass;

/**
 * La feuille de distribution et la liste des livraisons d'une date (lot S1-r) :
 *
 * - les livraisons se rangent par client, chacun gardant ses abonnements du jour, et les clients par nom de famille puis
 *   par prénom, un client pro à son nom commercial (lot S1-r2), sur la feuille comme dans la liste ;
 * - l'écran de la date range ses livraisons comme la feuille, et les panneaux « Fermer la date » et « Créer les
 *   ventes » rangent les clients ainsi dans chaque offre (lot S1-r3) ;
 * - l'adresse que signe la route `pdf` dit si le téléphone s'imprime, d'après le droit de qui la demande, et la route
 *   distante lit ce que l'adresse signée porte ;
 * - le téléphone n'est sur la feuille que si l'adresse le demande ;
 * - la liste des livraisons écrit le reste à régler d'un abonnement une fois, et se refuse au vendeur qui n'a pas le
 *   droit aux données des clients ;
 * - la feuille et la liste disent « Dernière livraison » de celle qu'aucune livraison non annulée ne suit (lot S2-9h) ;
 * - le contenu d'une livraison s'écrit à l'unité de chaque produit, sur la liste, la feuille et la fiche (lot S2-9u).
 *
 * L'horloge est le dimanche 29 novembre 2026, les deux offres livrent le jeudi 10 décembre.
 *
 * Lancement : dev/test package=pass file=DeliverySheet
 */
class DeliverySheetTest extends PassFixtureTest {

	const TODAY = '2026-11-29';
	const DATE = '2026-12-10';

	const PHONE = '06 12 48 90 31';

	public function testGroupByCustomer(): void {

		[$eOfferBasket, $eOfferEggs] = $this->createOffers();

		// Le client « Vente directe » souscrit le premier : l'ordre des noms l'emporte sur celui des livraisons
		$ePassOther = $this->subscribe($eOfferBasket, ['startAt' => self::DATE], $this->getCustomerOther());
		$ePassBasket = $this->subscribe($eOfferBasket, ['startAt' => self::DATE]);
		$ePassEggs = $this->subscribe($eOfferEggs, ['startAt' => self::DATE]);

		$ccDelivery = DeliveryLib::groupByCustomer(DeliveryLib::getByDate($this->eStructure, self::DATE));

		$this->assertEquals([$this->getCustomer()['id'], $this->getCustomerOther()['id']], $ccDelivery->getKeys(), 'Décor Catalogue avant Vente directe');
		$this->assertEquals([$ePassBasket['id'], $ePassEggs['id']], $ccDelivery[$this->getCustomer()['id']]->getColumnCollection('pass')->getIds(), 'les deux abonnements du jour sur la même ligne de client');
		$this->assertEquals([$ePassOther['id']], $ccDelivery[$this->getCustomerOther()['id']]->getColumnCollection('pass')->getIds());

	}

	public function testGroupByLastName(): void {

		[$eOfferBasket] = $this->createOffers();

		// Rangés par prénom (`getName()`), ils sortiraient Alice ZOLA, Bruno AUBERT, Maraîchers du Lac, Zoé AUBERT
		$eCustomerZola = $this->createCustomer('Alice', 'Zola');
		$eCustomerZoe = $this->createCustomer('Zoé', 'Aubert');
		$eCustomerPro = $this->createCustomer('Mathis', 'Lac');
		$eCustomerBruno = $this->createCustomer('Bruno', 'Aubert');

		foreach([$eCustomerZola, $eCustomerZoe, $eCustomerPro, $eCustomerBruno] as $eCustomer) {
			$this->subscribe($eOfferBasket, ['startAt' => self::DATE], $eCustomer);
		}

		// Une offre ne s'ouvre qu'aux particuliers (`Pass::customer.private`) : la fiche passe en pro après sa souscription,
		// par les champs du formulaire de modification, sans nom de famille ni prénom
		$eCustomerPro->merge([
			'type' => \selling\Customer::PRO,
			'destination' => NULL,
			'firstName' => NULL,
			'lastName' => NULL,
			'commercialName' => 'Maraîchers du Lac',
		]);

		\selling\CustomerLib::update($eCustomerPro, ['category', 'firstName', 'lastName', 'commercialName']);

		$ccDelivery = $this->getByCustomer();

		$this->assertEquals(
			[$eCustomerBruno['id'], $eCustomerZoe['id'], $eCustomerPro['id'], $eCustomerZola['id']],
			$ccDelivery->getKeys(),
			'par nom de famille puis par prénom, le client pro à son nom commercial'
		);

		// La liste des livraisons sort dans le même ordre, une ligne par produit : deux produits par abonnement
		$export = new DeliveryUi()->getExport($ccDelivery, self::DATE);

		$this->assertEquals(
			['Aubert Bruno', 'Aubert Zoé', 'Maraîchers du Lac', 'Zola Alice'],
			array_values(array_unique(array_map(fn(array $line) => trim($line[1].' '.$line[2]), array_slice($export, 1))))
		);

	}

	public function testDateOrder(): void {

		$passes = $this->subscribeInOrder();

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', $this->getInput())));

		// Dans l'ordre des livraisons, elles sortiraient Zola, Zoé Aubert, Bruno Aubert, Zola, Bruno Aubert
		$this->assertEquals(
			[$passes['brunoEggs'], $passes['brunoBasket'], $passes['zoeBasket'], $passes['zolaBasket'], $passes['zolaEggs']],
			$data->cDelivery->getColumnCollection('pass')->getIds(),
			'l\'ordre de la feuille, les livraisons d\'un même client à la suite'
		);

		// Ce qu'il faut préparer sort dans l'ordre de la feuille, celui des livraisons : les produits du panier de Zola,
		// livraison créée la première, avant les œufs de Bruno Aubert, premier client de la liste
		$this->assertEquals(
			array_keys(DeliveryLib::getSummary(DeliveryLib::getByDate($this->eStructure, self::DATE))),
			array_keys($data->products),
			'les produits dans l\'ordre de la feuille de distribution'
		);

	}

	public function testCloseDateOrder(): void {

		$passes = $this->subscribeInOrder();

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'closeDate', 'GET', $this->getInput())));

		// Par prénom (`getName()`), chaque offre commencerait par Alice Zola
		$this->assertEquals(
			[$passes['brunoBasket'], $passes['zoeBasket'], $passes['zolaBasket'], $passes['brunoEggs'], $passes['zolaEggs']],
			$data->cDelivery->getColumnCollection('pass')->getIds(),
			'par offre, puis dans chaque offre par nom de famille et par prénom'
		);

	}

	public function testCreateSalesOrder(): void {

		$passes = $this->subscribeInOrder();

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'createSales', 'GET', $this->getInput())));

		$this->assertEquals(
			[$passes['brunoBasket'], $passes['zoeBasket'], $passes['zolaBasket'], $passes['brunoEggs'], $passes['zolaEggs']],
			$data->cDelivery->getColumnCollection('pass')->getIds(),
			'par offre, puis dans chaque offre par nom de famille et par prénom'
		);

	}

	public function testPdfUrl(): void {

		$this->setClock(self::TODAY);

		$this->assertTrue(str_ends_with(DeliveryUi::getPdfUrl($this->eStructure, self::DATE), '&phone=1'), 'l\'administrateur imprime le téléphone');

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			// Un vendeur qui n'administre pas la structure : l'adresse dit de ne pas imprimer le téléphone, quoi qu'il demande
			$this->connectSeller();

			$this->assertTrue($this->eStructure->canWriteSelling(), 'le vendeur ouvre la feuille');
			$this->assertTrue(str_ends_with(DeliveryUi::getPdfUrl($this->eStructure, self::DATE), '&phone=0'));

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
			\structure\MemberLib::clearCache();
		}

	}

	public function testRemote(): void {

		[$eOfferBasket, $eOfferEggs] = $this->createOffers();

		$this->subscribe($eOfferBasket, ['startAt' => self::DATE]);
		$this->subscribe($eOfferEggs, ['startAt' => self::DATE] + $this->getPaid(self::TODAY));
		$this->subscribe($eOfferBasket, ['startAt' => self::DATE], $this->getCustomerOther());

		$data = $this->getRemoteData('0');

		$this->assertFalse($data->phone, 'l\'adresse signée sans téléphone');
		$this->assertEquals(2, $data->ccDelivery->count(), 'deux clients');
		$this->assertEquals(3, $data->deliveries, 'trois livraisons');
		$this->assertEquals(2, $data->unpaid, 'deux abonnements à régler, celui des œufs étant payé');

		$this->assertTrue($this->getRemoteData('1')->phone);

		// Le téléphone posé sur le client lu, sans rien écrire : la feuille ne l'imprime que si l'adresse le demande
		$data->ccDelivery->first()->first()['pass']['customer']['phone'] = self::PHONE;

		$ui = new DeliveryUi();

		$this->assertFalse(str_contains($ui->getPdf($data->eStructure, $data->date, $data->ccDelivery, $data->deliveries, $data->unpaid, $data->products, $data->cOfferClosed, FALSE), self::PHONE));
		$this->assertTrue(str_contains($ui->getPdf($data->eStructure, $data->date, $data->ccDelivery, $data->deliveries, $data->unpaid, $data->products, $data->cOfferClosed, TRUE), self::PHONE));

	}

	public function testExport(): void {

		[$eOfferBasket, $eOfferEggs] = $this->createOffers();

		$ePassBasket = $this->subscribe($eOfferBasket, ['startAt' => self::DATE]);
		$this->subscribe($eOfferEggs, ['startAt' => self::DATE] + $this->getPaid(self::TODAY));

		$export = new DeliveryUi()->getExport($this->getByCustomer(), self::DATE);

		// L'intitulé, puis une ligne par produit : deux produits par offre
		$this->assertEquals(5, count($export));

		$rest = array_column(array_slice($export, 1), 11);

		$this->assertEquals([\util\TextUi::csvNumber($ePassBasket['price']), NULL, NULL, NULL], $rest, 'le reste à régler une fois par abonnement, rien pour celui qui est payé');

	}

	/**
	 * L'abonnement 11079 de la structure 7 : six livraisons, la 3e et la 6e annulées. La 5e est la dernière à faire, la
	 * feuille et la liste disent « Dernière livraison ». Les rangs se comptent sans les annulées, comme sur la fiche et
	 * la commande du client : la 4e se lit « 3e sur 4 ».
	 */
	public function testLastAfterCanceled(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer([
			'name' => 'Panier de six jeudis',
			'price' => 60.0,
			'type' => Offer::DATES,
			'deliveries' => 6,
			'frequency' => Offer::W1,
			'weekday' => 4,
			'dates' => NULL,
		]);

		// Une livraison ne s'annule que sur un abonnement facturé, ce que le règlement à la souscription fait
		$ePass = $this->subscribe($eOffer, ['startAt' => self::DATE] + $this->getPaid(self::TODAY));
		$cDelivery = DeliveryLib::getByPass($ePass);

		if($this->assertDecorPresent($cDelivery->count() === 6, 'six livraisons à faire') === FALSE) {
			return;
		}

		$deliveries = [];

		foreach($cDelivery as $eDelivery) {
			$deliveries[] = $eDelivery;
		}

		$this->assertTrue(DeliveryLib::cancel($deliveries[2]), 'la 3e est annulée');
		$this->assertTrue(DeliveryLib::cancel($deliveries[5]), 'la 6e, la dernière, est annulée');

		$eDeliveryFifth = DeliveryLib::getByDate($this->eStructure, $deliveries[4]['date'])[$deliveries[4]['id']];

		$this->assertEquals([4, 4, TRUE], [$eDeliveryFifth['rank'], $eDeliveryFifth['ranksTotal'], $eDeliveryFifth['isLast']], 'la 5e se compte sans la 3e annulée, et aucune livraison non annulée ne la suit');

		$eDeliveryFourth = DeliveryLib::getByDate($this->eStructure, $deliveries[3]['date'])[$deliveries[3]['id']];

		$this->assertEquals([3, FALSE], [$eDeliveryFourth['rank'], $eDeliveryFourth['isLast']], 'la 5e, à faire, suit la 4e');

		// La colonne « N° de livraison » de la liste, sur la ligne de chaque produit
		$export = new DeliveryUi()->getExport($this->getByCustomer($deliveries[4]['date']), $deliveries[4]['date']);

		$this->assertEquals(['Dernière livraison', 'Dernière livraison'], array_column(array_slice($export, 1), 9));

		$export = new DeliveryUi()->getExport($this->getByCustomer($deliveries[3]['date']), $deliveries[3]['date']);

		$this->assertEquals(['3e sur 4', '3e sur 4'], array_column(array_slice($export, 1), 9), 'comme sur la commande du client, sans les deux annulées');

	}

	public function testExportRefused(): void {

		[$eOfferBasket] = $this->createOffers();

		$this->subscribe($eOfferBasket, ['startAt' => self::DATE]);

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'date' => self::DATE,
		];

		$this->assertTrue($this->runOpen(fn() => $this->runPage('pass/delivery', 'csv', 'GET', $input)) instanceof \CsvAction, 'l\'administrateur exporte');

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			$this->connectSeller();

			$this->assertTrue($this->eStructure->canWriteSelling(), 'la liste de préparation est ouverte au vendeur');
			$this->assertFalse($this->runOpen(fn() => $this->runPage('pass/delivery', 'csv', 'GET', $input)) instanceof \CsvAction, 'sans droit aux données des clients, rien ne sort');

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
			\structure\MemberLib::clearCache();
		}

	}

	/**
	 * L'utilisateur du décor connecté en vendeur de la structure, par un rôle qui vend sans administrer : il prépare
	 * les livraisons sans lire les données des clients.
	 */
	private function connectSeller(): void {

		$eRole = \structure\RoleLib::getByStructure($this->eStructure, FALSE)->find(fn(\structure\Role $e) => $e['selling'] === TRUE and $e['admin'] === FALSE)->first();

		if($eRole === NULL) {
			throw new \Exception('aucun rôle de vendeur sur la structure '.$this->eStructure['id']);
		}

		$fw = new \FailWatch();

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser(),
			'structure' => $this->eStructure,
			'role' => $eRole,
			'status' => \structure\Member::IN,
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion refusée : '.json_encode($fw->get())));

		\user\ConnectionLib::setOnline($this->getUser());
		\structure\MemberLib::clearCache();

	}

	/**
	 * Le contenu d'une livraison s'écrit à l'unité de chaque produit, sur la liste de préparation, la feuille de
	 * distribution et la fiche (lot S2-9u) : à la pièce et au kilo par leur forme courte, sans unité par le nombre seul,
	 * une quantité de 1 comprise.
	 */
	public function testContent(): void {

		$eProductPiece = $this->createProduct('Ail du décor', ['unit' => $this->getUnitPiece()]);
		$eProductKg = $this->createProduct('Poireau du décor');
		$eProductNone = $this->createProduct('Bouquet du décor', ['unit' => new \product\Unit()]);

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['name' => 'Panier des unités', 'price' => 20.0, 'type' => Offer::DATES, 'deliveries' => 4, 'frequency' => Offer::W1, 'weekday' => 4, 'dates' => NULL], [
			$eProductPiece['id'] => 1,
			$eProductKg['id'] => 2,
			$eProductNone['id'] => 3,
		]);

		$ePass = $this->subscribe($eOffer, ['startAt' => self::DATE]);

		$expected = 'Ail du décor 1 '.$this->getUnitPiece()['short'].', Poireau du décor 2 kg, Bouquet du décor 3';
		$read = fn(string $content) => str_replace(["\u{00A0}", '&nbsp;'], ' ', $content);

		$cDelivery = DeliveryLib::getByDate($this->eStructure, self::DATE);
		$this->assertEquals($expected, $read(DeliveryUi::getContent($cDelivery->find(fn(Delivery $e) => $e['pass']->is($ePass))->first()['pass']['cPassProduct'])), 'la liste de préparation et la feuille');
		$this->assertEquals($expected, $read(DeliveryUi::getContent(PassLib::getProducts($ePass))), 'la fiche');

	}

	/**
	 * Deux offres à rythme qui livrent le jeudi, dont la première date est le 10 décembre. `$numbersEggs` donne à la
	 * seconde ses propres produits, la première gardant ceux du décor.
	 */
	private function createOffers(?array $numbersEggs = NULL): array {

		$this->setClock(self::TODAY);

		$offer = [
			'type' => Offer::DATES,
			'deliveries' => 4,
			'frequency' => Offer::W1,
			'weekday' => 4,
			'dates' => NULL,
		];

		return [
			$this->createOffer(['name' => 'Panier du jeudi', 'price' => 30.0] + $offer),
			$this->createOffer(['name' => 'Œufs du jeudi', 'price' => 12.0] + $offer, $numbersEggs),
		];

	}

	/**
	 * Trois particuliers souscrits dans un ordre qui n'est ni celui des noms de famille ni celui des prénoms : Alice
	 * Zola et Bruno Aubert à deux offres, Zoé Aubert au panier seul. Les œufs portent un produit que le panier n'a pas,
	 * ce qui fait dépendre de l'ordre des livraisons celui de ce qu'il faut préparer. Rend les abonnements par
	 * client et par offre.
	 *
	 * @return array<string, int>
	 */
	private function subscribeInOrder(): array {

		$eProductEggs = $this->createProduct('Œufs du décor', ['privatePrice' => 0.4]);

		[$eOfferBasket, $eOfferEggs] = $this->createOffers([$eProductEggs['id'] => 6]);

		$eCustomerZola = $this->createCustomer('Alice', 'Zola');
		$eCustomerZoe = $this->createCustomer('Zoé', 'Aubert');
		$eCustomerBruno = $this->createCustomer('Bruno', 'Aubert');

		return [
			'zolaBasket' => $this->subscribe($eOfferBasket, ['startAt' => self::DATE], $eCustomerZola)['id'],
			'zoeBasket' => $this->subscribe($eOfferBasket, ['startAt' => self::DATE], $eCustomerZoe)['id'],
			'brunoEggs' => $this->subscribe($eOfferEggs, ['startAt' => self::DATE], $eCustomerBruno)['id'],
			'zolaEggs' => $this->subscribe($eOfferEggs, ['startAt' => self::DATE], $eCustomerZola)['id'],
			'brunoBasket' => $this->subscribe($eOfferBasket, ['startAt' => self::DATE], $eCustomerBruno)['id'],
		];

	}

	private function getInput(): array {

		return [
			'structure' => (string)$this->eStructure['id'],
			'date' => self::DATE,
		];

	}

	// Les livraisons du jour par client, avec ce que chaque abonnement doit encore, comme l'export les lit (page/delivery.p.php)
	private function getByCustomer(string $date = self::DATE): \Collection {

		$cDelivery = DeliveryLib::getByDate($this->eStructure, $date);
		PaymentLib::fillSettledByPasses($cDelivery->getColumnCollection('pass'));

		return DeliveryLib::groupByCustomer($cDelivery);

	}

	// La route distante lue sur l'adresse signée, comme Puppeteer la lit
	private function getRemoteData(string $phone): \stdClass {

		$url = \Lime::signRemote('selling', '/pass/delivery:getPdf?structure='.$this->eStructure['id'].'&date='.self::DATE.'&phone='.$phone);

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		try {
			$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'getPdf', 'GET', $get));
		} finally {
			$_SERVER['REQUEST_URI'] = $requestUri;
		}

		return $this->getViewData($action);

	}

	/** Un particulier neuf de la structure du décor, nommé par `CustomerLib::fillName()` comme à la saisie. */
	private function createCustomer(string $firstName, string $lastName): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => 'pass-delivery-sheet-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
