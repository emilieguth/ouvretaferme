<?php
namespace selling;

/**
 * Le bas du PDF d'une facture dit le même déjà réglé et le même net à payer que son Factur-X (BT-113, BT-115,
 * `\invoicing\UblBuilderLib::getPaymentAmounts()`), acomptes et règlements reçus compris. Le texte se lit ici parce que
 * le PDF est remis au client. Ce qui est éprouvé, sur la facture d'exemple de la configuration :
 * - rien reçu, puis réglée en partie sans acompte, avec acompte, et par un acompte seul ;
 * - payée et trop-perçue, qui n'ont plus rien à payer ;
 * - réglée puis remboursée au-delà de ses règlements, qui doit encore tout son TTC ;
 * - un avoir remboursé ;
 * - la facture d'exemple telle que la configuration l'affiche.
 *
 * Les états de paiement sont posés en mémoire sur la facture d'exemple, rien n'est écrit.
 *
 * Lancement : dev/test package=selling file=PdfNetToPay
 */
class PdfNetToPayTest extends \catalog\CatalogFixtureTest {

	const TOTAL = 165.50;

	protected function getTransactionModel(): \ModuleModel {
		return new InvoiceModel();
	}

	public function testNetToPay(): void {

		foreach([
			'rien reçu' => [[Invoice::NOT_PAID, NULL, NULL], NULL],
			'réglée en partie, sans acompte' => [[Invoice::PARTIAL_PAID, 40.0, NULL], [-40.0, 125.50]],
			'réglée en partie après un acompte' => [[Invoice::PARTIAL_PAID, 40.0, 50.0], [-90.0, 75.50]],
			'acompte seul' => [[Invoice::NOT_PAID, NULL, 50.0], [-50.0, 115.50]],
			'payée' => [[Invoice::PAID, self::TOTAL, NULL], [-self::TOTAL, 0.0]],
			'payée après un acompte' => [[Invoice::PAID, 115.50, 50.0], [-self::TOTAL, 0.0]],
			'trop-perçue' => [[Invoice::OVERPAID, 200.0, NULL], [-self::TOTAL, 0.0]],
			'remboursée au-delà de ses règlements' => [[Invoice::PARTIAL_PAID, -5.0, NULL], NULL],
		] as $case => [[$status, $paid, $deposit], $expected]) {

			$eInvoice = $this->getExample(self::TOTAL, $status, $paid, $deposit);

			$this->assertEquals($expected, $this->readPaid($eInvoice), $case);
			$this->assertEquals($eInvoice['paymentAmounts'][1], $expected[1] ?? self::TOTAL, $case.' : le net du PDF est celui du Factur-X');

		}

	}

	public function testCreditNote(): void {

		$this->assertEquals([self::TOTAL, 0.0], $this->readPaid($this->getExample(-self::TOTAL, Invoice::PAID, -self::TOTAL, NULL)), 'avoir remboursé : le remboursement déduit du total négatif');
		$this->assertEquals(NULL, $this->readPaid($this->getExample(-self::TOTAL, Invoice::NOT_PAID, NULL, NULL)), 'avoir à rembourser : son total seul');

	}

	public function testExample(): void {

		$eSaleExample = SaleLib::getExample($this->eStructure, Customer::PRO);

		$this->assertEquals([NULL, $eSaleExample['invoice']['priceIncludingVat']], $eSaleExample['invoice']['paymentAmounts'], 'l\'exemple n\'a rien reçu');
		$this->assertEquals(NULL, $this->readPaid($eSaleExample['invoice']), 'son total seul');

	}

	private function getExample(float $total, string $status, ?float $paid, ?float $deposit): Invoice {

		$eInvoice = SaleLib::getExample($this->eStructure, Customer::PRO)['invoice'];

		$eInvoice->merge([
			'priceIncludingVat' => $total,
			'netPriceIncludingVat' => round($total - ($deposit ?? 0.0), 2),
			'paymentStatus' => $status,
			'paymentAmount' => $paid,
			'paymentDepositAmount' => $deposit,
		]);

		// Comme `SaleLib::fillForInvoice()` le pose avant le rendu
		$eInvoice['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($eInvoice);

		return $eInvoice;

	}

	/**
	 * Les deux montants que le PDF imprime sous le total, « Déjà réglé » et « Net à payer », ou NULL quand il n'imprime
	 * que le total.
	 */
	private function readPaid(Invoice $eInvoice): ?array {

		$eSale = $eInvoice['cSale']->first();

		$html = new PdfUi()->getInvoiceFromSale($eInvoice, $eSale, $this->eStructure, $eSale['cItem']);

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

		$totals = [];

		foreach(new \DOMXPath($document)->query('//div[contains(@class, "pdf-document-total-label")]') as $label) {
			$totals[trim($label->textContent)] = $this->toFloat($label->nextSibling->textContent);
		}

		if(isset($totals['Net à payer']) === FALSE) {
			return NULL;
		}

		return [$totals['Déjà réglé'] ?? NULL, $totals['Net à payer']];

	}

	// « −1 234,56 € » en nombre
	private function toFloat(string $text): float {
		return (float)str_replace([',', "\u{2212}"], ['.', '-'], preg_replace('/[^0-9,.\-\x{2212}]/u', '', $text));
	}

}
?>
