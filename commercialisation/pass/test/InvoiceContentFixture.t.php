<?php
namespace pass;

/**
 * Décor des tests qui lisent les produits d'un abonnement sur ses factures (`InvoiceContentTest`) et sur l'avoir de ses
 * livraisons (`CreditNoteContentTest`), et les lignes du XML de la finale (`InvoiceLinesTest`) : le HTML que le PDF
 * imprime, ses totaux, et les totaux et les lignes du XML de la même pièce.
 */
abstract class InvoiceContentFixtureTest extends PassFixtureTest {

	/**
	 * Ce que le PDF imprime : par taux, le hors taxes des lignes facturées et la TVA de la boite des taux, puis le total
	 * hors taxes et le montant à payer. Les lignes facturées sont celles des produits sur la finale, celles de
	 * l'acompte reçu sur la facture d'acompte, dont les produits, en lignes de détail, ne désignent que la commande.
	 */
	protected function readPdf(string $html): array {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

		$xpath = new \DOMXPath($document);

		$byRate = [];

		foreach($xpath->query('//tr[contains(concat(" ", @class, " "), " pdf-document-item ") and not(contains(@class, "pdf-document-item-detail")) and not(contains(@class, "pdf-document-item-subtotal")) and td[contains(@class, "pdf-document-price")]]') as $row) {
			$rate = $this->toFloat($xpath->query('td[contains(@class, "pdf-document-vat")]', $row)->item(0)->textContent);
			$byRate[(string)$rate]['amount'] = round(($byRate[(string)$rate]['amount'] ?? 0.0) + $this->toFloat($xpath->query('td[contains(@class, "pdf-document-price")]', $row)->item(0)->textContent), 2);
		}

		$cells = [];

		foreach($xpath->query('//div[contains(@class, "pdf-document-vat-rates")]/div') as $cell) {
			$cells[] = $cell->textContent;
		}

		$this->assertEquals(['Taux TVA', 'Total HT', 'TVA'], array_slice($cells, 0, 3), 'la boite des taux, en hors taxes');

		foreach(array_chunk(array_slice($cells, 3), 3) as [$rate, $amount, $vat]) {
			$this->assertEquals($byRate[(string)$this->toFloat($rate)]['amount'], $this->toFloat($amount), 'le hors taxes du taux '.$rate.' : les lignes et la boite');
			$byRate[(string)$this->toFloat($rate)]['vat'] = $this->toFloat($vat);
		}

		ksort($byRate);

		$totals = [];

		foreach($xpath->query('//div[contains(@class, "pdf-document-total-label")]') as $label) {
			$totals[trim($label->textContent)] = $this->toFloat($label->nextSibling->textContent);
		}

		return [
			'byRate' => $byRate,
			'amountExcludingVat' => $totals['Total HT'],
			'amountIncludingVat' => $totals['Total TTC'],
			'payable' => $totals['Net à payer'] ?? $totals['Total TTC'],
		];

	}

	/**
	 * La facture et sa structure telles que `\selling\InvoicingLib` les charge pour le XML (`getForElectronicInvoice()`,
	 * privée, appelée telle quelle pour ne pas en recopier la sélection). Le client et la structure du décor reçoivent en
	 * mémoire ce que le CII et l'UBL exigent pour se construire : aucun montant n'en change.
	 *
	 * @return array{0: \structure\Structure, 1: \selling\Invoice}
	 */
	protected function getElectronic(\selling\Invoice $eInvoice): array {

		[$eStructure, $eInvoice] = new \ReflectionMethod(\selling\InvoicingLib::class, 'getForElectronicInvoice')->invoke(NULL, \selling\InvoiceLib::getById($eInvoice['id']));

		$eStructure->merge([
			'siret' => '12345678900012',
			'legalName' => 'EARL du décor',
			'legalStreet1' => '1 chemin du décor',
			'legalPostcode' => '63000',
			'legalCity' => 'Clermont-Ferrand',
			'legalCountry' => new \user\Country(['id' => 1, 'code' => 'FR']),
		]);

		$eInvoice['customer']->merge([
			'invoiceStreet1' => '2 rue du décor',
			'invoicePostcode' => '63000',
			'invoiceCity' => 'Clermont-Ferrand',
			'invoiceCountry' => new \user\Country(['id' => 1, 'code' => 'FR']),
		]);

		return [$eStructure, $eInvoice];

	}

