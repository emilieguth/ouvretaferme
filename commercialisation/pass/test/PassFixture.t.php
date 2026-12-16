<?php
namespace pass;

/**
 * Décor des tests d'abonnement : la structure du décor du catalogue, deux produits du contenu à 2,70 € et 4,00 €
 * aux particuliers, une offre à rythme, une offre à liste de dates et un nombre de livraisons, et la souscription
 * d'un client par `PassLib::subscribe()`, comme le panneau « Ajouter un abonné ».
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 */
abstract class PassFixtureTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PassModel();
	}

	/**
	 * Un règlement fait générer ses acomptes par le produit (`PassLib::invoiceDeposits()`) : leur état, leur numéro
	 * et generationAt restent ceux du produit. Seul leur PDF devient une page blanche : son rendu passerait par www.dev,
	 * qui ne voit pas la transaction du test. Un test qui jugerait le PDF lui-même appelle d'abord `\main\PdfLib::setBlank(FALSE)`.
	 */
	public function setUp(): void {

		parent::setUp();

		\main\PdfLib::setBlank(TRUE);

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		parent::tearDown();

	}

	protected function getProductContent(): \product\Product {

		return $this->once('product-content', fn() => $this->createProduct('Salade du décor', [
			'privatePrice' => 4.0,
			'vat' => $this->getVat(20.0),
		]));

	}

	/**
	 * Une offre construite comme le tunnel la poste. `$input` l'emporte sur l'offre à rythme par défaut : six
	 * livraisons le mardi chaque semaine, 30 €, une courgette et deux salades par livraison.
	 */
	protected function createOffer(array $input = [], ?array $numbers = NULL): Offer {

		$eProduct = $this->getProduct();
		$eProductContent = $this->getProductContent();

		$numbers ??= [
			$eProduct['id'] => 1,
			$eProductContent['id'] => 2,
		];

		$eOffer = new Offer([
			'structure' => $this->eStructure,
		]);

		$fw = new \FailWatch();

		$eOffer->build(OfferLib::getPropertiesCreate(), $input + [
			'name' => 'Panier du décor',
			'type' => Offer::DATES,
			'deliveries' => 6,
			'frequency' => Offer::W1,
			'weekday' => 2,
			'dates' => NULL,
			'price' => 30.0,
			'paymentMode' => Offer::SUBSCRIPTION,
		], new \PropertyList('create'));

		$eOffer['cOfferProduct'] = OfferLib::buildProducts($eOffer, array_keys($numbers), $numbers);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Offre refusée : '.json_encode($fw->get())));

		OfferLib::create($eOffer);

		return $this->loadOffer($eOffer);

	}

	protected function loadOffer(Offer $eOffer): Offer {

		$eOffer = OfferLib::getById($eOffer['id']);
		$eOffer['cOfferProduct'] = OfferProduct::model()
			->select(OfferProduct::getSelection())
			->whereOffer($eOffer)
			->getCollection(index: 'id');

		return $eOffer;

	}

	/** La souscription du client du décor, comme le panneau « Ajouter un abonné » la poste. */
	protected function subscribe(Offer $eOffer, array $input = [], \selling\Customer $eCustomer = new \selling\Customer(), \selling\Customer $eCustomerSubscribed = new \selling\Customer()): Pass {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomer();
		}

		$starts = OfferLib::getStarts($eOffer);

		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(PassLib::getPropertiesCreate(), $input + [
			'customer' => $eCustomer['id'],
			'startAt' => $starts[0] ?? NULL,
			'price' => $eOffer['price'],
		], new \PropertyList('create'));

		PassLib::buildPayment($ePass, $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription refusée : '.json_encode($fw->get())));

		// Sans build() : l'étape `private` de `Pass::customer` refuserait ce client, que `subscribePro()` pose après coup
		if($eCustomerSubscribed->notEmpty()) {
			$ePass['customer'] = $eCustomerSubscribed;
		}

		self::runDepositsWithoutPdf($this->eStructure, fn() => PassLib::subscribe($ePass));

		return PassLib::getById($ePass['id']);

	}

	/**
	 * La souscription du client professionnel du décor (`getCustomerPro()`), dont la vente est hors taxes. L'étape `private`
	 * de `Pass::customer` la refuse tant que l'abonnement n'est pas ouvert aux professionnels : la souscription se construit
	 * pour le client particulier, puis passe au client professionnel sans build(), pour éprouver ce que ses avoirs et leurs
	 * factures écrivent.
	 */
	protected function subscribePro(Offer $eOffer, array $input = []): Pass {
		return $this->subscribe($eOffer, $input, eCustomerSubscribed: $this->getCustomerPro());
	}

	// Un règlement noté à l'ajout, par le premier mode que le panneau propose, à la date donnée
	protected function getPaid(string $paidAt): array {

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		return [
			'method' => $cMethod->first()['id'],
			'paidAt' => $paidAt,
		];

	}

	protected function getDeliveries(Pass $ePass): \Collection {

		return Delivery::model()
			->select(Delivery::getSelection() + ['pass' => Pass::getSelection()])
			->wherePass($ePass)
			->sort(['position' => SORT_ASC])
			->getCollection();

	}

	protected function getItems(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(['name', 'price', 'netPriceIncludingVat', 'netPriceExcludingVat', 'number', 'vatRate', 'product', 'profile'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * La facture passée à l'état généré sans construire son PDF, que les tests ne lisent pas : ce qu'écrit
	 * `\selling\InvoiceLib::generate()`, forme de `accounting/preaccounting/test/FecFixture.t.php`. La finale ne reprend
	 * qu'un acompte généré, et la reprise des finales manquantes lit `generationAt` (`PassLib::invoiceMissing()`).
	 * Publique et statique pour les tests d'abonnement qui n'héritent pas de ce décor (`PassScheduleTest`).
	 */
	public static function setGenerated(\selling\Invoice $eInvoice): void {

		\selling\InvoiceLib::associateDocument($eInvoice);

		$eInvoice['oldStatus'] = $eInvoice['status'];
		$eInvoice['status'] = \selling\Invoice::GENERATED;
		$eInvoice['generation'] = \selling\Invoice::SUCCESS;
		$eInvoice['generationAt'] = \Clock::datetime();

		\selling\InvoiceLib::update($eInvoice, ['status', 'generation', 'generationAt']);

	}

	/**
	 * Un geste qui règle une souscription, joué sans le PDF des acomptes qu'il crée. Le produit les génère après la
	 * validation du règlement (`PassLib::invoiceDeposits()`, `Module::afterCommit()`), et sous la transaction d'un test
	 * ce rappel tourne au commit du geste. Ouvrir un étage de plus le retient jusqu'au commit d'ici : les acomptes y
	 * sont déjà générés, et `InvoiceLib::generate()` s'arrête sur leur état sans demander le PDF. La finale qui
	 * n'attendait plus qu'eux est créée ensuite, comme à la fin de `generate()`.
	 */
	public static function runDepositsWithoutPdf(\structure\Structure $eStructure, \Closure $gesture): mixed {

		$eInvoiceLast = \selling\Invoice::model()
			->select(['id'])
			->whereStructure($eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		\selling\Invoice::model()->beginTransaction();

		try {

			$result = $gesture();

			$cInvoice = \selling\Invoice::model()
				->select(\selling\Invoice::getSelection())
				->whereStructure($eStructure)
				->whereId('>', $eInvoiceLast->empty() ? 0 : $eInvoiceLast['id'])
				->whereProfile(\selling\Invoice::DEPOSIT)
				->whereStatus(\selling\Invoice::CONFIRMED)
				->whereGeneration(\selling\Invoice::WAITING)
				->getCollection();

			foreach($cInvoice as $eInvoice) {
				self::setGenerated($eInvoice);
			}

		} finally {
			\selling\Invoice::model()->commit();
		}

		foreach($cInvoice as $eInvoice) {
			PassLib::invoiceAfterDeposit($eInvoice['depositSale']);
		}

		return $result;

	}

	/**
	 * Ce que fait la passe des factures pour les acomptes en attente d'une vente (`\selling\InvoiceLib::generateWaiting()`),
	 * sans construire leur PDF : l'état généré, puis la finale qui n'attendait plus qu'eux.
	 */
	protected function generateDeposits(\selling\Sale $eSale): void {

		$cInvoice = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereDepositSale($eSale)
			->whereStatus(\selling\Invoice::CONFIRMED)
			->whereGeneration(\selling\Invoice::WAITING)
			->getCollection();

		foreach($cInvoice as $eInvoice) {

			self::setGenerated($eInvoice);

			PassLib::invoiceAfterDeposit($eSale);

		}

	}

	// Une route jouée sur la structure du décor ouverte au package, la liste remise ensuite
	protected function runOpen(\Closure $run): mixed {

		$structures = PassSetting::$structures;
		PassSetting::$structures = [$this->eStructure['id']];

		try {
			return $run();
		} finally {
			PassSetting::$structures = $structures;
		}

	}

	// L'abonnement tel que sa fiche le prépare pour la vue
	protected function getRecordData(Pass $ePass): Pass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/pass', '/abonnement/{id}', 'GET', ['id' => (string)$ePass['id']])))->e;
	}

	/**
	 * Ce que la page prépare pour le compte connecté, et le corps que sa vue en rend, comme
	 * `AmapFixtureTest::renderView()` : la vue se lit par `getView()`, et le gabarit n'est pas construit. Un test juge
	 * la donnée ; le rendu prouve que la vue passe, et n'est lu que pour un attribut qui porte un geste.
	 *
	 * @return array{0: \stdClass, 1: string}
	 */
	protected function renderView(string $page, string $name, array $input): array {

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage($page, $name, 'GET', $input)));

		$view = $this->getView($page, $name);

		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		$level = ob_get_level();
		ob_start();

		try {
			$this->runOpen(fn() => new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template));
		} finally {

			$body = '';

			while(ob_get_level() > $level) {
				$body = ob_get_clean().$body;
			}

		}

		return [$data, $body];

	}

	// Ce que la page a préparé pour la vue
	protected function getViewData(\Action $action): \stdClass {

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La page exécutée pour de vrai (\Page::execute), avec la requête qu'un navigateur aurait posée. */
	protected function runPage(string $page, string $action, string $method, array $input): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$postBefore = $_POST;
		$getBefore = $_GET;
		$requestBefore = $_REQUEST;

		if($method === 'POST') {
			$_POST = $input;
		} else {
			$_GET = $input;
		}

		$_REQUEST = $input;

		try {
			// La connexion, que `\main\PageLib::common()` pose sur la page d'une vraie requête
			\Page::execute([[$page, $action, [], NULL]], (object)['isLogged' => \user\ConnectionLib::isLogged(), 'eUserOnline' => \user\ConnectionLib::getOnline()]);
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = $postBefore;
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$requestMethod->setValue(NULL, $methodBefore);
		}

		throw new \Exception($page.':'.$action.' n\'a levé aucune action');

	}

	/**
	 * La route jouée sur la structure du décor dans le mode de requête que le routeur pose : `ajax` pour un panneau
	 * ouvert par-dessus la fiche ou rechargé sur son adresse, `http` pour la page entière. Le mode se rend en
	 * `finally`, sans quoi la méthode suivante se croirait dans un panneau.
	 */
	protected function runPageAs(string $requestedWith, string $page, string $action, string $method, array $input): \Action {

		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$initial = $property->getValue();

		// Hors ligne de commande, `\main\PageLib::common()` relit dans la session ce que la connexion y pose, comme
		// `LearningFixtureTest::readOutcome()` le prépare
		\session\SessionLib::set('userDeletedAt', NULL);
		$property->setValue(NULL, $requestedWith);

		try {
			return $this->runOpen(fn() => $this->runPage($page, $action, $method, $input));
		} finally {
			$property->setValue(NULL, $initial);
		}

	}

	/**
	 * Ce que dit une action levée : sa classe, suivie de l'adresse et du statut d'une redirection, du message d'un
	 * rechargement, ou des noms de l'échec.
	 */
	protected function describeAction(\Action $action): array {

		return match($action::class) {
			\RedirectAction::class => [\RedirectAction::class, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), new \ReflectionProperty(\RedirectAction::class, 'httpStatus')->getValue($action)],
			\ReloadAction::class => [\ReloadAction::class, new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)],
			\FailAction::class => [\FailAction::class, array_column($action->getFailWatch()->get(), 1)],
			default => [$action::class]
		};

	}

	/**
	 * La finale d'un abonnement souscrit en trois échéances, la première réglée, résilié après `$done` livraisons faites,
	 * sa facture et celle de son avoir posées générées, comme dans `FinalSettled.t.php`. Soldée après deux livraisons
	 * faites, à trop-perçu après une, elle doit encore après trois (`FinalSettledPayment.t.php`).
	 */
	protected function createCanceledFinal(int $done): \selling\Invoice {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $done) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery), 'décor : livraison faite');
		}

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE)->last()['id']
		])), 'décor : résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eSaleCredit = \selling\Sale::model()
			->select(['id', 'invoice'])
			->whereDuplicateOf($eSale)
			->get();

		self::setGenerated(\selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection()));
		self::setGenerated(\selling\InvoiceLib::getById($eSaleCredit['invoice']['id'], \selling\Invoice::getSelection()));

		return \selling\InvoiceLib::getById($eSale['invoice']['id']);

	}

}
?>
