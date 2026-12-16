<?php
namespace financialYear;

/**
 * L'avancement de l'étape Importer (chantier import-fec-libre-service, lot L1-3) : la phase d'un import
 * lue dans son statut et dans sa tâche de file, la clé qui sépare la lecture du fichier de l'écriture
 * des lignes, l'annulation refusée avec une phrase quand la file écrit, les confirmations d'un import
 * ancien qui n'annulent plus un import écrit entre-temps, les imports écrits d'un lot qui restent
 * jusqu'au dernier, et les étapes que la barre marque faites.
 *
 * La tâche vit dans la base commune, l'import dans celle de la structure : les deux s'écrivent dans la
 * transaction du test. La clé vit dans redis, hors de la transaction : chaque cas l'efface en sortant.
 *
 * Lancement : dev/test package=financialYear file=ImportProgress
 */
class ImportProgressTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/**
	 * Chacun des huit statuts, sous chaque état de tâche (annexe G, 5, du plan L1).
	 */
	public function testPhaseOfEachStatus(): void {

		$tasks = [
			'pending' => new \queue\Task(['status' => \queue\Task::PENDING]),
			'running' => new \queue\Task(['status' => \queue\Task::RUNNING]),
			'failed' => new \queue\Task(['status' => \queue\Task::FAILED]),
			'none' => new \queue\Task(),
		];

		$expected = [
			// statut => [pending, running sans clé, running avec clé, failed, sans tâche]
			Import::CREATED => [ImportLib::PHASE_WAITING, ImportLib::PHASE_READING, ImportLib::PHASE_WRITING, ImportLib::PHASE_STOPPED, ImportLib::PHASE_STOPPED],
			Import::WAITING => [ImportLib::PHASE_WAITING, ImportLib::PHASE_READING, ImportLib::PHASE_WRITING, ImportLib::PHASE_STOPPED, ImportLib::PHASE_STOPPED],
			Import::FEEDBACK_TO_TREAT => [ImportLib::PHASE_WAITING, ImportLib::PHASE_READING, ImportLib::PHASE_WRITING, ImportLib::PHASE_STOPPED, ImportLib::PHASE_STOPPED],
			// Reporté par treatByTask(), un import mort pendant l'extraction des règles retrouve une tâche PENDING
			Import::IN_PROGRESS => [ImportLib::PHASE_STOPPED, ImportLib::PHASE_READING, ImportLib::PHASE_READING, ImportLib::PHASE_STOPPED, ImportLib::PHASE_STOPPED],
			Import::DONE => array_fill(0, 5, ImportLib::PHASE_DONE),
			Import::FEEDBACK_REQUESTED => array_fill(0, 5, NULL),
			Import::CANCELLED => array_fill(0, 5, NULL),
			Import::REFUSED_INTERNAL => array_fill(0, 5, NULL),
			Import::WITHDRAWN => array_fill(0, 5, NULL),
		];

		$this->assertEquals(count(Import::model()->getPropertyEnum('status')), count($expected), 'chaque statut de l\'enum a sa ligne');

		foreach($expected as $status => [$pending, $running, $writing, $failed, $none]) {

			$eImport = new Import(['status' => $status, 'warningOpening' => FALSE, 'warningResume' => FALSE]);

			$this->assertEquals($pending, ImportLib::getPhase($eImport, $tasks['pending'], FALSE), $status.', tâche PENDING');
			$this->assertEquals($running, ImportLib::getPhase($eImport, $tasks['running'], FALSE), $status.', tâche RUNNING sans clé');
			$this->assertEquals($writing, ImportLib::getPhase($eImport, $tasks['running'], TRUE), $status.', tâche RUNNING avec clé');
			$this->assertEquals($failed, ImportLib::getPhase($eImport, $tasks['failed'], FALSE), $status.', tâche FAILED');
			$this->assertEquals($none, ImportLib::getPhase($eImport, $tasks['none'], FALSE), $status.', sans tâche');

		}

		// Un import lancé avant que la question des à-nouveaux ne se pose dans le parcours, puis celui de
		// l'écart de reprise : treatImport() les laisse en attente, la tâche servie, sans les arrêter.
		foreach([
			['warningOpening' => TRUE, 'openingAction' => NULL, 'warningOpeningAction' => NULL, 'warningResume' => FALSE],
			['warningOpening' => FALSE, 'warningResume' => TRUE, 'warningResumeAction' => NULL],
		] as $warning) {

			$eImport = new Import(['status' => Import::CREATED] + $warning);

			$this->assertEquals(ImportLib::PHASE_CONFIRMATION, ImportLib::getPhase($eImport, $tasks['none'], FALSE), 'un import qui attend une confirmation n\'est pas arrêté');
			$this->assertTrue(ImportLib::isWaitingConfirmation($eImport), 'treatImport() le laisse en attente');

		}

	}

	/**
	 * La phase d'un import en base suit sa tâche, et la clé posée par treatImport() avant sa transaction.
	 */
	public function testProgressFollowsTaskAndKey(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eImport = $this->createImport($this->financialYearByYear('2026'), Import::WAITING);

		try {

			$this->setTask($eImport, \queue\Task::PENDING);
			$eImportProgress = ImportLib::getProgress($eStructure)[$eImport['id']];

			$this->assertEquals(ImportLib::PHASE_WAITING, $eImportProgress['phase'], 'tâche PENDING : en attente');
			$this->assertTrue($eImportProgress['cancellable'], 'en attente, l\'import s\'annule');
			$this->assertEquals(2, $eImportProgress['lines'], 'ses deux lignes d\'écriture');

			$this->setTask($eImport, \queue\Task::RUNNING);
			$eImportProgress = ImportLib::getProgress($eStructure)[$eImport['id']];

			$this->assertEquals(ImportLib::PHASE_READING, $eImportProgress['phase'], 'tâche RUNNING sans clé : lecture du fichier');
			$this->assertFalse($eImportProgress['cancellable'], 'la file l\'a lu, il ne s\'annule plus');

			\Cache::redis()->set(ImportLib::getWritingKey($eStructure, $eImport), 1, 60);

			$this->assertEquals(ImportLib::PHASE_WRITING, ImportLib::getProgress($eStructure)[$eImport['id']]['phase'], 'tâche RUNNING avec clé : écriture des lignes');

			// La clé d'une autre structure qui porte le même id d'import ne dit rien de celui-ci
			\Cache::redis()->delete(ImportLib::getWritingKey($eStructure, $eImport));
			\Cache::redis()->set(ImportLib::getWritingKey(new \structure\Structure(['id' => self::STRUCTURE + 1]), $eImport), 1, 60);

			$this->assertEquals(ImportLib::PHASE_READING, ImportLib::getProgress($eStructure)[$eImport['id']]['phase'], 'la clé expirée ou absente rend la lecture, jamais une phase faite');

			$this->setTask($eImport, \queue\Task::RUNNING, self::STRUCTURE + 1);
			$eImportProgress = ImportLib::getProgress($eStructure)[$eImport['id']];

			$this->assertEquals(ImportLib::PHASE_STOPPED, $eImportProgress['phase'], 'la tâche d\'une autre structure ne fait pas avancer celui-ci');
			$this->assertTrue($eImportProgress['cancellable'], 'arrêté en attente, l\'import s\'annule');

		} finally {
			\Cache::redis()->delete(ImportLib::getWritingKey($eStructure, $eImport));
			\Cache::redis()->delete(ImportLib::getWritingKey(new \structure\Structure(['id' => self::STRUCTURE + 1]), $eImport));
		}

	}

	/**
	 * La clé ne survit pas à l'écriture : la phase d'un import écrit vient de la base.
	 */
	public function testTreatImportRemovesKey(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eImport = $this->createImport($this->financialYearByYear('2026'), Import::WAITING);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit');
		$this->assertFalse(\Cache::redis()->exists(ImportLib::getWritingKey($eStructure, $eImport)), 'la clé est effacée');
		$this->assertFalse(ImportLib::getProgress($eStructure)->offsetExists($eImport['id']), 'l\'import écrit sort de l\'avancement');

	}

	/**
	 * Le clic sur « Annuler cet import » tombé quand la tâche vient de passer RUNNING reçoit une phrase,
	 * et non une page introuvable.
	 */
	public function testCancelWhileWritingIsSaid(): void {

		$eImport = ImportLib::getById($this->createImport($this->financialYearByYear('2026'), Import::WAITING)['id']);

		$this->setTask($eImport, \queue\Task::RUNNING);

		$fw = new \FailWatch();
		$eImport->build(['status'], ['status' => Import::CANCELLED]);

		$this->assertTrue($fw->has('Import::status.running'), 'l\'annulation est refusée par son message : '.json_encode($fw->get()));
		$this->assertTrue(AlertUi::getError('Import::status.running') !== NULL, 'le message est écrit dans Alert.u.php');

		$this->setTask($eImport, \queue\Task::PENDING);

		$fw = new \FailWatch();
		$eImport->build(['status'], ['status' => Import::CANCELLED]);

		$this->assertTrue($fw->ok(), 'tâche PENDING : l\'annulation passe');

	}

	/**
	 * « Ne pas réaliser l'import » lu sur un import en attente, écrit quand la file l'a terminé : la garde
	 * de ImportLib::update() le refuse (annexe I, 1, du plan L1).
	 */
	public function testConfirmationDoesNotCancelDone(): void {

		foreach([
			'confirmWarningOpening' => fn(Import $eImport) => ImportLib::confirmWarningOpening($eImport, FALSE),
			'confirmWarningResume' => fn(Import $eImport) => ImportLib::confirmWarningResume($eImport, FALSE),
		] as $method => $cancel) {

			$eImport = $this->createImport($this->financialYearByYear('2026'), Import::CREATED, warning: TRUE);
			$eImportRead = ImportLib::getById($eImport['id']);

			Import::model()->update($eImport, ['status' => Import::DONE]);

			$fw = new \FailWatch();
			$cancel($eImportRead);

			$this->assertTrue($fw->has('Import::status.notCancellable'), $method.' : le refus se dit');
			$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], $method.' : l\'import reste terminé');

			$eImport = $this->createImport($this->financialYearByYear('2026'), Import::CREATED, warning: TRUE);
			$eImportRead = ImportLib::getById($eImport['id']);

			$cancel($eImportRead);

			$this->assertEquals(Import::CANCELLED, ImportLib::getById($eImport['id'])['status'], $method.' : contrôle du contrôle, l\'import en attente s\'annule');

		}

	}

	/**
	 * Un import lancé dans un lot de deux fichiers : celui qui est écrit reste dans l'avancement, en phase
	 * « Terminé », tant que l'autre avance, et le nombre de lignes vient de ce que le lancement a posé.
	 */
	public function testLotDoneStaysUntilLast(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eFinancialYear = $this->financialYearByYear('2026');

		$eImportDone = $this->createImport($eFinancialYear, Import::DONE);
		$eImportWaiting = $this->createImport($eFinancialYear, Import::WAITING);
		$eImportOther = $this->createImport($eFinancialYear, Import::DONE);

		foreach([$eImportDone, $eImportWaiting] as $eImport) {
			Import::model()->update($eImport, ['rules' => ['lancement' => ['etapes' => ['journals'], 'lot' => [$eImportDone['id'], $eImportWaiting['id']], 'lignes' => 7]]]);
		}

		$this->setTask($eImportWaiting, \queue\Task::PENDING);

		$cImport = ImportLib::getProgress($eStructure);

		$this->assertTrue($cImport->offsetExists($eImportDone['id']), 'l\'import écrit du lot reste dans l\'avancement');
		$this->assertEquals(ImportLib::PHASE_DONE, $cImport[$eImportDone['id']]['phase'] ?? NULL, 'il montre la phase « Terminé »');
		$this->assertFalse($cImport[$eImportDone['id']]['cancellable'] ?? TRUE, 'il ne s\'annule pas');
		$this->assertFalse($cImport->offsetExists($eImportOther['id']), 'un import écrit hors du lot n\'y entre pas');
		$this->assertEquals(7, $cImport[$eImportWaiting['id']]['lines'] ?? NULL, 'le nombre de lignes vient du lancement, pas du fichier');
		$this->assertTrue(ImportLib::isProgressing($cImport), 'le lot avance encore : la sonde continue');

		Import::model()->update($eImportWaiting, ['status' => Import::DONE]);

		$this->assertTrue(ImportLib::getProgress($eStructure)->empty(), 'le dernier écrit, tout le lot sort de l\'avancement');

		// Un import arrêté n'avance plus : la page se recharge pour le montrer, sans sonde
		Import::model()->update($eImportWaiting, ['status' => Import::IN_PROGRESS]);
		\queue\Task::model()->whereAction(ImportLib::TREAT)->whereElement($eImportWaiting['id'])->whereReference(self::STRUCTURE)->delete();

		$cImport = ImportLib::getProgress($eStructure);

		$this->assertEquals(ImportLib::PHASE_STOPPED, $cImport[$eImportWaiting['id']]['phase'] ?? NULL, 'IN_PROGRESS sans tâche : arrêté');
		$this->assertTrue($cImport[$eImportWaiting['id']]['cancellable'] ?? FALSE, 'arrêté, il s\'annule');
		$this->assertFalse(ImportLib::isProgressing($cImport), 'plus rien n\'avance');

	}

	/**
	 * L'écart de reprise d'amortissement d'un import dont l'exercice reste à créer : le dépôt l'a calculé
	 * sur le premier jour de l'exercice visé (read()), l'avancement le relit au même jour au lieu de lever
	 * une TypeError sur l'exercice vide.
	 */
	public function testResumeWithoutFinancialYear(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eFinancialYear = $this->financialYearByYear('2026');
		$firstDay = str_replace('-', '', $eFinancialYear['startDate']);

		$lines = [
			'AN|A nouveaux||'.$firstDay.'|28154000|Amortissement materiel|||AN|'.$firstDay.'|zzProgressAi reprise|0,00|123,45',
			'AN|A nouveaux||'.$firstDay.'|21540000|Materiel|||AN|'.$firstDay.'|zzProgressAi reprise|123,45|0,00',
		];

		$expected = \asset\AssetLib::getResumeDiscrepancies(
			ImportLib::extractANouveauAmortizationByClass(self::HEADER."\n".implode("\n", $lines), $eFinancialYear['startDate'])
		);

		if($this->assertDecorPresent($expected !== [], 'un écart de 123,45 entre les à-nouveaux et le registre') === FALSE) {
			return;
		}

		foreach([
			'sans exercice rattaché' => new FinancialYear(),
			'rattaché à son exercice' => $eFinancialYear,
		] as $case => $eFinancialYearImport) {

			$eImport = $this->createImport($eFinancialYearImport, Import::CREATED, lines: $lines);
			Import::model()->update($eImport, ['warningResume' => TRUE]);

			$eImportProgress = ImportLib::getProgress($eStructure)[$eImport['id']];

			$this->assertEquals(ImportLib::PHASE_CONFIRMATION, $eImportProgress['phase'], $case.' : il attend la confirmation');
			$this->assertEquals($expected, $eImportProgress['resumeDiscrepancies'] ?? NULL, $case.' : l\'écart est celui du premier jour de l\'exercice');

			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

		}

	}

	/**
	 * Les étapes que le lot a eues, que la barre de l'avancement marque faites.
	 */
	public function testLotSteps(): void {

		$cImport = new \Collection([new Import(['hasStatusQuestion' => FALSE, 'hasOpeningQuestion' => FALSE, 'resumeDiscrepancies' => []])]);
		$eImportQuestion = new Import(['hasStatusQuestion' => TRUE, 'hasOpeningQuestion' => FALSE, 'resumeDiscrepancies' => []]);

		$this->assertEquals([], ImportLib::getLotSteps(new \Collection(), ['j'], ['a'], [], [], [], [], [], TRUE), 'sans lot, aucune étape');
		$this->assertEquals([], ImportLib::getLotSteps($cImport, [], [], [], [], [], [], [], TRUE), 'un lot sans question va de Déposer à Importer');
		$this->assertEquals(['journals'], ImportLib::getLotSteps($cImport, ['j'], [], [], [], [], [], [], TRUE), 'un journal à rapprocher');
		$this->assertEquals(['accounts'], ImportLib::getLotSteps($cImport, [], [], ['p'], [], [], [], [], TRUE), 'un moyen de paiement seul ouvre l\'étape des comptes');
		$this->assertEquals(['exercises'], ImportLib::getLotSteps($cImport, [], [], [], [], [], [], ['g'], TRUE), 'un GAEC à compléter');
		$this->assertEquals(['exercises'], ImportLib::getLotSteps($cImport, [], [], [], [], [], [], [], FALSE), 'la TVA que l\'utilisateur ne peut pas dire');
		$this->assertEquals(['exercises', 'journals', 'accounts'], ImportLib::getLotSteps(new \Collection([$eImportQuestion]), ['j'], ['a'], [], [], [], [], [], TRUE), 'la clôture, un journal et un compte');
		$this->assertEquals(['thirdParties'], ImportLib::getLotSteps($cImport, [], [], [], ['t'], [], [], [], TRUE), 'un libellé de tiers à trancher');
		$this->assertEquals(['exercises', 'journals', 'accounts', 'thirdParties'], ImportLib::getLotSteps(new \Collection([$eImportQuestion]), ['j'], ['a'], [], ['t'], [], [], [], TRUE), 'les tiers viennent après les comptes');
		$this->assertEquals(['bank'], ImportLib::getLotSteps($cImport, [], [], [], [], ['2026-01-01' => []], [], [], TRUE), 'un exercice à rapprocher');
		$this->assertEquals(['thirdParties', 'bank'], ImportLib::getLotSteps($cImport, [], [], [], ['t'], ['2026-01-01' => []], [], [], TRUE), 'la banque vient après les tiers');

	}

	private function createImport(FinancialYear $eFinancialYear, string $status, bool $warning = FALSE, ?array $lines = NULL): Import {

		// Pas de build() : le décor pose l'import dans l'état où la file le trouve, que le dépôt seul n'écrit pas.
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzProgressAi.txt',
			'status' => $status,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines ?? [
				'ACH|Achats||20260310|6010000|Achats|||F1|20260310|zzProgressAi achat charge|100,00|0,00',
				'ACH|Achats||20260310|4010000|Fournisseurs|||F1|20260310|zzProgressAi achat tiers|0,00|100,00',
			]),
			'rules' => [],
			'warningOpening' => $warning,
			'warningResume' => $warning,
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
			->whereAction(ImportLib::TREAT)
			->whereElement($eImport['id'])
			->whereReference('IN', [self::STRUCTURE, self::STRUCTURE + 1])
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
