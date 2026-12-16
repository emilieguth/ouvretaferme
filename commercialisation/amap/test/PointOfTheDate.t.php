<?php
namespace amap;

/**
 * Le point de retrait d'un adhérent est celui de la date (décidé le 2026-11-21), sur une AMAP de
 * trois points : la salle des fêtes, la halle et le garage. Une date d'avant le 2026-11-21 peut en
 * porter plusieurs, et chaque souscription y garde alors le sien (G11-04). Le producteur lit les
 * points de la date, comme le bureau : il ne choisit plus les siens (décidé le 2026-11-20).
 *
 * 1. un point que la date ne porte pas ne parait ni sur les dates du producteur ni sur sa feuille ;
 * 2. une souscription prise à un point que la date ne porte plus est servie au point de la date, et
 *    au sien sur une date sans point actif ;
 * 3. le rang du pli des dates nomme le point de l'adhérent quand la date en porte plusieurs ;
 * 4. la carte de l'accueil range chaque panier sous le point où il se retire ;
 * 5. une date dont le bureau change le lieu sert tous ses adhérents au nouveau, sur la feuille, à
 *    l'accueil et sur ses ventes, nées avant comme après ;
 * 6. une vente livrée ou annulée garde son point, et une vente dont la date sert encore le point ne
 *    bouge pas ;
 * 7. le point ne se choisit plus en souscrivant : le formulaire pose le point par défaut de l'AMAP ;
 * 8. la carte « En cours » de l'adhérent nomme le point de la prochaine date qu'elle annonce.
 *
 * Lancement : dev/test package=amap file=PointOfTheDate
 */
class PointOfTheDateTest extends SubscriptionFixtureTest {

