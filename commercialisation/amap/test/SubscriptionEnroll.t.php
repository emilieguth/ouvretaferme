<?php
namespace amap;

/**
 * L'inscription d'un adhérent par le référent désigné, depuis le côté collectif (R-inscrire).
 *
 * Ce qui s'y prouve :
 * 1. la route d'inscription du collectif s'ouvre au bureau et au référent que ce producteur a
 *    désigné : le producteur hors du collectif et le référent d'un autre producteur restent dehors,
 *    chacun par sa porte ; la fiche choisie par `?customer=` préremplit le champ quand elle est du
 *    collectif, et une fiche d'ailleurs le laisse vide ;
 * 2. les refus d'état de la route du producteur valent des deux côtés, parce que c'est le même corps,
 *    dont le contrat commencé qui refuse les souscriptions en cours de route (B-7) ;
 * 3. le référent engage n'importe quel adhérent du collectif, comme le producteur, revient sur la
 *    fiche du collectif et signe ; le référent d'un autre producteur ne signe pas ;
 * 4. la fiche du collectif ne s'ouvre que sous le rattachement de la souscription, et elle ne montre
 *    au référent aucun des gestes que ses droits ne lui ouvrent pas ;
 * 5. le bouton « Inscrire un adhérent », que le bureau trouve aussi, et les noms de la grille mènent
 *    aux écrans du même côté ;
 * 6. l'invitation d'un producteur dans une AMAP reçoit le message de l'AMAP, celle du bureau le
 *    message générique, et l'invitation bâtie par le formulaire, qui ne porte de son rôle que
 *    l'identifiant, se choisit quand même sur ce rôle ;
 * 7. un contrat complet ne rend pas le formulaire d'inscription, qui ne pourrait qu'échouer ;
 * 8. la fiche d'un adhérent propose au bureau les contrats ouverts à l'inscription, et eux seuls.
 *
 * Décor : `SubscriptionFixtureTest`. Le référent est le compte `userEmployee`, désigné par la méthode
 * qui en a besoin, sur le rattachement qu'elle choisit.
 *
 * Lancement : dev/test package=amap file=SubscriptionEnroll
 */
class SubscriptionEnrollTest extends SubscriptionFixtureTest {

