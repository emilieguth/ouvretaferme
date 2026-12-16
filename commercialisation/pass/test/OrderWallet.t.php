<?php
namespace pass;

/**
 * Le règlement d'un abonnement réglé par la cagnotte sur la commande de sa souscription (`selling/page/order.p.php`,
 * /commande/{id}), lu par le client (`PaymentLib::fillWalletCustomer()`) : la part d'une livraison, le nombre de
 * livraisons que la cagnotte a réglées, celles qui restent dues avec le geste qui les règle, et son solde, que la structure choisit de montrer à ses clients (`walletPublic`,
 * « Paramétrer les cagnottes »). Éteint, ni la commande ni l'e-mail de cagnotte basse (`MailUi::getWalletLowMail()`)
 * n'écrivent le solde.
 *
 * Le rendu n'est lu que pour l'absence du solde, une donnée que la structure cache. Le libellé se juge dans Chrome.
 *
 * Lancement : dev/test package=pass file=OrderWallet
 */
class OrderWalletTest extends WalletFixtureTest {

	// Un solde qu'aucun autre montant de la commande ni de l'e-mail ne vaut
	const BALANCE = 7.77;

	private ?bool $walletPublic = NULL;

	public function tearDown(): void {

		// La transaction du test n'efface pas la mémoïsation de la configuration : la valeur d'origine se réécrit
		if($this->walletPublic !== NULL) {
			\selling\ConfigurationLib::updateProperty($this->eStructure, 'walletPublic', $this->walletPublic);
			$this->walletPublic = NULL;
		}

		parent::tearDown();

	}

	public function testOrderHidesBalance(): void {

		$ePass = $this->subscribeWithBalance(FALSE);

		[$ePassOrder, $html] = $this->renderOrder($ePass);

		$this->assertEquals(5.0, $ePassOrder['walletShare'], 'la part d\'une livraison');
		$this->assertEquals(1, $ePassOrder['walletDone'], 'la cagnotte a réglé la livraison faite');
		$this->assertEquals(0, $ePassOrder['walletDue'], 'aucune livraison faite ne reste due');
		$this->assertEquals(NULL, $ePassOrder['walletBalance'], 'la page ne porte pas le solde que la structure cache');
		$this->assertFalse(str_contains($html, \util\TextUi::money(self::BALANCE)), 'la commande ne l\'écrit pas');

	}

	public function testOrderShowsBalance(): void {

		$ePass = $this->subscribeWithBalance(TRUE);

		[$ePassOrder, $html] = $this->renderOrder($ePass);

		$this->assertEquals(self::BALANCE, $ePassOrder['walletBalance'], 'la page porte le solde que la structure montre');
		$this->assertEquals(1, substr_count($html, \util\TextUi::money(self::BALANCE)), 'la commande l\'écrit');

	}

