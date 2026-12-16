<?php
namespace amap;

/**
 * L'onglet Distributions d'un contrat, sur le modèle de l'écran des distributions : le calendrier de
 * la saison, puis chez le producteur la prochaine date et les deux qui la suivent en onglets, chacune
 * avec sa fiche bornée au contrat.
 *
 * 1. l'onglet prépare la saison entière au calendrier, la fiche de la prochaine date et celles des
 *    deux qui la suivent, les dates suivantes, et chaque jour d'une date à venir que le producteur
 *    tient rouvre l'onglet sur elle ;
 * 2. la fiche ne garde que les produits du contrat, quand le producteur en livre un autre le même
 *    jour ;
 * 3. la fiche ne s'ouvre pas bornée au contrat d'un autre producteur ;
 * 4. les deux dates qui suivent la fiche portent leurs absents, et une date que le contrat a perdue,
 *    que le calendrier sans légende ne nomme pas, y garde sa place ; au-delà, le calendrier seul ;
 * 4 bis. la date que l'adresse porte (`?date=`) s'ouvre dans la fiche et seul son jour est marqué,
 *    les onglets partant d'elle sans changer la liste du téléphone ; une date que le contrat ne porte
 *    pas rend la prochaine ;
 * 4 ter. les fiches des onglets se lisent ensemble : trois fiches coûtent les requêtes d'une, et deux
 *    dates qui partagent un adhérent et un produit gardent chacune leurs quantités, et chacune le
 *    report de ses absents quand le produit n'a que des absents ;
 * 5. un brouillon n'a pas de fiche, et une date sans vente n'y ouvre rien ;
 * 6. le collectif lit la saison sans fiche et sans que les ventes soient lues, chaque jour menant à la
 *    feuille de sa distribution, et ses deux dates à venir sont les deux prochaines ;
 * 7. l'état des ventes suit la vie d'une date : à créer à partir du jour où la tâche de nuit les
 *    créera, ce jour étant l'ouverture des commandes moins le délai du contrat, puis à créer, puis
 *    créées, puis livrées une fois la date passée ; une date passée sans vente ne dit rien ;
 * 8. une date sans ouverture des commandes attend comme les autres le jour compté depuis sa livraison ;
 * 9. une commande par date garde la même forme, sa fiche portant les produits commandés ;
 * 10. l'état des ventes se décide sur le contrat seul, comme la fiche qu'ouvre un clic sur la date.
 *
 * Décor : `SubscriptionFixtureTest`. L'horloge est figée au 1er juin 2026 : la saison part trente
 * jours après (`DistributionFixtureTest::period()`), donc une saison de dix jeudis en compte cinq
 * en juillet, quatre en août et un en septembre, et une saison de quatre jeudis tombe en juillet.
 *
 * Lancement : dev/test package=amap file=ContractDistributions
 */
class ContractDistributionsTest extends SubscriptionFixtureTest {

	const CLOCK_SEASON = '2026-06-01 10:00:00';

	public function testTheScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(10);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$this->setClock('2026-08-10 10:00:00');

		$eContractRead = $this->readProducerSide($eContract);

		$this->assertEquals(
			['2026-07-02', '2026-07-09', '2026-07-16', '2026-07-23', '2026-07-30', '2026-08-06', '2026-08-13', '2026-08-20', '2026-08-27', '2026-09-03'],
			$this->days($eContractRead['cDistributionSeason']),
			'la saison n\'a pas ses dix dates, dans l\'ordre des jours'
		);

		$this->assertEquals(['2026-07', '2026-08', '2026-09'], array_column($eContractRead['calendar'], 'month'), 'le calendrier n\'a pas les trois mois de la saison');

		$this->assertEquals('2026-08-13', $eContractRead['eDistributionHeld']['shopDate']['deliveryDate'], 'la fiche n\'est pas celle du 13 août');
		$this->assertEquals([$eProduct['id']], $eContractRead['eDistributionHeld']['cProduct']->getIds(), 'la fiche ne porte pas le produit du contrat');

