<?php
namespace amap;

/**
 * « Poser les dates » sur une période libre (décidé le 2026-11-21) : aucune saison ne se choisit, la
 * période proposée part du lendemain de la dernière date posée, et refaire le geste prolonge.
 *
 * Ce qui s'y prouve :
 * 1. le panneau d'une AMAP sans date part d'aujourd'hui, celui d'une AMAP qui en a part du lendemain
 *    de la dernière, sur cinquante-deux semaines ;
 * 2. la roue propose « Poser les dates », et « Modifier les dates » seulement quand une date est à
 *    venir ;
 * 3. le même envoi rejoué ne pose rien deux fois, et la création relit sous le verrou les jours
 *    qu'un envoi simultané a posés depuis la préparation ;
 * 4. la case « Prévenir les producteurs » n'est proposée qu'à une AMAP qui en a, cochée d'office, et
 *    chaque producteur actif reçoit un e-mail quand elle est cochée, aucun sinon ;
 * 5. l'e-mail mène aux distributions du producteur ;
 * 6. l'étape des dates de la mise en route propose ce que le panneau propose, tant qu'aucune date
 *    n'est posée et que rien ne manque, et sa pose ramène au tableau de bord.
 *
 * Décor : celui de `DistributionFixtureTest`. L'heure est figée au 1er septembre 2026 : la première
 * série part trente jours plus tard (`period()`).
 *
 * Lancement : dev/test package=amap file=DistributionCreate
 */
class DistributionCreateTest extends DistributionFixtureTest {

	const CLOCK = '2026-09-01 10:00:00';

	public function testPanelStartsTheDayAfterTheLastDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->solePoint($eStructure);

		$data = $this->panelData($eStructure);

		$this->assertEquals(['2026-09-01', DistributionLib::getCollectionEnd('2026-09-01')], [$data->periodStart, $data->periodEnd], 'une AMAP sans date ne part pas d\'aujourd\'hui, sur cinquante-deux semaines');

		$cDistribution = $this->season($eStructure, 8);
		$last = $cDistribution->last()['shopDate']['deliveryDate'];
		$next = new \DateTimeImmutable($last)->modify('+1 day')->format('Y-m-d');

		$data = $this->panelData($eStructure);

