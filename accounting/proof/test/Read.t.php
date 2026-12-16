<?php
namespace proof;

/**
 * La lecture d'un justificatif par la file (`ReadLib`, lot 2) : ce qu'elle écrit, ce qu'elle ne
 * réécrit pas (R-08), ce qu'elle rend illisible (R-10), l'empreinte des pages
 * relue sous verrou et le rattrapage du cron `clean`.
 *
 * Ce que la lecture rend et écrit s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne lit une
 * pièce. Le décor vit dans la transaction du test, tâches de la file comprises.
 *
 * Lancement : dev/test package=proof file=Read
 */
class ReadTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	/** Ce que l'annuaire des entreprises simulé répond, par SIREN (`read()`). */
	const COMPANIES = [
		'000000018' => 'Les Graines du Causse',
		'000000026' => 'Restaurant Le Belvédère',
		'000000034' => 'Laiterie des Combes',
	];

	/** La TVA d'un total relu à 20 €, que la base et la TVA font au centime. */
	const VAT_20 = [['taux' => 5.5, 'base' => 18.96, 'tva' => 1.04]];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testADepositIsQueued(): void {

		$eProof = $this->depositOk();

		$this->assertEquals(Proof::READING, $this->reload($eProof)['reading'], 'le dépôt met le justificatif en lecture');

		$eTask = $this->getTask($eProof);

		$this->assertTrue($eTask->notEmpty(), 'une tâche attend dans la file');
		$this->assertEquals(self::DATE, $eTask['runAt'], 'un PDF se lit tout de suite');

	}

	/** Le rattrapage du cron `clean`, une tâche par cas. */
	public function testRescue(): void {

		$eProofDead = $this->depositOk();
		$eProofFailed = $this->depositOk();
		$eProofLost = $this->depositOk();
		$eProofWaiting = $this->depositOk();
		$eProofErased = $this->depositOk();

		// L'état des tâches est posé à la main : il vient du lanceur de la file, qu'aucun test ne fait tourner
		\queue\Task::model()->update($this->getTask($eProofDead), ['status' => \queue\Task::FAILED, 'tries' => \queue\QueueLib::TRIES]);
		\queue\Task::model()->update($this->getTask($eProofFailed), ['status' => \queue\Task::FAILED, 'tries' => 1]);
		\queue\Task::model()->delete($this->getTask($eProofLost));
		\queue\Task::model()->delete($this->getTask($eProofErased));

		// L'effacement est posé sans passer par la purge, qui supprime aussi les fichiers : seul `erasedAt` compte ici
		Proof::model()->update($eProofErased, ['erasedAt' => self::DATE]);

		ReadLib::rescue($this->eStructure);

		$this->assertEquals(Proof::UNREADABLE, $this->reload($eProofDead)['reading'], 'une tâche échouée au bout de ses essais rend le justificatif illisible');
		$this->assertEquals(self::DATE, $this->reload($eProofDead)['readAt'], 'daté');

		$this->assertEquals(Proof::UNREADABLE, $this->reload($eProofFailed)['reading'], 'une tâche échouée avant ses essais aussi');

		$this->assertTrue($this->getTask($eProofLost)->notEmpty(), 'une tâche perdue est repoussée');

		$this->assertEquals(Proof::READING, $this->reload($eProofWaiting)['reading'], 'une tâche en attente est laissée');
		$this->assertEquals(\queue\Task::PENDING, $this->getTask($eProofWaiting)['status'], 'telle quelle');

		$this->assertTrue($this->getTask($eProofErased)->empty(), 'un justificatif effacé n\'est jamais repoussé');

	}

	public function testTheNatureOfAnElectronicInvoice(): void {

		$this->assertEquals(Proof::INVOICE, ProofLib::getNatureByType(380, 16.88), 'une facture');
		$this->assertEquals(Proof::CREDIT_NOTE, ProofLib::getNatureByType(381, 16.88), 'un avoir');
		$this->assertEquals(Proof::CREDIT_NOTE, ProofLib::getNatureByType(261, 16.88), 'un avoir d\'autofacturation');
		$this->assertEquals(Proof::CREDIT_NOTE, ProofLib::getNatureByType(380, -16.88), 'une facture au total négatif');
		$this->assertEquals(Proof::INVOICE, ProofLib::getNatureByType(NULL, 0.0), 'sans type ni signe, une facture');

	}

	private function getTask(Proof $eProof): \queue\Task {

		return \queue\Task::model()
			->select(\queue\Task::getSelection())
			->whereReference($this->eStructure['id'])
			->whereAction(ReadLib::TREAT)
			->whereElement($eProof['id'])
			->get();

	}

}
?>
