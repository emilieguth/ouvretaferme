<?php
namespace amap;

/**
 * Le rythme des dates d'un producteur : le bureau choisit « Une semaine sur deux » ou « Chaque mois »
 * sur une période, le calendrier coche les dates du rythme, et il garde les exceptions qu'il y pose.
 *
 * Ce qui s'y prouve :
 * 1. la période est toujours demandée, et ne passe pas un an ni ne finit avant de commencer ; le
 *    rythme se lit contre la liste du schéma, et un POST imbriqué est écarté avant le cast ;
 * 2. `getRhythmDates()` compte les semaines d'un lundi à l'autre depuis le début de la période, pour
 *    qu'une date avancée dans sa semaine garde son rang, et prend la première date de chaque mois
 *    compté depuis le début de la période, sans déborder d'un mois court, sur toutes les dates de
 *    l'AMAP, annulées comprises : une date que l'AMAP annule ne décale pas le rythme ;
 * 3. le calendrier du panneau coche les dates du rythme, garde une date décochée et une date en plus
 *    quand le rythme change, et sa route ne fait que lire ;
 * 4. l'enregistrement pose le rythme et ses dates, une date tenue hors de la période n'est pas
 *    touchée, et sans rythme la période ne s'enregistre pas ;
 * 5. la ligne d'une date de son rythme qu'il ne tient pas nomme le producteur, jusqu'au jour de la
 *    date compris ;
 * 6. les trois routes s'ouvrent au bureau et au producteur (décidé le 2026-11-20), jamais au vendeur
 *    de sa structure, et la réponse au producteur recharge son écran.
 *
 * Décor : `DistributionFixtureTest`, plus le rattachement que chaque méthode pose dans sa propre
 * transaction. L'horloge n'est pas figée : la liste désignable filtre sur `CURRENT_DATE` en base, et
 * la saison du décor part trente jours après le jour du lancement (`period()`).
 *
 * Lancement : dev/test package=amap file=ProducerDates
 */
class ProducerDatesTest extends DistributionFixtureTest {

	public function testThePeriodIsAlwaysAsked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link();

