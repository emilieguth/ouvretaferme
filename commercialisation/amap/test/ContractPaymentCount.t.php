<?php
namespace amap;

/**
 * Le nombre de règlements : le producteur propose, sous l'échéancier, de régler en
 * un nombre de fois choisi parmi les dates du contrat (`Contract::paymentCounts`), et l'adhérent en
 * choisit un en souscrivant (`Subscription::paymentCount`).
 *
 * Ce qui s'y prouve :
 * 1. la marche du règlement écrit les nombres, rangés, et refuse une chaîne, un tableau imbriqué, un
 *    doublon, zéro et un nombre au-delà des dates ; elle ne les construit ni par la cagnotte, ni à
 *    chaque distribution, ni sur facture ;
 * 2. `offersPaymentCount()` ne reconnaît qu'un nombre coché, sous le mode du contrat, et une reprise
 *    (`getPaymentCountKept()`) ne garde que celui-là ;
 * 3. la tranche garde les premières dates, moins les échéances gardées : une souscription en 3 fois
 *    n'en porte jamais 4 ; `NULL` garde toutes les dates, et la cagnotte et la facture ignorent le
 *    nombre ;
 * 4. une souscription neuve part du plus grand nombre proposé ;
 * 5. la signature sous l'échéancier écrit autant d'échéances que le nombre choisi, et la repose
 *    après une date retirée du contrat garde ce nombre au plus ;
 * 6. un nombre que le contrat ne propose pas est refusé, et l'aperçu le refuse sans lever, 0 et
 *    négatif compris ;
 * 7. l'aperçu annonce autant de dates que le nombre choisi ;
 * 8. la copie d'un contrat borne ses nombres à ses dates ;
 * 9. un nombre que le producteur décoche reste celui de la souscription signée ;
 * 10. qui inscrit un tiers choisit le nombre comme l'adhérent : l'aperçu annonce autant de dates que
 *     le nombre posté, l'inscription l'écrit, et elle refuse un nombre que le contrat ne propose pas ;
 * 11. une reconduction reprend le nombre de la saison passée tant que la copie le propose, y compris
 *     quand le formulaire de la copie le poste vide ;
 * 12. un changement de formule reprend le nombre de la souscription qu'il remplace.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis et un contrat ouvert, réglé sous
 * l'échéancier sur trois dates, en 1 ou 3 fois.
 *
 * Lancement : dev/test package=amap file=ContractPaymentCount
 */
class ContractPaymentCountTest extends SubscriptionFixtureTest {

	public function testTheStepWritesTheCountsAndRefusesTheWrongOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->countScene();

		$this->tune($eContract, ['status' => Contract::DRAFT, 'paymentCounts' => NULL]);

		$this->connect($this->userProducer);

