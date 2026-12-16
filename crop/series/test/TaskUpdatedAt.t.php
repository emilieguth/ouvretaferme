<?php
namespace series;

/**
 * Chaque écriture qui change un champ qu'expose la ressource Task de l'API pose `updatedAt` : c'est la date que
 * relit le filtre updatedAtFrom (`TaskLib::whereUpdatedFrom()`), et une écriture qui l'oublie rend sa
 * modification invisible à qui synchronise. Les chemins éprouvés ici sont ceux qui écrivent sans passer par
 * `TaskLib::update()`, dont `prepareUpdate()` la pose déjà.
 *
 * Chaque cas recule `updatedAt` à une date passée, joue le geste, puis relit la ligne : une écriture qui ne la
 * pose pas la laisse au passé.
 *
 * Lancement : dev/test package=series file=TaskUpdatedAt
 */
class TaskUpdatedAtTest extends SeriesFixtureTest {

	const PAST = '2000-01-01 00:00:00';

	/**
	 * La date de modification reculée sans build() : aucune écriture du produit ne pose une date passée, et c'est
	 * l'écart à elle que le cas mesure.
	 */
	private function setPast(Task $eTask): void {

		Task::model()->update($eTask, ['updatedAt' => self::PAST]);

	}

	private function assertTouched(Task $eTask, string $label): void {

		$eTaskRead = Task::model()
			->select('updatedAt')
			->whereId($eTask)
			->get();

		$this->assertTrue($eTaskRead->notEmpty(), $label.', l\'intervention existe encore');
		$this->assertTrue($eTaskRead['updatedAt'] !== NULL and $eTaskRead['updatedAt'] > self::PAST, $label.', updatedAt est posée par le geste');

	}

	/** Le décor met une valeur dans un champ sans passer par le formulaire de l'intervention, que le cas n'éprouve pas. */
	private function setDecor(Task $eTask, array $values): void {

		Task::model()->update($eTask, $values);

		foreach($values as $property => $value) {
			$eTask[$property] = $value;
		}

	}

	private function getTaskRead(Task $eTask): Task {

		return Task::model()
			->select(Task::getSelection())
			->whereId($eTask)
			->get();

	}

	public function testUpdateCheck(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->createTask();
		$this->setDecor($eTask, ['description' => "o Première ligne\no Seconde ligne"]);
		$this->setPast($eTask);

		TaskLib::updateCheck($eTask, 0, TRUE);

		$this->assertTouched($eTask, 'case cochée dans la description');

	}

	public function testUpdateUser(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->createTask();
		$this->setPast($eTask);

		TaskLib::updateUser(new \Collection([$this->getTaskRead($eTask)]), $this->getMember(), 'add');
		$this->assertTouched($eTask, 'personne affectée');

		$this->setPast($eTask);

		TaskLib::updateUser(new \Collection([$this->getTaskRead($eTask)]), $this->getMember(), 'delete');
		$this->assertTouched($eTask, 'personne retirée');

	}

	public function testTransferUser(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eUserFrom = $this->getMember();
		$eUserTo = new \user\User(['id' => 999999999]);

		$eTask = $this->createTask();
		$this->setDecor($eTask, ['plannedUsers' => [$eUserFrom['id']]]);
		$this->setPast($eTask);

		TaskLib::transferUser($this->eStructure, $eUserFrom, $eUserTo);

		$this->assertTouched($eTask, 'affectation transférée à un autre compte');

	}

	public function testIncrementPlanned(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->createTask(week: $this->getSeason().'-W20');
		$this->setPast($eTask);

		TaskLib::incrementPlannedCollection(new \Collection([$this->getTaskRead($eTask)]), 1);

		$this->assertTouched($eTask, 'intervention décalée d\'une semaine');

	}

