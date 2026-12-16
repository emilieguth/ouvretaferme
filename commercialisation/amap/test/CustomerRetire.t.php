<?php
namespace amap;

/**
 * Le retrait d'un adhérent de l'AMAP par le bureau, contrat par contrat (planche glacon-9, thème 15).
 *
 * Ce qui s'y prouve :
 * 1. le panneau porte, pour chaque souscription signée, son compte au jour du retrait (livré),
 *    « Garder » coché par défaut, jusqu'à la dernière distribution, et l'annulation qu'il demanderait
 *    au producteur ; il porte les permanences libérées, la plus proche en tête ;
 * 2. garder : le courriel à l'adhérent le dit, une ligne par permanence libérée, la fiche passe
 *    retirée, l'adhésion se termine ce jour, toutes les permanences à venir sont libérées et la
 *    passée reste, la souscription ne change pas et aucune demande ne naît ;
 * 3. annuler : une demande d'annulation attend le producteur, depuis la première distribution encore
 *    ouverte, et le courriel au producteur la dit ; l'adhérent ne peut pas
 *    la retirer, et « À traiter » du producteur la porte et la compte (sa réponse se prouve
 *    dans `SubscriptionCancelRequest.t.php`) ;
 * 4. une souscription où une demande attend déjà ne s'annule pas, le choix forgé ou manquant est
 *    refusé, et rien n'est écrit ;
 * 5. une demande de l'adhérent posée entre le panneau et l'envoi est retrouvée sous le verrou :
 *    l'annulation est refusée et le retrait entier défait ;
 * 6. le retrait et la réintégration partent chacun de leur état : la réintégration ne retire pas, et
 *    une fiche absorbée par une fusion ne se réintègre pas ;
 * 7. le panneau compte les producteurs que l'adhérent suit comme référent, ceux qui livrent encore
 *    l'AMAP seulement.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription réglée par la cagnotte au nom d'un adhérent relié au
 * compte salarié du décor. Le retrait se joue au nom du propriétaire de l'AMAP.
 *
 * Lancement : dev/test package=amap file=CustomerRetire
 */
class CustomerRetireTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : la demande au producteur et l'annonce à l'adhérent passent par `SendLib`,
		// et une adresse du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testThePanelSaysTheAccountAndTheOutcomes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eCustomer, $eSubscription, $cDistribution, , $eVolunteerNext, , $eVolunteerLater] = $this->retireScene();

		$data = $this->retirePanel($eCustomer);

		$this->assertEquals([$eSubscription['id']], $data->e['cSubscriptionRunning']->getIds(), 'le panneau ne porte pas la souscription signée de l\'adhérent');

		$eSubscriptionRunning = $data->e['cSubscriptionRunning']->first();
		$eSubscriptionRequest = $eSubscriptionRunning['eSubscriptionRequestCancel'];

		$this->assertEquals(CustomerLib::LEAVE_KEEP, $eSubscriptionRunning['leave'], '« Garder » n\'est pas le choix par défaut');
		$this->assertEquals(2, $eSubscriptionRunning['delivered'], 'les paniers livrés ne sont pas ceux d\'avant aujourd\'hui');
		$this->assertTrue($eSubscriptionRequest->acceptCancel(), 'l\'annulation est refusée sur une souscription signée sans demande');
		$this->assertEquals($this->getDeliveryDate($cDistribution->last()), $eSubscriptionRequest['eDistributionLast']['shopDate']['deliveryDate'], 'garder ne court pas jusqu\'à la dernière distribution');
		$this->assertEquals([$eVolunteerNext['id'], $eVolunteerLater['id']], $data->e['cVolunteerUpcoming']->getIds(), 'le panneau ne porte pas les deux permanences à venir, la plus proche en tête, sans la passée');

		$panel = new CustomerUi()->retire($eStructureAmap, $data->e)->body;

		$this->assertTrue($this->hasRadio($panel, 'leave['.$eSubscription['id'].']', CustomerLib::LEAVE_KEEP, 'checked'), '« Garder » n\'est pas coché');
		$this->assertTrue(str_contains($panel, 'name="notify"'), 'le bureau ne choisit pas de prévenir l\'adhérent');

	}

	public function testThePanelCountsTheActiveProducersFollowed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->retireScene();

		$this->assertEquals(0, $this->retirePanel($eCustomer)->referents, 'un adhérent qui ne suit aucun producteur en compte');

		$eProducer = $this->producer($eSubscription['contract']);
		$eProducerSecond = $this->link($this->structureSecond);

		// Sans `build()`, qui vérifierait que ce compte est désignable chez ce producteur : le décor
		// veut deux désignations en base, pas le formulaire qui les pose.
		ReferentLib::create(new Referent(['producer' => $eProducer, 'user' => $eCustomer['user']]));
		ReferentLib::create(new Referent(['producer' => $eProducerSecond, 'user' => $eCustomer['user']]));

		$this->assertEquals(2, $this->retirePanel($eCustomer)->referents, 'le panneau ne compte pas les deux producteurs que l\'adhérent suit');

		ProducerLib::archive($eProducerSecond);

		$this->assertEquals(1, $this->retirePanel($eCustomer)->referents, 'un producteur sorti de l\'AMAP compte encore parmi ceux que l\'adhérent suit');

	}

	public function testKeepingRetiresTheMemberOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription, , $eVolunteerPast, $eVolunteerNext, $eMembership, $eVolunteerLater] = $this->retireScene();

		$endAt = $this->read($eSubscription)['endAt'];

		$this->retire($eCustomer, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertEquals(\selling\Customer::INACTIVE, \selling\CustomerLib::getById($eCustomer['id'])['status'], 'la fiche n\'est pas retirée');
		$this->assertEquals(\Clock::date(), MembershipLib::getById($eMembership['id'])['endAt'], 'l\'adhésion ne se termine pas ce jour');
		$this->assertTrue(VolunteerLib::getById($eVolunteerNext['id'])->empty(), 'la prochaine permanence n\'est pas libérée');
		$this->assertTrue(VolunteerLib::getById($eVolunteerLater['id'])->empty(), 'la permanence lointaine n\'est pas libérée');
		$this->assertTrue(VolunteerLib::getById($eVolunteerPast['id'])->notEmpty(), 'la permanence passée n\'est plus comptée');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals([Subscription::SIGNED, $endAt], [$eSubscriptionRead['status'], $eSubscriptionRead['endAt']], 'garder change la souscription');
		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'garder demande quelque chose au producteur');

	}

	public function testCancellingAsksTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->retireScene();

		$eDistributionFirst = $this->retirePanel($eCustomer)->e['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']['eDistributionFirst'];

		$this->retire($eCustomer, [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]);

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertTrue($eSubscriptionRequest->notEmpty(), 'l\'annulation n\'attend pas le producteur');
		$this->assertEquals(
			[SubscriptionRequest::CANCEL, $eDistributionFirst['id'], TRUE, self::USER],
			[$eSubscriptionRequest['type'], $eSubscriptionRequest['distribution']['id'], $eSubscriptionRequest['product']->empty(), $eSubscriptionRequest['createdBy']['id']],
			'l\'annulation ne part pas de la première distribution ouverte, porte une formule ou n\'est pas celle du bureau'
		);
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'la souscription est résiliée sans la réponse du producteur');

		$this->assertFalse($eSubscriptionRequest->acceptWithdraw(), 'l\'adhérent retire l\'annulation que le bureau a demandée');
		$this->assertTrue($eSubscriptionRequest->acceptAnswer(), 'le producteur ne peut pas répondre à l\'annulation');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptWithdraw'], $this->executePage('amap/subscriptionRequest:doWithdraw', ['id' => $eSubscriptionRequest['id']]), 'l\'adhérent retire l\'annulation par un POST');

		$this->assertFalse(str_contains($this->memberRequest($eSubscription), 'subscriptionRequest:doWithdraw'), 'la fiche de l\'adhérent offre de retirer l\'annulation');

		$eProducer = $this->producer($eSubscription['contract']);

		$this->assertEquals([$eSubscriptionRequest['id']], SubscriptionRequestLib::getWaitingByProducer($eProducer)->getIds(), '« À traiter » du producteur ne porte pas l\'annulation');

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);
		SubscriptionRequestLib::fillWaitingByProducers($cProducer);

		$this->assertEquals(1, $eProducer['requestsWaiting'], 'le compteur du producteur ne compte pas l\'annulation');

	}

	public function testACancelThatCannotBeIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription, , , $eVolunteerNext, $eMembership, $eVolunteerLater] = $this->retireScene();

		$eProductOther = $this->formula($eSubscription['contract'], 10.0);
		$this->tune($eSubscription['contract'], ['changeDelay' => 20]);

		$this->connect($this->userEmployee);
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement de l\'adhérent est refusée');

		$data = $this->retirePanel($eCustomer);

		$this->assertFalse($data->e['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']->acceptCancel(), 'l\'annulation est offerte sur une souscription où une demande attend');
		$this->assertTrue($this->hasRadio(new CustomerUi()->retire($this->getStructure($this->amap), $data->e)->body, 'leave['.$eSubscription['id'].']', CustomerLib::LEAVE_CANCEL, 'disabled'), 'l\'annulation refusée n\'est pas grisée');

		$this->connect(self::USER);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::leave.cancel'],
			$this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]),
			'l\'annulation forgée passe la porte'
		);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::leave.check'],
			$this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0]),
			'le retrait passe sans dire ce que devient la souscription'
		);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::leave.check'],
			$this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => 'transfer']]),
			'un choix inconnu passe'
		);

		$this->assertNothingWritten($eCustomer, $eSubscription, $eVolunteerNext, $eVolunteerLater, $eMembership);

	}

	/**
	 * La demande de l'adhérent posée après la lecture du panneau, avant l'envoi : la porte, lue avant le
	 * verrou, laisse passer l'annulation, et c'est la relecture de `SubscriptionRequestLib::lockForRequest()`
	 * qui la refuse et arrête le retrait. Le retrait se rejoue ici sur la fiche préparée avant la demande.
	 */
	public function testARequestPostedMeanwhileUndoesTheRetirement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eCustomer, $eSubscription, , , $eVolunteerNext, $eMembership, $eVolunteerLater] = $this->retireScene();

		$this->connect(self::USER);

		$eCustomerPrepared = \selling\CustomerLib::getById($eCustomer['id']);
		CustomerLib::prepareRetire($eStructureAmap, $eCustomerPrepared);

		$this->assertTrue($eCustomerPrepared['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']->acceptCancel(), 'témoin : la porte refuse l\'annulation avant la demande de l\'adhérent');

		$eProductOther = $this->formula($eSubscription['contract'], 10.0);
		$this->tune($eSubscription['contract'], ['changeDelay' => 20]);

		$this->connect($this->userEmployee);
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement de l\'adhérent est refusée');

		$this->connect(self::USER);

		$fw = new \FailWatch();

		CustomerLib::retire($eStructureAmap, $eCustomerPrepared, ['leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]], FALSE);

		$this->assertTrue($fw->has('SubscriptionRequest::waiting'), 'l\'annulation passe sur la demande posée entre-temps');

		$this->assertNothingWritten($eCustomer, $eSubscription, $eVolunteerNext, $eVolunteerLater, $eMembership);
		$this->assertEquals(SubscriptionRequest::CHANGE, SubscriptionRequestLib::getWaitingBySubscription($eSubscription)['type'], 'la demande de l\'adhérent n\'est plus celle qui attend');

	}

	public function testRestoringDoesNotRetire(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eCustomer, $eSubscription] = $this->retireScene();

		$this->connect(self::USER);

		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapRestore'], $this->executePage('amap/customer:doRestore', ['id' => $eCustomer['id']]), 'la réintégration retire un adhérent actif');

		$this->retire($eCustomer, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapRetire'], $this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0]), 'un retiré se retire une seconde fois');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRestore', ['id' => $eCustomer['id']]), 'le retiré ne se réintègre pas');
		$this->assertEquals(\selling\Customer::ACTIVE, \selling\CustomerLib::getById($eCustomer['id'])['status'], 'la réintégration n\'écrit pas le statut');

		$eCustomerMerged = \selling\CustomerLib::getById($eCustomer['id']);
		$eCustomerMerged['status'] = \selling\Customer::INACTIVE;
		$eCustomerMerged['mergedTo'] = new \selling\Customer(['id' => $eCustomer['id'] + 1]);

		$this->assertFalse($eCustomerMerged->acceptAmapRetired(), 'une fiche absorbée par une fusion se réintègre à côté de celle qui l\'a reprise');

	}

	/* ------------------------------------------------------------------ outils */

	/**
	 * Une souscription réglée par la cagnotte. L'horloge au matin de la troisième distribution : deux
	 * paniers livrés. Une permanence passée, deux à venir, et une adhésion qui court. La lointaine
	 * se rend en fin de tableau.
	 */
	private function retireScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `SubscriptionRequestTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$eCustomer = $this->customer($eStructureAmap, 'Camille', $this->getUser($this->userEmployee), 'zzcamille-retrait@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$eVolunteerPast = $this->signup($this->duty($this->nth($cDistribution, 0), 'Accueil'), $eCustomer);
		$eVolunteerNext = $this->signup($this->duty($this->nth($cDistribution, 4), 'Accueil'), $eCustomer);
		$eVolunteerLater = $this->signup($this->duty($this->nth($cDistribution, 6), 'Accueil'), $eCustomer);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		return [
			$eStructureAmap,
			\selling\CustomerLib::getById($eCustomer['id']),
			$this->read($eSubscription),
			$cDistribution,
			$eVolunteerPast,
			$eVolunteerNext,
			$eMembership,
			$eVolunteerLater
		];

	}

	private function retirePanel(\selling\Customer $eCustomer): \stdClass {

		$this->connect(self::USER);

		return $this->viewData('amap/customer:retire', ['id' => $eCustomer['id']]);

	}

	/** Le retrait par la page, au nom du bureau, sans prévenir l'adhérent. */
	private function retire(\selling\Customer $eCustomer, array $leave): void {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => $leave]);

		$this->assertEquals(\ReloadAction::class, $action === NULL ? NULL : get_class($action), 'le retrait est refusé');

	}

	private function assertNothingWritten(\selling\Customer $eCustomer, Subscription $eSubscription, Volunteer $eVolunteerNext, Volunteer $eVolunteerLater, Membership $eMembership): void {

		$this->assertEquals(\selling\Customer::ACTIVE, \selling\CustomerLib::getById($eCustomer['id'])['status'], 'la fiche est retirée malgré le refus');
		$this->assertEquals($eMembership['endAt'], MembershipLib::getById($eMembership['id'])['endAt'], 'l\'adhésion se termine malgré le refus');
		$this->assertTrue(VolunteerLib::getById($eVolunteerNext['id'])->notEmpty(), 'la prochaine permanence est libérée malgré le refus');
		$this->assertTrue(VolunteerLib::getById($eVolunteerLater['id'])->notEmpty(), 'la permanence lointaine est libérée malgré le refus');
		$this->assertEquals(0, SubscriptionRequest::model()->whereSubscription($eSubscription)->whereType(SubscriptionRequest::CANCEL)->count(), 'une annulation est écrite malgré le refus');

	}

	/** Le bouton radio de ce choix porte cet attribut, quel que soit l'ordre où le formulaire les écrit. */
	private function hasRadio(string $html, string $name, string $value, string $attribute): bool {
		return preg_match('/<input(?=[^>]*name="'.preg_quote($name, '/').'")(?=[^>]*value="'.preg_quote($value, '/').'")(?=[^>]*\\s'.$attribute.'[\\s=>])[^>]*>/', $html) === 1;
	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

	private function duty(Distribution $eDistribution, string $name): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => $name,
			'places' => 2
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	private function signup(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

}
?>
