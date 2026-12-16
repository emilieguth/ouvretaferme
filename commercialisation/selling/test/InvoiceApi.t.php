<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Invoice
 * (commercialisation/selling/api/Invoice_0_1beta.a.php).
 *
 * Lancement : dev/test package=selling file=InvoiceApi
 */
class InvoiceApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new InvoiceModel();
	}

	/**
	 * Une facture générée, ouverte et sans règlement, posée par l'API.
	 *
	 * La génération est jouée sans son PDF : `InvoiceLib::generate()` passe par le moteur de rendu et
	 * dépose le fichier hors de la base, deux effets que la transaction du test n'annulerait pas. On en
	 * reprend les écritures que l'API observe : le numéro (`associateDocument()`), un document sans
	 * fichier, que la route de téléchargement ne lit pas, et le statut.
	 */
	private function getInvoice(): Invoice {

		return $this->once('invoiceGenerated', function() {

			$create = $this->createInvoice();

			$this->assertEquals(201, $create['status']);

			$eInvoice = InvoiceLib::getById($create['body']['id']);

			InvoiceLib::associateDocument($eInvoice);

			$eInvoice['content'] = new PdfContent();
			PdfContentCrud::create($eInvoice['content']);
			InvoiceLib::update($eInvoice, ['content']);

			InvoiceLib::updateStatus($eInvoice, Invoice::GENERATED);

			$eInvoice = Invoice::model()
				->select(['id', 'status', 'closed', 'customer', 'sales'])
				->whereId($create['body']['id'])
				->get();

			$this->assertEquals(Invoice::GENERATED, $eInvoice['status']);
			$this->assertFalse($eInvoice['closed'], 'la facture générée reste ouverte');

			return $eInvoice;

		});

	}

	/**
	 * Un client particulier, fabriqué par l'API : Customer::acceptInvoice() ne refuse que le point de
	 * vente, et getInvoiceErrors() ne contrôle siret et adresse que sur un professionnel.
	 */
	private function createCustomer(array $override = []): int {

		$country = $this->eStructure['legalCountry']['id'];

		$create = $this->callApi('POST', 'customer', body: $override + [
			'category' => Customer::PRIVATE,
			'firstName' => 'TEST API',
			'lastName' => 'Facture '.uniqid(),
			'commercialName' => NULL,
			'name' => NULL,
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL
		]);

		$this->assertEquals(201, $create['status']);

		return $create['body']['id'];

	}

	/**
	 * Une vente facturable, fabriquée pour le test : livrée, non facturée, d'un montant positif.
	 *
	 * Elle n'est plus cherchée en base. La dernière vente livrée non facturée y est un avoir aussi
	 * bien qu'une vente, et la facture qui en découle porte alors un total négatif : mesuré sur une
	 * copie de la production, la première retenue était à -17,94 €.
	 *
	 * @return array{sale: int, customer: int}
	 */
	private function createSaleToInvoice(array $customerOverride = []): array {

		$customer = $this->createCustomer($customerOverride);

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $customer,
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DELIVERED,
			'productsList' => [
				[
					'product' => NULL,
					'nature' => Item::SERVICE,
					'organic' => Item::NO,
					'qualities' => [],
					'name' => 'TEST API prestation',
					'packaging' => NULL,
					'locked' => Item::PRICE,
					'unit' => NULL,
					'unitPrice' => 10.0,
					'unitPriceInitial' => NULL,
					'number' => 1,
					'price' => NULL,
					'vatRate' => 20.0
				]
			]
		]);

		$this->assertEquals(201, $create['status']);

		return ['sale' => $create['body']['id'], 'customer' => $customer];

	}

	private function createInvoice(array $override = []): array {

		['sale' => $sale, 'customer' => $customer] = $this->createSaleToInvoice();

		return $this->callApi('POST', 'invoice', body: $override + [
			'customer' => $customer,
			'sales' => [$sale],
			'date' => date('Y-m-d'),
			// Requise dès que la facture porte un montant positif ('dueDate.check')
			'dueDate' => date('Y-m-d', strtotime('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

	}

	public function testList(): void {

		$this->getInvoice();

		$expected = Invoice::model()
			->whereStructure($this->eStructure)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'invoiceList', get: ['limit' => 0]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

	}

	/**
	 * Une facture de la seconde structure du décor, et son client. Les deux sont insérés par le modèle
	 * et non par leur Lib : `CustomerLib::create()` connecterait la base de cette structure et la
	 * migrerait hors de la transaction du test, et une facture ne se crée par le Lib que depuis des
	 * ventes de la structure connectée. `build()` n'a ici aucune saisie à valider.
	 */
	private function createInvoiceOther(): Invoice {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => 'Client de la seconde structure '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		$this->inStructure($eStructure, fn() => Customer::model()->insert($eCustomer));

		$eInvoice = new Invoice([
			'structure' => $eStructure,
			'customer' => $eCustomer,
			'profile' => Invoice::FINAL,
			'sales' => [],
			'deposits' => [],
			'taxes' => Invoice::INCLUDING,
			'hasVat' => TRUE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 0.0,
			'priceIncludingVat' => 0.0,
			'netPriceIncludingVat' => 0.0,
			'date' => \Clock::date(),
			'status' => Invoice::DRAFT,
		]);

		$this->inStructure($eStructure, fn() => Invoice::model()->insert($eInvoice));

		return $eInvoice;

	}

	public function testListExcludesOtherStructures(): void {

		$this->getInvoice();

		$eInvoiceOther = $this->createInvoiceOther();

		$response = $this->callApi('GET', 'invoiceList', get: ['limit' => 100]);

		$ids = array_column($response['body']['list'], 'id');

		$this->assertTrue(count($ids) > 0);

		$nOther = Invoice::model()
			->whereId('IN', $ids)
			->whereStructure('!=', $this->eStructure)
			->count();

		$this->assertEquals(0, $nOther);
		$this->assertFalse(in_array($eInvoiceOther['id'], $ids), 'la facture de la seconde structure est écartée de la liste');

	}

	/** L'historique et les règlements alourdiraient la liste : ils n'accompagnent qu'une facture. */
	public function testListHasNoEventsNorPayments(): void {

		$this->getInvoice();

		$response = $this->callApi('GET', 'invoiceList', get: ['limit' => 20]);

		$this->assertTrue(count($response['body']['list']) > 0);

		foreach($response['body']['list'] as $invoice) {
			$this->assertFalse(array_key_exists('events', $invoice));
			$this->assertFalse(array_key_exists('payments', $invoice));
			$this->assertTrue(array_key_exists('number', $invoice));
		}

	}

	public function testRead(): void {

		$eInvoice = $this->getInvoice();

		$this->assertTrue($eInvoice->notEmpty());

		$response = $this->callApi('GET', 'invoice/{id}', get: ['id' => $eInvoice['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eInvoice['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals(Invoice::GENERATED, $response['body']['status'] ?? NULL);

		// Les ventes facturées sortent comme la liste d'ids qu'elles sont
		$this->assertEquals($eInvoice['sales'], $response['body']['sales'] ?? NULL);

		$this->assertTrue(is_array($response['body']['events'] ?? NULL));
		$this->assertTrue(is_array($response['body']['payments'] ?? NULL));

		// La facturation électronique reste hors de cette ressource
		$this->assertFalse(array_key_exists('invoicing', $response['body']));
		$this->assertFalse(array_key_exists('content', $response['body']));
		$this->assertFalse(array_key_exists('createdAt', $response['body']));

	}

	/**
	 * Le PDF se télécharge sous la clé, sans session sur le site. La facture est confirmée par l'API
	 * plutôt que prise à getInvoice(), dont le document n'a pas de fichier : confirmée, elle n'a pas
	 * encore de document, et la génération se joue ensuite comme le cron la joue.
	 */
	public function testDownload(): void {

		$create = $this->createInvoice();

		$id = $create['body']['id'];

		$this->callApi('PATCH', 'invoice/{id}/confirm', body: [], get: ['id' => $id]);

		$waiting = $this->callApi('GET', 'invoice/{id}/download', get: ['id' => $id]);

		$this->assertEquals(412, $waiting['status']);
		$this->assertEquals('no_document', $waiting['body'][0]['code'] ?? NULL);

		$eInvoice = InvoiceLib::getById($id);
		$eInvoice['cSale'] = SaleLib::getByIds($eInvoice['sales']);

		InvoiceLib::generate($eInvoice);

		$response = $this->callApi('GET', 'invoice/{id}/download', get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(str_starts_with($response['body'] ?? '', '%PDF'));

	}

	/** Un brouillon n'a pas de document enregistré : son PDF se construit à la demande. */
	public function testDownloadDraft(): void {

		$create = $this->createInvoice();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('GET', 'invoice/{id}/download', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(str_starts_with($response['body'] ?? '', '%PDF'));

	}

	/**
	 * Le cycle complet d'un brouillon : créé, lu, puis supprimé. Une facture ne se crée pas vide — la
	 * liste des ventes est ce qui la définit.
	 */
	public function testCreateReadDelete(): void {

		$create = $this->createInvoice();

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Invoice::DRAFT, $create['body']['status'] ?? NULL);
		$this->assertEquals(1, count($create['body']['sales'] ?? []));
		$this->assertTrue(($create['body']['priceIncludingVat'] ?? 0) > 0);

		$id = $create['body']['id'];

		$this->assertEquals(200, $this->callApi('GET', 'invoice/{id}', get: ['id' => $id])['status']);

		$delete = $this->callApi('DELETE', 'invoice/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'invoice/{id}', get: ['id' => $id])['status']);

	}

	/** Confirmer, c'est demander le document : la génération suit dans la foulée. */
	public function testConfirm(): void {

		$create = $this->createInvoice();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('PATCH', 'invoice/{id}/confirm', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(in_array($response['body']['status'] ?? NULL, [Invoice::CONFIRMED, Invoice::GENERATED]));

	}

	/** Une facture générée ne se supprime plus : elle porte un numéro, qui ne se libère pas. */
	public function testDeleteRejectsGenerated(): void {

		$eInvoice = $this->getInvoice();

		$response = $this->callApi('DELETE', 'invoice/{id}', get: ['id' => $eInvoice['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_delete', $response['body'][0]['code'] ?? NULL);

	}

	/** Une facture déjà générée ne se confirme pas une seconde fois. */
	public function testConfirmRejectsGenerated(): void {

		$eInvoice = $this->getInvoice();

		$response = $this->callApi('PATCH', 'invoice/{id}/confirm', body: [], get: ['id' => $eInvoice['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_status_confirmed', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente déjà facturée ne se refacture pas : c'est 'sales.check' qui l'écarte. */
	public function testCreateRejectsInvoicedSale(): void {

		$eInvoice = $this->getInvoice();

		$response = $this->callApi('POST', 'invoice', body: [
			'customer' => $eInvoice['customer']['id'],
			'sales' => $eInvoice['sales'],
			'date' => date('Y-m-d'),
			'dueDate' => date('Y-m-d', strtotime('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(400, $response['status']);

	}

	public function testCreateRejectsMissingCustomer(): void {

		$response = $this->callApi('POST', 'invoice', body: [
			'sales' => [],
			'date' => date('Y-m-d'),
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_customer', $response['body'][0]['code'] ?? NULL);

	}

	/** Un point de vente ne se facture pas (Customer::acceptInvoice()). */
	public function testCreateRejectsCollectiveCustomer(): void {

		$eCustomer = $this->getCustomerOther();

		$this->assertEquals(Customer::COLLECTIVE, $eCustomer['destination']);

		$response = $this->callApi('POST', 'invoice', body: [
			'customer' => $eCustomer['id'],
			'sales' => [],
			'date' => date('Y-m-d'),
			'dueDate' => date('Y-m-d', strtotime('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_invoice', $response['body'][0]['code'] ?? NULL);

	}

	/** Une facture émise ne se réécrit pas : seul le commentaire reste modifiable. */
	/**
	 * Le message du SIRET manquant est écrit pour l'écran, avec un saut de ligne et un bouton qui mène à
	 * la fiche du client : sous une clé, il sort en texte, sans le bouton.
	 */
	public function testCreateRejectsProCustomerWithoutSiret(): void {

		$this->assertEquals(\user\UserSetting::FR, $this->eStructure['legalCountry']['id'], 'le décor est une structure française, seule à exiger le SIRET');

		['sale' => $sale, 'customer' => $customer] = $this->createSaleToInvoice([
			'category' => Customer::PRO,
			'commercialName' => 'TEST API sans SIRET '.uniqid(),
			'invoiceStreet1' => '1 rue du Test',
			'invoicePostcode' => '35000',
			'invoiceCity' => 'Rennes'
		]);

		$response = $this->callApi('POST', 'invoice', body: [
			'customer' => $customer,
			'sales' => [$sale],
			'date' => date('Y-m-d'),
			'dueDate' => date('Y-m-d', strtotime('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(400, $response['status']);

		$errors = array_column($response['body'], 'message', 'code');
		$message = $errors['Customer::siret.invoice'] ?? NULL;

		$this->assertTrue(is_string($message) and str_contains($message, 'SIRET'), 'le refus du SIRET manquant porte son message');
		$this->assertEquals(strip_tags((string)$message), $message, 'le message ne porte aucune balise');
		$this->assertFalse(str_contains((string)$message, 'Modifier le client'), 'le bouton de l\'écran tombe avec son libellé');

	}

	public function testUpdateOnlyComment(): void {

		$eInvoice = $this->getInvoice();

		$update = $this->callApi('PUT', 'invoice/{id}', body: [
			'comment' => 'TEST API commentaire'
		], get: ['id' => $eInvoice['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('TEST API commentaire', $update['body']['comment'] ?? NULL);

		$rejected = $this->callApi('PUT', 'invoice/{id}', body: [
			'properties' => ['date'],
			'date' => date('Y-m-d')
		], get: ['id' => $eInvoice['id']]);

		$this->assertEquals(400, $rejected['status']);
		$this->assertEquals('property_not_allowed', $rejected['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une vente confirmée de 21,10 € et un règlement de 5 € posé par l'API, encaissé ou non selon
	 * `$status`.
	 *
	 * @return array{sale: int, payment: int}
	 */
	private function createSaleWithPayment(string $status): array {

		$sale = $this->callApi('POST', 'sale', body: [
			'customer' => $this->createCustomer(),
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => [
				[
					'product' => $this->getProduct()['id'],
					'nature' => Item::GOOD,
					'organic' => Item::NO,
					'qualities' => [],
					'name' => NULL,
					'packaging' => NULL,
					'locked' => Item::PRICE,
					'unit' => NULL,
					'unitPrice' => 10.0,
					'unitPriceInitial' => NULL,
					'number' => 2,
					'price' => NULL,
					'vatRate' => 5.5
				]
			]
		]);

		$this->assertEquals(201, $sale['status']);

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		$payments = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'amountIncludingVat' => 5.0,
					'status' => $status,
					'paidAt' => ($status === \payment\Payment::PAID) ? \Clock::date() : NULL
				]
			]
		], get: ['id' => $sale['body']['id']]);

		$this->assertEquals(200, $payments['status']);

		// Un acompte encaissé, moindre que le total, laisse la vente partiellement payée
		if($status === \payment\Payment::PAID) {
			$this->assertEquals(Sale::PARTIAL_PAID, $payments['body']['paymentStatus'] ?? NULL);
		}

		return ['sale' => $sale['body']['id'], 'payment' => $payments['body']['payments'][0]['id']];

	}

	/**
	 * La facture d'acompte, de bout en bout par l'API : une vente confirmée, un règlement encaissé
	 * d'avance qui la laisse partiellement payée, puis la facture adossée à ce règlement.
	 */
	public function testCreateDeposit(): void {

		['sale' => $sale, 'payment' => $payment] = $this->createSaleWithPayment(\payment\Payment::PAID);

		// La forme que la réécriture du serveur transmet : le nom de la route arrive comme un identifiant.
		$deposit = $this->callApi('POST', 'invoice/{id}', body: [
			'payment' => $payment,
			'date' => date('Y-m-d'),
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		], get: ['id' => 'deposit']);

		$this->assertEquals(201, $deposit['status']);
		$this->assertEquals(Invoice::DEPOSIT, $deposit['body']['profile'] ?? NULL);
		$this->assertEquals($sale, $deposit['body']['depositSale'] ?? NULL);
		$this->assertEquals($payment, $deposit['body']['depositPayment'] ?? NULL);

	}

	/** Un règlement qui n'a pas été encaissé ne se facture pas en acompte (Payment::acceptDeposit()). */
	public function testCreateDepositRejectsUnpaidPayment(): void {

		['payment' => $payment] = $this->createSaleWithPayment(\payment\Payment::NOT_PAID);

		$response = $this->callApi('POST', 'invoice/deposit', body: [
			'payment' => $payment,
			'date' => date('Y-m-d'),
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_deposit', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Un règlement d'une autre structure est inconnu, quel que soit son état : refusé en 412 parce
	 * qu'il n'est pas encaissé, il attesterait qu'un règlement porte cet identifiant ailleurs.
	 */
	public function testCreateDepositRejectsOtherStructurePayment(): void {

		['payment' => $payment] = $this->createSaleWithPayment(\payment\Payment::NOT_PAID);

		// Le décor déplace le règlement sans build() : aucun formulaire ne change la structure d'un
		// règlement, c'est précisément la situation qu'aucun chemin du produit ne fabrique.
		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$this->inStructure($eStructureOther, fn() => \payment\Payment::model()->update(
			new \payment\Payment(['id' => $payment]),
			['structure' => $eStructureOther]
		));

		$response = $this->callApi('POST', 'invoice/deposit', body: [
			'payment' => $payment,
			'date' => \Clock::date(),
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_payment', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateDepositRejectsMissingPayment(): void {

		$response = $this->callApi('POST', 'invoice/deposit', body: [
			'date' => date('Y-m-d'),
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_payment', $response['body'][0]['code'] ?? NULL);

	}

	/** Les règlements se remplacent en bloc, comme sur une vente. */
	public function testPayments(): void {

		$eInvoice = $this->getInvoice();

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		$this->assertTrue($eMethod->notEmpty());

		$response = $this->callApi('PATCH', 'invoice/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'amountIncludingVat' => 1.0,
					'status' => \payment\Payment::PAID,
					'paidAt' => date('Y-m-d')
				]
			]
		], get: ['id' => $eInvoice['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, count($response['body']['payments'] ?? []));
		$this->assertEquals(1.0, $response['body']['payments'][0]['amountIncludingVat'] ?? NULL);

	}

}
?>