		$this->assertEquals(['2026-08-20', '2026-08-27', '2026-09-03'], $this->days($eContractRead['cDistributionFollowing']), 'les dates suivantes ne sont pas celles d\'après la fiche');
		$this->assertEquals(['2026-08-20', '2026-08-27'], $this->days($eContractRead['cDistributionComing']), 'les deux dates à venir ne sont pas les deux qui suivent la fiche');
		$this->assertEquals(['2026-08-13', '2026-08-20', '2026-08-27'], $this->days($eContractRead['cDistributionDeck']), 'les onglets n\'ont pas chacun leur fiche');
		$this->assertEquals([[$eProduct['id']], [$eProduct['id']]], [$eContractRead['cDistributionDeck']->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] === '2026-08-20', limit: 1)['cProduct']->getIds(), $eContractRead['cDistributionDeck']->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] === '2026-08-27', limit: 1)['cProduct']->getIds()], 'la fiche d\'un onglet ne porte pas le produit du contrat');

		$opened = [];

		foreach($eContractRead['cDistributionSeason'] as $eDistribution) {
			$opened[$eDistribution['shopDate']['deliveryDate']] = $eDistribution['heldDeck'];
		}

		$this->assertEquals(
			['2026-07-02' => FALSE, '2026-07-09' => FALSE, '2026-07-16' => FALSE, '2026-07-23' => FALSE, '2026-07-30' => FALSE, '2026-08-06' => FALSE, '2026-08-13' => TRUE, '2026-08-20' => TRUE, '2026-08-27' => TRUE, '2026-09-03' => TRUE],
			$opened,
			'seules les dates à venir ne s\'ouvrent pas dans la fiche'
		);

		// Le lien d'un jour rouvre l'onglet sur sa date, dont la fiche est bornée au contrat.
		$html = $this->renderProducerSide($eContract);
		$eDistributionLast = $this->nth($cDistribution, 9);

		$this->assertTrue(str_contains($html, 'href="'.ContractUi::urlDistributionDate($this->producer($eContract), $eContractRead, $eDistributionLast).'"'), 'un jour ne rouvre pas l\'onglet sur sa date');
		$this->assertFalse(str_contains($html, 'amap/index:heldDeck'), 'un jour ouvre encore la fiche seule');

		$eDistributionDeck = $this->readProducerSide($eContract, ['date' => $eDistributionLast['id']])['eDistributionHeld'];

		$this->assertEquals([$eDistributionLast['id'], [$eProduct['id']]], [$eDistributionDeck['id'], $eDistributionDeck['cProduct']->getIds()], 'l\'onglet rouvert n\'ouvre pas la date demandée, bornée au contrat');

	}

	public function testTheRecordKeepsTheProductsOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		// Un second contrat du même producteur, sur les mêmes dates, avec son propre produit.
		$this->connect(self::USER);

		$eContractOther = $this->contract(
			$this->producer($eContract),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 3))
		);

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap));
		$eProductOther = $this->product();

		$this->offer($eCatalog, $eProductOther);
		$this->line($eContractOther, $eProductOther, $eCatalog);
		$this->open($eContractOther);

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Bruno'), $eProductOther, $ePoint, $cDistribution);

		$this->assertEquals([$eProduct['id']], $this->readProducerSide($eContract)['eDistributionHeld']['cProduct']->getIds(), 'la fiche du premier contrat porte le produit du second');
		$this->assertEquals([$eProductOther['id']], $this->readProducerSide($eContractOther)['eDistributionHeld']['cProduct']->getIds(), 'la fiche du second contrat porte le produit du premier');

	}

	public function testTheRecordRefusesTheContractOfAnotherProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		// Le contrat d'une autre structure productrice de la même AMAP, sur les mêmes dates : la paire
		// ferme × AMAP de l'adresse ne le porte pas.
		$this->connect(self::USER);

		$eContractOther = $this->contract(
			$this->link($this->structureSecond),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 3))
		);

		$this->connect($this->userProducer);

		$input = [
			'id' => $this->structureFirst,
			'producer' => $eContract['producer']['id'],
			'distribution' => $this->nth($cDistribution, 0)['id']
		];

		$this->assertTrue($this->executePageAction('amap/index:heldDeck', $input + ['contract' => $eContractOther['id']], 'GET') instanceof \NotExistsAction, 'la fiche s\'ouvre bornée au contrat d\'un autre producteur');
		$this->assertTrue($this->executePageAction('amap/index:heldDeck', $input + ['contract' => $eContract['id']], 'GET') instanceof \ViewAction, 'la fiche ne s\'ouvre plus bornée au contrat du producteur');
		$this->assertTrue($this->executePageAction('amap/index:heldSales', $input + ['contract' => $eContractOther['id']], 'GET') instanceof \NotExistsAction, 'les ventes s\'ouvrent bornées au contrat d\'un autre producteur');
		$this->assertTrue($this->executePageAction('amap/index:heldSales', $input + ['contract' => $eContract['id']], 'GET') instanceof \ViewAction, 'les ventes ne s\'ouvrent plus bornées au contrat du producteur');

		// Les panneaux et les gestes qui redessinent la fiche reçoivent le contrat sous la même garde :
		// un contrat d'un autre producteur rend 404, le sien rend ce que le geste rend sans contrat.
		$routes = [
			['amap/index:createSales', 'GET'],
			['amap/index:doCreateSales', 'POST'],
			['amap/index:content', 'GET'],
			['amap/index:doContent', 'POST']
		];

		foreach($routes as [$path, $method]) {
			$this->assertTrue($this->executePageAction($path, $input + ['contract' => $eContractOther['id']], $method) instanceof \NotExistsAction, $path.' reçoit le contrat d\'un autre producteur');
			$this->assertEquals(get_class($this->executePageAction($path, $input, $method)), get_class($this->executePageAction($path, $input + ['contract' => $eContract['id']], $method)), $path.' ne rend plus avec le contrat du producteur ce qu\'il rend sans');
		}

	}

	public function testTheComingDatesCountTheirAbsents(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		// Adèle est absente de la troisième date, la seconde après la fiche, et de la quatrième, au-delà.
		$eDistributionAbsent = $this->nth($cDistribution, 2);
		$this->absent($eSubscription, $eDistributionAbsent);
		$this->absent($eSubscription, $this->nth($cDistribution, 3));

		$eContractRead = $this->readProducerSide($eContract);

		$this->assertEquals([$this->nth($cDistribution, 1)['id'], $eDistributionAbsent['id']], $eContractRead['cDistributionComing']->getIds(), 'les deux dates à venir ne sont pas les deux qui suivent la fiche');
		$this->assertEquals(1, $eContractRead['absents'][$eDistributionAbsent['id']], 'la date où Adèle est absente ne compte pas son absence');

	}

	public function testAWithdrawnDateKeepsItsPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		// Le collectif annule la troisième date : le contrat la perd.
		$eDistributionCanceled = $this->nth($cDistribution, 2);
		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$eContractRead = $this->readProducerSide($eContract);

		$this->assertEquals([$this->nth($cDistribution, 1)['id'], $eDistributionCanceled['id']], $eContractRead['cDistributionComing']->getIds(), 'la date annulée n\'a pas sa place parmi les deux dates à venir');
		$this->assertTrue($eContractRead['cDistributionComing'][$eDistributionCanceled['id']]['withdrawn'], 'la date annulée ne se dit pas perdue');

	}

	public function testAChosenDateOpensInTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionChosen = $this->nth($cDistribution, 2);

		$eContractNext = $this->readProducerSide($eContract);
		$eContractChosen = $this->readProducerSide($eContract, ['date' => $eDistributionChosen['id']]);

		$this->assertEquals([$eDistributionChosen['id'], [$eProduct['id']]], [$eContractChosen['eDistributionHeld']['id'], $eContractChosen['eDistributionHeld']['cProduct']->getIds()], 'la date de l\'adresse ne s\'ouvre pas dans la fiche bornée au contrat');
		$this->assertEquals([$eDistributionChosen['id']], $eContractChosen['cDistributionSeason']->find(fn(Distribution $eDistribution) => $eDistribution['selected'])->getIds(), 'le calendrier ne marque pas le seul jour de la date ouverte');
		$this->assertEquals($eContractNext['cDistributionFollowing']->getIds(), $eContractChosen['cDistributionFollowing']->getIds(), 'la date de l\'adresse change la liste du téléphone');
		$this->assertEquals([$this->nth($cDistribution, 3)['id']], $eContractChosen['cDistributionComing']->getIds(), 'les onglets ne partent pas de la date de l\'adresse');
		$this->assertEquals([$eDistributionChosen['id'], $this->nth($cDistribution, 3)['id']], $eContractChosen['cDistributionDeck']->getIds(), 'les onglets partis de la date de l\'adresse n\'ont pas leur fiche');
		$this->assertTrue($eContractChosen['nextHeld'], 'la prochaine date ne se dit plus retirée des suivantes');
		$this->assertEquals(1.0, (float)$eContractChosen['eDistributionHeld']['cProduct']->first()['numberDistribution'], 'la fiche ne compte pas le panier d\'Adèle à préparer');

		// Une date que le contrat ne porte pas, ou une adresse sans date, rend la prochaine.
		$this->assertEquals($eDistributionFirst['id'], $this->readProducerSide($eContract, ['date' => 0])['eDistributionHeld']['id'], 'une date étrangère au contrat s\'ouvre dans la fiche');
		$this->assertEquals([$eDistributionFirst['id']], $eContractNext['cDistributionSeason']->find(fn(Distribution $eDistribution) => $eDistribution['selected'])->getIds(), 'à l\'arrivée, le calendrier ne marque pas la prochaine date');

	}

	/**
	 * Les fiches des onglets se lisent ensemble. Les deux dates partagent Adèle et son produit, que la
	 * lecture hydrate une seule fois pour toutes ses lignes : chaque fiche garde ses quantités, une
	 * sur la première, trois sur la deuxième.
	 */
	public function testTheDecksAreReadTogether(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		// Écriture directe : la quantité d'une date s'ajuste par l'écran de l'adhérent, que ce test ne
		// rejoue pas. `build()` aurait borné la quantité par le schéma, que 3 respecte.
		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionSecond)
			->get();

		$eSubscriptionDistribution['number'] = 3.0;
		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['number']);

		$eProducer = $this->producer($eContract);
		$ids = $cDistribution->getIds();

		$cDistributionDeck = DistributionHolderLib::getHeldDecks($eProducer, [$eDistributionFirst['id'], $eDistributionSecond['id']], $eContract);

		// Adèle est la seule adhérente : son rang est le premier de la fiche et de son produit.
		$numbers = fn(Distribution $eDistribution) => [
			(float)$eDistribution['cCustomer']->first()['numberDistribution'],
			(float)$eDistribution['cProduct'][$eProduct['id']]['numberDistribution'],
			(float)$eDistribution['cProduct'][$eProduct['id']]['cCustomer']->first()['numberDistribution']
		];

		$this->assertEquals([1.0, 1.0, 1.0], $numbers($cDistributionDeck[$eDistributionFirst['id']]), 'la première fiche prend les quantités de la deuxième');
		$this->assertEquals([3.0, 3.0, 3.0], $numbers($cDistributionDeck[$eDistributionSecond['id']]), 'la deuxième fiche ne compte pas les trois paniers d\'Adèle');

		// Une fiche lue seule rend la même chose que lue avec d'autres.
		$this->assertEquals([1.0, 1.0, 1.0], $numbers(DistributionHolderLib::getHeldDeck($eProducer, $eDistributionFirst['id'], $eContract)), 'la fiche lue seule ne rend pas ses quantités');

		$one = $this->countQueries(fn() => DistributionHolderLib::getHeldDecks($eProducer, [$ids[0]], $eContract));
		$three = $this->countQueries(fn() => DistributionHolderLib::getHeldDecks($eProducer, array_slice($ids, 0, 3), $eContract));

		$this->assertEquals($one, $three, 'trois fiches coûtent plus de requêtes qu\'une');

	}

	/**
	 * Adèle est absente des deux dates, sans report sur la première, reportée vers la quatrième sur la
	 * deuxième : son produit n'a que des absents, et chaque fiche garde la date où part son panier.
	 */
	public function testTheAbsentsOfTheDecksKeepTheirDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);
		$eDistributionPostponed = $this->nth($cDistribution, 3);

		$this->absent($eSubscription, $eDistributionFirst);
		$this->absent($eSubscription, $eDistributionSecond, $eDistributionPostponed);

		$cDistributionDeck = DistributionHolderLib::getHeldDecks($this->producer($eContract), [$eDistributionFirst['id'], $eDistributionSecond['id']], $eContract);

		$postponedTo = function(Distribution $eDistribution) use($eProduct) {
			$eDistributionTo = $eDistribution['cProduct'][$eProduct['id']]['cCustomerAbsent']->first()['eDistributionPostponed'];
			return $eDistributionTo->empty() ? NULL : $eDistributionTo['id'];
		};

		$this->assertEquals(NULL, $postponedTo($cDistributionDeck[$eDistributionFirst['id']]), 'la première fiche prend le report de la deuxième');
		$this->assertEquals($eDistributionPostponed['id'], $postponedTo($cDistributionDeck[$eDistributionSecond['id']]), 'la deuxième fiche perd le report d\'Adèle');

	}

	public function testADraftHasNoRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[, $eContract] = $this->scene(4);

		$this->tune($eContract, ['status' => Contract::DRAFT]);

		$eContractRead = $this->readProducerSide($eContract);

		$this->assertTrue($eContractRead['eDistributionHeld']->empty(), 'un brouillon a une fiche');
		$this->assertEquals(4, $eContractRead['cDistributionFollowing']->count(), 'un brouillon ne liste pas ses quatre dates');

		foreach($eContractRead['cDistributionSeason'] as $eDistribution) {
			$this->assertFalse($eDistribution['heldDeck'], 'une date sans vente d\'un brouillon s\'ouvre dans la fiche');
		}

	}

	public function testTheCollectiveReadsNoSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$path = 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/distributions';

		$eContractRead = $this->read($path, '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions');

		$this->assertTrue($eContractRead['eDistributionHeld']->empty(), 'le collectif lit la fiche du producteur');
		$this->assertEquals(4, $eContractRead['cDistributionFollowing']->count(), 'le collectif ne liste pas les quatre dates');
		$this->assertEquals([$this->nth($cDistribution, 0)['id'], $this->nth($cDistribution, 1)['id']], $eContractRead['cDistributionComing']->getIds(), 'les deux dates à venir du collectif ne sont pas les deux prochaines');

		foreach($eContractRead['cDistributionSeason'] as $eDistribution) {
			$this->assertFalse($eDistribution->offsetExists('salesState'), 'les ventes du producteur sont lues pour le collectif');
			$this->assertFalse($eDistribution['heldDeck'], 'une date s\'ouvre pour le collectif dans la fiche du producteur');
		}

		$this->assertTrue($eContractRead['cDistributionDeck']->empty(), 'le collectif lit les fiches du producteur');

		$html = $this->renderView($path, 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions');

		$this->assertFalse(str_contains($html, 'amap/index:heldDeck'), 'le collectif a un lien vers la fiche du producteur');

		// Le bureau ouvre la feuille de chaque date au calendrier et au téléphone, et des deux à venir
		// dans la liste sous le calendrier.
		foreach($cDistribution as $eDistribution) {
			$expected = $eContractRead['cDistributionComing']->offsetExists($eDistribution['id']) ? 3 : 2;
			$this->assertEquals($expected, substr_count($html, 'href="'.SheetUi::url($eDistribution).'"'), 'un jour du collectif ne mène pas à sa feuille');
		}

	}

	public function testTheSalesFollowTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->tune($eContract, ['saleDelay' => 5]);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		// Le contrat crée ses ventes cinq jours avant la date, rapprochée par `redate()`.
		$deliveryDate = $this->getDeliveryDate($eDistributionFirst);
		$this->redate($eDistributionFirst, $deliveryDate);

		$dueAt = new \DateTimeImmutable($deliveryDate)->modify('-5 days')->format('Y-m-d');

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([SaleLib::SALES_SCHEDULED, $dueAt], $this->getSalesState($eContract, $eDistributionFirst), 'avant le jour de création, la date n\'annonce pas ce jour-là');

		$this->setClock($dueAt.' 10:00:00');

		$this->assertEquals([SaleLib::SALES_DUE, NULL], $this->getSalesState($eContract, $eDistributionFirst), 'le jour de création arrivé, la date n\'est pas à créer');

		$cSale = SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		$this->assertEquals([SaleLib::SALES_CREATED, NULL], $this->getSalesState($eContract, $eDistributionFirst), 'les ventes créées ne se lisent pas');

		// Le lendemain de la deuxième date : la première, servie, est livrée ; la deuxième, passée
		// sans vente, ne se rattrape plus et ne dit rien.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionSecond))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		// Une vente passe livrée le lendemain de sa date, par la tâche horaire (`SaleLib::deliverDue()`),
		// qui refuse une structure sans informations légales : le décor la livre comme le bouton.
		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$this->assertEquals([SaleLib::SALES_DELIVERED, NULL], $this->getSalesState($eContract, $eDistributionFirst), 'une date passée servie n\'est pas livrée');
		$this->assertEquals([NULL, NULL], $this->getSalesState($eContract, $eDistributionSecond), 'une date passée sans vente dit quelque chose');

	}

	/**
	 * Deux contrats du même producteur sur le même panier : Bruno, servi sur le second, puis Adèle,
	 * engagée sur le premier après la création des ventes. Avant elle, le premier contrat n'a
	 * personne et sa colonne ne dit rien, quoique la date porte la vente de Bruno. Ensuite, la date
	 * laisse Adèle à servir, mais le second contrat n'a plus personne à servir, et sa colonne le dit
	 * comme sa fiche.
	 */
	public function testTheSalesStateFollowsTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		$this->assertEquals(NULL, $this->getSalesState($eContract, $eDistributionFirst)[0], 'un contrat sans adhérent lit comme siennes les ventes d\'un autre contrat');

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(SaleLib::SALES_SCHEDULED, $this->getSalesState($eContract, $eDistributionFirst)[0], 'témoin : le contrat d\'Adèle ne la laisse pas à servir');
		$this->assertEquals(SaleLib::SALES_CREATED, $this->getSalesState($eContractOther, $eDistributionFirst)[0], 'le contrat servi lit l\'adhérente d\'un autre contrat comme une vente à créer');

	}

	public function testADateWithoutOrderWindowKeepsItsDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		// Sans `build()`, comme `redate()` : une date d'AMAP prend sa fenêtre de la configuration du
		// collectif, et aucun écran ne l'efface sur une seule date. `build()` n'aurait rien refusé ici,
		// la colonne étant nullable.
		$eDate = $eDistributionFirst['shopDate'];
		$eDate['orderStartAt'] = NULL;
		\shop\DateLib::update($eDate, ['orderStartAt']);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$dueAt = new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('-6 days')->format('Y-m-d');

		$this->assertEquals([SaleLib::SALES_SCHEDULED, $dueAt], $this->getSalesState($eContract, $eDistributionFirst), 'une date sans ouverture des commandes n\'attend pas le jour compté depuis sa livraison');

	}

	/**
	 * Une commande par date garde la forme de l'onglet : sa fiche porte les produits que la date
	 * commande, et sa seule autre date la suit, sans absent ni report.
	 */
	public function testAnOrderByDateKeepsTheForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(2);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '2'
		]);

		$eContractRead = $this->readProducerSide($eContract);

		$products = $eContractRead['eDistributionHeld']['cProduct']->getIds();
		sort($products);

		$expected = [$eProduct['id'], $eProductSecond['id']];
		sort($expected);

		$this->assertEquals([$eDistributionFirst['id'], $expected], [$eContractRead['eDistributionHeld']['id'], $products], 'la fiche ne porte pas les deux produits commandés');
		$this->assertEquals([$this->nth($cDistribution, 1)['id']], $eContractRead['cDistributionComing']->getIds(), 'la seconde date ne suit pas la fiche');
		$this->assertEquals(0, $eContractRead['absents'][$this->nth($cDistribution, 1)['id']], 'une commande par date compte un absent');

	}

	/**
	 * L'absence posée par écriture directe, comme `HeldDeckTest::absent()` : le geste exige une date
	 * d'accueil sur un contrat qui reporte, et ce décor veut une absence sans report, ou un report sur
	 * un contrat qui n'en ouvre pas. `build()` aurait vérifié la date d'accueil et la règle de report
	 * du contrat, que le décor contourne à dessein.
	 */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionPostponed = new Distribution()): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionPostponed->empty() ? NULL : $eDistributionPostponed;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

	}

	/** L'onglet Distributions chez le producteur. */
	private function renderProducerSide(Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/distributions',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions'
		);

	}

	/** Le contrat tel que la route du producteur le prépare. */
	private function readProducerSide(Contract $eContract, array $input = []): Contract {

		return $this->read(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/distributions',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions',
			$input
		);

	}

	/** L'état des ventes d'une date, tel que la route du producteur le prépare : l'état et le jour de création. */
	private function getSalesState(Contract $eContract, Distribution $eDistribution): array {

		$eDistributionRead = $this->readProducerSide($eContract)['cDistributionSeason'][$eDistribution['id']];

		return [$eDistributionRead['salesState'], $eDistributionRead['salesDueAt']];

	}

	/** Les jours d'une collection de dates, dans son ordre. */
	private function days(\Collection $cDistribution): array {

		$days = [];

		foreach($cDistribution as $eDistribution) {
			$days[] = $eDistribution['shopDate']['deliveryDate'];
		}

		return $days;

	}

	/** Le contrat tel qu'une route de l'onglet le prépare. */
	private function read(string $path, string $route, array $input = []): Contract {

		$action = $this->executePageAction($path, $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, $route.' ne s\'ouvre pas');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eContract;

	}

}
?>
