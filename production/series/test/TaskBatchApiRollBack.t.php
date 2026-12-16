<?php
namespace series;

/**
 * Une erreur au milieu d'un décalage en lot (`POST task/plannedIncrement`) ne laisse rien d'écrit.
 * `TaskLib::incrementPlanned()` valide chaque intervention dans sa transaction, et `ApiRoute::run()` n'en ouvre
 * aucune : c'est la transaction de la route qui tient le lot, et que `run()` défait sur l'erreur
 * (`rollBackOwnTransaction()`), à condition qu'aucun appelant n'en tienne une. Le cas rend donc la transaction du
 * test avant d'écrire son décor, qui s'écrit pour de bon et se retire en sortant. D'où `CLOSED_BY_TEST`.
 *
 * L'erreur est celle de MySQL sur un jour prévu au bout du calendrier : 9999-12-30 plus une semaine dépasse le type
 * date, et la seconde intervention du lot lève après que la première a été décalée.
 *
 * Lancement : dev/test package=series file=TaskBatchApiRollBack
 */
class TaskBatchApiRollBackTest extends \dev\ApiTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new TaskModel();
	}

	public function testErrorInTheMiddleUndoesTheBatch(): void {

		$this->getTransactionModel()->rollBack();

		$eAction = \work\ActionLib::getByStructure($this->eStructure, fqn: ACTION_PLANTATION);
		$eCategory = \work\CategoryLib::getByStructure($this->eStructure, fqn: CATEGORIE_CULTURE);

		if($this->assertDecorPresent($eAction->notEmpty() and $eCategory->notEmpty(), 'la structure '.static::STRUCTURE.' a l\'action de plantation et la catégorie de culture') === FALSE) {
			return;
		}

		$week = \Clock::week();

		// Hors série et par le modèle : le cas veut une intervention prévue au dernier jour que le type date admette,
		// ce que `build()` refuserait (plus de cinq ans dans le futur, `Task::planned.interval`)
		$tasks = [
			['plannedWeek' => $week, 'plannedDate' => NULL],
			['plannedWeek' => '9999-W52', 'plannedDate' => '9999-12-30'],
		];

		$cTask = new \Collection();

		try {

			foreach($tasks as $planned) {

				$eTask = new Task([
					'structure' => $this->eStructure,
					'season' => NULL,
					'series' => new Series(),
					'cultivation' => new Cultivation(),
					'plant' => new \plant\Plant(),
					'action' => $eAction,
					'category' => $eCategory,
					'status' => Task::TODO,
					'createdBy' => $this->getAdmin(),
				] + $planned);

				Task::model()->insert($eTask);

				$cTask[$eTask['id']] = $eTask;

			}

			$response = $this->callApi('POST', 'task/plannedIncrement', ['tasks' => $cTask->getIds(), 'increment' => 1]);

			$this->assertEquals([500, 'internal_error'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($response['body']));
			$this->assertEquals($week, Task::model()->select('plannedWeek')->whereId($cTask->first())->get()['plannedWeek'], 'la première intervention, décalée avant l\'erreur, revient à sa semaine');
			$this->assertEquals([], array_keys(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => $state['connection'])), 'aucune transaction ne reste ouverte');

		} finally {

			// ModuleModel::rollBackEverything(), que `run()` appelle sur l'erreur, défait la transaction MySQL sans remettre
			// la pile du serveur à zéro : la pile se recale sur la connexion avant le ménage, qui sinon croirait écrire dans
			// une transaction (comme framework/api/test/ApiWriteRouteUndo.t.php)
			$stackProperty = new \ReflectionProperty(\ModuleModel::class, 'dbTransactionStack');
			$stackProperty->setValue(NULL, array_map(fn(array $state) => (int)$state['connection'], \ModuleModel::getTransactionStates()));
			\ModuleModel::rollBackEverything();
			$stackProperty->setValue(NULL, array_map(fn(int $stack) => 0, $stackProperty->getValue()));

			// Par le modèle, comme l'insertion : ni série ni espèce à recalculer pour des interventions hors série
			if($cTask->notEmpty()) {
				Task::model()->whereId('IN', $cTask)->delete();
			}

			\api\Log::model()
				->whereReference($this->eStructure['id'])
				->whereRoute('task/plannedIncrement')
				->delete();

		}

	}

}
?>
