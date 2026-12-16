<?php
namespace invoicing;

/**
 * L'UBL d'une facture déjà émise en Factur-X, bâti avec ce que son CII dit d'elle (`CiiReadLib::readIssued()`,
 * `UblBuilderLib`, paramètre `$issued`).
 *
 * Le contrôle porte sur une équivalence : l'UBL bâti au moment de l'émission, puis la structure, le client,
 * les réglages, l'assujettissement, les règlements et le statut de paiement changés, l'UBL rebâti avec la
 * lecture du CII émis doit être le même, octet pour octet. Un champ que `UblBuilderLib` lirait encore du jour,
 * oublié aujourd'hui ou ajouté demain, le fait échouer. Chaque cas vérifie aussi que l'UBL du jour diffère :
 * sans cela, l'équivalence ne prouverait rien.
 *
 * En dev, le bac à sable de la plateforme écrase dans l'UBL le SIRET et le SIREN des deux parties (BT-29,
 * BT-30, BT-46, BT-47, `UblBuilderLib::resolveParties()`) : l'équivalence ne les voit pas, et ils se
 * vérifient sur la lecture seule.
 *
 * La facture, ses ventes et la structure sont construites en mémoire, comme dans `CiiBuilderTest`. La
 * configuration de la structure est posée dans les mémos de `Structure::conf()` et de
 * `selling\ConfigurationLib::getByStructure()`, sous un id qu'aucune structure ne porte. Le régime
 * comptable ne change rien à un document de facture, l'assujettissement si : chaque cas passe par
 * `eachRegime()`, et l'assujettissement du jour est l'inverse de celui de l'émission.
 *
 * Lancement : dev/test package=invoicing file=UblIssued
 */
class UblIssuedTest extends \account\AccountingTest {

	private const STRUCTURE_MEMORY = 999999902;

	public function tearDown(): void {

		foreach(self::getMemos() as $property) {
			$configurations = $property->getValue();
			unset($configurations[self::STRUCTURE_MEMORY]);
			$property->setValue(NULL, $configurations);
		}

		parent::tearDown();

	}

