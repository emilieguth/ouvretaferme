<?php
namespace bank;

/**
 * Les écritures d'un rapprochement passé en comptabilité se suppriment quand le rapprochement
 * s'annulerait ensuite.
 *
 * Une fois l'import de la précomptabilité passé, `accountingHash` est posé et « Annuler le
 * rapprochement » disparaît, alors que le livre journal ne proposait aucune suppression pour les
 * écritures issues d'un rapprochement : une structure ne pouvait plus rien défaire (mouvement 75,
 * facture FA100, le 08/10/2026). Supprimer les écritures remet `accountingHash` à NULL, et le
 * rapprochement redevient annulable.
 *
 * Lancement : dev/test package=bank file=ReconciliationDeleteOperations
 */
class ReconciliationDeleteOperationsTest extends \Test {

	private const HASH = '0123456789abcdef0123f';

	private function getReconciliation(string $source, ?string $accountingHash, bool $closed = FALSE, array $values = []): Reconciliation {

		return new Reconciliation($values + [
			'source' => $source,
			'accountingHash' => $accountingHash,
			'payment' => new \payment\Payment(['id' => 1, 'closed' => $closed]),
			'invoice' => new \selling\Invoice(['id' => 1, 'invoicing' => new \invoicing\Invoicing()]),
		]);

	}

	private function getOperation(\Collection $cReconciliation): \journal\Operation {

		return new \journal\Operation([
			'id' => 1,
			'hash' => self::HASH,
			'number' => NULL,
			'vatDeclaration' => new \vat\Declaration(),
			'financialYear' => new \financialYear\FinancialYear(['id' => 1, 'status' => \financialYear\FinancialYear::OPEN]),
			'cOperationAsset' => new \Collection(),
			'cOperationCashflow' => new \Collection([
				new \journal\OperationCashflow([
					'cashflow' => new Cashflow(['id' => 1, 'cReconciliation' => $cReconciliation]),
				]),
			]),
		]);

	}

	public function testReconciliation(): void {

		$eReconciliationPosted = $this->getReconciliation(Reconciliation::INVOICE, self::HASH);
		$eReconciliationPending = $this->getReconciliation(Reconciliation::INVOICE, NULL);
		$eReconciliationClosed = $this->getReconciliation(Reconciliation::INVOICE, self::HASH, closed: TRUE);

		$this->assertTrue($eReconciliationPosted->acceptDeleteOperations(), 'passé en comptabilité sur un règlement ouvert, ses écritures se suppriment');
		$this->assertFalse($eReconciliationPosted->acceptDelete(), 'mais le rapprochement ne s\'annule qu\'une fois ses écritures supprimées');

		$this->assertFalse($eReconciliationPending->acceptDeleteOperations(), 'sans écriture, rien à supprimer');
		$this->assertTrue($eReconciliationPending->acceptDelete(), 'et le rapprochement s\'annule');

		$this->assertTrue($eReconciliationClosed->acceptDeleteOperations(), 'un règlement clos se garde à l\'annulation, ses écritures se suppriment aussi');

		$this->assertFalse($this->getReconciliation(Reconciliation::WALLET, self::HASH)->acceptDeleteOperations(), 'une cagnotte ne se défait jamais');

	}

	public function testOperation(): void {

		$eReconciliationPosted = $this->getReconciliation(Reconciliation::SALE, self::HASH);
		$eReconciliationOther = $this->getReconciliation(Reconciliation::INVOICING, '9999999999abcdef0123f', values: ['invoicing' => new \invoicing\Invoicing(['pdpStatus' => \invoicing\InvoicingSetting::STATUS_CASHED])]);
		$eReconciliationLive = $this->getReconciliation(Reconciliation::INVOICING, self::HASH, values: ['invoicing' => new \invoicing\Invoicing(['pdpStatus' => \invoicing\InvoicingSetting::STATUS_CASHED])]);

		$this->assertTrue($this->getOperation(new \Collection([$eReconciliationPosted]))->acceptDeleteFromReconciliation(), 'l\'écriture du rapprochement se supprime');
		$this->assertTrue($this->getOperation(new \Collection([$eReconciliationPosted, $eReconciliationOther]))->acceptDeleteFromReconciliation(), 'un autre rapprochement du mouvement, sur un autre groupe, ne compte pas');
		$this->assertFalse($this->getOperation(new \Collection([$eReconciliationPosted, $eReconciliationLive]))->acceptDeleteFromReconciliation(), 'un rapprochement du groupe qui ne s\'annulerait pas, sur une facture électronique vivante, garde les écritures');
		$this->assertFalse($this->getOperation(new \Collection([$eReconciliationOther]))->acceptDeleteFromReconciliation(), 'une écriture qu\'aucun rapprochement n\'a produite ne passe pas par ici');

	}

}
?>
