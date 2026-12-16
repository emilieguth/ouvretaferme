<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * L'adresse de livraison sur la facture.
 *
 * Demande relayée le 2026-10-01 : un client de restauration collective dépend d'un groupe qui exige
 * l'adresse de livraison sur ses factures. La facture la montre dès que la fiche du client porte
 * deux adresses différentes, à côté de l'adresse de facturation. Le devis et le bon de livraison ne
 * changent pas.
 *
 * « Différentes » se juge sur le texte débarrassé de sa casse, de ses accents et de sa ponctuation :
 * sur la copie de dev du 2026-10-01, 553 fiches portent deux adresses et 302 seulement se distinguent
 * ainsi, les autres imprimeraient deux fois la même.
 *
 * Aucune écriture en base : les fiches sont construites à la main, et la structure du décor n'est
 * que lue.
 *
 * Lancement : dev/test package=selling file=CustomerDeliveryAddress
 */
class CustomerDeliveryAddressTest extends \Test {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	const INVOICE = [
		'invoiceStreet1' => '14 rue des Frères Lumière', 'invoiceStreet2' => NULL,
		'invoicePostcode' => '69008', 'invoiceCity' => 'Lyon'
	];

	const DELIVERY = [
		'deliveryStreet1' => '3 chemin des Vergers', 'deliveryStreet2' => NULL,
		'deliveryPostcode' => '63800', 'deliveryCity' => 'Cournon-d\'Auvergne'
	];

	const NO_INVOICE = ['invoiceStreet1' => NULL, 'invoiceStreet2' => NULL, 'invoicePostcode' => NULL, 'invoiceCity' => NULL];
	const NO_DELIVERY = ['deliveryStreet1' => NULL, 'deliveryStreet2' => NULL, 'deliveryPostcode' => NULL, 'deliveryCity' => NULL];

	private function getCustomer(array $properties): Customer {

		return new Customer($properties + [
			'id' => 1,
			'type' => Customer::PRO,
			'legalName' => 'Restaurant scolaire Les Tilleuls',
			'name' => 'Restaurant scolaire Les Tilleuls',
			'email' => 'comptabilite@saveurs-collectives.example',
			'siret' => '00000005900014',
			'vatNumber' => NULL,
			'electronicAddress' => NULL,
			'invoiceCountry' => new \user\Country(),
			'deliveryCountry' => new \user\Country(),
			'user' => new \user\User()
		]);

	}

	private function getTop(string $type, Customer $eCustomer): string {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa structure F1');

		// L'en-tête lit la configuration commerciale de la structure, comme la page qui rend le document
		$this->openStructure($eStructure);

		$e = match($type) {
			Pdf::INVOICE => new Invoice(['structure' => $eStructure, 'customer' => $eCustomer, 'profile' => Invoice::FINAL, 'number' => 'FA-2026-1', 'hasVat' => FALSE, 'priceExcludingVat' => 10.0, 'customerElectronicAddress' => NULL, 'structureElectronicAddress' => NULL]),
			Pdf::ORDER_FORM, Pdf::DELIVERY_NOTE => new Sale(['customer' => $eCustomer, 'hasVat' => FALSE])
		};

		// getDocumentTop() est protégée : la sous-classe l'ouvre au test sans changer ce qu'elle rend
		$ui = new class extends PdfUi {

			public function top(string $type, Sale|Invoice $e, \structure\Structure $eStructure): string {
				return $this->getDocumentTop($type, $e, $eStructure, 'FA-2026-1', '', NULL);
			}

		};

		return $ui->top($type, $e, $eStructure);

	}

	/**
	 * Les comptages de libellés jugent les adresses du client, qui vivent dans sa carte, de son ouverture
	 * à la fin de getDocumentTop() : le reste de l'en-tête n'en dit rien.
	 */
	private function getCustomerCard(string $top): string {

		$start = strpos($top, '<div class="pdf-document-customer pdf-document-customer-compact">');

		$this->assertTrue($start !== FALSE, 'l\'en-tête porte la carte du client');

		return ($start === FALSE) ? '' : substr($top, $start);

	}

	public function testTwoDifferentAddressesAreDistinct(): void {

		$this->assertTrue(
			$this->getCustomer(self::INVOICE + self::DELIVERY)->hasDistinctDeliveryAddress(),
			'deux adresses différentes se distinguent'
		);

	}

	public function testOneAddressIsNotDistinct(): void {

		$this->assertFalse(
			$this->getCustomer(self::INVOICE + self::NO_DELIVERY)->hasDistinctDeliveryAddress(),
			'une fiche sans adresse de livraison n\'a rien à distinguer'
		);

		$this->assertFalse(
			$this->getCustomer(self::NO_INVOICE + self::DELIVERY)->hasDistinctDeliveryAddress(),
			'une fiche sans adresse de facturation n\'a rien à distinguer'
		);

	}

