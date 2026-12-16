<?php
namespace proof;

/**
 * Le rattachement et la mise à la corbeille du même justificatif, quand l'un est validé pendant que
 * l'autre s'écrit. Chaque geste a lu sa garde avant sa transaction (`acceptAttach()`, `acceptDelete()`) :
 * sans relecture sous verrou, tous deux passeraient, et un justificatif rapproché irait à la corbeille,
 * où plus aucun écran ne le montre ni ne permet de le détacher.
 *
 * - **attach()** relit chaque justificatif sous verrou et refuse celui qui n'est plus actif, sans rien
 *   écrire ;
 * - **delete()** recompte les rattachements par des lectures verrouillantes, qui voient un rattachement
 *   validé par une autre connexion, quand la vue de la transaction ne le voit pas.
 *
 * Lancement : dev/test package=proof file=AttachLock
 */
class AttachLockTest extends ProofFixtureTest {

	/** Les rattachements validés par une seconde connexion, que l'annulation du test ne défait pas. */
	private array $committed = [];

	public function init(): void {

		parent::init();

		// Un processus tué avant son tearDown() laisse en base la ligne de la seconde connexion. Elle se reconnaît
		// à ce que l'annulation du test a fait disparaître le justificatif et l'opération qu'elle cite.
		$cCashflow = Cashflow::model()
			->select('id')
			->join(Proof::model(), 'm1.proof = m2.id', 'LEFT')
			->join(\bank\Cashflow::model(), 'm1.cashflow = m3.id', 'LEFT')
			->where('m2.id IS NULL')
			->where('m3.id IS NULL')
			->getCollection();

		$this->committed = $cCashflow->getIds();
		$this->clean();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->clean();

	}

	private function clean(): void {

		// Hors du Lib : ces lignes ont été validées par une seconde connexion pour un justificatif que
		// l'annulation du test a fait disparaître, et CashflowLib::delete() relirait ce qu'elles citent.
		// Rien n'est à vérifier par build().
		if($this->committed !== []) {

			Cashflow::model()
				->whereId('IN', $this->committed)
				->delete();

			$this->committed = [];

		}

	}

	/** Le lien est construit sur un justificatif actif, qui part à la corbeille avant que attach() écrive. */
	public function testAttachRefusesAProofTrashedSinceBuild(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -14.0, 'Achat de tuteurs');
		$eProof = $this->depositOk();

		$fw = new \FailWatch();

		$eProofCashflow = new Cashflow();
		$eProofCashflow->build(['proof', 'cashflow'], ['proof' => $eProof['id'], 'cashflow' => $eCashflow['id']]);

		$this->assertTrue($fw->ok(), 'le lien se construit sur le justificatif actif : '.json_encode($fw->get()));

		ProofLib::delete(new Proof(['id' => $eProof['id']]));

		$this->assertTrue($fw->ok(), 'libre, le justificatif part à la corbeille : '.json_encode($fw->get()));
		$this->assertEquals(Proof::DELETED, $this->reload($eProof)['status'], 'il est à la corbeille');

		ProofLib::attach(new \Collection([$eProofCashflow]), new \Collection(), new \Collection());

		$this->assertTrue($fw->has('Cashflow::proof.attach'), 'le rattachement est refusé par le message de acceptAttach() : '.json_encode($fw->get()));
		$this->assertFalse(Cashflow::model()->whereProof($eProof)->exists(), 'et rien n\'est écrit');

	}

	/** Un rattachement validé par une autre connexion pendant que la suppression attend son verrou. */
	public function testDeleteSeesAnAttachCommittedElsewhere(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -21.0, 'Achat de filets');
		$eProof = $this->depositOk();

		$mCashflow = Cashflow::model();
		$table = '`'.$mCashflow->getDatabase().'`.`'.$mCashflow->getTable().'`';

		// La vue de la transaction du test est posée par cette lecture : ce que l'autre connexion valide
		// ensuite n'y paraît pas.
		$this->assertFalse($mCashflow->whereProof($eProof)->exists(), 'aucun rattachement au départ');

		// Hors du Lib : la ligne doit être validée par une autre connexion, et un Lib écrirait dans la
		// transaction du test. Le lien porte un justificatif et une opération que build() accepterait.
		$database = new \Database('proof');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');
		$database->beginTransaction();

		try {

			$database->exec('INSERT INTO '.$table.' (`proof`, `cashflow`, `createdAt`) VALUES ('.(int)$eProof['id'].', '.(int)$eCashflow['id'].', '.$database->quote(\Clock::datetime()).')');
			$this->committed[] = (int)$database->lastInsertId();
			$database->commit();

		} catch(\Throwable $e) {
			$database->rollBack();
			throw $e;
		}

		$this->assertFalse($mCashflow->whereProof($eProof)->exists(), 'la vue du test ne voit pas le rattachement validé ailleurs');

		$fw = new \FailWatch();

		ProofLib::delete(new Proof(['id' => $eProof['id']]));

		$this->assertTrue($fw->has('Proof::delete.attached'), 'la suppression voit le rattachement validé et se refuse : '.json_encode($fw->get()));
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'le justificatif reste hors de la corbeille');

	}

}
?>
