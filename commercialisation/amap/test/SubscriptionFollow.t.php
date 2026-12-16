<?php
namespace amap;

/**
 * Qui ouvre la fiche d'un adhérent par son écran, `/amap/{id}/souscriptions/{subscription}`, et ce
 * qui sort avec elle : la cagnotte et son solde, les échéances, la dernière invitation au partage
 * avec l'adresse de l'invité, et le document d'engagement.
 *
 * Ce qui s'y prouve, un rôle par méthode :
 * 1. cinq lecteurs passent `Subscription::canFollow()` : le titulaire, le second adhérent, le bureau
 *    de l'AMAP, le producteur du contrat et le référent que ce producteur a désigné ;
 * 2. le référent d'un autre producteur de la même AMAP, adhérent lui aussi, est refusé comme
 *    n'importe quel adhérent tiers, alors que `Subscription::canRead()` reste vrai pour lui (R-62) :
 *    c'est le droit lu par la route qui a changé, pas celui auquel les modules fils délèguent ;
 * 3. la route du document d'engagement, commune aux deux fiches, pèse le même droit, et le bouton
 *    qui y mène (`assertEngagement()`) aussi ;
 * 4. les formulaires de la demande et de l'invitation, qui lisent la souscription avant de peser
 *    `canCreate`, refusent le référent tiers dès cette lecture ;
 * 5. l'adresse nomme une AMAP : le titulaire, adhérent d'une autre AMAP, n'y ouvre pas sa
 *    souscription de la première.
 *
 * Le document se pèse sur le brouillon, avant la signature : `acceptEngagement()` y arrête ceux que
 * le droit laisse passer, et la route ne lance pas Puppeteer, qui ne verrait pas la transaction du
 * test. Les échéances sont celles d'un contrat en cagnotte, donc une collection vide : ce qui se
 * vérifie est qu'elle est servie, ou que rien ne l'est.
 *
 * Les droits du référent sur l'écran du collectif sont dans `ReferentRights.t.php`.
 *
 * Décor : `SubscriptionFixtureTest`, et l'AMAP sans adhérent (`seedAmapBlank()`) pour l'adresse
 * d'une autre AMAP.
 *
 * Lancement : dev/test package=amap file=SubscriptionFollow
 */
class SubscriptionFollowTest extends SubscriptionFixtureTest {

	const REFUSED = [\NotAllowedAction::class, 'canFollow'];

	/** Le droit passé, le document refusé par l'état du brouillon. */
	const DRAFT = [\NotExpectedAction::class, 'acceptEngagement'];

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testTheHolderOpensTheirRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$this->connect($decor['eUserHolder']['id']);

		$this->checkFollower($decor, 'le titulaire');