	protected function buildCii(\structure\Structure $eStructure, \selling\Invoice $eInvoice): string {

		$builder = new \invoicing\CiiBuilderLib($eStructure, $eInvoice);
		$this->assertEquals([], $builder->getMissing(), 'le CII se construit');

		return $builder->build();

	}

	protected function buildUbl(\structure\Structure $eStructure, \selling\Invoice $eInvoice): string {

		// L'UBL ne part que pour un client professionnel, dont il lit le SIRET et l'adresse électronique
		$eInvoice['customer']['siret'] = '00000003400025';
		$eInvoice['customerElectronicAddress'] = '000000026_ACHATS';
		$eInvoice['structureElectronicAddress'] = '123456789_STD';

		return new \invoicing\UblBuilderLib($eStructure, $eInvoice)->build();

	}

	protected function getCiiXpath(string $xml): \DOMXPath {

		$xpath = new \DOMXPath($this->loadXml($xml));
		$xpath->registerNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');

		return $xpath;

	}

	protected function getUblXpath(string $xml): \DOMXPath {

		$xpath = new \DOMXPath($this->loadXml($xml));
		$xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
		$xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

		return $xpath;

	}

	/**
	 * Les lignes (BG-25) et la période (BG-14) du CII qu'embarque le Factur-X et de l'UBL qui part à la plateforme, sous la
	 * même forme : `lines`, par identifiant (BT-126), `name`, `quantity`, `unitPrice`, `amount`, `vatRate` et `period`, le
	 * début et la fin, ou `NULL` sans BG-26 ; `period`, de même pour la facture.
	 */
	protected function readCiiLines(string $xml): array {

		$xpath = $this->getCiiXpath($xml);

		return $this->readLines($xpath, '//ram:IncludedSupplyChainTradeLineItem', [
			'id' => './/ram:LineID',
			'name' => './/ram:SpecifiedTradeProduct/ram:Name',
			'quantity' => './/ram:BilledQuantity',
			'unitPrice' => './/ram:NetPriceProductTradePrice/ram:ChargeAmount',
			'amount' => './/ram:LineTotalAmount',
			'vatRate' => './/ram:RateApplicablePercent',
		], './/ram:BillingSpecifiedPeriod', '//ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod', ['ram:StartDateTime', 'ram:EndDateTime']);

	}

	protected function readUblLines(string $xml): array {

		$xpath = $this->getUblXpath($xml);

		return $this->readLines($xpath, '//cac:InvoiceLine', [
			'id' => 'cbc:ID',
			'name' => 'cac:Item/cbc:Name',
			'quantity' => 'cbc:InvoicedQuantity',
			'unitPrice' => 'cac:Price/cbc:PriceAmount',
			'amount' => 'cbc:LineExtensionAmount',
			'vatRate' => 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent',
		], 'cac:InvoicePeriod', '/*/cac:InvoicePeriod', ['cbc:StartDate', 'cbc:EndDate']);

	}

	private function readLines(\DOMXPath $xpath, string $line, array $paths, string $linePeriod, string $invoicePeriod, array $bounds): array {

		// Le CII écrit ses dates en Ymd, l'UBL en Y-m-d
		$readPeriod = fn(?\DOMNode $node): ?array => ($node === NULL) ? NULL : array_map(
			fn(string $bound) => date('Y-m-d', strtotime(trim($xpath->query($bound, $node)->item(0)->textContent))),
			$bounds
		);

		$lines = [];

		foreach($xpath->query($line) as $node) {

			$values = array_map(fn(string $path) => $xpath->query($path, $node)->item(0)->textContent, $paths);

			foreach(['quantity', 'unitPrice', 'amount', 'vatRate'] as $property) {
				$values[$property] = (float)$values[$property];
			}

			$this->assertFalse(isset($lines[$values['id']]), 'un identifiant par ligne, '.$values['id']);

			$lines[$values['id']] = $values + ['period' => $readPeriod($xpath->query($linePeriod, $node)->item(0))];

		}

		return [
			'lines' => $lines,
			'period' => $readPeriod($xpath->query($invoicePeriod)->item(0)),
		];

	}

