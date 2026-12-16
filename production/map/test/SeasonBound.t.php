<?php
namespace map;

/**
 * Archiver une parcelle borne ses jardins et ses planches, et archiver un jardin borne ses planches : un jardin ou une planche
 * ne peut pas vivre au-delà de ce qui le porte. Une saison de fin vide veut dire « sans fin », donc c'est la première à rabattre,
 * et non une borne à laisser telle quelle. Sinon l'API rend, pour une saison postérieure, un jardin dont la parcelle n'existe
 * plus. La saison de début ne se propage pas de la même façon : un jardin sans saison de début dans une parcelle qui en a une
 * est l'état que crée le formulaire, et `build()` l'accepte.
 *
 * Le décor est monté par les Lib dans la transaction de la méthode, sur `FixtureLib::F1` : les tables du plan vivent dans la
 * base commune.
 *
 * Lancement : dev/test package=map file=SeasonBound
 */
class SeasonBoundTest extends \dev\ApiTest {

	const array SQUARE = [[3.0990, 45.5990], [3.1010, 45.5990], [3.1010, 45.6010], [3.0990, 45.6010], [3.0990, 45.5990]];

	protected function getTransactionModel(): \ModuleModel {
		return new PlotModel();
	}

	public function setUp(): void {

		parent::setUp();

		// Une parcelle et un jardin portent leur auteur (SPECIAL(user)), qu'aucune session ne pose en ligne de commande
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	private function createZone(): Zone {

		$eZone = new Zone([
			'name' => 'Parcelle bornée '.uniqid(),
			'structure' => $this->eStructure,
			'area' => 10000,
			'coordinates' => self::SQUARE,
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Sans build(), qui vérifierait que le polygone posté est fermé et sans croisement : le carré est fixe, et le cas ne lit que ses saisons
		ZoneLib::create($eZone);

		return $eZone;

	}

	private function createPlot(Zone $eZone, ?int $seasonFirst, ?int $seasonLast): Plot {

		$ePlot = new Plot([
			'name' => 'Jardin borné',
			'zone' => $eZone,
			'mode' => Plot::OPEN_FIELD,
			'area' => 100,
			'coordinates' => self::SQUARE,
			'seasonFirst' => $seasonFirst,
			'seasonLast' => $seasonLast,
		]);

		// Sans build(), qui vérifierait le polygone posté et sa place dans la parcelle : le carré est fixe, et le cas ne lit que ses saisons
		PlotLib::create($ePlot);

		return $ePlot;

	}

	private function createBed(Plot $ePlot, ?int $seasonFirst, ?int $seasonLast): Bed {

		$eBed = new Bed([
			'name' => 'Planche bornée',
			'plot' => $ePlot,
			'zoneFill' => FALSE,
			'plotFill' => FALSE,
			'length' => 20,
			'width' => 80,
			'alleyWidth' => NULL,
			'seasonFirst' => $seasonFirst,
			'seasonLast' => $seasonLast,
		]);

		// Sans build(), qui vérifierait les bornes des dimensions postées : le cas ne lit que les saisons
		BedLib::create($eBed);

		return $eBed;

	}

	private function getSeasons(\ModuleModel $m, \Element $e): array {

		return array_values($m
			->select(['seasonFirst', 'seasonLast'])
			->whereId($e)
			->get()
			->extracts(['seasonFirst', 'seasonLast']));

	}

	public function testArchivingAZoneBoundsItsOpenPlotsAndBeds(): void {

		$eZone = $this->createZone();
		$ePlotOpen = $this->createPlot($eZone, NULL, NULL);
		$ePlotLater = $this->createPlot($eZone, 2018, 2030);
		$ePlotEarlier = $this->createPlot($eZone, 2022, 2023);
		$eBedOpen = $this->createBed($ePlotOpen, NULL, NULL);

		$eZone['seasonLast'] = 2024;
		ZoneLib::update($eZone, ['seasonLast']);

		$this->assertEquals([NULL, 2024], $this->getSeasons(Plot::model(), $ePlotOpen));
		$this->assertEquals([2018, 2024], $this->getSeasons(Plot::model(), $ePlotLater));
		$this->assertEquals([2022, 2023], $this->getSeasons(Plot::model(), $ePlotEarlier));
		$this->assertEquals([NULL, 2024], $this->getSeasons(Bed::model(), $eBedOpen));

	}

	public function testArchivingAPlotBoundsItsOpenBeds(): void {

		$eZone = $this->createZone();
		$ePlot = $this->createPlot($eZone, NULL, NULL);
		$eBedOpen = $this->createBed($ePlot, NULL, NULL);
		$eBedEarlier = $this->createBed($ePlot, 2022, 2023);

		$ePlot['seasonLast'] = 2024;
		PlotLib::update($ePlot, ['seasonLast']);

		$this->assertEquals([NULL, 2024], $this->getSeasons(Bed::model(), $eBedOpen));
		$this->assertEquals([2022, 2023], $this->getSeasons(Bed::model(), $eBedEarlier));

	}

}
?>
