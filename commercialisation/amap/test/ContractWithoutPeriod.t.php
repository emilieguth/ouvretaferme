<?php
namespace amap;

/**
 * Le brouillon de contrat sans période (G9-33) : le producteur qui ne tenait encore aucune date
 * ouvrait son contrat en brouillon, sans période, et la choisissait une fois ses dates posées. Un
 * contrat ne s'ouvre plus que sur des dates tenues (décidé le 2026-11-20), mais les brouillons
 * écrits avant restent servis, et ne se publient qu'avec leur période.
 *
 * Ce qui s'y prouve :
 * 1. sans date tenue, le tunnel ne s'ouvre plus, dès sa première marche : côté ferme, il mène au
 *    bloc de l'écran de l'AMAP où le producteur choisit ses dates, et la création postée est
 *    refusée, avec ou sans période (`startAt.heldDates`) ; côté collectif, il mène au bloc de la
 *    fiche où le bureau les choisit ;
 * 2. un brouillon déjà écrit sans période reste servi : l'écran du producteur propose ses dates et
 *    non un contrat, et ses marches 4 et 5 s'ouvrent : le règlement ne demande pas les échéances,
 *    la dernière marche ne propose pas de publier ;
 * 3. le schéma garde la période entière et ne la prend que sur des dates tenues : une seule borne
 *    est refusée (`endAt.pair`), la période vide est refusée (`startAt.held`), toute période est
 *    refusée à qui ne tient aucune date (`startAt.heldDates`), une clôture des souscriptions sans
 *    période est refusée (`subscriptionEndAt.period`) ;
 * 4. un brouillon sans période ne se publie pas, ni par la route (`acceptPublish`) ni par le Lib
 *    (`period.missing`), ne se duplique pas et ne se reconduit pas ;
 * 5. la marche « La période » est fermée tant que le producteur ne tient aucune date ; ses dates
 *    posées, la liste des contrats la propose, la marche part de la première date tenue jusqu'à la
 *    dernière, l'écriture pose la période, puis la marche se rouvre sur les bornes du brouillon,
 *    et se ferme une fois le contrat publié ;
 * 6. l'onglet Distributions de la fiche se rend, des deux côtés, sur un brouillon sans période ;
 * 7. la marche « La période » d'un contrat à l'échéancier demande aussi les dates et les écrit avec
 *    la période ; elle les compte contre les distributions de la période postée et non contre toutes
 *    les dates tenues ; sur facture, à chaque distribution et par la cagnotte, elle ne les demande
 *    pas, et sur facture comme à chaque distribution, elle ne juge ni n'écrit ce qui est posté ;
 * 8. la fiche du collectif qui exige l'adhésion s'ouvre sur un brouillon sans période, sans juger
 *    d'adhésion : elle se juge à la première distribution du contrat, qu'il n'a pas encore.
 *
 * Décor : `SubscriptionFixtureTest` sans sa scène : la saison de l'AMAP, son point de retrait et sa
 * boutique, le rattachement de `structureFirst` sans aucune date tenue, et son brouillon sans période
 * (`draftWithoutPeriod()`), avec une formule.
 *
 * Lancement : dev/test package=amap file=ContractWithoutPeriod
 */
class ContractWithoutPeriodTest extends SubscriptionFixtureTest {

	public function testTheTunnelIsClosedWithoutDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, , $cDistribution] = $this->draftScene();

		$this->assertEquals(
			[\RedirectAction::class, ListUi::urlAmap($eProducer['producer'], $eProducer).'#'.DistributionUi::getHeldBlockId($eProducer)],
			array_slice($this->redirect($this->executePageAction($this->producerPath($eProducer).'/contrats/creer', ['profile' => Contract::SEASON_BASKET], 'GET')), 0, 2),
			'côté ferme, la marche 2 s\'ouvre sans date tenue, ou ne mène pas au bloc où le producteur les choisit'
		);

		$this->assertEquals(
			[\RedirectAction::class, ListUi::urlAmap($eProducer['producer'], $eProducer).'#'.DistributionUi::getHeldBlockId($eProducer)],
			array_slice($this->redirect($this->executePageAction($this->producerPath($eProducer).'/contrats/creer', [], 'GET')), 0, 2),
			'côté ferme, la première marche s\'ouvre sans date tenue'
		);

		$create = fn(string $startAt, string $endAt): array => $this->executePage('amap/contract:doCreate', [
			'producer' => $eProducer['id'],
			'name' => 'zzTest sans dates '.uniqid(),
			'profile' => Contract::SEASON_BASKET,
			'startAt' => $startAt,
			'endAt' => $endAt
		]);

		$this->assertEquals([\FailAction::class, 'Contract::startAt.heldDates'], $create('', ''), 'la création postée sans période passe');
		$this->assertEquals(
			[\FailAction::class, 'Contract::startAt.heldDates'],
			$create($this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))),
			'la création postée sur une période passe sans date tenue'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			[\RedirectAction::class, ProducerUi::urlSheet($eProducer).'#'.DistributionUi::getHeldBlockId($eProducer)],
			array_slice($this->redirect($this->executePageAction('ferme/'.$eStructureAmap['id'].'/producteurs/'.$eProducer['id'].'/contrats/creer', ['profile' => Contract::SEASON_BASKET], 'GET')), 0, 2),
			'côté collectif, la marche 2 reste fermée sans date tenue et mène au bloc où le bureau les choisit'
		);

	}

	public function testAnExistingDraftWithoutPeriodIsServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract] = $this->draftScene();

		$this->assertEquals(
			[Contract::DRAFT, NULL, NULL],
			[$eContract['status'], $eContract['startAt'], $eContract['endAt']],
			'témoin : le brouillon du décor porte une période'
		);

		$path = $this->producerPath($eProducer);

		$home = $this->renderView($path, 'amap/index', '/ferme/{id}/amap/{amap}');

		// Sans date tenue, l'écran du producteur propose de choisir ses dates et plus de contrat : le
		// brouillon se retrouve dans l'onglet Contrats (décidé le 2026-11-20).
		$this->assertEquals(
			[TRUE, FALSE],
			[
				str_contains($home, 'href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=producer"'),
				str_contains($home, 'href="'.ContractUi::urlCreate($eProducer['producer'], $eProducer).'"')
			],
			'sans date tenue, l\'écran du producteur ne propose pas de choisir ses dates, ou propose encore un contrat'
		);

		$payment = $this->renderView($path.'/contrats/'.$eContract['id'].'/reglement', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement');
		$data = $this->viewData($path.'/contrats/'.$eContract['id'].'/reglement');

		$this->assertEquals(
			[[], TRUE],
			[array_values(array_intersect(['paymentDates'], $data->properties)), str_contains($payment, 'amap/contract:doUpdatePayment')],
			'la marche 4 s\'ouvre et ne demande pas les échéances'
		);

		// Sans période, la marche 4 ne juge ni n'écrit une échéance postée à la main, même sous
		// l'échéancier : `afterEnd` n'aurait aucune fin à lui opposer.
		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePayment', [
				'id' => $eContract['id'],
				'paymentMode' => Contract::SCHEDULE,
				'invoicing' => Contract::MONTHLY,
				'paymentMethods' => [\payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CASH)['id']],
				'paymentDates' => ['', '2026-01-15'],
				'paymentIban' => '',
				'paymentTransferLabel' => '',
				'paymentCheckOrder' => ''
			]),
			'la marche 4 d\'un brouillon sans période est refusée sous l\'échéancier'
		);

		$this->assertEquals(NULL, ContractLib::getById($eContract['id'], ['paymentDates'])['paymentDates'], 'la marche 4 écrit une échéance sur un brouillon sans période');

		$publish = $this->renderView($path.'/contrats/'.$eContract['id'].'/publier', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier');

		$this->assertFalse(str_contains($publish, 'contract:doPublish'), 'la marche 5 d\'un brouillon sans période propose de publier');

	}

	public function testTheSchemaKeepsThePeriodWhole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract] = $this->draftScene();

		$day = \Clock::date();
		$period = ['startAt' => $day, 'endAt' => date('Y-m-d', \Clock::shift('+30 days'))];

		$this->assertEquals('amap\Contract::endAt.pair', $this->createFail($eProducer, 1, ['startAt' => $day, 'endAt' => '']), 'une seule borne est refusée');
		$this->assertEquals('amap\Contract::startAt.held', $this->createFail($eProducer, 1, []), 'un contrat neuf s\'ouvre sans période');
		$this->assertEquals('', $this->createFail($eProducer, 1, $period), 'qui tient une date n\'ouvre pas de contrat sur une période');
		$this->assertEquals('amap\Contract::startAt.heldDates', $this->createFail($eProducer, 0, $period), 'qui ne tient aucune date ouvre un contrat');
		$this->assertEquals('amap\Contract::subscriptionEndAt.period', $this->draftFail($eContract, 1, ['subscriptionEndAt' => $day]), 'une clôture des souscriptions sans période est refusée');
		$this->assertEquals('amap\Contract::startAt.held', $this->draftFail($eContract, 1, []), 'qui tient une date laisse la période de son brouillon vide');
		$this->assertEquals('amap\Contract::startAt.heldDates', $this->draftFail($eContract, 0, $period), 'qui ne tient aucune date pose la période de son brouillon');

	}

	public function testADraftWithoutPeriodDoesNotGoFurther(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eContract] = $this->draftScene();

		$this->assertEquals([\NotExpectedAction::class, 'acceptPublish'], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'la route ne publie pas un brouillon sans période');
		$this->assertEquals([\NotExpectedAction::class, 'acceptDuplicate'], $this->executePage('amap/contract:doDuplicate', ['id' => $eContract['id']]), 'un brouillon sans période ne se duplique pas');

		// `publish()` conclut par `$fw->validate()`, qui lève le refus au lieu de le rendre.
		$fw = new \FailWatch();

		try {
			ContractLib::publish(ContractLib::getByProducerAndId($eContract['producer'], $eContract['id']));
		} catch(\FailAction) {
		}

		// Parmi les refus et non le dernier : `publish()` lève tous ceux de `getPublishRefusals()`.
		$this->assertTrue($fw->has('Contract::period.missing'), 'le Lib refuse aussi de publier sans période : '.json_encode($fw->get()));

		$this->assertEquals([\NotExpectedAction::class, 'acceptRenew'], $this->executePage('amap/contract:doRenew', ['id' => $eContract['id']]), 'un contrat sans période ne se reconduit pas');

	}

	public function testThePeriodComesWithTheDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract, $cDistribution] = $this->draftScene();

		$path = $this->producerPath($eProducer);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertEquals(
			[\RedirectAction::class, ContractUi::urlPublish($eProducer['producer'], $eContract)],
			array_slice($this->redirect($this->executePageAction($path.'/contrats/'.$eContract['id'].'/periode', [], 'GET')), 0, 2),
			'la marche « La période » est fermée tant qu\'aucune date n\'est tenue'
		);

		$this->assertFalse(str_contains($this->listScreen($eProducer), 'href="'.ContractUi::urlPeriod($eProducer['producer'], $eContract).'"'), 'sans date tenue, la liste propose la période');

		$this->connect(self::USER);
		DistributionHolderLib::synchronizeByProducer($this->reload($eProducer), $cDistribution, $cDistribution);
		$this->connect($this->userProducer);

		$this->assertTrue(str_contains($this->listScreen($eProducer), 'href="'.ContractUi::urlPeriod($eProducer['producer'], $eContract).'"'), 'ses dates posées, la liste ne propose pas la période');

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$last = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		$data = $this->viewData($path.'/contrats/'.$eContract['id'].'/periode');

		$this->assertEquals([$first, $last], [$data->eContract['startAt'], $data->eContract['endAt']], 'la marche part de la première date tenue jusqu\'à la dernière');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $last]),
			'la période se pose'
		);

		$eContractPeriod = ContractLib::getById($eContract['id'], ['startAt', 'endAt']);

		$this->assertEquals([$first, $last], [$eContractPeriod['startAt'], $eContractPeriod['endAt']], 'la période posée n\'est pas celle de la marche');

		// Deux bornes que les dates tenues ne donnent pas, pour que la marche rouverte ne retrouve
		// chacune qu'en partant du brouillon.
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$penultimate = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 2));

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $second, 'endAt' => $penultimate]),
			'la période d\'un brouillon ne se change pas'
		);

		$eContractChanged = ContractLib::getById($eContract['id'], ['startAt', 'endAt']);

		$this->assertEquals([$second, $penultimate], [$eContractChanged['startAt'], $eContractChanged['endAt']], 'la période changée n\'est pas écrite');

		$data = $this->viewData($path.'/contrats/'.$eContract['id'].'/periode');

		$this->assertEquals([$second, $penultimate], [$data->eContract['startAt'], $data->eContract['endAt']], 'la marche rouverte ne part pas des bornes du brouillon');

		$this->open($eContract);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdatePeriod'], $this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $last]), 'la période d\'un contrat publié se change');

	}

	public function testThePeriodStepAsksForTheDatesOfASchedule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract, $cDistribution] = $this->draftScene();

		$this->connect(self::USER);
		DistributionHolderLib::synchronizeByProducer($this->reload($eProducer), $cDistribution, $cDistribution);
		$this->connect($this->userProducer);

		$path = $this->producerPath($eProducer).'/contrats/'.$eContract['id'].'/periode';
		$route = '/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode';

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$last = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->assertFalse(str_contains($this->renderView($path, 'amap/contract', $route), 'paymentDates'), 'la marche demande des dates à un contrat réglé à chaque distribution');

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertFalse(str_contains($this->renderView($path, 'amap/contract', $route), 'paymentDates'), 'la marche demande des dates à un contrat en cagnotte');

		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$this->assertFalse(str_contains($this->renderView($path, 'amap/contract', $route), 'paymentDates'), 'la marche demande des dates à un contrat sur facture');

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE]);

		$step = $this->renderView($path, 'amap/contract', $route);

		$this->assertTrue(str_contains($step, 'name="paymentDates[]"') and str_contains($step, 'id="amap-contract-payment-add"'), 'la marche ne demande pas les échéances d\'un contrat à l\'échéancier');
		$this->assertTrue(str_contains($step, 'data-limit="'.$cDistribution->count().'"'), 'le plafond du champ n\'est pas le nombre de distributions de la période proposée');
		$this->assertFalse(str_contains($step, 'data-invoicing'), 'le champ de la marche attend un rythme que la marche ne propose pas');

		// Une période refusée sort avant ses échéances : rien ne s'écrit, même quand elles sont justes.
		// Une marche qui irait jusqu'à elles les jugerait contre une fin qui n'est pas posée, et le
		// cadriciel le dirait par une erreur de type : elle se lit ici comme un refus manqué.
		try {
			$refused = $this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $last, 'endAt' => $first, 'paymentDates' => ['']]);
		} catch(\TypeError $error) {
			$refused = [get_class($error), 'les échéances sont jugées alors que la période est refusée'];
		}

		$this->assertEquals([\FailAction::class, 'Contract::endAt.consistency'], $refused, 'une période qui finit avant de commencer n\'arrête pas la marche avant ses échéances');

		$this->assertEquals([NULL, NULL], array_values(ContractLib::getById($eContract['id'], ['startAt', 'paymentDates'])->extracts(['startAt', 'paymentDates'])), 'une période refusée s\'est écrite avec ses échéances');

		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentDates.afterEnd'],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $second, 'paymentDates' => ['', $last]]),
			'une échéance après la période postée passe la marche'
		);

		// Trois échéances dans une période qui ne compte que deux distributions, alors que le producteur
		// tient toute la saison. Toutes tombent dans la période, qu'aucune ne soit refusée avant le compte.
		$this->assertEquals(
			[\FailAction::class, 'Contract::paymentDates.tooMany'],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $second, 'paymentDates' => ['', $first, date('Y-m-d', strtotime($first.' + 1 day')), $second]]),
			'la marche compte les échéances contre toutes les dates tenues et non contre la période postée'
		);

		$this->assertEquals([NULL, NULL], array_values(ContractLib::getById($eContract['id'], ['startAt', 'paymentDates'])->extracts(['startAt', 'paymentDates'])), 'une marche refusée a écrit la période ou les échéances');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $last, 'paymentDates' => ['', $last, $second]]),
			'la période et ses échéances sont refusées'
		);

		$eContractRead = ContractLib::getById($eContract['id'], ['startAt', 'endAt', 'paymentDates']);

		$this->assertEquals([$first, $last, [$second, $last]], [$eContractRead['startAt'], $eContractRead['endAt'], $eContractRead['paymentDates']], 'la marche n\'écrit pas la période avec ses échéances, rangées');

	}

	/**
	 * Sur facture, chaque mois comme à chaque livraison, aucune date n'est demandée : ce qui serait
	 * posté à la main n'est ni jugé ni écrit, et la marche écrit la période seule.
	 */
	public function testThePeriodStepLeavesTheDatesOfAnInvoiceAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract, $cDistribution] = $this->draftScene();

		$this->connect(self::USER);
		DistributionHolderLib::synchronizeByProducer($this->reload($eProducer), $cDistribution, $cDistribution);
		$this->connect($this->userProducer);

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$last = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		foreach([
			'chaque mois' => Contract::MONTHLY,
			'à chaque livraison' => Contract::BY_DELIVERY
		] as $case => $invoicing) {

			$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => $invoicing]);

			$this->assertEquals(
				[\RedirectAction::class, NULL],
				$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $last, 'paymentDates' => ['', $second, $second]]),
				$case.' : la période d\'un contrat sur facture est refusée pour des dates qu\'elle ne demande pas'
			);

			$eContractRead = ContractLib::getById($eContract['id'], ['startAt', 'paymentDates']);

			$this->assertEquals([$first, NULL], [$eContractRead['startAt'], $eContractRead['paymentDates']], $case.' : la marche écrit des dates à un contrat sur facture');

		}

	}

	/**
	 * À chaque distribution, aucune date ne se demande : le champ ne se rend pas, et ce qui serait
	 * posté à la main n'est ni jugé ni écrit.
	 */
	public function testThePeriodStepLeavesTheDatesOfASaleAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract, $cDistribution] = $this->draftScene();

		$this->connect(self::USER);
		DistributionHolderLib::synchronizeByProducer($this->reload($eProducer), $cDistribution, $cDistribution);
		$this->connect($this->userProducer);

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$last = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $first, 'endAt' => $last, 'paymentDates' => ['', $second, $second]]),
			'la période d\'un contrat réglé à chaque distribution est refusée pour des dates qu\'elle ne demande pas'
		);

		$eContractRead = ContractLib::getById($eContract['id'], ['startAt', 'paymentDates']);

		$this->assertEquals([$first, NULL], [$eContractRead['startAt'], $eContractRead['paymentDates']], 'la marche écrit des dates à un contrat réglé à chaque distribution');

	}

	public function testTheDistributionsTabRendersWithoutPeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eContract] = $this->draftScene();

		$tab = $this->renderView($this->producerPath($eProducer).'/contrats/'.$eContract['id'].'/distributions', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions');

		$this->assertTrue($tab !== '', 'côté producteur, l\'onglet ne se rend pas sans période');

		$this->connect(self::USER);

		$tab = $this->renderView('ferme/'.$eStructureAmap['id'].'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/distributions', 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions');

		$this->assertTrue($tab !== '', 'côté collectif, l\'onglet ne se rend pas sans période');

	}

	public function testTheCollectiveSheetJudgesNoMembershipWithoutPeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eContract] = $this->draftScene();

		$this->connect(self::USER);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		// Sans `build()` : il ne juge que la bascule d'une fonctionnalité à la fois, et le décor veut
		// exactement cette liste.
		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, la page lirait la
		// liste d'avant.
		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructureAmap['id'].'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'], [], 'GET');
		$eContractRead = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eContract;

		$this->assertEquals(
			[0, FALSE],
			[$eContractRead['cSubscriptionRenewed']->count(), $eContractRead['renewalMembership']],
			'la fiche du collectif juge une adhésion sur un brouillon sans période'
		);

	}

	/**
	 * La saison de l'AMAP, le producteur rattaché sans aucune date tenue, et son brouillon sans
	 * période, les deux bornes vides, avec une formule. Rend la scène au nom du producteur.
	 *
	 * @return array{0: \structure\Structure, 1: Producer, 2: Contract, 3: \Collection}
	 */
	private function draftScene(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->draftWithoutPeriod($eProducer, $cDistribution);

		$this->connect($this->userProducer);

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		return [$eStructureAmap, $eProducer, ContractLib::getByProducerAndId($eProducer, $eContract['id']), $cDistribution];

	}

	/**
	 * Le refus que rend la construction d'un nouveau contrat, ou '' s'il passe, sur un producteur qui
	 * tient le nombre de dates passé.
	 */
	private function createFail(Producer $eProducer, int $holds, array $input): string {

		$eProducer = clone $eProducer;
		$eProducer['holds'] = $holds;

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), $input + [
			'name' => 'zzTest sans dates',
			'profile' => Contract::SEASON_BASKET,
			'startAt' => '',
			'endAt' => '',
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		return $fw->ok() ? '' : (string)$fw->getLast();

	}

	/**
	 * Le refus que rend la construction de la période du brouillon déjà écrit, ou '' s'il passe, sur
	 * un producteur qui tient le nombre de dates passé.
	 */
	private function draftFail(Contract $eContract, int $holds, array $input): string {

		$eContract = clone $eContract;
		$eContract['producer'] = clone $eContract['producer'];
		$eContract['producer']['holds'] = $holds;

		$fw = new \FailWatch();

		$eContract->build(['startAt', 'endAt', 'subscriptionEndAt'], $input + [
			'startAt' => '',
			'endAt' => '',
			'subscriptionEndAt' => ''
		]);

		return $fw->ok() ? '' : (string)$fw->getLast();

	}

	private function producerPath(Producer $eProducer): string {
		return 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'];
	}

	/** La liste des contrats côté ferme, rendue par sa vue. */
	private function listScreen(Producer $eProducer): string {

		$this->forgetSeed();

		return $this->renderView($this->producerPath($eProducer).'/contrats', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats');

	}

	private function reload(Producer $eProducer): Producer {

		$this->forgetSeed();

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

}
?>
