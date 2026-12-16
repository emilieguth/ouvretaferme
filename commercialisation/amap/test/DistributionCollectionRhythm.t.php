<?php
namespace amap;

/**
 * Le rythme de « Poser les dates » (décidé le 2026-11-26) : un choix du panneau, jamais enregistré, qui
 * coche les dates de son rythme parmi chaque jour de distribution de la période.
 *
 * Ce qui s'y prouve, sur la donnée que la page prépare :
 * 1. le panneau s'ouvre sur le rythme des dates posées dans l'année qui finit à la dernière, chaque
 *    semaine quand il ne se lit pas ;
 * 2. le rythme se compte depuis la dernière date posée, par le calcul du producteur
 *    (`DistributionHolderLib::getRhythmDates()`), et « Aucun rythme » ne coche rien ;
 * 3. une date du rythme décochée à la main reste décochée, une date en plus reste cochée ;
 * 4. la route du calendrier refuse un rythme forgé.
 *
 * Décor : celui de `DistributionFixtureTest`, des jeudis posés par le test. L'heure est figée au lundi
 * 4 janvier 2027.
 *
 * Lancement : dev/test package=amap file=DistributionCollectionRhythm
 */
class DistributionCollectionRhythmTest extends DistributionFixtureTest {

	const CLOCK = '2027-01-04 10:00:00';

	public function testThePanelOpensOnTheRhythmOfThePosedDates(): void {

		$eStructure = $this->prepareAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->assertEquals(Producer::W1, DistributionLib::getCollectionFrequency($eStructure, NULL), 'sans date posée, le panneau s\'ouvre sur chaque semaine');

		$this->pose($eStructure, ['2027-02-04']);

		$this->assertEquals(Producer::W1, DistributionLib::getCollectionFrequency($eStructure, '2027-02-04'), 'une seule date, sans écart à lire, ouvre sur chaque semaine');

		$this->pose($eStructure, ['2027-02-11', '2027-02-18', '2027-02-25']);

		$this->assertEquals(Producer::W1, DistributionLib::getCollectionFrequency($eStructure, DistributionLib::getLastDate($eStructure)), 'quatre jeudis de suite ouvrent sur chaque semaine');

		// Plus d'un an après : seuls les jeudis un sur deux comptent. Lus avec les premiers, ni l'un ni
		// l'autre rythme n'aurait la majorité des écarts (`ContractLib::getFrequency()`).
		$this->pose($eStructure, ['2028-06-01', '2028-06-15', '2028-06-29', '2028-07-13']);

		$this->assertEquals(Producer::W2, DistributionLib::getCollectionFrequency($eStructure, DistributionLib::getLastDate($eStructure)), 'l\'année qui finit à la dernière date ouvre sur toutes les 2 semaines');

		$action = $this->executePageAction('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(Producer::W2, $data->calendar['frequency'], 'le panneau s\'ouvre sur ce rythme');

	}

	public function testTheRhythmChecksItsDatesFromTheLastDate(): void {

		$eStructure = $this->prepareAmap();

		if($eStructure->empty()) {
			return;
		}

		$last = '2027-02-04';

		$this->pose($eStructure, [$last]);

		$periodStart = DistributionLib::getCollectionStart($last);
		$periodEnd = DistributionLib::getCollectionEnd($periodStart);
		$thursdays = $this->thursdaysBetween($periodStart, $periodEnd);

		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, Producer::W1, $last);

		$this->assertEquals([52, $thursdays, Producer::W1], [count($thursdays), $calendar['datesChecked'], $calendar['frequency']], 'chaque semaine coche chaque jeudi de la période');

