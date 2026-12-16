<?php
namespace bank;

/**
 * Le rapprochement d'un document dont le règlement est déjà marqué payé, sans que l'écran poste ce
 * règlement : le panneau ne poste que le document (`documents[]`, `invoice`, `sale`), et
 * `ReconciliationLib::create()` reprend lui-même le règlement payé du même montant
 * (`ReconciliationLib::getPaymentNotReconciliated()`).
 *
 * Ce règlement était lu par la sélection par défaut, qui ne charge son document que par son
 * identifiant, et le recalcul qui suit le rattachement (`PaymentTransactionLib::recalculate()`) levait
 * sur les propriétés de la facture ou de la vente. Relevé en production le 14/10/2026 (une structure,
 * facture 27590, opération 153, règlement de 500 € marqué payé le 08/10).
 *
 * Les autres cas du paquet postent le règlement chargé en entier (`getPaymentForReconciliation()`) et
 * ne passent donc pas par ce chemin.
 *
 * Lancement : dev/test package=bank file=ReconciliationPaidPayment
 */
class ReconciliationPaidPaymentTest extends BankFixtureTest {

	const AMOUNT = 500.0;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testInvoiceWithAPaidPaymentIsReconciled(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor bancaire', \Clock::date());

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICE,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'paymentMethod' => $this->getMethod(),
			'amount' => self::AMOUNT,
		]));

		$cPayment = \payment\PaymentTransactionLib::getAll($eInvoice);

		$this->assertEquals(1, $cPayment->count(), 'le règlement payé est repris, aucun autre n\'est créé');
		$this->assertEquals($eCashflow['id'], $cPayment->first()['cashflow']['id'], 'il porte l\'opération');

	}

	public function testSaleWithAPaidPaymentIsReconciled(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date());

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor bancaire', \Clock::date());

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'sale' => $eSale,
			'paymentMethod' => $this->getMethod(),
			'amount' => self::AMOUNT,
		]));

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);

		$this->assertEquals(1, $cPayment->count(), 'le règlement payé est repris, aucun autre n\'est créé');
		$this->assertEquals($eCashflow['id'], $cPayment->first()['cashflow']['id'], 'il porte l\'opération');

	}

}
?>
