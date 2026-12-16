<?php
namespace bank;

/**
 * Le bloc du rapprochement bancaire quand ce qui attend est un justificatif proposé et non une
 * facture : il compte et liste ce que l'écran de rapprochement montre, et ne disparaît plus d'une
 * structure dont toute l'attente est faite de justificatifs (L115).
 *
 * Les propositions se calculent par `ProofLib::update()` sur un justificatif lu, comme dans
 * `preaccounting/test/ReconciliateWaiting.t.php`, dont ce fichier reprend la lecture écrite et le tirage
 * des montants. Ce qui attend déjà dans la structure de référence passe en refusé au début de chaque
 * test, pour que le compte ne porte que sur le décor ; tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=bank file=DashboardProof
 */
class DashboardProofTest extends \proof\ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);

		// Des écritures de masse, d'où les tableaux : une suggestion ne se refuse que par le geste de
		// l'écran, ligne par ligne, et le décor veut seulement qu'aucune n'attende.
		\preaccounting\Suggestion::model()
			->whereStatus(\preaccounting\Suggestion::WAITING)
			->update(['status' => \preaccounting\Suggestion::REJECTED]);

		\proof\Suggestion::model()
			->whereStatus(\proof\Suggestion::PROPOSED)
			->update(['status' => \proof\Suggestion::REJECTED]);

	}

	public function testProofsAloneKeepTheBlock(): void {

		$this->assertEquals(NULL, DashboardLib::load('bank-reconciliation', $this->getStructureFull()), 'décor vide : rien n\'attend, le bloc disparaît');

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -$amount, 'Achat sur justificatif', '2026-10-02');
		$this->readProof($amount, 'justificatif-seul.pdf');

		$waiting = \preaccounting\ReconciliateLib::getWaiting($this->getStructureFull());

		if($this->assertDecorPresent($waiting['cCashflow']->offsetExists($eCashflow['id']), 'l\'écran propose le justificatif sur l\'opération') === FALSE) {
			return;
		}

		$values = DashboardLib::load('bank-reconciliation', $this->getStructureFull());

		if($this->assertTrue($values !== NULL, 'le bloc paraît, alors qu\'aucune facture n\'attend') === FALSE) {
			return;
		}

		$this->assertEquals($waiting['cCashflow']->count() + $waiting['cCash']->count(), $values['count'], 'le bloc compte ce que l\'écran montre');
		$this->assertEquals(1, $values['count'], 'une opération, un justificatif');

		$payment = $values['payments'][0];

		$this->assertTrue($payment['proof'], 'la ligne dit que le document est un justificatif');
		$this->assertEquals('Achat sur justificatif', $payment['memo']);
		$this->assertEquals(-$amount, (float)$payment['amount'], 'le montant de l\'opération');
		$this->assertEquals('2026-10-02', $payment['date']);
		$this->assertEquals(NULL, $payment['number'], 'un justificatif n\'a pas de numéro à lui');

	}

	/** Une ligne de caisse vient après les opérations bancaires, comme sur l'écran. */
	public function testCashComesAfterCashflows(): void {

		$eRegister = $this->createRegisterOpen(1000.0);

		$amountCash = $this->getAmount();
		$this->createCash($eRegister, $amountCash);
		$this->readProof($amountCash, 'justificatif-caisse.pdf');

		$amountCashflow = $this->getAmount();
		$this->createBankCashflow(Cashflow::DEBIT, -$amountCashflow, 'Achat en banque', '2026-10-02');
		$this->readProof($amountCashflow, 'justificatif-banque.pdf');

		$waiting = \preaccounting\ReconciliateLib::getWaiting($this->getStructureFull());

		if($this->assertDecorPresent(($waiting['cCashflow']->count() === 1 and $waiting['cCash']->count() === 1), 'un justificatif proposé sur une opération, un autre sur une ligne de caisse') === FALSE) {
			return;
		}

		$values = DashboardLib::load('bank-reconciliation', $this->getStructureFull());

		if($this->assertTrue($values !== NULL, 'le bloc paraît') === FALSE) {
			return;
		}

		$this->assertEquals(2, $values['count']);
		$this->assertEquals(['Achat en banque', 'Achat en caisse'], array_column($values['payments'], 'memo'), 'l\'opération bancaire d\'abord, la ligne de caisse ensuite');

	}

	/** Une ligne de caisse sans description porte de quoi la nommer par son origine, comme l'écran. */
	public function testCashWithoutDescriptionKeepsItsOrigin(): void {

		$eRegister = $this->createRegisterOpen(1000.0);

		$amount = $this->getAmount();
		$this->createCash($eRegister, $amount, NULL);
		$this->readProof($amount, 'justificatif-sans-description.pdf');

		$values = DashboardLib::load('bank-reconciliation', $this->getStructureFull());

		if($this->assertDecorPresent($values !== NULL, 'un justificatif proposé sur la ligne de caisse') === FALSE) {
			return;
		}

		$payment = $values['payments'][0];

		$this->assertEquals(NULL, $payment['memo']);
		$this->assertEquals([\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT], [$payment['cashSource'], $payment['cashType']]);

	}

	/** Le lendemain du justificatif, que la comparaison lit comme une date proche. */
	private function createCash(\cash\Register $eRegister, float $amount, ?string $description = 'Achat en caisse'): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-10-02',
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BUY_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => $description,
		]);

		\cash\CashLib::create($eCash); // Sans build() : il demanderait les comptes et la TVA d'un achat saisi, que le cas n'éprouve pas.

		return $eCash;

	}

	private function readProof(float $amount, string $name): \proof\Proof {

		$eProof = $this->depositOk(name: $name);

		$eProof['reading'] = \proof\Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		\proof\ProofLib::update($eProof, ['reading', 'amount', 'date', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** Un montant qu'aucune opération, aucune ligne de caisse ni aucune écriture de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists() or
			\journal\Operation::model()->whereAmount($amount)->exists()
		);

		return $amount;

	}

}
?>
