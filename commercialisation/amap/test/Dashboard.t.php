<?php
namespace amap;

/**
 * Les trois blocs de l'AMAP sur l'accueil (`DashboardLib`, `DashboardUi`) : ce que chacun rend, et
 * chaque cas où il rend `NULL`, ce qui le retire de l'écran.
 *
 * Ce qui s'y prouve :
 *
 * 1. une structure qui n'est pas une AMAP n'a aucun des blocs de l'AMAP ;
 * 2. une AMAP sans date à venir n'a ni le bloc des distributions ni celui des permanences ;
 * 3. la prochaine date se détaille (créneau, producteurs), les trois suivantes se nomment, aucune ne
 *    porte la permanence, que le bloc voisin dit, et le créneau retombe sur celui du point de retrait
 *    quand la date n'a pas le sien ;
 * 4. le bloc des permanences compte des places sur les prochaines dates (`DutyLib::getToStaff()`),
 *    nomme chaque date qui manque de monde jusqu'à la dernière regardée, avec la pastille de sa
 *    ligne sur la page Permanences et ses inscrits sur les places de tous ses postes, mène
 *    chaque date au panneau de son poste à pourvoir ou à la page quand elle en a plusieurs, sans
 *    lien sans le droit du panneau, dit l'alerte partie, et disparaît quand tout est pourvu ;
 * 5. le bloc des adhésions compte les demandes et les relances, ne compte la relance que si le
 *    courriel de nuit est éteint, et disparaît quand les deux sont à zéro ;
 * 6. le bloc des boutiques, qui redirait les mêmes dates, est éteint par défaut sur une AMAP ;
 * 7. le bloc des invitations compte producteurs et administrateurs comme la mise en route, sans les
 *    invitations épuisées, et mène aux producteurs dès qu'un producteur est invité ;
 * 8. le bloc des producteurs sans date retient les producteurs actifs qui ne tiennent aucune date à
 *    venir, et eux seuls, rien sans date à venir, et disparaît avec le dernier servi ;
 * 9. le bureau choisit les dates depuis ce bloc : l'origine `dashboard` passe le panneau, qui la
 *    reposte, l'enregistrement recharge l'accueil et les dates sont écrites.
 *
 * Décor : `DutyFixtureTest` (la saison rapprochée d'aujourd'hui, les postes, les adhérents), dans la
 * transaction de chaque méthode. L'AMAP du semis n'a ni distribution, ni adhésion, ni demande hors
 * de ces transactions (mesuré en dev le 2026-10-05 sur l'AMAP semée, trois comptes à zéro).
 *
 * Lancement : dev/test package=amap file=Dashboard
 */
class DashboardTest extends DutyFixtureTest {

	public function testANonAmapStructureHasNoBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->amap();

