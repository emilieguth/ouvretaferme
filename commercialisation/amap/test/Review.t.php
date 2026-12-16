<?php
namespace amap;

/**
 * Le bilan de l'année d'une AMAP (chantier bilan-annee, `ReviewLib::get()` et `/ferme/{id}/bilan`).
 *
 * Ce qui s'y prouve :
 * 1. les distributions tenues, les commandes servies par producteur et par mois, les adhérents servis,
 *    les contrats de chacun et les adhérents de chaque contrat ;
 * 2. un mois sans distribution est dit, un mois à zéro commande ne l'est pas ; la première distribution d'un
 *    producteur ne se dit que s'il est arrivé après la première de l'AMAP sur la période, et la dernière
 *    que s'il est parti avant la dernière, une date sans commande servie comptant parmi celles de l'AMAP ; arrivé
 *    puis parti, il porte les deux, et sa seule date aux deux bornes s'il n'en a tenu qu'une, qu'elle soit
 *    la première de l'AMAP, la dernière ou entre les deux ;
 * 3. le montant est celui de l'export du bilan, la part de la période d'un contrat qui déborde ;
 * 4. sans la fonction Adhésions, les arrivées viennent de la première souscription et les départs ne
 *    se comptent pas ; avec elle, l'adhésion date l'arrivée, le départ et l'ancienneté ;
 * 5. les permanences tenues et les adhérents qui ont tenu celles de la charte, sur la période ;
 * 6. les commandes partagées et la liste d'attente à la fin de la période ;
 * 7. les tranches de l'ancienneté et des contrats par adhérent, à leurs bornes ;
 * 7 bis. le compteur des adhérents compte ceux de la période, servis ou non, par leur adhésion avec la fonction
 *    Adhésions et par leur souscription sans elle, et l'ancienneté comme les contrats par adhérent tombent sur lui ;
 * 8. la page ne s'ouvre qu'au bureau, et une adresse aux bornes fausses se refuse.
 *
 * Décor : `BalanceFixtureTest`, la saison de huit semaines à 12,50 € réglée par la cagnotte.
 *
 * Lancement : dev/test package=amap file=Review
 */
class ReviewTest extends BalanceFixtureTest {

	public function testTheFiguresCountServedOrders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$this->engageOther($eContract, $cDistribution, 'Lea');
		$this->features($this->sceneAmap, []);

		$eDistributionCanceled = $this->nth($cDistribution, 2);
		$this->cancel($this->only($eDistributionCanceled));

		$this->setClock($this->after($cDistribution));

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(7, $review['distributions'], 'la date annulée compte parmi les distributions tenues');
		$this->assertEquals(14, $review['orders'], 'deux adhérents sur sept dates ne font pas quatorze commandes');

		$expected = array_fill_keys(ReviewLib::getMonths($startAt, $endAt), 0);

		foreach($cDistribution as $eDistribution) {
			if($eDistribution->is($eDistributionCanceled) === FALSE) {
				$expected[substr($this->getDeliveryDate($eDistribution), 0, 7)] += 2;
			}
		}

		$this->assertEquals($expected, $review['ordersByMonth'], 'les commandes ne tombent pas dans le mois de leur date');
		$this->assertEquals(2, $review['customers'], 'les deux adhérents servis ne sont pas comptés');
		$this->assertEquals(2, $review['members'], 'les deux souscripteurs de la période ne sont pas ses deux adhérents');

		$this->assertEquals(1, $review['cProducer']->count(), 'le producteur qui a distribué n\'est pas le seul de la liste');

		$eProducer = $review['cProducer']->first();

		$this->assertEquals(14, $eProducer['orders'], 'les commandes du producteur ne sont pas les siennes');
		$this->assertEquals($expected, $eProducer['ordersByMonth'], 'les barres du producteur ne suivent pas ses commandes');
		$this->assertEquals([$eContract['name']], $eProducer['contracts'], 'la carte ne nomme pas le contrat servi');
		$this->assertEquals(NULL, $eProducer['firstAt'], 'un producteur présent dès la première distribution de la période y arrive');
		$this->assertEquals(NULL, $eProducer['lastAt'], 'un producteur actif a une dernière distribution');

		$this->assertEquals([2, 0, 0, 0], $review['contractsByCustomer'], 'deux adhérents à un contrat ne tombent pas dans la première tranche');
		$this->assertEquals([[$eContract['name'], 2]], $review['customersByContract'], 'le contrat ne compte pas ses deux adhérents');

