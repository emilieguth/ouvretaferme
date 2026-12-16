<?php
namespace amap;

/**
 * Reconduire vers un contrat les souscriptions d'une saison passée (G4, morceau 2).
 *
 * Ce qui s'y prouve :
 * 1. le rapport, avant toute écriture, reprend les engagements signés et écarte, chacun avec sa
 *    raison, l'adhérent déjà présent sur la cible, celui qui a quitté le collectif, celui dont la
 *    formule n'a pas d'équivalent et celui à qui manque l'adhésion ; un brouillon de la source n'y
 *    paraît pas ;
 * 2. les brouillons créés portent toutes les dates qui restent à la cible, sans les absences de la
 *    source, et les échéances de la cible, non celles de la source (§ 7 du cadrage) ;
 * 3. seules les lignes cochées partent, et rejouer le geste ne crée aucun doublon ;
 * 4. une cible en brouillon refuse le geste, au panneau comme à l'écriture ;
 * 5. la roue de la fiche ne propose le geste que s'il existe une saison à reprendre, brouillon compris ;
 * 6. le panneau dit, sans bloquer, que les souscriptions reprises dépassent les places qui restent à
 *    la cible, et ne dit rien quand elle ne les limite pas ou qu'elles y tiennent (G4b) ;
 * 7. une part et demie prise au poids ne se reconduit pas sur la même formule passée à la pièce.
 *
 * Décor : celui de `SubscriptionFixtureTest`. La source est le contrat de la scène, signé par les
 * adhérents ; la cible est un second contrat du même rattachement, ouvert le lendemain de la
 * première distribution, donc sur les sept qui suivent. Une seule saison porte les deux : le décor
 * ne sait pas poser de distributions dans le passé, et la reconduction ne regarde que l'ordre des
 * débuts.
 *
 * Lancement : dev/test package=amap file=ContractRenew
 */
class ContractRenewTest extends SubscriptionFixtureTest {

	public function testTheReportNamesWhoIsTakenAndWhoIsLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org');
		$eCustomerCarla = $this->customer($eStructureAmap, 'Carla', email: 'zzrenew.carla@example.org');
		$eCustomerDora = $this->customer($eStructureAmap, 'Dora', email: 'zzrenew.dora@example.org');
		$eCustomerEva = $this->customer($eStructureAmap, 'Eva', email: 'zzrenew.eva@example.org');

		$this->engage($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractFrom, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractFrom, $eCustomerDora, $eProduct, $ePoint, $cDistribution);

		// Une formule que la cible ne porte pas : `product()` tire un nom unique, donc ni le produit ni
		// le nom ne lui trouvent d'équivalent.
		$eProductOther = $this->formula($eContractFrom, 5.0);

		$this->engage($eStructureAmap, $eContractFrom, $eCustomerEva, $eProductOther, $ePoint, $cDistribution);

		// Un brouillon sur la source n'engage personne, il ne se reconduit pas.
		$this->subscribe($eStructureAmap, $eContractFrom, $this->post($eContractFrom, $eCustomerCarla, $eProduct, $ePoint, $cDistribution->getIds()));

		// Bruno a déjà son brouillon sur la cible.
		$this->subscribe($eStructureAmap, $eContractTo, $this->post($eContractTo, $eCustomerBruno, $eProduct, $ePoint, $this->remaining($eContractTo)));

		// Dora quitte le collectif par le Lib et sans `build()` : `build()` ne vérifierait que la valeur
		// de l'énumération, posée ici par sa constante, et le geste « Retirer » du bureau n'est pas ce
		// que le test éprouve.
		$eCustomerDora['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerDora, ['status']);

		$eSubscriptionNew = SubscriptionLib::getNewForRenewal($eContractTo);

		$this->assertEquals(NULL, SubscriptionLib::getRenewRefusal($eSubscriptionNew), 'la cible ouverte refuse la reconduction');

		$this->assertEquals([
			$eCustomerAlice['id'] => SubscriptionLib::RENEWAL_READY,
			$eCustomerBruno['id'] => SubscriptionLib::RENEWAL_PRESENT,
			$eCustomerDora['id'] => SubscriptionLib::RENEWAL_CUSTOMER,
			$eCustomerEva['id'] => SubscriptionLib::RENEWAL_PRODUCT
		], $this->report(SubscriptionLib::getRenewal($eContractFrom, $eSubscriptionNew)), 'le rapport ne range pas chaque adhérent à sa place');

		// L'adhésion exigée se pose sur la souscription neuve comme `prepareMembership()` la pose quand
		// le collectif l'allume, et personne n'a d'adhésion à jour dans le décor : l'invitation la
		// renouvelle, et l'adhérent reste invitable.
		$eSubscriptionNew['membershipRequired'] = TRUE;
		$eSubscriptionNew['cCustomerMembershipValid'] = new \Collection();

		$this->assertEquals(SubscriptionLib::RENEWAL_READY, $this->report(SubscriptionLib::getRenewal($eContractFrom, $eSubscriptionNew))[$eCustomerAlice['id']], 'l\'adhérent sans adhésion à jour est écarté de l\'invitation');

	}