		// Les deux droits passés, `canFollow` puis `canCreate` : le refus qui reste est celui de l'état
		// de la demande, que ce décor ne cherche pas à ouvrir.
		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionRequest:create', ['subscription' => $decor['eSubscription']['id']], 'GET'), 'le titulaire ne passe plus les droits du formulaire de sa demande');

	}

	public function testTheSecondMemberOpensTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(TRUE);

		$this->connect($decor['eUserSecond']['id']);

		$this->checkFollower($decor, 'le second adhérent');

	}

	public function testTheBoardOpensTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$eUser = $this->member($decor, 'Bureau');
		$this->admin($eUser, $decor['eStructureAmap']);

		$this->connect($eUser['id']);

		$this->checkFollower($decor, 'le bureau de l\'AMAP');

	}

	public function testTheProducerOfTheContractOpensTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$eUser = $this->member($decor, 'Producteur');
		$this->admin($eUser, $this->getStructure($this->structureFirst));

		$this->connect($eUser['id']);

		$this->checkFollower($decor, 'le producteur du contrat');

	}

	public function testTheReferentOfTheProducerOpensTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$eUser = $this->member($decor, 'Referent');

		ReferentLib::create(new Referent([
			'producer' => $decor['eProducer'],
			'user' => $eUser
		]));

		$this->connect($eUser['id']);

		$this->checkFollower($decor, 'le référent du producteur');

	}

	public function testTheReferentOfAnotherProducerIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$eUser = $this->member($decor, 'ReferentTiers');

		ReferentLib::create(new Referent([
			'producer' => $this->link($this->structureSecond),
			'user' => $eUser
		]));

		$this->connect($eUser['id']);

		$eSubscription = SubscriptionLib::getById($decor['eSubscription']['id']);

		if($this->assertDecorPresent($eSubscription->canRead() and $eSubscription['contract']['producer']['amap']->canAmapCollective(), 'un référent du collectif, que `Subscription::canRead()` laisse entrer') === FALSE) {
			return;
		}

		$this->checkStranger($decor, 'le référent d\'un autre producteur');

	}

	public function testAnotherMemberIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$eUser = $this->member($decor, 'Tiers');

		$this->connect($eUser['id']);

		$this->checkStranger($decor, 'un adhérent tiers');

	}

	/**
	 * Le titulaire est adhérent des deux AMAP : le droit le laisse passer partout, seule la
	 * comparaison à l'AMAP de l'adresse le tient à celle de sa souscription.
	 */
	public function testTheRecordOpensOnlyUnderItsAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$decor = $this->decor(FALSE);

		$this->settle($decor);

		$this->connect(self::USER);

		$this->customer($this->getStructure($this->amapBlank), 'Titulaire', $decor['eUserHolder']);

		$this->connect($decor['eUserHolder']['id']);

		$this->assertEquals(\AmapAction::class, $this->executePage('amap/'.$this->amap.'/souscriptions/'.$decor['eSubscription']['id'], [], 'GET')[0], 'témoin : le titulaire n\'ouvre pas sa fiche sous son AMAP');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/'.$this->amapBlank.'/souscriptions/'.$decor['eSubscription']['id'], [], 'GET')[0], 'le titulaire ouvre sous l\'adresse d\'une autre AMAP la souscription de la première');

	}

	/**
	 * Ce qu'un lecteur légitime reçoit : le document sur le brouillon, puis la fiche signée avec sa
	 * cagnotte, ses échéances, son invitation, et le bouton du document.
	 */
	private function checkFollower(array $decor, string $who): void {

		$id = $decor['eSubscription']['id'];

		$this->assertEquals(self::DRAFT, $this->executePage('amap/subscription:engagement', ['id' => $id], 'GET'), $who.' ne passe pas le droit du document d\'engagement');

		$eUserOnline = \user\ConnectionLib::getOnline();
		$this->settle($decor);
		$this->connect($eUserOnline['id']);

		$data = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$id);

		$this->assertEquals($id, $data->eSubscription['id'], $who.' n\'ouvre pas la fiche');
		$this->assertTrue($data->eSubscription['eCustomerWallet']->notEmpty(), $who.' ne lit pas la cagnotte qui règle la souscription');
		$this->assertTrue($data->cSubscriptionPayment instanceof \Collection, $who.' ne reçoit pas les échéances');

		if($decor['invited'] !== NULL) {
			$this->assertEquals($decor['invited'], $data->eSubscriptionInvitationLast['email'], $who.' ne lit pas la dernière invitation au partage');
		}

		$this->assertTrue(SubscriptionLib::getById($id)->assertEngagement(), $who.' n\'a pas le bouton du document d\'engagement');

	}

	/**
	 * Ce qu'un compte qui ne suit pas la souscription reçoit : le même refus sur le document, sur la
	 * fiche, donc sur tout ce qu'elle sert, et sur les deux formulaires qui lisent la souscription.
	 */
	private function checkStranger(array $decor, string $who): void {

		$id = $decor['eSubscription']['id'];

		$this->assertEquals(self::REFUSED, $this->executePage('amap/subscription:engagement', ['id' => $id], 'GET'), $who.' passe le droit du document d\'engagement d\'un brouillon');

		$eUserOnline = \user\ConnectionLib::getOnline();
		$this->settle($decor);
		$this->connect($eUserOnline['id']);

		$this->assertEquals(self::REFUSED, $this->executePage('amap/subscription:engagement', ['id' => $id], 'GET'), $who.' passe le droit du document d\'engagement');
		$this->assertEquals(self::REFUSED, $this->executePage('amap/'.$this->amap.'/souscriptions/'.$id, [], 'GET'), $who.' ouvre la fiche, sa cagnotte, ses échéances et son invitation');
		$this->assertEquals(self::REFUSED, $this->executePage('amap/subscriptionRequest:create', ['subscription' => $id], 'GET'), $who.' lit la souscription par le formulaire de la demande');
		$this->assertEquals(self::REFUSED, $this->executePage('amap/subscriptionInvitation:create', ['subscription' => $id], 'GET'), $who.' lit la souscription par le formulaire de l\'invitation');

		$this->assertFalse(SubscriptionLib::getById($id)->assertEngagement(), $who.' a le bouton du document d\'engagement');

	}

	/**
	 * Un contrat en cagnotte chez le premier producteur et le brouillon d'un adhérent qui a son
	 * compte, ni producteur ni membre du bureau. `$shared` y pose un second adhérent, qui a son compte
	 * lui aussi ; sans lui, le titulaire invitera quelqu'un au partage une fois la souscription signée
	 * (`settle()`).
	 */
	private function decor(bool $shared): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 10.0);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]);

		$eUserHolder = $this->user('Titulaire');
		$eUserSecond = $this->user('Second');

		$input = $this->post($eContract, $this->customer($eStructureAmap, 'Titulaire', $eUserHolder), $eProduct, $ePoint, $cDistribution->getIds());

		if($shared) {
			$input['customerSecond'] = $this->customer($eStructureAmap, 'Second', $eUserSecond)['id'];
		}

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		return [
			'eStructureAmap' => $eStructureAmap,
			'eProducer' => $this->producer($eContract),
			'eSubscription' => $eSubscription,
			'eUserHolder' => $eUserHolder,
			'eUserSecond' => $eUserSecond,
			'invited' => $shared ? NULL : 'zztest.g1018.invite.'.uniqid().'@example.org'
		];

	}

	/**
	 * La souscription signée au nom du producteur, comme `engage()`, puis l'invitation du titulaire
	 * par sa route quand la souscription n'est pas déjà partagée.
	 */
	private function settle(array $decor): void {

		$this->connect($this->userProducer);

		SubscriptionLib::sign($decor['eSubscription'], $this->consent());

		if($decor['invited'] === NULL) {
			return;
		}

		$this->connect($decor['eUserHolder']['id']);

		$created = $this->executePage('amap/subscriptionInvitation:doCreate', ['subscription' => $decor['eSubscription']['id'], 'email' => $decor['invited'], 'pickup' => SubscriptionInvitation::EITHER]);

		if($created[0] !== \RedirectAction::class) {
			throw new \Exception('invitation du décor refusée : '.json_encode($created));
		}

	}

	/** Un compte fictif, adhérent de l'AMAP du décor : chaque rôle part de lui. */
	private function member(array $decor, string $lastName): \user\User {

		$this->connect(self::USER);

		$eUser = $this->user($lastName);

		$this->customer($decor['eStructureAmap'], $lastName, $eUser);

		return $eUser;

	}

	/**
	 * Construit à la main comme `SubscriptionPageTest::createHolder()` : le compte ne se connecte que
	 * par `connect()`, et la transaction de la méthode l'efface.
	 */
	private function user(string $lastName): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => 'zztest.g1018.'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser);

		return $this->getUser($eUser['id']);

	}

	/** Le compte administre la structure : le bureau d'une AMAP, ou le producteur d'une ferme. */
	private function admin(\user\User $eUser, \structure\Structure $eStructure): void {

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		])));

	}

}
?>
