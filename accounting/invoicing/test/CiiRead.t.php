<?php
namespace invoicing;

/**
 * La lecture de l'en-tête d'une facture CII, `CiiReadLib`, celle qu'un justificatif Factur-X donne
 * sans passer par un modèle de langue (lot 2 des justificatifs).
 *
 * Les XML sont écrits à la main, sur les chemins qu'écrit `CiiBuilderLib` : aucune base n'est lue.
 *
 * Lancement : dev/test package=invoicing file=CiiRead
 */
class CiiReadTest extends \Test {

	public function testAnInvoiceIsRead(): void {

		$reading = CiiReadLib::read($this->getXml());

		$this->assertEquals(380, $reading['type'], 'le code de type, en entier');
		$this->assertEquals('Les Graines du Causse', $reading['thirdPartyName'], 'le nom du vendeur');
		$this->assertEquals('123456789', $reading['siren'], 'le SIREN, préfixe du SIRET');
		$this->assertEquals('FR32123456789', $reading['vatNumber'], 'le numéro de TVA, au schéma VA et non FC');
		$this->assertEquals('F2026-0042', $reading['number'], 'le numéro');
		$this->assertEquals('2026-10-01', $reading['date'], 'la date au format 102');
		$this->assertEquals('2026-10-31', $reading['dueDate'], 'l\'échéance');
		$this->assertEquals(16.88, $reading['amount'], 'le total TTC');
		$this->assertEquals('EUR', $reading['currency'], 'la devise');
		$this->assertEquals([['rate' => 5.5, 'base' => 16.0, 'amount' => 0.88]], $reading['vatByRate'], 'la TVA de l\'en-tête, sans celle des lignes');

		foreach(['Les Graines du Causse', 'F2026-0042', 'GAEC du Plateau', 'Semences de carotte', 'Livraison groupée'] as $text) {
			$this->assertTrue(str_contains($reading['text'], $text), 'le texte de recherche porte '.$text);
		}

	}

	public function testACreditNoteIsNegative(): void {

		$reading = CiiReadLib::read($this->getXml(type: '381', total: '16.88'));

		$this->assertEquals(381, $reading['type'], 'le code de type d\'un avoir');
		$this->assertEquals(-16.88, $reading['amount'], 'un avoir au total positif rend un montant négatif');
		$this->assertEquals([['rate' => 5.5, 'base' => -16.0, 'amount' => -0.88]], $reading['vatByRate'], 'sa TVA aussi');

		$reading = CiiReadLib::read($this->getXml(type: '381', total: '-16.88'));

		$this->assertEquals(-16.88, $reading['amount'], 'un avoir déjà signé ne repasse pas en positif');

		$reading = CiiReadLib::read($this->getXml(type: '380', total: '-16.88'));

		$this->assertEquals(-16.88, $reading['amount'], 'une facture au total négatif est un avoir');
		$this->assertEquals([['rate' => 5.5, 'base' => -16.0, 'amount' => -0.88]], $reading['vatByRate'], 'sa TVA aussi');

		foreach(['502', '503'] as $type) {
			$this->assertEquals(-16.88, CiiReadLib::read($this->getXml(type: $type))['amount'], 'un '.$type.' est un avoir');
		}

		$this->assertEquals(16.88, CiiReadLib::read($this->getXml(type: '532'))['amount'], 'un 532 au total positif reste une facture, hors de la liste de la facturation électronique');

	}

	/** La TVA due par l'acheteur se lit sur une catégorie de l'en-tête, AE ou K, jamais sur celle d'une ligne. AE l'emporte. */
	public function testAutoLiquidationIsReadOnTheHeader(): void {

		$xml = $this->getXml();

		$this->assertEquals(NULL, CiiReadLib::read($xml)['autoLiquidation'], 'une catégorie S n\'est pas autoliquidée');

		foreach(['AE', 'K'] as $code) {
			$this->assertEquals($code, CiiReadLib::read(str_replace('<ram:CategoryCode>S</ram:CategoryCode>', '<ram:CategoryCode>'.$code.'</ram:CategoryCode>', $xml))['autoLiquidation'], 'une catégorie '.$code.' de l\'en-tête est rendue');
		}

		$xmlBoth = str_replace(
			'<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>',
			'<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode><ram:ApplicableTradeTax><ram:CalculatedAmount>0.00</ram:CalculatedAmount><ram:TypeCode>VAT</ram:TypeCode><ram:BasisAmount>10.00</ram:BasisAmount><ram:CategoryCode>K</ram:CategoryCode><ram:RateApplicablePercent>0</ram:RateApplicablePercent></ram:ApplicableTradeTax>',
			str_replace('<ram:CategoryCode>S</ram:CategoryCode>', '<ram:CategoryCode>AE</ram:CategoryCode>', $xml)
		);

		$this->assertEquals('AE', CiiReadLib::read($xmlBoth)['autoLiquidation'], 'AE l\'emporte sur K, quel que soit l\'ordre de l\'en-tête');

		$xmlLine = str_replace('<ram:RateApplicablePercent>20</ram:RateApplicablePercent>', '<ram:CategoryCode>AE</ram:CategoryCode><ram:RateApplicablePercent>20</ram:RateApplicablePercent>', $xml);

		$this->assertTrue(str_contains($xmlLine, '<ram:CategoryCode>AE</ram:CategoryCode><ram:RateApplicablePercent>20'), 'contrôle : la ligne porte bien la catégorie AE');
		$this->assertEquals(NULL, CiiReadLib::read($xmlLine)['autoLiquidation'], 'une catégorie AE sur une ligne seule ne dit rien de l\'en-tête');

	}

