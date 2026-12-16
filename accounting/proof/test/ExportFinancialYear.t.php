<?php
namespace proof;

/**
 * G2-5 : le ZIP d'un exercice emporte ce que le justificatif justifie, et non la date de son dépôt.
 * Rattaché, il suit l'opération ou l'écriture ; sinon sa date ; sinon son dépôt. Après la fin du
 * dernier exercice, il part avec le dernier. L'effacement garde sa règle (CL-25), que ces cas ne
 * touchent pas.
 *
 * L'exercice précédent est celui de la structure du décor, que chaque cas déclare avant de s'en
 * servir : en monter un dans la transaction demanderait d'en clore un, ce que ces cas n'éprouvent pas.
 *
 * Lancement : dev/test package=proof file=ExportFinancialYear
 */
class ExportFinancialYearTest extends ProofFixtureTest {

	public function testDepositFollowsItsDate(): void {

		if($this->requirePrevious() === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->setDate($this->depositOk(), $this->getPrevious()['startDate']);

		$this->assertTrue($this->inExport($eProof, $this->getPrevious()), 'déposé aujourd\'hui, daté de l\'exercice précédent, il part avec lui');
		$this->assertFalse($this->inExport($eProof, $this->getCurrent()), 'et pas avec l\'exercice de son dépôt');

	}

	public function testDepositWithoutDateFollowsItsDeposit(): void {

		$eProof = $this->depositOk();

		$this->assertTrue($this->inExport($eProof, $this->getCurrent()), 'sans date, il suit son dépôt');
		$this->assertTrue($this->getLast()['id'] === $this->getCurrent()['id'] or $this->inExport($eProof, $this->getLast()) === FALSE, 'et pas le dernier exercice quand il en suit un autre');

	}

	public function testDateAfterLastFollowsLast(): void {

		$this->connectAs(\structure\Role::FULL);

		$eFinancialYear = $this->getLast();
		$eProof = $this->setDate($this->depositOk(), date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 month')));

		$this->assertTrue($this->inExport($eProof, $eFinancialYear), 'daté après la fin du dernier exercice, il part avec le dernier');

	}

	public function testAttachedFollowsTheCashflow(): void {

		if($this->requirePrevious() === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$eFinancialYearPrevious = $this->getPrevious();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -14.0, 'Achat de piquets', $eFinancialYearPrevious['endDate']);

		$eProof = $this->setDate($this->depositOk(), $this->getCurrent()['startDate']);
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'rattaché à une opération de l\'exercice précédent');

		$this->assertTrue($this->inExport($eProof, $eFinancialYearPrevious), 'il part avec l\'exercice de l\'opération');
		$this->assertFalse($this->inExport($eProof, $this->getCurrent()), 'et pas avec celui de sa date');
		$this->depositOk();

		$cFinancialYear = ExportLib::getFinancialYears();

		$this->assertTrue($cFinancialYear->count() > 1, 'un justificatif dans l\'exercice en cours ajoute son exercice à la liste');

		$this->assertEquals($eFinancialYearPrevious['id'], $cFinancialYear->first()['id'], 'l\'exercice clos est proposé en tête');
		foreach($cFinancialYear as $eFinancialYear) {
			$this->assertTrue($eFinancialYear instanceof \financialYear\FinancialYear, 'la liste ne rend que des exercices, pas leurs copies en tableau');
		}

	}

	public function testAttachedFollowsTheEntry(): void {

		if($this->requirePrevious() === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$hash = $this->createOperationGroup(14.0, 'Achat de piquets');

		$eProof = $this->setDate($this->depositOk(), $this->getPrevious()['startDate']);
		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'rattaché à une écriture de l\'exercice courant');

		$this->assertTrue($this->inExport($eProof, $this->getCurrent()), 'il part avec l\'exercice de l\'écriture');
		$this->assertFalse($this->inExport($eProof, $this->getPrevious()), 'et pas avec celui de sa date');

	}

	public function testTrashIsNotExported(): void {

		$eProof = $this->depositOk();
		ProofLib::delete($eProof);

		$this->assertFalse($this->inExport($eProof, $this->getCurrent()), 'la corbeille ne part pas');

	}

	private function inExport(Proof $eProof, \financialYear\FinancialYear $eFinancialYear): bool {

		return ExportLib::getByFinancialYear($eFinancialYear, ProofUi::p('folder')->values)->offsetExists($eProof['id']);

	}

	/** L'exercice du jour, celui du dépôt. */
	private function getCurrent(): \financialYear\FinancialYear {

		return $this->getFinancialYear();

	}

	/** Le dernier exercice, qui peut suivre celui du jour. */
	private function getLast(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getAll()->first();

	}

	private function getPrevious(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getByDate(date('Y-m-d', strtotime($this->getCurrent()['startDate'].' - 1 day')));

	}

	private function requirePrevious(): bool {

		return $this->assertTrue($this->getPrevious()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice qui précède son dernier');

	}

	/** La date telle que la fiche la corrige : `build()` puis `update()`. */
	private function setDate(Proof $eProof, string $date): Proof {

		$fw = new \FailWatch();

		$eProof = $this->reload($eProof);
		$eProof->build(['date'], ['date' => $date]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		ProofLib::update($eProof, ['date']);

		return $this->reload($eProof);

	}

}
?>
