<?php
namespace series;

/**
 * L'assolement qu'une duplication copie, d'une série seule comme de plusieurs (décidé le 2026-12-16) : chaque copie
 * prend les planches de sa série, et une série sans assolement, cochée avec les autres, n'en copie aucun.
 *
 * Lancement : dev/test package=series file=DuplicatePlaces
 */
class DuplicatePlacesTest extends \planning\HarvestFixtureTest {

	/** Deux séries en planches, chacune sur sa planche, et une troisième sans assolement. */
	private function createDecor(): array {

		$eSeriesA = $this->createSeriesBed('Série A en planches');
		$this->createCultivation($eSeriesA);
		$eBedA = $this->createBed();
		$this->createPlace($eSeriesA, $eBedA, 10);

		$eSeriesB = $this->createSeriesBed('Série B en planches');
		$this->createCultivation($eSeriesB);
		$eBedB = $this->createBed();
		$this->createPlace($eSeriesB, $eBedB, 15);

		$eSeriesEmpty = $this->createSeriesBed('Série sans assolement');
		$this->createCultivation($eSeriesEmpty);

		return [
			[$eSeriesA, $eBedA],
			[$eSeriesB, $eBedB],
			[$eSeriesEmpty, new \map\Bed()],
		];

	}

	/** La fenêtre propose l'assolement dès qu'une des séries cochées en a un. */
	public function testFormOffersPlacesOfSeveralSeries(): void {

		$decor = $this->createDecor();

		$action = $this->executePage('series/series:duplicate', [
			'structure' => $this->eStructure['id'],
			'ids' => array_map(fn(array $line) => $line[0]['id'], $decor),
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la route ouvre la fenêtre') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->hasPlaces, 'l\'assolement se propose pour plusieurs séries');

	}

	/** Par la route, les trois séries cochées ensemble, l'assolement demandé. */
	public function testPlacesOfSeveralSeries(): void {

		$decor = $this->createDecor();

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => [],
			'season' => $this->getSeason(),
			'name' => [],
			'taskInterval' => [],
			'copyPlaces' => 1,
		];

		foreach($decor as [$eSeries]) {
			$input['ids'][] = $eSeries['id'];
			$input['name'][$eSeries['id']] = [$eSeries['name'].' (copie)'];
			$input['taskInterval'][$eSeries['id']] = [0];
		}

		$action = $this->executePage('series/series:doDuplicate', $input, 'POST');

		$this->assertFalse($action instanceof \NotExpectedAction or $action instanceof \FailAction, 'la duplication de plusieurs séries avec leur assolement passe');

		foreach($decor as [$eSeries, $eBed]) {

			$eSeriesNew = Series::model()
				->select(['id', 'area', 'length'])
				->whereDuplicateOf($eSeries)
				->get();

			if($this->assertTrue($eSeriesNew->notEmpty(), $eSeries['name'].' a sa copie') === FALSE) {
				continue;
			}

			$beds = Place::model()
				->whereSeries($eSeriesNew)
				->getColumn('bed')
				->getIds();

			$eSeriesBase = Series::model()
				->select(['area', 'length'])
				->whereId($eSeries)
				->get();

			if($eBed->empty()) {
				$this->assertEquals([], $beds, 'la copie d\'une série sans assolement n\'en a pas');
				$this->assertEquals(NULL, $eSeriesNew['length'], 'la copie d\'une série sans assolement n\'a pas de longueur');
			} else {
				$this->assertEquals([$eBed['id']], $beds, 'la copie de '.$eSeries['name'].' prend sa planche');
				$this->assertEquals($eSeriesBase['length'], $eSeriesNew['length'], 'la copie de '.$eSeries['name'].' garde sa longueur');
			}

		}

	}

}
?>