	public function testUpdatePlanned(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->createTask(week: $this->getSeason().'-W20');
		$this->setPast($eTask);

		TaskLib::updatePlannedCollection(new \Collection([$this->getTaskRead($eTask)]), $this->getSeason().'-W22');
		$this->assertTouched($eTask, 'semaine prévue changée');

		$this->setPast($eTask);

		TaskLib::updatePlannedDateCollection(new \Collection([$this->getTaskRead($eTask)]), $this->getSeason().'-06-03');
		$this->assertTouched($eTask, 'jour prévu changé');

	}

	public function testMoveTool(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		// Un matériel qui n'a besoin que de ce que lit moveTool() : son id, sans routine, pour rester un matériel.
		$eTool = new \work\Tool([
			'id' => 999999999,
			'structure' => $this->eStructure,
			'routineName' => NULL,
			'routineValue' => NULL
		]);

		$eTask = $this->createTask();
		$this->setDecor($eTask, ['tools' => [$eTool['id']]]);
		$this->setPast($eTask);

		TaskLib::synchronizeProduct($eTool);

		$this->assertTouched($eTask, 'matériel synchronisé');

	}

	public function testDetachMethod(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->createTask();

		$eMethod = new \work\Method([
			'id' => 999999999,
			'structure' => $this->eStructure,
			'action' => $eTask['action']
		]);

		$this->setDecor($eTask, ['methods' => [$eMethod['id']]]);
		$this->setPast($eTask);

		\work\MethodLib::detach($eMethod);

		$this->assertTouched($eTask, 'méthode retirée');

	}

	public function testCultivationPlant(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série dont l\'espèce change');
		$eCultivation = $this->createCultivation($eSeries);
		$eTask = $this->createTask($eCultivation);
		$this->setPast($eTask);

		$eCultivation = Cultivation::model()
			->select(Cultivation::getSelection())
			->whereId($eCultivation)
			->get();

		$eCultivation['plant'] = $this->createPlant();

		CultivationLib::update($eCultivation, ['plant']);

		$this->assertTouched($eTask, 'espèce de la mise en culture changée');

	}

	public function testCultivationDelete(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série dont une culture part');
		$eCultivationKept = $this->createCultivation($eSeries);
		$eCultivationDeleted = $this->createCultivation($eSeries, $this->createPlant());

		// Une intervention de toute la série, que la suppression d'une des deux cultures rattache à celle qui reste.
		$eTask = $this->createTask($eCultivationKept);
		$this->setDecor($eTask, ['cultivation' => new Cultivation(), 'plant' => new \plant\Plant()]);
		$this->setPast($eTask);

		$eCultivationDeleted = Cultivation::model()
			->select(Cultivation::getSelection())
			->whereId($eCultivationDeleted)
			->get();

		CultivationLib::delete($eCultivationDeleted);

		$this->assertTouched($eTask, 'intervention rattachée à la culture restante');

	}

	public function testDuplicateSeries(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série à copier');
		$eCultivation = $this->createCultivation($eSeries);
		$eTask = $this->createTask($eCultivation, week: $this->getSeason().'-W20');

		// La source vieillie de ses deux dates : la copie les reprend, et seule updatedAt doit la dater d'aujourd'hui.
		$this->setDecor($eTask, ['createdAt' => self::PAST, 'updatedAt' => self::PAST]);

		$cSeries = Series::model()
			->select(Series::getSelection())
			->whereId($eSeries)
			->getCollection();

		$cSeriesNew = SeriesLib::duplicateCollection(
			$cSeries,
			$this->getSeason() + 1,
			new \Collection([$eTask['action']]),
			1,
			[
				'name' => [$eSeries['id'] => ['Copie']],
				'taskInterval' => [$eSeries['id'] => [0]],
			],
			FALSE
		);

		if($this->assertDecorPresent($cSeriesNew->count() === 1, 'la duplication rend sa copie') === FALSE) {
			return;
		}

		$eTaskCopy = Task::model()
			->select('id')
			->whereSeries($cSeriesNew->first())
			->get();

		if($this->assertDecorPresent($eTaskCopy->notEmpty(), 'la copie porte l\'intervention') === FALSE) {
			return;
		}

		$this->assertTouched($eTaskCopy, 'intervention copiée avec sa série');

	}

}
?>
