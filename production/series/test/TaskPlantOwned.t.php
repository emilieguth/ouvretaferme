<?php
namespace series;

/**
 * L'espèce d'une intervention appartient à la structure de l'intervention (lot R-Retours-0410-soir P,
 * décision du 05/10) : `Task::plant.owned`, posé après `Task::plant.action` dans
 * `Task::properties()`. Avant lui, une espèce d'une autre structure, ou du référentiel partagé, postée
 * à la main passait : `plant.action` ne vérifiait que son existence.
 *
 * Le référentiel partagé (`reference\Plant`) est refusé lui aussi : une structure travaille
 * sur sa copie de l'espèce, et aucune intervention de la base de dev ne porte une espèce partagée ni
 * celle d'une autre structure (mesuré le 05/10 sur 566 974 interventions avec espèce : 0 et 0).
 *
 * Depuis que chaque structure porte ses espèces dans sa base, l'espèce d'une autre structure est un
 * numéro que la base connectée ne connaît pas, ou qui y désigne une espèce de la structure : le premier
 * cas tombe sur `plant.action`, qui ne trouve pas l'espèce, avant `plant.owned`.
 *
 * Décor emprunté à la dev, en lecture seule : une espèce de F1, un numéro absent de sa base, et une
 * espèce du référentiel partagé. L'intervention est construite à la main, seule `plant` est passée à `build()`,
 * avec l'action et la catégorie que `plant.action` attend.
 *
 * Lancement : dev/test package=series file=TaskPlantOwned
 */
class TaskPlantOwnedTest extends \Test {

	// Les espèces vivent dans la base de la structure, qui se connecte avant le premier cas
	public function init(): void {

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	private function getPlantOwned(): \plant\Plant {

		return \plant\Plant::model()
			->select(['id', 'structure'])
			->whereStructure(\structure\FixtureLib::F1)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/** Un numéro d'espèce qu'aucune ligne de la base connectée ne porte, comme celui d'une espèce d'une autre structure. */
	private function getPlantOther(): \plant\Plant {

		$plantId = \plant\Plant::model()
			->select(['id' => new \Sql('MAX(id)', 'int')])
			->get()['id'];

		return new \plant\Plant(['id' => $plantId + 1000]);

	}

	private function getPlantShared(): \reference\Plant {

		return \reference\Plant::model()
			->select(['id'])
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Construit `plant` sur une intervention de culture de la structure, et rend les fails levés.
	 */
	private function build(\structure\Structure $eStructure, string $actionFqn, string $plant): array {

		$eTask = new Task([
			'structure' => $eStructure,
			'category' => new \work\Category(['fqn' => CATEGORIE_CULTURE]),
			'action' => new \work\Action(['fqn' => $actionFqn])
		]);

		$fw = new \FailWatch();
		$eTask->build(['plant'], ['plant' => $plant]);

		return array_map(fn($fail) => $fail[1], $fw->get());

	}

	public function testOwned(): void {

		$ePlant = $this->getPlantOwned();

		if($this->assertDecorPresent($ePlant->notEmpty(), 'une espèce propre à une structure') === FALSE) {
			return;
		}

		$this->assertEquals([], $this->build($ePlant['structure'], ACTION_RECOLTE, (string)$ePlant['id']), 'l\'espèce de la structure est acceptée');
		$this->assertEquals([], $this->build($ePlant['structure'], ACTION_PLANTATION, ''), 'sans espèce, hors récolte');
		$this->assertEquals(['Task::plant.action'], $this->build($ePlant['structure'], ACTION_RECOLTE, ''), 'une récolte exige toujours une espèce');

	}

	public function testOtherStructure(): void {

		$ePlant = $this->getPlantOwned();

		if($this->assertDecorPresent($ePlant->notEmpty(), 'une espèce propre à une structure') === FALSE) {
			return;
		}

		$ePlantOther = $this->getPlantOther();

		$this->assertEquals(['Task::plant.action'], $this->build($ePlant['structure'], ACTION_RECOLTE, (string)$ePlantOther['id']), 'l\'espèce d\'une autre structure est refusée');
		$this->assertEquals(['Task::plant.action'], $this->build($ePlant['structure'], ACTION_PLANTATION, (string)$ePlantOther['id']), 'hors récolte aussi');

	}

	public function testShared(): void {

		$ePlant = $this->getPlantOwned();
		$ePlantShared = $this->getPlantShared();

		if($this->assertDecorPresent($ePlant->notEmpty() and $ePlantShared->notEmpty(), 'une espèce propre à une structure et une espèce du référentiel partagé') === FALSE) {
			return;
		}

		// L'id d'un modèle ne désigne aucune ligne de `plant` : le contrôle de l'espèce le refuse avant celui de sa structure.
		$this->assertEquals(['Task::plant.action'], $this->build($ePlant['structure'], ACTION_RECOLTE, (string)$ePlantShared['id']), 'l\'espèce du référentiel partagé est refusée');

	}

}
?>
