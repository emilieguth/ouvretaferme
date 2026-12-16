<?php
namespace amap;

/**
 * La confirmation d'adresse d'une demande d'adhésion, et l'entrée dans l'AMAP qui la suit.
 *
 * Ce qui s'y prouve :
 *
 * 1. une demande envoyée porte un jeton et attend sa confirmation : le bureau ne la voit pas, ne la
 *    compte pas et ne peut ni l'accepter ni la refuser ;
 * 2. le lien confirme une fois, se rejoue sans rien changer, et ne confirme plus rien passé le délai
 *    du collectif ni sur un jeton inconnu ;
 * 3. le renvoi part pour la session qui a envoyé la demande et pour elle seule, jamais deux fois dans
 *    la minute, et toujours avec le même lien ; une redemande à une adresse en attente renvoie le lien
 *    de sa demande et la donne à la session, ou la réécrit quand le lien a expiré ;
 * 4. la purge efface les demandes non confirmées dont le lien a expiré, et seulement elles ;
 * 5. la page qui suit l'envoi est la même qu'un compte existe ou non, propose le renvoi et ne porte
 *    jamais le jeton ;
 * 6. l'accueil du compte qui a fait la demande montre l'attente, puis l'entrée, qui rattache le compte
 *    et mène à l'accueil de l'AMAP ; l'e-mail d'acceptation mène au même endroit, et un autre compte y
 *    apprend avec lequel entrer, sauf le compte que le bureau a invité, renvoyé à son invitation, dont
 *    l'acceptation mène à l'accueil de l'AMAP, à l'écran comme dans le courriel ; le lien d'une demande
 *    tranchée dit l'acceptation ou le refus ;
 * 7. la page de réglages écrit le délai du lien et refuse zéro ;
 * 8. le compte vérifié qui poste sa propre adresse, la casse mise à part, l'a déjà confirmée : sa
 *    demande arrive au bureau sans lien, remplace une demande non confirmée de l'adresse, et ne
 *    double ni une demande confirmée ni l'avis au bureau ; un compte non vérifié, un compte vérifié
 *    qui poste une autre adresse et un visiteur passent par le lien, et aucun d'eux ne lit
 *    « transmise » sur une adresse déjà confirmée ;
 * 9. la page qui suit la demande arrivée au bureau, par le lien comme par le compte, sait si l'AMAP
 *    est complète au moment où elle s'affiche, pour y dire l'attente d'une place.
 *
 * Aucun courriel ne part : `SendLib::send()` rend la main en dev pour une adresse hors de
 * `MailSetting::$devSendOnly`, et les adresses du décor sont en example.org. Un e-mail ne s'y lit
 * donc qu'à ce qu'il laisse sur la demande : le lien de confirmation par `token` et `sentAt`, l'avis
 * au bureau par la demande confirmée qu'il accompagne, écrite une seule fois.
 *
 * Décor : `MembershipRequestFixtureTest`, qui ouvre et annule la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=MembershipRequestConfirm
 */
class MembershipRequestConfirmTest extends MembershipRequestFixtureTest {

	public function tearDown(): void {

		\session\SessionLib::delete(MembershipRequestLib::getSessionKey($this->getStructure($this->amap)));
		\session\SessionLib::delete(MembershipRequestLib::getSessionKeySubmittedAt($this->getStructure($this->amap)));

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		parent::tearDown();

	}

	public function testARequestWaitsForItsAddressBeforeReachingTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->submit($eStructure, ['firstName' => 'Firmin']);

		$this->assertEquals(30, strlen((string)$eMembershipRequest['token']), 'la demande porte le jeton de son lien');
		$this->assertTrue($eMembershipRequest['sentAt'] !== NULL, 'et l\'heure de son envoi');
		$this->assertEquals(NULL, $eMembershipRequest['confirmedAt'], 'elle n\'est pas confirmée');

