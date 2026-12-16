<?php
namespace payment;

/**
 * La case de règlement d'un paiement rapproché se rend sans structure connectée, et ne mène plus à l'opération bancaire
 * (décidé le 2026-11-30 : la case de règlement ne dit rien de la comptabilité).
 *
 * La page d'une vente (`/vente/<id>`) ne connecte aucune structure : le lien vers l'opération, calculé depuis la
 * structure connectée, levait « No connected structure » sur toute vente non modifiable dont un paiement est rapproché, en production le
 * 28/10/2026 sur la vente 190276.
 *
 * Lancement : dev/test package=payment file=PaymentCashflowLink
 */
class PaymentCashflowLinkTest extends \Test {

	public function testTheLinkUsesThePaymentStructure(): void {

		\structure\Structure::resetConnected();

		$eSale = new \selling\Sale(['profile' => \selling\Sale::SALE, 'priceIncludingVat' => 24.0]);

		$ePayment = new Payment([
			'structure' => new \structure\Structure(['id' => 40]),
			'accountingHash' => NULL,
			'cashflow' => new \bank\Cashflow(['id' => 56]),
			'cash' => new \cash\Cash(),
			'method' => new Method(),
			'amountIncludingVat' => 24.0,
			'invoiceProfile' => NULL,
		]);

		$html = PaymentTransactionUi::getSinglePaymentMethodName($ePayment, new \Collection([$ePayment]), $eSale, linkCashflow: TRUE);

		$this->assertFalse(str_contains($html, 'banque/operations'), 'sans structure connectée, la case se rend, et sans lien vers l\'opération bancaire');

	}

}
?>
