<?php
namespace amap;

/**
 * L'invitation du second adhérent par le titulaire de la souscription, la réponse de l'invité par le
 * lien de l'e-mail (G9-32 T1), et sa demande d'adhésion quand il doit adhérer (T2).
 *
 * Ce qui s'y prouve :
 * 1. le titulaire invite une adresse : l'invitation attend jusqu'au délai de confirmation du
 *    collectif, avec un jeton tiré au hasard que l'e-mail porte ; une seconde invitation est refusée
 *    tant que la première attend, il la retire, et peut alors en envoyer une autre (H4) ;
 * 2. deux envois simultanés n'en laissent qu'une en attente ;
 * 3. seul le titulaire invite, et il ne s'invite pas lui-même ;
 * 4. l'invité déjà adhérent accepte sous son compte : il devient le second adhérent avec le retrait
 *    choisi, le titulaire règle, et le partage part de la prochaine distribution ; le lien ne sert
 *    plus, et la souscription entre dans ses contrats ;
 * 5. deux acceptations du même lien n'en font entrer qu'une ;
 * 6. un compte d'une autre adresse lit l'adresse invitée et les moyens d'y répondre, jamais un refus
 *    nu, et ne peut ni accepter ni refuser (H7) ;
 * 7. l'invité refuse : le titulaire le lit sur sa fiche et peut inviter de nouveau ; une invitation
 *    échue se lit aussi, et n'empêche pas d'en envoyer une autre ;
 * 8. l'invité qui doit adhérer ne peut pas accepter ; avec la cotisation par ménage, le ménage déclaré
 *    le dispense, sa fiche du collectif naît à l'acceptation, et le bureau lit le ménage sur la fiche
 *    de la souscription (H2) ; sans la cotisation par ménage, la case ne compte pas ;
 * 9. l'adhérent ne désigne plus de second adhérent en souscrivant (H3) ; le producteur le désigne,
 *    avec le retrait, et le partage tombe avec lui ;
 * 10. l'invité qui doit adhérer accepte et demande à adhérer, charte comprise : la demande naît
 *    confirmée et liée à l'invitation, qui attend le bureau sans lien ; le titulaire le lit et ne peut
 *    pas inviter de nouveau ; le bureau lit l'invitation sur la demande, et son acceptation fait entrer
 *    l'invité dans le partage ;
 * 11. le bureau refuse l'adhésion : l'invitation se clôt, le titulaire le lit et peut inviter de
 *    nouveau ;
 * 12. le titulaire retire l'invitation pendant que le bureau décide : l'adhésion acceptée ne fait
 *    entrer personne dans le partage ;
 * 13. une demande non confirmée à l'adresse de l'invité, qu'un tiers a pu déposer, s'efface devant la
 *    sienne, dont l'identité est celle du compte ;
 * 14. une demande confirmée à son adresse sert, sans seconde demande, et l'invité le lit ;
 * 15. le bureau ne tranche qu'une fois une demande, deux décisions simultanées comprises ;
 * 16. le bandeau du lien porte les menus du lecteur, aucun pour un anonyme ni pour l'invité sans rôle,
 *    jamais ceux du titulaire.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe reliée au compte salarié du décor ;
 * l'invité est le compte producteur, qui n'a aucun droit sur l'AMAP.
 *
 * Lancement : dev/test package=amap file=SubscriptionInvitation
 */
class SubscriptionInvitationTest extends SubscriptionFixtureTest {

