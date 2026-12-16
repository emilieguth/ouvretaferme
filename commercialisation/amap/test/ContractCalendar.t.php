<?php
namespace amap;

/**
 * Le calendrier de la seconde marche du tunnel d'ouverture d'un contrat, dans la forme de « Choisir
 * les dates » (planche `amap-dates-par-contrat`, validée le 2026-11-28).
 *
 * Ce qui s'y prouve :
 * 1. `ContractLib::getHeldCalendar()` ne rend que les dates tenues de la période, rangées par mois,
 *    toutes cochées sous « Chaque semaine », sur les trois saisons de la planche du calendrier :
 *    47 jeudis, 4 dates, dates sautées ;
 * 2. « Toutes les 2 semaines » coche une date sur deux depuis la première date tenue de la période,
 *    et non depuis la première de la saison ;
 * 3. une date du rythme décochée à la main reste décochée, une date cochée en plus reste cochée, et
 *    « Aucun rythme » ne coche que les dates en plus ;
 * 4. la marche, des deux côtés, dit où rejouer le calendrier, et le rejeu suit la période et le rythme
 *    passés dans l'adresse, ne garde des cases que les dates tenues, ignore un rythme inconnu, avec la
 *    porte de la marche.
 *
 * Les trois premiers points se jouent en mémoire, sans décor : la collection est celle que
 * `DistributionHolderLib::getUpcomingByProducer()` rend, triée sur la date de livraison.
 *
 * Lancement : dev/test package=amap file=ContractCalendar
 */
class ContractCalendarTest extends SubscriptionFixtureTest {

	/** Les 47 jeudis que le producteur 6649 tient dans l'AMAP 6520, relevés pour la planche. */
	private function thursdays(): array {

		$dates = [];

		for($date = new \DateTimeImmutable('2026-10-15'); $date <= new \DateTimeImmutable('2027-09-02'); $date = $date->modify('+7 days')) {
			$dates[] = $date->format('Y-m-d');
		}

		return $dates;

	}

	/** Les dates tenues, chacune avec un identifiant tiré de son jour, que le calendrier poste. */
	private function held(array $dates): \Collection {

		$cDistribution = new \Collection();

		foreach($dates as $date) {
			$cDistribution[] = new Distribution([
				'id' => $this->idOf($date),
				'shopDate' => new \shop\Date(['deliveryDate' => $date])
			]);
		}

		return $cDistribution;

	}

	private function idOf(string $date): int {
		return (int)str_replace('-', '', $date);
	}

	/** Le calendrier sur la période que la marche propose, de la première à la dernière date tenue. */
	private function calendar(array $dates, ?string $startAt = NULL, ?string $endAt = NULL, ?string $frequency = Producer::W1, array $unchecked = [], array $extra = []): array {

		$eContract = new Contract([
			'startAt' => $startAt ?? $dates[0],
			'endAt' => $endAt ?? $dates[count($dates) - 1]
		]);

		return ContractLib::getHeldCalendar($eContract, $this->held($dates), $frequency, array_map($this->idOf(...), $unchecked), array_map($this->idOf(...), $extra));

	}

	/** Les jours montrés, en `Y-m-d`, cochés seulement avec `$checked`. */
	private function days(array $calendar, bool $checked = FALSE): array {

		$days = [];

		foreach($calendar['months'] as $month => $distributions) {
			foreach($distributions as $distribution) {
				if($checked === FALSE or $distribution['isChecked']) {
					$days[] = $month.'-'.sprintf('%02d', $distribution['day']);
				}
			}
		}

		return $days;

	}

	public function testTheSeasonOfFortySevenThursdays(): void {

		$dates = $this->thursdays();

		$this->assertEquals(47, count($dates), 'la saison de la planche ne compte pas 47 jeudis');

		$calendar = $this->calendar($dates);

		$this->assertEquals(
			['2026-10', '2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06', '2027-07', '2027-08', '2027-09'],
			array_keys($calendar['months']),
			'un bloc par mois, d\'octobre 2026 à septembre 2027'
		);

		$this->assertEquals($dates, $this->days($calendar, checked: TRUE), 'chaque semaine ne coche pas les 47 jeudis');
		$this->assertEquals([47, 47, 47], [$calendar['total'], $calendar['checked'], $calendar['open']], 'les comptes du calendrier');

	}

	public function testFourDatesAndSkippedDates(): void {

		$dates = ['2026-10-15', '2026-11-19', '2026-12-17', '2027-01-21'];

		$this->assertEquals($dates, $this->days($this->calendar($dates), checked: TRUE), 'les quatre dates ne sont pas cochées');

		$skipped = ['2026-12-24', '2026-12-31', '2027-08-05', '2027-08-12', '2027-08-19'];
		$dates = array_values(array_diff($this->thursdays(), $skipped));

		$calendar = $this->calendar($dates);

		$this->assertEquals([42, 42], [$calendar['total'], $calendar['checked']], 'la saison à trous ne compte pas 42 dates');
		$this->assertEquals([], array_intersect($skipped, $this->days($calendar)), 'un jeudi sauté est montré');

	}

	public function testThePeriodThatCutsTheSeason(): void {

		$dates = $this->thursdays();

		// Les deux bornes tombent sur des jeudis tenus : elles sont incluses.
		$calendar = $this->calendar($dates, '2026-11-05', '2027-06-24');

		$out = ['2026-10-15', '2026-10-22', '2026-10-29', '2027-07-01', '2027-07-08', '2027-07-15', '2027-07-22', '2027-07-29', '2027-08-05', '2027-08-12', '2027-08-19', '2027-08-26', '2027-09-02'];

		$this->assertEquals(array_values(array_diff($dates, $out)), $this->days($calendar), 'le calendrier ne montre pas les seules dates de la période');

		// Une période qui ne recouvre rien ne montre rien.
		$calendar = $this->calendar($dates, '2027-09-03', '2027-09-30');

		$this->assertEquals([[], 0], [$calendar['months'], $calendar['total']], 'une période après la saison montre une date');

	}

