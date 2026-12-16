<?php
namespace series;

/**
 * La longueur d'une série en planches tient dans ses colonnes.
 *
 * Relevé en production le 2026-12-08 : une série posée sur la surface libre d'un jardin, qui n'a pas de
 * longueur, prenait toute longueur saisie. Au-delà du plafond de `Series::length`, l'écriture finissait
 * en erreur SQL 1264 dans `PlaceLib::updateMetadata()`, au lieu d'un refus de la saisie. Deux surfaces
 * libres dont chacune tient dans `Place::length` débordaient aussi par leur somme.
 *
 * Lancement : dev/test package=series file=PlaceLengthBound
 */
class PlaceLengthBoundTest extends SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PlaceModel();
	}

	public function testOneFreeSurfaceBeyondThePlaceColumnIsRefused(): void {

		$eSeries = $this->createSeriesBed('Série au-delà de la colonne');
		$eBed = $this->createFreeSurface();

		$fw = new \FailWatch();

		PlaceLib::addBeds($eSeries, [$eBed['id']], Place::model()->getPropertyRange('length')[1] + 1);

		$this->assertEquals(['Place::bedsTotal'], $this->getFails($fw), "la longueur est refusée");
		$this->assertEquals(0, Place::model()->whereSeries($eSeries)->count(), "rien n'est posé");

	}

	public function testASumBeyondTheSeriesColumnIsRefused(): void {

		$eSeries = $this->createSeriesBed('Série dont la somme déborde');
		$eBedFirst = $this->createFreeSurface();
		$eBedSecond = $this->createFreeSurface();

		$half = intdiv(Series::model()->getPropertyRange('length')[1], 2) + 1;

		$fw = new \FailWatch();

		PlaceLib::addBeds($eSeries, [$eBedFirst['id'], $eBedSecond['id']], $half);

		$this->assertEquals(['Place::bedsTotal'], $this->getFails($fw), "la somme est refusée");
		$this->assertEquals(0, Place::model()->whereSeries($eSeries)->count(), "rien n'est posé");

	}

	public function testASumWithinTheSeriesColumnIsAccepted(): void {

		$eSeries = $this->createSeriesBed('Série qui tient');
		$eBedFirst = $this->createFreeSurface();
		$eBedSecond = $this->createFreeSurface();

		$half = intdiv(Series::model()->getPropertyRange('length')[1], 2);

		$fw = new \FailWatch();

		PlaceLib::addBeds($eSeries, [$eBedFirst['id'], $eBedSecond['id']], $half);

		$this->assertEquals([], $this->getFails($fw), "la pose passe");
		$this->assertEquals($half * 2, Series::model()->select('length')->whereId($eSeries['id'])->getValue('length'), "la série porte la somme");

	}

	protected function getFails(\FailWatch $fw): array {

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	/**
	 * La surface libre d'un jardin, sans longueur ni largeur, comme `PlotLib` la crée avec son jardin. Écrite par
	 * `BedLib::create()` sans `build()` : le décor pose la surface que le jardin donnerait, il n'y a rien de posté à valider.
	 */
	protected function createFreeSurface(): \map\Bed {

		$this->stopOnClosedTransaction('avant createFreeSurface()');

		$eBed = new \map\Bed([
			'name' => NULL,
			'plot' => $this->getPlot(),
			'plotFill' => TRUE,
			'zoneFill' => FALSE,
			'length' => NULL,
			'width' => NULL,
			'alleyWidth' => NULL,
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
			'status' => \map\Bed::ACTIVE,
			'area' => 1000,
		]);

		\map\BedLib::create($eBed);

		return $eBed;

	}

}
