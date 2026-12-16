<?php
namespace external;

/**
 * Les documents de l'import suivent la fusion de deux clients (`DocumentLib::updateCustomer()`) : celui qui
 * attend son import passe sur la fiche conservée et s'importe sans que le client soit rechoisi, celui qui
 * est importé la suit aussi, et le prix saisi sur une ligne n'est effacé que si la fiche conservée n'est
 * pas du même type que la fiche absorbée.
 *
 * Lancement : dev/test package=external file=ImportMerge
 */
class ImportMergeTest extends ImportFixtureTest {

	public function testWaitingFollowsAndImports(): void {

		$this->setClock(self::NOW);

		$eCustomerMerged = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);
		$eCustomerKept = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocument = $this->createDocument(eCustomer: $eCustomerMerged);
		$eLine = $this->setUnitPrice($eDocument);

		$this->merge($eCustomerKept, $eCustomerMerged);

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals($eCustomerKept['id'], $eDocument['customer']['id'], 'le document en attente passe sur la fiche conservée');
		$this->assertEquals(2.5, $this->getUnitPrice($eLine), 'même type de client, le prix saisi reste');

		$fw = new \FailWatch();

		$eSale = ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$this->assertTrue($fw->ok(), 'le document s\'importe sans rechoisir le client : '.$fw);
		$this->assertEquals($eCustomerKept['id'], $eSale['customer']['id'], 'la vente est à la fiche conservée');

	}

	public function testTypeChangeClearsUnitPrice(): void {

		$this->setClock(self::NOW);

		$eCustomerMerged = $this->createCustomer(\selling\Customer::PRO, NULL);
		$eCustomerKept = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocument = $this->createDocument(eCustomer: $eCustomerMerged);
		$eLine = $this->setUnitPrice($eDocument);

		$this->merge($eCustomerKept, $eCustomerMerged);

		$this->assertEquals($eCustomerKept['id'], $this->getDocument($eDocument)['customer']['id']);
		$this->assertEquals(NULL, $this->getUnitPrice($eLine), 'un prix HT de professionnel ne vaut pas pour un particulier');

	}

	public function testImportedFollows(): void {

		$this->setClock(self::NOW);

		$eCustomerMerged = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);
		$eCustomerKept = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocument = $this->createDocument(eCustomer: $eCustomerMerged);

		ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$this->merge($eCustomerKept, $eCustomerMerged);

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(Document::IMPORTED, $eDocument['status']);
		$this->assertEquals($eCustomerKept['id'], $eDocument['customer']['id'], 'le document importé suit sa vente');
		$this->assertEquals($eCustomerKept['id'], \selling\SaleLib::getById($eDocument['sale'])['customer']['id'], 'la vente a suivi la fusion');

	}

	/** Ce que l'écran de la fusion compte pour annoncer les ventes à importer : les documents en attente seuls. */
	public function testCountWaitingByCustomer(): void {

		$this->setClock(self::NOW);

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$this->assertEquals(0, DocumentLib::countWaitingByCustomer($eCustomer), 'sans document');

		$eDocument = $this->createDocument(eCustomer: $eCustomer);

		$this->assertEquals(1, DocumentLib::countWaitingByCustomer($eCustomer), 'un document lu attend son import');
		$this->assertEquals(0, DocumentLib::countWaitingByCustomer($this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE)), 'le document d\'un autre client ne compte pas');

		ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$this->assertEquals(0, DocumentLib::countWaitingByCustomer($eCustomer), 'un document importé n\'attend plus');

	}

	private function merge(\selling\Customer $eCustomerKept, \selling\Customer $eCustomerMerged): void {

		$this->assertTrue(ExternalSetting::isEnabled(\structure\StructureLib::getById($this->eStructure['id'])), 'l\'import de ventes peut exister pour la structure du test');

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge(
			\selling\CustomerLib::getById($eCustomerKept['id'], \selling\CustomerMergeLib::getSelection()),
			\selling\CustomerLib::getById($eCustomerMerged['id'], \selling\CustomerMergeLib::getSelection())
		);

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	/** Un prix unitaire saisi sur la première ligne, comme sur l'écran de vérification d'une commande. */
	private function setUnitPrice(Document $eDocument): Line {

		$eLine = LineLib::getByDocument($eDocument)->first();
		$eLine['unitPrice'] = 2.5;

		LineLib::update($eLine, ['unitPrice']);

		$this->assertEquals(2.5, $this->getUnitPrice($eLine));

		return $eLine;

	}

	private function getUnitPrice(Line $eLine): ?float {

		return Line::model()
			->select('unitPrice')
			->whereId($eLine['id'])
			->get()['unitPrice'];

	}

}
?>