	public function testTheHolderInvitesThenWithdraws(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->connect($this->userEmployee);

		// Le panneau s'ouvre aussi par son adresse, en page entière : la réponse mène à la fiche, qu'un
		// rechargement sur place ne ferait que rouvrir sur une invitation que la porte refuse désormais.
		$this->assertEquals(
			SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription, success: 'amap\SubscriptionInvitation::created'),
			$this->redirection('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription)),
			'l\'invitation ne ramène pas le titulaire sur sa fiche en disant qu\'elle est partie'
		);

		$eSubscriptionInvitation = SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

		$this->assertTrue($eSubscriptionInvitation->notEmpty(), 'l\'invitation n\'attend pas');
		$this->assertEquals(
			[self::EMAIL_PRODUCER, SubscriptionInvitation::ALTERNATE, SubscriptionInvitation::HOLDER, FALSE, date('Y-m-d', \Clock::shift('+'.$eStructureAmap->conf(Configuration::class)['formConfirmDays'].' days')), $this->userEmployee],
			[$eSubscriptionInvitation['email'], $eSubscriptionInvitation['pickup'], $eSubscriptionInvitation['payment'], $eSubscriptionInvitation['household'], $eSubscriptionInvitation['expiresAt'], $eSubscriptionInvitation['createdBy']['id']],
			'l\'invitation ne porte pas l\'adresse, le partage, l\'échéance du collectif ou son auteur'
		);
		$this->assertEquals(1, preg_match('/^[0-9a-f]{30}$/', $eSubscriptionInvitation['token']), 'le jeton n\'est pas un aléa de trente caractères');

		[, $text] = SubscriptionInvitationUi::getInvitationMail($eSubscriptionInvitation);
		$this->assertTrue(str_contains($text, SubscriptionInvitationUi::urlAnswerAbsolute($eSubscriptionInvitation)), 'l\'e-mail ne porte pas le lien de l\'invitation');

		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription)), 'une seconde invitation s\'ajoute à celle qui attend');

		$holder = $this->holder($eSubscription);
		$this->assertTrue(str_contains($holder, encode(self::EMAIL_PRODUCER)), 'la fiche du titulaire ne dit pas l\'invitation qui attend');
		$this->assertFalse($this->inviteOffered($eSubscription), 'la fiche offre une seconde invitation');

		$action = $this->executePageAction('amap/subscriptionInvitation:doCancel', ['id' => $eSubscriptionInvitation['id']]);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'le retrait est refusé');
		$this->assertEquals([SubscriptionInvitation::CANCELED, NULL], $this->state($eSubscriptionInvitation), 'l\'invitation retirée attend encore, ou garde son jeton');

		$this->assertEquals([\NotExpectedAction::class, 'acceptCancel'], $this->executePage('amap/subscriptionInvitation:doCancel', ['id' => $eSubscriptionInvitation['id']]), 'une invitation retirée se retire une seconde fois');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription, 'zztest.autre@example.org')), 'une invitation retirée empêche d\'en envoyer une autre');

	}

	/**
	 * Deux envois simultanés passent tous les deux la porte de la page, lue avant toute écriture : le
	 * second se rejoue ici sur une invitation préparée avant que le premier n'écrive, et c'est la
	 * relecture sous le verrou de la souscription qui le refuse.
	 */
	public function testTwoSimultaneousInvitationsLeaveOneRunning(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->invitationScene();

		$this->connect($this->userEmployee);

		$eSubscriptionInvitationFirst = SubscriptionInvitationLib::getNew($eSubscription);
		$eSubscriptionInvitationSecond = SubscriptionInvitationLib::getNew($eSubscription);

		foreach([$eSubscriptionInvitationFirst, $eSubscriptionInvitationSecond] as $eSubscriptionInvitation) {
			$this->assertTrue($eSubscriptionInvitation->acceptCreate(), 'témoin : la porte ne laisse pas passer les deux envois');
			$eSubscriptionInvitation['email'] = self::EMAIL_PRODUCER;
		}

		$fw = new \FailWatch();

		SubscriptionInvitationLib::create($eSubscriptionInvitationFirst);

		$this->assertTrue($fw->ok(), 'le premier envoi est refusé');

		SubscriptionInvitationLib::create($eSubscriptionInvitationSecond);

		$this->assertTrue($fw->has('SubscriptionInvitation::subscription.running'), 'le second envoi n\'est pas refusé pour l\'invitation qui attend');
		$this->assertEquals(1, SubscriptionInvitation::model()->whereSubscription($eSubscription)->whereStatus(SubscriptionInvitation::SENT)->count(), 'deux invitations attendent sur la souscription');

	}

	public function testOnlyTheHolderInvites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->invitationScene();

		foreach([self::USER => 'le bureau', $this->userProducer => 'le producteur invité'] as $user => $who) {

			$this->connect($user);

			$this->assertEquals([\NotAllowedAction::class, 'canCreate'], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription)), $who.' invite sur la souscription d\'un autre');

		}

		$this->connect($this->userEmployee);

		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::email.holder'], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription, strtoupper(self::EMAIL_EMPLOYEE))), 'le titulaire s\'invite lui-même');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::email.check'], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription, 'pas une adresse')), 'une adresse mal formée part');

		$this->assertTrue(SubscriptionInvitationLib::getRunningBySubscription($eSubscription)->empty(), 'une invitation refusée attend');

	}

	public function testTheInviteeAcceptsWithHisAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $cDistribution] = $this->invitationScene();

		$eCustomerInvited = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$eSubscriptionInvitation = $this->sent($eSubscription);
		$token = $eSubscriptionInvitation['token'];

		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->answerable, 'l\'invité ne peut pas répondre sous son compte');
		$this->assertFalse($data->e['membershipNeeded'], 'un collectif qui n\'exige pas l\'adhésion la demande à l\'invité');
		// La carte ne pose la vignette que sur `vignette` non nulle : une colonne absente se lirait comme une image absente, sans échec.
		$this->assertTrue($data->e['subscription']['product']->offsetExists('vignette'), 'la carte de l\'invité ne sait pas si le produit a une image');

		$answer = new SubscriptionInvitationUi()->getAnswer($data->e, $data->dateFirst, $data->eMembershipRequest);

		foreach([':doAccept', ':doDecline'] as $expected) {
			$this->assertTrue(str_contains($answer, $expected), 'la carte de l\'invité ne dit pas « '.$expected.' »');
		}

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'l\'acceptation est refusée');

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(
			[$eCustomerInvited['id'], Subscription::ALTERNATE, Subscription::HOLDER, $this->getDeliveryDate($this->nth($cDistribution, 0))],
			[$eSubscription['customerSecond']['id'], $eSubscription['secondPickup'], $eSubscription['secondPayment'], $eSubscription['secondFrom']],
			'l\'invité n\'est pas le second adhérent, ou le partage n\'est pas celui de l\'invitation'
		);

		$this->assertEquals([SubscriptionInvitation::ACCEPTED, NULL], $this->state($eSubscriptionInvitation), 'l\'invitation acceptée attend encore, ou garde son jeton');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::status.answered'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'le lien sert une seconde fois');
		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token])->e->empty(), 'la page du lien suivi mène encore à l\'invitation');

		$cSubscriptionInvited = SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomerInvited);
		$this->assertTrue($cSubscriptionInvited->offsetExists($eSubscription['id']), 'la souscription partagée n\'entre pas dans les contrats de l\'invité');

	}

	/**
	 * Deux acceptations du même lien, depuis deux onglets : la seconde se rejoue ici sur l'invitation
	 * lue avant que la première n'écrive, et c'est la relecture sous verrou de l'invitation qui la
	 * refuse.
	 */
	public function testTwoAcceptancesEnterOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eCustomerInvited = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$token = $this->sent($eSubscription)['token'];

		$this->connect($this->userProducer);

		$eSubscriptionInvitationFirst = SubscriptionInvitationLib::getByToken($eStructureAmap, $token);
		$eSubscriptionInvitationSecond = SubscriptionInvitationLib::getByToken($eStructureAmap, $token);

		SubscriptionInvitationLib::accept($eSubscriptionInvitationFirst, $this->getUser($this->userProducer), $eStructureAmap);

		$fw = new \FailWatch();

		SubscriptionInvitationLib::accept($eSubscriptionInvitationSecond, $this->getUser($this->userProducer), $eStructureAmap);

		$this->assertTrue($fw->has('SubscriptionInvitation::status.answered'), 'la seconde acceptation n\'est pas refusée');

		$this->assertEquals(1, SubscriptionInvitation::model()->whereSubscription($eSubscription)->whereStatus(SubscriptionInvitation::ACCEPTED)->count(), 'deux acceptations sont écrites');
		$this->assertEquals($eCustomerInvited['id'], SubscriptionLib::getById($eSubscription['id'])['customerSecond']['id'], 'le second adhérent n\'est pas l\'invité');
		$this->assertEquals(1, \selling\Customer::model()->whereStructure($eStructureAmap)->whereUser($this->userProducer)->count(), 'l\'invité a deux fiches dans le collectif');

	}

	public function testAnotherAccountLearnsWhichAddressAnswers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$token = $this->sent($eSubscription)['token'];

		$this->connect(self::USER);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertFalse($data->answerable, 'un compte d\'une autre adresse répond à l\'invitation');

		$uiSubscriptionInvitation = new SubscriptionInvitationUi();

		$logged = $uiSubscriptionInvitation->getOtherAccount($data->e, $data->logged, $data->url);

		$this->assertTrue(str_contains($logged, encode(self::EMAIL_PRODUCER)), 'l\'écran ne dit pas l\'adresse invitée');
		$this->assertTrue(str_contains($logged, 'data-ajax="/user/log:out" post-redirect="'.encode($data->url).'"'), 'l\'écran n\'offre pas de changer de compte');

		$anonymous = $uiSubscriptionInvitation->getOtherAccount($data->e, FALSE, $data->url);

		$this->assertTrue(str_contains($anonymous, '/user/log:form?redirect='.urlencode($data->url)), 'sans compte, l\'écran ne mène pas à la connexion qui ramène au lien');
		$this->assertTrue(str_contains($anonymous, '/inscription/client?redirect='.urlencode($data->url)), 'sans compte, l\'écran ne mène pas à la création de compte qui ramène au lien');

		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::email.account'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'un compte d\'une autre adresse accepte');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::email.account'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doDecline', ['token' => $token]), 'un compte d\'une autre adresse refuse');

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])['customerSecond']->empty(), 'la souscription a un second adhérent');
		$this->assertTrue(SubscriptionInvitationLib::getRunningBySubscription($eSubscription)->notEmpty(), 'l\'invitation n\'attend plus');

		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => str_repeat('0', 30)])->e->empty(), 'un jeton inconnu mène à une invitation');

	}

	/**
	 * Le lien de l'invitation se suit sans connexion ou sous le compte invité. Le bandeau y porte
	 * les menus du lecteur, jamais ceux du titulaire dont la page montre la souscription.
	 */
	public function testTheLinkBandCarriesOnlyTheReadersMenus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$token = $this->sent($eSubscription)['token'];

		$this->assertTrue(array_key_exists('amap-space', \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap))), 'témoin : le titulaire n\'a pas d\'espace d\'adhérent');

		foreach(['un visiteur sans compte' => new \user\User(), 'l\'invité, sans rôle dans l\'AMAP' => $this->getUser($this->userProducer)] as $who => $eUser) {

			\user\ConnectionLib::setOnline($eUser);
			$this->forgetSeed();

			$this->assertFalse(class_exists($this->renderRoute('amap/'.$eStructureAmap['id'].'/partager?token='.urlencode($token), $data)), 'le lien ne se rend pas pour '.$who);
			$this->assertEquals([], $data->amapMenus, 'le bandeau du lien ouvre des menus à '.$who);

		}

	}

	public function testTheInviteeDeclines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eSubscriptionInvitation = $this->sent($eSubscription);

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doDecline', ['token' => $eSubscriptionInvitation['token']]);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'le refus est refusé');
		$this->assertEquals([SubscriptionInvitation::DECLINED, NULL], $this->state($eSubscriptionInvitation), 'l\'invitation refusée attend encore, ou garde son jeton');

		$this->assertTrue($this->inviteOffered($eSubscription), 'la fiche n\'offre plus d\'inviter après un refus');

		// Une invitation échue garde `SENT` : le test la fabrique en reculant l'échéance, ce qu'aucun
		// formulaire ne pose, puisque c'est le temps qui la produit.
		$eSubscriptionInvitationExpired = $this->sent($eSubscription, 'zztest.autre@example.org');
		SubscriptionInvitation::model()->update($eSubscriptionInvitationExpired, ['expiresAt' => $this->day(-1)]);

		$this->assertTrue($this->inviteOffered($eSubscription), 'une invitation échue empêche d\'en envoyer une autre');

	}

	public function testMembershipAndTheHousehold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER);

		// Sans fiche dans le collectif, l'invité doit adhérer : la carte ne lui offre que le refus.
		$token = $this->sent($eSubscription)['token'];

		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['membershipNeeded'], 'l\'invité sans adhésion n\'a pas à adhérer');
		$answer = new SubscriptionInvitationUi()->getAnswer($data->e, $data->dateFirst, $data->eMembershipRequest);
		$this->assertFalse(str_contains($answer, ':doAccept'), 'la carte offre d\'accepter sans adhésion');
		$this->assertFalse(str_contains($answer, ':doAsk'), 'la carte offre de demander à adhérer sans le formulaire d\'adhésion');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::customer.membership'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'l\'invité sans adhésion accepte');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::customer.form'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token)), 'l\'invité demande à adhérer à un collectif qui ne reçoit pas les demandes');

		// La case du ménage, postée sans la cotisation par ménage, ne compte pas.
		$this->connect($this->userEmployee);
		$this->executePage('amap/subscriptionInvitation:doCancel', ['id' => SubscriptionInvitationLib::getRunningBySubscription($eSubscription)['id']]);
		$this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription) + ['household' => '1']);

		$eSubscriptionInvitation = SubscriptionInvitationLib::getRunningBySubscription($eSubscription);
		$this->assertFalse($eSubscriptionInvitation['household'], 'le ménage se déclare sans la cotisation par ménage');
		$this->executePage('amap/subscriptionInvitation:doCancel', ['id' => $eSubscriptionInvitation['id']]);

		// Avec elle, le ménage déclaré dispense d'adhérer, et la fiche de l'invité naît à l'acceptation.
		$this->requireMembership($eStructureAmap, Configuration::HOUSEHOLD);

		$this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription) + ['household' => '1']);
		$token = SubscriptionInvitationLib::getRunningBySubscription($eSubscription)['token'];

		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertEquals([TRUE, FALSE], [$data->e['householdCovered'], $data->e['membershipNeeded']], 'le ménage déclaré ne dispense pas d\'adhérer');
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'l\'invité du même ménage n\'accepte pas');

		$eCustomerInvited = \selling\CustomerLib::getByUserAndStructure($this->getUser($this->userProducer), $eStructureAmap);

		$this->assertTrue($eCustomerInvited->notEmpty(), 'la fiche de l\'invité ne naît pas à l\'acceptation');
		$this->assertEquals($eCustomerInvited['id'], SubscriptionLib::getById($eSubscription['id'])['customerSecond']['id'], 'le second adhérent n\'est pas la fiche née de l\'acceptation');
		$this->assertTrue(SubscriptionInvitationLib::isHousehold(SubscriptionLib::getById($eSubscription['id'])), 'le bureau ne lit pas le ménage déclaré sur la fiche');

	}

	public function testTheMemberNoLongerDesignatesAndTheProducerDoes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile');

		$this->assertFalse(str_contains($this->subscribeForm($eStructureAmap, $eContract, FALSE), 'data-wrapper="customerSecond"'), 'le formulaire de l\'adhérent désigne un second adhérent');
		$this->assertTrue(str_contains($this->subscribeForm($eStructureAmap, $eContract, TRUE), 'data-wrapper="customerSecond"'), 'le formulaire de qui inscrit ne désigne plus de second adhérent');

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent();
		$input['customerSecond'] = $eCustomerSecond['id'];

		$this->assertEquals(\RedirectAction::class, get_class($this->executePageAction('amap/subscription:doSubscribe', $input)), 'la souscription en un passage est refusée');

		$eSubscription = Subscription::model()
			->select(Subscription::getSelection())
			->whereCustomer($eCustomer)
			->get();

		$this->assertTrue($eSubscription['customerSecond']->empty(), 'l\'adhérent désigne un second adhérent par un POST');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]), 'le producteur ne désigne pas le second adhérent');

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(
			[$eCustomerSecond['id'], Subscription::ALTERNATE, Subscription::HOLDER, $this->getDeliveryDate($this->nth($cDistribution, 0))],
			[$eSubscription['customerSecond']['id'], $eSubscription['secondPickup'], $eSubscription['secondPayment'], $eSubscription['secondFrom']],
			'le partage n\'accompagne pas le second adhérent désigné'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => '', 'secondPickup' => '']), 'le producteur ne retire pas le second adhérent');

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals([TRUE, NULL, NULL, NULL], [$eSubscription['customerSecond']->empty(), $eSubscription['secondPickup'], $eSubscription['secondPayment'], $eSubscription['secondFrom']], 'le partage reste après le second adhérent');

	}

	public function testTheInviteeAsksToJoin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $cDistribution] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$token = $this->sent($eSubscription)['token'];

		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['membershipAskable'], 'l\'invité qui doit adhérer ne peut pas le demander');

		$answer = new SubscriptionInvitationUi()->getAnswer($data->e, $data->dateFirst, $data->eMembershipRequest);

		foreach([':doAsk', 'name="fields[charter]"', ':doDecline'] as $expected) {
			$this->assertTrue(str_contains($answer, $expected), 'la carte de l\'invité ne porte pas « '.$expected.' »');
		}
		$this->assertFalse(str_contains($answer, ':doAccept'), 'la carte offre d\'accepter sans adhésion');

		$this->assertEquals([\FailAction::class, 'MembershipRequest::fields.charter'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token, charter: FALSE)), 'la demande part sans la charte');
		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::customer.membership'], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'l\'invité qui doit adhérer accepte sans demander');

		$eSubscriptionInvitation = $this->asked($eStructureAmap, $token);
		$eMembershipRequest = $eSubscriptionInvitation['membershipRequest'];

		$this->assertEquals(
			[self::EMAIL_PRODUCER, MembershipRequest::WAITING, TRUE, NULL, TRUE],
			[$eMembershipRequest['email'], $eMembershipRequest['status'], $eMembershipRequest['confirmedAt'] !== NULL, $eMembershipRequest['token'], $eMembershipRequest->getField(MembershipRequest::FIELD_CHARTER)],
			'la demande ne porte pas l\'adresse invitée, ou ne naît pas confirmée avec la charte'
		);
		$this->assertTrue(SubscriptionInvitationLib::getRunningBySubscription($eSubscription)->is($eSubscriptionInvitation), 'l\'invitation qui attend le bureau ne court plus');
		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token])->e->empty(), 'le lien sert encore après la demande');

		$holder = $this->holder($eSubscription);

		// L'invité a répondu : la fiche le nomme par sa demande, et non plus par l'adresse invitée.
		$this->assertFalse(str_contains($holder, encode(self::EMAIL_PRODUCER)), 'la fiche du titulaire nomme encore l\'invité par son adresse');
		$this->assertFalse($this->inviteOffered($eSubscription), 'la fiche offre une seconde invitation pendant que le bureau décide');
		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription, 'zztest.autre@example.org')), 'une seconde invitation s\'ajoute à celle qui attend le bureau');

		$this->connect(self::USER);

		$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/demandes');

		$eMembershipRequestListed = $data->cMembershipRequest->find(fn(MembershipRequest $e) => $e->is($eMembershipRequest))->first();

		$this->assertEquals([$eSubscription['id']], $eMembershipRequestListed['cSubscriptionInvitation']->makeArray(fn(SubscriptionInvitation $e) => $e['subscription']['id']), 'le bureau ne lit pas l\'invitation sur la demande');

		$data = $this->viewData('amap/membershipRequest:accept', ['id' => $eMembershipRequest['id']]);

		$this->assertEquals([$eSubscription['id']], $data->e['cSubscriptionInvitation']->makeArray(fn(SubscriptionInvitation $e) => $e['subscription']['id']), 'le bureau n\'apprend pas, en acceptant, que l\'adhérent entre dans le partage');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau n\'accepte pas la demande');

		$eCustomerInvited = MembershipRequestLib::getById($eMembershipRequest['id'], ['customer'])['customer'];
		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(
			[$eCustomerInvited['id'], Subscription::ALTERNATE, $this->getDeliveryDate($this->nth($cDistribution, 0))],
			[$eSubscription['customerSecond']['id'], $eSubscription['secondPickup'], $eSubscription['secondFrom']],
			'l\'invité accepté par le bureau n\'entre pas dans le partage'
		);
		$this->assertEquals([SubscriptionInvitation::ACCEPTED, $eCustomerInvited['id']], $this->stateCustomer($eSubscriptionInvitation), 'l\'invitation attend encore le bureau, ou ne nomme pas la fiche née de la demande');

	}

	/** Le refus en lot passe par `MembershipRequestLib::refuse()` demande par demande : l'invitation se clôt de même. */
	public function testTheBoardRefusesTheMembershipInABatch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$eSubscriptionInvitation = $this->asked($eStructureAmap, $this->sent($eSubscription)['token']);

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doRefuseCollection', ['ids' => [$eSubscriptionInvitation['membershipRequest']['id']], 'refusedReason' => '']), 'le bureau ne refuse pas la demande depuis la barre');

		$this->assertEquals([SubscriptionInvitation::DECLINED, NULL], $this->stateCustomer($eSubscriptionInvitation), 'l\'invitation attend encore un bureau qui a refusé en lot');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])['customerSecond']->empty(), 'le refus en lot fait entrer l\'invité');

	}

	public function testTheBoardRefusesTheMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$eSubscriptionInvitation = $this->asked($eStructureAmap, $this->sent($eSubscription)['token']);

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doRefuse', ['id' => $eSubscriptionInvitation['membershipRequest']['id'], 'refusedReason' => '']), 'le bureau ne refuse pas la demande');

		$this->assertEquals([SubscriptionInvitation::DECLINED, NULL], $this->stateCustomer($eSubscriptionInvitation), 'l\'invitation attend encore un bureau qui a refusé');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])['customerSecond']->empty(), 'le refus fait entrer l\'invité');
		$this->assertTrue($this->inviteOffered($eSubscription), 'la fiche n\'offre plus d\'inviter après le refus du bureau');

	}

	public function testTheHolderWithdrawsWhileTheBoardDecides(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$eSubscriptionInvitation = $this->asked($eStructureAmap, $this->sent($eSubscription)['token']);

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCancel', ['id' => $eSubscriptionInvitation['id']]), 'le titulaire ne retire pas l\'invitation qui attend le bureau');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eSubscriptionInvitation['membershipRequest']['id']]), 'le bureau n\'accepte pas l\'adhésion d\'une invitation retirée');

		$this->assertEquals([SubscriptionInvitation::CANCELED, NULL], $this->stateCustomer($eSubscriptionInvitation), 'l\'invitation retirée est rouverte par le bureau');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])['customerSecond']->empty(), 'l\'adhésion fait entrer l\'invité dans une invitation retirée');

	}

	public function testAnUnconfirmedRequestGivesWay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		// La demande qu'un tiers a déposée par le formulaire public à l'adresse de l'invité, qui ne l'a
		// donc jamais confirmée.
		$eMembershipRequestThird = $this->waiting($eStructureAmap, 'Usurpé');

		$token = $this->sent($eSubscription)['token'];

		// Un nom posté que le compte porte déjà, comme un formulaire réécrit à la main.
		$this->connect($this->userProducer);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', ['lastName' => 'Usurpé'] + $this->ask($eStructureAmap, $token)), 'témoin : la demande d\'adhésion de l\'invité est refusée');

		$eSubscriptionInvitation = SubscriptionInvitation::model()
			->select(['membershipRequest' => ['firstName', 'lastName', 'confirmedAt']])
			->whereStatus(SubscriptionInvitation::ASKED)
			->whereEmail(self::EMAIL_PRODUCER)
			->get();

		$eUserProducer = \user\UserLib::getById($this->userProducer, ['lastName']);

		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestThird['id'])->empty(), 'la demande non confirmée du tiers reste en attente');
		$this->assertTrue($eSubscriptionInvitation['membershipRequest']['confirmedAt'] !== NULL and $eSubscriptionInvitation['membershipRequest']->is($eMembershipRequestThird) === FALSE, 'la demande du tiers part au bureau à la place de celle de l\'invité');
		$this->assertEquals($eUserProducer['lastName'], $eSubscriptionInvitation['membershipRequest']['lastName'], 'le nom posté recouvre celui du compte');
		$this->assertEquals(1, MembershipRequest::model()->whereAmap($eStructureAmap)->whereEmail(self::EMAIL_PRODUCER)->count(), 'deux demandes attendent à l\'adresse de l\'invité');

	}

	public function testAConfirmedRequestServes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$eMembershipRequestWaiting = $this->waiting($eStructureAmap, 'ZZTEST');
		MembershipRequestLib::confirm($eMembershipRequestWaiting);

		$token = $this->sent($eSubscription)['token'];

		$this->connect($this->userProducer);
		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token));

		$this->assertTrue($action instanceof \ViewAction, 'témoin : la demande d\'adhésion de l\'invité est refusée');

		$eSubscriptionInvitation = SubscriptionInvitation::model()
			->select(['membershipRequest'])
			->whereStatus(SubscriptionInvitation::ASKED)
			->whereEmail(self::EMAIL_PRODUCER)
			->get();

		$this->assertEquals($eMembershipRequestWaiting['id'], $eSubscriptionInvitation['membershipRequest']['id'], 'l\'invitation ne reprend pas la demande confirmée');
		$this->assertEquals(1, MembershipRequest::model()->whereAmap($eStructureAmap)->whereEmail(self::EMAIL_PRODUCER)->count(), 'une seconde demande s\'ajoute à celle qui attendait');

	}

	public function testTheBoardAnswersOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap, Configuration::MEMBER, form: TRUE);

		$eSubscriptionInvitation = $this->asked($eStructureAmap, $this->sent($eSubscription)['token']);

		$eMembershipRequest = MembershipRequestLib::getById($eSubscriptionInvitation['membershipRequest']['id'], MembershipRequest::getSelection());
		$eMembershipRequest['eConfiguration'] = ConfigurationLib::readByStructure($eStructureAmap);
		$eMembershipRequest['refusedReason'] = NULL;

		// Les deux décisions lisent la même demande en attente, comme deux onglets du bureau.
		$eMembershipRequestStale = clone $eMembershipRequest;

		$this->connect(self::USER);

		MembershipRequestLib::accept($eMembershipRequest);

		try {
			MembershipRequestLib::refuse($eMembershipRequestStale);
			$refused = NULL;
		} catch(\FailAction $e) {
			$refused = $e;
		}

		$this->assertTrue($refused !== NULL, 'le bureau refuse une demande qu\'il vient d\'accepter');
		$this->assertEquals([MembershipRequest::ACCEPTED, SubscriptionInvitation::ACCEPTED], [MembershipRequestLib::getById($eMembershipRequest['id'], ['status'])['status'], SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status'])['status']], 'le refus tardif défait l\'acceptation');

		try {
			MembershipRequestLib::accept($eMembershipRequestStale);
			$accepted = NULL;
		} catch(\FailAction $e) {
			$accepted = $e;
		}

		$this->assertTrue($accepted !== NULL, 'le bureau accepte deux fois la même demande');
		$this->assertEquals(1, Membership::model()->whereCustomer(SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond'])->count(), 'la seconde acceptation écrit une seconde adhésion');

	}

	/** Une demande déposée par le formulaire public à l'adresse de l'invité, sans confirmation. */
	private function waiting(\structure\Structure $eStructureAmap, string $lastName): MembershipRequest {

		// Sans `build()` : le décor veut une demande en attente, et le formulaire est éprouvé par ses propres tests.
		$eMembershipRequest = MembershipRequestLib::getNew($eStructureAmap, ConfigurationLib::readByStructure($eStructureAmap));
		$eMembershipRequest->merge([
			'firstName' => 'Basile',
			'lastName' => $lastName,
			'email' => self::EMAIL_PRODUCER,
			'phone' => '0639980304',
			'priceName' => $eMembershipRequest['eConfiguration']['cMembershipPrice']->first()['name'],
			'method' => new \payment\Method()
		]);
		MembershipRequestLib::create($eMembershipRequest);

		return $eMembershipRequest;

	}

	/** La souscription signée d'Agathe, titulaire reliée au compte salarié du décor. */
	private function invitationScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [
			$eStructureAmap,
			SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()),
			$cDistribution
		];

	}

	private function invite(Subscription $eSubscription, string $email = self::EMAIL_PRODUCER): array {

		return [
			'subscription' => $eSubscription['id'],
			'email' => $email,
			'pickup' => SubscriptionInvitation::ALTERNATE
		];

	}

	/** L'invitation envoyée par le titulaire, telle qu'elle attend. */
	private function sent(Subscription $eSubscription, string $email = self::EMAIL_PRODUCER): SubscriptionInvitation {

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', $this->invite($eSubscription, $email)), 'témoin : l\'invitation du titulaire est refusée');

		return SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

	}

	/** Le bloc de la fiche du titulaire, préparé par sa route et rendu comme sa vue le rend. */
	private function holder(Subscription $eSubscription): string {

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eSubscription['contract']['producer']['amap']['id'].'/souscriptions/'.$eSubscription['id']);

		return new SubscriptionInvitationUi()->getHolder($data->eSubscriptionInvitation, $data->eSubscriptionInvitationLast);

	}

	/** Si la fiche du titulaire lui offre d'inviter un second adhérent. */
	private function inviteOffered(Subscription $eSubscription): bool {

		$this->connect($this->userEmployee);

		return $this->memberInviteOffered($eSubscription);

	}

	private function state(SubscriptionInvitation $eSubscriptionInvitation): array {

		$e = SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status', 'token']);

		return [$e['status'], $e['token']];

	}

	/** Ce que la carte de l'invité poste : l'identité qu'un compte du décor peut ne pas porter, la charte et le tarif. */
	private function ask(\structure\Structure $eStructureAmap, string $token, bool $charter = TRUE): array {

		$input = [
			'token' => $token,
			'firstName' => 'Basile',
			'lastName' => 'ZZTEST',
			'phone' => '0639980304',
			'price' => (string)ConfigurationLib::readByStructure($eStructureAmap)['cMembershipPrice']->first()['id']
		];

		if($charter) {
			$input['fields'] = ['charter' => '1'];
		}

		return $input;

	}

	/** L'invitation dont l'invité a demandé à adhérer, telle qu'elle attend le bureau. */
	private function asked(\structure\Structure $eStructureAmap, string $token): SubscriptionInvitation {

		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token)), 'témoin : la demande d\'adhésion de l\'invité est refusée');

		$eSubscriptionInvitation = SubscriptionInvitation::model()
			->select(['id', 'status', 'token', 'membershipRequest' => MembershipRequest::getSelection()])
			->whereToken(NULL)
			->whereStatus(SubscriptionInvitation::ASKED)
			->whereEmail(self::EMAIL_PRODUCER)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals([SubscriptionInvitation::ASKED, NULL, TRUE], [$eSubscriptionInvitation['status'], $eSubscriptionInvitation['token'], $eSubscriptionInvitation['membershipRequest']->notEmpty()], 'témoin : l\'invitation n\'attend pas le bureau, garde son lien ou n\'est pas liée à la demande');

		return $eSubscriptionInvitation;

	}

	private function stateCustomer(SubscriptionInvitation $eSubscriptionInvitation): array {

		$e = SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status', 'customer']);

		return [$e['status'], $e['customer']->empty() ? NULL : $e['customer']['id']];

	}

	/**
	 * Sans `build()`, qui ne vérifierait que l'appartenance des valeurs à leurs listes : le décor veut
	 * un état des réglages, pas le formulaire du bureau. `$form` ouvre le formulaire d'adhésion avec
	 * une charte à accepter.
	 */
	private function requireMembership(\structure\Structure $eStructureAmap, string $membershipPer, bool $form = FALSE): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = $form ? ['membership', 'form', 'charter'] : ['membership'];
		$eConfiguration['membershipPer'] = $membershipPer;
		$eConfiguration['formFields'] = $form ? [MembershipRequest::FIELD_CHARTER] : [];
		$eConfiguration['charter'] = $form ? 'Chaque adhérent assure deux permanences par saison.' : NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'membershipPer', 'formFields', 'charter']);

		$this->setMembershipPrice($eStructureAmap, 25.0);

	}

	private function success(\ReloadAction $action): string {

		$fqn = new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);

		return new AlertUi()->getSuccess($fqn);

	}

}
?>
