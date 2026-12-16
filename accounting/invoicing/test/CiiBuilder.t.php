<?php
namespace invoicing;

/**
 * Le XML CII qu'embarque une facture Factur-X, CiiBuilderLib.
 *
 * Le PDF d'une facture ne devient un Factur-X que si son XML est un document EN 16931 valide :
 * un XML refusé par le logiciel du client vaudrait moins que pas de XML du tout. Ce qui se vérifie
 * ici, c'est donc d'abord la décision (getMissing(), une raison par donnée qui manque), puis ce
 * que le document dit d'une facture complète.
 *
 * La facture, ses ventes et la structure sont construites en mémoire, sans base : aucune ligne de
 * la copie de production n'est lue. La configuration de la structure est posée dans le mémo de
 * Structure::conf(), et sa configuration commerciale dans celui de
 * selling\ConfigurationLib::getByStructure(), tous deux indexés par id, sous un id qu'aucune
 * structure ne porte.
 *
 * Lancement : dev/test package=invoicing file=CiiBuilder
 */
class CiiBuilderTest extends \Test {

	private const STRUCTURE = 999999901;

	public function tearDown(): void {

		foreach(self::getMemos() as $property) {
			$configurations = $property->getValue();
			unset($configurations[self::STRUCTURE]);
			$property->setValue(NULL, $configurations);
		}

		parent::tearDown();

	}

	/**
	 * Les deux mémos où la configuration de la structure en mémoire se pose, celui de la structure et
	 * celui de la configuration commerciale.
	 */
	private static function getMemos(): array {

		return [
			\structure\Configuration::class => new \ReflectionProperty(\structure\ConfigurationLib::class, 'cachedByStructure'),
			\selling\Configuration::class => new \ReflectionProperty(\selling\ConfigurationLib::class, 'cachedByStructure'),
		];

	}

