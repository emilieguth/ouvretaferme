<?php
namespace series;

/**
 * Continuer par l'API une culture pérenne dont une planche n'existe plus la saison suivante : l'écran le refuse par
 * `Series::duplicatePlaceConsistency`, l'API aussi, en 400. `SeriesLib::updatePerennialContinued()` défait alors sa
 * transaction par `rollBack()`, qui remet la pile du serveur à 0 quel que soit l'étage (`Module::rollBack()`) : la
 * transaction du test et son décor sont défaits avec elle. Le cas lit donc le refus, puis seulement qu'aucune
 * suite n'a survécu. D'où `CLOSED_BY_TEST`, et la classe à part, sur le précédent de
 * `base/structure/test/InviteCollectionRollBack.t.php`.
 *
 * Lancement : dev/test package=series file=SeriesPerennialApiRollBack
 */
class SeriesPerennialApiRollBackTest extends SeriesFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new SeriesModel();
	}

	public function testContinueRefusesPlaceOutOfSeason(): void {

		$eSeries = SeriesLib::getById($this->createSeriesPerennial('Pérenne sur une planche close')['id']);

		// build() n'a rien à refuser ici : le cas veut une planche que la saison suivante ne connaît plus,
		// comme l'écran la pose en lui donnant une dernière saison.
		$eBed = new \map\Bed([
			'name' => 'P'.substr(uniqid(), -6),
			'plot' => $this->getPlot(),
			'plotFill' => FALSE,
			'zoneFill' => FALSE,
			'length' => 20,
			'width' => 80,
			'alleyWidth' => NULL,
			'seasonFirst' => NULL,
			'seasonLast' => $eSeries['season'],
			'status' => \map\Bed::ACTIVE,
		]);

		\map\BedLib::create($eBed);

		PlaceLib::addBeds($eSeries, [$eBed['id']], 10);

		$this->assertEquals(1, Place::model()->whereSeries($eSeries)->count(), 'témoin : la série occupe la planche');

		$response = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['Series::duplicatePlaceConsistency'], array_column($response['body'] ?? [], 'code'));

		$this->assertEquals(0, Series::model()->whereStructure($this->eStructure)->whereSeason($eSeries['season'] + 1)->whereName($eSeries['name'])->count(), 'aucune suite ne survit au refus');

	}

}
?>