	public function testAPointTheDateDoesNotCarryLeavesTheProducerDatesAndSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall, $ePointGarage] = $this->scenePoints();

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointHall, $cDistribution);

		$eProducer = $this->producer($eContract);
		$this->carry($cDistribution, $ePoint, $ePointHall);

		$eDistribution = $this->nth($cDistribution, 1);
		$garage = encode($ePointGarage['name']);
		$served = $this->sorted([$ePoint['id'], $ePointHall['id']]);

		$this->assertEquals(
			array_fill(0, $this->held($eProducer)->count(), $served),
			array_values($this->held($eProducer)->makeArray(fn(Distribution $eDistributionHeld) => $this->sorted($eDistributionHeld['cPoint']->getIds()))),
			'les dates du producteur ne portent pas les seuls points de la date'
		);
		$this->assertEquals($served, $this->sorted($this->unfold($eProducer, $eDistribution)['cPoint']->getIds()), 'le pli d\'une date suivante porte un point que la date ne porte pas');

		// `getByProducer()` et non `getMemorizedByProducer()`, qui mémoïse la liste pour tout le processus.
		$eStructureProducer = $this->getStructure($this->structureFirst);
		$cProducer = ProducerLib::getByProducer($eStructureProducer);

		ProducerLib::fillDistributionNext($eStructureProducer, $cProducer);

		$this->assertEquals($this->sorted([$ePoint['id'], $ePointHall['id']]), $this->sorted($cProducer[$eProducer['id']]['eDistributionNext']['cPoint']->getIds()), 'la carte de l\'AMAP chez le producteur annonce un point que la date ne porte pas');

		$pointsProducer = $this->sheetPoints($this->sheetPath($eProducer, $eDistribution, 'producer'))->getIds();

		$this->connect(self::USER);

		$pointsAmap = $this->sheetPoints($this->sheetPath($eProducer, $eDistribution, 'amap'))->getIds();

		$this->connect($this->userProducer);

		$this->assertEquals($served, $this->sorted($pointsAmap), 'la feuille du bureau ne tient pas les points de la date');
		$this->assertEquals($served, $this->sorted($pointsProducer), 'la feuille du producteur ne tient pas les points de la date, comme celle du bureau');

		$data = $this->pdfData($eStructureAmap, $eDistribution, $eProducer);
		$pdf = new SheetUi()->getPdf($data->eDistribution, $data->cProducer);

		$this->assertEquals($served, $this->sorted($data->eDistribution['cPointSheet']->getIds()), 'la feuille imprimée du producteur tient un point que la date ne porte pas');
		$this->assertFalse(str_contains($pdf, $garage), 'la feuille imprimée du producteur nomme un point que la date ne porte pas');

	}

	/** Retirer de la date le point d'un adhérent le sert au point de la date, sans section pour l'ancien. */
	public function testASubscriptionAtAPointTheDateNoLongerCarriesIsServedAtTheDatePoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, , $ePointGarage] = $this->scenePoints();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointGarage, $cDistribution);

		$eProducer = $this->producer($eContract);
		$this->carry($cDistribution, $ePoint);

		$cPointSheet = $this->sheetPoints($this->sheetPath($eProducer, $this->nth($cDistribution, 0), 'producer'));

		$this->assertEquals([$ePoint['id']], $cPointSheet->getIds(), 'la feuille tient une section pour un point que la date ne porte plus');
		$this->assertEquals([$eSubscription['id']], $cPointSheet[$ePoint['id']]['ccSubscription'][$eProducer['id']]->getIds(), 'Bruno n\'est pas servi au point de la date');

	}

	/**
	 * Une date sans point actif sert l'adhérent au point de sa souscription, dans une section à lui : un
	 * panier se remet toujours quelque part (`Subscription::getPointAmong()`).
	 */
	public function testADateWithoutAnyPointServesTheSubscriptionPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution, , $ePointGarage] = $this->scenePoints();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointGarage, $cDistribution);

		$eProducer = $this->producer($eContract);
		$this->carry($cDistribution);

		$cPointSheet = $this->sheetPoints($this->sheetPath($eProducer, $this->nth($cDistribution, 0), 'producer'));

		$this->assertEquals([$ePointGarage['id']], $cPointSheet->getIds(), 'la feuille d\'une date sans point ne tient pas la section du point de Bruno');
		$this->assertEquals([$eSubscription['id']], $cPointSheet[$ePointGarage['id']]['ccSubscription'][$eProducer['id']]->getIds(), 'Bruno n\'est pas servi au point de sa souscription');

	}

	/** Deux points sur la date : chaque rang dit le sien. Un seul : aucun rang n'en dit rien, chacun s'y retirant. */
	public function testTheRowNamesItsPointWhenTheDateCarriesSeveral(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eCustomerAgathe = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno');

		$this->engage($eStructureAmap, $eContract, $eCustomerAgathe, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerBruno, $eProduct, $ePointHall, $cDistribution);

		$eProducer = $this->producer($eContract);
		$this->carry($cDistribution, $ePoint, $ePointHall);

		$eDistribution = $this->unfold($eProducer, $this->nth($cDistribution, 1));

		$this->assertTrue(str_contains($this->adherentPoint($eDistribution, $eCustomerAgathe), encode($ePoint['name'])), 'le rang d\'Agathe ne dit pas son point');
		$this->assertTrue(str_contains($this->adherentPoint($eDistribution, $eCustomerBruno), encode($ePointHall['name'])), 'le rang de Bruno ne dit pas le sien');
		$this->assertTrue(str_contains($this->adherentPoint($this->held($eProducer)->first(), $eCustomerBruno), encode($ePointHall['name'])), 'la prochaine date ne dit pas le point de Bruno');

		$this->carry($cDistribution, $ePoint);

		$eDistribution = $this->unfold($eProducer, $this->nth($cDistribution, 1));

		$this->assertEquals('', $this->adherentPoint($eDistribution, $eCustomerAgathe), 'un seul point sur la date, le rang le nomme encore');
		$this->assertEquals('', $this->adherentPoint($eDistribution, $eCustomerBruno), 'le rang de Bruno nomme un point que la date ne porte plus');

	}

	/** Un foyer aux deux points lit chaque panier sous le sien. */
	public function testTheHomeCardSortsEachBasketUnderItsPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$eProductOther = ContractProductLib::getByContract($eContractOther)->first()['product'];

		$eCustomer = $this->customer($eStructureAmap, 'Céleste');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProductOther, $ePointHall, $cDistribution);

		$eDistribution = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer), NULL);

		$this->assertEquals($this->sorted([$ePoint['id'], $ePointHall['id']]), $this->sorted($eDistribution['cPointHome']->getIds()), 'la carte ne porte pas les deux points du foyer');
		$this->assertEquals([$eProduct['id']], $eDistribution['cPointHome'][$ePoint['id']]['cSubscriptionDistribution']->getColumnCollection('subscription')->getColumnCollection('product')->getIds(), 'le panier de la salle n\'est pas rangé sous elle');
		$this->assertEquals([$eProductOther['id']], $eDistribution['cPointHome'][$ePointHall['id']]['cSubscriptionDistribution']->getColumnCollection('subscription')->getColumnCollection('product')->getIds(), 'le panier de la halle n\'est pas rangé sous elle');

		$productsByBand = [];

		foreach($eDistribution['cPointHome'] as $ePointHome) {
			$productsByBand = array_merge($productsByBand, $ePointHome['cSubscriptionDistribution']->getColumnCollection('subscription')->getColumnCollection('product')->getIds());
		}

		$this->assertEquals($productsByBand, $eDistribution['cSubscriptionDistribution']->getColumnCollection('subscription')->getColumnCollection('product')->getIds(), 'les portes « Je ne viendrai pas » ne suivent pas l\'ordre des bandes');

	}

	/**
	 * Agathe souscrit à la salle, et le bureau a passé la première date à la halle : la carte « En
	 * cours », qui annonce cette date pour prochaine, dit la halle. La première date remise à la salle,
	 * la carte redit la salle.
	 */
	public function testTheContractCardNamesThePointOfItsNextDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->carry($cDistribution, $ePoint);

		$eDistribution = $this->nth($cDistribution, 0);
		$this->carry(new \Collection([$eDistribution]), $ePointHall);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$cSubscription = SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomer);
		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscription);

		$this->assertTrue($cSubscription->first()['eDistributionNext']->is($eDistribution), 'témoin : la carte n\'annonce pas la première date');

		$hall = ' · '.encode($ePointHall['name']).' · ';
		$room = ' · '.encode($ePoint['name']).' · ';

		$html = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertTrue(str_contains($html, $hall), 'la carte ne dit pas la halle, où se retire le panier de sa prochaine date');
		$this->assertFalse(str_contains($html, $room), 'la carte dit la salle de la souscription, que sa prochaine date ne porte pas');

		$this->carry(new \Collection([$eDistribution]), $ePoint);

		$html = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertTrue(str_contains($html, $room), 'témoin : la carte d\'une date remise à la salle ne dit pas la salle');

	}

	/** Un seul point : la carte n'en porte qu'un, celui de la souscription. */
	public function testTheHomeCardOfOnePointKeepsItInTheHead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution, $ePointHall] = $this->scenePoints();

		$eCustomer = $this->customer($eStructureAmap, 'Céleste');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePointHall, $cDistribution);

		$eDistribution = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer), NULL);

		$this->assertEquals([$ePointHall['id']], $eDistribution['cPointHome']->getIds(), 'la carte ne porte pas le seul point de la souscription');

	}

	/**
	 * Le bureau change le lieu de la première date par son panneau : Agathe et Bruno, souscrits à la
	 * salle, s'y retirent à la halle. La vente d'Agathe, née avant, suit la halle (décidé le
	 * 2026-11-21), et celle de Bruno, née après, y nait. La date suivante reste à la salle, avec la
	 * vente qu'Agathe y a déjà.
	 */
	public function testTheMovedDateServesEveryoneAtItsNewPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->carry($cDistribution, $ePoint);

		$eCustomerAgathe = $this->customer($eStructureAmap, 'Agathe');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno');

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $eCustomerAgathe, $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$cSaleBefore = SaleLib::createByDistribution($eProducer, $this->reload($eDistribution));

		if($this->assertDecorPresent($cSaleBefore->count() === 1, 'la vente d\'Agathe sur la première date') === FALSE) {
			return;
		}

		$this->assertTrue($this->salePoint($cSaleBefore->first())->is($ePoint), 'témoin : la vente d\'Agathe ne nait pas à la salle');

		$cSaleNext = SaleLib::createByDistribution($eProducer, $this->reload($this->nth($cDistribution, 1)));

		if($this->assertDecorPresent($cSaleNext->count() === 1, 'la vente d\'Agathe sur la date suivante') === FALSE) {
			return;
		}

		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => $eDistribution['shopDate']['deliveryDate'],
			'slotStart' => '',
			'slotEnd' => '',
			'point' => $ePointHall['id']
		]), 'témoin : le lieu de la date ne s\'écrit pas');

		$this->connect($this->userProducer);

		$cPointSheet = $this->sheetPoints($this->sheetPath($eProducer, $eDistribution, 'producer'));

		$this->assertEquals([$ePointHall['id']], $cPointSheet->getIds(), 'la feuille de la date déplacée garde une section pour la salle');
		$this->assertEquals(
			$this->sorted([$eSubscriptionAgathe['id'], $eSubscriptionBruno['id']]),
			$this->sorted($cPointSheet[$ePointHall['id']]['ccSubscription'][$eProducer['id']]->getIds()),
			'la halle ne sert pas les deux adhérents de la salle'
		);

		$this->assertEquals([$ePoint['id']], $this->sheetPoints($this->sheetPath($eProducer, $this->nth($cDistribution, 1), 'producer'))->getIds(), 'la date suivante quitte la salle avec la première');

		$this->assertTrue($this->salePoint($cSaleBefore->first())->is($ePointHall), 'la vente d\'Agathe, née avant, ne suit pas la halle');
		$this->assertTrue($this->salePoint($cSaleNext->first())->is($ePoint), 'la vente d\'Agathe sur la date suivante quitte la salle');

		$eDistributionHome = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomerAgathe), NULL);

		$this->assertTrue($eDistributionHome->is($eDistribution), 'témoin : l\'accueil d\'Agathe ne montre pas la première date');
		$this->assertEquals([$ePointHall['id']], $eDistributionHome['cPointHome']->getIds(), 'l\'accueil d\'Agathe ne dit pas le nouveau lieu');

		$cSaleAfter = SaleLib::createByDistribution($eProducer, $this->reload($eDistribution));

		$this->assertEquals(1, $cSaleAfter->count(), 'témoin : la vente de Bruno ne nait pas');
		$this->assertTrue($this->salePoint($cSaleAfter->first())->is($ePointHall), 'la vente de Bruno ne nait pas à la halle');

	}

	/**
	 * Le bureau change le lieu d'une date dont une vente est livrée et une autre annulée : la vente
	 * ouverte suit la halle, les deux autres gardent la salle, celle de leurs pièces ou d'une vente que
	 * plus rien ne sert.
	 */
	public function testALockedSaleKeepsItsPointWhenThePlaceChanges(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->carry($cDistribution, $ePoint);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCeleste = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Céleste'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$cSale = SaleLib::createByDistribution($eProducer, $this->reload($eDistribution));

		if($this->assertDecorPresent($cSale->count() === 3, 'les ventes d\'Agathe, Bruno et Céleste sur la première date') === FALSE) {
			return;
		}

		$this->updatePreparationStatus($this->subscriptionSale($eSubscriptionBruno, $eDistribution), \selling\Sale::DELIVERED);
		$this->updatePreparationStatus($this->subscriptionSale($eSubscriptionCeleste, $eDistribution), \selling\Sale::CANCELED);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->subscriptionSale($eSubscriptionBruno, $eDistribution)['preparationStatus'], 'témoin : la vente de Bruno n\'est pas livrée');
		$this->assertEquals(\selling\Sale::CANCELED, $this->subscriptionSale($eSubscriptionCeleste, $eDistribution)['preparationStatus'], 'témoin : la vente de Céleste n\'est pas annulée');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => $eDistribution['shopDate']['deliveryDate'],
			'slotStart' => '',
			'slotEnd' => '',
			'point' => $ePointHall['id']
		]), 'témoin : le lieu de la date ne s\'écrit pas');

		$this->connect($this->userProducer);

		$this->assertTrue($this->subscriptionSale($eSubscriptionAgathe, $eDistribution)['shopPoint']->is($ePointHall), 'la vente ouverte d\'Agathe ne suit pas la halle');
		$this->assertTrue($this->subscriptionSale($eSubscriptionBruno, $eDistribution)['shopPoint']->is($ePoint), 'la vente livrée de Bruno quitte la salle où son panier a été remis');
		$this->assertTrue($this->subscriptionSale($eSubscriptionCeleste, $eDistribution)['shopPoint']->is($ePoint), 'la vente annulée de Céleste est réécrite');

	}

	/**
	 * Une date à deux points, la salle et la halle, dont la salle part : la vente de Bruno, à la halle,
	 * ne bouge pas, et celle d'Agathe va où sa souscription se retire désormais
	 * (`Subscription::getPointAmong()`), une seule règle pour la vente et la feuille.
	 */
	public function testASaleWhosePointStaysServedDoesNotMove(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall, $ePointGarage] = $this->scenePoints();

		$this->carry($cDistribution, $ePoint, $ePointHall);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointHall, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$cSale = SaleLib::createByDistribution($eProducer, $this->reload($eDistribution));

		if($this->assertDecorPresent($cSale->count() === 2, 'les ventes d\'Agathe et Bruno sur la première date') === FALSE) {
			return;
		}

		$this->assertTrue($this->subscriptionSale($eSubscriptionAgathe, $eDistribution)['shopPoint']->is($ePoint), 'témoin : la vente d\'Agathe ne nait pas à la salle');
		$this->assertTrue($this->subscriptionSale($eSubscriptionBruno, $eDistribution)['shopPoint']->is($ePointHall), 'témoin : la vente de Bruno ne nait pas à la halle');

		$this->carry(new \Collection([$eDistribution]), $ePointHall, $ePointGarage);

		$eDistributionMoved = $this->reload($eDistribution);

		SaleLib::updateShopPointByDistribution($eDistributionMoved);

		DistributionLib::fillPoints(new \Collection([$eDistributionMoved['id'] => $eDistributionMoved]));

		$eSubscriptionAgatheRead = Subscription::model()
			->select(['shopPoint'])
			->whereId($eSubscriptionAgathe)
			->get();

		$ePointAgathe = $eSubscriptionAgatheRead->getPointAmong($eDistributionMoved['cPoint']);

		$this->assertFalse($ePointAgathe->is($ePointHall), 'témoin : Agathe se retire à la halle, le premier point de la date, et rien ne distingue la règle d\'un repli sur le point de Bruno');
		$this->assertTrue($this->subscriptionSale($eSubscriptionAgathe, $eDistribution)['shopPoint']->is($ePointAgathe), 'la vente d\'Agathe ne va pas où sa souscription se retire');
		$this->assertTrue($this->subscriptionSale($eSubscriptionBruno, $eDistribution)['shopPoint']->is($ePointHall), 'la vente de Bruno quitte la halle que la date sert encore');

	}

	/** Une date qui ne sert plus aucun point ne déplace pas ses ventes : aucune n'y perd le sien. */
	public function testADateWithoutAnyPointKeepsItsSalesPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scenePoints();

		$this->carry($cDistribution, $ePoint);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$cSale = SaleLib::createByDistribution($eProducer, $this->reload($eDistribution));

		if($this->assertDecorPresent($cSale->count() === 1, 'la vente d\'Agathe sur la première date') === FALSE) {
			return;
		}

		$this->carry(new \Collection([$eDistribution]));

		SaleLib::updateShopPointByDistribution($this->reload($eDistribution));

		$this->assertTrue($this->subscriptionSale($eSubscriptionAgathe, $eDistribution)['shopPoint']->is($ePoint), 'la vente d\'Agathe perd la salle sur une date sans point');

	}

	/**
	 * Le formulaire de souscription, ici celui où le producteur inscrit un adhérent, ne propose aucun
	 * point sur une AMAP qui en tient trois : il pose en caché le point par défaut, ici la halle,
	 * choisie par le bureau, et non le premier créé.
	 */
	public function testTheSubscribeFormPostsTheDefaultPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $ePointHall] = $this->scenePoints();

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdatePointDefault', ['amap' => $eStructureAmap['id'], 'pointDefault' => $ePointHall['id']]), 'témoin : la halle ne devient pas le point par défaut');

		$this->connect($this->userProducer);

		$form = $this->renderView('ferme/'.$eContract['producer']['producer']['id'].'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/inscrire', 'amap/subscription', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire');

		// Les champs se cherchent par leurs attributs, dans n'importe quel ordre : `name` et `value` sont
		// ce que le formulaire poste.
		preg_match_all('/<(?:input|select)\b[^>]*\bname="shopPoint"[^>]*>/', $form, $matches);

		$this->assertEquals(1, count($matches[0]), 'le formulaire ne porte pas un seul champ du point');
		$this->assertTrue(
			str_starts_with($matches[0][0] ?? '', '<input') and
			str_contains($matches[0][0], 'type="hidden"') and
			str_contains($matches[0][0], 'value="'.$ePointHall['id'].'"'),
			'le formulaire propose de choisir le point, ou ne poste pas le point par défaut'
		);

	}

	/**
	 * La scène de la souscription sur une AMAP de trois points, que chaque date porte tous. Les
	 * créneaux s'écrivent après : `point()`, que la scène rappelle, remet le sien à vide.
	 */
	private function scenePoints(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->solePoint($eStructureAmap);
		$ePointHall = $this->place($eStructureAmap, 'zzTest Halle ', 'Place du Marché');
		$ePointGarage = $this->place($eStructureAmap, 'zzTest Garage ', 'Rue du Lavoir');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->carry($cDistribution, $ePoint, $ePointHall, $ePointGarage);

		$this->slot($ePoint, '10:00:00', '12:00:00');
		$this->slot($ePointHall, '09:30:00', '11:30:00');

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall, $ePointGarage];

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
		// deux créneaux exactement, et seul le rendu qui les lit est éprouvé ici.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

	}

	/** Un second contrat ouvert du même producteur sur la même saison, avec sa propre formule. */
	private function secondContract(Contract $eContract, \Collection $cDistribution): Contract {

		$this->connect(self::USER);

		$eContractOther = $this->contract(
			$eContract['producer'],
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eProductOther = $this->product(4.5);

		$this->offer($eCatalog, $eProductOther);
		$this->line($eContractOther, $eProductOther, $eCatalog);

		$this->open($eContractOther);

		$this->connect($this->userProducer);

		return $eContractOther;

	}

	private function sheetPath(Producer $eProducer, Distribution $eDistribution, string $origin): string {

		return ($origin === 'amap')
			? 'ferme/'.$eProducer['amap']['id'].'/distributions/'.$eDistribution['id'].'/feuille'
			: 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/distributions/'.$eDistribution['id'].'/feuille';

	}

	/** Les points dont la page de la feuille prépare une section. */
	private function sheetPoints(string $path): \Collection {

		return $this->viewData($path)->eDistribution['cPointSheet'];

	}

	/** La date que prépare la lecture du pli. */
	private function unfold(Producer $eProducer, Distribution $eDistribution): Distribution {

		$action = $this->executePageAction('amap/index:heldDeck', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistribution;

	}

	/** « Les distributions que vous livrez », que la page de l'AMAP prépare. */
	private function held(Producer $eProducer): \Collection {

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cDistributionHeld;

	}

	/**
	 * Ce que le rang de l'adhérent dit de son point dans le pli d'une date. Le rang se cherche par son
	 * nom : le pli range les clients du producteur, dont l'id n'est pas celui du client de l'AMAP.
	 */
	private function adherentPoint(Distribution $eDistribution, \selling\Customer $eCustomer): string {

		foreach($eDistribution['cProduct'] as $eProduct) {

			$cCustomerRow = $eProduct['cCustomer']->find(fn(\selling\Customer $eCustomerRow) => $eCustomerRow->getName() === $eCustomer->getName());

			if($cCustomerRow->notEmpty()) {
				return new \ReflectionMethod(DistributionUi::class, 'getAdherentPoint')->invoke(NULL, $eDistribution, $cCustomerRow->first());
			}

		}

		throw new \Exception('l\'adhérent n\'a pas de rang dans le pli');

	}

	/** La date relue, avec les points que le panneau vient de lui écrire. */
	private function reload(Distribution $eDistribution): Distribution {

		return Distribution::model()
			->select(Distribution::getSelection())
			->whereId($eDistribution)
			->get();

	}

	private function salePoint(\selling\Sale $eSale): \shop\Point {

		return \selling\Sale::model()
			->select(['shopPoint'])
			->whereId($eSale)
			->get()['shopPoint'];

	}

	/** La vente qui porte la ligne de cette souscription sur cette date, relue en base. */
	private function subscriptionSale(Subscription $eSubscription, Distribution $eDistribution): \selling\Sale {

		$eItem = \selling\Item::model()
			->select(['sale'])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->get();

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eItem['sale'])
			->get();

	}

	private function sorted(array $ids): array {

		sort($ids);

		return $ids;

	}

}
?>
