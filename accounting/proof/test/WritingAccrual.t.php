<?php
namespace proof;

/**
 * L'achat à l'engagement saisi depuis le justificatif (lot 3 du chantier pieces-justificatives, L3c,
 * planche 10 scènes f1, f2 et f4) :
 * - à l'engagement, « Pas encore payé » vient en tête de « Payé par » et se coche d'office ; en
 *   trésorerie, il n'existe pas (L3-13, L3-14) ;
 * - la contrepartie va au 401 du tiers lu, au compte fournisseur propre du tiers quand il en a un ;
 * - la saisie s'ouvre dans l'exercice de la date lue s'il est ouvert, et sinon, date vide, dans
 *   l'exercice du jour, même quand un exercice suivant est affiché (L3-20, L3-24) ;
 * - un justificatif qui porte déjà une écriture ne reprend plus ni montants ni compte quand il se
 *   rattache ensuite à une opération bancaire ou à une ligne de caisse (L3-17).
 *
 * Lancement : dev/test package=proof file=WritingAccrual
 */
class WritingAccrualTest extends ProofFixtureTest {

	const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

	const AMOUNT = 144.66;

	/**
	 * L'exercice du décor est celui qui contient la date du jour : figée en 2026, elle garde 2025 clos
	 * avant lui et 2027 ouvert après, que `testFinancialYearOfTheReadDate()` éprouve.
	 */
	const DATE = '2026-10-15 10:00:00';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testNotYetPaidComesFirstInAccrualOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$proofWriting = $this->prepareJournal($this->createReadProof($this->getFinancialYear()['startDate']));

		$this->assertEquals(self::SUPPLIER, (string)$proofWriting['cAccountPayer']->getKeys()[0], 'à l\'engagement, « Pas encore payé » vient en tête');
		$this->assertEquals(self::SUPPLIER, $proofWriting['payer'], 'et il est coché d\'office');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$proofWriting = $this->prepareJournal($this->createReadProof($this->getFinancialYear()['startDate']));

