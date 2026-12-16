<?php
namespace invoicing;

class UblBuilderLib {

	use \Notifiable;

	const ORGANIC = 'Agriculture biologique';

	private string $xml = '';
	private int $lineNumber = 1;

	/**
	 * Un avoir se transmet dans un document CreditNote, jamais dans un Invoice.
	 *
	 * BR-CL-01 borne BT-3 à deux listes disjointes de UNTDID 1001, une par document : 381 (avoir)
	 * n'appartient qu'à celle de CreditNoteTypeCode. Posé dans un InvoiceTypeCode, il est refusé en
	 * échec fatal par la validation EN16931, et la facture ne part pas.
	 *
	 * Seuls la racine, le nom de l'élément de ligne et celui de la quantité changent : les blocs
	 * EN16931 et leur ordre sont identiques dans les deux documents.
	 */
	private readonly bool $isCreditNote;
	private readonly string $documentName;
	private readonly string $quantityName;

	// BR-61 : ces codes de virement exigent l'identifiant du compte du vendeur (BT-84)
	private const PAYMENT_MEANS_WITH_ACCOUNT = ['30', '58'];

	// UNTDID 4461, « Instrument not defined »
	private const PAYMENT_MEANS_NOT_DEFINED = '1';

	private string $sellerSiret;
	private string $sellerSiren;
	private string $sellerAddress;
	private string $sellerScheme;

	private string $buyerSiret;
	private string $buyerSiren;
	private string $buyerAddress;
	private string $buyerScheme;
	private string $buyerAddressType;

	/**
	 * La période d'abonnement de chaque vente qui en porte une (`getSalePeriods()`), lue une fois.
	 */
	private readonly array $salePeriods;

	/**
	 * Ce que le CII de la facture émise dit d'elle (`CiiReadLib::readIssued()`), ou `[]` quand son PDF n'en
	 * porte pas de lisible.
	 */
	private readonly array $issued;

	/**
	 * `$withSalePeriods` à FALSE rend la facture telle qu'elle était émise avant que les périodes d'abonnement
	 * n'entrent en BG-14 et BG-26 (`selling\InvoicingLib::isIssuedWithSalePeriods()`).
	 *
	 * Avec `$issued`, le contenu d'une facture émise ne change plus sous son numéro : ce que la structure, le
	 * client, les réglages ou les règlements peuvent changer après l'émission se lit dans le CII émis, BG-14
	 * et BG-26 compris. Le reste est figé en colonne dès l'émission : numéro, date, type, montants,
	 * ventilation, lignes. Les adresses électroniques (BT-34, BT-49) viennent toujours des colonnes, que
	 * `selling\InvoicingLib::generate()` remplit au premier UBL quand elles sont vides.
	 */
	public function __construct(
		private readonly \structure\Structure $eStructure,
		private readonly \selling\Invoice $eInvoice,
		bool $withSalePeriods = TRUE,
		array $issued = [],
	) {

		$eStructure->expects(['siret', 'name', 'legalName', 'legalStreet1', 'legalStreet2', 'legalCity', 'legalPostcode', 'legalCountry']);
		$eInvoice->expects(['number', 'date', 'dueDate', 'vat', 'vatByRate', 'priceExcludingVat', 'priceIncludingVat', 'cSale', 'cPayment', 'customer', 'nature', 'paymentStatus', 'taxes', 'mentionDebitsOption']);

		$this->isCreditNote = $eInvoice->isCreditNote();
		$this->documentName = self::getDocumentName($this->isCreditNote);
		$this->quantityName = self::getQuantityName($this->isCreditNote);
		$this->issued = $issued;
		$this->salePeriods = ($withSalePeriods and $issued === []) ? self::getSalePeriods($eInvoice) : [];

		$this->resolveParties();

	}

	public function build(): string {

		$this->xml = $this->buildHeader();
		$this->xml .= $this->buildDeposits();
		$this->xml .= $this->buildCorrectedInvoices();
		$this->xml .= $this->buildSupplierParty();
		$this->xml .= $this->buildCustomerParty();
		$this->xml .= $this->buildDelivery();
		$this->xml .= $this->buildPaymentMeans();
		$this->xml .= $this->buildTaxTotal();
		$this->xml .= $this->buildMonetaryTotal();
		$this->xml .= $this->buildLines();
		$this->xml .= $this->buildFooter();

		return $this->xml;

	}

	// -------------------------------------------------------------------------
	// Résolution des parties (vendeur / acheteur)
	// Chaînes de fallback pour remonter
	// -------------------------------------------------------------------------

	public static function getSellerIdentifier(\selling\Invoice $eInvoice): string {

		if(empty($eInvoice['structureElectronicAddress']) === FALSE) {
			return $eInvoice['structureElectronicAddress'];
		}

		if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp']) {

			$address = PlatformLib::getDefaultAddress();

			if($address !== NULL) {
				return $address['identifier'];
			}

		}

