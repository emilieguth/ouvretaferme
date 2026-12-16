<?php
namespace amap;

/**
 * La réponse du producteur à l'annulation que le bureau demande en retirant un adhérent de l'AMAP
 * (arbitrages sur G9-25, H1, H2 et H10, puis refus-sans-suite le 04/12).
 *
 * Ce qui s'y prouve :
 * 1. « À traiter » du producteur porte l'annulation avec ses deux gestes, et l'accord qu'il prépare
 *    déduit les paniers qui sortent ;
 * 2. accepter résilie la souscription la veille de la première distribution encore ouverte : ses
 *    dates à venir sortent et aucune feuille ne la porte plus, aucune somme ne naît, et le courriel à
 *    l'adhérent ne dit aucun argent ;
 * 3. une souscription qui n'a pas commencé finit le jour où elle commençait, comme celle que remplace
 *    un changement de formule (`SubscriptionRequestLib::sign()`) : aucune date, aucune ligne de vente,
 *    aucune feuille, ni au bilan ; son document d'engagement dit qu'aucune distribution n'a été prise ;
 * 4. l'état de la souscription porte l'annulation qui attend, et la perd quand le producteur la refuse ;
 * 5. la réintégration de l'adhérent retire l'annulation qui attend sans défaire celle qui est
 *    acceptée, et retire de la fiche le refus d'une annulation ;
 * 6. deux accords lus ensemble n'en écrivent qu'un, l'accord tient le verrou de l'AMAP, et une
 *    souscription résiliée entre-temps refuse l'accord, qui ne se dit pas fait, et quitte « À traiter ».
 *
 * Le refus d'une annulation, qui clôt la demande sans rien laisser au bureau, se prouve dans
 * `SubscriptionRefusedCancel`.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 20 semaines à 12,50 € le panier réglée par la
 * cagnotte. Les courses de verrou jouent sur le décor semé pour elles (`seedRace()`).
 *
 * Lancement : dev/test package=amap file=SubscriptionCancelRequest
 */
class SubscriptionCancelRequestTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function init(): void {

		parent::init();

