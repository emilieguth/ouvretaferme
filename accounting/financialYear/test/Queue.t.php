<?php
namespace financialYear;

/**
 * La reprise d'un FEC et la génération des documents d'exercice, servies par la file (lot 7c des
 * notifications, reprise de l'ancienne file de la comptabilité).
 *
 * ⚠️ Ce test n'ouvre aucune transaction, contrairement à `AccountingTest` : `QueueLib::run()` annule
 * tout consommateur qui rend la main dans une transaction ouverte (M3 du lot 7a). Ses données
 * s'écrivent pour de bon dans les bases de F7 et F8, les deux structures comptables du décor qui ne
 * portent aucun document, et dans la file de la base commune, et `tearDown()` les retire.
 * Conséquences :
 * - `init()` refuse de démarrer si F7 ou F8 porte déjà un document ou un import de FEC : la
 *   génération prend **tous** les documents en attente, et le nettoyage retire tous ceux de
 *   l'exercice ;
 * - chaque passage de la file est borné aux références du test (`REFERENCES`), et chaque lecture ou
 *   écriture de la file aussi : une tâche d'une autre structure, échue dans la base de dev, n'est ni
 *   servie ni touchée ;
 * - le fichier se lance seul, jamais en parallèle d'un autre test qui lirait les bases de F7 et F8.
 *
 * Les imports ne vont jamais jusqu'à l'écriture : leur fichier porte un journal inconnu, que la
 * reprise renvoie à l'utilisateur (`FEEDBACK_REQUESTED`). Franchir cette étape suffit à prouver
 * qu'une garde a été passée, sans écrire d'opération dans l'exercice.
 *
 * Les documents sont générés pour de bon (2,7 s pour un SIG en dev, le 25/09). Un document d'un type
 * que le logiciel ne connaît pas fait lever la génération : c'est l'échec, sans point d'injection dans
 * le code produit. Son nom le place en tête de lecture, les documents se lisant dans l'ordre de leur
 * index unique (exercice, type) : c'est ainsi qu'il précède celui qu'il ne doit pas retenir.
 *
 * Deux gardes n'ont pas de cas ici, faute d'un geste de test qui les atteigne sans point d'injection :
 * une demande de document poussée pendant une génération (il faudrait écrire entre la lecture de
 * `generateWaiting()` et la fin de sa boucle), et l'annulation de la transaction avant la remise en
 * état d'un import (il faudrait une exception dans l'écriture des opérations, donc un FEC complet
 * écrit pour de bon dans l'exercice).
 *
 * Lancement : dev/test package=financialYear file=Queue
 */
class QueueTest extends \Test {

	/**
	 * Deux structures avec la comptabilité et au moins un exercice, sans document ni import : le
	 * décor les déclare ainsi (`FixtureLib::DECOR`, que `FixtureSentinel` tient), et `init()`
	 * vérifie la base avant de démarrer.
	 */
	const STRUCTURES = [\structure\FixtureLib::F7, \structure\FixtureLib::F8];

	const STRUCTURE_WITHOUT_ACCOUNTING = \structure\FixtureLib::F3;

	const STRUCTURE_MISSING = 999999999;

	/** Les références des tâches que le test dépose, les seules que la file sert et que le test lit. */
	const REFERENCES = [...self::STRUCTURES, self::STRUCTURE_WITHOUT_ACCOUNTING, self::STRUCTURE_MISSING];

	const TYPE_UNKNOWN = 'aa-queue-test';

	const CONTENT_UNKNOWN_JOURNAL = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit\nZZQ|Journal inconnu|1|20260101|999999|Compte inconnu|||P1|20260101|Test|10,00|0,00";

	/** Les imports posés, par structure, pour que `tearDown()` les retire de la bonne base. */
	private array $imports = [];

