<?php
namespace pass;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';
require_once __DIR__.'/CardProviderFixture.php';
require_once __DIR__.'/../../payment/test/PartnerProviderFixture.php';

/**
 * Le banc d'attaque des abonnements (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture de `pass` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2.
 *
 * Le package ne s'ouvre qu'aux structures de `PassSetting::$structures` : le banc y met F1 et F2, pour que le refus
 * jugé soit celui de l'élément et non celui du package fermé à B.
 *
 * Les prestataires d'encaissement sont celui des tests (`payment\PartnerProviderFixture`), qui ne parle à personne : le
 * banc joue ici comme dans la copie publique, qui n'emporte aucun connecteur. Le connecteur de Stripe rejoue le même
 * banc avec les prestataires de l'installation et sa propre carte, dans une classe qui étend celle-ci et ne remplace
 * que `installPartners()` et `linkCardPartner()`.
 *
 * Lancement : dev/test package=pass file=AttackBench
 */
class AttackBenchTest extends PassFixtureTest {

	// Le banc surcharge getInput() pour ses saisies propres et rend la main au trait pour les autres
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
	}
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['commercialisation/pass/page'];

	const MODULES = [
		Delivery::class,
		Offer::class,
		Pass::class,
		Payment::class,
	];

	const UNCOVERED = [];

	/**
	 * La remise à livrer et le changement de date portent sur une livraison faite, l'annulation sur une livraison à faire
	 * d'un abonnement facturé, le remboursement sur un trop-perçu, l'annulation d'un acompte sur un abonnement réglé en
	 * plusieurs fois.
	 */
	const ELEMENTS = [
		'pass/delivery:undo' => 'deliveryDone',
		'pass/delivery:cancel' => 'deliveryCancelable',
		'pass/pass:refund' => 'passOverpaid',
		'pass/pass:cancelPayment' => 'passDeposits',
		'pass/pass:doStopCard' => 'passCard',
		'pass/pass:doRequestCard' => 'passCardRequest',
		'pass/delivery:doUndo' => 'deliveryDone',
		'pass/delivery:doUpdateDate' => 'deliveryDone',
	];

	/**
	 * Les routes de date lisent la date d'une livraison, que le banc prend dans les livraisons de l'abonnement. La
	 * création d'une offre poste une offre complète, que la composition du contenu lit avant toute erreur de saisie.
	 */
	const INPUTS = [
		'pass/delivery:doCloseDate' => ['date' => 'date'],
		'pass/delivery:doReopenDate' => ['date' => 'date'],
		'pass/delivery:doMove' => ['date' => 'date'],
		'pass/delivery:doUpdateDate' => ['date' => 'date'],
		'pass/offer:addProduct' => ['product' => 'product'],
		'pass/offer:addProduct (création)' => ['product' => 'product'],
		'pass/offer:doCreate' => ['name' => 'Offre du banc', 'type' => Offer::DATES, 'deliveries' => '6', 'frequency' => Offer::W1, 'weekday' => '2', 'price' => '30'],
		'pass/pass:payments' => ['startAt' => 'start'],
		'pass/delivery:doCreateSales' => ['date' => 'deliveryDate'],
		'pass/delivery:doDoneCollection' => ['date' => 'deliveryDate'],
		'pass/delivery:date' => ['date' => 'deliveryDate'],
		'pass/delivery:closeDate' => ['date' => 'date'],
		'pass/delivery:pdf' => ['date' => 'deliveryDate'],
		'pass/delivery:csv' => ['date' => 'deliveryDate'],
		'pass/delivery:createSales' => ['date' => 'deliveryDate'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}' => ['fqn' => 'reservedFqn'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}/paiement' => ['fqn' => 'reservedFqn'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}/confirmation' => ['fqn' => 'reservedFqn'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreate' => ['fqn' => 'reservedFqn', 'startAt' => 'reservedStart'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreatePayment' => ['fqn' => 'reservedFqn'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCancel' => ['fqn' => 'reservedFqn'],
		'pass/card:/commande/{id}/carte/:doSaveCard' => ['setupIntent' => 'seti_banc_temoin'],
	];

	/**
	 * Les routes `->post()` rejouées : la fermeture et la réouverture d'une date désignent l'offre dans `offer`, la
	 * livraison d'une vente la vente dans `sale`, la modification, la composition et la recherche du contenu d'une offre
	 * l'offre dans `id`. L'ajout d'un ou de plusieurs abonnés et le calcul de leurs échéances désignent l'offre dans
	 * `offer`, la création d'une offre la structure postée. Sans `id`, la recherche et la composition du contenu servent
	 * le tunnel de création, rejouées par `getCreateRoutes()`. Les gestes de la souscription en ligne lisent la boutique
	 * et l'offre dans leur adresse (`getAddressInputs()`), sur une boutique réservée, sous `canCustomerRead()`. Les gestes
	 * de la carte d'un abonnement désignent sa vente de souscription dans `id`, et seul son client y passe
	 * (`Pass::canCustomer()`) : le témoin, administrateur de A, y est le client de l'abonnement. L'abandon d'une
	 * souscription en attente de paiement désigne sa vente au panier dans `id`, relue parmi celles du compte connecté
	 * (`PassLib::getBasketByUser()`) : le témoin en est le client.
	 */
	const POSTS = [
		'pass/delivery:doCloseDate' => [Offer::class, 'offer'],
		'pass/delivery:doReopenDate' => [Offer::class, 'offer'],
		'pass/delivery:doDoneSale' => ['deliverySale', 'sale'],
		'pass/offer:doUpdate' => [Offer::class, 'id'],
		'pass/offer:addProduct' => [Offer::class, 'id'],
		'pass/offer:queryProduct' => [Offer::class, 'id'],
		'pass/delivery:doCreateSales' => [Delivery::class, 'date'],
		'pass/delivery:doDoneCollection' => [Delivery::class, 'date'],
		'pass/offer:doCreate' => ['structureA', 'structure'],
		'pass/pass:doCreate' => [Offer::class, 'offer'],
		'pass/pass:doCreateCollection' => [Offer::class, 'offer'],
		'pass/pass:payments' => [Offer::class, 'offer'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreate' => ['offerReserved', 'offer'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreatePayment' => ['offerReserved', 'offer'],
		'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCancel' => ['offerReserved', 'offer'],
		'pass/card:/commande/{id}/carte/:doCreateSetup' => ['passCardCustomer', 'id'],
		'pass/card:/commande/{id}/carte/:doSaveCard' => ['passCardCustomer', 'id'],
		'pass/card:/commande/{id}/carte/:doStopCard' => ['passCardCustomerSaved', 'id'],
		'pass/basket:doCancel' => ['basketCustomer', 'id'],
	];

	/**
	 * La préparation d'une date écrit les livraisons de la structure postée à cette date, et la liste, la feuille, le
	 * fichier et le panneau de la date les lisent : avec `structure` à B, B lit ou prépare ses propres livraisons. Une
	 * offre se crée dans la structure postée : avec `structure` à B, B crée chez lui. Le rang d'un produit choisi pour
	 * une offre neuve y désigne aussi le produit de A : `getStructureFields()` l'attaque sur la structure de B.
	 */
	const ATTACK_A_ONLY = [
		'pass/delivery:doCreateSales' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling borne',
		'pass/delivery:doDoneCollection' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling borne',
		'pass/delivery:date' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling borne',
		'pass/delivery:pdf' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling borne',
		'pass/delivery:csv' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling et canPersonalData bornent',
		'pass/delivery:createSales' => 'les livraisons se lisent sur la structure postée et la date, que canWriteSelling borne',
		'pass/offer:doCreate' => 'l\'offre se crée dans la structure postée, que canCreate borne',
		'pass/offer:create' => 'l\'offre se crée dans la structure postée, que canCreate borne',
		'pass/offer:queryProduct (création)' => 'l\'offre se crée dans la structure postée, que canCreate borne',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'pass/delivery:doUpdateDate' => 'acceptUpdateDate : une livraison faite qu\'une autre date permise peut recevoir, alors que la souscription du banc est livrée le jour même, seule date permise',
		'pass/pass:doInvoice' => 'acceptInvoice : un abonnement dont la facture manque, que la souscription du banc pose déjà',
	];

	private array $structuresBefore = [];

	/** La date de la dernière livraison fabriquée, que les routes de date désignent avec la structure. */
	private ?string $deliveryDate = NULL;

	/** L'adresse de la boutique réservée et l'offre qu'elle vend, fabriquées en dernier, que la souscription en ligne lit. */
	private ?string $reservedFqn = NULL;

	private Offer $eOfferReserved;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la liste, la feuille, le fichier et le panneau de préparation d'une date, désignés
	 * par la livraison dont `INPUTS` poste la date, le panneau de fermeture d'une date par l'offre, comme `doCloseDate`,
	 * le panneau « Confirmé » d'une vente livrée par sa vente, comme `doDoneSale`, et la console de F1 par sa structure.
	 * La console et le panneau « Confirmé » ne lisent pas `structure` : leur attaque (b) rejoue (a).
	 */
	protected static function getGetRoutes(): array {
		return [
			'pass/delivery:date' => [Delivery::class, 'date'],
			'pass/delivery:closeDate' => [Offer::class, 'offer'],
			'pass/delivery:pdf' => [Delivery::class, 'date'],
			'pass/delivery:csv' => [Delivery::class, 'date'],
			'pass/delivery:createSales' => [Delivery::class, 'date'],
			'pass/delivery:undoSale' => ['deliverySaleDone', 'sale'],
			'pass/index:/ferme/{id}/abonnements' => ['structureA', 'id'],
			'pass/public:/shop/public/{fqn}/abonnement/{offer}' => ['offerReserved', 'offer'],
			'pass/public:/shop/public/{fqn}/abonnement/{offer}/paiement' => ['offerReserved', 'offer'],
			'pass/public:/shop/public/{fqn}/abonnement/{offer}/confirmation' => ['offerReserved', 'offer'],
			'pass/card:/commande/{id}/carte' => ['passCardCustomerSaved', 'id'],
		];
	}

	/** Les gestes de la souscription en ligne lisent la boutique et l'offre dans leur adresse. */
	protected static function getAddressInputs(): array {
		return [
			'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreate' => ['fqn', 'offer'],
			'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCreatePayment' => ['fqn', 'offer'],
			'pass/public:/shop/public/{fqn}/abonnement/{offer}:doCancel' => ['fqn', 'offer'],
		];
	}

	/**
	 * Les créations rejouées : le formulaire d'une offre et les branches sans `id` de la recherche et de la composition
	 * de son contenu, sur la structure postée ; les formulaires d'un ou de plusieurs abonnés, sur l'offre.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'pass/offer:create' => ['structureA', 'structure'],
			'pass/offer:queryProduct' => ['structureA', 'structure'],
			'pass/offer:addProduct' => ['structureA', 'structure'],
			'pass/pass:create' => [Offer::class, 'offer'],
			'pass/pass:createCollection' => [Offer::class, 'offer'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->structuresBefore = PassSetting::$structures;
		PassSetting::$structures = [\structure\FixtureLib::F1, \structure\FixtureLib::F2];

		// La fonctionnalité Abonnements de F1, que les créations exigent du témoin (`Offer::acceptCreate()`), ouverte à F1 par `PassSetting::$structures` ci-dessus
		$fw = new \FailWatch();

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature->build(['hasContracts'], ['hasContracts' => '1']);

		$fw->validate();

		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$this->setUpAttackers();

		// Le retrait d'une carte se fait chez le prestataire de test, sans aucun appel au connecteur
		CardProviderFixture::install();

		$this->installPartners();

	}

	/** Le prestataire des tests, sous Stripe, à la place de ceux de l'installation jusqu'au `tearDown()`. */
	protected function installPartners(): void {

		\payment\PartnerProviderFixture::install(\payment\Link::STRIPE);
		\payment\PartnerLib::clearCache();

	}

	/** La carte par Stripe reliée à A, sans laquelle une boutique ne vend pas d'offre en ligne (`OfferLib::getShops()`). */
	protected function linkCardPartner(): void {

		\payment\PartnerProviderFixture::link($this->eStructure);

	}

	public function tearDown(): void {

		$this->assertEquals([], \payment\PartnerProviderFixture::getRefused(), 'le banc n\'appelle le prestataire que pour ce qu\'il sait faire sans lui');
		\payment\PartnerProviderFixture::uninstall();

		CardProviderFixture::uninstall();

		PassSetting::$structures = $this->structuresBefore;

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testDelivery(): void {
		$this->attackModule(Delivery::class);
	}

	public function testOffer(): void {
		$this->attackModule(Offer::class);
	}

	public function testPass(): void {
		$this->attackModule(Pass::class);
	}

	public function testPayment(): void {
		$this->attackModule(Payment::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * Une date où l'offre livre (la deuxième livraison de l'offre à rythme par défaut, dans le futur), la première date
	 * où cette offre commence, la date de la livraison que la route désigne, le produit de A qu'une offre peut prendre, et
	 * l'adresse de la boutique réservée avec la première livraison de l'offre qu'elle vend.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'date') {
			return $this->getDeliveries($this->subscribe($this->createOffer()))->offsetGet(1)['date'];
		}

		if($value === 'start') {
			return OfferLib::getStarts($this->createOffer())[0];
		}

		if($value === 'deliveryDate') {
			return $this->deliveryDate;
		}

		if($value === 'product') {
			return $this->getProduct()['id'];
		}

		if($value === 'reservedFqn') {
			return $this->reservedFqn;
		}

		if($value === 'reservedStart') {
			return OfferLib::getStarts($this->eOfferReserved)[0];
		}

		return $this->getInputOfBench($name, $value);

	}

	/** L'état des livraisons d'une vente, que la livraison d'une vente écrit sans toucher la vente. */
	protected function getTrace(\Element $eElement): array {

		if($eElement instanceof \selling\Sale) {
			// Les valeurs, un élément ne se rendant pas en JSON
			return Delivery::model()
				->select(['id', 'status', 'date'])
				->whereSale($eElement)
				->getCollection()
				->makeArray(fn(Delivery $eDelivery) => [$eDelivery['id'], $eDelivery['status'], $eDelivery['date']]);
		}

		return [];

	}

	/**
	 * Le rang d'un produit de A, ajouté à une offre neuve de F2, la structure de B : la page cherche le produit parmi ceux
	 * de la structure postée qui peuvent entrer dans un abonnement.
	 */
	protected static function getStructureFields(): array {
		return [
			'pass/offer:addProduct (création)' => 'structure',
		];
	}

	/**
	 * B ouvre une offre neuve sur F2 quand sa structure a la fonctionnalité Abonnements, comme le témoin sur F1
	 * (`setUp()`) : sans elle, la page refuserait F2 avant de chercher le produit de A. F2 la rend ensuite comme le décor
	 * la pose, pour les routes qui suivent dans la transaction.
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {

		$eFeature = \structure\FeatureLib::readByStructure(\structure\StructureLib::getById(\structure\FixtureLib::F2));
		$hasContracts = $eFeature['hasContracts'];

		$this->updateContracts($eFeature, TRUE);

		try {
			return $replay($input, $address);
		} finally {
			$this->updateContracts($eFeature, $hasContracts);
		}

	}

	private function updateContracts(\structure\Feature $eFeature, bool $hasContracts): void {

		$fw = new \FailWatch();

		$eFeature->build(['hasContracts'], ['hasContracts' => $hasContracts ? '1' : '0']);

		$fw->validate();

		\structure\FeatureLib::update($eFeature, ['hasContracts']);

	}

	/** Le produit de A n'est pas parmi ceux de la structure postée, et la page le refuse sans le nommer. */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {
		return (
			$thrown instanceof \NotExistsAction and
			$this->isThrownAt($thrown, 'commercialisation/pass/page/offer.p.php', 'if($data->eProduct->empty())', 1)
		);
	}

	protected static function getSecondElements(): array {
		return [
			'pass/pass:doCreateCollection' => ['customers' => 'Pass::customer.owned'],
		];
	}

	/**
	 * L'ajout d'un client de la structure à une offre neuve, sans règlement, la fonctionnalité Abonnements ouverte comme
	 * dans `setUp()`. Une souscription facture son client, et la page demande les informations légales de la structure,
	 * que la copie de production porte ou non.
	 */
	protected function createSecondInput(string $key, string $field): array {

		// En direct : le formulaire jugerait un SIRET réel
		\structure\Structure::model()->update($this->eStructure, [
			'legalName' => 'Structure du banc',
			'legalCity' => 'Clermont-Ferrand',
			'siret' => '00000005000017',
		]);

		$this->updateContracts(\structure\FeatureLib::readByStructure($this->eStructure), TRUE);

		$eOffer = $this->createOffer();

		return [
			'offer' => $eOffer,
			'customers' => [$this->getCustomer()],
			'startAt' => OfferLib::getStarts($eOffer)[0],
			'price' => $eOffer['price'],
		];

	}

	/** Les abonnements du client. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {
		return [Pass::model()->whereCustomer($eElement)->count()];
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Offer::class => $this->createOffer(),
			Pass::class => $this->subscribe($this->createOffer()),
			Delivery::class => $this->createDelivery(),
			Payment::class => $this->createPayment(),
			'deliveryDone' => $this->createDeliveryDone(),
			'deliverySale' => $this->createDeliverySale(),
			'deliverySaleDone' => $this->createDeliverySaleDone(),
			'structureA' => $this->eStructure,
			'deliveryCancelable' => $this->createDeliveryCancelable(),
			'passOverpaid' => $this->createPassOverpaid(),
			'offerReserved' => $this->createOfferReserved(),
			'passCard' => $this->createPassCard(),
			'passCardRequest' => $this->createPassCardCustomer(FALSE),
			'passCardCustomer' => $this->createPassCardCustomer(FALSE)['sale'],
			'passCardCustomerSaved' => $this->createPassCardCustomer(TRUE)['sale'],
			'basketCustomer' => $this->createBasketCustomer(),
			'passDeposits' => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date())),
		};

	}

	/**
	 * Un abonnement de A dont le client a enregistré sa carte. Sans `build()` ni prestataire : la carte s'enregistre par
	 * le formulaire du prestataire, que le banc ne joue pas, et seules comptent les deux colonnes que le retrait lit.
	 */
	private function createPassCard(): Pass {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 2]);

		Pass::model()->update($ePass, ['cardExternalId' => 'seti_banc', 'cardConsentAt' => \Clock::datetime()]);

		return $ePass;

	}

	/**
	 * Un abonnement de A dont le témoin est le client, la carte posée ou non : les gestes de la carte ne s'ouvrent qu'au
	 * client de l'abonnement. Le client s'écrit sans `build()`, le banc ne jugeant pas la fiche client, et la carte comme
	 * dans `createPassCard()`.
	 */
	private function createPassCardCustomer(bool $saved): Pass {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 2], $this->getCustomerWitness());

		if($saved) {
			Pass::model()->update($ePass, ['cardExternalId' => 'seti_banc', 'cardConsentAt' => \Clock::datetime()]);
		}

		return PassLib::getById($ePass['id'], Pass::getSelection());

	}

	/**
	 * La souscription en ligne d'une offre de A dont le témoin est le client, au panier comme après l'envoi du formulaire
	 * de la boutique, sans page de carte ouverte : son abandon n'appelle aucun prestataire.
	 */
	private function createBasketCustomer(): \selling\Sale {

		$eOffer = $this->loadOffer($this->createOffer());

		// Sans build() : la première livraison est la première que l'offre propose, que le formulaire jugerait pareil
		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'customer' => $this->getCustomerWitness(),
			'startAt' => OfferLib::getStarts($eOffer)[0],
		]);

		$eUserWitness = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::$witness)->get();

		return PassLib::createBasket($ePass, $this->getShop(), new \shop\Point(), $eUserWitness);

	}

	/** La fiche client du témoin dans A, écrite sans `build()` : le banc ne juge pas la fiche client. */
	private function getCustomerWitness(): \selling\Customer {

		$eUserWitness = \user\User::model()->select('id')->whereEmail(self::$witness)->get();

		$eCustomer = \selling\Customer::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereUser($eUserWitness)
			->get();

		if($eCustomer->empty()) {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'user' => $eUserWitness,
				'firstName' => 'Témoin',
				'lastName' => 'Banc',
				'email' => self::$witness,
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

		}

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * Une offre de A vendue par une boutique de A réservée à un client qui n'existe pas : seuls ceux qui vendent pour A
	 * la lisent (`Shop::canCustomerRead()`), comme `shop\AttackBenchTest::createShopReserved()`.
	 */
	private function createOfferReserved(): Offer {

		$this->linkCardPartner();

		$eShop = $this->createShop('Boutique réservée du banc '.uniqid(), ['limitCustomers' => [PHP_INT_MAX], 'hasPoint' => FALSE]);
		$this->reservedFqn = $eShop['fqn'];

		// Sans carte, le témoin des souscriptions en ligne finirait sur un refus que le banc ne compte pas pour un arrêt
		$this->assertEquals(NULL, OfferLib::getShops($this->eStructure)[$eShop['id']]['passRefused'], 'la boutique réservée vend l\'offre en ligne, par la carte que A a reliée');

		$eOffer = $this->createOffer();

		// Sans build() : l'étape `owned` de `shops` n'est pas le sujet du banc (OfferShop l'éprouve)
		$eOffer['shops'] = [$eShop['id']];
		OfferLib::update($eOffer, ['shops']);

		$this->eOfferReserved = OfferLib::getById($eOffer['id']);

		return $this->eOfferReserved;

	}

	private function createDelivery(): Delivery {

		$eDelivery = $this->getDeliveries($this->subscribe($this->createOffer()))->first();
		$this->deliveryDate = $eDelivery['date'];

		return $eDelivery;

	}

	private function createPayment(): Payment {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);

		return Payment::model()
			->select(Payment::getSelection())
			->wherePass($ePass)
			->sort(['position' => SORT_ASC])
			->get();

	}

	private function createDeliveryDone(): Delivery {

		// Une offre au carnet, dont la livraison se fait le jour où on la marque
		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL]);
		$eDelivery = $this->getDeliveries($ePass)->first();

		// Le rejeu précédent a pu connecter la base de B : une livraison hors de la base connectée se lit gelée
		$this->assertTrue($this->inStructure($this->eStructure, fn() => DeliveryLib::done($eDelivery)), 'la livraison du banc faite');

		return DeliveryLib::getById($eDelivery['id']);

	}

	/** Une livraison à faire d'un abonnement au carnet facturé et réglé, comme celle de CancelDelivery. */
	private function createDeliveryCancelable(): Delivery {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		return $this->getDeliveries($ePass)->find(fn(Delivery $eDelivery) => $eDelivery['position'] === 3)->first();

	}

	/** Le même abonnement, dont une livraison réglée d'avance est annulée : sa part est un trop-perçu. */
	private function createPassOverpaid(): Pass {

		$eDelivery = $this->createDeliveryCancelable();

		// Le rejeu précédent a pu connecter la base de B : une livraison hors de la base connectée se lit gelée
		$this->assertTrue($this->inStructure($this->eStructure, fn() => DeliveryLib::cancel(DeliveryLib::getById($eDelivery['id']))), 'la livraison du banc annulée');

		return PassLib::getById($eDelivery['pass']['id']);

	}

	/** La vente d'une livraison faite, que « Livré » crée avec elle : celle que « Confirmé » remet à livrer. */
	private function createDeliverySaleDone(): \selling\Sale {

		$eDelivery = $this->createDeliveryDone();

		return \selling\SaleLib::getById($eDelivery['sale']['id']);

	}

	/** La vente d'une livraison, créée comme la liste de préparation la crée. */
	private function createDeliverySale(): \selling\Sale {

		$eDelivery = $this->getDeliveries($this->subscribe($this->createOffer()))->first();

		DeliveryLib::createSales($this->eStructure, $eDelivery['date']);

		$eDelivery = DeliveryLib::getById($eDelivery['id']);

		return \selling\SaleLib::getById($eDelivery['sale']['id']);

	}

}
?>
