<?php
namespace sequence;

/**
 * Créer un itinéraire technique depuis une série.
 *
 * Un itinéraire annuel couvre l'année d'avant, la saison et l'année d'après (`yearOnly`,
 * int8(-1, 1)). La création recopie la semaine des interventions de la série sans passer par
 * build(), et une série peut porter une intervention bien plus loin de sa saison : 379 séries
 * annuelles de 56 structures sur la copie de dev du 28/10/2026. L'année hors plage partait en
 * base, et l'écran de l'itinéraire levait « Undefined array key 2 » à chaque affichage
 * (`FlowUi::getTimeline()`, production du 02/11/2026, itinéraire 13466175).
 *
 * Lancement : dev/test package=sequence file=SequenceFromSeries
 */
class SequenceFromSeriesTest extends \series\SeriesFixtureTest {

	private const SEASON = 2025;

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	private function createFromSeries(\series\Series $eSeries, \Collection $cAction = new \Collection()): array {

		$eSequence = new Sequence(['name' => 'Itinéraire du décor']);

		$fw = new \FailWatch();

		SequenceLib::createFromSeries($eSequence, $eSeries, $cAction);

		return [$eSequence, $fw];

	}

	public function testTaskTooFarIsRefused(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);
		$this->createTask($eCultivation, week: (self::SEASON + 2).'-W03');

		[$eSequence, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->has('Sequence::seriesYear'), 'une intervention à deux ans de la saison ne tient pas dans un itinéraire');
		$this->assertFalse($eSequence->offsetExists('id'), 'aucun itinéraire ne se crée');
		$this->assertEquals(0, Flow::model()->whereStructure($this->eStructure)->whereYearOnly(2)->count());

		$this->assertTrue(\series\Series::model()->select(['sequence'])->whereId($eSeries['id'])->get()['sequence']->empty(), 'la série reste sans itinéraire');

	}

	public function testTaskTooEarlyIsRefused(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);
		$this->createTask($eCultivation, week: (self::SEASON - 2).'-W50');

		[, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->has('Sequence::seriesYear'));

	}

	public function testHarvestTooFarIsRefused(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);

		// build() ne connait pas cette colonne, calculée d'après les récoltes : le décor pose directement ce que le calcul rendrait.
		\series\Cultivation::model()->update($eCultivation, [
			'harvestWeeks' => [(self::SEASON + 1).'-W30', (self::SEASON + 2).'-W02']
		]);

		[, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->has('Sequence::seriesYear'), 'une récolte compte comme une intervention');

	}

	public function testBoundsAreAccepted(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);
		$this->createTask($eCultivation, week: (self::SEASON - 1).'-W40');
		$this->createTask($eCultivation, week: (self::SEASON + 1).'-W20');

		[$eSequence, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->ok(), 'l\'année d\'avant et l\'année d\'après tiennent dans un itinéraire');

		$years = Flow::model()->select(['yearOnly'])->whereSequence($eSequence)->getCollection()->getColumn('yearOnly');
		sort($years);

		$this->assertEquals([-1, 1], $years);

	}

	/**
	 * Le formulaire ne propose que certaines interventions à recopier : celle qu'on laisse de côté
	 * n'a pas à empêcher la création.
	 */
	public function testUnselectedTaskDoesNotCount(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);

		$eTask = $this->createTask($eCultivation, week: (self::SEASON + 2).'-W03');

		\series\Task::model()->update($eTask, [
			'action' => \work\Action::model()
				->select(['id'])
				->whereStructure($this->eStructure)
				->whereFqn(NULL)
				->get()
		]);

		[$eSequence, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->ok());
		$this->assertEquals(0, Flow::model()->whereSequence($eSequence)->count());

	}

	/**
	 * 2026 a 53 semaines. La marge de la frise pour glisser une intervention rangeait l'indice 105,
	 * c'est-à-dire la semaine 53 de l'année d'après, en semaine 1 d'une année 2 que l'itinéraire n'a pas.
	 */
	public function testWeek53OfTheNextYearRenders(): void {

		$eSeries = $this->createSeries(season: self::SEASON);
		$eCultivation = $this->createCultivation($eSeries);
		$this->createTask($eCultivation, week: '2026-W53');

		[$eSequence, $fw] = $this->createFromSeries($eSeries);

		$this->assertTrue($fw->ok());

		$eSequence = Sequence::model()
			->select(Sequence::getSelection())
			->whereId($eSequence['id'])
			->get();
		$eSequence['cCrop'] = Crop::model()
			->select(Crop::getSelection())
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'id');

		$events = FlowLib::reorder($eSequence, FlowLib::getBySequence($eSequence));

		$warnings = [];

		set_error_handler(function(int $code, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			new FlowUi()->getTimeline($eSequence, $events, TRUE);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings);

	}

}
?>