	public function testTwoWritingsOfTheSameAddressAreNotDistinct(): void {

		$this->assertFalse(
			$this->getCustomer(self::INVOICE + [
				'deliveryStreet1' => '14 RUE DES FRERES LUMIERE', 'deliveryStreet2' => NULL,
				'deliveryPostcode' => '69008', 'deliveryCity' => 'LYON'
			])->hasDistinctDeliveryAddress(),
			'la casse et les accents ne font pas une autre adresse'
		);

		$this->assertFalse(
			$this->getCustomer([
				'invoiceStreet1' => '14, rue des Frères-Lumière', 'invoiceStreet2' => 'Bâtiment C',
				'invoicePostcode' => '69008', 'invoiceCity' => 'Lyon',
				'deliveryStreet1' => '14 rue des Frères Lumière  Bâtiment C', 'deliveryStreet2' => NULL,
				'deliveryPostcode' => '69008', 'deliveryCity' => 'Lyon'
			])->hasDistinctDeliveryAddress(),
			'la ponctuation et le découpage en lignes ne font pas une autre adresse'
		);

		$this->assertTrue(
			$this->getCustomer(self::INVOICE + [
				'deliveryStreet1' => '16 rue des Frères Lumière', 'deliveryStreet2' => NULL,
				'deliveryPostcode' => '69008', 'deliveryCity' => 'Lyon'
			])->hasDistinctDeliveryAddress(),
			'un numéro de rue différent fait une autre adresse'
		);

	}

	public function testInvoiceShowsBothAddresses(): void {

		$top = $this->getTop(Pdf::INVOICE, $this->getCustomer(self::INVOICE + self::DELIVERY));

		$this->assertEquals(1, substr_count($top, 'class="pdf-document-customer-addresses"'), 'la facture pose le groupe des deux adresses');
		$this->assertEquals(2, substr_count($this->getCustomerCard($top), 'class="pdf-document-customer-label"'), 'chacune sous son libellé');
		$this->assertTrue(str_contains($top, '14 rue des Frères Lumière'), 'l\'adresse de facturation est rendue');
		$this->assertTrue(str_contains($top, '3 chemin des Vergers'), 'l\'adresse de livraison est rendue');

		$this->assertTrue(
			strpos($top, '14 rue des Frères Lumière') < strpos($top, '3 chemin des Vergers'),
			'la facturation vient avant la livraison'
		);

		$this->assertTrue(
			strpos($top, 'class="pdf-document-customer-email"') > strpos($top, '3 chemin des Vergers'),
			'l\'e-mail passe sous les deux adresses, pour ne pas se lire comme une ligne de l\'adresse de livraison'
		);

	}

	public function testInvoiceWithOneAddressIsUnchanged(): void {

		$top = $this->getTop(Pdf::INVOICE, $this->getCustomer(self::INVOICE + self::NO_DELIVERY));

		$this->assertEquals(0, substr_count($top, 'pdf-document-customer-addresses'), 'une seule adresse ne pose pas de groupe');
		$this->assertEquals(0, substr_count($this->getCustomerCard($top), 'pdf-document-customer-label'), 'ni de libellé');
		$this->assertEquals(1, substr_count($top, 'class="pdf-document-customer-address"'), 'elle reste seule dans le cadre');
		$this->assertTrue(str_contains($top, '14 rue des Frères Lumière'), 'et c\'est celle de facturation');

	}

	public function testOtherDocumentsKeepOneAddress(): void {

		$eCustomer = $this->getCustomer(self::INVOICE + self::DELIVERY);

		$top = $this->getTop(Pdf::ORDER_FORM, $eCustomer);

		$this->assertEquals(0, substr_count($top, 'pdf-document-customer-addresses'), 'le devis ne pose pas de groupe');
		$this->assertTrue(str_contains($top, '14 rue des Frères Lumière'), 'le devis garde l\'adresse de facturation');
		$this->assertFalse(str_contains($top, '3 chemin des Vergers'), 'et elle seule');

		$top = $this->getTop(Pdf::DELIVERY_NOTE, $eCustomer);

		$this->assertEquals(0, substr_count($top, 'pdf-document-customer-addresses'), 'le bon de livraison ne pose pas de groupe');
		$this->assertTrue(str_contains($top, '3 chemin des Vergers'), 'le bon de livraison garde l\'adresse de livraison');
		$this->assertFalse(str_contains($top, '14 rue des Frères Lumière'), 'et elle seule');

	}

}
?>