	// Une livraison faite que la cagnotte n'a pas pu régler n'est pas réglée, et la dernière part prend le reste
	public function testDoneCountsPaidShares(): void {

		$this->setClock(self::TODAY);
		$this->setWalletPublic(FALSE);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		[$ePassOrder] = $this->renderOrder($ePass);
		$this->assertEquals(0, $ePassOrder['walletDone'], 'avant la première livraison');

		$this->credit(7.0);
		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));

		[$ePassOrder] = $this->renderOrder($ePass);
		$this->assertEquals(5.0, $this->paid($ePass), 'témoin : 7 € ne règlent qu\'une part de 5 €');
		$this->assertEquals(1, $ePassOrder['walletDone'], 'deux livraisons faites, une réglée');
		$this->assertEquals(1, $ePassOrder['walletDue'], 'la seconde reste due');
		$this->assertEquals(5.0, $ePassOrder['walletLeft'], 'pour sa part entière');
		$this->assertTrue($ePassOrder['walletShort'], 'les 2 € qui restent ne la couvrent pas');

		// Deux parts dues et un solde qui couvre la plus ancienne : la cagnotte n'est pas à court, le débit attend un crédit
		$ePassCovered = new Pass(['price' => 30.0, 'deliveries' => 6]);
		$ePassCovered['cDelivery'] = new \Collection([
			new Delivery(['position' => 1, 'status' => Delivery::DONE]),
			new Delivery(['position' => 2, 'status' => Delivery::DONE]),
		]);
		$ePassCovered['cDeliveryDone'] = $ePassCovered['cDelivery'];

		PaymentLib::fillWalletCustomer($ePassCovered, new \selling\Sale([
			'cPayment' => new \Collection(),
			'structure' => $this->eStructure,
			'customer' => new \selling\Customer(['id' => $this->getCustomer()['id'], 'wallet' => 6.0, 'user' => new \user\User()]),
		]));

		$this->assertEquals(2, $ePassCovered['walletDue']);
		$this->assertEquals(10.0, $ePassCovered['walletLeft']);
		$this->assertFalse($ePassCovered['walletShort'], '6 € couvrent la première part de 5 €');
		$this->assertFalse($ePassOrder['walletRefill'], 'témoin : la structure du décor n\'ouvre pas la recharge en ligne');

		// Un crédit règle la part due sans autre geste, ce que la commande annonce
		$this->credit(3.0);

		[$ePassOrder] = $this->renderOrder($ePass);
		$this->assertEquals(2, $ePassOrder['walletDone'], 'le crédit a réglé la seconde');
		$this->assertEquals(0, $ePassOrder['walletDue']);
		$this->assertEquals(0.0, $ePassOrder['walletLeft']);

		$ePassUneven = new Pass(['price' => 10.0, 'deliveries' => 3]);
		$ePassUneven['cDelivery'] = new \Collection([
			new Delivery(['position' => 1, 'status' => Delivery::PLANNED]),
			new Delivery(['position' => 2, 'status' => Delivery::PLANNED]),
			new Delivery(['position' => 3, 'status' => Delivery::PLANNED]),
		]);
		$ePassUneven['cDeliveryDone'] = new \Collection();

		PaymentLib::fillWalletCustomer($ePassUneven, new \selling\Sale([
			'cPayment' => new \Collection(),
			'structure' => $this->eStructure,
			'customer' => new \selling\Customer(['wallet' => NULL, 'user' => new \user\User()]),
		]));

		$this->assertEquals(NULL, $ePassUneven['walletShare'], '10 € en trois livraisons font 3,33 €, 3,33 € et 3,34 € : aucune part à annoncer');

	}

	// Résilié, l'abonnement n'a plus de livraison que la cagnotte règlerait : la commande garde ses seuls règlements
	public function testCanceledKeepsPayments(): void {

		$ePass = $this->subscribeWithBalance(TRUE);

		$eDeliveryDone = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE)->first();

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Motif du producteur',
			'cancelEnd' => $eDeliveryDone['id'],
		]))), 'décor : résilié après la livraison faite');

		[$ePassOrder, $html] = $this->renderOrder($ePass);

		$this->assertEquals(Pass::CANCELED, $ePassOrder['status'], 'témoin : la résiliation est immédiate');
		$this->assertFalse($ePassOrder->offsetExists('walletDone'), 'la page ne lit plus ce que la cagnotte règle');
		$this->assertFalse(str_contains($html, \util\TextUi::money(self::BALANCE)), 'et la commande n\'écrit pas le solde');

	}

	// Le geste de la part due : la recharge en ligne quand le client qui lit peut la faire, et elle ramène à la commande
	public function testDueOffersRefill(): void {

		$getHtml = function(bool $refill, bool $own): string {

			$ePass = new Pass([
				'id' => 1,
				'total' => 6,
				'customer' => new \selling\Customer(['id' => 12]),
				'sale' => new \selling\Sale(['id' => 34]),
				'walletShare' => 5.0,
				'walletDone' => 1,
				'walletDue' => 1,
				'walletLeft' => 5.0,
				'walletShort' => TRUE,
				'walletRefill' => $refill,
				'walletBalance' => NULL,
			]);

			return PassUi::getCustomerWallet($ePass, '', $own);

		};

		$this->assertEquals(1, substr_count($getHtml(TRUE, TRUE), 'href="/payment/wallet:refill?id=12&redirect='.urlencode(\Lime::getHostUrl().'/commande/34').'"'), 'la recharge s\'ouvre sur la cagnotte du client et ramène à sa commande');
		$this->assertFalse(str_contains($getHtml(FALSE, TRUE), 'wallet:refill'), 'aucun lien quand le client ne peut pas recharger en ligne');

		// Un membre de la structure ne recharge pas la cagnotte du client, et la commande ne lui parle pas de la sienne
		$htmlMember = $getHtml(TRUE, FALSE);

		$this->assertFalse(str_contains($htmlMember, 'wallet:refill'), 'un membre n\'a pas le geste du client');
		$this->assertFalse(str_contains($htmlMember, s("Votre cagnotte règle ce reste dès que son solde le couvre.")), 'ni « votre cagnotte »');
		$this->assertTrue(str_contains($htmlMember, s("La cagnotte du client règle ce reste dès que son solde le couvre.")), 'il lit la cagnotte du client');

	}

	// Un membre de la structure qui ouvre la commande lit la cagnotte du client, et son solde sous le même réglage
	public function testOrderReadByMember(): void {

		$ePass = $this->subscribeWithBalance(TRUE);

		$shareOwn = s("Votre cagnotte règle chaque livraison faite, {value} par livraison.", \util\TextUi::money(5.0));
		$balanceOwn = s("Solde de votre cagnotte");

		[, $html] = $this->renderOrder($ePass);
		$this->assertEquals([TRUE, TRUE], [str_contains($html, $shareOwn), str_contains($html, $balanceOwn)], 'témoin : le client lit sa cagnotte');

		[$ePassMember, $htmlMember] = $this->renderOrder($ePass, $this->getAdmin());

		$this->assertEquals(self::BALANCE, $ePassMember['walletBalance'], 'témoin : la page du membre porte le solde');
		$this->assertEquals([FALSE, FALSE], [str_contains($htmlMember, $shareOwn), str_contains($htmlMember, $balanceOwn)], 'le membre ne lit pas « votre cagnotte »');
		$this->assertTrue(str_contains($htmlMember, s("Solde de la cagnotte du client")), 'il lit le solde de la cagnotte du client');

	}

	// Le panneau de recharge, où mène la commande, ne montre le solde que si la structure le montre à ses clients
	public function testRefillFollowsWalletPublic(): void {

		foreach([FALSE, TRUE] as $walletPublic) {

			$this->setWalletPublic($walletPublic);

			$eCustomer = \selling\CustomerLib::getById($this->getCustomer()['id']);
			$eCustomer['wallet'] = self::BALANCE;

			$body = new \payment\WalletUi()->refill($eCustomer)->body;

			$this->assertEquals($walletPublic, str_contains($body, \util\TextUi::money(self::BALANCE)), $walletPublic ? 'allumé, le panneau montre le solde' : 'éteint, le panneau tait le solde');

		}

	}

	public function testMailFollowsWalletPublic(): void {

		$ePass = $this->subscribeWithBalance(FALSE);

		$this->assertFalse(str_contains(implode("\n", $this->getMail($ePass)), \util\TextUi::money(self::BALANCE)), 'l\'e-mail tait le solde que la structure cache');

		$this->setWalletPublic(TRUE);

		[, $text, $html] = $this->getMail($ePass);

		$this->assertTrue(str_contains($text, \util\TextUi::money(self::BALANCE)), 'le texte de l\'e-mail écrit le solde que la structure montre');
		$this->assertTrue(str_contains($html, \util\TextUi::money(self::BALANCE)), 'son HTML aussi');

	}

	// Une livraison faite et réglée, et un solde de 7,77 € qui ne couvre pas les deux suivantes
	private function subscribeWithBalance(bool $walletPublic): Pass {

		$this->setClock(self::TODAY);
		$this->setWalletPublic($walletPublic);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->credit(5.0 + self::BALANCE);
		$this->assertTrue($this->done($ePass, 1));
		$this->assertEquals(self::BALANCE, $this->balance(), 'décor : le solde après la première part');

		return $ePass;

	}

	private function setWalletPublic(bool $walletPublic): void {

		$this->walletPublic ??= $this->eStructure->conf(\selling\Configuration::class)['walletPublic'];

		\selling\ConfigurationLib::updateProperty($this->eStructure, 'walletPublic', $walletPublic);

	}

	// L'e-mail de cagnotte basse tel que la passe le compose (`PaymentLib::emailWallet()`)
	private function getMail(Pass $ePass): array {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());

		PaymentLib::fillWalletLow($ePass);
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		$this->assertTrue($ePass['walletMissing'] > 0.0, 'témoin : la cagnotte ne couvre plus les deux prochaines livraisons');

		return MailUi::getWalletLowMail($ePass);

	}

	/**
	 * La commande de la souscription, rendue par sa vue pour le client du décor, ou pour le membre de la structure donné.
	 *
	 * @return array{0: Pass, 1: string}
	 */
	private function renderOrder(Pass $ePass, \user\User $eUser = new \user\User()): array {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline($eUser->empty() ? $this->getUser() : $eUser);

			[$data, $html] = $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']]);

			return [$data->ePass, $html];

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
?>
