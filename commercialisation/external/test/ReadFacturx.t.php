<?php
namespace external;

/**
 * La lecture d'une vente importée depuis le Factur-X de son PDF (R-46b), `ReadFacturxLib` : le
 * relevé a la forme de celui de la lecture (`ReadLib::KEYS`), et tout PDF dont le XML ne se lit pas
 * part à la lecture.
 *
 * La facture de référence est construite par `invoicing\CiiBuilderLib`, celui qui écrit les
 * Factur-X de OTF, pour que la lecture s'éprouve contre l'écriture et non contre un XML qui lui
 * ressemblerait. Les autres cas partent d'un XML écrit à la main sur les mêmes chemins. Aucune lecture
 * n'est facturée : la lecture du décor lève si elle est appelée sans que le cas la demande.
 *
 * Lancement : dev/test package=external file=ReadFacturx
 */
class ReadFacturxTest extends ImportFixtureTest {

	/**
	 * Une facture de OTF relue : en-tête, client, lignes hors taxes ramenées en TTC, et des unités que
	 * seul OTF écrit, la botte et le sachet.
	 */
	public function testAnOtfInvoiceIsRead(): void {

		$this->setClock(self::NOW);

		// Le décor ne porte pas d'adresse légale, sans laquelle CiiBuilderLib refuse d'écrire : seul compte ici son SIRET
		$eStructure = \structure\StructureLib::getById($this->eStructure['id'])->merge([
			'legalName' => 'EARL du Coteau',
			'legalStreet1' => '1 chemin du Coteau',
			'legalStreet2' => NULL,
			'legalPostcode' => '26400',
			'legalCity' => 'Crest',
			'legalCountry' => new \user\Country(['id' => 1, 'code' => 'FR']),
		]);
		$xml = new \invoicing\CiiBuilderLib($eStructure, $this->getInvoice($eStructure))->build();

		$eDocument = $this->readFacturx(fn() => $xml);

		$this->assertEquals(Document::READ, $eDocument['status'], 'la facture est lue');
		$this->assertEquals(Document::INVOICE, $eDocument['type'], 'en facture');
		$this->assertEquals('F2026-0042', $eDocument['number'], 'son numéro');
		$this->assertEquals('2026-10-01', $eDocument['documentDate'], 'sa date');
		$this->assertEquals('2026-10-01', $eDocument['date'], 'la date de livraison, que le XML porte quand la vente est livrée en un jour');
		$this->assertEquals('2026-10-31', $eDocument['dueDate'], 'son échéance');
		$this->assertEquals(Document::EXCLUDING, $eDocument['taxes'], 'en hors taxes, comme la facture');
		$this->assertEquals(21.1, $eDocument['amountIncludingVat'], 'le total TTC');
		$this->assertEquals(1.1, $eDocument['vat'], 'la TVA');
		$this->assertEquals(FALSE, $eDocument['paid'], 'un solde dû n\'est pas réglé');
		$this->assertEquals('00000002600013', $eDocument['buyer']['siret'], 'le SIRET du client, entier');
		$this->assertEquals('3 place du Marché', $eDocument['buyer']['address'], 'son adresse');
		$this->assertEquals(NULL, $eDocument['sellerConfirmed'], 'la structure se reconnaît à son SIREN');

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(['Radis', 'Basilic', 'Carottes'], $cLine->getColumn('label'), 'une ligne par ligne de la facture');
		$this->assertEquals(['bunch', 'bag', 'kg'], array_map(fn(\product\Unit $eUnit) => $eUnit['fqn'], $cLine->getColumn('unit')), 'les unités de OTF, botte et sachet compris');
		$this->assertEquals([5.0, 2.0, 4.0], $cLine->getColumn('quantity'), 'les quantités');
		$this->assertEquals([5.28, 6.33, 9.49], $cLine->getColumn('amountIncludingVat'), 'les montants ramenés en TTC');

	}

