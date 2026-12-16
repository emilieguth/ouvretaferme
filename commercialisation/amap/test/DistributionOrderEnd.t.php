<?php
namespace amap;

/**
 * La fermeture des commandes que l'AMAP écrit sur la date de boutique (`shop\Date.orderEndAt`), la
 * seule que la boutique lit (`shop\Date::acceptOrder()`) : celle de la configuration, ramenée au début
 * de la distribution quand elle tombe après.
 *
 * Ce qui s'y prouve, l'heure figée par `setClock()`, sur une AMAP qui ferme le jour même à 23:00 et
 * un point de retrait ouvert à 17:30 :
 * 1. la saison posée ferme ses dates à 17:30, et la boutique ne prend plus rien à 17:30:01 ;
 * 2. témoin : une fermeture la veille à 12:00 reste ce qu'elle est ;
 * 3. une date déplacée avec un créneau à 16:00 ferme à 16:00 de son nouveau jour ;
 * 4. un créneau changé sans changer le jour suit le créneau, et revient au point quand il est vidé ;
 *    une fermeture déjà passée ne se réécrit pas, sans quoi un créneau reculé rouvrirait la boutique ;
 * 5. le créneau de plusieurs dates les borne toutes, et un créneau plus tard que la fermeture rend
 *    la fermeture de la configuration ;
 * 6. une date créée sous une autre configuration prend celle du moment au geste de créneau : la
 *    veille à 12:00 devient le jour au créneau, comme le fait déjà le déplacement ;
 * 7. sans fenêtre dans la configuration ni créneau connu, un créneau vidé garde la fermeture de la
 *    colonne, au lieu d'être refusé une fois par date ;
 * 8. le calendrier de la saison décoche le jour même passé le créneau, et la saison se pose sans lui ;
 * 9. un contrat à `orderDelay` ferme la veille à l'heure de la colonne, donc celle du créneau ;
 * 10. boutique en ligne allumée, un créneau qui commence avant l'ouverture des commandes de la date
 *     se refuse comme un créneau, une seule fois pour plusieurs dates, et non par la fenêtre de la
 *     boutique ; éteinte, le même créneau passe, et l'ouverture de la date recule d'un jour derrière
 *     la fermeture, à son heure ;
 * 11. la garde de la fermeture passée se relit à l'écriture : une fermeture passée entre la lecture
 *     du panneau et l'écriture ne se réécrit pas ;
 * 12. à 0 jour, la date et un contrat à `orderDelay` 0 ferment le jour même au plus tôt de l'heure
 *     de l'AMAP et du début de la distribution, la règle que dit la fiche du contrat
 *     (`ContractUi::getOrderDeadlineText()`).
 * 13. la fiche d'un contrat à `orderDelay` annonce l'heure que le contrat applique (`orderTime`, posé
 *     par `ContractLib::prepareSettings()`) : celle du créneau et non celle de l'AMAP, la plus tôt des
 *     dates encore ouvertes, sans celle d'une date fermée qui n'est pas encore livrée, de toutes quand
 *     aucune n'est plus ouverte, et celle de l'AMAP sans date.
 *
 * Décor : `SubscriptionFixtureTest`, sans contrat. Les gestes de créneau passent par les routes du
 * bureau, `amap/distribution:doUpdate` et `amap/distribution:doUpdateSlotCollection`.
 *
 * Lancement : dev/test package=amap file=DistributionOrderEnd
 */
class DistributionOrderEndTest extends SubscriptionFixtureTest {

	const SLOT_START = '17:30';
	const SLOT_END = '19:00';

	/** Un jeudi, jour de distribution du décor, et la période qui en part. */
	const CLOCK = '2026-06-04 10:00:00';

	/** La fenêtre des commandes de l'AMAP, lue par `configure()`. */
	private int $orderStartDays = 3;
	private string $orderStartTime = '08:00';
	private int $orderEndDays = 0;
	private string $orderEndTime = '23:00';

	/** Les méthodes se jouent sur la même instance : la fenêtre qu'une méthode change se remet ici. */
	public function setUp(): void {

		$this->orderStartDays = 3;
		$this->orderStartTime = '08:00';
		$this->orderEndDays = 0;
		$this->orderEndTime = '23:00';

		parent::setUp();

	}

