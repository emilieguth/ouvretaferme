<?php
namespace preaccounting;

/**
 * Le calcul des suggestions après un gros import bancaire, servi par la file (lot 7b des
 * notifications, reprise de l'ancienne file de la comptabilité).
 *
 * ⚠️ Ce test n'ouvre aucune transaction, contrairement à `AccountingTest` : `QueueLib::run()` annule
 * tout consommateur qui rend la main dans une transaction ouverte (M3 du lot 7a), il ne peut donc
 * pas tourner sous celle d'un test. Ce qu'il pose s'écrit pour de bon dans les bases de F2 et F5,
 * deux structures du décor avec la comptabilité, et dans la file de la base commune, et `tearDown()`
 * le retire, journal sécurisé compris. Conséquences :
 * - `init()` refuse de démarrer si l'une des deux structures porte déjà un import en attente de
 *   rapprochement : le calcul prend **tous** les imports en attente, il traiterait donc ceux d'un
 *   autre test ;
 * - le fichier se lance seul, jamais en parallèle d'un autre test comptable qui lirait les mêmes
 *   bases.
 *
 * F3 n'a pas la comptabilité dans le décor : c'est elle qui éprouve la sortie sans erreur.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateQueue
 */
class ReconciliateQueueTest extends \Test {

	const STRUCTURES = [\structure\FixtureLib::F2, \structure\FixtureLib::F5];

	const STRUCTURE_WITHOUT_ACCOUNTING = \structure\FixtureLib::F3;

	const STRUCTURE_MISSING = 999999999;

	/**
	 * Préfixée `queue.test.` pour que `QueueCrontabSentinel` ne lui cherche pas de ligne de
	 * crontab : une déclaration à la file ne se retire pas, elle survit au test dans une passe
	 * `package='*'`.
	 */
	const ACTION_FAIL = 'queue.test.preaccounting-fail';

	/** Les imports posés, par structure, pour que `tearDown()` les retire de la bonne base. */
	private array $imports = [];

	private array $bankAccounts = [];

	public function init(): void {

		\queue\QueueLib::autoload(fn() => [
			self::ACTION_FAIL => function(\queue\Task $eTask) {

				// La transaction ouverte ici porte celle du calcul, dont le commit() ne fait plus
				// que décrémenter le compteur : l'exception qui suit laisse tout à annuler à run().
				\journal\Operation::model()->beginTransaction();

				SuggestionLib::calculateByTask($eTask);

				throw new \Exception('échec simulé');

			}
		]);

		$nTask = \queue\Task::model()
			->whereAction('IN', [SuggestionLib::RECONCILIATE, self::ACTION_FAIL])
			->count();

		if($nTask > 0) {
			throw new \Exception($nTask.' tâche(s) de calcul déjà en file : run() les servirait pour de bon, et les comptes du test ne voudraient plus rien dire');
		}

		if(\structure\StructureLib::getById(self::STRUCTURE_WITHOUT_ACCOUNTING)->conf(\structure\Feature::class)['hasAccounting'] !== FALSE) {
			throw new \Exception('La structure #'.self::STRUCTURE_WITHOUT_ACCOUNTING.' a la comptabilité : elle n\'éprouve plus la sortie sans calcul');
		}

		foreach(self::STRUCTURES as $structureId) {

			$this->connect($structureId);

			$nImport = \bank\Import::model()
				->whereReconciliation('IN', [\bank\Import::WAITING, \bank\Import::PROCESSING])
				->count();

			if($nImport > 0) {
				throw new \Exception('La structure #'.$structureId.' porte '.$nImport.' import(s) en attente de rapprochement : le calcul les traiterait pour de bon');
			}

		}

	}

	public function tearDown(): void {

		foreach($this->imports as $structureId => $imports) {

			$this->connect($structureId);

			// BankAccountLib::delete() inscrit chaque suppression au journal sécurisé, qui n'a pas de
			// suppression : la trace d'un compte posé par ce test se retire par le modèle, sinon chaque
			// lancement en laisse une dans le décor.
			$eLogLast = \securing\Log::model()
				->select('id')
				->sort(['id' => SORT_DESC])
				->get();

			foreach($imports as $eImport) {
				\bank\ImportLib::delete($eImport);
			}

			foreach($this->bankAccounts[$structureId] as $eBankAccount) {
				\bank\BankAccountLib::delete($eBankAccount);
			}

			\securing\Log::model()
				->whereEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_DELETE)
				->whereId('>', $eLogLast->empty() ? 0 : $eLogLast['id'])
				->delete();

		}

		$cTaskDelete = \queue\Task::model()
			->select(['id'])
			->whereReference('IN', [...self::STRUCTURES, self::STRUCTURE_WITHOUT_ACCOUNTING, self::STRUCTURE_MISSING])
			->whereAction('IN', [SuggestionLib::RECONCILIATE, self::ACTION_FAIL])
			->getCollection();

		// Un id d'import n'est unique que dans la base de sa structure : la notification se cherche
		// par la paire.
		foreach($this->imports as $structureId => $imports) {

			$cTaskDelete->mergeCollection(\queue\Task::model()
				->select(['id'])
				->whereReference($structureId)
				->whereAction(\notification\NotificationLib::getAction(NotificationLib::SUGGESTION))
				->whereElement('IN', array_map(fn(\bank\Import $eImport) => $eImport['id'], $imports))
				->getCollection());

		}