		$this->assertEquals('', $this->buildFail($eProducer, ['datesFrequency' => Producer::W2, 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2029-01-06']), 'deux ans tout juste passent');
		$this->assertEquals('', $this->buildFail($eProducer, ['datesFrequency' => '', 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2027-01-07']), 'sans rythme, une période d\'un jour passe');

		// Chaque cause a son refus, la première arrête les suivantes : une période vide n'est pas aussi
		// dite trop longue ou à l'envers.
		$this->assertEquals('amap\\Producer::datesEndAt.long', $this->buildFail($eProducer, ['datesFrequency' => Producer::W2, 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2029-01-07']), 'une période de plus de deux ans passe');
		$this->assertEquals('amap\\Producer::datesEndAt.order', $this->buildFail($eProducer, ['datesFrequency' => Producer::W2, 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2027-01-06']), 'une fin avant le début passe');
		$this->assertEquals('amap\\Producer::datesEndAt.period', $this->buildFail($eProducer, ['datesFrequency' => '', 'datesStartAt' => '', 'datesEndAt' => '']), 'une période vide passe, même sans rythme');

		// Le refus de la durée nomme la fin la plus lointaine, lue sur le début posé
		$this->assertEquals('2029-01-06', new Producer(['datesStartAt' => '2027-01-07'])->getDatesEndMax(), 'la fin la plus lointaine n\'est pas la veille du même jour, deux ans plus tard');

		$this->assertEquals('amap\\Producer::datesFrequency.check', $this->buildFail($eProducer, ['datesFrequency' => 'w9', 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2027-06-24']), 'un rythme hors de la liste passe');
		$this->assertEquals('amap\\Producer::datesFrequency.check', $this->buildFail($eProducer, ['datesFrequency' => [Producer::W2], 'datesStartAt' => '2027-01-07', 'datesEndAt' => '2027-06-24']), 'un rythme imbriqué atteint le cast');
		$this->assertEquals('amap\\Producer::datesStartAt.check', $this->buildFail($eProducer, ['datesFrequency' => Producer::W2, 'datesStartAt' => ['2027-01-07'], 'datesEndAt' => '2027-06-24']), 'un début imbriqué atteint le cast');
		$this->assertEquals('amap\\Producer::datesEndAt.check', $this->buildFail($eProducer, ['datesFrequency' => Producer::W2, 'datesStartAt' => '2027-01-07', 'datesEndAt' => ['2027-06-24']]), 'une fin imbriquée atteint le cast');

	}

	/**
	 * Sur des dates écrites ici : le jeudi 4 février 2027 est annulé par l'AMAP mais reste dans la
	 * liste, comme dans `DistributionLib::getDeliveryDatesByAmap()`.
	 */
	public function testTheRhythmFollowsTheCalendar(): void {

		$dates = ['2027-01-07', '2027-01-14', '2027-01-21', '2027-01-28', '2027-02-04', '2027-02-11', '2027-02-18', '2027-03-04', '2027-03-11'];

		$this->assertEquals(
			['2027-01-07', '2027-01-21', '2027-02-04', '2027-02-18', '2027-03-04'],
			DistributionHolderLib::getRhythmDates(Producer::W2, '2027-01-07', '2027-03-31', $dates),
			'une semaine sur deux se compte sur le calendrier : le 4 février garde son rang, et le 25 février absent ne décale pas le 4 mars'
		);

		$this->assertEquals(
			['2027-01-07', '2027-01-20', '2027-02-04'],
			DistributionHolderLib::getRhythmDates(Producer::W2, '2027-01-07', '2027-02-10', ['2027-01-07', '2027-01-14', '2027-01-20', '2027-01-28', '2027-02-04']),
			'le jeudi 21 janvier avancé au mercredi 20 garde son rang dans le rythme'
		);

		$this->assertEquals(
			['2027-01-14', '2027-02-11', '2027-03-11'],
			DistributionHolderLib::getRhythmDates(Producer::W4, '2027-01-14', '2027-03-31', $dates),
			'une semaine sur quatre part du début de la période, pas de la première date de l\'AMAP'
		);

		$this->assertEquals(
			['2027-01-07', '2027-02-04', '2027-03-04'],
			DistributionHolderLib::getRhythmDates(Producer::M1, '2027-01-01', '2027-03-31', $dates),
			'chaque mois prend sa première date, même annulée : le mois de février ne glisse pas au 11'
		);

		$this->assertEquals(
			['2027-01-21'],
			DistributionHolderLib::getRhythmDates(Producer::M1, '2027-01-15', '2027-02-10', $dates),
			'la période borne le rythme, et le mois part du 15 janvier : le 4 février est dans le même mois que le 21 janvier'
		);

		$rhythm = DistributionHolderLib::getRhythmDates(Producer::M1, '2026-11-26', '2027-03-24', $this->thursdays('2026-11-26', '2027-03-18'));

		$this->assertEquals(
			['2026-11-26', '2026-12-31', '2027-01-28', '2027-03-04'],
			$rhythm,
			'une période qui part le 26 novembre livre le 3 décembre, une semaine après sa première date'
		);

		// Le contrat ouvert sur ces dates se résume par leurs écarts (`ContractLib::getFrequency()`).
		$this->assertEquals(Producer::M1, ContractLib::getFrequency($rhythm), 'des dates à quatre ou cinq semaines d\'écart ne se lisent pas « une fois par mois »');

		// Des lundis : le 1er mars sépare un mois qui finit le 28 février d'un mois qui finirait le 3 mars,
		// et le 29 mars d'un mois compté depuis le 28 février plutôt que depuis le 31 janvier.
		$this->assertEquals(
			['2027-02-01', '2027-03-01', '2027-04-05', '2027-05-03'],
			DistributionHolderLib::getRhythmDates(Producer::M1, '2027-01-31', '2027-05-31', ['2027-02-01', '2027-02-08', '2027-02-15', '2027-02-22', '2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22', '2027-03-29', '2027-04-05', '2027-04-12', '2027-04-19', '2027-04-26', '2027-05-03', '2027-05-10']),
			'un mois ajouté au 31 janvier déborde sur mars, ou le mois suivant se compte depuis le 28 février'
		);

		// Le dernier jour d'un mois court ouvre le mois de la période : le 28 février en est la borne, et
		// le 30 mars reste dans le mois qu'il a ouvert.
		$this->assertEquals(
			['2027-01-31', '2027-02-28', '2027-03-31'],
			DistributionHolderLib::getRhythmDates(Producer::M1, '2027-01-31', '2027-04-30', ['2027-01-31', '2027-02-27', '2027-02-28', '2027-03-30', '2027-03-31']),
			'la borne d\'un mois court n\'est pas son dernier jour'
		);

	}

	/** Les jeudis de `$from` à `$to`, compris. */
	private function thursdays(string $from, string $to): array {

		$dates = [];

		for($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+7 days')) {
			$dates[] = $day->format('Y-m-d');
		}

		return $dates;

	}

	public function testTheCalendarKeepsTheBureauGestures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $cDistribution] = $this->scene();

		$eProducer = $this->link();
		$ids = $cDistribution->getIds();
		[$periodStart, $periodEnd] = $this->bounds($cDistribution);

		$calendar = DistributionHolderLib::getHolderCalendar($eProducer, $cDistribution, Producer::W2, $periodStart, $periodEnd, [(string)$ids[2]], [(string)$ids[3]]);

		$this->assertEquals(
			[$ids[0], $ids[3], $ids[4], $ids[6]],
			$this->checked($calendar),
			'une date sur deux, moins la troisième décochée, plus la quatrième en plus'
		);

		$this->assertEquals(4, $calendar['checked'], 'le compte du titre n\'est pas celui des cases cochées');

		$this->assertEquals(
			[$ids[3]],
			$this->checked(DistributionHolderLib::getHolderCalendar($eProducer, $cDistribution, NULL, $periodStart, $periodEnd, [(string)$ids[2]], [(string)$ids[3]])),
			'sans rythme, seule la date en plus reste cochée'
		);

		// Une période refusée ne rend que son erreur, placée sous le champ comme à l'envoi : le panneau
		// garde alors le calendrier affiché, et avec lui les gestes du bureau.
		$this->assertEquals(
			[
				[\FailAction::class, 'Producer::datesEndAt.order'],
				[\FailAction::class, 'Producer::datesFrequency.check']
			],
			[
				$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id'], 'datesFrequency' => Producer::W2, 'datesStartAt' => $periodEnd, 'datesEndAt' => $periodStart], 'GET'),
				$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id'], 'datesFrequency' => 'w9', 'datesStartAt' => $periodStart, 'datesEndAt' => $periodEnd], 'GET')
			],
			'la route du calendrier ne valide pas comme l\'enregistrement'
		);

		// La route que le panneau rappelle à chaque changement : elle rend le calendrier et n'écrit rien.
		$action = $this->executePageAction('amap/producer:getDatesCalendar', [
			'id' => $eProducer['id'],
			'datesFrequency' => Producer::W2,
			'datesStartAt' => $periodStart,
			'datesEndAt' => $periodEnd,
			'distributionsUnchecked' => [$ids[2]],
			'distributionsExtra' => [$ids[3]]
		], 'GET');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$ids[0], $ids[3], $ids[4], $ids[6]], $this->checked($data->calendar), 'la route ne rend pas le calendrier du Lib');

		$eProducerRead = $this->reload($eProducer);

		$this->assertEquals(
			[NULL, NULL, NULL, []],
			[$eProducerRead['datesFrequency'], $eProducerRead['datesStartAt'], $eProducerRead['datesEndAt'], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated())],
			'l\'aperçu du calendrier a écrit'
		);

	}

	public function testSavingSetsTheRhythmAndItsExceptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $cDistribution] = $this->scene();

		$eProducer = $this->link();
		$ids = $cDistribution->getIds();
		[$periodStart] = $this->bounds($cDistribution);

		// La dernière date est tenue avant que la période ne s'arrête à la septième : l'enregistrement
		// ne la voit pas, et ne la retire pas.
		$this->assertEquals([\ViewAction::class, NULL], $this->save($eProducer, '', $periodStart, $this->date($cDistribution, 7), [$ids[7]]), 'la date tenue d\'avance est refusée');

		$periodEnd = $this->date($cDistribution, 6);

		$this->assertEquals([\ViewAction::class, NULL], $this->save($eProducer, Producer::W2, $periodStart, $periodEnd, [$ids[0], $ids[3], $ids[4], $ids[6]]), 'le rythme est refusé');

		$eProducerRead = $this->reload($eProducer);

		$this->assertEquals(
			[Producer::W2, $periodStart, $periodEnd],
			[$eProducerRead['datesFrequency'], $eProducerRead['datesStartAt'], $eProducerRead['datesEndAt']],
			'le rythme et sa période ne sont pas enregistrés'
		);

		$this->assertEquals(
			[$ids[0], $ids[3], $ids[4], $ids[6], $ids[7]],
			$this->held($eProducer),
			'les dates cochées sont tenues, et la date hors de la période l\'est toujours'
		);

		$this->assertEquals([\ViewAction::class, NULL], $this->save($eProducer, '', $periodStart, $periodEnd, [$ids[1]]), 'l\'abandon du rythme est refusé');

		$eProducerRead = $this->reload($eProducer);

		$this->assertEquals(
			[NULL, NULL, NULL, [$ids[1], $ids[7]]],
			[$eProducerRead['datesFrequency'], $eProducerRead['datesStartAt'], $eProducerRead['datesEndAt'], $this->held($eProducer)],
			'sans rythme, la période s\'enregistre, ou les dates de la période ne suivent pas les cases'
		);

		$this->assertEquals(
			[\FailAction::class, 'Producer::datesEndAt.order'],
			$this->save($eProducer, Producer::W2, $periodEnd, $periodStart, [$ids[0]]),
			'une période qui finit avant de commencer est acceptée'
		);

		$this->assertEquals([$ids[1], $ids[7]], $this->held($eProducer), 'un refus a touché aux dates tenues');

	}

	public function testOffRhythmIsWatchedUntilTheDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructure, $cDistribution] = $this->scene();

		$eProducer = $this->link();
		$ids = $cDistribution->getIds();

		// La période part d'une semaine avant aujourd'hui : la date ramenée au jour même, puis à la veille,
		// reste dans le rythme, et seul son passage la retire.
		$periodStart = new \DateTimeImmutable(\Clock::date())->modify('-7 days')->format('Y-m-d');

		$this->assertEquals([\ViewAction::class, NULL], $this->save($eProducer, Producer::W1, $periodStart, $this->date($cDistribution, 7), array_slice($ids, 1)), 'le rythme est refusé');

		$this->redate($cDistribution[$ids[0]], \Clock::date());

		$this->assertEquals([$ids[0]], $this->watched($eStructure, $eProducer), 'la date du rythme qu\'il ne tient pas n\'est pas nommée le jour même');

		$this->backdate($this->getDistribution($ids[0]), 1);

		$this->assertEquals([], $this->watched($eStructure, $eProducer), 'une date passée est encore nommée');

	}

	public function testTheProducerSetsHisDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $cDistribution] = $this->scene();

		$eProducer = $this->link();
		[$periodStart, $periodEnd] = $this->bounds($cDistribution);

		$this->addSeller();

		$this->connect($this->userEmployee);

		// Le vendeur ne gère ni l'AMAP ni la ferme : le rattachement ne s'ouvre pas pour lui, il est introuvable.
		$this->assertEquals(
			array_fill(0, 3, \NotExistsAction::class),
			[
				$this->executePage('amap/producer:updateHolder', ['id' => $eProducer['id']], 'GET')[0],
				$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id'], 'datesFrequency' => Producer::W2, 'datesStartAt' => $periodStart, 'datesEndAt' => $periodEnd], 'GET')[0],
				$this->save($eProducer, Producer::W2, $periodStart, $periodEnd, [$cDistribution->first()['id']])[0]
			],
			'le vendeur de la structure ouvre une route des dates'
		);

		$this->connect(self::USER);

		$this->assertEquals([NULL, []], [$this->reload($eProducer)['datesFrequency'], $this->held($eProducer)], 'un refus a écrit');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[
				[\ViewAction::class, NULL],
				[\ViewAction::class, NULL],
				[\ReloadAction::class, NULL]
			],
			[
				$this->executePage('amap/producer:updateHolder', ['id' => $eProducer['id'], 'origin' => 'producer'], 'GET'),
				$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id'], 'datesFrequency' => Producer::W2, 'datesStartAt' => $periodStart, 'datesEndAt' => $periodEnd], 'GET'),
				$this->save($eProducer, Producer::W2, $periodStart, $periodEnd, [$cDistribution->first()['id']], 'producer')
			],
			'le producteur n\'ouvre pas le panneau de ses dates, ou son enregistrement ne recharge pas son écran'
		);

		$this->connect(self::USER);

		$this->assertEquals([Producer::W2, [$cDistribution->first()['id']]], [$this->reload($eProducer)['datesFrequency'], $this->held($eProducer)], 'les dates du producteur ne sont pas posées');

	}

	/** L'AMAP du décor, son calendrier réglé et une saison de huit jeudis, rendue désignable. */
	private function scene(): array {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->season($eStructure);

		return [$eStructure, DistributionLib::getUpcomingByAmap($eStructure)];

	}

	/** Un rattachement actif de la structure productrice du décor, relu avec sa sélection. */
	private function link(): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return $this->reload($eProducer);

	}

