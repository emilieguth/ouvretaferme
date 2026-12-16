<?php
namespace series;

/**
 * Une série assolée sur une planche qu'on supprime se réassole ailleurs.
 *
 * Signalé par un utilisateur (Discord, 28/10) après avoir supprimé des planches depuis le plan 3D : chaque
 * « + Ajouter » de la série rendait « Veuillez sélectionner au moins un emplacement pour cette série ! ».
 * `BedLib::delete()` garde la planche en statut supprimé avec ses emplacements, pour l'historique ; chaque
 * geste repartait de ces emplacements (`PlaceLib::getSizes()`) et `buildFromBeds()`, qui ne pose rien sur
 * une planche supprimée, refusait l'ensemble.
 *
 * Lancement : dev/test package=series file=PlaceDeletedBed
 */
class PlaceDeletedBedTest extends SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PlaceModel();
	}

	public function testTheSeriesMovesAwayFromADeletedBed(): void {

		$eSeries = $this->createSeriesBed('Série sur planche supprimée');

		$eBedDeleted = $this->createBed();
		$eBed = $this->createBed();

		$this->createPlace($eSeries, $eBedDeleted, 10);

		\map\BedLib::delete($eBedDeleted);

		$this->assertEquals(\map\Bed::DELETED, \map\Bed::model()->select('status')->whereId($eBedDeleted['id'])->getValue('status'), "la planche est supprimée, ses emplacements restent");

		$fw = new \FailWatch();

		PlaceLib::addBeds($eSeries, [$eBed['id']], 10);

		$this->assertEquals([], $fw->get(), "l'ajout passe");

		$this->assertEquals(
			[$eBed['id']],
			Place::model()->whereSeries($eSeries)->getColumn('bed')->getIds(),
			"la série est sur la nouvelle planche, plus sur la planche supprimée"
		);

	}

	public function testAnotherBedStaysWhenTheDeletedOneLeaves(): void {

		$eSeries = $this->createSeriesBed('Série à cheval sur une planche supprimée');

		$eBedDeleted = $this->createBed();
		$eBedKept = $this->createBed();

		$this->createPlace($eSeries, $eBedDeleted, 10);
		$this->createPlace($eSeries, $eBedKept, 12);

		\map\BedLib::delete($eBedDeleted);

		$fw = new \FailWatch();

		PlaceLib::setSize($eSeries, $eBedKept, 15);

		$this->assertEquals([], $fw->get(), "la longueur se change");

		$cPlace = Place::model()
			->select(['bed', 'length'])
			->whereSeries($eSeries)
			->getCollection();

		$this->assertEquals(1, $cPlace->count(), "il ne reste qu'un emplacement");
		$this->assertEquals($eBedKept['id'], $cPlace->first()['bed']['id'], "sur la planche gardée");
		$this->assertEquals(15, $cPlace->first()['length'], "à la longueur demandée");

	}

	public function testBedsCheckedTogetherAreDeleted(): void {

		$eSeries = $this->createSeriesBed('Série sur une planche supprimée en lot');

		$eBedUsed = $this->createBed();
		$eBedFree = $this->createBed();

		$this->createPlace($eSeries, $eBedUsed, 10);

		$fw = new \FailWatch();

		$cBed = \map\BedLib::buildIds($eBedUsed['plot'], [$eBedUsed['id'], $eBedFree['id']]);

		$this->assertEquals([], $fw->get(), "les deux planches sont du jardin");

		\map\BedLib::deleteCollection($cBed);

		$this->assertEquals(\map\Bed::DELETED, \map\Bed::model()->select('status')->whereId($eBedUsed['id'])->getValue('status'), "la planche occupée est supprimée, son emplacement reste");
		$this->assertEquals(1, Place::model()->whereStructure($this->eStructure)->whereBed($eBedUsed)->count(), "l'emplacement est toujours là");
		$this->assertFalse(\map\Bed::model()->whereId($eBedFree['id'])->exists(), "la planche libre est retirée");

	}

}
?>