	public function testTheSeasonClosesItsDatesAtTheSlot(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistribution = $this->nth($cDistribution, 0);
		$day = $this->getDeliveryDate($eDistribution);

		$this->assertEquals($day.' 17:30:00', $this->orderEnd($eDistribution), 'la saison ferme la date au début de la distribution');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 2)).' 17:30:00', $this->orderEnd($this->nth($cDistribution, 2)), 'la troisième date aussi');

		$this->setClock($day.' 17:30:00');
		$this->assertTrue($this->shopDate($eDistribution)->acceptOrder(), 'la boutique prend encore la commande à 17:30:00, la limite comprise');

		$this->setClock($day.' 17:30:01');
		$this->assertFalse($this->shopDate($eDistribution)->acceptOrder(), 'la boutique prend une commande à 17:30:01, après le début de la distribution');

	}

	public function testAnEndBeforeTheSlotIsKept(): void {

		$this->orderEndDays = 1;
		$this->orderEndTime = '12:00';

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistribution = $this->nth($cDistribution, 0);

		$this->assertEquals($this->dayBefore($this->getDeliveryDate($eDistribution)).' 12:00:00', $this->orderEnd($eDistribution), 'la fermeture de la veille à 12:00 a bougé');

	}

	public function testAMovedDateClosesAtItsSlot(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistribution = $this->nth($cDistribution, 0);
		$dayMoved = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d');

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistribution, $dayMoved, '16:00', '17:00'), 'le déplacement est refusé');
		$this->assertEquals($dayMoved.' 16:00:00', $this->orderEnd($eDistribution), 'la date déplacée ne ferme pas au début de son nouveau créneau');

	}

	public function testTheSlotOfOneDateBoundsItsEnd(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistribution = $this->nth($cDistribution, 0);
		$day = $this->getDeliveryDate($eDistribution);

		$this->slotOne($eDistribution, $day, '18:30', '20:00');
		$this->assertEquals($day.' 18:30:00', $this->orderEnd($eDistribution), 'un créneau reculé à 18:30 laisse la date fermer à l\'ancien créneau');

		$this->slotOne($eDistribution, $day, '', '');
		$this->assertEquals($day.' 17:30:00', $this->orderEnd($eDistribution), 'le créneau vidé ne rend pas la date au créneau de son point');

		// La fermeture de 17:30 est passée : reculer le créneau ne la rouvre pas.
		$this->setClock($day.' 17:31:00');

		$this->slotOne($eDistribution, $day, '18:30', '20:00');
		$this->assertEquals($day.' 17:30:00', $this->orderEnd($eDistribution), 'une fermeture déjà passée est réécrite, et la boutique rouvre');

	}

	public function testTheSlotOfSeveralDatesBoundsThemAll(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotSeveral([$eDistributionFirst, $eDistributionSecond], '16:00', '17:00'), 'le créneau des deux dates est refusé');
		$this->assertEquals($this->getDeliveryDate($eDistributionFirst).' 16:00:00', $this->orderEnd($eDistributionFirst), 'la première date ne ferme pas à 16:00');
		$this->assertEquals($this->getDeliveryDate($eDistributionSecond).' 16:00:00', $this->orderEnd($eDistributionSecond), 'la seconde date ne ferme pas à 16:00');

		$this->slotSeveral([$eDistributionFirst, $eDistributionSecond], '23:30', '23:45');
		$this->assertEquals($this->getDeliveryDate($eDistributionFirst).' 23:00:00', $this->orderEnd($eDistributionFirst), 'un créneau après 23:00 ne rend pas la fermeture de la configuration');

	}

	public function testASlotGestureTakesTheCurrentConfiguration(): void {

		$this->orderEndDays = 1;
		$this->orderEndTime = '12:00';

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$eDistribution = $this->nth($cDistribution, 0);
		$day = $this->getDeliveryDate($eDistribution);

		if($this->assertDecorPresent($this->orderEnd($eDistribution) === $this->dayBefore($day).' 12:00:00', 'une date née sous une fermeture la veille à 12:00') === FALSE) {
			return;
		}

		$this->orderEndDays = 0;
		$this->orderEndTime = '23:00';
		$this->configure($eStructureAmap);

		$this->slotSeveral([$eDistribution], '18:00', '19:00');
		$this->assertEquals($day.' 18:00:00', $this->orderEnd($eDistribution), 'la date née sous la veille à 12:00 ne prend pas la fermeture du moment, bornée au créneau');

	}

	public function testASlotGestureWithoutAnyEndKeepsTheColumn(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration->merge([
			'orderStartDays' => NULL,
			'orderStartTime' => NULL,
			'orderEndDays' => NULL,
			'orderEndTime' => NULL
		]);

		// Sans `build()`, qui refuse une borne vide (`Configuration::properties()`) : aucune AMAP n'a plus
		// de fenêtre vide, mais la branche qui la lit reste jusqu'à son retrait
		// (migration/2026-11-22-amap-fenetre-par-defaut.md), et ce cas la tient tant qu'elle est là.
		ConfigurationLib::update($eConfiguration, ['orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime']);

		$ePoint = $this->solePoint($eStructureAmap);
		$ePoint['slotStart'] = NULL;
		$ePoint['slotEnd'] = NULL;

		// Sans `build()`, comme dans `endDecor()` : le décor veut un point sans créneau exactement.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

		$day = $this->getDeliveryDate($eDistributionFirst);

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistributionFirst, $day, '', ''), 'un créneau vidé sans fenêtre ni créneau de point est refusé');
		$this->assertEquals($day.' 17:30:00', $this->orderEnd($eDistributionFirst), 'sans fermeture calculable, la colonne ne garde pas la sienne');

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotSeveral([$eDistributionFirst, $eDistributionSecond], '', ''), 'le créneau vidé de deux dates sans fenêtre est refusé');
		$this->assertEquals($this->getDeliveryDate($eDistributionSecond).' 17:30:00', $this->orderEnd($eDistributionSecond), 'la seconde date ne garde pas sa fermeture');

	}

	public function testTheCalendarUnchecksTheDayWhoseSlotHasStarted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);

		[$eStructureAmap, $eShop] = $this->endDecor();

		$day = substr(self::CLOCK, 0, 10);
		$periodEnd = new \DateTimeImmutable($day)->modify('+3 weeks')->format('Y-m-d');

		$this->setClock($day.' 18:00:00');

		$cPoint = DistributionLib::getCollectionPoints($eStructureAmap);
		$calendar = DistributionLib::getCollectionCalendar(ConfigurationLib::readByStructure($eStructureAmap), $eShop, $cPoint, $day, $periodEnd, Producer::W1, NULL);

		$this->assertTrue(in_array($day, $calendar['datesClosed'], TRUE), 'à 18:00, le calendrier coche encore le jour distribué à 17:30');

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructureAmap, $eShop, $day, $periodEnd, $calendar['datesChecked']);

		$this->assertTrue($fw->ok(), 'la saison cochée par le calendrier est refusée : '.json_encode($fw->get()));
		$this->assertEquals(3, $cDate->count(), 'la saison ne garde pas les trois jeudis suivants');

	}

	public function testAnOrderDelayKeepsTheHourOfTheColumn(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 0)['id']);
		\shop\PointLib::applyToDates(new \Collection([$eDistribution['shopDate']]));

		$this->assertEquals(
			$this->dayBefore($eDistribution['shopDate']['deliveryDate']).' 17:30:00',
			new Contract(['orderDelay' => 1])->getOrderDeadline($eDistribution),
			'un contrat à un jour de délai ne ferme pas la veille à l\'heure de la date'
		);

	}

	public function testASameDayEndClosesAtTheEarlierOfTheHourAndTheSlot(): void {

		// L'AMAP ferme la veille à 23:00 : la colonne garde son heure, que le contrat reprend le jour même.
		$this->orderEndDays = 1;

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 0)['id']);
		\shop\PointLib::applyToDates(new \Collection([$eDistribution['shopDate']]));
		$day = $eDistribution['shopDate']['deliveryDate'];

		$this->assertEquals($day.' 17:30:00', new Contract(['orderDelay' => 0])->getOrderDeadline($eDistribution), 'à 0 jour, un contrat ne ferme pas au début de la distribution, plus tôt que 23:00');

		// L'AMAP passe au jour même à 12:00, avant le créneau : la date et le contrat ferment à cette heure.
		$this->orderEndDays = 0;
		$this->orderEndTime = '12:00';
		$this->configure($eStructureAmap);
		$this->slotOne($this->nth($cDistribution, 0), $day, self::SLOT_START, self::SLOT_END);

		$eDistribution = DistributionLib::getById($eDistribution['id']);
		\shop\PointLib::applyToDates(new \Collection([$eDistribution['shopDate']]));

		$this->assertEquals($day.' 12:00:00', $this->orderEnd($eDistribution), 'à 0 jour, la date ne ferme pas à 12:00, plus tôt que le créneau');
		$this->assertEquals($day.' 12:00:00', new Contract(['orderDelay' => 0])->getOrderDeadline($eDistribution), 'à 0 jour, un contrat ne ferme pas à 12:00, plus tôt que le créneau');

	}

	public function testTheSheetAnnouncesTheHourTheContractApplies(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[, , $cDistribution] = $scene;

		$eProducer = $this->link($this->structureFirst);
		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, 2);

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($eDistributionFirst), $this->getDeliveryDate($eDistributionLast));

		// Sans `build()` : le décor veut ce profil et ce délai exactement, et seule la fermeture qui les
		// lit est éprouvée ici.
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE, 'orderDelay' => 1]);

		$eContract = $this->prepared($eContract);

		$this->assertEquals('17:30', $eContract['orderTime'], 'la fiche n\'annonce pas 17:30, l\'heure du créneau, quand l\'AMAP ferme à 23:00');

		foreach($eContract['cDistribution'] as $eDistribution) {
			$this->assertEquals($this->dayBefore($eDistribution['shopDate']['deliveryDate']).' '.$eContract['orderTime'].':00', $eContract->getOrderDeadline($eDistribution), 'le contrat ne ferme pas la veille à l\'heure que la fiche annonce');
		}

		// Un créneau à 16:00 sur la première date : la plus tôt des dates ouvertes.
		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistributionFirst, $this->getDeliveryDate($eDistributionFirst), '16:00', '17:00'), 'le créneau est refusé');
		$this->assertEquals('16:00', $this->prepared($eContract)['orderTime'], 'la fiche n\'annonce pas 16:00, la plus tôt des dates ouvertes');

		// Le jour de la première date, après sa fermeture à 16:00 : fermée, elle n'est pas encore livrée.
		$this->setClock($this->getDeliveryDate($eDistributionFirst).' 16:30:00');
		$this->assertEquals('17:30', $this->prepared($eContract)['orderTime'], 'la fiche lit encore une date fermée');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionLast))->modify('+1 day')->format('Y-m-d').' 10:00:00');
		$this->assertEquals('16:00', $this->prepared($eContract)['orderTime'], 'la fiche ne lit pas toutes les dates quand aucune n\'est plus ouverte');

		$eContractDraft = $this->draftWithoutPeriod($eProducer, $cDistribution);
		$this->assertEquals('23:00', $this->prepared($eContractDraft)['orderTime'], 'un contrat sans date n\'annonce pas l\'heure de l\'AMAP');

	}

	public function testASlotBeforeTheOpeningIsRefusedAsASlot(): void {

		$this->orderStartDays = 0;
		$this->orderStartTime = '10:00';

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$this->switchShop($eStructureAmap, '1');

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);
		$day = $this->getDeliveryDate($eDistributionFirst);
		$dayMoved = new \DateTimeImmutable($day)->modify('+1 day')->format('Y-m-d');

		$refused = [\FailAction::class, 'Distribution::slotStart.beforeOrderStart'];

		$this->assertEquals($refused, $this->slotOne($eDistributionFirst, $day, '09:00', '09:45'), 'un créneau avant l\'ouverture des commandes n\'est pas refusé comme un créneau');
		$this->assertEquals($refused, $this->slotOne($eDistributionFirst, $day, '10:00', '11:00'), 'un créneau qui commence à l\'ouverture même laisserait une fenêtre vide');
		$this->assertEquals($refused, $this->slotOne($eDistributionFirst, $dayMoved, '09:00', '09:45'), 'déplacée, la date refuse autrement le créneau avant l\'ouverture');
		$this->assertEquals([$day, $day.' 17:30:00'], [$this->shopDate($eDistributionFirst)['deliveryDate'], $this->orderEnd($eDistributionFirst)], 'un créneau refusé a écrit sur la date');

		$this->assertEquals($refused, $this->slotSeveral([$eDistributionFirst, $eDistributionSecond], '09:00', '09:45'), 'le créneau de deux dates avant leur ouverture n\'est pas refusé une seule fois, comme un créneau');
		$this->assertEquals($this->getDeliveryDate($eDistributionSecond).' 17:30:00', $this->orderEnd($eDistributionSecond), 'le créneau refusé a écrit sur la seconde date');

		$message = new AlertUi()->getError('Distribution::slotStart.beforeOrderStart');
		$this->assertTrue(is_string($message->call(new \FailWatch(), DistributionLib::getById($eDistributionFirst['id']), '09:00')), 'le refus n\'a pas de phrase');

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistributionFirst, $day, '10:01', '11:00'), 'un créneau une minute après l\'ouverture est refusé');
		$this->assertEquals($day.' 10:01:00', $this->orderEnd($eDistributionFirst), 'la date ne ferme pas au créneau accepté');

	}

	public function testASlotBeforeTheOpeningPassesWithoutShop(): void {

		$this->orderStartDays = 0;
		$this->orderStartTime = '10:00';

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$this->switchShop($eStructureAmap, '0');

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);
		$eDistributionThird = $this->nth($cDistribution, 2);
		$day = $this->getDeliveryDate($eDistributionFirst);
		$dayBefore = $this->dayBefore($day);

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistributionFirst, $day, '09:00', '09:45'), 'boutique éteinte, un créneau avant l\'ouverture est refusé');
		$this->assertEquals(
			[$dayBefore.' 10:00:00', $day.' 09:00:00'],
			[$this->shopDate($eDistributionFirst)['orderStartAt'], $this->orderEnd($eDistributionFirst)],
			'boutique éteinte, l\'ouverture de la date ne recule pas d\'un jour derrière la fermeture, à son heure'
		);

		$dayMoved = new \DateTimeImmutable($this->getDeliveryDate($eDistributionSecond))->modify('+1 day')->format('Y-m-d');

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotOne($eDistributionSecond, $dayMoved, '09:00', '09:45'), 'boutique éteinte, une date déplacée refuse le créneau avant l\'ouverture');
		$this->assertEquals(
			[$this->dayBefore($dayMoved).' 10:00:00', $dayMoved.' 09:00:00'],
			[$this->shopDate($eDistributionSecond)['orderStartAt'], $this->orderEnd($eDistributionSecond)],
			'boutique éteinte, la date déplacée garde une ouverture qui ne précède pas sa fermeture'
		);

		$dayThird = $this->getDeliveryDate($eDistributionThird);

		$this->assertEquals([\ReloadAction::class, NULL], $this->slotSeveral([$eDistributionThird], '09:00', '09:45'), 'boutique éteinte, le créneau de plusieurs dates avant l\'ouverture est refusé');
		$this->assertEquals(
			[$this->dayBefore($dayThird).' 10:00:00', $dayThird.' 09:00:00'],
			[$this->shopDate($eDistributionThird)['orderStartAt'], $this->orderEnd($eDistributionThird)],
			'boutique éteinte, le créneau de plusieurs dates n\'a pas écrit l\'ouverture reculée'
		);

	}

	public function testAnEndPassedBeforeTheWriteIsKept(): void {

		$scene = $this->endScene();

		if($scene === NULL) {
			return;
		}

		[$eStructureAmap, , $cDistribution] = $scene;

		$eDistributionOne = $this->nth($cDistribution, 0);
		$eDistributionSeveral = $this->nth($cDistribution, 1);
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$dayOne = $this->getDeliveryDate($eDistributionOne);
		$daySeveral = $this->getDeliveryDate($eDistributionSeveral);
		$slot = ['slotStart' => '18:30', 'slotEnd' => '20:00'];

		// Le panneau d'une date lu à 17:29, avant la fermeture de 17:30, et écrit à 17:31.
		$this->setClock($dayOne.' 17:29:00');

		$eDistribution = DistributionLib::getById($eDistributionOne['id']);

		$fw = new \FailWatch();

		$eDistribution->build(DistributionLib::getPropertiesUpdate(), $slot);
		DistributionLib::updateDay($eDistribution, $eConfiguration, $dayOne);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('créneau refusé : '.json_encode($fw->get())));

		$this->setClock($dayOne.' 17:31:00');
		DistributionLib::updateShopDate($eDistribution);

		$this->assertEquals($dayOne.' 17:30:00', $this->orderEnd($eDistributionOne), 'une fermeture passée entre la lecture et l\'écriture d\'une date est réécrite');

		// Le même écart sur le créneau de plusieurs dates.
		$this->setClock($daySeveral.' 17:29:00');

		$cDistributionSeveral = DistributionLib::getByIds([$eDistributionSeveral['id']]);

		$fw = new \FailWatch();

		DistributionLib::prepareSlotCollection($cDistributionSeveral, $slot);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('créneau refusé : '.json_encode($fw->get())));

		$this->setClock($daySeveral.' 17:31:00');
		DistributionLib::updateSlotCollection($cDistributionSeveral);

		$this->assertEquals($daySeveral.' 17:30:00', $this->orderEnd($eDistributionSeveral), 'une fermeture passée entre la lecture et l\'écriture de plusieurs dates est réécrite');

	}

	/** Le calendrier de l'AMAP, d'après la fenêtre que le test pose. */
	protected function configure(\structure\Structure $eStructure): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$fw = new \FailWatch();

		$properties = [...ConfigurationLib::getPropertiesUpdate(), ...ConfigurationLib::getPropertiesWindow()];

		$eConfiguration->build($properties, [
			'day' => Configuration::THURSDAY,
			'orderStartDays' => $this->orderStartDays,
			'orderStartTime' => $this->orderStartTime,
			'orderEndDays' => $this->orderEndDays,
			'orderEndTime' => $this->orderEndTime
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('calendrier refusé : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, $properties);

		return $eConfiguration;

	}

	/** L'interrupteur de la boutique en ligne, construit comme l'action le construit. */
	private function switchShop(\structure\Structure $eStructureAmap, string $value): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$fw = new \FailWatch();

		$eConfiguration->build(['features'], ['feature' => 'shop', 'value' => $value]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('interrupteur refusé : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

	}

	/**
	 * L'AMAP réglée, sa boutique, son seul point ouvert à 17:30 et un catalogue, sans saison. Le
	 * créneau se pose sur le point avant la saison : une date ne garde que les points présents à sa
	 * création, et `point()` vide le créneau qu'il réécrit.
	 */
	private function endDecor(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$ePoint = $this->solePoint($eStructureAmap);

		$ePoint['slotStart'] = self::SLOT_START.':00';
		$ePoint['slotEnd'] = self::SLOT_END.':00';

		// Sans `build()`, qui jugerait les heures postées contre le type du point : le décor veut ce
		// créneau exactement, et seule la fermeture qui le lit est éprouvée ici.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

		$this->catalog($eStructureAmap, $eShop);

		return [$eStructureAmap, $eShop];

	}

	/**
	 * Trois jeudis posés par le chemin du produit sur `endDecor()`. Rend l'AMAP, sa boutique et les
	 * distributions nées, relues, ou `NULL` quand la saison n'a pas pris, le cas ne prouvant alors rien.
	 */
	private function endScene(): ?array {

		if($this->assertFixtures() === FALSE) {
			return NULL;
		}

		$this->setClock(self::CLOCK);

		[$eStructureAmap, $eShop] = $this->endDecor();

		$periodStart = new \DateTimeImmutable(\Clock::date())->modify('+30 days')->format('Y-m-d');
		$periodEnd = new \DateTimeImmutable($periodStart)->modify('+3 weeks -1 day')->format('Y-m-d');

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructureAmap, $eShop, $periodStart, $periodEnd, $this->thursdaysBetween($periodStart, $periodEnd));

		if($this->assertDecorPresent($fw->ok() and $cDate->count() === 3, 'trois jeudis libres sur la boutique ('.json_encode($fw->get()).')') === FALSE) {
			return NULL;
		}

		$cDistribution = DistributionLib::createCollection($eStructureAmap, $cDate);

		return [$eStructureAmap, $eShop, DistributionLib::getByIds($cDistribution->getIds())];

	}

	/** Le panneau de la date, qui poste le jour et le créneau ensemble. */
	private function slotOne(Distribution $eDistribution, string $deliveryDate, string $slotStart, string $slotEnd): array {

		return $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => $deliveryDate,
			'slotStart' => $slotStart,
			'slotEnd' => $slotEnd
		]);

	}

	/** L'action groupée sur les dates cochées. */
	private function slotSeveral(array $distributions, string $slotStart, string $slotEnd): array {

		return $this->executePage('amap/distribution:doUpdateSlotCollection', [
			'ids' => array_map(fn(Distribution $eDistribution) => $eDistribution['id'], $distributions),
			'slotStart' => $slotStart,
			'slotEnd' => $slotEnd
		]);

	}

	/** Le contrat relu et préparé comme ses écrans le préparent. */
	private function prepared(Contract $eContract): Contract {

		$eContract = ContractLib::getById($eContract['id']);
		ContractLib::prepareSettings($eContract);

		return $eContract;

	}

	private function orderEnd(Distribution $eDistribution): ?string {
		return $this->shopDate($eDistribution)['orderEndAt'];
	}

	private function shopDate(Distribution $eDistribution): \shop\Date {

		return \shop\Date::model()
			->select(['status', 'deliveryDate', 'orderStartAt', 'orderEndAt'])
			->whereId($eDistribution['shopDate'])
			->get();

	}

	private function dayBefore(string $day): string {
		return new \DateTimeImmutable($day)->modify('-1 day')->format('Y-m-d');
	}

}
?>