		$this->assertFalse(in_array($eMembershipRequest['id'], $this->bureauRequestIds()), 'le bureau ne la voit pas');
		$this->assertEquals(0, MembershipRequestLib::getCounts($eStructure)[MembershipRequest::WAITING], 'et ne la compte pas');

		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'il ne peut pas l\'accepter');
		$this->assertEquals([\NotExpectedAction::class, 'acceptRefuse'], $this->executePage('amap/membershipRequest:doRefuse', ['id' => $eMembershipRequest['id']]), 'ni la refuser');

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET'), 'le lien de l\'e-mail se suit');

		$eMembershipRequestConfirmed = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertTrue($eMembershipRequestConfirmed['confirmedAt'] !== NULL, 'et confirme l\'adresse');
		$this->assertTrue(in_array($eMembershipRequest['id'], $this->bureauRequestIds()), 'le bureau voit désormais la demande');
		$this->assertEquals(1, MembershipRequestLib::getCounts($eStructure)[MembershipRequest::WAITING], 'et la compte');
		$this->assertTrue($eMembershipRequestConfirmed->acceptAccept(), 'il peut la trancher');

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET'), 'le lien se suit une seconde fois');
		$this->assertEquals($eMembershipRequestConfirmed['confirmedAt'], MembershipRequestLib::getById($eMembershipRequest['id'])['confirmedAt'], 'sans rien changer à la confirmation');

	}

	public function testAnUnknownOrExpiredLinkConfirmsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->submit($eStructure);

		$action = $this->executePageAction($this->pathConfirm(), ['token' => str_repeat('0', 30)], 'GET');

		$this->assertEquals(\AmapBaseAction::class, get_class($action), 'un jeton inconnu rend une page');
		$this->assertTrue($this->getData($action)->e->empty(), 'qui ne trouve aucune demande');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequest['createdAt'].' +8 days')));

		$action = $this->executePageAction($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET');

		$this->assertTrue($this->getData($action)->e->empty(), 'passé les 7 jours du collectif, le lien ne trouve plus rien');
		$this->assertEquals(NULL, MembershipRequestLib::getById($eMembershipRequest['id'])['confirmedAt'], 'et ne confirme rien');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequest['createdAt'].' +6 days')));

		$action = $this->executePageAction($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET');

		$this->assertTrue($this->getData($action)->e->notEmpty(), 'dans le délai, le lien trouve la demande');
		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequest['id'])['confirmedAt'] !== NULL, 'et la confirme');

	}

	public function testTheResendIsBoundToTheSessionAndToTheMinute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->submit($eStructure);

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequest['sentAt'].' +10 seconds')));

		$this->assertEquals([\FailAction::class, 'MembershipRequest::resendTooSoon'], $this->executePage($this->pathResend(), []), 'dans la minute, le renvoi est refusé');
		$this->assertTrue(AlertUi::getError('MembershipRequest::resendTooSoon') !== NULL, 'avec son message');

		$resentAt = date('Y-m-d H:i:s', strtotime($eMembershipRequest['sentAt'].' +61 seconds'));
		$this->setClock($resentAt);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathResend(), []), 'passé la minute, le renvoi part');

		$eMembershipRequestResent = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertEquals($resentAt, $eMembershipRequestResent['sentAt'], 'et retient l\'heure de l\'envoi');
		$this->assertEquals($eMembershipRequest['token'], $eMembershipRequestResent['token'], 'avec le même lien');

		\session\SessionLib::delete(MembershipRequestLib::getSessionKey($eStructure));

		$this->setClock(date('Y-m-d H:i:s', strtotime($resentAt.' +5 minutes')));

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathResend(), []), 'une autre session reçoit la même réponse');
		$this->assertEquals($resentAt, MembershipRequestLib::getById($eMembershipRequest['id'])['sentAt'], 'et rien ne part');

	}

	public function testARedemandOnAWaitingAddressSendsItsOwnLinkAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$emailBasile = 'zztest.basile@example.org';

		$eMembershipRequestBasile = $this->submit($eStructure, ['firstName' => 'Basile', 'email' => $emailBasile]);
		$eMembershipRequestCapucine = $this->submit($eStructure, ['firstName' => 'Capucine', 'email' => 'zztest.capucine@example.org']);

		$this->assertEquals($eMembershipRequestCapucine['id'], $this->getSessionRequest($eStructure), 'la session tient la dernière demande envoyée');

		$redemandAt = date('Y-m-d H:i:s', strtotime($eMembershipRequestCapucine['sentAt'].' +2 minutes'));
		$this->setClock($redemandAt);

		$this->submit($eStructure, ['firstName' => 'Basile', 'email' => $emailBasile]);

		$eMembershipRequestBasileAgain = MembershipRequestLib::getById($eMembershipRequestBasile['id']);

		$this->assertEquals(1, $this->countByEmail($eStructure, $emailBasile), 'une redemande à une adresse en attente n\'écrit pas de seconde demande');
		$this->assertEquals($redemandAt, $eMembershipRequestBasileAgain['sentAt'], 'elle renvoie le lien de la demande en attente');
		$this->assertEquals($eMembershipRequestBasile['token'], $eMembershipRequestBasileAgain['token'], 'le même lien');
		$this->assertEquals($eMembershipRequestBasile['id'], $this->getSessionRequest($eStructure), 'et la session qui tenait une autre demande tient désormais celle de cette adresse');

		$this->setClock(date('Y-m-d H:i:s', strtotime($redemandAt.' +10 seconds')));

		$this->assertEquals([\FailAction::class, 'MembershipRequest::resendTooSoon'], $this->executePage($this->pathResend(), []), 'le renvoi qui suit reste sous la borne de la minute');

		$resentAt = date('Y-m-d H:i:s', strtotime($redemandAt.' +2 minutes'));
		$this->setClock($resentAt);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathResend(), []), 'passé la minute, le renvoi part');
		$this->assertEquals($resentAt, MembershipRequestLib::getById($eMembershipRequestBasile['id'])['sentAt'], 'vers l\'adresse que la page affiche');
		$this->assertEquals($eMembershipRequestCapucine['sentAt'], MembershipRequestLib::getById($eMembershipRequestCapucine['id'])['sentAt'], 'et jamais vers celle d\'une autre demande');

		\session\SessionLib::delete(MembershipRequestLib::getSessionKey($eStructure));

		$this->setClock(date('Y-m-d H:i:s', strtotime($resentAt.' +10 seconds')));

		$this->submit($eStructure, ['firstName' => 'Basile', 'email' => $emailBasile]);

		$this->assertEquals($resentAt, MembershipRequestLib::getById($eMembershipRequestBasile['id'])['sentAt'], 'depuis une session neuve, dans la minute, rien ne repart');
		$this->assertEquals($eMembershipRequestBasile['id'], $this->getSessionRequest($eStructure), 'mais la session tient la demande');

		\session\SessionLib::delete(MembershipRequestLib::getSessionKey($eStructure));

		$redemandFreshAt = date('Y-m-d H:i:s', strtotime($resentAt.' +2 minutes'));
		$this->setClock($redemandFreshAt);

		$this->submit($eStructure, ['firstName' => 'Basile', 'email' => $emailBasile]);

		$this->assertEquals($redemandFreshAt, MembershipRequestLib::getById($eMembershipRequestBasile['id'])['sentAt'], 'passé la minute, la redemande depuis une session neuve renvoie le lien');
		$this->assertEquals($eMembershipRequestBasile['id'], $this->getSessionRequest($eStructure), 'et la session tient la demande');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequestBasile['createdAt'].' +8 days')));

		$this->submit($eStructure, ['firstName' => 'Basile', 'email' => $emailBasile]);

		$eMembershipRequestBasileNew = $this->lastRequest($eStructure);

		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestBasile['id'])->empty(), 'le lien expiré, la demande s\'efface');
		$this->assertEquals($emailBasile, $eMembershipRequestBasileNew['email'], 'et se réécrit');
		$this->assertEquals(1, $this->countByEmail($eStructure, $emailBasile), 'seule');
		$this->assertTrue($eMembershipRequestBasileNew['token'] !== $eMembershipRequestBasile['token'], 'avec un lien neuf');
		$this->assertEquals(NULL, $eMembershipRequestBasileNew['confirmedAt'], 'à confirmer');
		$this->assertEquals($eMembershipRequestBasileNew['id'], $this->getSessionRequest($eStructure), 'que la session tient');

	}

	/**
	 * Un renvoi forgé juste après le formulaire répond de la même façon quelle que soit l'adresse : une
	 * réponse qui varierait dirait à qui essaie une liste lesquelles ont une demande chez ce collectif.
	 */
	public function testTheResendRightAfterTheFormSaysNothingOfTheAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$emailWaiting = 'zztest.attente@example.org';
		$emailConfirmed = 'zztest.confirmee@example.org';

		$this->submit($eStructure, ['email' => $emailWaiting]);
		$eMembershipRequestConfirmed = $this->submit($eStructure, ['email' => $emailConfirmed]);
		$this->confirm($eMembershipRequestConfirmed);

		$submittedAt = date('Y-m-d H:i:s', strtotime($eMembershipRequestConfirmed['sentAt'].' +5 minutes'));

		foreach([
			'pour une adresse inconnue' => 'zztest.inconnue@example.org',
			'pour une demande non confirmée' => $emailWaiting,
			'pour une demande confirmée en attente' => $emailConfirmed
		] as $case => $email) {

			\session\SessionLib::delete(MembershipRequestLib::getSessionKey($eStructure));

			$this->setClock($submittedAt);
			$this->submit($eStructure, ['email' => $email]);

			$this->setClock(date('Y-m-d H:i:s', strtotime($submittedAt.' +10 seconds')));

			$this->assertEquals([\FailAction::class, 'MembershipRequest::resendTooSoon'], $this->executePage($this->pathResend(), []), 'le renvoi dans la minute qui suit le formulaire est refusé, '.$case);

			$submittedAt = date('Y-m-d H:i:s', strtotime($submittedAt.' +5 minutes'));

		}

		$this->assertEquals($eMembershipRequestConfirmed['sentAt'], MembershipRequestLib::getById($eMembershipRequestConfirmed['id'])['sentAt'], 'la demande confirmée garde l\'heure de son dernier envoi réel');

	}

	public function testTheLinkOfARefusedRequestSaysTheRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->receive($eStructure);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doRefuse', [
			'id' => $eMembershipRequest['id'],
			'refusedReason' => 'Le collectif est complet cette saison.'
		]), 'le bureau refuse');

		$html = $this->renderConfirm($eMembershipRequest['token']);

		$this->assertTrue(str_contains($html, 'Le bureau n\'a pas retenu votre demande d\'adhésion'), 'le lien d\'une demande refusée dit le refus');
		$this->assertFalse(str_contains($html, 'ne vaut plus'), 'et ne se dit pas périmé');
		$this->assertFalse(str_contains($html, MembershipRequestUi::urlPublic($eStructure)), 'ni n\'invite à refaire la demande');

		$html = $this->renderConfirm(str_repeat('0', 30));

		$this->assertTrue(str_contains($html, 'ne vaut plus'), 'un lien faux se dit périmé');

	}

	public function testThePurgeErasesExpiredUnconfirmedRequestsOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequestUnconfirmed = $this->submit($eStructure, ['email' => 'zztest.sans-suite@example.org']);
		$eMembershipRequestConfirmed = $this->receive($eStructure, ['email' => 'zztest.confirmee@example.org']);

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequestUnconfirmed['createdAt'].' +6 days')));

		MembershipRequestLib::purgeUnconfirmed();

		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestUnconfirmed['id'])->notEmpty(), 'dans le délai, la demande non confirmée reste');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequestUnconfirmed['createdAt'].' +8 days')));

		MembershipRequestLib::purgeUnconfirmed();

		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestUnconfirmed['id'])->empty(), 'passé le délai, elle s\'efface');
		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestConfirmed['id'])->notEmpty(), 'la demande confirmée reste, aussi vieille soit-elle');

	}

	public function testTheSentPageNamesTheAddressAndOffersTheResend(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$actionAccount = $this->executePageAction($this->pathCreate(), $this->input(['email' => self::EMAIL_PRODUCER]));
		$actionNone = $this->executePageAction($this->pathCreate(), $this->input(['email' => 'zztest.sans-compte@example.org']));

		$uiMembershipRequest = new MembershipRequestUi();

		$sentAccount = $uiMembershipRequest->getSent($eStructure, $this->getData($actionAccount)->e);
		$sentNone = $uiMembershipRequest->getSent($eStructure, $this->getData($actionNone)->e);

		$this->assertEquals(
			str_replace(self::EMAIL_PRODUCER, 'adresse', $sentAccount),
			str_replace('zztest.sans-compte@example.org', 'adresse', $sentNone),
			'la même page, l\'adresse mise à part, qu\'un compte existe ou non'
		);

		$html = html_entity_decode($sentNone, ENT_QUOTES);

		$this->assertTrue(str_contains($html, '/amap/'.$this->amap.'/adherer/:doResend'), 'la page ne propose pas le renvoi');
		$this->assertTrue(str_contains($html, 'data-delay="'.MembershipRequest::RESEND_DELAY.'"'), 'grisé le temps que le serveur refuse');

		$this->assertFalse(str_contains($sentNone, $this->lastRequest($eStructure)['token']), 'le jeton ne va jamais dans la page');

	}

	public function testTheHomeCardWaitsThenLetsTheAccountEnter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eUserEmployee = $this->getUser($this->userEmployee);
		$eUserProducer = $this->getUser($this->userProducer);

		$this->assertTrue(\selling\CustomerLib::getByEmailAndStructure(self::EMAIL_EMPLOYEE, $eStructure)->empty(), 'le décor ne connaît pas encore ce foyer dans l\'AMAP');

		$this->submit($eStructure, ['email' => self::EMAIL_EMPLOYEE]);

		$this->assertEquals('', $this->customerSpace($eUserEmployee), 'une demande non confirmée ne fait aucune carte');

		$this->confirm($this->lastRequest($eStructure));

		$cMembershipRequest = MembershipRequestLib::getByUser($eUserEmployee);

		$this->assertEquals(1, $cMembershipRequest->count(), 'la demande confirmée fait une carte');
		$this->assertEquals('', $this->customerSpace($eUserProducer), 'sur le seul compte de l\'adresse');

		$html = $this->customerSpace($eUserEmployee);

		$this->assertFalse(str_contains($html, HomeUi::urlEnter($eStructure)), 'sans entrée tant que le bureau n\'a pas accepté');

		$eMembershipRequest = $this->lastRequest($eStructure);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau accepte');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertTrue(\selling\CustomerInviteLib::getByCustomer(\selling\CustomerLib::getById($eMembershipRequest['customer']['id']))->empty(), 'l\'adresse a un compte : aucune invitation n\'en double l\'entrée');

		// Ce que l'acceptation a posé avant d'envoyer l'e-mail, que la relecture ne porte pas.
		$eMembershipRequest['hasAccount'] = TRUE;

		$mail = implode('', MembershipRequestUi::getAcceptedMail($eMembershipRequest));

		$this->assertTrue(str_contains($mail, \Lime::getUrl().HomeUi::urlEnter($eStructure)), 'l\'e-mail d\'acceptation mène à l\'entrée');

		$html = $this->customerSpace($eUserEmployee);

		$this->assertTrue(str_contains($html, HomeUi::urlEnter($eStructure)), 'la carte mène désormais à l\'entrée');

		$data = $this->loadCustomerSpace($eUserEmployee);
		// Écrites hors des Lib, qui n'inviteraient pas une fiche déjà rattachée à un compte : le filtre ne
		// lit que le lien entre l'invitation et la fiche, et le cas veut précisément ce lien.
		$cInvite = new \Collection();

		foreach([$eMembershipRequest['customer'], new \selling\Customer()] as $eCustomerInvited) {

			$eInvite = new \structure\Invite([
				'structure' => $eStructure,
				'type' => \structure\Invite::CUSTOMER,
				'key' => 'test-'.uniqid(),
				'status' => \structure\Invite::PENDING,
				'used' => 0
			]);

			\structure\Invite::model()->insert($eInvite);

			if($eCustomerInvited->notEmpty()) {

				$eCustomerInvite = new \selling\CustomerInvite([
					'structure' => $eStructure,
					'invite' => $eInvite,
					'customer' => $eCustomerInvited
				]);

				\selling\CustomerInvite::model()->insert($eCustomerInvite);

			}

			$cInvite[$eInvite['id']] = $eInvite;

		}

		$this->assertEquals(1, \main\CustomerSpaceLib::filterInvites($cInvite, $data->customerSpace)->count(), 'l\'accueil n\'offre pas une invitation à la fiche que la carte rattache, et garde les autres');

		// Le foyer reclique ensuite sur son lien, qui accepterait ces invitations sans adresse
		foreach($cInvite as $eInvite) {
			\structure\InviteLib::delete($eInvite);
		}

		$html = $this->clickConfirmAgain($eStructure, $eMembershipRequest);

		$this->assertTrue(str_contains($html, HomeUi::urlEnter($eStructure)), 'le foyer qui reclique sur son lien après l\'acceptation trouve l\'entrée');

		\user\ConnectionLib::setOnline($eUserProducer);

		$this->assertEquals(\AmapBaseAction::class, get_class($this->executePageAction(substr(HomeUi::urlEnter($eStructure), 1), [], 'GET')), 'un autre compte reçoit une page');
		$this->assertTrue(\selling\CustomerLib::getById($eMembershipRequest['customer']['id'])['user']->empty(), 'et n\'entre pas à sa place');

		$html = $this->renderView(substr(HomeUi::urlEnter($eStructure), 1), 'amap/membershipRequest', '/amap/{id@int}/entrer');

		$this->assertFalse(str_contains($html, self::EMAIL_EMPLOYEE), 'la page montre l\'adresse du foyer accepté à un autre compte');
		$this->assertTrue(str_contains($html, '/user/log:out'), 'et lui propose de changer de compte');

		\user\ConnectionLib::setOnline($eUserEmployee);

		$action = $this->executePageAction(substr(HomeUi::urlEnter($eStructure), 1), [], 'GET');

		$this->assertEquals(\RedirectAction::class, get_class($action), 'l\'entrée redirige');
		$this->assertEquals(HomeUi::url($eStructure), new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'vers l\'accueil de l\'AMAP');
		$this->assertEquals($eUserEmployee['id'], \selling\CustomerLib::getById($eMembershipRequest['customer']['id'])['user']['id'], 'et rattache le compte à la fiche du foyer');
		$this->assertTrue(MembershipRequestLib::getByUser($eUserEmployee)->empty(), 'la carte a fait son office');

	}

	/**
	 * L'adhérent que le bureau a inscrit et invité lui-même n'a pas de demande : l'entrée le renvoie à
	 * son invitation, qu'il accepte de lui-même, au lieu de lui dire que son compte n'est pas le bon.
	 */
	public function testAnInvitedAccountIsSentToItsInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$path = substr(HomeUi::urlEnter($eStructure), 1);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$eCustomer = $this->createCustomer($eStructure, 'Ines', self::EMAIL_EMPLOYEE);
		$eCustomerElsewhere = $this->createCustomer($this->getStructure($this->producer), 'Ines', self::EMAIL_EMPLOYEE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('selling/customerInvite:doCreate', ['customer' => $eCustomerElsewhere['id'], 'email' => self::EMAIL_EMPLOYEE]), 'une autre structure invite la même adresse');

		\user\ConnectionLib::setOnline($eUserEmployee);

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage($path, [], 'GET'), 'l\'invitation d\'une autre structure n\'ouvre pas l\'entrée de l\'AMAP');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eInviteMember = new \structure\Invite([
			'structure' => $eStructure,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructure, 'producer'),
			'email' => self::EMAIL_EMPLOYEE,
			'notifyEmail' => FALSE
		]);

		\structure\InviteLib::create($eInviteMember);

		\user\ConnectionLib::setOnline($eUserEmployee);

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage($path, [], 'GET'), 'une invitation à un rôle de l\'AMAP n\'est pas celle d\'un adhérent');

		// Une invitation en cours à la même adresse ferait refuser celle de l'adhérent comme doublon.
		\structure\InviteLib::delete($eInviteMember);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('selling/customerInvite:doCreate', ['customer' => $eCustomer['id'], 'email' => self::EMAIL_EMPLOYEE]), 'le bureau invite l\'adhérent');

		$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		\user\ConnectionLib::setOnline($eUserEmployee);

		$this->assertEquals($eInvite->getLink(), $this->redirection($path, [], 'GET'), 'le compte invité est renvoyé à son invitation');
		$this->assertTrue(\selling\CustomerLib::getById($eCustomer['id'])['user']->empty(), 'sans que l\'entrée l\'accepte à sa place');

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage($path, [], 'GET'), 'un autre compte apprend toujours avec lequel entrer');

	}

	/**
	 * L'invitation acceptée rattache le compte à la fiche de l'adhérent, et l'accueil qui suit mène à
	 * l'AMAP, où ce compte entre désormais.
	 */
	public function testAnAcceptedInvitationLeadsToTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$eUserEmployee = $this->getUser($this->userEmployee);

		$eCustomer = $this->createCustomer($eStructure, 'Ines', self::EMAIL_EMPLOYEE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('selling/customerInvite:doCreate', ['customer' => $eCustomer['id'], 'email' => self::EMAIL_EMPLOYEE]), 'le bureau invite l\'adhérent');

		$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		\user\ConnectionLib::setOnline($eUserEmployee);

		$welcome = '/structure/invite:welcome?key='.$eInvite['key'];

		$this->assertEquals($welcome, $this->redirection('structure/invite:doJoin', ['key' => $eInvite['key']]), 'l\'adhérent accepte son invitation');

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$this->assertEquals($eUserEmployee['id'], $eCustomer['user']['id'], 'son compte porte désormais la fiche');
		$this->assertTrue($eCustomer->acceptAmapHome(), 'qui ouvre l\'accueil de l\'AMAP');

		$html = $this->renderRoute($welcome);

		$this->assertTrue(str_contains($html, 'href="'.HomeUi::url($eStructure).'"'), 'l\'accueil qui suit l\'acceptation mène à l\'AMAP');

		[, , $mail] = \structure\InviteUi::getAcceptCustomerMail(\structure\InviteLib::getByKey($eInvite['key'], onlyPending: FALSE), $eUserEmployee);

		$this->assertTrue(str_contains($mail, 'href="'.\Lime::getUrl().HomeUi::url($eStructure).'"'), 'le courriel d\'acceptation mène au même endroit');

	}

	public function testAnAddressWithoutAccountKeepsItsInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->receive($eStructure, ['email' => 'zztest.sans-compte@example.org']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau accepte');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertTrue(\selling\CustomerInviteLib::getByCustomer(\selling\CustomerLib::getById($eMembershipRequest['customer']['id']))->notEmpty(), 'sans compte, l\'invitation à le créer part');

		$eMembershipRequest['hasAccount'] = FALSE;

		$mail = implode('', MembershipRequestUi::getAcceptedMail($eMembershipRequest));

		$this->assertTrue(str_contains($mail, 'second e-mail'), 'et l\'e-mail d\'acceptation l\'annonce');

		$html = $this->clickConfirmAgain($eStructure, $eMembershipRequest);

		$this->assertTrue(str_contains($html, 'invitation reçue'), 'le foyer qui reclique sur son lien après l\'acceptation apprend que l\'invitation l\'attend');
		$this->assertFalse(str_contains($html, HomeUi::urlEnter($eStructure)), 'sans entrée, faute de compte');

	}

	public function testTheSettingsPageWritesTheConfirmDays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$this->assertEquals([\FailAction::class, 'Configuration::formConfirmDays.check'], $this->executePage('amap/configuration:doUpdateFormConfirmDays', [
			'amap' => $this->amap,
			'formConfirmDays' => '0'
		]), 'zéro jour n\'est pas un délai');
		$this->assertTrue(AlertUi::getError('Configuration::formConfirmDays.check') !== NULL, 'et le refus a son message');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFormConfirmDays', [
			'amap' => $this->amap,
			'formConfirmDays' => '14'
		]), 'le délai s\'enregistre');

		$this->assertEquals(14, ConfigurationLib::readByStructure($eStructure)['formConfirmDays']);
		$this->assertTrue(AlertUi::getSuccess('Configuration::formConfirmDaysUpdated') !== NULL, 'avec son message de succès');

	}

	public function testAVerifiedAccountSendsItsRequestStraightToTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], emailForm: TRUE);

		$this->connectEmployee(TRUE);

		$action = $this->executePageAction($this->pathCreate(), $this->input(['firstName' => 'Salomé', 'email' => mb_strtoupper(self::EMAIL_EMPLOYEE)]));

		$eMembershipRequest = $this->lastRequest($eStructure);

		$this->assertEquals(1, $this->countByEmail($eStructure, self::EMAIL_EMPLOYEE), 'la demande est écrite');
		$this->assertTrue($eMembershipRequest['confirmedAt'] !== NULL, 'confirmée dès la réception, la casse de l\'adresse mise à part');
		$this->assertEquals([NULL, NULL], [$eMembershipRequest['token'], $eMembershipRequest['sentAt']], 'sans lien à suivre ni e-mail de confirmation');
		$this->assertTrue($this->getData($action)->e['confirmedAt'] !== NULL, 'la page qui suit l\'envoi lit la confirmation');
		$this->assertEquals($eMembershipRequest['id'], $this->getSessionRequest($eStructure), 'la session tient la demande');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertTrue(in_array($eMembershipRequest['id'], $this->bureauRequestIds()), 'le bureau voit la demande');
		$this->assertEquals(1, MembershipRequestLib::getCounts($eStructure)[MembershipRequest::WAITING], 'et la compte');

	}

	public function testAnUnverifiedAccountOrAnotherAddressGoesThroughTheLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], emailForm: TRUE);

		foreach([
			'compte non vérifié, son adresse' => [FALSE, self::EMAIL_EMPLOYEE],
			'compte vérifié, une autre adresse' => [TRUE, 'zztest.autre-adresse@example.org'],
		] as $case => [$verified, $email]) {

			$this->connectEmployee($verified);

			$action = $this->executePageAction($this->pathCreate(), $this->input(['firstName' => 'Salomé', 'email' => $email]));

			$eMembershipRequest = $this->lastRequest($eStructure);

			$this->assertEquals($email, $eMembershipRequest['email'], 'la demande est écrite ('.$case.')');
			$this->assertEquals(NULL, $eMembershipRequest['confirmedAt'], 'elle attend sa confirmation ('.$case.')');
			$this->assertEquals(30, strlen((string)$eMembershipRequest['token']), 'elle porte le jeton de son lien ('.$case.')');
			$this->assertTrue($eMembershipRequest['sentAt'] !== NULL, 'que l\'e-mail de confirmation envoie ('.$case.')');
			$this->assertEquals(NULL, $this->getData($action)->e['confirmedAt'], 'la page qui suit l\'envoi demande de confirmer ('.$case.')');

			\user\ConnectionLib::setOnline($this->getUser(self::USER));

			$this->assertFalse(in_array($eMembershipRequest['id'], $this->bureauRequestIds()), 'le bureau ne voit pas la demande ('.$case.')');

		}

	}

	public function testAVerifiedAccountReplacesAnUnconfirmedRequestOfItsAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], emailForm: TRUE);

		$eMembershipRequestUnconfirmed = $this->submit($eStructure, ['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]);
		$eMembershipRequestElsewhere = $this->submit($eStructure, ['firstName' => 'Salomé', 'email' => 'zztest.ailleurs@example.org']);

		$this->assertEquals($eMembershipRequestElsewhere['id'], $this->getSessionRequest($eStructure), 'témoin : la session tient une demande sous une autre adresse');

		$this->connectEmployee(TRUE);

		$eMembershipRequest = $this->submit($eStructure, ['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]);

		$this->assertEquals(1, $this->countByEmail($eStructure, self::EMAIL_EMPLOYEE), 'une seule demande sous l\'adresse');
		$this->assertTrue(MembershipRequestLib::getById($eMembershipRequestUnconfirmed['id'])->empty(), 'la demande non confirmée s\'efface');
		$this->assertTrue($eMembershipRequest['confirmedAt'] !== NULL, 'la neuve est confirmée');
		$this->assertEquals($eMembershipRequest['id'], MembershipRequestLib::getBySession($eStructure, ConfigurationLib::readByStructure($eStructure))['id'], 'la session la tient, et non la demande antérieure');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequestElsewhere['sentAt'].' +5 minutes')));

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathResend(), []), 'le renvoi qui suit répond comme d\'habitude');
		$this->assertEquals($eMembershipRequestElsewhere['sentAt'], MembershipRequestLib::getById($eMembershipRequestElsewhere['id'])['sentAt'], 'et ne vise pas la demande antérieure de la session');

	}

	public function testAConfirmedAddressStaysWaitingForWhoDoesNotProveIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], emailForm: TRUE);

		$eMembershipRequestConfirmed = $this->receive($eStructure, ['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]);

		$this->assertTrue($eMembershipRequestConfirmed['confirmedAt'] !== NULL, 'témoin : une demande confirmée attend sous l\'adresse');

		foreach([
			'visiteur' => fn() => \user\ConnectionLib::setOnline(new \user\User()),
			'compte non vérifié' => fn() => $this->connectEmployee(FALSE),
		] as $case => $connect) {

			$connect();

			$action = $this->executePageAction($this->pathCreate(), $this->input(['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]));

			$this->assertEquals(NULL, $this->getData($action)->e['confirmedAt'], 'la page ne dit pas l\'adresse confirmée ('.$case.')');
			$this->assertEquals(1, $this->countByEmail($eStructure, self::EMAIL_EMPLOYEE), 'aucune demande de plus ('.$case.')');

		}

	}

	public function testAVerifiedAccountPostingAgainKeepsItsRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: [], emailForm: TRUE);

		$this->connectEmployee(TRUE);

		$eMembershipRequest = $this->submit($eStructure, ['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]);

		$this->assertTrue($eMembershipRequest['confirmedAt'] !== NULL, 'témoin : la première demande du compte est confirmée');

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequest['confirmedAt'].' +2 minutes')));

		$action = $this->executePageAction($this->pathCreate(), $this->input(['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]));

		$this->assertEquals(1, $this->countByEmail($eStructure, self::EMAIL_EMPLOYEE), 'aucune demande de plus');
		$this->assertEquals($eMembershipRequest['id'], $this->lastRequest($eStructure)['id'], 'la même demande attend');
		$this->assertEquals($eMembershipRequest['confirmedAt'], $this->getData($action)->e['confirmedAt'], 'la page qui suit l\'envoi lit sa confirmation');
		$this->assertEquals($eMembershipRequest['id'], $this->getSessionRequest($eStructure), 'que la session tient');

	}

	public function testTheNextStepsKnowWhetherTheAmapIsFull(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$households = $this->countHouseholds($eStructure);

		foreach([
			'AMAP complète' => [$households, TRUE],
			'une place libre' => [$households + 1, FALSE],
		] as $case => [$capacity, $full]) {

			$this->configure($eStructure, fields: [], capacity: $capacity, emailForm: TRUE);

			\user\ConnectionLib::setOnline(new \user\User());

			$eMembershipRequest = $this->submit($eStructure, ['firstName' => 'Firmin', 'email' => 'zztest.firmin-'.($full ? 'complete' : 'place').'@example.org']);

			$action = $this->executePageAction($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET');

			$this->assertTrue(MembershipRequestLib::getById($eMembershipRequest['id'])['confirmedAt'] !== NULL, 'témoin : le lien confirme la demande ('.$case.')');
			$this->assertEquals($full, $this->getData($action)->e['collectiveFull'], 'la page du lien sait si l\'AMAP est complète ('.$case.')');

			$this->connectEmployee(TRUE);

			$action = $this->executePageAction($this->pathCreate(), $this->input(['firstName' => 'Salomé', 'email' => self::EMAIL_EMPLOYEE]));

			$this->assertTrue($this->getData($action)->e['confirmedAt'] !== NULL, 'témoin : la demande du compte vérifié arrive au bureau dès l\'envoi ('.$case.')');
			$this->assertEquals($full, $this->getData($action)->e['collectiveFull'], 'la page qui suit l\'envoi le sait aussi ('.$case.')');

		}

	}

	private function pathConfirm(): string {
		return 'amap/'.$this->amap.'/adherer/confirmer';
	}

	private function pathResend(): string {
		return 'amap/'.$this->amap.'/adherer/:doResend';
	}

	/** La demande telle que le formulaire la dépose, avant que le lien de l'e-mail soit suivi. */
	private function submit(\structure\Structure $eStructure, array $fields = []): MembershipRequest {

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathCreate(), $this->input($fields)), 'la demande est envoyée');

		return $this->lastRequest($eStructure);

	}

	/**
	 * Le lien de l'e-mail, suivi de nouveau bien après son délai : une demande acceptée ne s'y lit
	 * jamais comme un lien périmé.
	 */
	private function clickConfirmAgain(\structure\Structure $eStructure, MembershipRequest $eMembershipRequest): string {

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->setClock(date('Y-m-d H:i:s', strtotime($eMembershipRequest['createdAt'].' +30 days')));

		$html = new MembershipRequestUi()->getConfirmed($eStructure, $this->getData($this->executePageAction($this->pathConfirm(), ['token' => $eMembershipRequest['token']], 'GET'))->e);

		$this->assertFalse(str_contains($html, 'ne vaut plus'), 'le lien d\'une demande acceptée ne se dit pas périmé');
		$this->assertFalse(str_contains($html, MembershipRequestUi::urlPublic($eStructure)), 'et n\'invite pas à refaire la demande');

		return $html;

	}

	private function renderConfirm(string $token): string {
		return $this->renderView($this->pathConfirm(), 'amap/membershipRequest', '/amap/{id@int}/adherer/confirmer', ['token' => $token]);
	}

	/** La demande que la session tient, celle que « Renvoyer l'e-mail » viserait. */
	private function getSessionRequest(\structure\Structure $eStructure): int {

		$key = MembershipRequestLib::getSessionKey($eStructure);

		return \session\SessionLib::exists($key) ? (int)\session\SessionLib::get($key) : 0;

	}

	/**
	 * Le salarié du décor, connecté, son adresse vérifiée ou non selon le cas.
	 *
	 * Sans `UserLib` ni `build()` : seul le lien signé de l'e-mail vérifie une adresse dans le produit,
	 * et le cas éprouve les deux états du même compte, que la transaction de la méthode annule.
	 */
	private function connectEmployee(bool $verified): void {

		\user\User::model()->update(new \user\User(['id' => $this->userEmployee]), ['verified' => $verified]);

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

	}

	private function countByEmail(\structure\Structure $eStructure, string $email): int {

		return MembershipRequest::model()
			->whereAmap($eStructure)
			->whereEmail($email)
			->count();

	}

	/** Les demandes que l'écran du bureau liste, telles que sa page les prépare. */
	private function bureauRequestIds(): array {
		return $this->getData($this->executePageAction('ferme/'.$this->amap.'/demandes', [], 'GET'))->cMembershipRequest->getIds();
	}

	private function getData(\ViewAction $action): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
	}

	/**
	 * L'espace client du compte, préparé et rendu comme l'accueil le prépare et le rend : la carte n'y
	 * arrive que par l'événement de `main`, que ce chemin éprouve.
	 */
	private function loadCustomerSpace(\user\User $eUser): \stdClass {

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		\main\CustomerSpaceLib::load($data);

		return $data;

	}

	private function customerSpace(\user\User $eUser): string {
		return new \main\HomeUi()->getCustomerSpace($this->loadCustomerSpace($eUser)->customerSpace);
	}

}
?>
