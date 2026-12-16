<?php
namespace amap;

/**
 * G11-03, ce qui est dû : la liste des adhérents du bureau garde sous un jeton ceux qui doivent leur
 * cotisation, et l'onglet Règlements du producteur dit ce que chaque adhérent lui doit encore, au
 * centime.
 *
 * Ce qui s'y prouve :
 * 1. le bureau lit qui doit sa cotisation, et non qui l'a réglée, la fiche porte la boîte de règlement
 *    de la cotisation, et une cotisation réglée en partie y vaut ce qui en reste ;
 * 2. réglé à chaque distribution, ce qui reste à livrer est à venir, et les ventes livrées dont rien
 *    n'est encaissé sont à encaisser, avec la feuille de la dernière ; une vente encaissée en sort ;
 *    une vente livrée aujourd'hui, réglée ou non en partie, ne compte qu'une fois, et une vente
 *    réglée en partie pour ce qui en reste ; une vente de deux contrats s'encaisse une fois ; des
 *    dates gardées en base n'y donnent aucune date ;
 * 3. sur facture, une livraison qui n'est sur aucune facture reste à venir, une facture qui reste à
 *    régler est à encaisser une fois, même sur deux contrats, et réglée en partie, quand elle porte
 *    aussi des lignes hors de l'AMAP, pour la part des lignes de l'AMAP, au centime ; la signature
 *    n'y pose aucune échéance, même sur un contrat qui garde des dates, et aucune date n'est dite ;
 * 4. sous l'échéancier, les échéances à venir sont à venir et celles arrivées que le
 *    producteur n'a pas notées réglées sont à encaisser ; une échéance réglée en sort ;
 * 5. par la cagnotte, le reste dû est ce que le solde ne couvre pas, et un crédit le fait baisser ;
 * 6. sur un prix au millième, ce qui se règle date par date, à la distribution ou par la cagnotte,
 *    additionne des dates arrondies chacune au centime, et ce qui se règle sur la saison, sur
 *    facture, arrondit le total une fois ;
 * 7. l'onglet Règlements paraît chez un producteur réglé à la distribution, et
 *    les autres écrans de la barre ne calculent pas le reste dû ;
 * 8. le nombre de requêtes des deux écrans ne dépend pas du nombre d'adhérents ;
 * 9. un producteur retiré garde l'AMAP tant qu'une vente livrée ou une échéance passée y reste à
 *    régler, son onglet Règlements compris, et l'adresse de l'onglet ne mène plus à rien une fois
 *    tout réglé ;
 * 10. ni le producteur depuis une autre de ses fermes, ni le producteur sur la page du bureau, ni
 *    l'adhérent sur les écrans du producteur ou du bureau n'ouvrent ces sommes ;
 * 11. seul le producteur note réglée, puis de nouveau à régler, une échéance d'un contrat réglé par
 *    l'échéancier, et une échéance réglée garde sa date et son montant quand la saison se
 *    repartage, que ses dates changent ou qu'elle finit plus tôt ; quand il ne reste que des
 *    échéances réglées, une hausse ou une fin anticipée pose une échéance au jour même pour ce
 *    qu'elles ne couvrent pas, et une seule ;
 * 12. la page d'une échéance lit les échéances de sa seule date, et le producteur y note réglée,
 *    à la date de réception qu'il dit, une échéance arrivée comme une échéance à venir : la date
 *    porte le règlement de la cagnotte, une date future ou vide refuse sans écrire, une date passée
 *    passe, et la date d'échéance borne le lot ; ni une date sans échéance, ni une date illisible,
 *    ni une autre ferme du producteur, ni l'adhérent n'ouvrent la page ou son panneau.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis et sa formule à 3,50 €, soit 28,00 €
 * la saison, le contrat passé au mode que chaque cas éprouve.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentDue
 */
class SubscriptionPaymentDueTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testTheCollectiveSeesTheMembershipsToSettle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$this->connect(self::USER);

		// Sans `build()` : la carte des fonctionnalités n'est pas ce que le cas éprouve, et la page ne
		// lit les cotisations que d'un collectif qui en demande une.
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		// Sans `build()` non plus : les moyens de la cotisation ne sont pas ce que le cas éprouve, seulement
		// la condition pour que la boîte de règlement propose « Choisir » sur une vente sans règlement.
		$eConfiguration['membershipMethods'] = [\payment\MethodLib::getByFqn($eStructureAmap, \payment\MethodLib::CHECK)['id']];
		ConfigurationLib::update($eConfiguration, ['features', 'membershipMethods']);

		$eCustomerDue = $this->customer($eStructureAmap, 'Léa');
		$eCustomerPaid = $this->customer($eStructureAmap, 'Bruno');

		$this->membershipDue($eStructureAmap, $eCustomerDue);
		$this->membershipDue($eStructureAmap, $eCustomerPaid);

		$eSalePaid = Membership::model()
			->select(['sale'])
			->whereCustomer($eCustomerPaid)
			->get()['sale'];

		// Sans `build()` : le règlement n'est pas ce que le cas éprouve, seulement l'état qu'il laisse,
		// et `paymentStatus` est la colonne que lit `MembershipLib::whereDue()`.
		\selling\Sale::model()->update($eSalePaid, ['paymentStatus' => \selling\Sale::PAID]);

		$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/adherents', ['membershipDue' => '1']);

		$this->assertEquals([$eCustomerDue['id']], array_values($data->cCustomer->getIds()), 'le jeton « Cotisation à régler » ne garde pas la seule adhérente qui doit sa cotisation');
		$this->assertEquals(1, $data->without['membershipDue'], 'le jeton ne compte pas la seule cotisation à régler');

		$dataWallet = $this->viewData('ferme/'.$eStructureAmap['id'].'/cagnottes-adherents');

		$this->assertFalse(property_exists($dataWallet, 'cMembership'), 'la page Cagnottes lit encore les cotisations');

		$cMembership = $this->viewData('adherent/'.$eCustomerDue['id'])->cMembership;
		$eMembership = $cMembership->first();
		$html = new MembershipUi()->getHistory($cMembership);

		// L'adresse du geste, sur la fiche, que le bureau suit pour régler la cotisation.
		$this->assertTrue(str_contains($html, 'href="/selling/sale:updatePayment?id='.$eMembership['sale']['id'].'"'), 'la cotisation n\'a pas son « Choisir »');

	}

	public function testTheCollectiveSeesWhatRemainsOfAPartlyPaidMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$this->connect(self::USER);

		$eCustomer = $this->customer($eStructureAmap, 'Léa');
		$this->membershipDue($eStructureAmap, $eCustomer);

		$eSale = Membership::model()
			->select(['sale'])
			->whereCustomer($eCustomer)
			->get()['sale'];

		$this->payPartly($eSale, 5.0);

		$eMembership = MembershipLib::getDueByCustomer($eStructureAmap, $eCustomer);

		$this->assertEquals(10.0, $eMembership['remaining'], 'la cotisation de 15 € réglée de 5 € ne reste pas due de 10 €');

	}

	public function testAtEachDistributionTheDeliveredUnpaidSaleStaysDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);

		$this->assertEquals(['sale' => 28.0], $this->due($eProducer)['cCustomer'][$customer]['dueAmounts'], 'avant toute livraison, toute la saison n\'est pas due à la distribution, ou un mode sans montant reste dans la liste');

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		$due = $this->due($eProducer);
		$eCustomerCash = $due['cCustomerCash'][$customer];

		$this->assertEquals(24.5, $due['cCustomer'][$customer]['dueAmounts']['sale'], 'les sept distributions à venir ne restent pas à venir');
		$this->assertEquals([$eSale['id']], $eCustomerCash['cSaleOwed']->getIds(), 'la vente livrée sans règlement n\'est pas à encaisser');
		$this->assertEquals(3.5, $eCustomerCash['saleOwed'], 'la vente livrée n\'est pas à encaisser en entier');
		$this->assertEquals($eDistribution['id'], $eCustomerCash['eDistributionSheet']['id'], 'la ligne ne mène pas à la feuille de la vente');
		$this->assertEquals(28.0, $due['cashTotal'] + $due['total'], 'à encaisser et à venir ne refont pas le reste dû de l\'adhérente');

		$this->pay($eSale);

		$due = $this->due($eProducer);

		$this->assertEquals(24.5, $due['cCustomer'][$customer]['dueAmounts']['sale'], 'la vente encaissée reste à venir');
		$this->assertTrue($due['cCustomerCash']->empty(), 'la vente encaissée reste à encaisser');

	}

	public function testASaleDeliveredTodayCountsOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->setClock($this->getDeliveryDate($eDistribution).' 08:00:00');

		SaleLib::createByDistribution($eProducer, $eDistribution);
		$this->updatePreparationStatus($this->saleOn($eDistribution), \selling\Sale::DELIVERED);

		$due = $this->due($eProducer);

		$this->assertEquals(['sale' => 24.5], $due['cCustomer'][$customer]['dueAmounts'], 'la vente livrée aujourd\'hui reste dans ce qui est à venir');
		$this->assertEquals(3.5, $due['cCustomerCash'][$customer]['saleOwed'], 'la vente livrée aujourd\'hui n\'est pas à encaisser');
		$this->assertEquals(28.0, $due['cashTotal'] + $due['total'], 'la vente livrée aujourd\'hui compte deux fois, à encaisser et à venir');

	}

	public function testASaleDeliveredTodayAndPartlyPaidCountsOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->setClock($this->getDeliveryDate($eDistribution).' 08:00:00');

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		$this->payPartly($eSale, 1.5);

		$due = $this->due($eProducer);

		$this->assertEquals(['sale' => 24.5], $due['cCustomer'][$customer]['dueAmounts'], 'la vente livrée aujourd\'hui reste dans ce qui est à venir');
		$this->assertEquals(2.0, $due['cCustomerCash'][$customer]['saleOwed'], 'la vente de 3,50 € livrée aujourd\'hui et réglée de 1,50 € n\'est pas à encaisser de 2,00 €');
		$this->assertEquals(26.5, $due['cashTotal'] + $due['total'], 'la part réglée de la vente livrée aujourd\'hui reste due');

	}

	public function testAtEachDistributionAPartlyPaidSaleOwesWhatRemains(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		$this->payPartly($eSale, 1.5);

		$due = $this->due($eProducer);

		$this->assertEquals(24.5, $due['cCustomer'][$customer]['dueAmounts']['sale'], 'les sept distributions à venir ne restent pas à venir');
		$this->assertEquals(2.0, $due['cCustomerCash'][$customer]['saleOwed'], 'la vente de 3,50 € réglée de 1,50 € n\'est pas à encaisser de 2,00 €');

	}

	/**
	 * Des dates restées en base sous « À chaque distribution » ne sont pas des échéances
	 * (`Contract::hasPaymentSchedule()`) : la vente de chaque distribution est ce qui se règle.
	 */
	public function testAtEachDistributionNoPaymentDateIsSaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$due = $this->due($this->producer($eContract));
		$eCustomer = $due['cCustomer'][$customer];

		$this->assertEquals(['sale' => 28.0], $eCustomer['dueAmounts'], 'une échéance s\'ajoute à ce que les ventes régleront');
		$this->assertEquals(['sale' => NULL], $eCustomer['dueScheduledAt'], 'à la distribution, des dates gardées en base se lisent comme une échéance');

	}

	public function testARetiredProducerKeepsTheTabWhileASaleIsUnpaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		// Sans `ProducerLib::archive()` et ses demandes d'annulation, que `ProducerArchiveTest` éprouve :
		// le cas ne veut que le rattachement retiré, après la saison, quand aucun panier n'est plus dû.
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->setClock($this->day(120).' 08:00:00');

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertTrue(ProducerLib::getByProducer($eStructureProducer)->offsetExists($eProducer['id']), 'le producteur retiré perd l\'AMAP où une vente livrée reste à régler');

		$this->connect($this->userProducer);
		$this->assertEquals(\ViewAction::class, $this->executePage($this->paymentsPath($this->structureFirst, $eProducer), [], 'GET')[0], 'le producteur retiré n\'ouvre plus son onglet Règlements où une vente livrée reste à régler');

		$this->pay($eSale);

		$this->assertFalse(ProducerLib::getByProducer($eStructureProducer)->offsetExists($eProducer['id']), 'le producteur retiré garde l\'AMAP où tout est réglé et livré');

		// La structure garde ses rattachements par processus (`ProducerLib::getMemorizedByProducer()`), comme dans `SheetTest`.
		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		// Sorti de l'espace AMAP de sa ferme, l'onglet mène à la liste de ses AMAP (`ProducerLib::validateSpace()`).
		$this->assertEquals(
			[\RedirectAction::class, ListUi::url($eStructureProducer), 'HTTP/1.1 302 Found'],
			$this->actionOutcome($this->paymentsPath($this->structureFirst, $eProducer), [], 'GET'),
			'le producteur retiré ouvre encore l\'onglet Règlements de l\'AMAP où tout est réglé et livré'
		);

	}

	public function testARetiredProducerKeepsTheTabWhileAPaymentIsUnpaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		// Même raccourci que pour la vente livrée : seul le rattachement retiré compte ici.
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->setClock($this->day(120).' 08:00:00');

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertTrue(ProducerLib::getByProducer($eStructureProducer)->offsetExists($eProducer['id']), 'le producteur retiré perd l\'AMAP où une échéance passée reste à régler');

		$this->connect($this->userProducer);

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($this->payments($eSubscription)->first()['id']), $this->methodCash());

		$this->assertFalse(ProducerLib::getByProducer($eStructureProducer)->offsetExists($eProducer['id']), 'le producteur retiré garde l\'AMAP où l\'échéance est notée réglée');

	}

	public function testOnInvoiceADeliveryWithoutInvoiceStaysDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		$this->updatePreparationStatus($this->saleOn($eDistribution), \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		$due = $this->due($eProducer);

		$this->assertEquals(['invoice' => 28.0], $due['cCustomer'][$customer]['dueAmounts'], 'la livraison à facturer ne reste pas à venir avec les sept distributions');
		$this->assertTrue($due['cCustomerCash']->empty(), 'la livraison qu\'aucune facture ne porte est à encaisser');

	}

	public function testOnInvoiceADraftInvoiceStaysToCome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer, \selling\Invoice::DRAFT);

		$due = $this->due($eProducer);

		$this->assertEquals(['invoice' => 28.0], $due['cCustomer'][$customer]['dueAmounts'], 'la livraison d\'une facture en brouillon ne reste pas à venir');
		$this->assertTrue($due['cCustomerCash']->empty(), 'une facture en brouillon est à encaisser');

	}

	public function testOnInvoiceAPartlyPaidInvoiceOwesTheShareOfTheAmapLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$cSale = new \Collection();

		foreach([0, 1] as $position) {

			$eDistribution = $this->nth($cDistribution, $position);

			SaleLib::createByDistribution($eProducer, $eDistribution);
			$cSale[] = $this->saleOn($eDistribution);

		}

		$this->itemOutside($cSale->first(), 3.0);

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$eInvoice = $this->invoice($cSale, $customer);

		$this->assertEquals(10.0, $eInvoice['netPriceIncludingVat'], 'témoin : la facture ne porte pas les deux paniers de 3,50 € et la ligne de 3,00 € hors de l\'AMAP');

		$this->payInvoicePartly($eInvoice, 3.33);

		$due = $this->due($eProducer);

		// 6,67 € restent dus sur 10,00 €, dont 7,00 € de lignes de l'AMAP : 4,67 €, et non deux fois
		// 2,33 € arrondis ligne à ligne. Les 21,00 € des six distributions restent à venir.
		$this->assertEquals(['invoice' => 21.0], $due['cCustomer'][$customer]['dueAmounts'], 'les six distributions à venir ne restent pas à venir');
		$this->assertEquals([$eInvoice['id']], $due['cCustomerCash'][$customer]['cInvoiceOwed']->getIds(), 'la facture n\'est pas à encaisser, ou pas une seule fois');
		$this->assertEquals(4.67, $due['cCustomerCash'][$customer]['cInvoiceOwed'][$eInvoice['id']]['owed'], 'la part des lignes de l\'AMAP dans ce qui reste dû sur la facture ne retombe pas au centime');

	}

	/**
	 * Le partage part des seules lignes chargées, et reste juste : la part d'une ligne est son prix fois
	 * ce qui reste dû sur la pièce entière, quelles que soient les autres lignes ; c'est la ligne livrée
	 * aujourd'hui, déjà comptée en entier dans le reste à livrer, qui doit en retirer ce qui est réglé.
	 */
	public function testOnInvoiceALineDeliveredTodayOnAPartlyPaidInvoiceCountsOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$cSale = new \Collection();

		foreach([0, 1] as $position) {

			$eDistribution = $this->nth($cDistribution, $position);

			SaleLib::createByDistribution($eProducer, $eDistribution);
			$cSale[] = $this->saleOn($eDistribution);

		}

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 18:00:00');

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$eInvoice = $this->invoice($cSale, $customer);

		$this->assertEquals(7.0, $eInvoice['netPriceIncludingVat'], 'témoin : la facture ne porte pas les deux paniers de 3,50 €');

		$this->payInvoicePartly($eInvoice, 3.33);

		$due = $this->due($eProducer);

		// 3,67 € restent dus sur la facture, et les 21,00 € des six distributions sont à venir : le panier
		// livré aujourd'hui ne compte pas en entier dans le reste à livrer en plus de sa part de la facture.
		$this->assertEquals(['invoice' => 21.0], $due['cCustomer'][$customer]['dueAmounts'], 'la ligne livrée aujourd\'hui reste dans ce qui est à venir');
		$this->assertEquals(3.67, $due['cCustomerCash'][$customer]['cInvoiceOwed'][$eInvoice['id']]['owed'], 'la ligne livrée aujourd\'hui sur une facture réglée en partie compte sa part réglée comme due');

	}

	public function testOnInvoiceAnInvoiceOfTwoContractsIsCashedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		[$customer, $eSale] = $this->twoContractsDelivered($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, Contract::INVOICE);

		$eInvoice = $this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer);

		$this->assertEquals(7.0, $eInvoice['netPriceIncludingVat'], 'témoin : la facture ne porte pas les paniers des deux contrats');

		$due = $this->due($this->producer($eContract));
		$eCustomerCash = $due['cCustomerCash'][$customer];

		$this->assertEquals([$eInvoice['id']], $eCustomerCash['cInvoiceOwed']->getIds(), 'la facture des deux contrats n\'est pas à encaisser une seule fois');
		$this->assertEquals(7.0, $eCustomerCash['cInvoiceOwed'][$eInvoice['id']]['owed'], 'la facture ne réunit pas les lignes des deux contrats');
		$this->assertEquals(7.0, $due['cashTotal'], 'le total à encaisser compte la facture deux fois');
		$this->assertEquals(56.0, $due['cashTotal'] + $due['total'], 'à encaisser et à venir ne refont pas les deux saisons');

	}

	public function testAtEachDistributionASaleOfTwoContractsIsCashedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		[$customer, $eSale] = $this->twoContractsDelivered($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, Contract::SALE);

		$due = $this->due($this->producer($eContract));
		$eCustomerCash = $due['cCustomerCash'][$customer];

		$this->assertEquals([$eSale['id']], $eCustomerCash['cSaleOwed']->getIds(), 'la vente des deux contrats n\'est pas à encaisser une seule fois');
		$this->assertEquals(7.0, $eCustomerCash['saleOwed'], 'la vente ne réunit pas les lignes des deux contrats');
		$this->assertEquals(56.0, $due['cashTotal'] + $due['total'], 'à encaisser et à venir ne refont pas les deux saisons');

	}

	/**
	 * Sur facture, les dates du contrat ne sont pas des échéances (`Contract::hasPaymentSchedule()`) :
	 * la signature n'en pose aucune, et l'adhérent règle les factures.
	 */
	public function testOnInvoiceNoPaymentDateIsSaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$this->tune($eContract, ['invoicing' => Contract::MONTHLY, 'paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$customer = $this->customerProducer($eSubscription);

		$this->assertEquals(0, SubscriptionPayment::model()->whereSubscription($eSubscription)->count(), 'sur facture, la signature pose des échéances');

		$due = $this->due($this->producer($eContract));
		$eCustomer = $due['cCustomer'][$customer];

		$this->assertEquals(['invoice' => 28.0], $eCustomer['dueAmounts'], 'sur facture, une échéance s\'ajoute à ce que les factures régleront');
		$this->assertEquals(['invoice' => NULL], $eCustomer['dueScheduledAt'], 'sur facture, la page lit des dates gardées en base comme une échéance');

	}

	public function testUnderTheScheduleTheUnpaidPaymentsAreDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount'])
			->whereSubscription('IN', Subscription::model()->select('id')->whereCustomerProducer($customer)->getCollection())
			->sort(['dueAt' => SORT_ASC])
			->getCollection();

		$this->assertEquals(2, $cSubscriptionPayment->count(), 'témoin : la souscription n\'a pas ses deux échéances');

		$eCustomer = $this->due($eProducer)['cCustomer'][$customer];

		$this->assertEquals(28.0, $eCustomer['dueAmounts']['scheduled'], 'les deux échéances à venir ne sont pas dues');
		$this->assertEquals(['scheduled' => $cSubscriptionPayment->first()['dueAt']], $eCustomer['dueScheduledAt'], 'la prochaine échéance n\'est pas la première');

		$dueAtFirst = $cSubscriptionPayment->first()['dueAt'];
		$dueAtSecond = $cSubscriptionPayment->last()['dueAt'];

		$this->setClock($this->day(11).' 08:00:00');

		$due = $this->due($eProducer);
		$eCustomer = $due['cCustomer'][$customer];

		$this->assertEquals(14.0, $eCustomer['dueAmounts']['scheduled'], 'une échéance arrivée reste dans le reste dû au lieu de passer à encaisser');
		$this->assertEquals(['scheduled' => $dueAtSecond], $eCustomer['dueScheduledAt'], 'l\'échéance à venir n\'est pas la prochaine dite');
		$this->assertEquals([$cSubscriptionPayment->first()['id']], $due['cCustomerCash'][$customer]['cSubscriptionPayment']->getIds(), 'l\'échéance arrivée n\'est pas à encaisser');
		$this->assertEquals(14.0, $due['cashTotal'], 'le total à encaisser n\'est pas celui de l\'échéance arrivée');
		$this->assertEquals(14.0, $due['total'], 'le total à venir compte l\'échéance à encaisser');

		$this->connect(self::USER);
		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($cSubscriptionPayment->first()['id']), $this->methodCash());

		$due = $this->due($eProducer);
		$eCustomer = $due['cCustomer'][$customer];

		$this->assertEquals(14.0, $eCustomer['dueAmounts']['scheduled'], 'une échéance réglée reste due');
		$this->assertEquals(['scheduled' => $dueAtSecond], $eCustomer['dueScheduledAt'], 'la prochaine échéance n\'est pas la seconde');
		$this->assertTrue($due['cCustomerCash']->empty(), 'l\'échéance réglée reste à encaisser');

		$this->setClock($this->day(41).' 08:00:00');

		$due = $this->due($eProducer);

		$this->assertTrue($due['cCustomer']->empty(), 'l\'échéance arrivée reste à venir');
		$this->assertEquals([$cSubscriptionPayment->last()['id']], $due['cCustomerCash'][$customer]['cSubscriptionPayment']->getIds(), 'la seconde échéance arrivée n\'est pas à encaisser');

	}

	public function testOnlyTheProducerNotesAPaymentPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$id = $this->payments($eSubscription)->first()['id'];

		$this->connect($this->userEmployee);
		$this->assertEquals([\NotAllowedAction::class, 'canPay'], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $id]), 'l\'adhérent note son échéance réglée');
		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'le refus a écrit l\'échéance');

		$this->connect($this->userProducer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $id]), 'le producteur ne note pas l\'échéance réglée');

		$eSubscriptionPayment = $this->payments($eSubscription)->first();

		$this->assertTrue($eSubscriptionPayment['paidAt'] !== NULL, 'l\'échéance n\'est pas notée réglée');
		$this->assertEquals($this->userProducer, $eSubscriptionPayment['paidBy']['id'], 'l\'échéance ne dit pas qui l\'a notée réglée');
		// Le second geste d'une page restée ouverte : la route laisse passer, la note relue sous verrou rend l'alerte.
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::payCollection'], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $id]), 'une échéance réglée se note réglée une seconde fois, ou sans l\'alerte');
		$this->assertEquals($eSubscriptionPayment['paidAt'], $this->payments($eSubscription)->first()['paidAt'], 'la seconde note a écrit l\'échéance');
		$this->assertEquals(
			[['SubscriptionPayment::payCollection', ['count' => 1]]],
			$this->fails($this->executePageAction('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $id])),
			'le refus d\'une seule échéance ne compte pas une échéance'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id]), 'le producteur ne revient pas sur le règlement');
		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'l\'échéance reste réglée');
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::unpay'], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id]), 'une échéance à régler revient sur un règlement, ou sans l\'alerte');
		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'le second retour sur le règlement a écrit l\'échéance');

	}

	public function testOnlyTheProducerNotesPaymentsPaidTogether(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$ids = $this->payments($eSubscription)->getIds();

		// Les deux échéances arrivées : le lot ne règle que celles-là (`SubscriptionPaymentLib::getForPayByIds()`).
		$this->setClock($this->day(41).' 08:00:00');

		$this->connect($this->userEmployee);
		$this->assertEquals([\NotAllowedAction::class, 'canPay'], $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => $ids]), 'l\'adhérent note ses échéances réglées');

		$this->connect($this->userProducer);
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => []])[0], 'une sélection vide passe');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => [$ids[0]]]), 'le producteur ne note pas la sélection réglée');
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::payCollection'], $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => $ids]), 'une sélection qui porte une échéance déjà réglée passe');
		$this->assertEquals(
			[['SubscriptionPayment::payCollection', ['count' => count($ids)]]],
			$this->fails($this->executePageAction('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => $ids])),
			'le refus d\'une sélection ne compte pas les échéances sélectionnées'
		);

		$cSubscriptionPayment = $this->payments($eSubscription);

		$this->assertTrue($cSubscriptionPayment[$ids[0]]['paidAt'] !== NULL, 'l\'échéance sélectionnée n\'est pas notée réglée');
		$this->assertEquals(NULL, $cSubscriptionPayment[$ids[1]]['paidAt'], 'le lot refusé a écrit l\'échéance encore à régler');

		$cSubscriptionPaymentPaid = SubscriptionPaymentLib::getPaidByProducer($this->producer($eContract));

		$this->assertEquals([$ids[0]], $cSubscriptionPaymentPaid->getIds(), 'l\'échéance notée réglée n\'est pas sous « Réglées »');
		$this->assertEquals($cSubscriptionPayment[$ids[0]]['amount'], SubscriptionPaymentLib::getAmountPaid($cSubscriptionPaymentPaid), 'la somme de « Réglées » n\'est pas celle de l\'échéance notée réglée');

	}

	public function testTheDatePageNotesItsPaymentsOnTheReceptionDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		// `day()` part de l'horloge : les dates se lisent avant de la déplacer.
		[$dueAtFirst, $dueAtSecond, $before, $today, $tomorrow] = [$this->day(10), $this->day(40), $this->day(-30), $this->day(11), $this->day(12)];

		$this->tune($eContract, ['paymentDates' => [$dueAtFirst, $dueAtSecond]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		[$idFirst, $idSecond] = $this->payments($eSubscription)->getIds();

		// La première échéance arrivée, la seconde à venir.
		$this->setClock($today.' 08:00:00');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$data = $this->viewData($this->datePath($this->structureFirst, $eProducer, $dueAtFirst));

		$this->assertEquals([$idFirst], $data->cSubscriptionPayment->getIds(), 'la page d\'une échéance ne lit pas celle de sa date');
		$this->assertEquals([1, 1, 0], [$data->figures['dueCount'], $data->figures['late'], $data->figures['paidCount']], 'l\'échéance arrivée ne compte pas un jour de retard');
		$this->assertEquals([$dueAtFirst, $dueAtSecond], array_keys($data->dates), 'le menu ne mène pas aux deux dates d\'échéance');

		$data = $this->viewData($this->datePath($this->structureFirst, $eProducer, $dueAtSecond));

		$this->assertEquals([[$idSecond], 0], [$data->cSubscriptionPayment->getIds(), $data->figures['late']], 'l\'échéance à venir n\'a pas sa page, ou s\'y dit en retard');

		$pay = fn(array $ids, array $input) => $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => $ids] + $input);

		// L'onglet garde sa borne : une échéance à venir n'y entre pas.
		$this->assertEquals(\NotExistsAction::class, $pay([$idSecond], [])[0], 'l\'onglet note réglée une échéance à venir');
		$this->assertEquals(\NotExistsAction::class, $pay([$idSecond], ['dueAt' => $dueAtFirst, 'paidAt' => $today])[0], 'la page d\'une date note réglée l\'échéance d\'une autre date');
		$this->assertEquals(\NotExistsAction::class, $pay([$idFirst], ['dueAt' => 'abc', 'paidAt' => $today])[0], 'une date d\'échéance illisible passe');
		$this->assertEquals([\FailAction::class, 'Payment::paidAt.future'], $pay([$idFirst], ['dueAt' => $dueAtFirst, 'paidAt' => $tomorrow]), 'une date de réception future passe');
		$this->assertEquals([\FailAction::class, 'Payment::paidAt.empty'], $pay([$idFirst], ['dueAt' => $dueAtFirst, 'paidAt' => '']), 'une note sans date de réception passe');
		$this->assertEquals([\FailAction::class, 'SubscriptionPayment::method.check'], $this->executePage('amap/subscriptionPayment:doPayCollection', ['ids' => [$idFirst], 'dueAt' => $dueAtFirst, 'paidAt' => $today]), 'une note sans moyen de règlement passe');
		$this->assertEquals(NULL, $this->payments($eSubscription)[$idFirst]['paidAt'], 'un refus de la date a écrit l\'échéance');

		// Aucune borne vers le passé, comme au crédit d'une cagnotte : un chèque reçu avant l'échéance se note à son jour.
		$this->assertEquals([\ReloadAction::class, NULL], $pay([$idFirst], ['dueAt' => $dueAtFirst, 'paidAt' => $before]), 'une date de réception passée est refusée');
		$this->assertEquals([\ReloadAction::class, NULL], $pay([$idSecond], ['dueAt' => $dueAtSecond, 'paidAt' => $today]), 'l\'échéance à venir ne se note pas réglée depuis sa page');

		$this->assertEquals($before, SubscriptionPaymentLib::getByDate($eProducer, $dueAtFirst)[$idFirst]['wallet']['payment']['paidAt'], 'le règlement ne porte pas la date de réception');

		$eSubscriptionPaymentSecond = SubscriptionPaymentLib::getByDate($eProducer, $dueAtSecond)[$idSecond];

		$this->assertEquals($today, $eSubscriptionPaymentSecond['wallet']['payment']['paidAt'], 'le règlement de l\'échéance à venir ne porte pas sa date de réception');
		$this->assertEquals($today.' 08:00:00', $this->payments($eSubscription)[$idFirst]['paidAt'], 'la note ne garde pas le moment du geste');

		$data = $this->viewData($this->datePath($this->structureFirst, $eProducer, $dueAtFirst));

		$this->assertEquals([0, 1, 0], [$data->figures['dueCount'], $data->figures['paidCount'], $data->figures['late']], 'l\'échéance réglée reste à régler ou en retard');
		$this->assertEquals(['count' => 1, 'paid' => 1], array_intersect_key($data->dates[$dueAtFirst], ['count' => 0, 'paid' => 0]), 'le menu ne compte pas l\'échéance réglée');

	}

	public function testTheDatePanelOffersTheMethodsOfItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		[$dueAtFirst, $dueAtSecond] = [$this->day(10), $this->day(40)];

		$this->tune($eContract, ['paymentDates' => [$dueAtFirst, $dueAtSecond]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$ids = $this->payments($eSubscription)->getIds();

		$this->connect($this->userEmployee);
		$this->assertEquals([\NotAllowedAction::class, 'canPay'], $this->executePage('amap/subscriptionPayment:payCollection', ['ids' => $ids, 'dueAt' => $dueAtFirst], 'GET'), 'l\'adhérent ouvre le panneau de ses échéances');

		$this->connect($this->userProducer);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscriptionPayment:payCollection', ['ids' => $ids, 'dueAt' => $dueAtFirst], 'GET'));

		$this->assertEquals([$ids[0]], $data->c->getIds(), 'le panneau d\'une date garde l\'échéance d\'une autre date');
		$this->assertTrue($data->cMethod->offsetExists($this->methodCash()), 'le panneau ne propose pas les espèces, que le contrat accepte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:payCollection', ['ids' => $ids], 'GET')[0], 'le panneau s\'ouvre sans date d\'échéance');

	}

	public function testTheDatePageOpensOnlyTheDatesOfItsProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		[$dueAt, $dueAtNone] = [$this->day(10), $this->day(11)];

		$this->tune($eContract, ['paymentDates' => [$dueAt]]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$this->assertEquals(\ViewAction::class, $this->executePage($this->datePath($this->structureFirst, $eProducer, $dueAt), [], 'GET')[0], 'témoin : le producteur n\'ouvre pas la page de son échéance');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->datePath($this->structureFirst, $eProducer, $dueAtNone), [], 'GET')[0], 'une date sans échéance a sa page');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->datePath($this->structureFirst, $eProducer, 'abc'), [], 'GET')[0], 'une date illisible a sa page');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->datePath($this->structureSecond, $eProducer, $dueAt), [], 'GET')[0], 'le producteur ouvre l\'échéance de sa première ferme depuis la seconde');

		$this->connect($this->userEmployee);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage($this->datePath($this->structureFirst, $eProducer, $dueAt), [], 'GET')[0], 'l\'adhérent ouvre la page d\'une échéance du producteur');

	}

	public function testAPaymentIsNotedPaidOnlyUnderTheSchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::payCollection'], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $this->payments($eSubscription)->first()['id']]), 'une échéance réglée à la distribution se note réglée à la main');
		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'le refus a écrit l\'échéance réglée à la distribution');

	}

	public function testADraftPaymentIsNotNotedPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10)]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution->getIds()));

		$cSubscriptionPayment = $this->payments($eSubscription);

		$this->assertTrue($cSubscriptionPayment->notEmpty(), 'témoin : le brouillon n\'a pas d\'échéance');

		$this->connect($this->userProducer);
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::payCollection'], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $cSubscriptionPayment->first()['id']]), 'l\'échéance d\'un brouillon, qui part avec lui, se note réglée');
		$this->assertEquals(NULL, $this->payments($eSubscription)->first()['paidAt'], 'le refus a écrit l\'échéance du brouillon');

		// Le producteur retiré ne garde pas l'AMAP pour l'échéance d'un brouillon, qui ne doit rien.
		$eProducer = $this->producer($eContract);
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->setClock($this->day(120).' 08:00:00');

		$this->assertFalse(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), 'le producteur retiré garde l\'AMAP pour l\'échéance d\'un brouillon');

	}

	public function testAPaidPaymentKeepsItsAmountAndDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$cSubscriptionPayment = $this->payments($eSubscription);
		$eSubscriptionPaymentPaid = $cSubscriptionPayment->first();

		$this->assertEquals([14.0, 14.0], array_values($cSubscriptionPayment->getColumn('amount')), 'témoin : la saison ne se partage pas en deux échéances égales');

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($eSubscriptionPaymentPaid['id']), $this->methodCash());

		// Sans `build()` : le prix de la part n'est pas ce que le cas éprouve, seulement le repartage
		// qu'il déclenche, et le formulaire ne pose que le prix du produit.
		$eSubscription['unitPrice'] = 4.0;
		Subscription::model()->select(['unitPrice'])->update($eSubscription);

		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		$cSubscriptionPayment = $this->payments($eSubscription);

		$this->assertEquals(14.0, $cSubscriptionPayment[$eSubscriptionPaymentPaid['id']]['amount'], 'le repartage réécrit l\'échéance réglée');
		$this->assertEquals(32.0, array_sum($cSubscriptionPayment->getColumn('amount')), 'l\'échéance à régler ne porte pas ce que la réglée ne couvre pas');

		$this->tune($eContract, ['paymentDates' => [$this->day(20)]]);

		SubscriptionPaymentLib::synchronizeBySubscription($this->subscriptionForPayments($eSubscription), $eContract);

		$cSubscriptionPayment = $this->payments($eSubscription);

		$this->assertTrue($cSubscriptionPayment->offsetExists($eSubscriptionPaymentPaid['id']), 'la pose refaite efface l\'échéance réglée');
		$this->assertEquals($eSubscriptionPaymentPaid['dueAt'], $cSubscriptionPayment[$eSubscriptionPaymentPaid['id']]['dueAt'], 'la pose refaite déplace l\'échéance réglée');
		$this->assertEquals([$eSubscriptionPaymentPaid['dueAt'], $this->day(20)], array_values($cSubscriptionPayment->getColumn('dueAt')), 'la pose refaite ne garde pas la réglée à côté de la nouvelle date');
		$this->assertEquals(32.0, array_sum($cSubscriptionPayment->getColumn('amount')), 'la pose refaite ne fait pas porter le reste à la nouvelle date');

		SubscriptionPaymentLib::deleteAfterBySubscription($eSubscription, $this->day(-1));

		$this->assertTrue($this->payments($eSubscription)->offsetExists($eSubscriptionPaymentPaid['id']), 'la fin anticipée efface l\'échéance réglée');

	}

	public function testARiseAfterTheLastPaymentIsDueOnItsOwnPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		foreach($this->payments($eSubscription)->getIds() as $id) {
			SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($id), $this->methodCash());
		}

		// Sans `build()` : le prix de la part n'est pas ce que le cas éprouve, seulement le repartage
		// qu'il déclenche, et le formulaire ne pose que le prix du produit.
		$eSubscription['unitPrice'] = 4.0;
		Subscription::model()->select(['unitPrice'])->update($eSubscription);

		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));
		SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		$cSubscriptionPaymentUnpaid = $this->payments($eSubscription)->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL);

		$this->assertEquals(1, $cSubscriptionPaymentUnpaid->count(), 'la hausse après le dernier règlement ne pose pas une seule échéance pour le reste dû');
		$this->assertEquals(4.0, $cSubscriptionPaymentUnpaid->first()['amount'], 'l\'échéance du reste dû ne porte pas la hausse');
		$this->assertEquals(\Clock::date(), $cSubscriptionPaymentUnpaid->first()['dueAt'], 'l\'échéance du reste dû ne se règle pas au jour même');

	}

	public function testAnEarlyEndAfterAPaymentLeavesTheRemainderDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionPaymentPaid = $this->payments($eSubscription)->first();

		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($eSubscriptionPaymentPaid['id']), $this->methodCash());

		// Cinq distributions prises, 17,50 € dus, dont 14 € réglés, et la borne passe avant la seconde
		// date de règlement, qui sort.
		$untilAt = $this->getDeliveryDate($this->nth($cDistribution, 4));

		SubscriptionDistributionLib::deleteAfterBySubscription($eSubscription, $untilAt);
		SubscriptionPaymentLib::deleteAfterBySubscription($eSubscription, $untilAt);

		$cSubscriptionPayment = $this->payments($eSubscription);
		$cSubscriptionPaymentUnpaid = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL);

		$this->assertEquals(14.0, $cSubscriptionPayment[$eSubscriptionPaymentPaid['id']]['amount'], 'la fin anticipée réécrit l\'échéance réglée');
		$this->assertEquals(1, $cSubscriptionPaymentUnpaid->count(), 'la fin anticipée qui ne laisse qu\'une échéance réglée ne pose pas une échéance pour le reste dû');
		$this->assertEquals(3.5, $cSubscriptionPaymentUnpaid->first()['amount'], 'l\'échéance du reste dû ne porte pas ce que la réglée ne couvre pas');

	}

	public function testWithTheWalletWhatTheBalanceDoesNotCoverIsDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);

		$this->assertEquals(['wallet' => 28.0], $this->due($eProducer)['cCustomer'][$customer]['dueAmounts'], 'la cagnotte vide ne doit pas toute la saison');

		$this->credit($customer, 10.0);

		$this->assertEquals(18.0, $this->due($eProducer)['cCustomer'][$customer]['dueAmounts']['wallet'], 'le crédit ne fait pas baisser le reste dû');

		$this->credit($customer, 18.0);

		$this->assertFalse($this->due($eProducer)['cCustomer']->offsetExists($customer), 'la cagnotte qui couvre la saison doit encore');

	}

	public function testWithTheWalletWhatIsDeliveredIsToCash(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		$this->updatePreparationStatus($this->saleOn($eDistribution), \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		$due = $this->due($eProducer);

		$this->assertEquals(3.5, $due['cCustomerCash'][$customer]['walletOwed'], 'le panier livré que la cagnotte vide ne règle pas n\'est pas à encaisser');
		$this->assertEquals(['wallet' => 24.5], $due['cCustomer'][$customer]['dueAmounts'], 'le panier livré reste aussi à venir');
		$this->assertEquals(28.0, $due['cashTotal'] + $due['total'], 'à encaisser et à venir ne refont pas le manque de la saison');

		$this->credit($customer, 10.0);

		$due = $this->due($eProducer);

		$this->assertFalse($due['cCustomerCash']->offsetExists($customer), 'le crédit qui couvre le déjà livré le laisse à encaisser');
		$this->assertEquals(['wallet' => 18.0], $due['cCustomer'][$customer]['dueAmounts'], 'le reste du crédit ne s\'impute pas sur l\'à venir');

	}

	public function testAtEachDistributionEveryDateIsRoundedToTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eSubscriptionSale = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionInvoice = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->roundedPrice($eSubscriptionSale);
		$this->roundedPrice($eSubscriptionInvoice);

		// Sans `build()` : la dérogation de règlement est éprouvée par `PaymentModeTest`, le cas ne veut
		// que la souscription réglée sur facture qu'elle laisse.
		$eSubscriptionInvoice['paymentMode'] = Contract::INVOICE;
		$eSubscriptionInvoice['invoicing'] = Contract::MONTHLY;
		Subscription::model()->select(['paymentMode', 'invoicing'])->update($eSubscriptionInvoice);

		$cCustomer = $this->due($this->producer($eContract))['cCustomer'];

		$this->assertEquals(26.72, $cCustomer[$this->customerProducer($eSubscriptionSale)]['dueAmounts']['sale'], 'à la distribution, les huit dates à 3,335 € ne valent pas chacune 3,34 €');
		$this->assertEquals(26.68, $cCustomer[$this->customerProducer($eSubscriptionInvoice)]['dueAmounts']['invoice'], 'sur facture, la saison à 3,335 € n\'est pas arrondie une seule fois');

	}

	public function testWithTheWalletEveryDateIsRoundedToTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->roundedPrice($eSubscription);

		$this->assertEquals(26.72, $this->due($this->producer($eContract))['cCustomer'][$this->customerProducer($eSubscription)]['dueAmounts']['wallet'], 'par la cagnotte, les huit dates à 3,335 € ne valent pas chacune 3,34 €');

	}

	public function testThePaymentsTabShowsAtEachDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		// Les contrats d'abord : les rattachements se mémoïsent par structure (`ProducerLib::getMemorizedByProducer()`),
		// et l'écran des règlements laisserait son reste dû sur celui que l'écran des contrats relit.
		$dataContract = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats');

		$this->assertFalse(isset($dataContract->modes), 'l\'écran des contrats calcule le reste dû');

		$data = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/reglements');

		$this->assertEquals(['sale'], array_keys($data->modes), 'l\'écran n\'a pas le seul mode du contrat, à chaque distribution');
		$this->assertEquals('sale', $data->mode, 'l\'écran n\'ouvre pas le mode du contrat');
		$this->assertTrue(str_contains(HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'payment'), 'href="'.SubscriptionPaymentUi::url($data->eStructure, $data->eProducer).'"'), 'l\'onglet Règlements ne paraît pas chez un producteur réglé à la distribution');

	}

	public function testAnotherFarmOfTheProducerDoesNotOpenTheTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->accessScene();

		$this->assertEquals(\ViewAction::class, $this->executePage($this->paymentsPath($this->structureFirst, $eProducer), [], 'GET')[0], 'témoin : le producteur n\'ouvre pas son onglet Règlements');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->paymentsPath($this->structureSecond, $eProducer), [], 'GET')[0], 'le producteur ouvre le rattachement de sa première ferme depuis la seconde');

	}

	public function testTheProducerDoesNotOpenTheCollectivePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->accessScene();

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$this->amap.'/cagnottes-adherents', [], 'GET')[0], 'le producteur ouvre la page Cagnottes du bureau');

	}

	public function testTheMemberDoesNotOpenTheProducerTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->accessScene();

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage($this->paymentsPath($this->structureFirst, $eProducer), [], 'GET')[0], 'l\'adhérent ouvre l\'onglet Règlements du producteur');

	}

	public function testTheMemberDoesNotOpenTheProducerContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer] = $this->accessScene();

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats', [], 'GET')[0], 'l\'adhérent ouvre les contrats du producteur, qui portent le compteur des sommes dues');

	}

	public function testTheMemberDoesNotOpenTheCollectivePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->accessScene();

		$this->connect(self::USER);
		$this->assertEquals(\AmapAction::class, $this->executePage('ferme/'.$this->amap.'/cagnottes-adherents', [], 'GET')[0], 'témoin : le bureau n\'ouvre pas sa page Cagnottes');

		$this->connect($this->userEmployee);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$this->amap.'/cagnottes-adherents', [], 'GET')[0], 'l\'adhérent ouvre la page Cagnottes du bureau');

	}

	public function testTheQueriesDoNotGrowWithTheMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		// Sans `build()`, comme `testTheCollectiveSeesTheMembershipsToSettle()` : la liste ne garde sous
		// le jeton que les cotisations d'un collectif qui en demande une. Chaque adhérent qui souscrit
		// adhère donc d'abord, sa cotisation à régler.
		$this->connect(self::USER);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		ConfigurationLib::update($eConfiguration, ['features']);

		$engage = function(string $firstName) use($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution): void {

			$this->connect(self::USER);

			$eCustomer = $this->customer($eStructureAmap, $firstName);
			$this->membershipDue($eStructureAmap, $eCustomer);

			$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		};

		$engage('Agathe');

		$eProducer = $this->producer($eContract);

		$this->connect(self::USER);
		$this->membershipDue($eStructureAmap, $this->customer($eStructureAmap, 'Léa'));
		$this->connect($this->userProducer);

		// La liste du bureau sous le jeton « Cotisation à régler », que le bureau ouvre seul.
		$collective = function() use($eStructureAmap): \Collection {

			$this->connect(self::USER);
			$cCustomer = $this->viewData('ferme/'.$eStructureAmap['id'].'/adherents', ['membershipDue' => '1'])->cCustomer;
			$this->connect($this->userProducer);

			return $cCustomer;

		};

		// Un premier passage remplit les mémoïsations du processus, que le compte ne doit pas voir.
		$this->due($eProducer);
		$collective();

		$queriesProducerOne = $this->countQueries(fn() => $this->due($eProducer));
		$queriesCollectiveOne = $this->countQueries($collective);

		foreach(['Bruno', 'Camille'] as $firstName) {

			$engage($firstName);

			$this->connect(self::USER);
			$this->membershipDue($eStructureAmap, $this->customer($eStructureAmap, $firstName.' bis'));
			$this->connect($this->userProducer);

		}

		$due = [];
		$cCustomerDue = new \Collection();

		$queriesProducerThree = $this->countQueries(function() use($eProducer, &$due) {
			$due = $this->due($eProducer);
		});

		$queriesCollectiveThree = $this->countQueries(function() use($collective, &$cCustomerDue) {
			$cCustomerDue = $collective();
		});

		$this->assertEquals(3, $due['cCustomer']->count(), 'témoin : trois adhérents ne doivent pas au producteur');
		$this->assertEquals(6, $cCustomerDue->count(), 'témoin : six adhérents ne doivent pas leur cotisation');
		$this->assertEquals($queriesProducerOne, $queriesProducerThree, 'l\'onglet du producteur joue une requête de plus par adhérent');
		$this->assertEquals($queriesCollectiveOne, $queriesCollectiveThree, 'la liste du bureau joue une requête de plus par cotisation');

	}

	/** La scène, le contrat passé au mode voulu. */
	private function modeScene(string $paymentMode): array {

		$this->connect(self::USER);

		$scene = $this->scene();

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($scene[1], ['paymentMode' => $paymentMode]);

		return $scene;

	}

	/**
	 * Le décor des refus : un adhérent qui doit au producteur et dont la fiche porte un compte, celui
	 * du salarié du décor, qui n'a aucun droit sur la ferme ni sur l'AMAP. La scène rend la main au
	 * producteur.
	 */
	private function accessScene(): array {

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		return [$this->producer($eContract)];

	}

	/**
	 * Une adhérente engagée sur deux contrats du même producteur au même mode, livrée à la première
	 * distribution par une seule vente, l'horloge le lendemain de la seconde. Rend sa fiche chez le
	 * producteur et la vente.
	 */
	private function twoContractsDelivered(\structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, string $paymentMode): array {

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		// Même raison que `modeScene()` : le décor veut le second contrat au même mode que le premier.
		$this->tune($eContractOther, ['paymentMode' => $paymentMode]);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution));
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), $eDistribution);

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 1)).' 08:00:00');

		return [$customer, $eSale];

	}

	private function paymentsPath(int $structure, Producer $eProducer): string {
		return 'ferme/'.$structure.'/amap/'.$eProducer['id'].'/reglements';
	}

	private function datePath(int $structure, Producer $eProducer, string $date): string {
		return $this->paymentsPath($structure, $eProducer).'/echeances/'.$date;
	}

	/**
	 * Le reste dû que lit l'onglet du producteur, préparé comme sa route le prépare
	 * (`SubscriptionPaymentLib::getCustomersByProducer()`) : les fiches qui ont quelque chose à venir
	 * (`dueTotal`) et celles qui ont quelque chose à régler sur ce qui est livré ou arrivé (`cashTotal`),
	 * avec leurs totaux.
	 */
	private function due(Producer $eProducer): array {

		WalletLib::fillByProducer($eProducer);

		$cCustomer = SubscriptionPaymentLib::getCustomersByProducer($eProducer, FALSE);

		$cCustomerDue = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer['dueTotal'] > 0.0);
		$cCustomerCash = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer['cashTotal'] > 0.0);

		return [
			'cCustomer' => $cCustomerDue,
			'total' => SubscriptionLib::getAmountSum(...array_values($cCustomerDue->getColumn('dueTotal'))),
			'cCustomerCash' => $cCustomerCash,
			'cashTotal' => SubscriptionLib::getAmountSum(...array_values($cCustomerCash->getColumn('cashTotal')))
		];

	}

	/**
	 * Le prix de « Panier à prix arrondi », 3,335 € la distribution. Écrit en direct : le formulaire
	 * ne pose que le prix du produit, au centime, et `Subscription::unitPrice` en garde quatre
	 * décimales pour une part de formule.
	 */
	private function roundedPrice(Subscription $eSubscription): void {

		$eSubscription['unitPrice'] = 3.335;

		Subscription::model()->select(['unitPrice'])->update($eSubscription);

	}

	/** Les échéances de la souscription, dans l'ordre de leurs dates. */
	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'paidAt', 'paidBy'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** La souscription chargée comme la pose des échéances l'attend. */
	private function subscriptionForPayments(Subscription $eSubscription): Subscription {

		return Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->whereId($eSubscription)
			->get();

	}

	/** L'identifiant de la fiche de l'adhérent chez le producteur, qui porte la cagnotte et les ventes. */
	private function customerProducer(Subscription $eSubscription): int {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer']['id'];

	}

	private function saleOn(Distribution $eDistribution): \selling\Sale {

		return \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->get();

	}

	/**
	 * Une vente réglée. Écrite en direct : le règlement n'est pas ce que ce test éprouve, seulement
	 * l'état qu'il laisse, et `paymentStatus` est la colonne que lit le reste dû.
	 */
	private function pay(\selling\Sale $eSale): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);
	}

	/**
	 * Une vente réglée en partie. Écrite en direct pour la même raison que `pay()` : ce sont les deux
	 * colonnes que `PaymentTransactionLib::recalculate()` laisse après un règlement partiel.
	 */
	private function payPartly(\selling\Sale $eSale, float $amount): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PARTIAL_PAID, 'paymentAmount' => $amount]);
	}

	/**
	 * La facture des ventes d'un adhérent, émise sauf statut contraire, par la route que le bouton de
	 * l'écran de facturation poste. La fiche légale est écrite en direct et non par `build()` : elle n'est pas ce
	 * que le test éprouve, et la facture ne veut que les trois colonnes que lit `isLegalInfo()`.
	 */
	private function invoice(\Collection $cSale, int $customer, string $status = \selling\Invoice::CONFIRMED): \selling\Invoice {

		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(\RedirectAction::class, $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->structureFirst,
			'sales' => [implode(',', $cSale->getIds())],
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => $status
		])[0], 'témoin : la facture des ventes est refusée');

		return \selling\Invoice::model()
			->select(['id', 'netPriceIncludingVat'])
			->whereCustomer($customer)
			->get();

	}

	/** Une facture réglée en partie, écrite en direct pour la même raison que `payPartly()`. */
	private function payInvoicePartly(\selling\Invoice $eInvoice, float $amount): void {
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PARTIAL_PAID, 'paymentAmount' => $amount]);
	}

	/**
	 * Une ligne hors de l'AMAP, au prix voulu, sur une vente d'une distribution : le produit de la
	 * ligne du contrat, sans souscription. Sans `build()`, qui ne vérifierait que les bornes du prix
	 * et du nombre : la ligne est celle d'une vente que le producteur compléterait, et ce que le test
	 * éprouve est sa part dans la facture.
	 */
	private function itemOutside(\selling\Sale $eSale, float $unitPrice): void {

		$eItemAmap = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->get();

		\selling\ItemLib::create(new \selling\Item([
			'sale' => \selling\SaleLib::getById($eSale['id']),
			'structure' => $eItemAmap['structure'],
			'customer' => $eItemAmap['customer'],
			'product' => $eItemAmap['product'],
			'name' => $eItemAmap['name'],
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'vatRate' => $eItemAmap['vatRate'],
			'locked' => \selling\Item::PRICE,
			'packaging' => NULL
		]));

	}

	/**
	 * Un crédit de cagnotte noté à la main. Sans le panneau du crédit, que `WalletCreditTest` éprouve :
	 * le cas ne veut que le solde qu'il laisse.
	 */
	private function credit(int $customer, float $amount): void {

		// La fiche et sa cagnotte sont des lignes du producteur de la scène, qui les lit et les écrit
		$this->inStructure($this->getStructure($this->structureFirst), function() use($customer, $amount) {

			$eCustomer = \selling\CustomerLib::getById($customer);

			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomer,
				'structure' => $eCustomer['structure'],
				'source' => \payment\Wallet::IN_MANUAL,
				'amount' => $amount,
				'description' => 'zzTest G11-03',
				'createdAt' => \Clock::datetime()
			]));

		});

	}

	/**
	 * Une cotisation de 15 € due, sa vente née sans règlement. Sans `build()` : le décor veut cette
	 * cotisation telle quelle, et le formulaire du bureau, qui la poserait par `build()`, n'est pas ce
	 * que le test éprouve.
	 */
	private function membershipDue(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): void {

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = 15.0;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = $this->day(300);

		MembershipLib::create($eMembership);

	}

	/** Les refus d'une action, par leur nom et leurs arguments : ce que l'alerte reçoit, et non le texte qu'elle en tire. */
	private function fails(?\Action $action): array {

		$this->assertTrue($action instanceof \FailAction, 'l\'action n\'est pas un refus');

		return array_map(fn(array $fail) => [$fail[1], $fail[2]], $action->getFailWatch()->get());

	}

}
?>