	/** Le cas courant : une facture HT à deux lignes, chez un client qui a une adresse. */
	public function testACompleteInvoiceIsBuilt(): void {

		$builder = new CiiBuilderLib($this->getStructure(), $this->getInvoice());

		$this->assertEquals([], $builder->getMissing(), 'rien ne manque');

		$xml = $this->parse($builder->build());

		$this->assertEquals('F2026-0042', $this->value($xml, '//rsm:ExchangedDocument/ram:ID'), 'BT-1 : le numéro de la facture');
		$this->assertEquals('380', $this->value($xml, '//rsm:ExchangedDocument/ram:TypeCode'), 'BT-3 : une facture');
		$this->assertEquals('urn:cen.eu:en16931:2017', $this->value($xml, '//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'), 'BT-24 : le profil EN 16931');
		$this->assertEquals(2, $xml->query('//ram:IncludedSupplyChainTradeLineItem')->length, 'une ligne par article');

		$this->assertEquals('16.00', $this->value($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxBasisTotalAmount'), 'BT-109');
		$this->assertEquals('0.88', $this->value($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount'), 'BT-110');
		$this->assertEquals('16.88', $this->value($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount'), 'BT-112');
		$this->assertEquals('16.88', $this->value($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'), 'BT-115 : rien de payé');
		$this->assertEquals(0, $xml->query('//ram:TotalPrepaidAmount')->length, 'BT-113 absent quand rien n\'est payé');

		$this->assertEquals('20261031', $this->value($xml, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'), 'BT-9 : l\'échéance');
		$this->assertEquals('20261001', $this->value($xml, '//ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString'), 'BT-72 : les ventes livrées le même jour');

	}

	/**
	 * Les adresses électroniques sont lues sur la facture d'abord, puis sur ce que la génération
	 * planifiée peut lire sans ouvrir la base de la structure : le client et la configuration.
	 */
	public function testElectronicAddressesFallBack(): void {

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $this->getInvoice())->build());

		$this->assertEquals('123456789_STD', $this->value($xml, '//ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID'), 'BT-34 : l\'adresse par défaut de la structure');
		$this->assertEquals('000000026', $this->value($xml, '//ram:BuyerTradeParty/ram:URIUniversalCommunication/ram:URIID'), 'BT-49 : l\'adresse du client');
		$this->assertEquals('0225', $this->value($xml, '//ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID/@schemeID'), 'BT-34-1 : une adresse enregistrée sans schéma part en 0225');

		// Le PDF imprime ce que le XML porte, schéma compris (Factur-X, principe n°4)
		$eInvoice = $this->getInvoice();
		$this->assertEquals('0225:123456789_STD', $eInvoice->getDocumentStructureElectronicAddress());
		$this->assertEquals('0225:000000026', $eInvoice->getDocumentCustomerElectronicAddress());

		$eInvoice = $this->getInvoice();
		$eInvoice['structureElectronicAddress'] = '123456789_FACTURES';
		$eInvoice['customerElectronicAddress'] = '000000026_ACHATS';

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals('123456789_FACTURES', $this->value($xml, '//ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID'), 'BT-34 : celle de la facture prime');
		$this->assertEquals('000000026_ACHATS', $this->value($xml, '//ram:BuyerTradeParty/ram:URIUniversalCommunication/ram:URIID'), 'BT-49 : celle de la facture prime');

		$eInvoice = $this->getInvoice();
		$eInvoice['customer']['electronicAddress'] = NULL;

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(['defaultElectronicAddress' => NULL]), $eInvoice)->build());

		$this->assertEquals(0, $xml->query('//ram:URIUniversalCommunication')->length, 'aucune adresse connue : aucune n\'est inventée');

	}

	/** Un particulier sans adresse : la facture reste un simple PDF. */
	public function testABuyerWithoutAddressIsMissing(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['customer']['invoiceStreet1'] = NULL;

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals(['buyer'], $builder->getMissing(), 'l\'adresse du client manque');
		$this->assertFalse($builder->isComplete(), 'la facture n\'est pas complète');

		try {
			$builder->build();
			$this->assertFail('une facture incomplète ne s\'écrit pas en CII');
		} catch(\UnsupportedException) {
			$this->assertPass();
		}

	}

	/** Le vendeur sans nom légal ni adresse ne peut pas être décrit (BT-27, BG-5). */
	public function testASellerWithoutLegalAddressIsMissing(): void {

		$builder = new CiiBuilderLib($this->getStructure(fields: ['legalStreet1' => NULL]), $this->getInvoice());

		$this->assertEquals(['seller'], $builder->getMissing(), 'l\'adresse légale manque');

	}

	/**
	 * Une TVA ventilée qui s'écarte d'un centime de base × taux (BR-S-09) : tout validateur
	 * refuserait le document, il ne s'écrit donc pas.
	 */
	public function testACentGapInVatIsMissing(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['vat'] = 0.89;
		$eInvoice['priceIncludingVat'] = 16.89;
		$eInvoice['netPriceIncludingVat'] = 16.89;
		$eInvoice['vatByRate'][0]['vat'] = 0.89;

		$this->assertEquals(['amounts'], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'la TVA ne vaut pas base × taux');

	}

	/**
	 * L'avoir d'un abonnement prend la taxe du cumul de la finale qu'il rectifie (`\pass\PassLib::getCreditNoteVat()`), à
	 * un centime au plus de base × taux : son document s'écrit à un centime, pas à deux. Un avoir ordinaire au même
	 * centime ne s'écrit pas.
	 */
	public function testAPassCreditNoteCentGap(): void {

		$getCreditNote = function(float $vat, bool $isPass): \selling\Invoice {

			$eInvoice = $this->getCreditNote();
			$eInvoice['vat'] = $vat;
			$eInvoice['priceIncludingVat'] = round(-16.0 + $vat, 2);
			$eInvoice['netPriceIncludingVat'] = $eInvoice['priceIncludingVat'];
			$eInvoice['vatByRate'][0]['vat'] = $vat;

			if($isPass) {
				$eInvoice['cSale']->first()->merge([
					'pass' => new \pass\Pass(['id' => 1]),
					'duplicateOf' => new \selling\Sale(['id' => 2]),
				]);
			}

			return $eInvoice;

		};

		$this->assertTrue($getCreditNote(-0.89, TRUE)->isPassCreditNote(), 'témoin : l\'avoir d\'un abonnement');
		$this->assertEquals([], new CiiBuilderLib($this->getStructure(), $getCreditNote(-0.89, TRUE))->getMissing(), 'l\'avoir d\'un abonnement, à un centime de base × taux');
		$this->assertEquals(['amounts'], new CiiBuilderLib($this->getStructure(), $getCreditNote(-0.90, TRUE))->getMissing(), 'l\'avoir d\'un abonnement, à deux centimes');
		$this->assertEquals(['amounts'], new CiiBuilderLib($this->getStructure(), $getCreditNote(-0.89, FALSE))->getMissing(), 'un avoir ordinaire, à un centime');

	}

	/** Une somme des lignes qui ne fait pas le total HT (BR-CO-10). */
	public function testLinesThatDoNotAddUpAreMissing(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['cSale']->first()['cItem']->first()['netPriceExcludingVat'] = 10.01;

		$this->assertEquals(['amounts'], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'les lignes ne font pas le HT');

	}

	/** Un montant à payer sans échéance (BR-CO-25). */
	public function testAPayableAmountWithoutDueDateIsMissing(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['dueDate'] = NULL;

		$this->assertEquals(['dueDate'], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'l\'échéance manque');

		$eInvoice['paymentStatus'] = \selling\Invoice::PAID;

		$this->assertEquals([], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'payée, la facture n\'a plus rien à payer');

	}

	/** Une facture payée sans échéance part en cadre B2, qui en exige une (BR-FR-CO-09, facture 38720 refusée par SUPER PDP le 26/10/2026). */
	public function testAPaidInvoiceWithoutDueDateIsDueOnItsPaymentDate(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['dueDate'] = NULL;
		$eInvoice['paymentStatus'] = \selling\Invoice::PAID;
		$eInvoice['paidAt'] = '2026-10-20';

		$this->assertEquals('B2', UblBuilderLib::getProcessType($eInvoice), 'cadre d\'une facture déjà payée');

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals(1, $xml->query('//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString[. = "20261020"]')->length, 'l\'échéance est la date de paiement');

		$eInvoice['dueDate'] = '2026-10-31';

		$this->assertEquals('2026-10-31', UblBuilderLib::getDueDate($eInvoice), 'une échéance saisie reste la sienne');

	}

	/** Une mention de BR-FR-05 vidée dans la configuration (facture 36436, refusée par SUPER PDP le 06/10/2026). */
	public function testAnEmptyMandatoryNoteIsMissing(): void {

		foreach(['invoiceCollection', 'invoiceLateFees', 'invoiceDiscount'] as $property) {

			$eStructure = $this->getStructure([$property => NULL]);

			$this->assertEquals(['notes'], new CiiBuilderLib($eStructure, $this->getInvoice())->getMissing(), $property.' vide, la note manque');

		}

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $this->getInvoice())->build());

		foreach(['PMD', 'PMT', 'AAB'] as $code) {
			$this->assertEquals(1, $xml->query('//ram:IncludedNote[ram:SubjectCode="'.$code.'"][ram:Content != ""]')->length, 'la note '.$code.' porte sa mention');
		}

	}

	/**
	 * « TVA exigible sur les encaissements » (BOI-TVA-SECT-80-10-20-30 § 310), que le PDF imprime pour un bien de
	 * l'activité annexe, part en note BT-22 sous le code ABL, « Information légale » de BR-FR-07. Pas sous TXD,
	 * qui est la mention d'assujetti unique (BR-FR-CO-14), ni en BT-8, que la norme française décrit comme le champ
	 * de l'option pour les débits (multi-activités, bout 7, B7-4).
	 */
	public function testCashChargeabilityIsALegalNote(): void {

		$query = '//ram:IncludedNote[ram:SubjectCode="ABL"]/ram:Content';

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $this->getInvoice())->build());

		$this->assertEquals(0, $xml->query($query)->length, 'sans la mention, aucune note ABL');

		$eInvoice = $this->getInvoice();
		$eInvoice['mentionCashChargeability'] = TRUE;

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals(1, $xml->query($query)->length, 'avec la mention, une note ABL');
		$this->assertEquals('TVA exigible sur les encaissements.', $xml->query($query)->item(0)?->textContent, 'qui dit ce que le PDF imprime');
		$this->assertEquals(0, $xml->query('//ram:IncludedNote[ram:SubjectCode="TXD"]')->length, 'et aucune note TXD');
		$this->assertEquals(0, $xml->query('//ram:DueDateTypeCode')->length, 'ni code de date d\'exigibilité (BT-8)');

	}

	/** Autoliquidation sans le numéro de TVA du client (BR-AE-02). */
	public function testReverseChargeWithoutVatNumberIsMissing(): void {

		$eInvoice = $this->getInvoice(vatCode: 'ae', vatRate: 0.0);

		$this->assertEquals(['vatNumber'], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'le numéro de TVA du client manque');

		$eInvoice['customer']['vatNumber'] = 'FR90000000026';

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals('AE', $this->value($xml, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode'), 'BT-118 : autoliquidation');
		$this->assertEquals('VATEX-EU-AE', $this->value($xml, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReasonCode'), 'BT-121');
		$this->assertEquals('FR90000000026', $this->value($xml, '//ram:BuyerTradeParty/ram:SpecifiedTaxRegistration/ram:ID'), 'BT-48');

	}

	/** Une structure non assujettie : catégorie E, franchise en base, identifiée par son SIREN. */
	public function testAStructureWithoutVat(): void {

		$eInvoice = $this->getInvoice(vatRate: 0.0);

		$xml = $this->parse(new CiiBuilderLib($this->getStructure(['hasVat' => FALSE, 'vatNumber' => NULL]), $eInvoice)->build());

		$this->assertEquals('E', $this->value($xml, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode'), 'BT-118 : exonéré');
		$this->assertEquals('VATEX-FR-FRANCHISE', $this->value($xml, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReasonCode'), 'BT-121 : franchise en base');
		$this->assertEquals('FC', $xml->query('//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID')->item(0)->getAttribute('schemeID'), 'BT-32 : identifiant fiscal du vendeur, à défaut de numéro de TVA');

	}

	/**
	 * Une facture finale payée déclare tout son TTC comme déjà payé, acomptes compris (BR-CO-16).
	 * Elle ne déclarait que les acomptes, avec un net à payer de 0, ce qui ne tombait pas juste :
	 * l'UBL envoyé à la plateforme agréée portait la même erreur.
	 */
	public function testAPaidFinalInvoiceWithDepositsDeclaresItsWholeTotal(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['paymentDepositAmount'] = 10.0;
		$eInvoice['netPriceIncludingVat'] = 6.88;

		$this->assertEquals([10.0, 6.88], UblBuilderLib::getPaymentAmounts($eInvoice), 'à payer : les acomptes déduits, le solde dû');

		$eInvoice['paymentStatus'] = \selling\Invoice::PAID;

		$this->assertEquals([16.88, 0.0], UblBuilderLib::getPaymentAmounts($eInvoice), 'payée : tout le TTC est déjà payé');

	}

	/**
	 * Ce que la facture a reçu avant son édition, dans les deux XML : cadre (BT-23), échéance (BT-9), montant payé
	 * (BT-113) et net à payer (BT-115), sur une facture sans acompte et sur une finale après 10 € d'acompte.
	 *
	 * Réglée en partie, remboursement déduit, elle reste en cadre 1 avec ce qu'elle a reçu en BT-113 : elle partait
	 * avec tout son TTC à payer (facture 71169). Réglée au-delà de son TTC, elle est payée (BR-FR-CO-09) : cadre 2 ou 4,
	 * BT-113 au TTC, BT-115 à 0, échéance à la date du paiement, et le surplus reste hors du XML ; elle partait en
	 * cadre 1 avec tout son TTC à payer (facture 72725, 60 € TTC et 70 € reçus). Remboursée au-delà de ce qu'elle a reçu,
	 * elle déclare un montant payé de 0, jamais négatif, et tout son TTC à payer. `paymentAmount` est la somme des
	 * règlements, remboursements déduits (`payment\PaymentTransactionLib::recalculate()`), posée ici telle quelle.
	 */
	public function testWhatThePaymentsLeaveToPay(): void {

		$scenes = [
			// scène => [acompte, statut, montant réglé, cadre, BT-9, BT-113, BT-115]
			'sans acompte, rien reçu' => [NULL, \selling\Invoice::NOT_PAID, NULL, 'B1', '2026-10-31', NULL, '16.88'],
			'sans acompte, réglée en partie' => [NULL, \selling\Invoice::PARTIAL_PAID, 10.0, 'B1', '2026-10-31', '10.00', '6.88'],
			'sans acompte, réglée puis remboursée en partie' => [NULL, \selling\Invoice::PARTIAL_PAID, 14.0, 'B1', '2026-10-31', '14.00', '2.88'],
			'sans acompte, remboursements supérieurs aux règlements' => [NULL, \selling\Invoice::PARTIAL_PAID, -5.0, 'B1', '2026-10-31', '0.00', '16.88'],
			'sans acompte, réglée au centime' => [NULL, \selling\Invoice::PAID, 16.88, 'B2', '2026-10-20', '16.88', '0.00'],
			'sans acompte, trop-perçue' => [NULL, \selling\Invoice::OVERPAID, 20.0, 'B2', '2026-10-20', '16.88', '0.00'],
			'finale, rien reçu' => [10.0, \selling\Invoice::NOT_PAID, NULL, 'B1', '2026-10-31', '10.00', '6.88'],
			'finale, réglée en partie' => [10.0, \selling\Invoice::PARTIAL_PAID, 4.0, 'B1', '2026-10-31', '14.00', '2.88'],
			'finale, réglée puis remboursée en partie' => [10.0, \selling\Invoice::PARTIAL_PAID, 5.0, 'B1', '2026-10-31', '15.00', '1.88'],
			'finale, réglée au centime' => [10.0, \selling\Invoice::PAID, 6.88, 'B4', '2026-10-20', '16.88', '0.00'],
			'finale, trop-perçue' => [10.0, \selling\Invoice::OVERPAID, 8.0, 'B4', '2026-10-20', '16.88', '0.00'],
		];

		foreach($scenes as $scene => [$depositAmount, $paymentStatus, $paymentAmount, $processType, $dueDate, $prepaidAmount, $payableAmount]) {

			$eInvoice = $this->getInvoice();
			$eInvoice['paymentStatus'] = $paymentStatus;
			$eInvoice['paymentAmount'] = $paymentAmount;
			$eInvoice['paidAt'] = ($paymentAmount === NULL) ? NULL : '2026-10-20';

			// Payée, la facture n'a pas d'échéance saisie : BT-9 vient de son paiement
			if(in_array($paymentStatus, [\selling\Invoice::PAID, \selling\Invoice::OVERPAID], TRUE)) {
				$eInvoice['dueDate'] = NULL;
			}

			if($depositAmount !== NULL) {
				// Un id qu'aucune facture ne porte : la lecture des acomptes pour BG-3 ne rend rien
				$eInvoice['id'] = 999999901;
				$eInvoice['deposits'] = [999999902];
				$eInvoice['paymentDepositAmount'] = $depositAmount;
				$eInvoice['netPriceIncludingVat'] = round($eInvoice['priceIncludingVat'] - $depositAmount, 2);
			}

			$this->assertEquals([], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), $scene.', rien ne manque au CII');

			$cii = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

			$this->assertEquals($processType, $this->value($cii, '//ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID'), $scene.', CII, BT-23');
			$this->assertEquals(str_replace('-', '', $dueDate), $this->value($cii, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'), $scene.', CII, BT-9');
			$this->assertEquals($prepaidAmount, $this->value($cii, '//ram:TotalPrepaidAmount'), $scene.', CII, BT-113');
			$this->assertEquals($payableAmount, $this->value($cii, '//ram:DuePayableAmount'), $scene.', CII, BT-115');

			$ubl = $this->buildUbl($eInvoice);

			$this->assertEquals($processType, $this->value($ubl, '//cbc:ProfileID'), $scene.', UBL, BT-23');
			$this->assertEquals($dueDate, $this->value($ubl, '//cbc:DueDate'), $scene.', UBL, BT-9');
			// L'UBL écrit ses montants sans zéro final (10 pour 10.00) : ils se comparent en nombre
			$this->assertEquals(($prepaidAmount === NULL) ? NULL : (float)$prepaidAmount, $this->amount($ubl, '//cac:LegalMonetaryTotal/cbc:PrepaidAmount'), $scene.', UBL, BT-113');
			$this->assertEquals((float)$payableAmount, $this->amount($ubl, '//cac:LegalMonetaryTotal/cbc:PayableAmount'), $scene.', UBL, BT-115');

		}

	}

	/**
	 * BT-8 en CII suit UNTDID 2475, et l'UBL UNTDID 2005. Les deux XML lisent la décision prise à
	 * l'émission de la facture (`selling\InvoiceLib::isDebitsOptionMentioned()`), et non l'option
	 * déclarée : la configuration de la structure, qui coche l'option, ne change rien au document.
	 */
	public function testDebitOptionCode(): void {

		$this->assertEquals('5', CiiBuilderLib::getDebitOptionCode(TRUE), 'option pour les débits : 5');
		$this->assertEquals(NULL, CiiBuilderLib::getDebitOptionCode(FALSE), 'sans option : pas de BT-8');

		$eStructure = $this->getStructure(['vatChargeability' => \structure\Configuration::DEBIT, 'vatDebitsOption' => TRUE]);

		foreach([
			'biens seuls au régime général, sans l\'option' => [FALSE, NULL, FALSE, NULL, NULL],
			'biens seuls au régime général, avec l\'option' => [TRUE, NULL, FALSE, '3', '5'],
			'services au régime simplifié agricole, avec l\'option' => [TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE, '3', '5'],
			'biens seuls au régime simplifié agricole, avec l\'option' => [TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, FALSE, NULL, NULL],
		] as $label => [$vatDebitsOption, $vatSystem, $hasService, $ubl, $cii]) {

			$eInvoice = $this->getInvoice();
			$eInvoice['mentionDebitsOption'] = \selling\InvoiceLib::isDebitsOptionMentioned($vatDebitsOption, $vatSystem, $hasService);

			$xml = $this->parse(new CiiBuilderLib($eStructure, $eInvoice)->build());
			$codes = array_map(fn(\DOMNode $node) => $node->textContent, iterator_to_array($xml->query('//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:DueDateTypeCode')));

			$this->assertEquals($cii === NULL ? [] : [$cii], $codes, $label.' : BT-8 en CII, une fois par ventilation');
			$this->assertEquals($ubl, $this->value($this->buildUbl($eInvoice), '//cac:InvoicePeriod/cbc:DescriptionCode'), $label.' : BT-8 en UBL');

		}

	}

	/**
	 * Un prix pro saisi toutes taxes comprises s'enregistre hors taxes à 4 décimales : 3,00 € TTC à 5,5 % font
	 * 2,8436 € HT, et 7 kg font 19,91 € HT et 21,01 € TTC. Le prix net (BT-146) est celui du PDF, 2,8436 €, en CII
	 * comme en UBL : déduit du montant de la ligne, il vaudrait 2,84 € au centime et 2,8443 € à 4 décimales.
	 */
	public function testAFourDecimalUnitPriceIsWritten(): void {

		$eInvoice = $this->getFourDecimalInvoice();

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals([], $builder->getMissing(), 'rien ne manque');

		$xml = $this->parse($builder->build());

		$this->assertEquals('2.8436', $this->value($xml, '//ram:NetPriceProductTradePrice/ram:ChargeAmount'), 'CII, BT-146 : le prix enregistré');
		$this->assertEquals('19.91', $this->value($xml, '//ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'), 'CII, BT-131 : le montant de la ligne');
		$this->assertEquals('21.01', $this->value($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount'), 'CII, BT-112');

		$xml = $this->buildUbl($eInvoice);

		$this->assertEquals('2.8436', $this->value($xml, '//cac:InvoiceLine/cac:Price/cbc:PriceAmount'), 'UBL, BT-146 : le prix enregistré');
		$this->assertEquals('19.91', $this->value($xml, '//cac:InvoiceLine/cbc:LineExtensionAmount'), 'UBL, BT-131 : le montant de la ligne');

	}

	/**
	 * Une remise de 10 % sur la vente porte la ligne de 19,91 € à 17,92 € HT : le prix enregistré ne la redonne
	 * plus, et le prix net se déduit du montant, 17,92 € sur 7 kg, en CII comme en UBL.
	 */
	public function testADiscountedUnitPriceIsDeducedFromTheLine(): void {

		$eInvoice = $this->getFourDecimalInvoice();

		$eInvoice['cSale']->first()['cItem']->first()['netPriceExcludingVat'] = 17.92;

		$eInvoice['priceExcludingVat'] = 17.92;
		$eInvoice['vat'] = 0.99;
		$eInvoice['priceIncludingVat'] = 18.91;
		$eInvoice['netPriceIncludingVat'] = 18.91;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 17.92, 'vat' => 0.99]];

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals([], $builder->getMissing(), 'rien ne manque');

		$xml = $this->parse($builder->build());

		$this->assertEquals('2.5600', $this->value($xml, '//ram:NetPriceProductTradePrice/ram:ChargeAmount'), 'CII, BT-146 : déduit du montant remisé, écrit à 4 décimales');

		$xml = $this->buildUbl($eInvoice);

		$this->assertEquals('2.56', $this->value($xml, '//cac:InvoiceLine/cac:Price/cbc:PriceAmount'), 'UBL, BT-146 : déduit du montant remisé');

	}

	/**
	 * Un prix barré écrit sa remise au centime (BT-147) : le prix net doit valoir le prix brut moins cette remise, et
	 * se déduit donc du montant de la ligne. 3,16 € barrés, 2,528 € pratiqués sur 10 kg font 25,28 € HT : prix net
	 * 2,53 €, brut 3,16 €, et non 2,528 €, que 3,16 - 0,63 ne redonnerait pas.
	 */
	public function testADiscountedLineKeepsItsGrossPriceConsistent(): void {

		$eInvoice = $this->getFourDecimalInvoice();

		$eItem = $eInvoice['cSale']->first()['cItem']->first();
		$eItem['number'] = 10.0;
		$eItem['unitPrice'] = 2.528;
		$eItem['unitPriceInitial'] = 3.16;
		$eItem['netPriceExcludingVat'] = 25.28;

		$eInvoice['priceExcludingVat'] = 25.28;
		$eInvoice['vat'] = 1.39;
		$eInvoice['priceIncludingVat'] = 26.67;
		$eInvoice['netPriceIncludingVat'] = 26.67;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 25.28, 'vat' => 1.39]];

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals([], $builder->getMissing(), 'rien ne manque');

		$xml = $this->parse($builder->build());

		$this->assertEquals('2.5300', $this->value($xml, '//ram:NetPriceProductTradePrice/ram:ChargeAmount'), 'CII, BT-146 : déduit du montant');
		$this->assertEquals('3.1600', $this->value($xml, '//ram:GrossPriceProductTradePrice/ram:ChargeAmount'), 'CII, BT-148 : le prix barré');

		$xml = $this->buildUbl($eInvoice);

		$this->assertEquals('2.53', $this->value($xml, '//cac:InvoiceLine/cac:Price/cbc:PriceAmount'), 'UBL, BT-146 : déduit du montant');

	}

	/**
	 * Un prix barré enregistré à 4 décimales sur une vente HT, 2,8475 €, pour 2,50 € pratiqués sur 10 kg. La remise
	 * s'écrit au centime, 0,35 €, et le prix brut doit s'écrire au centime lui aussi : 2,85 € - 0,35 € redonnent
	 * 2,50 €, et 2,8475 € - 0,35 € donneraient 2,4975 € (PEPPOL-EN16931-R046).
	 */
	public function testAFourDecimalGrossPriceMinusItsAllowanceGivesTheNetPrice(): void {

		$eInvoice = $this->getFourDecimalInvoice();

		$eItem = $eInvoice['cSale']->first()['cItem']->first();
		$eItem['number'] = 10.0;
		$eItem['unitPrice'] = 2.50;
		$eItem['unitPriceInitial'] = 2.8475;
		$eItem['netPriceExcludingVat'] = 25.0;

		$eInvoice['priceExcludingVat'] = 25.0;
		$eInvoice['vat'] = 1.38;
		$eInvoice['priceIncludingVat'] = 26.38;
		$eInvoice['netPriceIncludingVat'] = 26.38;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 25.0, 'vat' => 1.38]];

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals([], $builder->getMissing(), 'rien ne manque');

		$xml = $this->parse($builder->build());

		$gross = (float)$this->value($xml, '//ram:GrossPriceProductTradePrice/ram:ChargeAmount');
		$allowance = (float)$this->value($xml, '//ram:GrossPriceProductTradePrice/ram:AppliedTradeAllowanceCharge/ram:ActualAmount');
		$net = (float)$this->value($xml, '//ram:NetPriceProductTradePrice/ram:ChargeAmount');

		$this->assertEquals(2.85, $gross, 'CII, BT-148 : le prix barré au centime');
		$this->assertEquals(round($net, 4), round($gross - $allowance, 4), 'CII : le prix brut moins la remise redonne le prix net');

		$xml = $this->buildUbl($eInvoice);

		$gross = (float)$this->value($xml, '//cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount');
		$allowance = (float)$this->value($xml, '//cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount');
		$net = (float)$this->value($xml, '//cac:InvoiceLine/cac:Price/cbc:PriceAmount');

		$this->assertEquals(2.85, $gross, 'UBL, BT-148 : le prix barré au centime');
		$this->assertEquals(round($net, 4), round($gross - $allowance, 4), 'UBL, R046 : le prix brut moins la remise redonne le prix net');

	}

	/**
	 * Une remise de 10 % sur la vente arrondit son total une fois : 1,7 kg à 3,50 € et 2,5 kg à 2,50 €
	 * font 12,20 €, remisés 10,98 €, quand les lignes remisées, 5,355 € et 5,625 €, arrondies une à une,
	 * font 10,99 € (BR-CO-10). Le centime d'écart se retire d'une ligne, et les deux documents partent.
	 */
	public function testADiscountedSaleRoundsItsLinesToItsTotal(): void {

		$eInvoice = $this->getDiscountedInvoice();

		$this->assertEquals(10.98, array_sum(UblBuilderLib::getLineAmounts($eInvoice)), 'les lignes font le total HT de la vente');

		$builder = new CiiBuilderLib($this->getStructure(), $eInvoice);

		$this->assertEquals([], $builder->getMissing(), 'le Factur-X s\'écrit');

		$xml = $this->parse($builder->build());

		$amounts = [];
		foreach($xml->query('//ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount') as $node) {
			$amounts[] = (float)$node->textContent;
		}

		$this->assertEquals(10.98, round(array_sum($amounts), 2), 'CII, BT-131 : la somme des lignes fait BT-106');

		$xml = $this->buildUbl($eInvoice);

		$amounts = [];
		foreach($xml->query('//cac:InvoiceLine/cbc:LineExtensionAmount') as $node) {
			$amounts[] = (float)$node->textContent;
		}

		$this->assertEquals(10.98, round(array_sum($amounts), 2), 'UBL, BT-131 : la somme des lignes fait BT-106');
		$this->assertEquals('10.98', $this->value($xml, '//cac:LegalMonetaryTotal/cbc:LineExtensionAmount'), 'UBL, BT-106');

	}

	/** Un écart que l'arrondi des lignes n'explique pas ne se répartit pas : la facture est fausse. */
	public function testAGapBeyondRoundingIsNotSpread(): void {

		$eInvoice = $this->getDiscountedInvoice();
		$eInvoice['cSale']->first()['cItem']->first()['netPriceExcludingVat'] = 5.375;

		$this->assertEquals(11.01, array_sum(UblBuilderLib::getLineAmounts($eInvoice)), 'chaque ligne garde son arrondi');
		$this->assertEquals(['amounts'], new CiiBuilderLib($this->getStructure(), $eInvoice)->getMissing(), 'les lignes ne font pas le HT');

	}

	private function getDiscountedInvoice(): \selling\Invoice {

		$eInvoice = $this->getInvoice();

		foreach([11 => [1.7, 3.5, 5.355], 12 => [2.5, 2.5, 5.625]] as $itemId => [$number, $unitPrice, $netPrice]) {
			$eItem = $eInvoice['cSale']->first()['cItem'][$itemId];
			$eItem['number'] = $number;
			$eItem['unitPrice'] = $unitPrice;
			$eItem['netPriceExcludingVat'] = $netPrice;
		}

		$eInvoice['priceExcludingVat'] = 10.98;
		$eInvoice['vat'] = 0.60;
		$eInvoice['priceIncludingVat'] = 11.58;
		$eInvoice['netPriceIncludingVat'] = 11.58;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 10.98, 'vat' => 0.60]];

		return $eInvoice;

	}

	/** 7 kg à 3,00 € TTC saisis en prix pro, 5,5 % : une seule ligne, 19,91 € HT, 21,01 € TTC. */
	private function getFourDecimalInvoice(): \selling\Invoice {

		$eInvoice = $this->getInvoice();

		$cItem = $eInvoice['cSale']->first()['cItem'];
		$cItem->offsetUnset(12);

		$eItem = $cItem->first();
		$eItem['number'] = 7.0;
		$eItem['unitPrice'] = excluding_from_including(3.0, 5.5, precision: 4);
		$eItem['netPriceExcludingVat'] = 19.91;

		$this->assertEquals(2.8436, $eItem['unitPrice'], 'le hors taxes enregistré pour 3,00 € TTC à 5,5 %');

		$eInvoice['priceExcludingVat'] = 19.91;
		$eInvoice['vat'] = 1.10;
		$eInvoice['priceIncludingVat'] = 21.01;
		$eInvoice['netPriceIncludingVat'] = 21.01;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 19.91, 'vat' => 1.10]];

		return $eInvoice;

	}

	/** Un article gratuit à quantité négative ne s'écrit jamais « -0 », que xs:decimal refuse. */
	public function testNoNegativeZero(): void {

		$eInvoice = $this->getInvoice();

		$eItem = $eInvoice['cSale']->first()['cItem']->first();
		$eItem['number'] = -2.0;
		$eItem['unitPrice'] = 0.0;
		$eItem['netPriceExcludingVat'] = 0.0;

		$eInvoice['priceExcludingVat'] = 6.0;
		$eInvoice['vat'] = 0.33;
		$eInvoice['priceIncludingVat'] = 6.33;
		$eInvoice['netPriceIncludingVat'] = 6.33;
		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => 6.0, 'vat' => 0.33]];

		$xml = new CiiBuilderLib($this->getStructure(), $eInvoice)->build();

		$this->assertEquals(0, preg_match('/>-0(\.0+)?</', $xml), 'aucun « -0 » dans le document');

	}