	/**
	 * La reconduction rebâtit les parts sur celles d'avant et passe par l'étape des parts entières :
	 * une part et demie prise au poids ne se reconduit pas sur la même formule passée à la pièce.
	 */
	public function testFractionalPartsDoNotRenewOnAPieceFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$this->weigh($eProduct);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org');

		$this->engageParts($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution, '1.5');
		$this->engageParts($eStructureAmap, $eContractFrom, $eCustomerBruno, $eProduct, $ePoint, $cDistribution, '2');

		$eProduct['unit'] = new \product\Unit();
		\product\Product::model()->select(['unit'])->update($eProduct);

		$this->assertEquals([
			$eCustomerAlice['id'] => SubscriptionLib::RENEWAL_REFUSED,
			$eCustomerBruno['id'] => SubscriptionLib::RENEWAL_READY
		], $this->report(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo))), 'une part et demie se reconduit sur une formule à la pièce, ou deux parts ne se reconduisent plus');

	}

	/** La souscription signée d'un adhérent sur ce nombre de parts. */
	private function engageParts(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, string $parts): Subscription {

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, ['number' => $parts] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	public function testTheDraftsTakeTheDatesAndTheScheduleOfTheTarget(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContractFrom, ['paymentDates' => [$this->day(31)]]);

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$this->tune($eContractTo, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(45), $this->day(60)]]);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org');
		$eCustomerCarla = $this->customer($eStructureAmap, 'Carla', email: 'zzrenew.carla@example.org');

		// Alice s'absente de la dernière distribution de la source : l'absence ne la suit pas.
		$kept = $cDistribution->getIds();
		array_pop($kept);

		$eSubscriptionAlice = $this->engage($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution, $kept);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractFrom, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractFrom, $eCustomerCarla, $eProduct, $ePoint, $cDistribution);

		// Carla n'est pas cochée.
		$action = $this->executePageAction('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionAlice['id'], (string)$eSubscriptionBruno['id']]
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'la reconduction est refusée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals(['created' => 2], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'le message ne compte pas les brouillons créés');

		$cSubscriptionTo = $this->drafts($eContractTo);

		$this->assertEquals([$eCustomerAlice['id'], $eCustomerBruno['id']], $this->customers($cSubscriptionTo), 'les brouillons ne sont pas ceux des lignes cochées');

		$remaining = $this->remaining($eContractTo);

		foreach($cSubscriptionTo as $eSubscription) {

			$this->assertEquals(Subscription::DRAFT, $eSubscription['status'], 'une souscription reconduite n\'est pas un brouillon');

			$cSubscriptionDistribution = SubscriptionDistribution::model()
				->select(['distribution', 'status'])
				->whereSubscription($eSubscription)
				->getCollection();

			$this->assertEquals(count($remaining), $cSubscriptionDistribution->count(), 'le brouillon ne porte pas toutes les dates qui restent à la cible');
			$this->assertEquals([], $cSubscriptionDistribution->find(fn(SubscriptionDistribution $e) => $e['status'] !== SubscriptionDistribution::KEPT)->getIds(), 'une absence de la source est reprise');

			$dueDates = SubscriptionPayment::model()
				->select(['dueAt'])
				->whereSubscription($eSubscription)
				->sort(['dueAt' => SORT_ASC])
				->getCollection()
				->getColumn('dueAt');

			$this->assertEquals([$this->day(45), $this->day(60)], $dueDates, 'les échéances du brouillon ne sont pas celles de la cible');

		}

		// Rejouer : les deux sont déjà sur la cible, rien ne part et aucun doublon ne naît.
		$this->assertEquals([\FailAction::class, 'Contract::renew.empty'], $this->executePage('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionAlice['id'], (string)$eSubscriptionBruno['id']]
		]), 'le geste rejoué n\'est pas refusé');

		$this->assertEquals(2, $this->drafts($eContractTo)->count(), 'le geste rejoué crée des doublons');

	}

	/**
	 * Une adhérente dont la vente de la première date de la cible est déjà livrée ne se reconduit
	 * pas : le rapport l'écarte en nommant la date, et le geste crée les autres lignes cochées au lieu
	 * de tomber en entier sur elle.
	 */
	public function testAClosedSaleExcludesTheLineFromTheReport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org');

		$eSubscriptionAlice = $this->engage($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractFrom, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eDistributionClosed = $this->nth($cDistribution, 1);

		$cSale = SaleLib::createByDistribution($this->producer($eContractFrom), $eDistributionClosed);
		$eCustomerProducerAlice = SubscriptionLib::getById($eSubscriptionAlice['id'], ['customerProducer'])['customerProducer'];

		$this->updatePreparationStatus($cSale->find(fn(\selling\Sale $eSale) => $eSale['customer']->is($eCustomerProducerAlice), limit: 1), \selling\Sale::DELIVERED);

		$cSubscriptionSource = $this->panelData($eContractTo)->cSubscriptionSource;
		$eSubscriptionExcluded = $cSubscriptionSource->find(fn(Subscription $eSubscription) => $eSubscription['customer']->is($eCustomerAlice), limit: 1);

		$this->assertEquals(SubscriptionLib::RENEWAL_PREPARING, $this->report($cSubscriptionSource)[$eCustomerAlice['id']], 'le rapport n\'écarte pas l\'adhérente dont la vente est livrée');
		$this->assertEquals([$eDistributionClosed['id']], $eSubscriptionExcluded['cDistributionPreparing']->getIds(), 'le rapport ne nomme pas la date dont la vente est livrée');

		$action = $this->executePageAction('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionAlice['id'], (string)$eSubscriptionBruno['id']]
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'la reconduction tombe en entier sur la ligne écartée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals([$eCustomerBruno['id']], $this->customers($this->drafts($eContractTo)), 'la ligne écartée est reconduite, ou l\'autre ne l\'est pas');

	}

	public function testATargetInDraftRefusesTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContractFrom, $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org'), $eProduct, $ePoint, $cDistribution);

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution, open: FALSE);

		$action = $this->executePageAction('amap/contract:renew', ['id' => $eContractTo['id']], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau ne s\'ouvre pas sur une cible en brouillon ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(SubscriptionLib::RENEW_DRAFT, $data->refusal, 'le panneau ne dit pas que la cible est en brouillon');
		$this->assertEquals(0, $data->cSubscriptionSource->count(), 'le panneau propose un rapport sur une cible en brouillon');

		$this->assertEquals([\FailAction::class, 'Contract::renew.refused'], $this->executePage('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscription['id']]
		]), 'une cible en brouillon reçoit des souscriptions');

		$this->assertEquals(0, $this->drafts($eContractTo)->count(), 'une cible en brouillon a reçu des souscriptions');

	}

	public function testThePanelSaysWhenTheDraftsExceedThePlaces(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		foreach(['Alice', 'Bruno', 'Carla'] as $name) {
			$this->engage($eStructureAmap, $eContractFrom, $this->customer($eStructureAmap, $name, email: 'zzrenew.'.strtolower($name).'@example.org'), $eProduct, $ePoint, $cDistribution);
		}

		// Aucune limite.
		$this->assertEquals([NULL, 3], $this->places($eContractTo), 'le panneau compte une limite sur un contrat qui ne limite pas ses places');

		// Trois places pour trois reprises : elles tiennent.
		$this->tune($eContractTo, ['places' => 3]);

		$this->assertEquals([3, 3], $this->places($eContractTo), 'le panneau ne compte pas trois places pour trois reprises');

		// Deux places pour trois reprises.
		$this->tune($eContractTo, ['places' => 2]);

		$this->assertEquals([2, 3], $this->places($eContractTo), 'le panneau ne compte pas les places et les reprises');
		$this->assertTrue(str_contains($this->panel($eContractTo), 'contract:doRenew'), 'le dépassement bloque le geste');

		// Une place, et une signature sur la cible qui la prend : il n'en reste plus.
		$this->tune($eContractTo, ['places' => 1]);

		$this->assertEquals([1, 3], $this->places($eContractTo), 'le panneau ne compte pas la dernière place');

		$this->engage($eStructureAmap, $eContractTo, $this->customer($eStructureAmap, 'Dora', email: 'zzrenew.dora@example.org'), $eProduct, $ePoint, new \Collection(), $this->remaining($eContractTo));

		$this->assertEquals(SubscriptionLib::RENEW_FULL, SubscriptionLib::getRenewRefusal(SubscriptionLib::getNewForRenewal($eContractTo)), 'la cible pleine reçoit des reconduites');

		// Des places ramenées sous le nombre de signées laissent un compte négatif, et le contrat
		// reste plein.
		$this->tune($eContractTo, ['places' => 0]);

		$this->assertEquals(SubscriptionLib::RENEW_FULL, SubscriptionLib::getRenewRefusal(SubscriptionLib::getNewForRenewal($eContractTo)), 'une cible dont les places sont passées sous les signées reçoit des reconduites');

	}

	public function testTheGearOffersTheGestureOnlyWithASource(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		// La source n'a encore aucun engagement : ce n'en est pas une.
		$this->assertFalse(str_contains($this->gear($eContractTo), ContractUi::urlRenew($eContractTo)), 'la roue propose de reconduire sans saison à reprendre');

		$this->engage($eStructureAmap, $eContractFrom, $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org'), $eProduct, $ePoint, $cDistribution);

		$this->assertTrue(str_contains($this->gear($eContractTo), ContractUi::urlRenew($eContractTo)), 'la roue ne propose pas de reconduire vers une cible qui a une source');

		// Une cible en brouillon garde l'entrée : le panneau y donne sa raison et le lien qui publie.
		$eContractDraft = $this->target($eContractFrom, $eProduct, $cDistribution, open: FALSE);

		$this->assertTrue(str_contains($this->gear($eContractDraft), ContractUi::urlRenew($eContractDraft)), 'la roue d\'une cible en brouillon perd l\'entrée qui mène à sa raison');

	}

	/**
	 * L'en-tête de la fiche côté producteur, rendu sur ce que sa page prépare. Par l'UI et non par
	 * `renderView()`, pour la raison écrite dans `ContractDuplicateSeason` : deux vues du package
	 * déclarent le même nom, et le registre lève sur le second.
	 */
	private function gear(Contract $eContract): string {

		$eProducer = $this->producer($eContract);

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'], [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la fiche du contrat ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new ContractUi()->getHeader($data->eStructure, $data->eProducer, $data->eContract, Contract::PRODUCER);

	}

	/**
	 * La cible : un second contrat du même rattachement, commencé à la deuxième distribution de la
	 * saison, avec la même formule.
	 */
	private function target(Contract $eContractFrom, \product\Product $eProduct, \Collection $cDistribution, bool $open = TRUE): Contract {

		$eProducer = $this->producer($eContractFrom);

		$eContractTo = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 1)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractTo, $eProduct, ContractProductLib::getByContract($eContractFrom)->first()['catalog']);

		if($open) {
			$this->open($eContractTo);
		}

		return ContractLib::getByProducerAndId($eProducer, $eContractTo['id']);

	}

	/** Le corps du panneau de reconduction, tel que la page l'a préparé. */
	private function panel(Contract $eContract): string {

		$data = $this->panelData($eContract);

		return new ContractUi()->renew($data->e, $data->cContractSource, $data->eContractSource, $data->cSubscriptionSource, $data->refusal, $data->placesLeft, $data->placesReady)->body;

	}

	/** Ce que la page du panneau de reconduction prépare. */
	private function panelData(Contract $eContract): \stdClass {

		$action = $this->executePageAction('amap/contract:renew', ['id' => $eContract['id']], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau de reconduction ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les places qui restent sur la cible, `NULL` sans limite, et celles que prendraient les reprises. */
	private function places(Contract $eContract): array {

		$data = $this->panelData($eContract);

		return [$data->placesLeft, $data->placesReady];

	}

	/** Les distributions qui restent à un contrat, celles qu'une souscription neuve y retiendrait. */
	private function remaining(Contract $eContract): array {

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['cDistributionContract'] = ContractLib::getDistributionsByContract($eContract);

		return SubscriptionLib::getRemaining($eSubscription)->getIds();

	}

	/** @return array<int, string> le sort de chaque ligne du rapport, par adhérent */
	private function report(\Collection $cSubscriptionSource): array {

		$report = [];

		foreach($cSubscriptionSource as $eSubscription) {
			$report[$eSubscription['customer']['id']] = $eSubscription['renewal'];
		}

		ksort($report);

		return $report;

	}

	private function drafts(Contract $eContract): \Collection {

		return Subscription::model()
			->select(['id', 'customer', 'status'])
			->whereContract($eContract)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** @return int[] */
	private function customers(\Collection $cSubscription): array {

		$customers = [];

		foreach($cSubscription as $eSubscription) {
			$customers[] = $eSubscription['customer']['id'];
		}

		sort($customers);

		return $customers;

	}

}
?>
