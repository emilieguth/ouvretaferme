<?php
namespace amap;

/**
 * L'onglet Contrats de Mon espace (lot espace-adherent, décisions du 18/10, puis
 * mon-espace-onglets L2) : le rythme qui résume les dates d'un contrat à rejoindre, l'ancienne adresse
 * et les onglets.
 *
 * Ce qui s'y prouve :
 * 1. le rythme se lit sur les écarts entre deux dates voisines : chaque semaine, une semaine sur deux,
 *    une fois par mois, aucun quand les écarts ne s'accordent pas, ni sous deux dates ;
 * 2. un contrat à rejoindre porte ses dates à venir, la première, la dernière et leur rythme ;
 * 3. l'adresse `/amap/{id}/contrats`, que des e-mails portent encore, ouvre l'onglet Contrats ;
 * 4. un espace d'une seule page se titre « Mon espace » sans onglets, un espace de deux pages a ses
 *    onglets sans titre.
 * 5. le tableau de bord prépare ses tuiles : les contrats à rejoindre en tête pour qui ne tient rien,
 *    les contrats tenus pour qui tient un contrat ;
 * 6. la tuile Règlements dit le retard d'abord, sinon la prochaine échéance, et les deux qui suivent.
 * 7. la tuile Permanences ne dit jamais un compte supérieur à son total.
 * 8. la tuile Adhésion n'attend un geste que d'une AMAP qui demande une cotisation : le reste à régler, orangé, une
 *    adhésion expirée, aucune adhésion.
 *
 * Le sachet de chaque contrat ouvert, qui mène au formulaire de son seul contrat, se prouve avec le
 * décor de deux contrats de `SubscriptionSelectionTest`.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit distributions hebdomadaires, et Lison,
 * adhérente qui a son compte.
 *
 * Lancement : dev/test package=amap file=HomeContracts
 */
class HomeContractsTest extends SubscriptionFixtureTest {

	public function testTheRhythmIsReadOnTheGapsBetweenDates(): void {

		$this->assertEquals(Producer::W1, ContractLib::getFrequency(['2026-11-03', '2026-11-10', '2026-11-17', '2026-11-24']), 'quatre mardis de suite ne font pas « chaque semaine »');
		$this->assertEquals(Producer::W2, ContractLib::getFrequency(['2026-11-03', '2026-11-17', '2026-12-01']), 'un mardi sur deux ne fait pas « une semaine sur deux »');
		$this->assertEquals(Producer::M1, ContractLib::getFrequency(['2026-11-03', '2026-12-01', '2027-01-05']), 'un mardi par mois ne fait pas « une fois par mois »');

		// Une semaine sautée, pour les fêtes, laisse le rythme à la semaine : trois écarts sur quatre
		// le disent encore.
		$this->assertEquals(Producer::W1, ContractLib::getFrequency(['2026-12-08', '2026-12-15', '2026-12-22', '2027-01-05', '2027-01-12']), 'une semaine sautée fait perdre le rythme hebdomadaire');

		$this->assertEquals(NULL, ContractLib::getFrequency(['2026-11-03', '2026-11-10', '2026-12-01', '2026-12-15']), 'trois écarts qui ne s\'accordent pas donnent un rythme');
		$this->assertEquals(NULL, ContractLib::getFrequency(['2026-11-03']), 'une date seule donne un rythme');
		$this->assertEquals(NULL, ContractLib::getFrequency([]), 'aucune date donne un rythme');

	}