		$post = fn(string $paymentMode, mixed $paymentCounts) => $this->executePage('amap/contract:doUpdatePayment', [
			'id' => $eContract['id'],
			'paymentMode' => $paymentMode,
			'paymentMethods' => [\payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CASH)['id']],
			'invoicing' => Contract::MONTHLY,
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => 'Pierre Maraicher',
			'paymentDates' => $eContract['paymentDates'],
			'paymentCounts' => $paymentCounts
		]);

		$counts = fn() => ContractLib::getById($eContract['id'], ['paymentCounts'])['paymentCounts'];

		$this->assertEquals([\RedirectAction::class, NULL], $post(Contract::SCHEDULE, ['3', '1']), 'la marche refuse deux nombres proposés');
		$this->assertEquals([1, 3], $counts(), 'la marche n\'écrit pas les nombres, ou pas rangés');

		foreach([
			'une chaîne' => ['abc', 'Contract::paymentCounts.check'],
			'un tableau imbriqué' => [[['1']], 'Contract::paymentCounts.check'],
			'un doublon' => [['2', '2'], 'Contract::paymentCounts.duplicate'],
			'zéro' => [['0'], 'Contract::paymentCounts.range'],
			'un nombre négatif' => [['-1'], 'Contract::paymentCounts.check'],
			'un nombre au-delà des dates' => [['4'], 'Contract::paymentCounts.range']
		] as $case => [$paymentCounts, $fail]) {

			$this->assertEquals([\FailAction::class, $fail], $post(Contract::SCHEDULE, $paymentCounts), $case.' passe la marche');
			$this->assertEquals([1, 3], $counts(), $case.' a écrit les nombres');

		}

		foreach([Contract::WALLET, Contract::SALE, Contract::INVOICE] as $paymentMode) {

			$this->assertEquals([\RedirectAction::class, NULL], $post($paymentMode, ['0']), $paymentMode.' : le champ masqué retient la marche');
			$this->assertEquals([1, 3], $counts(), $paymentMode.' : le champ masqué a remplacé les nombres');

		}

	}

	public function testOnlyACheckedCountIsOfferedUnderTheContractMode(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->countScene();

		$this->assertTrue($eContract->offersPaymentCount(3, Contract::SCHEDULE), 'un nombre coché n\'est pas proposé');
		$this->assertFalse($eContract->offersPaymentCount(2, Contract::SCHEDULE), 'un nombre décoché est proposé');
		$this->assertFalse($eContract->offersPaymentCount(3, Contract::INVOICE), 'une dérogation reprend le nombre du contrat');
		$this->assertTrue($eContract->offersPaymentCount(3, NULL), 'une souscription sans dérogation ne suit pas le mode du contrat');

		// La reprise par une reconduction ou un changement de formule, sur la colonne de la souscription.
		$this->assertEquals(3, SubscriptionLib::getPaymentCountKept($eContract, 3, NULL), 'une reprise sans dérogation perd un nombre proposé');
		$this->assertEquals(3, SubscriptionLib::getPaymentCountKept($eContract, 3, Contract::SCHEDULE), 'une reprise sous une dérogation au mode du contrat perd un nombre proposé');
		$this->assertEquals(NULL, SubscriptionLib::getPaymentCountKept($eContract, 2, NULL), 'une reprise garde un nombre décoché');
		$this->assertEquals(NULL, SubscriptionLib::getPaymentCountKept($eContract, 3, Contract::INVOICE), 'une reprise sous une dérogation sur facture garde le nombre');
		$this->assertEquals(NULL, SubscriptionLib::getPaymentCountKept($eContract, NULL, NULL), 'une reprise sans nombre en invente un');

		$eContract['paymentMode'] = Contract::INVOICE;
		$this->assertFalse($eContract->offersPaymentCount(3, Contract::INVOICE), 'un contrat sur facture propose un nombre');

		$this->assertEquals(3, ContractLib::getById($eContract['id'])->getPaymentCountDefault(), 'le nombre proposé d\'avance n\'est pas le plus grand');
		$this->assertEquals(3, SubscriptionLib::getNew(ContractLib::getById($eContract['id']))['paymentCount'], 'une souscription neuve ne part pas du plus grand nombre proposé');

		$eContract['paymentCounts'] = NULL;
		$eContract['paymentMode'] = Contract::SCHEDULE;
		$this->assertEquals(NULL, $eContract->getPaymentCountDefault(), 'un contrat sans nombre en propose un d\'avance');

	}

	public function testTheCountKeepsTheFirstDatesAndNeverOneMore(): void {

		$dueDates = ['2027-01-07', '2027-02-04', '2027-03-04'];

		$this->assertEquals($dueDates, SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, NULL), 'sans nombre, des dates manquent');
		$this->assertEquals(['2027-01-07'], SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, 1), 'en 1 fois, la première date n\'est pas la seule');
		$this->assertEquals(['2027-01-07', '2027-02-04'], SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, 2), 'en 2 fois, les deux premières dates ne sont pas gardées');
		$this->assertEquals($dueDates, SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::WALLET, 1), 'la cagnotte lit le nombre');
		$this->assertEquals($dueDates, SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::INVOICE, 1), 'la facture lit le nombre');

		// Une échéance gardée hors des dates à poser compte dans le nombre ; une gardée parmi elles est
		// l'une d'elles.
		$this->assertEquals(['2027-01-07', '2027-02-04'], SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, 3, ['2026-12-10']), 'une souscription en 3 fois en porte 4');
		$this->assertEquals($dueDates, SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, 3, ['2027-01-07']), 'une échéance gardée parmi les dates se compte deux fois');
		$this->assertEquals([], SubscriptionPaymentLib::getDueDatesCounted($dueDates, Contract::SCHEDULE, 1, ['2026-12-10', '2026-12-17']), 'plus d\'échéances gardées que le nombre en ajoute une');

	}

	public function testTheSignatureWritesAsManyDuesAsTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		$dues = fn(Subscription $eSubscription) => SubscriptionPaymentLib::getBySubscription($eSubscription)->getColumn('dueAt');

		$eSubscriptionOne = $this->engageCounted($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution, '1');
		$this->assertEquals(1, $eSubscriptionOne['paymentCount'], 'le nombre choisi ne s\'écrit pas');
		$this->assertEquals([$eContract['paymentDates'][0]], array_values($dues($eSubscriptionOne)), 'en 1 fois, la souscription n\'a pas sa seule échéance à la première date');

		$eSubscriptionThree = $this->engageCounted($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Basile'), $eProduct, $ePoint, $cDistribution, '3');
		$this->assertEquals($eContract['paymentDates'], array_values($dues($eSubscriptionThree)), 'en 3 fois, la souscription n\'a pas ses trois échéances');

		// Un nombre que le producteur décoche reste celui des souscriptions signées, et une date
		// ajoutée ne leur en donne pas une de plus.
		$this->connect($this->userProducer);

		$eContractRead = ContractLib::getById($eContract['id']);
		$eContractRead['paymentCounts'] = [1];
		$eContractRead['paymentDates'] = [...$eContract['paymentDates'], $this->getDeliveryDate($this->nth($cDistribution, 7))];
		ContractLib::update($eContractRead, ['paymentCounts', 'paymentDates']);

		$this->assertEquals(3, SubscriptionLib::getById($eSubscriptionThree['id'], ['paymentCount'])['paymentCount'], 'le nombre décoché a changé la souscription signée');
		$this->assertEquals($eContract['paymentDates'], array_values($dues($eSubscriptionThree)), 'une date ajoutée au contrat a donné une échéance de plus à une souscription en 3 fois');

		// Une date retirée du contrat retire une échéance.
		$eContractRead['paymentDates'] = [$eContract['paymentDates'][0], $eContract['paymentDates'][2]];
		ContractLib::update($eContractRead, ['paymentDates']);

		$this->assertEquals($eContractRead['paymentDates'], array_values($dues($eSubscriptionThree)), 'la souscription en 3 fois ne suit pas le contrat qui a perdu une date');

	}

	public function testACountTheContractDoesNotOfferIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');

		$this->assertEquals(['Subscription::paymentCount.offered'], $this->refused($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, '2'), 'un nombre que le contrat ne propose pas passe');
		$this->assertEquals(['Subscription::paymentCount.check'], $this->refused($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, '0'), 'zéro passe');
		$this->assertEquals(['Subscription::paymentCount.check'], $this->refused($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, '-1'), 'un nombre négatif passe');
		$this->assertEquals(['Subscription::paymentCount.check'], $this->refused($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, ['3']), 'un tableau passe');
		$this->assertEquals([], $this->refused($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, ''), 'une souscription sans nombre est refusée');

	}

	public function testThePreviewAnnouncesAsManyDatesAsTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$planned = fn(array $input) => new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:planned', $input))->eSubscription['paymentsPlanned'];

		$this->assertEquals([$eContract['paymentDates'][0]], array_keys($planned(['paymentCount' => '1'] + $input)), 'en 1 fois, l\'aperçu n\'annonce pas la seule première date');
		$this->assertEquals($eContract['paymentDates'], array_keys($planned(['paymentCount' => '3'] + $input)), 'en 3 fois, l\'aperçu n\'annonce pas les trois dates');

		foreach(['0', '-1', '2'] as $paymentCount) {

			$action = $this->executePageAction('amap/subscription:planned', ['paymentCount' => $paymentCount] + $input);

			$this->assertTrue($action instanceof \ViewAction, 'l\'aperçu lève sur le nombre '.$paymentCount);

		}

	}

	/**
	 * Chaque carte du nombre de règlements dit ce que l'échéance vaudrait, d'après l'échéancier que la
	 * signature écrirait pour ce nombre : un montant quand toutes les échéances valent le même, la plus
	 * petite et la plus grande sinon, rien tant que le montant ne se chiffre pas.
	 */
	public function testEachCountCardTellsWhatADueWouldBe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$planned = fn(array $input) => new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:planned', $input))->eSubscription;

		$eSubscription = $planned(['paymentCount' => '1'] + $input);
		$dues = $planned(['paymentCount' => '3'] + $input)['paymentsPlanned'];

		$this->assertTrue($eSubscription['amountShown'] > 0, 'témoin : le geste ne chiffre pas le contrat');
		$this->assertTrue(min($dues) !== max($dues), 'témoin : les trois échéances valent toutes le même, la carte ne peut pas dire de l\'une à l\'autre');

		$this->assertEquals([
			1 => ['payments' => 1, 'counts' => [1], 'min' => $eSubscription['amountShown'], 'max' => $eSubscription['amountShown'], 'about' => FALSE],
			3 => ['payments' => 3, 'counts' => [3], 'min' => min($dues), 'max' => max($dues), 'about' => FALSE]
		], $eSubscription['paymentsPlannedByCount'], 'les cartes ne disent pas les échéances que la signature écrirait');

		$this->assertEquals($eSubscription['paymentsPlannedByCount'], $planned(['paymentCount' => '3'] + $input)['paymentsPlannedByCount'], 'les cartes changent avec le nombre coché');

		$this->assertEquals([
			1 => ['payments' => 1, 'counts' => [1], 'min' => NULL, 'max' => NULL, 'about' => FALSE],
			3 => ['payments' => 3, 'counts' => [3], 'min' => NULL, 'max' => NULL, 'about' => FALSE]
		], $planned(['product' => ''] + $input)['paymentsPlannedByCount'], 'une carte chiffre une échéance sans produit choisi');

		// Un seul nombre proposé ne se choisit pas : une seule entrée, qui dit son nombre réel à la
		// phrase du règlement.
		$this->connect(self::USER);
		$this->tune($eContract, ['paymentCounts' => [3]]);
		$this->connect($this->userEmployee);

		$this->assertEquals([3 => ['payments' => 3, 'counts' => [3], 'min' => min($dues), 'max' => max($dues), 'about' => FALSE]], $planned(['paymentCount' => '3'] + $input)['paymentsPlannedByCount'], 'un seul nombre proposé ne rend pas une seule entrée');

	}

	public function testTheOneWhoEnrollsAThirdPartyChoosesAnOfferedCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		// 1 et non 3, le nombre proposé d'avance : l'aperçu et l'inscription suivent la carte cochée.
		$this->assertEquals(3, $eContract->getPaymentCountDefault(), 'témoin : le contrat ne propose pas 3 d\'avance');

		$eCustomer = $this->customer($eStructureAmap, 'Lison');

		$input = ['paymentCount' => '1'] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$planned = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:plannedEnroll', $input))->eSubscription['paymentsPlanned'];

		$this->assertEquals([$eContract['paymentDates'][0]], array_keys($planned), 'l\'aperçu de qui inscrit n\'annonce pas la seule date du nombre choisi');

		$this->assertEquals([\FailAction::class, 'Subscription::paymentCount.offered'], $this->executePage('amap/subscription:doCreate', ['paymentCount' => '2'] + $input), 'l\'inscription d\'un tiers passe un nombre que le contrat ne propose pas');

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doCreate', $input)[0], 'l\'inscription d\'un tiers est refusée');
		$this->assertEquals(1, Subscription::model()->whereContract($eContract)->whereCustomer($eCustomer)->getValue('paymentCount'), 'l\'inscription d\'un tiers n\'écrit pas le nombre choisi');

	}

	public function testAContinuationKeepsTheCountWhileTheCopyOffersIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		// En 1 fois, que la copie ne propose pas d'avance : son plus grand nombre est 3.
		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$eSubscription = $this->engageCounted($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, '1');

		$this->connect(self::USER);

		$eContractCopy = $this->copy($eContract);

		$this->assertEquals([1, 3], $eContractCopy['paymentCounts'], 'témoin : la copie ne propose plus les nombres de l\'original');

		$continuations = fn() => SubscriptionLib::getContinuations($eCustomer, SubscriptionLib::getSubscribableByAmap($eStructureAmap));
		$renewed = fn() => $continuations()[$eContractCopy['id']]['eSubscriptionRenewed']['paymentCount'];

		$this->assertEquals(1, $renewed(), 'la reconduction perd le nombre que la copie propose');

		// Sans `build()` : le producteur décoche 1 dans la marche du règlement de la copie, que
		// `testTheStepWritesTheCountsAndRefusesTheWrongOnes()` éprouve par sa route.
		$this->tune($eContractCopy, ['paymentCounts' => [3]]);
		$this->assertTrue($continuations()->offsetExists($eContractCopy['id']), 'témoin : la copie n\'est plus une reconduction d\'Agathe');
		$this->assertEquals(NULL, $renewed(), 'la reconduction garde un nombre que la copie ne propose plus');

		// Sans `build()`, de même : le producteur coche de nouveau 1.
		$this->tune($eContractCopy, ['paymentCounts' => [1, 3]]);

		// Le formulaire de la copie poste un nombre vide : la reprise garde celui de la saison passée.
		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', ['paymentCount' => ''] + $this->post($eContractCopy, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'Agathe ne reprend pas la copie'
		);

		$eSubscriptionCopy = Subscription::model()
			->select(['paymentCount', 'renewedFrom'])
			->whereContract($eContractCopy)
			->whereCustomer($eCustomer)
			->get();

		$this->assertEquals([$eSubscription['id'], 1], [$eSubscriptionCopy['renewedFrom']['id'], $eSubscriptionCopy['paymentCount']], 'la souscription de la copie ne reprend pas le nombre de la saison passée');

	}

	public function testAChangeOfFormulaKeepsTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->countScene();

		$this->connect(self::USER);
		$eProductOther = $this->formula($eContract, 10.0);

		$this->connect($this->userProducer);
		$eSubscription = $this->engageCounted($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution, '1');

		$this->connect($this->userEmployee);
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement d\'Agathe est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->connect($this->userProducer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du changement est refusé');

		$eSubscriptionNew = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['subscriptionNew' => ['paymentCount']])['subscriptionNew'];

		$this->assertEquals(1, $eSubscriptionNew['paymentCount'], 'le changement de formule perd le nombre choisi');

	}

	public function testACopyBoundsItsCountsToItsDates(): void {

		$this->assertEquals([1, 2], ContractLib::getPaymentCountsBounded([1, 2, 3], ['2027-01-07', '2027-02-04']), 'la copie garde un nombre au-delà de ses dates');
		$this->assertEquals(NULL, ContractLib::getPaymentCountsBounded([3], ['2027-01-07']), 'une copie sans nombre possible garde une liste vide');
		$this->assertEquals(NULL, ContractLib::getPaymentCountsBounded([1, 3], NULL), 'une copie sans date garde des nombres');
		$this->assertEquals(NULL, ContractLib::getPaymentCountsBounded(NULL, ['2027-01-07']), 'une copie sans nombre en invente');

	}

	/**
	 * Le contrat de la scène, réglé sous l'échéancier sur la première, la quatrième et la
	 * septième distribution, en 1 ou 3 fois.
	 *
	 * Sans `build()` : le décor veut un réglage que la marche écrit, et que
	 * `testTheStepWritesTheCountsAndRefusesTheWrongOnes()` éprouve par sa route.
	 */
	private function countScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [
				$this->getDeliveryDate($this->nth($cDistribution, 0)),
				$this->getDeliveryDate($this->nth($cDistribution, 3)),
				$this->getDeliveryDate($this->nth($cDistribution, 6))
			],
			'paymentCounts' => [1, 3]
		]);

		$this->connect($this->userProducer);

		return [$eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $eProduct, $ePoint, $cDistribution];

	}

	/** La copie de ce contrat sur sa propre période, ouverte, par le geste du producteur. */
	private function copy(Contract $eContract): Contract {

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

		// Le compte que `doDuplicate` pose avant de construire la copie (`Contract::startAt.heldDates`).
		$eContractRead['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContractRead['producer']);

		$eContractCopy = ContractLib::duplicate($eContractRead, NULL, ['startAt' => $eContractRead['startAt'], 'endAt' => $eContractRead['endAt']]);

		$this->open($eContractCopy);

		return ContractLib::getByProducerAndId($this->producer($eContract), $eContractCopy['id']);

	}

	/** La souscription signée d'un adhérent, sur toutes les dates, avec le nombre qu'il a posté. */
	private function engageCounted(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, string $paymentCount): Subscription {

		$eSubscription = SubscriptionLib::getNew($eContract);

		$input = ['paymentCount' => $paymentCount] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $eCustomer);
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreateByContract($eContract), $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('souscription refusée : '.json_encode($fw->get())));

		SubscriptionLib::create($eSubscription);
		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/** Les refus de `build()` sur le nombre posté, sans rien écrire. */
	private function refused(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, mixed $paymentCount): array {

		$eSubscription = SubscriptionLib::getNew($eContract);

		$input = ['paymentCount' => $paymentCount] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $eCustomer);
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(['paymentCount'], $input);

		$fails = [];

		foreach($fw->get() as [, $failName]) {
			$fails[] = $failName;
		}

		return $fails;

	}

}
?>
