<?php
namespace amap;

/**
 * « Modifier les dates » (décidé le 2026-11-21) : le calendrier d'aujourd'hui à la dernière date posée,
 * où un jour libre se coche pour poser une date, une distribution se décoche pour être annulée et une
 * distribution annulée se coche pour être rétablie.
 *
 * Ce qui s'y prouve :
 * 1. le panneau part d'aujourd'hui et va à la dernière date posée, chaque distribution à venir cochée,
 *    sans dépasser un an, la plus longue période admise ;
 * 2. un jour libre coché, au-delà de la dernière date, pose une distribution qu'aucun producteur ne
 *    tient et qu'une souscription signée ne gagne pas ; l'écran revient sur l'onglet de la date posée
 *    et en dit le nombre ;
 * 3. une distribution annulée à venir, cochée, est rétablie ;
 * 4. une distribution décochée n'est pas annulée ici : la réponse ouvre le panneau d'annulation sur
 *    elle, qui demande quoi faire des paniers ;
 * 5. une date hors du calendrier de la période se refuse ;
 * 6. l'état que la page a montré revient avec l'envoi : une distribution annulée depuis par
 *    quelqu'un d'autre n'est pas rétablie, une distribution posée depuis n'est pas annulée ;
 * 7. une distribution annulée passée, postée cochée, reste annulée ;
 * 8. une AMAP sans date à venir n'a rien à modifier : la route mène à « Poser les dates ».
 *
 * Décor : `BalanceFixtureTest`, une saison de huit jeudis qui commence dans trente jours, tenue en
 * entier par un producteur, avec une souscription signée.
 *
 * Lancement : dev/test package=amap file=DistributionUpdate
 */
class DistributionUpdateTest extends BalanceFixtureTest {

	public function testPanelRunsFromTodayToTheLastDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$data = $this->panelData();

		$this->assertEquals(
			[\Clock::date(), $this->getDeliveryDate($this->nth($cDistribution, 7))],
			[$data->periodStart, $data->periodEnd],
			'le panneau ne va pas d\'aujourd\'hui à la dernière date posée'
		);

