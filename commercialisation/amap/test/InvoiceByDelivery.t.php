<?php
namespace amap;

/**
 * La facture d'un contrat d'AMAP chaque mois ou à chaque livraison : les deux rythmes qu'un
 * producteur pose, le refus des deux anciens, et l'adresse de l'écran de facturation.
 *
 * Ce qui s'y prouve :
 * 1. à chaque livraison, chaque date livrée est une période, et ni une date à venir ni une date que
 *    personne ne reçoit (de poids nul) n'en est une ;
 *    l'écran d'une période propose une ligne par client avec la seule vente de sa date, la création
 *    fait une facture par client, et la période facturée quitte le menu « Facturer » ;
 * 2. une dérogation à la livraison sur un contrat au mois a ses périodes par date et l'autre
 *    souscription garde les mois, et l'inverse sur un contrat à la livraison ;
 * 3. les anciennes périodes « à la fin du contrat » et « à chaque échéance » n'ouvrent plus l'écran ;
 * 4. `build()` refuse les deux anciens rythmes, que le modèle ne déclare plus, sur le contrat sous
 *    tout mode, sur la dérogation et sur un élément neuf ;
 * 5. une souscription signée sur facture, au mois ou à la livraison, ne reçoit aucune échéance ;
 * 6. la période de l'adresse n'est qu'une clé de la liste : une date d'un autre contrat, une date à
 *    venir et une clé forgée n'ouvrent pas l'écran, et une période facturée n'a plus rien à facturer.
 *
 * Les ventes sont créées et livrées avant que l'horloge avance : leur création suit la fenêtre de
 * commande de leur date, et les périodes s'arrêtent à aujourd'hui.
 *
 * Lancement : dev/test package=amap file=InvoiceByDelivery
 */
class InvoiceByDeliveryTest extends SubscriptionFixtureTest {

	/** « À la fin du contrat » et « à chaque échéance », que le modèle ne déclare plus, en clair. */
	const FORMER_RHYTHMS = ['at-end', 'by-payment'];

