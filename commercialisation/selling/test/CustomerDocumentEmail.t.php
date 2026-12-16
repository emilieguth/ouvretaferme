<?php
namespace selling;

/**
 * Les trois champs d'envoi des documents d'un client portent chacun une ou plusieurs adresses, séparées par
 * des virgules (chantier vente, lot 3-documents). Le test tient la saisie (normalisation, refus qui nomme
 * l'adresse, plafond), le repli sur l'adresse principale, l'API qui passe par les mêmes étapes, puis les
 * envois : un message par adresse, la copie cachée sur le premier seulement, qu'elle vienne du réglage de la
 * structure ou de l'appelant.
 *
 * En dev, un envoi dont l'adresse est dans `MailSetting::$devSendOnly` s'enregistre puis part chez le
 * fournisseur. Les envois du test listent leurs adresses en `example.org`, et les requêtes HTTP sont fermées
 * (`CurlLib::setLocked()`) : l'e-mail s'enregistre, le fournisseur n'est jamais appelé, et le refus que
 * chaque envoi signale alors se compte au lieu de remonter. Tout s'annule avec la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CustomerDocumentEmail
 */
class CustomerDocumentEmailTest extends \catalog\CatalogFixtureTest {

	const FIRST = 'zztest.documents.compta@example.org';
	const SECOND = 'zztest.documents.direction@example.org';
	const CALLER_BCC = 'zztest.documents.appelant@example.org';

	private array $devSendOnlyInitial = [];

	private bool $documentCopyInitial;

	private array $hashes = [];

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->devSendOnlyInitial = \mail\MailSetting::$devSendOnly;
		$this->documentCopyInitial = $this->eStructure->conf(Configuration::class)['documentCopy'];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnlyInitial;
		\util\CurlLib::setLocked(FALSE);