		$this->assertEquals($this->deliveryDates($cDistribution), $data->calendar['datesChecked'], 'les distributions à venir ne sont pas toutes cochées');
		$this->assertEquals([], $data->calendar['datesAdd'], 'le panneau pose une date d\'office');

	}

	public function testPanelStopsTwoYearsAhead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		// La dernière date posée passe à plus de deux ans d'aujourd'hui.
		$today = new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 7)))->modify('-2 years')->format('Y-m-d');
		$this->setClock($today.' 10:00:00');

		$data = $this->panelData();

		$periodEnd = new \DateTimeImmutable($today)->modify('+2 years -1 day')->format('Y-m-d');

		$this->assertEquals([$today, $periodEnd], [$data->periodStart, $data->periodEnd], 'le panneau ne s\'arrête pas à deux ans d\'aujourd\'hui');
		$this->assertTrue(\shop\DateLib::isPeriodValid($data->periodStart, $data->periodEnd), 'la période proposée est refusée');
		$this->assertTrue($data->calendar['datesChecked'] !== [], 'le panneau ne montre aucune distribution');

	}

	public function testCheckedFreeDaysArePosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$linesBefore = $this->lines($eSubscription);
		$paymentsBefore = $this->payments($eSubscription);

		$last = $this->getDeliveryDate($this->nth($cDistribution, 7));
		$dates = [$this->weeksAfter($last, 1), $this->weeksAfter($last, 2)];

		$active = $this->deliveryDates($cDistribution);

		$action = $this->executePageAction('amap/distribution:doUpdateDates', $this->input($dates[1], array_merge($active, $dates), $active));

		$this->assertEquals(
			[\RedirectAction::class, DistributionUi::urlList($this->sceneAmap, updated: ['added' => 2]), 'HTTP/1.1 302 Found'],
			$this->redirect($action),
			'l\'envoi ne revient pas sur l\'écran des distributions en disant le nombre de dates posées'
		);

		$cDistributionAdded = $this->distributionsOn($dates);

		$this->assertEquals(2, $cDistributionAdded->count(), 'les deux jours cochés ne sont pas posés');
		$this->assertEquals(0, DistributionHolder::model()->whereDistribution('IN', $cDistributionAdded)->count(), 'un producteur tient une date posée');
		$this->assertEquals($linesBefore, $this->lines($eSubscription), 'la souscription signée gagne une date posée');
		$this->assertEquals($paymentsBefore, $this->payments($eSubscription), 'les échéances de la souscription signée changent');

		// Le même envoi, rejoué : les deux jours sont désormais occupés, rien ne se pose deux fois.
		$this->executePageAction('amap/distribution:doUpdateDates', $this->input($dates[1], array_merge($active, $dates), $active));

		$this->assertEquals(2, $this->distributionsOn($dates)->count(), 'l\'envoi rejoué pose deux fois la même date');

		$this->assertTrue(str_contains(new DistributionUi()->getCollectionUpdated(2, NULL, NULL), '2 distributions posées'), 'l\'écran ne dit pas le nombre de dates posées');

	}

	/**
	 * Enregistrer sans rien changer ne pose, ne rétablit ni n'annule rien, et l'écran le dit : sans quoi
	 * l'envoi paraissait ignoré (signalement « ce n'est pas pris en compte »).
	 */
	public function testNothingChangedIsSaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$active = $this->deliveryDates($cDistribution);

		$this->assertEquals(
			[\RedirectAction::class, DistributionUi::urlList($this->sceneAmap, updated: ['unchanged' => 1]), 'HTTP/1.1 302 Found'],
			$this->redirect($this->executePageAction('amap/distribution:doUpdateDates', $this->input(end($active), $active, $active))),
			'l\'envoi sans changement ne revient pas sur l\'écran en disant que rien n\'a changé'
		);

		$this->assertEquals($active, $this->deliveryDates(DistributionLib::getByPeriod($this->sceneAmap, \Clock::date(), end($active))->find(fn(Distribution $eDistribution) => $eDistribution['status'] === Distribution::ACTIVE)), 'l\'envoi sans changement a touché aux distributions');

	}

	/**
	 * Une période refusée l'est par sa cause, comme à la pose : plus de deux ans, une fin avant le début,
	 * une borne absente. Une période commencée reste admise, seul ce qui est à venir y change.
	 */
	public function testPeriodIsRefusedByItsCause(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$active = $this->deliveryDates($cDistribution);

		$failures = [];

		foreach([
			new \DateTimeImmutable(\Clock::date())->modify('+2 years')->format('Y-m-d'),
			new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d'),
			''
		] as $periodEnd) {
			$failures[] = $this->executePage('amap/distribution:doUpdateDates', $this->input($periodEnd, $active, $active));
		}

		$this->assertEquals(
			[
				[\FailAction::class, 'Date::periodEnd.long'],
				[\FailAction::class, 'Date::periodEnd.order'],
				[\FailAction::class, 'Date::periodEnd.check']
			],
			$failures,
			'un refus de la période ne dit pas sa cause'
		);

		$input = $this->input(end($active), $active, $active);
		$input['periodStart'] = new \DateTimeImmutable(\Clock::date())->modify('-1 week')->format('Y-m-d');

		$this->assertTrue($this->executePageAction('amap/distribution:doUpdateDates', $input) instanceof \RedirectAction, 'une période commencée est refusée');

	}

	public function testCheckedCanceledDateIsRestored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$eDistributionCanceled = $this->nth($cDistribution, 2);
		$this->cancel($this->only($eDistributionCanceled));

		$canceled = $this->getDeliveryDate($eDistributionCanceled);
		$all = $this->deliveryDates($cDistribution);
		$active = array_values(array_diff($all, [$canceled]));

		$this->assertFalse(in_array($canceled, $this->panelData()->calendar['datesChecked'], TRUE), 'témoin : le panneau coche la distribution annulée');

		$action = $this->executePageAction('amap/distribution:doUpdateDates', $this->input(end($all), $all, $active, [$canceled]));

		$this->assertEquals(
			[\RedirectAction::class, DistributionUi::urlList($this->sceneAmap, updated: ['restored' => 1]), 'HTTP/1.1 302 Found'],
			$this->redirect($action),
			'l\'envoi ne revient pas sur l\'écran des distributions en disant la date rétablie'
		);

		$this->assertEquals(Distribution::ACTIVE, $this->statusOf($eDistributionCanceled), 'la distribution cochée n\'est pas rétablie');

	}

	public function testUncheckedDateOpensTheCancelPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$eDistributionUnchecked = $this->nth($cDistribution, 3);

		$all = $this->deliveryDates($cDistribution);
		$dates = array_values(array_diff($all, [$this->getDeliveryDate($eDistributionUnchecked)]));

		$action = $this->executePageAction('amap/distribution:doUpdateDates', $this->input(end($all), $dates, $all));

		$this->assertTrue($action instanceof \ViewAction, 'la date décochée ne mène pas au panneau d\'annulation');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eDistributionUnchecked['id']], $data->cDistributionCancel->getIds(), 'le panneau d\'annulation ne s\'ouvre pas sur la seule date décochée');
		$this->assertEquals(Distribution::ACTIVE, $this->statusOf($eDistributionUnchecked), 'la date décochée est annulée sans passer par son panneau');

	}

	public function testDateOutsideTheCalendarIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$all = $this->deliveryDates($cDistribution);

		// Le lendemain d'une distribution, un vendredi : aucun jour du rythme de l'AMAP.
		$friday = new \DateTimeImmutable($all[1])->modify('+1 day')->format('Y-m-d');

		$this->assertEquals(
			[\FailAction::class, 'Distribution::collectionDates'],
			$this->executePage('amap/distribution:doUpdateDates', $this->input(end($all), array_merge($all, [$friday]), $all)),
			'un jour hors du calendrier est accepté'
		);

		$this->assertTrue(is_string(new AlertUi()->getError('Distribution::collectionDates', [])), 'le refus n\'a pas de message');
		$this->assertEquals(0, $this->distributionsOn([$friday])->count(), 'le jour refusé est posé');

	}

	public function testStaleStateIsNotUndone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$all = $this->deliveryDates($cDistribution);
		$last = end($all);

		// La page a montré la date annulée depuis comme active, et le jour posé depuis comme libre.
		$eDistributionCanceledSince = $this->nth($cDistribution, 4);
		$posedSince = $this->weeksAfter($last, 1);

		$shown = $this->panelData();
		$this->assertTrue(in_array($this->getDeliveryDate($eDistributionCanceledSince), $shown->calendar['datesChecked'], TRUE), 'témoin : la page ne montre pas la date active');

		$this->cancel($this->only($eDistributionCanceledSince));
		$this->dates($this->sceneAmap, [$posedSince]);

		$action = $this->executePageAction('amap/distribution:doUpdateDates', $this->input($posedSince, $all, $all));

		$this->assertEquals(Distribution::CANCELED, $this->statusOf($eDistributionCanceledSince), 'une distribution annulée depuis est rétablie sans qu\'on l\'ait cochée');

		$cDistributionPosed = $this->distributionsOn([$posedSince]);

		$this->assertEquals(1, $cDistributionPosed->count(), 'témoin : le jour posé depuis n\'existe pas');
		$this->assertTrue($action instanceof \RedirectAction, 'une distribution posée depuis mène au panneau d\'annulation');

	}

	public function testPastCanceledDateStaysCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$this->cancel($this->only($eDistributionFirst));

		$all = $this->deliveryDates($cDistribution);
		$first = $all[0];
		$active = array_slice($all, 1);

		$this->setClock(new \DateTimeImmutable($first)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		// Un envoi forgé : la période part de la date passée, cochée comme si elle était à rétablir.
		$input = $this->input(end($all), $all, $active, [$first]);
		$input['periodStart'] = $first;

		$this->executePageAction('amap/distribution:doUpdateDates', $input);

		$this->assertEquals(Distribution::CANCELED, $this->statusOf($eDistributionFirst), 'une distribution annulée passée est rétablie');

	}

	public function testRouteLeadsToPostingWithoutADateToCome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->connect(self::USER);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 7)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(
			DistributionUi::urlCreateCollection($this->sceneAmap),
			$this->redirection('amap/distribution:updateDates', ['amap' => $this->sceneAmap['id']], 'GET'),
			'sans date à venir, la modification ne mène pas à la pose'
		);

	}

	/** Ce que le panneau « Modifier les dates » prépare. */
	private function panelData(): \stdClass {

		$action = $this->executePageAction('amap/distribution:updateDates', ['amap' => $this->sceneAmap['id']], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Le formulaire du panneau, d'aujourd'hui à `$periodEnd` : les cases cochées (`$dates`) et l'état que
	 * la page a montré (`$datesActive`, `$datesCanceled`).
	 */
	private function input(string $periodEnd, array $dates, array $datesActive, array $datesCanceled = []): array {

		return [
			'amap' => $this->sceneAmap['id'],
			'periodStart' => \Clock::date(),
			'periodEnd' => $periodEnd,
			'dates' => $dates,
			'datesActive' => $datesActive,
			'datesCanceled' => $datesCanceled
		];

	}

	/** Les jours de ces distributions, dans leur ordre. */
	private function deliveryDates(\Collection $cDistribution): array {

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[] = $this->getDeliveryDate($eDistribution);
		}

		sort($dates);

		return $dates;

	}

	private function statusOf(Distribution $eDistribution): string {

		return Distribution::model()
			->select('status')
			->whereId($eDistribution['id'])
			->get()['status'];

	}

	private function weeksAfter(string $date, int $weeks): string {
		return new \DateTimeImmutable($date)->modify('+'.$weeks.' weeks')->format('Y-m-d');
	}

	/** Les distributions de l'AMAP posées ces jours-là. */
	private function distributionsOn(array $dates): \Collection {
		return DistributionLib::getByAmap($this->sceneAmap)->find(fn(Distribution $eDistribution) => in_array($eDistribution['shopDate']['deliveryDate'], $dates, TRUE));
	}

	/** Les lignes de la souscription, une par distribution. */
	private function lines(Subscription $eSubscription): array {

		return SubscriptionDistribution::model()
			->select(['distribution'])
			->whereSubscription($eSubscription)
			->getCollection()
			->getColumnCollection('distribution')
			->getIds();

	}

	/** Les échéances de la souscription, jour et montant. */
	private function payments(Subscription $eSubscription): array {

		return SubscriptionPayment::model()
			->select(['dueAt', 'amount'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection()
			->makeArray(fn(SubscriptionPayment $eSubscriptionPayment) => [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['amount']]);

	}

}
?>
