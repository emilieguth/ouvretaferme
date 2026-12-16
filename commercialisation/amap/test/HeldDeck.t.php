<?php
namespace amap;

/**
 * Les dates que le producteur tient, sur l'écran de l'AMAP vu de sa ferme :
 *
 * 1. la prochaine est dans la fiche, les suivantes sans rangs, chacune s'ouvre dans la fiche ;
 * 2. le calendrier garde à son jour la date que le bureau a annulée, et marque celle où le
 *    producteur a annulé sa livraison, vu de sa ferme comme du bureau ;
 * 3. une suivante ouverte porte ses adhérents, ses absents et les reports qu'elle reçoit ;
 * 4. la prochaine nomme aussi ses absents ;
 * 5. la fiche ouverte est celle que l'écran rend pour la même date ;
 * 6. seule la date ouverte à la création des ventes porte le geste ;
 * 7. une date que le producteur ne tient pas ne s'ouvre pas ;
 * 8. une absence dit où part son panier, une date vide le dit, une date pas encore ouverte dit le jour
 *    où la tâche de nuit créera ses ventes ;
 * 9. dans l'onglet Distributions d'un contrat, rangs, compteurs et montants ne portent que sur ce
 *    contrat, quand le geste sert la date entière ;
 * 10. des dates tenues à neuf mois d'écart se rangent dans un seul calendrier, sans les mois où
 *     l'AMAP n'a aucune distribution.
 */
class HeldDeckTest extends SubscriptionFixtureTest {

	public function testTheNextDateIsUnfoldedAndTheFollowingOnesLoadOnDemand(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			[TRUE, FALSE, FALSE],
			$this->heldData($eProducer)->cDistributionHeld->makeArray(fn(Distribution $eDistribution) => $eDistribution->offsetExists('cProduct')),
			'une date suivante porte déjà ses rangs, ou la prochaine ne les porte pas'
		);

		$html = $this->heldScreen($eProducer);