	public function testAnOpenContractCarriesItsDatesAndRhythm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->contractsScene();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'témoin : le contrat du décor n\'est pas à rejoindre');

		$eContractOpen = $data->cContractOpen[$eContract['id']];

		$this->assertEquals($cDistribution->count(), $eContractOpen['distributionsUpcoming'], 'le contrat ne compte pas ses distributions à venir');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), $eContractOpen['distributionsFirst'], 'la première distribution n\'est pas la première de la saison');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)), $eContractOpen['distributionsLast'], 'la dernière distribution n\'est pas la dernière de la saison');
		$this->assertEquals(Producer::W1, $eContractOpen['distributionsFrequency'], 'une saison hebdomadaire ne se lit pas « chaque semaine »');

	}

	public function testTheFormerAddressOpensTheContractsTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->contractsScene();

		$this->assertEquals('/amap/'.$eStructureAmap['id'].'/contrats', SubscriptionUi::urlContracts($eStructureAmap), 'l\'onglet Contrats n\'a pas l\'adresse que des e-mails ont déjà portée');

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/contrats', [], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'l\'ancienne adresse de « Mes contrats » n\'ouvre pas l\'onglet Contrats');

	}

	/**
	 * Point 5. Le tableau de bord prépare la donnée de ses tuiles : un adhérent qui ne tient ni n'attend
	 * aucun contrat voit les contrats à rejoindre et rien à régler ; dès qu'il en tient un, les contrats
	 * à rejoindre quittent la tête et la tuile Contrats le nomme.
	 */
	public function testTheDashboardPreparesItsTiles(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->contractsScene();

		$data = $this->viewData('amap/'.$eStructureAmap['id']);

		$this->assertTrue($data->seeds, 'un adhérent sans contrat ne voit pas les contrats à rejoindre');
		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'le contrat du décor n\'est pas à rejoindre');
		$this->assertTrue($data->cSubscriptionNamed->empty(), 'la tuile Contrats nomme un contrat que l\'adhérent ne tient pas');
		$this->assertEquals('none', $data->payments['state'], 'un adhérent sans contrat a quelque chose à régler');
		$this->assertEquals(0, $data->contractsContinuedReady, 'un contrat repart sans souscription');

		$this->connect(self::USER);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $data->eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id']);

		$this->assertFalse($data->seeds, 'les contrats à rejoindre restent en tête quand l\'adhérent tient un contrat');
		$this->assertTrue($data->cSubscriptionNamed->offsetExists($eSubscription['id']), 'la tuile Contrats ne nomme pas le contrat tenu');

	}

	/**
	 * Point 6. La tuile Règlements lit l'échéancier : le retard d'abord, somme des échéances passées et date de la
	 * plus ancienne, sinon la prochaine date et sa somme, puis les deux qui suivent ; une échéance réglée ne compte
	 * pas.
	 */
	public function testThePaymentsTileReadsLateThenNext(): void {

		$this->setClock('2026-12-10 09:00:00');

		$payment = fn(int $id, string $dueAt, float $amount, ?string $paidAt = NULL) => new SubscriptionPayment(['id' => $id, 'dueAt' => $dueAt, 'amount' => $amount, 'paidAt' => $paidAt]);

		$cSubscriptionPayment = new \Collection([
			1 => $payment(1, '2026-11-15', 30.0, '2026-11-15'),
			2 => $payment(2, '2026-11-20', 40.0),
			3 => $payment(3, '2026-12-01', 20.0),
			4 => $payment(4, '2026-12-15', 60.0),
			5 => $payment(5, '2026-12-15', 10.0),
			6 => $payment(6, '2027-01-15', 60.0),
			7 => $payment(7, '2027-02-15', 60.0),
			8 => $payment(8, '2027-03-15', 60.0)
		]);

		$payments = SubscriptionPaymentLib::getHome($cSubscriptionPayment);

		$this->assertEquals('late', $payments['state'], 'deux échéances passées ne font pas un retard');
		$this->assertEquals(60.0, $payments['amount'], 'le retard ne somme pas les seules échéances passées et non réglées');
		$this->assertEquals('2026-11-20', $payments['date'], 'le retard ne part pas de l\'échéance la plus ancienne non réglée');
		$this->assertEquals([4, 5], $payments['cSubscriptionPaymentAfter']->getIds(), 'le retard ne montre pas les deux échéances qui viennent');

		$payments = SubscriptionPaymentLib::getHome($cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] >= '2026-12-10'));

		$this->assertEquals('next', $payments['state'], 'des échéances à venir ne font pas une prochaine échéance');
		$this->assertEquals(70.0, $payments['amount'], 'la prochaine échéance ne somme pas les deux échéances du même jour');
		$this->assertEquals('2026-12-15', $payments['date'], 'la prochaine échéance n\'est pas la plus proche');
		$this->assertEquals([6, 7], $payments['cSubscriptionPaymentAfter']->getIds(), 'la prochaine échéance ne montre pas les deux dates suivantes');

		$this->assertEquals('none', SubscriptionPaymentLib::getHome(new \Collection([1 => $payment(1, '2026-11-15', 30.0, '2026-11-15')]))['state'], 'une échéance réglée reste à régler');

	}

	/**
	 * Point 7. La tuile Permanences compte les postes pris sur le total demandé, en prune tant qu'il en manque, en
	 * vert une fois atteint ; au-delà, elle dit le nombre de postes pris seul, jamais un compte supérieur à son total.
	 */
	public function testTheDutiesTileNeverCountsBeyondItsTotal(): void {

		[$value, , $tone] = HomeUi::getTileDutiesFigure(\amap\VolunteerLib::countPeriod($this->volunteers(1), 2), 2);
		$this->assertEquals(['1 sur 2', 'todo'], [$value, $tone], 'un poste sur deux ne se dit pas en attente');

		[$value, , $tone] = HomeUi::getTileDutiesFigure(\amap\VolunteerLib::countPeriod($this->volunteers(2), 2), 2);
		$this->assertEquals(['2 sur 2', 'success'], [$value, $tone], 'le total atteint ne se dit pas atteint');

		[$value, $label, $tone] = HomeUi::getTileDutiesFigure(\amap\VolunteerLib::countPeriod($this->volunteers(3), 2), 2);
		$this->assertEquals(['3', 'success'], [$value, $tone], 'trois postes pour deux demandés se comptent sur le total');
		$this->assertTrue($label !== '', 'le nombre de postes pris n\'a pas de libellé');

	}

	/**
	 * Point 8. Quand l'AMAP demande une cotisation, la tuile Adhésion dit le reste à régler en orangé, une adhésion
	 * expirée et l'absence d'adhésion à traiter, une adhésion valide ou à venir sans rien à faire. Sans cotisation,
	 * elle ne dit rien d'une adhésion.
	 */
	public function testTheMembershipTileAsksForTheGestureOnlyWithAFee(): void {

		$this->setClock('2026-12-10 09:00:00');

		$membership = fn(string $status, string $startAt, string $endAt) => new Membership(['id' => 1, 'status' => $status, 'startAt' => $startAt, 'endAt' => $endAt, 'due' => FALSE]);

		$tone = fn(Membership $eMembershipDue, Membership $eMembershipRetained) => HomeUi::getTileMembershipFigure($eMembershipDue, $eMembershipRetained)[2];

		$this->assertEquals('warning', $tone(new Membership(['id' => 2, 'remaining' => 15.0]), new Membership()), 'une cotisation à régler n\'est pas orangée');
		$this->assertEquals('todo', $tone(new Membership(), new Membership()), 'un adhérent sans adhésion n\'a rien à faire');
		$this->assertEquals('todo', $tone(new Membership(), $membership(Membership::EXPIRED, '2025-11-01', '2026-10-31')), 'une adhésion expirée n\'attend rien');
		$this->assertEquals('success', $tone(new Membership(), $membership(Membership::VALID, '2026-11-01', '2027-10-31')), 'une adhésion valide attend un geste');
		$this->assertEquals('success', $tone(new Membership(), $membership(Membership::VALID, '2027-01-01', '2027-12-31')), 'une adhésion à venir attend un geste');

		$eConfigurationWithoutFee = new Configuration(['id' => 1, 'features' => []]);

		$this->assertEquals('', new HomeUi()->getTileMembership(new \structure\Structure(['id' => 1]), $eConfigurationWithoutFee, new Membership(), new Membership(), FALSE), 'une AMAP sans cotisation ni charte dit quelque chose d\'une adhésion');

	}

	/** `$number` postes déjà pris, tels que `VolunteerLib::countPeriod()` les compte. */
	private function volunteers(int $number): \Collection {

		$cVolunteer = new \Collection();

		for($id = 1; $id <= $number; $id++) {
			$cVolunteer[$id] = new Volunteer(['id' => $id, 'past' => TRUE]);
		}

		return $cVolunteer;

	}

	/**
	 * La tête dit toujours « Mon espace », qui nomme l'endroit dans la bande ; seule la rangée d'onglets
	 * dépend du nombre de pages, et un espace d'une seule page n'en a pas.
	 */
	public function testASpaceIsAlwaysTitledAndTabbedFromTwoPages(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$this->assertTrue(HomeUi::getTitle() !== '', 'l\'espace n\'a pas de titre');

		$this->assertEquals('', HomeUi::getTabs($eStructure, ['home'], 'home'), 'un espace d\'une seule page a une rangée d\'onglets');
		$this->assertTrue(HomeUi::getTabs($eStructure, ['home', 'duty'], 'home') !== '', 'un espace de deux pages n\'a pas d\'onglets');

	}

	/** La scène de la souscription, et Lison, adhérente qui a son compte, connectée. */
	private function contractsScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution];

	}

}
?>