	/** Le moyen de paiement (BT-81) se lit sur l'en-tête, tel quel : la traduction en mode est l'affaire de celui qui lit. */
	public function testPaymentMeansIsRead(): void {

		$xml = $this->getXml();

		$this->assertEquals(NULL, CiiReadLib::read($xml)['paymentMeans'], 'sans moyen de paiement, rien');

		$xmlTransfer = str_replace(
			'<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>',
			'<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode><ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>58</ram:TypeCode></ram:SpecifiedTradeSettlementPaymentMeans><ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>48</ram:TypeCode></ram:SpecifiedTradeSettlementPaymentMeans>',
			$xml
		);

		$this->assertEquals('58', CiiReadLib::read($xmlTransfer)['paymentMeans'], 'le premier moyen de l\'en-tête, un virement SEPA');

		$xmlEmpty = str_replace('<ram:TypeCode>58</ram:TypeCode>', '<ram:TypeCode> </ram:TypeCode>', $xmlTransfer);

		$this->assertEquals(NULL, CiiReadLib::read(str_replace('<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>48</ram:TypeCode></ram:SpecifiedTradeSettlementPaymentMeans>', '', $xmlEmpty))['paymentMeans'], 'un code vide ne se lit pas');

	}

	public function testMissingValuesAreNull(): void {

		$reading = CiiReadLib::read($this->getXml(dueDate: FALSE, siren: FALSE, date: '20261331'));

		$this->assertEquals(NULL, $reading['dueDate'], 'pas d\'échéance');
		$this->assertEquals(NULL, $reading['siren'], 'un identifiant GLN ne dit pas de SIREN');
		$this->assertEquals(NULL, $reading['date'], 'une date impossible ne se lit pas');

	}

	public function testAnythingElseIsNotRead(): void {

		$this->assertEquals(NULL, CiiReadLib::read('<rsm:CrossIndustryInvoice'), 'un XML mal formé');
		$this->assertEquals(NULL, CiiReadLib::read('<?xml version="1.0"?><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>'), 'un XML qui n\'est pas du CII');
		$this->assertEquals(NULL, CiiReadLib::read($this->getXml(number: FALSE, total: FALSE)), 'ni numéro ni total');

	}

	/** Ce qu'une vente importée lit en plus de l'en-tête (R-46b) : les parties, la livraison, le solde dû, les lignes et les remises. */
	public function testASaleIsRead(): void {

		$reading = CiiReadLib::read($this->getXmlSale());

		$this->assertEquals('12345678900017', $reading['siret'], 'le SIRET du vendeur, entier');
		$this->assertEquals('2 route du Causse, Lieu-dit Le Mas', $reading['address'], 'son adresse, lignes jointes');
		$this->assertEquals('48000', $reading['postcode'], 'son code postal');
		$this->assertEquals('Mende', $reading['city'], 'sa ville');
		$this->assertEquals('contact@graines.example.org', $reading['email'], 'son adresse électronique, au schéma EM');

		$this->assertEquals([
			'name' => 'GAEC du Plateau',
			'siren' => '000000026',
			'siret' => '00000002600013',
			'vatNumber' => 'FR90000000026',
			'address' => '3 place du Marché',
			'postcode' => '26400',
			'city' => 'Crest',
			'email' => NULL,
		], $reading['buyer'], 'le client');

		$this->assertEquals('2026-09-30', $reading['deliveryDate'], 'la date de livraison');
		$this->assertEquals(12.0, $reading['duePayable'], 'le solde dû');

		$this->assertEquals([
			['id' => '1', 'reference' => 'CAR-1', 'name' => 'Semences de carotte', 'quantity' => 4.0, 'unitCode' => 'KGM', 'amount' => 10.0, 'vatCode' => 'S', 'vatRate' => 5.5, 'period' => NULL],
			['id' => '2', 'reference' => NULL, 'name' => 'Terreau', 'quantity' => 1.0, 'unitCode' => NULL, 'amount' => 6.0, 'vatCode' => 'S', 'vatRate' => 20.0, 'period' => NULL],
		], $reading['lines'], 'les lignes, hors taxes');

		$this->assertEquals([
			['amount' => -1.0, 'reason' => 'Remise fidélité', 'vatRate' => 5.5],
			['amount' => 2.0, 'reason' => 'FC', 'vatRate' => 20.0],
		], $reading['allowances'], 'une remise négative, des frais positifs, le code quand le motif manque');

	}