	public function testTheCollectiveRouteOpensToTheOfficeAndTheDesignatedReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , ] = $this->scene();

		$url = $this->urlEnrollCollective($eContract);

		// `scene()` laisse le producteur connecté : il gère la structure, et n'est pas du collectif.
		$this->assertEquals(\NotAllowedAction::class, $this->executePage($url, [], 'GET')[0], 'le producteur hors du collectif entre par la route du collectif');

		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($this->urlEnroll($eContract), [], 'GET'), 'le producteur n\'ouvre plus sa propre route d\'inscription');

		$this->connect(self::USER);

		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($url, [], 'GET'), 'le bureau n\'ouvre pas la route du collectif');

		$this->assertEnrollCustomer($url, $this->customer(\structure\StructureLib::getById($this->amap), 'zzTest Enroll'.uniqid()), TRUE, 'la fiche d\'un adhérent du collectif ne préremplit pas le champ');
		$this->assertEnrollCustomer($url, $this->customer(\structure\StructureLib::getById($this->structureSecond), 'zzTest Enroll'.uniqid()), FALSE, 'une fiche hors du collectif préremplit le champ');

		$eProducerSecond = $this->link($this->structureSecond);

		$this->designate($eProducerSecond);

		// Refusé dès le rattachement, que `Producer::canRead()` borne aux producteurs qu'il suit.
		$this->assertEquals([\NotAllowedAction::class, 'canRead'], $this->executePage($url, [], 'GET'), 'le référent d\'un autre producteur inscrit sur ce contrat');

		$this->designate($eContract['producer']);

		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($url, [], 'GET'), 'le référent désigné par ce producteur n\'ouvre pas la route du collectif');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage($this->urlEnroll($eContract), [], 'GET')[0], 'le référent entre par la route de la structure productrice, dont il n\'est pas membre');

	}

	public function testTheStateRefusalsHoldOnBothSides(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , ] = $this->scene();

		$this->designate($eContract['producer']);

		$sides = [
			'côté producteur' => [$this->userProducer, $this->urlEnroll($eContract)],
			'côté collectif' => [$this->userEmployee, $this->urlEnrollCollective($eContract)]
		];

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		foreach($sides as $side => [$user, $url]) {
			$this->connect($user);
			$this->assertEquals(\DynamicAction::class, $this->executePage($url, [], 'GET')[0], 'un contrat commandé par date ne se souscrit pas par la route d\'inscription, '.$side);
		}

		$this->tune($eContract, ['profile' => Contract::SEASON_BASKET, 'subscriptionEndAt' => $this->day(-1), 'subscriptionDelay' => NULL]);

		foreach($sides as $side => [$user, $url]) {
			$this->connect($user);
			$this->assertEquals(\NotAllowedAction::class, $this->executePage($url, [], 'GET')[0], 'un contrat aux souscriptions closes ouvre encore son formulaire d\'inscription, '.$side);
		}

		// Le délai de gestion rouvre les deux côtés d'un même geste, celui qui inscrit le portant.
		$this->tune($eContract, ['subscriptionDelay' => 2]);

		foreach($sides as $side => [$user, $url]) {
			$this->connect($user);
			$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($url, [], 'GET'), 'le délai de gestion ne rouvre pas l\'inscription, '.$side);
		}

		// B-7 : l'étape `contract.subscribable` refuse à l'envoi un contrat commencé qui refuse les
		// souscriptions en cours de route. Le formulaire s'ouvrait, et seul son dernier bouton refusait.
		$this->tune($eContract, ['subscriptionEndAt' => NULL, 'subscriptionDelay' => NULL, 'startAt' => $this->day(0), 'subscriptionLate' => Contract::DENIED]);

		foreach($sides as $side => [$user, $url]) {
			$this->connect($user);
			$this->assertEquals(\NotAllowedAction::class, $this->executePage($url, [], 'GET')[0], 'un contrat commencé qui refuse les souscriptions en cours de route ouvre encore son formulaire d\'inscription, '.$side);
		}

		$this->tune($eContract, ['subscriptionLate' => Contract::PRORATA]);

		foreach($sides as $side => [$user, $url]) {
			$this->connect($user);
			$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($url, [], 'GET'), 'un contrat commencé qui prend les souscriptions au prorata ferme son formulaire d\'inscription, '.$side);
		}

	}

	public function testTheReferentEngagesAnyMemberAndSignsForHim(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Inès');

		$eSubscriptionProducer = SubscriptionLib::getNew($eContract);
		SubscriptionLib::prepareCreate($eSubscriptionProducer, $eStructureAmap);

		$this->designate($eContract['producer']);

		$eSubscriptionReferent = SubscriptionLib::getNew($eContract);
		SubscriptionLib::prepareCreate($eSubscriptionReferent, $eStructureAmap);

		$this->assertEquals(
			$eSubscriptionProducer['cCustomerSubscriber']->getIds(),
			$eSubscriptionReferent['cCustomerSubscriber']->getIds(),
			'le référent n\'engage pas les mêmes adhérents que le producteur qui l\'a désigné'
		);

		$action = $this->executePageAction('amap/subscription:doCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'collective']);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? 'aucune action' : $action::class, 'le référent n\'inscrit pas l\'adhérent');

		$eSubscription = SubscriptionLib::getById(Subscription::model()->whereContract($eContract)->whereCustomer($eCustomer)->getValue('id'));

		$this->assertEquals(
			ProducerUi::urlSheet($eSubscription['contract']['producer']).'/souscriptions/'.$eSubscription['id'].'?success='.urlencode('amap\Subscription::created'),
			new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
			'l\'inscription depuis le collectif renvoie ailleurs que sur la fiche du collectif'
		);

		$this->assertTrue($eSubscription->canSign(), 'le référent désigné ne signe pas le brouillon qu\'il vient de créer');

		$this->designate($this->link($this->structureSecond), eProducerRevoked: $eContract['producer']);

		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->canSign(), 'le référent d\'un autre producteur signe un brouillon de ce contrat');

		$this->designate($eContract['producer']);

		$this->assertEquals(
			\ReloadAction::class,
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent())[0],
			'le référent désigné ne signe pas pour l\'adhérent'
		);

		$this->assertEquals(Subscription::SIGNED, Subscription::model()->whereId($eSubscription['id'])->getValue('status'), 'la signature du référent n\'a rien écrit');

	}

	/**
	 * Le formulaire d'inscription ne porte le contrat qu'en champ caché : un refus posé sur `contract`
	 * ne trouve aucun champ où se dire, et passe dans le bandeau qui s'efface. Celui d'un contrat
	 * complet dépend de l'adhérent choisi, à qui une place peut être proposée, et se dit sous lui.
	 */
	public function testTheFullContractRefusalLandsOnTheMemberField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 1]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);

		$this->designate($eContract['producer']);

		$url = $this->urlEnrollCollective($eContract);
		$data = $this->prepared($url);

		$form = new SubscriptionUi()->getSubscribeForm($data->eContract, $data->eSubscription, $data->cDistributionRemaining, $data->cDistributionKept, $data->cDistributionWithdrawn, $data->minimum, $data->minimumKept, $data->maximum, $data->distributionsTotal, $data->distributionsPast, $data->forOther, $data->side);

		$this->assertTrue(str_contains($form, 'data-wrapper="customer"'), 'témoin : le formulaire d\'inscription ne montre plus le champ de l\'adhérent');

		$action = $this->executePageAction('amap/subscription:doCreate', $this->post($eContract, $this->customer($eStructureAmap, 'Paule'), $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'collective']);

		$this->assertEquals(\FailAction::class, $action === NULL ? 'aucune action' : $action::class, 'l\'inscription passe sur un contrat complet');

		$fails = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format();

		$this->assertEquals(
			[['Subscription::contract.full', AlertUi::getError('Subscription::contract.full'), 'customer']],
			$fails,
			'le refus d\'un contrat complet ne se rattache pas au champ de l\'adhérent'
		);

	}

	/**
	 * Un contrat sans place ne rend plus le formulaire d'inscription, que l'étape `contract.full`
	 * refuserait pour tout adhérent choisi. Une place encore libre le garde.
	 */
	public function testAFullContractShowsNoEnrollForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 2]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);

		$this->designate($eContract['producer']);

		$url = $this->urlEnrollCollective($eContract);

		$this->assertFalse($this->prepared($url)->contractFull, 'une place reste libre, et l\'inscription se dit complète');

		$this->tune($eContract, ['places' => 1]);

		$this->assertTrue($this->prepared($url)->contractFull, 'la dernière place est prise, et l\'inscription rend encore son formulaire');

	}

	public function testTheCollectiveRecordShowsOnlyWhatItsRightsOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution);

		$url = 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'];

		// Témoin : la fiche du producteur ouvre bien les gestes que celle du collectif ne doit pas ouvrir.
		$dataProducer = $this->prepared('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id']);

		$this->assertTrue($dataProducer->eSubscription->assertCancel($dataProducer->side), 'la fiche du producteur ne propose plus la résiliation, ce test ne prouve donc plus rien');
		$this->assertTrue($dataProducer->eSubscription->assertUpdatePayment($dataProducer->side), 'la fiche du producteur ne propose plus le changement de règlement, ce test ne prouve donc plus rien');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage($url, [], 'GET')[0], 'le producteur hors du collectif ouvre la fiche du collectif');

		$this->designate($eContract['producer']);

		$html = $this->renderRecord($url);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertFalse(str_contains($html, \selling\CustomerUi::url($eSubscriptionRead['customerProducer'])), 'la fiche du collectif mène à la fiche client de la structure productrice');

		$data = $this->prepared($url);
		$eSubscriptionCollective = $data->eSubscription;

		$this->assertFalse($eSubscriptionCollective->assertCancel($data->side), 'la fiche du collectif propose la résiliation au référent');
		$this->assertFalse($eSubscriptionCollective->assertUpdatePayment($data->side), 'la fiche du collectif propose le changement de règlement au référent');
		$this->assertFalse($eSubscriptionCollective->assertUpdateProduct(NULL, $data->side), 'la fiche du collectif propose le changement de produit au référent');
		$this->assertFalse($eSubscriptionCollective->assertUpdateSecond(), 'la fiche du collectif propose le second adhérent au référent');

		$eProducerSecond = $this->link($this->structureSecond);

		$urlOther = 'ferme/'.$this->amap.'/producteurs/'.$eProducerSecond['id'].'/souscriptions/'.$eSubscription['id'];

		$this->designate($eProducerSecond);

		$this->assertEquals(\NotExistsAction::class, $this->executePage($urlOther, [], 'GET')[0], 'le référent d\'un autre producteur ouvre la souscription sous son propre rattachement');

	}

	public function testTheEnrollButtonAndTheGridStayOnTheirSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);

		$urlCollective = 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];

		$htmlProducer = $this->renderSubscriptions('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id']);

		$this->assertTrue(str_contains($htmlProducer, 'href="/'.$this->urlEnroll($eContract).'"'), 'le producteur perd son bouton d\'inscription');

		$this->connect(self::USER);

		$htmlBureau = $this->renderSubscriptions($urlCollective);

		$this->assertTrue(str_contains($htmlBureau, 'href="/'.$this->urlEnrollCollective($eContract).'"'), 'le bureau n\'a pas de bouton d\'inscription côté collectif');
		$this->assertTrue(str_contains($htmlBureau, 'href="'.SubscriptionUi::urlCollective(SubscriptionLib::getById($eSubscription['id'])).'"'), 'la grille du collectif ne mène pas à la fiche du collectif');

		$this->designate($eContract['producer']);

		$htmlReferent = $this->renderSubscriptions($urlCollective);

		$this->assertTrue(str_contains($htmlReferent, 'href="/'.$this->urlEnrollCollective($eContract).'"'), 'le référent désigné n\'a pas de bouton d\'inscription côté collectif');
		$this->assertFalse(str_contains($htmlReferent, '/amap/'.$eContract['producer']['id'].'/'), 'le contrat vu du collectif mène à un écran de la structure productrice');

	}

	public function testTheProducerInvitationIsChosenOnTheRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$invite = function(string $fqn) use ($eStructureAmap): \structure\Invite {

			// Le rôle tel que le formulaire le bâtit, réduit à son identifiant, et une adresse pour que
			// l'envoi ait lieu : c'est l'envoi qui doit relire le rôle entier.
			$eInvite = new \structure\Invite([
				'structure' => $eStructureAmap,
				'type' => \structure\Invite::MEMBER,
				'memberRole' => new \structure\Role(['id' => \structure\RoleLib::getOne($eStructureAmap, $fqn)['id']]),
				'email' => 'zztest-r-inscrire-'.$fqn.'@example.org',
				'notifyEmail' => FALSE
			]);

			\structure\InviteLib::create($eInvite);

			$eInvite = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());
			\structure\InviteLib::fillAmapMember($eInvite);

			return $eInvite;

		};

		$this->assertTrue($invite('producer')->isAmapProducer(), 'l\'invitation d\'un producteur, bâtie sur l\'identifiant de son rôle, ne reçoit pas le message qui nomme l\'AMAP qu\'il livrera');
		$this->assertFalse($invite('admin')->isAmapProducer(), 'le bureau d\'une AMAP perd le message générique, hors du lot');

	}

	/**
	 * Désigne le compte `userEmployee` référent de ce rattachement, retire au besoin une autre
	 * désignation, puis le connecte : la liste des producteurs suivis est mémorisée par connexion.
	 */
	private function designate(Producer $eProducer, Producer $eProducerRevoked = new Producer()): void {

		$eUser = $this->getUser($this->userEmployee);

		if($eProducerRevoked->notEmpty()) {
			ReferentLib::delete(Referent::model()->select(Referent::getSelection())->whereProducer($eProducerRevoked)->whereUser($eUser)->get());
		}

		if(Referent::model()->whereProducer($eProducer)->whereUser($eUser)->exists() === FALSE) {
			ReferentLib::create(new Referent([
				'producer' => $eProducer,
				'user' => $eUser
			]));
		}

		$this->connect($this->userEmployee);

	}

	/**
	 * Les deux rendus suivants reprennent ce que la vue appelle, sur ce que la page a préparé, sans
	 * passer par `renderView()` : la vue des contrats et celle des souscriptions déclarent toutes deux
	 * `updateProduct`, et le cadriciel refuse une seconde vue du même nom dans le même processus, que
	 * le paquet entier partage.
	 */
	private function renderSubscriptions(string $url): string {

		$data = $this->prepared($url);

		return new ContractUi()->getSubscriptions($data->eStructure, $data->eContract, $data->side);

	}

	/** La fiche d'une souscription, tête comprise, comme la rend `$viewSubscription`. */
	private function renderRecord(string $url): string {

		$data = $this->prepared($url);

		$uiSubscription = new SubscriptionUi();

		return $uiSubscription->getHeader($data->eStructure, $data->eSubscription, $data->countsByDeliveryDate, $data->side).
			$uiSubscription->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer);

	}

	private function prepared(string $url): \stdClass {

		$action = $this->executePageAction($url, [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function urlEnroll(Contract $eContract): string {
		return 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/inscrire';
	}

	private function urlEnrollCollective(Contract $eContract): string {
		return 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/inscrire';
	}

	/**
	 * La fiche d'un adhérent propose au bureau les contrats où il l'inscrit ce jour-là, pesés par
	 * `Contract::assertEnroll()` : un contrat dont les souscriptions sont closes n'y est plus.
	 */
	public function testTheMemberSheetOffersTheOpenContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , ] = $this->scene();

		$eCustomer = $this->customer(\structure\StructureLib::getById($this->amap), 'zzTest Fiche'.uniqid());

		$this->connect(self::USER);

		$this->assertTrue($this->getContractsEnroll($eCustomer)->offsetExists($eContract['id']), 'la fiche de l\'adhérent ne propose pas le contrat ouvert');

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(-1), 'subscriptionDelay' => 0]);

		$this->assertFalse($this->getContractsEnroll($eCustomer)->offsetExists($eContract['id']), 'la fiche de l\'adhérent propose un contrat dont les souscriptions sont closes');

	}

	private function getContractsEnroll(\selling\Customer $eCustomer): \Collection {

		$action = $this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->e['cContractEnroll'];

	}

	/** Le champ de l'adhérent que l'écran d'inscription préremplit depuis `?customer=`. */
	private function assertEnrollCustomer(string $url, \selling\Customer $eCustomer, bool $prefilled, string $message): void {

		$action = $this->executePageAction($url, ['customer' => $eCustomer['id']], 'GET');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($prefilled, $data->eSubscription['customer']->is($eCustomer), $message);

	}

}
