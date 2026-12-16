<?php
namespace amap;

/**
 * Où mène la modification d'une adhésion quand l'adresse qui l'a ouverte se ferme : la page entière
 * et l'adhésion que la nouvelle fin a fait expirer.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de la liste des adhérents, et `doUpdate` y mène avec le succès,
 *    en 302, que l'adhésion expire ou non ; une origine inconnue mène à la même liste ; le panneau se
 *    recharge comme avant ;
 * 2. la lecture `update` d'une adhésion expirée mène à la liste, sans message, et ne pose l'origine
 *    qu'en page entière ;
 * 3. une adhésion annulée garde son refus, la modification n'écrivant que des fins.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `MembershipRequestFixtureTest`, le formulaire et la cotisation allumés, sans montant, et des
 * adhésions nées de demandes que le bureau accepte.
 *
 * Lancement : dev/test package=amap file=MembershipUpdateClosed
 */
class MembershipUpdateClosedTest extends MembershipRequestFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	public function testTheUpdateLandsOnTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->membershipScene();

		$list = '/ferme/'.$this->amap.'/adherents';
		$success = '?success='.urlencode('amap\Membership::updated');

		$eMembership = $this->membership($eStructure, 'Pia');

		$this->assertEquals(
			[\RedirectAction::class, $list.$success, self::FOUND],
			$this->actionOutcome('amap/membership:doUpdate', $this->expired($eMembership) + ['origin' => 'list']),
			'la modification en page entière qui fait expirer l\'adhésion ne mène pas à la liste avec le succès'
		);

		$this->assertEquals(Membership::EXPIRED, $this->status($eMembership), 'la modification en page entière n\'est pas écrite');

		$eMembership = $this->membership($eStructure, 'Quitterie');

		$this->assertEquals(
			[\RedirectAction::class, $list.$success, self::FOUND],
			$this->actionOutcome('amap/membership:doUpdate', $this->kept($eMembership) + ['origin' => 'zz']),
			'une origine inconnue ne mène pas à la liste'
		);

		$this->assertEquals(Membership::VALID, $this->status($eMembership), 'la modification qui garde la fin devant expire l\'adhésion');

		$this->assertEquals(
			[\ReloadAction::class, 'Membership::updated', NULL],
			$this->actionOutcome('amap/membership:doUpdate', $this->kept($eMembership)),
			'la modification en panneau ne se recharge plus avec son succès'
		);

	}

	public function testTheReopenedUpdateLandsOnTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->membershipScene();

		$eMembership = $this->membership($eStructure, 'Romy');

		$this->assertEquals('list', $this->origin($eMembership, [], 'http'), 'la page entière ne nomme pas la liste');
		$this->assertEquals('list', $this->origin($eMembership, ['origin' => 'zz'], 'http'), 'la page entière garde une origine inconnue');
		$this->assertEquals(NULL, $this->origin($eMembership, [], 'ajax'), 'le panneau poste une origine');

		$this->executePage('amap/membership:doUpdate', $this->expired($eMembership));

		$this->assertEquals(
			[\RedirectAction::class, '/ferme/'.$this->amap.'/adherents', self::FOUND],
			$this->actionOutcome('amap/membership:update', ['id' => $eMembership['id']], 'GET'),
			'la lecture d\'une adhésion expirée ne mène pas à la liste'
		);

	}

	public function testACanceledMembershipKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->membershipScene();

		$eMembership = $this->membership($eStructure, 'Sacha');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doDelete', ['id' => $eMembership['id']]), 'témoin : l\'adhésion ne s\'annule pas');

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdate', NULL],
			$this->actionOutcome('amap/membership:update', ['id' => $eMembership['id']], 'GET'),
			'la lecture d\'une adhésion annulée ne refuse plus la modification'
		);

	}

	/** Le formulaire et la cotisation allumés, sans montant ni champ facultatif. */
	private function membershipScene(): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, features: ['form', 'membership'], fields: []);

		return $this->getStructure($this->amap);

	}

	/** L'adhésion née de la demande d'un foyer, que le bureau accepte. */
	private function membership(\structure\Structure $eStructure, string $firstName): Membership {

		$eMembershipRequest = $this->receive($eStructure, ['firstName' => $firstName, 'email' => 'zztest.'.strtolower($firstName).'@example.org']);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'témoin : la demande ne s\'accepte pas');

		return Membership::model()
			->select(Membership::getSelection())
			->whereId(MembershipRequestLib::getById($eMembershipRequest['id'])['membership']['id'])
			->get();

	}

	/** Une période dont la fin est passée, ce qui fait expirer l'adhésion (`MembershipLib::update()`). */
	private function expired(Membership $eMembership): array {

		return [
			'id' => $eMembership['id'],
			'startAt' => date('Y-m-d', strtotime(\Clock::date().' - 2 years')),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' - 1 day'))
		];

	}

	/** Une période dont la fin reste devant. */
	private function kept(Membership $eMembership): array {

		return [
			'id' => $eMembership['id'],
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 year'))
		];

	}

	private function origin(Membership $eMembership, array $get, string $requestedWith): ?string {
		return $this->readOrigin('amap/membership:update', ['id' => $eMembership['id']] + $get, $requestedWith, fn(\stdClass $data) => $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété');
	}

	private function status(Membership $eMembership): string {
		return Membership::model()->whereId($eMembership['id'])->getValue('status');
	}

}
?>