	/** Un BASIC WL n'a ni ligne ni client : l'en-tête se lit comme avant. */
	public function testABasicWlIsRead(): void {

		$reading = CiiReadLib::read($this->getXmlSale(lines: FALSE));

		$this->assertEquals('F2026-0043', $reading['number'], 'l\'en-tête est lu');
		$this->assertEquals([], $reading['lines'], 'aucune ligne');
		$this->assertEquals([], $reading['allowances'], 'aucune remise');
		$this->assertEquals(NULL, $reading['buyer'], 'aucun client');
		$this->assertEquals(NULL, $reading['deliveryDate'], 'aucune livraison');
		$this->assertEquals(NULL, $reading['duePayable'], 'aucun solde dû');
		$this->assertEquals(NULL, $reading['invoicePeriod'], 'aucune période');

	}

	/**
	 * La période de la facture (BG-14) et celle de chaque ligne (BG-26), en `[début, fin]`, que la clôture reprend pour un
	 * justificatif d'achat. Une borne seule, ou une fin avant le début, ne font pas une période.
	 */
	public function testThePeriodsAreRead(): void {

		$reading = CiiReadLib::read($this->getXmlPeriod(['20261101', '20270131'], [['20261101', '20261130'], NULL]));

		$this->assertEquals(['2026-11-01', '2027-01-31'], $reading['invoicePeriod'], 'la période de la facture');
		$this->assertEquals([['2026-11-01', '2026-11-30'], NULL], array_column($reading['lines'], 'period'), 'la période de la première ligne, aucune sur la seconde');

		$reading = CiiReadLib::read($this->getXmlPeriod(NULL, []));

		$this->assertEquals([NULL, []], [$reading['invoicePeriod'], $reading['lines']], 'sans période ni ligne');

		$cases = [
			[['20261101', NULL], 'un début seul'],
			[[NULL, '20270131'], 'une fin seule'],
			[['20270131', '20261101'], 'une fin avant le début'],
			[['20261101', '20261331'], 'une fin qui n\'est pas une date'],
		];

		foreach($cases as [$period, $case]) {

			$reading = CiiReadLib::read($this->getXmlPeriod($period, [$period]));

			$this->assertEquals([NULL, [NULL]], [$reading['invoicePeriod'], array_column($reading['lines'], 'period')], $case.' : aucune période, ni sur la facture ni sur la ligne');

		}

		$reading = CiiReadLib::read($this->getXmlPeriod(['20261101', '20261101'], [['20261101', '20261101']]));

		$this->assertEquals([['2026-11-01', '2026-11-01'], [['2026-11-01', '2026-11-01']]], [$reading['invoicePeriod'], array_column($reading['lines'], 'period')], 'une période d\'un seul jour');

	}

