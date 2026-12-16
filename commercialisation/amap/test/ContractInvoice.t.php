<?php
namespace amap;

/**
 * Facturer un contrat d'AMAP : le geste « Facturer » de la fiche, qui ouvre l'écran de facturation
 * de `selling` borné aux souscriptions en mode facture et à une période du rythme.
 *
 * Ce qui s'y prouve :
 * 1. au mois, l'écran ne propose que les ventes livrées dans le mois choisi ;
 * 2. une dérogation « à la distribution » ou « par un échéancier » dans un contrat facturé
 *    sort de l'écran, une dérogation « par facture » dans un contrat réglé à la distribution y entre ;
 * 3. à chaque livraison, chaque date livrée est une période, l'écran n'y propose que la vente de ce
 *    jour, et sa facture laisse les autres dates à facturer ;
 * 4. un contrat sur facture qui garde des dates en base est facturé au mois, sans aucune échéance,
 *    et les anciennes périodes « à la fin du contrat » et « à chaque échéance » n'ouvrent plus
 *    l'écran ;
 * 5. un adhérent collectif, une vente réglée et une vente déjà facturée ne sont pas proposés ;
 * 6. une distribution déplacée d'un mois à l'autre est facturée dans le mois où elle tombe ;
 * 7. un changement de mode en cours de contrat laisse les factures faites telles quelles, et un
 *    contrat qui passe de l'échéancier à la facture propose les ventes
 *    livrées entre-temps, que le logiciel n'a vues ni réglées ni facturées (règle du 04/10) ;
 * 8. une vente qui mêle deux contrats du même producteur n'est pas proposée (`ContractInvoiceMixed.t.php`) ;
 * 9. le libellé d'une période nomme son mois ou sa date, et le menu « Facturer » groupe les périodes
 *    sous leur rythme, chaque entrée ouvrant l'écran ;
 * 10. l'adresse ne peut pas être forcée : contrat d'une autre structure, période inconnue, collectif.
 *
 * Les ventes se créent et se livrent avant que l'horloge avance au-delà de la saison : la création
 * suit la fenêtre de commande de la date, et la liste des mois s'arrête au mois en cours.
 *
 * Lancement : dev/test package=amap file=ContractInvoice
 */
class ContractInvoiceTest extends SubscriptionFixtureTest {

