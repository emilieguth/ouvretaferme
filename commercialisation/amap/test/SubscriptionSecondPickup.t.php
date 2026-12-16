<?php
namespace amap;

/**
 * Qui retire le panier d'une souscription partagée avec un second adhérent (G9-32 T3).
 *
 * Ce qui s'y prouve :
 * 1. la feuille du jeudi nomme qui retire : le titulaire le premier jeudi du partage, puis l'un après
 *    l'autre, et le titulaire sous son second adhérent, nom des règlements, absents compris ; une livraison annulée
 *    reste un jeudi du contrat et ne décale pas l'alternance (H6) ;
 * 2. « l'un ou l'autre » nomme les deux ;
 * 3. la carte de distribution de chacun ne montre que ses jeudis, et celle du second adhérent dit
 *    de qui est la souscription ;
 * 4. le second adhérent ne pose une absence que sur ses jeudis, et aucun des deux n'ouvre « Poser
 *    une absence » quand il ne lui en reste aucun ;
 * 5. le premier jeudi partagé se pose toujours : le premier jeudi d'une souscription partagée dès sa
 *    création, et le jour de la désignation quand il ne reste aucun jeudi ;
 * 6. un changement de formule garde le mode de retrait, et chaque jeudi revient à celui à qui il
 *    revenait.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis. Agathe, titulaire, n'a pas de compte ;
 * Basile, son second adhérent, est relié au compte salarié du décor.
 *
 * Lancement : dev/test package=amap file=SubscriptionSecondPickup
 */
class SubscriptionSecondPickupTest extends SubscriptionFixtureTest {

	public function testTheSheetNamesWhoPicksUp(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $cDistribution, $eSubscription, $eCustomer, $eCustomerSecond] = $this->sharedScene(Subscription::ALTERNATE);

		// La livraison du deuxième jeudi, annulée par le producteur. L'écriture est directe : `build()`
		// jugerait le mot aux adhérents et le report, que `DistributionHolderCancelTest` éprouve, et
		// seul le statut compte ici.
		DistributionHolder::model()
			->whereDistribution($this->nth($cDistribution, 1))
			->whereProducer($eContract['producer'])
			->update(['status' => DistributionHolder::CANCELED]);

		$this->connect(self::USER);

		$this->assertEquals([$eCustomer['id']], $this->pickup($eSubscription, $this->nth($cDistribution, 0)), 'le premier jeudi du partage ne revient pas au titulaire');
		$this->assertEquals([$eCustomer['id']], $this->pickup($eSubscription, $this->nth($cDistribution, 2)), 'la livraison annulée décale l\'alternance');
		$this->assertEquals([$eCustomerSecond['id']], $this->pickup($eSubscription, $this->nth($cDistribution, 3)), 'le second adhérent ne retire pas un jeudi sur deux');

		$this->assertTrue($this->holder($eSubscription, $this->nth($cDistribution, 3))->is($eCustomer), 'la feuille ne dit pas de qui est la souscription');