		// Par le moteur et au nom du propriétaire : la garde est dans la déclaration de chaque bloc
		// (`acceptAmap`), que `DashboardLib::load()` du package ne relit pas.
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->producer);

		$this->assertEquals(
			[],
			array_values(array_intersect(array_keys(\dashboard\DashboardLib::load($eStructure)), array_keys(DashboardLib::getBlocks()))),
			'un bloc de l\'AMAP se pose sur une structure productrice'
		);

	}

	/**
	 * Les livraisons d'une AMAP sont ses distributions : le bloc des boutiques les redirait, et la même
	 * date se lirait trois fois sur son accueil. Il est éteint par défaut sur une AMAP seulement, et
	 * reste allumable par la personnalisation, qu'un défaut ne touche pas.
	 */
	public function testTheShopDatesAreOffByDefaultOnAnAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$default = \shop\DashboardLib::getBlocks()['shop-dates']['default'];

		$this->assertFalse($default($this->getStructure($this->amap)), 'éteint sur une AMAP');
		$this->assertTrue($default($this->getStructure($this->producer)), 'allumé sur une structure productrice');

	}

	public function testAnAmapWithoutDatesHasNoDateBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$this->assertEquals(NULL, DashboardLib::load('amap-distributions', $eStructure), 'aucune date à venir, aucun bloc des distributions');
		$this->assertEquals(NULL, DashboardLib::load('amap-duties', $eStructure), 'ni bloc des permanences');

		$this->link($this->structureFirst);

		$this->assertEquals(NULL, DashboardLib::load('amap-without-dates', $eStructure), 'un producteur sans date est retenu sans date à choisir');

	}

	public function testTheProducersWithoutDatesWaitForTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->season($eStructure);
		$cDistribution = DistributionLib::getUpcomingByAmap($eStructure);

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$ids = fn() => array_column(DashboardLib::load('amap-without-dates', $eStructure) ?? [], 'id');

		$this->assertEquals(
			[TRUE, TRUE],
			[in_array($eProducerFirst['id'], $ids()), in_array($eProducerSecond['id'], $ids())],
			'les deux producteurs sans date ne sont pas retenus'
		);

		$this->hold($eProducerFirst, $cDistribution);

		$this->assertEquals(
			[FALSE, TRUE],
			[in_array($eProducerFirst['id'], $ids()), in_array($eProducerSecond['id'], $ids())],
			'un producteur qui tient une date reste dans le bloc, ou l\'autre le quitte'
		);

		// Chaque producteur actif servi, y compris ceux que le décor rattache déjà.
		foreach(ProducerLib::getByAmap($eStructure) as $eProducer) {
			$this->hold($eProducer, $cDistribution);
		}

		$this->assertEquals(NULL, DashboardLib::load('amap-without-dates', $eStructure), 'le dernier producteur servi, le bloc reste sur l\'accueil');

	}

	public function testTheBureauChoosesDatesFromTheBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->season($eStructure);
		$cDistribution = DistributionLib::getUpcomingByAmap($eStructure);

		$eProducer = $this->link($this->structureFirst);

		// L'origine voyage par l'adresse du geste : c'est elle qui fait recharger l'accueil.
		$this->assertTrue(
			str_contains(new DashboardUi()->render('amap-without-dates', $eStructure, DashboardLib::load('amap-without-dates', $eStructure)), 'href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=dashboard"'),
			'la ligne du producteur ne mène pas au panneau avec l\'origine de l\'accueil'
		);

		$action = $this->executePageAction('amap/producer:updateHolder', ['id' => $eProducer['id'], 'origin' => 'dashboard'], 'GET');
		$panel = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue(
			($panel->origin === 'dashboard' and str_contains(new DistributionUi()->updateHolder($panel->e, $panel->calendar, $panel->origin)->body, 'name="origin"')),
			'le panneau ne reposte pas l\'origine de l\'accueil'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/producer:doUpdateHolder', [
				'id' => $eProducer['id'],
				'distributions' => [$cDistribution->first()['id']],
				'origin' => 'dashboard',
				'datesFrequency' => '',
				'datesStartAt' => $cDistribution->first()['shopDate']['deliveryDate'],
				'datesEndAt' => $cDistribution->last()['shopDate']['deliveryDate']
			]),
			'l\'enregistrement depuis l\'accueil ne le recharge pas'
		);

		$this->assertEquals(
			[$cDistribution->first()['id']],
			DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()),
			'les dates choisies depuis l\'accueil ne sont pas écrites'
		);

	}

	/** Le producteur tient la première date à venir, comme le panneau la lui ferait tenir. */
	private function hold(Producer $eProducer, \Collection $cDistribution): void {
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, new \Collection([$cDistribution->first()['id'] => $cDistribution->first()]));
	}

	public function testTheNextDistributionIsDetailed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		// Le seul lieu de l'AMAP, sans créneau : `point()` garderait ceux qu'une recette a laissés, dont
		// le créneau passerait pour celui de la date.
		$this->solePoint($eStructure);

		$cDistribution = $this->seasonNear($eStructure, [7, 14, 21, 28, 35]);
		$eDistributionFirst = $this->ranked($cDistribution)[0];

		$eDuty = $this->duty($eDistributionFirst, 'zzTest Accueil', 3);
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Lou', NULL));
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Noé', NULL));

		$eProducer = $this->link($this->producer);
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, new \Collection([$eDistributionFirst['id'] => $eDistributionFirst]));

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals($this->inDays(7), $values['distributions'][0]['date'], 'la plus proche en tête');
		$this->assertEquals([self::NAME_PRODUCER], array_column($values['distributions'][0]['producers'], 'name'), 'avec qui la livre');
		// Toutes les dates du carrousel, celles qu'on fait défiler comprises : la permanence se dit dans le
		// bloc voisin, même sur une date qui a un poste et des inscrits.
		$this->assertEquals(
			array_fill(0, count($values['distributions']), []),
			array_map(fn(array $distribution) => array_values(array_intersect(array_keys($distribution), ['places', 'filled', 'unstaffed'])), $values['distributions']),
			'une date du carrousel porte encore sa permanence'
		);
		$this->assertEquals([NULL, NULL], [$values['distributions'][0]['slotStart'], $values['distributions'][0]['slotEnd']], 'ni la date ni son point n\'ont de créneau');

		$this->assertEquals(
			[$this->inDays(14), $this->inDays(21), $this->inDays(28)],
			array_column(array_slice($values['distributions'], 1), 'date'),
			'les trois suivantes, et pas la cinquième'
		);
		$this->assertEquals([], $values['distributions'][1]['producers'], 'une date que personne ne tient n\'a pas de producteur');

	}

	public function testTheSlotFallsBackOnThePoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$cDistribution = $this->seasonNear($eStructure, [7, 14]);
		$eDistributionFirst = $this->ranked($cDistribution)[0];

		DistributionLib::fillPoints(new \Collection([$eDistributionFirst]));
		$ePoint = $eDistributionFirst['cPoint']->first();
		$ePoint['slotStart'] = '17:30:00';
		$ePoint['slotEnd'] = '19:00:00';

		// Sans `build()`, qui jugerait le créneau posté contre le type du point : le bloc ne lit que les
		// deux heures, et le décor veut celles-là exactement.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals(['17:30:00', '19:00:00'], [$values['distributions'][0]['slotStart'], $values['distributions'][0]['slotEnd']], 'la date sans créneau prend celui de son point');

		$eDistributionFirst['slotStart'] = '18:00:00';
		$eDistributionFirst['slotEnd'] = '20:00:00';

		// Sans `build()` pour la même raison : seules les deux heures comptent ici.
		DistributionLib::update($eDistributionFirst, ['slotStart', 'slotEnd']);

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals(['18:00:00', '20:00:00'], [$values['distributions'][0]['slotStart'], $values['distributions'][0]['slotEnd']], 'le créneau de la date passe avant celui du point');

	}

	public function testTheDutiesCountPlacesLikeThePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [7, 14, 21, 28, 35, 42, 49, 56]);
		$distributions = $this->ranked($cDistribution);

		// La première est pourvue : elle ne compte pas.
		$eDuty = $this->duty($distributions[0], 'zzTest Accueil');
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Lou', NULL));

		$this->assertEquals(NULL, DashboardLib::load('amap-duties', $eStructure), 'tout est pourvu, aucun bloc');

		// La deuxième manque de trois places sur deux postes, dont l'un de trois places qu'une personne
		// tient déjà : le bloc compte des places, et la date est pourvue en partie. Les suivantes n'ont
		// qu'un poste, que personne ne tient.
		$eDutyLarge = $this->duty($distributions[1], 'zzTest Accueil', 3);
		$this->signupCustomer($eDutyLarge, $this->customer($eStructure, 'Noé', NULL));
		$this->duty($distributions[1], 'zzTest Rangement');

		$duties = [];

		for($rank = 2; $rank < 8; $rank++) {
			$duties[$rank] = $this->duty($distributions[$rank], 'zzTest Accueil');
		}

		$distributions[1]['dutyAlertEmailedAt'] = $this->inDays(-4).' 06:00:00';

		// Sans `build()` : la date d'alerte est posée par l'envoi de nuit (`DutyLib::alert()`), aucun
		// formulaire ne l'écrit.
		DistributionLib::update($distributions[1], ['dutyAlertEmailedAt']);

		$values = DashboardLib::load('amap-duties', $eStructure);

		$this->assertEquals(
			[5, $this->inDays(28)],
			[$values['places'], $values['until']],
			'trois places sur la deuxième date, une sur chacune des deux suivantes, jusqu\'à la quatrième date'
		);
		$this->assertEquals(
			[[$this->inDays(14), 4, 1], [$this->inDays(21), 1, 0], [$this->inDays(28), 1, 0]],
			array_map(fn(array $date) => [$date['date'], $date['places'], $date['filled']], $values['dates']),
			'les dates qui manquent de monde, chacune avec ses inscrits sur les places de tous ses postes, la pourvue écartée'
		);
		$this->assertEquals(DutyLib::getToStaff($this->getPlanning($eStructure))['places'], $values['places'], 'l\'accueil et la page Permanences disent le même chiffre');
		$this->assertEquals($this->inDays(-4).' 06:00:00', $values['alertedAt'], 'l\'alerte dite est celle de la première date qui manque de monde');

		$block = new DashboardUi()->render('amap-duties', $eStructure, $values);

		// Chaque date mène à sa cible, un attribut dont dépend le geste : le panneau de son seul poste à
		// pourvoir, ou la page quand elle en a deux, le panneau ne recevant qu'un poste.
		$this->assertEquals(
			[NULL, $duties[2]['id'], $duties[3]['id']],
			array_column($values['dates'], 'dutyToStaff'),
			'le poste à pourvoir de chaque date'
		);
		$this->assertTrue(str_contains($block, 'href="'.encode(VolunteerUi::urlCreate($duties[2], 'dashboard')).'"'), 'la troisième date ne mène pas au panneau de son poste');
		$this->assertTrue(str_contains($block, 'href="'.encode(VolunteerUi::urlCreate($duties[3], 'dashboard')).'"'), 'la quatrième date ne mène pas au panneau de son poste');
		$this->assertTrue(str_contains($block, 'href="'.DutyUi::urlList($eStructure).'"'), 'la deuxième date, à deux postes à pourvoir, ne mène pas à la page Permanences');

	}

	/**
	 * Le droit du panneau « Inscrire quelqu'un » (`assertVolunteer`) vaut depuis l'accueil comme sur la
	 * page : quand il ferme, chaque date se lit sans mener nulle part. Les permanences éteintes le
	 * ferment au bureau lui-même (`Duty::acceptWrite()`), sans retirer les postes déjà posés.
	 */
	public function testADateWithoutTheSignupRightHasNoLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$distributions = $this->ranked($this->seasonNear($eStructure, [7, 14]));

		$eDuty = $this->duty($distributions[0], 'zzTest Accueil');

		$values = DashboardLib::load('amap-duties', $eStructure);

		$this->assertEquals([TRUE], array_column($values['dates'], 'assertVolunteer'), 'le bureau n\'a pas le droit du panneau sur une date à pourvoir');
		$this->assertTrue(str_contains(new DashboardUi()->render('amap-duties', $eStructure, $values), 'href="'.encode(VolunteerUi::urlCreate($eDuty, 'dashboard')).'"'), 'avec le droit, la date ne mène pas au panneau');

		$this->features($eStructure, []);

		$values = DashboardLib::load('amap-duties', $eStructure);
		$block = new DashboardUi()->render('amap-duties', $eStructure, $values);

		$this->assertEquals([FALSE], array_column($values['dates'], 'assertVolunteer'), 'les permanences éteintes laissent le droit du panneau');
		$this->assertFalse(str_contains($block, 'href='), 'sans le droit, une date mène encore quelque part');

	}

	/** Les dates que lit la page Permanences, comme `page/duty.p.php` les prépare. */
	private function getPlanning(\structure\Structure $eStructure): \Collection {
		return DutyLib::getPlanning(DistributionLib::getByAmap($eStructure));
	}

	/** Une date annulée ne se tient plus : elle n'est ni une date de l'accueil, ni une date à pourvoir. */
	public function testACanceledDateLeavesBothBlocks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$distributions = $this->ranked($this->seasonNear($eStructure, [7, 14, 21]));

		$this->duty($distributions[0], 'zzTest Accueil');
		$this->duty($distributions[1], 'zzTest Accueil');

		DistributionLib::updateStatusCollection(new \Collection([$distributions[0]['id'] => $distributions[0]]), Distribution::CANCELED);

		$this->assertEquals($this->inDays(14), DashboardLib::load('amap-distributions', $eStructure)['distributions'][0]['date'], 'la prochaine date est celle qui se tient');
		$this->assertEquals(
			[[$this->inDays(14), 1]],
			array_map(fn(array $date) => [$date['date'], $date['places']], DashboardLib::load('amap-duties', $eStructure)['dates']),
			'et le poste de la date annulée n\'est pas à pourvoir'
		);

	}

	/**
	 * Un geste qui écrit puis redessine les blocs de dates dans sa propre réponse (`producer.p.php`,
	 * `HomeLib::getChange()`) : le second chargement d'un même processus lit le poste qui vient de
	 * s'écrire, et non la saison que le premier a vue. Le bloc des distributions ne lit plus les
	 * postes : seul celui des permanences le dit.
	 */
	public function testBothDateBlocksReloadedInTheSameProcessReadWhatWasWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$distributions = $this->ranked($this->seasonNear($eStructure, [7, 14]));

		$this->assertEquals($this->inDays(7), $this->loadBlock($eStructure, 'amap-distributions')['distributions'][0]['date'], 'la première date en tête des distributions');
		$this->assertEquals(NULL, $this->loadBlock($eStructure, 'amap-duties'), 'sans poste, aucun bloc des permanences');

		$this->duty($distributions[0], 'zzTest Accueil', 2);

		$this->assertEquals(2, $this->loadBlock($eStructure, 'amap-duties')['places'], 'le poste écrit après le premier chargement paraît au second, dans les permanences');
		$this->assertEquals([[2, 0]], array_map(fn(array $date) => [$date['places'], $date['filled']], $this->loadBlock($eStructure, 'amap-duties')['dates']), 'avec ses inscrits sur ses places');

	}

	public function testTheMembershipsCountWhatWaitsForTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$this->assertEquals(NULL, DashboardLib::load('amap-memberships', $eStructure), 'rien n\'attend, aucun bloc');

		$this->receive($eStructure, 'Noé');

		$this->assertEquals(NULL, DashboardLib::load('amap-memberships', $eStructure), 'une demande a son propre bloc et ne fait plus apparaître celui des adhésions');

		$this->insertRemindable($eStructure, $this->customer($eStructure, 'Eli', NULL));

		$this->assertEquals(NULL, DashboardLib::load('amap-memberships', $eStructure), 'courriel de relance allumé, la relance part la nuit : ce n\'est pas un geste du bureau');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['emailMembership'] = FALSE;

		ConfigurationLib::update($eConfiguration, ['emailMembership']);

		$values = DashboardLib::load('amap-memberships', $eStructure);

		$this->assertEquals(['due' => 0, 'remindable' => 1], $values, 'courriel éteint, la relance revient au bureau');

		$this->assertTrue(new DashboardUi()->render('amap-memberships', $eStructure, $values) !== '', 'le bloc des adhésions se rend');

	}

	public function testTheInvitesCountProducersAndAdmins(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$this->seedInviteLink($eStructure, 'producer', 3, 3);
		$this->seedInviteLink($eStructure, 'admin', 1, 1);

		$this->assertEquals(NULL, DashboardLib::load('amap-invites', $eStructure), 'des invitations épuisées n\'attendent personne, aucun bloc');

		$this->seedInviteLink($eStructure, 'admin');

		$values = DashboardLib::load('amap-invites', $eStructure);

		$this->assertEquals(['producers' => 0, 'admins' => 1], $values, 'une invitation à administrer suffit au bloc');
		$this->assertEquals(\structure\StructureUi::urlMembers($eStructure), DashboardLib::getUrl('amap-invites', $eStructure, $values), 'sans producteur invité, le bloc mène à l\'équipe');

		$this->seedInviteLink($eStructure, 'producer', 10, 3);
		$this->seedInviteLink($eStructure, 'producer');

		$values = DashboardLib::load('amap-invites', $eStructure);

		$this->assertEquals(['producers' => 1, 'admins' => 1], $values, 'l\'invitation de producteur jamais utilisée compte à part, pas celle qui a servi');
		$this->assertEquals(count(StartLib::getCounts($eStructure, ConfigurationLib::readByStructure($eStructure))['invitesProducer']), $values['producers'], 'l\'accueil compte les producteurs comme la mise en route');
		$this->assertEquals(\structure\StructureUi::urlAmapProducers($eStructure).'?invites=1', DashboardLib::getUrl('amap-invites', $eStructure, $values), 'un producteur invité, le bloc mène aux invitations des producteurs');

	}

	public function testTheRequestsAreListedForTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$this->receive($eStructure, 'Noé');

		$this->assertEquals(NULL, DashboardLib::load('amap-requests', $eStructure), 'sans formulaire d\'adhésion, aucun bloc : les demandes ne peuvent pas arriver');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = ['form'];

		ConfigurationLib::update($eConfiguration, ['features']);

		$values = DashboardLib::load('amap-requests', $eStructure);

		$this->assertEquals(['Noé zzTest L5'], array_column($values['requests'], 'name'), 'la demande en attente se nomme');
		$this->assertEquals([[], [], []], [$values['requests'][0]['household'], $values['requests'][0]['sameName'], $values['requests'][0]['sameAddress']], 'seule, elle n\'a pas de foyer');
		$this->assertEquals(0, $values['others']);

		$eMembershipRequestAna = $this->receive($eStructure, 'Ana');

		foreach(['Ben', 'Clo', 'Dan', 'Eva'] as $firstName) {
			$this->receive($eStructure, $firstName);
		}

		$values = DashboardLib::load('amap-requests', $eStructure);

		$this->assertEquals(DashboardLib::REQUESTS, count($values['requests']), 'cinq demandes se nomment');
		$this->assertEquals(1, $values['others'], 'la sixième se compte sans se nommer');
		$this->assertTrue(in_array(['name' => 'Ana zzTest L5', 'customer' => NULL, 'active' => FALSE], $values['requests'][0]['sameName'], TRUE), 'les demandes de même nom se rapprochent');
		$this->assertEquals(DashboardLib::REQUESTS, count($values['requests'][0]['sameName']), 'toutes les autres, nommées ou non sur le bloc, la demande elle-même écartée');
		$this->assertEquals([], $values['requests'][0]['sameAddress'], 'une adresse vide ne rapproche personne');

		$html = new DashboardUi()->render('amap-requests', $eStructure, $values);

		$this->assertEquals(DashboardLib::REQUESTS, substr_count($html, '/amap/membershipRequest:accept?'), 'chaque demande s\'accepte d\'ici');
		$this->assertEquals(DashboardLib::REQUESTS, substr_count($html, '/amap/membershipRequest:refuse?'), 'et se refuse d\'ici');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAna['id']]), 'le bureau accepte Ana');

		$eCustomerAna = MembershipRequestLib::getById($eMembershipRequestAna['id'])['customer'];

		if($this->assertDecorPresent($eCustomerAna->notEmpty(), 'la fiche de l\'adhérente acceptée') === FALSE) {
			return;
		}

		$values = DashboardLib::load('amap-requests', $eStructure);

		$this->assertFalse(in_array('Ana zzTest L5', array_column($values['requests'], 'name'), TRUE), 'acceptée, elle sort de la file');
		$this->assertTrue(in_array(['name' => 'Ana zzTest L5', 'customer' => $eCustomerAna['id'], 'active' => TRUE], $values['requests'][0]['sameName'], TRUE), 'et reste rapprochée des demandes de même nom, avec sa fiche');
		$this->assertTrue(in_array(['name' => 'Ben zzTest L5', 'customer' => NULL, 'active' => FALSE], $values['requests'][0]['sameName'], TRUE), 'une demande en attente n\'a pas de fiche à nommer');

	}

	/**
	 * Une adhésion qui entre dans la fenêtre de relance, saisie un an plus tôt : `getRemindable()`
	 * écarte celles saisies dans la fenêtre, et seul un `insert()` pose un `createdAt` passé, comme le
	 * fait `MembershipRemindTest`. C'est un état que le temps produit et qu'aucun geste ne pose.
	 */
	private function insertRemindable(\structure\Structure $eStructure, \selling\Customer $eCustomer): void {

		$eMembership = new Membership([
			'amap' => $eStructure,
			'customer' => $eCustomer,
			'amount' => NULL,
			'startAt' => $this->inDays(-355),
			'endAt' => $this->inDays(10),
			'status' => Membership::VALID,
			'source' => Membership::OFFICE,
			'sale' => new \selling\Sale(),
			'renewEmailedAt' => NULL,
			'createdAt' => $this->inDays(-355).' 10:00:00'
		]);

		Membership::model()->insert($eMembership);

	}

	/** Une demande reçue, par le Lib du formulaire public, sans courriel au bureau. */
	private function receive(\structure\Structure $eStructure, string $firstName): MembershipRequest {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['emailForm'] = FALSE;

		$eMembershipRequest = MembershipRequestLib::getNew($eStructure, $eConfiguration);
		$eMembershipRequest['firstName'] = $firstName;
		$eMembershipRequest['lastName'] = 'zzTest L5';
		$eMembershipRequest['email'] = 'zztest.l5.'.strtolower($firstName).'@example.org';
		$eMembershipRequest['phone'] = '0639980000';

		// Sans `build()`, qui jugerait le formulaire posté : `MembershipRequestTest` l'éprouve, le bloc
		// ne compte que des demandes en attente. Confirmée comme par le lien de l'e-mail, le bureau ne
		// comptant que celles-là.
		MembershipRequestLib::create($eMembershipRequest);
		MembershipRequestLib::confirm($eMembershipRequest);

		return $eMembershipRequest;

	}

	/** Un producteur rattaché à l'AMAP du semis, comme le fait `DistributionHolderTest`. */
	private function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

}
?>
