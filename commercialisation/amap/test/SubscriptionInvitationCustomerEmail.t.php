<?php
namespace amap;

/**
 * L'invitée à partager une souscription dont le bureau a saisi la fiche à son adresse, sans compte
 * rattaché : la réponse retrouve cette fiche par l'adresse de l'invitation, et l'acceptation y
 * rattache le compte.
 *
 * Ce qui s'y prouve :
 * 1. adresse vérifiée, adhésion qui court : l'invitée n'a pas à adhérer, elle accepte, sa fiche
 *    devient le second adhérent et reçoit son compte, sans demande d'adhésion ni seconde adhésion ;
 *    l'invitation à ouvrir un compte que le bureau avait envoyée avec la fiche ne sert plus ;
 * 2. adresse non vérifiée : la fiche ne se prend pas, l'invitée doit adhérer comme avant, et sa
 *    demande rattachée à la fiche se lit sans cotisation dans la file du bureau ; la page l'invite à
 *    confirmer son adresse, et l'y invite de même sans fiche à l'adresse, pour n'en rien révéler,
 *    mais pas quand elle n'a pas à adhérer, ni quand son adresse est vérifiée, ni quand son compte
 *    a déjà sa fiche, même retirée ;
 * 3. une fiche à l'adresse qui a déjà un compte, ou retirée, ne se prend pas ;
 * 4. deux fiches à l'adresse, qu'un autre chemin que le formulaire a laissées : la plus ancienne ;
 * 5. adhésion échue : la fiche est retrouvée, l'invitée doit adhérer, et sa demande s'y rattache.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe reliée au compte salarié du décor ;
 * l'invitée est le compte producteur, qui n'a aucun droit sur l'AMAP.
 *
 * Lancement : dev/test package=amap file=SubscriptionInvitationCustomerEmail
 */
class SubscriptionInvitationCustomerEmailTest extends SubscriptionFixtureTest {

