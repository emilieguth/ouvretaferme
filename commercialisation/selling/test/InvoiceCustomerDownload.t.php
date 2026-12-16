<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une facture s'ouvre à deux audiences, par deux routes : le producteur par `/facture/{id}/telecharger`, brouillons
 * compris, et le client par `/factures/{id}/telecharger`, sur une facture qui lui est remise. Les listes du
 * client sur www n'affichent pas ses brouillons.
 *
 * Décor : F1 et F2 du décor commun (`structure\FixtureLib`), le gérant de F1, et deux comptes sans structure
 * qui deviennent clients le temps d'une méthode.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), et l'heure figée.
 *
 * Lancement : dev/test package=selling file=InvoiceCustomerDownload
 */
class InvoiceCustomerDownloadTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const TODAY = '2026-10-28 10:00:00';

	const USER_PRODUCER = 'decor.f1.admin@example.org';
	const USER_CLIENT = 'decor.sans.structure@example.org';
	const USER_OTHER = 'decor.a1.referent@example.org';

	private \user\User $eUserProducer;
	private \user\User $eUserClient;
	private \user\User $eUserOther;

	private Invoice $eInvoiceDraft;
	private Invoice $eInvoiceGenerated;
	private Invoice $eInvoiceProDraft;

	protected function getTransactionModel(): \ModuleModel {
		return Invoice::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::TODAY);

		$this->eUserProducer = \user\UserLib::getByEmail(self::USER_PRODUCER);
		$this->eUserClient = \user\UserLib::getByEmail(self::USER_CLIENT);
		$this->eUserOther = \user\UserLib::getByEmail(self::USER_OTHER);

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eStructurePro = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent(
			$this->eUserProducer->notEmpty() and $this->eUserClient->notEmpty() and $this->eUserOther->notEmpty() and $eStructure->notEmpty() and $eStructurePro->notEmpty(),
			'F1, F2, '.self::USER_PRODUCER.', '.self::USER_CLIENT.' et '.self::USER_OTHER
		) === FALSE) {
			return;
		}

		$this->openStructure($eStructure);

		$eSale = $this->createSale($this->createCustomer($eStructure, Customer::PRIVATE));

		$this->eInvoiceDraft = $this->createInvoice($eSale, Invoice::DRAFT);
		$this->eInvoiceGenerated = $this->createInvoice($eSale, Invoice::GENERATED);

		$this->eInvoiceProDraft = $this->inStructure($eStructurePro, fn() => $this->createInvoice($this->createSale($this->createCustomer($eStructurePro, Customer::PRO)), Invoice::DRAFT));

	}

	public function testProducerRouteServesTheProducerOnly(): void {

		$call = fn(Invoice $eInvoice, \user\User $eUser) => $this->callRoute('/facture/'.$eInvoice['id'].'/telecharger', $eUser)[0];

		// Le brouillon se construit à la volée pour son producteur. La facture générée du décor n'a pas de PDF, et
		// n'existe donc pas : c'est la dernière garde, passée seulement par qui a le droit
		$this->assertEquals(\PdfAction::class, $call($this->eInvoiceDraft, $this->eUserProducer), 'le producteur ouvre son brouillon');
		$this->assertEquals(\NotExistsAction::class, $call($this->eInvoiceGenerated, $this->eUserProducer), 'le producteur passe les gardes d\'une facture générée');

		$this->assertEquals(\NotAllowedAction::class, $call($this->eInvoiceDraft, $this->eUserClient), 'le client n\'ouvre pas la route du producteur sur un brouillon');
		$this->assertEquals(\NotAllowedAction::class, $call($this->eInvoiceGenerated, $this->eUserClient), 'ni sur une facture générée');

	}

	public function testCustomerRouteRefusesTheDraft(): void {

		$call = fn(Invoice $eInvoice, \user\User $eUser) => $this->callRoute('/factures/'.$eInvoice['id'].'/telecharger', $eUser)[0];

		// Une facture sans PDF n'existe pas pour son client : c'est la dernière garde, passée seulement par le client
		$this->assertEquals(\NotExistsAction::class, $call($this->eInvoiceGenerated, $this->eUserClient), 'la facture remise passe les gardes d\'accès');

		// Le droit refusé lève NotAllowedAction, l'état refusé NotExpectedAction (acceptCustomerRead())
		$this->assertEquals(\NotExpectedAction::class, $call($this->eInvoiceDraft, $this->eUserClient), 'un brouillon n\'est pas encore remis au client');
		$this->assertEquals(\NotAllowedAction::class, $call($this->eInvoiceGenerated, $this->eUserOther), 'la facture d\'un autre client');
		$this->assertEquals(\NotAllowedAction::class, $call($this->eInvoiceDraft, $this->eUserOther), 'le droit se pose avant l\'état : un autre compte n\'apprend pas qu\'une facture est un brouillon');
		$this->assertEquals(\NotAllowedAction::class, $call($this->eInvoiceGenerated, $this->eUserProducer), 'le producteur garde sa propre route');

	}

	public function testCustomerListsLeaveOutDrafts(): void {

		[$action, $data] = $this->callRoute('/factures/particuliers', $this->eUserClient, withData: TRUE);
		$this->assertEquals(\ViewAction::class, $action, '/factures/particuliers répond');
		$this->assertEquals([$this->eInvoiceGenerated['id']], $this->getInvoiceIds($data->cInvoice), 'les factures des particuliers, sans brouillon');

		[$action, $data] = $this->callRoute('/commandes/professionnels/'.\structure\FixtureLib::F2, $this->eUserClient, withData: TRUE);
		$this->assertEquals(\ViewAction::class, $action, '/commandes/professionnels/{structure} répond');
		$this->assertEquals([], $this->getInvoiceIds($data->cInvoice), 'les factures d\'un professionnel, sans brouillon');

		$customerSpace = CustomerLib::getSpaceByUser($this->eUserClient);
		$this->assertEquals([$this->eInvoiceGenerated['id']], $this->getInvoiceIds($customerSpace['cInvoice']), 'l\'accueil du client, sans brouillon');

		$this->assertEquals([$this->eInvoiceProDraft['id']], InvoiceLib::getByCustomer($this->eInvoiceProDraft['customer'])->getIds(), 'la fiche client du producteur garde ses brouillons');

	}

	/** Les factures du décor dans une liste, que d'autres factures du compte dans la base de dev ne faussent pas */
	private function getInvoiceIds(\Collection $cInvoice): array {

		$decor = [$this->eInvoiceDraft['id'], $this->eInvoiceGenerated['id'], $this->eInvoiceProDraft['id']];

		return array_values(array_intersect($cInvoice->getIds(), $decor));

	}

	/**
	 * Joue une route comme `HttpRoute` la résout sur www, au nom de `$eUser`. Rend la classe de l'action levée, et les
	 * données de la vue quand `$withData` le demande. Le compte en ligne avant l'appel le reste après.
	 *
	 * @return array{0: string, 1: mixed}
	 */
	private function callRoute(string $path, \user\User $eUser, bool $withData = FALSE): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserOnlineInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], [], []];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(\Route::getCompatiblePages(ltrim($path, '/')), $data);
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, $withData ? new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action) : NULL];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserOnlineInitial);

		}

	}

	private function createCustomer(\structure\Structure $eStructure, string $type): Customer {

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de local\SpaceTest).
		$eCustomer->build(['category', 'firstName', 'lastName', 'commercialName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => $type,
			'firstName' => $this->eUserClient['firstName'],
			'lastName' => $this->eUserClient['lastName'],
			'commercialName' => match($type) {
				Customer::PRO => 'Comptoir du décor',
				Customer::PRIVATE => '',
			},
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		// Le compte se rattache après build() : seule une invitation acceptée le pose, et le décor veut la fiche rattachée.
		$eCustomer['user'] = $this->eUserClient;

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function createSale(Customer $eCustomer): Sale {

		// Sans build() : la création d'une vente vérifie le client, la boutique et la date de livraison contre ce que
		// la structure propose, et naît en brouillon. Le décor veut une vente déjà livrée, qu'aucun formulaire de
		// création ne pose, et que la facture ne fait que citer : seuls son client et sa structure comptent ici.
		$eSale = new Sale([
			'structure' => $eCustomer['structure'],
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => match($eCustomer['type']) {
				Customer::PRO => Sale::EXCLUDING,
				Customer::PRIVATE => Sale::INCLUDING,
			},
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

	private function createInvoice(Sale $eSale, string $status): Invoice {

		// Insertion directe : InvoiceLib::create() numérote la facture et la génère depuis ses ventes, ce que les gardes
		// d'accès ne lisent pas ; seuls le client, la structure et l'état comptent ici.
		$eInvoice = new Invoice([
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'sales' => [$eSale['id']],
			'taxes' => $eSale['taxes'],
			'hasVat' => TRUE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 0.0,
			'priceIncludingVat' => 0.0,
			'netPriceIncludingVat' => 0.0,
			'date' => \Clock::date(),
			'status' => $status,
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

}
?>