		$biweekly = array_values(array_filter($thursdays, fn(string $date) => intdiv(new \DateTimeImmutable($last)->diff(new \DateTimeImmutable($date))->days, 7) % 2 === 0));

		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, Producer::W2, $last);

		$this->assertEquals([26, '2027-02-18', $thursdays], [count($calendar['datesChecked']), $calendar['datesChecked'][0], $calendar['dates']], 'toutes les 2 semaines coche un jeudi sur deux, deux semaines après la dernière date, et garde chaque jeudi en case');
		$this->assertEquals($biweekly, $calendar['datesChecked'], 'et ce sont ceux qui suivent la cadence de la dernière date');

		// La première distribution de chaque mois qui suit celui de la dernière date, comme le producteur
		// (`DistributionHolderLib::getRhythmStart()`, « chaque mois » part d'un 1er).
		$monthly = [];

		foreach($thursdays as $date) {

			if($date >= '2027-03-01') {
				$monthly[substr($date, 0, 7)] ??= $date;
			}

		}

		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, Producer::M1, $last);

		$this->assertEquals([12, array_values($monthly)], [count($calendar['datesChecked']), $calendar['datesChecked']], 'chaque mois coche le premier jeudi de chaque mois après celui de la dernière date');

		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, NULL, $last);

		$this->assertEquals([[], $thursdays, NULL], [$calendar['datesChecked'], $calendar['dates'], $calendar['frequency']], 'aucun rythme ne coche rien et garde chaque jeudi en case');

		// Sans dernière date, le rythme part du début de la période.
		$calendar = $this->calendar($eStructure, '2027-02-12', '2027-03-31', Producer::W2, NULL);

		$this->assertEquals(['2027-02-18', '2027-03-04', '2027-03-18'], $calendar['datesChecked'], 'sans dernière date, toutes les 2 semaines part de la première de la période');

		// La période part après le premier jeudi de février : chaque mois compte février depuis le 18.
		$calendar = $this->calendar($eStructure, '2027-02-12', '2027-05-31', Producer::M1, NULL);

		$this->assertEquals(['2027-02-18', '2027-03-04', '2027-04-01', '2027-05-06'], $calendar['datesChecked'], 'sans dernière date, chaque mois coche la première date de chaque mois du calendrier');

	}

	/**
	 * Une période qui reprend après une pause part un jour de distribution, pas un lundi : ce jour reste
	 * du rythme quand il tombe dans la cadence de la dernière date.
	 */
	public function testAPeriodAfterAPauseKeepsItsFirstDate(): void {

		$eStructure = $this->prepareAmap();

		if($eStructure->empty()) {
			return;
		}

		$last = '2027-02-04';

		$this->pose($eStructure, [$last]);

		$first = fn(?string $frequency, string $periodStart) => $this->calendar($eStructure, $periodStart, '2027-06-30', $frequency, $last)['datesChecked'][0];

		$this->assertEquals('2027-03-11', $first(Producer::W1, '2027-03-11'), 'chaque semaine coche le jeudi où part la période');
		$this->assertEquals('2027-03-04', $first(Producer::W2, '2027-03-04'), 'toutes les 2 semaines coche le jeudi où part la période quand il est dans la cadence');
		$this->assertEquals('2027-03-18', $first(Producer::W2, '2027-03-11'), 'et le jeudi suivant de la cadence quand il n\'y est pas');
		$this->assertEquals('2027-04-01', $first(Producer::M1, '2027-03-04'), 'chaque mois part du mois qui suit le début de la période');

	}

	public function testAHandGestureSurvivesTheRhythm(): void {

		$eStructure = $this->prepareAmap();

		if($eStructure->empty()) {
			return;
		}

		$last = '2027-02-04';

		$this->pose($eStructure, [$last]);

		$periodStart = DistributionLib::getCollectionStart($last);
		$periodEnd = DistributionLib::getCollectionEnd($periodStart);

		// Le 18 février est du rythme toutes les 2 semaines, le 25 n'en est pas.
		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, Producer::W2, $last, ['2027-02-18'], ['2027-02-25']);

		$this->assertEquals(
			[FALSE, TRUE, TRUE, 26],
			[in_array('2027-02-18', $calendar['datesChecked'], TRUE), in_array('2027-02-25', $calendar['datesChecked'], TRUE), in_array('2027-03-04', $calendar['datesChecked'], TRUE), count($calendar['datesChecked'])],
			'la date du rythme décochée à la main le reste, la date en plus reste cochée, les autres suivent le rythme'
		);

		// Chaque semaine contient les deux : la date décochée le reste, l'autre est du rythme.
		$calendar = $this->calendar($eStructure, $periodStart, $periodEnd, Producer::W1, $last, ['2027-02-18'], []);

		$this->assertEquals([FALSE, 51], [in_array('2027-02-18', $calendar['datesChecked'], TRUE), count($calendar['datesChecked'])], 'un autre rythme garde la date décochée à la main');

	}

	public function testTheRouteRefusesAForgedRhythm(): void {

		$eStructure = $this->prepareAmap();

		if($eStructure->empty()) {
			return;
		}

		$preview = fn(mixed $frequency) => $this->executePage('amap/distribution:getCollectionCalendar', ['amap' => $eStructure['id'], 'periodStart' => '2027-02-05', 'periodEnd' => '2027-06-30', 'datesFrequency' => $frequency], 'GET');

		$this->assertEquals([\ViewAction::class, NULL], $preview(Producer::M1), 'témoin : un rythme de la liste est accepté');
		$this->assertEquals([\ViewAction::class, NULL], $preview(''), 'témoin : « Aucun rythme » est accepté');
		$this->assertEquals([\FailAction::class, 'Producer::datesFrequency.check'], $preview('w9'), 'un rythme hors de la liste est refusé');
		$this->assertEquals([\FailAction::class, 'Producer::datesFrequency.check'], $preview([Producer::W2]), 'un tableau est refusé');

	}

	/** L'AMAP du décor, réglée au jeudi avec un point et un catalogue, sans aucune date posée ; vide sans décor. */
	private function prepareAmap(): \structure\Structure {

		if($this->assertFixtures() === FALSE) {
			return new \structure\Structure();
		}

		$this->setClock(self::CLOCK);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->catalog($eStructure, $eShop);

		if($this->assertDecorPresent(DistributionLib::getLastDate($eStructure) === NULL, 'une AMAP du décor sans date posée') === FALSE) {
			return new \structure\Structure();
		}

		return $eStructure;

	}

	/** Les jeudis `$dates`, posés comme « Poser les dates » les pose. */
	private function pose(\structure\Structure $eStructure, array $dates): void {

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $this->shop($eStructure), min($dates), max($dates), $dates);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		DistributionLib::createCollection($eStructure, $cDate);

	}

	private function calendar(\structure\Structure $eStructure, string $periodStart, string $periodEnd, ?string $frequency, ?string $last, array $datesUnchecked = [], array $datesExtra = []): array {

		return DistributionLib::getCollectionCalendar(
			ConfigurationLib::readByStructure($eStructure),
			$this->shop($eStructure),
			DistributionLib::getCollectionPoints($eStructure),
			$periodStart,
			$periodEnd,
			$frequency,
			$last,
			$datesUnchecked,
			$datesExtra
		);

	}

}
?>
