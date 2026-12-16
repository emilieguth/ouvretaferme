<?php
namespace fees;

/**
 * `BeneficiaryLib::getUpdatable()` dit, pour chaque écriture, ce que dirait `Operation::acceptUpdate()` lu
 * écriture par écriture. Il lit le groupe et ses opérations bancaires en une requête pour toutes les écritures,
 * et `isSharedBetweenCashflows()` les compte alors sur le groupe chargé plutôt qu'en base : la clôture
 * (`ClosingLib`) et le relevé des honoraires s'appuient sur lui pour proposer « Rattacher ».
 *
 * Le décor porte un groupe partagé entre deux opérations bancaires, que `acceptUpdate()` refuse, et un groupe
 * rattaché à une seule, qu'il accepte : la comparaison rougit si la lecture groupée perd le partage.
 *
 * Lancement : dev/test package=fees file=Updatable
 */
class UpdatableTest extends \bank\BankFixtureTest {

	private const AMOUNT = 120.00;

	public function testTheSameAnswerAsEachOperationAccrual(): void {

		$this->compare('engagement');

	}

	public function testTheSameAnswerAsEachOperationCash(): void {

		$this->requalifyAsCash();

		$this->compare('trésorerie');

	}

	private function compare(string $label): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		$hashShared = $this->getAllocationHash($this->createAllocatedCashflow(-self::AMOUNT));
		$hashAlone = $this->getAllocationHash($this->createAllocatedCashflow(-self::AMOUNT / 2));

		// Le groupe partagé : une de ses lignes rapprochée d'une seconde opération bancaire
		\journal\OperationCashflowLib::create(new \journal\OperationCashflow([
			'operation' => \journal\OperationLib::getByHash($hashShared)->first(),
			'cashflow' => $this->createBankCashflow(\bank\Cashflow::DEBIT, -self::AMOUNT, 'Seconde opération du décor'),
			'hash' => $hashShared,
		]));

		$operations = array_merge(
			\journal\OperationLib::getByHash($hashShared)->getIds(),
			\journal\OperationLib::getByHash($hashAlone)->getIds()
		);

		// Écriture par écriture, sans le groupe chargé : isSharedBetweenCashflows() lit la base
		$expected = [];

		foreach($operations as $operation) {

			$eOperation = \journal\Operation::model()
				->select(['id', 'hash', 'number', 'vatDeclaration', 'isOpening', 'financialYear' => \financialYear\FinancialYear::getSelection()])
				->whereId($operation)
				->get();

			$expected[$eOperation['id']] = $eOperation->acceptUpdate();

		}

		$this->assertEquals([FALSE, TRUE], [in_array(TRUE, $expected, TRUE) === FALSE, in_array(FALSE, $expected, TRUE)], $label.' : le décor porte une écriture refusée et une acceptée');

		$updatable = BeneficiaryLib::getUpdatable($operations);
		ksort($expected);
		ksort($updatable);

		$this->assertEquals($expected, $updatable, $label.' : la lecture groupée rend ce que rend chaque écriture');

	}

}
?>
