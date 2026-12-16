<?php
namespace dev;

/**
 * `ModuleModel::exists()` sous `->option('for-update')` : le verrou réellement pris par le moteur.
 *
 * `exists()` remet les options à zéro avant de construire sa requête, et ne transmettait que `union` :
 * le `FOR UPDATE` des gardes d'état relues dans leur transaction (`.claude/rules/code.md`, « Une garde d'état se
 * relit sous verrou dans la transaction ») tombait sans rien signaler, et la lecture restait celle de
 * l'instantané. Comme pour `RowLock`, le verrou se constate sur une **seconde connexion** : une
 * assertion sur la chaîne resterait verte sur un verrou que MySQL ne prend pas.
 *
 * Lancement : dev/test package=dev file=ExistsForUpdate
 */
class ExistsForUpdateTest extends \Test {

	/** Un entier nu : `reference` ne porte aucune clé étrangère. */
	const REFERENCE = 999999997;

	const ACTION = 'dev.test.existsForUpdate';

	/** Le code MySQL de « Lock wait timeout exceeded », que `Database::handleFailure()` ne nomme pas. */
	const LOCK_WAIT_TIMEOUT = 1205;

	public function setUp(): void {
		$this->clean();
	}

	public function finalize(): void {
		$this->clean();
	}

	/**
	 * La file vit dans la base commune, qu'aucune transaction ne couvre ici : le verrou exige
	 * justement que la transaction reste ouverte pendant qu'une autre connexion lit.
	 */
	protected function clean(): void {

		foreach(
			\queue\Task::model()
				->select(['id'])
				->whereAction(self::ACTION)
				->getCollection()
			as $eTask
		) {
			\queue\TaskLib::delete($eTask);
		}

	}

	protected function push(): \queue\Task {

		\queue\TaskLib::upsert(new \queue\Task([
			'reference' => self::REFERENCE,
			'action' => self::ACTION,
			'element' => NULL,
			'payload' => [],
			'status' => \queue\Task::PENDING,
			'tries' => 0,
			'runAt' => \queue\Task::model()->getDefaultValue('runAt')
		]));

		return \queue\Task::model()
			->select(['id'])
			->whereAction(self::ACTION)
			->get();

	}

	public function testExistsLocksTheRow(): void {

		$eTask = $this->push();

		\queue\Task::model()->beginTransaction();

			$exists = \queue\Task::model()
				->whereId($eTask)
				->option('for-update')
				->exists();

			$this->assertTrue($exists);
			$this->assertEquals(self::LOCK_WAIT_TIMEOUT, $this->readConcurrently($eTask), "exists() sous for-update n'a pas pris de verrou : une autre connexion a relu la ligne.");

		\queue\Task::model()->rollBack();

		// Le verrou relâché, la même lecture passe : la mesure précédente vient bien du verrou et non
		// d'un défaut de la sonde.
		$this->assertEquals(NULL, $this->readConcurrently($eTask), "La ligne reste inaccessible une fois la transaction annulée.");

	}

	public function testExistsWithoutOptionTakesNoLock(): void {

		$eTask = $this->push();

		\queue\Task::model()->beginTransaction();

			$this->assertTrue(\queue\Task::model()->whereId($eTask)->exists());
			$this->assertEquals(NULL, $this->readConcurrently($eTask), "exists() sans option ne doit rien verrouiller.");

		\queue\Task::model()->rollBack();

	}

	/**
	 * Rend le code d'erreur MySQL rencontré par une connexion neuve qui demande la même ligne, ou NULL
	 * si elle l'obtient.
	 */
	protected function readConcurrently(\queue\Task $eTask): ?int {

		$mTask = \queue\Task::model();

		$database = new \Database('queue');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');
		$database->beginTransaction();

		try {

			$rs = $database->select('SELECT id FROM `'.$mTask->getDatabase().'`.`'.$mTask->getTable().'` WHERE id = '.(int)$eTask['id'].' FOR UPDATE');
			$rs->closeCursor();

			return NULL;

		// `Database::select()` ne rattrape pas PDO, contrairement à `exec()` : le code du moteur se lit
		// donc dans `errorInfo`, `getCode()` ne rendant que le SQLSTATE générique `HY000`.
		} catch(\PDOException $e) {

			return (int)($e->errorInfo[1] ?? 0);

		} finally {

			$database->rollBack();

		}

	}

}
