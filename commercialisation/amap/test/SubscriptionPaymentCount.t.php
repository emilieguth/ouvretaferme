<?php
namespace amap;

/**
 * Le producteur change le nombre d'échéances d'une souscription signée, depuis « Changer de
 * règlement » (`subscription:doUpdatePayment`, `SubscriptionPaymentLib::changeCount()`), sur 600 € en
 * 12 échéances de 50 € dont les deux premières sont réglées :
 * 1. en 6 fois, les deux réglées restent et les 500 € dus font quatre échéances de 125 €, aux dates
 *    suivantes du contrat ; en 3 fois, une seule de 500 € ;
 * 2. l'échéancier que les cartes annoncent (`getCountChanges()`) est celui qui s'écrit ;
 * 3. les 125 € tiennent au recalcul suivant et après le règlement de la troisième ; 500 € en 3,
 *    partagés à l'euro en 166, 166 et 168 €, de même, et font 600 € au centime ;
 * 4. un nombre qui ne dépasse pas les deux gardées est refusé, sans rien écrire ;
 * 5. une échéance passée et non réglée est gardée comme une réglée ;
 * 6. un changement de mode sans carte cochée garde le nombre et les échéances, et une carte restée
 *    cochée sous un autre mode ne s'écrit pas ;
 * 7. une échéance réglée d'avance parmi les nouvelles garde son montant, et les autres celui que la
 *    carte annonce, 125 €, jusqu'après le règlement de la suivante ;
 * 8. toutes les échéances réglées, un nombre posté que la carte grise est refusé, sans rien écrire ;
 * 9. le bureau ne change pas le nombre : posté de son côté, il est ignoré, et se nommer producteur
 *    est refusé ; un brouillon ne montre pas les cartes et ignore un nombre posté ; un producteur
 *    retiré qui a gardé la souscription est refusé.
 *
 * Décor : `SubscriptionFixtureTest`, douze distributions à 50 €, une échéance le jour de chacune, le
 * contrat proposant 1, 3, 5, 6 et 12 fois.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentCount
 */
class SubscriptionPaymentCountTest extends SubscriptionFixtureTest {

	public function testSixTimesKeepsThePaidAndSharesTheRest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Albane', 2);

		$this->assertEquals([\ReloadAction::class, NULL], $this->changeCount($eSubscription, 6), 'le changement en 6 fois est refusé');

