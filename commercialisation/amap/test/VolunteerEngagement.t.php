<?php
namespace amap;

/**
 * « Mes permanences » compte contre l'engagement de la charte (G9-30 T1, planche glacon-9 thème 14).
 *
 * Ce qui s'y prouve :
 * 1. sans engagement réglé, l'écran garde son compte d'avant, sans part attendue ;
 * 2. avec un engagement, faites et prévues comptent ensemble contre lui, le surplus compris, et la
 *    page sait quand il est tenu ;
 * 3. une inscription sur une distribution annulée ne compte pas ;
 * 4. la liste et son compte se bornent à la période de l'adhérent (Q4, arbitrages A1 à A7 du 21/11) :
 *    son adhésion retenue, à cheval sur deux années s'il le faut, celle à venir quand aucune ne court ;
 *    sans adhésion ou sans cotisation, les douze derniers mois et tout ce qui vient. Ce qu'il tient après
 *    la fin de son adhésion se range à part et ne compte pas ;
 * 5. le compte est par personne : la permanence d'un adhérent ne compte pas pour un autre (H5 du
 *    plan). Le second adhérent d'une souscription n'y fait pas exception : le compte lit les
 *    inscriptions de sa fiche, et aucune souscription n'entre dans la lecture ;
 * 6. la réponse d'une inscription rend ce qu'un rechargement rendrait ;
 * 7. une adhésion échue se prépare au passé, avec sa fin, et compte si l'engagement a été tenu
 *    (O10, G9-30 T2). Elle sait si le formulaire d'adhésion s'ouvre, qui décide comment la renouveler
 *    (A9) ;
 * 8. côté bureau, la tête de la fiche et le panneau d'inscription comptent la période contre
 *    l'engagement, tenues et à venir, le surplus gardé, et restent ceux d'avant sans engagement
 *    (G9-30 H6). Le panneau compte chacun sur sa propre période (A4) ;
 * 9. la liste de la période porte aussi la permanence de la carte : elle compte les mêmes lignes que
 *    la phrase (O20).
 *
 * Décor : `SubscriptionFixtureTest` pour ses adhérents et la lecture des pages, sans contrat : une
 * permanence se tient sans souscrire. Jeanne est reliée au compte salarié du décor.
 *
 * Lancement : dev/test package=amap file=VolunteerEngagement
 */
class VolunteerEngagementTest extends SubscriptionFixtureTest {

	public function testWithoutEngagementTheRecordStays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$data = $this->pageData($eStructure);

