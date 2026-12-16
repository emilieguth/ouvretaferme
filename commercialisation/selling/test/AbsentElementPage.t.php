<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les pages de vente qui lisent leur élément par l'identifiant reçu, avant qu'aucune structure ne soit ouverte, rendent
 * une page introuvable sur un élément absent : un paiement, un groupe de clients, une vente, un article, une grille, un
 * marché, une commande, l'e-mail du système, qui n'a pas de structure à ouvrir, et le bon de commande dont le PDF manque.
 * L'article déjà supprimé fait exception : sa suppression recharge le panneau sans rien écrire au journal des erreurs
 * (`StructureLib::connectByIdsIfAny()`).
 *
 * Décor : F1 du décor commun (`structure\FixtureLib`) et sa gérante, un client, une vente livrée, un article de cette
 * vente et un bon de commande sans contenu.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=AbsentElementPage
 */
class AbsentElementPageTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const USER_PRODUCER = 'decor.f1.admin@example.org';

	const ABSENT = 999999999;

	private \user\User $eUserProducer;

	private \structure\Structure $eStructure;

	private Customer $eCustomer;
	private Item $eItem;
	private Pdf $ePdf;

	protected function getTransactionModel(): \ModuleModel {
		return Item::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserProducer = \user\UserLib::getByEmail(self::USER_PRODUCER);
		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($this->eUserProducer->notEmpty() and $this->eStructure->notEmpty(), 'F1 et '.self::USER_PRODUCER) === FALSE) {
			return;
		}

		$this->openStructure($this->eStructure);

		$this->eCustomer = $this->createCustomer();
		$eSale = $this->createSale();

		$this->eItem = $this->createItem($eSale);
		$this->ePdf = $this->createOrderForm($eSale);

	}

	public function testAbsent(): void {

		$eEmailSystem = new \mail\Email([
			'structure' => new \structure\Structure(),
			'subject' => 'E-mail du système',
			'fromEmail' => 'absent@example.org',
			'fromName' => 'Absent',
			'to' => 'absent.contact@example.org',
			'autoReplied' => FALSE,
			'hasAttachment' => FALSE,
			'status' => \mail\Email::SENT,
			'provider' => \mail\Email::SMTP,
		]);

		// Sans build() : un envoi du système, qu'aucun formulaire n'écrit, sans structure
		\mail\Email::model()->insert($eEmailSystem);

		$this->assertPlayed('NotExistsAction', 'GET', 'selling/invoice:createDeposit', ['payment' => self::ABSENT], 'un acompte sans paiement');
		$this->assertPlayed('NotExistsAction', 'POST', 'selling/customer:doUpdateGroupAssociateCollection', ['ids' => [$this->eCustomer['id']], 'group' => self::ABSENT], 'l\'association à un groupe absent, refusée après la lecture des clients');
		$this->assertPlayed('NotExistsAction', 'GET', 'selling/item:createCollection', ['sale' => self::ABSENT], 'une vente absente');
		$this->assertPlayed('NotExistsAction', 'GET', 'selling/item:update', ['id' => self::ABSENT], 'le formulaire d\'un article absent');
		$this->assertPlayed('NotExistsAction', 'POST', '@module/selling/Grid/quick', ['id' => self::ABSENT, 'property' => 'price'], 'une grille absente');
		$this->assertPlayed('NotExistsAction', 'GET', 'mail/email', ['id' => $eEmailSystem['id']], 'un e-mail du système, sans structure à ouvrir');
		$this->assertPlayed('NotExistsAction', 'GET', 'vente/'.self::ABSENT.'/marche', ['id' => self::ABSENT], 'un marché absent');
		$this->assertPlayed('NotExistsAction', 'GET', 'commande/'.self::ABSENT, ['id' => self::ABSENT], 'une commande absente');
		$this->assertPlayed('NotExistsAction', 'GET', 'pdf/'.$this->ePdf['id'], ['id' => $this->ePdf['id']], 'le bon de commande de F1, sans contenu');

	}

	/**
	 * Un article déjà supprimé : la page le lit vide sans rien écrire au journal, une action refusée s'y écrivant dès sa
	 * construction. L'article présent ouvre toujours sa structure, et `connectByIds()` lève toujours sur l'absent.
	 */
	public function testItemDeleted(): void {

		$errors = \dev\ErrorPhpLib::countErrors();

		$this->assertPlayed('ReloadLayerAction', 'POST', 'selling/item:doDelete', ['id' => self::ABSENT], 'un article déjà supprimé, le panneau rechargé');
		$this->assertEquals($errors, \dev\ErrorPhpLib::countErrors(), 'un article déjà supprimé n\'écrit aucune erreur au journal');

		\structure\Structure::resetConnected();

		$this->assertFalse(\structure\StructureLib::connectByIdsIfAny(Item::model(), [self::ABSENT]), 'un article absent n\'ouvre rien');
		$this->assertFalse(\structure\Structure::isConnected($this->eStructure), 'aucune structure ouverte après un article absent');

		$this->assertTrue(\structure\StructureLib::connectByIdsIfAny(Item::model(), [$this->eItem['id']]), 'l\'article de F1 ouvre sa structure');
		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'F1 ouverte par son article');

		\structure\Structure::resetConnected();

		try {
			\structure\StructureLib::connectByIds(Item::model(), [self::ABSENT]);
			$this->assertFail('connectByIds() lève sur un article absent');
		} catch(\NotExistsAction) {
			$this->assertPass();
		}

		$this->openStructure($this->eStructure);

	}

	/**
	 * Joue la route au nom de la gérante de F1, sans structure ouverte, comme `HttpRoute` la résout ; la structure du
	 * test est rendue ensuite. Rend le nom court de l'action levée.
	 */
	private function assertPlayed(string $expected, string $method, string $url, array $input, string $message): void {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserOnlineInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserProducer);

		$requestUriInitial = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = '/'.$url;

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'POST') ? [[], $input, $input] : [$input, [], $input];

		$data = new \stdClass();
		$data->eUserOnline = $this->eUserProducer;
		$data->logInExternal = NULL;
		$data->browserObsolete = FALSE;

		\structure\Structure::resetConnected();

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $url), $data);
			$got = 'aucune action';
		} catch(\Action $action) {
			$got = new \ReflectionClass($action)->getShortName().' '.basename($action->getFile()).':'.$action->getLine();
		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			\structure\StructureLib::disconnectDatabase(\Database::getPackages());
			$this->openStructure($this->eStructure);

			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$_SERVER['REQUEST_URI'] = $requestUriInitial;
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserOnlineInitial);

		}

		$this->assertEquals($expected, strtok($got, ' '), $message.' : '.$got);

	}

	private function createCustomer(): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de InvoiceDownloadCollectionTest)
		$eCustomer->build(['category', 'firstName', 'lastName', 'commercialName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => Customer::PRIVATE,
			'firstName' => '',
			'lastName' => 'Durand',
			'commercialName' => '',
			'email' => '',
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		CustomerLib::create($eCustomer);

		return CustomerLib::getById($eCustomer['id']);

	}

	private function createSale(): Sale {

		// Sans build(), comme InvoiceDownloadCollectionTest : une vente livrée, dont seul l'article sert ici
		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'marketParent' => new Sale(),
			'customer' => $this->eCustomer,
			'type' => $this->eCustomer['type'],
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

	private function createItem(Sale $eSale): Item {

		// Insertion directe : une ligne libre de la vente, sans produit. Sans build() ni ItemLib, qui recalculeraient la
		// vente ; seule la structure de la ligne sert ici
		$eItem = new Item([
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'name' => 'Article absent',
			'type' => $eSale['type'],
			'nature' => Item::GOOD,
			'unitPrice' => 1.0,
			'number' => 1.0,
			'price' => 1.0,
			'vatRate' => 5.5,
			'locked' => Item::PRICE,
			'organic' => Item::NO,
			'qualities' => new \Set(),
			'status' => Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
		]);

		Item::model()->insert($eItem);

		return $eItem;

	}


	private function createOrderForm(Sale $eSale): Pdf {

		// Sans contenu : la route lit le bon par son identifiant, puis refuse un bon dont le PDF manque.
		// Écrit sans PdfLib, qui le générerait depuis la vente ; seule sa structure sert ici
		$ePdf = new Pdf([
			'type' => Pdf::ORDER_FORM,
			'sale' => $eSale,
			'name' => 'BC-AI-'.uniqid(),
			'crc32' => $eSale['crc32'],
			'structure' => $eSale['structure'],
			'content' => new PdfContent(),
			'version' => 1,
			'emailedAt' => NULL,
			'createdAt' => Pdf::model()->now(),
		]);

		Pdf::model()->insert($ePdf);

		return $ePdf;

	}

}
?>