	public function init(): void {

		$this->imports = array_fill_keys(self::STRUCTURES, []);

		// Toute tâche des références du test compte, quel que soit son statut : une tâche restée d'un
		// passage interrompu fausserait les comptes de chaque cas, et tearDown() la retirerait. Les
		// tâches des autres structures ne comptent pas, la file n'étant servie que pour REFERENCES.
		// Le compte passe avant check(), qui relève aussi ces tâches mais renvoie au semis, lequel ne
		// retire qu'une tâche de génération en attente et échue.
		$nTask = \queue\Task::model()
			->whereAction('IN', [ImportLib::TREAT, DocumentLib::GENERATE])
			->whereReference('IN', self::REFERENCES)
			->count();

		if($nTask > 0) {
			throw new \Exception($nTask.' tâche(s) de FEC ou de document déjà en file pour les structures du test, restées d\'un passage interrompu : les retirer, puis relancer');
		}

		// Le semis ne retire pas un document du type inconnu laissé en échec par un passage interrompu :
		// check() le relève, et c'est à la main qu'il part.
		$gaps = \structure\FixtureLib::check([...self::STRUCTURES, self::STRUCTURE_WITHOUT_ACCOUNTING]);

		if($gaps !== []) {
			throw new \Exception('Le décor n\'est pas en place ('.implode(' ; ', $gaps).') : rejouer structure/configure/fixtureAi write=1, en retirant d\'abord à la main un document '.self::TYPE_UNKNOWN.' s\'il en reste un d\'un passage interrompu');
		}

		if(\structure\StructureLib::getById(self::STRUCTURE_WITHOUT_ACCOUNTING)->conf(\structure\Feature::class)['hasAccounting'] !== FALSE) {
			throw new \Exception('La structure #'.self::STRUCTURE_WITHOUT_ACCOUNTING.' a la comptabilité : elle n\'éprouve plus la sortie sans traitement');
		}

		foreach(self::STRUCTURES as $structureId) {

			$eFinancialYear = $this->connect($structureId);

			$nDocument = Document::model()->count();
			$nImport = Import::model()->whereFinancialYear($eFinancialYear)->count();

			if($nDocument > 0 or $nImport > 0) {
				throw new \Exception('La structure #'.$structureId.' porte '.$nDocument.' document(s) et '.$nImport.' import(s) : le test les traiterait ou les retirerait pour de bon');
			}

		}

	}

	public function tearDown(): void {

		foreach(self::STRUCTURES as $structureId) {

			$eFinancialYear = $this->connect($structureId);

			$contentIds = DocumentLib::getContentIds($eFinancialYear);

			Pdf::model()->whereFinancialYear($eFinancialYear)->delete();
			Document::model()->whereFinancialYear($eFinancialYear)->delete();

			DocumentLib::clean($contentIds);

			foreach($this->imports[$structureId] as $eImport) {
				Import::model()->delete($eImport);
			}

		}

		$cTask = \queue\Task::model()
			->select(['id'])
			->whereReference('IN', self::REFERENCES)
			->whereAction('IN', [ImportLib::TREAT, DocumentLib::GENERATE])
			->getCollection();

		foreach($cTask as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

		$this->imports = array_fill_keys(self::STRUCTURES, []);

	}

	public function testUnconfirmedWarningPostponesTask(): void {

		$eImport = $this->createImport(self::STRUCTURES[0], Import::CREATED, ['warningOpening' => TRUE]);

		ImportLib::queueTreatment($this->getStructure(self::STRUCTURES[0]), $eImport);

		$this->assertEquals(1, \queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES), 'la tâche est servie');
		$this->assertEquals(Import::CREATED, $this->getImport(self::STRUCTURES[0], $eImport)['status'], 'l\'import reste à confirmer');
		$this->assertPostponed(ImportLib::ABANDON_DAYS * 24 * 60, 'un import qui attend l\'utilisateur garde sa tâche jusqu\'à l\'échéance');

	}

