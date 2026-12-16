<?php
namespace bank;

/**
 * Une écriture validée tient sa place dans la séquence continue des numéros que le FEC exige
 * (LPF, art. A47 A-1). Dissocier une opération bancaire retire la contrepartie de banque du groupe : sur un
 * groupe numéroté, l'écriture resterait déséquilibrée sous son numéro. La dissociation est donc refusée, et la
 * correction passe par une écriture nouvelle.
 *
 * Le groupe se numérote par le geste du produit, `OperationLib::lockUntil()`, sur l'exercice ouvert du décor,
 * en tenue de trésorerie, la seule où la dissociation reste ouverte (`Operation::acceptCashflowLinkEdit()`).
 *
 * Le refus est porté deux fois : `Operation::validateBatch()` avant la transaction, puis le numéro relu sous
 * verrou dans la transaction, qui ne défend que le groupe numéroté entre les deux. Chaque cas voit la première
 * levée : il ne rougit qu'avec les deux gardes retirées.
 *
 * Lancement : dev/test package=bank file=CashflowValidated
 */
class CashflowValidatedTest extends BankFixtureTest {

	private const AMOUNT = 120.00;

	public function setUp(): void {

		parent::setUp();

		$this->requalifyAsCash();

	}

	public function testAValidatedGroupIsNotDissociated(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		$this->lock($hash);

		$this->assertWriteRefused(fn() => \journal\OperationLib::unlinkCashflow($eCashflow, 'dissociate'), 'la dissociation d\'un groupe numéroté est refusée');

		$this->assertEquals(
			[2, 2],
			[\journal\OperationLib::getByHash($hash)->count(), $this->countLinks($eCashflow)],
			'le groupe garde sa contrepartie de banque, et le mouvement ses liens'
		);

	}

	/**
	 * Le mouvement porte deux groupes, dont seul le plus ancien est numéroté : la page ne regardait que le
	 * premier, alors que le geste les emporte tous.
	 *
	 * Le décor pose le second lien par le Lib et non par un geste : le rattachement fond ses écritures dans un
	 * seul groupe, alors que `getOperationsForUnlink()` lit chaque groupe que les liens du mouvement désignent.
	 */
	public function testOneValidatedGroupRefusesTheWholeMovement(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		$hashValidated = $this->getAllocationHash($this->createAllocatedCashflow(-self::AMOUNT));

		$this->lock($hashValidated);

		$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertFalse(\journal\OperationLib::isValidated([$hash]), 'le second groupe, écrit après le verrou, n\'est pas numéroté');

		\journal\OperationCashflowLib::create(new \journal\OperationCashflow([
			'operation' => \journal\OperationLib::getByHash($hashValidated)->first(),
			'cashflow' => $eCashflow,
			'hash' => $hashValidated,
		]));

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$this->assertWriteRefused(fn() => \journal\OperationLib::unlinkCashflow($eCashflow, 'dissociate'), 'un seul groupe numéroté refuse la dissociation du mouvement');

		$this->assertEquals(
			[2, 2, 3],
			[\journal\OperationLib::getByHash($hashValidated)->count(), \journal\OperationLib::getByHash($hash)->count(), $this->countLinks($eCashflow)],
			'aucun des deux groupes ne bouge, ni aucun lien'
		);

	}

	public function testAValidatedGroupIsNotDeleted(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		$this->lock($hash);

		$this->assertWriteRefused(fn() => \journal\OperationLib::unlinkCashflow($eCashflow, 'delete'), 'la suppression d\'un groupe numéroté est refusée');

		$this->assertEquals(2, \journal\OperationLib::getByHash($hash)->count(), 'le groupe numéroté reste entier');

	}

	public function testAnUnvalidatedGroupIsDissociated(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);
		$operationIds = \journal\OperationLib::getByHash($this->getAllocationHash($eCashflow))->getIds();

		\journal\OperationLib::unlinkCashflow($eCashflow, 'dissociate');

		$this->assertEquals(
			[0, 1],
			[$this->countLinks($eCashflow), \journal\Operation::model()->whereId('IN', $operationIds)->count()],
			'avant le verrou, la dissociation défait les liens et retire la contrepartie de banque, la charge reste'
		);

	}

	private function lock(string $hash): void {

		$this->assertTrue(\journal\OperationLib::lockUntil(\journal\OperationLib::getByHash($hash)->first()) > 0, 'le verrou numérote le groupe, ce qu\'il ne fait pas au livre des recettes');
		$this->assertTrue(\journal\OperationLib::isValidated([$hash]), 'le groupe est numéroté');

	}

	private function countLinks(Cashflow $eCashflow): int {

		return \journal\OperationCashflow::model()
			->whereCashflow($eCashflow['id'])
			->count();

	}

}
?>
