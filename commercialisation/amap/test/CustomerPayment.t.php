<?php
namespace amap;

/**
 * Le règlement de la cotisation dans la liste « Dans l'AMAP » (`MembershipLib::fillPaymentForCustomers()`),
 * ses gestes de masse (`customer:doPayMembershipCollection`, `customer:doUpdateMembershipMethodCollection`)
 * et le chiffre du tableau de bord qui l'annonce.
 *
 * Ce qui s'y prouve :
 *
 * 1. chaque adhérent porte l'état de son adhésion retenue : à régler, réglée, sans cotisation, ou rien
 *    pour une adhésion échue ou un adhérent qui n'a jamais adhéré, et ce qui reste dû sur toutes ses
 *    cotisations dues, renouvellement compris : un renouvellement dû fait lire « à régler » à l'adhérent
 *    dont l'adhésion en cours est réglée ;
 * 2. un geste de masse qui porte un adhérent d'une autre AMAP, un adhérent sans cotisation due, ou un
 *    moyen désactivé ou d'une autre AMAP, est refusé en entier, sans rien écrire, et un second envoi lu
 *    avant que le premier écrive, « Marquer réglées » ou « Changer le moyen », ne touche pas la
 *    cotisation réglée entre-temps ;
 * 3. le tableau de bord, le jeton « Cotisation à régler » et la liste qu'il ouvre comptent les mêmes
 *    adhérents, et le total de tête la somme de leurs restes dus.
 *
 * Décor : `MembershipDueFixtureTest`, et une seconde AMAP (`seedAmapBlank()`).
 *
 * Lancement : dev/test package=amap file=CustomerPayment
 */
