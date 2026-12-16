<?php
namespace invoicing;

/**
 * Une facture dont le net TTC est nul, comme une facture de paie à 0 €, ne demande aucun règlement : la colonne
 * Règlement des listes dit « Rien à régler » à la place de l'état de la plateforme (`Invoicing::isNothingToPay()`),
 * pour un achat comme pour une vente. Un avoir, une facture refusée, rejetée ou en erreur gardent leur état.
 *
 * Lancement : dev/test package=invoicing file=ListNothingToPay
 */
class ListNothingToPayTest extends \Test {

	private function build(float $net, array $properties = []): Invoicing {

		return new Invoicing($properties + [
			'direction' => Invoicing::IN,
			'type' => 380,
			'status' => Invoicing::SYNCHRONIZED,
			'pdpStatus' => InvoicingSetting::STATUS_RECEIVED,
			'netPriceIncludingVat' => $net,
		]);

	}

	public function testZeroInvoiceHasNothingToPay(): void {

		$this->assertTrue($this->build(0.0)->isNothingToPay(), 'achat à 0 €');
		$this->assertTrue($this->build(0.0, ['direction' => Invoicing::OUT, 'pdpStatus' => InvoicingSetting::STATUS_RECEIVED])->isNothingToPay(), 'vente à 0 €');
		$this->assertTrue($this->build(0.001)->isNothingToPay(), 'un net qui s\'arrondit à zéro');

	}

	public function testOtherInvoicesKeepTheirState(): void {

		$this->assertFalse($this->build(180.0)->isNothingToPay(), 'une facture à régler');
		$this->assertFalse(new Invoicing(['type' => 380, 'status' => Invoicing::WAITING, 'pdpStatus' => NULL, 'netPriceIncludingVat' => NULL])->isNothingToPay(), 'une facture que la plateforme n\'a pas encore rendue');
		$this->assertFalse($this->build(0.0, ['type' => 381])->isNothingToPay(), 'un avoir');
		$this->assertFalse($this->build(0.0, ['pdpStatus' => InvoicingSetting::STATUS_REFUSED])->isNothingToPay(), 'une facture refusée');
		$this->assertFalse($this->build(0.0, ['pdpStatus' => InvoicingSetting::REJECTED_STATUSES[0]])->isNothingToPay(), 'une facture rejetée');
		$this->assertFalse($this->build(0.0, ['direction' => Invoicing::OUT, 'status' => Invoicing::ERROR, 'pdpStatus' => NULL])->isNothingToPay(), 'un envoi en erreur');

	}

}
?>
