<?php
namespace series;

/**
 * Supprimer la saison suivante d'une culture pérenne rend la précédente à continuer ou à arrêter.
 *
 * Continuer une série pérenne crée la série de la saison suivante et passe la précédente en
 * `continued`, état qui retire ses boutons « Continuer » et « Arrêter ». Supprimer la suivante
 * laissait la précédente continuée vers une saison qui n'existe plus : à la saison recréée, le plan
 * ne la proposait plus.
 *
 * Lancement : dev/test package=series file=SeriesPerennialDelete
 */
class SeriesPerennialDeleteTest extends SeriesFixtureTest {

	private function createPerennial(): Series {

		// build() n'a rien à vérifier ici : le décor ne pose que les valeurs du formulaire de création.
		$eSeries = new Series([
			'structure' => $this->eStructure,
			'sequence' => new \sequence\Sequence(),
			'name' => 'Pérenne du décor',
			'cycle' => Series::PERENNIAL,
			'perennialLifetime' => NULL,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->getSeason(),
			'plants' => 1,
			'areaTarget' => 100,
			'duplicateOf' => new Series(),
		]);

		SeriesLib::create($eSeries);

		return SeriesLib::getById($eSeries['id']);

	}

	private function continues(Series $eSeries): Series {

		SeriesLib::updatePerennialContinued($eSeries);

		return Series::model()
			->select(Series::getSelection())
			->wherePerennialFirst($eSeries['perennialFirst'])
			->wherePerennialSeason($eSeries['perennialSeason'] + 1)
			->get();

	}

	private function getStatus(Series $eSeries): string {

		return SeriesLib::getById($eSeries['id'])['perennialStatus'];

	}

	public function testDeletingTheNextSeasonReopensThePrevious(): void {

		$eSeriesFirst = $this->createPerennial();
		$eSeriesNext = $this->continues($eSeriesFirst);

		$this->assertTrue($eSeriesNext->notEmpty(), 'continuer crée la saison suivante');
		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeriesFirst));

		SeriesLib::delete($eSeriesNext);

		$this->assertEquals(Series::GROWING, $this->getStatus($eSeriesFirst), 'la saison précédente se continue de nouveau');

	}

	public function testOnlyThePreviousSeasonReopens(): void {

		$eSeriesFirst = $this->createPerennial();
		$eSeriesSecond = $this->continues($eSeriesFirst);
		$eSeriesThird = $this->continues($eSeriesSecond);

		SeriesLib::delete($eSeriesThird);

		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeriesFirst), 'la première saison reste continuée vers la deuxième');
		$this->assertEquals(Series::GROWING, $this->getStatus($eSeriesSecond));

	}

	public function testDeletingTheFirstSeasonTouchesNothing(): void {

		$eSeriesFirst = $this->createPerennial();
		$eSeriesOther = $this->createPerennial();
		$this->continues($eSeriesOther);

		SeriesLib::delete($eSeriesFirst);

		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeriesOther), 'une autre culture pérenne ne bouge pas');

	}

}
