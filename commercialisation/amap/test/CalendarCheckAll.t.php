<?php
namespace amap;

/**
 * « Tout cocher / Tout décocher » sur les calendriers qui cochent des dates : « Poser les dates » du
 * bureau et « Choisir les dates » d'un producteur (décidé le 2026-11-22). Les liens ne touchent que les
 * dates modifiables, et ne se montrent qu'à partir de deux (`shop\DateUi::hasCheckAll()`).
 *
 * Ce qui s'y prouve, sur la donnée que les deux calendriers comptent :
 * 1. « Poser les dates » compte dans `datesOpen` les jours libres, ni une date déjà posée ni une date
 *    dont les commandes sont fermées ;
 * 2. « Choisir les dates » compte dans `open` les dates que le bureau peut décocher, pas une date
 *    dont le producteur a annulé la livraison ;
 * 3. une seule date modifiable ne propose pas le geste, deux le proposent.
 *
 * Le `disabled` d'une date fermée est éprouvé par `shop/DateCollection`, et le geste lui-même dans
 * Chrome, `CheckboxField.check()` sautant les cases `disabled`.
 *
 * Décor : `DistributionFixtureTest`, deux jeudis posés pour « Poser les dates », huit jeudis tenus
 * par un producteur pour « Choisir les dates ».
 *
 * Lancement : dev/test package=amap file=CalendarCheckAll
 */
class CalendarCheckAllTest extends DistributionFixtureTest {

	public function testCreateCalendarCountsOnlyFreeDays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure, 2);

		$occupied = array_map(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'], array_values(iterator_to_array($cDistribution)));

		if($this->assertDecorPresent(count($occupied) === 2, 'deux jeudis posés') === FALSE) {
			return;
		}

		$free = [$this->weeksAfter($occupied[1], 1), $this->weeksAfter($occupied[1], 2)];

		$calendar = $this->createCalendar($eStructure, $occupied[0], $free[1]);

		$this->assertEquals(
			[$occupied, $free, TRUE],
			[$calendar['datesOccupied'], $calendar['datesOpen'], \shop\DateUi::hasCheckAll(count($calendar['datesOpen']))],
			'les deux dates posées sont comptées parmi celles que « Tout cocher » touche'
		);

		$calendar = $this->createCalendar($eStructure, $occupied[0], $free[0]);

		$this->assertEquals(
			[[$free[0]], FALSE],
			[$calendar['datesOpen'], \shop\DateUi::hasCheckAll(count($calendar['datesOpen']))],
			'un seul jour libre propose de tout cocher'
		);

		// La veille du premier jour libre après midi, ses commandes sont fermées (`configure()` : la veille à 12:00).
		$this->setClock(new \DateTimeImmutable($free[0])->modify('-1 day')->format('Y-m-d').' 13:00:00');

		$calendar = $this->createCalendar($eStructure, $free[0], $free[1]);

		$this->assertEquals(
			[[$free[0]], [$free[1]], FALSE],
			[$calendar['datesClosed'], $calendar['datesOpen'], \shop\DateUi::hasCheckAll(count($calendar['datesOpen']))],
			'la date aux commandes fermées est comptée parmi celles que « Tout cocher » touche'
		);

	}

	public function testHolderCalendarCountsOnlyUnlockedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->season($eStructure);

		$cDistribution = DistributionLib::getUpcomingByAmap($eStructure);

		if($this->assertDecorPresent($cDistribution->count() === 8, 'huit dates désignables') === FALSE) {
			return;
		}

		$eProducer = $this->link();

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$dates = array_map(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'], array_values(iterator_to_array($cDistribution)));

		// Une livraison que le producteur a annulée ne se décoche plus. Écrite sans `cancelDelivery()`
		// (dispense des tests) : seul son état compte ici, le geste est éprouvé par `DistributionHolderCancelTest`.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducer)
			->whereDistribution($cDistribution->first())
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$calendar = $this->holderCalendar($eProducer, $cDistribution, $dates[0], $dates[7]);

		$this->assertEquals(
			[8, DistributionHolder::CANCELED, 7, TRUE],
			[$calendar['total'], $calendar['months'][substr($dates[0], 0, 7)][$cDistribution->first()['id']]['lock'], $calendar['open'], \shop\DateUi::hasCheckAll($calendar['open'])],
			'la livraison annulée est comptée parmi celles que « Tout cocher » touche'
		);

		$calendar = $this->holderCalendar($eProducer, $cDistribution, $dates[0], $dates[1]);

		$this->assertEquals(
			[2, 1, FALSE],
			[$calendar['total'], $calendar['open'], \shop\DateUi::hasCheckAll($calendar['open'])],
			'une seule date modifiable propose de tout cocher'
		);

	}

	private function createCalendar(\structure\Structure $eStructure, string $periodStart, string $periodEnd): array {

		return DistributionLib::getCollectionCalendar(
			ConfigurationLib::readByStructure($eStructure),
			$this->shop($eStructure),
			DistributionLib::getCollectionPoints($eStructure),
			$periodStart,
			$periodEnd,
			Producer::W1,
			NULL
		);

	}

	private function holderCalendar(Producer $eProducer, \Collection $cDistribution, string $periodStart, string $periodEnd): array {
		return DistributionHolderLib::getHolderCalendar($eProducer, $cDistribution, NULL, $periodStart, $periodEnd, [], []);
	}

	private function weeksAfter(string $date, int $weeks): string {
		return new \DateTimeImmutable($date)->modify('+'.$weeks.' weeks')->format('Y-m-d');
	}

	/** Un rattachement actif de la structure productrice du décor, relu avec sa sélection. */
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

}
?>
