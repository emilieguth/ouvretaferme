<?php
namespace series;

/**
 * L'état de la fiche d'une série, à côté de son titre (B3 L8c, question 7 tranchée en a).
 *
 * Une série ouverte n'en porte aucun, une série close en porte un, et son dénouement, quand elle
 * en a un, s'y ajoute.
 *
 * La lecture se borne à la marque que la tête reçoit (`SeriesUi::getState()`), et à l'ajout d'une production que
 * « Plus d'actions » propose (`Series::acceptAddCultivation()`).
 *
 * Lancement : dev/test package=series file=SeriesHeaderState
 */
class SeriesHeaderStateTest extends SeriesFixtureTest {

	public function testOpenSeriesHasNoState(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$this->assertEquals('', $this->getState($this->readSeries($this->createSeries('Série ouverte du décor'))), 'une série ouverte porte une marque d\'état');

	}

	public function testClosedSeriesWithoutOutcome(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série close sans dénouement');
		$this->closeSeries($eSeries);

		$this->assertTrue($this->getState($this->readSeries($eSeries)) !== '', 'une série close ne porte pas de marque d\'état');

	}

	public function testClosedSeriesWithOutcome(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série close et réussie');
		$this->closeSeries($eSeries, Series::SUCCESS);

		$eSeriesRead = $this->readSeries($eSeries);
		$state = $this->getState($eSeriesRead);

		$eSeriesRead['outcome'] = NULL;

		$this->assertTrue(strlen($state) > strlen($this->getState($eSeriesRead)), 'le dénouement ne s\'ajoute pas à la marque de clôture');

	}

	/**
	 * « Ajouter une autre production », dans « Plus d'actions », attend que chaque production de la série ait son
	 * implantation et la semaine de son semis direct (Series::acceptAddCultivation()), lues sur ce que la fiche charge.
	 */
	public function testAddCultivationWaitsForStart(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_SEMIS_DIRECT) === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série sans implantation'));
		$eSeries = $eCultivation['series'];

		$this->assertFalse($this->acceptAddCultivation($eSeries), 'une production sans mode d\'implantation laisse ajouter une production');

		$eCultivation['seedling'] = Cultivation::SOWING;
		CultivationLib::update($eCultivation, ['seedling']);

		$this->assertFalse($this->acceptAddCultivation($eSeries), 'une production sans semaine de semis direct laisse ajouter une production');

		$this->createTask($eCultivation, ACTION_SEMIS_DIRECT, week: $this->getSeason().'-W14');

		$this->assertTrue($this->acceptAddCultivation($eSeries), 'une série complète ne laisse pas ajouter une production');

	}

	private function acceptAddCultivation(Series $eSeries): bool {

		$eSeriesRead = $this->readSeries($eSeries);

		SeriesLib::fillSheet($eSeriesRead, $this->eStructure);

		return $eSeriesRead->acceptAddCultivation();

	}

	private function readSeries(Series $eSeries): Series {

		return Series::model()
			->select(Series::getSelection())
			->whereId($eSeries['id'])
			->get();

	}

	private function getState(Series $eSeriesRead): string {

		return SeriesUi::getState($eSeriesRead);

	}

}
?>