class CustomerPaymentTest extends MembershipDueFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testEachCustomerCarriesTheStateOfHisMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0, 'Libre' => 0.0], [\payment\MethodLib::CASH, \payment\MethodLib::CHECK]);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$today = \Clock::date();
		$endAt = $this->shift('+ 1 year - 1 day');

		$eMembershipDue = $this->adhere($eStructure, 'Anouk', 'Plein', $today, $endAt, $eMethodCheck);
		$eMembershipPartial = $this->adhere($eStructure, 'Basile', 'Plein', $today, $endAt, $eMethodCash);
		$eMembershipFree = $this->adhere($eStructure, 'Chloé', 'Libre', $today, $endAt);
		$eMembershipRenewed = $this->adhere($eStructure, 'Denis', 'Plein', $today, $endAt);
		$eMembershipNext = $this->adhereAgain($eStructure, $eMembershipRenewed, 'Plein', $this->shift('+ 1 year'), $this->shift('+ 2 years - 1 day'));
		$eMembershipPaid = $this->adhere($eStructure, 'Fanny', 'Plein', $today, $endAt, $eMethodCash);
		$eMembershipNextOnly = $this->adhere($eStructure, 'Gaspard', 'Plein', $today, $endAt, $eMethodCash);
		$eCustomerNever = $this->createCustomer($eStructure, 'Hugo', '');

		$this->payPartly($eMembershipPartial, $eMethodCash, 10.0);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doPayMembershipCollection', ['ids' => [$eMembershipPaid['customer']['id'], $eMembershipNextOnly['customer']['id']]]), 'témoin : les cotisations de Fanny et Gaspard ne se marquent pas réglées');

		// Gaspard a réglé son adhésion en cours, puis le bureau enregistre son renouvellement, dû.
		$eMembershipNextOnlyNext = $this->adhereAgain($eStructure, $eMembershipNextOnly, 'Plein', $this->shift('+ 1 year'), $this->shift('+ 2 years - 1 day'));

		$cCustomer = $this->listData($eStructure)->cCustomer;

		$describe = function(Membership $eMembership) use($cCustomer): ?array {

			$eCustomer = $this->findCustomer($cCustomer, $eMembership);

			if($eCustomer->empty()) {
				return NULL;
			}

			return [
				'payment' => $eCustomer['membershipPayment'],
				'remaining' => $eCustomer['membershipRemaining'],
				'due' => $eCustomer['cMembershipDue']->getIds(),
				'method' => $eCustomer['membershipMethod']->empty() ? NULL : $eCustomer['membershipMethod']['id'],
				'next' => $eCustomer['eMembershipNext']->empty() ? NULL : $eCustomer['eMembershipNext']['id']
			];

		};

		$this->assertEquals(
			['payment' => Membership::PAYMENT_DUE, 'remaining' => 25.0, 'due' => [$eMembershipDue['id']], 'method' => $eMethodCheck['id'], 'next' => NULL],
			$describe($eMembershipDue),
			'une cotisation due ne se lit pas à régler, sous le moyen annoncé'
		);

		$this->assertEquals(
			['payment' => Membership::PAYMENT_DUE, 'remaining' => 15.0, 'due' => [$eMembershipPartial['id']], 'method' => $eMethodCash['id'], 'next' => NULL],
			$describe($eMembershipPartial),
			'une cotisation réglée en partie ne doit pas son reste'
		);

		$this->assertEquals(
			['payment' => Membership::PAYMENT_NONE, 'remaining' => 0.0, 'due' => [], 'method' => NULL, 'next' => NULL],
			$describe($eMembershipFree),
			'une adhésion gratuite a une cotisation'
		);

		$this->assertEquals(
			['payment' => Membership::PAYMENT_DUE, 'remaining' => 50.0, 'due' => [$eMembershipRenewed['id'], $eMembershipNext['id']], 'method' => NULL, 'next' => $eMembershipNext['id']],
			$describe($eMembershipRenewed),
			'l\'adhésion en cours et son renouvellement ne se doivent pas ensemble'
		);

		$this->assertEquals(
			['payment' => Membership::PAYMENT_PAID, 'remaining' => 0.0, 'due' => [], 'method' => $eMethodCash['id'], 'next' => NULL],
			$describe($eMembershipPaid),
			'une cotisation marquée réglée ne se lit pas réglée, sous son moyen'
		);

		$this->assertEquals(
			['payment' => Membership::PAYMENT_DUE, 'remaining' => 25.0, 'due' => [$eMembershipNextOnlyNext['id']], 'method' => NULL, 'next' => $eMembershipNextOnlyNext['id']],
			$describe($eMembershipNextOnly),
			'un renouvellement dû ne se lit pas à régler, sous son propre moyen, derrière l\'adhésion en cours réglée'
		);

		$eCustomer = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer->is($eCustomerNever))->first() ?? new \selling\Customer();

		if($this->assertDecorPresent($eCustomer->notEmpty(), 'Hugo, sans adhésion, dans la liste') === FALSE) {
			return;
		}

		$this->assertEquals(
			[TRUE, NULL, 0.0, [], TRUE],
			[$eCustomer['eMembership']->empty(), $eCustomer['membershipPayment'], $eCustomer['membershipRemaining'], $eCustomer['cMembershipDue']->getIds(), $eCustomer['membershipMethod']->empty()],
			'un adhérent qui n\'a jamais adhéré porte une adhésion, un état de règlement, un reste dû ou un moyen'
		);

	}

	public function testAnEndedMembershipHasNoPaymentState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$eMembership = $this->adhere($eStructure, 'Émile', 'Plein', $this->shift('- 1 year'), $this->shift('- 1 day'));

		$eCustomer = $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership);

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['eMembership']->is($eMembership), 'l\'adhésion échue d\'Émile retenue par la liste') === FALSE) {
			return;
		}

		$this->assertEquals(
			[NULL, 0.0, []],
			[$eCustomer['membershipPayment'], $eCustomer['membershipRemaining'], $eCustomer['cMembershipDue']->getIds()],
			'une adhésion échue garde un état de règlement ou un reste dû'
		);

	}

	public function testAMassGestureRefusesAForeignOrSettledCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0, 'Libre' => 0.0], [\payment\MethodLib::CASH, \payment\MethodLib::CHECK]);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));
		$eMembershipFree = $this->adhere($eStructure, 'Chloé', 'Libre', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$eCustomerForeign = $this->createCustomer($this->getStructure($this->amapBlank), 'Ailleurs', '');

		$ids = [$eMembership['customer']['id'], $eCustomerForeign['id']];

		foreach([
			'amap/customer:doPayMembershipCollection' => ['ids' => $ids],
			'amap/customer:doUpdateMembershipMethodCollection' => ['ids' => $ids, 'method' => $eMethodCheck['id']]
		] as $path => $input) {
			$this->assertTrue($this->executePage($path, $input)[0] !== \ReloadAction::class, $path.' accepte un adhérent d\'une autre AMAP');
		}

		$this->assertEquals(
			[\FailAction::class, 'amap\\Membership::payCollection'],
			$this->executePage('amap/customer:doPayMembershipCollection', ['ids' => [$eMembership['customer']['id'], $eMembershipFree['customer']['id']]]),
			'« Marquer réglées » accepte un adhérent sans cotisation due'
		);

		$this->assertEquals(
			[\FailAction::class, 'amap\\Membership::updateMethodCollection'],
			$this->executePage('amap/customer:doUpdateMembershipMethodCollection', ['ids' => [$eMembership['customer']['id'], $eMembershipFree['customer']['id']], 'method' => $eMethodCheck['id']]),
			'« Changer le moyen de règlement » accepte un adhérent sans cotisation due'
		);

		$this->assertEquals(
			[Membership::PAYMENT_DUE, 25.0],
			array_map(fn(string $property) => $this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership)[$property] ?? NULL, ['membershipPayment', 'membershipRemaining']),
			'un lot refusé a écrit sur la cotisation d\'Anouk'
		);

	}

	public function testAMassGestureRefusesAForeignOrInactiveMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH, \payment\MethodLib::CHECK]);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'), $eMethodCash);

		$eMethodInactive = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodInactive['status'] = \payment\Method::INACTIVE;
		\payment\MethodLib::update($eMethodInactive, ['status']);

		$eMethodForeign = \payment\MethodLib::getByFqn($this->getStructure($this->amapBlank), \payment\MethodLib::CHECK);

		foreach([
			'un moyen désactivé' => $eMethodInactive,
			'un moyen d\'une autre AMAP' => $eMethodForeign
		] as $case => $eMethod) {

			[$class, $reason] = $this->executePage('amap/customer:doUpdateMembershipMethodCollection', ['ids' => [$eMembership['customer']['id']], 'method' => $eMethod['id']]);

			$this->assertTrue(
				$class === \FailAction::class and str_contains((string)$reason, 'Membership::method.accepted'),
				'« Changer le moyen de règlement » accepte '.$case.', obtenu '.$class.' ('.var_export($reason, TRUE).')'
			);

		}

		$this->assertEquals(
			$eMethodCash['id'],
			$this->findCustomer($this->listData($eStructure)->cCustomer, $eMembership)['membershipMethod']['id'] ?? NULL,
			'un moyen refusé a remplacé le moyen de la cotisation d\'Anouk'
		);

	}

	/**
	 * Deux envois du même « Marquer réglées » qui ont passé ensemble la garde de la page : le second
	 * se joue sur des cotisations lues avant que le premier écrive, comme deux requêtes simultanées.
	 */
	public function testASecondPayFindsNothingDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'), $eMethodCash);
		$cCustomer = new \Collection([$eMembership['customer']['id'] => $eMembership['customer']]);

		$read = function() use($eStructure, $cCustomer): \Collection {

			$cMembership = MembershipLib::getDueByCustomers($eStructure, $cCustomer);
			MembershipLib::fillCollection($cMembership);
			MembershipLib::validatePay($cMembership);

			return $cMembership;

		};

		$cMembershipFirst = $read();
		$cMembershipSecond = $read();

		MembershipLib::payCollection($cMembershipFirst);

		$refused = FALSE;

		try {
			MembershipLib::payCollection($cMembershipSecond);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le second envoi ne trouve pas la cotisation réglée par le premier');

		$this->assertEquals(
			[\FailAction::class, 'amap\\Membership::payCollection'],
			$this->executePage('amap/customer:doPayMembershipCollection', ['ids' => [$eMembership['customer']['id']]]),
			'un envoi de la page, après les deux premiers, trouve encore une cotisation due'
		);

		$cPayment = \payment\Payment::model()
			->select(['status', 'amountIncludingVat'])
			->whereSale($eMembership['sale'])
			->getCollection();

		$this->assertEquals(
			[[\payment\Payment::PAID, 25.0]],
			$cPayment->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], round($ePayment['amountIncludingVat'], 2)]),
			'la vente de la cotisation porte un autre règlement que celui du premier envoi'
		);

	}

	/**
	 * « Changer le moyen de règlement » envoyé pendant que « Marquer réglées » s'écrit : les deux gestes
	 * ont passé la garde de la page sur la même cotisation, et le changement de moyen se joue sur une
	 * lecture faite avant le règlement.
	 */
	public function testAMethodChangeAfterThePayFindsNothingDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH, \payment\MethodLib::CHECK]);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'), $eMethodCash);
		$cCustomer = new \Collection([$eMembership['customer']['id'] => $eMembership['customer']]);

		$cMembershipPay = MembershipLib::getDueByCustomers($eStructure, $cCustomer);
		MembershipLib::fillCollection($cMembershipPay);
		MembershipLib::validatePay($cMembershipPay);

		$cMembershipMethod = MembershipLib::getDueByCustomers($eStructure, $cCustomer);
		MembershipLib::fillCollection($cMembershipMethod);
		$cMembershipMethod->validate('acceptUpdateMethod', onFail: fn() => throw new \FailAction('amap\Membership::updateMethodCollection'));

		$fw = new \FailWatch();
		MembershipLib::buildMethodCollection($cMembershipMethod, ['method' => $eMethodCheck['id']]);
		$this->assertTrue($fw->ok(), 'le chèque, moyen actif de l\'AMAP, est refusé');

		MembershipLib::payCollection($cMembershipPay);

		$refused = FALSE;

		try {
			MembershipLib::updateMethodCollection($cMembershipMethod);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le changement de moyen ne trouve pas la cotisation réglée entre-temps');

		$cPayment = \payment\Payment::model()
			->select(['status', 'method', 'amountIncludingVat'])
			->whereSale($eMembership['sale'])
			->getCollection();

		$this->assertEquals(
			[[\payment\Payment::PAID, $eMethodCash['id'], 25.0]],
			$cPayment->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], $ePayment['method']['id'], round($ePayment['amountIncludingVat'], 2)]),
			'la vente de la cotisation réglée porte un autre règlement que celui en espèces'
		);

		$this->assertEquals(
			$eMethodCash['id'],
			Membership::model()->select('method')->whereId($eMembership['id'])->get()['method']['id'] ?? NULL,
			'le changement de moyen a remplacé le moyen annoncé de la cotisation réglée'
		);

	}

	public function testTheDashboardCountsTheCustomersOfTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$before = MembershipLib::countDueByAmap($eStructure);
		$amountBefore = MembershipLib::getDueAmountByAmap($eStructure);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));
		$this->adhereAgain($eStructure, $eMembership, 'Plein', $this->shift('+ 1 year'), $this->shift('+ 2 years - 1 day'));
		$this->adhere($eStructure, 'Basile', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$count = MembershipLib::countDueByAmap($eStructure);

		$this->assertEquals(2, $count - $before, 'le tableau de bord compte les cotisations, et non les adhérents qui les doivent');

		$data = $this->listData($eStructure, ['membershipDue' => 1]);

		$this->assertEquals(
			[$count, $count],
			[$data->cCustomer->getFound(), CustomerLib::countWithout($eStructure)['membershipDue']],
			'la liste ouverte par le tableau de bord et son jeton ne comptent pas les mêmes adhérents que lui'
		);

		$this->assertEquals(75.0, round(MembershipLib::getDueAmountByAmap($eStructure) - $amountBefore, 2), 'le total à encaisser n\'est pas la somme des restes dus');

	}

}
?>
