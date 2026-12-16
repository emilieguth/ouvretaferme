<?php
namespace amap;

/**
 * Les lignes de l'onglet Règlements, une par adhérent (`SubscriptionPaymentLib::getCustomersByProducer()`),
 * et les trois lectures que l'historique d'un adhérent emprunte : son reste à venir par souscription
 * (`getUpcomingByCustomer()`), ses échéances réglées (`getPaidByCustomer()`), et le lot « Marquer
 * réglées », qui ne règle que les échéances arrivées.
 *
 * Ce qui s'y prouve :
 * 1. à la distribution, une vente livrée non réglée est à demander, avec son retard, et la prochaine
 *    distribution est dite ;
 * 2. sur facture, chaque mois comme à chaque livraison, une livraison qu'aucune facture ne porte est
 *    à facturer dans la période du menu « Facturer » qui la contient, et dans celle-là seulement, puis
 *    la facture émise est à demander ; sur un brouillon, elle n'est ni à facturer ni à demander, et une livraison que
 *    l'écran de facturation ne propose pas, celle d'un client collectif, n'est pas à facturer ; une
 *    facture d'avoir émise n'est ni à demander ni en retard, et ne se marque pas payée ; le repli des
 *    factures closes les compte par sorte, payées, annulées et avoirs, une facture d'avoir annulée
 *    comptant comme annulée ;
 * 3. une dérogation donne à la souscription son mode, que la ligne suit ;
 * 4. sous l'échéancier, seules les échéances arrivées sont à demander, et la suivante est la
 *    prochaine date ;
 * 5. par la cagnotte, ce qui manque à la prochaine distribution est à demander pour sa date, et le
 *    solde est porté ; l'ancien adhérent garde sa ligne après la dernière distribution, et son solde est à rendre ;
 * 6. un adhérent à deux contrats et deux modes a une ligne, ses souscriptions rangées par contrat ;
 * 7. les chiffres de tête comptent les lignes, et le filtre de l'adresse ne prend que ses trois
 *    valeurs, chacune seulement quand son chiffre n'est pas nul ;
 * 8. au bureau, la ligne ne porte que les cagnottes, ni vente, ni facture, ni échéance ; un
 *    rattachement sans cagnotte n'y a aucune ligne et, chez le producteur, aucun solde ;
 * 9. le reste à venir d'une cagnotte, par souscription, refait `upcomingAmount` avec une absence et un
 *    report ;
 * 10. les échéances réglées de l'adhérent, et pas celles d'un autre, avec qui les a notées ;
 * 11. « Marquer réglées » laisse à régler une échéance à venir postée parmi deux arrivées ;
 * 12. sans mode dans l'adresse, l'onglet s'ouvre sur le premier mode en retard, sinon sur le premier
 *     qui a un rang à régler, sinon sur le premier ;
 * 13. la cagnotte nomme ses contrats comme les autres modes : sur chaque rang quand ceux d'un groupe
 *     diffèrent, en tête du groupe sinon, et jamais quand le mode n'en a qu'un ;
 * 14. les gestes d'une échéance et le crédit d'une cagnotte ne s'offrent pas à qui ne peut pas les faire.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis et une formule à 3,50 €, soit 28,00 € pour tout
 * le contrat, passé au mode que chaque cas éprouve.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentCustomers
 */
class SubscriptionPaymentCustomersTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testAtEachDistributionADeliveredSaleIsToAsk(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eSale = $this->deliver($this->producer($eContract), $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+3 days')->format('Y-m-d').' 08:00:00');

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals(3.5, $eCustomer['ask'], 'la vente livrée non réglée n\'est pas à demander');
		$this->assertEquals([$eSale['id']], $eCustomer['cSaleOwed']->getIds(), 'la vente à demander n\'est pas sur la ligne');
		$this->assertEquals(3, $eCustomer['askLate'], 'la vente livrée il y a trois jours n\'a pas trois jours de retard');
		$this->assertEquals(NULL, $eCustomer['askNext'], 'une vente porte la date d\'une cagnotte');
		$this->assertEquals(['sale' => $this->getDeliveryDate($this->nth($cDistribution, 1))], $eCustomer['nextAt'], 'la prochaine distribution n\'est pas la deuxième');
		$this->assertEquals(['sale'], array_values($eCustomer['cSubscription']->getColumn('dueMode')), 'la souscription n\'est pas à la distribution');
		$this->assertEquals(NULL, $eCustomer['balance'], 'un adhérent sans cagnotte porte un solde');
		$this->assertEquals([0.0, 0.0, FALSE], [$eCustomer['toInvoice'], $eCustomer['toReturn'], $eCustomer['retired']], 'la vente est à facturer ou à rendre');

		$this->pay($eSale);

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([0.0, NULL], [$eCustomer['ask'], $eCustomer['askLate']], 'la vente réglée reste à demander');

	}

	public function testOnInvoiceMonthlyADeliveryIsToInvoiceInItsMonth(): void {
		$this->assertToInvoice(Contract::MONTHLY);
	}

	public function testOnInvoiceByDeliveryADeliveryIsToInvoiceOnItsDate(): void {
		$this->assertToInvoice(Contract::BY_DELIVERY);
	}

	public function testEachLineOffersOnlyThePeriodsOfItsDeliveries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, Contract::MONTHLY);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, 7);

		$customerFirst = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution, [$eDistributionFirst['id']]));
		$customerLast = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution, [$eDistributionLast['id']]));

		$this->deliver($this->producer($eContract), $eDistributionFirst);
		$this->deliver($this->producer($eContract), $eDistributionLast);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionLast))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$cCustomer = $this->customers($this->producer($eContract), FALSE);

		foreach([$customerFirst => $eDistributionFirst, $customerLast => $eDistributionLast] as $customer => $eDistribution) {

			$deliveredAt = $this->getDeliveryDate($eDistribution);
			$periods = $cCustomer[$customer]['invoicePeriods'];

			$this->assertEquals(1, count($periods), 'la ligne propose la période d\'un autre adhérent');
			$this->assertTrue($deliveredAt >= $periods[0]['start'] and $deliveredAt <= $periods[0]['end'], 'la période proposée ne contient pas la livraison de l\'adhérent');

		}

	}

	public function testOnInvoiceADraftInvoiceIsNotToInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eSale = $this->deliver($this->producer($eContract), $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer, \selling\Invoice::DRAFT);

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([0.0, 0.0, []], [$eCustomer['toInvoice'], $eCustomer['ask'], $eCustomer['invoicePeriods']], 'la livraison sur un brouillon est à facturer sans période, ou à demander');

	}

	public function testOnInvoiceACreditNoteIsNotToAsk(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eDistribution = $this->nth($cDistribution, 0);
		$eSale = $this->deliver($this->producer($eContract), $eDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer);

		$this->connect(self::USER);

		$groups = $this->groups($this->producer($eContract), 'invoice');

		$this->assertEquals(1, count($groups), 'témoin : la facture émise n\'est pas dans un seul groupe');
		$this->assertTrue(in_array($groups[0]['type'], ['late', 'upcoming'], TRUE), 'témoin : la facture émise et à régler n\'est ni en retard ni à venir');

		// La facture devient une facture d'avoir que rien n'a encore remboursée. Sans `build()` : le prix est
		// calculé par les ventes facturées, et c'est la colonne que lit `SaleLib::isOwed()`.
		$eInvoice = \selling\Sale::model()->select(['invoice'])->whereId($eSale)->get()['invoice'];
		\selling\Invoice::model()->update($eInvoice, ['priceExcludingVat' => -10.0, 'paymentStatus' => \selling\Invoice::NOT_PAID]);

		$groups = $this->groups($this->producer($eContract), 'invoice');

		$this->assertEquals(['closed'], array_column($groups, 'type'), 'la facture d\'avoir est à régler, en retard ou à venir');
		$this->assertFalse($groups[0]['fold'][0]['pay'], 'la facture d\'avoir se marque payée');
		$this->assertEquals(['paid' => 0, 'canceled' => 0, 'creditNote' => 1], $groups[0]['folded'], 'le repli ne compte pas la facture d\'avoir comme un avoir');

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([0.0, 0], [$eCustomer['ask'], $eCustomer['cInvoiceOwed']->count()], 'la facture d\'avoir est à demander');

	}

	public function testOnInvoiceTheClosedFoldCountsEachKind(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$cSale = new \Collection();

		foreach([0, 1, 2, 3] as $position) {
			$eSale = $this->deliver($this->producer($eContract), $this->nth($cDistribution, $position));
			$cSale[$eSale['id']] = $eSale;
		}

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 3)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$invoices = [];

		foreach($cSale as $eSale) {
			$this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer);
			$invoices[] = \selling\Sale::model()->select(['invoice'])->whereId($eSale)->get()['invoice'];
		}

		$this->connect(self::USER);

		// Une facture payée, une annulée, une d'avoir annulée et une d'avoir. Sans `build()` : le statut est posé
		// par les règlements ou l'annulation et le prix par les ventes facturées, et ce sont les colonnes
		// que le repli lit.
		[$eInvoicePaid, $eInvoiceCanceled, $eInvoiceCreditCanceled, $eInvoiceCredit] = $invoices;

		\selling\Invoice::model()->update($eInvoicePaid, ['paymentStatus' => \selling\Invoice::PAID]);
		\selling\Invoice::model()->update($eInvoiceCanceled, ['status' => \selling\Invoice::CANCELED]);
		\selling\Invoice::model()->update($eInvoiceCreditCanceled, ['status' => \selling\Invoice::CANCELED, 'priceExcludingVat' => -10.0]);
		\selling\Invoice::model()->update($eInvoiceCredit, ['priceExcludingVat' => -10.0, 'paymentStatus' => \selling\Invoice::NOT_PAID]);

		$groups = $this->groups($this->producer($eContract), 'invoice');

		$this->assertEquals(['closed'], array_column($groups, 'type'), 'témoin : une des quatre factures reste à régler');
		$this->assertEquals(['paid' => 1, 'canceled' => 2, 'creditNote' => 1], $groups[0]['folded'], 'le repli ne compte pas une payée, deux annulées dont l\'avoir et un avoir');

	}

	public function testOnInvoiceWhatTheInvoicingLeavesOutIsNotToInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, Contract::MONTHLY);

		$customerCollective = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Émile'), $eProduct, $ePoint, $cDistribution));
		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution));

		// La fiche est une ligne du producteur, qui la lit et l'écrit
		$eCustomerCollective = $this->inStructure($this->getStructure($this->structureFirst), function() use($customerCollective) {

			$eCustomerCollective = \selling\CustomerLib::getById($customerCollective);
			$eCustomerCollective['destination'] = \selling\Customer::COLLECTIVE;

			// Sans `build()`, qui ne jugerait que l'appartenance de la constante à son enum : le décor veut
			// une fiche collective, comme `ContractInvoiceTest::testCollectivePaidAndInvoicedSalesAreLeftOut()`.
			\selling\CustomerLib::update($eCustomerCollective, ['destination']);

			return $eCustomerCollective;

		});

		$eDistribution = $this->nth($cDistribution, 0);
		SaleLib::createByDistribution($this->producer($eContract), $eDistribution);

		$cSale = $this->salesOn($eDistribution);

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$eSaleCollective = $cSale->find(fn(\selling\Sale $eSale) => $eSale['customer']->is($eCustomerCollective))->first();

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$invoiceable = [];

		foreach(\selling\SaleLib::getForInvoiceBySales($this->getStructure($this->structureFirst), $cSale->getIds()) as $eSaleGroup) {
			$invoiceable = array_merge($invoiceable, array_map(intval(...), explode(',', $eSaleGroup['list'])));
		}

		$this->assertFalse(in_array($eSaleCollective['id'], $invoiceable, TRUE), 'témoin : l\'écran de facturation propose la vente d\'un adhérent collectif');
		$this->assertEquals(1, count($invoiceable), 'témoin : l\'écran de facturation ne propose pas la vente de l\'autre adhérent');

		$cCustomer = $this->customers($this->producer($eContract), FALSE);

		$this->assertEquals([0.0, []], [$cCustomer[$customerCollective]['toInvoice'], $cCustomer[$customerCollective]['invoicePeriods']], 'la livraison que la facturation écarte est à facturer');
		$this->assertEquals(3.5, $cCustomer[$customer]['toInvoice'], 'la livraison de l\'autre adhérent n\'est pas à facturer');

	}

	public function testADerogationGivesTheSubscriptionItsMode(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE, Contract::MONTHLY);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$customer = $this->customerProducer($eSubscription);

		$this->derogate($eSubscription, Contract::INVOICE, Contract::MONTHLY);

		$this->deliver($this->producer($eContract), $this->nth($cDistribution, 0));
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];
		$eSubscriptionLine = $eCustomer['cSubscription']->first();

		$this->assertEquals([Contract::INVOICE, Contract::MONTHLY, 'invoice'], [$eSubscriptionLine['paymentModeEffective'], $eSubscriptionLine['invoicingEffective'], $eSubscriptionLine['dueMode']], 'la souscription suit le mode de son contrat et non sa dérogation');
		$this->assertEquals(3.5, $eCustomer['toInvoice'], 'la livraison de la dérogation n\'est pas à facturer');
		$this->assertEquals(0.0, $eCustomer['ask'], 'la livraison de la dérogation est à demander comme une vente');
		$this->assertEquals(1, count($eCustomer['invoicePeriods']), 'la dérogation n\'a pas la période de sa livraison');

	}

	public function testUnderTheScheduleOnlyTheArrivedPaymentsAreToAsk(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE, Contract::MONTHLY);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$customer = $this->customerProducer($eSubscription);

		$cSubscriptionPayment = $this->payments($eSubscription);

		if($this->assertDecorPresent($cSubscriptionPayment->count() === 2, 'la souscription a ses deux échéances') === FALSE) {
			return;
		}

		[$eSubscriptionPaymentFirst, $eSubscriptionPaymentSecond] = array_values($cSubscriptionPayment->getArrayCopy());

		$this->setClock($this->day(12).' 08:00:00');

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([$eSubscriptionPaymentFirst['id']], $eCustomer['cSubscriptionPaymentDue']->getIds(), 'l\'échéance à venir est dans ce qui est à demander, ou l\'arrivée n\'y est pas');
		$this->assertEquals($eSubscriptionPaymentFirst['amount'], $eCustomer['ask'], 'ce qui est à demander n\'est pas l\'échéance arrivée');
		$this->assertEquals(2, $eCustomer['askLate'], 'l\'échéance arrivée il y a deux jours n\'a pas deux jours de retard');
		$this->assertEquals(['scheduled' => $eSubscriptionPaymentSecond['dueAt']], $eCustomer['nextAt'], 'la prochaine date n\'est pas l\'échéance à venir');

	}

	public function testWithTheWalletWhatIsMissingIsToAskForItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals(0.0, $eCustomer['balance'], 'la cagnotte vide n\'a pas un solde nul');
		$this->assertEquals(3.5, $eCustomer['ask'], 'le premier panier que la cagnotte vide ne couvre pas n\'est pas à demander');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), $eCustomer['askNext'], 'ce qui manque n\'est pas pour la première date');
		$this->assertEquals(['wallet' => NULL], $eCustomer['nextAt'], 'la cagnotte porte une prochaine date');

		$this->credit($customer, 5.0);

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([5.0, 0.0, NULL], [$eCustomer['balance'], $eCustomer['ask'], $eCustomer['askNext']], 'la cagnotte qui couvre la prochaine distribution a encore quelque chose à demander');

		$eProducer = $this->producer($eContract);
		$groups = $this->groups($eProducer, 'wallet');

		$this->assertTrue(str_contains(new WalletUi()->getModeTable($eProducer, $groups, FALSE), WalletUi::urlCredit($eProducer, $eCustomer)), 'témoin : le producteur ne crédite pas la cagnotte');

		// Comme la route du crédit, qui demande de gérer le collectif ou la structure du producteur.
		$this->addSeller();
		$this->connect($this->userEmployee);

		$eProducer = $this->producer($eContract);
		$groups = $this->groups($eProducer, 'wallet');

		$this->assertFalse(str_contains(new WalletUi()->getModeTable($eProducer, $groups, FALSE), 'wallet:credit?'), 'un vendeur, qui ne gère pas la structure, crédite une cagnotte');

		$this->connect(self::USER);

	}

	public function testAFormerMemberKeepsALineAndHisBalanceIsToReturn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution));

		$this->credit($customer, 40.0);

		// Sans `CustomerLib::update()` ni `build()` : le retrait d'un adhérent n'est pas ce que ce test
		// éprouve, seulement l'état qu'il laisse sur sa fiche de l'AMAP, celui que lit `retired`.
		\selling\Customer::model()->update($eCustomerAmap, ['status' => \selling\Customer::INACTIVE]);

		// Après la dernière distribution : plus rien ne court ni n'est à demander, et seule la cagnotte garde la ligne.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 7)))->modify('+10 days')->format('Y-m-d').' 08:00:00');

		$cCustomer = $this->customers($this->producer($eContract), FALSE);

		$this->assertTrue($cCustomer->offsetExists($customer), 'l\'ancien adhérent à qui il reste un solde n\'a plus de ligne');
		$eCustomer = $cCustomer[$customer];

		$this->assertTrue($eCustomer['retired'], 'l\'ancien adhérent n\'est pas retiré');
		$this->assertEquals(40.0, $eCustomer['toReturn'], 'le solde de l\'ancien adhérent n\'est pas à rendre');

		$groups = $this->groups($this->producer($eContract), 'wallet');

		$this->assertEquals(['toReturn'], array_column($groups, 'type'), 'le solde de l\'ancien adhérent n\'est pas le seul groupe, à rendre');
		$this->assertEquals([40.0, [$customer]], [$groups[0]['total'], array_map(fn(array $row) => $row['eCustomer']['id'], $groups[0]['rows'])], 'le groupe à rendre ne compte pas le solde de l\'ancien adhérent');
		$this->assertEquals(NULL, $groups[0]['rows'][0]['gauge'], 'le solde à rendre a une jauge');
		$this->assertEquals([FALSE, NULL], [$groups[0]['withContract'], $groups[0]['contract']], 'la cagnotte d\'un seul contrat le nomme');

	}

	public function testTwoContractsInTwoModesMakeOneLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		// Même raison que `modeScene()`, et les noms rangent les deux contrats.
		$this->tune($eContract, ['name' => 'zzTest B cagnotte']);
		$this->tune($eContractOther, ['name' => 'zzTest A distribution', 'paymentMode' => Contract::SALE]);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$eSubscriptionWallet = $this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSale = $this->engage($eStructureAmap, $eContractOther, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);
		$customer = $this->customerProducer($eSubscriptionWallet);

		$cCustomer = $this->customers($this->producer($eContract), FALSE);

		$this->assertEquals([$customer], array_values($cCustomer->getIds()), 'l\'adhérente à deux contrats n\'a pas une seule ligne');
		$this->assertEquals([$eSubscriptionSale['id'], $eSubscriptionWallet['id']], array_values($cCustomer[$customer]['cSubscription']->getIds()), 'les souscriptions ne sont pas rangées par nom de contrat');
		$this->assertEquals(['sale', 'wallet'], array_keys($cCustomer[$customer]['nextAt']), 'la ligne ne dit pas une prochaine date par mode');

		$eProducer = $this->producer($eContract);
		WalletLib::fillByProducer($eProducer);

		$upcoming = SubscriptionPaymentLib::getUpcomingByCustomer($eProducer, new \selling\Customer(['id' => $customer]));

		$this->assertEquals([$eSubscriptionSale['id'], $eSubscriptionWallet['id']], array_keys($upcoming), 'les deux souscriptions n\'ont pas leur reste à venir');
		$this->assertEquals(28.0, $upcoming[$eSubscriptionSale['id']]['amount'], 'à la distribution, rien de livré n\'a pas tout le contrat à venir');

		$cCustomerCollective = $this->customers($this->producer($eContract), TRUE);
		$eCustomerCollective = $cCustomerCollective[$customer];

		$this->assertEquals([$eSubscriptionWallet['id']], array_values($eCustomerCollective['cSubscription']->getIds()), 'le bureau lit la souscription à la distribution');
		$this->assertTrue($eCustomerCollective['cSaleOwed']->empty() and $eCustomerCollective['cInvoiceOwed']->empty() and $eCustomerCollective['cSubscriptionPaymentDue']->empty(), 'le bureau lit les pièces du producteur');
		$this->assertEquals([3.5, 0.0], [$eCustomerCollective['ask'], $eCustomerCollective['toInvoice']], 'le bureau ne demande pas ce qui manque à la cagnotte, ou facture');

	}

	public function testTheLateSalesMakeTheCounterAndTheModeIsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE, Contract::MONTHLY);

		$customerDue = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$customerPaid = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		foreach($this->salesOn($eDistribution) as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$this->pay($this->salesOn($eDistribution)->find(fn(\selling\Sale $eSale) => $eSale['customer']['id'] === $customerPaid, limit: 1));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$cCustomer = $this->customers($eProducer, FALSE);

		$this->assertEquals([$customerDue, $customerPaid], array_values($cCustomer->getIds()), 'les deux adhérents aux souscriptions en cours n\'ont pas leur ligne, rangée par nom');

		WalletLib::fillByProducer($eProducer);
		$modes = SubscriptionPaymentLib::getModesByProducer($eProducer, FALSE);

		$this->assertEquals(['sale'], array_keys($modes), 'le rattachement réglé à la distribution n\'a pas ce seul mode');
		$this->assertEquals(1, $modes['sale']['late'], 'le compteur ne compte pas la seule vente en retard');

		$group = $modes['sale']['groups'][0];

		$this->assertEquals([TRUE, 1, 3.5], [$group['alert'], $group['lateDays'], $group['total']], 'la distribution d\'hier n\'est pas en retard d\'un jour sur la vente due');
		$this->assertEquals([$customerDue], array_map(fn(array $row) => $row['eCustomer']['id'], $group['rows']), 'la distribution d\'hier ne garde pas la seule vente due');
		$this->assertTrue($group['eDistribution']->is($eDistribution), 'la distribution d\'hier ne mène pas à sa feuille');

		// Une vente sans moyen de règlement n'a pas d'état de règlement, et ne se marque pas réglée : la
		// vente due en reçoit un, que pose d'ordinaire le choix d'un moyen.
		\selling\Sale::model()->update($group['rows'][0]['eSale'], ['paymentStatus' => \selling\Sale::NOT_PAID]);

		$this->assertTrue($this->saleRow($eContract)['pay'], 'la vente due ne se marque pas réglée');

		// Comme la route du règlement, qui demande d'écrire les ventes du producteur.
		$this->connect($this->userEmployee);
		$this->assertFalse($this->saleRow($eContract)['pay'], 'la vente due se marque réglée par qui n\'écrit pas les ventes du producteur');

		// Un vendeur écrit les ventes sans gérer la structure.
		$this->addSeller();
		$this->assertTrue($this->saleRow($eContract)['pay'], 'la vente due ne se marque pas réglée par un vendeur du producteur');
		$this->connect(self::USER);

		$this->assertEquals('sale', SubscriptionPaymentLib::getModeFilter('sale', $modes), 'le mode du rattachement n\'est pas pris');
		$this->assertEquals('sale', SubscriptionPaymentLib::getModeFilter('wallet', $modes), 'un mode que le rattachement n\'a pas est pris');
		$this->assertEquals('sale', SubscriptionPaymentLib::getModeFilter('late', $modes), 'le nom d\'une propriété passe pour un mode');
		$this->assertEquals('sale', SubscriptionPaymentLib::getModeFilter(NULL, $modes), 'sans mode, le premier n\'est pas pris');
		$this->assertEquals(NULL, SubscriptionPaymentLib::getModeFilter('sale', []), 'un rattachement sans mode en ouvre un');

	}

	public function testWithoutWalletTheCollectiveHasNoLineAndTheProducerNoBalance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE, Contract::MONTHLY);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);

		$this->assertTrue($this->customers($eProducer, TRUE)->empty(), 'le bureau a une ligne chez un producteur sans cagnotte');

		$eCustomer = $this->customers($eProducer, FALSE)[$customer];

		$this->assertTrue($eCustomer['eCustomerWallet']->empty(), 'la ligne porte une cagnotte');
		$this->assertEquals(NULL, $eCustomer['balance'], 'la ligne sans cagnotte porte un solde');

	}

	public function testTheUpcomingOfAWalletIsItsUpcomingAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		// Même raison que `modeScene()` : le second contrat se règle aussi par la cagnotte, et les noms
		// rangent les deux contrats, que `uniqid()` ne range pas d'un lancement à l'autre.
		$this->tune($eContract, ['name' => 'zzTest A cagnotte']);
		$this->tune($eContractOther, ['name' => 'zzTest B cagnotte', 'paymentMode' => Contract::WALLET]);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContractOther, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);
		$customer = $this->customerProducer($eSubscription);

		$this->absent($eSubscription, $this->nth($cDistribution, 1), new Distribution());
		$this->absent($eSubscription, $this->nth($cDistribution, 2), $this->nth($cDistribution, 3));

		$this->credit($customer, 10.0);

		$eProducer = $this->producer($eContract);
		$eCustomerProducer = new \selling\Customer(['id' => $customer]);

		WalletLib::fillByProducer($eProducer);

		$upcoming = SubscriptionPaymentLib::getUpcomingByCustomer($eProducer, $eCustomerProducer);
		$eCustomerWallet = $eProducer['cCustomerWallet'][$customer];

		$this->assertEquals([$eSubscription['id'], $eSubscriptionOther['id']], array_keys($upcoming), 'les deux souscriptions n\'ont pas leur reste à venir');
		$this->assertEquals(24.5, $upcoming[$eSubscription['id']]['amount'], 'l\'absence n\'est pas déduite, ou le report compte deux fois');
		$this->assertEquals(28.0, $upcoming[$eSubscriptionOther['id']]['amount'], 'le second contrat n\'a pas tout son montant à venir');
		$this->assertEquals($eCustomerWallet['upcomingAmount'], SubscriptionLib::getAmountSum(...array_column($upcoming, 'amount')), 'le reste à venir par souscription ne refait pas celui de la cagnotte');

		$eCustomerOther = $this->customer($eStructureAmap, 'Bruno');
		$customerOther = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerOther, $eProduct, $ePoint, $cDistribution));

		WalletLib::fillByProducer($eProducer);

		$this->assertEquals([$eSubscription['id'], $eSubscriptionOther['id']], array_keys(SubscriptionPaymentLib::getUpcomingByCustomer($eProducer, $eCustomerProducer)), 'le reste à venir lit la souscription d\'un autre adhérent');
		$this->assertEquals(1, count(SubscriptionPaymentLib::getUpcomingByCustomer($eProducer, new \selling\Customer(['id' => $customerOther]))), 'l\'autre adhérent n\'a pas son seul reste à venir');

	}

	public function testThePaidPaymentsAreTheMembersOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE, Contract::MONTHLY);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->day(11).' 08:00:00');

		$id = $this->payments($eSubscription)->first()['id'];

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $id]), 'témoin : l\'échéance n\'est pas notée réglée');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $this->payments($eSubscriptionOther)->first()['id']]), 'témoin : l\'échéance de l\'autre adhérent n\'est pas notée réglée');

		$cSubscriptionPayment = SubscriptionPaymentLib::getPaidByCustomer($this->producer($eContract), new \selling\Customer(['id' => $this->customerProducer($eSubscription)]));

		$this->assertEquals([$id], array_values($cSubscriptionPayment->getIds()), 'les échéances réglées ne sont pas celles de l\'adhérente');
		$this->assertEquals($this->userProducer, $cSubscriptionPayment[$id]['paidBy']['id'], 'l\'échéance ne dit pas qui l\'a notée réglée');
		$this->assertTrue($cSubscriptionPayment[$id]->acceptUnpay(), 'l\'échéance réglée ne s\'annule pas');

	}

	public function testTheSchedulesGroupByDateAndFoldThePaidAndTheNext(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE, Contract::MONTHLY);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(20), $this->day(40)]]);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$agathe = array_values($this->payments($eSubscriptionAgathe)->getIds());
		$bruno = array_values($this->payments($eSubscriptionBruno)->getIds());

		if($this->assertDecorPresent(count($agathe) === 3 and count($bruno) === 3, 'chaque souscription a ses trois échéances') === FALSE) {
			return;
		}

		// Les dates se lisent avant que l'horloge avance : `day()` compte depuis elle.
		$dates = [$this->day(10), $this->day(20), $this->day(40)];

		$this->setClock($this->day(21).' 08:00:00');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $bruno[0]]), 'témoin : la première échéance de Bruno n\'est pas notée réglée');

		$eProducer = $this->producer($eContract);
		WalletLib::fillByProducer($eProducer);

		$modes = SubscriptionPaymentLib::getModesByProducer($eProducer, FALSE);

		$this->assertEquals(['scheduled'], array_keys($modes), 'le rattachement à l\'échéancier n\'a pas ce seul mode');
		$this->assertEquals(3, $modes['scheduled']['late'], 'le compteur ne compte pas les trois échéances passées à régler');

		$groups = $modes['scheduled']['groups'];
		$ids = fn(array $rows) => array_map(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['id'], $rows);

		$this->assertEquals($dates, array_column($groups, 'date'), 'les groupes ne sont pas les deux dates passées puis la prochaine');
		$this->assertEquals([[TRUE, 11, FALSE], [TRUE, 1, FALSE], [FALSE, 0, TRUE]], array_map(fn(array $group) => [$group['alert'], $group['lateDays'], $group['quiet']], $groups), 'les dates passées ne sont pas en retard, ou la prochaine ne recule pas');
		$this->assertEquals([[$agathe[0]], [$bruno[0]], 1], [$ids($groups[0]['rows']), $ids($groups[0]['fold']), $groups[0]['paid']], 'l\'échéance réglée n\'est pas repliée sous sa date');
		$this->assertEquals([$agathe[1], $bruno[1]], $ids($groups[1]['rows']), 'la date d\'hier ne garde pas ses deux échéances, rangées par nom');
		$this->assertEquals([[], [$agathe[2], $bruno[2]]], [$ids($groups[2]['rows']), $ids($groups[2]['fold'])], 'la prochaine date ne replie pas ses échéances');
		$this->assertEquals($groups[0]['rows'][0]['amount'], $groups[0]['total'], 'le total de la date compte l\'échéance réglée');

		$html = new SubscriptionPaymentUi()->getForProducer($this->getStructure($this->structureFirst), $eProducer, $modes, 'scheduled');

		$this->assertEquals(3, substr_count($html, 'name="batch[]"'), 'les cases ne sont pas sur les seules échéances arrivées à régler');
		$this->assertTrue(str_contains($html, 'data-fold="scheduled-2"'), 'la prochaine date n\'est pas repliée');
		$this->assertTrue(str_contains($html, 'subscriptionPayment:doPay') and str_contains($html, 'subscriptionPayment:doUnpay'), 'témoin : le producteur ne règle pas ou n\'annule pas une échéance');

		// Comme les routes du règlement, qui demandent de gérer la structure du producteur.
		$this->addSeller();
		$this->connect($this->userEmployee);

		$html = new SubscriptionPaymentUi()->getForProducer($this->getStructure($this->structureFirst), $eProducer, $modes, 'scheduled');

		$this->assertEquals(0, substr_count($html, 'name="batch[]"'), 'un vendeur coche des échéances à régler');
		$this->assertFalse(str_contains($html, 'subscriptionPayment:doPay') or str_contains($html, 'subscriptionPayment:doUnpay'), 'un vendeur règle ou annule une échéance');

		$this->connect($this->userProducer);

		$this->assertEquals([], SubscriptionPaymentLib::getModesByProducer($eProducer, TRUE), 'le bureau lit les échéances d\'un producteur sans cagnotte');

	}

	public function testPayingTogetherLeavesAnUpcomingPaymentToPay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE, Contract::MONTHLY);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(20), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$ids = array_values($this->payments($eSubscription)->getIds());

		if($this->assertDecorPresent(count($ids) === 3, 'la souscription a ses trois échéances') === FALSE) {
			return;
		}

		$this->setClock($this->day(21).' 08:00:00');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => $ids]), 'les deux échéances arrivées ne sont pas notées réglées');

		$cSubscriptionPayment = $this->payments($eSubscription);

		$this->assertTrue($cSubscriptionPayment[$ids[0]]['paidAt'] !== NULL and $cSubscriptionPayment[$ids[1]]['paidAt'] !== NULL, 'une échéance arrivée n\'est pas notée réglée');
		$this->assertEquals(NULL, $cSubscriptionPayment[$ids[2]]['paidAt'], 'l\'échéance à venir est notée réglée par le lot');

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:doPayCollection', ['method' => $this->methodCash(), 'ids' => [$ids[2]]])[0], 'le lot de la seule échéance à venir passe');
		$this->assertEquals(NULL, $this->payments($eSubscription)[$ids[2]]['paidAt'], 'l\'échéance à venir est notée réglée seule');

	}

	/**
	 * Sur facture, au rythme `$invoicing` posé sur le contrat : la première livraison qu'aucune facture
	 * ne porte est à facturer dans une seule période de ce rythme, qui la contient, puis, facturée, à
	 * demander.
	 */
	private function assertToInvoice(string $invoicing): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE, $invoicing);

		$customer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));

		$eDistribution = $this->nth($cDistribution, 0);
		$eSale = $this->deliver($this->producer($eContract), $eDistribution);
		$deliveredAt = $this->getDeliveryDate($eDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([3.5, 0.0], [$eCustomer['toInvoice'], $eCustomer['ask']], 'la livraison sans facture n\'est pas à facturer, ou elle est à demander');
		$this->assertEquals(['invoice' => NULL], $eCustomer['nextAt'], 'sur facture, la ligne porte une prochaine date');
		$this->assertEquals(1, count($eCustomer['invoicePeriods']), 'la livraison n\'a pas une seule période à facturer');

		$period = $eCustomer['invoicePeriods'][0];

		$this->assertTrue($period['eContract']->is($eContract), 'la période n\'est pas celle du contrat');
		$this->assertEquals($invoicing, $period['invoicing'], 'la période n\'est pas du rythme de la souscription');
		$this->assertTrue($deliveredAt >= $period['start'] and $deliveredAt <= $period['end'], 'la période ne contient pas la livraison');

		$groups = $this->groups($this->producer($eContract), 'invoice');

		$this->assertEquals(['toInvoice'], array_column($groups, 'type'), 'la livraison sans facture n\'est pas le seul groupe, à facturer');
		$this->assertEquals([3.5, 1], [$groups[0]['total'], count($groups[0]['periods'])], 'le groupe à facturer ne compte pas la livraison, ou pas sa période');

		// Comme la route de la facturation, qui demande de gérer la structure du producteur.
		$this->addSeller();
		$this->connect($this->userEmployee);
		$this->assertEquals([], $this->groups($this->producer($eContract), 'invoice')[0]['periods'], 'un vendeur, qui ne gère pas la structure, reçoit des périodes à facturer');
		$this->connect(self::USER);

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $customer);

		$eCustomer = $this->customers($this->producer($eContract), FALSE)[$customer];

		$this->assertEquals([0.0, 3.5, []], [$eCustomer['toInvoice'], $eCustomer['ask'], $eCustomer['invoicePeriods']], 'la livraison facturée reste à facturer, ou la facture n\'est pas à demander');
		$this->assertEquals(1, $eCustomer['cInvoiceOwed']->count(), 'la facture à demander n\'est pas sur la ligne');

		$groups = $this->groups($this->producer($eContract), 'invoice');

		$this->assertEquals(1, count($groups), 'la livraison facturée n\'est pas dans un seul groupe');
		$this->assertTrue(in_array($groups[0]['type'], ['late', 'upcoming'], TRUE), 'la facture émise et à régler n\'est ni en retard ni à venir');
		$this->assertFalse($groups[0]['rows'][0]['pay'], 'la facture confirmée, que le PDF n\'a pas encore générée, se marque payée');

	}

	public function testWithoutModeTheTabOpensWhereThereIsSomethingToDo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		// Un contrat sous l'échéancier sans souscription pose les échéances, vides, en tête du rail.
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractOther, ['paymentMode' => Contract::SCHEDULE]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		WalletLib::fillByProducer($eProducer);

		$modes = SubscriptionPaymentLib::getModesByProducer($eProducer, FALSE);

		$this->assertEquals([['scheduled', 'wallet'], []], [array_keys($modes), $modes['scheduled']['groups']], 'témoin : les échéances vides ne précèdent pas la cagnotte');
		$this->assertEquals('wallet', SubscriptionPaymentLib::getModeFilter(NULL, $modes), 'l\'onglet s\'ouvre sur les échéances vides et non sur la cagnotte à créditer');
		$this->assertEquals('scheduled', SubscriptionPaymentLib::getModeFilter('scheduled', $modes), 'le mode de l\'adresse n\'est pas pris');

		// Les quatre modes du rail, chacun dans l'état que la règle départage : un groupe ni à venir ni
		// vide, un groupe à venir qui garde ses rangs, et un groupe sans rang qui n'est pas à venir.
		$group = fn(bool $quiet, array $rows) => ['quiet' => $quiet, 'rows' => $rows];

		$modes = [
			'scheduled' => ['late' => 0, 'groups' => [$group(FALSE, []), $group(TRUE, [])]],
			'invoice' => ['late' => 0, 'groups' => [$group(FALSE, ['rang'])]],
			'wallet' => ['late' => 2, 'groups' => [$group(FALSE, ['rang'])]],
			'sale' => ['late' => 0, 'groups' => [$group(TRUE, ['rang'])]]
		];

		$this->assertEquals('wallet', SubscriptionPaymentLib::getModeFilter(NULL, $modes), 'le premier mode à régler l\'emporte sur le premier en retard');

		unset($modes['wallet']);
		$this->assertEquals('invoice', SubscriptionPaymentLib::getModeFilter(NULL, $modes), 'sans retard, un groupe sans rang ou à venir passe pour un rang à régler');

		unset($modes['invoice']);
		$this->assertEquals('scheduled', SubscriptionPaymentLib::getModeFilter(NULL, $modes), 'sans rien à régler, un rang à venir l\'emporte sur le premier mode');

	}

	public function testTheWalletNamesItsContractsLikeTheOtherModes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET, Contract::MONTHLY);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->tune($eContract, ['name' => 'zzTest B cagnotte']);
		$this->tune($eContractOther, ['name' => 'zzTest A cagnotte', 'paymentMode' => Contract::WALLET]);

		// Agathe a les deux contrats, que sa cagnotte règle ensemble, Bruno le premier et Chloé le second.
		$eCustomerAgathe = $this->customer($eStructureAmap, 'Agathe');
		$agathe = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerAgathe, $eProduct, $ePoint, $cDistribution));
		$this->engage($eStructureAmap, $eContractOther, $eCustomerAgathe, $eProduct, $ePoint, $cDistribution);
		$bruno = $this->customerProducer($this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution));
		$chloe = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Chloé'), $eProduct, $ePoint, $cDistribution));

		$eProducer = $this->producer($eContract);
		$groups = $this->groups($eProducer, 'wallet');

		$this->assertEquals(1, count($groups), 'témoin : les trois cagnottes vides ne sont pas dans un même groupe');
		$this->assertEquals([TRUE, NULL], [$groups[0]['withContract'], $groups[0]['contract']], 'le groupe de rangs aux contrats différents ne les nomme pas sur chaque rang');

		// Agathe n'a plus rien à régler : seule dans son groupe, ses deux contrats passent dans sa tête.
		$this->credit($agathe, 60.0);

		$groups = $this->groups($eProducer, 'wallet');

		$this->assertEquals(
			[[$bruno, $chloe], [$agathe]],
			array_map(fn(array $group) => array_map(fn(array $row) => $row['eCustomer']['id'], $group['rows']), $groups),
			'témoin : Bruno et Chloé ne sont pas à créditer, ou Agathe pas sans rien à régler'
		);
		$this->assertEquals([[TRUE, NULL], [FALSE, 'zzTest A cagnotte, zzTest B cagnotte']], array_map(fn(array $group) => [$group['withContract'], $group['contract']], $groups), 'la tête d\'un groupe aux mêmes contrats sur tous ses rangs ne les dit pas');

	}

	/** Le premier rang du premier groupe du mode À chaque distribution, lu pour qui est en ligne. */
	private function saleRow(Contract $eContract): array {

		$eProducer = $this->producer($eContract);
		WalletLib::fillByProducer($eProducer);

		return SubscriptionPaymentLib::getModesByProducer($eProducer, FALSE)['sale']['groups'][0]['rows'][0];

	}

	/**
	 * Le contrat de la scène au mode et au rythme voulus. Sans `build()`, qui ne vérifierait que
	 * l'appartenance des deux valeurs à leur enum : le décor veut un état du contrat, que
	 * `PaymentModeTest` éprouve par la route des réglages.
	 */
	private function modeScene(string $paymentMode, string $invoicing): array {

		$this->connect(self::USER);

		$scene = $this->scene();

		$this->tune($scene[1], ['paymentMode' => $paymentMode, 'invoicing' => $invoicing]);

		return $scene;

	}

	/** Les lignes de l'onglet, préparées comme sa route les prépare. */
	private function customers(Producer $eProducer, bool $forCollective): \Collection {

		WalletLib::fillByProducer($eProducer);

		return SubscriptionPaymentLib::getCustomersByProducer($eProducer, $forCollective);

	}

	/** Les groupes d'un mode de l'onglet, préparés comme sa route les prépare. */
	private function groups(Producer $eProducer, string $mode): array {

		WalletLib::fillByProducer($eProducer);

		return SubscriptionPaymentLib::getModesByProducer($eProducer, FALSE)[$mode]['groups'] ?? [];

	}

	/** Une dérogation posée par la route du panneau, au nom du producteur. */
	private function derogate(Subscription $eSubscription, string $paymentMode, string $invoicing): void {

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => $paymentMode, 'invoicing' => $invoicing]),
			'témoin : la dérogation est refusée'
		);

	}

	/** Les ventes de la distribution créées puis la seule livrée. */
	private function deliver(Producer $eProducer, Distribution $eDistribution): \selling\Sale {

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->salesOn($eDistribution)->first();
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		return $eSale;

	}

	private function salesOn(Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'customer'])
			->whereShopDate($eDistribution['shopDate'])
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/** Les échéances de la souscription, dans l'ordre de leurs dates. */
	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'paidAt'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** L'identifiant de la fiche de l'adhérent chez le producteur, qui porte la cagnotte et les ventes. */
	private function customerProducer(Subscription $eSubscription): int {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer']['id'];

	}

	/**
	 * Une vente réglée. Écrite en direct : le règlement n'est pas ce que ce test éprouve, seulement
	 * l'état qu'il laisse, et `paymentStatus` est la colonne que lit ce qui est à demander.
	 */
	private function pay(\selling\Sale $eSale): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);
	}

	/**
	 * La facture des ventes d'un adhérent, émise sauf statut contraire, par la route que le bouton de l'écran de facturation
	 * poste. La fiche légale est écrite en direct et non par `build()` : elle n'est pas ce que le test
	 * éprouve, et la facture ne veut que les trois colonnes que lit `isLegalInfo()`.
	 */
	private function invoice(\Collection $cSale, int $customer, string $status = \selling\Invoice::CONFIRMED): void {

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

	}

	/**
	 * Un crédit de cagnotte noté à la main. Sans le panneau du crédit ni `build()`, que `WalletCreditTest`
	 * éprouve : le cas ne veut que le solde qu'il laisse.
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
				'description' => 'zzTest règlements',
				'createdAt' => \Clock::datetime()
			]));

		});

	}

	/**
	 * L'absence écrite sur la seule ligne d'engagement, reportée sur `$eDistributionHost` ou sans
	 * report. Sans le geste (`SubscriptionDistributionLib::absent()`), qui jugerait aussi le délai de
	 * prévenance et les ventes : le reste à venir ne lit que la ligne, comme `WalletCoverageTest::absent()`.
	 */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistribution::model()->select(['status', 'postponedTo'])->update($eSubscriptionDistribution);

	}

}
?>
