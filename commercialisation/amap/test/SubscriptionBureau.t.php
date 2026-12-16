<?php
namespace amap;

/**
 * Les gestes du bureau sur la fiche d'une souscription : changer la formule, changer le règlement et
 * résilier, comme le producteur, au nom de l'AMAP (lot bureau-souscription, Q1 et Q2).
 *
 * Ce qui s'y prouve :
 * 1. le bureau change le règlement et la formule par les routes du producteur, en se nommant par
 *    `side` ; le producteur est prévenu, l'adhérent seulement si le bureau le demande ;
 * 2. seul le bureau se nomme : le producteur qui poste le côté de l'AMAP est refusé sans rien
 *    écrire, et le référent n'entre pas, ni dans le panneau ni dans l'action ;
 * 3. le bureau résilie de même, la fiche le nomme, et la seconde d'une double résiliation ne
 *    réécrit rien, donc ne prévient personne ; chez un producteur retiré qui a gardé ses contrats, la
 *    souscription se résilie encore, et le règlement ne se change plus d'aucun côté ;
 * 4. une vente réglée refuse la formule au bureau comme au producteur, et un changement de règlement
 *    la laisse telle quelle.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 8 semaines, la souscription d'un adhérent qui a
 * une adresse e-mail. Les courriels se comptent sur ce que le geste rend, `SubscriptionLib::cancel()`
 * ou `$e['notified']` après `update()` : `SendLib` n'écrit rien quand `MailSetting::$devSendOnly` est
 * vide, et la route ne rend pas le compte.
 *
 * Lancement : dev/test package=amap file=SubscriptionBureau
 */
