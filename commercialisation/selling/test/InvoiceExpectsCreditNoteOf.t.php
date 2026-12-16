<?php
namespace selling;

/**
 * `acceptDownloadInvoicing()` et `hasCorrectedInvoice()` déclarent `creditNoteOf`, que
 * `InvoiceLib::getCorrectedByCreditNote()` lit pour l'avoir d'une facture d'acompte. Une sélection
 * qui ne le charge pas est refusée dès l'entrée, pour toute facture : sans la déclaration, une
 * facture positive répondait, et la sélection partielle ne se voyait qu'au premier avoir.
 *
 * Lancement : dev/test package=selling file=InvoiceExpectsCreditNoteOf
 */
class InvoiceExpectsCreditNoteOfTest extends \Test {

	/** Une facture positive d'un particulier, avec tout ce que les deux méthodes lisent, sauf `creditNoteOf`. */
	private function getInvoiceWithoutCreditNoteOf(): Invoice {

		return new Invoice([
			'id' => 1,
			'structure' => new \structure\Structure(['id' => 1]),
			'priceExcludingVat' => 10.0,
			'sales' => [],
			'customerElectronicAddress' => NULL,
			'structureElectronicAddress' => NULL,
			'customer' => new Customer([
				'id' => 1,
				'type' => Customer::PRIVATE,
				'siret' => NULL,
				'electronicAddress' => NULL,
				'thirdParty' => new \thirdParty\ThirdParty(),
				'invoiceCountry' => new \user\Country()
			])
		]);

	}

	public function testAcceptDownloadInvoicingExpectsCreditNoteOf(): void {

		try {
			$this->getInvoiceWithoutCreditNoteOf()->acceptDownloadInvoicing();
			$this->assertFail('acceptDownloadInvoicing() a répondu sans creditNoteOf');
		} catch(\ElementException $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'creditNoteOf'), 'l\'exception nomme creditNoteOf');
		}

	}

	public function testAcceptSendInvoicingExpectsCreditNoteOf(): void {

		try {
			$this->getInvoiceWithoutCreditNoteOf()->acceptSendInvoicing();
			$this->assertFail('acceptSendInvoicing() a répondu sans creditNoteOf');
		} catch(\ElementException $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'creditNoteOf'), 'l\'exception nomme creditNoteOf');
		}

	}

	public function testHasCorrectedInvoiceExpectsCreditNoteOf(): void {

		try {
			$this->getInvoiceWithoutCreditNoteOf()->hasCorrectedInvoice();
			$this->assertFail('hasCorrectedInvoice() a répondu sans creditNoteOf');
		} catch(\ElementException $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'creditNoteOf'), 'l\'exception nomme creditNoteOf');
		}

	}

	/** Le témoin : avec `creditNoteOf` chargé, la même facture répond, et un particulier ne part pas en facture électronique. */
	public function testAcceptDownloadInvoicingWithCreditNoteOf(): void {

		$eInvoice = $this->getInvoiceWithoutCreditNoteOf();
		$eInvoice['creditNoteOf'] = new Invoice();

		$this->assertFalse($eInvoice->acceptDownloadInvoicing());

	}

}
?>