		$this->assertFalse(in_array(self::SUPPLIER, array_map(strval(...), $proofWriting['cAccountPayer']->getKeys()), TRUE), 'en trésorerie, il n\'est pas proposé');

	}

	public function testNotYetPaidGoesToTheSupplierOfTheProof(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$eThirdParty = $this->createThirdPartyByName('Fournisseur de la saisie');

		$eProof = $this->createReadProof($this->getFinancialYear()['startDate'], $eThirdParty);
		$proofWriting = $this->prepareJournal($eProof);

		$eOperation = WritingLib::getPayerOperation($proofWriting, self::SUPPLIER, $proofWriting['cOperationCharge'], $this->getFinancialYear());

		$this->assertEquals(\account\AccountLabelLib::pad(self::SUPPLIER), $eOperation['accountLabel'], 'sans compte propre, le 401 collectif (f1)');
		$this->assertEquals($eThirdParty['id'], $eOperation['thirdParty']['id'], 'au tiers lu');
		$this->assertEquals(\journal\Operation::CREDIT, $eOperation['type'], 'au crédit');
		$this->assertEquals(self::AMOUNT, $eOperation['amount'], 'pour le TTC des charges');

		// Sans build() : le numéro se valide contre l'exercice et les autres tiers, que ce cas ne regarde pas
		\thirdParty\ThirdParty::model()
			->whereId($eThirdParty['id'])
			->update(['supplierAccountNumber' => '401SAISI']);

		$proofWriting = $this->prepareJournal($eProof);
		$eOperation = WritingLib::getPayerOperation($proofWriting, self::SUPPLIER, $proofWriting['cOperationCharge'], $this->getFinancialYear());

		$this->assertEquals('401SAISI', $eOperation['accountLabel'], 'avec un compte propre, celui du tiers (f2)');

	}

	public function testFinancialYearOfTheReadDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearCurrent = $this->getFinancialYear();

		$eFinancialYearNext = \financialYear\FinancialYearLib::getByDate(date('Y-m-d', strtotime($eFinancialYearCurrent['endDate'].' + 1 day')));
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getByDate(date('Y-m-d', strtotime($eFinancialYearCurrent['startDate'].' - 1 day')));

		if(
			$this->assertTrue($eFinancialYearNext->notEmpty() and $eFinancialYearNext['status'] === \financialYear\FinancialYear::OPEN, 'l\'exercice suivant de la structure '.static::STRUCTURE.' est ouvert') === FALSE or
			$this->assertTrue($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious['status'] === \financialYear\FinancialYear::CLOSE, 'l\'exercice précédent de la structure '.static::STRUCTURE.' est clos') === FALSE
		) {
			return;
		}

		$eProof = $this->createReadProof($eFinancialYearNext['startDate']);
		$this->assertEquals($eFinancialYearNext['id'], WritingLib::getFinancialYearForJournal($eProof, $eFinancialYearCurrent)['id'], 'date lue dans un autre exercice ouvert : la saisie s\'y ouvre');

		$this->assertEquals($eFinancialYearCurrent['id'], \proof\ProofLib::getFinancialYear(\Clock::date())['id'], 'l\'exercice du décor contient la date du jour');

		$eProof = $this->createReadProof($eFinancialYearPrevious['endDate']);
		$this->assertEquals($eFinancialYearCurrent['id'], WritingLib::getFinancialYearForJournal($eProof, $eFinancialYearNext)['id'], 'date lue dans un exercice clos, exercice suivant affiché : l\'exercice du jour (L3-24)');

		$proofWriting = $this->prepareJournal($eProof);
		$this->assertTrue($proofWriting['dateClosed'], 'et l\'avertissement de f4 est dû');
		$this->assertTrue($proofWriting['cOperationCharge']->notEmpty() and $proofWriting['cOperationCharge']->find(fn($eOperation) => $eOperation['date'] !== NULL)->empty(), 'la date n\'est pas reprise');
		$this->assertTrue(str_contains(new ProofUi()->getWritingDateWarning($proofWriting), \util\DateUi::numeric($eFinancialYearPrevious['endDate'], \util\DateUi::DATE)), 'l\'avertissement nomme la date lue');

		$eProof = $this->createReadProof(NULL);
		$this->assertEquals($eFinancialYearCurrent['id'], WritingLib::getFinancialYearForJournal($eProof, $eFinancialYearCurrent)['id'], 'sans date lue : l\'exercice courant');
		$this->assertFalse($this->prepareJournal($eProof)['dateClosed'], 'sans avertissement');

	}

	public function testWrittenProofKeepsNoAmountOnACashflow(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof(\Clock::date());
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération de la saisie');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'le justificatif se rattache à l\'opération');

		$prepare = fn() => WritingLib::prepareCashflow($eCashflow, new \Collection([$eCashflow]), self::AMOUNT, TRUE, \financialYear\FinancialYearLib::getByDate($eCashflow['date']));

		$this->assertEquals(WritingLib::FULL, $prepare()['fill'], 'sans écriture, les montants sont repris');

		$this->assertTrue($this->attachOperation($eProof, $this->createOperationGroup(self::AMOUNT, 'Écriture de la saisie'))->ok(), 'le justificatif porte une écriture');

		$proofWriting = $prepare();

		$this->assertEquals(WritingLib::WRITTEN, $proofWriting['fill'], 'avec une écriture, ni montants ni compte (L3-17)');
		$this->assertEquals([NULL, FALSE], [$proofWriting['rateKept'], $proofWriting['hasAccount']], 'ni taux ni compte');

	}

	public function testWrittenProofKeepsNoRateOnACashLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof(\Clock::date());
		$eCash = $this->createCashForProof($this->createRegisterOpen(500.0), \cash\Cash::BUY_MANUAL, self::AMOUNT);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'le justificatif se rattache à la ligne de caisse');
		$this->assertEquals(20.0, (float)WritingLib::prepareCash($eCash, TRUE)['rateKept'], 'sans écriture, le taux lu est repris');

		$this->assertTrue($this->attachOperation($eProof, $this->createOperationGroup(self::AMOUNT, 'Écriture de la saisie'))->ok(), 'le justificatif porte une écriture');

		$proofWriting = WritingLib::prepareCash($eCash, TRUE);

		$this->assertEquals([WritingLib::WRITTEN, NULL], [$proofWriting['fill'], $proofWriting['rateKept']], 'avec une écriture, ni taux ni montants (L3-17)');

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::SUPPLIER) and
			$this->requireAccount(self::ACCOUNT_PURCHASE) and
			$this->assertFalse($this->getFinancialYear()->isCashReceipts(), 'l\'exercice du décor n\'est pas au livre des recettes')
		);

	}

	private function prepareJournal(Proof $eProof): array {
		return WritingLib::prepareJournal(WritingLib::getProof($eProof['id']), $this->getFinancialYear());
	}

	/**
	 * Un ticket de 144,66 € TTC à 20 % tel que la lecture le laisse, posé par `ProofLib::update()` comme
	 * `ReadLib::write()` écrit ce qu'elle a relevé : la lecture n'est pas l'objet de ces cas.
	 */
	private function createReadProof(?string $date, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $date;
		$eProof['amount'] = self::AMOUNT;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

}
?>
