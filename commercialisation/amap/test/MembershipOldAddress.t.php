<?php
namespace amap;

/**
 * Ce qui menait à l'ancienne page Cotisations du bureau mène à la liste des adhérents : l'adresse
 * `/ferme/{id}/cotisations`, gardée en redirection pour les favoris, et le lien du bloc Cotisations
 * du tableau de bord.
 *
 * Ce qui s'y prouve :
 *
 * 1. sans argument, l'adresse ouvre la liste sous le jeton « Cotisation à régler » ; `all` ouvre la
 *    liste entière ; `missing` ouvre le jeton « Sans adhésion », avec le nom cherché et le filtre des
 *    comptes de l'ancienne vue ;
 * 2. sans la fonctionnalité des adhésions, l'adresse redirige de même, et la liste ignore le jeton ;
 * 3. un membre qui n'est pas du bureau reçoit le refus de la liste des adhérents, et ne lit rien ; sur
 *    une structure productrice, son propre gérant est refusé (`isAmap`) ;
 * 4. le bloc du tableau de bord mène au jeton quand des cotisations sont dues, à la liste entière
 *    sinon, et la liste qu'il ouvre garde l'adhérent qui doit la sienne.
 *
 * Décor : `MembershipDueFixtureTest`.
 *
 * Lancement : dev/test package=amap file=MembershipOldAddress
 */
class MembershipOldAddressTest extends MembershipDueFixtureTest {

	public function testTheAddressLeadsToTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$path = 'ferme/'.$eStructure['id'].'/cotisations';
		$list = \structure\StructureUi::urlAmapCustomers($eStructure);

		$this->assertEquals(
			[
				$list.'?membershipDue=1',
				$list,
				$list.'?withoutMembership=1',
				$list.'?withoutMembership=1&withoutAccount=1&name=Agathe'
			],
			[
				$this->redirection($path, [], 'GET'),
				$this->redirection($path, ['all' => '1'], 'GET'),
				$this->redirection($path, ['missing' => '1'], 'GET'),
				$this->redirection($path, ['missing' => '1', 'withoutAccount' => '1', 'name' => 'Agathe'], 'GET')
			],
			'l\'ancienne adresse ne mène pas au jeton de chacune de ses vues'
		);

	}

	public function testWithoutTheFeatureTheListIgnoresTheChip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = [];
		ConfigurationLib::update($eConfiguration, ['features']);

		$this->assertEquals(\structure\StructureUi::urlAmapCustomers($eStructure).'?membershipDue=1', $this->redirection('ferme/'.$eStructure['id'].'/cotisations', [], 'GET'), 'sans la fonctionnalité, l\'adresse ne redirige plus');

		$this->assertEquals(
			$this->listData($eStructure)->cCustomer->getFound(),
			$this->listData($eStructure, ['membershipDue' => '1'])->cCustomer->getFound(),
			'sans la fonctionnalité, la liste filtre sur les cotisations dues'
		);

	}

	public function testAMemberOutsideTheBureauIsRefusedAsOnTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$refusal = $this->executePage('ferme/'.$eStructure['id'].'/adherents', [], 'GET');

		$this->assertEquals(\NotAllowedAction::class, $refusal[0], 'témoin : le producteur hors du bureau ouvre la liste des adhérents');
		$this->assertEquals($refusal, $this->executePage('ferme/'.$eStructure['id'].'/cotisations', [], 'GET'), 'l\'ancienne adresse ne refuse pas comme la liste');

	}

	public function testAProducerStructureIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureProducer = $this->getStructure($this->producer);

		$this->assertTrue($eStructureProducer->canManage(), 'témoin : l\'utilisateur du décor ne gère pas la structure productrice');
		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage('ferme/'.$eStructureProducer['id'].'/cotisations', [], 'GET'), 'l\'ancienne adresse redirige sur une structure productrice');

	}

	public function testTheDashboardLeadsToTheDueChip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);
		$list = \structure\StructureUi::urlAmapCustomers($eStructure);

		$this->assertEquals(
			[$list.'?membershipDue=1', $list, $list],
			[
				DashboardLib::getUrl('amap-memberships', $eStructure, ['due' => 1, 'remindable' => 0]),
				DashboardLib::getUrl('amap-memberships', $eStructure, ['due' => 0, 'remindable' => 2]),
				DashboardLib::getUrl('amap-memberships', $eStructure, NULL)
			],
			'le bloc ne mène pas au jeton selon les cotisations dues'
		);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$url = DashboardLib::getUrl('amap-memberships', $eStructure, DashboardLib::load('amap-memberships', $eStructure));

		$this->assertEquals($list.'?membershipDue=1', $url, 'le bloc d\'une AMAP où une cotisation est due ne mène pas au jeton');

		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$this->assertTrue($this->findCustomer($this->listData($eStructure, $get + ['name' => 'Anouk'])->cCustomer, $eMembership)->notEmpty(), 'la liste ouverte par le bloc ne garde pas Anouk, qui doit sa cotisation');

	}

}
?>
