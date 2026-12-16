<?php
namespace amap;

/**
 * La relance de ce qui reste à régler après une distribution, quand la vente n'a été livrée qu'au
 * rattrapage : un producteur sans informations légales voit ses ventes rester confirmées
 * (`SaleLib::deliverDueBy()`), et le jour où il remplit sa fiche, la tâche suivante les livre toutes
 * d'un coup. La relance lit les distributions passées depuis 7 à 30 jours (`RemindLib::UNPAID_DAYS`),
 * réservées une fois (`DistributionLib::reserveUnpaidEmail()`), et les dates dont une vente livrée
 * au rattrapage n'a pas encore été rappelée (`RemindUnpaidLib::getUnpaidLateShopDates()`), chaque
 * vente réservée une fois (`RemindUnpaidLib::reserve()`) :
 * 1. témoin, la fiche remplie avant la fenêtre : la vente livrée est relancée au septième jour, et
 *    la passe du lendemain n'envoie rien ;
 * 2. la fiche remplie trente-cinq jours après la distribution, sans passe entre-temps : la vente
 *    livrée au rattrapage est relancée, une fois ;
 * 3. la fiche remplie au dixième jour, la passe du septième jour ayant déjà réservé la distribution
 *    sans rien envoyer : la vente livrée au rattrapage est relancée au onzième, une fois ;
 * 4. la distribution relancée au septième pour une échéance : l'e-mail du onzième ne porte que la
 *    vente rattrapée, sans l'échéance déjà rappelée ;
 * 5. une vente ne se réserve qu'une fois ;
 * 6. deux producteurs, l'un livré à temps, l'autre rattrapé au dixième jour : le premier est relancé
 *    au septième, le second seul au onzième ;
 * 7. deux producteurs sans passe pendant trente-neuf jours, l'un livré le lendemain, l'autre rattrapé
 *    au trente-huitième : seule la vente rattrapée part, celle de plus de trente jours reste.
 *
 * Décor : `SubscriptionFixtureTest`, comme `RemindUnpaidTest` et `ProducerLegalTest`, un contrat
 * réglé à la distribution, un adhérent joignable, la vente de la première date.
 *
 * Lancement : dev/test package=amap file=RemindAfterCatchUp
 */
class RemindAfterCatchUpTest extends SubscriptionFixtureTest {

