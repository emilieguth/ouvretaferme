<?php
namespace amap;

/**
 * La commande par date face à une AMAP dont les commandes ferment après le début de la
 * distribution : fermeture le jour même à 23:00, créneau de la date à 17:30.
 *
 * Ce qui s'y prouve, l'heure figée par `setClock()` :
 * 1. l'adhérente commande jusqu'au début du créneau et plus après : la case postée à 16:00 s'écrit,
 *    celle de 20:00 est refusée, celle de 23:01 l'est déjà par la fermeture de l'AMAP ;
 * 2. rien n'est dû sans être servi : la tâche des ventes, jouée par `SaleLib::createDue()` aux heures
 *    piles où la crontab la lance (`main/main/conf/crontab/prod:12`, `page/cron/sale.p.php`), fait
 *    naître la vente de la date, qui porte la quantité de la case, et le montant de la souscription
 *    ne compte rien de plus que ce que la vente sert ;
 * 3. une case postée avant le créneau est servie par la tâche de l'heure suivante ;
 * 4. témoin : la même scène dont les commandes ferment à 12:00 est servie par la tâche de 13:00 ;
 * 5. témoin : la tâche qui lit l'heure une seconde après 23:00 sert la date, la fermeture étant due
 *    à 23:00:01 (`SaleLib::getDueAt()`) ;
 * 6. le créneau qui borne est le plus tôt des points de la date, pas celui des points que le
 *    producteur sert : la grille de l'adhérente et la fiche du producteur disent la même heure ;
 * 7. une date sans fermeture des commandes est bornée par le créneau, et son producteur ne crée sa
 *    vente qu'une seconde après le début de la distribution ;
 * 8. une date dont aucun point n'est plus actif reste bornée par le créneau que la distribution pose.
 *
 * Décor : `SubscriptionFixtureTest`. La fermeture des commandes se pose par le formulaire de l'AMAP
 * (`configure()`, redéfinie ici), avant la saison, qui date alors elle-même ses fermetures ; le
 * créneau par la route `amap/distribution:doUpdate`.
 *
 * Lancement : dev/test package=amap file=SubscriptionOrderAfterSlot
 */
class SubscriptionOrderAfterSlotTest extends SubscriptionFixtureTest {

	/** Le prix de la formule : les montants attendus s'écrivent en nombres du décor. */
	const PRICE = 3.5;

	const SLOT_START = '17:30';
	const SLOT_END = '19:00';

	/** Le créneau du second point de `slotScene()`, quand la date tient son heure de ses points. */
	const SLOT_START_LATE = '18:30';
	const SLOT_END_LATE = '20:00';

	/**
	 * L'heure de fermeture des commandes de l'AMAP, le jour même de la distribution, lue par
	 * `configure()`.
	 */
	private string $orderEndTime = '23:00';

	/** L'adhérente qui commande par son propre compte, dans `slotScene()`. */
	private int $userMember;

	public function testTheMemberOrdersUntilTheSlotStarts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00');

		if($scene === NULL) {
			return;
		}

		[, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 16:00:00');

		$this->assertEquals([\ViewAction::class, NULL], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1'), 'la case postée à 16:00, avant le créneau, est refusée');
		$this->assertEquals(1.0, $this->ordered($eSubscription, $eDistribution, $eProduct), 'la case postée à 16:00 n\'est pas écrite');

		$this->setClock($day.' 20:00:00');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertEquals([$eDistribution['id'] => SubscriptionDistributionProductLib::CLOSED_ORDERS], $eSubscriptionRead['closed'], 'à 20:00, la fiche de l\'adhérente présente encore la date distribuée à 17:30 parmi celles qui se commandent');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2'), 'l\'adhérente commande à 20:00 sur une date distribuée à 17:30');
		$this->assertEquals(1.0, $this->ordered($eSubscription, $eDistribution, $eProduct), 'la case postée à 20:00, après le créneau, est écrite');

		$this->setClock($day.' 23:01:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '3'), 'la fermeture de l\'AMAP à 23:00 ne refuse plus la case postée à 23:01');
		$this->assertTrue($this->ordered($eSubscription, $eDistribution, $eProduct) !== 3.0, 'la case postée à 23:01 est écrite');

	}

	public function testNothingIsDueWithoutBeingServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00');

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, $dayAfter] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 16:00:00');
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1');

		// Le sort de cette case est jugé par `testTheMemberOrdersUntilTheSlotStarts()` : ici ne compte
		// que ce que la base porte ensuite, écrite ou refusée.
		$this->setClock($day.' 20:00:00');
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2');

		$this->assertEquals([0.0, 0.0], $this->served($eSubscription, $eDistribution), 'une vente sert la date avant tout passage de la tâche');

		foreach([$day.' 21:00:00', $day.' 22:00:00', $day.' 23:00:00', $dayAfter.' 00:00:00', $dayAfter.' 01:00:00'] as $datetime) {
			$this->runSaleTask($eStructureAmap, $datetime);
		}

		$ordered = $this->ordered($eSubscription, $eDistribution, $eProduct);
		[$numberServed, $priceServed] = $this->served($eSubscription, $eDistribution);

		$this->assertEquals($ordered, $numberServed, 'la tâche des ventes, passée à 21:00, 22:00, 23:00, 00:00 et 01:00, ne sert pas la quantité que la case porte');

		// La date suivante, une semaine plus tard, porte une case à 3,50 € dont la vente n'est pas encore due.
		$this->assertEquals(round(self::PRICE + $priceServed, 2), $this->amountDue($eSubscription), 'le montant de la souscription compte une case qu\'aucune vente ne sert');
		$this->assertEquals(round(self::PRICE + $priceServed, 2), $this->amountScheduled($eSubscription), 'les échéances de la souscription comptent une case qu\'aucune vente ne sert');

	}

	public function testACellPostedBeforeTheSlotIsServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00');

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, $dayAfter] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 16:00:00');

		$this->assertEquals([\ViewAction::class, NULL], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1'), 'la case postée à 16:00, avant le créneau, est refusée');

		$this->runSaleTask($eStructureAmap, $day.' 17:00:00');

		$this->assertEquals([0.0, 0.0], $this->served($eSubscription, $eDistribution), 'la tâche de 17:00 fait naître la vente avant le créneau, quand l\'adhérente commande encore');

		$this->runSaleTask($eStructureAmap, $day.' 18:00:00');

		$this->assertEquals([1.0, self::PRICE], $this->served($eSubscription, $eDistribution), 'la tâche de 18:00, la première après le créneau de 17:30, ne sert pas la case postée à 16:00');

		foreach([$day.' 19:00:00', $day.' 20:00:00', $day.' 21:00:00', $day.' 22:00:00', $day.' 23:00:00', $dayAfter.' 00:00:00', $dayAfter.' 01:00:00'] as $datetime) {
			$this->runSaleTask($eStructureAmap, $datetime);
		}

		$this->assertEquals([1.0, self::PRICE], $this->served($eSubscription, $eDistribution), 'aucun passage de la tâche, de 19:00 à 01:00 le lendemain, ne sert la case postée à 16:00');

	}

	/**
	 * Témoin de la tâche telle que ce fichier la joue : les commandes fermant à 12:00, avant le
	 * créneau, la vente naît au passage de 13:00 et porte la case. Sa mutation est la scène elle-même :
	 * la fermeture passée à 23:00, les deux dernières assertions rougissent, et la tâche jouée à 12:00:01
	 * au lieu de 12:00:00 fait rougir celle d'avant.
	 */
	public function testTheTaskServesADateWhoseOrdersCloseBeforeTheSlot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('12:00');

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 11:00:00');

		$this->assertEquals([\ViewAction::class, NULL], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2'), 'la case postée à 11:00, avant la fermeture de 12:00, est refusée');

		$this->runSaleTask($eStructureAmap, $day.' 12:00:00');

		$this->assertEquals([0.0, 0.0], $this->served($eSubscription, $eDistribution), 'la tâche de 12:00 fait naître la vente à la seconde où les commandes ferment');

		$this->runSaleTask($eStructureAmap, $day.' 13:00:00');

		[$numberServed, $priceServed] = $this->served($eSubscription, $eDistribution);

		$this->assertEquals([2.0, round(2 * self::PRICE, 2)], [$numberServed, $priceServed], 'la tâche de 13:00 ne sert pas la date dont les commandes ont fermé à 12:00');
		$this->assertEquals(round(self::PRICE + $priceServed, 2), $this->amountDue($eSubscription), 'le montant de la souscription compte une case qu\'aucune vente ne sert');

	}

	/**
	 * Témoin de la borne : la vente est due une seconde après la fermeture (`SaleLib::getDueAt()`),
	 * donc la tâche lancée à 23:00 qui lirait l'heure à 23:00:01 sert la date, là où celle qui la lit
	 * à 23:00:00 la laisse (`testNothingIsDueWithoutBeingServed()`). Sa mutation est l'heure du
	 * passage : jouée à 23:00:00, l'assertion rougit.
	 */
	public function testTheTaskReadingTheHourOneSecondLateServesTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00');

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 16:00:00');
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1');

		$this->setClock($day.' 20:00:00');
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2');

		$this->runSaleTask($eStructureAmap, $day.' 23:00:01');

		$this->assertEquals($this->ordered($eSubscription, $eDistribution, $eProduct), $this->served($eSubscription, $eDistribution)[0], 'la tâche qui lit 23:00:01 ne sert pas la quantité que la case porte');

	}

	/**
	 * La date n'a pas de créneau à elle et tient son heure de ses deux points, 17:30 et 18:30.
	 * L'adhérente retire au second : sa grille et la fiche du producteur disent quand même 17:30.
	 * L'heure attendue s'écrit en clair, pour qu'une borne lue sur le seul point de l'adhérente
	 * rougisse l'égalité.
	 */
	public function testTheEarliestPointOfTheDateBoundsEveryReader(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00', slotOnPoints: TRUE);

		if($scene === NULL) {
			return;
		}

		[, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, , $eContract] = $scene;

		$this->setClock($day.' 16:00:00');

		// Une date où personne n'est engagé n'a pas de date limite sur la fiche du producteur.
		$this->connect($this->userMember);
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1');
		$this->connect($this->userProducer);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertEquals($eDistribution['id'], $eSubscriptionRead['eDistributionOrderNext']['id'], 'à 16:00, la prochaine date qui se commande n\'est pas celle du jour');
		$this->assertEquals($day.' 17:30:00', $eSubscriptionRead['orderUntil'], 'la grille de l\'adhérente n\'annonce pas le créneau le plus tôt de la date');

		$eDistributionDeck = DistributionHolderLib::getHeldDeck($this->producer($eContract), $eDistribution['id']);

		$slots = array_values($eDistributionDeck['cPoint']->makeArray(fn(\shop\Point $ePoint) => substr($ePoint['slotStart'], 0, 5)));
		sort($slots);

		$this->assertEquals([self::SLOT_START, self::SLOT_START_LATE], $slots, 'la fiche du producteur ne porte pas les deux points de la date');
		$this->assertEquals($day.' 17:30:00', $eDistributionDeck['salesDeadline'], 'la date limite de la fiche du producteur n\'est pas le créneau le plus tôt de la date');
		$this->assertEquals($day.' 17:30:00', $eDistributionDeck->getOrderEndAt(), 'la fiche du producteur annonce une autre fin des commandes que la grille de l\'adhérente');
		$this->assertEquals($day.' 17:30:00', $eDistributionDeck['ordersDeadline'], 'la fiche du producteur ferme ses commandes ailleurs qu\'au créneau le plus tôt de la date');
		$this->assertTrue($eDistributionDeck->isOrderOpen(), 'à 16:00, la fiche du producteur dit les commandes fermées');

		$this->setClock($day.' 17:30:01');

		$this->assertTrue($eDistributionDeck->isOrderOpen() === FALSE, 'à 17:30:01, la fiche du producteur dit encore les commandes ouvertes');

	}

	/**
	 * La date n'a pas de fermeture des commandes : le créneau est la seule borne. Avec un délai nul au
	 * contrat, la date limite tombait en fin de jour (`Contract::getOrderDeadline()`) ; sans délai,
	 * il n'y en avait aucune.
	 */
	public function testADateWithoutClosingIsBoundedByItsSlot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene(NULL);

		if($scene === NULL) {
			return;
		}

		[, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, , $eContract] = $scene;

		$this->setClock($day.' 16:00:00');

		$this->assertEquals($day.' 17:30:00', $this->orderUntil($eSubscription), 'sans fermeture ni délai, la grille n\'annonce pas le début du créneau');

		$this->connect($this->userMember);

		$this->assertEquals([\ViewAction::class, NULL], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1'), 'la case postée à 16:00, avant le créneau, est refusée');

		$this->tune($eContract, ['orderDelay' => 0]);

		$this->assertEquals($day.' 17:30:00', $this->orderUntil($eSubscription), 'sans fermeture, un délai nul laisse commander après le début du créneau');

		$this->setClock($day.' 20:00:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2'), 'sans fermeture, l\'adhérente commande à 20:00 sur une date distribuée à 17:30');
		$this->assertEquals(1.0, $this->ordered($eSubscription, $eDistribution, $eProduct), 'la case postée à 20:00, après le créneau, est écrite');

	}

	/**
	 * La date garde son créneau à elle, 17:30, mais n'a plus aucun point actif : le bureau a annulé
	 * toutes les dates de la saison, ce qui seul lui permet de supprimer le point où elles se
	 * retirent (`Point::acceptDelete()`), puis les a rétablies, sans que rien ne remette de point sur
	 * la date. La borne reste le créneau de la distribution et non la fermeture de l'AMAP à 23:00.
	 *
	 * Le bureau agit la veille de la première date, quand le point sert encore des dates à venir : sa
	 * suppression, refusée avant l'annulation, n'est permise que par elle.
	 */
	public function testADateWithoutActivePointKeepsTheSlotOfTheDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene('23:00');

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day] = $scene;

		$this->connect(self::USER);

		$this->setClock(new \DateTimeImmutable($day)->modify('-1 day')->format('Y-m-d').' 10:00:00');

		$ids = ['ids' => DistributionLib::getByAmapBetween($eStructureAmap, $day, new \DateTimeImmutable($day)->modify('+1 year')->format('Y-m-d'))->getIds()];
		$pointIds = DistributionLib::getById($eDistribution['id'])['shopDate']['points'];

		foreach($pointIds as $pointId) {
			$this->assertEquals([\NotExpectedAction::class, 'acceptDelete'], $this->executePage('shop/point:doDelete', ['id' => $pointId]), 'le bureau supprime le point '.$pointId.' où des dates à venir se retirent');
		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', $ids), 'le bureau n\'annule pas les dates de la saison');

		foreach($pointIds as $pointId) {
			$this->assertEquals(\ReloadAction::class, $this->executePage('shop/point:doDelete', ['id' => $pointId])[0], 'le bureau ne supprime pas le point '.$pointId.' des dates annulées');
		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', $ids), 'le bureau ne rétablit pas les dates de la saison');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		\shop\PointLib::applyToDates(new \Collection([$eDistributionRead['shopDate']]));

		if($this->assertDecorPresent(
			$eDistributionRead['status'] === Distribution::ACTIVE and
			$eDistributionRead['shopDate']['cPoint']->notEmpty() and
			$eDistributionRead['shopDate']['cPoint']->contains(fn(\shop\Point $ePoint) => $ePoint->isActive()) === FALSE and
			substr($eDistributionRead['slotStart'], 0, 5) === self::SLOT_START,
			'la première date, rétablie, garde son créneau de '.self::SLOT_START.' et ne porte plus que des points supprimés'
		) === FALSE) {
			return;
		}

		$this->setClock($day.' 16:00:00');

		$this->assertEquals($day.' 17:30:00', $this->orderUntil($eSubscription), 'sans point actif, la grille n\'annonce pas le créneau de la distribution');

		$this->connect($this->userMember);

		$this->setClock($day.' 20:00:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '2'), 'sans point actif, l\'adhérente commande à 20:00 sur une date distribuée à 17:30');

	}

	/**
	 * La même date sans fermeture, une adhérente engagée : le producteur ne crée sa vente qu'une fois
	 * la distribution commencée, la date limite étant comprise jusqu'à sa seconde
	 * (`Distribution::isSalesDeadlineAhead()`).
	 */
	public function testTheProducerWaitsForTheSlotOnADateWithoutClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->slotScene(NULL);

		if($scene === NULL) {
			return;
		}

		[, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, , $eContract] = $scene;

		$this->connect($this->userMember);

		$this->setClock($day.' 16:00:00');
		$this->order($eSubscription, $eProduct, $eDistribution, $eDistributionNext, '1');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$this->setClock($day.' 17:30:00');

		$eDistributionDeck = DistributionHolderLib::getHeldDeck($eProducer, $eDistribution['id']);

		$this->assertEquals([TRUE, $day.' 17:30:00'], [$eDistributionDeck['salesOpen'], $eDistributionDeck['salesDeadline']], 'la date du jour n\'est pas celle dont les ventes se créent, ou sa date limite n\'est pas le début du créneau');
		$this->assertTrue($eDistributionDeck->acceptCreateSales() === FALSE, 'à 17:30:00, le producteur crée déjà la vente d\'une date qui se commande encore');

		$this->setClock($day.' 17:30:01');

		$this->assertTrue(DistributionHolderLib::getHeldDeck($eProducer, $eDistribution['id'])->acceptCreateSales(), 'à 17:30:01, le producteur ne crée toujours pas la vente de la date');

	}

	/**
	 * La fermeture des commandes de l'AMAP le jour même de la distribution, à `$orderEndTime`, posée
	 * par le formulaire des commandes : la saison que `scene()` crée ensuite date ses fermetures
	 * d'après elle, comme dans le produit.
	 */
	protected function configure(\structure\Structure $eStructure): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$fw = new \FailWatch();

		$properties = [...ConfigurationLib::getPropertiesUpdate(), ...ConfigurationLib::getPropertiesWindow()];

		$eConfiguration->build($properties, [
			'day' => Configuration::THURSDAY,
			'orderStartDays' => 3,
			'orderStartTime' => '08:00',
			'orderEndDays' => 0,
			'orderEndTime' => $this->orderEndTime
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('calendrier refusé : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, $properties);

		return $eConfiguration;

	}

	/**
	 * Une commande par date sur trois dates, dont la première se distribue de 17:30 à 19:00 et ferme
	 * ses commandes le jour même à `$orderEndTime`, ou jamais, signée par une adhérente qui a son
	 * compte et ne commande que la deuxième. Rend la première date, la deuxième, le jour de la première
	 * et son lendemain, ou `NULL` quand la scène n'a pas pris, le cas ne prouvant alors rien.
	 *
	 * Le créneau se pose sur la date par la route `amap/distribution:doUpdate`. Avec `$slotOnPoints`,
	 * la date n'en a pas et le tient de ses points : celui du décor à 17:30, un second à 18:30, celui
	 * où l'adhérente retire.
	 *
	 * Sans `$orderEndTime`, la date perd sa fenêtre de commande après la saison (`unwindow()`), et
	 * son créneau reste posé par la route.
	 *
	 * @return array{\structure\Structure, \product\Product, Subscription, Distribution, Distribution, string, string, Contract}|null
	 */
	private function slotScene(?string $orderEndTime, bool $slotOnPoints = FALSE): ?array {

		// La saison ne se pose pas sans fenêtre : la date sans fermeture naît avec celle de 23:00.
		$this->orderEndTime = $orderEndTime ?? '23:00';

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		$ePointLate = new \shop\Point();

		if($slotOnPoints) {

			$eStructureAmap = $this->getStructure($this->amap);

			$this->solePoint($eStructureAmap);
			$ePointLate = $this->place($eStructureAmap, 'zzTest Halle ', 'Place du Marché');

		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		$this->orderByDate($eStructureAmap, $eContract);

		[$eDistribution, $eDistributionNext] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$day = $this->getDeliveryDate($eDistribution);

		$this->connect(self::USER);

		if($slotOnPoints) {

			$this->slot($ePoint, self::SLOT_START.':00', self::SLOT_END.':00');
			$this->slot($ePointLate, self::SLOT_START_LATE.':00', self::SLOT_END_LATE.':00');
			$this->carry($cDistribution, $ePoint, $ePointLate);

			$slot = NULL;

		} else {

			$slot = $this->executePage('amap/distribution:doUpdate', [
				'id' => $eDistribution['id'],
				'deliveryDate' => $day,
				'slotStart' => self::SLOT_START,
				'slotEnd' => self::SLOT_END
			]);

		}

		if($orderEndTime === NULL) {
			$this->unwindow($eDistribution['shopDate']);
		}

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$slotStart = ($eDistributionRead['slotStart'] === NULL) ? NULL : substr($eDistributionRead['slotStart'], 0, 5);

		// Le créneau posté par la route borne la colonne (`DistributionLib::getOrderEndWritten()`) ; celui
		// des points, posé après la saison, la laisse à la fermeture saisie.
		if($orderEndTime === NULL) {
			$orderEndWritten = NULL;
		} else if($slotOnPoints) {
			$orderEndWritten = $day.' '.$orderEndTime.':00';
		} else {
			$orderEndWritten = $day.' '.min($orderEndTime, self::SLOT_START).':00';
		}

		if($this->assertDecorPresent(
			$eDistributionRead['shopDate']['deliveryDate'] === $day and
			$slotStart === ($slotOnPoints ? NULL : self::SLOT_START) and
			$eDistributionRead['shopDate']['orderEndAt'] === $orderEndWritten,
			'la première date se distribue à '.self::SLOT_START.' et ferme ses commandes le jour même à '.($orderEndTime ?? 'aucune heure').' ('.json_encode([$slot, $eDistributionRead['slotStart'], $eDistributionRead['shopDate']['orderEndAt']]).')'
		) === FALSE) {
			return NULL;
		}

		$eUserMember = $this->createMember();
		$this->userMember = $eUserMember['id'];

		$this->connect($this->userProducer);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maëlle', $eUserMember), $slotOnPoints ? $ePointLate : $ePoint, [
			$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
		]);

		return [$eStructureAmap, $eProduct, $eSubscription, $eDistribution, $eDistributionNext, $day, new \DateTimeImmutable($day)->modify('+1 day')->format('Y-m-d'), $eContract];

	}

	/**
	 * La date privée de sa fenêtre de commande, ce que le schéma admet (`orderEndAt: ?datetime`) et
	 * qu'une boutique hors AMAP produit, mais qu'aucun geste de l'AMAP ne laisse : la saison recopie la
	 * fenêtre que toute AMAP porte (`Configuration::ORDER_WINDOW_DEFAULT`) et le décalage d'une date
	 * exige les deux bornes (`Date::orderEndAt.required`). La borne par le créneau a pourtant sa branche pour cette date, et
	 * c'est elle qui s'éprouve.
	 */
	private function unwindow(\shop\Date $eShopDate): void {

		$eShopDate['orderStartAt'] = NULL;
		$eShopDate['orderEndAt'] = NULL;

		// Sans `build()`, qui exigerait les deux bornes sur une date d'AMAP : le décor veut justement
		// la date qu'il refuse, pour la branche de `Distribution::applySlotDeadline()` qui la lit.
		\shop\DateLib::update($eShopDate, ['orderStartAt', 'orderEndAt']);

	}

	/** Un point de plus, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. */
	private function place(\structure\Structure $eStructure, string $name, string $address): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => $name.uniqid(),
			'address' => $address,
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	private function slot(\shop\Point $ePoint, string $slotStart, string $slotEnd): void {

		$ePoint['slotStart'] = $slotStart;
		$ePoint['slotEnd'] = $slotEnd;

		// Sans `build()`, qui jugerait les heures postées contre le type du point : le décor veut ces
		// deux créneaux exactement, et seule la borne qui les lit est éprouvée ici.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

	}

	/** La date limite que la grille de l'adhérente annonce pour la prochaine date qui se commande. */
	private function orderUntil(Subscription $eSubscription): ?string {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		return $eSubscriptionRead['orderUntil'];

	}

	/** La grille rouverte que l'adhérente poste : `$number` sur la première date, la case de la deuxième gardée. */
	private function order(Subscription $eSubscription, \product\Product $eProduct, Distribution $eDistribution, Distribution $eDistributionNext, string $number): array {

		return $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistribution['id'].'_'.$eProduct['id'] => $number,
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]);

	}

	/**
	 * Un passage de la tâche des ventes à cet instant, par ce que la page de cron appelle
	 * (`page/cron/sale.p.php`), sur tout le parc et sans membre connecté. La tâche part d'un processus
	 * neuf, donc d'un cache de `ShareLib::match()` vide, que le lanceur garde d'une méthode à l'autre.
	 */
	private function runSaleTask(\structure\Structure $eStructureAmap, string $datetime): void {

		$this->setClock($datetime);

		\shop\ShareLib::clearCache(\shop\ShopLib::getByAmap($eStructureAmap));

		\user\ConnectionLib::setOnline(new \user\User());

		try {
			SaleLib::createDue();
		} finally {
			$this->connect($this->userMember);
		}

	}

	/**
	 * Ce que les ventes servent à la souscription sur cette date, hors vente annulée : la quantité et
	 * le montant de ses lignes.
	 *
	 * @return array{0: float, 1: float}
	 */
	private function served(Subscription $eSubscription, Distribution $eDistribution): array {

		$cItem = \selling\Item::model()
			->select(['number', 'price'])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->whereStatus('!=', \selling\Sale::CANCELED)
			->getCollection();

		$number = 0.0;
		$price = 0.0;

		foreach($cItem as $eItem) {
			$number += (float)$eItem['number'];
			$price += (float)$eItem['price'];
		}

		return [$number, round($price, 2)];

	}

	/** Le montant que la base porte pour cette commande, lu comme la fiche le lit. */
	private function amountDue(Subscription $eSubscription): float {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

		return $eSubscriptionRead['amountShown'];

	}

	/** La somme des échéances écrites pour cette souscription. */
	private function amountScheduled(Subscription $eSubscription): float {

		$amount = 0.0;

		foreach(SubscriptionPaymentLib::getBySubscription($eSubscription) as $eSubscriptionPayment) {
			$amount += (float)$eSubscriptionPayment['amount'];
		}

		return round($amount, 2);

	}

	/** La quantité écrite sur une date et un produit de la souscription. */
	private function ordered(Subscription $eSubscription, Distribution $eDistribution, \product\Product $eProduct): ?float {

		$eSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select('number')
			->join(SubscriptionDistribution::model(), 'm1.subscriptionDistribution = m2.id')
			->where('m2.subscription', $eSubscription['id'])
			->where('m2.distribution', $eDistribution['id'])
			->where('m1.product', $eProduct['id'])
			->get();

		return $eSubscriptionDistributionProduct->empty() ? NULL : (float)$eSubscriptionDistributionProduct['number'];

	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `SubscriptionOrderTest::createMember()` : `build()` exigerait
		// le mot de passe et sa confirmation de l'inscription, que ce compte de décor n'a pas, lui qui
		// ne se connecte que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Adhérente',
			'email' => 'zztest.commande.apres.creneau@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte de l\'adhérente : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

}
?>
