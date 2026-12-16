<?php
namespace amap;

/**
 * Les dates qu'un contrat écarte parmi celles que son producteur tient (`ContractExclusionLib`).
 *
 * Ce qui s'y prouve :
 * 1. un contrat sans date écartée livre toutes les dates tenues de sa période ;
 * 2. un contrat qui écarte une semaine sur deux n'a que les trois autres dates, à chaque lecteur de
 *    son calendrier, et l'alternance d'un panier partagé suit les dates retenues ;
 * 3. deux contrats du même producteur sur la même période se lisent séparés en une lecture, et le
 *    déplacement d'une date ne vise que les contrats qui la livrent ;
 * 4. une souscription n'a aucune ligne sur une date écartée, et son montant compte ses trois dates ;
 * 5. une date tenue après la publication entre dans le contrat sans date écartée, et entre écartée
 *    dans celui qui en a, brouillon compris, par « Choisir mes dates » comme par « Choisir des
 *    producteurs », jamais hors de sa période, même née du même geste qu'une date de la période ;
 * 5 ter. une date rendue garde sa ligne, et reprise, elle revient écartée ;
 * 5 quater. le report vers une date que le producteur ne tient pas l'écarte des contrats qui ont une
 *    sélection, qu'il vienne du producteur ou du bureau, et un report refusé n'écrit rien ;
 * 6. le bilan et la fermeture des commandes ne comptent pas une date écartée ;
 * 7. une date écartée que le producteur annule n'est pas une date perdue du contrat, ni au bilan, et un
 *    contrat archivé ne verrouille pas une date passée qu'il écarte ;
 * 8. une absence ne se reporte pas sur une date écartée ;
 * 9. le report par le producteur accueille ses paniers sur une date écartée ;
 * 10. un brouillon supprimé emporte ses dates écartées, et un brouillon publié depuis la porte n'est
 *    pas supprimé ;
 * 11. une date postée comme écartée se borne aux dates tenues de la période ;
 * 12. la marche « La période » : la création écrit les dates décochées, jugées contre la période
 *    postée, et refuse tout décoché ; rouverte sur un brouillon, elle ne retire que les exclusions des
 *    dates qu'elle a montrées, laisse entrer une date tenue après son affichage selon la règle du
 *    contrat, retire celles qu'une période raccourcie laisse dehors, juge l'engagement sur les dates
 *    retenues, et ne touche pas un contrat publié, même depuis la porte ; rouverte, elle coche
 *    exactement les dates retenues, sous leur rythme quand il les décrit, et renvoyée telle quelle
 *    elle n'écrit rien.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit jeudis. Le producteur tient les six premiers,
 * et chaque contrat couvre les sept premiers : le septième est la date tenue plus tard, le huitième
 * tombe hors de la période. Le contrat « toutes » n'écarte rien, le contrat « une sur deux » écarte le
 * deuxième, le quatrième et le sixième jeudi, et un brouillon écarte le deuxième.
 *
 * Aucun courriel ne part : `MailSetting::$devSendOnly` est vidé, comme dans
 * `DistributionHolderPostponeTest`.
 *
 * Lancement : dev/test package=amap file=ContractExclusion
 */
class ContractExclusionTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	public function testTheCalendarLeavesTheExcludedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eContractAll, $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$all = $this->ids($cDistribution, 0, 1, 2, 3, 4, 5);
		$half = $this->ids($cDistribution, 0, 2, 4);

		$this->assertEquals($all, ContractLib::getDistributionsByContract($eContractAll)->getIds(), 'un contrat sans date écartée ne livre pas toutes les dates tenues de sa période');
		$this->assertEquals($half, ContractLib::getDistributionsByContract($eContractHalf)->getIds(), 'le calendrier du contrat garde ses dates écartées');
		$this->assertEquals($half, SubscriptionLib::getDistributionsOffered($eContractHalf)->getIds(), 'une date écartée est offerte à une souscription neuve');

		$distributions = ContractLib::getDistributionsByContracts(new \Collection([$eContractAll['id'] => $eContractAll, $eContractHalf['id'] => $eContractHalf]));

		$this->assertEquals([$all, $half], [$distributions[$eContractAll['id']]->getIds(), $distributions[$eContractHalf['id']]->getIds()], 'la lecture groupée ne sépare pas les deux contrats');

		// `placeFreeFrom` est la date où une place se libère, que la liste d'attente pose : aucune ici.
		$eContractAll['placeFreeFrom'] = NULL;
		$eContractHalf['placeFreeFrom'] = NULL;

		$cContract = new \Collection([$eContractAll['id'] => $eContractAll, $eContractHalf['id'] => $eContractHalf]);
		ContractLib::fillDistributionsUpcoming($cContract);

		$this->assertEquals([6, Producer::W1], [$eContractAll['distributionsUpcoming'], $eContractAll['distributionsFrequency']], 'le compteur du contrat sans date écartée change');
		$this->assertEquals([3, Producer::W2], [$eContractHalf['distributionsUpcoming'], $eContractHalf['distributionsFrequency']], 'le compteur compte les dates écartées');

		ContractLib::prepareSettings($eContractHalf);

		$this->assertEquals(3, $eContractHalf['distributionsTotal'], 'les réglages comptent les dates écartées');

	}

	public function testTheSharedBasketAlternatesOnTheKeptDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $eContractHalf, $eProduct, $ePoint, $cDistribution] = $this->selectionScene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userEmployee));

		$eSubscription = $this->engageOn($eStructureAmap, $eContractHalf, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent'
		);

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionLib::fillPickupDates(new \Collection([$eSubscription['id'] => $eSubscription]));

		// Sans le retrait des dates écartées, le troisième jeudi serait le troisième du contrat, et
		// reviendrait au titulaire.
		$this->assertEquals(
			[[$eCustomer['id']], [$eCustomerSecond['id']], [$eCustomer['id']]],
			[
				$eSubscription->getPickupCustomers($this->getDeliveryDate($this->nth($cDistribution, 0)))->getIds(),
				$eSubscription->getPickupCustomers($this->getDeliveryDate($this->nth($cDistribution, 2)))->getIds(),
				$eSubscription->getPickupCustomers($this->getDeliveryDate($this->nth($cDistribution, 4)))->getIds()
			],
			'l\'alternance compte une date écartée comme un jeudi du contrat'
		);

	}

	public function testADayMovedConcernsOnlyTheContractsThatDeliverIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eContractAll, $eContractHalf, , , $cDistribution, $eContractDraft] = $this->selectionScene();

		$this->assertEquals([$eContractAll['id']], ContractLib::getByDistribution($this->nth($cDistribution, 1))->getIds(), 'une date écartée vise les contrats qui l\'écartent');
		$this->assertEquals($this->sorted([$eContractAll['id'], $eContractDraft['id']]), $this->sorted(ContractLib::getByDistribution($this->nth($cDistribution, 3))->getIds()), 'une date que seul le contrat une sur deux écarte le vise');
		$this->assertEquals($this->sorted([$eContractAll['id'], $eContractHalf['id'], $eContractDraft['id']]), $this->sorted(ContractLib::getByDistribution($this->nth($cDistribution, 2))->getIds()), 'une date gardée ne vise pas les trois contrats qui la livrent');

	}

	public function testASubscriptionHasNoLineOnAnExcludedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $eContractHalf, $eProduct, $ePoint, $cDistribution] = $this->selectionScene();

		$eSubscription = $this->engageOn($eStructureAmap, $eContractHalf, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$distributions = SubscriptionDistribution::model()
			->whereSubscription($eSubscription)
			->getColumn('distribution')
			->getIds();

		$this->assertEquals($this->sorted($this->ids($cDistribution, 0, 2, 4)), $this->sorted($distributions), 'la souscription porte une date écartée');

		$cSubscription = Subscription::model()
			->select(['id', 'unitPrice', 'number', 'paymentMode', 'invoicing', 'contract' => ['profile', 'absence', 'paymentMode', 'invoicing']])
			->whereId($eSubscription['id'])
			->getCollection(index: 'id');

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		$eSubscriptionRead = $cSubscription[$eSubscription['id']];

		$this->assertEquals(round(3 * $eSubscriptionRead['unitPrice'] * $eSubscriptionRead['number'], 2), round($eSubscriptionRead['amount'], 2), 'le montant ne compte pas trois dates');

	}

	/**
	 * « Choisir mes dates » : la date neuve entre dans le contrat sans sélection, entre écartée dans
	 * ceux qui en ont une, brouillon compris, et une date hors de leur période n'y écrit rien.
	 */
	public function testADateHeldLaterByTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eContractAll, $eContractHalf, $eProduct, $ePoint, $cDistribution, $eContractDraft] = $this->selectionScene();

		$eSubscription = $this->engageOn($eStructureAmap, $eContractAll, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eContractDraftAll = $this->draft($eProducer, $cDistribution, $eProduct);

		$eDistributionLater = $this->nth($cDistribution, 6);

		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5, 6);

		$this->assertEquals([], ContractExclusionLib::getByContract($eContractAll), 'une date neuve s\'écarte d\'un contrat sans sélection');
		$this->assertEquals([], ContractExclusionLib::getByContract($eContractDraftAll), 'une date neuve s\'écarte d\'un brouillon sans sélection');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'une date neuve n\'entre pas écartée dans le contrat qui a une sélection');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractDraft)), 'une date neuve n\'entre pas écartée dans le brouillon qui a une sélection');

		$this->assertTrue(SubscriptionLib::getDistributionsOffered($eContractAll)->offsetExists($eDistributionLater['id']), 'la date neuve n\'est pas offerte au contrat sans sélection');
		$this->assertFalse(SubscriptionLib::getDistributionsOffered($eContractHalf)->offsetExists($eDistributionLater['id']), 'la date neuve est offerte au contrat qui a une sélection');
		$this->assertTrue(SubscriptionDistribution::model()->whereSubscription($eSubscription)->whereDistribution($eDistributionLater)->get()->empty(), 'la date neuve entre dans la souscription signée');

		$eContractHalf['placeFreeFrom'] = NULL;

		$cContract = new \Collection([$eContractHalf['id'] => $eContractHalf]);
		ContractLib::fillDistributionsUpcoming($cContract);

		$this->assertEquals(3, $eContractHalf['distributionsUpcoming'], 'le compteur compte la date neuve écartée');
		$this->assertEquals([$eContractAll['id'], $eContractDraftAll['id']], $this->sorted(ContractLib::getByDistribution($eDistributionLater)->getIds()), 'le déplacement de la date neuve vise un contrat qui l\'écarte');

		// La huitième date tombe après la période de chaque contrat.
		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5, 6, 7);

		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'une date hors de la période s\'écarte du contrat');

	}

	/**
	 * Deux dates nées du même geste, l'une dans la période, l'autre après : le contrat qui a une sélection
	 * est lu pour la première, et la seconde n'y entre pas écartée.
	 */
	public function testTwoDatesHeldTogetherAreBoundToThePeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , $eContractHalf, , , $cDistribution, $eContractDraft] = $this->selectionScene();

		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5, 6, 7);

		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'la date née après la période s\'écarte du contrat, avec celle de la période');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractDraft)), 'la date née après la période s\'écarte du brouillon, avec celle de la période');

	}

	/** « Choisir des producteurs » sur la date, par le bureau. */
	public function testADateHeldLaterByTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContractAll, $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$eProducer['isLocked'] = FALSE;
		$eProducer['isHeld'] = FALSE;

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		DistributionHolderLib::synchronizeByDistribution($this->nth($cDistribution, 6), $cProducer, $cProducer);

		$this->assertEquals([], ContractExclusionLib::getByContract($eContractAll), 'une date neuve s\'écarte d\'un contrat sans sélection');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'la date que le bureau donne n\'entre pas écartée dans le contrat qui a une sélection');

	}

	public function testADateGivenBackKeepsItsLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContractAll, $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$eDistributionLater = $this->nth($cDistribution, 6);

		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5, 6);
		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5);

		$this->assertTrue(in_array($eDistributionLater['id'], ContractExclusionLib::getByContract($eContractHalf), TRUE), 'la date rendue perd sa ligne');
		$this->assertFalse(ContractLib::getDistributionsByContract($eContractAll)->offsetExists($eDistributionLater['id']), 'la date rendue reste au contrat sans sélection');
		$this->assertFalse(ContractLib::getDistributionsByContract($eContractHalf)->offsetExists($eDistributionLater['id']), 'la date rendue entre au contrat qui a une sélection');

		$this->choose($eProducer, $cDistribution, 0, 1, 2, 3, 4, 5, 6);

		$this->assertEquals(1, ContractExclusion::model()->whereContract($eContractHalf)->whereDistribution($eDistributionLater)->count(), 'la date reprise n\'a pas une seule ligne');
		$this->assertFalse(ContractLib::getDistributionsByContract($eContractHalf)->offsetExists($eDistributionLater['id']), 'la date reprise entre au contrat qui l\'écartait');
		$this->assertTrue(ContractLib::getDistributionsByContract($eContractAll)->offsetExists($eDistributionLater['id']), 'la date reprise ne revient pas au contrat sans sélection');

	}

	public function testAPostponeToADateNotHeld(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eContractAll, $eContractHalf, $eProduct, $ePoint, $cDistribution, $eContractDraft] = $this->selectionScene();

		$eSubscription = $this->engageOn($eStructureAmap, $eContractHalf, $this->customer($eStructureAmap, 'Malo'), $eProduct, $ePoint, $cDistribution);

		$eDistributionHost = $this->nth($cDistribution, 6);

		DistributionHolderLib::postponeDelivery($this->read($eContractHalf, $this->nth($cDistribution, 2)), ['postponedTo' => $eDistributionHost['id']], 'producer');

		$this->assertHostExcluded($eContractAll, $eContractHalf, $eContractDraft, $cDistribution);
		$this->assertEquals($eDistributionHost['id'], $this->lineOf($eSubscription, $this->nth($cDistribution, 2))['postponedTo']['id'] ?? NULL, 'le panier reporté n\'est pas accueilli sur la date écartée');

	}

	public function testAPostponeByTheBureauToADateNotHeld(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eContractAll, $eContractHalf, , , $cDistribution, $eContractDraft] = $this->selectionScene();

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:postpone', ['id' => $this->nth($cDistribution, 2)['id'], 'postponedTo' => $this->nth($cDistribution, 6)['id']], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau du bureau ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		DistributionHolderLib::postponeDelivery($data->eDistributionHolder, ['postponedTo' => $this->nth($cDistribution, 6)['id']], 'amap');

		$this->assertHostExcluded($eContractAll, $eContractHalf, $eContractDraft, $cDistribution);

	}

	public function testARefusedPostponeWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$eDistributionHost = $this->nth($cDistribution, 6);

		$eDistributionHolder = $this->read($eContractHalf, $this->nth($cDistribution, 2));

		// La distribution d'accueil annulée par le bureau depuis le panneau, écrite en direct comme dans
		// `DistributionHolderPostponeTest` : c'est la relecture sous verrou qui refuse.
		Distribution::model()->update($eDistributionHost, ['status' => Distribution::CANCELED]);

		$this->assertEquals('DistributionHolder::postponedTo.check', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($eDistributionHolder, ['postponedTo' => $eDistributionHost['id']], 'producer')), 'le report vers une date annulée n\'est pas refusé');

		$this->assertTrue(DistributionHolder::model()->whereProducer($eProducer)->whereDistribution($eDistributionHost)->get()->empty(), 'le report refusé laisse une désignation');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'le report refusé laisse une date écartée');

	}

	public function testTheBalanceAndTheOrderDeadlineLeaveTheExcludedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eContractAll, $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$cContract = BalanceLib::getByPeriod($eStructureAmap, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 7)));

		$this->assertEquals([6, 3], [count($cContract[$eContractAll['id']]['dates']), count($cContract[$eContractHalf['id']]['dates'])], 'le bilan compte les dates écartées');

		$this->tune($eContractHalf, ['profile' => Contract::ORDER_BY_DATE]);

		$cDistributionRead = new \Collection([
			$this->nth($cDistribution, 0)['id'] => clone $this->nth($cDistribution, 0),
			$this->nth($cDistribution, 1)['id'] => clone $this->nth($cDistribution, 1)
		]);

		ContractLib::fillOrdersDeadline($cDistributionRead, new \Collection([$eProducer['id'] => $eProducer]));

		$this->assertEquals(
			[[$eContractHalf['id']], []],
			[$cDistributionRead[$this->nth($cDistribution, 0)['id']]['cContractOrder']->getIds(), $cDistributionRead[$this->nth($cDistribution, 1)['id']]['cContractOrder']->getIds()],
			'une date écartée ferme les commandes du contrat'
		);

	}

	public function testAnExcludedDateCanceledIsNotLost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContractAll, $eContractHalf, , , $cDistribution] = $this->selectionScene();

		// L'annulation du producteur, écrite en direct comme dans `SubscriptionSecondPickupTest` :
		// `build()` jugerait le mot aux adhérents, et seul le statut compte ici.
		DistributionHolder::model()
			->whereDistribution($this->nth($cDistribution, 1))
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::CANCELED]);

		$this->assertTrue(ContractLib::getDistributionsWithdrawnByContract($eContractAll)->offsetExists($this->nth($cDistribution, 1)['id']), 'témoin : la date annulée n\'est pas perdue du contrat sans sélection');
		$this->assertFalse(ContractLib::getDistributionsWithdrawnByContract($eContractHalf)->offsetExists($this->nth($cDistribution, 1)['id']), 'la date écartée annulée est perdue du contrat qui l\'écarte');

		$withdrawn = fn(Contract $eContract) => BalanceLib::getByContract($eContract, FALSE)['cDistributionHolderWithdrawn']->getColumnCollection('distribution')->getIds();

		$this->assertEquals([$this->nth($cDistribution, 1)['id']], $withdrawn($eContractAll), 'témoin : le bilan du contrat sans sélection ne nomme pas la date annulée');
		$this->assertEquals([], $withdrawn($eContractHalf), 'le bilan nomme une date écartée annulée');

	}

	public function testAnArchivedContractLocksOnlyTheDatesItDelivers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$this->tune($eContractHalf, ['status' => Contract::ARCHIVED]);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 3)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$cDistributionPast = new \Collection([
			$this->nth($cDistribution, 1)['id'] => clone $this->nth($cDistribution, 1),
			$this->nth($cDistribution, 2)['id'] => clone $this->nth($cDistribution, 2)
		]);

		BalanceLib::fillArchivedByDistributions($cDistributionPast);

		$this->assertEquals(
			[FALSE, TRUE],
			[$cDistributionPast[$this->nth($cDistribution, 1)['id']]['hasContractArchived'], $cDistributionPast[$this->nth($cDistribution, 2)['id']]['hasContractArchived']],
			'le contrat archivé verrouille une date qu\'il écarte'
		);

	}

	public function testAnAbsenceIsNotPostponedToAnExcludedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $eContractHalf, $eProduct, $ePoint, $cDistribution] = $this->selectionScene();

		$eSubscription = $this->engageOn($eStructureAmap, $eContractHalf, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		// Toutes les dates tenues passent pour gardées : seul le calendrier du contrat peut écarter les
		// dates que la souscription n'a pas.
		$eSubscriptionDistribution = new SubscriptionDistribution([
			'subscription' => SubscriptionLib::getById($eSubscription['id']),
			'distribution' => $this->nth($cDistribution, 0),
			'distributionsKept' => $this->ids($cDistribution, 0, 1, 2, 3, 4, 5)
		]);

		$this->assertEquals($this->sorted($this->ids($cDistribution, 2, 4)), $this->sorted(SubscriptionDistributionLib::getHosts($eSubscriptionDistribution)->getIds()), 'une absence se reporte sur une date écartée');

	}

	public function testAPostponeHostsOnAnExcludedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $eContractHalf, $eProduct, $ePoint, $cDistribution] = $this->selectionScene();

		$eSubscription = $this->engageOn($eStructureAmap, $eContractHalf, $this->customer($eStructureAmap, 'Malo'), $eProduct, $ePoint, $cDistribution);

		DistributionHolderLib::postponeDelivery($this->read($eContractHalf, $this->nth($cDistribution, 2)), ['postponedTo' => $this->nth($cDistribution, 3)['id']], 'producer');

		$this->assertEquals($this->nth($cDistribution, 3)['id'], $this->lineOf($eSubscription, $this->nth($cDistribution, 2))['postponedTo']['id'] ?? NULL, 'le report n\'accueille pas les paniers sur une date écartée');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'le report sur une date tenue change les dates écartées');

	}

	public function testADeletedDraftTakesItsExclusions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , , , , $eContractDraft] = $this->selectionScene();

		ContractLib::delete($eContractDraft);

		$this->assertEquals(0, ContractExclusion::model()->whereContract($eContractDraft)->count(), 'le brouillon supprimé laisse ses dates écartées');

	}

	public function testTheDeletedDraftIsReadAgainUnderLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , , , , $eContractDraft] = $this->selectionScene();

		// Le brouillon lu par la porte, publié en base avant la suppression.
		$this->open(clone $eContractDraft);

		// Le refus annule toute la transaction de la méthode, scène comprise, sans point de sauvegarde, et
		// la suite ne fait que lire.
		$this->declareTransactionClosed();

		$this->assertEquals('acceptDelete', $this->refusal(fn() => ContractLib::delete($eContractDraft)), 'un brouillon publié depuis la porte est supprimé');
		$this->assertFalse(Contract::model()->inTransaction(), 'le refus laisse la transaction ouverte');

	}

	public function testAPostedDateIsBoundToTheHeldDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eContractAll, , , , $cDistribution] = $this->selectionScene();

		$this->assertEquals(['', $this->ids($cDistribution, 2)], $this->excludeFail($eContractAll, $this->nth($cDistribution, 2)['id']), 'une date tenue de la période ne s\'écarte pas');
		$this->assertEquals(['amap\\ContractExclusion::distribution.held', []], $this->excludeFail($eContractAll, $this->nth($cDistribution, 6)['id']), 'une date que le producteur ne tient pas s\'écarte');
		$this->assertEquals(['amap\\ContractExclusion::distribution.held', []], $this->excludeFail($eContractAll, $this->nth($cDistribution, 7)['id']), 'une date hors de la période s\'écarte');
		$this->assertEquals(['amap\\ContractExclusion::distribution.check', []], $this->excludeFail($eContractAll, [$this->nth($cDistribution, 2)['id']]), 'une date imbriquée d\'un cran s\'écarte');

	}

	public function testTheTunnelCreatesTheContractWithItsUncheckedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , , , $cDistribution] = $this->selectionScene();

		$create = fn(string $name, int $last, array $shown, array $checked): array => $this->executePage('amap/contract:doCreate', [
			'producer' => $eProducer['id'],
			'name' => $name,
			'profile' => Contract::SEASON_BASKET,
			'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $last)),
			'distributionsShown' => $this->ids($cDistribution, ...$shown),
			'distributions' => $this->ids($cDistribution, ...$checked)
		]);

		$this->assertEquals([\RedirectAction::class, NULL], $create('zzTest marche', 5, range(0, 5), [0, 2, 3, 5]), 'la marche ne crée pas le contrat');

		$eContract = Contract::model()->select(Contract::getSelection())->whereProducer($eProducer)->whereName('zzTest marche')->get();

		$this->assertEquals($this->ids($cDistribution, 1, 4), $this->sorted(ContractExclusionLib::getByContract($eContract)), 'la création n\'écrit pas les deux dates décochées');
		$this->assertEquals($this->ids($cDistribution, 0, 2, 3, 5), ContractLib::getDistributionsByContract($eContract)->getIds(), 'le contrat créé livre une date décochée');

		// Les dates se jugent contre la période postée, qui s'arrête au quatrième jeudi : le cinquième, montré
		// par un formulaire forgé, n'en est pas, comme le septième, que le producteur ne tient pas.
		$this->assertEquals([\FailAction::class, 'ContractExclusion::distribution.held'], $create('zzTest hors période', 3, [0, 1, 2, 3, 4], [0, 1, 2, 3]), 'une date hors de la période postée s\'écarte');
		$this->assertEquals([\FailAction::class, 'ContractExclusion::distribution.held'], $create('zzTest non tenue', 5, [0, 6], [0]), 'une date que le producteur ne tient pas s\'écarte');

		$this->assertEquals([\FailAction::class, 'Contract::distributionsNone'], $create('zzTest rien', 5, range(0, 5), []), 'un contrat sans aucune date se crée');

		$this->assertEquals(0, Contract::model()->whereProducer($eProducer)->whereName('IN', ['zzTest hors période', 'zzTest non tenue', 'zzTest rien'])->count(), 'une marche refusée écrit le contrat');

	}

	public function testTheReopenedStepOnlyChangesTheShownDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , , , $cDistribution, $eContractDraft] = $this->selectionScene();

		// La marche s'affiche sur les six jeudis tenus, puis le producteur tient le septième : le brouillon,
		// qui écarte le deuxième, a une sélection, et le septième y entre écarté (`excludeHeldLater()`).
		$shown = $this->shownOf($eContractDraft);
		$this->choose($eProducer, $cDistribution, ...range(0, 6));

		$this->assertEquals($this->ids($cDistribution, 1, 6), $this->sorted(ContractExclusionLib::getByContract($eContractDraft)), 'le septième n\'entre pas écarté dans le brouillon');

		// Le deuxième est recoché, le quatrième décoché : le septième, que la marche n'a pas montré, reste écarté.
		$this->assertEquals([\RedirectAction::class, NULL], $this->updatePeriod($eContractDraft, $cDistribution, 6, $shown, [3]), 'la marche rouverte n\'enregistre pas');

		$this->assertEquals($this->ids($cDistribution, 3, 6), $this->sorted(ContractExclusionLib::getByContract($eContractDraft)), 'la marche rouverte retire une date qu\'elle n\'a pas montrée, ou garde une date recochée');

		// Raccourcie au cinquième jeudi, la période laisse dehors le septième, dont la ligne part.
		$this->assertEquals([\RedirectAction::class, NULL], $this->updatePeriod($eContractDraft, $cDistribution, 4, $this->ids($cDistribution, 0, 1, 2, 3, 4), [3]), 'la période raccourcie n\'enregistre pas');

		$this->assertEquals($this->ids($cDistribution, 3), ContractExclusionLib::getByContract($eContractDraft), 'la période raccourcie garde une ligne hors période');

	}

	public function testTheReopenedStepShowsTheSavedChoiceAndWritesNothingUntouched(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , $eProduct, , $cDistribution, $eContractDraft] = $this->selectionScene();

		// Les six jeudis tenus : une sur deux depuis le premier, puis depuis le deuxième, à contre-phase.
		$eContractEven = $this->draft($eProducer, $cDistribution, $eProduct, 1, 3, 5);
		$eContractOdd = $this->draft($eProducer, $cDistribution, $eProduct, 0, 2, 4);

		$cDistributionHeld = DistributionHolderLib::getUpcomingByProducer($eProducer);

		foreach([
			'un jeudi écarté' => [$eContractDraft, Producer::W1],
			'une sur deux' => [$eContractEven, Producer::W2],
			'une sur deux à contre-phase' => [$eContractOdd, NULL]
		] as $case => [$eContract, $frequency]) {

			$excluded = $this->sorted(ContractExclusionLib::getByContract($eContract));

			$calendar = ContractLib::getHeldCalendarByContract($eContract, $cDistributionHeld);

			$shown = [];
			$checked = [];

			foreach($calendar['months'] as $distributions) {
				foreach($distributions as $distribution => $day) {
					$shown[] = $distribution;
					if($day['isChecked']) {
						$checked[] = $distribution;
					}
				}
			}

			$this->assertEquals($frequency, $calendar['frequency'], 'la marche rouverte ne montre pas le rythme du choix ('.$case.')');
			$this->assertEquals($this->sorted(array_diff($this->shownOf($eContract), $excluded)), $this->sorted($checked), 'la marche rouverte ne coche pas les dates retenues ('.$case.')');

			// Renvoyée sans un geste, la marche n'écrit rien.
			$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doUpdatePeriod', [
				'id' => $eContract['id'],
				'startAt' => $eContract['startAt'],
				'endAt' => $eContract['endAt'],
				'distributionsShown' => $shown,
				'distributions' => $checked
			]), 'la marche rouverte n\'enregistre pas ('.$case.')');

			$this->assertEquals($excluded, $this->sorted(ContractExclusionLib::getByContract($eContract)), 'la marche renvoyée telle quelle change les dates écartées ('.$case.')');

		}

	}

	public function testADateHeldAfterTheStepFollowsTheContractRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , $eProduct, , $cDistribution] = $this->selectionScene();

		$eContract = $this->draft($eProducer, $cDistribution, $eProduct);

		// Le brouillon n'écarte rien : le septième, tenu après l'affichage de la marche, y entre, et le
		// quatrième décoché n'emporte pas avec lui une date que la marche n'a pas montrée.
		$shown = $this->shownOf($eContract);
		$this->choose($eProducer, $cDistribution, ...range(0, 6));

		$this->assertEquals([\RedirectAction::class, NULL], $this->updatePeriod($eContract, $cDistribution, 6, $shown, [3]), 'la marche rouverte n\'enregistre pas');

		$this->assertEquals($this->ids($cDistribution, 3), ContractExclusionLib::getByContract($eContract), 'une date tenue après l\'affichage de la marche s\'écarte d\'un contrat sans sélection');

	}

	public function testTheCommitmentIsJudgedOnTheKeptDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , , , $cDistribution, $eContractDraft] = $this->selectionScene();

		// Sans build() : la règle d'engagement se pose sur six dates, que build() admettrait, et c'est la
		// marche qui suit qui la rejuge sur moins.
		$eContractDraft['absencesMax'] = 3;
		Contract::model()->select(['absencesMax'])->update($eContractDraft);

		// Trois absences sur six dates passent, et sur trois dates retenues, une souscription n'en retiendrait aucune.
		$this->assertEquals([\FailAction::class, 'Contract::absencesMax.tooHigh'], $this->updatePeriod($eContractDraft, $cDistribution, 6, $this->shownOf($eContractDraft), [1, 2, 3]), 'l\'engagement se juge sur les dates tenues et non sur les retenues');
		$this->assertEquals($this->ids($cDistribution, 1), ContractExclusionLib::getByContract($eContractDraft), 'une marche refusée écrit ses dates');

		$this->assertEquals([\RedirectAction::class, NULL], $this->updatePeriod($eContractDraft, $cDistribution, 6, $this->shownOf($eContractDraft), [1, 2]), 'trois absences sur quatre dates retenues sont refusées');

	}

	public function testAPublishedContractKeepsItsExclusions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , $eContractHalf, , , $cDistribution] = $this->selectionScene();

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdatePeriod'], $this->updatePeriod($eContractHalf, $cDistribution, 6, $this->shownOf($eContractHalf), []), 'la période d\'un contrat publié se change');
		$this->assertEquals($this->ids($cDistribution, 1, 3, 5), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'le refus touche aux dates écartées du contrat publié');

	}

	public function testTheDraftIsReadAgainUnderLockBeforeItsDatesAreWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , , , $cDistribution, $eContractDraft] = $this->selectionScene();

		$eContractDraft['cDistributionShown'] = ContractLib::getDistributionsByContractExcluding($eContractDraft, []);
		$eContractDraft['cDistributionExcluded'] = $eContractDraft['cDistributionShown']->find(fn(Distribution $eDistribution) => $eDistribution['id'] === $this->nth($cDistribution, 3)['id']);

		// Le brouillon lu par la porte, publié en base avant l'écriture.
		$this->open(clone $eContractDraft);

		$this->declareTransactionClosed();

		$this->assertEquals('acceptUpdatePeriod', $this->refusal(fn() => ContractExclusionLib::synchronizeByContract($eContractDraft)), 'les dates d\'un brouillon publié depuis la porte s\'écrivent');
		$this->assertFalse(Contract::model()->inTransaction(), 'le refus laisse la transaction ouverte');

	}

	public function testADateHeldBeforeTheStartIsNotExcluded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , $eProduct, , $cDistribution] = $this->selectionScene();

		// Un brouillon du deuxième au huitième jeudi, qui écarte le troisième, chez un producteur qui
		// rend le premier.
		$this->choose($eProducer, $cDistribution, ...range(1, 5));

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 1)), $this->getDeliveryDate($this->nth($cDistribution, 7)));
		$this->line($eContract, $eProduct, $this->ownCatalog($this->shop($this->getStructure($this->amap))));
		$this->chooseDates($eContract, $cDistribution, 2);

		// Le premier et le septième sont tenus du même geste : seul le septième est dans la période.
		$this->choose($eProducer, $cDistribution, ...range(0, 6));

		$this->assertEquals($this->ids($cDistribution, 2, 6), $this->sorted(ContractExclusionLib::getByContract($eContract)), 'une date tenue avant le début du contrat s\'écarte');

	}

	/**
	 * La saison, les six jeudis tenus, puis trois contrats du producteur sur les sept premiers : deux
	 * ouverts, l'un sans date écartée et l'autre une semaine sur deux, et un brouillon qui écarte le
	 * deuxième jeudi. Les dates écartées s'écrivent sur le brouillon, comme la marche les écrira.
	 */
	private function selectionScene(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);
		$this->writeCharter($eStructureAmap);

		$this->shop($eStructureAmap);
		$ePoint = $this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, ...array_map(fn(int $position) => $this->nth($cDistribution, $position), range(0, 5)));

		$eProduct = $this->product();
		$this->offer($this->ownCatalog($this->shop($eStructureAmap)), $eProduct);

		$eContractAll = $this->draft($eProducer, $cDistribution, $eProduct);
		$eContractHalf = $this->draft($eProducer, $cDistribution, $eProduct, 1, 3, 5);
		$eContractDraft = $this->draft($eProducer, $cDistribution, $eProduct, 1);

		$this->open($eContractAll);
		$this->open($eContractHalf);

		$this->connect($this->userProducer);

		return [$eStructureAmap, $eProducer, $eContractAll, $eContractHalf, $eProduct, $ePoint, $cDistribution, $eContractDraft];

	}

	/** Un brouillon du producteur sur les sept premiers jeudis, qui écarte les jeudis de ces rangs. */
	private function draft(Producer $eProducer, \Collection $cDistribution, \product\Product $eProduct, int ...$positions): Contract {

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 6)));

		$this->line($eContract, $eProduct, $this->ownCatalog($this->shop($this->getStructure($this->amap))));

		if($positions !== []) {
			$this->chooseDates($eContract, $cDistribution, ...$positions);
		}

		return ContractLib::getById($eContract['id'], Contract::getSelection());

	}

	/**
	 * La marche « La période » envoyée sur le brouillon, comme son formulaire la poste : chaque date
	 * tenue de la période montrée, toutes cochées sauf les jeudis de ces rangs. `$shown` borne les dates
	 * montrées, toutes celles de la période par défaut.
	 */
	private function chooseDates(Contract $eContract, \Collection $cDistribution, int ...$positions): void {

		$this->periodPosted($eContract, $this->shownOf($eContract), $this->ids($cDistribution, ...$positions));

	}

	/**
	 * La marche « La période » rouverte et envoyée jusqu'au jeudi de rang `$last`, ces dates montrées,
	 * toutes cochées sauf les jeudis de ces rangs.
	 */
	private function updatePeriod(Contract $eContract, \Collection $cDistribution, int $last, array $shown, array $unchecked): array {

		$unchecked = $this->ids($cDistribution, ...$unchecked);

		return $this->executePage('amap/contract:doUpdatePeriod', [
			'id' => $eContract['id'],
			'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $last)),
			'distributionsShown' => $shown,
			'distributions' => array_values(array_diff($shown, $unchecked))
		]);

	}

	/** Les dates tenues de la période du contrat, celles que la marche montre. */
	private function shownOf(Contract $eContract): array {
		return ContractLib::getDistributionsByContractExcluding($eContract, [])->getIds();
	}

	/** La marche envoyée avec ces dates montrées et ces dates décochées, écrite si rien n'est refusé. */
	private function periodPosted(Contract $eContract, array $shown, array $unchecked): void {

		$fw = new \FailWatch();

		ContractExclusionLib::prepareByInput($eContract, DistributionHolderLib::getUpcomingByProducer($eContract['producer']), [
			'distributionsShown' => $shown,
			'distributions' => array_values(array_diff($shown, $unchecked))
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates écartées refusées : '.json_encode($fw->get())));

		ContractExclusionLib::synchronizeByContract($eContract);

	}

	/** Une souscription signée sur toutes les dates que le contrat offre. */
	private function engageOn(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): Subscription {
		return $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, SubscriptionLib::getDistributionsOffered($eContract)->getIds());
	}

	/** « Choisir mes dates » sans rythme, les jeudis de ces rangs cochés parmi toute la saison. */
	private function choose(Producer $eProducer, \Collection $cDistribution, int ...$positions): void {

		$cDistributionChecked = new \Collection();

		foreach($positions as $position) {
			$eDistribution = $this->nth($cDistribution, $position);
			$cDistributionChecked[$eDistribution['id']] = $eDistribution;
		}

		$eProducer['datesFrequency'] = NULL;

		ProducerLib::updateDates($eProducer, $cDistribution, $cDistributionChecked);

	}

	/** Le septième jeudi, l'accueil d'un report, entre écarté dans les contrats qui ont une sélection. */
	private function assertHostExcluded(Contract $eContractAll, Contract $eContractHalf, Contract $eContractDraft, \Collection $cDistribution): void {

		$eDistributionHost = $this->nth($cDistribution, 6);

		$this->assertEquals(DistributionHolder::ACTIVE, DistributionHolder::model()->select(['status'])->whereProducer($eContractHalf['producer'])->whereDistribution($eDistributionHost)->get()['status'] ?? NULL, 'la date d\'accueil ne reçoit pas sa désignation');
		$this->assertEquals([], ContractExclusionLib::getByContract($eContractAll), 'la date d\'accueil s\'écarte d\'un contrat sans sélection');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 3, 5, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractHalf)), 'la date d\'accueil n\'entre pas écartée dans le contrat qui a une sélection');
		$this->assertEquals($this->sorted($this->ids($cDistribution, 1, 6)), $this->sorted(ContractExclusionLib::getByContract($eContractDraft)), 'la date d\'accueil n\'entre pas écartée dans le brouillon qui a une sélection');
		$this->assertTrue(SubscriptionLib::getDistributionsOffered($eContractAll)->offsetExists($eDistributionHost['id']), 'la date d\'accueil n\'est pas offerte au contrat sans sélection');
		$this->assertFalse(SubscriptionLib::getDistributionsOffered($eContractHalf)->offsetExists($eDistributionHost['id']), 'la date d\'accueil est offerte au contrat qui a une sélection');

	}

	/** La livraison telle que le panneau du producteur la lit, comme dans `DistributionHolderPostponeTest`. */
	private function read(Contract $eContract, Distribution $eDistribution): DistributionHolder {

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

	private function lineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(['id', 'postponedTo'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/** Le refus d'une date montrée puis décochée, et les dates que la marche écarte. */
	private function excludeFail(Contract $eContract, mixed $distribution): array {

		$fw = new \FailWatch();

		ContractExclusionLib::prepareByInput($eContract, DistributionHolderLib::getUpcomingByProducer($eContract['producer']), [
			'distributionsShown' => [$distribution],
			'distributions' => []
		]);

		return [$fw->ok() ? '' : (string)$fw->getLast(), $eContract['cDistributionExcluded']->getIds()];

	}

	/** Le nom du refus qu'un appel lève, ou NULL quand il passe. */
	private function failOf(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			return is_string($fail) ? substr($fail, strpos($fail, '\\') + 1) : implode(', ', array_column($fail->format(), 0));
		}

		return NULL;

	}

	/**
	 * La porte que nomme le refus d'un geste du Lib, lue comme `executePage()` la lit : le cadriciel
	 * rend la raison en HTML dans la propriété protégée `wrong`.
	 */
	private function refusal(\Closure $write): string {

		try {
			$write();
		} catch(\NotExpectedAction $action) {
			$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '';
			return preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) ? $match[1] : $wrong;
		}

		return 'aucun refus';

	}

	/** Les identifiants des jeudis de ces rangs, dans l'ordre des jours. */
	private function ids(\Collection $cDistribution, int ...$positions): array {
		return array_map(fn(int $position) => $this->nth($cDistribution, $position)['id'], $positions);
	}

	private function sorted(array $ids): array {
		sort($ids);
		return $ids;
	}

}
?>
