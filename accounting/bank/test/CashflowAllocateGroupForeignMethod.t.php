<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * L'écriture groupée refuse le mode de règlement d'une autre structure avant d'ouvrir sa transaction.
 *
 * La garde de la page ne vérifiait que l'existence du mode : celui d'une autre structure entrait dans la transaction,
 * et seule l'étape `paymentMethod` d'`Operation` l'arrêtait, en levant une action qui sortait de la transaction
 * ouverte sans l'annuler.
 *
 * Lancement : dev/test package=bank file=CashflowAllocateGroupForeignMethod
 */
class CashflowAllocateGroupForeignMethodTest extends BankFixtureTest {

	use \structure\PageReplayFixture;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	const AMOUNT = 12.5;

	const DESCRIPTION = 'Commissions du groupe au mode étranger';

	/**
	 * À l'engagement, `prepareOperations()` vide le mode d'une pièce sans compte financier (`acceptPaymentFields()`) :
	 * il n'arriverait jamais à l'étape qui le borne, et `CashflowLib::attach()` refuse tout rattachement.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->requalifyAsCash();

	}

	/** Un mode de F2, que F1 ne connaît pas. */
	private function createMethodForeign(): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'fqn' => NULL,
			'name' => 'Mode de F2 '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	public function testForeignMethodIsRefusedBeforeTheTransaction(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->checkAllocation($this->createMethodForeign(), 'mode de F2');

	}

	/** Le témoin : le mode de F1 passe la garde de la page, et le refus qui suit n'est pas le sien. */
	public function testOwnMethodPassesTheGuard(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$thrown = $this->replayAllocation($this->getMethod());

		$this->assertFalse($thrown instanceof \FailAction and $thrown->getFailWatch()->has('Cashflow::allocateGroup.paymentMethod'), 'mode de F1 : la garde de la page le prend pour un mode étranger, '.$this->describeThrown($thrown));
		$this->assertFalse($thrown instanceof \NotAction, 'mode de F1 : refusé comme un élément inattendu, '.$this->describeThrown($thrown));

	}

	private function checkAllocation(\payment\Method $eMethod, string $label): void {

		$stack = array_column(\ModuleModel::getTransactionStates(), 'stack');

		$thrown = $this->replayAllocation($eMethod);

		$this->assertEquals($stack, array_column(\ModuleModel::getTransactionStates(), 'stack'), $label.' : la page rend la transaction qu\'elle a trouvée, '.$this->describeThrown($thrown));

		$this->assertTrue($thrown instanceof \FailAction, $label.' : la route refuse le champ au lieu de lever, '.$this->describeThrown($thrown));

		if($thrown instanceof \FailAction) {
			$this->assertEquals(['Cashflow::allocateGroup.paymentMethod'], array_column($thrown->getFailWatch()->get(), 1), $label.' : le refus est celui du mode, '.$this->describeThrown($thrown));
		}

		$this->assertEquals(0, \journal\Operation::model()->whereDescription(self::DESCRIPTION)->count(), $label.' : aucune écriture');

	}

	/** Deux opérations du même sens, et une charge qui les couvre, comme le panneau les poste. */
	private function replayAllocation(\payment\Method $eMethod): \Throwable {

		$eCashflowFirst = $this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Commission du groupe, premier mois');
		$eCashflowSecond = $this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Commission du groupe, second mois');

		return $this->replayPage('bank/cashflow', 'doAllocateGroup', 'POST', \user\UserLib::getByEmail(self::EMAIL_ADMIN), [
			'structure' => (string)$this->eStructure['id'],
			'id' => (string)$eCashflowFirst['id'],
			'group' => [(string)$eCashflowFirst['id'], (string)$eCashflowSecond['id']],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => '',
			'paymentMethod' => (string)$eMethod['id'],
			'date' => [\Clock::date()],
			'accountNumber' => ['627'],
			'accountLabel' => [\account\AccountLabelLib::pad('627')],
			'description' => [self::DESCRIPTION],
			'amount' => [(string)(2 * self::AMOUNT)],
			'type' => [\journal\Operation::DEBIT],
			'vatRate' => ['0'],
		]);

	}

}
?>
