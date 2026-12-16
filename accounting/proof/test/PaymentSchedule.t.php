<?php
namespace proof;

/**
 * L'échéancier et les échéances d'un appel de cotisations (chantier pieces-justificatives, lot
 * echeanciers) :
 * - la lecture n'écrit les échéances que lorsqu'elles se confirment entre elles et avec la pièce, et
 *   signale le doute sinon ;
 * - seuls l'échéancier et l'appel de cotisations les gardent ;
 * - chaque échéance ouverte se propose contre le prélèvement de son montant dans sa fenêtre, jamais le
 *   total, et l'échéancier reste proposé une fois rattaché à la première ;
 * - un total corrigé, un rangement en dossier ou deux échéances qui se disputent un prélèvement arrêtent
 *   les propositions.
 *
 * Ce que la lecture rend et écrit s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne lit une
 * pièce. Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=PaymentSchedule
 */
class PaymentScheduleTest extends ProofFixtureTest {

	const DATE = '2026-12-20 10:00:00';

	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAuthor();

	}

	public function testEachInstallmentIsProposed(): void {

		[$first, $second] = [$this->getAmount(), $this->getAmount()];

		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$first, 'PRLV FOURNISSEUR', '2026-10-06');
		$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$second, 'PRLV FOURNISSEUR', '2026-11-06');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -round($first + $second, 2), 'PRLV FOURNISSEUR', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$second, 'PRLV FOURNISSEUR', '2026-11-13');

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => $first], ['date' => '2026-11-05', 'amount' => $second]]);

		$this->assertEquals([$eCashflowFirst['id'], $eCashflowSecond['id']], $this->getProposed($eProof), 'chaque échéance trouve son prélèvement, jamais le total ni un prélèvement hors de sa fenêtre');

		$eProofProposed = $this->reload($eProof);
		SuggestionLib::fillProofs(new \Collection([$eProofProposed]));

		$installmentsProposed = [];

		foreach($eProofProposed['cSuggestion'] as $eSuggestion) {
			$installmentsProposed[$eSuggestion['cashflow']['id']] = $eSuggestion['installment'];
		}

		$this->assertEquals([
			$eCashflowFirst['id'] => ['date' => '2026-10-05', 'amount' => $first],
			$eCashflowSecond['id'] => ['date' => '2026-11-05', 'amount' => $second],
		], $installmentsProposed, 'chaque proposition porte l\'échéance qu\'elle règle, que l\'écran montre en face de l\'opération');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowFirst)->ok(), 'contrôle du décor : la première échéance se rattache');

		$this->assertEquals([$eCashflowSecond['id']], $this->getProposed($eProof), 'le rattachement garde la proposition de la suivante, sans attendre la tâche');

		$this->match();

		$this->assertEquals([$eCashflowSecond['id']], $this->getProposed($eProof), 'rattaché, l\'échéancier reste proposé pour la suivante');
		$this->assertTrue(SuggestionLib::getProposedBySource([Suggestion::CASHFLOW])->offsetExists($eProof['id']), 'et la page des rapprochements le garde');

		$cProofReconciliate = new \Collection();

		foreach(\preaccounting\ReconciliateLib::getWaiting($this->getStructureFull())['cCashflow'] as $eCashflow) {
			foreach($eCashflow['cSuggestionProof'] as $eSuggestion) {
				$cProofReconciliate[$eSuggestion['proof']['id']] = $eSuggestion['proof'];
			}
		}

		$this->assertTrue($cProofReconciliate->offsetExists($eProof['id']), 'la page des rapprochements le montre');
		$this->assertTrue($cProofReconciliate[$eProof['id']]->acceptCorrect(), 'et sait qu\'il se corrige encore, ses rattachements lus');

		$eProof = $this->reload($eProof);
		ProofLib::fillLinks(new \Collection([$eProof]));
		SuggestionLib::fillProofs(new \Collection([$eProof]));

		$this->assertTrue($eProof->isProposed(), 'sa fiche montre la proposition de la suivante');

		$this->assertEquals([TRUE, FALSE], array_column(SuggestionLib::getInstallmentsWithSettled($eProof), 'settled'), 'la fiche dit la première réglée, la seconde ouverte');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowSecond)->ok(), 'contrôle du décor : la seconde se rattache');
		$this->match();

		$this->assertEquals([], $this->getProposed($eProof), 'toutes réglées, il n\'attend plus rien');

	}

	public function testAWrongTotalStopsTheProposals(): void {

		[$first, $second] = [$this->getAmount(), $this->getAmount()];

		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$first, 'PRLV FOURNISSEUR', '2026-10-06');

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => $first], ['date' => '2026-11-05', 'amount' => $second]]);

		$this->assertEquals([$eCashflowFirst['id']], $this->getProposed($eProof), 'contrôle du décor : la première échéance est proposée');

		$eProof['amount'] = round($first + $second + 1, 2);
		ProofLib::update($eProof, ['amount']);

		$this->assertEquals(NULL, $this->reload($eProof)->getInstallments(), 'le total corrigé ne confirme plus les échéances');
		$this->assertEquals([], $this->getProposed($eProof), 'et rien ne se propose plus, ni échéance, ni total');

	}

	public function testAFolderEndsTheProposals(): void {

		[$first, $second] = [$this->getAmount(), $this->getAmount()];

		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$first, 'PRLV FOURNISSEUR', '2026-10-06');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$second, 'PRLV FOURNISSEUR', '2026-11-06');

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => $first], ['date' => '2026-11-05', 'amount' => $second]]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowFirst)->ok(), 'contrôle du décor : la première échéance se rattache');

		$eProof['folder'] = Proof::INSURANCE;
		ProofLib::update($eProof, ['folder']);

		$this->match();

		$this->assertEquals([], $this->getProposed($eProof), 'rangé dans un dossier, l\'échéancier rattaché n\'attend plus rien');

		$eProof['date'] = '2026-10-02';
		ProofLib::update($eProof, ['date']);

		$this->assertEquals([], $this->getProposed($eProof), 'pas même recomparé après une correction');

	}

	/** Deux échéances du même montant dont les fenêtres contiennent le même prélèvement : rien ne dit laquelle il règle. */
	public function testDisputedInstallmentsAreNotProposed(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV FOURNISSEUR', '2026-10-09');

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => $amount], ['date' => '2026-10-12', 'amount' => $amount]]);

		$this->assertEquals([], $this->getProposed($eProof), 'aucune proposition');

	}

	public function testAScheduleWithoutInstallmentsIsNotProposed(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV FOURNISSEUR', '2026-10-02');

		$eProof = $this->writeSchedule(NULL, $amount);

		$this->assertEquals([], $this->getProposed($eProof), 'son total ne règle aucun paiement');

	}

	/** Aucun prélèvement ne vaut un échéancier à coup sûr, pas même celui de son total qui cite son numéro. */
	public function testAScheduleIsNeverQuasiSure(): void {

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => 100.0], ['date' => '2026-11-05', 'amount' => 100.0]]);

		$eProof['number'] = 'EC58213';
		ProofLib::update($eProof, ['number']);

		$eCashflow = new \bank\Cashflow(['amount' => -200.0, 'date' => '2026-10-02', 'memo' => 'PRLV EC58213', 'name' => NULL]);

		$this->assertFalse(SuggestionLib::isQuasiSure($this->reload($eProof), $eCashflow), 'l\'échéancier');

		$eProof['nature'] = Proof::INVOICE;
		ProofLib::update($eProof, ['nature']);

		$this->assertTrue(SuggestionLib::isQuasiSure($this->reload($eProof), $eCashflow), 'contrôle du décor : la même pièce en facture l\'est');

	}

	/** Un second prélèvement du montant d'une échéance déjà réglée, dans sa fenêtre, ne la règle pas deux fois. */
	public function testASettledInstallmentIsNotProposedAgain(): void {

		[$first, $second] = [$this->getAmount(), $this->getAmount()];

		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$first, 'PRLV FOURNISSEUR', '2026-10-06');

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => $first], ['date' => '2026-11-05', 'amount' => $second]]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowFirst)->ok(), 'contrôle du décor : la première échéance se rattache');

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$first, 'PRLV FOURNISSEUR', '2026-10-08');

		$this->match();

		$this->assertEquals([], $this->getProposed($eProof), 'la première est réglée, la seconde attend son prélèvement');

	}

	/** Le total d'un échéancier n'est la charge d'aucune opération : la saisie ne s'en propose pas. */
	public function testAScheduleIsNotAVatRefundInvoice(): void {

		$eProof = $this->reload($this->writeSchedule([['date' => '2026-10-05', 'amount' => 100.0], ['date' => '2026-11-05', 'amount' => 100.0]]));

		// La TVA qu'une nature précédente a laissée en base, posée en mémoire : aucun geste du produit ne
		// l'écrit sur un échéancier, c'est le cas d'une facture corrigée en échéancier qui la garde
		$eProof['vatByRate'] = [['rate' => 20.0, 'base' => 166.67, 'amount' => 33.33]];
		$eProof['thirdPartyName'] = 'Fournisseur du décor';
		$eProof['number'] = 'E-2026-01';

		$this->assertEquals(NULL, \vat\DeclarationProofLib::getInvoice($eProof), 'un échéancier n\'entre pas dans une demande de remboursement de TVA');

		$eProof['nature'] = Proof::INVOICE;

		$this->assertTrue(\vat\DeclarationProofLib::getInvoice($eProof) !== NULL, 'contrôle du décor : la même pièce en facture y entre');

	}

	public function testAScheduleIsNotWritable(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eProof = $this->writeSchedule([['date' => '2026-10-05', 'amount' => 100.0], ['date' => '2026-11-05', 'amount' => 100.0]]);

		$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'l\'échéancier non rapproché ne se saisit pas : aucune échéance n\'est prélevée (PaymentScheduleWriting)');

		$eProof['nature'] = Proof::INVOICE;
		ProofLib::update($eProof, ['nature']);

		$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'contrôle du décor : la même pièce en facture se saisit');

		$eProof['nature'] = Proof::SOCIAL_CONTRIBUTION;
		ProofLib::update($eProof, ['nature']);

		$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'un appel de cotisations à échéances confirmées ne se saisit pas non plus');

		$eProof['installments'] = NULL;
		ProofLib::update($eProof, ['installments']);

		$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'sans échéances, l\'appel de cotisations se saisit');

	}

	/**
	 * Un échéancier lu, ses valeurs écrites par `ProofLib::update()`, le chemin d'une lecture. Sans `build()`,
	 * qui vérifierait les valeurs postées d'une correction : les échéances ne se saisissent pas, seule la
	 * lecture les écrit, et le cas pose exactement celles qu'il éprouve.
	 */
	private function writeSchedule(?array $installments, ?float $amount = NULL): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::PAYMENT_SCHEDULE;
		$eProof['direction'] = Proof::IN;
		$eProof['amount'] = $amount ?? round(array_sum(array_column($installments, 'amount')), 2);
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['installments'] = $installments;

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'amount', 'date', 'currency', 'installments']);

		return $this->reload($eProof);

	}

	/** Les opérations proposées au justificatif, triées. */
	private function getProposed(Proof $eProof): array {

		$ids = [];

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {
			if($eSuggestion['status'] === Suggestion::PROPOSED and $eSuggestion['source'] === Suggestion::CASHFLOW) {
				$ids[] = $eSuggestion['cashflow']['id'];
			}
		}

		sort($ids);

		return $ids;

	}

	/** Un montant qu'aucune opération de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(10000, 99999) / 100;
		} while(\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists());

		return $amount;

	}

	private function match(): void {

		MatchLib::treatByTask(new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $this->eStructure['id'],
			'tries' => 0,
		]));

	}

}
?>
