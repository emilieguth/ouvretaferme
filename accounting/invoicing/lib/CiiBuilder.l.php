<?php
namespace invoicing;

/**
 * La facture au format UN/CEFACT CII, profil EN 16931, telle que Factur-X l'embarque dans le PDF.
 *
 * Même modèle sémantique que UblBuilderLib, dont il reprend les calculs (catégories de TVA, bases
 * taxables, période, cadre de facturation, acomptes, notes) : seule la syntaxe change. Les deux
 * documents doivent dire la même chose d'une même facture.
 *
 * Contrairement à l'UBL, qui part vers la plateforme agréée et lève une exception quand une donnée
 * manque, le CII n'est qu'un ajout au PDF : la facture reste valable sans lui. Le générateur commence
 * donc par dresser la facture (lignes, ventilation, totaux), dit par getMissing() ce qui l'empêche
 * d'être un document EN 16931 valide, et ne s'écrit que si rien ne manque. Un XML refusé par le
 * logiciel du client vaudrait moins que pas de XML du tout.
 */
class CiiBuilderLib {

	private const DATE_FORMAT = '102';

	private readonly bool $isCreditNote;
	private readonly bool $isPassCreditNote;
	private readonly bool $hasVat;

	/**
	 * Les lignes et la ventilation de TVA, en valeurs signées comme elles partent dans le document.
	 */
	private array $lines = [];
	private array $breakdown = [];

	private string $buyerAddressType;

	/**
	 * La période d'abonnement de chaque vente qui en porte une (`UblBuilderLib::getSalePeriods()`), lue une fois.
	 */
	private readonly array $salePeriods;

	public function __construct(
		private readonly \structure\Structure $eStructure,
		private readonly \selling\Invoice $eInvoice,
	) {

		$eStructure->expects(['siret', 'name', 'legalName', 'legalStreet1', 'legalStreet2', 'legalCity', 'legalPostcode', 'legalCountry']);
		$eInvoice->expects([
			'number', 'date', 'dueDate', 'paidAt', 'vat', 'vatByRate', 'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat',
			'paymentDepositAmount', 'paymentAmount', 'cSale', 'cPayment', 'customer', 'nature', 'paymentStatus', 'taxes', 'profile', 'deposits',
			'organic', 'conversion', 'customerElectronicAddress', 'structureElectronicAddress', 'mentionDebitsOption'
		]);

		$this->isCreditNote = $eInvoice->isCreditNote();
		$this->isPassCreditNote = $eInvoice->isPassCreditNote();
		$this->hasVat = $eStructure->hasVat();

		$this->buyerAddressType = $eInvoice['customer']->hasInvoiceAddress() ? 'invoice' : 'delivery';
		$this->salePeriods = UblBuilderLib::getSalePeriods($eInvoice);

		$this->lines = $this->computeLines();
		$this->breakdown = $this->computeBreakdown();

	}

	/**
	 * Ce qui empêche la facture d'être un document EN 16931 valide, une clé par motif. Un tableau vide
	 * veut dire que le XML peut être produit.
	 *
	 * Les règles d'EN 16931 citées sont celles que la facture peut enfreindre avec les données de OTF ;
	 * les autres tiennent par construction (devise, type de document, identifiant du vendeur).
	 */
	public function getMissing(): array {

		$missing = [];

		// BT-27, BG-5 : le vendeur, son nom légal et son adresse complète (article 242 nonies A de l'annexe II au CGI, 1°)
		if(
			empty($this->eStructure['siret']) or
			empty($this->eStructure['legalName']) or
			empty($this->eStructure['legalStreet1']) or
			empty($this->eStructure['legalPostcode']) or
			empty($this->eStructure['legalCity']) or
			empty($this->eStructure['legalCountry']['code'] ?? NULL)
		) {
			$missing[] = 'seller';
		}

		// BT-44, BG-8 et BR-11 : le nom du client et son adresse, pays compris
		$eCustomer = $this->eInvoice['customer'];
		$type = $this->buyerAddressType;

		if(
			empty($eCustomer['legalName'] ?? $eCustomer['name']) or
			empty($eCustomer[$type.'Street1']) or
			empty($eCustomer[$type.'Postcode']) or
			empty($eCustomer[$type.'City']) or
			$this->getBuyerCountryCode() === NULL
		) {
			$missing[] = 'buyer';
		}

		// BR-16 : au moins une ligne
		if($this->lines === []) {
			$missing[] = 'lines';
		}

		// BG-23 : une ventilation par taux, donc une seule catégorie par taux
		$codes = [];

		foreach($this->breakdown as $vatBreakdown) {
			$codes = array_merge($codes, $vatBreakdown['codes']);
		}

		if(count($codes) !== count($this->breakdown)) {
			$missing[] = 'categories';
		}

		// BR-IC-02, BR-IC-03, BR-AE-02, BR-AE-03 : livraison intracommunautaire et autoliquidation
		// exigent le numéro de TVA des deux parties
		if(array_intersect($codes, ['K', 'AE']) !== []) {
			if(empty($this->eStructure->conf()['vatNumber']) or empty($eCustomer['vatNumber'])) {
				$missing[] = 'vatNumber';
			}
		}

		if($this->isArithmeticConsistent() === FALSE) {
			$missing[] = 'amounts';
		}

		// BR-CO-25 : un montant à payer demande une échéance
		[, $payableAmount] = UblBuilderLib::getPaymentAmounts($this->eInvoice);

		if($payableAmount > 0 and UblBuilderLib::getDueDate($this->eInvoice) === NULL) {
			$missing[] = 'dueDate';
		}

		// BR-FR-05 : les mentions de pénalités, de frais de recouvrement et d'escompte, que la
		// structure peut avoir vidées dans sa configuration. Le validateur de SUPER PDP refuse alors
		// le Factur-X (facture 36436, le 06/10/2026), et c'est l'UBL qui part.
		$notes = UblBuilderLib::getNotes($this->eStructure, $this->eInvoice);

		foreach(['PMD', 'PMT', 'AAB'] as $code) {
			if($notes[$code] === NULL or $notes[$code] === '') {
				$missing[] = 'notes';
				break;
			}
		}

		return $missing;

	}

