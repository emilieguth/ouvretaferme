<?php
namespace proof;

/**
 * La fenêtre que le numéro du justificatif ouvre (`SuggestionLib::DAYS_AFTER_NUMBER`) : une opération
 * bancaire de son montant exact dont le libellé porte son numéro se propose jusqu'à quatre-vingt-dix jours
 * après sa date, quand la fenêtre ordinaire s'arrête à trente. Sans le numéro, ou à un centime près, rien
 * ne change.
 *
 * Les montants sont tirés au hasard parmi ceux qu'aucune ligne de la structure du décor ne porte, et les
 * numéros aussi : aucune de ses vraies opérations ne se propose à la place de celles du test. Tout vit dans
 * la transaction du test.
 *
 * Lancement : dev/test package=proof file=SuggestionNumber
 */
class SuggestionNumberTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-07-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testTheNumberOpensTheWindow(): void {

		$amount = $this->getAmount();
		$number = $this->getNumber();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIREMENT SEPA EMIS FACTURE '.mb_strtolower($number), '2026-08-13');

		$eProof = $this->readProof($amount, $number);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'quarante-trois jours après, le virement au montant exact qui porte le numéro est proposé, casse comprise');

		SuggestionLib::fillProofs(new \Collection([$eProof['id'] => $eProof]));
		$this->assertEquals(4, $eProof['cSuggestion']->first()['confidence'], 'il vaut 4 : montant et numéro, sans le point de date');

		$this->assertEquals(0, $this->countOutOfWindow($eProof), 'la proposition n\'est pas tenue pour hors fenêtre');

	}

	public function testWithoutTheNumberTheWindowStays(): void {

		$amount = $this->getAmount();
		$number = $this->getNumber();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIREMENT SEPA EMIS FACTURE', '2026-08-13');

		$eProof = $this->readProof($amount, $number);

		$this->assertEquals([], $this->getProposed($eProof), 'sans le numéro dans le libellé, le virement de quarante-trois jours après reste hors fenêtre');

	}

	public function testAnotherAmountIsNotProposed(): void {

		$amount = $this->getAmount();
		$number = $this->getNumber();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount + 0.01, 'VIREMENT SEPA EMIS FACTURE '.$number, '2026-08-13');

		$eProof = $this->readProof($amount, $number);

		$this->assertEquals([], $this->getProposed($eProof), 'à un centime près, le numéro n\'ouvre rien');

	}

	public function testTheWindowEndsNinetyDaysAfter(): void {

		foreach([['2026-09-29', TRUE], ['2026-09-30', FALSE]] as [$date, $proposed]) {

			$amount = $this->getAmount();
			$number = $this->getNumber();

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIREMENT SEPA EMIS FACTURE '.$number, $date);

			$eProof = $this->readProof($amount, $number);

			$this->assertEquals($proposed ? [$eCashflow['id']] : [], $this->getProposed($eProof), $proposed ? 'quatre-vingt-dix jours après la date, borne comprise, le virement est proposé' : 'quatre-vingt-onze jours après, il ne l\'est plus');

		}

	}

	public function testATooShortNumberOpensNothing(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIREMENT SEPA EMIS FACTURE 125', '2026-08-13');

		$eProof = $this->readProof($amount, '125');

		$this->assertEquals([], $this->getProposed($eProof), 'un numéro de trois caractères se trouve par hasard dans un libellé et n\'ouvre rien');

	}

	private function readProof(float $amount, string $number): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::INVOICE;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['number'] = $number;

		// Sans build() : il vérifierait chaque valeur comme « Compléter » la saisit, dont l'accord du signe du montant avec la nature, ce que `Complete.t.php` éprouve ; le cas veut une lecture faite, avec sa nature et son numéro.
		ProofLib::update($eProof, ['reading', 'nature', 'amount', 'date', 'currency', 'number']);

		return $this->reload($eProof);

	}

	/** Les opérations bancaires proposées au justificatif, triées. */
	private function getProposed(Proof $eProof): array {

		$ids = [];

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {

			if(
				$eSuggestion['status'] === Suggestion::PROPOSED and
				$eSuggestion['source'] === Suggestion::CASHFLOW
			) {
				$ids[] = $eSuggestion['cashflow']['id'];
			}

		}

		sort($ids);

		return $ids;

	}

	/** Ce que `countProposedOutOfWindow()` compte de plus avec ce justificatif qu'après le retrait de ses propositions. */
	private function countOutOfWindow(Proof $eProof): int {

		$count = SuggestionLib::countProposedOutOfWindow();

		SuggestionLib::deleteProposedByProof($eProof);

		return $count - SuggestionLib::countProposedOutOfWindow();

	}

	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists() or
			\journal\Operation::model()->whereAmount($amount)->exists()
		);

		return $amount;

	}

	private function getNumber(): string {

		return 'FA'.random_int(10000000, 99999999);

	}

}
?>