		$this->assertEquals(
			array_combine(array_slice($dueDates, 0, 6), [50.0, 50.0, 125.0, 125.0, 125.0, 125.0]),
			$this->amounts($eSubscription),
			'en 6 fois, les deux réglées ne restent pas à 50 € ou les 500 € dus ne font pas quatre échéances de 125 €'
		);
		$this->assertEquals(6, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le nombre de la souscription n\'est pas écrit');

	}

	public function testThreeTimesLeavesOnePayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Basile', 2);

		$this->changeCount($eSubscription, 3);

		$this->assertEquals(array_combine(array_slice($dueDates, 0, 3), [50.0, 50.0, 500.0]), $this->amounts($eSubscription), 'en 3 fois, les 500 € dus ne font pas une seule échéance');

	}

	public function testTheCardsAnnounceWhatIsWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Camille', 2);

		$changes = SubscriptionPaymentLib::getCountChanges(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()));

		$this->assertEquals(12, $changes['current'], 'la carte repère ne dit pas les 12 échéances d\'aujourd\'hui');
		$this->assertEquals([600.0, 100.0, 500.0], [$changes['amount'], $changes['paid'], $changes['remaining']], 'le montant, le réglé ou le reste dû sont faux');
		$this->assertTrue($changes['counts'][1]['cSubscriptionPayment']->empty(), 'en 1 fois, la carte laisse choisir un nombre sans échéance pour le reste dû');

		$announced = [];

		foreach($changes['counts'][6]['cSubscriptionPayment'] as $eSubscriptionPayment) {
			$announced[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		$this->changeCount($eSubscription, 6);

		$this->assertEquals($announced, $this->amounts($eSubscription), 'l\'échéancier écrit n\'est pas celui que la carte annonce');

	}

	public function testTheShareHoldsAfterRecalculationsAndPayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Denise', 2);

		$this->changeCount($eSubscription, 6);

		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));
		$this->pay($eSubscription, $dueDates[2]);
		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		$this->assertEquals(
			array_combine(array_slice($dueDates, 0, 6), [50.0, 50.0, 125.0, 125.0, 125.0, 125.0]),
			$this->amounts($eSubscription),
			'les 125 € ne tiennent pas au recalcul ou au règlement de la troisième'
		);

	}

	public function testAShareToTheEuroHoldsToTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscriptionOther, $dueDatesOther] = $this->countScene('Edgar', 2);

		$this->changeCount($eSubscriptionOther, 5);

		$this->assertEquals(array_combine(array_slice($dueDatesOther, 0, 5), [50.0, 50.0, 166.0, 166.0, 168.0]), $this->amounts($eSubscriptionOther), '500 € en 3 ne font pas 166, 166 et 168 €');

		$this->pay($eSubscriptionOther, $dueDatesOther[2]);
		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscriptionOther]));

		$this->assertEquals(array_combine(array_slice($dueDatesOther, 0, 5), [50.0, 50.0, 166.0, 166.0, 168.0]), $this->amounts($eSubscriptionOther), 'les échéances de 166 et 168 € bougent au règlement de la troisième');
		$this->assertEquals(600.0, round(array_sum($this->amounts($eSubscriptionOther)), 2), 'les échéances ne font pas 600 € au centime');

	}

	public function testANumberWithinTheKeptIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Fanny', 2);

		$amounts = $this->amounts($eSubscription);
		$paymentCount = SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'];

		$this->assertEquals([\FailAction::class, 'Subscription::paymentCount.kept'], $this->changeCount($eSubscription, 1), 'un nombre sans échéance pour le reste dû n\'est pas refusé');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'le refus écrit des échéances');
		$this->assertEquals($paymentCount, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le refus écrit le nombre');

	}

	public function testAPastUnpaidPaymentIsKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Gaston', 0);

		$this->setClock(new \DateTimeImmutable($dueDates[1])->modify('+1 day')->format('Y-m-d').' 12:00:00');

		$this->changeCount($eSubscription, 6);

		$this->assertEquals(
			array_combine(array_slice($dueDates, 0, 6), [50.0, 50.0, 125.0, 125.0, 125.0, 125.0]),
			$this->amounts($eSubscription),
			'les deux échéances passées et non réglées ne restent pas à 50 €'
		);

	}

	public function testAModeWithoutCardKeepsTheNumber(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Hector', 2);

		$this->changeCount($eSubscription, 6);

		$amounts = $this->amounts($eSubscription);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::SCHEDULE, 'invoicing' => '', 'side' => Subscription::PRODUCER]),
			'témoin : le changement de mode est refusé'
		);

		$this->assertEquals(6, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'un changement de mode sans carte efface le nombre');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'un changement de mode sans carte change les échéances');

	}

	public function testACardPostedUnderAnotherModeIsIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Inès', 0);

		$paymentCount = SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'];

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Subscription::WALLET, 'invoicing' => '', 'paymentCount' => '6', 'side' => Subscription::PRODUCER]),
			'une carte restée cochée sous la cagnotte fait refuser le changement de mode'
		);

		$this->assertEquals($paymentCount, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'une carte restée cochée sous la cagnotte écrit le nombre');

	}

	public function testAPaymentPaidAheadAmongTheNewKeepsTheCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Jules', 1);

		$this->pay($eSubscription, $dueDates[4]);

		$changes = SubscriptionPaymentLib::getCountChanges(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()));

		$announced = [];

		foreach($changes['counts'][6]['cSubscriptionPayment'] as $eSubscriptionPayment) {
			$announced[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		$expected = array_combine(array_slice($dueDates, 0, 6), [50.0, 125.0, 125.0, 125.0, 50.0, 125.0]);

		$this->assertEquals($expected, $announced, 'la carte en 6 fois n\'annonce pas 125 € autour de la cinquième réglée d\'avance');

		$this->changeCount($eSubscription, 6);

		$this->assertEquals($expected, $this->amounts($eSubscription), 'la cinquième réglée d\'avance fait écrire autre chose que la carte');

		$this->pay($eSubscription, $dueDates[1]);
		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		$this->assertEquals($expected, $this->amounts($eSubscription), 'les 125 € bougent au règlement de la deuxième');

	}

	public function testANumberWithNothingLeftIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $dueDates] = $this->countScene('Karim', 0);

		$this->changeCount($eSubscription, 3);

		foreach(array_slice($dueDates, 0, 3) as $dueAt) {
			$this->pay($eSubscription, $dueAt);
		}

		$amounts = $this->amounts($eSubscription);

		$this->assertTrue(
			SubscriptionPaymentLib::getCountChanges(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()))['counts'][12]['cSubscriptionPayment']->empty(),
			'tout réglé, la carte en 12 fois laisse choisir un nombre sans rien à régler'
		);
		$this->assertEquals([\FailAction::class, 'Subscription::paymentCount.kept'], $this->changeCount($eSubscription, 12), 'tout réglé, un nombre posté sans rien à régler n\'est pas refusé');
		$this->assertEquals(3, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le refus écrit le nombre');
		$this->assertEquals(3, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'le refus écrit des échéances à 0 €');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'le refus change les échéances');

	}

	public function testTheBureauDoesNotChangeTheNumber(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Léon', 2);

		$amounts = $this->amounts($eSubscription);
		$paymentCount = SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'];

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => '', 'invoicing' => '', 'paymentCount' => '6', 'side' => Subscription::AMAP, 'notify' => '0']),
			'témoin : le bureau ne change plus le règlement'
		);

		$this->assertEquals($paymentCount, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le bureau écrit le nombre');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'le bureau change les échéances');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::side.act'],
			$this->changeCount($eSubscription, 6),
			'le bureau change le nombre en se nommant producteur'
		);

		$this->assertEquals($paymentCount, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le bureau nommé producteur écrit le nombre');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'le bureau nommé producteur change les échéances');

	}

	public function testADraftDoesNotChangeTheNumber(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription] = $this->countScene('Margot', 0, sign: FALSE);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertEquals(Subscription::DRAFT, $eSubscriptionRead['status'], 'témoin : la souscription n\'est pas un brouillon');
		$this->assertEquals([], SubscriptionPaymentLib::getCountChanges($eSubscriptionRead), 'un brouillon montre les cartes');

		$payments = SubscriptionPaymentLib::getBySubscription($eSubscription)->count();

		$this->changeCount($eSubscription, 6);

		$this->assertEquals($eSubscriptionRead['paymentCount'], SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'un brouillon change de nombre par une carte postée');
		$this->assertEquals($payments, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'une carte postée sur un brouillon écrit des échéances');

	}

	public function testARetiredProducerDoesNotChangeTheNumber(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, , $eContract] = $this->countScene('Nina', 2);

		$amounts = $this->amounts($eSubscription);
		$paymentCount = SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'];

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eContract['producer']['id'], 'origin' => 'producer', 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le retrait du producteur est refusé');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdatePayment'],
			$this->changeCount($eSubscription, 6),
			'un producteur retiré change le nombre d\'une souscription gardée'
		);

		$this->assertEquals($paymentCount, SubscriptionLib::getById($eSubscription['id'], ['paymentCount'])['paymentCount'], 'le refus écrit le nombre');
		$this->assertEquals($amounts, $this->amounts($eSubscription), 'le refus change les échéances');

	}

	/**
	 * La souscription signée d'un adhérent, 600 € en 12 échéances, dont les `$paid` premières réglées,
	 * ou son brouillon sans `$sign`. La scène se joue au nom du producteur (`scene()`).
	 *
	 * @return array{Subscription, string[], Contract} la souscription, les dates des échéances du contrat et le contrat
	 */
	private function countScene(string $firstName, int $paid, bool $sign = TRUE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(12, 50.0);

		$dueDates = [];

		foreach($cDistribution as $eDistribution) {
			$dueDates[] = $this->getDeliveryDate($eDistribution);
		}

		sort($dueDates);

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates, 'paymentCounts' => [1, 3, 5, 6, 12]]);

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		if($sign === FALSE) {
			return [$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds())), $dueDates, $eContract];
		}

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(array_combine($dueDates, array_fill(0, 12, 50.0)), $this->amounts($eSubscription), 'témoin : la souscription n\'a pas 12 échéances de 50 €');

		foreach(array_slice($dueDates, 0, $paid) as $dueAt) {
			$this->pay($eSubscription, $dueAt);
		}

		return [$eSubscription, $dueDates, $eContract];

	}

	/** Le geste du panneau « Changer de règlement », posté par le producteur comme le navigateur le poste. */
	private function changeCount(Subscription $eSubscription, int $paymentCount): array {

		return $this->executePage('amap/subscription:doUpdatePayment', [
			'id' => $eSubscription['id'],
			'paymentMode' => '',
			'invoicing' => '',
			'paymentCount' => (string)$paymentCount,
			'side' => Subscription::PRODUCER
		]);

	}

	private function pay(Subscription $eSubscription, string $dueAt): void {
		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getBySubscription($eSubscription)->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] === $dueAt)->first(), $this->methodCash());
	}

	/** Le montant de chaque échéance qui en demande un, par date. */
	private function amounts(Subscription $eSubscription): array {

		$amounts = [];

		foreach(SubscriptionPaymentLib::findDue(SubscriptionPaymentLib::getBySubscription($eSubscription)) as $eSubscriptionPayment) {
			$amounts[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return $amounts;

	}

}
?>
