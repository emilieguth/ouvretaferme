<?php
namespace series;

/**
 * Dupliquer l'assolement sur une planche fermée pour la saison choisie : la route refuse par
 * `Series::duplicatePlaceConsistency` et rien de la duplication ne reste, ni série copiée ni emplacement, d'une série
 * seule comme de plusieurs (décidé le 2026-12-16). `SeriesLib::duplicateCollection()` défait alors sa transaction par
 * `rollBack()`, qui remet la pile du serveur à 0 quel que soit l'étage (`Module::rollBack()`) : la transaction du test
 * et son décor sont défaits avec elle. Chaque cas lit donc ce qui existait avant la route, puis le refus et qu'aucune
 * copie n'a survécu. D'où `CLOSED_BY_TEST`, et la classe à part de DuplicatePlaces, sur le précédent de
 * SeriesPerennialApiRollBack.
 *
 * Lancement : dev/test package=series file=DuplicatePlacesRollBack
 */
class DuplicatePlacesRollBackTest extends \planning\HarvestFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new SeriesModel();
	}

	/** Une série en planches sur sa planche, que la saison de la série ne connaît plus quand `$closed`. */
	private function createSeriesOnBed(string $name, bool $closed): Series {

		$eSeries = $this->createSeriesBed($name);
		$this->createCultivation($eSeries);

		$eBed = $this->createBed();
		$this->createPlace($eSeries, $eBed, 10);

		if($closed) {
			// build() n'a rien à vérifier ici : le cas veut une planche fermée après que la série l'a occupée, ce que
			// l'écran pose en donnant à la planche une dernière saison
			\map\Bed::model()->update($eBed, ['seasonLast' => $this->getSeason() - 1]);
		}

		return $eSeries;

	}

	/** Duplique `$series` dans sa saison avec son assolement, et rend la réponse de la route. */
	private function duplicate(array $series): ?\Action {

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => [],
			'season' => $this->getSeason(),
			'name' => [],
			'taskInterval' => [],
			'copyPlaces' => 1,
		];

		foreach($series as $eSeries) {
			$input['ids'][] = $eSeries['id'];
			$input['name'][$eSeries['id']] = [$eSeries['name'].' (copie)'];
			$input['taskInterval'][$eSeries['id']] = [0];
		}

		return $this->executePage('series/series:doDuplicate', $input, 'POST');

	}

	/** Les emplacements de la saison dans la structure, décor et copies compris. */
	private function countPlaces(): int {

		return Place::model()
			->whereStructure($this->eStructure)
			->whereSeason($this->getSeason())
			->count();

	}

	/**
	 * Le rollBack() défait aussi le décor : la saison retrouve ses emplacements d'avant le décor, `$placesBefore` moins
	 * ceux des séries dupliquées, quand chaque copie en aurait ajouté autant.
	 */
	private function assertNothingLeft(array $series, int $placesBefore, ?\Action $action): void {

		$this->assertEquals(['Series::duplicatePlaceConsistency'], $this->getFails($action), 'la route refuse la planche fermée');

		$names = array_map(fn(Series $eSeries) => $eSeries['name'].' (copie)', $series);

		$this->assertEquals(0, Series::model()->whereStructure($this->eStructure)->whereName('IN', $names)->count(), 'aucune série copiée ne survit au refus');
		$this->assertEquals($placesBefore - count($series), $this->countPlaces(), 'aucun emplacement de copie ne survit au refus');

	}

	/** Deux séries, la seconde sur une planche fermée : la première n'est pas copiée non plus. */
	public function testSeveralSeriesOneBedClosed(): void {

		$eSeriesOpen = $this->createSeriesOnBed('Série sur planche ouverte', FALSE);
		$eSeriesClosed = $this->createSeriesOnBed('Série sur planche fermée', TRUE);

		$this->assertEquals(2, Place::model()->whereSeries('IN', [$eSeriesOpen, $eSeriesClosed])->count(), 'témoin : chaque série occupe sa planche');

		$placesBefore = $this->countPlaces();

		$this->assertNothingLeft([$eSeriesOpen, $eSeriesClosed], $placesBefore, $this->duplicate([$eSeriesOpen, $eSeriesClosed]));

	}

	/** Une série seule sur une planche fermée. */
	public function testOneSeriesBedClosed(): void {

		$eSeriesClosed = $this->createSeriesOnBed('Série seule sur planche fermée', TRUE);

		$this->assertEquals(1, Place::model()->whereSeries($eSeriesClosed)->count(), 'témoin : la série occupe sa planche');

		$placesBefore = $this->countPlaces();

		$this->assertNothingLeft([$eSeriesClosed], $placesBefore, $this->duplicate([$eSeriesClosed]));

	}

}
?>