	/** Une facture d'achat dont la facture et chaque ligne portent, ou non, leurs bornes de période. */
	private function getXmlPeriod(?array $period, array $periodsLine): string {

		$getPeriod = fn(?array $period) => ($period === NULL) ? '' : '<ram:BillingSpecifiedPeriod>'.
			(($period[0] === NULL) ? '' : '<ram:StartDateTime><udt:DateTimeString format="102">'.$period[0].'</udt:DateTimeString></ram:StartDateTime>').
			(($period[1] === NULL) ? '' : '<ram:EndDateTime><udt:DateTimeString format="102">'.$period[1].'</udt:DateTimeString></ram:EndDateTime>').
			'</ram:BillingSpecifiedPeriod>';

		$lines = '';

		foreach($periodsLine as $position => $periodLine) {
			$lines .= '
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:AssociatedDocumentLineDocument><ram:LineID>'.($position + 1).'</ram:LineID></ram:AssociatedDocumentLineDocument>
			<ram:SpecifiedTradeProduct><ram:Name>Abonnement</ram:Name></ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeSettlement>'.$getPeriod($periodLine).'<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>10.00</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation></ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.CiiReadLib::RSM.'" xmlns:ram="'.CiiReadLib::RAM.'" xmlns:udt="'.CiiReadLib::UDT.'">
	<rsm:ExchangedDocument><ram:ID>F2026-0044</ram:ID><ram:TypeCode>380</ram:TypeCode></rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>'.$lines.'
		<ram:ApplicableHeaderTradeSettlement>
			'.$getPeriod($period).'
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation><ram:GrandTotalAmount>12.00</ram:GrandTotalAmount></ram:SpecifiedTradeSettlementHeaderMonetarySummation>
		</ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

	private function getXmlSale(bool $lines = TRUE): string {

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.CiiReadLib::RSM.'" xmlns:ram="'.CiiReadLib::RAM.'" xmlns:udt="'.CiiReadLib::UDT.'">
	<rsm:ExchangedDocument>
		<ram:ID>F2026-0043</ram:ID>
		<ram:TypeCode>380</ram:TypeCode>
		<ram:IssueDateTime><udt:DateTimeString format="102">20261001</udt:DateTimeString></ram:IssueDateTime>
	</rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>'.($lines ? '
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:AssociatedDocumentLineDocument><ram:LineID>1</ram:LineID></ram:AssociatedDocumentLineDocument>
			<ram:SpecifiedTradeProduct><ram:SellerAssignedID>CAR-1</ram:SellerAssignedID><ram:Name>Semences de carotte</ram:Name></ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="KGM">4.0000</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>
			<ram:SpecifiedLineTradeSettlement>
				<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>5.5</ram:RateApplicablePercent></ram:ApplicableTradeTax>
				<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>10.00</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>
			</ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:AssociatedDocumentLineDocument><ram:LineID>2</ram:LineID></ram:AssociatedDocumentLineDocument>
			<ram:SpecifiedTradeProduct><ram:Name>Terreau</ram:Name></ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity>1</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>
			<ram:SpecifiedLineTradeSettlement>
				<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>20</ram:RateApplicablePercent></ram:ApplicableTradeTax>
				<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>6.00</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>
			</ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>' : '').'
		<ram:ApplicableHeaderTradeAgreement>
			<ram:SellerTradeParty>
				<ram:GlobalID schemeID="0009">12345678900017</ram:GlobalID>
				<ram:Name>Les Graines du Causse</ram:Name>
				<ram:SpecifiedLegalOrganization><ram:ID schemeID="0002">123456789</ram:ID></ram:SpecifiedLegalOrganization>
				<ram:PostalTradeAddress>
					<ram:PostcodeCode>48000</ram:PostcodeCode>
					<ram:LineOne>2 route du Causse</ram:LineOne>
					<ram:LineTwo>Lieu-dit Le Mas</ram:LineTwo>
					<ram:CityName>Mende</ram:CityName>
					<ram:CountryID>FR</ram:CountryID>
				</ram:PostalTradeAddress>
				<ram:URIUniversalCommunication><ram:URIID schemeID="EM">contact@graines.example.org</ram:URIID></ram:URIUniversalCommunication>
			</ram:SellerTradeParty>'.($lines ? '
			<ram:BuyerTradeParty>
				<ram:GlobalID schemeID="0009">00000002600013</ram:GlobalID>
				<ram:Name>GAEC du Plateau</ram:Name>
				<ram:SpecifiedLegalOrganization><ram:ID schemeID="0002">000000026</ram:ID></ram:SpecifiedLegalOrganization>
				<ram:PostalTradeAddress>
					<ram:PostcodeCode>26400</ram:PostcodeCode>
					<ram:LineOne>3 place du Marché</ram:LineOne>
					<ram:CityName>Crest</ram:CityName>
					<ram:CountryID>FR</ram:CountryID>
				</ram:PostalTradeAddress>
				<ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">FR90000000026</ram:ID></ram:SpecifiedTaxRegistration>
			</ram:BuyerTradeParty>' : '').'
		</ram:ApplicableHeaderTradeAgreement>'.($lines ? '
		<ram:ApplicableHeaderTradeDelivery>
			<ram:ActualDeliverySupplyChainEvent><ram:OccurrenceDateTime><udt:DateTimeString format="102">20260930</udt:DateTimeString></ram:OccurrenceDateTime></ram:ActualDeliverySupplyChainEvent>
		</ram:ApplicableHeaderTradeDelivery>' : '').'
		<ram:ApplicableHeaderTradeSettlement>
			<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>'.($lines ? '
			<ram:SpecifiedTradeAllowanceCharge>
				<ram:ChargeIndicator><udt:Indicator>false</udt:Indicator></ram:ChargeIndicator>
				<ram:ActualAmount>1.00</ram:ActualAmount>
				<ram:Reason>Remise fidélité</ram:Reason>
				<ram:CategoryTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>5.5</ram:RateApplicablePercent></ram:CategoryTradeTax>
			</ram:SpecifiedTradeAllowanceCharge>
			<ram:SpecifiedTradeAllowanceCharge>
				<ram:ChargeIndicator><udt:Indicator>true</udt:Indicator></ram:ChargeIndicator>
				<ram:ActualAmount>2.00</ram:ActualAmount>
				<ram:ReasonCode>FC</ram:ReasonCode>
				<ram:CategoryTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>20</ram:RateApplicablePercent></ram:CategoryTradeTax>
			</ram:SpecifiedTradeAllowanceCharge>' : '').'
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation>
				<ram:GrandTotalAmount>19.38</ram:GrandTotalAmount>'.($lines ? '
				<ram:DuePayableAmount>12.00</ram:DuePayableAmount>' : '').'
			</ram:SpecifiedTradeSettlementHeaderMonetarySummation>
		</ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

	private function getXml(string $type = '380', string|false $total = '16.88', string|false $number = 'F2026-0042', string $date = '20261001', bool $dueDate = TRUE, bool $siren = TRUE): string {

		$identifiers = $siren ?
			'<ram:GlobalID schemeID="0009">12345678900017</ram:GlobalID>
				<ram:Name>Les Graines du Causse</ram:Name>
				<ram:SpecifiedLegalOrganization><ram:ID schemeID="0002">123456789</ram:ID></ram:SpecifiedLegalOrganization>' :
			'<ram:GlobalID schemeID="0088">3012345678901</ram:GlobalID>
				<ram:Name>Les Graines du Causse</ram:Name>';

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.CiiReadLib::RSM.'" xmlns:ram="'.CiiReadLib::RAM.'" xmlns:udt="'.CiiReadLib::UDT.'">
	<rsm:ExchangedDocument>
		'.($number === FALSE ? '' : '<ram:ID>'.$number.'</ram:ID>').'
		<ram:TypeCode>'.$type.'</ram:TypeCode>
		<ram:IssueDateTime><udt:DateTimeString format="102">'.$date.'</udt:DateTimeString></ram:IssueDateTime>
		<ram:IncludedNote><ram:Content>Livraison groupée</ram:Content></ram:IncludedNote>
	</rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:SpecifiedTradeProduct><ram:Name>Semences de carotte</ram:Name></ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeSettlement>
				<ram:ApplicableTradeTax><ram:CalculatedAmount>9.99</ram:CalculatedAmount><ram:RateApplicablePercent>20</ram:RateApplicablePercent></ram:ApplicableTradeTax>
			</ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>
		<ram:ApplicableHeaderTradeAgreement>
			<ram:SellerTradeParty>
				'.$identifiers.'
				<ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">FR32123456789</ram:ID></ram:SpecifiedTaxRegistration>
				<ram:SpecifiedTaxRegistration><ram:ID schemeID="FC">123456789</ram:ID></ram:SpecifiedTaxRegistration>
			</ram:SellerTradeParty>
			<ram:BuyerTradeParty><ram:Name>GAEC du Plateau</ram:Name></ram:BuyerTradeParty>
		</ram:ApplicableHeaderTradeAgreement>
		<ram:ApplicableHeaderTradeSettlement>
			<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>
			<ram:ApplicableTradeTax>
				<ram:CalculatedAmount>0.88</ram:CalculatedAmount>
				<ram:TypeCode>VAT</ram:TypeCode>
				<ram:BasisAmount>16.00</ram:BasisAmount>
				<ram:CategoryCode>S</ram:CategoryCode>
				<ram:RateApplicablePercent>5.5</ram:RateApplicablePercent>
			</ram:ApplicableTradeTax>
			'.($dueDate ? '<ram:SpecifiedTradePaymentTerms><ram:DueDateDateTime><udt:DateTimeString format="102">20261031</udt:DateTimeString></ram:DueDateDateTime></ram:SpecifiedTradePaymentTerms>' : '').'
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation>
				'.($total === FALSE ? '' : '<ram:GrandTotalAmount>'.$total.'</ram:GrandTotalAmount>').'
			</ram:SpecifiedTradeSettlementHeaderMonetarySummation>
		</ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

}
?>
