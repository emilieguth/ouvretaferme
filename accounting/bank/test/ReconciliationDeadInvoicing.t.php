<?php
namespace bank;

/**
 * Le rapprochement d'une facture électronique morte (`InvoicingSetting::DEAD_STATUSES`) se défait.
 *
 * Rapprochée à la main, une facture refusée ou rejetée entre en comptabilité avec son règlement
 * (règle du 02/10/2026, `preaccounting/test/DeadInvoicing.t.php`). Tant que l'écriture
 * n'est pas passée, le rapprochement doit pouvoir se défaire : c'est le seul moyen de faire passer le
 * mouvement bancaire sur la facture qui remplace la morte. Cas vu en dev le 11/09/2026 sur une structure,
 * rapprochement 210, 192,01 € sur la facture 2026-FA-003 rejetée par la plateforme.
 *
 * Deux sources sont concernées : `invoicing`, et `invoice` quand la facture de vente a été rapprochée
 * avant de partir sur la plateforme (9 rapprochements en dev le 11/09/2026).
 *
 * Défaire supprime le règlement et remet le mouvement en attente, sans rien déclarer à la
 * plateforme : une facture morte n'accepte plus d'événement d'encaissement. Le scénario de bout en
 * bout se joue sur un achat, qui n'en déclare jamais, pour qu'aucun lancement, pas même contre un code
 * fautif, ne puisse appeler la plateforme.
 *
 * Lancement : dev/test package=bank file=ReconciliationDeadInvoicing
 */
class ReconciliationDeadInvoicingTest extends BankFixtureTest {

	const AMOUNT = 123.47;
	const ALIVE = \invoicing\InvoicingSetting::STATUS_APPROVED;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version.
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function getInvoicingReconciliation(string $pdpStatus, array $values = []): Reconciliation {

		return new Reconciliation($values + [
			'source' => Reconciliation::INVOICING,
			'accountingHash' => NULL,
			'payment' => new \payment\Payment(['id' => 1, 'closed' => FALSE]),
			'invoicing' => new \invoicing\Invoicing(['id' => 1, 'pdpStatus' => $pdpStatus]),
		]);

	}

	/** Une facture de vente rapprochée avant de partir sur la plateforme. */
	private function getInvoiceReconciliation(string $pdpStatus): Reconciliation {

		return new Reconciliation([
			'source' => Reconciliation::INVOICE,
			'accountingHash' => NULL,
			'payment' => new \payment\Payment(['id' => 1, 'closed' => FALSE]),
			'invoice' => new \selling\Invoice([
				'id' => 1,
				'invoicing' => new \invoicing\Invoicing(['id' => 1, 'pdpStatus' => $pdpStatus]),
			]),
		]);

	}

	public function testDeadInvoicingReconciliationCanBeUndone(): void {

		foreach(\invoicing\InvoicingSetting::DEAD_STATUSES as $status) {
			$this->assertTrue($this->getInvoicingReconciliation($status)->acceptDelete(), 'le rapprochement d\'une facture '.$status.' se défait');
		}

		$this->assertFalse($this->getInvoicingReconciliation(self::ALIVE)->acceptDelete(), 'le rapprochement d\'une facture approuvée ne se défait pas');

		$eReconciliation = $this->getInvoicingReconciliation(\invoicing\InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, ['accountingHash' => 'AAAAAAAAAAAAAAAAAAAA']);
		$this->assertFalse($eReconciliation->acceptDelete(), 'un rapprochement déjà importé ne se défait pas');

		$eReconciliation = $this->getInvoicingReconciliation(\invoicing\InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, ['payment' => new \payment\Payment(['id' => 1, 'closed' => TRUE])]);
		$this->assertTrue($eReconciliation->acceptDelete(), 'un rapprochement dont le règlement est clos se défait, le règlement restant à la facture');

	}

	public function testInvoiceReconciliationWithDeadInvoicingCanBeUndone(): void {

		foreach(\invoicing\InvoicingSetting::DEAD_STATUSES as $status) {
			$this->assertTrue($this->getInvoiceReconciliation($status)->acceptDelete(), 'le rapprochement d\'une facture de vente devenue '.$status.' se défait');
		}

		$this->assertFalse($this->getInvoiceReconciliation(\invoicing\InvoicingSetting::STATUS_CASHED)->acceptDelete(), 'le rapprochement d\'une facture encaissée sur la plateforme ne se défait pas');
		$this->assertTrue($this->getInvoiceReconciliation(self::ALIVE)->acceptDelete(), 'le rapprochement d\'une facture approuvée se défait toujours');

	}

	public function testUndoDeadInvoicingReconciliation(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_REJECTED_BY_PLATFORM,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eCashflow = new Cashflow([
			'date' => date('Y-m-d'),
			'type' => Cashflow::DEBIT,
			'amount' => -1 * self::AMOUNT,
			'memo' => 'PRLV '.$eInvoicing['number'],
			'import' => $this->getImport(),
			'status' => Cashflow::WAITING,
			'reconciliationStatus' => Cashflow::TOTAL,
			'cashStatus' => Cashflow::WAITING,
			'isSuggestionCalculated' => TRUE,
			'isSuggestedMethodEdited' => FALSE,
			'createdAt' => date('Y-m-d H:i:s'),
			'updatedAt' => date('Y-m-d H:i:s'),
		]);

		Cashflow::model()->insert($eCashflow);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'cashflow' => $eCashflow,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		\payment\Payment::model()->insert($ePayment);

		// Le règlement du décor joue celui que le rapprochement aurait créé lui-même : un règlement
		// préexistant serait détaché, pas supprimé (`ReconciliationCancel`)
		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICING,
			'payment' => $ePayment,
			'isPaymentCreated' => TRUE,
			'paymentMethod' => $this->getMethod(),
			'invoicing' => $eInvoicing,
			'cashStatus' => Reconciliation::WAITING,
			'amount' => -1 * self::AMOUNT,
			'paidAt' => date('Y-m-d'),
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		Reconciliation::model()->insert($eReconciliation);

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereId($eReconciliation['id'])
			->get();

		$this->assertTrue($eReconciliation->acceptDelete(), 'le rapprochement de la facture rejetée se défait');

		ReconciliationLib::delete($eReconciliation);

		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement a disparu');
		$this->assertFalse(\payment\Payment::model()->whereId($ePayment['id'])->exists(), 'le règlement de la facture rejetée a disparu');
		$this->assertEquals(NULL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'le mouvement est de nouveau à rapprocher');

	}

}
?>
