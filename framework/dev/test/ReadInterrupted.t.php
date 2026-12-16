<?php
namespace dev;

/**
 * Une lecture interrompue ne laisse rien à la suivante du même modèle.
 *
 * Une lecture par `recordset()` est un générateur : un `break` ou une exception dans la boucle de
 * l'appelant l'arrêtent en cours de route, et le curseur se ferme dans le `finally` du générateur
 * (`ModuleModel::buildRecordSet()`). Une lecture qui lève, ou un `get()` joint qui rend sa ligne sans
 * compter, laissent aussi le compte demandé par `option('count')`, que les `finally` de
 * `getCollection()` et de `getOne()` vident.
 *
 * Chaque cas part d'un modèle neuf, pour ne rien laisser au singleton des autres tests.
 *
 * Lancement : dev/test package=dev file=ReadInterrupted
 */
class ReadInterruptedTest extends TransactionTest {

	const ACTION = 'dev.test.readInterrupted';

	protected function getTransactionModel(): \ModuleModel {
		return \queue\Task::model();
	}

	/**
	 * Trois tâches, posées dans la transaction du test.
	 */
	public function setUp(): void {

		parent::setUp();

		foreach([1, 2, 3] as $element) {

			$eTask = new \queue\Task([
				'reference' => $element,
				'action' => self::ACTION,
				'element' => $element,
			]);

			// Écriture par le modèle : c'est lui qui est éprouvé, et aucun formulaire ne poste une tâche
			new \queue\TaskModel()->insert($eTask);

		}

	}

	/**
	 * Le même modèle relit après un `break`, la première lecture encore ouverte, puis après une exception
	 * levée dans la boucle de l'appelant. En lecture tamponnée sur les tâches du décor ; en lecture non
	 * tamponnée sur les comptes, validés en base, que la connexion à part de `dbInstance()` voit hors de la
	 * transaction du test.
	 */
	public function testReadAgainAfterBreakOrRaise(): void {

		$reads = [
			'tamponnée' => [new \queue\TaskModel(), fn(\ModuleModel $mModule) => $mModule->select(['id'])->whereAction(self::ACTION)->sort('element')->recordset()->getCollection(0, 3)],
			'non tamponnée' => [new \user\UserModel(), fn(\ModuleModel $mModule) => $mModule->select(['id'])->sort('id')->recordset(FALSE)->getCollection(0, 3)],
		];

		foreach($reads as $case => [$mModule, $read]) {

			if($this->assertDecorPresent(count(iterator_to_array($read($mModule), FALSE)) === 3, $case.' : trois lignes à lire') === FALSE) {
				return;
			}

			$elements = $read($mModule);

			foreach($elements as $eElement) {
				break;
			}

			$this->assertEquals(3, count(iterator_to_array($read($mModule), FALSE)), $case.' : le même modèle relit après un break, la première lecture encore ouverte');

			unset($elements);

			$rows = 0;

			try {

				foreach($read($mModule) as $eElement) {

					if(++$rows === 2) {
						throw new \Exception('second row');
					}

				}

				$this->assertFail($case.' : la boucle doit lever à la deuxième ligne');

			} catch(\Exception $e) {
				$this->assertEquals('second row', $e->getMessage(), $case);
			}

			$this->assertEquals(3, count(iterator_to_array($read($mModule), FALSE)), $case.' : le même modèle relit après une exception dans la boucle');

		}

	}

	/**
	 * Une lecture comptée qui lève sur sa requête ne laisse pas son compte à la lecture suivante, qui le
	 * calculerait sur la condition de la première.
	 */
	public function testCountAfterRaise(): void {

		$mTask = new \queue\TaskModel();

		try {

			$mTask
				->select(['id'])
				->where('unknownColumn = 1')
				->option('count')
				->getCollection();

			$this->assertFail('la lecture sur une colonne absente doit lever');

		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'unknownColumn'), $e->getMessage());
		}

		$cTask = $mTask
			->select(['id'])
			->whereAction(self::ACTION)
			->getCollection();

		$this->assertEquals(3, $cTask->count(), 'la lecture suivante lit les tâches du décor');
		$this->assertEquals(NULL, $cTask->getFound(), 'la lecture suivante, sans compte demandé, ne compte rien');

	}

	/**
	 * Un `get()` joint rend sa ligne sans calculer le compte demandé : il ne le laisse pas à la lecture
	 * suivante.
	 */
	public function testCountAfterJoinedGet(): void {

		$mTask = new \queue\TaskModel();

		$eTask = new \queue\Task();

		$found = $mTask
			->select(['id'])
			->join(new \queue\TaskModel()->select(['element']), 'm2.id = m1.id')
			->where('m1.action', self::ACTION)
			->option('count')
			->get($eTask);

		$this->assertTrue($found, 'le get() joint trouve une tâche du décor');

		$cTask = $mTask
			->select(['id'])
			->whereAction(self::ACTION)
			->getCollection();

		$this->assertEquals(3, $cTask->count(), 'la lecture suivante lit les tâches du décor');
		$this->assertEquals(NULL, $cTask->getFound(), 'la lecture suivante, sans compte demandé, ne compte rien');

	}

}
?>