	public function testTheRhythmStartsAtTheFirstHeldDateOfThePeriod(): void {

		$dates = $this->thursdays();

		$calendar = $this->calendar($dates, frequency: Producer::W2);

		$this->assertEquals(24, $calendar['checked'], 'toutes les 2 semaines ne coche pas 24 des 47 jeudis');
		$this->assertEquals(['2026-10-15', '2026-10-29'], array_slice($this->days($calendar, checked: TRUE), 0, 2), 'le rythme ne part pas de la première date');

		// La période part du mardi 20 octobre, un jour sans distribution : le rythme part du jeudi qui suit.
		$calendar = $this->calendar($dates, '2026-10-20', NULL, Producer::W2);

		$this->assertEquals(['2026-10-22', '2026-11-05'], array_slice($this->days($calendar, checked: TRUE), 0, 2), 'le rythme ne part pas de la première date tenue de la période');

	}

	public function testTheHandChecksAreKept(): void {

		$dates = $this->thursdays();

		$calendar = $this->calendar($dates, frequency: Producer::W2, unchecked: ['2026-10-15'], extra: ['2026-10-22']);

		$this->assertEquals(['2026-10-22', '2026-10-29'], array_slice($this->days($calendar, checked: TRUE), 0, 2), 'une case touchée à la main ne garde pas son geste');
		$this->assertEquals(24, $calendar['checked'], 'une date décochée et une date en plus changent le compte');

		$calendar = $this->calendar($dates, frequency: NULL, extra: ['2026-10-22', '2027-01-07']);

		$this->assertEquals(['2026-10-22', '2027-01-07'], $this->days($calendar, checked: TRUE), 'sans rythme, une date autre que les dates en plus est cochée');

	}

	public function testTheStepCarriesTheCalendarOnBothSides(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$eProducer = $this->producer($eContract);

		$sides = [
			Contract::PRODUCER => [$this->userProducer, 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/creer', '/ferme/{id}/amap/{amap}/contrats/creer'],
			Contract::AMAP => [self::USER, 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/creer', '/ferme/{id}/producteurs/{producer}/contrats/creer']
		];

		foreach($sides as $side => [$user, $path, $route]) {

			$this->connect($user);

			$cDistributionHeld = DistributionHolderLib::getUpcomingByProducer($eProducer);
			$first = $cDistributionHeld->first()['shopDate']['deliveryDate'];
			$last = $cDistributionHeld->last()['shopDate']['deliveryDate'];

			$html = $this->renderView($path, 'amap/contract', $route, ['profile' => Contract::SEASON_BASKET]);

			$this->assertTrue(str_contains($html, 'data-calendar-url="/'.$path.'/calendrier"'), 'le formulaire ne dit pas où rejouer le calendrier ('.$side.')');

			// Le rejeu prend la période dans l'adresse : la première et la dernière date passent dehors.
			$second = $this->getDeliveryDate($this->nth($cDistributionHeld, 1));
			$penultimate = $this->getDeliveryDate($this->nth($cDistributionHeld, $cDistributionHeld->count() - 2));

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path.'/calendrier', ['startAt' => $second, 'endAt' => $penultimate], 'GET'));

			$this->assertEquals([$cDistributionHeld->count() - 2, 0], [$data->calendar['total'], $data->calendar['checked']], 'le rejeu ne suit pas la période passée, ou coche sans rythme ('.$side.')');
			$this->assertEquals([], array_intersect([$first, $last], $this->days($data->calendar)), 'le rejeu montre une date hors de la période passée ('.$side.')');

			// Une borne mal formée reprend celle que la marche propose, au lieu de tout passer dehors.
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path.'/calendrier', ['startAt' => 'jeudi', 'endAt' => '', 'datesFrequency' => Producer::W1], 'GET'));

			$this->assertEquals([$cDistributionHeld->count(), $cDistributionHeld->count()], [$data->calendar['total'], $data->calendar['checked']], 'une borne mal formée laisse une date dehors ('.$side.')');

			// Des cases rejouées, seules comptent les dates tenues, en entiers : une date d'un autre
			// producteur décochée ne change rien, et une date tenue décochée l'est.
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path.'/calendrier', [
				'datesFrequency' => Producer::W1,
				'distributionsUnchecked' => [(string)$cDistributionHeld->first()['id'], '0', ['1']],
				'distributionsExtra' => ['999999999']
			], 'GET'));

			$this->assertEquals($cDistributionHeld->count() - 1, $data->calendar['checked'], 'le rejeu ne garde pas la seule date tenue décochée ('.$side.')');

			// Un rythme hors du schéma n'atteint pas le calcul du rythme, qui n'en connait que cinq.
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path.'/calendrier', ['datesFrequency' => 'W9'], 'GET'));

			$this->assertEquals([NULL, 0], [$data->calendar['frequency'], $data->calendar['checked']], 'un rythme inconnu est rejoué ('.$side.')');

		}

		// La porte du rejeu est celle de la marche : le producteur ne passe pas par le côté du collectif.
		$this->connect($this->userProducer);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canAmapCollective'],
			$this->executePage('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/creer/calendrier', [], 'GET'),
			'le rejeu du collectif s\'ouvre au producteur'
		);

	}

}
?>
