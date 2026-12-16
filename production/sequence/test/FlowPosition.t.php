<?php
namespace sequence;

/**
 * Les positions des interventions d'un itinéraire, que l'écran poste après un glisser-déposer
 * (`sequence/flow:doPosition`, `FlowLib::updatePosition()`).
 *
 * Le corps arrive décodé d'un champ json, qui peut être autre chose qu'une liste de paires
 * [intervention, champ] : `positions=5` levait une TypeError, une paire incomplète ou un champ inconnu
 * un avertissement, et la page répondait par une erreur 500. Un corps qui ne se lit pas est refusé
 * par la chaîne d'erreur, sans rien écrire.
 *
 * Lancement : dev/test package=sequence file=FlowPosition
 */
class FlowPositionTest extends \series\SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	private function createSequenceWithFlows(): Sequence {

		$eSeries = $this->createSeries();
		$eCultivation = $this->createCultivation($eSeries);
		$this->createTask($eCultivation, week: $eSeries['season'].'-W10');
		$this->createTask($eCultivation, week: $eSeries['season'].'-W20');

		$eSequence = new Sequence(['name' => 'Itinéraire du décor']);

		$fw = new \FailWatch();

		SequenceLib::createFromSeries($eSequence, $eSeries, new \Collection());

		$this->assertTrue($fw->ok(), 'l\'itinéraire du décor se crée');

		$eSequence['structure'] = $this->eStructure;

		return $eSequence;

	}

	private function getFlowIds(Sequence $eSequence): array {

		return Flow::model()
			->select(['id'])
			->whereSequence($eSequence)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	private function getPositions(Sequence $eSequence): array {

		return Flow::model()
			->select(['id', 'positionOnly'])
			->whereSequence($eSequence)
			->getCollection()
			->getColumn('positionOnly');

	}

	public function testListIsWritten(): void {

		$eSequence = $this->createSequenceWithFlows();
		[$flowFirst, $flowSecond] = $this->getFlowIds($eSequence);

		$fw = new \FailWatch();

		FlowLib::updatePosition($eSequence, [[$flowSecond, 'only'], [$flowFirst, 'only']]);

		$this->assertTrue($fw->ok());

		$positions = Flow::model()
			->select(['id', 'positionOnly'])
			->whereSequence($eSequence)
			->getCollection(index: 'id');

		$this->assertEquals(0, $positions[$flowSecond]['positionOnly']);
		$this->assertEquals(1, $positions[$flowFirst]['positionOnly']);

	}

	public function testUnreadableBodyIsRefused(): void {

		$eSequence = $this->createSequenceWithFlows();
		[$flowFirst, $flowSecond] = $this->getFlowIds($eSequence);

		$positionsBefore = $this->getPositions($eSequence);

		$bodies = [
			'un nombre' => 5,
			'un texte' => 'positions',
			'une liste de nombres' => [1, 2],
			'une paire incomplète' => [[$flowFirst]],
			'un champ inconnu' => [[$flowFirst, 'middle']],
			'une intervention qui n\'est pas un nombre' => [[(string)$flowFirst, 'only']],
			'des clés nommées' => [['flow' => $flowFirst, 'field' => 'only']],
			'une paire valable suivie d\'une paire illisible' => [[$flowSecond, 'only'], [$flowFirst]],
		];

		foreach($bodies as $label => $body) {

			$fw = new \FailWatch();

			FlowLib::updatePosition($eSequence, $body);

			$this->assertTrue($fw->has('Flow::positions.check'), $label.' est refusé');

		}

		$this->assertEquals($positionsBefore, $this->getPositions($eSequence), 'aucune position n\'est écrite');

	}

}
?>
