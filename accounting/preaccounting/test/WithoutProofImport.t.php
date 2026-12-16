<?php
namespace preaccounting;

/**
 * Une ligne de caisse passée en charge sans justificatif (lot 6, L6b du chantier pieces-justificatives,
 * R-93) à travers l'import au livre journal :
 * - la trace `isWithoutProof` passe à l'écriture de charge, et à elle seule, pas à la contrepartie en caisse ;
 * - le cumul de l'exercice est le même avant et après l'import : la ligne compte tant qu'elle n'est pas
 *   importée, son écriture ensuite, et jamais les deux ;
 * - une ligne sans la trace n'en donne aucune à ses écritures ;
 * - un justificatif rattaché retire la marque de la ligne, jamais celle de ses écritures déjà importées,
 *   et un détachement ou un retour en banque ne la repose pas (L3-38).
 *
 * Lancement : dev/test package=preaccounting file=WithoutProofImport
 */
class WithoutProofImportTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	public function testImportCarriesTheTraceAndKeepsTheCumul(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$cumulInitial = \proof\WithoutProofLib::getCumul($eFinancialYear);

		$eCash = $this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 38.40, 0.0, self::ACCOUNT_PURCHASE, [
			'isWithoutProof' => TRUE,
			'proofStatus' => \cash\Cash::MISSING,
		]);

		$this->assertEquals(round($cumulInitial + 38.40, 2), \proof\WithoutProofLib::getCumul($eFinancialYear), 'la ligne pas encore importée compte dans l\'exercice de sa date');
		$this->assertEquals($cumulInitial, \proof\WithoutProofLib::getCumul($eFinancialYear, eCashExcluded: $eCash), 'la ligne en cours de modification se retire du cumul');

		$this->importCash();

		$hash = \cash\CashLib::getById($eCash['id'])['accountingHash'];
		$this->assertTrue($hash !== NULL, 'la ligne est importée');

		$this->assertEquals([
			self::ACCOUNT_PURCHASE => TRUE,
			self::ACCOUNT_REGISTER => FALSE,
		], $this->readTraces($hash), 'seule l\'écriture de charge porte la trace');

		$this->assertEquals(round($cumulInitial + 38.40, 2), \proof\WithoutProofLib::getCumul($eFinancialYear), 'le cumul ne bouge pas à l\'import');
		$this->assertEquals($cumulInitial, \proof\WithoutProofLib::getCumul($eFinancialYear, $hash), 'le groupe d\'écritures en cours de modification se retire du cumul');

	}

	public function testImportWithoutTraceMarksNothing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCash = $this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 12.00, 0.0, self::ACCOUNT_PURCHASE);

		$this->importCash();

		$hash = \cash\CashLib::getById($eCash['id'])['accountingHash'];

		$this->assertEquals([
			self::ACCOUNT_PURCHASE => FALSE,
			self::ACCOUNT_REGISTER => FALSE,
		], $this->readTraces($hash), 'aucune écriture ne porte la trace');

	}

	/** L3-38 : justifiée avant l'import, la ligne n'est plus passée en charge, et l'import ne marque rien. */
	public function testJustifiedBeforeImportMarksNothing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCash = $this->createChargeWithoutProof(24.60);

		$this->attachProof($eCash);

		$eCash = \cash\CashLib::getById($eCash['id']);

		$this->assertEquals([FALSE, NULL, self::ACCOUNT_PURCHASE, 0.0], [$eCash['isWithoutProof'], $eCash['proofStatus'], $eCash['accountNumber'], $eCash['vatRate']], 'justifiée, la ligne n\'est plus passée en charge, son traitement reste');

		$this->importCash();

		$hash = \cash\CashLib::getById($eCash['id'])['accountingHash'];

		$this->assertEquals([
			self::ACCOUNT_PURCHASE => FALSE,
			self::ACCOUNT_REGISTER => FALSE,
		], $this->readTraces($hash), 'l\'import ne marque aucune écriture');

	}

	/**
	 * L3-38 et R-98 : justifiée après l'import, la ligne perd sa marque mais ses écritures la gardent,
	 * et sont justifiées par le chemin de la caisse, ce qui ouvre à l'édition la proposition de R-98.
	 */
	public function testJustifiedAfterImportKeepsTheEntriesTrace(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCash = $this->createChargeWithoutProof(31.20);

		$this->importCash();

		$hash = \cash\CashLib::getById($eCash['id'])['accountingHash'];

		$this->attachProof($eCash);

		$this->assertFalse(\cash\CashLib::getById($eCash['id'])['isWithoutProof'], 'la ligne justifiée n\'est plus passée en charge');

		$this->assertEquals([
			self::ACCOUNT_PURCHASE => TRUE,
			self::ACCOUNT_REGISTER => FALSE,
		], $this->readTraces($hash), 'rien ne change d\'office sur les écritures');

		$this->assertEquals([$hash], \proof\OperationLib::getHashesWithProof([$hash]), 'elles sont justifiées par la ligne de caisse');

	}

	/** L3-38 : détacher le justificatif ne remet pas la marque, la ligne redevient à justifier. */
	public function testDetachDoesNotMarkAgain(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCash = $this->createChargeWithoutProof(18.00);

		$eProofCash = $this->attachProof($eCash);

		\proof\CashLib::delete($eProofCash);

		$eCash = \cash\CashLib::getById($eCash['id']);

		$this->assertEquals([FALSE, NULL], [$eCash['isWithoutProof'], $eCash['proofStatus']], 'la marque ne revient pas');

	}

	/** L3-38 : la marque qui passe à l'opération bancaire n'est pas une justification, la ligne la garde. */
	public function testMoveToCashflowKeepsTheTrace(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCash = $this->createChargeWithoutProof(42.00);
		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 42.00, 'Retrait du décor');

		\proof\CashLib::moveToCashflow($eCash, $eCashflow);

		$eCash = \cash\CashLib::getById($eCash['id']);

		$this->assertEquals(NULL, $eCash['proofStatus'], 'la demande de pièce passe à l\'opération bancaire');
		$this->assertTrue($eCash['isWithoutProof'], 'la ligne reste passée en charge');

	}

	private function createChargeWithoutProof(float $amount): \cash\Cash {

		return $this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, 0.0, self::ACCOUNT_PURCHASE, [
			'isWithoutProof' => TRUE,
			'proofStatus' => \cash\Cash::MISSING,
		]);

	}

	/**
	 * Le dépôt puis le rattachement tels que le menu des justificatifs les fait, `build()` compris : le
	 * rattachement d'une ligne marquée doit être accepté (`proof/page/proof.p.php`, `doCreate`).
	 */
	private function attachProof(\cash\Cash $eCash): \proof\Cash {

		$fw = new \FailWatch();

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => '%PDF-1.4'."\n".'% justificatif '.bin2hex(random_bytes(16))."\n".'%%EOF']);

		$eProof = new \proof\Proof();
		$eProof->build(['fileName'], ['fileName' => 'ticket-caisse.pdf']);

		if($fw->ko()) {
			throw new \Exception('dépôt refusé : '.json_encode($fw->get()));
		}

		\proof\ProofLib::create($eProof, $eFile);

		$eProofCash = new \proof\Cash();
		$eProofCash->build(['proof', 'cash'], ['proof' => $eProof['id'], 'cash' => $eCash['id']], new \PropertyList('create'));

		if($fw->ko()) {
			throw new \Exception('rattachement refusé : '.json_encode($fw->get()));
		}

		\proof\CashLib::create($eProofCash);

		return $eProofCash;

	}

	/** La trace de chaque écriture du groupe, par classe de compte. */
	private function readTraces(string $hash): array {

		$traces = [];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'isWithoutProof'])
			->whereHash($hash)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$traces[rtrim($eOperation['accountLabel'], '0')] = $eOperation['isWithoutProof'];
		}

		ksort($traces);

		return $traces;

	}

}
?>
