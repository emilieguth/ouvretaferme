<?php
namespace proof;

/**
 * Le motif d'un justificatif manquant (lot 6, L6a du chantier pieces-justificatives), sur l'opération
 * bancaire et sur la ligne de caisse :
 * - une marque « justificatif manquant » exige un motif, et le motif « Autre » une raison tapée ;
 * - le motif n'existe que sous cette marque : la retirer, passer à « pas de justificatif requis » ou
 *   rattacher un justificatif le remet à NULL, et un motif autre que « Autre » efface la raison ;
 * - la ligne de caisse rapprochée d'une opération qui n'a rien lui passe sa marque avec son motif.
 *
 * Lancement : dev/test package=proof file=ProofReason
 */
class ProofReasonTest extends ProofFixtureTest {

	public function testCashflowReasonIsRequired(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Achat de graines');

		$fw = $this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, NULL, NULL);
		$this->assertTrue($fw->has('Cashflow::proofReason.required'), 'sans motif, la marque est refusée : '.json_encode($fw->get()));

		$fw = $this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::OTHER, NULL);
		$this->assertTrue($fw->has('Cashflow::proofReasonText.required'), '« Autre » sans raison est refusé : '.json_encode($fw->get()));

		$this->assertEquals([NULL, NULL, NULL], $this->readCashflow($eCashflow), 'rien n\'est écrit après un refus');

		$this->assertTrue($this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::OTHER, 'Égaré au marché')->ok(), '« Autre » avec sa raison');
		$this->assertEquals([\bank\Cashflow::MISSING, \bank\Cashflow::OTHER, 'Égaré au marché'], $this->readCashflow($eCashflow), 'la marque, le motif et la raison sont écrits');

		$this->assertTrue($this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::LOST, 'Égaré au marché')->ok(), 'le motif change pour « Perdu »');
		$this->assertEquals([\bank\Cashflow::MISSING, \bank\Cashflow::LOST, NULL], $this->readCashflow($eCashflow), 'un motif autre que « Autre » efface la raison');

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::NOT_REQUIRED)->ok(), 'passée à « pas de justificatif requis »');
		$this->assertEquals([\bank\Cashflow::NOT_REQUIRED, NULL, NULL], $this->readCashflow($eCashflow), 'le motif tombe avec la marque');

		$this->assertTrue($this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::OTHER, 'Jamais envoyé')->ok(), 'de nouveau manquant');
		$this->assertTrue($this->markCashflow($eCashflow, NULL)->ok(), 'la marque se retire');
		$this->assertEquals([NULL, NULL, NULL], $this->readCashflow($eCashflow), 'retirer la marque efface le motif et la raison');

		$this->assertTrue($this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::NOT_RECEIVED, NULL)->ok(), 'marquée « Pas reçu »');
		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'justificatif rattaché');
		$this->assertEquals([NULL, NULL, NULL], $this->readCashflow($eCashflow), 'rattacher efface la marque et son motif');

		foreach(['Cashflow::proofReason.required', 'Cashflow::proofReasonText.required'] as $fail) {
			$this->assertTrue(\bank\AlertUi::getError($fail) !== NULL, $fail.' a son message');
		}

	}

	public function testCashReasonIsRequired(): void {

		$this->connectAs(\structure\Role::FULL);

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 6.0);

		$fw = $this->markCashWithReason($eCash, \cash\Cash::MISSING, NULL, NULL);
		$this->assertTrue($fw->has('Cash::proofReason.required'), 'sans motif, la marque est refusée : '.json_encode($fw->get()));

		$fw = $this->markCashWithReason($eCash, \cash\Cash::MISSING, \cash\Cash::OTHER, NULL);
		$this->assertTrue($fw->has('Cash::proofReasonText.required'), '« Autre » sans raison est refusé : '.json_encode($fw->get()));

		$this->assertTrue($this->markCashWithReason($eCash, \cash\Cash::MISSING, \cash\Cash::OTHER, 'Égaré au marché')->ok(), '« Autre » avec sa raison');
		$this->assertEquals([\cash\Cash::MISSING, \cash\Cash::OTHER, 'Égaré au marché'], $this->readCash($eCash), 'la marque, le motif et la raison sont écrits');

		$this->assertTrue($this->markCashWithReason($eCash, \cash\Cash::MISSING, \cash\Cash::NOT_RECEIVED, 'Égaré au marché')->ok(), 'le motif change pour « Pas reçu »');
		$this->assertEquals([\cash\Cash::MISSING, \cash\Cash::NOT_RECEIVED, NULL], $this->readCash($eCash), 'un motif autre que « Autre » efface la raison');

		$this->assertTrue($this->markCash($eCash, \cash\Cash::NOT_REQUIRED)->ok(), 'passée à « pas de justificatif requis »');
		$this->assertEquals([\cash\Cash::NOT_REQUIRED, NULL, NULL], $this->readCash($eCash), 'le motif tombe avec la marque');

		$this->assertTrue($this->markCashWithReason($eCash, \cash\Cash::MISSING, \cash\Cash::OTHER, 'Jamais envoyé')->ok(), 'de nouveau manquante');
		$this->assertTrue($this->attachCash($this->depositOk(), $eCash)->ok(), 'justificatif rattaché à la ligne');
		$this->assertEquals([NULL, NULL, NULL], $this->readCash($eCash), 'rattacher efface la marque, le motif et la raison');

		foreach(['Cash::proofReason.required', 'Cash::proofReasonText.required'] as $fail) {
			$this->assertTrue(\cash\AlertUi::getError($fail) !== NULL, $fail.' a son message');
		}

	}

	public function testMoveToCashflowCarriesTheReason(): void {

		$this->connectAs(\structure\Role::FULL);

		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 4.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -4.0, 'Achat de ficelle');

		$this->assertTrue($this->markCashWithReason($eCash, \cash\Cash::MISSING, \cash\Cash::OTHER, 'Ticket illisible')->ok(), 'ligne marquée « Autre »');

		CashLib::moveToCashflow($eCash, $eCashflow);

		$this->assertEquals([\bank\Cashflow::MISSING, \bank\Cashflow::OTHER, 'Ticket illisible'], $this->readCashflow($eCashflow), 'l\'opération reçoit la marque avec son motif et sa raison');
		$this->assertEquals([NULL, NULL, NULL], $this->readCash($eCash), 'la ligne n\'a plus ni marque ni motif');

		$eCashLost = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 5.0);
		$eCashflowMarked = $this->createBankCashflow(\bank\Cashflow::DEBIT, -5.0, 'Achat de piquets');

		$this->assertTrue($this->markCashWithReason($eCashLost, \cash\Cash::MISSING, \cash\Cash::LOST, NULL)->ok(), 'ligne marquée « Perdu »');
		$this->assertTrue($this->markCashflowWithReason($eCashflowMarked, \bank\Cashflow::MISSING, \bank\Cashflow::NOT_RECEIVED, NULL)->ok(), 'opération marquée « Pas reçu »');

		CashLib::moveToCashflow($eCashLost, $eCashflowMarked);

		$this->assertEquals([\bank\Cashflow::MISSING, \bank\Cashflow::NOT_RECEIVED, NULL], $this->readCashflow($eCashflowMarked), 'l\'opération déjà marquée garde son motif');
		$this->assertEquals([NULL, NULL, NULL], $this->readCash($eCashLost), 'celui de la ligne tombe');

	}

	/** Une ligne de caisse reflet montre le motif de son opération bancaire : le cahier se dessine sans lever. */
	public function testCashflowMirrorShowsTheReason(): void {

		$this->connectAs(\structure\Role::FULL);

		$eRegister = $this->createRegisterOpen(100.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -7.0, 'Retrait au distributeur');

		$this->assertTrue($this->markCashflowWithReason($eCashflow, \bank\Cashflow::MISSING, \bank\Cashflow::LOST, NULL)->ok(), 'opération marquée « Perdu »');

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => \cash\CashUi::getFirstDate(),
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::BANK_CASHFLOW,
			'cashflow' => $eCashflow,
			'amountIncludingVat' => 7.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Retrait au distributeur',
		]);

		\cash\CashLib::create($eCash); // Sans build() : la source BANK_CASHFLOW ne se saisit pas, l'import de l'opération la pose ainsi.

		$cCash = new \Collection([$eCash['id'] => \cash\CashLib::getById($eCash['id'])]);
		$this->assertTrue($cCash->first()->isCashflowMirror(), 'la ligne est le reflet de l\'opération');

		CashLib::fillCashes($cCash);

		$this->assertTrue(new ProofUi()->getTags($cCash->first()) !== '', 'la ligne reflet se dessine');
		$this->assertEquals(\bank\Cashflow::LOST, $cCash->first()['cashflow']['proofReason'], 'avec le motif de l\'opération');

	}

	/** La marque posée comme le panneau la pose : `build()` sur les trois propriétés. */
	private function markCashflowWithReason(\bank\Cashflow $eCashflow, string $proofStatus, ?string $proofReason, ?string $proofReasonText): \FailWatch {

		$fw = new \FailWatch();

		$properties = ['proofStatus', 'proofReason', 'proofReasonText'];

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$eCashflow->build($properties, ['proofStatus' => $proofStatus, 'proofReason' => $proofReason ?? '', 'proofReasonText' => $proofReasonText ?? '']);

		if($fw->ok()) {
			\bank\CashflowLib::update($eCashflow, $properties);
		}

		return $fw;

	}

	private function markCashWithReason(\cash\Cash $eCash, string $proofStatus, ?string $proofReason, ?string $proofReasonText): \FailWatch {

		$fw = new \FailWatch();

		$properties = ['proofStatus', 'proofReason', 'proofReasonText'];

		$eCash = \cash\CashLib::getById($eCash['id']);
		$eCash->build($properties, ['proofStatus' => $proofStatus, 'proofReason' => $proofReason ?? '', 'proofReasonText' => $proofReasonText ?? '']);

		if($fw->ok()) {
			\cash\CashLib::update($eCash, $properties);
		}

		return $fw;

	}

	private function readCashflow(\bank\Cashflow $eCashflow): array {

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);

		return [$eCashflow['proofStatus'], $eCashflow['proofReason'], $eCashflow['proofReasonText']];

	}

	private function readCash(\cash\Cash $eCash): array {

		$eCash = \cash\CashLib::getById($eCash['id']);

		return [$eCash['proofStatus'], $eCash['proofReason'], $eCash['proofReasonText']];

	}

}