		// L'adresse porte plusieurs paramètres, et l'attribut qui la tient l'écrit encodée
		$this->assertTrue(str_contains($html, encode(DistributionUi::urlHeldDeck($eProducer, $this->nth($cDistribution, 1)))), 'la deuxième date ne s\'ouvre pas');
		$this->assertTrue(str_contains($html, encode(DistributionUi::urlHeldDeck($eProducer, $this->nth($cDistribution, 2)))), 'la troisième date ne s\'ouvre pas');
		$this->assertTrue(str_contains($html, DistributionUi::getHeldDeckId($this->nth($cDistribution, 0))), 'la fiche ne tient pas la prochaine date');
		$this->assertFalse(str_contains($html, DistributionUi::getHeldDeckId($this->nth($cDistribution, 1))), 'une date suivante est rendue en fiche à l\'ouverture');

	}

	public function testTheCalendarKeepsTheDateCanceledByTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$cDistributionCanceled = DistributionLib::getByIds([$this->nth($cDistribution, 0)['id']]);

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$data = $this->heldData($eProducer);

		// Les dates tenues et les dates annulées sont deux listes indexées par rang : la première de
		// chacune porte la même clé, et une fusion qui garde les clés en perdrait une.
		$days = [];

		foreach($data->months as $month) {
			foreach($month['days'] as $eDistribution) {
				if($eDistribution->notEmpty()) {
					$days[] = $eDistribution['id'];
				}
			}
		}

		$this->assertEquals([$this->nth($cDistribution, 1)['id'], $this->nth($cDistribution, 2)['id']], $data->cDistributionHeld->getIds(), 'la date annulée est encore tenue');
		$this->assertEquals($cDistribution->getIds(), $days, 'le calendrier perd la date annulée par le bureau, ou une date tenue');

	}

	/**
	 * Une livraison que le producteur a annulée quitte ses dates tenues mais garde son jour au
	 * calendrier, marquée `skipped`, la distribution restant active ; une date que le bureau a annulée
	 * garde le sien sans la marque, son statut le disant déjà. La fiche du producteur vue du bureau lit
	 * le même calendrier.
	 */
	public function testTheCalendarKeepsTheDeliveryCanceledByTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		// Écrite sans `cancelDelivery()` (dispense des tests) : seul l'état de la livraison compte ici,
		// le geste et ses e-mails sont éprouvés par `DistributionHolderCancelTest`.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducer)
			->whereDistribution($this->nth($cDistribution, 0))
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$cDistributionCanceled = DistributionLib::getByIds([$this->nth($cDistribution, 2)['id']]);

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$this->assertEquals([$this->nth($cDistribution, 0)['id']], DistributionHolderLib::getSkippedUpcomingByProducer($eProducer)->getIds(), 'la livraison annulée par le producteur n\'est pas lue, ou la date annulée par le bureau l\'est avec elle');

		$data = $this->heldData($eProducer);

		$this->assertEquals([$this->nth($cDistribution, 1)['id']], $data->cDistributionHeld->getIds(), 'une date annulée est encore tenue');

		// La fiche du producteur au bureau ne s'ouvre qu'à un membre du bureau, et la scène finit
		// connectée sous le compte du producteur.
		$this->connect(self::USER);

		$dataBureau = $this->sheetData($eProducer);

		foreach(['producteur' => $data, 'bureau' => $dataBureau] as $side => $dataSide) {

			$days = [];

			foreach($dataSide->months as $month) {
				foreach($month['days'] as $eDistribution) {
					if($eDistribution->notEmpty()) {
						$days[$eDistribution['id']] = [$eDistribution['status'], $eDistribution['skipped']];
					}
				}
			}

			$this->assertEquals(
				[
					$this->nth($cDistribution, 0)['id'] => [Distribution::ACTIVE, TRUE],
					$this->nth($cDistribution, 1)['id'] => [Distribution::ACTIVE, FALSE],
					$this->nth($cDistribution, 2)['id'] => [Distribution::CANCELED, FALSE]
				],
				$days,
				'côté '.$side.', le calendrier perd la livraison annulée par le producteur, ou marque mal une date'
			);

		}

		// Au bureau, la ligne qui dit les dates qu'il ne livre pas a le producteur pour sujet : son nom,
		// saisi par lui, s'y écrit échappé.
		$eProducerHostile = clone $dataBureau->eProducer;
		$eProducerHostile['producer'] = clone $eProducerHostile['producer'];
		$eProducerHostile['producer']['name'] = 'Coteau <i>zz</i>';

		$h = new DistributionUi()->getHeldBlock($eProducerHostile, $dataBureau->cDistributionHeld, $dataBureau->months);

		$this->assertTrue(str_contains($h, encode('Coteau <i>zz</i>')), 'au bureau, la ligne des dates annulées ne nomme pas le producteur');
		$this->assertFalse(str_contains($h, 'Coteau <i>zz</i>'), 'au bureau, le nom du producteur s\'écrit sans échappement');

	}

	/**
	 * Un producteur qui tient des dates à neuf mois d'écart les voit dans un seul calendrier, à la suite
	 * (décidé le 2026-11-21, plus de saison) : les mois où l'AMAP n'a aucune distribution n'y paraissent
	 * pas.
	 */
	public function testOneCalendarSkipsTheMonthsWithoutDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-09-01 10:00:00');
		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$dates = $this->thursdaysBetween('2027-06-03', '2027-06-17');

		DistributionLib::createCollection($eStructureAmap, $this->prepare($eStructureAmap, $this->shop($eStructureAmap), '2027-06-03', '2027-06-17', $dates));

		$cDistributionNext = DistributionLib::getByPeriod($eStructureAmap, '2027-06-03', '2027-06-17');

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionNext, $cDistributionNext);

		$data = $this->heldData($eProducer);

		$ids = [];

		foreach($data->months as $month) {
			foreach($month['days'] as $eDistribution) {
				if($eDistribution->notEmpty()) {
					$ids[] = $eDistribution['id'];
				}
			}
		}

		$months = [];

		foreach([...$cDistribution, ...$cDistributionNext] as $eDistribution) {
			$months[substr($eDistribution['shopDate']['deliveryDate'], 0, 7)] = TRUE;
		}

		$this->assertEquals(
			[array_keys($months), [...$cDistribution->getIds(), ...$cDistributionNext->getIds()]],
			[array_column($data->months, 'month'), $ids],
			'le calendrier garde un mois sans distribution de l\'AMAP, ou ne range pas toutes ses dates à la suite'
		);

	}

	public function testAFollowingDateUnfoldsWithItsAdherentsItsAbsentsAndItsPostponements(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$eCustomerNoe = $this->customer($eStructureAmap, 'Noé');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa');
		$eCustomerZoe = $this->customer($eStructureAmap, 'Zoé');

		$this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionLea = $this->engage($eStructureAmap, $eContract, $eCustomerLea, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionZoe = $this->engage($eStructureAmap, $eContract, $eCustomerZoe, $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscriptionLea, $eDistributionSecond);
		$this->absent($eSubscriptionZoe, $eDistributionFirst, $eDistributionSecond);

		$eProductDeck = $this->unfoldData($eProducer, $eDistributionSecond)->eDistribution['cProduct'][$eProduct['id']];

		$this->assertEquals(
			[$eCustomerNoe->getName() => FALSE, $eCustomerZoe->getName() => TRUE],
			$this->postponed($eProductDeck['cCustomer']),
			'les adhérents qui viennent ne sont pas Noé et Zoé, ou seul le report de Zoé ne se dit pas reçu'
		);

		$this->assertEquals([$eCustomerLea->getName()], $this->names($eProductDeck['cCustomerAbsent']), 'l\'absente n\'est pas nommée');

	}

	public function testAnAbsenceSaysWhereItsBasketGoes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionThird = $this->nth($cDistribution, 2);

		$eCustomerLea = $this->customer($eStructureAmap, 'Léa');
		$eCustomerZoe = $this->customer($eStructureAmap, 'Zoé');

		$eSubscriptionLea = $this->engage($eStructureAmap, $eContract, $eCustomerLea, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionZoe = $this->engage($eStructureAmap, $eContract, $eCustomerZoe, $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscriptionLea, $eDistributionFirst);
		$this->absent($eSubscriptionZoe, $eDistributionFirst, $eDistributionThird);

		$cCustomerAbsent = $this->unfoldData($eProducer, $eDistributionFirst)->eDistribution['cProduct'][$eProduct['id']]['cCustomerAbsent'];

		$this->assertEquals(
			[$eCustomerLea->getName() => NULL, $eCustomerZoe->getName() => $eDistributionThird['id']],
			array_combine($this->names($cCustomerAbsent), $cCustomerAbsent->makeArray(fn(\selling\Customer $eCustomer) => $eCustomer['eDistributionPostponed']->empty() ? NULL : $eCustomer['eDistributionPostponed']['id'])),
			'l\'absence reportée ne dit pas où part le panier, ou l\'absence sans report en annonce un'
		);

	}

	public function testADateWithoutEngagementSaysSo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);
		$eDistributionThird = $this->nth($cDistribution, 2);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution, [$eDistributionFirst['id'], $eDistributionThird['id']]);

		$this->assertTrue($this->unfoldData($eProducer, $eDistributionSecond)->eDistribution['cProduct']->empty(), 'une date sans engagement porte des adhérents');
		$this->assertFalse($this->unfoldData($eProducer, $eDistributionFirst)->eDistribution['cProduct']->empty(), 'une date engagée se dit vide');

	}

	public function testAFollowingDateSaysWhenItsSalesWillBeCreated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		// Le contrat crée ses ventes cinq jours avant la date, et non le lendemain de la première, six
		// jours avant elle.
		$this->tune($eContract, ['saleDelay' => 5]);

		$deliveryDate = $this->getDeliveryDate($eDistributionSecond);
		$this->redate($eDistributionSecond, $deliveryDate);

		$dueAt = new \DateTimeImmutable($deliveryDate)->modify('-5 days')->format('Y-m-d');

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eDistributionFirstData = $this->unfoldData($eProducer, $eDistributionFirst)->eDistribution;
		$eDistributionSecondData = $this->unfoldData($eProducer, $eDistributionSecond)->eDistribution;

		$this->assertEquals([TRUE, 1], [$eDistributionFirstData['salesOpen'], $eDistributionFirstData['pendingCustomers']], 'témoin : la date ouverte ne compte pas ses ventes à créer');
		$this->assertEquals([FALSE, $dueAt], [$eDistributionSecondData['salesOpen'], $eDistributionSecondData['salesDueAt']], 'une date suivante n\'annonce pas le jour où la tâche de nuit créera ses ventes');

	}

	public function testTheNextDateNamesItsAbsents(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eCustomerLea = $this->customer($eStructureAmap, 'Léa');

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionLea = $this->engage($eStructureAmap, $eContract, $eCustomerLea, $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscriptionLea, $this->nth($cDistribution, 0));

		$eDistributionNext = $this->heldData($eProducer)->cDistributionHeld->first();

		$this->assertEquals([$eCustomerLea->getName()], $this->names($eDistributionNext['cProduct'][$eProduct['id']]['cCustomerAbsent']), 'la prochaine date ne nomme pas son absente');

	}

	/**
	 * L'empreinte côté serveur : la fiche que rend la réponse ciblée, demandée sur la prochaine date,
	 * est octet pour octet celle que l'écran rend pour elle. Les deux préparations ne peuvent donc pas
	 * diverger sans que ce test le voie.
	 */
	public function testTheUnfoldedDeckIsTheDeckOfTheScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eSubscriptionLea = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscriptionLea, $this->nth($cDistribution, 0));

		$h = $this->unfold($eProducer, $this->nth($cDistribution, 0));

		$this->assertTrue($this->unfoldData($eProducer, $this->nth($cDistribution, 0))->eDistribution['cProduct']->notEmpty(), 'témoin : la date ouverte n\'a pas de rangs');
		$this->assertTrue(str_contains($this->heldScreen($eProducer), $h), 'la fiche ouverte diffère de celle de l\'écran');

	}

	public function testOnlyTheDateOpenToSalesOffersTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$hFirst = $this->unfold($eProducer, $eDistributionFirst);
		$hSecond = $this->unfold($eProducer, $eDistributionSecond);

		$this->assertTrue(str_contains($hFirst, DistributionUi::urlCreateSales($eProducer, $eDistributionFirst)), 'témoin : la prochaine date ne propose pas de créer ses ventes');
		$this->assertEquals(1, $this->unfoldData($eProducer, $eDistributionSecond)->eDistribution['pendingCustomers'], 'témoin : la deuxième date n\'a personne à servir');
		$this->assertFalse(str_contains($hSecond, DistributionUi::urlCreateSales($eProducer, $eDistributionSecond)), 'une date suivante propose un panneau qui la refuse');

		// Sur la date ouverte, des ventes à créer attendent le producteur, et la fiche ne porte le geste
		// qu'une fois, dans la rangée Ventes et non plus aussi dans sa tête.
		$urlCreateFirst = 'href="'.DistributionUi::urlCreateSales($eProducer, $eDistributionFirst).'"';

		$this->assertTrue(new \ReflectionMethod(DistributionUi::class, 'isHeldDeckSalesDue')->invoke(NULL, $this->unfoldData($eProducer, $eDistributionFirst)->eDistribution), 'les ventes à créer de la date ouverte n\'attendent pas le geste du producteur');
		$this->assertEquals(1, substr_count($hFirst, $urlCreateFirst), 'la fiche des ventes à créer ne porte pas le geste exactement une fois');

		// Sur la suivante, Ouvretaferme créera les ventes : rien n'attend le producteur, et la fiche ne
		// mène qu'une fois au panneau des ventes, aucune vente n'existant pour porter « Voir les ventes ».
		$dataSecond = $this->unfoldData($eProducer, $eDistributionSecond);
		$urlSalesSecond = DistributionUi::urlHeldSales($eProducer, $eDistributionSecond);

		$this->assertFalse(new \ReflectionMethod(DistributionUi::class, 'isHeldDeckSalesDue')->invoke(NULL, $dataSecond->eDistribution), 'une date dont Ouvretaferme créera les ventes attend le geste du producteur');
		$this->assertTrue(new \ReflectionMethod(DistributionUi::class, 'isHeldDeckSalesLater')->invoke(NULL, $dataSecond->eDistribution), 'la date suivante ne se lit pas comme créée plus tard par Ouvretaferme');
		$this->assertEquals(1, substr_count($hSecond, 'href="'.$urlSalesSecond.'"'), 'la fiche d\'une date sans vente ne mène pas exactement une fois au panneau des ventes');

	}

	public function testADateNotHeldDoesNotUnfold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);

		$eDistributionLast = $this->nth($cDistribution, 2);

		$this->hold($eProducer, $cDistribution, $this->nth($cDistribution, 0), $this->nth($cDistribution, 1));

		$this->assertTrue($this->executePageAction('amap/index:heldDeck', $this->unfoldInput($eProducer, $eDistributionLast), 'GET') instanceof \NotExistsAction, 'une date que le producteur ne tient plus s\'ouvre');

	}

	/**
	 * Deux contrats du même producteur sur le même panier et les mêmes dates, comme la 7058 sur sa date
	 * du 152230 (93 € sur la date, 72 € sur le contrat 16447) : Noé tient les deux, Léa le second seul,
	 * et Zoé, absente sur la date, le second seul aussi.
	 * Le produit étant commun, un filtre par produit ne séparerait rien, la borne est la souscription.
	 */
	public function testInAContractTheSalesBranchCountsOnlyThatContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContract);
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomerNoe = $this->customer($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);

		$eCustomerZoe = $this->customer($eStructureAmap, 'Zoé');

		$this->absent($this->engage($eStructureAmap, $eContractOther, $eCustomerZoe, $eProduct, $ePoint, $cDistribution), $eDistribution);

		$eDistributionDate = $this->unfoldData($eProducer, $eDistribution)->eDistribution;
		$eDistributionContract = $this->unfoldData($eProducer, $eDistribution, $eContract)->eDistribution;

		$this->assertEquals([2, 10.5], [$eDistributionDate['pendingCustomers'], $eDistributionDate['pendingAmount']], 'témoin : la date ne laisse pas ses trois paniers à servir');
		$this->assertEquals([1, 3.5], [$eDistributionContract['pendingCustomers'], $eDistributionContract['pendingAmount']], 'le contrat compte ce qui reste à servir sur toute la date');
		$this->assertEquals([2, 2], [$eDistributionDate['pendingCustomersDate'], $eDistributionContract['pendingCustomersDate']], 'le geste ne se nomme pas sur les adhérents de la date qu\'il sert');
		$this->assertEquals([$eCustomerNoe->getName()], $this->names($eDistributionContract['cProduct'][$eProduct['id']]['cCustomer']), 'le rang du contrat porte l\'adhérent d\'un autre contrat sur le même panier');

		$this->assertEquals([], $this->names($eDistributionContract['cProduct'][$eProduct['id']]['cCustomerAbsent']), 'le contrat nomme l\'absente d\'un autre contrat sur le même panier');
		$this->assertEquals([$eCustomerZoe->getName()], $this->names($this->unfoldData($eProducer, $eDistribution, $eContractOther)->eDistribution['cProduct'][$eProduct['id']]['cCustomerAbsent']), 'témoin : le contrat de l\'absente ne la nomme pas');

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eDistributionDate = $this->unfoldData($eProducer, $eDistribution)->eDistribution;
		$eDistributionContract = $this->unfoldData($eProducer, $eDistribution, $eContract)->eDistribution;
		$eDistributionOther = $this->unfoldData($eProducer, $eDistribution, $eContractOther)->eDistribution;

		$this->assertEquals([2, 10.5], [$eDistributionDate['salesCount'], $eDistributionDate['salesAmount']], 'témoin : la date ne porte pas ses deux ventes');
		$this->assertEquals([1, 3.5], [$eDistributionContract['salesCount'], $eDistributionContract['salesAmount']], 'le contrat compte les ventes et le montant de toute la date');
		$this->assertEquals([2, 7.0], [$eDistributionOther['salesCount'], $eDistributionOther['salesAmount']], 'la vente de Noé ne compte pas dans chacun de ses contrats');
		$this->assertEquals(0, $eDistributionContract['pendingCustomers'], 'le geste de la fiche n\'a pas servi toute la date');

	}

	/**
	 * L'absence posée par écriture directe, comme `SaleTest::testAnAbsentDateIsNotServedAndItsPostponementIs()` :
	 * le geste exige une date d'accueil sur un contrat qui reporte, alors que ce décor a besoin d'une
	 * absence sans report comme d'une absence reportée. `build()` aurait vérifié que la date
	 * d'accueil appartient au contrat, ce que le décor garantit par construction.
	 */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost = new Distribution()): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost->empty() ? NULL : $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

	}

	private function unfoldInput(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): array {

		return [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'contract' => $eContract->empty() ? NULL : $eContract['id']
		];

	}

	/** Ce que la réponse ciblée prépare pour la fiche d'une date, sur l'écran de l'AMAP ou dans un contrat. */
	private function unfoldData(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): \stdClass {

		$action = $this->executePageAction('amap/index:heldDeck', $this->unfoldInput($eProducer, $eDistribution, $eContract), 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La fiche que rend la réponse ciblée, sur ce que sa lecture prépare. */
	private function unfold(Producer $eProducer, Distribution $eDistribution): string {

		$data = $this->unfoldData($eProducer, $eDistribution);

		return new DistributionUi()->getHeldDeck($data->eProducer, $data->eDistribution);

	}

	/** Ce que la page de l'AMAP prépare pour « Les distributions que vous livrez ». */
	private function heldData(Producer $eProducer): \stdClass {

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que la fiche du producteur vue du collectif prépare pour « Les distributions qu'il livre ». */
	private function sheetData(Producer $eProducer): \stdClass {

		$action = $this->executePageAction('ferme/'.$eProducer['amap']['id'].'/producteurs/'.$eProducer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** « Les distributions que vous livrez », sur ce que la page de l'AMAP prépare. */
	private function heldScreen(Producer $eProducer): string {

		$data = $this->heldData($eProducer);

		return new DistributionUi()->getHeld($data->eProducer, $data->eDistributionNext, $data->cDistributionCanceled, $data->months, $data->cDistributionDesignable, $data->cDistributionAdded);

	}

	/** Les noms des adhérents d'un produit de la fiche, dans leur ordre. */
	private function names(\Collection $cCustomer): array {
		return $cCustomer->makeArray(fn(\selling\Customer $eCustomer) => $eCustomer->getName());
	}

	/** Pour chaque adhérent qui vient, par son nom, s'il vient au titre d'un report reçu. */
	private function postponed(\Collection $cCustomer): array {
		return array_combine($this->names($cCustomer), $cCustomer->makeArray(fn(\selling\Customer $eCustomer) => $eCustomer['postponed']));
	}

}
?>