	public function testTheVerifiedInviteeAcceptsOnHerRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap);

		$eCustomerRecorded = $this->recorded($eStructureAmap, invite: TRUE);
		$this->recordMembership($eStructureAmap, $eCustomerRecorded, \Clock::date());

		$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomerRecorded);
		$this->assertTrue($eInvite->notEmpty(), 'témoin : la fiche saisie par le bureau n\'a pas d\'invitation à ouvrir un compte');

		$token = $this->sent($eSubscription)['token'];

		$this->setVerified(TRUE);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['eCustomerInvited']->is($eCustomerRecorded), 'la réponse ne retrouve pas la fiche saisie à l\'adresse invitée');
		$this->assertFalse($data->e['membershipNeeded'], 'l\'invitée dont l\'adhésion court doit adhérer');
		$this->assertFalse($data->e['emailVerificationAsked'], 'l\'adresse vérifiée est invitée à se confirmer');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'l\'invitée n\'accepte pas');

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond']->is($eCustomerRecorded), 'la fiche saisie par le bureau n\'est pas le second adhérent');
		$this->assertEquals($this->userProducer, \selling\CustomerLib::getById($eCustomerRecorded['id'], ['user'])['user']['id'], 'la fiche ne reçoit pas le compte de l\'invitée');
		$this->assertEquals(1, \selling\Customer::model()->whereStructure($eStructureAmap)->whereEmail(self::EMAIL_PRODUCER)->count(), 'une seconde fiche naît à l\'adresse invitée');
		$this->assertEquals(1, Membership::model()->whereCustomer($eCustomerRecorded)->count(), 'une seconde adhésion s\'écrit');
		$this->assertEquals(0, MembershipRequest::model()->whereAmap($eStructureAmap)->whereEmail(self::EMAIL_PRODUCER)->count(), 'une demande d\'adhésion s\'écrit');
		$this->assertEquals(\structure\Invite::INVALID, \structure\InviteLib::getById($eInvite['id'], ['status'])['status'], 'l\'invitation à ouvrir un compte sert encore');

	}

	public function testAnUnverifiedInviteeStillJoins(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap);

		$eCustomerRecorded = $this->recorded($eStructureAmap);
		$this->recordMembership($eStructureAmap, $eCustomerRecorded, \Clock::date());

		$token = $this->sent($eSubscription)['token'];

		$this->setVerified(FALSE);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['eCustomerInvited']->empty(), 'une adresse non vérifiée prend la fiche saisie par le bureau');
		$this->assertTrue($data->e['membershipNeeded'], 'l\'invitée à l\'adresse non vérifiée n\'a plus à adhérer');
		$this->assertTrue($data->e['emailVerificationAsked'], 'l\'invitée à l\'adresse non vérifiée n\'apprend pas qu\'une adresse confirmée retrouverait son adhésion');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token)), 'la demande d\'adhésion de l\'invitée est refusée');

		$this->assertTrue(\selling\CustomerLib::getById($eCustomerRecorded['id'], ['user'])['user']->empty(), 'la fiche reçoit un compte à l\'adresse non vérifiée');

		$eMembershipRequest = $this->waiting($eStructureAmap);

		$this->assertTrue($eMembershipRequest['customer']->is($eCustomerRecorded), 'témoin : la demande n\'est pas rattachée à la fiche saisie par le bureau');

		$this->connect(self::USER);

		$eMembershipRequestListed = $this->viewData('ferme/'.$eStructureAmap['id'].'/demandes', ['tab' => MembershipRequest::WAITING])->cMembershipRequest->find(fn(MembershipRequest $e) => $e->is($eMembershipRequest))->first();

		$this->assertTrue($eMembershipRequestListed->isMembershipCovered(), 'la file du bureau ne sait pas que l\'acceptation reprendra l\'adhésion qui court');

	}

	public function testTheConfirmationIsAskedWhetherAnAddressRecordExistsOrNot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$token = $this->sent($eSubscription)['token'];

		$this->setVerified(FALSE);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertFalse($data->e['membershipNeeded'], 'témoin : l\'AMAP du décor exige déjà l\'adhésion');
		$this->assertFalse($data->e['emailVerificationAsked'], 'l\'invitée qui n\'a pas à adhérer est invitée à confirmer son adresse');

		$this->requireMembership($eStructureAmap);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertFalse(\selling\Customer::model()->whereStructure($eStructureAmap)->whereEmail(self::EMAIL_PRODUCER)->exists(), 'témoin : une fiche existe à l\'adresse invitée');
		$this->assertTrue($data->e['emailVerificationAsked'], 'sans fiche à l\'adresse, la page ne demande pas de confirmer l\'adresse, ce qui révèle qu\'il n\'y en a pas');

		$this->setVerified(TRUE);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['membershipNeeded'], 'témoin : l\'invitée vérifiée sans fiche n\'a pas à adhérer');
		$this->assertFalse($data->e['emailVerificationAsked'], 'l\'invitée dont l\'adresse est vérifiée est invitée à la confirmer');

		$this->setVerified(FALSE);

		// La fiche du compte lui-même, sans adhésion : il doit adhérer, et confirmer son adresse ne lui retrouverait rien.
		$eCustomerOwn = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['eCustomerInvited']->is($eCustomerOwn), 'témoin : la réponse ne prend pas la fiche du compte');
		$this->assertTrue($data->e['membershipNeeded'], 'témoin : la fiche du compte sans adhésion n\'a pas à adhérer');
		$this->assertFalse($data->e['emailVerificationAsked'], 'le compte qui a déjà sa fiche est invité à confirmer son adresse pour la retrouver');

		// Retirée, sa fiche ne sert plus à la réponse, et confirmer l'adresse n'en ferait pas prendre une
		// autre. Sans `build()`, qui jugerait le formulaire de la fiche : le cas ne veut que son statut.
		$eCustomerOwn['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerOwn, ['status']);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['eCustomerInvited']->empty(), 'témoin : la fiche retirée du compte sert encore à la réponse');
		$this->assertFalse($data->e['emailVerificationAsked'], 'le compte dont la fiche est retirée est invité à confirmer son adresse, qui ne lui retrouverait rien');

	}

	public function testARecordWithAnAccountOrRetiredIsNotTaken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap);

		$eUserOther = $this->seedUser('zztest.b2b.autre@example.org', 'Autre');

		$eCustomerRecorded = $this->recorded($eStructureAmap);
		$this->recordMembership($eStructureAmap, $eCustomerRecorded, \Clock::date());

		// Sans `build()`, qui jugerait le formulaire de la fiche : le cas ne veut que le compte posé.
		$eCustomerRecorded['user'] = $eUserOther;
		\selling\CustomerLib::update($eCustomerRecorded, ['user']);

		$token = $this->sent($eSubscription)['token'];

		$this->setVerified(TRUE);
		$this->connect($this->userProducer);

		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token])->e['eCustomerInvited']->empty(), 'une fiche à l\'adresse invitée qui a déjà un compte se prend');

		$this->connect(self::USER);

		// Sans `build()` pour la même raison : le cas veut une fiche retirée et sans compte.
		$eCustomerRecorded['user'] = new \user\User();
		$eCustomerRecorded['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerRecorded, ['user', 'status']);

		$this->connect($this->userProducer);

		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token])->e['eCustomerInvited']->empty(), 'une fiche retirée à l\'adresse invitée se prend');

	}

	public function testTheOldestRecordAndAnEndedMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->requireMembership($eStructureAmap);

		$eCustomerOldest = $this->recorded($eStructureAmap);

		// Sans `build()`, qui refuse une seconde fiche à la même adresse (`Customer::email.duplicate`) :
		// la règle de lecture départage quand même celles qu'un autre chemin a laissées.
		$eCustomerYounger = new \selling\Customer($eCustomerOldest->extracts(['structure', 'category', 'type', 'destination', 'firstName', 'deliveryCountry', 'invoiceCountry']) + [
			'user' => new \user\User(),
			'lastName' => 'zzTest B2b cadette',
			'email' => self::EMAIL_PRODUCER
		]);
		\selling\CustomerLib::create($eCustomerYounger);

		$this->recordMembership($eStructureAmap, $eCustomerOldest, date('Y-m-d', strtotime(\Clock::date().' - 2 years')));

		$token = $this->sent($eSubscription)['token'];

		$this->setVerified(TRUE);
		$this->connect($this->userProducer);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/partager', ['token' => $token]);

		$this->assertTrue($data->e['eCustomerInvited']->is($eCustomerOldest), 'deux fiches à l\'adresse invitée : la réponse ne prend pas la plus ancienne');
		$this->assertTrue($data->e['membershipNeeded'], 'l\'invitée dont l\'adhésion est échue n\'a pas à adhérer');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', $this->ask($eStructureAmap, $token)), 'la demande d\'adhésion de l\'invitée est refusée');

		$this->assertTrue($this->waiting($eStructureAmap)['customer']->is($eCustomerOldest), 'la demande de l\'invitée ne se rattache pas à la fiche la plus ancienne');

	}

	/** La souscription signée d'Agathe, titulaire reliée au compte salarié du décor. */
	private function invitationScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		return [$eStructureAmap, SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())];

	}

	/**
	 * La fiche que le bureau saisit à l'adresse du compte producteur, sans compte rattaché, par le chemin
	 * de `MembershipRequestLib` : avec `$invite`, l'invitation à ouvrir un compte part avec elle.
	 */
	private function recorded(\structure\Structure $eStructureAmap, bool $invite = FALSE): \selling\Customer {

		$this->connect(self::USER);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructureAmap,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Ines',
			'lastName' => 'zzTest B2b',
			'email' => self::EMAIL_PRODUCER,
			'deliveryCountry' => $eStructureAmap['legalCountry']['id'],
			'invoiceCountry' => $eStructureAmap['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('fiche refusée : '.json_encode($fw->get())));

		\selling\CustomerLib::createForAmap($eCustomer, invite: $invite);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** L'adhésion d'un an que le bureau enregistre sur la fiche, à partir de `$startAt`. */
	private function recordMembership(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $startAt): void {

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', [
			'amap' => $eStructureAmap['id'],
			'customer' => $eCustomer['id'],
			'price' => (string)MembershipPriceLib::getByAmap($eStructureAmap)->first()['id'],
			'amount' => '25',
			'startAt' => $startAt,
			'endAt' => date('Y-m-d', strtotime($startAt.' + 1 year - 1 day')),
			'method' => ''
		]), 'témoin : le bureau n\'enregistre pas l\'adhésion');

	}

	/** L'invitation envoyée par le titulaire à l'adresse du compte producteur, telle qu'elle attend. */
	private function sent(Subscription $eSubscription): SubscriptionInvitation {

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => self::EMAIL_PRODUCER,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'témoin : l\'invitation du titulaire est refusée');

		return SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

	}

	/**
	 * Sans `UserLib`, dont seul le lien signé de l'e-mail vérifie l'adresse (`EmailLib`) : le cas veut
	 * l'un ou l'autre état du compte producteur du décor, le temps de la transaction.
	 */
	private function setVerified(bool $verified): void {

		\user\User::model()->update(new \user\User(['id' => $this->userProducer]), ['verified' => $verified]);

	}

	/** Ce que la carte de l'invitée poste quand elle doit adhérer. */
	private function ask(\structure\Structure $eStructureAmap, string $token): array {

		return [
			'token' => $token,
			'firstName' => 'Ines',
			'lastName' => 'zzTest B2b',
			'phone' => '0639980304',
			'price' => (string)MembershipPriceLib::getByAmap($eStructureAmap)->first()['id']
		];

	}

	private function waiting(\structure\Structure $eStructureAmap): MembershipRequest {

		return MembershipRequest::model()
			->select(['id', 'customer'])
			->whereAmap($eStructureAmap)
			->whereEmail(self::EMAIL_PRODUCER)
			->whereStatus(MembershipRequest::WAITING)
			->get();

	}

	/**
	 * Sans `build()`, qui ne vérifierait que l'appartenance des valeurs à leurs listes : le décor veut
	 * un état des réglages, pas le formulaire du bureau.
	 */
	private function requireMembership(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership', 'form'];
		$eConfiguration['membershipPer'] = Configuration::HOUSEHOLD;
		$eConfiguration['formFields'] = [];
		$eConfiguration['charter'] = NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'membershipPer', 'formFields', 'charter']);

		$this->setMembershipPrice($eStructureAmap, 25.0);

	}

}
?>