class SubscriptionBureauTest extends CompositeFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : les gestes du bureau préviennent le producteur et l'adhérent, et une
		// adresse du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheBureauChangesThePayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->bureauScene();

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => Subscription::AMAP, 'notify' => '1']),
			'le bureau ne change pas le règlement'
		);

		$this->assertEquals(Subscription::SCHEDULE, SubscriptionLib::getById($eSubscription['id'], ['paymentMode'])['paymentMode'], 'le règlement n\'est pas écrit');

		$payment = ['paymentMode', 'invoicing', 'side', 'notify'];

		$this->assertEquals(0, $this->bureauUpdate($eSubscription, $payment, ['paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'notify' => '1']), 'un enregistrement sans changement prévient quelqu\'un');
		$this->assertEquals(2, $this->bureauUpdate($eSubscription, $payment, ['paymentMode' => '', 'invoicing' => '', 'notify' => '1']), 'le producteur et l\'adhérent ne sont pas prévenus tous les deux');
		$this->assertEquals(1, $this->bureauUpdate($eSubscription, $payment, ['paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'notify' => '0']), 'l\'adhérent est prévenu sans que le bureau le demande');

	}

	public function testTheBureauChangesTheFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->bureauScene();

		$eProductOther = $this->formula($eContract, 7.2);

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProductOther['id'], 'number' => '2', 'side' => Subscription::AMAP]),
			'le bureau ne change pas la formule'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], ['product', 'number']);

		$this->assertEquals([$eProductOther['id'], 2.0], [$eSubscriptionRead['product']['id'], (float)$eSubscriptionRead['number']], 'la formule n\'est pas écrite');

		$product = ['product', 'number', 'side', 'notify'];

		$this->assertEquals(0, $this->bureauUpdate($eSubscription, $product, ['product' => $eProductOther['id'], 'number' => '2', 'notify' => '1']), 'un enregistrement sans changement prévient quelqu\'un');
		$this->assertEquals(2, $this->bureauUpdate($eSubscription, $product, ['product' => $eProductOther['id'], 'number' => '3', 'notify' => '1']), 'le producteur et l\'adhérent ne sont pas prévenus du changement de parts');

	}

	public function testOnlyTheBureauSpeaksForTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->bureauScene();

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::side.act'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => Subscription::AMAP, 'notify' => '1']),
			'le producteur parle au nom de l\'AMAP'
		);

		$this->assertEquals(NULL, SubscriptionLib::getById($eSubscription['id'], ['paymentMode'])['paymentMode'], 'le refus a pourtant écrit le règlement');

		$this->assertEquals(
			\NotAllowedAction::class,
			$this->executePage('amap/subscription:updatePayment', ['id' => $eSubscription['id'], 'origin' => Subscription::AMAP], 'GET')[0],
			'le producteur ouvre le panneau du bureau'
		);

		$this->connect(self::USER);

		$this->customer($this->getStructure($this->amap), 'Salarié', $this->getUser($this->userEmployee));

		ReferentLib::create(new Referent([
			'producer' => $eContract['producer'],
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		foreach([Subscription::AMAP, Subscription::PRODUCER] as $side) {

			$this->assertEquals(
				\NotAllowedAction::class,
				$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => $side])[0],
				'le référent change le règlement ('.$side.')'
			);

		}

		$this->assertEquals(NULL, SubscriptionLib::getById($eSubscription['id'], ['paymentMode'])['paymentMode'], 'le référent a pourtant écrit le règlement');

	}

	public function testTheBureauCancels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->bureauScene();

		$eSubscriptionRead = $this->subscription($eSubscription);

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest bureau', 'canceledBy' => Subscription::AMAP, 'notify' => '1']),
			'le bureau ne résilie pas'
		);

		$eSubscriptionCanceled = SubscriptionLib::getById($eSubscription['id'], ['status', 'canceledAt', 'canceledBy']);

		$this->assertEquals([Subscription::CANCELED, Subscription::AMAP], [$eSubscriptionCanceled['status'], $eSubscriptionCanceled['canceledBy']], 'la résiliation ne dit pas le bureau');

		// La seconde d'une double résiliation, lue avant la première : elle n'écrit rien, donc ne change
		// pas le côté retenu, et `cancel()` rend la main avant de prévenir qui que ce soit.
		$this->connect($this->userProducer);

		SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest doublon']);

		$this->connect(self::USER);

		$this->assertEquals(0, SubscriptionLib::cancel($this->subscription($eSubscription), ['endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest doublon', 'canceledBy' => Subscription::AMAP, 'notify' => '1']), 'la seconde résiliation du bureau prévient une seconde fois');

		$this->assertEquals($eSubscriptionCanceled->extracts(['canceledAt', 'canceledBy']), SubscriptionLib::getById($eSubscription['id'], ['canceledAt', 'canceledBy'])->extracts(['canceledAt', 'canceledBy']), 'la seconde résiliation réécrit la première');

	}

	/** La route ne rend pas le compte des courriels : il se lit sur le geste lui-même. */
	public function testTheBureauCancelNotifies(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->bureauScene();

		$eSubscriptionRead = $this->subscription($eSubscription);

		$this->connect(self::USER);

		$this->assertEquals(2, SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest bureau', 'canceledBy' => Subscription::AMAP, 'notify' => '1']), 'la résiliation du bureau ne prévient pas le producteur et l\'adhérent');

	}

	public function testOnlyTheBureauCancelsForTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->bureauScene();

		$endAt = $this->subscription($eSubscription)->getEndAtEmpty();

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::canceledBy.side'],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => $endAt, 'canceledBy' => Subscription::AMAP, 'notify' => '1']),
			'le producteur résilie au nom de l\'AMAP'
		);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::canceledBy.side'],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => $endAt, 'canceledBy' => '']),
			'une résiliation sans côté passe'
		);

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'un refus a pourtant résilié');

		$this->assertEquals(
			\NotAllowedAction::class,
			$this->executePage('amap/subscription:cancel', ['id' => $eSubscription['id'], 'origin' => Subscription::AMAP], 'GET')[0],
			'le producteur ouvre le panneau de résiliation du bureau'
		);

	}

	public function testAKeptSubscriptionGoesToItsEnd(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->bureauScene();

		$this->assertTrue($this->subscription($eSubscription)->acceptCancel(), 'témoin : la souscription ne se résilie pas chez un producteur actif');
		$this->assertTrue($this->subscription($eSubscription)->acceptUpdatePayment(), 'témoin : le règlement ne se change pas chez un producteur actif');

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eContract['producer']['id'], 'origin' => 'producer', 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'le retrait est refusé');

		$eSubscriptionRead = $this->subscription($eSubscription);

		$this->assertEquals(Producer::ARCHIVED, $eSubscriptionRead['contract']['producer']['status'], 'le producteur n\'est pas retiré');
		// Le bureau résilie encore une souscription gardée (décidé le 2026-11-23), le producteur en étant
		// prévenu : `CloseRefusedTest::testTheBureauCancelsTheSubscriptionOfARetiredProducer()` le joue.
		$this->assertTrue($eSubscriptionRead->acceptCancel(), 'une souscription gardée ne se résilie plus chez un producteur retiré');

		// Le règlement se ferme comme la formule, des deux côtés : la souscription gardée va à son terme
		// telle qu'elle était.
		$this->assertFalse($eSubscriptionRead->acceptUpdatePayment(), 'le règlement se change sur une souscription que le producteur a gardée');

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdatePayment'],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => Subscription::AMAP, 'notify' => '0']),
			'le bureau change par l\'action le règlement d\'une souscription que le producteur a gardée'
		);

		$this->assertEquals(NULL, SubscriptionLib::getById($eSubscription['id'], ['paymentMode'])['paymentMode'], 'le refus a pourtant écrit le règlement');

	}

	public function testAPaidSaleStaysAsItIs(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->bureauScene();

		$this->serve($eContract, $cDistribution, 1);

		$eSale = $this->salesOn($this->nth($cDistribution, 0))->first();

		// Écrite en direct, comme dans `SubscriptionFormulaSale.t.php` : le test n'éprouve que l'état que
		// laisse un règlement, lu par `SaleLib::getBlocking()`, et `build()` n'a rien à y vérifier.
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);

		$saleBefore = $this->saleState($eSale);

		$eProductOther = $this->formula($eContract, 7.2);

		$this->connect(self::USER);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::product.sales'],
			$this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProductOther['id'], 'number' => '1', 'side' => Subscription::AMAP]),
			'une vente réglée ne refuse pas la formule au bureau'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => Subscription::AMAP]),
			'le bureau ne change pas le règlement d\'une souscription dont une vente est réglée'
		);

		$this->assertEquals($saleBefore, $this->saleState($eSale), 'le changement de règlement touche la vente réglée');

	}

	/**
	 * Le contrat de la scène réglé à la distribution, et la souscription d'Ondine, qui a une adresse
	 * pour être prévenue, sur toutes ses dates.
	 */
	private function bureauScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eCustomer = $this->customer($eStructureAmap, 'Ondine', email: 'zzondine-bureau@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [$eContract, $eSubscription, $cDistribution];

	}

	/**
	 * Un geste du bureau tel que `doUpdateProperties()` le joue, et ce qu'il a remis de courriels :
	 * la route ne le rend pas.
	 */
	private function bureauUpdate(Subscription $eSubscription, array $properties, array $input): int {

		$e = $this->subscription($eSubscription);

		SubscriptionLib::prepareUpdate($e);

		$fw = new \FailWatch();

		$e->build($properties, $input + ['side' => Subscription::AMAP]);

		$fw->validate();

		SubscriptionLib::update($e, $properties);

		return $e['notified'];

	}

	/** La souscription relue, avec le statut du producteur que lit `acceptUpdatePayment()`. */
	private function subscription(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

	/** Ce qu'un changement de règlement pourrait toucher sur une vente : son montant et son règlement. */
	private function saleState(\selling\Sale $eSale): array {

		return \selling\Sale::model()
			->select(['priceIncludingVat', 'paymentStatus', 'paymentAmount', 'preparationStatus'])
			->whereId($eSale['id'])
			->get()
			->extracts(['priceIncludingVat', 'paymentStatus', 'paymentAmount', 'preparationStatus']);

	}

}
?>
