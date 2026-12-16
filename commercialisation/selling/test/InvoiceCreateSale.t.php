<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * « Facturer un client » ouvre `invoice:createCollection` : sans client, le choix du client ; avec le client, ses ventes
 * à cocher, sans celles passées en comptabilité. `invoice:create` ne s'ouvre qu'avec une vente, celle d'une page de
 * vente, et la refuse sans elle.
 *
 * Décor : F1 du décor commun (`structure\FixtureLib`), son gérant, un compte d'une autre structure, et un client de
 * F1 avec trois ventes livrées le temps d'une méthode : une à facturer, une passée en comptabilité, une trop ancienne. Une méthode y ajoute
 * trois ventes non livrées, payée en entier, en partie et pas du tout.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), et l'heure figée.
 *
 * Lancement : dev/test package=selling file=InvoiceCreateSale
 */
class InvoiceCreateSaleTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const TODAY = '2026-11-20 10:00:00';

	const USER_PRODUCER = 'decor.f1.admin@example.org';
	const USER_OTHER = 'decor.f5.admin@example.org';

	private \user\User $eUserProducer;
	private \user\User $eUserOther;

	private \structure\Structure $eStructure;
	private Customer $eCustomer;

	private Sale $eSaleToInvoice;
	private Sale $eSaleAccounted;
	private Sale $eSaleOld;

	protected function getTransactionModel(): \ModuleModel {
		return Invoice::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::TODAY);

		$this->eUserProducer = \user\UserLib::getByEmail(self::USER_PRODUCER);
		$this->eUserOther = \user\UserLib::getByEmail(self::USER_OTHER);

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent(
			$this->eUserProducer->notEmpty() and $this->eUserOther->notEmpty() and $this->eStructure->notEmpty(),
			'F1, '.self::USER_PRODUCER.' et '.self::USER_OTHER
		) === FALSE) {
			return;
		}

		$this->openStructure($this->eStructure);

		$this->eCustomer = $this->createCustomer();

		$this->eSaleToInvoice = $this->createSale(\Clock::date());
		$this->eSaleAccounted = $this->createSale(\Clock::date());
		$this->eSaleOld = $this->createSale('2026-06-01');

		// Une vente dont l'empreinte comptable est posée se facture seule (`Invoice::sales.accounted`) : l'empreinte ne
		// se pose qu'à l'import d'une pièce en comptabilité, qu'aucun formulaire de la vente ne joue
		Sale::model()->update($this->eSaleAccounted, ['accountingHash' => str_repeat('a', 20)]);

	}

	public function testWithoutCustomerTheCustomerIsAsked(): void {

		[$action, $data] = $this->callPage('createCollection', ['structure' => $this->eStructure['id']], $this->eUserProducer);
		$this->assertEquals(\ViewAction::class, $action, 'invoice:createCollection sans client répond');
		$this->assertTrue($data->eStructure->is($this->eStructure), 'le choix du client porte la structure');
		$this->assertFalse(isset($data->e), 'aucune facture ne se prépare avant le choix du client');

	}

	public function testTheCustomerSalesToInvoiceAreListed(): void {

		[$action, $data] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id']], $this->eUserProducer);
		$this->assertEquals(\ViewAction::class, $action, 'invoice:createCollection avec le client répond');
		$this->assertEquals($this->sortIds(new \Collection([$this->eSaleAccounted, $this->eSaleToInvoice])), $this->sortIds($data->cSaleMore), 'les ventes à facturer, celle passée en comptabilité comprise, sans celle de plus de 90 jours');

		[, $data] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id'], 'since' => 365], $this->eUserProducer);
		$this->assertEquals($this->eSaleOld['id'], last($data->cSaleMore->getIds()), 'sur un an, l\'ancienne aussi, la plus récente d\'abord');
		$this->assertEquals(3, $data->cSaleMore->count(), 'sur un an, les trois ventes');

		[, $data] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id'], 'sale' => [$this->eSaleToInvoice['id']]], $this->eUserProducer);
		$this->assertFalse(in_array($this->eSaleAccounted['id'], $data->cSaleMore->getIds()), 'la vente passée en comptabilité ne s\'ajoute pas à une autre');

		[, $data] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id'], 'sale' => [$this->eSaleAccounted['id']]], $this->eUserProducer);
		$this->assertEquals([$this->eSaleAccounted['id']], $data->cSaleSelected->getIds(), 'la vente passée en comptabilité se sélectionne');
		$this->assertEquals(0, $data->cSaleMore->count(), 'seule : aucune autre vente ne lui est proposée');

		[$action] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id']], $this->eUserOther);
		$this->assertEquals(\NotAllowedAction::class, $action, 'les ventes d\'un client ne se lisent pas depuis une autre structure');

	}

	public function testTheFormOpensOnlyWithASale(): void {

		[$action, $data] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $this->eSaleToInvoice['id']], $this->eUserProducer);
		$this->assertEquals(\ViewAction::class, $action, 'invoice:create avec la vente répond');
		$this->assertTrue($data->eSale->is($this->eSaleToInvoice), 'le formulaire porte la vente');

		[$action, $data] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $this->eSaleAccounted['id']], $this->eUserProducer);
		$this->assertEquals(\ViewAction::class, $action, 'une vente passée en comptabilité s\'ouvre, seule');
		$this->assertTrue($data->eSale->is($this->eSaleAccounted), 'le formulaire porte la vente passée en comptabilité');

		[$action] = $this->callPage('create', ['customer' => $this->eCustomer['id']], $this->eUserProducer);
		$this->assertEquals(\NotExistsAction::class, $action, 'invoice:create sans vente ne rend aucun écran');

	}

	/** Les conditions de la configuration ne pré-remplissent pas un avoir créé depuis sa vente (décidé le 2026-12-10). */
	public function testACreditNoteHasNoPaymentConditionByDefault(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'invoicePaymentCondition', '<p>Paiement du décor</p>');

		$eSaleCreditNote = $this->createSale(\Clock::date());

		// Le montant se calcule des lignes, que ce décor n'a pas
		Sale::model()->update($eSaleCreditNote, ['priceExcludingVat' => -10.0, 'priceIncludingVat' => -10.0]);

		[, $data] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $eSaleCreditNote['id']], $this->eUserProducer);
		$this->assertEquals(NULL, $data->e['paymentCondition'], 'un avoir s\'ouvre sans conditions de paiement');

		[, $data] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $this->eSaleToInvoice['id']], $this->eUserProducer);
		$this->assertEquals('<p>Paiement du décor</p>', $data->e['paymentCondition'], 'une facture garde celles de la configuration');

		ConfigurationLib::forget($this->eStructure);

	}

	public function testAPaidSaleIsInvoicedBeforeDelivery(): void {

		$eSalePaid = $this->createSale(\Clock::date(), Sale::CONFIRMED, Sale::PAID);
		$eSalePartial = $this->createSale(\Clock::date(), Sale::PREPARED, Sale::PARTIAL_PAID);
		$eSaleNotPaid = $this->createSale(\Clock::date(), Sale::CONFIRMED, Sale::NOT_PAID);

		$this->assertTrue($eSalePaid->acceptGenerateInvoice(), 'une vente confirmée payée en entier se facture');
		$this->assertFalse($eSalePartial->acceptGenerateInvoice(), 'une vente préparée payée en partie attend sa livraison ou une facture d\'acompte');
		$this->assertFalse($eSaleNotPaid->acceptGenerateInvoice(), 'une vente confirmée non payée attend sa livraison');

		[, $data] = $this->callPage('createCollection', ['customer' => $this->eCustomer['id']], $this->eUserProducer);
		$this->assertEquals([$eSalePaid['id'], $this->eSaleToInvoice['id']], array_values(array_diff($data->cSaleMore->getIds(), [$this->eSaleAccounted['id']])), 'la vente payée avant livraison rejoint les ventes à cocher, pas les deux autres');

		[$action, $data] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $eSalePaid['id']], $this->eUserProducer);
		$this->assertEquals(\ViewAction::class, $action, 'invoice:create s\'ouvre sur la vente payée avant livraison');
		$this->assertTrue($data->eSale->is($eSalePaid), 'le formulaire porte la vente payée');

		[$action] = $this->callPage('create', ['customer' => $this->eCustomer['id'], 'sale' => $eSaleNotPaid['id']], $this->eUserProducer);
		$this->assertEquals(\NotExistsAction::class, $action, 'invoice:create refuse la vente confirmée non payée');

	}

	/**
	 * Joue la page `$page` de `selling/invoice` en GET, au nom de `$eUser`, avec `$get` pour paramètres. Rend la classe
	 * de l'action levée, et les données de la vue. Le compte en ligne avant l'appel le reste après.
	 *
	 * @return array{0: string, 1: mixed}
	 */
	private function callPage(string $page, array $get, \user\User $eUser): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserOnlineInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute([['selling/invoice', $page, [], NULL]], $data);
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)];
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

	private function createCustomer(): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de InvoiceCustomerDownloadTest)
		$eCustomer->build(['category', 'firstName', 'lastName', 'commercialName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => Customer::PRIVATE,
			'firstName' => 'Facture',
			'lastName' => 'Décor',
			'commercialName' => '',
			'email' => '',
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/** Les ventes d'une liste, rangées par identifiant : deux ventes du même jour s'ordonnent par leur numéro. */
	private function sortIds(\Collection $cSale): array {

		$ids = $cSale->getIds();
		sort($ids);

		return $ids;

	}

	private function createSale(string $deliveredAt, string $preparationStatus = Sale::DELIVERED, ?string $paymentStatus = NULL): Sale {

		// Sans build() : la création d'une vente vérifie le client, la boutique et la date de livraison contre ce que
		// la structure propose, et naît en brouillon. Le décor veut une vente déjà livrée à une date passée, qu'aucun
		// formulaire de création ne pose
		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $this->eCustomer,
			'type' => $this->eCustomer['type'],
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => $preparationStatus,
			'deliveredAt' => $deliveredAt,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shopShared' => FALSE,
		]);

		SaleLib::create($eSale);

		// Une vente sans ligne ne se facture pas (whereItems) : le compteur, que la création d'une ligne pose, se pose ici
		// sans ligne, aucune lecture de ce test ne lisant les lignes
		Sale::model()->update($eSale, ['items' => 1]);

		// L'état de paiement se dérive des règlements, qu'aucune lecture de ce test ne lit : il se pose seul
		if($paymentStatus !== NULL) {
			Sale::model()->update($eSale, ['paymentStatus' => $paymentStatus]);
		}

		return SaleLib::getById($eSale['id']);

	}

}
?>
