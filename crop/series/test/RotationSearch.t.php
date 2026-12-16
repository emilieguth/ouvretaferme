<?php
namespace series;

/**
 * Chaque ligne de la rotation d'une famille (analyse des cultures) ouvre l'historique des planches
 * filtré sur les planches qu'elle compte.
 *
 * La rotation compte ses lignes sur l'index de `PlaceLib::getRotationsStats()` : « pas vu » et
 * « vu N années » sur le nombre de saisons de chaque planche, et chaque ligne par saison sur la
 * dernière saison où la famille a été vue, ce que ses icônes dessinent (vue cette saison, plus
 * depuis). L'historique garde ou écarte chaque planche par `PlaceLib::matchRotationSearch()`, sur la
 * recherche que porte le lien. Les deux doivent rendre les mêmes planches, sans quoi le nombre
 * affiché promet une liste que le clic n'ouvre pas.
 *
 * La recherche des Rotations garde la recherche reçue par une ligne par saison tant qu'on n'y choisit
 * pas un autre retour « Cultivée » (`PlaceLib::getRotationLast()`).
 *
 * Le décor est en mémoire : sept planches, quatre saisons, une famille. La planche 6 n'a jamais vu
 * la famille, la 7 l'a vue chaque saison, les autres croisent une saison ancienne et une récente.
 *
 * Lancement : dev/test package=series file=RotationSearch
 */
class RotationSearchTest extends \Test {

	const FAMILY = 5;
	const SEASONS = [2023, 2024, 2025, 2026];
	const BEDS = [
		1 => [2026],
		2 => [2025, 2026],
		3 => [2025],
		4 => [2024, 2026],
		5 => [2024],
		6 => [],
		7 => [2023, 2024, 2025, 2026],
	];

	private function getStats(): array {

		// Les saisons sont posées de la plus récente à la plus ancienne, pour que l'index ne
		// tienne pas à l'ordre dans lequel la requête les rend
		$ccccPlace = new \Collection();

		foreach(array_reverse(self::SEASONS) as $season) {

			$ccPlace = new \Collection();

			foreach(self::BEDS as $bed => $seasons) {

				if(in_array($season, $seasons)) {
					$ccPlace[$bed] = new \Collection([
						new Place([
							'season' => $season,
							'bed' => new \map\Bed(['id' => $bed, 'area' => 10]),
							'plant' => new \plant\Plant(['id' => 1]),
							'series' => new Series(['id' => $bed * 10000 + $season, 'cycle' => Series::ANNUAL, 'perennialFirst' => new Series()]),
						])
					]);
				}

			}

			if($ccPlace->notEmpty()) {
				$ccccPlace[$season] = new \Collection([self::FAMILY => $ccPlace]);
			}

		}

		return \series\PlaceLib::getRotationsStats($ccccPlace)[self::FAMILY];

	}

	private function getKept(array $values): array {

		$search = new \Search($values);

		// Chaque saison porte une culture à elle, une annuelle
		return array_keys(array_filter(self::BEDS, fn(array $seasons) => PlaceLib::matchRotationSearch(array_combine($seasons, array_map(fn(int $season) => [$season => TRUE], $seasons)), $search)));

	}

	public function testEachBedIsIndexedUnderItsLastSeason(): void {

		$last = array_map(fn(array $beds) => array_keys($beds), $this->getStats()['last']);
		ksort($last);

		$this->assertEquals([
			2024 => [5],
			2025 => [3],
			2026 => [1, 2, 4, 7],
		], array_map(fn(array $beds) => $this->sorted($beds), $last), 'chaque planche se range sous la dernière saison où la famille y a été vue, et sous elle seule');

	}

	public function testSeasonRowsOpenTheBedsTheyCount(): void {

		$stats = $this->getStats();

		foreach(self::SEASONS as $season) {

			$counted = array_keys($stats['last'][$season] ?? []);

			$this->assertEquals($this->sorted($counted), $this->getKept(['last' => $season]), 'la ligne vue pour la dernière fois en '.$season.' ouvre les planches qu\'elle compte');

		}

	}

