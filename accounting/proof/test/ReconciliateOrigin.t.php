<?php
namespace proof;

/**
 * Les gestes d'une proposition de justificatif depuis la page des rapprochements (lot page unique,
 * bout 2) : « Rattacher » et « Ignorer » aboutissent, poussent la tâche qui rend l'opération aux autres
 * justificatifs, et rechargent la page, dont chaque geste change le classement. Depuis la banque, un
 * rejet redessine la marque de l'opération avec l'indice qui lui reste.
 *
 * Les propositions se calculent par `ProofLib::update()`, comme dans `SuggestionScreen.t.php`, dont ce
 * fichier reprend la lecture écrite et le tirage des montants. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=ReconciliateOrigin
 */
class ReconciliateOriginTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testAnAcceptFromThePageAttachesAndReloads(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rattaché depuis la page', '2026-10-02');
		$eProof = $this->readProof($amount, 'rattache-page.pdf');

		$eSuggestion = SuggestionLib::getProposedByCashflow($eCashflow)->first();

		if($this->assertDecorPresent($eSuggestion->notEmpty(), 'un justificatif proposé à l\'opération') === FALSE) {
			return;
		}

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$this->connectAuthor();

		$action = $this->runPage('doAccept', 'POST', ['id' => (string)$eProof['id'], 'suggestion' => (string)$eSuggestion['id'], 'origin' => 'reconciliate'], 'proof/proof');

		$this->assertTrue($action instanceof \ReloadAction, 'la page des rapprochements se recharge');
		$this->assertTrue(Cashflow::model()->whereProof($eProof)->whereCashflow($eCashflow)->exists(), 'le justificatif est rattaché à l\'opération proposée');
		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'le rattachement pousse la tâche');

	}

	public function testARejectionFromThePageRejectsAndReloads(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat ignoré depuis la page', '2026-10-02');
		$eProof = $this->readProof($amount, 'ignore-page.pdf');

		$eSuggestion = SuggestionLib::getProposedByCashflow($eCashflow)->first();

		if($this->assertDecorPresent($eSuggestion->notEmpty(), 'un justificatif proposé à l\'opération') === FALSE) {
			return;
		}

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$this->connectAuthor();

		$action = $this->runPage('doReject', 'POST', ['id' => (string)$eProof['id'], 'suggestion' => (string)$eSuggestion['id'], 'origin' => 'reconciliate'], 'proof/proof');

		$this->assertTrue($action instanceof \ReloadAction, 'la page des rapprochements se recharge');
		$this->assertEquals(Suggestion::REJECTED, Suggestion::model()->select('status')->whereId($eSuggestion['id'])->get()['status'], 'la proposition est ignorée');
		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'le rejet pousse la tâche');

	}

	/**
	 * Deux justificatifs pour une opération : au premier rejet, l'autre prend la place et la marque reste ;
	 * au second, la réponse masque la marque de l'opération.
	 */
	public function testARejectionFromTheBankRedrawsTheMark(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat de deux justificatifs', '2026-10-02');
		$this->readProof($amount, 'premier.pdf');
		$this->readProof($amount, 'second.pdf');

		$cSuggestion = SuggestionLib::getProposedByCashflow($eCashflow);

		if($this->assertDecorPresent($cSuggestion->count() === 2, 'deux justificatifs proposés à l\'opération') === FALSE) {
			return;
		}

		$this->connectAuthor();

		$marks = [];
		$refreshes = [];

		foreach($cSuggestion as $eSuggestion) {

			$action = $this->runPage('doReject', 'POST', ['id' => (string)$eSuggestion['proof']['id'], 'suggestion' => (string)$eSuggestion['id'], 'origin' => Suggestion::CASHFLOW], 'proof/proof');

			$this->assertTrue($action instanceof \ViewAction, 'le rejet depuis la banque aboutit');

			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();
			$marks[] = $data->waitingAfter['cashflow'][$eCashflow['id']] ?? NULL;
			$refreshes[] = \preaccounting\ReconciliateUi::getRefresh($data->eStructure, $data->waitingBefore, $data->waitingAfter);

		}

		$this->assertTrue($marks[0] !== NULL, 'au premier rejet, l\'autre justificatif garde la marque de l\'opération');
		$this->assertTrue($marks[1] === NULL, 'au second, la marque disparaît');
		$this->assertTrue(in_array(['#reconciliate-tag-cashflow-'.$eCashflow['id'], NULL], $refreshes[1], TRUE), 'et la réponse la masque');

	}

	private function readProof(float $amount, string $name): Proof {

		$eProof = $this->depositOk(name: $name);

		$eProof['reading'] = Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		ProofLib::update($eProof, ['reading', 'amount', 'date', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** Un montant qu'aucune opération ni aucune ligne de caisse de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists()
		);

		return $amount;

	}

}
?>