		$this->assertEquals([0, 1], [$data->counts['past'], $data->counts['upcoming']], 'sans engagement, l\'écran ne garde pas son compte d\'avant');
		$this->assertEquals([NULL, FALSE], [$data->dutiesRequired, $data->counts['reached']], 'sans engagement, l\'écran annonce une part attendue');

	}

	public function testTheEngagementCountsDoneAndPlanned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->dutiesRequired($eStructure, 2);

		$data = $this->pageData($eStructure);

		$this->assertTrue($data->cVolunteer->empty() and $data->eVolunteerNext->empty(), 'témoin : Jeanne tient déjà une permanence');
		$this->assertEquals(2, $data->dutiesRequired, 'sans inscription, la page ne prépare pas l\'engagement que la carte de tête dit');

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$this->assertEquals([1, FALSE], $this->kept($eStructure), 'une permanence prévue ne compte pas contre l\'engagement');

		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->signupCustomer($this->duty($eDistributionSecond), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 2)), $eCustomer);

		$this->assertEquals([3, TRUE], $this->kept($eStructure), 'l\'engagement tenu ne se compte pas, ou le surplus se perd');

		// Les deux dernières annulées, il n'en reste qu'une.
		$this->cancelAll(new \Collection([$eDistributionSecond['id'] => $eDistributionSecond, $this->nth($cDistribution, 2)['id'] => $this->nth($cDistribution, 2)]));

		$this->assertEquals([1, FALSE], $this->kept($eStructure), 'une distribution annulée compte contre l\'engagement');

	}

	public function testOnlyTheMembershipCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->dutiesRequired($eStructure, 2);

		$end = $this->getDeliveryDate($this->nth($cDistribution, 3));

		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $end);

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$eDutyAfter = $this->duty($this->nth($cDistribution, 5));
		$this->signupCustomer($eDutyAfter, $eCustomer);

		$data = $this->pageData($eStructure);

		$this->assertEquals([$end, FALSE, TRUE], [$data->period['end'], $data->period['over'], $data->period['membership']], 'la période n\'est pas l\'adhésion de Jeanne');
		$this->assertEquals(1, $data->cVolunteer->count(), 'la permanence prise après la fin de l\'adhésion compte sur elle');
		$this->assertEquals(1, $data->counts['kept'], 'le compte ne suit pas la liste de l\'adhésion');
		$this->assertEquals([$eDutyAfter['id']], $data->cVolunteerAfter->getColumnCollection('duty')->getIds(), 'la permanence prise après la fin ne se range pas à part');

	}

	/** Une adhésion à cheval sur deux années compte ses dates des deux. */
	public function testAMembershipAcrossTwoYearsCountsBoth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-11-10 10:00:00');

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->membership($eStructure, $eCustomer, '2026-09-01', '2027-08-31');

		$eDistributionDecember = $cDistribution->find(fn(Distribution $eDistribution) => str_starts_with($eDistribution['shopDate']['deliveryDate'], '2026-12'))->first();
		$eDistributionJanuary = $cDistribution->find(fn(Distribution $eDistribution) => str_starts_with($eDistribution['shopDate']['deliveryDate'], '2027-01'))->first();

		$this->signupCustomer($this->duty($eDistributionDecember), $eCustomer);
		$this->signupCustomer($this->duty($eDistributionJanuary), $eCustomer);

		$this->assertEquals(2, $this->pageData($eStructure)->cVolunteer->count(), 'l\'adhésion à cheval sur deux années ne compte pas ses dates des deux');

	}

	/** Une borne de la période dit son année quand elle n'est pas de l'année en cours, et seulement alors. */
	public function testTheBoundsSayTheirYearOutsideTheCurrentOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-11-10 10:00:00');

		[$eStructure, , $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$period = $this->pageData($eStructure)->period;
		$this->assertEquals(['2025-11-11', TRUE, FALSE], [$period['start'], $period['startWithYear'], $period['endWithYear']], 'sans adhésion, le premier jour de l\'an passé ne dit pas son année');

		$this->membership($eStructure, $eCustomer, '2026-09-01', '2027-08-31');

		$period = $this->pageData($eStructure)->period;
		$this->assertEquals([FALSE, TRUE], [$period['startWithYear'], $period['endWithYear']], 'l\'adhésion qui finit l\'an prochain ne dit pas l\'année de sa fin, ou dit celle de son début');

	}

	/** Sans adhésion, et sans cotisation, les douze derniers mois et ce qui vient (A1, A7). */
	public function testWithoutMembershipTheLastTwelveMonthsCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$now = \Clock::datetime();

		foreach([['duties'], ['duties', 'membership']] as $features) {

			$this->features($eStructure, $features);

			$this->setClock(date('Y-m-d', strtotime($first.' + 11 months')).' 10:00:00');

			$data = $this->pageData($eStructure);

			$this->assertEquals([FALSE, NULL, 1], [$data->period['membership'], $data->period['end'], $data->cVolunteer->count()], 'sans adhésion ('.implode(', ', $features).'), la permanence d\'il y a onze mois ne compte pas');

			$this->setClock(date('Y-m-d', strtotime($first.' + 1 year')).' 10:00:00');

			$this->assertTrue($this->pageData($eStructure)->cVolunteer->empty(), 'sans adhésion ('.implode(', ', $features).'), la permanence d\'il y a un an compte encore');

			$this->setClock($now);

		}

	}

	/**
	 * Sans adhésion qui coure, celle à venir (A2), qui court dès aujourd'hui : la permanence prise avant son
	 * premier jour se voit et compte.
	 */
	public function testAnUpcomingMembershipAloneCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 2 years')), date('Y-m-d', strtotime(\Clock::date().' - 1 year')));
		$this->membership($eStructure, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 2)), date('Y-m-d', strtotime(\Clock::date().' + 1 year')));

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 3)), $eCustomer);

		$data = $this->pageData($eStructure);

		$this->assertEquals([\Clock::date(), FALSE], [$data->period['start'], $data->period['over']], 'l\'adhésion à venir n\'est pas retenue, ou ne court pas dès aujourd\'hui');
		$this->assertEquals(2, $data->cVolunteer->count(), 'la permanence prise avant le premier jour de l\'adhésion à venir disparaît');

	}

	public function testEachAdherentHasHisOwnCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$eCustomerOther = $this->customer($eStructure, 'Léa');

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals(1, VolunteerLib::getInPeriodByCustomer($eConfiguration, $eCustomer, VolunteerLib::getPeriodByCustomer($eConfiguration, $eCustomer))->count(), 'témoin : la permanence de Jeanne n\'est pas comptée');
		$this->assertEquals(0, VolunteerLib::getInPeriodByCustomer($eConfiguration, $eCustomerOther, VolunteerLib::getPeriodByCustomer($eConfiguration, $eCustomerOther))->count(), 'la permanence de Jeanne compte pour Léa');

	}

	public function testAnOverMembershipSaysTheEngagementWasKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->dutiesRequired($eStructure, 2);
		$this->overMembership($eStructure, $cDistribution, $eCustomer);

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 1)), $eCustomer);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 10:00:00');

		$data = $this->pageData($eStructure);

		$this->assertEquals([TRUE, $this->getDeliveryDate($this->nth($cDistribution, 1))], [$data->period['over'], $data->period['end']], 'l\'adhésion échue ne se prépare pas au passé, ou pas avec sa fin');
		$this->assertEquals([2, TRUE], [$data->counts['kept'], $data->counts['reached']], 'l\'adhésion échue ne compte pas l\'engagement tenu');

	}

	public function testAnOverMembershipNamesTheGap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->dutiesRequired($eStructure, 2);
		$this->overMembership($eStructure, $cDistribution, $eCustomer);

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 10:00:00');

		$data = $this->pageData($eStructure);

		$this->assertTrue($data->period['over'], 'témoin : l\'adhésion de Jeanne n\'est pas échue');
		$this->assertEquals([1, FALSE], [$data->counts['kept'], $data->counts['reached']], 'l\'adhésion échue ne compte pas l\'écart à l\'engagement');

		// Sans inscription, la phrase de l'engagement passe aussi au passé.
		VolunteerLib::delete(Volunteer::model()->select('id')->whereCustomer($eCustomer)->get());

		$data = $this->pageData($eStructure);

		$this->assertTrue($data->cVolunteer->empty() and $data->eVolunteerNext->empty(), 'témoin : une permanence de Jeanne reste après sa désinscription');
		$this->assertEquals(2, $data->dutiesRequired, 'l\'adhésion échue sans permanence ne prépare pas l\'engagement que la carte de tête dit');
		$this->assertTrue($data->period['over'], 'l\'adhésion échue sans permanence ne se prépare pas au passé');

	}

	/**
	 * Ce que le titre de la période et sa ligne lisent, sur les trois périodes : l'adhésion qui court,
	 * l'adhésion échue et les douze derniers mois sans adhésion. Sur chacune, une, deux puis trois
	 * permanences pour les deux que demande la charte : la ligne dit les deux nombres, l'écart comme le
	 * surplus, et la fin de la période quand elle en a une.
	 */
	public function testThePeriodCarriesBothNumbers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Une seule scène : la saison du décor ne se pose qu'une fois par test, chaque cas repart de
		// Jeanne sans adhésion ni inscription.
		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->dutiesRequired($eStructure, 2);

		$duties = [];

		foreach(range(0, 2) as $position) {
			$duties[$position] = $this->duty($this->nth($cDistribution, $position));
		}

		$end = $this->getDeliveryDate($this->nth($cDistribution, 2));
		$now = \Clock::datetime();

		foreach(['adhésion en cours', 'adhésion échue', 'sans adhésion'] as $case) {

			foreach([1 => FALSE, 2 => TRUE, 3 => TRUE] as $kept => $reached) {

				$this->setClock($now);

				foreach(Volunteer::model()->select('id')->whereCustomer($eCustomer)->getCollection() as $eVolunteer) {
					VolunteerLib::delete($eVolunteer);
				}

				Membership::model()->whereCustomer($eCustomer)->delete();

				$this->features($eStructure, $case === 'sans adhésion' ? ['duties', 'charter'] : ['duties', 'membership', 'charter']);

				if($case !== 'sans adhésion') {
					$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $end);
				}

				foreach(range(0, $kept - 1) as $position) {
					$this->signupCustomer($duties[$position], $eCustomer);
				}

				if($case === 'adhésion échue') {
					$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 3)).' 10:00:00');
				}

				$data = $this->pageData($eStructure);

				$expected = match($case) {
					'adhésion en cours' => [FALSE, TRUE, $end],
					'adhésion échue' => [TRUE, TRUE, $end],
					'sans adhésion' => [FALSE, FALSE, NULL]
				};

				$this->assertEquals($expected, [$data->period['over'], $data->period['membership'], $data->period['end']], $case.', '.$kept.' pour 2 : la période n\'est pas celle que le titre nomme');
				$this->assertEquals([$kept, 2, $reached], [$data->counts['kept'], $data->dutiesRequired, $data->counts['reached']], $case.', '.$kept.' pour 2 : la ligne ne lit pas les deux nombres');
				$this->assertEquals($kept, $data->cVolunteer->count(), $case.', '.$kept.' pour 2 : la ligne ne compte pas les lignes du tableau');

			}

		}

		// Aucun nombre demandé : la ligne dit le compte et l'année de l'adhésion qui court.
		$this->setClock($now);

		foreach(Volunteer::model()->select('id')->whereCustomer($eCustomer)->getCollection() as $eVolunteer) {
			VolunteerLib::delete($eVolunteer);
		}

		Membership::model()->whereCustomer($eCustomer)->delete();

		$this->features($eStructure, ['duties', 'membership']);
		$this->dutiesRequired($eStructure, NULL);
		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $end);
		$this->signupCustomer($duties[0], $eCustomer);

		$data = $this->pageData($eStructure);

		$this->assertEquals([FALSE, TRUE, $end], [$data->period['over'], $data->period['membership'], $data->period['end']], 'sans nombre demandé : la période n\'est pas l\'adhésion qui court');
		$this->assertEquals([NULL, 1], [$data->dutiesRequired, $data->counts['past'] + $data->counts['upcoming']], 'sans nombre demandé : la ligne lit un nombre, ou perd le compte');

	}

	/**
	 * A9 : l'adhésion échue sait si le formulaire d'adhésion s'ouvre, ce qui décide du geste qui la
	 * renouvelle ; une adhésion qui court ne pose pas la question. L'endroit où il se dit, une seule fois,
	 * se juge à l'écran.
	 */
	public function testAnOverMembershipKnowsHowToRenew(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership']);

		$this->overMembership($eStructure, $cDistribution, $eCustomer);
		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 10:00:00');

		foreach([FALSE, TRUE] as $open) {

			$this->features($eStructure, $open ? ['duties', 'membership', 'form', 'charter'] : ['duties', 'membership', 'charter']);

			$data = $this->pageData($eStructure);

			$this->assertTrue($data->period['over'], 'témoin : l\'adhésion de Jeanne n\'est pas échue');
			$this->assertEquals($open, $data->eConfiguration['membershipRequestOpen'], 'l\'adhésion échue ne suit pas l\'ouverture du formulaire d\'adhésion ('.($open ? 'ouvert' : 'fermé').')');

		}

		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime($this->getDeliveryDate($this->nth($cDistribution, 1)).' + 1 day')), date('Y-m-d', strtotime(\Clock::date().' + 1 year')));

		$data = $this->pageData($eStructure);

		$this->assertFalse($data->period['over'], 'le renouvellement enregistré, l\'adhésion reste échue');
		$this->assertFalse($data->eConfiguration->offsetExists('membershipRequestOpen'), 'une adhésion qui court lit le formulaire d\'adhésion');

	}

	/**
	 * Le geste de l'adhérent dont l'adhésion a pris fin répond comme un rechargement : la réponse relit
	 * l'AMAP entière pour savoir si le formulaire d'adhésion s'ouvre (D1 de la passe sécurité).
	 */
	public function testAGestureOnAnOverMembershipAnswersLikeAReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene(['duties', 'membership', 'form']);

		$this->overMembership($eStructure, $cDistribution, $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 10:00:00');

		$eDuty = $this->duty($this->nth($cDistribution, 4));

		$document = $this->page($eStructure);

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/volunteer:doCreate', ['duty' => $eDuty['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']);

		if($this->assertTrue($action instanceof \ViewAction, 'le geste sur une adhésion échue ne rend pas sa réponse') === FALSE) {
			return;
		}

		$this->answer($document, $action, 'doCreate');

		$this->assertEquals($this->reload($eStructure), $this->fingerprint($document), 'la page après le geste sur une adhésion échue n\'est pas celle d\'un rechargement');
		$this->assertTrue($this->prepared($action)->eConfiguration['membershipRequestOpen'], 'la réponse du geste ne sait pas que le formulaire d\'adhésion s\'ouvre');

	}

	/**
	 * La part due est un engagement de la charte : éteinte par son interrupteur, Mes permanences et la
	 * fiche de l'adhérent ne la comptent plus ; rallumée, ils la retrouvent à la même valeur.
	 */
	public function testTheCharterOffDropsTheEngagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->dutiesRequired($eStructure, 2);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		foreach(['0' => NULL, '1' => 2] as $value => $dutiesRequired) {

			$case = $value ? 'charte rallumée' : 'charte éteinte';

			$this->connect(self::USER);

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFeatures', ['amap' => $eStructure['id'], 'feature' => 'charter', 'value' => (string)$value]), $case.' : l\'interrupteur ne répond pas');
			$this->forgetSeed();

			$this->assertEquals($dutiesRequired, $this->pageData($eStructure)->dutiesRequired, $case.' : Mes permanences');
			$this->assertEquals($dutiesRequired, $this->sheetFigures($eCustomer)['dutiesRequired'], $case.' : la fiche de l\'adhérent');

		}

	}

	public function testTheSheetReadsTheEngagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 1)), $eCustomer);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$eCustomerSheet = $this->sheetFigures($eCustomer);

		$this->assertEquals([NULL, 1, 1], [$eCustomerSheet['dutiesRequired'], $eCustomerSheet['dutiesPast'], $eCustomerSheet['dutiesUpcoming']], 'sans engagement, la tuile ne garde pas son compte d\'avant');

		$this->dutiesRequired($eStructure, 2);

		$eCustomerSheet = $this->sheetFigures($eCustomer);

		$this->assertEquals([2, 2, 1], [$eCustomerSheet['dutiesRequired'], $eCustomerSheet['dutiesPast'] + $eCustomerSheet['dutiesUpcoming'], $eCustomerSheet['dutiesUpcoming']], 'la tuile ne compte pas la permanence prévue contre l\'engagement');

		$this->signupCustomer($this->duty($this->nth($cDistribution, 2)), $eCustomer);

		$eCustomerSheet = $this->sheetFigures($eCustomer);

		$this->assertEquals([3, 2], [$eCustomerSheet['dutiesPast'] + $eCustomerSheet['dutiesUpcoming'], $eCustomerSheet['dutiesUpcoming']], 'la tuile ne garde pas le surplus');

		// L'adhésion échue au lendemain de la troisième date : la tuile le dit, et compte encore ses permanences.
		$this->features($eStructure, ['duties', 'membership', 'charter']);
		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $this->getDeliveryDate($this->nth($cDistribution, 2)));
		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($this->nth($cDistribution, 2)).' + 1 day')).' 10:00:00');

		$eCustomerSheet = $this->sheetFigures($eCustomer);

		$this->assertTrue($eCustomerSheet['dutiesOver'], 'la tuile d\'une adhésion échue ne le dit pas');
		$this->assertEquals(3, $eCustomerSheet['dutiesPast'] + $eCustomerSheet['dutiesUpcoming'], 'la tuile d\'une adhésion échue ne compte plus ses permanences');

		// Le renouvellement enregistré : les permanences de l'adhésion précédente n'y comptent pas.
		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime($this->getDeliveryDate($this->nth($cDistribution, 2)).' + 1 day')), date('Y-m-d', strtotime(\Clock::date().' + 1 year')));

		$eCustomerSheet = $this->sheetFigures($eCustomer);

		$this->assertEquals([2, 0, FALSE], [$eCustomerSheet['dutiesRequired'], $eCustomerSheet['dutiesPast'] + $eCustomerSheet['dutiesUpcoming'], $eCustomerSheet['dutiesOver']], 'la tuile compte les permanences de l\'adhésion précédente');

	}

	public function testThePanelReadsTheEngagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$eCustomerOther = $this->customer($eStructure, 'Léa');

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 1)), $eCustomer);

		$eDuty = $this->duty($this->nth($cDistribution, 2));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$records = $this->panel($eDuty);

		$this->assertEquals([NULL, 1, 1, FALSE], $records[$eCustomer['id']], 'sans engagement, le panneau ne garde pas son compte d\'avant');

		$this->dutiesRequired($eStructure, 2);

		$records = $this->panel($eDuty);

		$this->assertEquals([2, 1, 1, FALSE], $records[$eCustomer['id']], 'le panneau ne lit pas Jeanne contre l\'engagement');
		$this->assertEquals([2, 0, 0, FALSE], $records[$eCustomerOther['id']], 'le panneau ne dit pas que Léa n\'a rien fait');
		$this->assertEquals($eCustomerOther['id'], array_key_first($records), 'le moins servi n\'est plus en tête');

		// Chacun sur sa période du jour (A4) : l'adhésion de Jeanne, finie après sa deuxième date, ne compte
		// que ces deux-là, quel que soit le poste ; Léa, sans adhésion, sur les douze derniers mois.
		$this->features($eStructure, ['duties', 'membership', 'charter']);
		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->signupCustomer($this->duty($this->nth($cDistribution, 3)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 3)), $eCustomerOther);

		$records = $this->panel($this->duty($this->nth($cDistribution, 6)));

		$this->assertEquals(2, $records[$eCustomer['id']][1] + $records[$eCustomer['id']][2], 'le panneau compte pour Jeanne une permanence prise après la fin de son adhésion');
		$this->assertEquals(1, $records[$eCustomerOther['id']][1] + $records[$eCustomerOther['id']][2], 'le panneau ne compte pas Léa sur ses douze derniers mois');

		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($this->nth($cDistribution, 1)).' + 1 day')).' 10:00:00');

		$this->assertTrue($this->panel($this->duty($this->nth($cDistribution, 6)))[$eCustomer['id']][3], 'le panneau ne dit pas l\'adhésion échue de Jeanne');

	}

	public function testTheSeasonTableCarriesTheNextDuty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->dutiesRequired($eStructure, 2);

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->signupCustomer($this->duty($this->nth($cDistribution, 1)), $eCustomer);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructure['id'].'/permanences');

		$this->assertEquals(2, $data->cVolunteer->count(), 'la liste ne compte pas les deux permanences que compte la phrase');
		$this->assertEquals(2, $data->counts['kept'], 'la phrase ne compte pas les deux permanences de la liste');
		$this->assertTrue($data->cVolunteer->offsetExists($data->eVolunteerNext['id']), 'la permanence de la carte n\'est pas dans la liste');

		$this->signupCustomer($this->duty($this->nth($cDistribution, 2)), $eCustomer);

		$data = $this->viewData('amap/'.$eStructure['id'].'/permanences');

		$this->assertEquals(3, $data->cVolunteer->count(), 'la liste perd une permanence à venir');

	}

	public function testTheGesturesAnswerLikeAReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$this->dutiesRequired($eStructure, 2);

		$this->signupCustomer($this->duty($this->nth($cDistribution, 0)), $eCustomer);

		$eDuty = $this->duty($this->nth($cDistribution, 1));

		$document = $this->page($eStructure);

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/volunteer:doCreate', ['duty' => $eDuty['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']);
		$highlight = $this->answer($document, $action, 'doCreate');

		$eVolunteer = Volunteer::model()
			->select('id')
			->whereDuty($eDuty)
			->whereCustomer($eCustomer)
			->get();

		$answer = $this->fingerprint($document);

		$this->assertEquals($this->reload($eStructure), $answer, 'la page après la réponse de l\'inscription n\'est pas celle d\'un rechargement');
		$this->assertEquals(2, $this->prepared($action)->cVolunteer->count(), 'le compteur de la période ne compte pas la nouvelle permanence');
		$this->assertEquals([['#amap-volunteer-period-'.$eVolunteer['id']]], $highlight, 'la permanence prise, qui n\'est pas la prochaine, ne s\'éclaire pas sur sa ligne de la période');

		$document = $this->page($eStructure);

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/volunteer:doDelete', ['id' => $eVolunteer['id'], 'origin' => 'volunteer']);
		$highlight = $this->answer($document, $action, 'doDelete');

		$answer = $this->fingerprint($document);

		$this->assertEquals($this->reload($eStructure), $answer, 'la page après la réponse de la désinscription n\'est pas celle d\'un rechargement');
		$this->assertEquals(1, $this->prepared($action)->cVolunteer->count(), 'le compteur de la période compte encore la permanence retirée');
		$this->assertEquals([], $highlight, 'le poste rendu s\'éclaire dans la liste à prendre');

	}

	/**
	 * Les deux bords : la seule place à prendre devient la prochaine permanence et vide la liste à
	 * prendre, puis la désinscription vide la période et rend la liste.
	 */
	public function testTheGesturesThatEmptyABlockAnswerLikeAReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->volunteerScene();

		$eDuty = $this->duty($this->nth($cDistribution, 0));

		$document = $this->page($eStructure);

		$this->connect($this->userEmployee);

		$highlight = $this->answer($document, $this->executePageAction('amap/volunteer:doCreate', ['duty' => $eDuty['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']), 'doCreate');

		$answer = $this->fingerprint($document);

		$this->assertEquals($this->reload($eStructure), $answer, 'la page après l\'inscription qui vide la liste à prendre n\'est pas celle d\'un rechargement');
		$this->assertEquals('', $answer['#amap-volunteer-open'], 'la liste à prendre ne se vide pas');
		$this->assertEquals([['#amap-volunteer-next .util-deck']], $highlight, 'la permanence prise, devenue la prochaine, ne s\'éclaire pas sur la carte');

		$eVolunteer = Volunteer::model()
			->select('id')
			->whereDuty($eDuty)
			->whereCustomer($eCustomer)
			->get();

		$document = $this->page($eStructure);

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/volunteer:doDelete', ['id' => $eVolunteer['id'], 'origin' => 'volunteer']);
		$highlight = $this->answer($document, $action, 'doDelete');

		$answer = $this->fingerprint($document);

		$this->assertEquals($this->reload($eStructure), $answer, 'la page après la désinscription qui vide la période n\'est pas celle d\'un rechargement');
		$this->assertTrue($this->prepared($action)->cVolunteer->empty(), 'la désinscription de la seule permanence laisse une période à compter');
		$this->assertEquals([], $highlight, 'le poste rendu s\'éclaire dans la liste à prendre');

	}

	/**
	 * L'AMAP avec ses permanences en inscription libre, huit jeudis, et Jeanne reliée au compte salarié,
	 * sans adhésion. `$features` allume la cotisation (`membership`) ou le formulaire d'adhésion (`form`).
	 *
	 * @return array{0: \structure\Structure, 1: \Collection, 2: \selling\Customer}
	 */
	private function volunteerScene(array $features = ['duties']): array {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);

		// Sans `build()` : il ne vérifierait que l'appartenance des valeurs à leur liste, et le décor
		// veut un état des réglages, pas leur formulaire, que `DutyTest` éprouve.
		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		// L'engagement est un réglage de la charte, qui reste allumée sous chaque scène.
		$eConfiguration['features'] = [...$features, 'charter'];
		$eConfiguration['dutyMode'] = Configuration::FREE;
		$eConfiguration['dutySignupDays'] = NULL;
		$eConfiguration['dutiesRequired'] = NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'dutyMode', 'dutySignupDays', 'dutiesRequired']);

		$this->forgetSeed();

		$cDistribution = $this->season($eStructure);

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {
			foreach($cDuty as $eDutyExisting) {
				DutyLib::delete($eDutyExisting, refuseIfTaken: FALSE);
			}
		}

		$eCustomer = $this->customer($eStructure, 'Jeanne', $this->getUser($this->userEmployee));

		Membership::model()->whereCustomer($eCustomer)->delete();

		return [$eStructure, $cDistribution, $eCustomer];

	}

	/** Les fonctionnalités de l'AMAP, posées hors formulaire. */
	private function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	/** Une adhésion valide entre deux jours, posée hors geste : le test n'éprouve que ce que l'écran en compte. */
	private function membership(\structure\Structure $eStructure, \selling\Customer $eCustomer, string $startAt, string $endAt): void {

		$eMembership = new Membership([
			'amap' => $eStructure,
			'customer' => $eCustomer,
			'amount' => NULL,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'status' => Membership::VALID,
			'source' => Membership::OFFICE,
			'sale' => new \selling\Sale(),
			'renewEmailedAt' => NULL,
		]);

		Membership::model()->insert($eMembership);

	}

	/** L'adhésion de Jeanne, qui court jusqu'à la deuxième date : l'horloge posée après elle la dit échue. */
	private function overMembership(\structure\Structure $eStructure, \Collection $cDistribution, \selling\Customer $eCustomer): void {
		$this->membership($eStructure, $eCustomer, date('Y-m-d', strtotime(\Clock::date().' - 1 month')), $this->getDeliveryDate($this->nth($cDistribution, 1)));
	}

	/** L'engagement de la charte, posé hors formulaire, que `DutyTest` éprouve. */
	private function dutiesRequired(\structure\Structure $eStructure, ?int $dutiesRequired): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutiesRequired'] = $dutiesRequired;

		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);

		$this->forgetSeed();

	}

	private function duty(Distribution $eDistribution): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Accueil',
			'places' => 2
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	/** L'inscription posée par le Lib : le test n'éprouve que ce que l'écran en compte. */
	private function signupCustomer(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	/** La fiche de l'adhérent avec les chiffres de sa tête, telle que le bureau l'ouvre. */
	private function sheetFigures(\selling\Customer $eCustomer): \selling\Customer {

		$this->connect(self::USER);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET'));

		return $data->e;

	}

	/**
	 * Ce que le panneau du bureau compte sous chaque nom, dans son ordre, lu par la complétion : elle
	 * passe par la même préparation que la liste dépliée. Pour chacun, l'engagement de la charte, les
	 * permanences tenues, celles à venir, et si son adhésion est échue.
	 *
	 * @return array<int, array{?int, int, int, bool}>
	 */
	private function panel(Duty $eDuty): array {

		$this->connect(self::USER);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/volunteer:query', ['duty' => $eDuty['id'], 'query' => '']));

		$records = [];

		foreach($data->cCustomer as $eCustomer) {
			$records[$eCustomer['id']] = [$data->dutiesRequired, $eCustomer['volunteerPast'], $eCustomer['volunteerUpcoming'], $eCustomer['volunteerOver']];
		}

		return $records;

	}

	/** Ce que la page de Jeanne prépare, sous son compte, la session revenant ensuite au compte du décor. */
	private function pageData(\structure\Structure $eStructure): \stdClass {

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructure['id'].'/permanences');

		$this->connect(self::USER);

		return $data;

	}

	/** Ce que Jeanne a fait ou prévu sur sa période, et si l'engagement de la charte est tenu. */
	private function kept(\structure\Structure $eStructure): array {

		$data = $this->pageData($eStructure);

		return [$data->counts['kept'], $data->counts['reached']];

	}

	/** La page de Jeanne rendue par sa vue au chargement, celle sur laquelle son geste se joue. */
	private function page(\structure\Structure $eStructure): \DOMDocument {

		$this->connect($this->userEmployee);

		$html = $this->renderView('amap/'.$eStructure['id'].'/permanences', 'amap/volunteer', '/amap/{id@int}/permanences');

		$this->connect(self::USER);

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

		return $document;

	}

	/**
	 * La donnée que l'action a préparée pour sa réponse, que le test juge plutôt que le markup rendu.
	 */
	private function prepared(\ViewAction $action): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
	}

	/**
	 * La réponse d'un geste de l'adhérent, rendue par `view/volunteer.v.php` comme le cadriciel la rend,
	 * puis jouée sur la page d'avant le geste comme ajax.js la joue : chaque instruction sur le nœud
	 * qu'elle vise, dans l'ordre. Une instruction qui ne trouve pas son nœud échoue : dans le navigateur,
	 * elle ne ferait rien, et l'écran divergerait sans bruit.
	 *
	 * Rend ce que la réponse éclaire, en arguments de `js()->highlight()`, vide si elle n'éclaire rien.
	 */
	private function answer(\DOMDocument $document, \ViewAction $action, string $name): array {

		$view = $this->getView('amap/volunteer', $name);
		$template = new \AjaxTemplate();
		$template->setData($this->prepared($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$highlight = [];

		foreach($template->formatInstructions() as $instruction) {

			if($instruction[0] === 'js') {

				foreach($instruction[1] as [$method, $arguments]) {
					if($method === 'highlight') {
						$highlight = $arguments;
					}
				}

				continue;

			}

			$node = $this->byId($document, $instruction[1]);

			if($this->assertTrue($node !== NULL, 'la réponse vise un nœud absent de la page : '.$instruction[1]) === FALSE) {
				continue;
			}

			foreach($instruction[2] as [$method, $arguments]) {

				switch($method) {

					case 'outerHtml' :
						foreach($this->fragment($document, $arguments[0]) as $child) {
							$node->parentNode->insertBefore($child, $node);
						}
						$node->parentNode->removeChild($node);
						break;

					case 'innerHtml' :
						while($node->firstChild !== NULL) {
							$node->removeChild($node->firstChild);
						}
						foreach($this->fragment($document, $arguments[0]) as $child) {
							$node->appendChild($child);
						}
						break;

					case 'remove' :
						$node->parentNode->removeChild($node);
						break;

				}

			}

		}

		return $highlight;

	}

	/** Les nœuds d'un fragment de réponse, prêts à entrer dans la page. */
	private function fragment(\DOMDocument $document, string $html): array {

		$fragment = new \DOMDocument();
		@$fragment->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

		$nodes = [];

		foreach($fragment->getElementsByTagName('body')->item(0)->childNodes as $child) {
			$nodes[] = $document->importNode($child, TRUE);
		}

		return $nodes;

	}

	/**
	 * Les deux nœuds que les gestes de l'adhérent touchent, lus dans une page : ce qu'il tient, et le
	 * contenu de la liste à prendre.
	 *
	 * @return array{'#amap-volunteer-mine': string, '#amap-volunteer-open': string}
	 */
	private function fingerprint(\DOMDocument $document): array {

		$nodes = [
			'#amap-volunteer-mine' => $this->normalize($document->saveHTML($this->byId($document, '#amap-volunteer-mine')), outer: TRUE),
			'#amap-volunteer-open' => $this->normalize($document->saveHTML($this->byId($document, '#amap-volunteer-open')), outer: FALSE)
		];

		ksort($nodes);

		return $nodes;

	}

	/**
	 * Par XPath et non par `getElementById()` : la table d'identifiants de libxml garde les nœuds d'avant
	 * une instruction, et rend un nœud retiré de la page à la place de celui qui l'a remplacé.
	 */
	private function byId(\DOMDocument $document, string $selector): ?\DOMElement {
		return new \DOMXPath($document)->query('//*[@id="'.substr($selector, 1).'"]')->item(0);
	}

	/**
	 * Les deux mêmes nœuds, lus dans la page de Jeanne rendue par sa vue au chargement.
	 *
	 * @return array{'#amap-volunteer-mine': string, '#amap-volunteer-open': string}
	 */
	private function reload(\structure\Structure $eStructure): array {
		return $this->fingerprint($this->page($eStructure));
	}

	/**
	 * Un fragment repassé par le même analyseur, que la réponse et la page s'écrivent pareil : le nœud
	 * entier, ou seulement son contenu.
	 */
	private function normalize(string $html, bool $outer): string {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

		$node = $document->getElementsByTagName('body')->item(0)->firstElementChild;

		if($outer) {
			return $document->saveHTML($node);
		}

		$inner = '';

		foreach($node->childNodes as $child) {
			$inner .= $document->saveHTML($child);
		}

		return $inner;

	}

}
?>