	/**
	 * Le moyen de paiement (BG-16, BT-81) suit le mode des règlements de la facture, dans les deux
	 * documents. Un virement n'en porte pas : BR-61 exigerait l'IBAN du vendeur (BT-84), que OTF ne
	 * connaît pas. Un effet non plus : 60 et 70 désignent deux titres que le mode ne distingue pas.
	 */
	public function testPaymentMeansFollowsThePayments(): void {

		$cases = [
			'carte en ligne' => [[\payment\MethodLib::ONLINE_CARD, \payment\Payment::PAID], '68'],
			'carte' => [[\payment\MethodLib::CARD, \payment\Payment::PAID], '48'],
			'carte SumUp' => [[\payment\MethodLib::SUMUP_CARD, \payment\Payment::PAID], '48'],
			'espèces' => [[\payment\MethodLib::CASH, \payment\Payment::PAID], '10'],
			'chèque' => [[\payment\MethodLib::CHECK, \payment\Payment::PAID], '20'],
			'prélèvement' => [[\payment\MethodLib::DIRECT_DEBIT, \payment\Payment::NOT_PAID], '49'],
			'effet de commerce' => [[\payment\MethodLib::BILL_EXCHANGE, \payment\Payment::PAID], NULL],
			'virement' => [[\payment\MethodLib::TRANSFER, \payment\Payment::NOT_PAID], NULL],
			'cagnotte' => [[\payment\MethodLib::WALLET, \payment\Payment::PAID], NULL],
			'mode personnel' => [[NULL, \payment\Payment::PAID], NULL],
			'aucun règlement' => [[], NULL],
			'deux règlements par carte' => [[\payment\MethodLib::CARD, \payment\Payment::PAID, \payment\MethodLib::SUMUP_CARD, \payment\Payment::PAID], '48'],
			'modes mêlés' => [[\payment\MethodLib::CARD, \payment\Payment::PAID, \payment\MethodLib::CHECK, \payment\Payment::PAID], NULL],
			'un échec ne compte pas' => [[\payment\MethodLib::ONLINE_CARD, \payment\Payment::FAILED, \payment\MethodLib::CHECK, \payment\Payment::PAID], '20'],
		];

		foreach($cases as $label => [$payments, $code]) {

			$eInvoice = $this->getInvoice();
			$eInvoice['cPayment'] = $this->getPayments($payments);

			$cii = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

			$this->assertEquals($code, $this->value($cii, '//ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'), $label.' : BT-81 en CII');
			$this->assertEquals($code === NULL ? 0 : 1, $cii->query('//ram:SpecifiedTradeSettlementPaymentMeans')->length, $label.' : un BG-16 au plus en CII');

			$ubl = $this->buildUbl($eInvoice);

			$this->assertEquals($code, $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentMeansCode'), $label.' : BT-81 en UBL');
			$this->assertEquals($code === NULL ? 0 : 1, $ubl->query('/*/cac:PaymentMeans')->length, $label.' : un BG-16 au plus en UBL');

		}

	}

	/** Le code écrit est celui que la réception lit : le Factur-X fait l'aller-retour. */
	public function testPaymentMeansIsReadBack(): void {

		$eInvoice = $this->getInvoice();
		$eInvoice['cPayment'] = $this->getPayments([\payment\MethodLib::ONLINE_CARD, \payment\Payment::PAID]);

		$reading = CiiReadLib::read(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals('68', $reading['paymentMeans'], 'le code relu');
		$this->assertEquals(\payment\MethodLib::ONLINE_CARD, InvoicingSetting::PAYMENT_MEANS_METHODS[$reading['paymentMeans']], 'le mode que la table lui associe');

	}

	/** Un avoir remboursé par Stripe porte son moyen, en UBL dans le document CreditNote comme en CII. */
	public function testACreditNoteCarriesItsPaymentMeans(): void {

		$eInvoice = $this->getCreditNote();
		$eInvoice['cPayment'] = $this->getPayments([\payment\MethodLib::ONLINE_CARD, \payment\Payment::PAID]);

		$ubl = $this->buildUbl($eInvoice);

		$this->assertEquals('381', $this->value($ubl, '/*/cbc:CreditNoteTypeCode'), 'un avoir');
		$this->assertEquals('68', $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentMeansCode'), 'BT-81 dans le CreditNote');

		$cii = $this->parse(new CiiBuilderLib($this->getStructure(), $eInvoice)->build());

		$this->assertEquals('381', $this->value($cii, '//rsm:ExchangedDocument/ram:TypeCode'), 'un avoir en CII');
		$this->assertEquals('68', $this->value($cii, '//ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode'), 'BT-81 dans l\'avoir CII');

	}

	/**
	 * Un avoir en UBL porte son échéance (BT-9) dans BG-16, en cac:PaymentMeans/cbc:PaymentDueDate :
	 * UBL 2.1 refuse cbc:DueDate dans un CreditNote, et UBL-CR-412 refuse PaymentDueDate dans un Invoice.
	 * BG-16 exige son code (BR-49) : sans moyen à dire, l'avoir prend le code 1 d'UNTDID 4461, « Instrument
	 * not defined » (décidé le 2026-11-30).
	 */
	public function testACreditNoteCarriesItsDueDate(): void {

		$cases = [
			'par carte, avec échéance' => [[\payment\MethodLib::CARD, \payment\Payment::NOT_PAID], '2026-10-31', \selling\Invoice::NOT_PAID, '48', '2026-10-31'],
			'payé par carte, sans échéance' => [[\payment\MethodLib::CARD, \payment\Payment::PAID], NULL, \selling\Invoice::PAID, '48', '2026-10-20'],
			'par virement, avec échéance' => [[\payment\MethodLib::TRANSFER, \payment\Payment::NOT_PAID], '2026-10-31', \selling\Invoice::NOT_PAID, '1', '2026-10-31'],
			'payé par un mode personnel, sans échéance' => [[NULL, \payment\Payment::PAID], NULL, \selling\Invoice::PAID, '1', '2026-10-20'],
			'modes mêlés, avec échéance' => [[\payment\MethodLib::CARD, \payment\Payment::PAID, \payment\MethodLib::CHECK, \payment\Payment::PAID], '2026-10-31', \selling\Invoice::NOT_PAID, '1', '2026-10-31'],
			'sans règlement, avec échéance' => [[], '2026-10-31', \selling\Invoice::NOT_PAID, '1', '2026-10-31'],
			'sans règlement ni échéance' => [[], NULL, \selling\Invoice::NOT_PAID, NULL, NULL],
			'par carte, sans échéance' => [[\payment\MethodLib::CARD, \payment\Payment::NOT_PAID], NULL, \selling\Invoice::NOT_PAID, '48', NULL],
		];

		foreach($cases as $label => [$payments, $dueDate, $paymentStatus, $code, $expectedDueDate]) {

			$eInvoice = $this->getCreditNote();
			$eInvoice['cPayment'] = $this->getPayments($payments);
			$eInvoice['dueDate'] = $dueDate;
			$eInvoice['paymentStatus'] = $paymentStatus;
			$eInvoice['paidAt'] = ($paymentStatus === \selling\Invoice::PAID) ? '2026-10-20' : NULL;

			$ubl = $this->buildUbl($eInvoice);

			$this->assertEquals('381', $this->value($ubl, '/*/cbc:CreditNoteTypeCode'), $label.' : un avoir');
			$this->assertEquals($code, $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentMeansCode'), $label.' : BT-81');
			$this->assertEquals($expectedDueDate, $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentDueDate'), $label.' : BT-9 dans BG-16');
			$this->assertEquals($code === NULL ? 0 : 1, $ubl->query('/*/cac:PaymentMeans')->length, $label.' : un seul BG-16, aucun sans code');
			$this->assertEquals(0, $ubl->query('/*/cbc:DueDate')->length, $label.' : aucun cbc:DueDate dans un CreditNote');

		}

	}

	/**
	 * Une facture porte son échéance en cbc:DueDate, jamais dans BG-16 (UBL-CR-412), et sans échéance elle
	 * n'écrit pas un cbc:DueDate vide, que le schéma refuse. Son moyen de paiement ne change pas : un virement
	 * reste sans BG-16 (arbitrage du 17/11/2026).
	 */
	public function testAnInvoiceCarriesItsDueDateInItsHeader(): void {

		$cases = [
			'par carte, avec échéance' => [[\payment\MethodLib::CARD, \payment\Payment::NOT_PAID], '2026-10-31', '48', '2026-10-31'],
			'par virement, avec échéance' => [[\payment\MethodLib::TRANSFER, \payment\Payment::NOT_PAID], '2026-10-31', NULL, '2026-10-31'],
			'sans règlement, avec échéance' => [[], '2026-10-31', NULL, '2026-10-31'],
			'sans règlement ni échéance' => [[], NULL, NULL, NULL],
		];

		foreach($cases as $label => [$payments, $dueDate, $code, $expectedDueDate]) {

			$eInvoice = $this->getInvoice();
			$eInvoice['cPayment'] = $this->getPayments($payments);
			$eInvoice['dueDate'] = $dueDate;

			$ubl = $this->buildUbl($eInvoice);

			$this->assertEquals('380', $this->value($ubl, '/*/cbc:InvoiceTypeCode'), $label.' : une facture');
			$this->assertEquals($expectedDueDate, $this->value($ubl, '/*/cbc:DueDate'), $label.' : BT-9 en tête');
			$this->assertEquals($expectedDueDate === NULL ? 0 : 1, $ubl->query('/*/cbc:DueDate')->length, $label.' : aucun cbc:DueDate vide');
			$this->assertEquals($code, $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentMeansCode'), $label.' : BT-81 inchangé');
			$this->assertEquals(0, $ubl->query('/*/cac:PaymentMeans/cbc:PaymentDueDate')->length, $label.' : aucune PaymentDueDate dans un Invoice');

		}

	}

	/** La facture de getInvoice() en avoir, sans facture corrigée, que seule la base saurait trouver. */
	private function getCreditNote(): \selling\Invoice {

		$eInvoice = $this->getInvoice();

		foreach(['priceExcludingVat', 'vat', 'priceIncludingVat', 'netPriceIncludingVat'] as $property) {
			$eInvoice[$property] = -$eInvoice[$property];
		}

		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => -16.0, 'vat' => -0.88]];

		// Aucune vente ni acompte corrigé : l'avoir ne cite pas de facture corrigée, que seule la base saurait trouver
		$eInvoice['sales'] = [];
		$eInvoice['creditNoteOf'] = new \selling\Invoice();

		foreach($eInvoice['cSale']->first()['cItem'] as $eItem) {
			$eItem['number'] = -$eItem['number'];
			$eItem['netPriceExcludingVat'] = -$eItem['netPriceExcludingVat'];
		}

		return $eInvoice;

	}

	/**
	 * Des règlements en mémoire, par paires mode et état. Un mode à NULL est un mode que la structure
	 * a créé elle-même, sans équivalent dans le produit.
	 */
	private function getPayments(array $payments): \Collection {

		$cPayment = new \Collection();

		foreach(array_chunk($payments, 2) as $index => [$fqn, $status]) {
			$cPayment[$index + 1] = new \payment\Payment([
				'id' => $index + 1,
				'status' => $status,
				'method' => new \payment\Method(['id' => $index + 1, 'fqn' => $fqn]),
			]);
		}

		return $cPayment;

	}

	private function getStructure(array $configuration = [], array $fields = []): \structure\Structure {

		$eStructure = new \structure\Structure($fields + [
			'id' => self::STRUCTURE,
			'siret' => '12345678900012',
			'name' => 'Les Jardins du Coteau',
			'legalName' => 'EARL du Coteau',
			'legalStreet1' => '1 chemin du Coteau',
			'legalStreet2' => NULL,
			'legalPostcode' => '26400',
			'legalCity' => 'Crest',
			'legalCountry' => new \user\Country(['id' => 1, 'code' => 'FR']),
		]);

		$configuration += [
			'hasVat' => TRUE,
			'vatNumber' => 'FR11123456789',
			'vatChargeability' => \structure\Configuration::CASH,
			'vatDebitsOption' => FALSE,
			'documentItemDetails' => new \Set(0),
			'defaultElectronicAddress' => '123456789_STD',
			'invoiceLateFees' => 'Pénalités de retard au taux légal',
			'invoiceCollection' => 'Indemnité forfaitaire de 40 € pour frais de recouvrement',
			'invoiceDiscount' => 'Pas d\'escompte',
			'organicCertifier' => NULL,
		];

		$propertiesSelling = \selling\Configuration::model()->getProperties();

		foreach(self::getMemos() as $class => $property) {

			$values = ($class === \selling\Configuration::class) ?
				array_intersect_key($configuration, array_flip($propertiesSelling)) :
				array_diff_key($configuration, array_flip($propertiesSelling));

			$configurations = $property->getValue();
			$configurations[self::STRUCTURE] = new $class($values + [
				'structure' => $eStructure,
			]);
			$property->setValue(NULL, $configurations);

		}

		return $eStructure;

	}

	/**
	 * 4 × 2,50 € et 3 × 2,00 € HT au même taux, livrés le même jour : 16,00 € HT, 16,88 € TTC à 5,5 %.
	 */
	private function getInvoice(string $vatCode = 's', float $vatRate = 5.5): \selling\Invoice {

		$eSale = new \selling\Sale([
			'id' => 1,
			'taxes' => \selling\Sale::EXCLUDING,
			'deliveredAt' => '2026-10-01',
			'pass' => new \pass\Pass(),
			'duplicateOf' => new \selling\Sale(),
		]);

		$items = [];

		foreach([[11, 'Carottes', 4.0, 2.5], [12, 'Poireaux', 3.0, 2.0]] as [$id, $name, $number, $unitPrice]) {

			$items[$id] = new \selling\Item([
				'id' => $id,
				'sale' => $eSale,
				'name' => $name,
				'reference' => NULL,
				'organic' => \selling\Item::NO,
				'unit' => new \product\Unit(['id' => 1, 'fqn' => 'kg']),
				'number' => $number,
				'packaging' => NULL,
				'unitPrice' => $unitPrice,
				'unitPriceInitial' => NULL,
				'netPriceExcludingVat' => $number * $unitPrice,
				'vatRate' => $vatRate,
				'vatCode' => $vatCode,
			]);

		}

		$eSale['cItem'] = new \Collection($items);

		$vat = round(16.0 * $vatRate / 100, 2);

		return new \selling\Invoice([
			'id' => 1,
			'number' => 'F2026-0042',
			'date' => '2026-10-01',
			'dueDate' => '2026-10-31',
			'paidAt' => NULL,
			'structure' => new \structure\Structure(['id' => self::STRUCTURE]),
			'customer' => new \selling\Customer([
				'id' => 1,
				'name' => 'Épicerie du Marché',
				'legalName' => NULL,
				'siret' => '00000002600013',
				'vatNumber' => NULL,
				'electronicAddress' => '000000026',
				'invoiceStreet1' => '3 place du Marché',
				'invoiceStreet2' => NULL,
				'invoicePostcode' => '26400',
				'invoiceCity' => 'Crest',
				'invoiceCountry' => new \user\Country(['id' => 1, 'code' => 'FR']),
				'deliveryStreet1' => NULL,
				'deliveryStreet2' => NULL,
				'deliveryPostcode' => NULL,
				'deliveryCity' => NULL,
				'deliveryCountry' => new \user\Country(),
			]),
			'customerElectronicAddress' => NULL,
			'structureElectronicAddress' => NULL,
			'profile' => \selling\Invoice::FINAL,
			'nature' => \selling\Invoice::GOOD,
			'taxes' => \selling\Invoice::EXCLUDING,
			'paymentStatus' => \selling\Invoice::NOT_PAID,
			'paymentDepositAmount' => NULL,
			'paymentAmount' => NULL,
			'deposits' => [],
			'organic' => FALSE,
			'conversion' => FALSE,
			'mentionCashChargeability' => FALSE,
			'mentionDebitsOption' => FALSE,
			'priceExcludingVat' => 16.0,
			'vat' => $vat,
			'priceIncludingVat' => 16.0 + $vat,
			'netPriceIncludingVat' => 16.0 + $vat,
			'vatByRate' => [['vatRate' => $vatRate, 'amount' => 16.0, 'vat' => $vat]],
			'cSale' => new \Collection([1 => $eSale]),
			'cPayment' => new \Collection(),
		]);

	}

	private function parse(string $xml): \DOMXPath {

		$document = new \DOMDocument();
		$this->assertTrue($document->loadXML($xml), 'le document est un XML bien formé');

		$xpath = new \DOMXPath($document);
		$xpath->registerNamespace('rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
		$xpath->registerNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
		$xpath->registerNamespace('udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100');

		return $xpath;

	}

	/** Un UBL ne part que vers la plateforme du client, dont il faut l'adresse électronique. */
	private function buildUbl(\selling\Invoice $eInvoice): \DOMXPath {

		$eInvoice['customerElectronicAddress'] = '000000026_ACHATS';

		$xml = new UblBuilderLib($this->getStructure(), $eInvoice)->build();

		$document = new \DOMDocument();
		$this->assertTrue($document->loadXML($xml), 'le document UBL est un XML bien formé');

		$xpath = new \DOMXPath($document);
		$xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
		$xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

		return $xpath;

	}

	private function value(\DOMXPath $xpath, string $query): ?string {

		$node = $xpath->query($query)->item(0);

		return $node?->textContent;

	}

	private function amount(\DOMXPath $xpath, string $query): ?float {

		$value = $this->value($xpath, $query);

		return ($value === NULL) ? NULL : (float)$value;

	}

}
?>