		// L'absence du second adhérent sur son jeudi, écrite directement : `build()` jugerait le report,
		// que `SubscriptionAbsenceTest` éprouve, et seul le statut compte ici.
		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3));
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;

		SubscriptionDistribution::model()->select(['status'])->update($eSubscriptionDistribution);

		$cSubscriptionDistributionAbsent = $this->sheetData($this->nth($cDistribution, 3))->cProducer->first()['cSubscriptionDistributionAbsent'];

		$this->assertTrue($cSubscriptionDistributionAbsent[$eSubscriptionDistribution['id']]['subscription']['eCustomerHolder']->is($eCustomer), 'la liste des absents ne dit pas de qui est la souscription');

	}

	public function testEitherNamesBoth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $cDistribution, $eSubscription, $eCustomer, $eCustomerSecond] = $this->sharedScene(Subscription::EITHER);

		$this->connect(self::USER);

		$customers = [$eCustomer['id'], $eCustomerSecond['id']];
		sort($customers);

		$pickup = $this->pickup($eSubscription, $this->nth($cDistribution, 1));
		sort($pickup);

		$this->assertEquals($customers, $pickup, '« l\'un ou l\'autre » ne nomme pas les deux');

	}

	public function testEachCardShowsItsThursdays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $cDistribution, , $eCustomer, $eCustomerSecond] = $this->sharedScene(Subscription::ALTERNATE);

		$dates = fn(int ...$positions) => array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), $positions);

		$this->assertEquals($dates(0, 2, 4, 6), $this->cardDates($eCustomer, $dates(0)[0]), 'la carte du titulaire ne montre pas ses seuls jeudis');
		$this->assertEquals($dates(1, 3, 5, 7), $this->cardDates($eCustomerSecond, $dates(1)[0]), 'la carte du second adhérent ne montre pas ses seuls jeudis');

	}

	public function testTheSecondCardNamesTheHolder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $cDistribution, , $eCustomer, $eCustomerSecond] = $this->sharedScene(Subscription::ALTERNATE);

		$this->assertEquals([$eCustomer['id']], $this->cardHolders($eCustomerSecond, $this->getDeliveryDate($this->nth($cDistribution, 1))), 'la carte du second adhérent ne dit pas de qui est la souscription');
		$this->assertEquals([NULL], $this->cardHolders($eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 0))), 'la carte du titulaire dit que la souscription est la sienne');

	}

	public function testTheSecondPosesOnHisThursdaysOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $cDistribution, $eSubscription] = $this->sharedScene(Subscription::ALTERNATE);

		$this->connect($this->userEmployee);

		$input = fn(int $position) => [
			'id' => $this->subscriptionLine($eSubscription, $this->nth($cDistribution, $position))['id'],
			'postponedTo' => $this->nth($cDistribution, 5)['id']
		];

		$this->assertEquals([\NotAllowedAction::class, 'canAbsent'], $this->executePage('amap/subscriptionDistribution:doAbsent', $input(2)), 'le second adhérent pose une absence le jeudi du titulaire');

		$action = $this->executePageAction('amap/subscriptionDistribution:doAbsent', $input(1));

		$this->assertTrue($action instanceof \ReloadAction, 'le second adhérent ne pose pas d\'absence son jeudi : '.($action === NULL ? 'aucune action' : get_class($action)));

	}

	public function testTheSecondWithoutThursdayLeftCannotOpenTheAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$dayAfter = fn(int $position) => new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $position)))->modify('+1 day')->format('Y-m-d').' 10:00:00';

		// Désigné au lendemain du premier jeudi : le titulaire retire les jeudis 2, 4, 6 et 8, le
		// second les jeudis 3, 5 et 7.
		$this->setClock($dayAfter(0));

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent'
		);

		$this->connect($this->userEmployee);

		$this->setClock($dayAfter(4));

		$this->assertTrue($this->executePageAction('amap/subscriptionDistribution:absentNew', ['id' => $eSubscription['id']], 'GET') instanceof \ViewAction, 'le second adhérent n\'ouvre pas « Poser une absence » quand son jeudi 7 reste');

		$this->setClock($dayAfter(6));

		$this->assertEquals([\NotAllowedAction::class, 'canAbsent'], $this->executePage('amap/subscriptionDistribution:absentNew', ['id' => $eSubscription['id']], 'GET'), 'le second adhérent ouvre « Poser une absence » sans jeudi à lui');

	}

	public function testTheHolderWithoutThursdayLeftCannotOpenTheAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		// Le partage court depuis le premier jeudi : la titulaire retire les jeudis 1, 3, 5 et 7, le
		// second les jeudis 2, 4, 6 et 8.
		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent'
		);

		$dayAfter = fn(int $position) => new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $position)))->modify('+1 day')->format('Y-m-d').' 10:00:00';

		$this->connect($this->userEmployee);

		$this->setClock($dayAfter(4));

		$this->assertTrue($this->executePageAction('amap/subscriptionDistribution:absentNew', ['id' => $eSubscription['id']], 'GET') instanceof \ViewAction, 'la titulaire n\'ouvre pas « Poser une absence » quand son jeudi 7 reste');

		$this->setClock($dayAfter(6));

		$this->assertEquals([\NotAllowedAction::class, 'canAbsent'], $this->executePage('amap/subscriptionDistribution:absentNew', ['id' => $eSubscription['id']], 'GET'), 'la titulaire ouvre « Poser une absence » sans jeudi à elle');

	}

	public function testTheShareAlwaysHasItsFirstThursday(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile');

		// Partagée dès sa création, sur les jeudis 3 à 8 : le partage commence à son premier jeudi.
		$eSubscription = $this->subscribe($eStructureAmap, $eContract, [
			'customerSecond' => $eCustomerSecond['id']
		] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->slice(2)->getIds()));

		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 2)), Subscription::model()->whereId($eSubscription)->getValue('secondFrom'), 'une souscription partagée dès sa création n\'a pas son premier jeudi partagé');

		// Désigné après le dernier jeudi, le second adhérent n'en a aucun : tous restent au titulaire.
		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Clémence'), $eProduct, $ePoint, $cDistribution);

		$designatedAt = new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 7)))->modify('+1 day')->format('Y-m-d');

		$this->setClock($designatedAt.' 10:00:00');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent après le dernier jeudi'
		);

		$this->assertEquals($designatedAt, Subscription::model()->whereId($eSubscription)->getValue('secondFrom'), 'le partage désigné après le dernier jeudi ne commence pas le jour de la désignation');

		$this->connect(self::USER);

		$this->assertEquals([$eSubscription['customer']['id']], $this->pickup(SubscriptionLib::getById($eSubscription['id']), $this->nth($cDistribution, 7)), 'le second adhérent désigné après le dernier jeudi en retire un');

	}

	public function testTheChangeOfFormulaKeepsTheAlternation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProductOther = $this->formula($eContract, 10.0);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent'
		);

		// Au lendemain du premier jeudi, la nouvelle formule part du deuxième, qui revient à Basile.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'la demande de changement de formule est refusée');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => SubscriptionRequestLib::getWaitingBySubscription($eSubscription)['id']]), 'le producteur n\'accepte pas le changement de formule');

		$eSubscriptionNew = SubscriptionLib::getById(SubscriptionRequest::model()->whereSubscription($eSubscription)->getValue('subscriptionNew')['id']);
		SubscriptionDistributionLib::fillPickupDates(new \Collection([$eSubscriptionNew['id'] => $eSubscriptionNew]));

		$this->assertEquals(Subscription::ALTERNATE, $eSubscriptionNew['secondPickup'], 'le changement de formule remet « l\'un ou l\'autre »');

		$this->assertEquals(
			[[$eCustomerSecond['id']], [$eCustomer['id']]],
			[
				$eSubscriptionNew->getPickupCustomers($this->getDeliveryDate($this->nth($cDistribution, 1)))->getIds(),
				$eSubscriptionNew->getPickupCustomers($this->getDeliveryDate($this->nth($cDistribution, 2)))->getIds()
			],
			'l\'alternance repart du titulaire au changement de formule'
		);

	}

	/**
	 * Agathe engagée sur toute la saison, puis Basile désigné par le producteur avec ce mode de
	 * retrait : le partage court depuis le premier jeudi.
	 */
	private function sharedScene(string $secondPickup): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => $secondPickup]),
			'le producteur ne désigne pas le second adhérent'
		);

		return [
			$eContract,
			$cDistribution,
			SubscriptionLib::getById($eSubscription['id']),
			\selling\CustomerLib::getById($eCustomer['id']),
			\selling\CustomerLib::getById($eCustomerSecond['id'])
		];

	}

	/** Qui retire ce jour-là, tel que la feuille du bureau le lit. */
	private function pickup(Subscription $eSubscription, Distribution $eDistribution): array {

		$data = $this->sheetData($eDistribution);

		return $data->cProducer->first()['cSubscription'][$eSubscription['id']]['cCustomerPickup']->getIds();

	}

	/** Le titulaire que la feuille du bureau nomme sous qui retire, vide quand il retire lui-même. */
	private function holder(Subscription $eSubscription, Distribution $eDistribution): \selling\Customer {

		$data = $this->sheetData($eDistribution);

		return $data->cProducer->first()['cSubscription'][$eSubscription['id']]['eCustomerHolder'];

	}

	/**
	 * Les rattachements sont mémoïsés par processus (`ProducerLib::getMemorizedByProducer()`) : sans remise à
	 * zéro, la page relirait ceux d'une lecture précédente.
	 */
	private function sheetData(Distribution $eDistribution): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		return $this->viewData('ferme/'.$this->amap.'/distributions/'.$eDistribution['id'].'/feuille');

	}

	/**
	 * Les dates que la carte de distribution de cet adhérent parcourt, de la première à la dernière par
	 * « Suivante », comme la page les prépare.
	 */
	private function cardDates(\selling\Customer $eCustomer, string $date): array {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($this->getStructure($this->amap), $eCustomer);

		$dates = [];

		while($date !== NULL) {

			$eDistribution = SubscriptionDistributionLib::getHome($cSubscription, $date, $eCustomer);
			$dates[] = $eDistribution['shopDate']['deliveryDate'];

			$date = $eDistribution['eDistributionNext']->empty() ? NULL : $eDistribution['eDistributionNext']['shopDate']['deliveryDate'];

		}

		return $dates;

	}

	/**
	 * Le titulaire que la carte de distribution de cet adhérent nomme sur chacune de ses lignes à cette
	 * date, `NULL` quand l'adhérent est le titulaire.
	 */
	private function cardHolders(\selling\Customer $eCustomer, string $date): array {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($this->getStructure($this->amap), $eCustomer);

		$holders = [];

		foreach(SubscriptionDistributionLib::getHome($cSubscription, $date, $eCustomer)['cPointHome'] as $ePoint) {
			foreach($ePoint['cSubscriptionDistribution'] as $eSubscriptionDistribution) {
				$eCustomerHolder = $eSubscriptionDistribution['subscription']['eCustomerHolder'];
				$holders[] = $eCustomerHolder->empty() ? NULL : $eCustomerHolder['id'];
			}
		}

		return $holders;

	}

	private function subscriptionLine(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

}
?>
