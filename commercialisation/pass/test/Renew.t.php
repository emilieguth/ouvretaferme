<?php
namespace pass;

/**
 * Le renouvellement d'un abonnement (lot S2-3, arbitrage N1) : quand il ne reste que la dernière livraison, la fiche
 * propose « Renouveler l'abonnement », qui ouvre « Ajouter un abonné » au client posé, sur la même offre, à partir de
 * la première date d'après la dernière livraison. L'abonnement à qui il ne reste qu'une livraison ne court plus
 * (`Pass::isRunning()`) : l'ajout l'accepte sans y voir un doublon, et le panneau du groupe propose son client.
 *
 * L'horloge est le dimanche 29 novembre 2026, et l'offre livre deux fois, chaque jeudi : le 3 et le 10 décembre.
 *
 * Lancement : dev/test package=pass file=Renew
 */
class RenewTest extends PassFixtureTest {

	const TODAY = '2026-11-29';

	const OFFER = [
		'name' => 'Panier du jeudi',
		'type' => Offer::DATES,
		'deliveries' => 2,
		'frequency' => Offer::W1,
		'weekday' => 4,
		'dates' => NULL,
		'price' => 20.0,
	];

	public function testRunning(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$this->assertEquals(1, PassLib::countRunningByCustomer($eOffer, $this->getCustomer()), 'deux livraisons à faire, l\'abonnement court');
		$this->assertEquals([$this->getCustomer()['id']], PassLib::getRunningCustomers($eOffer)->getIds(), 'le panneau du groupe écarte le client');

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		$this->assertEquals(0, PassLib::countRunningByCustomer($eOffer, $this->getCustomer()), 'une livraison faite et une à faire, il ne court plus');
		$this->assertEquals([], PassLib::getRunningCustomers($eOffer)->getIds(), 'le panneau du groupe propose le client');

		// Une offre d'une seule livraison : rien de fait, l'abonnement court encore
		$eOfferOne = $this->createOffer(['name' => 'Colis unique', 'deliveries' => 1] + self::OFFER);
		$ePassOne = $this->subscribe($eOfferOne);

		$this->assertEquals(1, PassLib::countRunningByCustomer($eOfferOne, $this->getCustomer()), 'une seule livraison, pas encore faite : l\'abonnement court');
		$this->assertFalse($this->getRenewable($ePassOne)->acceptRenew(), 'pas de renouvellement avant la livraison');

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePassOne)->first()));
		$this->assertTrue($this->getRenewable($ePassOne)->acceptRenew(), 'la livraison faite, le carnet suivant se prend');

	}

	public function testAcceptRenew(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$this->assertFalse($this->getRenewable($ePass)->acceptRenew(), 'deux livraisons à faire, pas de renouvellement');

		$cDelivery = $this->getDeliveries($ePass);
		$this->assertTrue(DeliveryLib::done($cDelivery->first()));

		$ePassRenewable = $this->getRenewable($ePass);

		$this->assertTrue($ePassRenewable->acceptRenew(), 'il reste la dernière livraison');
		$this->assertEquals('2026-12-10', $ePassRenewable['lastDate']);
		$this->assertEquals(['2026-12-17', '2026-12-24', '2026-12-31', '2027-01-07'], $ePassRenewable['renewStarts'], 'les jeudis d\'après la dernière livraison');

		$this->assertTrue(DeliveryLib::done($cDelivery->last()));
		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'], ['status'])['status'], 'prémisse : tout livré, l\'abonnement est terminé');
		$this->assertTrue($this->getRenewable($ePass)->acceptRenew(), 'un abonnement terminé se renouvelle');

		// Écrit sans build() : seul compte le statut que l'archivage laisse
		Offer::model()->update($eOffer, ['status' => Offer::ARCHIVED]);
		$this->assertFalse($this->getRenewable($ePass)->acceptRenew(), 'une offre archivée ne se renouvelle pas');
		Offer::model()->update($eOffer, ['status' => Offer::ACTIVE]);

		// Écrit sans build() : la résiliation n'est pas le sujet du test, seul compte le statut qu'elle laisse
		Pass::model()->update($ePass, ['status' => Pass::CANCELED]);
		$this->assertFalse($this->getRenewable($ePass)->acceptRenew(), 'un abonnement résilié ne se renouvelle pas');

	}

	// Une liste de dates épuisée n'a plus de première livraison à proposer
	public function testListExhausted(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer([
			'frequency' => '',
			'weekday' => NULL,
			'dates' => ['2026-12-03', '2026-12-10'],
		] + self::OFFER);

		$ePass = $this->subscribe($eOffer);
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		$ePassRenewable = $this->getRenewable($ePass);

		$this->assertEquals([], $ePassRenewable['renewStarts']);
		$this->assertFalse($ePassRenewable->acceptRenew(), 'aucune date après la dernière livraison, pas de bouton');

	}

	public function testPanel(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$action = $this->openPanel($eOffer, $ePass);
		$this->assertFalse($action instanceof \ViewAction, 'deux livraisons à faire, le panneau ne s\'ouvre pas ('.get_class($action).')');

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		$data = $this->getViewData($this->openPanel($eOffer, $ePass));

		$this->assertEquals($ePass['id'], $data->ePassFrom['id']);
		$this->assertEquals(['2026-12-17', '2026-12-24', '2026-12-31', '2027-01-07'], $data->starts, 'les premières livraisons d\'après la dernière');
		$this->assertEquals('2026-12-17', $data->start);

		$html = (string)new PassUi()->create($data->eOffer, $data->ePassFrom, $data->starts, $data->datesByStart, $data->priceByStart, $data->start, $data->paymentsMax, $data->cPayment, $data->cMethod, new \Collection(), $data->walletShare)->body;

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="from")(?=[^>]*value="'.$ePass['id'].'")[^>]*>/', $html), 'le panneau poste l\'abonnement renouvelé, que la route juge');

	}

	public function testRenew(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		// Une date d'avant la dernière livraison
		$this->assertFailed($this->renew($eOffer, $ePass, ['startAt' => '2026-12-10']), 'startAt.offered', 'la première livraison suit la dernière du carnet en cours');

		// Un autre client que celui de l'abonnement
		$eCustomerOther = $this->getCustomerOther();
		$this->assertFailed($this->renew($eOffer, $ePass, ['customer' => $eCustomerOther['id']]), 'customer.renewed', 'le renouvellement garde son client');

		// L'abonnement d'une autre offre
		$eOfferOther = $this->createOffer(['name' => 'Autre panier'] + self::OFFER);
		$this->assertTrue($this->renew($eOfferOther, $ePass) instanceof \NotExpectedAction, 'l\'abonnement renouvelé est de l\'offre postée');

		// L'abonnement d'une autre structure
		$ePassForeign = $this->subscribeForeign();

		$this->assertTrue($this->renew($eOffer, $ePassForeign) instanceof \NotExpectedAction, 'l\'abonnement d\'une autre structure est refusé');

		$this->assertEquals(1, Pass::model()->whereOffer($eOffer)->count(), 'aucun refus n\'a rien écrit');

		// Le renouvellement
		$action = $this->renew($eOffer, $ePass);
		$this->assertTrue($action instanceof \RedirectAction, get_class($action));

		$ePassNew = Pass::model()
			->select(['id', 'customer', 'startAt', 'status'])
			->whereOffer($eOffer)
			->whereId('!=', $ePass['id'])
			->get();

		$this->assertTrue($ePassNew['customer']->is($this->getCustomer()));
		$this->assertEquals('2026-12-17', $ePassNew['startAt']);
		$this->assertEquals(Pass::ACTIVE, $ePassNew['status']);

		$this->assertFalse($this->getRenewable($ePass)->acceptRenew(), 'l\'abonnement renouvelé n\'a plus de bouton');

		// Un second envoi trouve le carnet neuf, qui court
		$action = $this->renew($eOffer, $ePass);
		$this->assertFalse($action instanceof \RedirectAction, 'un second renouvellement est refusé ('.get_class($action).')');
		$this->assertEquals(2, Pass::model()->whereOffer($eOffer)->count(), 'un seul carnet neuf');

		// Remise à livrer, la première livraison ferait courir de nouveau le carnet renouvelé : deux carnets en cours
		$eDeliveryDone = $this->getDeliveries($ePass)->first();
		\pass\PassLib::fillRenew($eDeliveryDone['pass']);

		$this->assertFalse($eDeliveryDone->acceptUndo(), 'renouvelé, le carnet ne se remet pas à livrer');
		$this->assertFalse(DeliveryLib::undo($eDeliveryDone), 'refusé sous les verrous');
		$this->assertEquals(Delivery::DONE, Delivery::model()->select(['status'])->whereId($eDeliveryDone)->get()['status']);

		// La dernière livraison faite, le carnet ne court plus même remis à livrer d'une livraison
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->last()));
		$eDeliveryLast = $this->getDeliveries($ePass)->last();
		\pass\PassLib::fillRenew($eDeliveryLast['pass']);

		$this->assertTrue($eDeliveryLast->acceptUndo(), 'la dernière se remet à livrer : il ne reste qu\'elle');

	}

	// Sous le verrou de l'offre : une livraison décalée après la première du carnet neuf refuse le renouvellement
	public function testLastDateUnderLock(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$cDelivery = $this->getDeliveries($ePass);
		$this->assertTrue(DeliveryLib::done($cDelivery->first()));

		$ePassFrom = $this->getRenewable($ePass);

		$ePassNew = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'from' => $ePassFrom,
		]);

		$fw = new \FailWatch();

		$ePassNew->build(PassLib::getPropertiesCreate(), [
			'customer' => $this->getCustomer()['id'],
			'startAt' => '2026-12-17',
			'price' => $eOffer['price'],
		], new \PropertyList('create'));

		PassLib::buildPayment($ePassNew, []);

		$this->assertTrue($fw->ok(), 'prémisse : la construction passe');

		// Écrit sans build() : seule compte la date que le décalage laisse, entre la construction et le verrou
		Delivery::model()->update($cDelivery->last(), ['date' => '2026-12-17']);

		$this->assertTrue($this->catchFail(fn() => PassLib::subscribe($ePassNew)), 'la date est rejugée sous le verrou');
		$this->assertEquals(1, Pass::model()->whereOffer($eOffer)->count(), 'rien n\'est écrit');

	}

	/**
	 * La fonctionnalité Abonnements sur la structure du décor, que `acceptSubscribe()` exige. Écrite sans build() :
	 * l'interrupteur refuse une structure hors de `PassSetting::STRUCTURES` (`Feature::hasContracts.open`), refus qui
	 * n'est pas le sujet ; la transaction de la méthode la défait.
	 */
	public function setUp(): void {

		parent::setUp();

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$this->assertTrue($this->eStructure->acceptContracts(), 'prémisse : la structure du décor ouvre les abonnements');

	}

	// L'ajout par groupe construit ses abonnements sans abonnement renouvelé : il propose le client qui ne court plus
	public function testCollection(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$ePass = $this->subscribe($eOffer);

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doCreateCollection', 'POST', [
			'offer' => $eOffer['id'],
			'customers' => [$this->getCustomer()['id'], $this->getCustomerOther()['id']],
			'startAt' => '2026-12-03',
			'price' => $eOffer['price'],
			'payments' => 1,
		]));

		$this->assertTrue($action instanceof \RedirectAction, 'l\'ajout par groupe aboutit ('.get_class($action).')');

		$cPass = Pass::model()
			->select(['customer', 'startAt'])
			->whereOffer($eOffer)
			->whereId('>', $ePass['id'])
			->getCollection();

		$this->assertEquals(2, $cPass->count(), 'un abonnement par client, celui qui ne court plus compris');
		$this->assertEquals(['2026-12-03', '2026-12-03'], $cPass->getColumn('startAt'), 'la date de l\'offre, sans borne de renouvellement');

	}

	/**
	 * La fiche lie chaque abonnement à ses voisins du même client sur l'offre, dans l'ordre de souscription (lot S2-5f) :
	 * trois à la suite, celui du milieu résilié, en restent liés, et un résilié n'est pas un renouvellement.
	 */
	public function testNeighbors(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::OFFER);
		$eOfferOther = $this->createOffer(['name' => 'Panier du jeudi, autre offre'] + self::OFFER);

		$ePassFirst = $this->subscribe($eOffer);

		$this->assertNeighbors($ePassFirst, new Pass(), new Pass(), 'un seul abonnement, aucun voisin');

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePassFirst)->first()));
		$ePassSecond = $this->subscribe($eOffer);

		// Ni un autre client sur l'offre, ni le même client sur une autre offre ne sont des voisins
		$this->subscribe($eOffer, eCustomer: $this->getCustomerOther());
		$this->subscribe($eOfferOther);

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePassSecond)->first()));

		$cDelivery = $this->getDeliveries($ePassSecond);
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePassSecond['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $cDelivery->first()['id']])), 'prémisse : le second est résilié');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePassSecond['id'])['status'], 'prémisse : le second est résilié sans livraison à venir');

		$this->assertFalse($this->getRenewable($ePassFirst)['renewed'], 'le carnet suivant résilié ne renouvelle pas le premier');

		$ePassThird = $this->subscribe($eOffer);

		$this->assertNeighbors($ePassFirst, new Pass(), $ePassSecond, 'le premier mène au second, résilié');
		$this->assertNeighbors($ePassSecond, $ePassFirst, $ePassThird, 'le second, résilié, reste entre les deux');
		$this->assertNeighbors($ePassThird, $ePassSecond, new Pass(), 'le troisième revient au second');

		$this->assertTrue($this->getRenewable($ePassFirst)['renewed'], 'le troisième renouvelle le premier');

	}

	private function assertNeighbors(Pass $ePass, Pass $ePassPrevious, Pass $ePassNext, string $message): void {

		$ePass = $this->getRenewable($ePass);

		$this->assertTrue($ePass['ePassPrevious']->is($ePassPrevious), $message.' (précédent)');
		$this->assertTrue($ePass['ePassNext']->is($ePassNext), $message.' (suivant)');

	}

	private function getRenewable(Pass $ePass): Pass {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillRenew($ePass);

		return $ePass;

	}

	private function openPanel(Offer $eOffer, Pass $ePass): \Action {
		return $this->runOpen(fn() => $this->runPage('pass/pass', 'create', 'GET', ['offer' => $eOffer['id'], 'from' => $ePass['id']]));
	}

	/**
	 * Un abonnement de F2, autre structure du décor, souscrit comme le panneau « Ajouter un abonné » le poste : son offre,
	 * son produit et son client sont ceux de F2. Une base neuve n'en porte aucun, et le refus se juge sur un abonnement
	 * qu'une souscription laisse, pas sur une ligne posée à la main.
	 */
	private function subscribeForeign(): Pass {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		return $this->inStructure($eStructureForeign, function() use($eStructureForeign) {

			$eProduct = $this->createProduct('Salade de F2', [
				'structure' => $eStructureForeign,
				'profile' => \product\Product::OTHER,
				'unit' => \product\UnitLib::getOneByStructure($eStructureForeign, 'kg'),
				'plant' => new \plant\Plant(),
			]);

			$eOffer = new Offer([
				'structure' => $eStructureForeign,
			]);

			$fw = new \FailWatch();

			$eOffer->build(OfferLib::getPropertiesCreate(), ['name' => 'Panier de F2', 'paymentMode' => Offer::SUBSCRIPTION] + self::OFFER, new \PropertyList('create'));
			$eOffer['cOfferProduct'] = OfferLib::buildProducts($eOffer, [$eProduct['id']], [$eProduct['id'] => 1]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Offre de F2 refusée : '.json_encode($fw->get())));

			OfferLib::create($eOffer);

			$eCustomer = new \selling\Customer([
				'structure' => $eStructureForeign,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'user' => new \user\User(),
				'firstName' => 'Abonné',
				'lastName' => 'de F2',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			// Sans build() : il aurait vérifié les noms et les pays postés par le formulaire, que le décor fixe lui-même
			\selling\CustomerLib::create($eCustomer);

			$ePass = new Pass([
				'structure' => $eStructureForeign,
				'offer' => $eOffer,
			]);

			$ePass->build(PassLib::getPropertiesCreate(), [
				'customer' => $eCustomer['id'],
				'startAt' => OfferLib::getStarts($eOffer)[0] ?? NULL,
				'price' => $eOffer['price'],
			], new \PropertyList('create'));

			PassLib::buildPayment($ePass, []);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription de F2 refusée : '.json_encode($fw->get())));

			self::runDepositsWithoutPdf($eStructureForeign, fn() => PassLib::subscribe($ePass));

			return PassLib::getById($ePass['id']);

		});

	}

	private function renew(Offer $eOffer, Pass $ePass, array $input = []): \Action {

		return $this->runOpen(fn() => $this->runPage('pass/pass', 'doCreate', 'POST', $input + [
			'offer' => $eOffer['id'],
			'from' => $ePass['id'],
			'customer' => $this->getCustomer()['id'],
			'startAt' => '2026-12-17',
			'price' => $eOffer['price'],
			'payments' => 1,
		]));

	}

	private function assertFailed(\Action $action, string $error, string $message): void {

		$this->assertTrue($action instanceof \FailAction, $message.' ('.get_class($action).')');

		if($action instanceof \FailAction) {
			$this->assertTrue(str_contains(json_encode(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get()), $error), $message.' : '.$error);
		}

	}

	private function catchFail(\Closure $run): bool {

		try {
			$run();
			return FALSE;
		} catch(\FailAction) {
			return TRUE;
		}

	}

}
?>
