<?php
namespace amap;

/**
 * Les dates du producteur sans saison (décidé le 2026-11-21, plus de saison) : un seul calendrier, les
 * distributions que l'AMAP ajoute après les siennes, et le panneau qui s'ouvre sur elles.
 *
 * Ce qui s'y prouve :
 * 1. le calendrier de l'écran garde le mois où la seule distribution de l'AMAP est annulée, et
 *    perd celui où l'AMAP n'en a aucune ;
 * 2. les dates ajoutées sont celles d'après sa dernière ligne, et le panneau ouvert sur la première
 *    garde le départ et la cadence d'un rythme toutes les deux semaines : ses dates du rythme
 *    s'ouvrent cochées, l'exception d'avant reste décochée, et le titre du calendrier compte les
 *    dates qu'il montre et celles qui sont cochées ;
 * 3. un jour qui n'est pas la première date ajoutée, désignable ou non, ne change rien au panneau ;
 * 4. sa dernière ligne compte quel qu'en soit l'état : annulée, reportée, proposée ou refusée, la date
 *    qu'elle porte n'est pas une date ajoutée ;
 * 5. quand l'an de la période ne couvre plus les dates ajoutées, le départ se déplace sur la
 *    cadence : une date du rythme gagnée avant elles et qu'il ne tient pas s'ouvre décochée, une date
 *    tenue hors du rythme reste en plus, et l'enregistrement ne touche pas à ses dates d'avant ;
 * 6. quand aucun départ de la cadence ne couvre la dernière date ajoutée, le départ s'arrête au
 *    dernier de la cadence avant la première, sans changer de rang ;
 * 7. un départ enregistré après la première date ajoutée revient sur la cadence au départ qui la
 *    précède, et la fin s'arrête un an après lui ;
 * 8. une fin enregistrée au-delà de la dernière distribution n'est pas raccourcie ;
 * 9. une période enregistrée passée garde sa cadence ;
 * 10. sans distribution à venir dans l'AMAP, ni l'écran de l'AMAP ni ses contrats n'offrent de
 *    choisir les dates ;
 * 11. le panneau compte les dates qu'il livre après la fin de la période, aucune, une puis
 *    plusieurs, sans celle dont il a annulé la livraison, et dit si elle s'arrête parce qu'elle couvre
 *    un an, à l'ouverture comme au calendrier redemandé sur une période plus courte.
 *
 * Aucune assertion sur un libellé : les états se lisent sur ce que les pages préparent. Le refus des
 * trois routes du panneau est dans `DistributionHolderTest`.
 *
 * Décor : `DistributionFixtureTest`, l'horloge figée un mardi pour que les jeudis tombent aux mêmes
 * rangs à chaque lancement (la cadence se compte depuis le lundi 31 août 2026).
 *
 * Lancement : dev/test package=amap file=ProducerDatesLinear
 */
class ProducerDatesLinearTest extends DistributionFixtureTest {

	const TODAY = '2026-09-01 10:00:00';

	public function testOneCalendarKeepsTheMonthOfACanceledDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();

		$this->addDates($eStructure, '2026-09-03', '2026-09-10');
		$this->addDates($eStructure, '2026-11-05', '2026-11-05');
		$this->addDates($eStructure, '2026-12-03', '2026-12-03');

		$ids = $this->ids($eStructure);

		$eProducer = $this->link();
		$this->hold($eProducer, ...array_values($ids));

		$cDistributionCanceled = DistributionLib::getByIds([$ids['2026-11-05']]);
		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$this->connect($this->userProducer);

