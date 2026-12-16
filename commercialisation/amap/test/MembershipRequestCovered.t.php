<?php
namespace amap;

/**
 * La demande d'adhésion d'un foyer dont le bureau a déjà enregistré l'adhésion, sur la fiche qu'il a
 * saisie à son adresse, que son compte ne porte pas encore.
 *
 * Ce qui s'y prouve :
 * 1. venue d'une invitation à partager, que l'invitée à l'adresse non vérifiée a dû demander,
 *    l'acceptation par le bureau n'écrit pas de seconde adhésion :
 *    la demande reprend celle qui court, la dernière quand deux périodes se suivent, aucun tarif
 *    n'est à choisir, même arrivée sur une file pleine qui ne fige aucun montant, l'onglet des acceptées ne montre aucune cotisation, et l'invitée entre dans le
 *    partage ;
 * 2. venue du formulaire public sans invitation, elle renouvelle l'adhésion au lendemain de son
 *    échéance (CL-74), et l'onglet des acceptées montre la cotisation demandée.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe reliée au compte salarié du décor ;
 * l'invitée est le compte producteur, qui n'a aucun droit sur l'AMAP.
 *
 * Lancement : dev/test package=amap file=MembershipRequestCovered
 */
class MembershipRequestCoveredTest extends SubscriptionFixtureTest {

	public function testTheInvitationTakesTheRunningMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// La souscription s'engage avant que le collectif n'exige l'adhésion : la titulaire n'a pas à adhérer pour le décor.
		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$this->requireMembership($eStructureAmap);