		if($eInvoice['structure']->conf(\selling\Configuration::class)['defaultElectronicAddress'] !== NULL) {
			return $eInvoice['structure']->conf(\selling\Configuration::class)['defaultElectronicAddress'];
		} else {
			throw new \UnsupportedException('No seller electronic address available for ubl for invoice #'.$eInvoice['id']);
		}

	}

	private function resolveParties(): void {

		if($this->issued === []) {
			$this->sellerSiret = $this->eStructure['siret'];
			$this->sellerSiren = $this->eStructure->siren();
		} else {
			$this->sellerSiret = $this->issued['seller']['siret'];
			$this->sellerSiren = $this->issued['seller']['siren'];
		}

		$sellerIdentifier = self::getSellerIdentifier($this->eInvoice);

		$this->sellerAddress = ElectronicAddressLib::extractIdentifier($sellerIdentifier);
		$this->sellerScheme = ElectronicAddressLib::extractScheme($sellerIdentifier) ?? InvoicingSetting::FR_SCHEME_ID;

		if(empty($this->eInvoice['customerElectronicAddress']) === FALSE) {
			$buyerIdentifier = $this->eInvoice['customerElectronicAddress'];
		} else {
			throw new \UnsupportedException('No buyer electronic address available for ubl for invoice #'.$this->eInvoice['id']);
		}

		// Le CII n'écrit pas un SIRET d'acheteur qui n'a pas 14 chiffres : une absence lue est une absence émise
		if($this->issued === []) {
			$this->buyerSiren = mb_substr($this->eInvoice['customer']['siret'], 0, 9);
			$this->buyerSiret = $this->eInvoice['customer']['siret'];
		} else {
			$this->buyerSiren = $this->issued['buyer']['siren'] ?? '';
			$this->buyerSiret = $this->issued['buyer']['siret'] ?? '';
		}

		$this->buyerAddress = ElectronicAddressLib::extractIdentifier($buyerIdentifier);
		$this->buyerScheme = ElectronicAddressLib::extractScheme($buyerIdentifier) ?? InvoicingSetting::FR_SCHEME_ID;

		$this->buyerAddressType = $this->eInvoice['customer']->hasInvoiceAddress() ? 'invoice' : 'delivery';

		if(OTF_DEMO) { // On écrase en démo

			$this->sellerScheme = InvoicingSetting::FR_SCHEME_ID;
			$this->buyerScheme = InvoicingSetting::FR_SCHEME_ID;

			$this->sellerSiren = $this->eStructure->siren();
			$this->sellerSiret = $this->eStructure['siret'];

			$this->sellerAddress = \structure\DemoLib::getElectronicAddressSiren($this->eInvoice['structure']['id']);

			// Le client est fictif, avec l'adresse voisine de celle du vendeur dans l'annuaire de démonstration et un SIREN qui n'existe pas
			$this->buyerAddress = '315143296_4946';
			$this->buyerSiren = '000000002';
			$this->buyerSiret = '00000000200010';

		} else if(LIME_ENV === ENV_DEV and PlatformLib::getSandboxAddresses() !== NULL) { // On écrase en dev, par les adresses du bac à sable de la plateforme

			$this->buyerAddress = PlatformLib::getSandboxAddresses()['buyer'];
			$this->sellerAddress = PlatformLib::getSandboxAddresses()['seller'];
			$this->sellerScheme = InvoicingSetting::FR_SCHEME_ID;
			$this->buyerScheme = InvoicingSetting::FR_SCHEME_ID;

			$this->sellerSiren = '000000001';
			$this->sellerSiret = '00000000100010';
			$this->buyerSiren = '000000002';
			$this->buyerSiret = '00000000200010';

		}

	}

	// -------------------------------------------------------------------------
	// En-tête de la facture
	// -------------------------------------------------------------------------

	private function buildHeader(): string {

		[$dateMin, $dateMax] = ($this->issued === []) ? self::getInvoicePeriod($this->eInvoice, $this->salePeriods) : $this->issued['invoicePeriod'];
		$dueDate = $this->getIssuedDueDate();

		$h = '<?xml version="1.0" encoding="utf-8" ?>
<'.$this->documentName.' xmlns="urn:oasis:names:specification:ubl:schema:xsd:'.$this->documentName.'-2"
	xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
	xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"
	xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
	xmlns:ccts="urn:un:unece:uncefact:documentation:2"
	xmlns:qdt="urn:oasis:names:specification:ubl:schema:xsd:QualifiedDatatypes-2"
	xmlns:udt="urn:oasis:names:specification:ubl:schema:xsd:UnqualifiedDataTypes-2"><!--BG-2-->
	<cbc:UBLVersionID>2.1</cbc:UBLVersionID>
	<cbc:CustomizationID>urn:cen.eu:en16931:2017</cbc:CustomizationID><!--BT-24-->
	<cbc:ProfileID>'.(($this->issued === []) ? self::getProcessType($this->eInvoice) : $this->issued['processType']).'</cbc:ProfileID><!--BT-23-->
	<cbc:ID>'.encode($this->eInvoice['number']).'</cbc:ID><!--BT-1-->
	<cbc:IssueDate>'.$this->eInvoice['date'].'</cbc:IssueDate><!--BT-2-->'.
	// UBL 2.1 ne donne pas de cbc:DueDate au document CreditNote, le schéma la refuse : l'avoir porte
	// BT-9 dans BG-16, sous cac:PaymentMeans/cbc:PaymentDueDate (buildPaymentMeans())
	(($this->isCreditNote or $dueDate === NULL) ? '' : '
	<cbc:DueDate>'.$dueDate.'</cbc:DueDate><!--BT-9-->').'
	<cbc:'.$this->documentName.'TypeCode>'.self::getDocumentTypeCode($this->isCreditNote, $this->eInvoice->isDeposit()).'</cbc:'.$this->documentName.'TypeCode><!--BT-3-->';

		$notes = ($this->issued === []) ? self::getNotes($this->eStructure, $this->eInvoice) : $this->issued['notes'];

		foreach($notes as $code => $note) {
			$h .= '
	<cbc:Note>#'.$code.'#'.encode($note).'</cbc:Note><!--BT-21 '.$code.'-->';
		}

		$debitOption = self::getDebitOptionCode($this->eInvoice['mentionDebitsOption']);

		$h .= '
	<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode><!--BT-5-->';

		// Une finale d'abonnement dont aucune livraison n'a de date n'a pas de période : BT-8 reste seul dans le bloc, que
		// BR-CO-19 admet sans date en UBL quand il porte ce code
		if($this->eInvoice->offsetExists('passLines') and $dateMin === NULL) {

			if($debitOption !== NULL) {
				$h .= '
	<cac:InvoicePeriod>
		<cbc:DescriptionCode>'.$debitOption.'</cbc:DescriptionCode><!--BT-8-->
	</cac:InvoicePeriod>';
			}

			return $h;

		}

		$h .= '
	<cac:InvoicePeriod><!--BG-14-->
		<cbc:StartDate>'.$dateMin.'</cbc:StartDate><!--BT-73-->
		<cbc:EndDate>'.$dateMax.'</cbc:EndDate><!--BT-74-->'.
		($debitOption === NULL ? '' : '
		<cbc:DescriptionCode>'.$debitOption.'</cbc:DescriptionCode><!--BT-8-->').'
	</cac:InvoicePeriod>';

		return $h;
	}

	// -------------------------------------------------------------------------
	// Références aux factures antérieures (BG-3)
	// -------------------------------------------------------------------------

	private function buildDeposits(): string {

		if($this->eInvoice['profile'] !== \selling\Invoice::FINAL or count($this->eInvoice['deposits']) === 0) {
			return '';
		}

		$xml = '';

		foreach(\selling\InvoiceLib::getDepositsByInvoice($this->eInvoice) as $eInvoiceDeposit) {
			$xml .= $this->buildBillingReference($eInvoiceDeposit);
		}

		return $xml;

	}

	/**
	 * Les factures que l'avoir corrige.
	 *
	 * BR-FR-CO-05 exige d'un avoir au moins une référence à une facture antérieure, en tête ou
	 * répétée sur chacune de ses lignes ; sans elle le destinataire ne sait pas ce qui est corrigé.
	 * La plateforme agréée a refusé FA31 sur ce motif le 08/09/2026.
	 */
	private function buildCorrectedInvoices(): string {

		if($this->isCreditNote === FALSE) {
			return '';
		}

		$xml = '';

		foreach(\selling\InvoiceLib::getCorrectedByCreditNote($this->eInvoice) as $eInvoiceCorrected) {
			$xml .= $this->buildBillingReference($eInvoiceCorrected);
		}

		return $xml;

	}

	private function buildBillingReference(\selling\Invoice $eInvoiceReferenced): string {

		return '
	<cac:BillingReference><!--BG-3-->
		<cac:InvoiceDocumentReference>
			<cbc:ID>'.encode($eInvoiceReferenced['number']).'</cbc:ID><!--BT-25-->
			<cbc:IssueDate>'.$eInvoiceReferenced['date'].'</cbc:IssueDate><!--BT-26-->
		</cac:InvoiceDocumentReference>
	</cac:BillingReference>';

	}

	// -------------------------------------------------------------------------
	// Vendeur (BG-4)
	// -------------------------------------------------------------------------

	private function buildSupplierParty(): string {

		$seller = $this->getSeller();

		$xml = '
	<cac:AccountingSupplierParty><!--BG-4-->
		<cac:Party>
			<cbc:EndpointID schemeID="'.encode($this->sellerScheme).'">'.encode($this->sellerAddress).'</cbc:EndpointID><!--BT-34-->
			<cac:PartyIdentification>
				<cbc:ID schemeID="0009">'.$this->sellerSiret.'</cbc:ID><!--BT-29-->
			</cac:PartyIdentification>
			<cac:PartyName>
				<cbc:Name>'.encode($seller['tradingName']).'</cbc:Name><!--BT-28-->
			</cac:PartyName>
			<cac:PostalAddress><!--BG-5-->
				<cbc:StreetName>'.encode($seller['street1']).'</cbc:StreetName>
				<cbc:AdditionalStreetName>'.encode($seller['street2']).'</cbc:AdditionalStreetName>
				<cbc:CityName>'.encode($seller['city']).'</cbc:CityName>
				<cbc:PostalZone>'.encode($seller['postcode']).'</cbc:PostalZone>
				<cac:Country>
					<cbc:IdentificationCode>'.$seller['country'].'</cbc:IdentificationCode><!--BT-40-->
				</cac:Country>
			</cac:PostalAddress>';

		$vatNumber = $seller['vatNumber'];

		if($vatNumber) {
			// BT-31 : N° TVA intracommunautaire (ferme assujettie à TVA)
			$xml .= '
			<cac:PartyTaxScheme>
				<cbc:CompanyID>'.encode($vatNumber).'</cbc:CompanyID><!--BT-31-->
				<cac:TaxScheme>
					<cbc:ID>VAT</cbc:ID>
				</cac:TaxScheme>
			</cac:PartyTaxScheme>';
		} else {
			// BT-32 : identifiant fiscal = SIREN (franchise en base ou non-assujetti)
			// Obligatoire si la facture contient des lignes TVA catégorie Z (BR-Z-02 + BR-FR-CO-16)
			$xml .= '
			<cac:PartyTaxScheme>
				<cbc:CompanyID>'.$this->sellerSiren.'</cbc:CompanyID><!--BT-32-->
				<cac:TaxScheme>
					<cbc:ID>FC</cbc:ID>
				</cac:TaxScheme>
			</cac:PartyTaxScheme>';
		}

		$xml .= '
			<cac:PartyLegalEntity>
				<cbc:RegistrationName>'.encode($seller['name']).'</cbc:RegistrationName><!--BT-27-->
				<cbc:CompanyID schemeID="0002">'.$this->sellerSiren.'</cbc:CompanyID><!--BT-30-->
			</cac:PartyLegalEntity>
		</cac:Party>
	</cac:AccountingSupplierParty>';

		return $xml;

	}

	/**
	 * Le vendeur (BG-4) sous les clés de `CiiReadLib::readIssued()`, celui de l'émission quand le CII émis est lu.
	 */
	private function getSeller(): array {

		if($this->issued !== []) {
			return $this->issued['seller'];
		}

		return [
			'name' => $this->eStructure['legalName'],
			'tradingName' => $this->eStructure['name'],
			'vatNumber' => $this->eStructure->conf()['vatNumber'],
			'street1' => $this->eStructure['legalStreet1'],
			'street2' => $this->eStructure['legalStreet2'],
			'postcode' => $this->eStructure['legalPostcode'],
			'city' => $this->eStructure['legalCity'],
			'country' => $this->eStructure['legalCountry']['code'],
		];

	}

	// -------------------------------------------------------------------------
	// Acheteur (BG-7)
	// -------------------------------------------------------------------------

	private function buildCustomerParty(): string {

		$buyer = $this->getBuyer();

		$xml = '
	<cac:AccountingCustomerParty><!--BG-7-->
		<cac:Party>
			<cbc:EndpointID schemeID="'.encode($this->buyerScheme).'">'.encode($this->buyerAddress).'</cbc:EndpointID><!--BT-49-->
			<cac:PartyIdentification>
				<cbc:ID schemeID="0009">'.$this->buyerSiret.'</cbc:ID><!--BT-46-->
			</cac:PartyIdentification>
			<cac:PostalAddress><!--BG-8-->
				<cbc:StreetName>'.encode($buyer['street1']).'</cbc:StreetName>
				<cbc:AdditionalStreetName>'.encode($buyer['street2']).'</cbc:AdditionalStreetName>
				<cbc:CityName>'.encode($buyer['city']).'</cbc:CityName>
				<cbc:PostalZone>'.encode($buyer['postcode']).'</cbc:PostalZone>
				<cac:Country>
					<cbc:IdentificationCode>'.$buyer['country'].'</cbc:IdentificationCode>
				</cac:Country>
			</cac:PostalAddress>';

		if($buyer['vatNumber']) {
			$xml .= '
			<cac:PartyTaxScheme>
				<cbc:CompanyID>'.encode($buyer['vatNumber']).'</cbc:CompanyID><!--BT-48-->
				<cac:TaxScheme>
					<cbc:ID>VAT</cbc:ID>
				</cac:TaxScheme>
			</cac:PartyTaxScheme>';
		}

		$xml .= '
			<cac:PartyLegalEntity>
				<cbc:RegistrationName>'.encode($buyer['name']).'</cbc:RegistrationName><!--BT-44-->
				<cbc:CompanyID schemeID="0002">'.$this->buyerSiren.'</cbc:CompanyID><!--BT-47-->
			</cac:PartyLegalEntity>
		</cac:Party>
	</cac:AccountingCustomerParty>';

		return $xml;

	}

	/**
	 * L'acheteur (BG-7) sous les clés de `CiiReadLib::readIssued()`, celui de l'émission quand le CII émis est lu.
	 */
	private function getBuyer(): array {

		if($this->issued !== []) {
			return $this->issued['buyer'];
		}

		$type = $this->buyerAddressType;
		$eCustomer = $this->eInvoice['customer'];

		return [
			'name' => $eCustomer['legalName'] ?? $eCustomer['name'],
			'vatNumber' => $eCustomer['vatNumber'],
			'street1' => $eCustomer[$type.'Street1'],
			'street2' => $eCustomer[$type.'Street2'],
			'postcode' => $eCustomer[$type.'Postcode'],
			'city' => $eCustomer[$type.'City'],
			'country' => $eCustomer[$type.'Country']['code'] ?? $eCustomer['invoiceCountry']['code'],
		];

	}

	// -------------------------------------------------------------------------
	// Livraison (BG-13) — pays de livraison, obligatoire pour la catégorie
	// TVA K "Intra-community supply" (BR-IC-12)
	// -------------------------------------------------------------------------

	private function buildDelivery(): string {

		$countryCode = ($this->issued === []) ? $this->getDeliveryCountry() : $this->issued['deliveryCountry'];

		if($countryCode === NULL) {
			return '';
		}

		return '
	<cac:Delivery><!--BG-13-->
		<cac:DeliveryLocation>
			<cac:Address>
				<cac:Country>
					<cbc:IdentificationCode>'.$countryCode.'</cbc:IdentificationCode><!--BT-80-->
				</cac:Country>
			</cac:Address>
		</cac:DeliveryLocation>
	</cac:Delivery>';

	}

	/**
	 * Le pays de livraison (BT-80) d'une livraison intracommunautaire, ou `NULL` pour toute autre facture.
	 */
	private function getDeliveryCountry(): ?string {

		foreach($this->eInvoice['vatByRate'] as $vatByRate) {

			if(self::getInvoiceVatCode($this->eInvoice, $this->eStructure->hasVat(), $vatByRate['vatRate']) === 'K') {
				$eCustomer = $this->eInvoice['customer'];
				return $eCustomer['deliveryCountry']['code'] ?? $eCustomer['invoiceCountry']['code'];
			}

		}

		return NULL;

	}

	// -------------------------------------------------------------------------
	// Instructions de paiement (BG-16)
	// -------------------------------------------------------------------------

	/**
	 * Un avoir porte ici son échéance (BT-9), en cbc:PaymentDueDate : UBL-CR-412 ne l'admet que dans un
	 * CreditNote, et une facture la porte en cbc:DueDate. BG-16 exige son code (BR-49) : un avoir qui a une
	 * échéance et aucun moyen à dire prend le code 1, « Instrument not defined » d'UNTDID 4461.
	 */
	private function buildPaymentMeans(): string {

		$code = ($this->issued === []) ? self::getPaymentMeansCode($this->eInvoice) : $this->issued['paymentMeans'];
		$dueDate = $this->isCreditNote ? $this->getIssuedDueDate() : NULL;

		if($code === NULL) {

			if($dueDate === NULL) {
				return '';
			}

			$code = self::PAYMENT_MEANS_NOT_DEFINED;

		}

		return '
	<cac:PaymentMeans><!--BG-16-->
		<cbc:PaymentMeansCode>'.$code.'</cbc:PaymentMeansCode><!--BT-81-->'.
		($dueDate === NULL ? '' : '
		<cbc:PaymentDueDate>'.$dueDate.'</cbc:PaymentDueDate><!--BT-9-->').'
	</cac:PaymentMeans>';

	}

	/**
	 * Le moyen de paiement (BT-81) que disent les règlements de la facture, ou NULL s'il n'y a rien à écrire.
	 *
	 * Le code est le premier de InvoicingSetting::PAYMENT_MEANS_METHODS qui désigne le mode : la table de la
	 * réception sert dans les deux sens. Une carte SumUp est une carte.
	 *
	 * BG-16 n'a qu'une occurrence (EN 16931, et CII-SR-467 en CII) : des règlements de modes différents
	 * n'ont aucun code juste, pas plus qu'un mode sans équivalent dans UNTDID 4461 (cagnotte, mode créé
	 * par la structure). Un virement exigerait l'IBAN du vendeur, que le produit ne connaît pas : le code
	 * s'omet plutôt que de faire refuser la facture. Un effet de commerce s'omet aussi : UNTDID 4461 code
	 * à part le billet à ordre (60) et la lettre de change (70), que le mode ne distingue pas.
	 */
	public static function getPaymentMeansCode(\selling\Invoice $eInvoice): ?string {

		$eInvoice->expects(['cPayment']);

		$codes = [];

		foreach($eInvoice['cPayment']->find(fn($ePayment) => $ePayment['status'] !== \payment\Payment::FAILED) as $ePayment) {

			if($ePayment['method']['fqn'] === \payment\MethodLib::BILL_EXCHANGE) {
				return NULL;
			}

			$fqn = ($ePayment['method']['fqn'] === \payment\MethodLib::SUMUP_CARD) ? \payment\MethodLib::CARD : $ePayment['method']['fqn'];
			$code = array_search($fqn, InvoicingSetting::PAYMENT_MEANS_METHODS, TRUE);

			if($code === FALSE) {
				return NULL;
			}

			// PHP range les clés numériques en entier
			$codes[] = (string)$code;

		}

		$codes = array_unique($codes);

		if(
			count($codes) !== 1 or
			in_array($codes[0], self::PAYMENT_MEANS_WITH_ACCOUNT, TRUE)
		) {
			return NULL;
		}

		return $codes[0];

	}

	// -------------------------------------------------------------------------
	// Totaux TVA (BG-23)
	// -------------------------------------------------------------------------

	private function buildTaxTotal(): string {

		$xml = '
	<cac:TaxTotal><!--BT-110-00-->
		<cbc:TaxAmount currencyID="EUR">'.$this->signed($this->eInvoice['vat']).'</cbc:TaxAmount><!--BT-110-->';

		foreach(array_values($this->eInvoice['vatByRate']) as $position => $vatByRate) {

			if($this->issued === []) {
				$vatCode = self::getInvoiceVatCode($this->eInvoice, $this->eStructure->hasVat(), $vatByRate['vatRate']);
				$reasonCode = self::getTaxExemptionReasonCode($vatCode, $this->eStructure->hasVat());
			} else {
				['code' => $vatCode, 'reasonCode' => $reasonCode] = $this->getIssuedTax($position);
			}

			$taxableAmount = self::getTaxableAmount($this->eInvoice, $vatByRate);

			$xml .= '
		<cac:TaxSubtotal><!--BG-23-->
			<cbc:TaxableAmount currencyID="EUR">'.$this->signed($taxableAmount).'</cbc:TaxableAmount><!--BT-116-->
			<cbc:TaxAmount currencyID="EUR">'.$this->signed($vatByRate['vat']).'</cbc:TaxAmount><!--BT-117-->
			<cac:TaxCategory>
				<cbc:ID>'.$vatCode.'</cbc:ID><!--BT-118-->
				<cbc:Percent>'.$vatByRate['vatRate'].'</cbc:Percent><!--BT-119-->
				'.$this->buildTaxExemptionReason($vatCode, $reasonCode).'
				<cac:TaxScheme>
					<cbc:ID>VAT</cbc:ID>
				</cac:TaxScheme>
			</cac:TaxCategory>
		</cac:TaxSubtotal>';

		}

		$xml .= '
	</cac:TaxTotal>';

		return $xml;

	}

	/**
	 * BT-116 doit être le montant HT (base taxable). En profil FINAL, `vatByRate.amount`
	 * vaut soit le TTC soit le HT selon le mode de saisie de la facture (`taxes`) — il
	 * n'y a pas de clé `amountExcludingVat` dédiée pour ce profil (contrairement au
	 * DEPOSIT). Sans ce garde-fou, une facture saisie en TTC ('including', ex. vente
	 * directe/marché) envoie le TTC en BT-116 → viole BR-S-08/BR-IC-8/BR-AE-8 (rejet PDP).
	 */
	public static function getTaxableAmount(\selling\Invoice $eInvoice, array $vatByRate): float {

		return match($eInvoice['profile']) {
			\selling\Invoice::FINAL => $vatByRate['amount'] - ($eInvoice['taxes'] === \selling\Invoice::INCLUDING ? $vatByRate['vat'] : 0),
			\selling\Invoice::DEPOSIT => $vatByRate['amountExcludingVat'],
		};

	}

	private function buildFooter(): string {

		return "\n</".$this->documentName.">\n";

	}

	/**
	 * Le motif d'exonération (BG-23) d'une catégorie de TVA, code BT-121 quand la norme en fournit
	 * un qui décrit l'opération, texte BT-120 seul sinon — BR-E-10 se satisfait de l'un ou l'autre.
	 *
	 * `VATEX-FR-FRANCHISE` est réservé à la structure non assujettie, la seule qui soit en franchise
	 * en base. Une structure assujettie facture aussi des lignes exonérées, dont le motif tient à
	 * l'opération et que le produit ne connaît pas : aucun code VATEX ne le décrit, et en poser un
	 * faux ferait lire au client un régime qui n'est pas le sien.
	 */
	public static function getTaxExemptionReasonCode(string $vatCode, bool $hasVat): ?string {

		return match($vatCode) {
			'G' => 'VATEX-EU-G',
			'E' => $hasVat ? NULL : 'VATEX-FR-FRANCHISE',
			'K' => 'VATEX-EU-IC',
			'AE' => 'VATEX-EU-AE',
			'O' => 'VATEX-EU-O',
			default => NULL,
		};

	}

	private function buildTaxExemptionReason(string $vatCode, ?string $reasonCode): string {

		if(in_array($vatCode, ['G', 'E', 'K', 'AE', 'O']) === FALSE) {
			return '';
		}

		$xml = ($reasonCode === NULL) ? '' : '<cbc:TaxExemptionReasonCode>'.$reasonCode.'</cbc:TaxExemptionReasonCode><!--BT-121-->
				';

		return $xml.'<cbc:TaxExemptionReason>'.encode(TranslationUi::getTaxExemptionReason($reasonCode)).'</cbc:TaxExemptionReason><!--BT-120-->';

	}

	// -------------------------------------------------------------------------
	// Totaux monétaires (BG-22)
	// -------------------------------------------------------------------------

	private function buildMonetaryTotal(): string {

		$totalIncludingVat = $this->signed($this->eInvoice['priceIncludingVat']);
		$totalExcludingVat = $this->signed($this->eInvoice['priceExcludingVat']);
		if($this->issued === []) {
			[$prepaidAmount, $payableAmount] = self::getPaymentAmounts($this->eInvoice);
			$prepaidAmount = ($prepaidAmount === NULL) ? NULL : $this->signed($prepaidAmount);
			$payableAmount = $this->signed($payableAmount);
		} else {
			$prepaidAmount = $this->issued['prepaidAmount'];
			$payableAmount = $this->issued['payableAmount'];
		}

		$xml = '
	<cac:LegalMonetaryTotal>
		<cbc:LineExtensionAmount currencyID="EUR">'.$totalExcludingVat.'</cbc:LineExtensionAmount><!--BT-106-->
		<cbc:TaxExclusiveAmount currencyID="EUR">'.$totalExcludingVat.'</cbc:TaxExclusiveAmount><!--BT-109-->
		<cbc:TaxInclusiveAmount currencyID="EUR">'.$totalIncludingVat.'</cbc:TaxInclusiveAmount><!--BT-112-->';

		if($prepaidAmount !== NULL) {
			$xml .= '
		<cbc:PrepaidAmount currencyID="EUR">'.$prepaidAmount.'</cbc:PrepaidAmount><!--BT-113-->';
		}

		$xml .= '
		<cbc:PayableAmount currencyID="EUR">'.$payableAmount.'</cbc:PayableAmount><!--BT-115-->';

		$xml .= '
	</cac:LegalMonetaryTotal>';

		return $xml;

	}

	public static function getPaymentAmounts(\selling\Invoice $eInvoice): array {

		// BR-FR-CO-09 : cadre B2/S2/M2, montant déjà payé = TTC acomptes compris, net à payer = 0
		if(self::isPaid($eInvoice)) {
			return [$eInvoice['priceIncludingVat'], 0.0];
		}

		// BT-113 : tout ce que la facture a reçu par anticipation, acomptes facturés ou règlements, remboursements déduits
		// (`paymentAmount` les somme). Elle reste en cadre 1, le reste dû en BT-115 (facture 71169, réglée puis remboursée
		// en partie avant l'édition, partie avec tout son TTC à payer).
		// Un montant payé ne descend pas sous 0 quand les remboursements dépassent les règlements : BR-CO-16 ne prévoit de
		// signe contraire que pour BT-115, et la facture ne demanderait pas plus que son TTC. Un avoir compte dans son sens.
		if($eInvoice['paymentStatus'] === \selling\Invoice::PARTIAL_PAID) {

			$prepaidAmount = round(($eInvoice['paymentDepositAmount'] ?? 0.0) + $eInvoice['paymentAmount'], 2);
			$sign = ($eInvoice['priceIncludingVat'] < 0.0) ? -1 : 1;

			if($prepaidAmount * $sign < 0.0) {
				$prepaidAmount = 0.0;
			}

			return [$prepaidAmount, round($eInvoice['priceIncludingVat'] - $prepaidAmount, 2)];

		}

		if($eInvoice['paymentDepositAmount'] !== NULL) {
			return [$eInvoice['paymentDepositAmount'], $eInvoice['netPriceIncludingVat']];
		}

		return [NULL, $eInvoice['priceIncludingVat']];

	}

	/**
	 * Une facture trop-perçue est payée comme une facture réglée au centime : le XML dit son TTC déjà payé et rien à
	 * payer, le surplus reçu ne fait pas partie de la facture (facture 72725, 60 € TTC et 70 € reçus avant l'édition,
	 * partie en cadre 1 avec 60 € à payer).
	 */
	private static function isPaid(\selling\Invoice $eInvoice): bool {

		return in_array($eInvoice['paymentStatus'], [\selling\Invoice::PAID, \selling\Invoice::OVERPAID], TRUE);

	}

	// -------------------------------------------------------------------------
	// Lignes de facture (BG-25)
	// -------------------------------------------------------------------------

	/**
	 * Le montant HT de chaque ligne (BT-131), indexé par article, arrondi au centime de façon que les
	 * lignes d'un même taux fassent la base de ce taux (BT-116), donc leur somme le total HT (BR-CO-10).
	 *
	 * Une remise sur la vente s'applique à son total, arrondi une seule fois, alors que chaque ligne
	 * garde son montant remisé à quatre décimales : arrondies une à une, des lignes à 5,355 € et
	 * 5,625 € dépassent le total d'autant de centimes. Les centimes d'écart vont aux lignes dont
	 * l'arrondi était le plus près de basculer, ce qui laisse chacune à moins d'un centime de son
	 * montant exact. Un écart que l'arrondi n'explique pas reste tel quel : il dit une facture fausse,
	 * que le validateur doit refuser.
	 */
	public static function getLineAmounts(\selling\Invoice $eInvoice): array {

		$targets = [];

		foreach($eInvoice['vatByRate'] as $vatByRate) {
			$targets[(string)$vatByRate['vatRate']] = round(self::getTaxableAmount($eInvoice, $vatByRate), 2);
		}

		$exactsByRate = [];

		foreach($eInvoice['cSale'] as $eSale) {
			foreach($eSale['cItem'] as $eItem) {
				$exactsByRate[(string)$eItem['vatRate']][$eItem['id']] = (float)$eItem['netPriceExcludingVat'];
			}
		}

		$amounts = [];

		foreach($exactsByRate as $rate => $exacts) {

			$rounded = array_map(fn(float $amount) => round($amount, 2), $exacts);
			$gap = (int)round(($targets[$rate] - array_sum($rounded)) * 100);

			if(
				$gap !== 0 and
				abs(round(array_sum($exacts), 2) - $targets[$rate]) < 0.005
			) {

				$direction = ($gap > 0) ? 1 : -1;

				$closeness = [];

				foreach($exacts as $itemId => $exact) {
					$closeness[$itemId] = ($exact - $rounded[$itemId]) * $direction;
				}

				arsort($closeness);

				foreach(array_slice(array_keys($closeness), 0, abs($gap)) as $itemId) {
					$rounded[$itemId] = round($rounded[$itemId] + $direction / 100, 2);
				}

			}

			$amounts += $rounded;

		}

		return $amounts;

	}

	private function buildLines(): string {

		$xml = '';

		if($this->eInvoice['profile'] === \selling\Invoice::DEPOSIT) {
			foreach($this->eInvoice['vatByRate'] as $vatByRate) {
				$xml .= $this->buildDepositLine($vatByRate);
				$this->lineNumber++;
			}
			return $xml;
		}

		if($this->eInvoice->offsetExists('passLines')) {
			foreach($this->eInvoice['passLines'] as $line) {
				$xml .= $this->buildPassLine($line);
			}
			return $xml;
		}

		$lineAmounts = self::getLineAmounts($this->eInvoice);

		foreach($this->eInvoice['cSale'] as $eSale) {
			foreach($eSale['cItem'] as $eItem) {
				$xml .= $this->buildLine($eSale, $eItem, $lineAmounts[$eItem['id']]);
			}
		}

		return $xml;

	}

	private function buildDepositLine(array $vatByRate): string {

		$vatCode = ($this->issued === []) ?
			self::getInvoiceVatCode($this->eInvoice, $this->eStructure->hasVat(), $vatByRate['vatRate']) :
			$this->getIssuedLine((string)$this->lineNumber)['vatCode'];
		$amount = $this->signed(round($vatByRate['amountExcludingVat'], 2));

		[$unitPrice, $quantity] = self::normalizeLineSign($amount, 1.0);

		return '
	<cac:'.$this->documentName.'Line><!--BG-25-->
		<cbc:ID>'.$this->lineNumber.'</cbc:ID><!--BT-126-->
		<cbc:'.$this->quantityName.' unitCode="C62">'.$quantity.'</cbc:'.$this->quantityName.'><!--BT-129--><!--BT-130-->
		<cbc:LineExtensionAmount currencyID="EUR">'.$amount.'</cbc:LineExtensionAmount><!--BT-131-->
		<cac:Item>
			<cbc:Name>'.encode(InvoicingUi::getDepositTranslation()).'</cbc:Name><!--BT-153-->
			<cac:ClassifiedTaxCategory><!--BG-30-->
				<cbc:ID>'.$vatCode.'</cbc:ID><!--BT-151-->
				<cbc:Percent>'.$vatByRate['vatRate'].'</cbc:Percent><!--BT-152-->
				<cac:TaxScheme><!--BT-151-1-->
					<cbc:ID>VAT</cbc:ID><!--BT-151-2-->
				</cac:TaxScheme>
			</cac:ClassifiedTaxCategory>
		</cac:Item>
		<cac:Price><!--BG-29-->
			<cbc:PriceAmount currencyID="EUR">'.$unitPrice.'</cbc:PriceAmount><!--BT-146-->
			<cbc:BaseQuantity unitCode="C62">1</cbc:BaseQuantity><!--BT-149-->
		</cac:Price>
	</cac:'.$this->documentName.'Line>';

	}

	/**
	 * La ligne d'un produit pour une livraison, sur la finale d'un abonnement (`\pass\PassLib::getInvoiceLines()`) ou sur
	 * l'avoir de ses livraisons (`\pass\PassLib::getCreditNoteLines()`), qui la désigne par une note (BT-127). Sans date,
	 * la ligne n'a pas de période : BR-CO-20 en veut au moins une borne.
	 *
	 * Avec un CII émis, l'unité et la note en viennent aussi : le produit d'un abonnement clos peut changer d'unité, et
	 * la pièce émise ne se réécrit pas. Le nom, la quantité, le prix et le taux sont figés à la souscription
	 * (`PassProduct`, ventilation de la vente).
	 */
	private function buildPassLine(array $line): string {

		if($this->issued === []) {
			$periodStart = $line['date'];
			$periodEnd = $line['date'];
			$vatCode = self::resolveVatCode($line['eItem']['vatCode'], $this->eStructure->hasVat());
			$unitCode = self::getUnitCode($line['unit']);
			$note = $line['note'];
		} else {
			['period' => [$periodStart, $periodEnd], 'vatCode' => $vatCode, 'unitCode' => $unitCode, 'note' => $note] = $this->getIssuedLine($line['id']);
		}

		return '
	<cac:'.$this->documentName.'Line><!--BG-25-->
		<cbc:ID>'.$line['id'].'</cbc:ID><!--BT-126-->'.
		($note === NULL ? '' : '
		<cbc:Note>'.encode($note).'</cbc:Note><!--BT-127-->').'
		<cbc:'.$this->quantityName.' unitCode="'.$unitCode.'">'.$this->signed($line['quantity']).'</cbc:'.$this->quantityName.'><!--BT-129--><!--BT-130-->
		<cbc:LineExtensionAmount currencyID="EUR">'.$this->signed($line['amount']).'</cbc:LineExtensionAmount><!--BT-131-->'.
		($periodStart === NULL ? '' : '
		<cac:InvoicePeriod><!--BG-26-->
			<cbc:StartDate>'.$periodStart.'</cbc:StartDate><!--BT-134-->
			<cbc:EndDate>'.$periodEnd.'</cbc:EndDate><!--BT-135-->
		</cac:InvoicePeriod>').'
		<cac:Item>
			<cbc:Name>'.encode($line['name']).'</cbc:Name><!--BT-153-->
			<cac:ClassifiedTaxCategory><!--BG-30-->
				<cbc:ID>'.$vatCode.'</cbc:ID><!--BT-151-->
				<cbc:Percent>'.$line['vatRate'].'</cbc:Percent><!--BT-152-->
				<cac:TaxScheme><!--BT-151-1-->
					<cbc:ID>VAT</cbc:ID><!--BT-151-2-->
				</cac:TaxScheme>
			</cac:ClassifiedTaxCategory>
		</cac:Item>
		<cac:Price><!--BG-29-->
			<cbc:PriceAmount currencyID="EUR">'.$line['unitPrice'].'</cbc:PriceAmount><!--BT-146-->
			<cbc:BaseQuantity unitCode="'.$unitCode.'">1</cbc:BaseQuantity><!--BT-149-->
		</cac:Price>
	</cac:'.$this->documentName.'Line>';

	}

	private function buildLine(\selling\Sale $eSale, \selling\Item $eItem, float $amount): string {

		[$unitPrice, $quantity] = self::normalizeLineSign($eItem->getInvoiceUnitPriceExcludingVat(), $this->signed($eItem['number']));

		if($this->issued === []) {
			[$periodStart, $periodEnd] = self::getSalePeriod($eSale, $this->salePeriods);
			$reference = ($eItem['reference'] !== NULL and $this->eStructure->conf(\selling\Configuration::class)['documentItemDetails']->value(\selling\Configuration::REFERENCE)) ? $eItem['reference'] : NULL;
			$vatCode = self::resolveVatCode($eItem['vatCode'], $this->eStructure->hasVat());
		} else {
			['period' => [$periodStart, $periodEnd], 'reference' => $reference, 'vatCode' => $vatCode] = $this->getIssuedLine((string)$eItem['id']);
		}

		$xml = '
	<cac:'.$this->documentName.'Line><!--BG-25-->
		<cbc:ID>'.$eItem['id'].'</cbc:ID><!--BT-126-->
		<cbc:'.$this->quantityName.' unitCode="'.self::getUnitCode($eItem['unit']).'">'.$quantity.'</cbc:'.$this->quantityName.'><!--BT-129--><!--BT-130-->
		<cbc:LineExtensionAmount currencyID="EUR">'.$this->signed($amount).'</cbc:LineExtensionAmount><!--BT-131-->
		<cac:InvoicePeriod><!--BG-26-->
			<cbc:StartDate>'.$periodStart.'</cbc:StartDate><!--BT-134-->
			<cbc:EndDate>'.$periodEnd.'</cbc:EndDate><!--BT-135-->
		</cac:InvoicePeriod>
		<cac:Item>
			<cbc:Name>'.encode($eItem['name']).'</cbc:Name><!--BT-153-->';
		if($reference !== NULL) {
			$xml .= '
			<cac:SellersItemIdentification>
				<cbc:ID>'.encode($reference).'</cbc:ID><!--BT-155-->
			</cac:SellersItemIdentification>';
		}
		$xml .= '
			<cac:ClassifiedTaxCategory><!--BG-30-->
				<cbc:ID>'.$vatCode.'</cbc:ID><!--BT-151-->
				<cbc:Percent>'.$eItem['vatRate'].'</cbc:Percent><!--BT-152-->
				<cac:TaxScheme><!--BT-151-1-->
					<cbc:ID>VAT</cbc:ID><!--BT-151-2-->
				</cac:TaxScheme>
			</cac:ClassifiedTaxCategory>';

		if($eItem['organic'] !== \selling\Item::NO) {
			$xml .= '
			<cac:AdditionalItemProperty><!--BG-32-->
				<cbc:Name>'.self::ORGANIC.'</cbc:Name><!--BT-160-->
				<cbc:Value>'.encode(\structure\StructureUi::getOrganic()[$eItem['organic']]).'</cbc:Value><!--BT-161-->
			</cac:AdditionalItemProperty>';
		}

		$xml .= '
		</cac:Item>';

		$xml .= $this->buildPrice($eItem, $unitPrice);

		$xml .= '
	</cac:'.$this->documentName.'Line>';

		return $xml;

	}

	/**
	 * Le signe d'une ligne se porte sur la quantité, jamais sur le prix unitaire.
	 *
	 * BR-27 refuse un prix unitaire (BT-146) négatif ; la quantité (BT-129) et le montant de ligne
	 * (BT-131), eux, peuvent l'être. Une ligne saisie à prix négatif — une remise, un retour de
	 * consigne — se réécrit donc prix positif et quantité inversée, ce qui laisse leur produit,
	 * donc le montant de ligne, inchangé.
	 */
	public static function normalizeLineSign(float $unitPrice, float $quantity): array {

		if($unitPrice < 0) {
			return [abs($unitPrice), -$quantity];
		}

		// Un article gratuit à quantité négative donne 0.0 / -15 = -0.0 : non négatif, mais écrit « -0 », que BR-FR-DEC-03 refuse
		return [abs($unitPrice), $quantity];

	}

	private function buildPrice(\selling\Item $eItem, float $unitPrice): string {

		$unitCode = self::getUnitCode($eItem['unit']);

		if($eItem['unitPriceInitial'] !== NULL) {

			// Le prix de référence suit le prix pratiqué : sur une ligne redressée, les deux sont
			// pris en valeur absolue, sans quoi la remise sortirait négative à son tour.
			$initialPrice = abs($eItem->getUnitInitialPriceExcludingVat());
			$allowance = round($initialPrice - $unitPrice, 2);

			$allowanceXml = '
			<cac:AllowanceCharge><!--BT-147-->
				<cbc:ChargeIndicator>false</cbc:ChargeIndicator>
				<cbc:Amount currencyID="EUR">'.$allowance.'</cbc:Amount><!--BT-147-->
				<cbc:BaseAmount currencyID="EUR">'.$initialPrice.'</cbc:BaseAmount>
			</cac:AllowanceCharge>';

		} else {

			$allowanceXml = '';

		}

		return '
		<cac:Price><!--BG-29-->
			<cbc:PriceAmount currencyID="EUR">'.$unitPrice.'</cbc:PriceAmount><!--BT-146-->
			<cbc:BaseQuantity unitCode="'.$unitCode.'">'.($eItem['packaging'] ?? 1).'</cbc:BaseQuantity><!--BT-149-->'.
			$allowanceXml.'
		</cac:Price>';

	}

	// -------------------------------------------------------------------------
	// Facture émise
	// -------------------------------------------------------------------------

	private function getIssuedDueDate(): ?string {

		return ($this->issued === []) ? self::getDueDate($this->eInvoice) : $this->issued['dueDate'];

	}

	/**
	 * La ventilation et les lignes sont figées en colonne dès l'émission, et le CII émis les écrit dans le même
	 * ordre et sous les mêmes identifiants : une entrée qui manque dit un CII qui n'est pas celui de cette
	 * facture, et l'UBL ne se bâtit pas.
	 */
	private function getIssuedTax(int $position): array {

		return $this->issued['taxes'][$position] ?? throw new \UnsupportedException('No issued VAT breakdown #'.$position.' for invoice #'.$this->eInvoice['id']);

	}

	private function getIssuedLine(string $id): array {

		return $this->issued['lines'][$id] ?? throw new \UnsupportedException('No issued line '.$id.' for invoice #'.$this->eInvoice['id']);

	}

	// -------------------------------------------------------------------------
	// Calculs
	// -------------------------------------------------------------------------


	/**
	 * La période de facturation (BG-14) : du début le plus tôt à la fin la plus tardive des périodes
	 * des ventes facturées (`getSalePeriod()`). Deux dates au format Y-m-d se comparent en chaînes.
	 *
	 * La finale d'un abonnement va de la première à la dernière des dates que portent ses lignes, sans période quand
	 * aucune n'en a : sa vente est datée du jour de la souscription, qui n'est pas une livraison.
	 */
	public static function getInvoicePeriod(\selling\Invoice $eInvoice, array $salePeriods): array {

		if($eInvoice->offsetExists('passLines')) {

			$dates = array_filter(array_column($eInvoice['passLines'], 'date'), fn(?string $date) => $date !== NULL);

			return ($dates === []) ? [NULL, NULL] : [min($dates), max($dates)];

		}

		$dateMin = NULL;
		$dateMax = NULL;

		foreach($eInvoice['cSale'] as $eSale) {

			[$periodStart, $periodEnd] = self::getSalePeriod($eSale, $salePeriods);

			if($dateMin === NULL or $periodStart < $dateMin) {
				$dateMin = $periodStart;
			}

			if($dateMax === NULL or $periodEnd > $dateMax) {
				$dateMax = $periodEnd;
			}

		}

		return [$dateMin, $dateMax];

	}

	/**
	 * La période que couvre une vente (BG-26 de ses lignes) : la période d'accès payée pour une vente
	 * d'abonnement, le jour de sa livraison pour toute autre.
	 */
	public static function getSalePeriod(\selling\Sale $eSale, array $salePeriods): array {

		if(array_key_exists($eSale['id'], $salePeriods)) {
			return [$salePeriods[$eSale['id']]['startDate'], $salePeriods[$eSale['id']]['endDate']];
		}

		return [$eSale['deliveredAt'], $eSale['deliveredAt']];

	}

	/**
	 * Les périodes d'abonnement des ventes de la facture, par vente, que le package des abonnements dit
	 * par l'événement `getSalePeriods`. Sans ce package, aucune vente n'en porte.
	 *
	 * @return array<int, array{startDate: string, endDate: string}>
	 */
	public static function getSalePeriods(\selling\Invoice $eInvoice): array {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		$saleIds = $eInvoice['cSale']->getIds();

		return self::notify('getSalePeriods', $saleIds)[0];

	}

	// -------------------------------------------------------------------------
	// Codes et mappping
	// -------------------------------------------------------------------------

	public static function getDueDate(\selling\Invoice $eInvoice): ?string {

		if($eInvoice['profile'] === \selling\Invoice::DEPOSIT) {
			return $eInvoice['paidAt'];
		}

		// BR-FR-CO-09 : une facture déjà payée (cadre B2, S2 ou M2) porte une échéance, qui est sa date de paiement
		if($eInvoice['dueDate'] === NULL and self::isPaid($eInvoice)) {
			return $eInvoice['paidAt'];
		}

		return $eInvoice['dueDate'];

	}

	public static function getNotes(\structure\Structure $eStructure, \selling\Invoice $eInvoice): array {

		$notes = [
			'PMD' => $eStructure->conf(\selling\Configuration::class)['invoiceLateFees'],
			'PMT' => $eStructure->conf(\selling\Configuration::class)['invoiceCollection'],
			'AAB' => $eStructure->conf(\selling\Configuration::class)['invoiceDiscount'],
		];

		if($eInvoice['organic'] and $eStructure->conf()['organicCertifier'] !== NULL) {
			$notes['AAY'] = TranslationUi::organic($eStructure->conf()['organicCertifier']);
		} else if($eInvoice['conversion'] and $eStructure->conf()['organicCertifier'] !== NULL) {
			$notes['AAY'] = TranslationUi::conversion($eStructure->conf()['organicCertifier']);
		}

		if($eInvoice['mentionCashChargeability']) {
			$notes['ABL'] = TranslationUi::cashChargeability();
		}

		return $notes;

	}

	public static function getProcessType(\selling\Invoice $eInvoice): string {

		$suffix = match($eInvoice['nature']) {
			\selling\Invoice::GOOD    => 'B',
			\selling\Invoice::SERVICE => 'S',
			\selling\Invoice::MIXED   => 'M',
			default                   => 'S',
		};

		// Facture déjà intégralement payée au moment de l'émission
		// Si c'est la facture finale après des acomptes
		if(count($eInvoice['deposits']) > 0 and $eInvoice['profile'] === \selling\Invoice::FINAL) { // Facture finale
			if(self::isPaid($eInvoice)) {
				$digit = '4';
			} else {
				$digit = '1';
			}
		} else if(self::isPaid($eInvoice)) {
				$digit = '2';
		} else {
				$digit = '1';
		}

		return $suffix.$digit;

	}

	public static function getDocumentName(bool $isCreditNote): string {

		return $isCreditNote ? 'CreditNote' : 'Invoice';

	}

	public static function getQuantityName(bool $isCreditNote): string {

		return $isCreditNote ? 'CreditedQuantity' : 'InvoicedQuantity';

	}

	public static function getDocumentTypeCode(bool $isCreditNote, bool $isDeposit): string {

		return match(TRUE) {
			$isCreditNote => '381', // Avoir
			$isDeposit => '386', // Acompte
			default => '380', // facture commerciale
		};

	}

	/**
	 * Le montant tel qu'il part dans le document : la valeur absolue sur un avoir.
	 *
	 * « Une facture électronique est toujours stockée en positif : seul le type dit qu'il s'agit
	 * d'un avoir, le signe ne le dit pas » (InvoicingSetting::CREDIT_NOTE_TYPE_CODES), et c'est ce
	 * que le produit applique déjà aux factures qu'il reçoit. Un avoir de OTF est pourtant négatif
	 * en base, puisqu'il naît d'une vente clonée dont les lignes sont inversées
	 * (selling\SaleLib::creditNote()) : transmis tel quel dans un CreditNote, il porterait la
	 * négation deux fois et le client lirait une dette là où il attend un remboursement.
	 *
	 * L'inversion est uniforme sur tous les montants, donc les égalités arithmétiques d'EN16931
	 * (BR-CO-10, BR-CO-13, BR-CO-15, BR-CO-16) tiennent des deux côtés.
	 */
	public static function getSigned(bool $isCreditNote, float $amount): float {

		if($isCreditNote === FALSE) {
			return $amount;
		}

		// -1 * 0.0 vaut -0.0, que PHP écrit « -0 » : aucun validateur n'attend ce zéro-là.
		return ($amount === 0.0) ? 0.0 : -$amount;

	}

	private function signed(float $amount): float {

		return self::getSigned($this->isCreditNote, $amount);

	}

	/**
	 * Code d'option pour le paiement de la TVA d'après les débits (BT-8), ou NULL quand il n'y a pas
	 * d'option à déclarer.
	 *
	 * Le champ ne sert qu'à cela : « champ permettant de spécifier l'option pour le paiement de la
	 * taxe d'après les débits » (XP Z12-012 annexe A, description de BT-8, identique dans les neuf
	 * feuilles de mapping), et sa cardinalité 0..1 se lit « si renseignée ».
	 *
	 * Il suit donc la mention de l'option imprimée sur le PDF, décidée à l'émission de la facture
	 * (`selling\InvoiceLib::isDebitsOption()`), et non l'exigibilité : une structure aux débits sans
	 * avoir opté n'a rien à déclarer. Le renseigner à 35 revenait à annoncer les débits, puisque le
	 * PPF convertit 35 en 3 (BR-FR-MAP-29).
	 */
	public static function getDebitOptionCode(bool $mentionDebitsOption): ?int {

		return $mentionDebitsOption ? 3 : NULL;

	}

	public static function getInvoiceVatCode(\selling\Invoice $eInvoice, bool $hasVat, float $vatRate): string {

		$vatCodes = [];

		foreach($eInvoice['cSale'] as $eSale) {
			foreach($eSale['cItem'] as $eItem) {
				if($eItem['vatRate'] !== $vatRate) {
					continue;
				}
				$code = self::resolveVatCode($eItem['vatCode'], $hasVat);
				$vatCodes[$code] = ($vatCodes[$code] ?? 0) + 1;
			}
		}

		arsort($vatCodes);
		return first(array_keys($vatCodes));

	}

	/**
	 * La catégorie de TVA d'une ligne (BT-151), ramenée au régime du vendeur.
	 *
	 * Une structure non assujettie ne facture aucune TVA : une catégorie taxée ne peut pas sortir
	 * de chez elle et se ramène à l'exonération. Ses autres catégories décrivent en revanche
	 * l'opération et non son régime — livraison intracommunautaire, autoliquidation, export — et
	 * les écraser ferait sortir en « exonéré » une livraison que ItemLib::prepareCreate() a rangée
	 * en « intracommunautaire », faisant perdre à la facture la catégorie qui la qualifie.
	 *
	 * À l'inverse, une structure assujettie ne peut jamais émettre « Non soumis à la TVA » : la norme
	 * l'interdit sur une facture qui porte le numéro de TVA du vendeur (BR-O-2) ou une autre catégorie
	 * (BR-O-11, BR-O-12) : ses lignes en O sortent en exonération.
	 */
	public static function resolveVatCode(?string $vatCode, bool $hasVat): string {

		$resolved = strtoupper($vatCode ?? \selling\Item::S);

		if($hasVat === FALSE and in_array($resolved, ['S', 'Z'])) {
			return 'E';
		}

		if($hasVat and $resolved === 'O') {
			return 'E';
		}

		return $resolved;

	}

	const UNIT_CODES = [
		'tray' => 'XPU',
		'box' => 'BB',
		'bunch' => 'XBH',
		'bottle' => 'XBO',
		'centiliter' => 'CLT',
		'parcel' => 'XPC',
		'package' => 'XPK',
		'gram' => 'GRM',
		'hour' => 'HUR',
		'kg' => 'KGM',
		'liter' => 'LTR',
		'milliliter' => 'MLT',
		'unit' => 'C62',
		'bag' => 'XBG',
		'ton' => 'TNE',
		'gram-100' => 'CTG',
		'gram-250' => 'CTG',
		'gram-500' => 'CTG',
	];

	public static function getUnitCode(\product\Unit $eUnit): string {

		return self::UNIT_CODES[$eUnit['fqn'] ?? ''] ?? 'C62';

	}

	public static function getUnitFqn(string $code): ?string {

		$fqns = array_keys(self::UNIT_CODES, $code, TRUE);

		return ($code !== 'C62' and count($fqns) === 1) ? $fqns[0] : NULL;

	}

}
