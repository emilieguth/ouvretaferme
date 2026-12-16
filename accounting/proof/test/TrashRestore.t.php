<?php
namespace proof;

/**
 * La sortie de corbeille (CL-56) : un justificatif mis à la corbeille revient parmi les justificatifs,
 * sans date de suppression, donc hors de portée du vidage. Seuls un justificatif écarté ou mis à la
 * corbeille se restaurent.
 *
 * Le journal de la sortie est éprouvé par `SecuringLog`, les propositions qui reviennent par
 * `Suggestion`, la paire gardée qui tient par `Match`. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=TrashRestore
 */
class TrashRestoreTest extends ProofFixtureTest {

	public function testRestoreFromTheTrash(): void {

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		$eProofDeleted = $this->reload($eProof);

		$this->assertEquals(Proof::DELETED, $eProofDeleted['status'], 'la suppression met à la corbeille');
		$this->assertTrue($eProofDeleted->acceptRestore(), 'un justificatif de la corbeille se restaure');

		ProofLib::restore($eProofDeleted);

		$eProofRestored = $this->reload($eProof);

		$this->assertEquals(Proof::ACTIVE, $eProofRestored['status'], 'sorti de la corbeille, il est de nouveau à rattacher');
		$this->assertEquals(NULL, $eProofRestored['deletedAt'], 'et n\'a plus de date de suppression');

		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+'.(ProofSetting::TRASH_DAYS + 1).' days')));

		ProofLib::purgeTrash();

		$this->assertTrue($this->reload($eProof)->notEmpty(), 'le vidage de la corbeille ne le touche plus');

	}

	/**
	 * La date annoncée est celle où la purge passe vraiment : le jour de la suppression ne compte pas,
	 * la purge part au lendemain des trente jours pleins, quelle que soit l'heure de son passage.
	 */
	public function testThePurgeDateIsTheDayThePurgeRuns(): void {

		$this->setClock('2026-10-08 15:00:00');

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		$cProof = new \Collection([$this->reload($eProof)]);
		ProofLib::fillPurgeDates($cProof);

		$this->assertEquals('2026-11-08', $cProof->first()['purgeDate'], 'supprimé le 08/10 à 15:00, il est annoncé supprimé définitivement le 08/11');

		$this->setClock('2026-11-07 23:59:00');
		ProofLib::purgeTrash();

		$this->assertTrue($this->reload($eProof)->notEmpty(), 'la veille, la purge le garde');

		$this->setClock('2026-11-08 04:40:00');
		ProofLib::purgeTrash();

		$this->assertTrue($this->reload($eProof)->empty(), 'le jour annoncé, la purge le supprime');

	}

	/**
	 * Mis à la corbeille avant que la file le lise, le justificatif y reste « Lecture en cours » : la
	 * tâche l'a sauté (`ReadLib::treatByTask()`) et le rattrapage ignore la corbeille. La restauration
	 * le remet dans la file (L3-40).
	 */
	public function testRestoreRelaunchesAnUnfinishedReading(): void {

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		// La tâche est retirée à la main, comme le lanceur de la file la retire après l'avoir sautée
		\queue\Task::model()->delete($this->getTask($eProof));

		ProofLib::restore($this->reload($eProof));

		$this->assertEquals(Proof::READING, $this->reload($eProof)['reading'], 'restauré, il est en lecture');
		$this->assertTrue($this->getTask($eProof)->notEmpty(), 'et une tâche attend dans la file');

	}

	/** La tâche du dépôt, déjà essayée une fois, est remise en attente au lieu d'être doublée. */
	public function testRestoreDoesNotDoubleAQueuedReading(): void {

		$eProof = $this->depositOk();

		$eTask = $this->getTask($eProof);

		// Un premier essai est posé à la main : le remettre à zéro est la trace que la restauration a poussé
		\queue\Task::model()->update($eTask, ['tries' => 1]);

		ProofLib::delete($eProof);
		ProofLib::restore($this->reload($eProof));

		$eTaskAfter = $this->getTask($eProof);

		$this->assertEquals(1, $this->countTasks($eProof), 'une seule tâche dans la file');
		$this->assertEquals([$eTask['id'], 0], [$eTaskAfter['id'], $eTaskAfter['tries']], 'c\'est celle du dépôt, remise en attente');

	}

	public function testRestoreDoesNotRereadAFinishedReading(): void {

		$eProof = $this->depositOk();

		// La lecture est posée finie sans passer par un modèle, que ce test n'éprouve pas, et sa tâche retirée
		// comme le lanceur la retire en fin de traitement
		Proof::model()->update($eProof, ['reading' => Proof::READ, 'readAt' => \Clock::datetime()]);
		\queue\Task::model()->delete($this->getTask($eProof));

		ProofLib::delete($eProof);
		ProofLib::restore($this->reload($eProof));

		$this->assertEquals(Proof::READ, $this->reload($eProof)['reading'], 'restauré, il reste lu');
		$this->assertEquals(0, $this->countTasks($eProof), 'et rien ne part dans la file');

	}

	public function testAnActiveProofIsNotRestored(): void {

		$eProof = $this->depositOk();

		$this->assertFalse($this->reload($eProof)->acceptRestore(), 'un justificatif à rattacher n\'a rien à restaurer');

	}

	/**
	 * La page lit `acceptDelete()` avant la transaction : un rattachement validé entre cette lecture et la
	 * suppression ne s'y voit pas, et c'est la relecture sous verrou de `ProofLib::delete()` qui refuse.
	 */
	public function testAProofAttachedSinceTheCheckIsNotDeleted(): void {

		$eProof = $this->depositOk();

		$this->assertTrue($this->reload($eProof)->acceptDelete(), 'contrôle du décor : la page autorise la suppression');

		$this->attachCashflow($eProof, $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.40, 'Rattachée après le contrôle', '2026-10-02'))->validate();

		$fw = new \FailWatch();

		ProofLib::delete($eProof);

		$this->assertTrue($fw->has('Proof::delete.attached'), 'la suppression est refusée : '.$fw);
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'et le justificatif reste à sa place');

	}

	public function testAProofTrashedSinceTheCheckIsNotDeletedTwice(): void {

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		$deletedAt = $this->reload($eProof)['deletedAt'];

		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+1 day')));

		$fw = new \FailWatch();

		ProofLib::delete($eProof);

		$this->assertTrue($fw->has('Proof::delete.status'), 'un second clic sur « Supprimer » est refusé : '.$fw);
		$this->assertEquals($deletedAt, $this->reload($eProof)['deletedAt'], 'et ne repousse pas la purge');

	}

	private function getTask(Proof $eProof): \queue\Task {

		return \queue\Task::model()
			->select(\queue\Task::getSelection())
			->whereReference($this->eStructure['id'])
			->whereAction(ReadLib::TREAT)
			->whereElement($eProof['id'])
			->get();

	}

	private function countTasks(Proof $eProof): int {

		return \queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(ReadLib::TREAT)
			->whereElement($eProof['id'])
			->count();

	}

}
?>