	public function isComplete(): bool {
		return $this->getMissing() === [];
	}

	public function build(): string {

		if($this->isComplete() === FALSE) {
			throw new \UnsupportedException('Invoice #'.$this->eInvoice['id'].' can not be built in CII: '.implode(', ', $this->getMissing()));
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100" xmlns:qdt="urn:un:unece:uncefact:data:standard:QualifiedDataType:100" xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">';
		$xml .= $this->buildContext();
		$xml .= $this->buildDocument();
		$xml .= '
	<rsm:SupplyChainTradeTransaction>';
		$xml .= $this->buildLines();
		$xml .= $this->buildAgreement();
		$xml .= $this->buildDelivery();
		$xml .= $this->buildSettlement();
		$xml .= '
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>
';

		return $xml;

	}

	// -------------------------------------------------------------------------
	// Modèle de la facture
	// -------------------------------------------------------------------------

	private function computeLines(): array {

		$lines = [];

		if($this->eInvoice['profile'] === \selling\Invoice::DEPOSIT) {

			$position = 1;

			foreach($this->eInvoice['vatByRate'] as $vatByRate) {

				$amount = $this->signed(round($vatByRate['amountExcludingVat'], 2));
				[$unitPrice, $quantity] = UblBuilderLib::normalizeLineSign($amount, 1.0);

				$lines[] = [
					'id' => (string)$position++,
					'name' => InvoicingUi::getDepositTranslation(),
					'reference' => NULL,
					'organic' => NULL,
					'unitCode' => 'C62',
					'quantity' => $quantity,
					'basisQuantity' => 1.0,
					'unitPrice' => $unitPrice,
					'initialPrice' => NULL,
					'amount' => $amount,
					'vatCode' => UblBuilderLib::getInvoiceVatCode($this->eInvoice, $this->hasVat, $vatByRate['vatRate']),
					'vatRate' => $vatByRate['vatRate'],
					'period' => NULL,
					'note' => NULL,
				];

			}

			return $lines;

		}

		if($this->eInvoice->offsetExists('passLines')) {

			foreach($this->eInvoice['passLines'] as $line) {

				$lines[] = [
					'id' => $line['id'],
					'name' => $line['name'],
					'reference' => NULL,
					'organic' => NULL,
					'unitCode' => UblBuilderLib::getUnitCode($line['unit']),
					'quantity' => $this->signed($line['quantity']),
					'basisQuantity' => 1.0,
					'unitPrice' => $line['unitPrice'],
					'initialPrice' => NULL,
					'amount' => $this->signed($line['amount']),
					'vatCode' => UblBuilderLib::resolveVatCode($line['eItem']['vatCode'], $this->hasVat),
					'vatRate' => $line['vatRate'],
					'period' => ($line['date'] === NULL) ? NULL : [$line['date'], $line['date']],
					'note' => $line['note'],
				];

			}

			return $lines;

		}

		$lineAmounts = UblBuilderLib::getLineAmounts($this->eInvoice);

		foreach($this->eInvoice['cSale'] as $eSale) {

			foreach($eSale['cItem'] as $eItem) {

				[$unitPrice, $quantity] = UblBuilderLib::normalizeLineSign($eItem->getInvoiceUnitPriceExcludingVat(), $this->signed($eItem['number']));

				// Le prix de référence suit le prix pratiqué : pris en valeur absolue, comme dans l'UBL.
				// Une remise négative (prix pratiqué au-dessus du prix de référence) n'a pas de sens
				// en BT-147 : le prix brut s'omet alors.
				$initialPrice = ($eItem['unitPriceInitial'] !== NULL) ? abs($eItem->getUnitInitialPriceExcludingVat()) : NULL;

				if($initialPrice !== NULL and round($initialPrice - $unitPrice, 2) < 0) {
					$initialPrice = NULL;
				}

				$lines[] = [
					'id' => (string)$eItem['id'],
					'name' => $eItem['name'],
					'reference' => ($eItem['reference'] !== NULL and $this->eStructure->conf(\selling\Configuration::class)['documentItemDetails']->value(\selling\Configuration::REFERENCE)) ? $eItem['reference'] : NULL,
					'organic' => ($eItem['organic'] !== \selling\Item::NO) ? \structure\StructureUi::getOrganic()[$eItem['organic']] : NULL,
					'unitCode' => UblBuilderLib::getUnitCode($eItem['unit']),
					'quantity' => $quantity,
					'basisQuantity' => $eItem['packaging'] ?? 1.0,
					'unitPrice' => $unitPrice,
					'initialPrice' => $initialPrice,
					'amount' => $this->signed($lineAmounts[$eItem['id']]),
					'vatCode' => UblBuilderLib::resolveVatCode($eItem['vatCode'], $this->hasVat),
					'vatRate' => $eItem['vatRate'],
					'period' => UblBuilderLib::getSalePeriod($eSale, $this->salePeriods),
					'note' => NULL,
				];

			}

		}

		return $lines;

	}

	/**
	 * La ventilation par taux (BG-23), avec les catégories que portent les lignes de ce taux.
	 */
	private function computeBreakdown(): array {

		$breakdown = [];

		foreach($this->eInvoice['vatByRate'] as $vatByRate) {

			$rate = $vatByRate['vatRate'];

			$codes = [];
			$linesAmount = 0.0;

			foreach($this->lines as $line) {
				if($line['vatRate'] === $rate) {
					$codes[$line['vatCode']] = $line['vatCode'];
					$linesAmount += $line['amount'];
				}
			}

			$breakdown[] = [
				'code' => UblBuilderLib::getInvoiceVatCode($this->eInvoice, $this->hasVat, $rate),
				'codes' => array_values($codes),
				'rate' => $rate,
				'taxableAmount' => $this->signed(round(UblBuilderLib::getTaxableAmount($this->eInvoice, $vatByRate), 2)),
				'vat' => $this->signed(round($vatByRate['vat'], 2)),
				'linesAmount' => round($linesAmount, 2),
			];

		}

		return $breakdown;

	}

	/**
	 * Les égalités qu'EN 16931 impose aux montants, vérifiées sur les valeurs telles qu'elles partent.
	 *
	 * Une facture de OTF les tient presque toujours, mais une saisie TTC arrondie ligne à ligne peut
	 * laisser un centime d'écart entre la TVA calculée et la TVA ventilée : le document serait alors
	 * refusé par tout validateur, et il vaut mieux ne pas l'écrire.
	 *
	 * L'avoir d'un abonnement fait exception, d'un centime au plus. Sa TVA suit le cumul de la finale qu'il rectifie :
	 * les avoirs mis ensemble en rendent la base et la taxe (CGI, art. 272 et 283), et chacun peut s'écarter d'un
	 * centime de sa base × taux (`\pass\PassLib::getCreditNoteVat()`). BR-S-09 tolère moins d'un euro
	 * (FACTUR-X_EN16931.sch, Factur-X 1.09.2), et ce contrôle ne s'en écarte que du centime que la règle prouve : un
	 * avoir à deux centimes dirait une règle cassée.
	 */
	private function isArithmeticConsistent(): bool {

		$equals = fn(float $a, float $b) => abs($a - $b) < 0.005;
		$equalsToTheCent = fn(float $a, float $b) => abs($a - $b) < 0.015;

		$linesTotal = 0.0;

		foreach($this->lines as $line) {
			$linesTotal += $line['amount'];
		}

		$totalExcludingVat = $this->signed($this->eInvoice['priceExcludingVat']);
		$totalIncludingVat = $this->signed($this->eInvoice['priceIncludingVat']);
		$totalVat = $this->signed($this->eInvoice['vat']);

		// BR-CO-10 : somme des lignes = total HT
		if($equals($linesTotal, $totalExcludingVat) === FALSE) {
			return FALSE;
		}

		$breakdownBase = 0.0;
		$breakdownVat = 0.0;

		foreach($this->breakdown as $vatBreakdown) {

			// BR-S-08, BR-E-08, BR-Z-08… : base de la ventilation = somme des lignes du taux
			if($equals($vatBreakdown['taxableAmount'], $vatBreakdown['linesAmount']) === FALSE) {
				return FALSE;
			}

			// BR-S-09, BR-AA-09… : TVA de la ventilation = base × taux, arrondie au centime
			$vatExpected = round($vatBreakdown['taxableAmount'] * $vatBreakdown['rate'] / 100, 2);

			if(($this->isPassCreditNote ? $equalsToTheCent : $equals)($vatBreakdown['vat'], $vatExpected) === FALSE) {
				return FALSE;
			}

			$breakdownBase += $vatBreakdown['taxableAmount'];
			$breakdownVat += $vatBreakdown['vat'];

		}

		// BR-CO-13, BR-CO-14, BR-CO-15
		if(
			$equals($breakdownBase, $totalExcludingVat) === FALSE or
			$equals($breakdownVat, $totalVat) === FALSE or
			$equals($totalExcludingVat + $totalVat, $totalIncludingVat) === FALSE
		) {
			return FALSE;
		}

		// BR-CO-16 : net à payer = TTC - déjà payé
		[$prepaidAmount, $payableAmount] = UblBuilderLib::getPaymentAmounts($this->eInvoice);

		return $equals(
			$this->signed($payableAmount),
			$totalIncludingVat - $this->signed($prepaidAmount ?? 0.0)
		);

	}

	// -------------------------------------------------------------------------
	// Document
	// -------------------------------------------------------------------------

	private function buildContext(): string {

		return '
	<rsm:ExchangedDocumentContext>
		<ram:BusinessProcessSpecifiedDocumentContextParameter>
			<ram:ID>'.UblBuilderLib::getProcessType($this->eInvoice).'</ram:ID><!--BT-23-->
		</ram:BusinessProcessSpecifiedDocumentContextParameter>
		<ram:GuidelineSpecifiedDocumentContextParameter>
			<ram:ID>urn:cen.eu:en16931:2017</ram:ID><!--BT-24-->
		</ram:GuidelineSpecifiedDocumentContextParameter>
	</rsm:ExchangedDocumentContext>';

	}

	private function buildDocument(): string {

		$xml = '
	<rsm:ExchangedDocument>
		<ram:ID>'.encode($this->eInvoice['number']).'</ram:ID><!--BT-1-->
		<ram:TypeCode>'.UblBuilderLib::getDocumentTypeCode($this->isCreditNote, $this->eInvoice->isDeposit()).'</ram:TypeCode><!--BT-3-->
		<ram:IssueDateTime>'.$this->buildDate('udt', $this->eInvoice['date']).'</ram:IssueDateTime><!--BT-2-->';

		// getMissing() garantit que chaque note porte son BT-22, obligatoire
		foreach(UblBuilderLib::getNotes($this->eStructure, $this->eInvoice) as $code => $note) {

			$xml .= '
		<ram:IncludedNote>
			<ram:Content>'.encode($note).'</ram:Content><!--BT-22-->
			<ram:SubjectCode>'.$code.'</ram:SubjectCode><!--BT-21-->
		</ram:IncludedNote>';

		}

		$xml .= '
	</rsm:ExchangedDocument>';

		return $xml;

	}

	// -------------------------------------------------------------------------
	// Lignes (BG-25)
	// -------------------------------------------------------------------------

	private function buildLines(): string {

		$xml = '';

		foreach($this->lines as $line) {

			$xml .= '
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:AssociatedDocumentLineDocument>
				<ram:LineID>'.encode($line['id']).'</ram:LineID><!--BT-126-->';

			// Sans code de sujet : FACTUR-X_EN16931.sch le refuse sur une note de ligne
			if($line['note'] !== NULL) {
				$xml .= '
				<ram:IncludedNote>
					<ram:Content>'.encode($line['note']).'</ram:Content><!--BT-127-->
				</ram:IncludedNote>';
			}

			$xml .= '
			</ram:AssociatedDocumentLineDocument>
			<ram:SpecifiedTradeProduct>';

			if($line['reference'] !== NULL) {
				$xml .= '
				<ram:SellerAssignedID>'.encode($line['reference']).'</ram:SellerAssignedID><!--BT-155-->';
			}

			$xml .= '
				<ram:Name>'.encode($line['name']).'</ram:Name><!--BT-153-->';

			if($line['organic'] !== NULL) {
				$xml .= '
				<ram:ApplicableProductCharacteristic><!--BG-32-->
					<ram:Description>'.UblBuilderLib::ORGANIC.'</ram:Description><!--BT-160-->
					<ram:Value>'.encode($line['organic']).'</ram:Value><!--BT-161-->
				</ram:ApplicableProductCharacteristic>';
			}

			$basisQuantity = '<ram:BasisQuantity unitCode="'.$line['unitCode'].'">'.$this->quantity($line['basisQuantity']).'</ram:BasisQuantity>';

			$xml .= '
			</ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeAgreement>';

			if($line['initialPrice'] !== NULL) {

				$allowance = round($line['initialPrice'] - $line['unitPrice'], 2);

				$xml .= '
				<ram:GrossPriceProductTradePrice>
					<ram:ChargeAmount>'.$this->price($line['initialPrice']).'</ram:ChargeAmount><!--BT-148-->
					'.$basisQuantity.'<!--BT-149-->';

				if($allowance > 0) {
					$xml .= '
					<ram:AppliedTradeAllowanceCharge>
						<ram:ChargeIndicator>
							<udt:Indicator>false</udt:Indicator>
						</ram:ChargeIndicator>
						<ram:ActualAmount>'.$this->price($allowance).'</ram:ActualAmount><!--BT-147-->
					</ram:AppliedTradeAllowanceCharge>';
				}

				$xml .= '
				</ram:GrossPriceProductTradePrice>';

			}

			$xml .= '
				<ram:NetPriceProductTradePrice>
					<ram:ChargeAmount>'.$this->price($line['unitPrice']).'</ram:ChargeAmount><!--BT-146-->
					'.$basisQuantity.'<!--BT-149-->
				</ram:NetPriceProductTradePrice>
			</ram:SpecifiedLineTradeAgreement>
			<ram:SpecifiedLineTradeDelivery>
				<ram:BilledQuantity unitCode="'.$line['unitCode'].'">'.$this->quantity($line['quantity']).'</ram:BilledQuantity><!--BT-129--><!--BT-130-->
			</ram:SpecifiedLineTradeDelivery>
			<ram:SpecifiedLineTradeSettlement>
				<ram:ApplicableTradeTax><!--BG-30-->
					<ram:TypeCode>VAT</ram:TypeCode>
					<ram:CategoryCode>'.$line['vatCode'].'</ram:CategoryCode><!--BT-151-->'.
					$this->buildRate($line['vatCode'], $line['vatRate']).'<!--BT-152-->
				</ram:ApplicableTradeTax>';

			if($line['period'] !== NULL) {
				$xml .= '
				<ram:BillingSpecifiedPeriod><!--BG-26-->
					<ram:StartDateTime>'.$this->buildDate('udt', $line['period'][0]).'</ram:StartDateTime><!--BT-134-->
					<ram:EndDateTime>'.$this->buildDate('udt', $line['period'][1]).'</ram:EndDateTime><!--BT-135-->
				</ram:BillingSpecifiedPeriod>';
			}

			$xml .= '
				<ram:SpecifiedTradeSettlementLineMonetarySummation>
					<ram:LineTotalAmount>'.$this->amount($line['amount']).'</ram:LineTotalAmount><!--BT-131-->
				</ram:SpecifiedTradeSettlementLineMonetarySummation>
			</ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>';

		}

		return $xml;

	}

	// -------------------------------------------------------------------------
	// Parties (BG-4, BG-7)
	// -------------------------------------------------------------------------

	private function buildAgreement(): string {

		$siret = $this->eStructure['siret'];
		$siren = $this->eStructure->siren();

		$xml = '
		<ram:ApplicableHeaderTradeAgreement>
			<ram:SellerTradeParty><!--BG-4-->
				<ram:GlobalID schemeID="0009">'.encode($siret).'</ram:GlobalID><!--BT-29-->
				<ram:Name>'.encode($this->eStructure['legalName']).'</ram:Name><!--BT-27-->
				<ram:SpecifiedLegalOrganization>
					<ram:ID schemeID="0002">'.encode($siren).'</ram:ID><!--BT-30-->
					<ram:TradingBusinessName>'.encode($this->eStructure['name']).'</ram:TradingBusinessName><!--BT-28-->
				</ram:SpecifiedLegalOrganization>'.
				$this->buildAddress(
					$this->eStructure['legalPostcode'],
					$this->eStructure['legalStreet1'],
					$this->eStructure['legalStreet2'],
					$this->eStructure['legalCity'],
					$this->eStructure['legalCountry']['code']
				).
				$this->buildElectronicAddress($this->eInvoice->getDocumentStructureElectronicAddress());

		$vatNumber = $this->eStructure->conf()['vatNumber'];

		// BT-31 quand la structure a un numéro de TVA, sinon BT-32 porte le SIREN, comme dans l'UBL
		if($vatNumber) {
			$xml .= '
				<ram:SpecifiedTaxRegistration>
					<ram:ID schemeID="VA">'.encode($vatNumber).'</ram:ID><!--BT-31-->
				</ram:SpecifiedTaxRegistration>';
		} else {
			$xml .= '
				<ram:SpecifiedTaxRegistration>
					<ram:ID schemeID="FC">'.encode($siren).'</ram:ID><!--BT-32-->
				</ram:SpecifiedTaxRegistration>';
		}

		$xml .= '
			</ram:SellerTradeParty>';

		$eCustomer = $this->eInvoice['customer'];
		$type = $this->buyerAddressType;

		$buyerSiret = preg_replace('/\s+/', '', (string)$eCustomer['siret']);

		$xml .= '
			<ram:BuyerTradeParty><!--BG-7-->';

		if(preg_match('/^[0-9]{14}$/', $buyerSiret) === 1) {
			$xml .= '
				<ram:GlobalID schemeID="0009">'.$buyerSiret.'</ram:GlobalID><!--BT-46-->';
		}

		$xml .= '
				<ram:Name>'.encode($eCustomer['legalName'] ?? $eCustomer['name']).'</ram:Name><!--BT-44-->';

		if(preg_match('/^[0-9]{14}$/', $buyerSiret) === 1) {
			$xml .= '
				<ram:SpecifiedLegalOrganization>
					<ram:ID schemeID="0002">'.mb_substr($buyerSiret, 0, 9).'</ram:ID><!--BT-47-->
				</ram:SpecifiedLegalOrganization>';
		}

		$xml .= $this->buildAddress(
			$eCustomer[$type.'Postcode'],
			$eCustomer[$type.'Street1'],
			$eCustomer[$type.'Street2'],
			$eCustomer[$type.'City'],
			$this->getBuyerCountryCode()
		);

		$xml .= $this->buildElectronicAddress($this->eInvoice->getDocumentCustomerElectronicAddress());

		if($eCustomer['vatNumber']) {
			$xml .= '
				<ram:SpecifiedTaxRegistration>
					<ram:ID schemeID="VA">'.encode($eCustomer['vatNumber']).'</ram:ID><!--BT-48-->
				</ram:SpecifiedTaxRegistration>';
		}

		$xml .= '
			</ram:BuyerTradeParty>
		</ram:ApplicableHeaderTradeAgreement>';

		return $xml;

	}

	private function buildAddress(?string $postcode, ?string $street1, ?string $street2, ?string $city, string $countryCode): string {

		$xml = '
				<ram:PostalTradeAddress>
					<ram:PostcodeCode>'.encode($postcode).'</ram:PostcodeCode>
					<ram:LineOne>'.encode($street1).'</ram:LineOne>';

		if($street2 !== NULL and $street2 !== '') {
			$xml .= '
					<ram:LineTwo>'.encode($street2).'</ram:LineTwo>';
		}

		$xml .= '
					<ram:CityName>'.encode($city).'</ram:CityName>
					<ram:CountryID>'.$countryCode.'</ram:CountryID>
				</ram:PostalTradeAddress>';

		return $xml;

	}

	/**
	 * L'adresse électronique (BT-34, BT-49) n'est pas exigée par EN 16931, seulement par les règles
	 * françaises des flux de plateforme agréée. Elle part quand la facture, le client ou la
	 * configuration de la structure la portent, et c'est la même que celle que le PDF imprime
	 * (Invoice::getDocumentStructureElectronicAddress()), Factur-X interdisant au XML une donnée
	 * absente du PDF.
	 */
	private function buildElectronicAddress(?string $identifier): string {

		if($identifier === NULL) {
			return '';
		}

		return '
				<ram:URIUniversalCommunication>
					<ram:URIID schemeID="'.encode(ElectronicAddressLib::extractScheme($identifier)).'">'.encode(ElectronicAddressLib::extractIdentifier($identifier)).'</ram:URIID>
				</ram:URIUniversalCommunication>';

	}

	private function getBuyerCountryCode(): ?string {

		$eCustomer = $this->eInvoice['customer'];

		return $eCustomer[$this->buyerAddressType.'Country']['code'] ?? $eCustomer['invoiceCountry']['code'] ?? NULL;

	}

	// -------------------------------------------------------------------------
	// Livraison (BG-13)
	// -------------------------------------------------------------------------

	/**
	 * Le pays de livraison n'est porté que pour une livraison intracommunautaire (BR-IC-12), comme
	 * dans l'UBL. La date de livraison (BT-72) part quand la période de facturation tient en un jour :
	 * toutes les ventes facturées livrées le même jour, aucune d'abonnement, dont la période est
	 * l'accès payé (`UblBuilderLib::getSalePeriod()`). Sinon, la période de facturation (BG-14) la
	 * remplace. La finale d'un abonnement ne porte jamais BT-72, qui affirmerait une livraison effectuée quand elle
	 * facture aussi des livraisons à venir (décidé le 2026-12-10) : ses lignes ont chacune leur date.
	 *
	 * Le bloc est obligatoire dans la syntaxe CII, et il reste vide quand aucun des deux ne s'applique.
	 */
	private function buildDelivery(): string {

		$xml = '';

		$hasIntracomSupply = FALSE;

		foreach($this->breakdown as $vatBreakdown) {
			if($vatBreakdown['code'] === 'K') {
				$hasIntracomSupply = TRUE;
			}
		}

		if($hasIntracomSupply) {

			$eCustomer = $this->eInvoice['customer'];
			$countryCode = $eCustomer['deliveryCountry']['code'] ?? $eCustomer['invoiceCountry']['code'];

			$xml .= '
			<ram:ShipToTradeParty><!--BG-13-->
				<ram:PostalTradeAddress>
					<ram:CountryID>'.$countryCode.'</ram:CountryID><!--BT-80-->
				</ram:PostalTradeAddress>
			</ram:ShipToTradeParty>';

		}

		[$dateMin, $dateMax] = UblBuilderLib::getInvoicePeriod($this->eInvoice, $this->salePeriods);

		if($dateMin !== NULL and $dateMin === $dateMax and $this->eInvoice->offsetExists('passLines') === FALSE) {

			$xml .= '
			<ram:ActualDeliverySupplyChainEvent>
				<ram:OccurrenceDateTime>'.$this->buildDate('udt', $dateMin).'</ram:OccurrenceDateTime><!--BT-72-->
			</ram:ActualDeliverySupplyChainEvent>';

		}

		if($xml === '') {
			return '
		<ram:ApplicableHeaderTradeDelivery/>';
		}

		return '
		<ram:ApplicableHeaderTradeDelivery>'.$xml.'
		</ram:ApplicableHeaderTradeDelivery>';

	}

	// -------------------------------------------------------------------------
	// Règlement : TVA, période, échéance, totaux, factures référencées
	// -------------------------------------------------------------------------

	private function buildSettlement(): string {

		$xml = '
		<ram:ApplicableHeaderTradeSettlement>
			<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode><!--BT-5-->';

		$paymentMeansCode = UblBuilderLib::getPaymentMeansCode($this->eInvoice);

		if($paymentMeansCode !== NULL) {
			$xml .= '
			<ram:SpecifiedTradeSettlementPaymentMeans><!--BG-16-->
				<ram:TypeCode>'.$paymentMeansCode.'</ram:TypeCode><!--BT-81-->
			</ram:SpecifiedTradeSettlementPaymentMeans>';
		}

		$debitOption = self::getDebitOptionCode($this->eInvoice['mentionDebitsOption']);

		foreach($this->breakdown as $vatBreakdown) {

			$xml .= '
			<ram:ApplicableTradeTax><!--BG-23-->
				<ram:CalculatedAmount>'.$this->amount($vatBreakdown['vat']).'</ram:CalculatedAmount><!--BT-117-->
				<ram:TypeCode>VAT</ram:TypeCode>';

			$reasonCode = NULL;

			if(in_array($vatBreakdown['code'], ['G', 'E', 'K', 'AE', 'O'])) {

				$reasonCode = UblBuilderLib::getTaxExemptionReasonCode($vatBreakdown['code'], $this->hasVat);

				$xml .= '
				<ram:ExemptionReason>'.encode(TranslationUi::getTaxExemptionReason($reasonCode)).'</ram:ExemptionReason><!--BT-120-->';

			}

			$xml .= '
				<ram:BasisAmount>'.$this->amount($vatBreakdown['taxableAmount']).'</ram:BasisAmount><!--BT-116-->
				<ram:CategoryCode>'.$vatBreakdown['code'].'</ram:CategoryCode><!--BT-118-->';

			if($reasonCode !== NULL) {
				$xml .= '
				<ram:ExemptionReasonCode>'.$reasonCode.'</ram:ExemptionReasonCode><!--BT-121-->';
			}

			// En CII, BT-8 se répète dans chaque ventilation, avec la même valeur
			if($debitOption !== NULL) {
				$xml .= '
				<ram:DueDateTypeCode>'.$debitOption.'</ram:DueDateTypeCode><!--BT-8-->';
			}

			$xml .= $this->buildRate($vatBreakdown['code'], $vatBreakdown['rate']).'<!--BT-119-->
			</ram:ApplicableTradeTax>';

		}

		[$dateMin, $dateMax] = UblBuilderLib::getInvoicePeriod($this->eInvoice, $this->salePeriods);

		if($dateMin !== NULL and $dateMax !== NULL) {
			$xml .= '
			<ram:BillingSpecifiedPeriod><!--BG-14-->
				<ram:StartDateTime>'.$this->buildDate('udt', $dateMin).'</ram:StartDateTime><!--BT-73-->
				<ram:EndDateTime>'.$this->buildDate('udt', $dateMax).'</ram:EndDateTime><!--BT-74-->
			</ram:BillingSpecifiedPeriod>';
		}

		$dueDate = UblBuilderLib::getDueDate($this->eInvoice);

		if($dueDate !== NULL) {
			$xml .= '
			<ram:SpecifiedTradePaymentTerms>
				<ram:DueDateDateTime>'.$this->buildDate('udt', $dueDate).'</ram:DueDateDateTime><!--BT-9-->
			</ram:SpecifiedTradePaymentTerms>';
		}

		[$prepaidAmount, $payableAmount] = UblBuilderLib::getPaymentAmounts($this->eInvoice);

		$xml .= '
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation><!--BG-22-->
				<ram:LineTotalAmount>'.$this->amount($this->signed($this->eInvoice['priceExcludingVat'])).'</ram:LineTotalAmount><!--BT-106-->
				<ram:TaxBasisTotalAmount>'.$this->amount($this->signed($this->eInvoice['priceExcludingVat'])).'</ram:TaxBasisTotalAmount><!--BT-109-->
				<ram:TaxTotalAmount currencyID="EUR">'.$this->amount($this->signed($this->eInvoice['vat'])).'</ram:TaxTotalAmount><!--BT-110-->
				<ram:GrandTotalAmount>'.$this->amount($this->signed($this->eInvoice['priceIncludingVat'])).'</ram:GrandTotalAmount><!--BT-112-->';

		if($prepaidAmount !== NULL) {
			$xml .= '
				<ram:TotalPrepaidAmount>'.$this->amount($this->signed($prepaidAmount)).'</ram:TotalPrepaidAmount><!--BT-113-->';
		}

		$xml .= '
				<ram:DuePayableAmount>'.$this->amount($this->signed($payableAmount)).'</ram:DuePayableAmount><!--BT-115-->
			</ram:SpecifiedTradeSettlementHeaderMonetarySummation>';

		$xml .= $this->buildReferencedInvoices();

		$xml .= '
		</ram:ApplicableHeaderTradeSettlement>';

		return $xml;

	}

	/**
	 * Les factures antérieures (BG-3) : les acomptes déduits d'une facture finale, ou les factures
	 * qu'un avoir corrige, comme dans l'UBL.
	 */
	private function buildReferencedInvoices(): string {

		if($this->isCreditNote) {
			$cInvoiceReferenced = \selling\InvoiceLib::getCorrectedByCreditNote($this->eInvoice);
		} else if($this->eInvoice['profile'] === \selling\Invoice::FINAL and count($this->eInvoice['deposits']) > 0) {
			$cInvoiceReferenced = \selling\InvoiceLib::getDepositsByInvoice($this->eInvoice);
		} else {
			return '';
		}

		$xml = '';

		foreach($cInvoiceReferenced as $eInvoiceReferenced) {
			$xml .= '
			<ram:InvoiceReferencedDocument><!--BG-3-->
				<ram:IssuerAssignedID>'.encode($eInvoiceReferenced['number']).'</ram:IssuerAssignedID><!--BT-25-->
				<ram:FormattedIssueDateTime>'.$this->buildDate('qdt', $eInvoiceReferenced['date']).'</ram:FormattedIssueDateTime><!--BT-26-->
			</ram:InvoiceReferencedDocument>';
		}

		return $xml;

	}

	// -------------------------------------------------------------------------
	// Codes et formats
	// -------------------------------------------------------------------------

	/**
	 * Le code de BT-8 en CII, d'après UNTDID 2475 : 5 (date de facture) pour l'option sur les débits.
	 * L'UBL emploie UNTDID 2005, d'où un autre code pour la même option (UblBuilderLib::getDebitOptionCode()).
	 * Sans l'option, BT-8 s'omet, pour la même raison qu'en UBL : il suit la mention imprimée sur le PDF,
	 * et Factur-X interdit au XML une information que le PDF ne porte pas.
	 */
	public static function getDebitOptionCode(bool $mentionDebitsOption): ?string {

		return $mentionDebitsOption ? '5' : NULL;

	}

	/**
	 * BR-O-05 et BR-O-10 interdisent un taux sur une ligne ou une ventilation hors du champ de la TVA.
	 */
	private function buildRate(string $vatCode, float $vatRate): string {

		if($vatCode === 'O') {
			return '';
		}

		return '
					<ram:RateApplicablePercent>'.$this->number($vatRate, 2).'</ram:RateApplicablePercent>';

	}

	private function buildDate(string $namespace, string $date): string {

		return '<'.$namespace.':DateTimeString format="'.self::DATE_FORMAT.'">'.str_replace('-', '', $date).'</'.$namespace.':DateTimeString>';

	}

	private function signed(float $amount): float {

		return UblBuilderLib::getSigned($this->isCreditNote, $amount);

	}

	private function amount(float $amount): string {
		return $this->number($amount, 2);
	}

	private function price(float $price): string {
		return $this->number($price, 4);
	}

	private function quantity(float $quantity): string {
		return $this->number($quantity, 4);
	}

	/**
	 * Un nombre décimal sans notation scientifique ni « -0 », que xs:decimal refuserait.
	 */
	private function number(float $value, int $decimals): string {

		$formatted = number_format(round($value, $decimals), $decimals, '.', '');

		return ((float)$formatted === 0.0) ? number_format(0, $decimals, '.', '') : $formatted;

	}

}
?>