	private function reload(Producer $eProducer): Producer {

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Le refus que rend la construction de la période postée, ou '' si elle passe. */
	private function buildFail(Producer $eProducer, array $input): string {

		$fw = new \FailWatch();

		$eProducer->build(ProducerLib::getPropertiesDates(), $input);

		return $fw->ok() ? '' : (string)$fw->getLast();

	}

	/** Le geste du panneau, par l'adresse du produit, depuis l'écran que nomme `$origin`. */
	private function save(Producer $eProducer, string $frequency, string $periodStart, string $periodEnd, array $distributions, ?string $origin = NULL): array {

		return $this->executePage('amap/producer:doUpdateHolder', [
			'id' => $eProducer['id'],
			'datesFrequency' => $frequency,
			'datesStartAt' => $periodStart,
			'datesEndAt' => $periodEnd,
			'distributions' => $distributions
		] + ($origin === NULL ? [] : ['origin' => $origin]));

	}

	/** La première et la dernière date de la saison. */
	private function bounds(\Collection $cDistribution): array {
		return [$cDistribution->first()['shopDate']['deliveryDate'], $cDistribution->last()['shopDate']['deliveryDate']];
	}

	/** La date de livraison du rang `$rank` de la saison. */
	private function date(\Collection $cDistribution, int $rank): string {
		return $cDistribution[$cDistribution->getIds()[$rank]]['shopDate']['deliveryDate'];
	}

	/** Les distributions cochées du calendrier, dans son ordre. */
	private function checked(array $calendar): array {

		$checked = [];

		foreach($calendar['months'] as $days) {
			foreach($days as $distribution => $day) {
				if($day['isChecked']) {
					$checked[] = $distribution;
				}
			}
		}

		return $checked;

	}

	private function held(Producer $eProducer): array {

		$held = DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated());
		sort($held);

		return $held;

	}

	/** Les distributions dont la ligne nomme ce producteur, comme la page de l'AMAP les prépare. */
	private function watched(\structure\Structure $eStructure, Producer $eProducer): array {

		$cDistribution = DistributionLib::getByAmap($eStructure);

		DistributionHolderLib::fillDistributions($eStructure, $cDistribution);
		DistributionHolderLib::fillOffRhythm(ProducerLib::getByAmap($eStructure), $cDistribution);

		return array_values(array_filter(
			$cDistribution->getIds(),
			fn(int $distribution) => $cDistribution[$distribution]['cProducerOffRhythm']->offsetExists($eProducer['id'])
		));

	}

	private function getDistribution(int $id): Distribution {

		return Distribution::model()
			->select(Distribution::getSelection())
			->whereId($id)
			->get();

	}

}
?>
