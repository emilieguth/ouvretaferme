<?php
namespace series;

/**
 * La recherche par famille des Rotations (`PlaceLib::filterRotationsByFamily()`) ne lit que les années jusqu'à la saison
 * affichée. La page charge aussi la saison suivante, pour ses séries implantées dans l'année (un ail d'automne,
 * `Cultivation::getRotationYear()`) : une culture de cette saison implantée l'année d'après ne doit ni passer pour la
 * dernière fois où la famille a été vue, ni compter comme une arrivée.
 *
 * Les planches et leurs séries sont posées en mémoire. Seule la structure vient du décor de `SeriesFixtureTest`, pour
 * la liste des espèces exclues du suivi, vidée le temps du cas.
 *
 * Lancement : dev/test package=series file=RotationFamilyBound
 */
class RotationFamilyBoundTest extends SeriesFixtureTest {

	const int SEASON = 2026;
	const int FAMILY = 5;

	private int $seriesId = 1000;

	/** Une série annuelle de la famille, de la saison donnée, implantée à `$startWeek`. */
	private function getPlace(int $season, ?int $startWeek): Place {

		return new Place([
			'series' => new Series([
				'id' => ++$this->seriesId,
				'cycle' => Series::ANNUAL,
				'perennialFirst' => new Series(),
				'cCultivation' => new \Collection([
					new Cultivation([
						'season' => $season,
						'startWeek' => $startWeek,
						'plant' => new \plant\Plant([
							'id' => 9001,
							'family' => new \reference\PlantFamily(['id' => self::FAMILY]),
						]),
					]),
				]),
			]),
		]);

	}

	/**
	 * Les planches que la recherche garde, parmi celles données par leur numéro.
	 *
	 * @param array<int, Place[]> $beds
	 * @return int[]
	 */
	private function getKept(array $beds, array $search): array {

		$cBed = new \Collection();

		foreach($beds as $bedId => $places) {
			$cBed[$bedId] = new \map\Bed([
				'id' => $bedId,
				'plotFill' => FALSE,
				'zoneFill' => FALSE,
				'cPlace' => new \Collection($places),
			]);
		}

		$cZone = new \Collection([
			new \map\Zone([
				'cPlot' => new \Collection([
					new \map\Plot(['cBed' => $cBed])
				])
			])
		]);

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$saved = $eConfiguration['rotationExclude'];
		$eConfiguration['rotationExclude'] = [];

		try {
			PlaceLib::filterRotationsByFamily($this->eStructure, $cZone, self::SEASON, new \Search([
				'family' => new \reference\PlantFamily(['id' => self::FAMILY]),
				'bed' => FALSE,
			] + $search));
		} finally {
			$eConfiguration['rotationExclude'] = $saved;
		}

		return array_keys($cZone->first()['cPlot']->first()['cBed']->getArrayCopy());

	}

	public function testNextSeasonImplantedNextYearIsIgnored(): void {

		$beds = [
			// Vue en 2024, puis posée sur la saison suivante pour l'an prochain
			1 => [$this->getPlace(2024, 12), $this->getPlace(self::SEASON + 1, 12)],
			// Vue en 2024 seulement
			2 => [$this->getPlace(2024, 12)],
		];

		$this->assertEquals([1, 2], $this->getKept($beds, ['last' => 2024]), 'une culture implantée après la saison ne change pas la dernière année vue');
		$this->assertEquals([1, 2], $this->getKept($beds, ['seen' => 2025]), 'ni ne fait passer la planche pour vue depuis 2025');
		$this->assertEquals([1, 2], $this->getKept($beds, ['seen' => 1]), 'ni ne compte comme une arrivée');

	}

	public function testNextSeasonImplantedThisYearCounts(): void {

		$beds = [
			// Un ail de la saison suivante planté à l'automne de la saison affichée
			1 => [$this->getPlace(self::SEASON + 1, -60)],
			2 => [$this->getPlace(2024, 12)],
		];

		$this->assertEquals([1], $this->getKept($beds, ['last' => self::SEASON]), 'une série de la saison suivante implantée cette année est vue cette année');

	}

}
?>
