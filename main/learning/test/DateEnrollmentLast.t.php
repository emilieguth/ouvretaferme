<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les dernières inscriptions d'un réseau (`DateEnrollmentLib::getLastByCommunity()` et
 * `DateEnrollmentLastUi`) : cinq au plus sur le tableau de bord, trente dans l'onglet des formations,
 * la plus récente en tête, sur les seules dates à venir du réseau, sans la liste d'attente, avec les
 * places prises de la date. Les annulations par la personne et par l'équipe y entrent à la place de
 * leur inscription, rangées à leur moment : le réseau ne reçoit plus d'e-mail quand la personne
 * annule, et les lit là.
 *
 * Le réseau du décor peut porter d'autres inscriptions dans une copie de la production : le test
 * pose les siennes à l'heure figée du décor, donc après elles, et juge ses propres lignes.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentLast
 */
class DateEnrollmentLastTest extends LearningDateFixtureTest {

	public function testLastAndOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$ids = [];

		for($person = 0; $person < DateEnrollmentLib::LAST_MAX + 2; $person++) {
			$ids[] = $this->enrollRequested($eDate, $this->createPerson())['id'];
		}

		$cDateEnrollment = DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork);

		$this->assertEquals(
			array_slice(array_reverse($ids), 0, DateEnrollmentLib::LAST_MAX),
			$cDateEnrollment->getIds(),
			'les cinq dernières lignes, la plus récente en tête'
		);

		$this->assertEquals(count($ids), $cDateEnrollment->first()['date']['taken'], 'les places prises de la date comptent toutes ses lignes, pas les cinq montrées');

		$this->assertEquals(
			array_reverse($ids),
			array_slice(DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork, DateEnrollmentLib::LAST_TAB)->getIds(), 0, count($ids)),
			'l\'onglet remonte au-delà des cinq du tableau de bord'
		);

		$this->assertEquals(
			[],
			array_intersect($ids, DateEnrollmentLib::getLastByCommunity($this->eStructureFarm)->getIds()),
			'une structure qui ne porte pas la formation ne lit aucune de ces lignes'
		);

	}

	/**
	 * Ce qui n'entre pas : une ligne en liste d'attente, une date passée et une date annulée, dont les
	 * lignes sont annulées avec elle. Une ligne annulée par la personne, elle, reste. Chaque cas part
	 * d'une ligne que la lecture rend, pour que son absence dise quelque chose.
	 */
	public function testExcluded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$read = fn() => DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork)->getIds();

		$eDate = $this->createDate($eCourse, 5);

		// Posé sans `build()`, qui borne `seats` à un entier d'au moins 1 : la valeur est dans la borne,
		// et le décor veut une date pleine à la première ligne.
		$eDate['seats'] = 1;
		DateLib::update($eDate, ['seats']);

		$eDateEnrollmentKept = $this->enrollConfirmed($eDate, $this->createPerson());

		$eUserWaiting = $this->createPerson();
		$eDateEnrollmentWaiting = DateEnrollmentLib::getCreateElement($eDate, $eUserWaiting);
		$eDateEnrollmentWaiting['structure'] = new \structure\Structure();
		$eDateEnrollmentWaiting['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollmentWaiting['committedAt'] = \Clock::datetime();
		DateEnrollmentLib::create($eDateEnrollmentWaiting);
		$eDateEnrollmentWaiting = DateEnrollmentLib::getByDateAndUser($eDate, $eUserWaiting);

		if($this->assertDecorPresent($eDateEnrollmentWaiting['status'] === DateEnrollment::WAITING, 'une seconde ligne sur une date d\'une place part en liste d\'attente') === FALSE) {
			return;
		}

		$ids = $read();

		$this->assertTrue(in_array($eDateEnrollmentKept['id'], $ids), 'la ligne confirmée est rendue');
		$this->assertFalse(in_array($eDateEnrollmentWaiting['id'], $ids), 'la liste d\'attente ne l\'est pas');

		$eDateOther = $this->createDate($eCourse, 6);
		$eDateEnrollmentCanceled = $this->enrollRequested($eDateOther, $this->createPerson());
		$eDateEnrollmentPast = $this->enrollRequested($eDateOther, $this->createPerson());

		$this->assertTrue(in_array($eDateEnrollmentCanceled['id'], $read()), 'la demande est rendue avant son annulation');

		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::USER);

		$ids = $read();

		$this->assertTrue(in_array($eDateEnrollmentCanceled['id'], $ids), 'une ligne annulée par la personne l\'est encore : le réseau la lit là, sans e-mail');
		$this->assertTrue(in_array($eDateEnrollmentPast['id'], $ids), 'sa voisine de la même date reste');

		$this->moveDate($eDateOther, -1);

		$ids = $read();

		$this->assertFalse(in_array($eDateEnrollmentPast['id'], $ids), 'une date passée sort ses lignes');
		$this->assertFalse(in_array($eDateEnrollmentCanceled['id'], $ids), 'annulées comprises');

		DateLib::cancel(DateLib::getById($eDate['id']));

		$eDateEnrollmentKept = DateEnrollmentLib::getById($eDateEnrollmentKept['id'], DateEnrollment::getSelection());

		$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::DATE], [$eDateEnrollmentKept['status'], $eDateEnrollmentKept['canceledBy']], 'la ligne est annulée avec sa date');
		$this->assertFalse(in_array($eDateEnrollmentKept['id'], $read()), 'une date annulée sort les siennes, annulées avec elle');

	}

	/**
	 * Une ligne par inscription, rangée à son dernier événement : l'annulation remplace la demande à
	 * son moment (`canceledAt`), par la personne comme par l'équipe, et l'id départage un même moment.
	 */
	public function testCanceledOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$read = function() use($eDate): array {
			$cDateEnrollment = DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork, DateEnrollmentLib::LAST_TAB)->find(fn(DateEnrollment $e) => $e['date']->is($eDate));
			return $cDateEnrollment->getIds();
		};

		$eDateEnrollmentA = $this->enrollRequested($eDate, $this->createPerson());
		$idA = $eDateEnrollmentA['id'];

		$this->setClock(\Clock::date().' 12:01:00');
		$eDateEnrollmentB = $this->enrollConfirmed($eDate, $this->createPerson());
		$idB = $eDateEnrollmentB['id'];

		$this->assertEquals([$idB, $idA], $read(), 'deux inscriptions, la plus récente en tête');

		$this->setClock(\Clock::date().' 12:02:00');
		DateEnrollmentLib::cancel($eDateEnrollmentA, DateEnrollment::USER);

		$this->assertEquals([$idA, $idB], $read(), 'A, annulée par la personne après l\'inscription de B, passe devant, et n\'y est qu\'une fois');

		$this->setClock(\Clock::date().' 12:03:00');
		DateEnrollmentLib::cancel($eDateEnrollmentB, DateEnrollment::COMMUNITY);

		$cDateEnrollment = DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork, DateEnrollmentLib::LAST_TAB)->find(fn(DateEnrollment $e) => $e['date']->is($eDate));

		$this->assertEquals([$idB, $idA], $cDateEnrollment->getIds(), 'B, annulée par l\'équipe ensuite, passe devant à son tour');
		$this->assertEquals(
			[[DateEnrollment::CANCELED, DateEnrollment::COMMUNITY], [DateEnrollment::CANCELED, DateEnrollment::USER]],
			$cDateEnrollment->makeArray(fn(DateEnrollment $e) => [$e['status'], $e['canceledBy']]),
			'chaque ligne dit qui l\'a annulée'
		);

		$this->assertEquals(0, $cDateEnrollment->first()['date']['taken'], 'et la date n\'a plus de place prise');

		$this->setClock(\Clock::date().' 12:04:00');
		$idC = $this->enrollRequested($eDate, $this->createPerson())['id'];

		$this->assertEquals([$idC, $idB, $idA], $read(), 'une demande arrivée ensuite passe devant les annulations');

	}

	/**
	 * Une ligne partie payer n'entre pas, invisible jusqu'à son paiement ; celle que la purge rend à
	 * une annulation d'avant (`purgePaying()`) reprend la place de cette annulation, pas celle de son
	 * départ en paiement, plus récent.
	 */
	public function testPaying(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 5);

		$read = fn(): array => DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork, DateEnrollmentLib::LAST_TAB)->find(fn(DateEnrollment $e) => $e['date']->is($eDate))->getIds();

		$eDateEnrollmentCanceled = $this->enrollRequested($eDate, $this->createPerson());
		$idCanceled = $eDateEnrollmentCanceled['id'];
		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::USER);

		$this->setClock(\Clock::date().' 12:01:00');
		$idRequested = $this->enrollRequested($eDate, $this->createPerson())['id'];

		$this->setClock(\Clock::date().' 12:02:00');
		$idPaying = $this->enrollRequested($eDate, $this->createPerson())['id'];

		// Les deux états que le paiement en ligne et sa purge posent, écrits sans `build()`, qui ne
		// connaît pas ces colonnes : l'état et les dates ne sont écrits que par l'inscription, le
		// paiement et la purge, et le test veut leur seul résultat sans monter un compte Stripe.
		DateEnrollment::model()->update(new DateEnrollment(['id' => $idPaying]), ['status' => DateEnrollment::PAYING]);
		DateEnrollment::model()->update(new DateEnrollment(['id' => $idCanceled]), ['requestedAt' => \Clock::date().' 12:03:00']);

		$this->assertEquals([$idRequested, $idCanceled], $read(), 'la ligne partie payer n\'entre pas, et l\'annulation rendue par la purge garde son moment, avant la demande de 12:01');

	}

	/**
	 * Le décompte de la tuile du tableau de bord : les seules demandes, sur les dates à venir du
	 * réseau. Mesuré par différence, le réseau du décor pouvant porter d'autres demandes.
	 */
	public function testCountRequested(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$before = DateEnrollmentLib::countRequestedByCommunity($this->eStructureNetwork);

		$eDate = $this->createDate($eCourse, 5);
		$this->enrollRequested($eDate, $this->createPerson());
		$this->enrollRequested($eDate, $this->createPerson());
		$this->enrollConfirmed($eDate, $this->createPerson());

		$this->assertEquals($before + 2, DateEnrollmentLib::countRequestedByCommunity($this->eStructureNetwork), 'deux demandes, la place confirmée ne compte pas');
		$this->assertEquals(0, DateEnrollmentLib::countRequestedByCommunity($this->eStructureFarm), 'une structure qui ne porte pas la formation ne compte rien');

		$this->moveDate($eDate, -1);

		$this->assertEquals($before, DateEnrollmentLib::countRequestedByCommunity($this->eStructureNetwork), 'une date passée sort ses demandes');

	}

	public function testRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);
		$this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollRequested($eDate, $this->createPerson());

		$cDateEnrollment = DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork)->find(fn(DateEnrollment $e) => $e['date']->is($eDate));
		$html = new DateEnrollmentLastUi()->getDashboard($this->eStructureNetwork, $cDateEnrollment);

		$this->assertEquals([2, 2], [$cDateEnrollment->count(), $cDateEnrollment->first()['date']['taken']], 'deux lignes, deux places prises, demande comprise');
		$this->assertTrue(str_contains($html, 'href="'.DateEnrollmentUi::urlList($eDate).'"'), 'la formation mène à la liste des inscrits de la date');

		// Posé sans `build()` pour la même raison que dans `testExcluded()`.
		$eDate['seats'] = 12;
		DateLib::update($eDate, ['seats']);

		$htmlSeats = new DateEnrollmentLastUi()->getDashboard($this->eStructureNetwork, DateEnrollmentLib::getLastByCommunity($this->eStructureNetwork)->find(fn(DateEnrollment $e) => $e['date']->is($eDate)));

		$this->assertTrue($htmlSeats !== $html, 'avec un plafond, les places prises se lisent sur le plafond');

	}

}
?>