		// Sans la fonction Adhésions, rien ne date un départ : la première souscription date l'arrivée.
		$this->assertEquals(2, $review['customersNew'], 'les deux souscriptions de la période ne font pas deux arrivées');
		$this->assertEquals(NULL, $review['customersLeft'], 'un départ se compte sans adhésion pour le dater');
		$this->assertEquals([2, 0, 0], $review['seniority'], 'deux adhérents arrivés dans la période ne sont pas en première année');
		$this->assertEquals(NULL, $review['duties'], 'les permanences se comptent sans la fonction');
		$this->assertEquals(0, $review['shared'], 'une commande se dit partagée sans second adhérent');
		$this->assertEquals(0, $review['waiting'], 'une liste d\'attente vide compte quelqu\'un');

	}

	/** Les mois du milieu, sans aucune date, se disent sans distribution ; le compte ne retient que les dates passées. */
	public function testAMonthWithoutDistributionIsSaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $cDistributionAfter] = $this->closeScene('Camille', weeksAfter: [14]);
		$this->features($this->sceneAmap, []);

		$eDistributionAfter = $cDistributionAfter->first();
		$startAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$endAt = $this->getDeliveryDate($eDistributionAfter);

		$months = ReviewLib::getMonths($startAt, $endAt);

		$held = [];

		foreach([...$cDistribution, $eDistributionAfter] as $eDistribution) {
			$held[substr($this->getDeliveryDate($eDistribution), 0, 7)] = TRUE;
		}

		$this->assertTrue(count($held) < count($months), 'décor : quatorze semaines d\'écart laissent un mois sans date');

		$this->setClock($this->after(new \Collection([$eDistributionAfter])));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals($months, $review['months'], 'les mois de la période ne vont pas du premier au dernier');
		$this->assertEquals($held, $review['monthsHeld'], 'un mois sans distribution n\'est pas dit, ou un mois tenu l\'est');

		// La dernière date n'est pas encore passée : elle ne se compte pas, et son mois devient sans distribution.
		$this->setClock($this->getDeliveryDate($eDistributionAfter).' 08:00:00');

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(8, $review['distributions'], 'la date du jour se compte avant d\'avoir eu lieu');

		// La période entière s'arrête à hier : le montant et les mois se comptent sur les mêmes jours que les distributions.
		$yesterday = new \DateTimeImmutable($this->getDeliveryDate($eDistributionAfter))->modify('-1 day')->format('Y-m-d');
		$reviewYesterday = ReviewLib::get($this->sceneAmap, $startAt, $yesterday);

		$this->assertEquals($yesterday, $review['endAt'], 'une fin à venir ne s\'arrête pas à hier');
		$this->assertEquals($reviewYesterday['amount'], $review['amount'], 'le montant compte des jours à venir');
		$this->assertEquals(ReviewLib::getMonths($startAt, $yesterday), $review['months'], 'les mois comptent des jours à venir');

	}

	/**
	 * La carte d'un producteur ne dit sa première distribution que s'il est arrivé en cours de période : l'AMAP a
	 * tenu une date sans lui, une semaine avant sa saison.
	 */
	public function testTheFirstDistributionIsSaidOnlyForALateProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');
		$this->features($this->sceneAmap, []);

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$before = new \DateTimeImmutable($startAt)->modify('-1 week')->format('Y-m-d');

		$this->dates($this->sceneAmap, [$before]);

		$this->setClock($this->after($cDistribution));

		$review = ReviewLib::get($this->sceneAmap, $before, $endAt);

		if($this->assertDecorPresent($review['distributions'] === 9, 'une date de l\'AMAP, une semaine avant la saison du producteur') === FALSE) {
			return;
		}

		$this->assertEquals($startAt, $review['cProducer']->first()['firstAt'], 'le producteur arrivé après la première distribution de l\'AMAP ne dit pas sa première');

		// Sur une période qui commence à sa première date, il est là dès le début.
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(NULL, $review['cProducer']->first()['firstAt'], 'le producteur présent dès la première distribution de la période y arrive');

	}

	/**
	 * La carte d'un producteur ne dit sa dernière distribution que s'il est parti en cours de période : l'AMAP a
	 * tenu une date sans lui, une semaine après sa saison, où aucune commande n'a été servie.
	 */
	public function testTheLastDistributionIsSaidOnlyForAProducerGoneEarly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$this->features($this->sceneAmap, []);

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$later = new \DateTimeImmutable($endAt)->modify('+1 week')->format('Y-m-d');

		$this->dates($this->sceneAmap, [$later]);

		$this->setClock(new \DateTimeImmutable($later)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		ProducerLib::archive($this->producer($eContract));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $later);

		if($this->assertDecorPresent($review['distributions'] === 9 and $review['orders'] === 8, 'une date de l\'AMAP sans commande servie, une semaine après la saison du producteur parti') === FALSE) {
			return;
		}

		$this->assertEquals($endAt, $review['cProducer']->first()['lastAt'], 'le producteur parti avant la dernière distribution de l\'AMAP ne dit pas sa dernière');

		// Sur une période qui finit à sa dernière date, il est là jusqu'au bout.
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(NULL, $review['cProducer']->first()['lastAt'], 'le producteur présent jusqu\'à la dernière distribution de la période en part');

	}

	/**
	 * Un producteur arrivé puis parti dans la période porte ses deux dates : l'AMAP a tenu une date sans lui
	 * une semaine avant sa saison et une semaine après.
	 */
	public function testAProducerArrivedAndGoneSaysBothDatesOnOneLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$this->features($this->sceneAmap, []);

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$before = new \DateTimeImmutable($startAt)->modify('-1 week')->format('Y-m-d');
		$later = new \DateTimeImmutable($endAt)->modify('+1 week')->format('Y-m-d');

		$this->dates($this->sceneAmap, [$before, $later]);

		$this->setClock(new \DateTimeImmutable($later)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		ProducerLib::archive($this->producer($eContract));

		$review = ReviewLib::get($this->sceneAmap, $before, $later);

		if($this->assertDecorPresent($review['distributions'] === 10, 'une date de l\'AMAP une semaine avant la saison du producteur, une autre une semaine après') === FALSE) {
			return;
		}

		$eProducer = $review['cProducer']->first();

		$this->assertEquals($startAt, $eProducer['firstAt'], 'le producteur arrivé et parti dans la période ne dit pas sa première distribution');
		$this->assertEquals($endAt, $eProducer['lastAt'], 'le producteur arrivé et parti dans la période ne dit pas sa dernière distribution');

	}

	/**
	 * Un producteur qui n'a tenu qu'une date, au milieu de celles de l'AMAP, la porte comme première et comme
	 * dernière : sa saison d'une semaine, entre deux dates tenues sans lui.
	 */
	public function testAProducerWithASingleDateSaysItOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 1, privatePrice: 12.5);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);
		$this->features($eStructureAmap, []);

		$date = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$before = new \DateTimeImmutable($date)->modify('-1 week')->format('Y-m-d');
		$later = new \DateTimeImmutable($date)->modify('+1 week')->format('Y-m-d');

		$this->dates($eStructureAmap, [$before, $later]);

		$this->setClock(new \DateTimeImmutable($later)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		ProducerLib::archive($this->producer($eContract));

		$review = ReviewLib::get($eStructureAmap, $before, $later);

		if($this->assertDecorPresent($review['distributions'] === 3, 'la seule date du producteur entre deux dates de l\'AMAP tenues sans lui') === FALSE) {
			return;
		}

		$eProducer = $review['cProducer']->first();

		$this->assertEquals($date, $eProducer['firstAt'], 'le producteur d\'une seule date ne dit pas sa première distribution');
		$this->assertEquals($date, $eProducer['lastAt'], 'le producteur d\'une seule date ne dit pas sa dernière distribution');

	}

	/**
	 * Un producteur qui n'a tenu qu'une date dans la période la compte seule même quand elle borne la période
	 * de l'AMAP : sa saison de deux semaines, une date de l'AMAP tenue sans lui la semaine d'avant, une autre la
	 * semaine d'après. Sur la période qui finit à sa première date, elle est la dernière de l'AMAP et il n'a que
	 * sa première ; sur celle qui commence à sa seconde, elle est la première de l'AMAP et il n'a que sa dernière.
	 * Sa date hors de la période ne compte pas. Sur la période de sa seule première date, que l'AMAP n'a tenue
	 * qu'avec lui, il n'arrive ni ne part.
	 */
	public function testAProducerWithASingleDateAtAnEdgeSaysItOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 2, privatePrice: 12.5);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);
		$this->features($eStructureAmap, []);

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$before = new \DateTimeImmutable($first)->modify('-1 week')->format('Y-m-d');
		$later = new \DateTimeImmutable($second)->modify('+1 week')->format('Y-m-d');

		$this->dates($eStructureAmap, [$before, $later]);

		$this->setClock(new \DateTimeImmutable($later)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		ProducerLib::archive($this->producer($eContract));

		foreach([
			'la dernière de l\'AMAP' => [$before, $first, $first, NULL],
			'la première de l\'AMAP' => [$second, $later, NULL, $second],
		] as $edge => [$startAt, $endAt, $firstAt, $lastAt]) {

			$review = ReviewLib::get($eStructureAmap, $startAt, $endAt);

			if($this->assertDecorPresent($review['distributions'] === 2, 'la seule date du producteur, '.$edge.' sur la période') === FALSE) {
				return;
			}

			$eProducer = $review['cProducer']->first();

			$this->assertEquals(1, $eProducer['distributions'], 'le producteur ne compte pas sa seule date, '.$edge);
			$this->assertEquals($firstAt, $eProducer['firstAt'], 'la première distribution du producteur d\'une seule date, '.$edge);
			$this->assertEquals($lastAt, $eProducer['lastAt'], 'la dernière distribution du producteur d\'une seule date, '.$edge);

		}

		$review = ReviewLib::get($eStructureAmap, $first, $first);

		if($this->assertDecorPresent($review['distributions'] === 1, 'une période qui ne porte que la première date du producteur') === FALSE) {
			return;
		}

		$eProducer = $review['cProducer']->first();

		$this->assertEquals(1, $eProducer['distributions'], 'le producteur ne compte pas sa seule date d\'une période d\'une date');
		$this->assertEquals(NULL, $eProducer['firstAt'], 'le producteur arrive sur une période d\'une seule date');
		$this->assertEquals(NULL, $eProducer['lastAt'], 'le producteur part sur une période d\'une seule date');

	}

	/** Le montant est la colonne « Sur la période » de l'export : la part de huit dates sur neuf. */
	public function testTheAmountIsThePeriodShareOfTheExport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $cDistributionAfter] = $this->closeScene('Camille', weeksAfter: [14]);
		$this->features($this->sceneAmap, []);

		$this->setClock($this->after($cDistributionAfter));

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(100.0, $review['amount'], 'le montant n\'est pas la part de la période');
		$this->assertEquals(100.0, $review['cProducer']->first()['amount'], 'le montant du producteur n\'est pas la part de ses contrats');

	}

	/** Avec la fonction Adhésions, l'adhésion date l'arrivée, le départ et l'ancienneté. */
	public function testMembershipsDateMovementsAndSeniority(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');
		$eSubscriptionNoe = $this->engageOther($eContract, $cDistribution, 'Noe');
		$this->features($this->sceneAmap, ['membership']);

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$this->setClock($this->after($cDistribution));

		$yearsBefore = fn(int $years) => new \DateTimeImmutable($endAt)->modify('-'.$years.' years -1 day')->format('Y-m-d');

		// Camille adhère depuis cinq ans, Léa depuis deux ans et n'a pas renouvelé, Noé arrive dans la période.
		$this->membership($eSubscriptionCamille['customer'], $yearsBefore(5), $yearsBefore(4));
		$this->membership($eSubscriptionCamille['customer'], $yearsBefore(1), new \DateTimeImmutable($endAt)->modify('+6 months')->format('Y-m-d'));
		$this->membership($eSubscriptionLea['customer'], $yearsBefore(2), $this->getDeliveryDate($this->nth($cDistribution, 4)));
		$this->membership($eSubscriptionNoe['customer'], $startAt, new \DateTimeImmutable($endAt)->modify('+1 year')->format('Y-m-d'));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(1, $review['customersNew'], 'seule Noé arrive dans la période');
		$this->assertEquals(1, $review['customersLeft'], 'l\'adhésion de Léa, finie dans la période, ne compte pas comme non renouvelée');
		$this->assertEquals([1, 1, 1], $review['seniority'], 'l\'ancienneté ne part pas de la première adhésion');

	}

	/**
	 * Le compteur des adhérents compte ceux de la période, et non les seuls servis. Sur les trois premières dates,
	 * Camille est servie, Léa et Noé ont signé mais ne retiennent que les quatre dernières, Noé résiliant au dernier
	 * jour de la période, Hugo n'a qu'un brouillon et Rose n'a rien souscrit. Sans la fonction Adhésions, la souscription
	 * fait l'adhérent, résiliée comprise ; avec elle, l'adhésion s'y ajoute : Noé, dont l'adhésion a fini avant la
	 * période, reste adhérent par sa souscription, Hugo, au brouillon et à l'adhésion annulée, ne l'est pas, et Rose
	 * l'est sans contrat. Rose, sans commande, tient la permanence de la charte.
	 */
	public function testTheCounterCountsMembersOfThePeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		$kept = array_slice($cDistribution->getIds(), 4);
		$eSubscriptionLea = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Lea'), $this->sceneProduct, $this->scenePoint, $cDistribution, $kept);
		$eSubscriptionNoe = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Noe'), $this->sceneProduct, $this->scenePoint, $cDistribution, $kept);
		$eCustomerHugo = $this->customer($this->sceneAmap, 'Hugo');
		$this->subscribe($this->sceneAmap, $eContract, $this->post($eContract, $eCustomerHugo, $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));
		$eCustomerRose = $this->customer($this->sceneAmap, 'Rose');

		$startAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 2));

		$this->connect($this->userProducer);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionNoe['id'], Subscription::getSelection()), [
			'endAt' => $endAt,
			'canceledReason' => 'zzTest bilan'
		]);

		$this->connect(self::USER);

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscriptionNoe['id'], ['status'])['status'], 'décor : la souscription de Noé n\'est pas résiliée');

		$this->setClock($this->after($cDistribution));

		$this->features($this->sceneAmap, []);
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(1, $review['customers'], 'décor : seule Camille est servie sur les trois premières dates');
		$this->assertEquals(3, $review['members'], 'sans Adhésions, les trois souscriptions de la période, celle de Noé résiliée, ne font pas trois adhérents, ou le brouillon d\'Hugo en fait un');
		$this->assertEquals([3, 0, 0, 0], $review['contractsByCustomer'], 'les contrats par adhérent ne comptent pas le contrat signé de chacun des trois');
		$this->assertMembersBound($review, 'sans Adhésions');

		// La semaine qui précède le contrat et celle qui le suit, aucune souscription n'a de jour commun avec la période.
		$contractDay = fn(string $date, string $days) => new \DateTimeImmutable($date)->modify($days.' days')->format('Y-m-d');

		$this->assertEquals(0, ReviewLib::get($this->sceneAmap, $contractDay($eContract['startAt'], '-7'), $contractDay($eContract['startAt'], '-1'))['members'], 'une souscription compte sur une semaine avant son premier jour');

		$this->setClock($contractDay($eContract['endAt'], '+10').' 10:00:00');
		$this->assertEquals(0, ReviewLib::get($this->sceneAmap, $contractDay($eContract['endAt'], '+1'), $contractDay($eContract['endAt'], '+7'))['members'], 'une souscription compte sur une semaine après son dernier jour');
		$this->setClock($this->after($cDistribution));

		$yearAfter = new \DateTimeImmutable($endAt)->modify('+1 year')->format('Y-m-d');
		$this->membership($eSubscriptionCamille['customer'], $startAt, $yearAfter);
		$this->membership($eSubscriptionLea['customer'], $startAt, $yearAfter);
		$this->membership($eCustomerRose, $endAt, $yearAfter);
		$this->membership($eSubscriptionNoe['customer'], new \DateTimeImmutable($startAt)->modify('-1 year')->format('Y-m-d'), new \DateTimeImmutable($startAt)->modify('-1 day')->format('Y-m-d'));
		$this->membership($eCustomerHugo, $startAt, $yearAfter);

		$eMembershipHugo = Membership::model()
			->select(Membership::getSelection())
			->whereAmap($this->sceneAmap)
			->whereCustomer($eCustomerHugo)
			->get();

		// Le geste « Supprimer » du bureau, qui passe l'adhésion annulée.
		MembershipLib::delete($eMembershipHugo);

		$this->features($this->sceneAmap, ['membership', 'duties', 'charter']);

		$eConfiguration = ConfigurationLib::readByStructure($this->sceneAmap);
		$eConfiguration['dutiesRequired'] = 1;
		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);
		$this->forgetSeed();

		$this->volunteer($this->nth($cDistribution, 1), $eCustomerRose);

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(1, $review['customers'], 'avec Adhésions, les servis ne sont plus Camille seule');
		$this->assertEquals(['held' => 1, 'required' => 1, 'fulfilled' => 1, 'exempt' => 0, 'liable' => 4], $review['duties'], 'la permanence de Rose, adhérente sans commande, ne compte pas parmi celles des adhérents de la période');
		$this->assertEquals(4, $review['members'], 'avec Adhésions, Camille, Léa, Noé et Rose ne font pas quatre adhérents, ou Hugo en fait un');
		$this->assertEquals([3, 0, 0, 1], $review['contractsByCustomer'], 'Rose, adhérente sans contrat, ne tombe pas dans la tranche « Aucun contrat »');
		$this->assertMembersBound($review, 'avec Adhésions');

	}

	/**
	 * Avec la fonction Adhésions, un souscripteur servi sans adhésion reste un adhérent de la période : sans aucune
	 * adhésion (12028 en dev), puis quand une seule des deux servies en a une (10115), le compteur ne passe jamais
	 * sous les servis ni sous la barre d'un contrat.
	 */
	public function testServedSubscribersWithoutMembershipAreMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$this->engageOther($eContract, $cDistribution, 'Lea');
		$this->features($this->sceneAmap, ['membership']);

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$this->setClock($this->after($cDistribution));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(2, $review['customers'], 'décor : Camille et Léa ne sont pas servies');
		$this->assertEquals(2, $review['members'], 'sans aucune adhésion, les deux servies ne sont pas deux adhérentes');
		$this->assertEquals([2, 0, 0, 0], $review['contractsByCustomer'], 'les deux servies n\'ont pas chacune leur contrat');
		$this->assertMembersBound($review, 'sans aucune adhésion');

		// Camille adhère depuis cinq ans, Rose depuis le premier jour de la période.
		$this->membership($eSubscriptionCamille['customer'], new \DateTimeImmutable($endAt)->modify('-5 years')->format('Y-m-d'), new \DateTimeImmutable($endAt)->modify('+1 year')->format('Y-m-d'));
		$this->membership($this->customer($this->sceneAmap, 'Rose'), $startAt, new \DateTimeImmutable($endAt)->modify('+1 year')->format('Y-m-d'));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(3, $review['members'], 'Camille, adhérente, Léa, servie sans adhésion, et Rose, adhérente sans contrat, ne font pas trois adhérentes');
		$this->assertEquals([2, 0, 0, 1], $review['contractsByCustomer'], 'Rose ne tombe pas seule dans « Aucun contrat »');
		$this->assertEquals([2, 0, 1], $review['seniority'], 'Léa, sans adhésion, ne se date pas par sa souscription, ou Camille et Rose par leur adhésion');
		$this->assertMembersBound($review, 'une adhésion sur deux servies');

	}

	/** Les permanences tenues aux dates de la période, et qui a tenu celles de la charte. */
	public function testTheDutiesCountAgainstTheCharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');
		$this->features($this->sceneAmap, ['duties', 'charter']);

		$eConfiguration = ConfigurationLib::readByStructure($this->sceneAmap);
		$eConfiguration['dutiesRequired'] = 2;
		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);
		$this->forgetSeed();

		$this->volunteer($this->nth($cDistribution, 0), $eSubscriptionCamille['customer']);
		$this->volunteer($this->nth($cDistribution, 3), $eSubscriptionCamille['customer']);
		$this->volunteer($this->nth($cDistribution, 5), $eSubscriptionLea['customer']);

		$this->setClock($this->after($cDistribution));

		[$startAt, $endAt] = $this->bounds($cDistribution);
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => 2, 'fulfilled' => 1, 'exempt' => 0, 'liable' => 2], $review['duties'], 'les permanences ou celles de la charte ne se comptent pas');

		// Une période qui s'arrête avant la seconde permanence de Camille ne la compte pas.
		$review = ReviewLib::get($this->sceneAmap, $startAt, $this->getDeliveryDate($this->nth($cDistribution, 2)));

		$this->assertEquals(['held' => 1, 'required' => 2, 'fulfilled' => 0, 'exempt' => 0, 'liable' => 2], $review['duties'], 'les permanences se comptent hors de la période');

		// La part due est un engagement de la charte : éteinte par son interrupteur, le bilan compte les
		// permanences tenues sans part due ; rallumée, la même part revient.
		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFeatures', ['amap' => $this->sceneAmap['id'], 'feature' => 'charter', 'value' => '0']), 'la charte ne s\'éteint pas');
		$this->forgetSeed();

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => NULL, 'fulfilled' => 0, 'exempt' => 0, 'liable' => 2], $review['duties'], 'charte éteinte, le bilan compte encore la part due');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFeatures', ['amap' => $this->sceneAmap['id'], 'feature' => 'charter', 'value' => '1']), 'la charte ne se rallume pas');
		$this->forgetSeed();

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => 2, 'fulfilled' => 1, 'exempt' => 0, 'liable' => 2], $review['duties'], 'charte rallumée, le bilan ne retrouve pas la part due');

	}

	/**
	 * Un adhérent que le bureau dispense sort des adhérents qui doivent les permanences de la charte, et de ceux
	 * qui les ont tenues ; ses permanences tenues comptent encore parmi celles de la période. Sans nombre fixé par
	 * la charte, rien ne se compte contre personne, et la dispense non plus.
	 */
	public function testTheExemptLeaveTheCharterCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');
		$this->features($this->sceneAmap, ['duties', 'charter']);

		$eConfiguration = ConfigurationLib::readByStructure($this->sceneAmap);
		$eConfiguration['dutiesRequired'] = 2;
		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);
		$this->forgetSeed();

		$this->volunteer($this->nth($cDistribution, 0), $eSubscriptionCamille['customer']);
		$this->volunteer($this->nth($cDistribution, 3), $eSubscriptionCamille['customer']);
		$this->volunteer($this->nth($cDistribution, 5), $eSubscriptionLea['customer']);

		$this->setClock($this->after($cDistribution));

		[$startAt, $endAt] = $this->bounds($cDistribution);

		DutyExemptionLib::exempt($eSubscriptionLea['customer']);

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => 2, 'fulfilled' => 1, 'exempt' => 1, 'liable' => 1], $review['duties'], 'Léa, dispensée, compte encore parmi les adhérents qui doivent les permanences');

		DutyExemptionLib::exempt($eSubscriptionCamille['customer']);

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => 2, 'fulfilled' => 0, 'exempt' => 2, 'liable' => 0], $review['duties'], 'Camille, dispensée, compte encore parmi celles qui ont tenu la charte');

		$eConfiguration['dutiesRequired'] = NULL;
		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);
		$this->forgetSeed();

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(['held' => 3, 'required' => NULL, 'fulfilled' => 0, 'exempt' => 0, 'liable' => 2], $review['duties'], 'sans nombre fixé par la charte, le bilan compte des dispensés');

	}

	/** Une commande partagée et la liste d'attente à la fin de la période, quittée ensuite. */
	public function testSharedOrdersAndWaitingList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$this->features($this->sceneAmap, []);

		$eSubscriptionCamille['customerSecond'] = $this->customer($this->sceneAmap, 'Theo');
		SubscriptionLib::update($eSubscriptionCamille, ['customerSecond']);

		[$startAt, $endAt] = $this->bounds($cDistribution);

		// Inès attend encore et Rose quitte la liste le lendemain de la période. Jules et Hugo l'ont quittée
		// avant la fin, Lou s'y inscrit le lendemain.
		$this->waiting($eContract, $this->customer($this->sceneAmap, 'Ines'), $startAt.' 09:00:00', NULL);
		$this->waiting($eContract, $this->customer($this->sceneAmap, 'Jules'), $startAt.' 09:00:00', $startAt.' 18:00:00');
		$this->waiting($eContract, $this->customer($this->sceneAmap, 'Hugo'), $startAt.' 09:00:00', $endAt.' 08:00:00');
		$this->waiting($eContract, $this->customer($this->sceneAmap, 'Lou'), new \DateTimeImmutable($endAt)->modify('+1 day')->format('Y-m-d').' 09:00:00', NULL);
		$this->waiting($eContract, $this->customer($this->sceneAmap, 'Rose'), $startAt.' 09:00:00', new \DateTimeImmutable($endAt)->modify('+1 day')->format('Y-m-d').' 18:00:00');

		$this->setClock($this->after($cDistribution));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(1, $review['shared'], 'la commande partagée entre deux adhérents n\'est pas comptée');
		$this->assertEquals(1, $review['customers'], 'le second adhérent compte comme un adhérent servi');
		$this->assertEquals(2, $review['waiting'], 'la liste d\'attente au dernier jour ne compte pas Inès et Rose');

	}

	public function testTheRanksHaveTheirBounds(): void {

		$this->assertEquals([3, 0, 1, 1, 2, 2], array_map(ReviewLib::getContractsRank(...), [0, 1, 2, 3, 4, 7]), 'les tranches des contrats ne sont pas 1, 2 ou 3, 4 et plus, puis aucun');

		$this->assertEquals(0, ReviewLib::getSeniorityRank('2025-12-02', '2026-12-01'), 'moins d\'un an n\'est pas la première année');
		$this->assertEquals(1, ReviewLib::getSeniorityRank('2025-12-01', '2026-12-01'), 'un an tout juste reste en première année');
		$this->assertEquals(1, ReviewLib::getSeniorityRank('2022-12-02', '2026-12-01'), 'moins de quatre ans n\'est pas dans « 2 à 4 ans »');
		$this->assertEquals(2, ReviewLib::getSeniorityRank('2022-12-01', '2026-12-01'), 'quatre ans tout juste n\'est pas dans « 5 ans et plus »');

		$this->assertEquals(['2025-11', '2025-12', '2026-01'], ReviewLib::getMonths('2025-11-30', '2026-01-01'), 'les mois ne passent pas l\'année');

	}

	public function testOnlyTheBureauOpensThePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');
		$this->features($this->sceneAmap, []);

		$this->setClock($this->after($cDistribution));

		[$startAt, $endAt] = $this->bounds($cDistribution);

		$this->connect(self::USER);

		$this->assertTrue($this->executePageAction('ferme/'.$this->sceneAmap['id'].'/bilan', [], 'GET') instanceof \ViewAction, 'le bureau n\'ouvre pas le bilan');
		$this->assertTrue($this->executePageAction('ferme/'.$this->sceneAmap['id'].'/bilan', ['startAt' => $endAt, 'endAt' => $startAt], 'GET') instanceof \NotExpectedAction, 'une adresse aux bornes inversées ouvre le bilan');
		$this->assertTrue($this->executePageAction('amap/review:pdf', ['id' => $this->sceneAmap['id'], 'startAt' => $endAt, 'endAt' => $startAt], 'GET') instanceof \NotExpectedAction, 'une adresse aux bornes inversées fait signer le PDF');

		$this->connect($this->userProducer);

		$this->assertTrue($this->executePageAction('ferme/'.$this->sceneAmap['id'].'/bilan', [], 'GET') instanceof \NotAllowedAction, 'le producteur ouvre le bilan du bureau');
		$this->assertTrue($this->executePageAction('amap/review:period', ['id' => $this->sceneAmap['id']], 'GET') instanceof \NotAllowedAction, 'le producteur ouvre le panneau de la période');
		$this->assertTrue($this->executePageAction('amap/review:pdf', ['id' => $this->sceneAmap['id']], 'GET') instanceof \NotAllowedAction, 'le producteur télécharge le PDF du bureau');

	}

	/**
	 * Un panier reporté après la fin que la résiliation pose sert dans la période une souscription qui n'y a plus aucun
	 * jour : sa titulaire est adhérente de la période, avec ce contrat, qu'elle ait une adhésion ou non.
	 */
	public function testAPostponedBasketMakesItsHolderAMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');

		DistributionHolderLib::postponeDelivery($this->readHolder($eContract, $this->nth($cDistribution, 2)), ['postponedTo' => $this->nth($cDistribution, 5)['id']], 'producer');

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionLea['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest bilan'
		]);

		$this->connect(self::USER);

		$startAt = $this->getDeliveryDate($this->nth($cDistribution, 3));
		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 6));

		$this->setClock($this->after($cDistribution));

		$this->features($this->sceneAmap, []);
		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals(2, $review['customers'], 'décor : Léa ne reçoit pas son panier reporté dans la période');
		$this->assertEquals(2, $review['members'], 'Léa, servie par un report après sa résiliation, ne compte pas parmi les adhérents');
		$this->assertMembersBound($review, 'panier reporté sans Adhésions');

		$this->features($this->sceneAmap, ['membership']);
		$this->membership($eSubscriptionLea['customer'], $startAt, new \DateTimeImmutable($endAt)->modify('+1 year')->format('Y-m-d'));

		$review = ReviewLib::get($this->sceneAmap, $startAt, $endAt);

		$this->assertEquals([2, 0, 0, 0], $review['contractsByCustomer'], 'Léa, adhérente servie par un report, tombe dans « Aucun contrat »');
		$this->assertMembersBound($review, 'panier reporté avec Adhésions');

	}

	/** La livraison telle que le panneau du producteur la lit, comme dans `DistributionHolderPostponeTest`. */
	private function readHolder(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$action = $this->executePageAction('amap/index:postponeDelivery', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

	}

	/**
	 * Le compteur des adhérents borne ce qui en dépend : aucun servi ni aucune barre de « Adhérents par contrat » ne le
	 * dépasse, et l'ancienneté comme les contrats par adhérent le totalisent.
	 */
	private function assertMembersBound(array $review, string $label): void {

		$this->assertTrue($review['customers'] <= $review['members'], $label.' : plus d\'adhérents servis ('.$review['customers'].') que d\'adhérents ('.$review['members'].')');

		foreach($review['customersByContract'] as [$name, $customers]) {
			$this->assertTrue($customers <= $review['members'], $label.' : la barre de '.$name.' ('.$customers.') dépasse le compteur ('.$review['members'].')');
		}

		$this->assertEquals([$review['members'], $review['members']], [array_sum($review['seniority']), array_sum($review['contractsByCustomer'])], $label.' : l\'ancienneté ou les contrats par adhérent ne tombent pas sur le compteur');

	}

	/** La première et la dernière date de la saison du décor. */
	private function bounds(\Collection $cDistribution): array {
		return [
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		];
	}

	/** Les fonctionnalités de l'AMAP, posées sans l'interrupteur, comme `DutyFixtureTest::features()`. */
	private function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	/** Une adhésion sans cotisation sur ces dates, écrite par le Lib comme dans `ContractRenewInvitationTest`. */
	private function membership(\selling\Customer $eCustomer, string $startAt, string $endAt): void {

		MembershipLib::create(new Membership([
			'amap' => $this->sceneAmap,
			'customer' => $eCustomer,
			'eConfiguration' => ConfigurationLib::readByStructure($this->sceneAmap),
			'amount' => NULL,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'status' => ($endAt < \Clock::date()) ? Membership::EXPIRED : Membership::VALID,
			'source' => Membership::OFFICE
		]));

	}

	/** Un poste de permanence à cette date, que l'adhérent prend. */
	private function volunteer(Distribution $eDistribution, \selling\Customer $eCustomer): void {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest bilan',
			'places' => 1
		]);

		DutyLib::create($eDuty);

		$eVolunteer = VolunteerLib::getNew(DutyLib::getById($eDuty['id']));
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	/** Une ligne de la liste d'attente, entrée et sortie à ces heures. */
	private function waiting(Contract $eContract, \selling\Customer $eCustomer, string $listedAt, ?string $leftAt): void {

		$eContractWaiting = new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomer,
			'membershipRequest' => new MembershipRequest(),
			'status' => ($leftAt === NULL) ? ContractWaiting::LISTED : ContractWaiting::LEFT,
			'listedAt' => $listedAt,
			'offeredUntil' => NULL,
			'createdBy' => new \user\User(),
			'leftAt' => $leftAt
		]);

		ContractWaiting::model()->insert($eContractWaiting);

	}

}
?>