	public function testMonthlyOffersTheSalesOfTheChosenMonth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		foreach($this->countByMonth($cDistribution) as $month => $count) {

			$cSale = $this->invoiceScreen($eContract, 'monthly-'.$month);

			$this->assertEquals(1, $cSale->count(), 'le mois '.$month.' ne propose pas une ligne pour l\'adhérent');
			$this->assertEquals($count, (int)$cSale->first()['number'], 'le mois '.$month.' ne propose pas ses '.$count.' ventes livrées');
			$this->assertEquals($month, $cSale->first()['month'], 'la ligne du mois '.$month.' porte un autre mois');

		}

	}

	public function testDerogationsDecideWhoIsOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::BY_DELIVERY);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->derogate($eSubscriptionBruno, Subscription::SALE, '');

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$period = 'by-delivery-'.array_key_first($this->deliveryDates($cDistribution));

		$customers = $this->customerIds($this->invoiceScreen($eContract, $period));

		$this->assertTrue(in_array($eSubscriptionAgathe['customerProducer']['id'], $customers, TRUE), 'l\'adhérent qui suit le contrat facturé n\'est pas proposé');
		$this->assertFalse(in_array($eSubscriptionBruno['customerProducer']['id'], $customers, TRUE), 'l\'adhérent en dérogation à la distribution est proposé à la facture');

		// Le cas inverse : un contrat réglé à la distribution, dont un seul adhérent est facturé.
		$this->contractMode($eContract, Contract::SALE, Contract::MONTHLY);
		$this->derogate($eSubscriptionBruno, Subscription::INVOICE, Subscription::BY_DELIVERY);

		$customers = $this->customerIds($this->invoiceScreen($eContract, $period));

		$this->assertEquals([$eSubscriptionBruno['customerProducer']['id']], $customers, 'le contrat réglé à la distribution ne propose pas son seul adhérent facturé, ou en propose d\'autres');

	}

	public function testScheduledSubscriptionsAreNotOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->derogate($eSubscriptionBruno, Subscription::SCHEDULE, '');

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$this->assertEquals([$eSubscriptionAgathe['customerProducer']['id']], $this->customerIds($this->invoiceScreenEachMonth($eContract, $cDistribution)), 'l\'adhérent réglé par l\'échéancier est proposé à la facture, ou celui qui suit le contrat ne l\'est pas');

	}

	public function testFromTheScheduleToInvoiceOffersUnpaidDeliveries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::SCHEDULE, Contract::MONTHLY);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, 'monthly-'.array_key_first($this->countByMonth($cDistribution))), 'GET')[0], 'un contrat réglé par l\'échéancier propose une période à facturer');

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$cSale = $this->invoiceScreenEachMonth($eContract, $cDistribution);

		$this->assertEquals([$eSubscription['customerProducer']['id']], $this->customerIds($cSale), 'le contrat passé à la facture ne propose pas l\'adhérent livré sous l\'échéancier');
		$this->assertEquals($cDistribution->count(), array_sum($cSale->getColumn('number')), 'le contrat passé à la facture ne propose pas toutes les ventes livrées sous l\'échéancier');

	}

	public function testByDeliveryMakesOneInvoicePerDelivery(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::BY_DELIVERY);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Chloé'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$dates = array_keys($this->deliveryDates($cDistribution));
		$periods = ContractLib::getInvoicePeriods($eContract, SubscriptionLib::getInvoicedByContract($eContract));

		$this->assertEquals(array_map(fn(string $date) => 'by-delivery-'.$date, $dates), array_keys($periods), 'à chaque livraison, les périodes ne sont pas les dates livrées');

		[$dateFirst, $dateSecond] = $dates;

		$cSale = $this->invoiceScreen($eContract, 'by-delivery-'.$dateFirst);

		$this->assertEquals(1, $cSale->count(), 'la première livraison ne propose pas une ligne pour l\'adhérent');
		$this->assertEquals(1, (int)$cSale->first()['number'], 'la première livraison propose d\'autres ventes que la sienne');

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $cSale)[0], 'la facture de la première livraison est refusée');

		$this->assertEquals(1, $this->countInvoices($eSubscription['customerProducer']), 'il n\'y a pas une facture pour la livraison facturée');
		$this->assertEquals(0, $this->invoiceScreen($eContract, 'by-delivery-'.$dateFirst)->count(), 'la vente facturée est encore proposée');
		$this->assertEquals(1, array_sum($this->invoiceScreen($eContract, 'by-delivery-'.$dateSecond)->getColumn('number')), 'la livraison suivante n\'est plus à facturer');

	}

	/**
	 * Un contrat resté « à chaque échéance », avec ses dates d'échéance, comme un contrat « à la fin du
	 * contrat » : il est facturé au mois, et sur facture, aucune échéance n'est posée.
	 */
	public function testDatesKeptUnderInvoiceMakeNoDueDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 2));

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);
		$this->tune($eContract, ['paymentDates' => [$dueAt, $eContract['endAt']]]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Damien'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$invoiced = SubscriptionLib::getInvoicedByContract($eContract);

		$this->assertEquals([Contract::MONTHLY], array_keys($invoiced), 'la souscription d\'un contrat qui garde des dates n\'est pas facturée au mois');
		$this->assertEquals(
			array_map(fn(string $month) => 'monthly-'.$month, array_keys($this->countByMonth($cDistribution))),
			array_keys(ContractLib::getInvoicePeriods($eContract, $invoiced)),
			'le menu « Facturer » ne propose pas les mois du contrat'
		);

		$this->assertEquals($cDistribution->count(), array_sum($this->invoiceScreenEachMonth($eContract, $cDistribution)->getColumn('number')), 'les mois ne couvrent pas toutes les ventes livrées');

		foreach(['by-payment-'.$dueAt, 'by-payment-'.$eContract['endAt'], 'at-end'] as $period) {
			$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, $period), 'GET')[0], 'l\'ancienne période '.$period.' ouvre encore l\'écran');
		}

		$eContractSheet = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

		ContractLib::prepareSettings($eContractSheet);
		ContractLib::fillScheduleDates($eContractSheet);

		$this->assertEquals(NULL, $eContractSheet['scheduleDates'], 'la fiche d\'un contrat sur facture nomme des échéances');

	}

	public function testCollectivePaidAndInvoicedSalesAreLeftOut(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eSubscriptionCollective = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Émile'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionPaid = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution);

		// La fiche est une ligne du producteur, qui la lit et l'écrit
		$eCustomerCollective = $this->inStructure($this->structureProducerOf($eSubscriptionCollective), function() use($eSubscriptionCollective) {

			$eCustomerCollective = \selling\CustomerLib::getById($eSubscriptionCollective['customerProducer']['id']);
			$eCustomerCollective['destination'] = \selling\Customer::COLLECTIVE;

			// Sans `build()`, qui ne jugerait que l'appartenance de la constante à son enum : le décor veut
			// une fiche collective, pas le formulaire de la fiche.
			\selling\CustomerLib::update($eCustomerCollective, ['destination']);

			return $eCustomerCollective;

		});

		$cSale = $this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$eSalePaid = $cSale->find(fn(\selling\Sale $eSale) => $eSale['customer']->is($eSubscriptionPaid['customerProducer']))->first();

		// Écrite en direct, comme `SaleCancelTest::pay()` : le règlement n'est pas ce que ce test
		// éprouve, seulement l'état qu'il laisse, que lit la sélection de la facturation.
		\selling\Sale::model()->update($eSalePaid, ['paymentStatus' => \selling\Sale::PAID]);

		$cSaleOffered = $this->invoiceScreenEachMonth($eContract, $cDistribution);

		$this->assertFalse(in_array($eCustomerCollective['id'], $this->customerIds($cSaleOffered), TRUE), 'un adhérent collectif est proposé à la facture');
		$this->assertFalse(in_array($eSalePaid['id'], $this->saleIds($cSaleOffered), TRUE), 'une vente réglée est proposée à la facture');
		$this->assertEquals($cDistribution->count() - 1, count($this->saleIds($cSaleOffered)), 'les autres ventes de l\'adhérent qui a réglé une fois ne sont pas proposées');

	}

	public function testAMovedDistributionIsInvoicedInItsNewMonth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		// La dernière distribution d'un mois, poussée au début du mois suivant, avant d'être livrée : un
		// déplacement refuse une date dont une vente est déjà livrée.
		$eDistributionMoved = $this->lastOfFirstMonth($cDistribution);
		$monthBefore = substr($this->getDeliveryDate($eDistributionMoved), 0, 7);
		$dayAfter = new \DateTimeImmutable($monthBefore.'-01')->modify('+1 month');

		// Un premier du mois qui tombe un jeudi porte déjà une date de la saison, qu'un déplacement
		// refuse (`Distribution::deliveryDate.free`) : le lendemain reste dans le mois suivant.
		if((int)$dayAfter->format('N') === self::WEEKDAY) {
			$dayAfter = $dayAfter->modify('+1 day');
		}

		$dayAfter = $dayAfter->format('Y-m-d');

		$eProducer = $this->producer($eContract);

		SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistributionMoved['id']));

		$fw = new \FailWatch();

		$eDistributionRead = DistributionLib::getById($eDistributionMoved['id']);
		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($eStructureAmap), $dayAfter);

		$fw->validate(onOk: fn() => DistributionLib::updateShopDate($eDistributionRead), onKo: fn(\FailWatch $fw) => throw new \Exception('déplacement refusé : '.json_encode($fw->get())));

		$this->deliverAll($eContract, DistributionLib::getByAmap($eStructureAmap));
		$this->afterLast($cDistribution);

		$countByMonth = $this->countByMonth(DistributionLib::getByAmap($eStructureAmap));

		$this->assertEquals($countByMonth[$monthBefore], array_sum($this->invoiceScreen($eContract, 'monthly-'.$monthBefore)->getColumn('number')), 'la distribution déplacée est encore facturée dans son ancien mois');
		$this->assertEquals($countByMonth[substr($dayAfter, 0, 7)], array_sum($this->invoiceScreen($eContract, 'monthly-'.substr($dayAfter, 0, 7))->getColumn('number')), 'la distribution déplacée n\'est pas facturée dans son nouveau mois');

	}

	public function testAModeChangeLeavesInvoicesAsTheyAre(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		[$monthFirst, $monthSecond] = array_keys($this->countByMonth($cDistribution));

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $this->invoiceScreen($eContract, 'monthly-'.$monthFirst))[0], 'la facture du premier mois est refusée');

		$cInvoiceBefore = $this->invoices($eSubscription['customerProducer']);

		$this->derogate($eSubscription, Subscription::SALE, '');

		$this->assertEquals($cInvoiceBefore->getArrayCopy(), $this->invoices($eSubscription['customerProducer'])->getArrayCopy(), 'le changement de mode a touché une facture faite');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, 'monthly-'.$monthSecond), 'GET')[0], 'un contrat sans adhérent facturé propose encore une période');

	}

	public function testAMixedSaleIsNotOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		// Un second contrat du même producteur, réglé à la distribution, sur la même saison : le même
		// adhérent y souscrit, et chaque date lui fait une seule vente qui porte les deux lignes.
		$eContractSecond = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);
		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eProductSecond = $this->product(2.0);

		$this->offer($eCatalog, $eProductSecond);
		$this->line($eContractSecond, $eProductSecond, $eCatalog);
		$this->open($eContractSecond);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContractSecond, $eCustomer, $eProductSecond, $ePoint, $cDistribution);

		$cSale = $this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$eSaleMixed = $cSale->first();

		$this->assertEquals(2, \selling\Item::model()->whereSale($eSaleMixed)->count(), 'la vente du décor ne mêle pas les deux contrats, le test ne prouve rien');

		// Chaque vente d'Agathe porte aussi la ligne du second contrat, réglée à la distribution : la
		// facture du premier l'emporterait, l'écran n'en propose donc aucune.
		$cSaleOffered = $this->invoiceScreenEachMonth($eContract, $cDistribution);

		$this->assertFalse(in_array($eSaleMixed['id'], $this->saleIds($cSaleOffered), TRUE), 'la vente qui mêle deux contrats est proposée');
		$this->assertEquals([], $this->saleIds($cSaleOffered), 'l\'écran propose une vente qui porte la ligne du second contrat');

		// Le second contrat, réglé à la distribution, n'a aucune période à proposer, même pour l'adhérent
		// dont la vente vient d'être proposée par le premier.
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContractSecond, 'monthly-'.array_key_first($this->countByMonth($cDistribution))), 'GET')[0], 'le contrat réglé à la distribution propose une facture');
		$this->assertEquals(Contract::SALE, SubscriptionLib::getPaymentMode(SubscriptionLib::getById($eSubscriptionSecond['id']))[0], 'la souscription du second contrat n\'est plus réglée à la distribution');

	}

	public function testAPeriodLabelNamesItsMonthOrItsDate(): void {

		$this->assertEquals(
			'Octobre 2026',
			ContractUi::getInvoicePeriod(['invoicing' => Contract::MONTHLY, 'month' => '2026-10', 'start' => '2026-10-01', 'end' => '2026-10-31']),
			'au mois, la période ne porte pas le nom de son mois'
		);

		$this->assertEquals(
			'Distribution du 22 octobre 2026',
			ContractUi::getInvoicePeriod(['invoicing' => Contract::BY_DELIVERY, 'date' => '2026-10-22', 'start' => '2026-10-22', 'end' => '2026-10-22']),
			'à chaque distribution, la période ne nomme pas sa date'
		);

	}

	public function testTheMenuGroupsPeriodsByRhythm(): void {

		$eContract = new Contract([
			'id' => 1,
			'producer' => new Producer(['producer' => new \structure\Structure(['id' => 2])]),
			'invoicePeriods' => [
				'by-delivery-2026-10-22' => ['invoicing' => Contract::BY_DELIVERY, 'date' => '2026-10-22', 'start' => '2026-10-22', 'end' => '2026-10-22'],
				'monthly-2026-10' => ['invoicing' => Contract::MONTHLY, 'month' => '2026-10', 'start' => '2026-10-01', 'end' => '2026-10-31'],
			],
			'invoiceMixed' => 0
		]);

		$menu = new \ReflectionMethod(ContractUi::class, 'getInvoiceMenu')->invoke(NULL, $eContract);

		$this->assertTrue(str_contains($menu, 'href="/selling/invoice:createMonthly?structure=2&contract=1&period=by-delivery-2026-10-22"'), 'une entrée n\'ouvre pas directement l\'écran de facturation sur sa période');

		foreach(array_keys($eContract['invoicePeriods']) as $period) {
			$this->assertTrue(str_contains($menu, 'href="'.ContractUi::urlInvoice($eContract, $period).'"'), 'le menu ne propose pas la période '.$period);
		}

	}

	public function testTheAddressCannotBeForced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->afterLast($cDistribution);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, 'monthly-2001-01'), 'GET')[0], 'une période hors de la liste ouvre l\'écran');

		$input = ['structure' => $eStructureAmap['id']] + $this->screenInput($eContract, 'monthly-'.array_key_first($this->countByMonth($cDistribution)));

		$this->connect(self::USER);

		$this->assertTrue($this->executePage('selling/invoice:createMonthly', $input, 'GET')[0] !== \ViewAction::class, 'le collectif ouvre la facturation du contrat d\'un producteur');

	}

	/**
	 * La section « Sur facture » de l'onglet Règlements range par mois les livraisons des
	 * souscriptions facturées : les paniers livrés, leur montant et la facture, « À facturer » tant
	 * qu'elle n'est pas faite. Elle fait paraître l'onglet, et une dérogation qui sort le dernier
	 * adhérent de la facture le retire.
	 */
	public function testThePaymentsTabListsTheInvoicedDeliveries(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$cSale = $this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$eProducer = $this->producer($eContract);
		$countByMonth = $this->countByMonth($cDistribution);
		$monthFirst = array_key_first($countByMonth);

		$this->assertTrue(SaleLib::hasSubscriptionsInvoiced($eProducer), 'une souscription qui suit son contrat sur facture ne compte pas');

		$rows = SaleLib::getInvoicedByProducer($eProducer);

		$this->assertEquals(array_keys($countByMonth), array_column($rows, 'month'), 'la section n\'a pas une ligne par mois livré');
		$this->assertEquals(array_values($countByMonth), array_column($rows, 'baskets'), 'une ligne ne compte pas les paniers livrés dans son mois');
		$this->assertEquals(
			round(array_sum(\selling\Item::model()->whereSubscription($eSubscription)->whereStatus(\selling\Sale::DELIVERED)->getColumn('netPriceIncludingVat')), 2),
			round(array_sum(array_column($rows, 'amount')), 2),
			'les montants des lignes ne font pas celui des paniers livrés'
		);
		$this->assertEquals([Contract::MONTHLY], array_values(array_unique(array_column($rows, 'invoicing'))), 'une ligne ne porte pas le rythme de la souscription');
		$this->assertTrue(array_all($rows, fn(array $row) => $row['eInvoice']->empty()), 'une ligne porte une facture avant la facturation');

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $this->invoiceScreen($eContract, 'monthly-'.$monthFirst))[0], 'la facture du premier mois est refusée');

		$rows = SaleLib::getInvoicedByProducer($eProducer);

		$this->assertTrue($rows[0]['eInvoice']->notEmpty(), 'la ligne du premier mois ne porte pas sa facture');
		$this->assertEquals($this->invoices($eSubscription['customerProducer'])->first()['id'], $rows[0]['eInvoice']['id'], 'la ligne du premier mois porte une autre facture');
		$this->assertTrue(array_all(array_slice($rows, 1), fn(array $row) => $row['eInvoice']->empty()), 'un mois non facturé porte une facture');

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/reglements';

		$html = $this->renderView($path, 'amap/index', '/ferme/{id}/amap/{amap}/reglements');

		$this->assertTrue(str_contains($html, 'href="'.\selling\InvoiceUi::url($rows[0]['eInvoice']).'"'), 'la facture du premier mois ne s\'ouvre pas depuis sa ligne');

		$this->derogate($eSubscription, Subscription::SALE, '');

		$this->connect($this->userProducer);

		$this->assertFalse(SaleLib::hasSubscriptionsInvoiced($eProducer), 'une dérogation à la distribution compte encore sur facture');

		$this->derogate($eSubscription, Subscription::INVOICE, Contract::MONTHLY);

		$this->assertTrue(SaleLib::hasSubscriptionsInvoiced($eProducer), 'une dérogation sur facture ne compte pas');

	}

	/**
	 * Le montant d'une ligne de la section « Sur facture » est celui que la facture porte, toutes
	 * taxes comprises et remise déduite, et non la somme des prix des lignes de vente, qui ignorent la
	 * remise de l'adhérent et suivent le mode de taxe de la vente.
	 *
	 * Une vente hors taxes ne se fabrique pas ici : une date d'AMAP est une date pour particuliers, et
	 * `selling` y refuse la vente d'un client professionnel (`Sale::shopDate.type`). L'écart entre le
	 * prix et le montant facturé vient donc de la remise, qu'un producteur assujetti pose sur la fiche
	 * de son client.
	 */
	public function testThePaymentsTabShowsTheInvoiceAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		// Écrite en direct et non par `build()`, qui garde la bascule de TVA d'une structure pour en
		// tirer les conséquences : le décor veut un producteur assujetti dès le départ, sans bascule.
		\structure\Configuration::model()
			->whereStructure($this->getStructure($this->structureFirst))
			->update(['hasVat' => TRUE]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		// Écrite en direct et non par `build()`, qui ne vérifierait que la borne de la remise : 10 y
		// entre, et le décor veut la fiche du client chez le producteur, pas son formulaire. La fiche est une
		// ligne du producteur, qui l'écrit.
		$this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\Customer::model()->update($eSubscription['customerProducer'], ['discount' => 10]));

		$cSale = $this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		$this->assertEquals([10], array_values(array_unique($cSale->getColumn('discountPercent'))), 'les ventes du décor ne portent pas la remise de l\'adhérent');

		$cItem = \selling\Item::model()
			->select(['price', 'netPriceIncludingVat'])
			->whereSubscription($eSubscription)
			->whereStatus(\selling\Sale::DELIVERED)
			->getCollection();

		$eProducer = $this->producer($eContract);
		$rows = SaleLib::getInvoicedByProducer($eProducer);

		$this->assertEquals(round($cItem->sum('netPriceIncludingVat'), 2), round(array_sum(array_column($rows, 'amount')), 2), 'la section additionne les prix des lignes au lieu des montants facturés');

		$monthFirst = array_key_first($this->countByMonth($cDistribution));

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $this->invoiceScreen($eContract, 'monthly-'.$monthFirst))[0], 'la facture du premier mois est refusée');

		$rows = SaleLib::getInvoicedByProducer($eProducer);

		$eInvoice = \selling\Invoice::model()
			->select(['priceIncludingVat'])
			->whereId($rows[0]['eInvoice']['id'])
			->get();

		$this->assertEquals($eInvoice['priceIncludingVat'], $rows[0]['amount'], 'la ligne du premier mois ne porte pas le montant de sa facture');

	}

	/**
	 * La scène des souscriptions, dont la structure productrice a l'identité légale qu'une facture
	 * exige (`Structure::validateLegalInfo()`) : l'écran de facturation la demande avant toute vente.
	 */
	private function invoiceScene(): array {

		$scene = $this->scene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		// Écrite en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, et
		// le décor veut seulement les trois colonnes que lit `isLegalInfo()`, que la transaction de la
		// méthode défait.
		\structure\Structure::model()->update($eStructureProducer, [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		return $scene;

	}

	/** Le mode et le rythme posés sur le contrat comme le reste du produit, par le Lib. */
	private function contractMode(Contract $eContract, string $paymentMode, string $invoicing): void {

		$eContract['paymentMode'] = $paymentMode;
		$eContract['invoicing'] = $invoicing;

		// Sans `build()`, qui vérifierait l'appartenance des deux valeurs à leur enum : le décor veut un
		// état du contrat, pas le formulaire, que `PaymentModeTest::testTheSettingsWriteTheMode()`
		// éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** Une dérogation posée par la route du panneau, au nom du producteur. */
	private function derogate(Subscription $eSubscription, string $paymentMode, string $invoicing): void {

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => $paymentMode, 'invoicing' => $invoicing]),
			'la dérogation est refusée'
		);

	}

	/**
	 * Les ventes de chaque distribution créées puis livrées, par le chemin du produit. Rend les ventes
	 * des adhérents de ce contrat.
	 */
	private function deliverAll(Contract $eContract, \Collection $cDistribution): \Collection {

		$eProducer = $this->producer($eContract);

		foreach($cDistribution as $eDistribution) {

			// Une date déjà servie, comme celle qu'un test crée avant de la déplacer, ne se recrée pas.
			if(\selling\Sale::model()->whereShopDate($eDistribution['shopDate'])->exists() === FALSE) {
				SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
			}

		}

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate('IN', $cDistribution->getColumnCollection('shopDate'))
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		return $cSale;

	}

	/** L'horloge posée dix jours après la dernière distribution : tous les mois de la saison sont écoulés. */
	private function afterLast(\Collection $cDistribution): void {

		$last = max(array_keys($this->deliveryDates($cDistribution)));

		$this->setClock(new \DateTimeImmutable($last)->modify('+10 days')->format('Y-m-d').' 10:00:00');

	}

	/** Les dates de livraison, en clé, avec leur distribution. */
	private function deliveryDates(\Collection $cDistribution): array {

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[$this->getDeliveryDate($eDistribution)] = $eDistribution;
		}

		ksort($dates);

		return $dates;

	}

	/** Le nombre de distributions par mois de livraison, dans l'ordre des mois. */
	private function countByMonth(\Collection $cDistribution): array {

		$countByMonth = [];

		foreach(array_keys($this->deliveryDates($cDistribution)) as $date) {
			$month = substr($date, 0, 7);
			$countByMonth[$month] = ($countByMonth[$month] ?? 0) + 1;
		}

		ksort($countByMonth);

		return $countByMonth;

	}

	private function lastOfFirstMonth(\Collection $cDistribution): Distribution {

		$monthFirst = array_key_first($this->countByMonth($cDistribution));
		$eDistributionLast = new Distribution();

		foreach($this->deliveryDates($cDistribution) as $date => $eDistribution) {
			if(substr($date, 0, 7) === $monthFirst) {
				$eDistributionLast = $eDistribution;
			}
		}

		return $eDistributionLast;

	}

	private function screenInput(Contract $eContract, string $period): array {

		return [
			'structure' => $this->producer($eContract)['producer']['id'],
			'contract' => $eContract['id'],
			'period' => $period
		];

	}

	/** Les lignes de l'écran de facturation, ouvert par l'adresse d'une entrée du menu « Facturer ». */
	private function invoiceScreen(Contract $eContract, string $period): \Collection {

		$this->connect($this->userProducer);

		$action = $this->executePageAction('selling/invoice:createMonthly', $this->screenInput($eContract, $period), 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran de facturation ne s\'ouvre pas sur '.$period.' ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cSale;

	}

	/** Les lignes de l'écran de facturation de chaque mois de la saison, mises bout à bout. */
	private function invoiceScreenEachMonth(Contract $eContract, \Collection $cDistribution): \Collection {

		$cSale = new \Collection();

		foreach(array_keys($this->countByMonth($cDistribution)) as $month) {
			$cSale->mergeCollection($this->invoiceScreen($eContract, 'monthly-'.$month));
		}

		return $cSale;

	}

	/** Les factures des lignes proposées, en brouillon, par la route que le bouton de l'écran poste. */
	private function createInvoices(Contract $eContract, \Collection $cSale): array {

		return $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->producer($eContract)['producer']['id'],
			'sales' => $cSale->getColumn('list'),
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => \selling\Invoice::DRAFT
		]);

	}

	private function invoices(\selling\Customer $eCustomer): \Collection {

		return \selling\Invoice::model()
			->select(['id', 'sales', 'priceIncludingVat'])
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function countInvoices(\selling\Customer $eCustomer): int {
		return \selling\Invoice::model()->whereCustomer($eCustomer)->count();
	}

	/** Les clients proposés, une fois chacun : les lignes de plusieurs mois en portent un par mois livré. */
	private function customerIds(\Collection $cSale): array {

		$ids = [];

		foreach($cSale as $eLine) {
			$ids[$eLine['customer']['id']] = $eLine['customer']['id'];
		}

		return array_values($ids);

	}

	private function saleIds(\Collection $cSale): array {

		$ids = [];

		foreach($cSale as $eLine) {
			foreach(explode(',', $eLine['list']) as $id) {
				$ids[] = (int)$id;
			}
		}

		return $ids;

	}

}
?>