		$this->assertEquals(
			['2026-09', '2026-11', '2026-12'],
			array_column($this->producerScreen($eProducer)->months, 'month'),
			'le calendrier perd le mois de la date annulée, ou garde un mois où l\'AMAP n\'a aucune distribution'
		);

	}

	public function testAddedDatesKeepTheStartAndTheCadence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		// Toutes les deux semaines, sauf le 15 octobre : une exception qu'il a voulue.
		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2026-10-29', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-29']);

		$this->connect(self::USER);
		$this->addDates($eStructure, '2026-11-05', '2026-12-31');
		$ids = $this->ids($eStructure);

		$this->connect($this->userProducer);

		$this->assertEquals(
			$this->between($ids, '2026-11-05', '2026-12-31'),
			array_values($this->producerScreen($eProducer)->cDistributionAdded->getIds()),
			'les dates ajoutées ne sont pas celles d\'après sa dernière ligne'
		);

		$calendar = $this->calendar($eProducer, '2026-11-05');

		$this->assertEquals(
			[
				['2026-09-03', '2026-12-31'],
				['2026-10-15' => FALSE, '2026-10-29' => TRUE, '2026-11-05' => FALSE, '2026-11-12' => TRUE, '2026-11-19' => FALSE, '2026-11-26' => TRUE, '2026-12-10' => TRUE, '2026-12-24' => TRUE]
			],
			[
				[$calendar['periodStart'], $calendar['periodEnd']],
				array_intersect_key($this->checked($calendar), array_flip(['2026-10-15', '2026-10-29', '2026-11-05', '2026-11-12', '2026-11-19', '2026-11-26', '2026-12-10', '2026-12-24']))
			],
			'ouvert sur les dates ajoutées, le panneau déplace le départ, perd la cadence, ou rouvre l\'exception'
		);

		$this->assertEquals(
			[count($this->checked($calendar)), count(array_filter($this->checked($calendar)))],
			[$calendar['total'], $calendar['checked']],
			'le compte du panneau ne dit pas combien de dates il montre, ou combien sont cochées'
		);

	}

	public function testADayOtherThanTheFirstAddedDateIsIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2026-10-29', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-29']);

		$this->connect(self::USER);
		$this->addDates($eStructure, '2026-11-05', '2026-12-31');

		$this->connect($this->userProducer);

		// Le 8 octobre est désignable mais avant sa dernière ligne, le 6 novembre n'est pas une date :
		// le panneau s'ouvre comme sans eux, sur la période enregistrée.
		foreach(['2026-10-08', '2026-11-06'] as $from) {

			$calendar = $this->calendar($eProducer, $from);

			$this->assertEquals(
				['2026-09-03', '2026-10-29', FALSE],
				[$calendar['periodStart'], $calendar['periodEnd'], $this->checked($calendar)['2026-10-15']],
				'un jour qui n\'est pas la première date ajoutée ('.$from.') change le panneau'
			);

		}

	}

	public function testHisLastLineCountsWhateverItsState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();
		$ids = $this->ids($eStructure);

		$this->hold($eProducer, ...$this->between($ids, '2026-09-03', '2026-10-29'));

		$this->addDates($eStructure, '2026-11-05', '2026-11-26');
		$ids = $this->ids($eStructure);

		$this->connect($this->userProducer);

		// Sa ligne du 29 octobre passe par chaque état autre qu'active. Posé sans le geste qui y mène :
		// le décor veut seulement l'état de la ligne, la distribution restant active pour l'AMAP.
		foreach([DistributionHolder::CANCELED, DistributionHolder::POSTPONED, DistributionHolder::PROPOSED, DistributionHolder::REFUSED] as $status) {

			DistributionHolder::model()
				->whereProducer($eProducer)
				->whereDistribution($ids['2026-10-29'])
				->update(['status' => $status]);

			$this->assertEquals(
				$this->between($ids, '2026-11-05', '2026-11-26'),
				array_values($this->producerScreen($eProducer)->cDistributionAdded->getIds()),
				'une dernière ligne '.$status.' ne compte plus comme sa dernière date'
			);

		}

	}

	public function testTheStartMovesOnTheCadenceWhenTheYearDoesNotReach(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-11-19');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2026-10-29', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-15', '2026-10-29']);

		$this->connect(self::USER);

		// Le 19 novembre, hors du rythme et après la période : une date en plus, que le produit lui donne
		// par un report ou une proposition du bureau. Posée sans `build()`, qui jugerait un formulaire :
		// le décor veut seulement la ligne, sur cette seule date.
		$ids = $this->ids($eStructure);
		$cDistributionExtra = DistributionLib::getByIds([$ids['2026-11-19']]);
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionExtra, $cDistributionExtra);

		$this->addDates($eStructure, '2028-08-03', '2028-10-26');
		$ids = $this->ids($eStructure);

		$this->connect($this->userProducer);

		// Les deux ans du 3 septembre 2026 s'arrêtent le 2 septembre 2028, avant la dernière date : le
		// départ va au premier lundi de la cadence dont les deux ans la couvrent, le 9 novembre 2026, au
		// même rang que le 31 août.
		$calendar = $this->calendar($eProducer, '2028-08-03');
		$checked = $this->checked($calendar);

		$this->assertEquals(
			[
				['2026-11-09', '2028-10-26'],
				['2026-11-12' => FALSE, '2026-11-19' => TRUE, '2028-08-03' => TRUE, '2028-08-10' => FALSE, '2028-08-17' => TRUE]
			],
			[
				[$calendar['periodStart'], $calendar['periodEnd']],
				array_intersect_key($checked, array_flip(['2026-11-12', '2026-11-19', '2028-08-03', '2028-08-10', '2028-08-17']))
			],
			'le départ ne se déplace pas sur la cadence, ou une date gagnée avant les ajoutées s\'ouvre cochée, ou la date en plus se perd'
		);

		$before = $this->held($eProducer);

		$this->saveCalendar($eProducer, $ids, $calendar);

		$this->assertEquals(
			$this->between($ids, '2026-09-03', '2026-10-29', $before),
			$this->between($ids, '2026-09-03', '2026-10-29', $this->held($eProducer)),
			'l\'enregistrement touche à ses dates d\'avant le départ'
		);

	}

	public function testTheStartStopsAtTheCadenceBeforeTheFirstAddedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2026-10-29', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-15', '2026-10-29']);

		// Plus de deux ans de dates ajoutées, la première une semaine hors du rythme : aucun départ de la
		// cadence ne couvre la dernière, et le départ s'arrête au lundi de la cadence qui précède la
		// première, le 30 août 2027, au lieu de partir d'elle et de changer de rang.
		$this->connect(self::USER);
		$this->addDates($eStructure, '2027-09-09', '2029-03-29');
		$this->addDates($eStructure, '2029-04-05', '2029-09-13');

		$this->connect($this->userProducer);

		$calendar = $this->calendar($eProducer, '2027-09-09');

		$this->assertEquals(
			[
				['2027-08-30', '2029-08-29'],
				['2027-09-09' => FALSE, '2027-09-16' => TRUE]
			],
			[
				[$calendar['periodStart'], $calendar['periodEnd']],
				array_intersect_key($this->checked($calendar), array_flip(['2027-09-09', '2027-09-16']))
			],
			'le départ passe la cadence qui précède la première date ajoutée, ou change le rang du rythme'
		);

	}

	public function testARecordedStartAfterTheAddedDatesMovesBackOnTheCadence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-09-03');

		$eProducer = $this->link();

		$this->hold($eProducer, $this->ids($eStructure)['2026-09-03']);

		// Un rythme enregistré sur 2027, dont le bureau a depuis retiré les dates : posé sans le
		// panneau, qui ne l'enregistre plus sans elles.
		Producer::model()->update($eProducer, [
			'datesFrequency' => Producer::W2,
			'datesStartAt' => '2027-01-07',
			'datesEndAt' => '2028-12-28'
		]);

		$this->addDates($eStructure, '2026-11-05', '2027-03-25');

		$this->connect($this->userProducer);

		// Le départ revient au lundi de la cadence qui précède le 5 novembre, au même rang que le
		// 4 janvier 2027 ; la fin enregistrée, à plus de deux ans de lui, s'arrête deux ans après.
		$calendar = $this->calendar($eProducer, '2026-11-05');

		$this->assertEquals(
			[
				['2026-10-26', '2028-10-25'],
				['2026-11-05' => FALSE, '2026-11-12' => TRUE, '2027-01-07' => TRUE, '2027-03-18' => TRUE, '2027-03-25' => FALSE]
			],
			[
				[$calendar['periodStart'], $calendar['periodEnd']],
				array_intersect_key($this->checked($calendar), array_flip(['2026-11-05', '2026-11-12', '2027-01-07', '2027-03-18', '2027-03-25']))
			],
			'un départ enregistré après les dates ajoutées reste en place, quitte la cadence, ou la période ne les montre pas'
		);

	}

	public function testARecordedEndBeyondTheLastDateIsKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2027-06-24', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-15', '2026-10-29']);

		$this->connect(self::USER);
		$this->addDates($eStructure, '2026-11-05', '2026-12-31');

		$this->connect($this->userProducer);

		$calendar = $this->calendar($eProducer, '2026-11-05');

		$this->assertEquals(['2026-09-03', '2027-06-24'], [$calendar['periodStart'], $calendar['periodEnd']], 'la fin enregistrée est raccourcie à la dernière distribution');

	}

	public function testAPastPeriodKeepsItsCadence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-10-29');

		$eProducer = $this->link();

		$this->connect($this->userProducer);

		$this->saveRhythm($eProducer, $this->ids($eStructure), '2026-09-03', '2026-10-29', ['2026-09-03', '2026-09-17', '2026-10-01', '2026-10-15', '2026-10-29']);

		$this->setClock('2026-12-01 10:00:00');
		$this->connect(self::USER);
		$this->addDates($eStructure, '2026-12-03', '2027-01-28');

		$this->connect($this->userProducer);

		$this->assertEquals(
			['2026-12-03' => FALSE, '2026-12-10' => TRUE, '2026-12-17' => FALSE, '2026-12-24' => TRUE],
			array_intersect_key($this->checked($this->calendar($eProducer, '2026-12-03')), array_flip(['2026-12-03', '2026-12-10', '2026-12-17', '2026-12-24'])),
			'la période passée perd sa cadence quand le panneau s\'ouvre sur les dates ajoutées'
		);

	}

	/**
	 * Sans rythme, le panneau s'ouvre de la première date désignable à la dernière, dans les deux ans
	 * qu'admet une période (`shop\DateLib::PERIOD_YEARS`) : il les montre toutes quand elles y tiennent,
	 * et s'arrête la veille du même jour, deux ans plus tard, quand elles vont au-delà.
	 */
	public function testThePeriodStopsAtTwoYears(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		// Du 3 septembre 2026 au 21 octobre 2027 : plus d'un an, moins de deux.
		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2027-10-21');

		$eProducer = $this->link();

		$this->connect($this->userProducer);
		$calendar = $this->calendar($eProducer);
		$this->connect(self::USER);

		$this->assertEquals(['2026-09-03', '2027-10-21'], [$calendar['periodStart'], $calendar['periodEnd']], 'le panneau ne montre pas toutes les dates de plus d\'un an');

		// Jusqu'au 19 octobre 2028 : au-delà des deux ans, qui finissent le 2 septembre 2028.
		$this->addDates($eStructure, '2027-10-28', '2028-10-19');

		$this->connect($this->userProducer);
		$calendar = $this->calendar($eProducer);

		$this->assertEquals(['2026-09-03', '2028-09-02'], [$calendar['periodStart'], $calendar['periodEnd']], 'le panneau ne s\'arrête pas à deux ans');
		$this->assertEquals('2028-08-31', array_key_last($this->checked($calendar)), 'le calendrier montre une date au-delà de la période');

	}

	public function testNothingToChooseWithoutUpcomingDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::TODAY);
		$this->connect(self::USER);

		$eStructure = $this->ground();
		$this->addDates($eStructure, '2026-09-03', '2026-09-10');

		$eProducer = $this->link();
		$this->hold($eProducer, ...array_values($this->ids($eStructure)));

		$this->cancelAll(DistributionLib::getByAmap($eStructure));

		$this->connect($this->userProducer);

		$data = $this->producerScreen($eProducer);
		$dataContracts = $this->page('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats');

		$this->assertEquals(
			[0, FALSE, FALSE],
			[$data->eProducer['distributionsDesignable'], $data->eProducer->assertUpdateDates(), $dataContracts->eProducer->assertUpdateDates()],
			'sans distribution à venir, l\'écran de l\'AMAP ou ses contrats offrent de choisir les dates'
		);

	}

	/** L'AMAP du décor, son calendrier réglé, sa boutique, son point et un contrat ouvert. */
	private function ground(): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->point($eStructure);
		$this->catalog($eStructure, $eShop);

		return $eStructure;

	}

	/** Les jeudis entre deux bornes posés par le bureau, comme « Ajouter des distributions ». */
	private function addDates(\structure\Structure $eStructure, string $from, string $to): void {

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $this->shop($eStructure), $from, $to, $this->thursdaysBetween($from, $to));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		DistributionLib::createCollection($eStructure, $cDate);

	}

	/** @return array<string, int> les distributions de l'AMAP, par jour */
	private function ids(\structure\Structure $eStructure): array {

		$ids = [];

		foreach(DistributionLib::getByAmap($eStructure) as $eDistribution) {
			$ids[$eDistribution['shopDate']['deliveryDate']] = $eDistribution['id'];
		}

		return $ids;

	}

	/** Les identifiants de `$ids` entre deux jours, bornés à `$among` quand il est passé. */
	private function between(array $ids, string $from, string $to, ?array $among = NULL): array {

		$between = [];

		foreach($ids as $date => $id) {
			if($date >= $from and $date <= $to and ($among === NULL or in_array($id, $among, TRUE))) {
				$between[] = $id;
			}
		}

		return $between;

	}

	/** Le rattachement de la première structure du décor à l'AMAP, qu'elle gère. */
	private function link(): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/**
	 * Des dates tenues sans rythme. Posées sans `build()`, qui jugerait le formulaire du panneau : le
	 * décor veut seulement les lignes.
	 */
	private function hold(Producer $eProducer, int ...$distributions): void {

		$cDistribution = DistributionLib::getByIds($distributions);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

	}

	/** Le rythme toutes les deux semaines enregistré par le panneau, avec les jours cochés. */
	private function saveRhythm(Producer $eProducer, array $ids, string $start, string $end, array $dates): void {

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/producer:doUpdateHolder', [
				'id' => $eProducer['id'],
				'origin' => 'producer',
				'datesFrequency' => Producer::W2,
				'datesStartAt' => $start,
				'datesEndAt' => $end,
				'distributions' => array_map(fn(string $date) => $ids[$date], $dates)
			]),
			'témoin : le rythme ne s\'enregistre pas'
		);

	}

	/** Le panneau enregistré tel qu'il s'est ouvert, ses cases cochées comprises. */
	private function saveCalendar(Producer $eProducer, array $ids, array $calendar): void {

		$checked = array_keys(array_filter($this->checked($calendar)));

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/producer:doUpdateHolder', [
				'id' => $eProducer['id'],
				'origin' => 'producer',
				'datesFrequency' => Producer::W2,
				'datesStartAt' => $calendar['periodStart'],
				'datesEndAt' => $calendar['periodEnd'],
				'distributions' => array_map(fn(string $date) => $ids[$date], $checked)
			]),
			'témoin : le panneau ne s\'enregistre pas tel qu\'il s\'est ouvert'
		);

	}

	/** Le calendrier du panneau tel que la route l'ouvre, sur `$from` quand il est passé. */
	private function calendar(Producer $eProducer, ?string $from = NULL): array {

		return $this->page('amap/producer:updateHolder', ['id' => $eProducer['id'], 'origin' => 'producer'] + ($from === NULL ? [] : ['from' => $from]))->calendar;

	}

	/** @return array<string, bool> chaque jour du calendrier du panneau, coché ou non */
	private function checked(array $calendar): array {

		$checked = [];

		foreach($calendar['months'] as $month => $days) {
			foreach($days as $day) {
				$checked[$month.'-'.sprintf('%02d', $day['day'])] = $day['isChecked'];
			}
		}

		return $checked;

	}

	private function held(Producer $eProducer): array {

		$held = DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated());
		sort($held);

		return $held;

	}

	/** Ce que la page de l'AMAP côté producteur prépare, sans la vue. */
	private function producerScreen(Producer $eProducer): \stdClass {
		return $this->page('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id']);
	}

	/**
	 * Ce qu'une page prépare pour sa vue. La liste des AMAP de la structure est mémoïsée par processus
	 * (`ProducerLib::getMemorizedByProducer()`) : sans l'oublier, la page relirait le rattachement d'avant.
	 */
	private function page(string $path, array $input = []): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction($path, $input, 'GET');

		return new \ReflectionProperty(get_class($action), 'data')->getValue($action);

	}

}
?>