		foreach($cTaskDelete as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

		$this->imports = [];
		$this->bankAccounts = [];

	}

	public function testTwoStructuresServedByOneRun(): void {

		$eImportFirst = $this->createImport(self::STRUCTURES[0]);
		$eImportSecond = $this->createImport(self::STRUCTURES[1]);

		SuggestionLib::queueCalculation($this->connect(self::STRUCTURES[0]));
		SuggestionLib::queueCalculation($this->connect(self::STRUCTURES[1]));

		$this->assertEquals(2, \queue\QueueLib::run(SuggestionLib::RECONCILIATE), 'deux tâches servies par un seul passage');

		$this->assertEquals(\bank\Import::DONE, $this->getReconciliation(self::STRUCTURES[0], $eImportFirst), 'l\'import de la première structure est traité dans sa base');
		$this->assertEquals(\bank\Import::DONE, $this->getReconciliation(self::STRUCTURES[1], $eImportSecond), 'l\'import de la seconde structure est traité dans sa base, et non dans celle de la première');

		$this->assertEquals(0, $this->countTasks(SuggestionLib::RECONCILIATE), 'les deux tâches servies sont supprimées');

	}

	public function testDoublePushIsOneTask(): void {

		$eStructure = $this->connect(self::STRUCTURES[0]);

		SuggestionLib::queueCalculation($eStructure);
		SuggestionLib::queueCalculation($eStructure);

		$this->assertEquals(1, $this->countTasks(SuggestionLib::RECONCILIATE), 'deux demandes pour une structure donnent une tâche');

	}

	public function testFailureRollsBackAndRetries(): void {

		$eImport = $this->createImport(self::STRUCTURES[0]);

		\queue\QueueLib::push(self::STRUCTURES[0], self::ACTION_FAIL, self::STRUCTURES[0]);

		\queue\QueueLib::run(self::ACTION_FAIL);

		$eTask = \queue\Task::model()
			->select(['status', 'tries'])
			->whereAction(self::ACTION_FAIL)
			->get();

		$this->assertEquals(\queue\Task::PENDING, $eTask['status'], 'la tâche en échec reste en file');
		$this->assertEquals(1, $eTask['tries'], 'et compte un essai');

		$this->assertEquals(\bank\Import::WAITING, $this->getReconciliation(self::STRUCTURES[0], $eImport), 'l\'import réservé par le calcul revient en attente avec l\'annulation');

	}

	public function testStructureWithoutAccountingOrMissing(): void {

		\queue\QueueLib::push(self::STRUCTURE_WITHOUT_ACCOUNTING, SuggestionLib::RECONCILIATE, self::STRUCTURE_WITHOUT_ACCOUNTING);
		\queue\QueueLib::push(self::STRUCTURE_MISSING, SuggestionLib::RECONCILIATE, self::STRUCTURE_MISSING);

		$this->assertEquals(2, \queue\QueueLib::run(SuggestionLib::RECONCILIATE), 'les deux tâches sont servies');

		$this->assertEquals(0, $this->countTasks(SuggestionLib::RECONCILIATE), 'une structure sans comptabilité ou disparue n\'a rien à calculer : la tâche est supprimée sans essai');

	}

	public function testCheckForReconciliationQueues(): void {

		$eStructure = $this->connect(self::STRUCTURES[0]);

		\bank\ImportLib::checkForReconciliation($eStructure);

		$this->assertEquals(0, $this->countTasks(SuggestionLib::RECONCILIATE), 'aucun import en attente, aucune tâche');

		$eImport = $this->createImport(self::STRUCTURES[0]);

		\bank\ImportLib::checkForReconciliation($eStructure);

		$this->assertEquals(1, $this->countTasks(SuggestionLib::RECONCILIATE), 'un import en attente met le calcul en file');
		$this->assertEquals(\bank\Import::WAITING, $this->getReconciliation(self::STRUCTURES[0], $eImport), 'sans le calculer à l\'affichage de la page');

	}

	private function connect(int $structureId): \structure\Structure {

		$eStructure = \structure\StructureLib::getById($structureId);

		if($eStructure->empty()) {
			throw new \Exception('Structure de référence #'.$structureId.' introuvable : sème le décor par structure/configure/fixtureAi write=1, ou importe la copie de production pour une structure réelle');
		}

		\structure\StructureLib::connectDatabase($eStructure);

		return $eStructure;

	}

	private function createImport(int $structureId): \bank\Import {

		$this->connect($structureId);

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();
		$eImport = \bank\BankFixtureTest::createImport($eBankAccount);

		$this->bankAccounts[$structureId][] = $eBankAccount;
		$this->imports[$structureId][] = $eImport;

		return $eImport;

	}

	private function getReconciliation(int $structureId, \bank\Import $eImport): string {

		$this->connect($structureId);

		return \bank\Import::model()
			->select(['reconciliation'])
			->whereId($eImport['id'])
			->get()['reconciliation'];

	}

	private function countTasks(string $action): int {

		return \queue\Task::model()
			->whereAction($action)
			->count();

	}

}
?>
