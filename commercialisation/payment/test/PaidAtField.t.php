<?php
namespace payment;

/**
 * Le champ de date de paiement, quand le document réglé n'a pas encore de date.
 *
 * Une facture électronique émise naît en squelette à l'envoi (`SuperpdpBuilderLib::buildInvoiceSkeleton()`),
 * sans date : c'est cette absence qui la désigne à la resynchronisation (`Invoicing::acceptSynchronize()`).
 * Le bouton « Le jour de la vente » affichait alors une date nulle et emportait le panneau des
 * paiements entier, en production le 25/09/2026 sur une structure, cinq secondes après l'envoi
 * de la facture.
 *
 * Lancement : dev/test package=payment file=PaidAtField
 */
class PaidAtFieldTest extends \Test {

	private function render(?string $date): string {

		$ePayment = new Payment([
			'source' => Payment::INVOICING,
			'invoicing' => new \invoicing\Invoicing(['date' => $date]),
			'status' => Payment::NOT_PAID,
			'paidAt' => NULL,
		]);

		return new \util\FormUi()->dynamicField($ePayment, 'paidAt');

	}

	public function testADocumentWithoutDateOffersNoSaleDay(): void {

		$this->assertEquals(1, substr_count($this->render(NULL), encode('Payment.setPaidAt(this, "")')), 'une facture encore sans date ne propose pas de jour de vente, seulement un autre jour');

		$html = $this->render('2026-09-01');

		$this->assertTrue(str_contains($html, encode('Payment.setPaidAt(this, "2026-09-01")')), 'témoin : une facture datée propose son jour de vente');

	}

}
?>