	public function testEachDeliveredDateIsAPeriodInvoicedPerCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::BY_DELIVERY);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		[$dateFirst, $dateSecond, $dateNext] = $this->firstDates($cDistribution, 3);

		$cSale = $this->deliverAll($eContract, $this->firstDistributions($cDistribution, 2));

		// Le lendemain de la deuxième livraison : la troisième date, servie à tous, est encore à venir.
		$this->setClock(new \DateTimeImmutable($dateSecond)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		[$invoiced, $periods] = $this->periods($eContract);

		$this->assertTrue(array_key_exists($dateNext, $invoiced[Contract::BY_DELIVERY][$eSubscriptionAgathe['id']]['served']), 'la troisième date n\'est pas servie à Agathe, le test ne prouve rien');
		$this->assertEquals(['by-delivery-'.$dateFirst, 'by-delivery-'.$dateSecond], array_keys($periods), 'les périodes ne sont pas les deux dates livrées, ou proposent la date à venir');
		$this->assertEquals(['invoicing' => Contract::BY_DELIVERY, 'start' => $dateFirst, 'end' => $dateFirst, 'date' => $dateFirst], $periods['by-delivery-'.$dateFirst], 'la période ne couvre pas sa seule date');

		$customers = [$eSubscriptionAgathe['customerProducer']['id'], $eSubscriptionBruno['customerProducer']['id']];
		$salesFirst = $this->salesOn($cSale, $cDistribution, $dateFirst);

		$cLine = $this->invoiceScreen($eContract, 'by-delivery-'.$dateFirst);

		$this->assertEquals($this->sorted($customers), $this->sorted($this->customerIds($cLine)), 'l\'écran ne propose pas une ligne pour chacun des deux adhérents');
		$this->assertEquals(count($customers), $cLine->count(), 'l\'écran propose plus d\'une ligne par client');
		$this->assertEquals($this->sorted(array_values($salesFirst)), $this->sorted($this->saleIds($cLine)), 'l\'écran ne propose pas les seules ventes de la date');

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $cLine)[0], 'la facture de la livraison est refusée');

		foreach([$eSubscriptionAgathe, $eSubscriptionBruno] as $eSubscription) {

			$cInvoice = $this->invoices($eSubscription['customerProducer']);
			$customer = $eSubscription['customerProducer']['id'];

			$this->assertEquals(1, $cInvoice->count(), 'le client '.$customer.' n\'a pas une facture');
			$this->assertEquals([$salesFirst[$customer]], array_map(intval(...), $cInvoice->first()['sales']), 'la facture du client '.$customer.' ne porte pas la seule vente de la date');

		}

		[$invoiced, $periods] = $this->periods($eContract);

		$this->assertEquals(['by-delivery-'.$dateSecond], array_keys(SaleLib::getInvoicePeriodsWithSales($this->getStructure($this->structureFirst), $invoiced, $periods)), 'le menu propose encore la date facturée, ou plus la suivante');

	}

	/**
	 * Une date d'une commande par date sans case pèse zéro (`SubscriptionDistributionLib::fillServedBySubscriptions()`) :
	 * servie à personne d'autre, elle n'est pas une période, et celle qu'une autre souscription reçoit l'est.
	 */
	public function testADateOfZeroWeightIsNoPeriod(): void {

		$this->setClock('2026-03-31 10:00:00');

		$eContract = new Contract(['startAt' => '2026-03-01', 'endAt' => '2026-03-31']);

		$cSubscription = new \Collection([
			1 => new Subscription(['id' => 1, 'served' => ['2026-03-05' => 0.0, '2026-03-12' => 12.5, '2026-03-19' => 0.0]]),
			2 => new Subscription(['id' => 2, 'served' => ['2026-03-05' => 0.0, '2026-03-19' => 8.0]])
		]);

		$periods = ContractLib::getInvoicePeriods($eContract, [Contract::BY_DELIVERY => $cSubscription]);

		$this->assertEquals(['by-delivery-2026-03-12', 'by-delivery-2026-03-19'], array_keys($periods), 'une date que personne ne reçoit est proposée, ou une date reçue par une seule souscription ne l\'est pas');

	}

	public function testADerogationByDeliveryOnAMonthlyContract(): void {
		$this->assertDerogationRhythm(Contract::MONTHLY, Subscription::BY_DELIVERY);
	}

	public function testAMonthlyDerogationOnAContractByDelivery(): void {
		$this->assertDerogationRhythm(Contract::BY_DELIVERY, Subscription::MONTHLY);
	}

	/**
	 * Agathe suit le contrat au rythme `$invoicingContract`, Bruno déroge à `$invoicingDerogation` :
	 * chacun est facturé sur les périodes de son rythme, et sur elles seules.
	 */
	private function assertDerogationRhythm(string $invoicingContract, string $invoicingDerogation): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, $invoicingContract);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->derogate($eSubscriptionBruno, Subscription::INVOICE, $invoicingDerogation);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		[$invoiced, $periods] = $this->periods($eContract);

		$this->assertEquals([$eSubscriptionAgathe['id']], $invoiced[$invoicingContract]->getIds(), 'Agathe ne suit pas le rythme du contrat');
		$this->assertEquals([$eSubscriptionBruno['id']], $invoiced[$invoicingDerogation]->getIds(), 'Bruno ne suit pas le rythme de sa dérogation');

		$dates = array_keys($this->deliveryDates($cDistribution));
		$months = array_keys($this->countByMonth($cDistribution));

		$this->assertEquals(
			$this->sorted([...array_map(fn(string $month) => 'monthly-'.$month, $months), ...array_map(fn(string $date) => 'by-delivery-'.$date, $dates)]),
			$this->sorted(array_keys($periods)),
			'les périodes ne sont pas les mois et les dates livrées'
		);

		$eSubscriptionMonthly = ($invoicingContract === Contract::MONTHLY) ? $eSubscriptionAgathe : $eSubscriptionBruno;
		$eSubscriptionByDelivery = ($invoicingContract === Contract::MONTHLY) ? $eSubscriptionBruno : $eSubscriptionAgathe;

		$this->assertEquals([$eSubscriptionMonthly['customerProducer']['id']], $this->customerIds($this->invoiceScreen($eContract, 'monthly-'.$months[0])), 'le mois ne propose pas le seul adhérent facturé au mois');
		$this->assertEquals([$eSubscriptionByDelivery['customerProducer']['id']], $this->customerIds($this->invoiceScreen($eContract, 'by-delivery-'.$dates[0])), 'la livraison ne propose pas le seul adhérent facturé à la livraison');

	}

	public function testTheFormerPeriodsDoNotOpenTheScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $cDistribution);
		$this->afterLast($cDistribution);

		[, $periods] = $this->periods($eContract);

		$this->assertEquals(
			array_map(fn(string $month) => 'monthly-'.$month, array_keys($this->countByMonth($cDistribution))),
			array_keys($periods),
			'témoin : les périodes ne sont pas les mois livrés, le test ne prouve rien'
		);

		$this->connect($this->userProducer);

		// Les clés des périodes « à la fin du contrat » et « à chaque échéance », que le modèle ne
		// déclare plus, en clair.
		foreach(['at-end', 'by-payment-'.$eContract['endAt']] as $period) {
			$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, $period), 'GET')[0], 'l\'ancienne période '.$period.' ouvre l\'écran');
		}

	}

	public function testTheFormerRhythmsAreRefusedByTheModel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		// Les trois routes qui écrivent le rythme du contrat le construisent par ces deux listes, le mode
		// juste avant lui : le test construit les deux mêmes propriétés dans le même ordre.
		$this->assertTrue(in_array('invoicing', ContractLib::getPropertiesPayment(), TRUE), 'la marche du règlement et les Paramètres ne construisent plus le rythme');
		$this->assertTrue(in_array('invoicing', ContractLib::getPropertiesUpdate(), TRUE), 'la mise à jour du contrat ne construit plus le rythme');

		foreach([Contract::INVOICE, Contract::SALE, Contract::SCHEDULE] as $paymentMode) {

			foreach(self::FORMER_RHYTHMS as $invoicing) {
				$this->assertEquals(['Contract::invoicing.check'], $this->contractRefused($eContract, $paymentMode, $invoicing), 'le contrat au mois passe à '.$invoicing.' sous '.$paymentMode);
			}

			foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {
				$this->assertEquals([], $this->contractRefused($eContract, $paymentMode, $invoicing), 'témoin : le contrat refuse '.$invoicing.' sous '.$paymentMode);
			}

		}

		$eContractNew = ContractLib::getNew($this->producer($eContract));

		foreach(self::FORMER_RHYTHMS as $invoicing) {

			$fw = new \FailWatch();

			$eContractNew->build(['invoicing'], ['invoicing' => $invoicing]);

			$this->assertEquals(['Contract::invoicing.check'], $this->failsOf($fw, 'Contract::invoicing'), 'un contrat neuf reçoit '.$invoicing);

		}

		// La dérogation, par la route du panneau.
		$this->connect(self::USER);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		foreach(self::FORMER_RHYTHMS as $invoicing) {
			$this->assertEquals([\FailAction::class, 'Subscription::invoicing.check'], $this->derogation($eSubscription, Subscription::INVOICE, $invoicing), 'une dérogation '.$invoicing.' est posée');
		}

		$this->assertEquals([NULL, NULL], $this->derogationRead($eSubscription), 'un refus a écrit la dérogation');

		$this->assertEquals([\ReloadAction::class, NULL], $this->derogation($eSubscription, Subscription::INVOICE, Subscription::BY_DELIVERY), 'témoin : la dérogation à la livraison est refusée');

		$eSubscriptionNew = new Subscription(['contract' => $eContract]);

		foreach(self::FORMER_RHYTHMS as $invoicing) {

			$fw = new \FailWatch();

			$eSubscriptionNew->build(['paymentMode', 'invoicing'], ['paymentMode' => Subscription::INVOICE, 'invoicing' => $invoicing]);

			$this->assertEquals(['Subscription::invoicing.check'], $this->failsOf($fw, 'Subscription::invoicing'), 'une souscription neuve reçoit '.$invoicing);

		}

	}

	public function testSigningOnInvoiceCreatesNoPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$eSubscriptionSale = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertTrue(SubscriptionPayment::model()->whereSubscription($eSubscriptionSale)->exists(), 'témoin : la signature à chaque distribution ne pose aucune échéance, le test ne prouve rien');

		foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {

			$this->contractMode($eContract, Contract::INVOICE, $invoicing);

			$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno '.$invoicing), $eProduct, $ePoint, $cDistribution);

			$this->assertEquals(0, SubscriptionPayment::model()->whereSubscription($eSubscription)->count(), 'la signature sur facture '.$invoicing.' pose une échéance');

		}

	}

	public function testThePeriodIsAKeyOfTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->invoiceScene();

		$this->contractMode($eContract, Contract::INVOICE, Contract::BY_DELIVERY);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->contractMode($eContractOther, Contract::INVOICE, Contract::BY_DELIVERY);

		[$dateFirst, $dateSecond, $dateNext] = $this->firstDates($cDistribution, 3);

		// Agathe n'est pas servie à la deuxième date de ce contrat, que Bruno reçoit sur l'autre : chacun
		// sur sa propre vente, un adhérent des deux contrats mêlant leurs lignes dans une seule.
		$distributionSecond = $this->nth($cDistribution, 1)['id'];

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$distributionSecond])));
		$this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->deliverAll($eContract, $this->firstDistributions($cDistribution, 2));

		$this->setClock(new \DateTimeImmutable($dateSecond)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(['by-delivery-'.$dateFirst], array_keys($this->periods($eContract)[1]), 'les périodes du contrat ne sont pas sa seule date livrée');
		$this->assertTrue(array_key_exists('by-delivery-'.$dateSecond, $this->periods($eContractOther)[1]), 'témoin : l\'autre contrat n\'a pas la deuxième date, le test ne prouve rien');

		$this->connect($this->userProducer);

		foreach([
			'by-delivery-'.$dateSecond => 'la date de l\'autre contrat',
			'by-delivery-'.$dateNext => 'la date à venir',
			'by-delivery-2020-01-01' => 'une date forgée',
			'by-delivery-x' => 'une clé forgée',
			'monthly-'.substr($dateFirst, 0, 7) => 'le mois d\'un contrat à la livraison'
		] as $period => $case) {
			$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/invoice:createMonthly', $this->screenInput($eContract, $period), 'GET')[0], $case.' ouvre l\'écran ('.$period.')');
		}

		$cLine = $this->invoiceScreen($eContract, 'by-delivery-'.$dateFirst);

		$this->assertEquals(\RedirectAction::class, $this->createInvoices($eContract, $cLine)[0], 'la facture de la livraison est refusée');

		$this->assertEquals(0, $this->invoiceScreen($eContract, 'by-delivery-'.$dateFirst)->count(), 'la période facturée propose encore une vente');
		$this->assertEquals(\FailAction::class, $this->createInvoices($eContract, $cLine)[0], 'la même vente est facturée une seconde fois');
		$this->assertEquals(1, $this->invoices($eSubscriptionAgathe['customerProducer'])->count(), 'une seconde facture de la même période est créée');

	}

	/**
	 * La scène des souscriptions, dont la structure productrice a l'identité légale qu'une facture
	 * exige (`Structure::validateLegalInfo()`) : l'écran de facturation la demande avant toute vente.
	 */
	private function invoiceScene(): array {

		$scene = $this->scene();

		// Écrite en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, et
		// le décor veut seulement les trois colonnes que lit `isLegalInfo()`, que la transaction de la
		// méthode défait.
		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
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

		// Sans `build()` : le décor veut un état du contrat, pas le formulaire, que
		// `testTheFormerRhythmsAreRefusedUnlessTheRowHoldsThem()` juge à part.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** Une dérogation posée par la route du panneau, au nom du producteur. */
	private function derogate(Subscription $eSubscription, string $paymentMode, string $invoicing): void {

		$this->assertEquals([\ReloadAction::class, NULL], $this->derogation($eSubscription, $paymentMode, $invoicing), 'la dérogation est refusée');

	}

	private function derogation(Subscription $eSubscription, string $paymentMode, string $invoicing): array {

		$this->connect($this->userProducer);

		return $this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => $paymentMode, 'invoicing' => $invoicing]);

	}

	/** Le mode et le rythme que la base porte pour la souscription, sans lecture du contrat. */
	private function derogationRead(Subscription $eSubscription): array {

		$eSubscriptionRead = Subscription::model()
			->select(['paymentMode', 'invoicing'])
			->whereId($eSubscription)
			->get();

		return [$eSubscriptionRead['paymentMode'], $eSubscriptionRead['invoicing']];

	}

	/**
	 * Les refus du rythme `$invoicing` sous le mode `$paymentMode`, construits sur le contrat relu
	 * comme la mise à jour les construit. Rien n'est écrit.
	 */
	private function contractRefused(Contract $eContract, string $paymentMode, string $invoicing): array {

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$fw = new \FailWatch();

		$eContractRead->build(['paymentMode', 'invoicing'], ['paymentMode' => $paymentMode, 'invoicing' => $invoicing], new \PropertyList('update'));

		return $this->failsOf($fw, 'Contract::invoicing');

	}

	private function failsOf(\FailWatch $fw, string $prefix): array {
		return array_values(array_filter(array_column($fw->get(), 1), fn(string $fail) => str_starts_with($fail, $prefix)));
	}

	/**
	 * Les souscriptions facturées par rythme et les périodes du contrat relu, comme l'écran de
	 * facturation les lit.
	 */
	private function periods(Contract $eContract): array {

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$invoiced = SubscriptionLib::getInvoicedByContract($eContractRead);

		return [$invoiced, ContractLib::getInvoicePeriods($eContractRead, $invoiced)];

	}

	/** Les `$count` premières distributions, dans l'ordre des dates. */
	private function firstDistributions(\Collection $cDistribution, int $count): \Collection {

		$cDistributionFirst = new \Collection();

		foreach(array_slice($this->deliveryDates($cDistribution), 0, $count) as $eDistribution) {
			$cDistributionFirst[$eDistribution['id']] = $eDistribution;
		}

		return $cDistributionFirst;

	}

	/** Les `$count` premières dates de livraison, rangées. */
	private function firstDates(\Collection $cDistribution, int $count): array {
		return array_slice(array_keys($this->deliveryDates($cDistribution)), 0, $count);
	}

	/** La vente de chaque client à cette date, par identifiant de client. */
	private function salesOn(\Collection $cSale, \Collection $cDistribution, string $date): array {

		$eDistribution = $this->deliveryDates($cDistribution)[$date];
		$sales = [];

		foreach($cSale as $eSale) {

			if($eSale['shopDate']->is($eDistribution['shopDate'])) {
				$sales[$eSale['customer']['id']] = $eSale['id'];
			}

		}

		return $sales;

	}

	/**
	 * Les ventes de chaque distribution créées puis livrées, par le chemin du produit. Rend les ventes
	 * des adhérents de ce producteur.
	 */
	private function deliverAll(Contract $eContract, \Collection $cDistribution): \Collection {

		$eProducer = $this->producer($eContract);

		foreach($cDistribution as $eDistribution) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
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

	/** L'horloge posée dix jours après la dernière distribution : toutes les dates sont passées. */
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

		if($action instanceof \ViewAction === FALSE) {
			return new \Collection();
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cSale;

	}

	/** Les factures des lignes proposées, en brouillon, par la route que le bouton de l'écran poste. */
	private function createInvoices(Contract $eContract, \Collection $cLine): array {

		$this->connect($this->userProducer);

		return $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->producer($eContract)['producer']['id'],
			'sales' => $cLine->getColumn('list'),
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
			->select(['id', 'sales'])
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Les clients proposés, une fois chacun. */
	private function customerIds(\Collection $cLine): array {

		$ids = [];

		foreach($cLine as $eLine) {
			$ids[$eLine['customer']['id']] = $eLine['customer']['id'];
		}

		return array_values($ids);

	}

	private function saleIds(\Collection $cLine): array {

		$ids = [];

		foreach($cLine as $eLine) {
			foreach(explode(',', $eLine['list']) as $id) {
				$ids[] = (int)$id;
			}
		}

		return $ids;

	}

	private function sorted(array $values): array {

		sort($values);

		return $values;

	}

}
?>