	public function testDeadlineCountsFromLastGesture(): void {

		// updatedAt posé à la main : c'est la date du dernier geste que l'échéance lit, et aucun geste
		// de test ne la recule sans attendre trois jours.
		$eImport = $this->createImport(self::STRUCTURES[0], Import::FEEDBACK_REQUESTED, ['updatedAt' => date('Y-m-d H:i:s', \Clock::timestamp() - 3 * 86400)]);

		ImportLib::queueTreatment($this->getStructure(self::STRUCTURES[0]), $eImport);
		\queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES);

		$this->assertEquals(Import::FEEDBACK_REQUESTED, $this->getImport(self::STRUCTURES[0], $eImport)['status'], 'un import touché il y a trois jours reste ouvert');
		$this->assertPostponed((ImportLib::ABANDON_DAYS - 3) * 24 * 60, 'et sa tâche revient à l\'échéance comptée depuis ce geste');

	}

	public function testAbandonedImportIsCancelled(): void {

		$cases = [
			'une action à réaliser' => [Import::FEEDBACK_REQUESTED, []],
			'un avertissement à confirmer' => [Import::CREATED, ['warningOpening' => TRUE]],
			'un traitement mort en route' => [Import::IN_PROGRESS, []],
		];

		foreach($cases as $label => [$status, $values]) {

			// updatedAt posé à la main, voir testDeadlineCountsFromLastGesture().
			$eImport = $this->createImport(self::STRUCTURES[0], $status, $values + ['updatedAt' => date('Y-m-d H:i:s', \Clock::timestamp() - (ImportLib::ABANDON_DAYS * 86400 + 60))]);

			ImportLib::queueTreatment($this->getStructure(self::STRUCTURES[0]), $eImport);

			$this->assertEquals(1, \queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES), $label.' : la tâche est servie');
			$this->assertEquals(Import::CANCELLED, $this->getImport(self::STRUCTURES[0], $eImport)['status'], $label.' : sans geste depuis '.ImportLib::ABANDON_DAYS.' jours, l\'import est annulé');
			$this->assertEquals(0, $this->countTasks(ImportLib::TREAT), $label.' : et sa tâche est terminée');

		}

	}

	public function testConfirmedWarningGoesThrough(): void {

		$eImport = $this->createImport(self::STRUCTURES[0], Import::CREATED, ['warningOpening' => TRUE]);
		$eStructure = $this->getStructure(self::STRUCTURES[0]);

		ImportLib::queueTreatment($eStructure, $eImport);
		\queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES);

		$this->connect(self::STRUCTURES[0]);
		ImportLib::confirmWarningOpening($this->getImport(self::STRUCTURES[0], $eImport), TRUE);
		ImportLib::queueTreatment($eStructure, $eImport);

		$this->assertEquals(1, \queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES), 'la confirmation remet une tâche en file');
		$this->assertEquals(Import::FEEDBACK_REQUESTED, $this->getImport(self::STRUCTURES[0], $eImport)['status'], 'la reprise passe l\'avertissement confirmé et s\'arrête sur le journal inconnu');

	}

	public function testFinishedImportIsNotTreatedAgain(): void {

		$eImport = $this->createImport(self::STRUCTURES[0], Import::DONE);

		ImportLib::queueTreatment($this->getStructure(self::STRUCTURES[0]), $eImport);
		\queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES);

		$eImport = $this->getImport(self::STRUCTURES[0], $eImport);

		$this->assertEquals(Import::DONE, $eImport['status'], 'un import terminé repris par la file garde son statut');
		$this->assertEquals([], $eImport['rules'], 'et ses règles ne sont pas réextraites');

	}

	public function testFailureRestoresStatus(): void {

		$eImport = $this->createImport(self::STRUCTURES[0], Import::WAITING, ['rules' => ['journaux' => 'x', 'comptes' => 'x', 'comptesAux' => 'x', 'paiements' => 'x']]);

		ImportLib::queueTreatment($this->getStructure(self::STRUCTURES[0]), $eImport);
		\queue\QueueLib::run(ImportLib::TREAT, self::REFERENCES);

		$eTask = \queue\Task::model()
			->select(['status', 'tries'])
			->whereAction(ImportLib::TREAT)
			->whereReference('IN', self::REFERENCES)
			->get();

		$this->assertEquals(\queue\Task::PENDING, $eTask['status'], 'la tâche en échec reste en file');
		$this->assertEquals(1, $eTask['tries'], 'et compte un essai');
		$this->assertEquals(Import::WAITING, $this->getImport(self::STRUCTURES[0], $eImport)['status'], 'l\'import quitte IN_PROGRESS, dont la reprise ressortirait sans rien faire à l\'essai suivant');

	}

	public function testStructureWithoutAccountingOrMissing(): void {

		foreach([ImportLib::TREAT, DocumentLib::GENERATE] as $action) {

			\queue\QueueLib::push(self::STRUCTURE_WITHOUT_ACCOUNTING, $action, self::STRUCTURE_WITHOUT_ACCOUNTING);
			\queue\QueueLib::push(self::STRUCTURE_MISSING, $action, self::STRUCTURE_MISSING);

			$this->assertEquals(2, \queue\QueueLib::run($action, self::REFERENCES), $action.' : les deux tâches sont servies');
			$this->assertEquals(0, $this->countTasks($action), $action.' : une structure sans comptabilité ou disparue n\'a rien à traiter, la tâche est supprimée sans essai');

		}

	}

	public function testTwoStructuresServedByOneRun(): void {

		foreach(self::STRUCTURES as $structureId) {
			$this->createDocument($structureId, DocumentLib::SIG);
			DocumentLib::queueGeneration($this->getStructure($structureId));
		}

		$this->assertEquals(2, \queue\QueueLib::run(DocumentLib::GENERATE, self::REFERENCES), 'deux tâches servies par un seul passage');

		foreach(self::STRUCTURES as $structureId) {
			$this->assertEquals(Document::SUCCESS, $this->getGeneration($structureId, DocumentLib::SIG), 'le document de la structure #'.$structureId.' est généré dans sa base');
		}

		$this->assertEquals(0, $this->countTasks(DocumentLib::GENERATE), 'les deux tâches servies sont supprimées');

	}

	public function testFailingDocumentDoesNotHoldOthers(): void {

		$this->createDocument(self::STRUCTURES[0], self::TYPE_UNKNOWN);
		$this->createDocument(self::STRUCTURES[0], DocumentLib::INCOME_STATEMENT);

		DocumentLib::queueGeneration($this->getStructure(self::STRUCTURES[0]));
		\queue\QueueLib::run(DocumentLib::GENERATE, self::REFERENCES);

		$this->assertEquals(Document::SUCCESS, $this->getGeneration(self::STRUCTURES[0], DocumentLib::INCOME_STATEMENT), 'le document qui suit l\'échec est généré');
		$this->assertEquals(Document::WAITING, $this->getGeneration(self::STRUCTURES[0], self::TYPE_UNKNOWN), 'le document en échec attend l\'essai suivant');

		$eTask = \queue\Task::model()
			->select(['status', 'tries'])
			->whereAction(DocumentLib::GENERATE)
			->whereReference('IN', self::REFERENCES)
			->get();

		$this->assertEquals(\queue\Task::PENDING, $eTask['status'], 'la tâche reste en file');
		$this->assertEquals(1, $eTask['tries'], 'et compte un essai');

	}

	public function testLastTryMarksFailed(): void {

		$this->createDocument(self::STRUCTURES[0], self::TYPE_UNKNOWN);

		DocumentLib::queueGeneration($this->getStructure(self::STRUCTURES[0]));

		\queue\Task::model()
			->whereAction(DocumentLib::GENERATE)
			->whereReference('IN', self::REFERENCES)
			->update(['tries' => \queue\QueueLib::TRIES - 1]);

		\queue\QueueLib::run(DocumentLib::GENERATE, self::REFERENCES);

		$this->assertEquals(Document::FAIL, $this->getGeneration(self::STRUCTURES[0], self::TYPE_UNKNOWN), 'au dernier essai, le document part en échec, d\'où il se régénère à la main');
		$this->assertEquals(\queue\Task::FAILED, \queue\Task::model()->select(['status'])->whereAction(DocumentLib::GENERATE)->whereReference('IN', self::REFERENCES)->get()['status'], 'et la file abandonne la tâche');

	}

	public function testNothingToGenerateLeavesNoTransaction(): void {

		DocumentLib::queueGeneration($this->getStructure(self::STRUCTURES[0]));

		$this->assertEquals(1, \queue\QueueLib::run(DocumentLib::GENERATE, self::REFERENCES), 'la tâche est servie');
		$this->assertEquals(0, $this->countTasks(DocumentLib::GENERATE), 'sans document en attente, la tâche est supprimée, et non annulée pour une transaction restée ouverte');
		$this->assertFalse(Document::model()->inTransaction(), 'aucune transaction ne reste ouverte');

	}

	/**
	 * Relit la structure en entier et connecte sa base, puis rend le premier exercice que le décor
	 * lui déclare, lu par sa date de début.
	 */
	private function connect(int $structureId): FinancialYear {

		\structure\StructureLib::connectDatabase($this->getStructure($structureId));

		$startDate = \structure\FixtureLib::DECOR[$structureId]['financialYears'][0]['startDate'];

		$eFinancialYear = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStartDate($startDate)
			->get();

		if($eFinancialYear->empty()) {
			throw new \Exception('La structure #'.$structureId.' n\'a pas l\'exercice du '.$startDate.' que le décor lui déclare : rejouer structure/configure/fixtureAi write=1');
		}

		return $eFinancialYear;

	}

	private function getStructure(int $structureId): \structure\Structure {

		$eStructure = \structure\StructureLib::getById($structureId);

		if($eStructure->empty()) {
			throw new \Exception('Structure #'.$structureId.' introuvable : rejouer structure/configure/fixtureAi write=1');
		}

		return $eStructure;

	}

	private function createImport(int $structureId, string $status, array $values = []): Import {

		$eImport = new Import($values + [
			'financialYear' => $this->connect($structureId),
			'filename' => 'zzQueueAi.txt',
			'status' => $status,
			'content' => self::CONTENT_UNKNOWN_JOURNAL,
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		$this->imports[$structureId][] = $eImport;

		return $eImport;

	}

	private function getImport(int $structureId, Import $eImport): Import {

		$this->connect($structureId);

		return ImportLib::getById($eImport['id']);

	}

	private function createDocument(int $structureId, string $type): void {

		$eDocument = new Document([
			'financialYear' => $this->connect($structureId),
			'type' => $type,
			'generation' => Document::WAITING,
		]);

		Document::model()->insert($eDocument);

	}

	private function getGeneration(int $structureId, string $type): string {

		$this->connect($structureId);

		return Document::model()
			->select(['generation'])
			->whereType($type)
			->get()['generation'];

	}

	/**
	 * La tâche de reprise est en file, due dans $minutes, à la minute près : le report se compte en
	 * minutes entières arrondies au-dessus, et quelques secondes passent entre le décor et la lecture.
	 */
	private function assertPostponed(int $minutes, string $label): void {

		$eTask = \queue\Task::model()
			->select([
				'status',
				'tries',
				'delay' => new \Sql('TIMESTAMPDIFF(SECOND, NOW(), runAt)', 'int')
			])
			->whereAction(ImportLib::TREAT)
			->whereReference('IN', self::REFERENCES)
			->get();

		$this->assertEquals(\queue\Task::PENDING, $eTask['status'], $label.' : la tâche reste en file');
		$this->assertEquals(0, $eTask['tries'], $label.' : sans compter d\'essai');
		$this->assertTrue(abs($eTask['delay'] - $minutes * 60) <= 60, $label.' : due dans '.$minutes.' minutes, '.round($eTask['delay'] / 60).' lues');

	}

	private function countTasks(string $action): int {

		return \queue\Task::model()
			->whereAction($action)
			->whereReference('IN', self::REFERENCES)
			->count();

	}

}
?>