		[$eCustomerInvited, $eMembership] = $this->recorded($eStructureAmap, 'Ines', periods: 2);

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => self::EMAIL_PRODUCER,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'témoin : l\'invitation du titulaire est refusée');

		$token = SubscriptionInvitationLib::getRunningBySubscription($eSubscription)['token'];

		// La file pleine à l'arrivée de la demande : la réception ne fige aucun montant
		// (`MembershipRequestLib::isMembershipAsked()`), et seule l'adhésion qui court dit alors
		// qu'aucun tarif n'est à choisir. Sans `build()`, qui jugerait le formulaire des réglages : le
		// décor veut une capacité, pas ce formulaire.
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['formCapacity'] = \selling\CustomerLib::getCountsByStructure($eStructureAmap)[\selling\Customer::ACTIVE];

		ConfigurationLib::update($eConfiguration, ['formCapacity']);

		// Sans `UserLib`, dont seul le lien signé de l'e-mail vérifie l'adresse : une adresse vérifiée
		// prendrait la fiche à l'acceptation de l'invitation (`SubscriptionInvitationLib::prepareAnswer()`),
		// et seule une adresse non vérifiée fait encore arriver la demande au bureau.
		\user\User::model()->update(new \user\User(['id' => $this->userProducer]), ['verified' => FALSE]);

		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAsk', [
			'token' => $token,
			'firstName' => 'Ines',
			'lastName' => 'ZZTEST',
			'phone' => '0639980304',
			'price' => (string)MembershipPriceLib::getByAmap($eStructureAmap)->first()['id']
		]), 'témoin : la demande d\'adhésion de l\'invitée est refusée');

		$eMembershipRequest = $this->waitingByEmail($eStructureAmap);

		$this->assertTrue($eMembershipRequest['customer']->is($eCustomerInvited), 'témoin : la demande n\'est pas rattachée à la fiche saisie par le bureau');

		$this->connect(self::USER);

		$eMembershipRequestPanel = $this->viewData('amap/membershipRequest:accept', ['id' => $eMembershipRequest['id']])->e;

		$this->assertEquals(NULL, $eMembershipRequestPanel['amount'], 'témoin : la demande arrivée sur une file pleine porte un montant');
		$this->assertTrue($eMembershipRequestPanel['eConfiguration']->hasMembershipPrice(), 'témoin : le collectif ne déclare aucun tarif');
		$this->assertTrue($eMembershipRequestPanel->isMembershipCovered(), 'le panneau du bureau ne sait pas que l\'adhésion court déjà');
		$this->assertFalse($eMembershipRequestPanel->isPriceChosenOnAccept($eMembershipRequestPanel['eConfiguration']), 'le bureau doit choisir un tarif pour une adhésion qui court déjà');
		$this->assertEquals($eMembership['endAt'], $eMembershipRequestPanel['eMembershipCurrent']['endAt'], 'le panneau du bureau ne montre pas l\'échéance de la dernière période');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau n\'accepte pas la demande');

		$this->assertEquals(2, Membership::model()->whereCustomer($eCustomerInvited)->whereStatus(Membership::VALID)->count(), 'une troisième adhésion s\'écrit derrière les deux périodes que le bureau a saisies');
		$this->assertEquals(
			[MembershipRequest::ACCEPTED, $eMembership['id']],
			[MembershipRequestLib::getById($eMembershipRequest['id'], ['status'])['status'], MembershipRequestLib::getById($eMembershipRequest['id'], ['membership'])['membership']['id']],
			'la demande acceptée ne reprend pas l\'adhésion qui court'
		);
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond']->is($eCustomerInvited), 'l\'invitée n\'entre pas dans le partage');
		$this->assertTrue($this->accepted($eStructureAmap, $eMembershipRequest)['membershipReused'], 'l\'onglet des acceptées montre une cotisation que l\'acceptation n\'a pas demandée');

	}

	public function testThePublicFormStillRenews(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$this->requireMembership($eStructureAmap);

		[$eCustomer, $eMembership] = $this->recorded($eStructureAmap, 'Ines');

		// Sans `build()`, qui jugerait le formulaire posté : `MembershipRequestTest` l'éprouve, ce cas ne
		// veut qu'une demande confirmée du formulaire public, à l'adresse de la fiche.
		$eMembershipRequest = MembershipRequestLib::getNew($eStructureAmap, ConfigurationLib::readByStructure($eStructureAmap));
		$eMembershipRequest->merge([
			'firstName' => 'Ines',
			'lastName' => 'ZZTEST',
			'email' => self::EMAIL_PRODUCER,
			'phone' => '0639980304',
			'priceName' => $eMembershipRequest['eConfiguration']['cMembershipPrice']->first()['name'],
			'method' => new \payment\Method()
		]);
		MembershipRequestLib::create($eMembershipRequest);
		MembershipRequestLib::confirm($eMembershipRequest);

		$this->assertFalse($this->viewData('amap/membershipRequest:accept', ['id' => $eMembershipRequest['id']])->e->isMembershipCovered(), 'une demande sans invitation reprend l\'adhésion au lieu de la renouveler');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau n\'accepte pas la demande');

		$this->assertEquals(
			[date('Y-m-d', strtotime($eMembership['endAt'].' + 1 day'))],
			Membership::model()
				->whereCustomer($eCustomer)
				->whereStatus(Membership::VALID)
				->whereId('!=', $eMembership['id'])
				->getColumn('startAt'),
			'la demande du formulaire public ne renouvelle pas l\'adhésion au lendemain de son échéance (CL-74)'
		);

		$this->assertFalse($this->accepted($eStructureAmap, $eMembershipRequest)['membershipReused'], 'l\'onglet des acceptées tait la cotisation que le renouvellement a demandée');

	}

	/**
	 * La fiche que le bureau saisit à l'adresse du compte producteur, sans compte rattaché, et les
	 * périodes d'adhésion qu'il y enregistre bout à bout, la dernière rendue.
	 */
	private function recorded(\structure\Structure $eStructureAmap, string $firstName, int $periods = 1): array {

		$eCustomer = $this->customer($eStructureAmap, $firstName, email: self::EMAIL_PRODUCER);

		$this->connect(self::USER);

		$startAt = \Clock::date();

		for($period = 0; $period < $periods; $period++) {

			$endAt = date('Y-m-d', strtotime($startAt.' + 1 year - 1 day'));

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', [
				'amap' => $eStructureAmap['id'],
				'customer' => $eCustomer['id'],
				'price' => (string)MembershipPriceLib::getByAmap($eStructureAmap)->first()['id'],
				'amount' => '25',
				'startAt' => $startAt,
				'endAt' => $endAt,
				'method' => ''
			]), 'témoin : le bureau n\'enregistre pas l\'adhésion');

			$startAt = date('Y-m-d', strtotime($endAt.' + 1 day'));

		}

		$eMembership = Membership::model()
			->select(['id', 'endAt'])
			->whereCustomer($eCustomer)
			->sort(['endAt' => SORT_DESC])
			->get();

		return [$eCustomer, $eMembership];

	}

	/** La demande telle que l'onglet des acceptées la reçoit de sa page. */
	private function accepted(\structure\Structure $eStructureAmap, MembershipRequest $eMembershipRequest): MembershipRequest {

		return $this->viewData('ferme/'.$eStructureAmap['id'].'/demandes', ['tab' => MembershipRequest::ACCEPTED])->cMembershipRequest->find(fn(MembershipRequest $e) => $e->is($eMembershipRequest))->first();

	}

	private function waitingByEmail(\structure\Structure $eStructureAmap): MembershipRequest {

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
