<?php
namespace invoicing;

/**
 * Lit l'en-tête d'une facture au format CII (Cross Industry Invoice), le XML qu'un Factur-X porte en
 * pièce jointe (`FacturxLib::read()`) : ce que la facture dit d'elle-même vaut mieux que ce qu'un OCR
 * en relèverait, et ne coûte aucun appel à un modèle de langue.
 *
 * Les chemins sont ceux qu'écrit `CiiBuilderLib`, dans l'autre sens. L'en-tête sert aux
 * justificatifs : le vendeur, le numéro, les dates, le total TTC, la TVA par taux et la devise. Un avoir
 * y rend des montants négatifs, comme un avoir lu sur une photo. Une vente importée lit en plus les
 * parties, les lignes et les remises de l'en-tête (`external\ReadFacturxLib`) : une facture qui ne
 * les porte pas, comme un Factur-X BASIC WL, se lit pareil, avec des listes vides.
 */
class CiiReadLib {

	const RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
	const RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
	const UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

	/**
	 * Rend `NULL` pour un XML qui n'est pas une facture CII lisible, sinon un tableau :
	 * `type` (le code de type du document, UNTDID 1001, en entier), `thirdPartyName`, `siren`,
	 * `vatNumber`, `number`, `date`, `dueDate`, `amount`, `vatByRate`, `currency`, `text`,
	 * `autoLiquidation` (`getAutoLiquidation()`) et `paymentMeans`, le code du premier moyen de paiement
	 * (BT-81, UNTDID 4461) tel quel, chaque valeur `NULL` quand la facture ne la porte pas.
	 *
	 * Et pour une vente importée : `siret`, `address`, `postcode`, `city` et `email` du vendeur, `buyer`
	 * (les mêmes clés, avec `name` et `vatNumber`, ou `NULL`), `deliveryDate` (BT-72), `duePayable`
	 * (BT-115), `lines` et `allowances` (`getLines()`, `getAllowances()`).
	 *
	 * Et `invoicePeriod`, la période de facturation (BG-14) en `[début, fin]` (`getPeriod()`), que la clôture
	 * reprend pour un justificatif d'achat (`proof\ReadLib::getPeriodByHash()`).
	 */
	public static function read(string $xml): ?array {

		$document = new \DOMDocument();

		// Un XML mal formé est un Factur-X dont on ne tire rien : il retombe sur l'OCR, sans avertissement
		// PHP qui finirait dans les erreurs de la tâche
		$previous = libxml_use_internal_errors(TRUE);
		$loaded = $document->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if($loaded === FALSE or $document->documentElement?->localName !== 'CrossIndustryInvoice') {
			return NULL;
		}

		$xpath = new \DOMXPath($document);
		$xpath->registerNamespace('rsm', self::RSM);
		$xpath->registerNamespace('ram', self::RAM);
		$xpath->registerNamespace('udt', self::UDT);

		$number = self::getString($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID');
		$total = self::getAmount($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount');

		// Ni numéro ni total : ce n'est pas une facture qu'on saurait rapprocher
		if($number === NULL and $total === NULL) {
			return NULL;
		}

		$typeCode = self::getString($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:TypeCode');
		$type = ($typeCode !== NULL and ctype_digit($typeCode)) ? (int)$typeCode : NULL;

		// Un émetteur peut envoyer un avoir en 380 avec un total négatif : le signe compte autant que le
		// type, comme pour une facture électronique reçue (`Invoicing::isIncomingFlow()`)
		$sign = (InvoicingLib::isCreditNoteType($type) or ($total !== NULL and $total < 0)) ? -1 : 1;

		$seller = '//ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty';

		$reading = [
			'type' => $type,
			'thirdPartyName' => self::getString($xpath, $seller.'/ram:Name'),
			'siren' => self::getSiren($xpath, $seller),
			'vatNumber' => self::getString($xpath, $seller.'/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'),
			'number' => $number,
			'date' => self::getDate($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString'),
			'dueDate' => self::getDate($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'),
			'amount' => ($total === NULL) ? NULL : self::sign($total, $sign),
			'vatByRate' => self::getVatByRate($xpath, $sign),
			'autoLiquidation' => self::getAutoLiquidation($xpath),
			'currency' => self::getString($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:InvoiceCurrencyCode'),
			'paymentMeans' => self::getString($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'),
			'siret' => self::getSiret($xpath, $seller),
			...self::getAddress($xpath, $seller),
			'email' => self::getEmail($xpath, $seller),
			'buyer' => self::getBuyer($xpath),
			'deliveryDate' => self::getDate($xpath, '//ram:ApplicableHeaderTradeDelivery/ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString'),
			'duePayable' => self::getAmount($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'),
			'lines' => self::getLines($xpath),
			'allowances' => self::getAllowances($xpath),
			'invoicePeriod' => self::getPeriod($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod'),
		];

		// La recherche dans le texte lu (R-11b D7) porte aussi sur un Factur-X : son texte est fait de ce
		// que le XML nomme, puisqu'aucun OCR ne passe dessus
		$reading['text'] = implode("\n", array_filter([
			$reading['thirdPartyName'],
			$reading['number'],
			self::getString($xpath, '//ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:Name'),
			...self::getStrings($xpath, '//ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:Name'),
			...self::getStrings($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IncludedNote/ram:Content'),
		], fn(?string $value) => $value !== NULL));

		return $reading;

	}

	/**
	 * Ce que le CII d'une facture émise par OTF dit d'elle, pour que l'UBL qui part à sa place porte la facture
	 * émise et non les données du jour (`UblBuilderLib`, paramètre `$issued`).
	 *
	 * Tout ou rien, sur le document entier : il rend `[]` dès que manque un élément que `CiiBuilderLib` écrit
	 * toujours (BT-1, BT-2, BT-3, BT-23, BT-27, BT-29, BT-30, BT-44, BT-112, BT-115, BG-5, BG-8, et la catégorie
	 * de chaque ventilation et de chaque ligne). Sinon, toutes les clés sont là, et une absence lue vaut absence
	 * émise : une facture vient toujours d'un seul moment. Les textes sont lus tels qu'écrits, sans retirer
	 * d'espace.
	 *
	 * - `number` (BT-1), `date` (BT-2, Y-m-d), `typeCode` (BT-3), `processType` (BT-23) ;
	 * - `notes` : le texte de chaque mention (BT-22) par son code (BT-21), dans l'ordre du document ;
	 * - `seller` : `name` (BT-27), `tradingName` (BT-28), `siret` (BT-29), `siren` (BT-30), `vatNumber` (BT-31),
	 *   `electronicAddress` (BT-34, schéma compris), et l'adresse (BG-5) `street1`, `street2`, `postcode`,
	 *   `city`, `country` (BT-40) ;
	 * - `buyer` : `name` (BT-44), `siret` (BT-46), `siren` (BT-47), `vatNumber` (BT-48), `electronicAddress`
	 *   (BT-49), et l'adresse (BG-8) sous les mêmes clés ;
	 * - `deliveryCountry` : le pays de livraison (BT-80), `NULL` sans bloc BG-13 ;
	 * - `paymentMeans` (BT-81), `dueDate` (BT-9, Y-m-d) ;
	 * - `taxes` : une entrée par ventilation (BG-23), dans l'ordre du document, qui est celui de `vatByRate` :
	 *   `code` (BT-118) et `reasonCode` (BT-121) ;
	 * - `invoicePeriod` : la période de facturation (BG-14) en `[début, fin]`, `[NULL, NULL]` sans elle ;
	 * - `vat` (BT-110), `total` (BT-112), `prepaidAmount` (BT-113), `payableAmount` (BT-115), tels qu'écrits,
	 *   c'est-à-dire en valeur absolue sur un avoir (`UblBuilderLib::getSigned()`) ;
	 * - `lines` : par identifiant de ligne (BT-126), `reference` (BT-155), `vatCode` (BT-151), `unitCode` (BT-130),
	 *   que `CiiBuilderLib` écrit toujours, `note` (BT-127), `NULL` sans elle, et `period` (BG-26), `[NULL, NULL]` sans elle.
	 */
	public static function readIssued(string $xml): array {

		$document = new \DOMDocument();

		$previous = libxml_use_internal_errors(TRUE);
		$loaded = $document->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if($loaded === FALSE or $document->documentElement?->localName !== 'CrossIndustryInvoice') {
			return [];
		}

		$xpath = new \DOMXPath($document);
		$xpath->registerNamespace('rsm', self::RSM);
		$xpath->registerNamespace('ram', self::RAM);
		$xpath->registerNamespace('udt', self::UDT);

		$header = '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument';
		$agreement = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement';
		$settlement = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';
		$summation = $settlement.'/ram:SpecifiedTradeSettlementHeaderMonetarySummation';

		$taxes = [];

		foreach($xpath->query($settlement.'/ram:ApplicableTradeTax') as $node) {
			$taxes[] = [
				'code' => self::getText($xpath, 'ram:CategoryCode', $node),
				'reasonCode' => self::getText($xpath, 'ram:ExemptionReasonCode', $node),
			];
		}

		$lines = [];

		foreach($xpath->query('/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem') as $node) {

			$id = self::getText($xpath, 'ram:AssociatedDocumentLineDocument/ram:LineID', $node);

			if($id === NULL) {
				return [];
			}

			$lines[$id] = [
				'reference' => self::getText($xpath, 'ram:SpecifiedTradeProduct/ram:SellerAssignedID', $node),
				'vatCode' => self::getText($xpath, 'ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode', $node),
				'unitCode' => self::getText($xpath, 'ram:SpecifiedLineTradeDelivery/ram:BilledQuantity/@unitCode', $node),
				'note' => self::getText($xpath, 'ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:Content', $node),
				'period' => [
					self::getDate($xpath, 'ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString', $node),
					self::getDate($xpath, 'ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString', $node),
				],
			];

		}

		$notes = [];

		foreach($xpath->query($header.'/ram:IncludedNote') as $node) {

			$code = self::getText($xpath, 'ram:SubjectCode', $node);

			if($code === NULL) {
				return [];
			}

			$notes[$code] = self::getText($xpath, 'ram:Content', $node);

		}

		$reading = [
			'number' => self::getText($xpath, $header.'/ram:ID'),
			'date' => self::getDate($xpath, $header.'/ram:IssueDateTime/udt:DateTimeString'),
			'typeCode' => self::getText($xpath, $header.'/ram:TypeCode'),
			'processType' => self::getText($xpath, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocumentContext/ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID'),
			'notes' => $notes,
			'seller' => self::getIssuedParty($xpath, $agreement.'/ram:SellerTradeParty'),
			'buyer' => self::getIssuedParty($xpath, $agreement.'/ram:BuyerTradeParty'),
			'deliveryCountry' => self::getText($xpath, '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CountryID'),
			'paymentMeans' => self::getText($xpath, $settlement.'/ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'),
			'dueDate' => self::getDate($xpath, $settlement.'/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'),
			'taxes' => $taxes,
			'invoicePeriod' => [
				self::getDate($xpath, $settlement.'/ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString'),
				self::getDate($xpath, $settlement.'/ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString'),
			],
			'vat' => self::getNumber($xpath, $summation.'/ram:TaxTotalAmount'),
			'total' => self::getNumber($xpath, $summation.'/ram:GrandTotalAmount'),
			'prepaidAmount' => self::getNumber($xpath, $summation.'/ram:TotalPrepaidAmount'),
			'payableAmount' => self::getNumber($xpath, $summation.'/ram:DuePayableAmount'),
			'lines' => $lines,
		];

		if(
			$reading['number'] === NULL or
			$reading['date'] === NULL or
			$reading['typeCode'] === NULL or
			$reading['processType'] === NULL or
			$reading['seller'] === NULL or
			$reading['seller']['name'] === NULL or
			$reading['seller']['siret'] === NULL or
			$reading['seller']['siren'] === NULL or
			$reading['buyer'] === NULL or
			$reading['buyer']['name'] === NULL or
			$reading['total'] === NULL or
			$reading['payableAmount'] === NULL or
			in_array(NULL, array_column($taxes, 'code'), TRUE) or
			in_array(NULL, array_column($lines, 'vatCode'), TRUE)
		) {
			return [];
		}

		return $reading;

	}

	/**
	 * Une partie du CII émis (BG-4, BG-7), ou `NULL` sans elle ou sans son adresse postale (BG-5, BG-8), que
	 * `CiiBuilderLib::buildAddress()` écrit toujours avec son pays.
	 */
	private static function getIssuedParty(\DOMXPath $xpath, string $party): ?array {

		$address = $party.'/ram:PostalTradeAddress';
		$country = self::getText($xpath, $address.'/ram:CountryID');

		if($country === NULL) {
			return NULL;
		}

		$electronicAddress = $xpath->query($party.'/ram:URIUniversalCommunication/ram:URIID')->item(0);

		return [
			'name' => self::getText($xpath, $party.'/ram:Name'),
			'tradingName' => self::getText($xpath, $party.'/ram:SpecifiedLegalOrganization/ram:TradingBusinessName'),
			'siret' => self::getText($xpath, $party.'/ram:GlobalID[@schemeID="0009"]'),
			'siren' => self::getText($xpath, $party.'/ram:SpecifiedLegalOrganization/ram:ID[@schemeID="0002"]'),
			'vatNumber' => self::getText($xpath, $party.'/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'),
			'electronicAddress' => ($electronicAddress === NULL) ? NULL : ElectronicAddressLib::formatFullAddress($electronicAddress->getAttribute('schemeID'), $electronicAddress->textContent),
			'street1' => self::getText($xpath, $address.'/ram:LineOne'),
			'street2' => self::getText($xpath, $address.'/ram:LineTwo'),
			'postcode' => self::getText($xpath, $address.'/ram:PostcodeCode'),
			'city' => self::getText($xpath, $address.'/ram:CityName'),
			'country' => $country,
		];

	}

	/**
	 * Le texte d'un élément tel qu'il est écrit, ou `NULL` sans l'élément. `getString()` retire les espaces
	 * autour et prend un texte vide pour une absence : relu ainsi, le texte d'une facture émise ne serait plus
	 * celui qu'elle porte.
	 */
	private static function getText(\DOMXPath $xpath, string $path, ?\DOMNode $context = NULL): ?string {

		return $xpath->query($path, $context)->item(0)?->textContent;

	}

	/**
	 * Le SIREN du vendeur, lu sur le premier de ses identifiants, global (BT-29) ou légal (BT-30), qui
	 * est au schéma SIREN (0002) ou SIRET (0009), dont il est le préfixe. Les autres schémas (GLN,
	 * DUNS) ne disent pas de SIREN.
	 */
	private static function getSiren(\DOMXPath $xpath, string $seller): ?string {

		foreach($xpath->query($seller.'/ram:SpecifiedLegalOrganization/ram:ID | '.$seller.'/ram:GlobalID') as $node) {

			$value = preg_replace('/\s+/', '', $node->textContent);

			if(
				in_array($node->getAttribute('schemeID'), ['0002', '0009'], TRUE) and
				preg_match('/^[0-9]{9}/', $value, $match) === 1
			) {
				return $match[0];
			}

		}

		return NULL;

	}

	/**
	 * Le SIRET d'une partie, entier, lu sur son identifiant global (BT-29, BT-46) au schéma SIRET (0009) :
	 * `getSiren()` n'en garde que le préfixe, et une vente importée crée son client avec le SIRET.
	 */
	private static function getSiret(\DOMXPath $xpath, string $party): ?string {

		foreach($xpath->query($party.'/ram:GlobalID[@schemeID="0009"] | '.$party.'/ram:SpecifiedLegalOrganization/ram:ID[@schemeID="0009"]') as $node) {

			$value = preg_replace('/\s+/', '', $node->textContent);

			if(preg_match('/^[0-9]{14}$/', $value) === 1) {
				return $value;
			}

		}

		return NULL;

	}

	/** L'adresse postale d'une partie (BG-5, BG-8), ses lignes jointes en une seule. */
	private static function getAddress(\DOMXPath $xpath, string $party): array {

		$address = $party.'/ram:PostalTradeAddress';
		$lines = self::getStrings($xpath, $address.'/ram:LineOne | '.$address.'/ram:LineTwo | '.$address.'/ram:LineThree');

		return [
			'address' => ($lines === []) ? NULL : implode(', ', $lines),
			'postcode' => self::getString($xpath, $address.'/ram:PostcodeCode'),
			'city' => self::getString($xpath, $address.'/ram:CityName'),
		];

	}

	/**
	 * L'adresse électronique d'une partie (BT-34, BT-49) n'est un e-mail qu'au schéma EM : les autres
	 * schémas sont des adresses de facturation électronique, que la vente importée n'a pas à reprendre.
	 */
	private static function getEmail(\DOMXPath $xpath, string $party): ?string {

		return self::getString($xpath, $party.'/ram:URIUniversalCommunication/ram:URIID[@schemeID="EM"]');

	}

	private static function getBuyer(\DOMXPath $xpath): ?array {

		$buyer = '//ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty';

		if($xpath->query($buyer)->length === 0) {
			return NULL;
		}

		return [
			'name' => self::getString($xpath, $buyer.'/ram:Name'),
			'siren' => self::getSiren($xpath, $buyer),
			'siret' => self::getSiret($xpath, $buyer),
			'vatNumber' => self::getString($xpath, $buyer.'/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'),
			...self::getAddress($xpath, $buyer),
			'email' => self::getEmail($xpath, $buyer),
		];

	}

	/**
	 * Une entrée par ligne (BG-25) : `id` (BT-126), `reference` (BT-155), `name` (BT-153), `quantity`
	 * et `unitCode` (BT-129, BT-130), `amount` hors taxes (BT-131), `vatCode` et `vatRate` (BT-151,
	 * BT-152), `period` (BG-26, `getPeriod()`). Le montant garde le signe imprimé, sans le signe d'ensemble
	 * des avoirs : une facture peut porter une ligne négative, qu'aucun signe d'ensemble ne doit retourner.
	 */
	private static function getLines(\DOMXPath $xpath): array {

		$lines = [];

		foreach($xpath->query('//ram:IncludedSupplyChainTradeLineItem') as $node) {

			$quantity = $xpath->query('ram:SpecifiedLineTradeDelivery/ram:BilledQuantity', $node)->item(0);
			$rate = self::getNumber($xpath, 'ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent', $node);
			$amount = self::getNumber($xpath, 'ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount', $node);

			$lines[] = [
				'id' => self::getString($xpath, 'ram:AssociatedDocumentLineDocument/ram:LineID', $node),
				'reference' => self::getString($xpath, 'ram:SpecifiedTradeProduct/ram:SellerAssignedID', $node),
				'name' => self::getString($xpath, 'ram:SpecifiedTradeProduct/ram:Name', $node),
				'quantity' => self::getNumber($xpath, 'ram:SpecifiedLineTradeDelivery/ram:BilledQuantity', $node),
				'unitCode' => ($quantity === NULL or $quantity->getAttribute('unitCode') === '') ? NULL : $quantity->getAttribute('unitCode'),
				'amount' => ($amount === NULL) ? NULL : round($amount, 2),
				'vatCode' => self::getString($xpath, 'ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode', $node),
				'vatRate' => ($rate === NULL) ? NULL : round($rate, 2),
				'period' => self::getPeriod($xpath, 'ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod', $node),
			];

		}

		return $lines;

	}

	/**
	 * Une entrée par remise (BG-20) ou frais (BG-21) de l'en-tête : `amount` hors taxes, négatif pour une
	 * remise et positif pour des frais (BT-92, BT-99), `reason` (BT-97, BT-104, sinon leurs codes BT-98,
	 * BT-105) et `vatRate` (BT-96, BT-103), sans lequel la remise ne se ventile sur aucun taux.
	 */
	private static function getAllowances(\DOMXPath $xpath): array {

		$allowances = [];

		foreach($xpath->query('//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge') as $node) {

			$amount = self::getNumber($xpath, 'ram:ActualAmount', $node);

			if($amount === NULL) {
				continue;
			}

			$isCharge = (self::getString($xpath, 'ram:ChargeIndicator/udt:Indicator', $node) === 'true');
			$rate = self::getNumber($xpath, 'ram:CategoryTradeTax/ram:RateApplicablePercent', $node);

			$allowances[] = [
				'amount' => self::sign($amount, $isCharge ? 1 : -1),
				'reason' => self::getString($xpath, 'ram:Reason', $node) ?? self::getString($xpath, 'ram:ReasonCode', $node),
				'vatRate' => ($rate === NULL) ? NULL : round($rate, 2),
			];

		}

		return $allowances;

	}

	/** Une entrée par taux de l'en-tête (BG-23) : taux en pourcentage, base hors taxes, montant de TVA. */
	private static function getVatByRate(\DOMXPath $xpath, int $sign): ?array {

		$rates = [];

		foreach($xpath->query('//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax') as $node) {

			$rate = self::getNumber($xpath, 'ram:RateApplicablePercent', $node);
			$vat = self::getNumber($xpath, 'ram:CalculatedAmount', $node);

			if($rate === NULL or $vat === NULL) {
				continue;
			}

			$base = self::getNumber($xpath, 'ram:BasisAmount', $node);

			$rates[] = [
				'rate' => round($rate, 2),
				'base' => ($base === NULL) ? NULL : self::sign($base, $sign),
				'amount' => self::sign($vat, $sign),
			];

		}

		return ($rates === []) ? NULL : $rates;

	}

	/**
	 * La catégorie de l'en-tête (BT-118) qui rend la TVA due par l'acheteur, ou `NULL` : AE pour
	 * l'autoliquidation, K pour une livraison ou une prestation intracommunautaire. La catégorie est
	 * rendue et non un booléen, parce que l'acheteur n'autoliquide pas toujours sur K (`ReadLib::normalize()`).
	 * AE l'emporte quand l'en-tête porte les deux : l'acheteur autoliquide la part AE dans tous les cas.
	 * La ventilation par taux n'en garde rien.
	 */
	private static function getAutoLiquidation(\DOMXPath $xpath): ?string {

		$codes = self::getStrings($xpath, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode');

		foreach(['AE', 'K'] as $code) {
			if(in_array($code, $codes, TRUE)) {
				return $code;
			}
		}

		return NULL;

	}

	/**
	 * Une période de facturation (BG-14, BG-26) en `[début, fin]`, ou `NULL` quand une borne manque ou que la fin
	 * précède le début : une période qu'on ne sait pas borner ne dit rien de ce qui reste à venir. `readIssued()`,
	 * qui relit une facture émise telle quelle, garde les deux bornes lues, même vides.
	 */
	private static function getPeriod(\DOMXPath $xpath, string $period, ?\DOMNode $context = NULL): ?array {

		$startDate = self::getDate($xpath, $period.'/ram:StartDateTime/udt:DateTimeString', $context);
		$endDate = self::getDate($xpath, $period.'/ram:EndDateTime/udt:DateTimeString', $context);

		if($startDate === NULL or $endDate === NULL or $endDate < $startDate) {
			return NULL;
		}

		return [$startDate, $endDate];

	}

	// Un avoir peut déjà porter des montants négatifs : le signe se pose sur la valeur absolue
	private static function sign(float $amount, int $sign): float {
		return round(abs($amount) * $sign, 2);
	}

	/** Une date au format 102 (AAAAMMJJ), le seul que l'EN 16931 admette en CII. */
	private static function getDate(\DOMXPath $xpath, string $path, ?\DOMNode $context = NULL): ?string {

		$value = self::getString($xpath, $path, $context);

		if($value === NULL or preg_match('/^([0-9]{4})([0-9]{2})([0-9]{2})$/', $value, $match) !== 1) {
			return NULL;
		}

		return checkdate((int)$match[2], (int)$match[3], (int)$match[1]) ? $match[1].'-'.$match[2].'-'.$match[3] : NULL;

	}

	private static function getAmount(\DOMXPath $xpath, string $path): ?float {

		$amount = self::getNumber($xpath, $path);

		return ($amount === NULL) ? NULL : round($amount, 2);

	}

	private static function getNumber(\DOMXPath $xpath, string $path, ?\DOMNode $context = NULL): ?float {

		$value = self::getString($xpath, $path, $context);

		return is_numeric($value) ? (float)$value : NULL;

	}

	private static function getString(\DOMXPath $xpath, string $path, ?\DOMNode $context = NULL): ?string {

		$node = $xpath->query($path, $context)->item(0);

		if($node === NULL) {
			return NULL;
		}

		$value = trim($node->textContent);

		return ($value === '') ? NULL : $value;

	}

	private static function getStrings(\DOMXPath $xpath, string $path): array {

		$values = [];

		foreach($xpath->query($path) as $node) {

			$value = trim($node->textContent);

			if($value !== '') {
				$values[] = $value;
			}

		}

		return $values;

	}

}
?>
