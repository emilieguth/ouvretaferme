<?php
namespace proof;

/**
 * G3-6 : plusieurs justificatifs rattachés à une même opération remplissent son attribution quand
 * chacun se reprend en entier et que leurs TTC font ensemble le montant de l'opération. Chacun donne
 * une écriture par taux, avec son tiers et sa pièce. Un total qui ne retombe pas, ou un justificatif
 * incomplet, ne reprend rien.
 *
 * Lancement : dev/test package=proof file=WritingSeveral
 */
class WritingSeveralTest extends ProofFixtureTest {

	/** Deux taux sur le premier justificatif, un sur le second : 22,55 € et 18,00 €. */
	const AMOUNT = 40.55;

	public function testSeveralProofsFillTheAllocation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdPartyFirst = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());
		$eThirdPartySecond = $this->createThirdPartyByName('Autre fournisseur du décor '.uniqid());

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Achat groupé du décor');

		$eProofFirst = $this->createReadProof(22.55, [['rate' => 20, 'base' => 10.0, 'amount' => 2.0], ['rate' => 5.5, 'base' => 10.0, 'amount' => 0.55]], 'F-1', $eThirdPartyFirst);
		$eProofSecond = $this->createReadProof(18.0, [['rate' => 20, 'base' => 15.0, 'amount' => 3.0]], 'F-2', $eThirdPartySecond);

		$this->attachCashflow($eProofFirst, $eCashflow)->validate();
		$this->attachCashflow($eProofSecond, $eCashflow)->validate();

		$proofWriting = $this->prepare($eCashflow);

		$this->assertTrue($proofWriting !== NULL, 'deux justificatifs complets dont les TTC font le montant se reprennent');
		$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], 'en entier');
		$this->assertEquals([$eProofFirst['id'], $eProofSecond['id']], $proofWriting['cProof']->getIds(), 'tous les deux, dans l\'ordre du dépôt');

		$cOperation = WritingLib::getOperationsWriting($proofWriting, self::AMOUNT, \journal\Operation::DEBIT, 'Achat groupé du décor', $this->getFinancialYear()['startDate'], $this->getFinancialYear());

		$operations = [];

		foreach($cOperation as $eOperation) {
			$operations[] = [$eOperation['document'], $eOperation['thirdParty']['id'], (float)$eOperation['vatRate'], $eOperation['amount'], $eOperation['amountIncludingVAT']];
		}

		$this->assertEquals([
			['F-1', $eThirdPartyFirst['id'], 20.0, 10.0, 12.0],
			['F-1', $eThirdPartyFirst['id'], 5.5, 10.0, 10.55],
			['F-2', $eThirdPartySecond['id'], 20.0, 15.0, 18.0],
		], $operations, 'une écriture par taux et par justificatif, chacune avec son tiers et sa pièce');

		$h = new ProofUi()->getWritingField(new \util\FormUi(), $proofWriting, '/bank/cashflow:allocate', 'cashflow');

		$this->assertTrue(str_contains($h, ProofUi::url($eProofFirst)) and str_contains($h, ProofUi::url($eProofSecond)), 'l\'attribution montre les deux justificatifs');

	}

	public function testATotalThatDiffersFillsNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * (self::AMOUNT + 1.0), 'Achat groupé du décor');

		$this->attachCashflow($this->createReadProof(22.55, [['rate' => 20, 'base' => 10.0, 'amount' => 2.0], ['rate' => 5.5, 'base' => 10.0, 'amount' => 0.55]], 'F-1'), $eCashflow)->validate();
		$this->attachCashflow($this->createReadProof(18.0, [['rate' => 20, 'base' => 15.0, 'amount' => 3.0]], 'F-2'), $eCashflow)->validate();

		$this->assertTrue($this->prepare($eCashflow, self::AMOUNT + 1.0) === NULL, 'des TTC qui ne font pas le montant ne reprennent rien');

	}

	public function testAnIncompleteProofFillsNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Achat groupé du décor');

		$this->attachCashflow($this->createReadProof(22.55, [['rate' => 20, 'base' => 10.0, 'amount' => 2.0], ['rate' => 5.5, 'base' => 10.0, 'amount' => 0.55]], 'F-1'), $eCashflow)->validate();
		$this->attachCashflow($this->createReadProof(18.0, [['rate' => 20, 'base' => 14.0, 'amount' => 3.0]], 'F-2'), $eCashflow)->validate();

		$this->assertTrue($this->prepare($eCashflow) === NULL, 'un justificatif dont les taux ne font pas son TTC ne reprend rien, ni pour lui ni pour l\'autre');

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::ACCOUNT_PURCHASE) and
			$this->assertTrue(\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $this->getFinancialYear()['startDate']), 'la structure '.static::STRUCTURE.' est assujettie à la TVA au début de son exercice')
		);

	}

	private function prepare(\bank\Cashflow $eCashflow, float $amount = self::AMOUNT): ?array {
		return WritingLib::prepareCashflow($eCashflow, new \Collection([$eCashflow]), $amount, TRUE, \financialYear\FinancialYearLib::getByDate($eCashflow['date']));
	}

	/**
	 * Un justificatif tel que la lecture le laisse, posé par `ProofLib::update()` comme
	 * `ReadLib::write()` écrit ce qu'elle a relevé : la lecture n'est pas l'objet de ces cas.
	 */
	private function createReadProof(float $amount, array $rates, string $number, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['vatByRate'] = $rates;
		$eProof['currency'] = 'EUR';
		$eProof['number'] = $number;
		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['reading', 'amount', 'vatByRate', 'currency', 'number', 'thirdParty']);

		return $this->reload($eProof);

	}

}
?>
