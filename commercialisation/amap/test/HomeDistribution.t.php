<?php
namespace amap;

/**
 * La prochaine distribution du foyer en tête de la page de l'AMAP : la date qui vient, tous contrats
 * réunis, ce que le foyer y retire, et le passage à la précédente et à la suivante.
 *
 * Ce qui s'y prouve :
 * 1. sans contrat signé, il n'y a pas de deck, brouillon compris ;
 * 2. la première date à venir s'affiche, sans « précédente » sur la première, sans « suivante » sur
 *    la dernière, et une date demandée hors du jeu du foyer retombe sur la première à venir ;
 * 3. deux contrats sur la même date rendent leurs deux produits dans le même deck, qui se dit alors à
 *    plusieurs contrats, et un seul ne s'y dit pas ; avec une seule porte pour deux contrats, il s'y
 *    dit encore ;
 * 4. une absence reste dans la liste avec sa date de report, et le panier reporté
 *    s'ajoute à la quantité de la date qui l'accueille ;
 * 5. un contrat « commande par date » sans ligne ce jour-là n'apporte rien à la date ;
 * 6. l'onglet Distributions ne prépare que le deck, et le tableau de bord sous une date y mène ;
 * 7. les deux distributions voisines s'ouvrent chacune par son adresse dans l'onglet Distributions ;
 * 8. un panier reporté dit sur sa ligne de quelle date il vient, et s'il est avancé, sur une date
 *    antérieure à la sienne, ou reporté, et la date qu'il quitte dit le même sens ;
 * 9. le deck lit le poste que le foyer tient ce jour-là, et seulement ce jour-là ;
 * 10. « Je ne viendrai pas » ouvre le panneau d'absence de la ligne, pour qui peut la poser, et
 *    tant que le compte des absences laisse une place (G10-09) ;
 * 11. un contrat réglé à chaque distribution porte la vente du jour, et elle seule ;
 * 12. l'onglet Contrats range parmi les terminés un contrat dont la date de fin est passée, et
 *    l'onglet Distributions parcourt toujours ses dates ;
 * 13. la cagnotte n'a son deck que chez le titulaire d'une souscription qu'elle règle : la cagnotte
 *    est celle de sa fiche chez le producteur, et le second adhérent n'en voit rien.
 * 14. deux portes « Je ne viendrai pas » d'un même contrat se distinguent par leur produit, une porte
 *    seule de son contrat non, et cela même un jour où le contrat est seul.
 * 15. le panneau d'absence nomme la formule quittée quand le même jour porte une autre formule du même
 *    contrat, et pas pour une formule seule de son contrat, même à côté d'un autre contrat.
 * 16. ce que l'annulation d'une date déduit distingue le panier reporté sur elle du panier retenu de
 *    la même souscription, et dit son sens ; l'annulation de plusieurs dates nomme sur chaque panier
 *    la date qui le retire, y compris un panier accueilli venu d'une date hors de la sélection.
 * 17. une ligne d'absence, reportée ou non, ne porte pas le contenu annoncé pour la date, la ligne
 *    servie le porte ;
 * 18. une commande par date signée, sans commande ce jour, se lit sur la carte tant que ses commandes
 *    sont ouvertes et que son producteur livre (`cSubscriptionOrder`, avec `orderUntil`) ; la date où
 *    elle est seule ne s'ouvre que demandée, et jamais à un autre adhérent ni par la date d'une autre
 *    AMAP ; partagée, elle ne se propose qu'au titulaire, seul à écrire la grille ; une vente qui
 *    n'accueille plus de ligne n'en propose aucune.
 * 19. les semaines suivantes du tableau de bord sont les trois dates après le deck : une absence y
 *    garde son report, un panier reporté s'ajoute à la date suivante qui l'accueille, une commande par
 *    date n'est qu'à sa date et y porte ses produits, une date annulée se dit annulée.
 *
 * Décor : `SubscriptionFixtureTest`, dont la saison part à trente jours : toutes ses dates sont à venir.
 *
 * Lancement : dev/test package=amap file=HomeDistribution
 */
class HomeDistributionTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		// L'autre AMAP du point 18.
		$this->seedAmapBlank();

	}

	public function testNoSignedContractHasNoDeck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Aline');

		$this->assertTrue($this->home($eStructureAmap, $eCustomer)->empty(), 'un foyer sans souscription a une distribution en tête');

		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertTrue($eDistributionHome->empty(), 'un brouillon met une distribution en tête');

	}

	public function testFirstUpcomingThenNavigation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Basile');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, 3);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionHome['id'], 'la tête n\'est pas la première date à venir');
		$this->assertTrue($eDistributionHome['eDistributionPrevious']->empty(), 'la première date a une précédente');
		$this->assertEquals($this->nth($cDistribution, 1)['id'], $eDistributionHome['eDistributionNext']['id'], 'la suivante n\'est pas la deuxième date');
		$this->assertEquals([$eSubscription['id']], array_keys($eDistributionHome['cSubscriptionDistribution']->getArrayCopy()), 'la date ne porte pas la souscription du foyer');
		$this->assertEquals(1.0, (float)$eDistributionHome['cSubscriptionDistribution']->first()['quantity'], 'la quantité n\'est pas celle de la souscription');

		$html = $this->render($eDistributionHome);

		$this->assertTrue(str_contains($html, 'href="'.SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription).'"'), 'le produit ne mène pas à la souscription');
		$this->assertTrue(str_contains($html, '×&nbsp;1'), 'la quantité du panier se coupe de son signe');

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionLast));

		$this->assertEquals($eDistributionLast['id'], $eDistributionHome['id'], 'la date demandée n\'est pas affichée');
		$this->assertTrue($eDistributionHome['eDistributionNext']->empty(), 'la dernière date a une suivante');
		$this->assertEquals($this->nth($cDistribution, 2)['id'], $eDistributionHome['eDistributionPrevious']['id'], 'la précédente de la dernière n\'est pas l\'avant-dernière');

		$this->assertEquals($eDistributionFirst['id'], $this->home($eStructureAmap, $eCustomer, '2000-01-01')['id'], 'une date hors du foyer ne retombe pas sur la première à venir');

	}

	public function testTwoContractsShareTheDeck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$eProductOther = ContractProductLib::getByContract($eContractOther)->first()['product'];

		$eCustomer = $this->customer($eStructureAmap, 'Céleste');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertFalse($this->home($eStructureAmap, $eCustomer)['severalContracts'], 'un seul contrat se dit à plusieurs contrats');

		$eSubscriptionOther = $this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProductOther, $ePoint, $cDistribution);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$ids = array_keys($eDistributionHome['cSubscriptionDistribution']->getArrayCopy());
		sort($ids);

		$this->assertEquals([$eSubscription['id'], $eSubscriptionOther['id']], $ids, 'les deux contrats ne sont pas dans le même deck');
		$this->assertTrue($eDistributionHome['severalContracts'], 'deux contrats le même jour ne se disent pas à plusieurs contrats');

	}

	/**
	 * Point 3, suite : un jour à deux contrats dont un seul laisse poser une absence, le deck se dit
	 * encore à plusieurs contrats, et c'est de ce drapeau, pas du nombre de portes, que la porte seule
	 * tient le nom de son contrat.
	 */
	public function testOneDoorOfTwoContractsKeepsTheDeckSeveral(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$eProductOther = ContractProductLib::getByContract($eContractOther)->first()['product'];

		// Le second contrat ne permet aucune absence, donc aucune porte.
		$this->tune($eContractOther, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0, 'absencesMax' => 0]);

		$eUser = $this->createUser('zztest.l10.porte-seule@example.org', 'Porte seule L10');
		$eCustomer = $this->customer($eStructureAmap, 'Bérénice', $eUser);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProductOther, $ePoint, $cDistribution);

		$this->connect($eUser['id']);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$cSubscriptionDistributionDoor = $eDistributionHome['cSubscriptionDistribution']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['absentDoor']);

		$this->assertEquals(1, $cSubscriptionDistributionDoor->count(), 'témoin : le jour n\'a pas une seule porte');
		$this->assertTrue($cSubscriptionDistributionDoor->first()['subscription']->is($eSubscription), 'témoin : la seule porte du jour n\'est pas celle du premier contrat');
		$this->assertTrue($eDistributionHome['severalContracts'], 'une porte seule un jour à deux contrats ne se dit pas à plusieurs contrats');
		$this->assertFalse($cSubscriptionDistributionDoor->first()['absentDoorShared'], 'une porte seule de son contrat nomme son produit');

	}

	/**
	 * Point 14, suite : deux souscriptions d'un seul contrat (R-18), sans autre contrat ce jour-là. Le deck ne se dit
	 * pas à plusieurs contrats, et c'est le partage des portes qui les distingue.
	 */
	public function testTwoSubscriptionsOfOneContractAloneShareTheirDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eUser = $this->createUser('zztest.l10.deux-souscriptions@example.org', 'Deux souscriptions L10');
		$eCustomer = $this->customer($eStructureAmap, 'Clémence', $eUser);

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($eUser['id']);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$cSubscriptionDistributionDoor = $eDistributionHome['cSubscriptionDistribution']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['absentDoor']);

		$this->assertEquals(2, $cSubscriptionDistributionDoor->count(), 'témoin : les deux souscriptions n\'ont pas chacune leur porte');
		$this->assertFalse($eDistributionHome['severalContracts'], 'deux souscriptions d\'un seul contrat se disent à plusieurs contrats');
		$this->assertEquals([TRUE, TRUE], array_values($cSubscriptionDistributionDoor->getColumn('absentDoorShared')), 'deux portes d\'un seul contrat ne se disent pas partagées');

	}

	public function testTwoDoorsOfOneContractAreTold(): void {

		$door = fn(int $id, int $contract, bool $absentDoor) => new SubscriptionDistribution([
			'id' => $id,
			'absentDoor' => $absentDoor,
			'subscription' => new Subscription(['id' => $id, 'contract' => new Contract(['id' => $contract])])
		]);

		// Deux formules du même contrat, une porte d'un autre contrat, et une ligne du premier contrat
		// sans porte (une commande par date ne connaît pas l'absence).
		$cSubscriptionDistribution = new \Collection([
			1 => $door(1, 10, TRUE),
			2 => $door(2, 10, TRUE),
			3 => $door(3, 20, TRUE),
			4 => $door(4, 10, FALSE)
		]);

		SubscriptionDistributionLib::fillHomeDoors($cSubscriptionDistribution);

		$this->assertEquals(
			[1 => TRUE, 2 => TRUE, 3 => FALSE, 4 => FALSE],
			$cSubscriptionDistribution->getColumn('absentDoorShared', 'id'),
			'deux portes du même contrat ne se distinguent pas par leur produit, ou une porte seule de son contrat le fait'
		);

	}

	public function testTheAbsencePanelNamesTheFormulaLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$eProductOther = ContractProductLib::getByContract($eContractOther)->first()['product'];

		$eCustomer = $this->customer($eStructureAmap, 'Faustine');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProductOther, $ePoint, $cDistribution);

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $cDistribution->first());

		SubscriptionDistributionLib::fillFormulaShared($eSubscriptionDistribution);

		$this->assertFalse($eSubscriptionDistribution['formulaShared'], 'une formule seule de son contrat, l\'autre contrat à côté, se dit partagée');

		// Une seconde souscription au même contrat, encore en brouillon : elle ne livre rien.
		$eSubscriptionSecond = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionDistributionLib::fillFormulaShared($eSubscriptionDistribution);

		$this->assertFalse($eSubscriptionDistribution['formulaShared'], 'un brouillon du même contrat fait nommer la formule quittée');

		// Le producteur l'inscrit pour de bon (R-18).
		SubscriptionLib::sign($eSubscriptionSecond, $this->consent());

		SubscriptionDistributionLib::fillFormulaShared($eSubscriptionDistribution);

		$this->assertTrue($eSubscriptionDistribution['formulaShared'], 'deux souscriptions du même contrat le même jour ne nomment pas la formule quittée');

	}

	public function testAbsenceStaysWithItsPostponement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Dorian');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionOrigin = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), [
			'postponedTo' => (string)$eDistributionHost['id']
		]);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertEquals($eDistributionOrigin['id'], $eDistributionHome['id'], 'une date où tout est absent quitte la tête');

		$eSubscriptionDistribution = $eDistributionHome['cSubscriptionDistribution']->first();

		$this->assertEquals(SubscriptionDistribution::ABSENT, $eSubscriptionDistribution['status'], 'l\'absence n\'est plus une absence');
		$this->assertEquals($eDistributionHost['id'], $eSubscriptionDistribution['postponedTo']['id'], 'l\'absence ne dit pas sa date de report');

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionHost));

		$this->assertEquals(2.0, (float)$eDistributionHome['cSubscriptionDistribution']->first()['quantity'], 'le panier reporté ne s\'ajoute pas à la date qui l\'accueille');

	}

	/**
	 * Point 19. Les semaines suivantes du tableau de bord lisent les trois dates après celle du deck, par
	 * souscription du foyer : une absence y reste avec son report, une commande par date n'apparait
	 * qu'à la date où elle est posée, une date annulée par l'AMAP se dit annulée.
	 */
	public function testTheFollowingWeeksReadTheThreeNextDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(5);

		$eContractOrder = $this->secondContract($eContract, $cDistribution);
		$eProductOrder = ContractProductLib::getByContract($eContractOrder)->first()['product'];

		$eCustomer = $this->customer($eStructureAmap, 'Fanny');

		$eDistributionAbsent = $this->nth($cDistribution, 1);
		$eDistributionOrdered = $this->nth($cDistribution, 2);
		$eDistributionCanceled = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOrder = $this->engage($eStructureAmap, $eContractOrder, $eCustomer, $eProductOrder, $ePoint, $cDistribution, [$eDistributionOrdered['id']]);

		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionAbsent), [
			'postponedTo' => (string)$eDistributionHost['id']
		]);

		$this->connect(self::USER);

		$cDistributionCanceled = new \Collection([$eDistributionCanceled]);

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionCanceled);

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		$eDistributionHome = SubscriptionDistributionLib::getHome($cSubscription, NULL, $eCustomer, following: 3);

		$this->assertEquals($this->nth($cDistribution, 0)['id'], $eDistributionHome['id'], 'le deck n\'est pas la première date');

		$cDistributionFollowing = $eDistributionHome['cDistributionFollowing'];

		$this->assertEquals([$eDistributionAbsent['id'], $eDistributionOrdered['id'], $eDistributionCanceled['id']], array_keys($cDistributionFollowing->getArrayCopy()), 'les semaines suivantes ne sont pas les trois dates après le deck, dans leur ordre');

		$eSubscriptionDistributionAbsent = $cDistributionFollowing[$eDistributionAbsent['id']]['cSubscriptionDistribution'][$eSubscription['id']];

		$this->assertEquals(SubscriptionDistribution::ABSENT, $eSubscriptionDistributionAbsent['status'], 'l\'absence quitte les semaines suivantes');
		$this->assertEquals($eDistributionHost['id'], $eSubscriptionDistributionAbsent['postponedTo']['id'], 'l\'absence des semaines suivantes ne dit pas son report');

		$this->assertEquals([$eSubscription['id']], array_keys($cDistributionFollowing[$eDistributionAbsent['id']]['cSubscriptionDistribution']->getArrayCopy()), 'la commande par date apporte un produit à une date où rien n\'est commandé');
		$this->assertTrue($cDistributionFollowing[$eDistributionOrdered['id']]['cSubscriptionDistribution']->offsetExists($eSubscriptionOrder['id']), 'la commande par date manque à la date où elle est posée');

		$this->assertEquals(Distribution::ACTIVE, $cDistributionFollowing[$eDistributionOrdered['id']]['status'], 'une date servie se dit annulée');
		$this->assertEquals(Distribution::CANCELED, $cDistributionFollowing[$eDistributionCanceled['id']]['status'], 'la date annulée par l\'AMAP ne se dit pas annulée');

		$this->assertTrue(SubscriptionDistributionLib::getHome($cSubscription, NULL, $eCustomer)['cDistributionFollowing']->empty(), 'l\'onglet Distributions lit des semaines suivantes qu\'il ne montre pas');

	}

	/**
	 * Point 19, suite. Un panier reporté sur une des trois dates suivantes s'y ajoute à la quantité du foyer, comme
	 * sur le deck.
	 */
	public function testAPostponedBasketArrivesOnAFollowingDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Gaspard');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionAbsent), [
			'postponedTo' => (string)$eDistributionHost['id']
		]);

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);
		$cDistributionFollowing = SubscriptionDistributionLib::getHome($cSubscription, NULL, $eCustomer, following: 3)['cDistributionFollowing'];

		$this->assertEquals(SubscriptionDistribution::ABSENT, $cDistributionFollowing[$eDistributionAbsent['id']]['cSubscriptionDistribution'][$eSubscription['id']]['status'], 'la date quittée ne dit pas l\'absence');
		$this->assertEquals(2.0, (float)$cDistributionFollowing[$eDistributionHost['id']]['cSubscriptionDistribution'][$eSubscription['id']]['quantity'], 'le panier reporté ne s\'ajoute pas à la date suivante qui l\'accueille');

	}

	/**
	 * Point 19, suite. Une commande par date porte sur une date suivante les produits commandés ce jour-là, ceux que
	 * la ligne des semaines suivantes nomme (`HomeUi::getFollowingContent()`).
	 */
	public function testTheFollowingWeeksReadTheProductsOrdered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionEmpty = $this->nth($cDistribution, 1);
		$eDistributionOrdered = $this->nth($cDistribution, 2);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionOrdered['id'].'_'.$eProductSecond['id'] => '3'
		]);

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);
		$eDistributionHome = SubscriptionDistributionLib::getHome($cSubscription, NULL, $eCustomer, following: 3);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionHome['id'], 'le deck n\'est pas la première date commandée');

		$cDistributionFollowing = $eDistributionHome['cDistributionFollowing'];

		$this->assertFalse($cDistributionFollowing->offsetExists($eDistributionEmpty['id']), 'une date sans commande compte parmi les semaines suivantes');

		$cSubscriptionDistributionProduct = $cDistributionFollowing[$eDistributionOrdered['id']]['cSubscriptionDistribution'][$eSubscription['id']]['cSubscriptionDistributionProduct'];

		$this->assertEquals([[$eProductSecond['id'], 3.0]], $cSubscriptionDistributionProduct->makeArray(fn(SubscriptionDistributionProduct $eSubscriptionDistributionProduct) => [$eSubscriptionDistributionProduct['product']['id'], (float)$eSubscriptionDistributionProduct['number']]), 'la date suivante ne porte pas les produits commandés ce jour-là');

	}

	public function testOrderByDateWithoutOrderBringsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eContractOrder = $this->secondContract($eContract, $cDistribution);
		$eProductOrder = ContractProductLib::getByContract($eContractOrder)->first()['product'];

		$eCustomer = $this->customer($eStructureAmap, 'Edmée');

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOrder = $this->engage($eStructureAmap, $eContractOrder, $eCustomer, $eProductOrder, $ePoint, $cDistribution, [$eDistributionSecond['id']]);

		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionHome['id'], 'la tête n\'est pas la première date');
		$this->assertEquals([$eSubscription['id']], array_keys($eDistributionHome['cSubscriptionDistribution']->getArrayCopy()), 'la commande par date apporte un produit à une date où rien n\'est commandé');

		// Le rang ne pose la vignette que sur `vignette` non nulle : une colonne absente se lirait comme une image absente, sans échec.
		$this->assertTrue($eDistributionHome['cSubscriptionDistribution'][$eSubscription['id']]['subscription']['product']->offsetExists('vignette'), 'le panier de l\'accueil ne dit pas si son produit a une image');

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionSecond));

		$this->assertTrue($eDistributionHome['cSubscriptionDistribution']->offsetExists($eSubscriptionOrder['id']), 'la commande par date manque à la date où elle est posée');
		$this->assertTrue($eDistributionHome['cSubscriptionOrder']->empty(), 'une commande déjà posée ce jour-là se dit encore à passer');

		// Les commandes de la première date ferment la veille à midi (`redate()`) : la commande encore
		// possible s'y lit à part, sans devenir une ligne de produit.
		$this->redate($eDistributionFirst, $this->getDeliveryDate($eDistributionFirst));

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertEquals([$eSubscription['id']], array_keys($eDistributionHome['cSubscriptionDistribution']->getArrayCopy()), 'la commande encore possible devient une ligne de produit');
		$this->assertEquals([$eSubscriptionOrder['id']], $eDistributionHome['cSubscriptionOrder']->getIds(), 'la commande encore possible manque à la date où le foyer retire un panier');

	}

	/**
	 * Point 17. Trois dates, trois lignes : une absence reportée, une absence sans report, et la date qui
	 * accueille, seule servie.
	 */
	public function testALineNotServedLosesTheContentOfTheDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(5);

		$eCustomer = $this->customer($eStructureAmap, 'Léonie');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 0);
		$eDistributionAbsentPostponed = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 3);

		$eContractProduct = ContractProductLib::getByContract($eContract)->first();

		foreach([$eDistributionAbsent, $eDistributionAbsentPostponed, $eDistributionHost] as $eDistribution) {

			// Sans `build()` : il ne vérifierait que la longueur du contenu, écrit ici en dur, et le
			// panneau du producteur qui le poste a son propre test.
			DistributionContentLib::create(new DistributionContent([
				'distribution' => $eDistribution,
				'contractProduct' => $eContractProduct,
				'content' => 'contenu du '.$eDistribution['id']
			]));

		}

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionAbsentPostponed), ['postponedTo' => (string)$eDistributionHost['id']]);

		// Une absence sans report n'existe que sur un contrat qui déduit le panier.
		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionAbsent), ['postponedTo' => '']);

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$line = fn(Distribution $eDistribution) => $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistribution))['cSubscriptionDistribution']->first();

		$eSubscriptionDistribution = $line($eDistributionAbsent);

		$this->assertEquals([SubscriptionDistribution::ABSENT, TRUE], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']->empty()], 'la première ligne n\'est pas une absence sans report');
		$this->assertTrue($eSubscriptionDistribution['eDistributionContent']->empty(), 'une absence porte le contenu du jour');

		$eSubscriptionDistribution = $line($eDistributionAbsentPostponed);

		$this->assertEquals([SubscriptionDistribution::ABSENT, $eDistributionHost['id']], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']['id']], 'la deuxième ligne n\'est pas une absence reportée');
		$this->assertTrue($eSubscriptionDistribution['eDistributionContent']->empty(), 'une absence reportée porte le contenu du jour');

		$eSubscriptionDistribution = $line($eDistributionHost);

		$this->assertEquals(2.0, (float)$eSubscriptionDistribution['quantity'], 'la date d\'accueil ne sert pas les deux paniers');
		$this->assertEquals('contenu du '.$eDistributionHost['id'], $eSubscriptionDistribution['eDistributionContent']['content'], 'la ligne servie ne porte pas le contenu de sa date');

	}

	/**
	 * Point 18. Une commande par date posée sur la troisième date seulement : les deux premières ne
	 * portent aucune ligne, et leurs commandes ferment la veille à midi (`redate()`).
	 */
	public function testAnOpenOrderOpensItsDateOnlyWhenAsked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$dateFirst = $this->getDeliveryDate($eDistributionFirst);
		$dateSecond = $this->getDeliveryDate($eDistributionSecond);

		$this->redate($eDistributionFirst, $dateFirst);
		$this->redate($eDistributionSecond, $dateSecond);

		$until = new \DateTimeImmutable($dateFirst)->modify('-1 day')->format('Y-m-d').' 12:00:00';

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
		]);

		// L'accueil sans date reste celui des lignes (G9-21) : la troisième date, où rien ne reste à commander.
		$eDistributionHome = $this->home($eStructureAmap, $eCustomer);

		$this->assertEquals($eDistributionThird['id'], $eDistributionHome['id'], 'l\'accueil s\'ouvre sur une date où le foyer n\'a aucune ligne');
		$this->assertTrue($eDistributionHome['eDistributionPrevious']->empty(), 'une date de seule commande devient la voisine d\'une date à ligne');
		$this->assertTrue($eDistributionHome['cSubscriptionOrder']->empty(), 'une commande posée se dit encore à passer');
		$this->assertTrue(str_contains($this->render($eDistributionHome), '×&nbsp;1'), 'la quantité du produit commandé se coupe de son signe');

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $dateFirst);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionHome['id'], 'la date demandée où une commande est ouverte n\'est pas rendue');
		$this->assertTrue($eDistributionHome['cSubscriptionDistribution']->empty(), 'la date de seule commande porte une ligne');
		$this->assertEquals([$eSubscription['id']], $eDistributionHome['cSubscriptionOrder']->getIds(), 'la commande ouverte manque à sa date');
		$this->assertEquals($until, $eDistributionHome['cSubscriptionOrder']->first()['orderUntil'], 'la commande ouverte ne dit pas jusqu\'à quand');
		$this->assertEquals([$ePoint['id']], $eDistributionHome['cPointHome']->getIds(), 'la date de seule commande n\'a pas son point de retrait');
		$this->assertEquals($eDistributionThird['id'], $eDistributionHome['eDistributionNext']['id'], 'la date de seule commande ne mène pas à la date à ligne suivante');

		// Un autre adhérent du même collectif, qui n'a que le panier de la troisième date d'un autre
		// contrat : la date où le premier peut commander n'est pas la sienne.
		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$eProductOther = ContractProductLib::getByContract($eContractOther)->first()['product'];

		$eCustomerOther = $this->customer($eStructureAmap, 'Mahaut');

		$this->engage($eStructureAmap, $eContractOther, $eCustomerOther, $eProductOther, $ePoint, $cDistribution, [$eDistributionThird['id']]);

		$this->assertEquals($eDistributionThird['id'], $this->home($eStructureAmap, $eCustomerOther, $dateFirst)['id'], 'la commande ouverte d\'un adhérent ouvre la date à un autre');

		// Le producteur ne livre plus la deuxième date : rien ne s'y commande.
		$this->assertEquals($eDistributionSecond['id'], $this->home($eStructureAmap, $eCustomer, $dateSecond)['id'], 'la deuxième date, ouverte, n\'est pas rendue : la suite ne prouve rien');

		DistributionHolderLib::cancelDelivery($this->cancelPanel($eContract, $eDistributionSecond), ['message' => '']);

		$this->assertEquals($eDistributionThird['id'], $this->home($eStructureAmap, $eCustomer, $dateSecond)['id'], 'une date que le producteur ne livre pas s\'ouvre à la commande');

		// Une minute après la fermeture des commandes de la première date, elle retombe sur l'accueil.
		$this->setClock(new \DateTimeImmutable($until)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->assertEquals($eDistributionThird['id'], $this->home($eStructureAmap, $eCustomer, $dateFirst)['id'], 'une commande close ouvre encore sa date');

	}

	/**
	 * Point 18, suite. Une autre AMAP distribue un jour où celle de l'adhérent ne distribue pas : sa
	 * date ne se rend jamais, la date demandée se cherchant parmi celles des contrats du foyer.
	 */
	public function testTheDateOfAnotherAmapIsNeverGiven(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionThird = $this->nth($cDistribution, 2);

		$this->redate($eDistributionFirst, $this->getDeliveryDate($eDistributionFirst));

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->connect(self::USER);

		$eStructureOther = $this->getStructure($this->amapBlank);

		$this->configure($eStructureOther);

		// Une saison plus longue : sa dernière date tombe après celles de l'AMAP de l'adhérent.
		$cDistributionOther = $this->season($eStructureOther, 5);

		$eDistributionOther = $this->nth($cDistributionOther, 4);
		$dateOther = $this->getDeliveryDate($eDistributionOther);

		$this->redate($eDistributionOther, $dateOther);

		$dates = $cDistribution->makeArray(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution));

		if($this->assertDecorPresent(in_array($dateOther, $dates, TRUE) === FALSE, 'l\'autre AMAP distribue un jour où celle de l\'adhérent ne distribue pas') === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $dateOther);

		$this->assertEquals($eDistributionThird['id'], $eDistributionHome['id'], 'la date d\'une autre AMAP est rendue');
		$this->assertEquals($eStructureAmap['id'], Distribution::model()->select('amap')->whereId($eDistributionHome)->get()['amap']['id'], 'la distribution rendue est celle d\'une autre AMAP');

	}

	/**
	 * Point 18, suite. Une commande par date partagée en alternance : seul le titulaire écrit la
	 * grille, la commande ne se propose donc qu'à lui, y compris un jour où le second adhérent retire.
	 */
	public function testAnOpenOrderIsOfferedToTheHolderOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userEmployee));

		// La seule commande est posée sur la première date : le partage part d'elle, et le second
		// adhérent retire la deuxième.
		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$dateSecond = $this->getDeliveryDate($eDistributionSecond);

		$this->redate($eDistributionSecond, $dateSecond);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]),
			'le producteur ne désigne pas le second adhérent'
		);

		$eSubscriptionShared = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionLib::fillPickupDates(new \Collection([$eSubscriptionShared]));

		if($this->assertDecorPresent($eSubscriptionShared->getPickupCustomers($dateSecond)->getIds() === [$eCustomerSecond['id']], 'le second adhérent retire seul la deuxième date') === FALSE) {
			return;
		}

		$home = fn(\selling\Customer $eCustomerHome) => SubscriptionDistributionLib::getHome(
			SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomerHome),
			$dateSecond,
			$eCustomerHome
		);

		$this->assertTrue($home($eCustomerSecond)->is($eDistributionSecond) === FALSE, 'la commande se propose au second adhérent, qui ne peut pas écrire la grille');

		$eDistributionHome = $home($eCustomer);

		$this->assertEquals($eDistributionSecond['id'], $eDistributionHome['id'], 'la commande ne se propose pas au titulaire un jour où le second adhérent retire');
		$this->assertEquals([$eSubscription['id']], $eDistributionHome['cSubscriptionOrder']->getIds(), 'la commande du titulaire manque à la date que le second adhérent retire');

	}

	/**
	 * Point 18, suite. La vente de l'adhérent chez le producteur est livrée pour la première date,
	 * née de son panier de saison : ce qu'il y commanderait ne serait jamais servi, alors que les
	 * commandes de la date sont encore ouvertes.
	 */
	public function testADateWhoseSaleRefusesLinesOffersNoOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 2)];

		$dateFirst = $this->getDeliveryDate($eDistributionFirst);

		$this->redate($eDistributionFirst, $dateFirst);

		$eSubscriptionOrder = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
		]);

		// Le panier de saison du même producteur, retiré à la première date seulement.
		$eContractSeason = $this->secondContract($eContract, $cDistribution);
		$eProductSeason = ContractProductLib::getByContract($eContractSeason)->first()['product'];

		$this->engage($eStructureAmap, $eContractSeason, $eCustomer, $eProductSeason, $ePoint, $cDistribution, [$eDistributionFirst['id']]);

		$this->assertEquals([$eSubscriptionOrder['id']], $this->home($eStructureAmap, $eCustomer, $dateFirst)['cSubscriptionOrder']->getIds(), 'la commande encore possible manque avant la vente : le cas ne prouverait rien');

		$cSale = SaleLib::createByDistribution($this->producer($eContractSeason), $eDistributionFirst);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente du panier de saison') === FALSE) {
			return;
		}

		$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);

		$eDistributionHome = $this->home($eStructureAmap, $eCustomer, $dateFirst);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionHome['id'], 'la date du panier de saison n\'est plus rendue');
		$this->assertTrue($eDistributionHome['cSubscriptionOrder']->empty(), 'une date dont la vente n\'accueille plus de ligne propose encore de commander');

	}

	public function testDeckRouteSendsOnlyTheDeck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eUser = $this->createUser('zztest.j1.adherent@example.org', 'Adhérent J1');
		$eCustomer = $this->customer($eStructureAmap, 'Fanny');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eCustomer['user'] = $eUser;
		\selling\CustomerLib::update($eCustomer, ['user']);

		$this->connect($eUser['id']);
		$this->forgetSeed();

		$eDistributionSecond = $this->nth($cDistribution, 1);

		$action = $this->runRoute('/amap/{id@int}/distribution', ['id' => $eStructureAmap['id'], 'date' => $this->getDeliveryDate($eDistributionSecond)]);

		$this->assertTrue($action instanceof \ViewAction, 'la route du deck ne rend pas de vue');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($eDistributionSecond['id'], $data->eDistributionHome['id'], 'la route du deck n\'affiche pas la date demandée');
		$this->assertFalse(isset($data->cProducer), 'la route du deck prépare toute la page');

		// Le tableau de bord sous une date, l'adresse des e-mails d'avant l'onglet, mène à l'onglet sur cette date.
		$action = $this->runRoute('/amap/{id@int}', ['id' => $eStructureAmap['id'], 'date' => $this->getDeliveryDate($eDistributionSecond)]);

		$this->assertEquals(
			[\RedirectAction::class, HomeUi::urlDistribution($eStructureAmap, $this->getDeliveryDate($eDistributionSecond))],
			[get_class($action), $action instanceof \RedirectAction ? new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action) : NULL],
			'le tableau de bord sous une date ne mène pas à l\'onglet Distributions sur cette date'
		);

	}

	public function testTheContractsTabFilesFinishedContractsAsOver(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eUser = $this->createUser('zztest.mineurs.carte@example.org', 'Carte des contrats');
		$eCustomer = $this->customer($eStructureAmap, 'Lison', $eUser);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($eUser['id']);
		$this->forgetSeed();

		$page = function(string $route, ?string $date = NULL) use ($eStructureAmap): \stdClass {

			$action = $this->runRoute($route, ['id' => $eStructureAmap['id']] + (($date === NULL) ? [] : ['date' => $date]));

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		};

		$this->assertEquals([$eSubscription['id']], $page('/amap/{id@int}/contrats')->cSubscriptionRunning->getIds(), 'témoin : l\'onglet ne range pas parmi ceux qui courent le contrat qui court');

		$endAt = Subscription::model()->select(['endAt'])->whereId($eSubscription)->get()['endAt'];
		$dateLast = $this->getDeliveryDate($this->nth($cDistribution, 2));

		// Le lendemain de la fin de la souscription : elle reste signée, seule sa date la dit finie.
		$this->setClock(date('Y-m-d', strtotime($endAt.' +1 day')).' 10:00:00');

		$data = $page('/amap/{id@int}/contrats');

		$this->assertTrue($data->cSubscriptionRunning->empty(), 'l\'onglet Contrats range parmi ceux qui courent un contrat dont la date de fin est passée');
		$this->assertEquals([$eSubscription['id']], $data->cSubscriptionOver->getIds(), 'l\'onglet Contrats ne range pas le contrat fini parmi les terminés');
		$this->assertEquals($this->nth($cDistribution, 2)['id'], $page('/amap/{id@int}/distribution', $dateLast)->eDistributionHome['id'], 'l\'onglet Distributions ne parcourt plus les dates du contrat fini');

	}

	public function testTheWalletDeckIsTheHolders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]);

		$eUser = $this->createUser('zztest.cagnotte.titulaire@example.org', 'Cagnotte titulaire');
		$eCustomer = $this->customer($eStructureAmap, 'Noémie', $eUser);
		$eCustomerHolder = $this->customer($eStructureAmap, 'Octave');

		$eSubscriptionShared = $this->engage($eStructureAmap, $eContract, $eCustomerHolder, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscriptionShared['id'], 'customerSecond' => $eCustomer['id']]), 'témoin : l\'adhérent n\'entre pas comme second adhérent');

		$wallets = function() use ($eStructureAmap): \Collection {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->runRoute('/amap/{id@int}', ['id' => $eStructureAmap['id']]))->cCustomerWallet;
		};

		$this->connect($eUser['id']);
		$this->forgetSeed();

		$this->assertEquals(0, $wallets()->count(), 'le second adhérent voit la cagnotte du titulaire sur son accueil');

		// Titulaire sur un second contrat du même producteur : un contrat n'a qu'une place par adhérent.
		$eContractOther = $this->secondContract($eContract, $cDistribution);
		$this->tune($eContractOther, ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]);

		$this->connect($this->userProducer);
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, ContractProductLib::getByContract($eContractOther)->first()['product'], $ePoint, $cDistribution);

		$this->connect($eUser['id']);
		$this->forgetSeed();

		$cCustomerWallet = $wallets();

		$this->assertEquals(1, $cCustomerWallet->count(), 'le titulaire ne voit pas sa cagnotte sur son accueil');
		$this->assertTrue($cCustomerWallet->first()['user']->is($eUser), 'l\'accueil montre une autre cagnotte que celle du titulaire');

	}

	public function testNeighboursAreNamedAboveTheDeck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eCustomer = $this->customer($eStructureAmap, 'Gaspard');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$dates = array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), [0, 1, 2]);

		$html = $this->render($this->home($eStructureAmap, $eCustomer, $dates[1]));

		foreach([$dates[0], $dates[2]] as $date) {
			$this->assertTrue(str_contains($html, 'href="'.HomeUi::urlDistribution($eStructureAmap, $date).'"'), 'la voisine du '.$date.' n\'a pas son adresse');
		}

	}

	public function testPostponedBasketSaysWhereItComesFrom(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Hortense');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionOrigin = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), [
			'postponedTo' => (string)$eDistributionHost['id']
		]);

		$cSubscriptionDistributionHosted = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionHost))['cSubscriptionDistribution']->first()['cSubscriptionDistributionHosted'];

		$this->assertEquals(
			[[$eDistributionOrigin['id'], 1.0]],
			array_values($cSubscriptionDistributionHosted->makeArray(fn(SubscriptionDistribution $eSubscriptionDistribution) => [$eSubscriptionDistribution['distribution']['id'], (float)$eSubscriptionDistribution['quantity']])),
			'le panier reporté ne dit pas d\'où il vient'
		);

		$this->assertTrue($this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 1)))['cSubscriptionDistribution']->first()['cSubscriptionDistributionHosted']->empty(), 'une date sans report porte une origine');

	}

	/**
	 * Un panier qui part sur une date antérieure à la sienne est avancé, sur une date postérieure
	 * reporté. Le deck de la date d'accueil et la ligne qui l'accueille sur la fiche
	 * (`prepareHosting()`) disent le même sens, comme, à la date quittée, le deck, la fiche, les
	 * absences de l'adhérent, les absents du jour et le panneau qui annule l'absence.
	 */
	public function testPostponedBasketSaysWhetherItIsAdvanced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomerLater = $this->customer($eStructureAmap, 'Hortense');
		$eCustomerEarlier = $this->customer($eStructureAmap, 'Ignace');

		$eSubscriptionLater = $this->engage($eStructureAmap, $eContract, $eCustomerLater, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionEarlier = $this->engage($eStructureAmap, $eContract, $eCustomerEarlier, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		// Du premier au troisième jeudi pour l'un, du quatrième au deuxième pour l'autre.
		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscriptionLater, $this->nth($cDistribution, 0)), [
			'postponedTo' => (string)$this->nth($cDistribution, 2)['id']
		]);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscriptionEarlier, $this->nth($cDistribution, 3)), [
			'postponedTo' => (string)$this->nth($cDistribution, 1)['id']
		]);

		$eProducer = $this->producer($eContract);

		$senses = [];
		$sensesOrigin = [];

		foreach([
			'reporté' => [$eCustomerLater, $eSubscriptionLater, 0, 2],
			'avancé' => [$eCustomerEarlier, $eSubscriptionEarlier, 3, 1]
		] as $sense => [$eCustomer, $eSubscription, $origin, $host]) {

			$eDistributionOrigin = $this->nth($cDistribution, $origin);
			$eDistributionHost = $this->nth($cDistribution, $host);

			$cSubscriptionDistributionHosted = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionHost))['cSubscriptionDistribution']->first()['cSubscriptionDistributionHosted'];

			$eSubscriptionDistributionHost = $this->subscriptionLine($eSubscription, $eDistributionHost);
			SubscriptionDistributionLib::prepareHosting($eSubscriptionDistributionHost);

			$eSubscriptionDistributionOrigin = SubscriptionDistributionLib::getBySubscription($eSubscription)
				->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']->is($eDistributionOrigin))
				->first();

			$cSubscriptionRead = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'])]);

			// Sans la pose du sens, la propriété manque : chaque relevé, à la date d'accueil comme à la
			// date quittée, rend alors l'assertion nommée plus bas au lieu d'arrêter le fichier sur une
			// clé absente.
			$senses[$sense] = [
				$cSubscriptionDistributionHosted->first()['advanced'] ?? NULL,
				$eSubscriptionDistributionHost['eSubscriptionDistributionHosted']['advanced'] ?? NULL
			];

			$sensesOrigin[$sense] = [
				$this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionOrigin))['cSubscriptionDistribution']->first()['advanced'] ?? NULL,
				$eSubscriptionDistributionOrigin['advanced'] ?? NULL,
				SubscriptionDistributionLib::getAbsentBySubscriptions($cSubscriptionRead)->first()['advanced'] ?? NULL,
				SubscriptionDistributionLib::getAbsentByProducerAndDistribution($eProducer, $eDistributionOrigin, ['id'])->first()['advanced'] ?? NULL,
				new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscriptionDistribution:keep', ['id' => $eSubscriptionDistributionOrigin['id']], 'GET'))->e['advanced'] ?? NULL
			];

		}

		$this->assertEquals(
			['reporté' => [FALSE, FALSE], 'avancé' => [TRUE, TRUE]],
			$senses,
			'le sens du report ne suit pas l\'ordre des dates (deck, fiche)'
		);

		$this->assertEquals(
			['reporté' => [FALSE, FALSE, FALSE, FALSE, FALSE], 'avancé' => [TRUE, TRUE, TRUE, TRUE, TRUE]],
			$sensesOrigin,
			'la date quittée ne dit pas le sens du report (deck, fiche, absences de l\'adhérent, absents du jour, annulation de l\'absence)'
		);

	}

	/**
	 * Le producteur qui reporte sa livraison d'une date que l'AMAP tient reporte le panier, pas la
	 * distribution. La date quittée le dit sur le deck et dans l'e-mail de la distribution, qui lisent
	 * tous deux `HomeUi::getDistributionAbsence()`.
	 */
	public function testABasketPostponedByTheProducerLeavesTheDistributionActive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Philibert');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 3);

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/index:postponeDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistributionOrigin['id'],
			'postponedTo' => $eDistributionHost['id']
		], 'GET');

		DistributionHolderLib::postponeDelivery(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder, ['postponedTo' => $eDistributionHost['id']], 'producer');

		$eSubscriptionDistribution = $this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionOrigin))['cSubscriptionDistribution']->first();

		$this->assertEquals(
			[Distribution::ACTIVE, $eDistributionHost['id']],
			[$eSubscriptionDistribution['distribution']['status'] ?? NULL, $eSubscriptionDistribution['postponedTo']['id'] ?? NULL],
			'témoin : la date quittée n\'est pas une distribution active dont le panier part'
		);

		// Texte-contrat demandé par l'arbitre du chantier (08/12) : les autres paniers de la date restent
		// servis, « distribution reportée » dirait faux à l'adhérente, et l'e-mail de la distribution porte
		// le même libellé, hors de l'œil d'une recette d'écran.
		$this->assertTrue(str_starts_with(HomeUi::getDistributionAbsence($eSubscriptionDistribution), 'panier reporté'), 'le report du producteur se dit report de la distribution, que les autres paniers servent encore');

	}

	/**
	 * Ce que l'annulation d'une date déduit distingue le panier reporté sur elle de celui que la même
	 * souscription y retire : il se dit accueilli, et avancé quand il vient d'une date postérieure.
	 */
	public function testTheDeductionSaysWhereAHostedBasketComesFrom(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscriptionLater = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karim'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionEarlier = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lina'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		// Du premier au troisième jeudi pour l'un, du quatrième au deuxième pour l'autre.
		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscriptionLater, $this->nth($cDistribution, 0)), [
			'postponedTo' => (string)$this->nth($cDistribution, 2)['id']
		]);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscriptionEarlier, $this->nth($cDistribution, 3)), [
			'postponedTo' => (string)$this->nth($cDistribution, 1)['id']
		]);

		$senses = [];

		foreach([
			'reporté' => [$eSubscriptionLater, 0, 2],
			'avancé' => [$eSubscriptionEarlier, 3, 1]
		] as $sense => [$eSubscription, $origin, $host]) {

			$eDistributionOrigin = $this->nth($cDistribution, $origin);
			$eDistributionHost = DistributionLib::getById($this->nth($cDistribution, $host)['id']);

			// Sans `$cSubscriptionDistributionFollowing` : le panier accueilli s'y lit, qu'il ait ou non
			// une distribution suivante où partir.
			$cSubscriptionDistributionDeducted = SubscriptionDistributionLib::prepareDeductedByDistributions(new \Collection([$eDistributionHost['id'] => $eDistributionHost]))
				->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']->is($eSubscription));

			$senses[$sense] = [];

			foreach($cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
				$senses[$sense][$eSubscriptionDistribution['distribution']->is($eDistributionOrigin) ? 'accueilli' : 'retenu'] = [
					$eSubscriptionDistribution['hosted'] ?? NULL,
					$eSubscriptionDistribution['advanced'] ?? NULL
				];
			}

			ksort($senses[$sense]);

		}

		$this->assertEquals(
			[
				'reporté' => ['accueilli' => [TRUE, FALSE], 'retenu' => [FALSE, FALSE]],
				'avancé' => ['accueilli' => [TRUE, TRUE], 'retenu' => [FALSE, FALSE]]
			],
			$senses,
			'l\'annulation ne distingue pas le panier accueilli du panier retenu, ou ne dit pas son sens'
		);

	}

	/**
	 * L'annulation de plusieurs dates nomme, sur chaque panier déduit, la date qui le retire. Le panier
	 * avancé du quatrième jeudi au deuxième n'a plus de distribution suivante quand le bureau annule le
	 * deuxième et le troisième : il se déduit sur le deuxième, et sa date d'origine n'est pas de la
	 * sélection.
	 */
	public function testCancelingSeveralDatesNamesTheDateThatDeductsAHostedBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution);

		[$eDistributionHost, $eDistributionOther, $eDistributionOrigin] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2), $this->nth($cDistribution, 3)];

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), [
			'postponedTo' => (string)$eDistributionHost['id']
		]);

		$this->connect(self::USER);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/distribution:cancelCollection', ['ids' => [$eDistributionHost['id'], $eDistributionOther['id']]], 'GET'));

		$eSubscriptionDistributionHosted = $data->cSubscriptionDistributionDeducted->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']->is($eDistributionOrigin), limit: 1, default: new SubscriptionDistribution());

		if($this->assertDecorPresent($eSubscriptionDistributionHosted->notEmpty(), 'le panier avancé du quatrième jeudi se déduit avec le deuxième') === FALSE) {
			return;
		}

		try {
			new DistributionUi()->cancelCollection($data->c, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing, $data->cCustomerNotified, $data->cProducerNotified, $data->cCustomerUnreachable, $data->origin);
			$rendered = TRUE;
		} catch(\Throwable) {
			$rendered = FALSE;
		}

		$this->assertTrue($rendered, 'le panneau d\'annulation de plusieurs dates ne s\'ouvre pas sur un panier accueilli venu d\'une date hors de la sélection');

		// Sans la pose, la propriété manque : l'assertion nommée le dit au lieu d'arrêter le fichier.
		$this->assertTrue(($eSubscriptionDistributionHosted['eDistributionCanceled'] ?? new Distribution())->is($eDistributionHost), 'le panier accueilli ne nomme pas la date annulée qui le déduit');

	}

	public function testDutyBandSaysThePostHeldThatDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['duties'];

		// Sans `build()` : le test allume les permanences que le bureau choisit sur ses réglages, et
		// n'éprouve pas ces réglages.
		ConfigurationLib::update($eConfiguration, ['features']);

		$eDistributionHeld = $this->nth($cDistribution, 1);

		$eDuty = new Duty([
			'distribution' => $eDistributionHeld,
			'name' => 'zzTest Accueil et émargement',
			'places' => 2
		]);

		// Sans `build()`, pour la même raison : le poste est celui que le bureau compose sur son planning.
		DutyLib::create($eDuty);

		$eUser = $this->createUser('zztest.g906.permanence@example.org', 'Permanence G9-06');
		$eCustomer = $this->customer($eStructureAmap, 'Iris', $eUser);

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		$this->connect($eUser['id']);
		$this->forgetSeed();

		$deck = function(Distribution $eDistribution) use ($eStructureAmap): \stdClass {

			$action = $this->runRoute('/amap/{id@int}/distribution', ['id' => $eStructureAmap['id'], 'date' => $this->getDeliveryDate($eDistribution)]);

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		};

		$data = $deck($eDistributionHeld);

		$this->assertEquals(['zzTest Accueil et émargement'], array_values($data->cVolunteerHome->makeArray(fn(Volunteer $eVolunteer) => $eVolunteer['dutyName'])), 'la permanence du jour n\'arrive pas jusqu\'au deck');

		$data = $deck($this->nth($cDistribution, 0));

		$this->assertTrue($data->cVolunteerHome->empty(), 'une date sans permanence en porte une');

	}

	public function testAbsenceDoorOpensTheLinePanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eUser = $this->createUser('zztest.g906.absence@example.org', 'Absence G9-06');
		$eCustomer = $this->customer($eStructureAmap, 'Jeanne', $eUser);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->connect($eUser['id']);

		$html = $this->render($this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionSecond)));

		$this->assertTrue(str_contains($html, 'href="'.SubscriptionDistributionUi::urlAbsent($this->subscriptionLine($eSubscription, $eDistributionSecond)).'"'), 'la date à venir n\'ouvre pas le panneau d\'absence de sa ligne');

		// Le producteur retire à l'adhérent le droit de poser : la porte s'en va avec lui.
		$eProducer = $this->producer($eContract);
		$eProducer['absenceBy'] = new \Set();
		Producer::model()->select(['absenceBy'])->update($eProducer);

		$this->assertFalse($this->hasAbsentDoor($this->home($eStructureAmap, $eCustomer, $this->getDeliveryDate($eDistributionSecond))), 'la porte reste à qui ne peut pas poser');

	}

	/**
	 * Point 10, suite (G10-09) : la porte suit le compte des absences, comme les jetons de la fiche.
	 * Elle n'est pas là quand le contrat ne permet aucune absence, revient quand il en permet une,
	 * part quand cette absence est posée et revient quand elle est annulée.
	 */
	public function testAbsenceDoorFollowsTheAbsenceCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0, 'absencesMax' => 0]);

		$eUser = $this->createUser('zztest.g1009.absence@example.org', 'Absence G10-09');
		$eCustomer = $this->customer($eStructureAmap, 'Nadège', $eUser);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$dateSecond = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$door = fn() => $this->hasAbsentDoor($this->home($eStructureAmap, $eCustomer, $dateSecond));

		$this->connect($eUser['id']);

		$this->assertFalse($door(), 'la porte s\'ouvre sur un contrat qui ne permet aucune absence');

		$this->connect(self::USER);
		$this->tune($eContract, ['absencesMax' => 1]);
		$this->connect($eUser['id']);

		$this->assertTrue($door(), 'témoin : une absence permise n\'ouvre pas la porte');

		$eSubscriptionDistributionAbsent = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2));

		SubscriptionDistributionLib::absent($eSubscriptionDistributionAbsent, ['postponedTo' => '']);

		$this->assertFalse($door(), 'la porte s\'ouvre alors que la seule absence permise est posée');

		SubscriptionDistributionLib::keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2)));

		$this->assertTrue($door(), 'l\'absence annulée ne rend pas la porte');

	}

	public function testAmountDueTodayNamesThePayee(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eCustomer = $this->customer($eStructureAmap, 'Katell');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = DistributionLib::getById($this->nth($cDistribution, 0)['id']);
		$dateFirst = $this->getDeliveryDate($eDistributionFirst);

		$this->assertTrue($this->home($eStructureAmap, $eCustomer, $dateFirst)['cSubscriptionDistribution']->first()['eSaleDue']->empty(), 'une somme est due avant que la vente existe');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);
		$eSale = SaleLib::createByDistribution($eProducer, $eDistributionFirst)->first();

		$eSaleDue = $this->home($eStructureAmap, $eCustomer, $dateFirst)['cSubscriptionDistribution']->first()['eSaleDue'];

		$price = \selling\Sale::model()->select(['priceIncludingVat'])->whereId($eSale)->get()['priceIncludingVat'];

		$this->assertEquals([$eSale['id'], $price], [$eSaleDue['id'], $eSaleDue['priceIncludingVat']], 'la ligne ne dit pas la somme du jour');

		// Un contrat réglé autrement que par la vente du jour ne doit rien ce jour-là.
		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertTrue($this->home($eStructureAmap, $eCustomer, $dateFirst)['cSubscriptionDistribution']->first()['eSaleDue']->empty(), 'un contrat réglé par le porte-monnaie annonce une somme du jour');

	}

	/**
	 * La route jouée comme `Page::doRun()` la joue, sur le modèle de `CustomerTest::runRoute()` : les
	 * écrans de l'adhérent lisent `eUserOnline`, que seule la route HTTP pose avant la page.
	 */
	private function runRoute(string $name, array $input, string $request = 'amap/home'): ?\Throwable {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$path = \Package::getFileFromUri($request, 'page');

		\Page::includeFile($path);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$input, $input];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {

			foreach(new \ReflectionProperty(\Page::class, 'pages')->getValue()[$path] ?? [] as $page) {

				if($page['name'] === $name and in_array('GET', $page['request'] ?? [], TRUE)) {
					$page['create']($data);
					return NULL;
				}

			}

		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		$this->assertFail('route '.$name.' introuvable dans '.$path);

		return NULL;

	}

	/**
	 * Un compte de décor, construit à la main comme `ContractPrepareTest::createUser()` : l'inscription
	 * demande un mot de passe et sa confirmation, que ce compte n'a pas, et il ne se connecte que par
	 * `connect()`. La transaction de la méthode l'efface.
	 */
	private function createUser(string $email, string $lastName): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser);

		return $this->getUser($eUser['id']);

	}

	/**
	 * Ce que la page prépare, sans la page : les souscriptions en cours du foyer, puis la date.
	 */
	private function home(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, ?string $date = NULL): Distribution {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		return SubscriptionDistributionLib::getHome($cSubscription, $date);

	}

	/** Une ligne du jour offre « Je ne viendrai pas » (`HomeUi::getDistributionDoors()`). */
	private function hasAbsentDoor(Distribution $eDistribution): bool {
		return $eDistribution['cSubscriptionDistribution']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['absentDoor'])->notEmpty();
	}

	/** Les deux nœuds que la réponse d'une navigation remplace (`view/home.v.php`) : les voisines, puis le deck. */
	private function render(Distribution $eDistribution, \Collection $cVolunteer = new \Collection()): string {

		$eStructure = $this->getStructure($this->amap);

		return new HomeUi()->getDistributionNeighbours($eStructure, $eDistribution).new HomeUi()->getDistribution($eStructure, $eDistribution, $cVolunteer);

	}

	private function subscriptionLine(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/** La livraison telle que le panneau « Annuler ou reporter » du producteur la lit, par sa page. */
	private function cancelPanel(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		$action = $this->executePageAction('amap/index:cancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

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

}
?>
