<?php
namespace selling;

/**
 * L'adresse de facturation électronique saisie à la création d'une facture rejoint la fiche du client,
 * sauf quand la fiche en porte déjà une : une saisie ponctuelle ne remplace pas l'adresse que
 * l'utilisateur a choisie pour le client.
 *
 * À partir du 01/09/2027, une facture entre une structure et un client professionnel établis en
 * France ne se crée plus sans ses adresses électroniques.
 *
 * Lancement : dev/test package=selling file=InvoiceCustomerElectronicAddress
 */
class InvoiceCustomerElectronicAddressTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createInvoice(Customer $eCustomer, ?string $customerElectronicAddress, ?string $structureElectronicAddress = NULL): Invoice {

		$eSale = $this->createSale($eCustomer);

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eCustomer,
			'customerElectronicAddress' => $customerElectronicAddress,
			'structureElectronicAddress' => $structureElectronicAddress,
			'status' => Invoice::DRAFT,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		InvoiceLib::create($eInvoice);

		return $eInvoice;

	}

	public function testTheAddressJoinsACustomerWithout(): void {

		$eCustomer = CustomerLib::getById($this->getCustomerPro()['id']);

		$this->assertEquals(NULL, $eCustomer['electronicAddress'], 'le client du décor n\'a pas d\'adresse');

		$this->createInvoice($eCustomer, '0225:123456789');

		$this->assertEquals('0225:123456789', CustomerLib::getById($eCustomer['id'])['electronicAddress'], 'l\'adresse saisie sur la facture est enregistrée sur le client');

	}

	public function testTheAddressOfTheCustomerIsKept(): void {

		$eCustomer = CustomerLib::getById($this->getCustomerPro()['id']);
		$eCustomer['electronicAddress'] = '0225:987654321';

		CustomerLib::update($eCustomer, ['electronicAddress']);

		$this->createInvoice($eCustomer, '0225:123456789');

		$this->assertEquals('0225:987654321', CustomerLib::getById($eCustomer['id'])['electronicAddress'], 'l\'adresse du client n\'est pas remplacée');

	}

	private function acceptsEmptyAddress(string $property, Customer $eCustomer = new Customer(), \structure\Structure $eStructure = new \structure\Structure()): bool {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomerProComplete();
		}

		$eInvoice = InvoiceLib::getNew($eStructure, Invoice::FINAL);
		$eInvoice['customer'] = $eCustomer;

		$fw = new \FailWatch();

		$eInvoice->build([$property], [$property => '']);

		return $fw->ok();

	}

	public function testTheAddressesAreOptionalUntilSeptember2027(): void {

		$this->setClock('2027-08-31 23:00:00');

		$this->assertTrue($this->acceptsEmptyAddress('customerElectronicAddress'), 'l\'adresse du client est facultative la veille');
		$this->assertTrue($this->acceptsEmptyAddress('structureElectronicAddress'), 'la vôtre aussi');

	}

	public function testTheAddressesAreMandatoryFromSeptember2027(): void {

		$this->setClock('2027-09-01 08:00:00');

		$this->assertFalse($this->acceptsEmptyAddress('customerElectronicAddress'), 'l\'adresse du client est exigée le jour même');
		$this->assertFalse($this->acceptsEmptyAddress('structureElectronicAddress'), 'la vôtre aussi');

	}

	/**
	 * Un professionnel identifiable, avec SIRET et adresse postale : getInvoiceErrors() le laisse passer,
	 * seule l'adresse électronique reste à juger.
	 */
	private function getCustomerProComplete(): Customer {

		$eCustomer = CustomerLib::getById($this->getCustomerPro()['id']);
		$eCustomer['siret'] = '00000005900014';
		$eCustomer['invoiceStreet1'] = '1 rue du Décor';
		$eCustomer['invoicePostcode'] = '63000';
		$eCustomer['invoiceCity'] = 'Clermont-Ferrand';
		$eCustomer['destination'] = Customer::INDIVIDUAL;

		CustomerLib::update($eCustomer, ['siret', 'invoiceStreet1', 'invoicePostcode', 'invoiceCity', 'destination']);

		return CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * Dit si la facturation mensuelle de ce client lève ce refus.
	 */
	private function refusesMonthly(Customer $eCustomer, string $failName, \structure\Structure $eStructure = new \structure\Structure()): bool {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		$eSale = $this->createSale($eCustomer);

		$eInvoice = new Invoice([
			'structure' => $eStructure,
			'date' => \Clock::date(),
		]);

		$fw = new \FailWatch();

		try {
			InvoiceLib::buildCollectionForInvoice($eStructure, $eInvoice, [(string)$eSale['id']]);
		} catch(\FailAction) {
		}

		return $fw->has($failName);

	}

	public function testAProWithoutAddressCanBeInvoicedMonthlyUntilSeptember2027(): void {

		$this->setClock('2027-08-31 23:00:00');

		$eCustomer = $this->getCustomerProComplete();

		$this->assertEquals([], $eCustomer->getElectronicInvoiceErrors($this->eStructure), 'la veille, rien n\'est exigé');
		$this->assertFalse($this->refusesMonthly($eCustomer, 'Customer::electronicAddress.invoice'), 'la facturation mensuelle passe');

	}

	public function testAProWithoutAddressIsRefusedFromSeptember2027(): void {

		$this->setClock('2027-09-01 08:00:00');

		$eCustomer = $this->getCustomerProComplete();

		$this->assertEquals(['selling\Customer::electronicAddress.invoice'], $eCustomer->getElectronicInvoiceErrors($this->eStructure), 'le jour même, l\'adresse du client est exigée');
		$this->assertTrue($this->refusesMonthly($eCustomer, 'Customer::electronicAddress.invoice'), 'et le serveur refuse la facturation mensuelle');

		$eCustomer['electronicAddress'] = '0225:000000059';

		$this->assertEquals([], $eCustomer->getElectronicInvoiceErrors($this->eStructure), 'avec une adresse sur la fiche, le client passe');

	}

	public function testAPrivateCustomerIsNeverAsked(): void {

		$this->setClock('2027-09-01 08:00:00');

		$this->assertEquals([], CustomerLib::getById($this->getCustomer()['id'])->getElectronicInvoiceErrors($this->eStructure), 'un particulier n\'a pas d\'adresse électronique');

	}

	/**
	 * Un professionnel établi hors de France, sans SIRET : sa facture ne passe pas par une plateforme
	 * agréée (CGI, art. 289 bis, I), ni son adresse ni la vôtre ne sont exigées.
	 */
	private function getCustomerProAbroad(): Customer {

		$eCustomer = $this->getCustomerProComplete();
		$eCustomer['siret'] = NULL;
		$eCustomer['invoiceCountry'] = \user\CountryLib::getByCode('IE');

		// Sans build() : il ne vérifie que le format du SIRET et l'existence du pays, que remplissent d'office un SIRET vide et un pays lu en base.
		CustomerLib::update($eCustomer, ['siret', 'invoiceCountry']);

		return CustomerLib::getById($eCustomer['id']);

	}

	public function testACustomerAbroadIsNeverAsked(): void {

		$this->setClock('2027-09-01 08:00:00');

		$eCustomer = $this->getCustomerProAbroad();

		$this->assertFalse($eCustomer->isElectronicInvoicing($this->eStructure), 'un client établi en Irlande ne reçoit pas ses factures par une plateforme agréée');
		$this->assertEquals([], $eCustomer->getElectronicInvoiceErrors($this->eStructure), 'son adresse n\'est pas exigée');
		$this->assertTrue($this->acceptsEmptyAddress('structureElectronicAddress', $eCustomer), 'la vôtre non plus');
		$this->assertTrue($this->acceptsEmptyAddress('customerElectronicAddress', $eCustomer), 'ni la sienne à la création');
		$this->assertFalse($this->refusesMonthly($eCustomer, 'Invoice::structureElectronicAddress.empty'), 'et la facturation mensuelle passe');

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
		$eInvoice['customer'] = $eCustomer;

		$this->assertEquals([], $eInvoice->getElectronicAddressProperties(), 'le formulaire ne demande aucune adresse');

	}

	public function testASiretWithACountryAbroadIsNotEnough(): void {

		$this->setClock('2027-09-01 08:00:00');

		$eCustomer = $this->getCustomerProComplete();
		$eCustomer['invoiceCountry'] = \user\CountryLib::getByCode('IE');

		$this->assertFalse($eCustomer->isElectronicInvoicing($this->eStructure), 'le SIRET seul ne fait pas un client établi en France');

	}

	public function testAStructureAbroadIsNeverAsked(): void {

		$this->setClock('2027-09-01 08:00:00');

		// Une copie en mémoire : le pays du siège est la seule chose que la borne lit sur la structure.
		$eStructure = clone $this->eStructure;
		$eStructure['legalCountry'] = \user\CountryLib::getByCode('BE');

		$eCustomer = $this->getCustomerProComplete();

		$this->assertTrue($eCustomer->isElectronicInvoicing($this->eStructure), 'le client du décor est soumis à une structure française');
		$this->assertFalse($eCustomer->isElectronicInvoicing($eStructure), 'mais pas à une structure belge');
		$this->assertEquals([], $eCustomer->getElectronicInvoiceErrors($eStructure), 'la structure belge n\'a pas à demander son adresse');
		$this->assertTrue($this->acceptsEmptyAddress('structureElectronicAddress', $eCustomer, $eStructure), 'ni à porter la sienne');
		$this->assertFalse($this->refusesMonthly($eCustomer, 'Invoice::structureElectronicAddress.empty', $eStructure), 'et sa facturation mensuelle passe');
		$this->assertFalse($this->refusesMonthly($eCustomer, 'Customer::electronicAddress.invoice', $eStructure), 'sans adresse du client');

	}

	/**
	 * Une facture prête à partir, montée en mémoire : seul son client change d'un cas à l'autre.
	 */
	private function acceptsInvoicing(Customer $eCustomer): bool {

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
		$eInvoice->merge([
			'customer' => $eCustomer,
			'status' => Invoice::GENERATED,
			'content' => new PdfContent(['id' => 1]),
			'dueDate' => '2027-10-01',
			'priceExcludingVat' => 100.0,
		]);

		return $eInvoice->acceptInvoicing();

	}

	public function testOnlyACustomerInTheScopeIsSentToThePlatform(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure '.static::STRUCTURE.' émet par une plateforme agréée') === FALSE) {
			return;
		}

		$this->assertTrue($this->acceptsInvoicing($this->getCustomerProComplete()), 'la facture d\'un pro français avec SIRET part par la plateforme');
		$this->assertFalse($this->acceptsInvoicing($this->getCustomerProAbroad()), 'celle d\'un pro établi en Irlande non, et l\'écran ne propose pas de la configurer');

	}

	public function testAFrenchProWithoutSiretStaysInTheScope(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure '.static::STRUCTURE.' émet par une plateforme agréée') === FALSE) {
			return;
		}

		$this->setClock('2027-09-01 08:00:00');

		// Le SIRET retiré en mémoire seulement : c'est la donnée qui manque, pas une fiche à écrire.
		$eCustomer = $this->getCustomerProComplete();
		$eCustomer['siret'] = NULL;

		$this->assertTrue($eCustomer->isElectronicInvoicing($this->eStructure), 'un pro français sans SIRET reste dans le champ');
		$this->assertTrue($this->acceptsInvoicing($eCustomer), 'sa facture garde le chemin qui lui fait saisir son SIRET');
		$this->assertEquals(['selling\Customer::siret.invoice'], $eCustomer->getInvoiceErrors(), 'à la création, c\'est le SIRET qui est réclamé');
		$this->assertEquals([], $eCustomer->getElectronicInvoiceErrors($this->eStructure), 'et pas encore son adresse électronique');

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
		$eInvoice['customer'] = $eCustomer;

		$this->assertEquals(['structureElectronicAddress'], $eInvoice->getElectronicAddressProperties(), 'le formulaire demande la vôtre seulement');

	}

	/**
	 * Une facture dont les deux adresses sont posées, relue comme la page du panneau la lit : le panneau
	 * montre alors les deux adresses, et le client porte déjà la sienne.
	 */
	private function createInvoiceToConfigure(): Invoice {

		$eCustomer = $this->getCustomerProComplete();
		$eCustomer['electronicAddress'] = '0225:000000059';

		CustomerLib::update($eCustomer, ['electronicAddress']);

		$eInvoice = $this->createInvoice($eCustomer, '0225:000000059', $this->getStructureElectronicAddress());

		return InvoiceLib::getById($eInvoice['id']);

	}

	private function getStructureElectronicAddress(): string {
		return '0225:'.mb_substr($this->eStructure['siret'], 0, 9);
	}

	public function testAModifiedAddressJoinsTheCustomer(): void {

		$eInvoice = $this->createInvoiceToConfigure();

		$properties = InvoicingLib::prepareElectronicAddresses($eInvoice, [
			'customerElectronicAddress' => '0225:000000059_ACHATS',
			'structureElectronicAddress' => $this->getStructureElectronicAddress(),
		]);

		$this->assertEquals(['customerElectronicAddress', 'structureElectronicAddress'], $properties, 'le panneau porte les deux adresses');
		$this->assertEquals('0225:000000059_ACHATS', InvoiceLib::getById($eInvoice['id'])['customerElectronicAddress'], 'la facture prend l\'adresse saisie');
		$this->assertEquals('0225:000000059_ACHATS', CustomerLib::getById($eInvoice['customer']['id'])['electronicAddress'], 'la fiche du client aussi, sans case à cocher');

	}

	public function testAnUnchangedAddressWritesNothingOnTheCustomer(): void {

		$eInvoice = $this->createInvoiceToConfigure();

		// La fiche change en base derrière l'élément chargé : si la saisie, égale à l'adresse chargée,
		// écrivait sur la fiche, elle remplacerait cette valeur.
		$eCustomer = CustomerLib::getById($eInvoice['customer']['id']);
		$eCustomer['electronicAddress'] = '0225:000000059_TEMOIN';

		CustomerLib::update($eCustomer, ['electronicAddress']);

		InvoicingLib::prepareElectronicAddresses($eInvoice, [
			'customerElectronicAddress' => '0225:000000059',
			'structureElectronicAddress' => $this->getStructureElectronicAddress(),
		]);

		$this->assertEquals('0225:000000059_TEMOIN', CustomerLib::getById($eInvoice['customer']['id'])['electronicAddress'], 'une adresse inchangée n\'écrit rien sur la fiche');

	}

	public function testAnOutdatedInvoiceAddressDoesNotOverwriteTheCustomer(): void {

		$eInvoice = $this->createInvoiceToConfigure();

		// La fiche a été corrigée après la facture : le panneau préremplit l'adresse de la facture,
		// et l'utilisateur la valide sans y toucher.
		$eCustomer = CustomerLib::getById($eInvoice['customer']['id']);
		$eCustomer['electronicAddress'] = '0225:000000059_NEUVE';

		CustomerLib::update($eCustomer, ['electronicAddress']);

		$eInvoice = InvoiceLib::getById($eInvoice['id']);

		InvoicingLib::prepareElectronicAddresses($eInvoice, [
			'customerElectronicAddress' => '0225:000000059',
			'structureElectronicAddress' => $this->getStructureElectronicAddress(),
		]);

		$this->assertEquals('0225:000000059_NEUVE', CustomerLib::getById($eInvoice['customer']['id'])['electronicAddress'], 'l\'adresse de la facture, validée sans modification, ne remplace pas celle de la fiche');

	}

	public function testSpacesAroundAnUnchangedAddressDoNotOverwriteTheCustomer(): void {

		$eInvoice = $this->createInvoiceToConfigure();

		$eCustomer = CustomerLib::getById($eInvoice['customer']['id']);
		$eCustomer['electronicAddress'] = '0225:000000059_NEUVE';

		CustomerLib::update($eCustomer, ['electronicAddress']);

		$eInvoice = InvoiceLib::getById($eInvoice['id']);

		// L'adresse préremplie recollée avec des espaces : build() les rogne, ce n'est pas une modification
		InvoicingLib::prepareElectronicAddresses($eInvoice, [
			'customerElectronicAddress' => ' 0225:000000059 ',
			'structureElectronicAddress' => $this->getStructureElectronicAddress(),
		]);

		$this->assertEquals('0225:000000059_NEUVE', CustomerLib::getById($eInvoice['customer']['id'])['electronicAddress'], 'une adresse inchangée à des espaces près ne remplace pas celle de la fiche');

	}

	public function testNoAddressLeavesTheCustomerAlone(): void {

		$eCustomer = CustomerLib::getById($this->getCustomerPro()['id']);

		$this->createInvoice($eCustomer, NULL);

		$this->assertEquals(NULL, CustomerLib::getById($eCustomer['id'])['electronicAddress'], 'sans saisie, rien n\'est écrit');

	}

}
?>