	/** Ce que disent les totaux du CII et de l'UBL de la facture, sous la forme de `readPdf()`. */
	protected function readXml(\selling\Invoice $eInvoice): array {

		[$eStructure, $eInvoice] = $this->getElectronic($eInvoice);

		$cii = $this->getCiiXpath($this->buildCii($eStructure, $eInvoice));

		$byRate = [];

		foreach($cii->query('//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax') as $tax) {
			$byRate[(string)(float)$cii->query('ram:RateApplicablePercent', $tax)->item(0)->textContent] = [
				'amount' => (float)$cii->query('ram:BasisAmount', $tax)->item(0)->textContent,
				'vat' => (float)$cii->query('ram:CalculatedAmount', $tax)->item(0)->textContent,
			];
		}

		ksort($byRate);

		$summation = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/';

		$ciiValues = [
			'byRate' => $byRate,
			'amountExcludingVat' => (float)$cii->query($summation.'ram:TaxBasisTotalAmount')->item(0)->textContent,
			'amountIncludingVat' => (float)$cii->query($summation.'ram:GrandTotalAmount')->item(0)->textContent,
			'payable' => (float)$cii->query($summation.'ram:DuePayableAmount')->item(0)->textContent,
		];

		$ubl = $this->getUblXpath($this->buildUbl($eStructure, $eInvoice));

		$byRate = [];

		foreach($ubl->query('/*/cac:TaxTotal/cac:TaxSubtotal') as $tax) {
			$byRate[(string)(float)$ubl->query('cac:TaxCategory/cbc:Percent', $tax)->item(0)->textContent] = [
				'amount' => (float)$ubl->query('cbc:TaxableAmount', $tax)->item(0)->textContent,
				'vat' => (float)$ubl->query('cbc:TaxAmount', $tax)->item(0)->textContent,
			];
		}

		ksort($byRate);

		$ublValues = [
			'byRate' => $byRate,
			'amountExcludingVat' => (float)$ubl->query('/*/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount')->item(0)->textContent,
			'amountIncludingVat' => (float)$ubl->query('/*/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount')->item(0)->textContent,
			'payable' => (float)$ubl->query('/*/cac:LegalMonetaryTotal/cbc:PayableAmount')->item(0)->textContent,
		];

		return [$ciiValues, $ublValues];

	}

	private function loadXml(string $xml): \DOMDocument {

		$document = new \DOMDocument();
		$this->assertTrue($document->loadXML($xml), 'un XML bien formé');

		return $document;

	}

	// « 1 234,56 € », « 5.5 % » ou « 5,5 % » en nombre
	private function toFloat(string $text): float {
		return (float)str_replace([',', "\u{2212}"], ['.', '-'], preg_replace('/[^0-9,.\-\x{2212}]/u', '', $text));
	}

	protected function getLinesByName(array $content): array {
		return array_column($content['lines'], NULL, 'name');
	}

	protected function getLineValues(array $line): array {
		return [$line['quantity'], $line['unitPrice'], $line['amount'], $line['vatRate']];
	}

	protected function setHasVat(bool $hasVat): void {

		// Sans build() : il demanderait la date d'effet et l'historique d'un changement d'assujettissement, que ce test
		// n'éprouve pas ; la transaction de la méthode défait l'écriture
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	// Le jour du test : le dernier facturé de la structure, ou aujourd'hui, décalé d'un jour s'il tombe un mardi
	protected function setToday(): void {

		$today = max(\Clock::date(), \selling\InvoiceLib::getLastDate($this->eStructure) ?? \Clock::date());

		if(date('N', strtotime($today)) === '2') {
			$today = date('Y-m-d', strtotime($today.' + 1 day'));
		}

		$this->setClock($today);

	}

	protected function fill(\selling\Invoice $eInvoice): \selling\Invoice {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection());

		\selling\SaleLib::fillForInvoice($eInvoice);

		return $eInvoice;

	}

	protected function render(\selling\Invoice $eInvoice): string {
		return new \selling\PdfUi()->getInvoice($this->fill($eInvoice), \structure\StructureLib::getById($this->eStructure['id']));
	}

}
?>