	public function testNumberRowsOpenTheBedsTheyCount(): void {

		$stats = $this->getStats();

		for($number = 0; $number <= count(self::SEASONS); $number++) {

			// Une planche où la famille n'a jamais été vue n'entre pas dans l'index, la rotation la
			// compte à zéro
			$counted = array_values(array_filter(array_keys(self::BEDS), fn(int $bed) => ($stats['bed'][$bed] ?? 0) === $number));

			$this->assertEquals($counted, $this->getKept(['seen' => $number]), 'la ligne vue '.$number.' années ouvre les planches qu\'elle compte');

		}

	}

	public function testNeverAndLastSeasonRowsShareOutEveryBed(): void {

		$rows = [$this->getKept(['seen' => 0])];

		foreach(self::SEASONS as $season) {
			$rows[] = $this->getKept(['last' => $season]);
		}

		$beds = array_merge(...$rows);

		$this->assertEquals(count(self::BEDS), count($beds), 'aucune planche n\'est comptée sur deux lignes');
		$this->assertEquals(array_keys(self::BEDS), $this->sorted($beds), 'chaque planche est comptée sur une ligne');

	}

	public function testLastIgnoresSeen(): void {

		$this->assertEquals([1, 2, 4, 7], $this->getKept(['last' => 2026]), 'sans seen, last ne garde pas que les planches vues une seule année');
		$this->assertEquals([1, 2, 4, 7], $this->getKept(['last' => 2026, 'seen' => 1]), 'une recherche qui porte last et seen se lit comme last seul');
		$this->assertEquals([1, 2, 4, 7], $this->getKept(['last' => 2026, 'seen' => 2024]), 'même avec seen en saison');

	}

	public function testSeenSeasonKeepsNeverSince(): void {

		$this->assertEquals([5, 6], $this->getKept(['seen' => 2025]), 'seen en saison garde les planches où la famille n\'a pas été vue depuis cette saison, jamais vue comprise');
		$this->assertEquals([3, 5, 6], $this->getKept(['seen' => 2026]), 'jamais vue en 2026');

	}

	public function testPerennialInPlaceCountsOnce(): void {

		$ccccPlace = new \Collection();

		foreach([2024, 2025, 2026] as $season) {

			$ePlace = new Place([
				'season' => $season,
				'bed' => new \map\Bed(['id' => 8, 'area' => 10]),
				'plant' => new \plant\Plant(['id' => 1]),
				'series' => new Series(['id' => $season, 'cycle' => Series::PERENNIAL, 'perennialFirst' => new Series(['id' => 2024])]),
			]);

			$ccccPlace[$season] = new \Collection([self::FAMILY => new \Collection([8 => new \Collection([$ePlace])])]);

		}

		$this->assertEquals(1, \series\PlaceLib::getRotationsStats($ccccPlace)[self::FAMILY]['bed'][8], 'la rotation compte une fois la pérenne restée en place trois saisons');

		$cultures = [2024 => [2024 => TRUE], 2025 => [2024 => TRUE], 2026 => [2024 => TRUE]];

		$this->assertTrue(PlaceLib::matchRotationSearch($cultures, new \Search(['seen' => 1])), 'l\'historique la garde sur la ligne vue une fois, celle qui la compte');
		$this->assertFalse(PlaceLib::matchRotationSearch($cultures, new \Search(['seen' => 3])), 'et non sur la ligne vue trois fois');
		$this->assertTrue(PlaceLib::matchRotationSearch($cultures, new \Search(['last' => 2026])), 'elle reste vue pour la dernière fois en 2026, où elle est en place');

	}

	public function testSearchKeepsLastUntilAnotherChoice(): void {

		// Ce que l'adresse de la recherche porte, filtré comme `GET()` le filtre
		$read = fn(string $seen, string $last) => PlaceLib::getRotationLast(var_filter($seen, '?int'), var_filter($last, '?int'));

		$this->assertEquals(2025, PlaceLib::getRotationLast(NULL, 2025), 'le lien d\'une ligne par saison ne porte que last');
		$this->assertEquals(NULL, $read('2', '2025'), 'un autre retour choisi dans la recherche fait tomber last');
		$this->assertEquals(NULL, $read('2023', '2025'), 'même une option « jamais entre »');
		$this->assertEquals(NULL, PlaceLib::getRotationLast(NULL, NULL), 'une adresse sans last se lit comme avant');

	}

	private function sorted(array $values): array {
		sort($values);
		return $values;
	}

}
?>
