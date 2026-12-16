<?php
namespace financialYear;

/**
 * L'annulation d'un import FEC pendant que la file l'écrit (chantier import-fec-libre-service, lot L1-1).
 *
 * Un import reste WAITING pendant toute la lecture de son fichier par `ImportLib::treatImport()`, statut
 * que l'annulation accepte. Deux gardes : `Import::acceptCancel()` refuse un import dont la tâche est
 * RUNNING, que la file a donc déjà lu ; et `treatImport()` ne passe d'un statut au suivant que depuis
 * celui qu'il a lu, pour une annulation acceptée avant que la file prenne la tâche mais arrivée en base
 * après sa lecture de l'import.
 *
 * La tâche vit dans la base commune, l'import dans celle de la structure : les deux s'écrivent dans la
 * transaction du test.
 *
 * Lancement : dev/test package=financialYear file=ImportCancel
 */
class ImportCancelTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/**
	 * L'annulation arrive en base après que la file a lu l'import : rien n'est écrit, il reste annulé.
	 */
	public function testCancelledAfterReadIsNotWritten(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eImport = $this->createImport($eFinancialYear, Import::WAITING);

		$eImportRead = ImportLib::getById($eImport['id']);

		// Le geste de fec:doCancel, sans sa page : seul compte le statut qu'il écrit.
		$eImportCancelled = ImportLib::getById($eImport['id']);
		$eImportCancelled['status'] = Import::CANCELLED;

		ImportLib::update($eImportCancelled, ['status']);

		$this->assertFalse(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), $eImportRead), 'le fichier n\'est pas écrit');

		$this->assertEquals(Import::CANCELLED, ImportLib::getById($eImport['id'])['status'], 'l\'import reste annulé');
		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereDescription('LIKE', 'zzCancelAi%')->count(), 'aucune ligne n\'est écrite');

	}

	/**
	 * Contrôle du contrôle : le même import, lu après son dernier changement de statut, s'écrit.
	 */
	public function testWaitingImportIsWritten(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eImport = $this->createImport($eFinancialYear, Import::WAITING);

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), ImportLib::getById($eImport['id'])), 'le fichier est écrit');

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'l\'import est terminé');
		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereDescription('LIKE', 'zzCancelAi%')->count(), 'ses deux lignes sont écrites');

	}

	/**
	 * L'annulation arrive en base après que la file a terminé l'import : elle est refusée, l'import garde
	 * ses écritures et son statut.
	 */
	public function testCancelledAfterDoneIsRefused(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eImport = $this->createImport($eFinancialYear, Import::WAITING);

		// Le geste de fec:doCancel, accepté par acceptCancel() tant que l'import attendait.
		$eImportCancelled = ImportLib::getById($eImport['id']);
		$this->assertTrue($eImportCancelled->acceptCancel(), 'l\'import en attente est annulable');
		$eImportCancelled['status'] = Import::CANCELLED;

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), ImportLib::getById($eImport['id'])), 'la file écrit le fichier avant l\'annulation');

		$fw = new \FailWatch();

		ImportLib::update($eImportCancelled, ['status']);

		$this->assertTrue($fw->has('Import::status.notCancellable'), 'l\'annulation est refusée');
		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'l\'import reste terminé');
		$this->assertEquals(2, \journal\Operation::model()->whereImport($eImport)->count(), 'ses deux lignes restent');

	}

	/**
	 * Un import arrêté sans issue (lot L1-3) : IN_PROGRESS laissé par un traitement mort en route, dont
	 * treatImport() ressort sans rien faire, ou FEEDBACK_TO_TREAT laissé par une reprise interrompue, qui
	 * n'a pas de tâche. L'annulation est acceptée, et la file qui le relirait ensuite n'écrit rien.
	 */
	public function testStoppedImportIsCancelled(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		foreach([Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT] as $status) {

			$eImport = $this->createImport($eFinancialYear, $status);
			$eImportRead = ImportLib::getById($eImport['id']);

			$fw = new \FailWatch();

			$eImportCancelled = ImportLib::getById($eImport['id']);
			$eImportCancelled['status'] = Import::CANCELLED;

			ImportLib::update($eImportCancelled, ['status']);

			$this->assertFalse($fw->has('Import::status.notCancellable'), $status.' : l\'annulation est acceptée');
			$this->assertEquals(Import::CANCELLED, ImportLib::getById($eImport['id'])['status'], $status.' : l\'import est annulé');

			$this->assertFalse(ImportLib::treatImport($eStructure, $eImportRead), $status.' : la file qui l\'avait lu n\'écrit rien');
			$this->assertEquals(Import::CANCELLED, ImportLib::getById($eImport['id'])['status'], $status.' : l\'import reste annulé');

		}

		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereDescription('LIKE', 'zzCancelAi%')->count(), 'aucune ligne n\'est écrite');

	}

	/**
	 * La remise en état qui suit une exception de treatImport() dans la file (treatByTask()). Elle se joue
	 * hors de treatByTask(), dont le rollBack() défairait la transaction du test et le décor avec : seuls
	 * comptent ici les statuts que l'import peut porter après ce rollBack().
	 */
	public function testFailureRestoresOnlyWhatTheQueueWrote(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		foreach([
			// statut lu par la file, statut en base au moment de l'exception, statut attendu après la remise en état
			[Import::WAITING, Import::IN_PROGRESS, Import::WAITING, 'pendant l\'extraction des règles, l\'import revient en attente'],
			[Import::CREATED, Import::WAITING, Import::CREATED, 'pendant la lecture des lignes, l\'import revient à son dépôt'],
			[Import::WAITING, Import::DONE, Import::DONE, 'après le commit, l\'import écrit reste terminé'],
			[Import::WAITING, Import::CANCELLED, Import::CANCELLED, 'l\'annulation arrivée entre-temps reste'],
		] as [$statusRead, $statusFailed, $statusExpected, $message]) {

			$eImport = $this->createImport($eFinancialYear, $statusFailed);

			new \ReflectionMethod(ImportLib::class, 'restoreStatus')->invoke(NULL, $eImport, $statusRead);

			$this->assertEquals($statusExpected, ImportLib::getById($eImport['id'])['status'], $message);

		}

	}

	public function testCancelRefusedWhileTaskRuns(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		foreach([Import::CREATED, Import::WAITING, Import::FEEDBACK_REQUESTED, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT] as $status) {

			$eImport = ImportLib::getById($this->createImport($eFinancialYear, $status)['id']);

			$this->assertTrue($eImport->acceptCancel(), $status.' sans tâche : annulable');

			$this->setTask($eImport, \queue\Task::PENDING);
			$this->assertTrue($eImport->acceptCancel(), $status.' à tâche PENDING : annulable, la file ne l\'a pas lu');

			$this->setTask($eImport, \queue\Task::FAILED);
			$this->assertTrue($eImport->acceptCancel(), $status.' à tâche FAILED : annulable, le traitement est arrêté');

			$this->setTask($eImport, \queue\Task::RUNNING);
			$this->assertFalse($eImport->acceptCancel(), $status.' à tâche RUNNING : refusé, la file l\'écrit peut-être');

		}

		$eImport = ImportLib::getById($this->createImport($eFinancialYear, Import::WAITING)['id']);

		// Les identifiants d'import ne sont uniques que dans la base d'une structure : la tâche d'une autre
		// structure peut porter le même.
		$this->setTask($eImport, \queue\Task::RUNNING, self::STRUCTURE + 1);
		$this->assertTrue($eImport->acceptCancel(), 'la tâche RUNNING d\'une autre structure ne refuse rien');

		$eImport = ImportLib::getById($this->createImport($eFinancialYear, Import::DONE)['id']);

		$this->assertFalse($eImport->acceptCancel(), 'un import terminé ne s\'annule pas, tâche ou non');

	}

	private function createImport(FinancialYear $eFinancialYear, string $status): Import {

		// Pas de build() : le décor pose l'import dans l'état où la file le trouve, que le dépôt seul n'écrit pas.
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzCancelAi.txt',
			'status' => $status,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", [
				'ACH|Achats||20260310|6010000|Achats|||F1|20260310|zzCancelAi achat charge|100,00|0,00',
				'ACH|Achats||20260310|4010000|Fournisseurs|||F1|20260310|zzCancelAi achat tiers|0,00|100,00',
			]),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		return $eImport;

	}

	/**
	 * La tâche de l'import dans l'état donné. Pas de TaskLib::upsert() : il ne laisse jamais une tâche
	 * RUNNING ni FAILED, états que seule la file pose.
	 */
	private function setTask(Import $eImport, string $status, int $reference = self::STRUCTURE): void {

		\queue\Task::model()
			->whereReference($reference)
			->whereAction(ImportLib::TREAT)
			->whereElement($eImport['id'])
			->delete();

		$eTask = new \queue\Task([
			'reference' => $reference,
			'action' => ImportLib::TREAT,
			'element' => $eImport['id'],
			'payload' => [],
			'status' => $status,
			'tries' => 0,
			'runAt' => new \Sql('NOW()'),
			'createdAt' => new \Sql('NOW()'),
		]);

		// Pas de build() : la tâche n'a pas de formulaire, et son statut est ici celui que la file aurait posé.
		\queue\Task::model()->insert($eTask);

	}

}
?>