		$this->seedRace();

	}

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : la demande, l'accord et le refus passent par `SendLib`, et une adresse
		// du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheProducerReadsTheCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene('Agathe', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		$cSubscriptionRequest = SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract));

		$this->assertEquals([$eSubscriptionRequest['id']], $cSubscriptionRequest->getIds(), '« À traiter » ne porte pas l\'annulation');

		$this->connect($this->userProducer);

		$html = new SubscriptionRequestUi()->getProducer($cSubscriptionRequest);
		$eSubscriptionRequestPrepared = $cSubscriptionRequest->first();

		$this->assertTrue(str_contains($html, 'subscriptionRequest:doAccept') and str_contains($html, SubscriptionRequestUi::urlRefuse($eSubscriptionRequestPrepared, 'subscription')), 'la carte ne porte pas les deux gestes');
		$this->assertTrue($eSubscriptionRequestPrepared['amountDeducted'] > 0, 'l\'accord préparé ne déduit pas les paniers qui sortent');

	}

	public function testAcceptingEndsTheSubscriptionBeforeTheFirstOpenDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription, $cDistribution] = $this->cancelScene('Bastien', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);
		$eSubscriptionRequestPrepared = $this->prepared($eSubscriptionRequest);

		$eDistributionFirst = $eSubscriptionRequestPrepared['eDistributionFirst'];
		$dateFirst = $this->getDeliveryDate($eDistributionFirst);

		$this->accept($eSubscriptionRequest);

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[Subscription::CANCELED, new \DateTimeImmutable($dateFirst)->modify('-1 day')->format('Y-m-d')],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt']],
			'la souscription n\'est pas résiliée la veille de la première distribution ouverte'
		);
		$this->assertEquals(
			[SubscriptionRequest::ACCEPTED, $eDistributionFirst['id']],
			[SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['distribution']['id']],
			'la demande n\'est pas acceptée depuis la première distribution ouverte'
		);

		$dates = $this->dates($eSubscription);

		$this->assertEquals([], array_filter($dates, fn(string $date) => $date >= $dateFirst), 'des dates à venir restent à la souscription résiliée');
		$this->assertTrue($dates !== [], 'les dates livrées sortent de la souscription');
		$this->assertFalse($this->onSheet($eContract, $eDistributionFirst, $eSubscription), 'la feuille de la première distribution ouverte porte encore la souscription');

		$mail = implode('', MailUi::getSubscriptionRequestCancelAcceptedMail(SubscriptionRequestLib::getForMail($eSubscriptionRequestPrepared)));

		$this->assertFalse(str_contains($mail, '€'), 'le courriel à l\'adhérent dit de l\'argent');

	}

	public function testANotStartedSubscriptionEndsWhereItStarted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription, $cDistribution] = $this->cancelScene('Élise', NULL);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		$this->accept($eSubscriptionRequest);

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[Subscription::CANCELED, $eSubscription['startAt']],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt']],
			'la souscription qui n\'a pas commencé ne finit pas le jour où elle commençait'
		);
		$this->assertEquals([], $this->dates($eSubscription), 'la souscription qui n\'a pas commencé garde des dates');
		$this->assertTrue(SaleLib::getBySubscriptionAfter($eSubscriptionRead, '1970-01-01')->empty(), 'la souscription qui n\'a pas commencé garde une ligne de vente');

		foreach($cDistribution as $eDistribution) {
			$this->assertFalse($this->onSheet($eContract, $eDistribution, $eSubscription), 'une feuille porte la souscription qui n\'a pas commencé');
		}

		$engagement = $this->engagement($eSubscriptionRead);

		$this->assertTrue(str_contains($engagement, s("Aucune distribution n'a été prise.")), 'le document d\'engagement ne dit pas qu\'aucune distribution n\'a été prise');
		$this->assertFalse(str_contains($engagement, s("Les distributions sont prises jusqu'au {endAt}.", ['endAt' => \util\DateUi::textual($eSubscriptionRead['endAt'], \util\DateUi::DATE)])), 'le document d\'engagement dit prises des distributions qui ne l\'ont pas été');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRestore', ['id' => $eCustomer['id']]), 'témoin : la réintégration est refusée');

		// Sans `build()` ni le formulaire, qui ne vérifieraient ici que l'ordre des deux dates : le décor
		// veut une adhésion qui couvre toute la saison, pour que seul le bilan décide de la souscription.
		$eMembership = MembershipLib::getNew($this->getStructure($this->amap), $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$cCustomer = CsvLib::getExportBalance($this->getStructure($this->amap), TRUE);

		$this->assertEquals(0, $cCustomer[$eCustomer['id']]['contracts'], 'le bilan compte la souscription qui n\'a pris aucune distribution');

	}

	public function testTheStateSaysTheCancelWhileItWaits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->cancelScene('Nina', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		[$status, $eSubscriptionRequestWaiting] = $this->state($eSubscription);

		$this->assertEquals(Subscription::SIGNED, $status, 'témoin : la souscription n\'est plus signée quand l\'annulation attend');
		$this->assertTrue($eSubscriptionRequestWaiting->is($eSubscriptionRequest), 'l\'état ne porte pas l\'annulation qui attend le producteur');

		$this->refused($eSubscriptionRequest, $this->userProducer);

		[$status, $eSubscriptionRequestWaiting] = $this->state($eSubscription);

		$this->assertEquals([Subscription::SIGNED, TRUE], [$status, $eSubscriptionRequestWaiting->empty()], 'l\'annulation refusée ne rend pas l\'état « Signée »');

	}

	public function testAnAcceptedCancelIsSaidOnTheRecords(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->cancelScene('Léonie', 2);

		$this->accept($this->requested($eCustomer, $eSubscription));

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertTrue(SubscriptionRequestLib::getReplacedBySubscription($eSubscriptionRead)->empty(), 'une annulation acceptée se lit comme un changement de formule signé');

	}

	public function testARestoredMemberLeavesNoRefusalOnTheSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->cancelScene('Paule', 2);

		$this->refused($this->requested($eCustomer, $eSubscription), $this->userProducer);

		$this->assertTrue(SubscriptionRequestLib::getRefusedCancelBySubscription($this->read($eSubscription))->notEmpty(), 'témoin : la fiche ne dit pas le refus');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRestore', ['id' => $eCustomer['id']]), 'témoin : la réintégration est refusée');

		$this->assertTrue(SubscriptionRequestLib::getRefusedCancelBySubscription($this->read($eSubscription))->empty(), 'la fiche d\'un adhérent réintégré dit encore le refus de l\'annulation');
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'la souscription d\'un adhérent réintégré est résiliée');

	}

	public function testARestoredMemberWithdrawsTheWaitingCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene('Rose', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		$this->connect(self::USER);

		$this->assertEquals(['amap', 'Customer::restored'], $this->restored($eCustomer), 'la réintégration sans souscription résiliée ne le dit pas ainsi');
		$this->assertEquals(SubscriptionRequest::WITHDRAWN, SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['status'])['status'], 'l\'annulation qui attend le producteur reste ouverte après la réintégration');
		$this->assertEquals(0, SubscriptionRequestLib::getWaitingByProducer($eContract['producer'])->count(), 'le producteur garde l\'annulation d\'un adhérent réintégré à traiter');

		$this->connect($this->userProducer);

		$this->assertTrue($this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']])[0] !== \ReloadAction::class, 'le producteur accepte l\'annulation d\'un adhérent réintégré');
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'la souscription d\'un adhérent réintégré est résiliée');

	}

	public function testARestoredMemberKeepsTheAcceptedCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->cancelScene('Rosa', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);
		$this->accept($eSubscriptionRequest);

		$this->connect(self::USER);

		$this->assertEquals(['amap', 'Customer::restoredCanceled'], $this->restored($eCustomer), 'la réintégration ne dit pas que la souscription résiliée le reste');
		$this->assertEquals(SubscriptionRequest::ACCEPTED, SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['status'])['status'], 'la réintégration défait l\'annulation acceptée');
		$this->assertEquals(Subscription::CANCELED, $this->read($eSubscription)['status'], 'la réintégration rouvre la souscription résiliée');

	}

	public function testARestoredMemberAfterTheContractSaysNothingCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene('Rosine', 2);

		$this->accept($this->requested($eCustomer, $eSubscription));

		$this->setClock(new \DateTimeImmutable($eContract['endAt'])->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->connect(self::USER);

		$this->assertEquals(['amap', 'Customer::restored'], $this->restored($eCustomer), 'la réintégration dit résiliée une souscription dont le contrat est fini');
		$this->assertEquals(Subscription::CANCELED, $this->read($eSubscription)['status'], 'témoin : la souscription n\'est pas résiliée');

	}

	/**
	 * La réintégration tient l'AMAP avant de retirer l'annulation, comme l'accord avant de la lire : le
	 * geste qui la tient déjà la fait attendre.
	 */
	public function testTwoProcessesRestoreAfterTheAmapLock(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription, $user] = $this->raceScene('Roseline');

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription, $user);
		$eCustomerRead = \selling\CustomerLib::getById($eCustomer['id']);

		$this->assertWaitsForTheLock(
			$this->lockTheAmap(),
			fn() => CustomerLib::restore($eContract['producer']['amap'], $eCustomerRead),
			'la réintégration n\'attend pas le verrou de l\'AMAP'
		);

		$this->assertEquals(SubscriptionRequest::WITHDRAWN, SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['status'])['status'], 'témoin : la réintégration ne retire pas l\'annulation');

	}

	/** La réintégration depuis la fiche, et le message de succès qu'elle donne. */
	private function restored(\selling\Customer $eCustomer): array {

		$action = $this->executePageAction('amap/customer:doRestore', ['id' => $eCustomer['id'], 'origin' => 'customer']);

		$this->assertTrue($action instanceof \ReloadAction, 'témoin : la réintégration est refusée');

		return [
			new \ReflectionProperty(\ReloadAction::class, 'package')->getValue($action),
			new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)
		];

	}

	public function testTwoAcceptsWriteOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->cancelScene('Hugo', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		$this->connect($this->userProducer);

		$eSubscriptionRequestFirst = $this->prepared($eSubscriptionRequest);
		$eSubscriptionRequestSecond = $this->prepared($eSubscriptionRequest);

		$fw = new \FailWatch();

		SubscriptionRequestLib::accept($eSubscriptionRequestFirst);

		$this->assertTrue($fw->ok(), 'le premier accord est refusé');

		SubscriptionRequestLib::accept($eSubscriptionRequestSecond);

		$this->assertTrue($fw->has('SubscriptionRequest::answered'), 'le second accord n\'est pas refusé pour la réponse déjà donnée');
		$this->assertEquals(Subscription::CANCELED, $this->read($eSubscription)['status'], 'témoin : le premier accord ne résilie pas la souscription');

	}

	/**
	 * L'accord tient l'AMAP avant la demande : le geste qui la tient déjà, comme l'annulation d'une
	 * distribution qui recompte les échéances des mêmes souscriptions, le fait attendre. La demande de la
	 * course est déjà refusée, l'accord la refuse derrière le verrou.
	 */
	public function testTwoProcessesAcceptAfterTheAmapLock(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription, $user] = $this->raceScene('Laure');

		$eSubscriptionRequest = $this->refused($this->requested($eCustomer, $eSubscription, $user), $user);
		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());

		$this->assertWaitsForTheLock(
			$this->lockTheAmap(),
			fn() => SubscriptionRequestLib::accept($eSubscriptionRequestRead),
			'l\'accord n\'attend pas le verrou de l\'AMAP'
		);

	}

	/** Le verrou de l'AMAP des courses, que prennent tous les gestes qui recomptent les échéances de ses souscriptions. */
	private function lockTheAmap(): string {
		return '\\amap\\DistributionLib::lockAmap(new \\structure\\Structure([\'id\' => '.$this->raceAmap.']));';
	}

	public function testASubscriptionResiliatedMeanwhileLeavesTheCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene('Jules', 2);

		$eSubscriptionRequest = $this->requested($eCustomer, $eSubscription);

		$eSubscriptionRead = $this->read($eSubscription);
		$eSubscriptionRead['status'] = Subscription::CANCELED;

		// Sans `build()` ni la page de la fiche : le décor veut l'état que la résiliation du producteur
		// laisse sur la souscription, pas ce qu'elle retire autour.
		SubscriptionLib::update($eSubscriptionRead, ['status']);

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::subscription.canceled'], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord sur une souscription déjà résiliée se dit fait');
		$this->assertEquals(SubscriptionRequest::WAITING, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'l\'accord refusé écrit la demande');
		$this->assertTrue(SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract))->empty(), '« À traiter » porte une demande sur une souscription déjà résiliée');

		// Le refus reste ouvert : il ne touche pas à la souscription, dont la résiliation n'est pas la sienne.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Déjà fait de mon côté']), 'le refus sur une souscription déjà résiliée échoue');
		$this->assertTrue(SubscriptionRequestLib::getRefusedCancelBySubscription($this->read($eSubscription))->empty(), 'la fiche d\'une souscription résiliée dit encore le refus de son annulation');

	}

	/**
	 * Une souscription signée sur le contrat du décor des courses, et le compte qui en tient le bureau et
	 * le producteur. Ses dates sont validées hors de la transaction de la méthode : une saison posée
	 * dedans, comme par `cancelScene()`, y prendrait le verrou de l'AMAP (`DistributionLib::createCollection()`),
	 * et le processus à part l'attendrait jusqu'à la fin de la méthode.
	 */
	private function raceScene(string $firstName): array {

		$user = \user\UserLib::getByEmail(self::EMAIL_RACE, ['id'])['id'];

		$this->connect($user);

		$eStructureAmap = $this->getStructure($this->raceAmap);
		$eContract = ContractLib::getById($this->raceContract, Contract::getSelection());

		$cDistribution = DistributionHolderLib::getUpcomingByProducer($this->producer($eContract))
			->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] <= $eContract['endAt']);

		$eCustomer = $this->customer($eStructureAmap, $firstName, new \user\User(), 'zz'.strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $firstName)).'-annulation@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, ContractProductLib::getByContract($eContract)->first()['product'], $this->point($eStructureAmap), $cDistribution);

		return [
			$eContract,
			\selling\CustomerLib::getById($eCustomer['id']),
			$this->read($eSubscription),
			$user
		];

	}

	/**
	 * La saison réglée par la cagnotte, et l'horloge au matin de la distribution de ce rang, ou avant la
	 * saison.
	 */
	private function cancelScene(string $firstName, ?int $position): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$eCustomer = $this->customer($eStructureAmap, $firstName, new \user\User(), 'zz'.strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $firstName)).'-annulation@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		if($position !== NULL) {
			$this->setClock($this->getDeliveryDate($this->nth($cDistribution, $position)).' 08:00:00');
		}

		return [
			ContractLib::getById($eContract['id'], Contract::getSelection()),
			\selling\CustomerLib::getById($eCustomer['id']),
			$this->read($eSubscription),
			$cDistribution
		];

	}

	/** Le retrait par la page, au nom du bureau, qui demande l'annulation de la souscription. */
	private function requested(\selling\Customer $eCustomer, Subscription $eSubscription, int $user = self::USER): SubscriptionRequest {

		$this->connect($user);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]), 'témoin : le retrait est refusé');

		return SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

	}

	/** La demande comme la page de l'accord la lit. */
	private function prepared(SubscriptionRequest $eSubscriptionRequest): SubscriptionRequest {

		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());
		SubscriptionRequestLib::prepareChange($eSubscriptionRequestRead);

		return $eSubscriptionRequestRead;

	}

	private function accept(SubscriptionRequest $eSubscriptionRequest): void {

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord du producteur est refusé');

	}

	/** Les jours de livraison que la souscription garde. */
	private function dates(Subscription $eSubscription): array {

		$dates = [];

		foreach(SubscriptionDistributionLib::getBySubscription($eSubscription) as $eSubscriptionDistribution) {
			$dates[] = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];
		}

		return $dates;

	}

	private function onSheet(Contract $eContract, Distribution $eDistribution, Subscription $eSubscription): bool {

		$eProducer = $this->producer($eContract);

		SheetLib::fillProducer(DistributionLib::getById($eDistribution['id']), $eProducer);

		return $eProducer['cSubscription']->offsetExists($eSubscription['id']);

	}

	/**
	 * Ce que les écrans lisent pour dire l'état de la souscription : son statut, et l'annulation qui
	 * attend le producteur (`SubscriptionRequestLib::fillCancelWaitingBySubscriptions()`).
	 */
	private function state(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]));

		return [$eSubscriptionRead['status'], $eSubscriptionRead['eSubscriptionRequestCancelWaiting']];

	}

	/** Le refus du producteur, au nom de ce compte, avec son mot. */
	private function refused(SubscriptionRequest $eSubscriptionRequest, int $user): SubscriptionRequest {

		$this->connect($user);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Je préfère en parler avec elle']), 'témoin : le producteur ne refuse pas l\'annulation');

		return $eSubscriptionRequest;

	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

}
?>