	/**
	 * C62 dit « un » sans dire lequel : la ligne reste sans unité, et le produit associé donne la sienne
	 * à l'article, pièce ou unité. La pièce que d'autres logiciels écrivent se reconnaît.
	 */
	public function testC62TakesTheUnitOfTheProduct(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readFacturx(fn() => $this->getXml(unitCodes: ['C62', 'C62']));

		$cLine = LineLib::getByDocument($eDocument);

		foreach($cLine as $eLine) {
			$this->assertTrue($eLine['unit']->empty(), $eLine['label'].' : aucune unité devinée');
			$this->assertEquals(NULL, $eLine['unitPrinted'], $eLine['label'].' : aucun code imprimé');
		}

		$this->associate($eDocument, [
			'Carottes' => $this->createProduct('Carottes', 'one'),
			'Jus de pomme' => $this->createProduct('Jus de pomme', 'unit', vat: 4),
		]);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => '2026-10-01', 'paid' => '0']);

		$cItem = \selling\Item::model()
			->select(['name', 'unit' => ['fqn']])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals(['Carottes' => 'one', 'Jus de pomme' => 'unit'], array_combine($cItem->getColumn('name'), array_map(fn(\product\Unit $eUnit) => $eUnit['fqn'], $cItem->getColumn('unit'))), 'la pièce et l\'unité de chaque produit');

		$reading = ReadFacturxLib::read(self::PDF, \product\UnitLib::getByStructure($this->eStructure), fn() => $this->getXml(unitCodes: ['H87', 'XPP']));

		$this->assertEquals(['pièce', 'pièce'], array_column($reading['articles'], 'unite'), 'H87 et XPP, la pièce');

	}

	/**
	 * Le relevé a les clés que la lecture doit rendre (`ReadLib::KEYS`) : une clé ajoutée au format casse
	 * ici, au lieu de faire retomber chaque Factur-X sur la lecture.
	 */
	public function testTheReadingHasTheSchemaKeys(): void {

		$reading = ReadFacturxLib::read(self::PDF, \product\UnitLib::getByStructure($this->eStructure), fn() => $this->getXml(allowance: TRUE));

		$this->assertEquals([], array_diff(ReadLib::KEYS, array_keys($reading)), 'chaque clé du relevé');

		foreach($reading['articles'] as $article) {
			$this->assertEquals([], array_diff(ReadLib::ARTICLE_KEYS, array_keys($article)), 'chaque clé d\'un article');
		}

	}

	/** Un avoir, un acompte et un achat se refusent comme sur un PDF lu par la lecture. */
	public function testRefusals(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readFacturx(fn() => $this->getXml(type: '381'));
		$this->assertEquals(Document::CREDIT_NOTE, $eDocument['refusal'], 'un avoir');

		$eDocument = $this->readFacturx(fn() => $this->getXml(total: '-21.10'));
		$this->assertEquals(Document::CREDIT_NOTE, $eDocument['refusal'], 'une facture au total négatif est un avoir');

		$eDocument = $this->readFacturx(fn() => $this->getXml(type: '386'));
		$this->assertEquals(Document::DEPOSIT, $eDocument['refusal'], 'un acompte');

		$eDocument = $this->readFacturx(fn() => $this->getXml(siret: '00000001800013'));
		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'une facture d\'un autre vendeur est un achat');

	}

	/**
	 * Une remise de l'en-tête devient une ligne négative à son taux, pour que la somme des lignes
	 * retombe sur le total de la facture, à deux taux.
	 */
	public function testAnAllowanceIsALine(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readFacturx(fn() => $this->getXml(allowance: TRUE));

		$this->assertEquals(Document::READ, $eDocument['status'], 'la facture est lue');
		$this->assertEquals(TRUE, $eDocument['paid'], 'un solde dû à zéro est réglé');

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(['Carottes', 'Jus de pomme', 'Remise fidélité'], $cLine->getColumn('label'), 'la remise après les lignes');
		$this->assertEquals([5.5, 20.0, 5.5], $cLine->getColumn('vatRate'), 'la remise garde son taux');
		$this->assertEquals(-1.06, $cLine->last()['amountIncludingVat'], 'une remise est négative, en TTC');
		$this->assertEquals($eDocument['amountIncludingVat'], round(array_sum($cLine->getColumn('amountIncludingVat')), 2), 'les lignes font le total');

	}

	/**
	 * Tout PDF dont le XML ne se lit pas part à la lecture, une fois : pas de XML, un outil qui lève, un
	 * XML mal formé, une autre devise que l'euro.
	 */
	public function testAnythingElseIsReadByOcr(): void {

		$this->setClock(self::NOW);

		$cases = [
			'pas de XML' => fn() => NULL,
			'un outil qui lève' => fn() => throw new \Exception('PDF illisible'),
			'un XML mal formé' => fn() => '<rsm:CrossIndustryInvoice',
			'une autre devise' => fn() => $this->getXml(currency: 'USD'),
		];

		foreach($cases as $case => $facturx) {

			$calls = 0;

			$eDocument = $this->readFacturx($facturx, function() use (&$calls) {
				$calls++;
				return NULL;
			});

			$this->assertEquals(1, $calls, $case.' : la lecture lit le PDF');
			$this->assertEquals(Document::UNREADABLE, $eDocument['status'], $case.' : la lecture simulée ne rend rien');

		}

	}

	/**
	 * Un PDF déposé, lu par la file avec `$facturx`. La lecture rend `$read`, sinon lève : aucun appel
	 * facturé ne passe sans que le cas le demande.
	 */
	private function readFacturx(\Closure $facturx, ?\Closure $read = NULL): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(self::PDF, 0)]));

		$this->treat($eDocument, $read ?? fn() => throw new \Exception('Lecture appelée'), $facturx);

		return $this->getDocument($eDocument);

	}

	private function treat(Document $eDocument, \Closure $read, \Closure $facturx): void {

		$eTask = new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $eDocument['id'],
			'tries' => 0,
		]);

		$this->setReader($read);

		ReadLib::treatByTask($eTask, $facturx);

	}

	/**
	 * Une facture HT de la structure du décor, livrée le même jour, à 5,5 % : 5 bottes de radis à 1 €,
	 * 2 sachets de basilic à 3 €, 4 kg de carottes à 2,25 €. 20,00 € HT, 1,10 € de TVA, 21,10 € TTC.
	 */
	private function getInvoice(\structure\Structure $eStructure): \selling\Invoice {

		$eSale = new \selling\Sale([
			'id' => 1,
			'taxes' => \selling\Sale::EXCLUDING,
			'deliveredAt' => '2026-10-01',
			'pass' => new \pass\Pass(),
			'duplicateOf' => new \selling\Sale(),
		]);

		$items = [];

		foreach([[11, 'Radis', 'bunch', 5.0, 1.0], [12, 'Basilic', 'bag', 2.0, 3.0], [13, 'Carottes', 'kg', 4.0, 2.25]] as [$id, $name, $fqn, $number, $unitPrice]) {

			$items[$id] = new \selling\Item([
				'id' => $id,
				'sale' => $eSale,
				'name' => $name,
				'reference' => NULL,
				'organic' => \selling\Item::NO,
				'unit' => new \product\Unit(['fqn' => $fqn]),
				'number' => $number,
				'packaging' => NULL,
				'unitPrice' => $unitPrice,
				'unitPriceInitial' => NULL,
				'netPriceExcludingVat' => $number * $unitPrice,
				'vatRate' => 5.5,
				'vatCode' => 's',
			]);

		}

		$eSale['cItem'] = new \Collection($items);

		return new \selling\Invoice([
			'id' => 1,
			'number' => 'F2026-0042',
			'date' => '2026-10-01',
			'dueDate' => '2026-10-31',
			'paidAt' => NULL,
			'structure' => $eStructure,
			'customer' => new \selling\Customer([
				'id' => 1,
				'name' => 'Épicerie du Marché',
				'legalName' => NULL,
				'siret' => '00000002600013',
				'vatNumber' => NULL,
				'electronicAddress' => NULL,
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
			'priceExcludingVat' => 20.0,
			'vat' => 1.1,
			'priceIncludingVat' => 21.1,
			'netPriceIncludingVat' => 21.1,
			'vatByRate' => [['vatRate' => 5.5, 'amount' => 20.0, 'vat' => 1.1]],
			'cSale' => new \Collection([1 => $eSale]),
			'cPayment' => new \Collection(),
		]);

	}

	/**
	 * Une facture de la structure du décor, écrite à la main sur les chemins de `CiiBuilderLib` :
	 * 4 kg de carottes à 2,50 € à 5,5 % et 2 jus de pomme à 3 € à 20 %. Avec la remise, 1 € HT à 5,5 %
	 * en moins.
	 */
	private function getXml(string $type = '380', ?string $total = NULL, ?string $siret = NULL, string $currency = 'EUR', bool $allowance = FALSE, array $unitCodes = ['KGM', 'XBO']): string {

		$siret ??= \structure\StructureLib::getById($this->eStructure['id'])['siret'];

		$base = $allowance ? 9.0 : 10.0;
		$vat = round($base * 0.055, 2);
		$total ??= number_format($base + $vat + 7.2, 2, '.', '');

		$line = fn(int $id, string $name, string $quantity, string $unitCode, string $amount, string $rate) => '
		<ram:IncludedSupplyChainTradeLineItem>
			<ram:AssociatedDocumentLineDocument><ram:LineID>'.$id.'</ram:LineID></ram:AssociatedDocumentLineDocument>
			<ram:SpecifiedTradeProduct><ram:Name>'.$name.'</ram:Name></ram:SpecifiedTradeProduct>
			<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="'.$unitCode.'">'.$quantity.'</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>
			<ram:SpecifiedLineTradeSettlement>
				<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>'.$rate.'</ram:RateApplicablePercent></ram:ApplicableTradeTax>
				<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>'.$amount.'</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>
			</ram:SpecifiedLineTradeSettlement>
		</ram:IncludedSupplyChainTradeLineItem>';

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.\invoicing\CiiReadLib::RSM.'" xmlns:ram="'.\invoicing\CiiReadLib::RAM.'" xmlns:udt="'.\invoicing\CiiReadLib::UDT.'">
	<rsm:ExchangedDocument>
		<ram:ID>F-7</ram:ID>
		<ram:TypeCode>'.$type.'</ram:TypeCode>
		<ram:IssueDateTime><udt:DateTimeString format="102">20261001</udt:DateTimeString></ram:IssueDateTime>
	</rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>'.
		$line(1, 'Carottes', '4.0000', $unitCodes[0], '10.00', '5.5').
		$line(2, 'Jus de pomme', '2.0000', $unitCodes[1], '6.00', '20').'
		<ram:ApplicableHeaderTradeAgreement>
			<ram:SellerTradeParty>
				<ram:GlobalID schemeID="0009">'.$siret.'</ram:GlobalID>
				<ram:Name>Vendeur</ram:Name>
			</ram:SellerTradeParty>
			<ram:BuyerTradeParty><ram:Name>Épicerie du Marché</ram:Name></ram:BuyerTradeParty>
		</ram:ApplicableHeaderTradeAgreement>
		<ram:ApplicableHeaderTradeDelivery/>
		<ram:ApplicableHeaderTradeSettlement>
			<ram:InvoiceCurrencyCode>'.$currency.'</ram:InvoiceCurrencyCode>
			<ram:ApplicableTradeTax>
				<ram:CalculatedAmount>'.number_format($vat, 2, '.', '').'</ram:CalculatedAmount>
				<ram:TypeCode>VAT</ram:TypeCode>
				<ram:BasisAmount>'.number_format($base, 2, '.', '').'</ram:BasisAmount>
				<ram:CategoryCode>S</ram:CategoryCode>
				<ram:RateApplicablePercent>5.5</ram:RateApplicablePercent>
			</ram:ApplicableTradeTax>
			<ram:ApplicableTradeTax>
				<ram:CalculatedAmount>1.20</ram:CalculatedAmount>
				<ram:TypeCode>VAT</ram:TypeCode>
				<ram:BasisAmount>6.00</ram:BasisAmount>
				<ram:CategoryCode>S</ram:CategoryCode>
				<ram:RateApplicablePercent>20</ram:RateApplicablePercent>
			</ram:ApplicableTradeTax>'.
			($allowance ? '
			<ram:SpecifiedTradeAllowanceCharge>
				<ram:ChargeIndicator><udt:Indicator>false</udt:Indicator></ram:ChargeIndicator>
				<ram:ActualAmount>1.00</ram:ActualAmount>
				<ram:Reason>Remise fidélité</ram:Reason>
				<ram:CategoryTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>S</ram:CategoryCode><ram:RateApplicablePercent>5.5</ram:RateApplicablePercent></ram:CategoryTradeTax>
			</ram:SpecifiedTradeAllowanceCharge>' : '').'
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation>
				<ram:GrandTotalAmount>'.$total.'</ram:GrandTotalAmount>
				<ram:DuePayableAmount>0.00</ram:DuePayableAmount>
			</ram:SpecifiedTradeSettlementHeaderMonetarySummation>
		</ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

}
?>