		// Le fichier du PDF s'écrit dans le stockage, que l'annulation de la transaction ne retire pas
		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\PdfContentUi()->getBasenameByHash($hash));
		}

		$this->hashes = [];

		// La configuration est mémoïsée par structure : la remettre, sinon les méthodes suivantes la liraient changée
		$this->eStructure->conf(Configuration::class)['documentCopy'] = $this->documentCopyInitial;

		parent::tearDown();

	}

	private function buildEmails(Customer $eCustomer, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eCustomer->build(['orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail'], $input + [
			'orderFormEmail' => NULL,
			'deliveryNoteEmail' => NULL,
			'invoiceEmail' => NULL,
		]);

		return $fw;

	}

	/**
	 * Un client professionnel : celui du décor commun est un point de vente, à qui ni le formulaire ni
	 * l'API ne proposent les trois champs (CustomerLib::getPropertiesUpdate()).
	 */
	private function createCustomer(?string $email = 'zztest.documents.principal@example.org'): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRO,
			'destination' => Customer::INDIVIDUAL,
			'commercialName' => 'Client des documents '.uniqid(),
			'email' => $email,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return CustomerLib::getById($eCustomer['id']);

	}

	private function getCustomerWithEmails(array $input, ?string $email = 'zztest.documents.principal@example.org'): Customer {

		$eCustomer = $this->createCustomer($email);

		$fw = $this->buildEmails($eCustomer, $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CustomerLib::update($eCustomer, ['orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail']);

		return CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * Les e-mails enregistrés pour le client, dans l'ordre d'envoi, chacun en [destinataire, copie cachée].
	 */
	private function getEmails(Customer $eCustomer): array {

		return \mail\Email::model()
			->select(['to', 'bcc'])
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\mail\Email $eEmail) => [$eEmail['to'], $eEmail['bcc']]);

	}

	/**
	 * Joue un envoi avec les adresses du test dans la liste de dev et les requêtes HTTP fermées, et rend les
	 * refus signalés, un par e-mail que le fournisseur aurait reçu.
	 */
	private function send(\Closure $send): array {

		\mail\MailSetting::$devSendOnly = [self::FIRST, self::SECOND, self::CALLER_BCC, $this->eStructure['legalEmail']];
		\util\CurlLib::setLocked(TRUE);

		$errors = [];

		set_error_handler(function(int $code, string $message) use(&$errors): bool {
			$errors[] = $message;
			return TRUE;
		});

		try {
			$send();
		} finally {
			restore_error_handler();
		}

		return $errors;

	}

	private function createDeliveryNote(Sale $eSale): void {

		// Sans build() ni PdfLib::generateBusiness(), dont le rendu demande Chrome : un bon de livraison du jour,
		// jamais envoyé, dont le contenu est un PDF minimal
		$ePdf = new Pdf([
			'type' => Pdf::DELIVERY_NOTE,
			'sale' => $eSale,
			'name' => 'BL-AI-'.uniqid(),
			'crc32' => $eSale['crc32'],
			'structure' => $eSale['structure'],
			'content' => PdfLib::generateDocument(\invoicing\FacturxReadTest::getPdf()),
			'version' => 1,
			'emailedAt' => NULL,
			'createdAt' => Pdf::model()->now(),
		]);

		Pdf::model()->insert($ePdf);

		$this->deleteContentAfter($ePdf['content']);

	}

	private function deleteContentAfter(PdfContent $ePdfContent): void {

		PdfContent::model()
			->select('hash')
			->get($ePdfContent);

		$this->hashes[] = $ePdfContent['hash'];

	}

	public function testListIsNormalized(): void {

		$eCustomer = $this->createCustomer();

		$fw = $this->buildEmails($eCustomer, [
			'orderFormEmail' => ' '.self::FIRST.' ;'.self::SECOND.', '.mb_strtoupper(self::FIRST).',, ',
			'deliveryNoteEmail' => ' , ; ',
			'invoiceEmail' => self::FIRST,
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(self::FIRST.', '.self::SECOND, $eCustomer['orderFormEmail'], 'points-virgules réécrits, espaces, vides et doublon de casse retirés');
		$this->assertEquals(NULL, $eCustomer['deliveryNoteEmail'], 'une liste sans adresse vaut vide');
		$this->assertEquals(self::FIRST, $eCustomer['invoiceEmail'], 'une seule adresse reste telle quelle');

	}

	public function testRefusalNamesTheAddress(): void {

		$eCustomer = $this->createCustomer();

		$fw = $this->buildEmails($eCustomer, [
			'invoiceEmail' => self::FIRST.', direction@biocoop-cournon, <b>x</b>@example.org',
		]);

		$this->assertTrue($fw->has('Customer::invoiceEmail.email'), json_encode($fw->get()));
		$this->assertEquals([['Customer::invoiceEmail.email', 'invoiceEmail']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'un seul refus, rattaché au champ');
		$this->assertEquals(['email' => 'direction@biocoop-cournon'], $fw->get()[0][2], 'le refus nomme la première adresse refusée');

		// Le message reprend l'adresse saisie : elle s'échappe
		$fw = $this->buildEmails($eCustomer, [
			'invoiceEmail' => '<b>x</b>@example.org',
		]);

		$message = $fw->format()[0][1];
		$this->assertTrue(str_contains($message, '&lt;b&gt;x&lt;/b&gt;@example.org'), $message);

	}

	public function testMax(): void {

		$eCustomer = $this->createCustomer();

		$emails = array_map(fn(int $position) => 'zztest.documents.'.$position.'@example.org', range(1, SellingSetting::CUSTOMER_DOCUMENT_EMAILS + 1));

		$fw = $this->buildEmails($eCustomer, ['deliveryNoteEmail' => implode(', ', array_slice($emails, 0, SellingSetting::CUSTOMER_DOCUMENT_EMAILS))]);
		$this->assertTrue($fw->ok(), 'le plafond est admis : '.json_encode($fw->get()));

		$fw = $this->buildEmails($eCustomer, ['deliveryNoteEmail' => implode(', ', $emails)]);
		$this->assertEquals(['Customer::deliveryNoteEmail.max'], array_column($fw->get(), 1), 'une adresse de plus est refusée');

		// Un doublon ne compte pas : la liste est normalisée avant d'être comptée
		$fw = $this->buildEmails($eCustomer, ['deliveryNoteEmail' => implode(', ', array_slice($emails, 0, SellingSetting::CUSTOMER_DOCUMENT_EMAILS)).', '.$emails[0]]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	public function testDocumentEmailsFallBackOnEmail(): void {

		$eCustomer = new Customer([
			'email' => self::SECOND,
			'orderFormEmail' => self::FIRST.', '.self::SECOND,
			'deliveryNoteEmail' => NULL,
			'invoiceEmail' => self::FIRST,
		]);

		$this->assertEquals([self::FIRST, self::SECOND], $eCustomer->getDocumentEmails(Pdf::ORDER_FORM));
		$this->assertEquals([self::SECOND], $eCustomer->getDocumentEmails(Pdf::DELIVERY_NOTE), 'champ vide : l\'adresse principale');
		$this->assertEquals([self::FIRST], $eCustomer->getDocumentEmails(Pdf::INVOICE));

		$eCustomer['email'] = NULL;
		$this->assertEquals([], $eCustomer->getDocumentEmails(Pdf::DELIVERY_NOTE), 'ni champ ni adresse principale');

	}

	public function testApi(): void {

		$eCustomer = $this->createCustomer();

		$update = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['invoiceEmail'],
			'invoiceEmail' => self::FIRST.'; '.self::SECOND,
		], get: ['id' => $eCustomer['id']]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertEquals(self::FIRST.', '.self::SECOND, $update['body']['invoiceEmail'] ?? NULL, 'l\'API normalise comme le web');

		$refused = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['invoiceEmail'],
			'invoiceEmail' => self::FIRST.', pas-une-adresse',
		], get: ['id' => $eCustomer['id']]);

		$this->assertEquals(400, $refused['status']);
		$this->assertEquals(['Customer::invoiceEmail.email'], array_column($refused['body'], 'code'));

		// Un tableau à la place de la chaîne tombe au contrôle du schéma, avant les étapes qui découpent la liste
		$array = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['invoiceEmail'],
			'invoiceEmail' => [self::FIRST, self::SECOND],
		], get: ['id' => $eCustomer['id']]);

		$this->assertEquals(400, $array['status'], json_encode($array['body']));
		$this->assertEquals(['Customer::invoiceEmail.check'], array_column($array['body'], 'code'));

		$this->assertEquals(self::FIRST.', '.self::SECOND, CustomerLib::getById($eCustomer['id'])['invoiceEmail'], 'les refus n\'ont rien écrit');

	}

	public function testDeliveryNoteGoesToEachAddressWithOneCopy(): void {

		$eCustomer = $this->getCustomerWithEmails(['deliveryNoteEmail' => self::FIRST.', '.self::SECOND]);
		$eSale = $this->createSale($eCustomer);
		$this->createDeliveryNote($eSale);

		$this->eStructure->conf(Configuration::class)['documentCopy'] = TRUE;

		$fw = new \FailWatch();
		$errors = $this->send(fn() => PdfLib::sendEmailBySale($this->eStructure, SaleLib::getById($eSale['id']), Pdf::DELIVERY_NOTE));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(2, count($errors), 'deux e-mails remis au fournisseur, fermé : '.json_encode($errors));

		$this->assertEquals([
			[self::FIRST, $this->eStructure['legalEmail']],
			[self::SECOND, NULL],
		], $this->getEmails($eCustomer), 'un e-mail par adresse, la copie de la structure sur le premier seulement');

	}

	public function testInvoiceGoesToEachAddressWithTheCallerCopy(): void {

		$eCustomer = $this->getCustomerWithEmails(['invoiceEmail' => self::FIRST.', '.self::SECOND]);

		$this->eStructure->conf(Configuration::class)['documentCopy'] = TRUE;

		// Sans build() ni InvoiceLib::generate(), dont le rendu demande Chrome : une facture émise, échue
		// depuis dix jours pour que la relance s'applique, jamais envoyée
		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'taxes' => Invoice::EXCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 100.0,
			'netPriceIncludingVat' => 100.0,
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('-10 days')),
			'paymentStatus' => Invoice::NOT_PAID,
			'status' => Invoice::GENERATED,
			'content' => PdfLib::generateDocument(\invoicing\FacturxReadTest::getPdf()),
		]);

		Invoice::model()->insert($eInvoice);

		$this->deleteContentAfter($eInvoice['content']);

		$fw = new \FailWatch();
		$errors = $this->send(fn() => PdfLib::sendEmailByInvoice($this->eStructure, InvoiceLib::getById($eInvoice['id']), self::CALLER_BCC));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(2, count($errors), json_encode($errors));

		$this->assertEquals([
			[self::FIRST, self::CALLER_BCC],
			[self::SECOND, NULL],
		], $this->getEmails($eCustomer), 'la copie de l\'appelant remplace celle de la structure, sur le premier e-mail seulement');

		// La relance suit les mêmes adresses, sans copie
		$errors = $this->send(fn() => InvoiceLib::reminder($this->eStructure, InvoiceLib::getById($eInvoice['id'])));

		$this->assertEquals(2, count($errors), json_encode($errors));
		$this->assertEquals([[self::FIRST, NULL], [self::SECOND, NULL]], array_slice($this->getEmails($eCustomer), 2), 'une relance par adresse');

	}

	private function createPaymentLink(Sale $eSale): \payment\Link {

		// Posé par le modèle : LinkLib::create() crée le lien chez Stripe, dont l'envoi au client ne lit que
		// l'adresse et le montant
		$eLink = new \payment\Link([
			'source' => \payment\Link::SALE,
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $this->eStructure,
			'amountIncludingVat' => 12.50,
			'paymentLinkId' => 'plink_zzTest'.uniqid(),
			'url' => 'https://example.org/zztest-lien',
			'validUntil' => date('Y-m-d', \Clock::shift('+10 days')),
			'status' => \payment\Link::ACTIVE,
		]);

		\payment\Link::model()->insert($eLink);

		return \payment\Link::model()
			->select(\payment\Link::getSelection())
			->whereId($eLink['id'])
			->get();

	}

	public function testPaymentLinkGoesToEachAddress(): void {

		$eCustomer = $this->getCustomerWithEmails(['invoiceEmail' => self::FIRST.', '.self::SECOND]);
		$eLink = $this->createPaymentLink($this->createSale($eCustomer));

		$errors = $this->send(fn() => \payment\LinkLib::sendToClient($eLink));

		$this->assertEquals(2, count($errors), json_encode($errors));
		$this->assertEquals([[self::FIRST, NULL], [self::SECOND, NULL]], $this->getEmails($eCustomer));

	}

	public function testPaymentLinkWithoutAddressIsNotMarkedSent(): void {

		$eCustomer = $this->getCustomerWithEmails([], email: NULL);
		$eLink = $this->createPaymentLink($this->createSale($eCustomer));

		$fw = new \FailWatch();
		$errors = $this->send(fn() => \payment\LinkLib::sendToClient($eLink));

		$this->assertTrue($fw->has('Link::noCustomerEmail'), json_encode($fw->get()));
		$this->assertEquals([], $errors);
		$this->assertEquals(NULL, \payment\Link::model()->select('sentToClientAt')->whereId($eLink['id'])->get()['sentToClientAt'], 'le lien reste à envoyer');

	}

	public function testNoAddressRefusesTheSending(): void {

		$eCustomer = $this->getCustomerWithEmails([], email: NULL);

		$eSale = $this->createSale($eCustomer);
		$this->createDeliveryNote($eSale);

		$fw = new \FailWatch();
		$errors = $this->send(fn() => PdfLib::sendEmailBySale($this->eStructure, SaleLib::getById($eSale['id']), Pdf::DELIVERY_NOTE));

		$this->assertTrue($fw->has('Pdf::noCustomerEmail'), json_encode($fw->get()));
		$this->assertEquals([], $errors);
		$this->assertEquals([], $this->getEmails($eCustomer));

	}

}
?>