		$this->assertEquals([$next, DistributionLib::getCollectionEnd($next)], [$data->periodStart, $data->periodEnd], 'la période ne part pas du lendemain de la dernière date posée');
		$this->assertTrue(str_contains($this->seasonPanel($eStructure), 'name="periodStart"'), 'la période ne se change pas');

	}

	/**
	 * L'étape « Les prochaines distributions » de la mise en route propose ce que le panneau propose :
	 * le même calendrier, le même point, le même jour et la même fermeture des commandes. Elle ne le
	 * prépare que tant qu'aucune date n'est posée et que rien ne manque au calendrier.
	 */
	public function testDashboardStepProposesWhatThePanelProposes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->shop($eStructure);
		$this->solePoint($eStructure);

		$data = $this->panelData($eStructure);

		$this->forgetSeed();
		$collection = StartLib::getByAmap($eStructure)['collection'];

		$this->assertTrue($collection !== NULL and $collection['calendar']['dates'] !== [], 'aucune date posée et rien qui manque : l\'étape ne propose pas de dates');
		$this->assertEquals(
			[$data->calendar, $data->weekday, $data->ePointDefault['name'], $data->eConfiguration['orderEndWeekday'], $data->eConfiguration['orderEndDays'], $data->eConfiguration['orderEndTime'], $data->producers],
			[$collection['calendar'], $collection['weekday'], $collection['point'], $collection['orderEndWeekday'], $collection['orderEndDays'], $collection['orderEndTime'], $collection['producers']],
			'l\'étape ne propose pas ce que le panneau propose'
		);

		$this->unconfigure($eStructure);

		$this->forgetSeed();
		$this->assertEquals(NULL, StartLib::getByAmap($eStructure)['collection'], 'sans jour, l\'étape prépare un calendrier sans jour où tomber');

		$this->configure($eStructure);
		$this->season($eStructure, 4);

		$this->forgetSeed();
		$this->assertEquals(NULL, StartLib::getByAmap($eStructure)['collection'], 'les dates posées, l\'étape les propose encore');

	}

	/**
	 * Posées depuis la mise en route, les dates rechargent le tableau de bord avec le message de l'écran
	 * des distributions ; depuis le panneau, elles mènent à cet écran.
	 */
	public function testDashboardOriginLeadsBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd, $thursdays] = $this->period(8);

		$input = [
			'amap' => $eStructure['id'],
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
		];

		$action = $this->executePageAction('amap/distribution:doCreateCollection', $input + ['dates' => array_slice($thursdays, 0, 4), 'origin' => 'dashboard']);

		$this->assertTrue($action instanceof \ReloadAction, 'la pose depuis la mise en route ne recharge pas le tableau de bord');

		$fqn = new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);
		$options = new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action);

		$this->assertEquals('Distribution::createdCollection', $fqn, 'le tableau de bord rechargé ne porte pas le message des dates posées');
		$this->assertEquals(['added' => 4, 'notified' => 0], $options, 'le message ne compte pas les dates posées');
		$this->assertEquals(4, DistributionLib::getByAmap($eStructure)->count(), 'les dates posées depuis la mise en route ne sont pas écrites');

		$this->assertTrue(str_starts_with($this->redirection('amap/distribution:doCreateCollection', $input + ['dates' => array_slice($thursdays, 4)]), DistributionUi::urlList($eStructure)), 'la pose depuis le panneau ne mène plus à l\'écran des distributions');

	}

	public function testGearOffersToUpdateOnlyWithADateToCome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->solePoint($eStructure);

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'une AMAP neuve ne pose pas ses dates');
		$this->assertFalse(str_contains($html, DistributionUi::urlUpdateDates($eStructure)), 'une AMAP neuve modifie des dates qu\'elle n\'a pas');

		$cDistribution = $this->season($eStructure, 8);

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, 'href="'.DistributionUi::urlCreateCollection($eStructure).'"'), 'les dates posées, la roue ne propose plus d\'en poser');
		$this->assertTrue(str_contains($html, 'href="'.DistributionUi::urlUpdateDates($eStructure).'"'), 'les dates posées, la roue ne propose pas de les modifier');

		$this->setClock(new \DateTimeImmutable($cDistribution->last()['shopDate']['deliveryDate'])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$html = $this->screen($eStructure);

		$this->assertFalse(str_contains($html, DistributionUi::urlUpdateDates($eStructure)), 'toutes les dates passées, la roue propose de les modifier');
		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'toutes les dates passées, l\'écran ne propose pas d\'en poser');

	}

	public function testPostingTwiceCreatesNothingTwice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd, $thursdays] = $this->period(4);

		$input = [
			'amap' => $eStructure['id'],
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'dates' => $thursdays
		];

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/distribution:doCreateCollection', $input)[0], 'témoin : la pose est refusée');
		$this->assertEquals(4, DistributionLib::getByAmap($eStructure)->count(), 'témoin : les quatre dates ne sont pas posées');

		$this->executePage('amap/distribution:doCreateCollection', $input);

		$this->assertEquals(4, DistributionLib::getByAmap($eStructure)->count(), 'l\'envoi rejoué pose deux fois les mêmes dates');

		// Deux envois préparés avant toute écriture : le second ne voit pas encore les jours du premier,
		// la création les relit sous le verrou de l'AMAP.
		[$periodStart, $periodEnd, $thursdays] = $this->period(8);
		$thursdays = array_slice($thursdays, 4);

		$fw = new \FailWatch();

		$cDateFirst = $this->prepare($eStructure, $eShop, $thursdays[0], end($thursdays), $thursdays);
		$cDateSecond = $this->prepare($eStructure, $eShop, $thursdays[0], end($thursdays), $thursdays);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		$this->assertEquals(4, DistributionLib::createCollection($eStructure, $cDateFirst)->count(), 'témoin : le premier envoi ne pose pas ses quatre dates');
		$this->assertEquals(0, DistributionLib::createCollection($eStructure, $cDateSecond)->count(), 'le second envoi pose les jours que le premier a posés depuis sa préparation');
		$this->assertEquals(8, DistributionLib::getByAmap($eStructure)->count(), 'une date est posée deux fois');

	}

	public function testProducersAreNotifiedOnlyWhenAsked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->catalog($eStructure, $eShop);

		$this->assertFalse(str_contains($this->seasonPanel($eStructure), 'name="notify"'), 'une AMAP sans producteur se voit proposer de les prévenir');

		$this->link($this->structureFirst);
		$this->link($this->structureSecond);

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="notify")(?=[^>]*checked)/', $this->seasonPanel($eStructure)), 'la case n\'est pas cochée d\'office');

		[$periodStart, $periodEnd, $thursdays] = $this->period(8);

		$input = [
			'amap' => $eStructure['id'],
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'dates' => array_slice($thursdays, 0, 4),
			'notify' => '0'
		];

		// En dev, un e-mail n'est remis qu'aux adresses de `MailSetting::$devSendOnly` : le nombre de
		// producteurs prévenus se lit sur l'adresse de retour, que l'écran dit.
		$this->assertEquals(NULL, $this->notified($this->executePageAction('amap/distribution:doCreateCollection', $input)), 'un producteur est prévenu sans que la case soit cochée');
		$this->assertEquals(4, DistributionLib::getByAmap($eStructure)->count(), 'témoin : les dates ne sont pas posées');

		$input['dates'] = array_slice($thursdays, 4);
		$input['notify'] = '1';

		$this->assertEquals('2', $this->notified($this->executePageAction('amap/distribution:doCreateCollection', $input)), 'chaque producteur actif n\'est pas prévenu');
		$this->assertEquals(8, DistributionLib::getByAmap($eStructure)->count(), 'témoin : les dates suivantes ne sont pas posées');

	}

	public function testMailLeadsToTheDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eProducer = $this->link($this->structureFirst);

		[, , $html] = MailUi::getDistributionCreatedMail($eStructure, $eProducer, '2026-10-01', '2027-03-25');

		$this->assertTrue(str_contains($html, ListUi::urlAmap($eProducer['producer'], $eProducer)), 'le corps ne mène pas aux distributions du producteur');

	}

	/** Ce que la page du panneau « Poser les dates » prépare. */
	private function panelData(\structure\Structure $eStructure): \stdClass {

		$action = $this->executePageAction('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le nombre de producteurs prévenus que porte l'adresse de retour de la pose, `NULL` sans. */
	private function notified(?\Action $action): ?string {

		[, $url] = $this->redirect($action);

		parse_str((string)parse_url((string)$url, PHP_URL_QUERY), $query);

		return $query['notified'] ?? NULL;

	}

	/** Un rattachement actif sous le compte producteur du décor. */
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