	public function testLegalBeforeTheWindowIsReminded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eDistribution, $eSale] = $this->catchUpScene();

		$this->setClock($this->after($eDistribution, 3).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->status($eSale), 'témoin : la vente n\'est pas livrée une fois la fiche remplie');

		$this->setClock($this->after($eDistribution, 7).' 09:00:00');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'témoin : la vente livrée avant la fenêtre n\'est pas relancée');

		$this->setClock($this->after($eDistribution, 8).' 09:00:00');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente relancée au septième jour l\'est de nouveau le lendemain');

	}

	public function testLegalAfterThirtyDaysIsReminded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eDistribution, $eSale] = $this->catchUpScene();

		$this->setClock($this->after($eDistribution, 35).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->status($eSale), 'témoin : la vente n\'est pas livrée au rattrapage');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente livrée au rattrapage, trente-cinq jours après la distribution, n\'est pas relancée');

		$this->setClock($this->after($eDistribution, 36).' 09:00:00');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente livrée au rattrapage est relancée une seconde fois');

	}

	public function testLegalAfterTheFirstPassIsReminded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eDistribution, $eSale] = $this->catchUpScene();

		$this->setClock($this->after($eDistribution, 7).' 09:00:00');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'témoin : la passe du septième jour relance une vente restée confirmée');

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->status($eSale), 'témoin : la vente n\'est pas livrée au rattrapage');

		$this->setClock($this->after($eDistribution, 11).' 09:00:00');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente livrée au rattrapage du dixième jour n\'est pas relancée, la passe du septième ayant réservé la distribution');

		$this->setClock($this->after($eDistribution, 11).' 09:01:00');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'un second passage relance de nouveau la vente rattrapée');

	}

	public function testAfterTheDistributionWasRemindedOnlyTheSaleGoes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->engagedScene();

		// Une échéance échue avant la première date, sur un second contrat réglé par
		// l'échéancier, comme `RemindUnpaidTest::testUnderTheScheduleTheExpiredPaymentGoesOnce()`.
		$eContractSchedule = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractSchedule, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(60)]]);
		$this->engage($eStructureAmap, $eContractSchedule, $eCustomer, $eProduct, $ePoint, $cDistribution);

		[$eDistribution] = $this->catchUp($eStructureAmap, $eContract, $cDistribution);

		$this->setClock($this->after($eDistribution, 7).' 09:00:00');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'témoin : l\'échéance échue ne part pas au septième jour');

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->setClock($this->after($eDistribution, 11).' 09:00:00');

		$cDistributionDue = RemindLib::getUnpaidDue($this->configuration($eStructureAmap));

		$this->assertTrue($cDistributionDue->offsetExists($eDistribution['id']), 'la distribution de la vente rattrapée n\'est pas lue par la passe du onzième jour');
		$this->assertFalse($cDistributionDue[$eDistribution['id']]['inWindow'], 'la distribution relancée au septième jour est relancée en entier au onzième');

		$recipients = RemindLib::getUnpaidRecipients($eStructureAmap, $cDistributionDue[$eDistribution['id']], salesOnly: TRUE);

		$this->assertEquals([$eCustomer['id']], array_keys($recipients), 'l\'adhérent de la vente rattrapée n\'est pas relancé');
		$this->assertEquals(1, count($recipients[$eCustomer['id']]['payers']), 'l\'e-mail du onzième jour ne porte pas la seule vente rattrapée');
		$this->assertEquals([], $recipients[$eCustomer['id']]['payments'], 'l\'échéance rappelée au septième jour revient au onzième');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente rattrapée ne part pas au onzième jour');

	}

	public function testASaleIsReservedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eSale] = $this->catchUpScene();

		$this->assertTrue(RemindUnpaidLib::reserve($eSale), 'la première réservation de la vente est refusée');
		$this->assertFalse(RemindUnpaidLib::reserve($eSale), 'une seconde réservation de la même vente passe');

	}

	public function testTwoProducersEachSaleGoesOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution, $eCustomer] = $this->engagedScene();

		$this->engageSecond($eStructureAmap, $cDistribution, $eCustomer, $ePoint);

		[$eDistribution, $eSaleLate] = $this->catchUp($eStructureAmap, $eContract, $cDistribution);

		$eSaleOnTime = $this->saleOf($eDistribution, $this->structureSecond);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->status($eSaleOnTime), 'témoin : la vente du producteur aux informations complètes n\'est pas livrée');

		$this->setClock($this->after($eDistribution, 7).' 09:00:00');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente livrée à temps ne part pas au septième jour');
		$this->assertEquals([$eSaleOnTime['id']], $this->reminded($eSaleOnTime, $eSaleLate), 'au septième jour, la passe ne rappelle pas la seule vente livrée');

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->setClock($this->after($eDistribution, 11).' 09:00:00');

		$cDistributionDue = RemindLib::getUnpaidDue($this->configuration($eStructureAmap));

		$this->assertTrue($cDistributionDue->offsetExists($eDistribution['id']), 'la distribution de la vente rattrapée n\'est pas lue par la passe du onzième jour');

		$recipients = RemindLib::getUnpaidRecipients($eStructureAmap, $cDistributionDue[$eDistribution['id']], salesOnly: TRUE);

		$this->assertEquals([$eSaleLate['id']], array_map(fn(array $payer) => $payer['payer']['id'], $recipients[$eCustomer['id']]['payers']), 'l\'e-mail du onzième jour ne porte pas la seule vente rattrapée');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente rattrapée ne part pas au onzième jour');
		$this->assertEquals([$eSaleOnTime['id'], $eSaleLate['id']], $this->reminded($eSaleOnTime, $eSaleLate), 'au onzième jour, les deux ventes ne sont pas rappelées');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'un second passage relance de nouveau');

	}

	public function testASaleOverThirtyDaysStaysWithARecentOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution, $eCustomer] = $this->engagedScene();

		$this->engageSecond($eStructureAmap, $cDistribution, $eCustomer, $ePoint);

		[$eDistribution, $eSaleLate] = $this->catchUp($eStructureAmap, $eContract, $cDistribution);

		$eSaleOld = $this->saleOf($eDistribution, $this->structureSecond);

		$this->assertEquals(\selling\Sale::DELIVERED, $this->status($eSaleOld), 'témoin : la vente du producteur aux informations complètes n\'est pas livrée');

		$this->setClock($this->after($eDistribution, 38).' 09:00:00');

		$this->legalize($this->structureFirst);
		$this->deliver($eStructureAmap);

		$this->setClock($this->after($eDistribution, 39).' 09:00:00');

		$this->assertEquals(1, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'la vente rattrapée ne part pas au trente-neuvième jour');
		$this->assertEquals([$eSaleLate['id']], $this->reminded($eSaleOld, $eSaleLate), 'la vente livrée il y a plus de trente jours part avec la vente rattrapée');

	}

	/** La scène du rattrapage : un contrat, un adhérent engagé, la vente de la première date restée confirmée. */
	private function catchUpScene(): array {

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->engagedScene();

		[$eDistribution, $eSale] = $this->catchUp($eStructureAmap, $eContract, $cDistribution);

		return [$eStructureAmap, $eDistribution, $eSale];

	}

	/** Un contrat réglé à la distribution et un adhérent joignable engagé sur toute la saison. */
	private function engagedScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		// Sans `build()`, comme `RemindUnpaidTest::modeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$eCustomer = $this->member($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer];

	}

	/**
	 * Les ventes de la première date créées pour chaque producteur engagé, le rappel des règlements
	 * allumé, et le producteur du contrat juridique sans informations. Le lendemain de la
	 * distribution, la tâche laisse sa vente confirmée.
	 */
	private function catchUp(\structure\Structure $eStructureAmap, Contract $eContract, \Collection $cDistribution): array {

		$eDistribution = $this->nth($cDistribution, 0);

		foreach(Producer::model()->select(Producer::getSelection())->whereAmap($eStructureAmap)->getCollection() as $eProducer) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
		}

		$eSale = $this->saleOf($eDistribution, $this->structureFirst);

		$this->unlegalize($this->structureFirst);

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistribution, 1).' 09:00:00');

		$this->deliver($eStructureAmap);

		$this->assertEquals(\selling\Sale::CONFIRMED, $this->status($eSale), 'témoin : la vente du producteur sans informations est livrée');

		return [$eDistribution, $eSale];

	}

	/**
	 * Un second producteur, la ferme de `structureSecond`, avec son contrat réglé à la distribution
	 * sur toutes les dates et l'adhérent engagé, comme `CloseRefusedTest::retiredScene()`.
	 */
	private function engageSecond(\structure\Structure $eStructureAmap, \Collection $cDistribution, \selling\Customer $eCustomer, \shop\Point $ePoint): void {

		$this->connect(self::USER);

		$eStructureSecond = $this->getStructure($this->structureSecond);
		$eProducerSecond = $this->link($this->structureSecond);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducerSecond, $cDistribution, ...$distributions);

		$eContractSecond = $this->contract(
			$eProducerSecond,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalogSecond = $this->ownCatalog($this->shop($eStructureAmap), $eStructureSecond);
		$eProductSecond = $this->product(4.5, $eStructureSecond);

		$this->offer($eCatalogSecond, $eProductSecond, $eStructureSecond);
		$this->line($eContractSecond, $eProductSecond, $eCatalogSecond);
		$this->open($eContractSecond);

		// Sans `build()`, comme pour le premier contrat.
		$this->tune($eContractSecond, ['paymentMode' => Contract::SALE]);

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContractSecond, $eCustomer, $eProductSecond, $ePoint, $cDistribution);

	}

	/** La vente de ce producteur à cette distribution. */
	private function saleOf(Distribution $eDistribution, int $structure): \selling\Sale {

		return \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->whereStructure($structure)
			->get();

	}

	/** Celles de ces ventes que la relance a rappelées, dans l'ordre où l'appel les nomme. */
	private function reminded(\selling\Sale ...$sales): array {

		$reminded = RemindUnpaid::model()
			->whereSale('IN', array_map(fn(\selling\Sale $eSale) => $eSale['id'], $sales))
			->getColumn('sale')
			->getIds();

		return array_values(array_filter(array_map(fn(\selling\Sale $eSale) => $eSale['id'], $sales), fn(int $sale) => in_array($sale, $reminded, TRUE)));

	}

	/** Le rappel des règlements allumé, comme le bureau l'allume depuis la page des Rappels. */
	private function turnOn(\structure\Structure $eStructureAmap): void {

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateRemind', [
			'amap' => $eStructureAmap['id'],
			'remindDistributionDays' => '',
			'remindPaymentDays' => '1'
		]), 'le réglage des règlements s\'enregistre');

		$this->forgetSeed();

	}

	/** La tâche, bornée à l'AMAP du décor : sur tout le parc, elle livrerait aussi les ventes de la dev. */
	private function deliver(\structure\Structure $eStructureAmap): void {
		SaleLib::deliverDueByAmap($eStructureAmap);
	}

	/**
	 * Écrites en direct et non par `build()`, comme `ProducerLegalTest::legalize()` : la fiche légale
	 * n'est pas ce que ce test éprouve, il veut les trois colonnes que lit `getLegalMissing()`.
	 */
	private function legalize(int $structure): void {

		\structure\Structure::model()->update($this->getStructure($structure), [
			'isLegal' => TRUE,
			'legalName' => 'zzTest '.$structure,
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

	}

	/** Une structure juridique sans nom, ville ni SIRET, comme `ProducerLegalTest::unlegalize()`. */
	private function unlegalize(int $structure): void {

		\structure\Structure::model()->update($this->getStructure($structure), [
			'isLegal' => TRUE,
			'legalName' => NULL,
			'legalCity' => NULL,
			'siret' => NULL
		]);

	}

	private function status(\selling\Sale $eSale): string {

		return \selling\Sale::model()
			->select(['preparationStatus'])
			->whereId($eSale)
			->get()['preparationStatus'];

	}

	/** Le jour qui suit cette distribution de tant de jours. */
	private function after(Distribution $eDistribution, int $days): string {
		return new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+'.$days.' days')->format('Y-m-d');
	}

	/** La configuration telle que la passe la lit. */
	private function configuration(\structure\Structure $eStructureAmap): Configuration {

		return Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'remindPaymentDays'])
			->whereAmap($eStructureAmap)
			->get();

	}

	/** Un adhérent joignable, dont l'adresse ne fait partir aucun e-mail en dev. */
	private function member(\structure\Structure $eStructureAmap, string $firstName): \selling\Customer {

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		$fw = new \FailWatch();

		$eCustomer->build(['email'], ['email' => 'zztest-catchup-'.uniqid().'@example.org'], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse de '.$firstName.' refusée : '.json_encode($fw->get())));

		\selling\CustomerLib::update($eCustomer, ['email']);

		return $eCustomer;

	}

}
?>
