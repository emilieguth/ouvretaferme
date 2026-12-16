<?php
namespace amap;

/**
 * Les gestes de règlement de la barre de la liste des adhérents et les moyens qui se posent à la main.
 *
 * Ce qui s'y prouve :
 *
 * 1. sans aucun moyen accepté, la cotisation n'a ni moyen à la main, ni changement de moyen, et
 *    l'adhérent ne se coche pour aucun geste de règlement : « Changer le moyen de règlement » refuse
 *    le lot ;
 * 2. une liste de moyens qui ne porterait que la carte en ligne n'ouvre pas davantage le changement de
 *    moyen ;
 * 3. avec le chèque, le changement de moyen s'ouvre et l'adhérent se coche, même sans moyen annoncé
 *    à l'adhésion, qui ne se marque alors pas réglée ;
 * 4. un règlement déjà attendu, sous un moyen que la cotisation n'accepte plus, se marque réglé :
 *    l'adhérent se coche pour « Marquer réglées » seulement, et le changement de moyen refuse le lot ;
 * 5. la fiche de l'adhérent lit la même configuration que la liste.
 *
 * Décor : `MembershipDueFixtureTest`.
 *
 * Lancement : dev/test package=amap file=MembershipBatchGesture
 */
class MembershipBatchGestureTest extends MembershipDueFixtureTest {