	/** Une facture B1 avec la référence d'un article (BT-155) et la mention de l'agriculture biologique. */
	public function testAnInvoiceWithReferenceAndOrganicMention(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->assertIssuedUblIsKept($accountingMode, $hasVat, function() {

				$eInvoice = $this->getInvoice();
				$eInvoice['organic'] = TRUE;

				$eItem = $eInvoice['cSale']->first()['cItem']->first();
				$eItem['reference'] = 'CAR-01';
				$eItem['organic'] = \selling\Item::YES;

				return $eInvoice;

			}, [
				'documentItemDetails' => new \Set(\selling\Configuration::REFERENCE),
				'organicCertifier' => 'Ecocert',
			]);

		});

	}

	/** Une livraison intracommunautaire (BG-13, BT-80) d'une structure assujettie : la vente n'a pas de TVA. */
	public function testAnIntraCommunitySupply(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->assertIssuedUblIsKept($accountingMode, $hasVat, function() {

				$eInvoice = $this->getInvoice('k', 0.0);
				$eInvoice['customer']['vatNumber'] = 'DE123456789';
				$eInvoice['customer']['invoiceCountry'] = new \user\Country(['id' => 2, 'code' => 'DE']);
				$eInvoice['customer']['deliveryCountry'] = new \user\Country(['id' => 2, 'code' => 'DE']);

				return $eInvoice;

			});

		});

	}

	/**
	 * Une vente partagée : ses lignes sont exonérées (E) quel que soit le régime de la structure, et le motif
	 * d'exonération (BT-121) dépend de son assujettissement à l'émission.
	 */
	public function testASharedSale(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->assertIssuedUblIsKept($accountingMode, $hasVat, fn() => $this->getInvoice('e', 0.0));

		});

	}

	/**
	 * Un avoir émis avec une échéance et sans moyen de paiement (un virement, BT-81 absent du CII) : il garde son
	 * échéance et le code 1 dans BG-16, même remboursé depuis par carte.
	 */
	public function testACreditNoteIssuedWithoutPaymentMeans(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$xml = $this->assertIssuedUblIsKept($accountingMode, $hasVat, function() {

				$eInvoice = $this->getCreditNote();
				$eInvoice['cPayment'] = $this->getPayments([\payment\MethodLib::TRANSFER, \payment\Payment::NOT_PAID]);

				return $eInvoice;

			});

			$ubl = $this->parseUbl($xml);

			$this->assertEquals('1', $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentMeansCode'), 'BT-81 : le code 1 de l\'émission');
			$this->assertEquals('2026-10-31', $this->value($ubl, '/*/cac:PaymentMeans/cbc:PaymentDueDate'), 'BT-9 : l\'échéance de l\'émission');
			$this->assertEquals('B1', $this->value($ubl, '/*/cbc:ProfileID'), 'BT-23 : le cadre de l\'émission');

		});

	}

	/**
	 * La finale d'un abonnement, une ligne par produit et par livraison : leur date, changée, retirée ou prise depuis
	 * l'émission, reste à l'UBL celle du CII émis, comme la période de la facture. L'unité aussi : le produit d'un
	 * abonnement clos peut en changer.
	 */
	public function testAPassFinal(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$isIssued = FALSE;

			$xml = $this->assertIssuedUblIsKept($accountingMode, $hasVat, function() use (&$isIssued) {

				// `assertIssuedUblIsKept()` demande la facture deux fois, à l'émission puis avec les données du jour
				$dates = $isIssued ? [NULL, '2026-10-09', '2026-10-16'] : ['2026-10-02', NULL, '2026-10-15'];
				$unit = $isIssued ? 'gram' : 'kg';
				$isIssued = TRUE;

				return $this->getPassFinal($dates, $unit);

			});

			$ubl = $this->parseUbl($xml);

			$this->assertEquals(6, $ubl->query('//cac:InvoiceLine')->length, 'deux produits, trois livraisons');
			$this->assertEquals(12, $ubl->query('//cac:InvoiceLine//*[@unitCode="KGM"]')->length, 'BT-130 et BT-150 : le kilo de l\'émission');
			$this->assertEquals(4, $ubl->query('//cac:InvoiceLine/cac:InvoicePeriod')->length, 'BG-26 : deux livraisons datées');
			$this->assertEquals(['2026-10-02', '2026-10-15'], [$this->value($ubl, '/*/cac:InvoicePeriod/cbc:StartDate'), $this->value($ubl, '/*/cac:InvoicePeriod/cbc:EndDate')], 'BG-14 : de la première à la dernière date');

		});

	}

	/**
	 * L'avoir des livraisons d'un abonnement, une ligne par produit et par livraison annulée, que la note de ligne
	 * (BT-127) désigne : la note reste à l'UBL celle du CII émis, même quand la livraison a changé de date depuis. Ni
	 * période de ligne ni période de facture, l'avoir ne constatant aucune livraison.
	 */
	public function testAPassCreditNote(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$isIssued = FALSE;

			$xml = $this->assertIssuedUblIsKept($accountingMode, $hasVat, function() use (&$isIssued) {

				$date = $isIssued ? '09/10/2026 (initialement le 02/10/2026)' : '02/10/2026';
				$isIssued = TRUE;

				return $this->getPassCreditNote($date);

			});

			$ubl = $this->parseUbl($xml);

			$this->assertEquals(6, $ubl->query('//cac:CreditNoteLine')->length, 'deux produits, trois livraisons');
			$this->assertEquals('Livraison annulée, prévue le 02/10/2026', $this->value($ubl, '//cac:CreditNoteLine[1]/cbc:Note'), 'BT-127 : la note de l\'émission');
			$this->assertEquals(6, $ubl->query('//cac:CreditNoteLine/cbc:ID/following-sibling::*[1][self::cbc:Note]')->length, 'BT-127 : la note suit l\'identifiant de chaque ligne');
			$this->assertEquals(['3.33', '1'], [$this->value($ubl, '//cac:CreditNoteLine[1]/cbc:LineExtensionAmount'), $this->value($ubl, '//cac:CreditNoteLine[1]/cbc:CreditedQuantity')], 'BT-131 et BT-129 : en positif');
			$this->assertEquals([0, 0], [$ubl->query('//cac:CreditNoteLine/cac:InvoicePeriod')->length, $ubl->query('/*/cac:InvoicePeriod/cbc:StartDate')->length], 'ni BG-26 ni BG-14');

		});

	}

	/** Ce que le bac à sable de dev écrase dans l'UBL se lit dans le CII émis, inchangé par les données du jour. */
	public function testThePartiesIdentifiersAreReadFromTheIssuedCii(): void {

		$reading = CiiReadLib::readIssued(new CiiBuilderLib($this->getStructure(), $this->getInvoice())->build());

		$this->assertEquals('12345678900012', $reading['seller']['siret'], 'BT-29');
		$this->assertEquals('123456789', $reading['seller']['siren'], 'BT-30');
		$this->assertEquals('00000002600013', $reading['buyer']['siret'], 'BT-46');
		$this->assertEquals('000000026', $reading['buyer']['siren'], 'BT-47');
		$this->assertEquals('Les Jardins du Coteau', $reading['seller']['tradingName'], 'BT-28');
		$this->assertEquals('FR11123456789', $reading['seller']['vatNumber'], 'BT-31');
		$this->assertEquals('0225:123456789_STD', $reading['seller']['electronicAddress'], 'BT-34, schéma compris');
		$this->assertEquals('0225:000000026', $reading['buyer']['electronicAddress'], 'BT-49, schéma compris');

	}

	/**
	 * Tout ou rien : un CII auquel manque un élément que `CiiBuilderLib` écrit toujours ne se lit pas, et une absence
	 * qu'il peut écrire (BT-81, BT-113, BG-13) se lit comme émise.
	 */
	public function testAnIncompleteCiiIsNotRead(): void {

		$xml = new CiiBuilderLib($this->getStructure(), $this->getInvoice())->build();

		$reading = CiiReadLib::readIssued($xml);

		$this->assertTrue($reading !== [], 'précondition : le CII complet se lit');
		$this->assertEquals(NULL, $reading['paymentMeans'], 'BT-81 absent, lu comme absent');
		$this->assertEquals(NULL, $reading['prepaidAmount'], 'BT-113 absent, lu comme absent');
		$this->assertEquals(NULL, $reading['deliveryCountry'], 'BG-13 absent, lu comme absent');

		$removals = [
			'BT-23' => '<ram:ID>B1</ram:ID>',
			'BT-1' => '<ram:ID>F2026-0042</ram:ID>',
			'BT-112' => '<ram:GrandTotalAmount>16.88</ram:GrandTotalAmount>',
			'BT-115' => '<ram:DuePayableAmount>16.88</ram:DuePayableAmount>',
		];

		foreach($removals as $label => $element) {

			$this->assertTrue(str_contains($xml, $element), 'précondition : le CII porte '.$label);
			$this->assertEquals([], CiiReadLib::readIssued(str_replace($element, '', $xml)), $label.' manque : rien n\'est lu');

		}

		$this->assertEquals([], CiiReadLib::readIssued('<Invoice/>'), 'un autre document : rien n\'est lu');

	}

	/**
	 * L'UBL de l'émission, le CII émis lu, puis la structure, le client, les réglages, l'assujettissement et les
	 * règlements changés : l'UBL rebâti avec la lecture est le même, et l'UBL du jour en diffère.
	 */
	private function assertIssuedUblIsKept(string $accountingMode, bool $hasVat, \Closure $getInvoice, array $configuration = []): string {

		$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

		$eInvoice = $getInvoice();
		$eStructure = $this->getStructure(['hasVat' => $hasVat] + $configuration);

		$ublIssued = $this->buildUbl($eStructure, $eInvoice);
		$reading = CiiReadLib::readIssued(new CiiBuilderLib($eStructure, $eInvoice)->build());

		$this->assertTrue($reading !== [], $label.'précondition : le CII émis se lit');

		$eInvoice = $getInvoice();
		$eStructure = $this->getStructure([
			'hasVat' => ($hasVat === FALSE),
			'vatNumber' => 'FR99123456789',
			'documentItemDetails' => new \Set(0),
			'organicCertifier' => NULL,
			'invoiceLateFees' => 'Pénalités changées',
			'invoiceCollection' => 'Indemnité changée',
			'invoiceDiscount' => 'Escompte changé',
		], [
			'siret' => '98765432100019',
			'name' => 'Nouveau nom commercial',
			'legalName' => 'SCEA nouvelle',
			'legalStreet1' => '9 route Neuve',
			'legalStreet2' => 'Hameau neuf',
			'legalPostcode' => '07000',
			'legalCity' => 'Privas',
			'legalCountry' => new \user\Country(['id' => 3, 'code' => 'BE']),
		]);

		$eCustomer = $eInvoice['customer'];
		$eCustomer['name'] = 'Client renommé';
		$eCustomer['legalName'] = 'SARL renommée';
		$eCustomer['siret'] = '11111111100011';
		$eCustomer['vatNumber'] = ($eCustomer['vatNumber'] === NULL) ? 'FR22111111111' : NULL;
		$eCustomer['invoiceCity'] = NULL;
		$eCustomer['invoiceCountry'] = new \user\Country(['id' => 4, 'code' => 'IT']);
		$eCustomer['deliveryStreet1'] = '5 rue de Livraison';
		$eCustomer['deliveryStreet2'] = 'Quai 2';
		$eCustomer['deliveryPostcode'] = '38000';
		$eCustomer['deliveryCity'] = 'Grenoble';
		$eCustomer['deliveryCountry'] = new \user\Country(['id' => 5, 'code' => 'ES']);

		$eInvoice['cPayment'] = $this->getPayments([\payment\MethodLib::CARD, \payment\Payment::PAID]);
		$eInvoice['paymentStatus'] = \selling\Invoice::PAID;
		$eInvoice['paidAt'] = '2026-10-20';

		$this->assertTrue($this->buildUbl($eStructure, $eInvoice) !== $ublIssued, $label.'précondition : l\'UBL du jour a changé');
		$this->assertEquals($ublIssued, $this->buildUbl($eStructure, $eInvoice, $reading), $label.'l\'UBL rebâti avec le CII émis est celui de l\'émission');

		return $ublIssued;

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

	/** Un UBL ne part que vers la plateforme du client, dont il faut l'adresse électronique. */
	private function buildUbl(\structure\Structure $eStructure, \selling\Invoice $eInvoice, array $issued = []): string {

		$eInvoice['customerElectronicAddress'] = '000000026_ACHATS';
		$eInvoice['structureElectronicAddress'] = '123456789_VENTES';

		return new UblBuilderLib($eStructure, $eInvoice, issued: $issued)->build();

	}

	/** La facture de getInvoice() en avoir, sans facture corrigée, que seule la base saurait trouver. */
	private function getCreditNote(): \selling\Invoice {

		$eInvoice = $this->getInvoice();

		foreach(['priceExcludingVat', 'vat', 'priceIncludingVat', 'netPriceIncludingVat'] as $property) {
			$eInvoice[$property] = -$eInvoice[$property];
		}

		$eInvoice['vatByRate'] = [['vatRate' => 5.5, 'amount' => -16.0, 'vat' => -0.88]];
		$eInvoice['sales'] = [];
		$eInvoice['creditNoteOf'] = new \selling\Invoice();

		foreach($eInvoice['cSale']->first()['cItem'] as $eItem) {
			$eItem['number'] = -$eItem['number'];
			$eItem['netPriceExcludingVat'] = -$eItem['netPriceExcludingVat'];
		}

		return $eInvoice;

	}

	/** La facture de getInvoice() en finale d'un abonnement de trois livraisons, aux dates données, `NULL` pour aucune, et dans l'unité donnée. */
	private function getPassFinal(array $dates, string $unit): \selling\Invoice {

		$eInvoice = $this->getInvoice();
		$cItem = $eInvoice['cSale']->first()['cItem'];

		$eInvoice['passLines'] = [];

		foreach([[11, 1.0, 3.3333, [3.33, 3.34, 3.33]], [12, 2.0, 1.0, [2.0, 2.0, 2.0]]] as $key => [$id, $quantity, $unitPrice, $amounts]) {

			foreach($amounts as $delivery => $amount) {
				$eInvoice['passLines'][] = [
					'id' => $id.'-'.($key + 1).'-'.($delivery + 1),
					'eItem' => $cItem[$id],
					'name' => $cItem[$id]['name'],
					'unit' => new \product\Unit(['id' => 2, 'fqn' => $unit]),
					'quantity' => $quantity,
					'unitPrice' => $unitPrice,
					'amount' => $amount,
					'vatRate' => $cItem[$id]['vatRate'],
					'date' => $dates[$delivery],
					'note' => NULL,
				];
			}

		}

		return $eInvoice;

	}

	/**
	 * L'avoir de getCreditNote() en avoir des trois livraisons d'un abonnement, chaque ligne désignant sa livraison par une
	 * note, la première prévue le `$date`. Quantités et montants portent le signe de la vente.
	 */
	private function getPassCreditNote(string $date): \selling\Invoice {

		$eInvoice = $this->getCreditNote();
		$cItem = $eInvoice['cSale']->first()['cItem'];

		$eInvoice['passLines'] = [];

		foreach([[11, 1.0, 3.3333, [3.33, 3.34, 3.33]], [12, 2.0, 1.0, [2.0, 2.0, 2.0]]] as $key => [$id, $quantity, $unitPrice, $amounts]) {

			foreach($amounts as $delivery => $amount) {
				$eInvoice['passLines'][] = [
					'id' => $id.'-'.($key + 1).'-'.($delivery + 1),
					'eItem' => $cItem[$id],
					'name' => $cItem[$id]['name'],
					'unit' => new \product\Unit(['id' => 2, 'fqn' => 'kg']),
					'quantity' => -$quantity,
					'unitPrice' => $unitPrice,
					'amount' => -$amount,
					'vatRate' => $cItem[$id]['vatRate'],
					'date' => NULL,
					'note' => ($delivery === 0) ? 'Livraison annulée, prévue le '.$date : 'Livraison annulée, sans date prévue',
				];
			}

		}

		return $eInvoice;

	}

	/** Des règlements en mémoire, par paires mode et état. */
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
			'id' => self::STRUCTURE_MEMORY,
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
			$configurations[self::STRUCTURE_MEMORY] = new $class($values + [
				'structure' => $eStructure,
			]);
			$property->setValue(NULL, $configurations);

		}

		return $eStructure;

	}

	/**
	 * 4 × 2,50 € et 3 × 2,00 € HT au même taux, livrés le même jour : 16,00 € HT, chez un client qui a une
	 * adresse de facturation.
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
			'structure' => new \structure\Structure(['id' => self::STRUCTURE_MEMORY]),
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

	private function parseUbl(string $xml): \DOMXPath {

		$document = new \DOMDocument();
		$this->assertTrue($document->loadXML($xml), 'le document UBL est un XML bien formé');

		$xpath = new \DOMXPath($document);
		$xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
		$xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

		return $xpath;

	}

	private function value(\DOMXPath $xpath, string $query): ?string {

		return $xpath->query($query)->item(0)?->textContent;

	}

}
?>
