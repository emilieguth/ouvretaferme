<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les PDF des factures cochées partent en un .zip par `/selling/invoice:downloadCollection`. Seules entrent les
 * factures que le compte peut lire, d'une seule structure, qui ont un PDF, dans la limite de
 * `SellingSetting::INVOICE_DOWNLOAD`.
 *
 * Décor : F1 et F2 du décor commun (`structure\FixtureLib`) et le gérant de F1. Les PDF sont des fichiers écrits dans
 * le stockage sous un nom tiré au hasard, retirés en tearDown().
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), et l'heure figée.
 *
 * Lancement : dev/test package=selling file=InvoiceDownloadCollection
 */
class InvoiceDownloadCollectionTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const TODAY = '2026-11-29 10:00:00';

	const USER_PRODUCER = 'decor.f1.admin@example.org';

	private \user\User $eUserProducer;

	private Invoice $eInvoiceFirst;
	private Invoice $eInvoiceSecond;
	private Invoice $eInvoiceDraft;
	private Invoice $eInvoiceOther;

	private array $files = [];

	protected function getTransactionModel(): \ModuleModel {
		return Invoice::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::TODAY);

		$this->eUserProducer = \user\UserLib::getByEmail(self::USER_PRODUCER);

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent(
			$this->eUserProducer->notEmpty() and $eStructure->notEmpty() and $eStructureOther->notEmpty(),
			'F1, F2 et '.self::USER_PRODUCER
		) === FALSE) {
			return;
		}

		$this->openStructure($eStructure);

		$eSale = $this->createSale($this->createCustomer($eStructure, 'Durand/../Mar:ius'));

		$this->eInvoiceFirst = $this->createInvoice($eSale, 'FA9001', $this->createPdf());
		$this->eInvoiceSecond = $this->createInvoice($eSale, 'FA9003', $this->createPdf());
		$this->eInvoiceDraft = $this->createInvoice($eSale, NULL, new PdfContent());

		$this->eInvoiceOther = $this->inStructure($eStructureOther, fn() => $this->createInvoice($this->createSale($this->createCustomer($eStructureOther, 'Martin')), 'FA9002', $this->createPdf()));

	}

	public function tearDown(): void {

		foreach($this->files as $path) {
			if(is_file($path)) {
				unlink($path);
			}
		}

		$this->files = [];

		parent::tearDown();

	}

	public function testAnInvoiceOfAnotherStructureIsRefused(): void {

		$this->assertEquals(\NotAllowedAction::class, $this->callDownload([$this->eInvoiceOther['id']]), 'la facture d\'une autre structure, seule');
		$this->assertEquals(\NotExpectedAction::class, $this->callDownload([$this->eInvoiceFirst['id'], $this->eInvoiceOther['id']]), 'la facture d\'une autre structure, mêlée aux siennes');
		$this->assertEquals(\NotExpectedAction::class, $this->callDownload([$this->eInvoiceOther['id'], $this->eInvoiceFirst['id']]), 'mêlée en tête du lot');

	}

	public function testTheSelectionIsChecked(): void {

		$this->assertEquals(\NotExpectedAction::class, $this->callDownload([$this->eInvoiceFirst['id'], $this->eInvoiceDraft['id']]), 'une facture sans PDF');
		$this->assertEquals(\NotExpectedAction::class, $this->callDownload([$this->eInvoiceFirst['id'], 999999999]), 'un id sans facture');
		$this->assertEquals(\FailAction::class, $this->callDownload([]), 'aucune facture');
		$this->assertEquals(\FailAction::class, $this->callDownload(range(1, SellingSetting::INVOICE_DOWNLOAD + 1)), 'au-delà de la borne, avant toute lecture');

	}

	public function testZipCarriesTheSelectedPdf(): void {

		$cInvoice = InvoiceLib::getByIds([$this->eInvoiceFirst['id'], $this->eInvoiceSecond['id']], sort: 'id');

		$file = InvoiceLib::buildZip($cInvoice, $this->getNames($cInvoice));

		$this->assertTrue($file !== NULL and is_file($file), 'le zip est écrit');

		$contents = [];

		foreach(new \RecursiveIteratorIterator(new \PharData($file)) as $entry) {
			$contents[$entry->getFilename()] = file_get_contents($entry->getPathname());
		}

		ksort($contents);

		$this->assertEquals(['FA9001-20261129-DURAND-..-MAR-IUS.pdf', 'FA9003-20261129-DURAND-..-MAR-IUS.pdf'], array_keys($contents), 'un PDF par facture, sans dossier ni remontée');
		$this->assertEquals([file_get_contents($this->files[0]), file_get_contents($this->files[1])], array_values($contents), 'chaque PDF tel que le stockage le porte');

		unlink($file);

	}

	public function testZipNamesTwoInvoicesOfTheSameNameApart(): void {

		// Deux PDF d'un même nom, qu'aucune numérotation ne produit : un nom déjà pris prend l'id de la facture
		$cInvoice = InvoiceLib::getByIds([$this->eInvoiceFirst['id'], $this->eInvoiceSecond['id']], sort: 'id', index: 'id');
		$cInvoice[$this->eInvoiceSecond['id']]['number'] = 'FA9001';

		$file = InvoiceLib::buildZip($cInvoice, $this->getNames($cInvoice));

		$names = [];

		foreach(new \RecursiveIteratorIterator(new \PharData($file)) as $entry) {
			$names[] = $entry->getFilename();
		}

		// PharData parcourt l'archive dans un ordre qui n'est pas celui de l'écriture
		sort($names);

		$this->assertEquals(['FA9001-20261129-DURAND-..-MAR-IUS-'.$this->eInvoiceSecond['id'].'.pdf', 'FA9001-20261129-DURAND-..-MAR-IUS.pdf'], $names, 'le second nom suffixé de son id, sans écraser le premier');

		unlink($file);

	}

	public function testZipRefusesAMissingFile(): void {

		unlink($this->files[1]);

		$cInvoice = InvoiceLib::getByIds([$this->eInvoiceFirst['id'], $this->eInvoiceSecond['id']]);

		$fw = new \FailWatch();
		$this->assertEquals(NULL, InvoiceLib::buildZip($cInvoice, $this->getNames($cInvoice)), 'un PDF absent du stockage');
		$this->assertTrue($fw->has('Invoice::pdfMissing'), 'le refus nomme le PDF absent');

	}

	public function testZipRefusesBeyondTheLimit(): void {

		$cInvoice = new \Collection();

		for($position = 0; $position <= SellingSetting::INVOICE_DOWNLOAD; $position++) {
			$cInvoice[] = $this->eInvoiceFirst;
		}

		$fw = new \FailWatch();
		$this->assertEquals(NULL, InvoiceLib::buildZip($cInvoice, []), 'au-delà de la borne');
		$this->assertTrue($fw->has('Invoice::invoices.download'), 'le refus dit la borne');

	}

	/**
	 * Les noms que la route donne aux PDF, ceux de leur bouton de la liste.
	 */
	private function getNames(\Collection $cInvoice): array {

		$names = [];

		foreach($cInvoice as $eInvoice) {
			$names[$eInvoice['id']] = new PdfUi()->getFilename(Pdf::INVOICE, $eInvoice['structure'], $eInvoice);
		}

		return $names;

	}

	/**
	 * Poste `ids` à la route au nom du gérant de F1, comme `HttpRoute` la résout. Rend la classe de l'action levée. Seuls
	 * les refus se jouent ici : le succès vide les tampons de sortie, et `testZipCarriesTheSelectedPdf()` juge le fichier.
	 */
	private function callDownload(array $ids): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserOnlineInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserProducer);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], ['ids' => $ids], ['ids' => $ids]];

		$data = new \stdClass();
		$data->eUserOnline = $this->eUserProducer;

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'selling/invoice:downloadCollection'), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserOnlineInitial);

		}

	}

	/** Un PDF dans le stockage, sous un nom qu'aucun fichier ne porte */
	private function createPdf(): PdfContent {

		$ePdfContent = new PdfContent([
			'hash' => substr(bin2hex(random_bytes(10)), 0, 19).'f', // la dernière lettre dit l'extension (`MediaUi::getExtension()`)
		]);

		// Insertion directe : PdfLib::generateDocument() rend le document par le navigateur, ce que le zip ne lit pas ;
		// seul compte le fichier que le hash désigne.
		PdfContent::model()->insert($ePdfContent);

		// Par le pilote du stockage, qui crée le dossier qu'un stockage neuf n'a pas encore
		$basename = new \media\PdfContentUi()->getBasenameByHash($ePdfContent['hash']);
		\storage\DriverLib::sendBinary('%PDF-1.4 '.$ePdfContent['hash'], $basename);

		$this->files[] = \storage\DriverLib::directory().'/'.$basename;

		return $ePdfContent;

	}

	private function createCustomer(\structure\Structure $eStructure, string $lastName): Customer {

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de InvoiceCustomerDownloadTest).
		$eCustomer->build(['category', 'firstName', 'lastName', 'commercialName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => Customer::PRIVATE,
			'firstName' => '',
			'lastName' => $lastName,
			'commercialName' => '',
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function createSale(Customer $eCustomer): Sale {

		// Sans build() : la création d'une vente vérifie le client, la boutique et la date de livraison contre ce que
		// la structure propose, et naît en brouillon. Le décor veut une vente livrée que la facture ne fait que citer.
		$eSale = new Sale([
			'structure' => $eCustomer['structure'],
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shopShared' => FALSE,
		]);

		SaleLib::create($eSale);

		return SaleLib::getById($eSale['id']);

	}

	private function createInvoice(Sale $eSale, ?string $number, PdfContent $ePdfContent): Invoice {

		// Insertion directe : InvoiceLib::create() numérote la facture et la génère depuis ses ventes, ce que le zip ne lit
		// pas ; seuls la structure, le numéro, le client, la date et le PDF comptent ici.
		$eInvoice = new Invoice([
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'number' => $number,
			'sales' => [$eSale['id']],
			'taxes' => $eSale['taxes'],
			'hasVat' => TRUE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 0.0,
			'priceIncludingVat' => 0.0,
			'netPriceIncludingVat' => 0.0,
			'date' => \Clock::date(),
			'content' => $ePdfContent,
			'status' => ($number === NULL) ? Invoice::DRAFT : Invoice::GENERATED,
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

}
?>