	public function testWithoutAnyMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], []);
		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['cMembershipDue']->offsetExists($eMembership['id']), 'la cotisation d\'Anouk parmi les dues de la liste') === FALSE) {
			return;
		}

		$eMembershipDue = $eCustomer['cMembershipDue'][$eMembership['id']];

		$this->assertEquals(
			[FALSE, FALSE, FALSE, FALSE, FALSE],
			$this->describe($eCustomer, $eMembershipDue),
			'sans moyen, la cotisation a un moyen à la main, change de moyen, se marque réglée ou l\'adhérent se coche'
		);

		$this->assertEquals(
			[\FailAction::class, 'amap\\Membership::updateMethodCollection'],
			$this->executePage('amap/customer:doUpdateMembershipMethodCollection', ['ids' => [$eCustomer['id']], 'method' => \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH)['id']]),
			'sans moyen, « Changer le moyen de règlement » accepte le lot'
		);

	}

	public function testAnOnlineCardAloneIsNoManualMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], []);
		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['cMembershipDue']->offsetExists($eMembership['id']), 'la cotisation d\'Anouk parmi les dues de la liste') === FALSE) {
			return;
		}

		$eMembershipDue = $eCustomer['cMembershipDue'][$eMembership['id']];

		$eMethodOnline = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::ONLINE_CARD);

		// Un moyen vide passe `acceptManualUpdate()` : sans la carte en ligne, le cas jugerait autre chose.
		if($this->assertDecorPresent($eMethodOnline->notEmpty(), 'la carte en ligne parmi les moyens de l\'AMAP') === FALSE) {
			return;
		}

		// Injectée, et sans décor : la cotisation n'accepte jamais la carte en ligne, que
		// `ConfigurationLib::getMembershipMethodsAvailable()` écarte et que l'étape `available` de
		// `membershipMethods` refuse. Le cas éprouve que `hasMethodManual()` juge chaque moyen par
		// `acceptManualUpdate()`, sans s'en remettre à la liste qu'on lui donne.
		$eMembershipDue['eConfiguration']['cMethodAccepted'] = new \Collection([$eMethodOnline['id'] => $eMethodOnline]);

		$this->assertEquals(
			[FALSE, FALSE, FALSE, FALSE, FALSE],
			$this->describe($eCustomer, $eMembershipDue),
			'la carte en ligne seule passe pour un moyen à la main'
		);

	}

	public function testWithTheCheck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CHECK]);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'), $eMethodCheck);

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['cMembershipDue']->offsetExists($eMembership['id']), 'la cotisation d\'Anouk parmi les dues de la liste') === FALSE) {
			return;
		}

		$eMembershipDue = $eCustomer['cMembershipDue'][$eMembership['id']];

		$this->assertEquals(
			[TRUE, TRUE, TRUE, TRUE, TRUE],
			$this->describe($eCustomer, $eMembershipDue),
			'avec le chèque, la cotisation n\'a pas de moyen à la main, ne change pas de moyen, ne se marque pas réglée ou l\'adhérent ne se coche pas'
		);

		$this->assertTrue($this->sheetData($eMembership['customer'])->cMembership->first()['eConfiguration']->hasMethodManual(), 'la fiche de l\'adhérent ne lit pas le chèque de la cotisation');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/customer:doUpdateMembershipMethodCollection', ['ids' => [$eCustomer['id']], 'method' => $eMethodCheck['id']]),
			'avec le chèque, « Changer le moyen de règlement » refuse le lot'
		);

	}

	public function testWithTheCheckAndNoMethodAnnounced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CHECK]);
		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['cMembershipDue']->offsetExists($eMembership['id']), 'la cotisation d\'Anouk parmi les dues de la liste') === FALSE) {
			return;
		}

		$eMembershipDue = $eCustomer['cMembershipDue'][$eMembership['id']];

		$this->assertEquals(
			[TRUE, TRUE, FALSE, FALSE, TRUE],
			$this->describe($eCustomer, $eMembershipDue),
			'sans moyen annoncé, l\'adhérent d\'une AMAP au chèque ne se coche pas pour « Changer le moyen de règlement » seulement'
		);

	}

	public function testAWaitingPaymentWithoutManualMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CHECK]);
		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'), \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK));

		// Le bureau retire le chèque des moyens de la cotisation : la vente attend toujours le sien.
		$eStructure = $this->settle(['Plein' => 25.0], []);

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['cMembershipDue']->offsetExists($eMembership['id']), 'la cotisation d\'Anouk parmi les dues de la liste') === FALSE) {
			return;
		}

		$eMembershipDue = $eCustomer['cMembershipDue'][$eMembership['id']];

		$this->assertEquals(
			[FALSE, FALSE, TRUE, TRUE, FALSE],
			$this->describe($eCustomer, $eMembershipDue),
			'le chèque attendu sans moyen à la main ne se coche pas pour « Marquer réglées » seulement'
		);

		$this->assertFalse($this->sheetData($eMembership['customer'])->cMembership->first()['eConfiguration']->hasMethodManual(), 'la fiche de l\'adhérent lit encore le chèque retiré');

		$this->assertEquals(
			[\FailAction::class, 'amap\\Membership::updateMethodCollection'],
			$this->executePage('amap/customer:doUpdateMembershipMethodCollection', ['ids' => [$eCustomer['id']], 'method' => \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id']]),
			'sans moyen à la main, « Changer le moyen de règlement » accepte le lot'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doPayMembershipCollection', ['ids' => [$eCustomer['id']]]), 'le chèque attendu ne se marque pas réglé');

		$this->assertEquals(
			\selling\Sale::PAID,
			\selling\SaleLib::getById($eMembership['sale']['id'])['paymentStatus'],
			'la cotisation marquée réglée ne l\'est pas'
		);

	}

	/**
	 * Le moyen à la main, le changement de moyen, « Marquer réglées », puis l'adhérent coché pour
	 * « Marquer réglées » et pour « Changer le moyen de règlement » dans la barre de la liste.
	 */
	private function describe(\selling\Customer $eCustomer, Membership $eMembership): array {

		$batch = CustomerUi::getBatchAccepted($eCustomer, TRUE, TRUE, TRUE);

		return [
			$eMembership['eConfiguration']->hasMethodManual(),
			$eMembership->acceptUpdateMethod(),
			$eMembership->acceptPay(),
			in_array('accept-pay', $batch, TRUE),
			in_array('accept-method', $batch, TRUE)
		];

	}

}
?>
