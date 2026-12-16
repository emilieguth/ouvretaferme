<?php
namespace payment;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';
require_once __DIR__.'/PartnerProviderFixture.php';

/**
 * Le banc d'attaque des règlements (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture de `payment` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2.
 *
 * Les prestataires d'encaissement sont celui des tests (`PartnerProviderFixture`), qui ne parle à personne : le banc
 * joue ici comme dans la copie publique, qui n'emporte aucun connecteur. Le connecteur de SumUp rejoue le même banc
 * avec les prestataires de l'installation et sa propre connexion, dans une classe qui étend celle-ci et ne remplace
 * que `installPartners()` et `connectLinkPartner()`.
 *
 * Lancement : dev/test package=payment file=AttackBench
 */
class AttackBenchTest extends \catalog\CatalogFixtureTest {

	use \structure\AttackBenchFixture;
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['commercialisation/payment/page'];

	const MODULES = [
		Configuration::class,
		Link::class,
		Method::class,
		Payment::class,
		\selling\Customer::class,
	];

	const UNCOVERED = [
		\structure\Structure::class => 'sa seule route, /cagnotte/{id}/crediter, est la page de cagnotte du client connecté sur la structure, qui cherche sa fiche par l\'utilisateur en ligne : l\'administrateur de A n\'y a pas de fiche',
	];

	/** La désactivation d'une cagnotte porte sur un client qui en a une. */
	const ELEMENTS = [
		'payment/wallet:doDisable' => 'customerWallet',
	];

	/**
	 * Un mouvement de cagnotte porte sa source, que `getCreateElement()` exige ; un lien de paiement, son montant, sans
	 * lequel `build()` lève une `TypeError` au lieu de refuser le champ. Le lien ne porte aucun prestataire : `build()`
	 * le refuse avant tout appel au prestataire (`LinkLib::create()`).
	 */
	const INPUTS = [
		'payment/link:doCreate' => ['amountIncludingVat' => 1],
		'payment/wallet:doCreate' => ['source' => Wallet::IN_MANUAL],
		'payment/method:doCreateProvider' => ['cardProvider' => Method::VIVA],
	];

	const POSTS = [];

	/** Avec `structure` à B, B règle sa propre configuration et lit ses propres moyens de paiement. */
	const ATTACK_A_ONLY = [
		'payment/card:doUpdateCardPartner' => 'getElement() rend la configuration de la structure postée, que canManage borne',
		'payment/method:manage' => 'les moyens de paiement de la structure postée, que canManage et acceptPaymentSettings bornent',
		'payment/method:doCreate' => 'le moyen de paiement se crée dans la structure postée, que canWrite et acceptPaymentSettings bornent',
		'payment/method:doCreateProvider' => 'la carte bancaire se crée dans la structure postée, que canWrite et acceptPaymentSettings bornent',
	];

	const EXCEPTIONS = [
		'payment/admin/index:index' => 'ne désigne aucun élément : les règlements de toutes les structures, que l\'équipe lit par construction et que validateSuper() ferme aux autres',
		'payment/public:/paiement' => 'jeton ou référence signée : la page de paiement sans compte désigne son lien par une référence signée (LinkLib::getByPublicReference()), puis acceptPublic ; la frontière est le secret, que tout porteur passe. Une référence chiffrée d\'avant la signature reçoit le refus d\'une référence inconnue',
	];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'payment/payment:/@module/payment/Payment/quick' => 'acceptMarketSaleUpdate : un règlement d\'une vente de marché encore en brouillon, que le décor de caisse de selling pose et pas celui-ci',
		'payment/payment:/@module/payment/Payment/doQuick' => 'acceptMarketSaleUpdate : un règlement d\'une vente de marché encore en brouillon, que le décor de caisse de selling pose et pas celui-ci',
		'payment/wallet:/cagnotte/{id}' => 'canPublic : la cagnotte se lit par le client connecté, que l\'administrateur de A n\'est pas',
		'payment/wallet:refill' => 'canPublic : le rechargement en ligne est celui du client connecté à sa cagnotte, que l\'administrateur de A n\'est pas',
		'payment/wallet:doRefill' => 'canPublic : le rechargement en ligne est celui du client connecté à sa cagnotte, que l\'administrateur de A n\'est pas',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : les cagnottes et les moyens de paiement de F1, désignés par la structure, et le
	 * panneau qui active la cagnotte d'un client de A. Les cagnottes lisent la structure dans l'adresse : l'attaque (b)
	 * y rejoue (a).
	 */
	protected static function getGetRoutes(): array {
		return [
			'payment/index:/ferme/{id}/cagnottes' => ['structureA', 'id'],
			'payment/method:manage' => ['structureA', 'structure'],
			'payment/wallet:enable' => [\selling\Customer::class, 'customer'],
		];
	}

	/**
	 * Les créations d'un lien de paiement sur une vente de A, d'un moyen de paiement dans la structure postée, et d'un
	 * mouvement sur la cagnotte d'un client de A.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'payment/link:doCreate' => [\selling\Sale::class, 'sale'],
			'payment/method:doCreate' => ['structureA', 'structure'],
			'payment/method:doCreateProvider' => ['structureA', 'structure'],
			'payment/wallet:doCreate' => ['customerWallet', 'customer'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

		$this->installPartners();

	}

	/** Le prestataire des tests, sous SumUp, à la place de ceux de l'installation jusqu'au `tearDown()`. */
	protected function installPartners(): void {

		PartnerProviderFixture::install(Link::SUMUP);
		PartnerLib::clearCache();

	}

	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->eStructure);
		MethodLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		// La connexion que le contre-témoin d'un lien pose à B, défaite avec la transaction
		PartnerLib::clearCache();

		$this->assertEquals([], PartnerProviderFixture::getRefused(), 'le banc n\'appelle le prestataire que pour ce qu\'il sait faire sans lui');
		PartnerProviderFixture::uninstall();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testLink(): void {
		$this->attackModule(Link::class);
	}

	public function testMethod(): void {
		$this->attackModule(Method::class);
	}

	public function testPayment(): void {
		$this->attackModule(Payment::class);
	}

	public function testCustomer(): void {
		$this->attackModule(\selling\Customer::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {

		// La liste se lit parmi les clients ou les groupes de la structure du moyen de paiement
		$customers = [self::SECOND_DISCARDED, \selling\CustomerLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'];
		$groups = [self::SECOND_DISCARDED, \selling\CustomerGroupLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'];

		return [
			// Le lien d'une vente de B qui fait payer une facture de A, et celui d'une facture de B qui poste une vente de A : la page
			// prend la vente pour élément dès qu'elle est postée, et la refuse avant `build()`. Ce second cas recoupe l'attaque de la
			// vente de `getCreateRoutes()` : l'étape `sale` de `Link.e.php` ne refuse jamais depuis la page
			'payment/link:doCreate' => [
				'invoice' => 'Link::invoice.source',
				'sale' => 'canWrite',
			],
			'payment/method:doUpdate' => [
				'limitCustomers' => $customers,
				'excludeCustomers' => $customers,
				'limitGroups' => $groups,
				'excludeGroups' => $groups,
			],
		];

	}

	protected function createSecondInput(string $key, string $field): array {

		return match($key) {
			'payment/link:doCreate' => $this->createLinkInput($field),
			'payment/method:doUpdate' => $this->createMethodInput($field),
		};

	}

	/**
	 * Le virement de la structure, le seul moyen avec le paiement en ligne que l'on restreint (`Method::acceptRestrictions()`),
	 * recopié du référentiel s'il manque, comme à la création d'une structure. Actif et ouvert à tous les clients, la liste
	 * éprouvée seule remplie.
	 */
	private function createMethodInput(string $field): array {

		MethodLib::duplicateForStructure($this->eStructure);

		return [
			'id' => MethodLib::getByFqn($this->eStructure, MethodLib::TRANSFER),
			'status' => Method::ACTIVE,
			'customerType' => Method::ALL,
			$field => str_ends_with($field, 'Customers') ? [$this->createCustomer()] : [$this->getCustomerGroup()],
		];

	}

	/**
	 * Un lien de 1 € par SumUp, qui se crée sans rien demander au prestataire : la vente porte le lien quand `source` la
	 * désigne, et désigne seule l'élément de la page quand c'est la facture.
	 */
	private function createLinkInput(string $field): array {

		$this->connectLinkPartner();

		return [
			'validUntil' => date('Y-m-d', \Clock::shift('+7 days')),
			'partner' => Link::SUMUP,
			'amountIncludingVat' => 1,
		] + match($field) {
			'invoice' => ['sale' => $this->createSaleToPay(), 'source' => Link::INVOICE, 'invoice' => $this->createInvoiceToPay()],
			'sale' => ['invoice' => $this->createInvoiceToPay(), 'source' => Link::SALE, 'sale' => $this->createSaleToPay()],
		};

	}

	/**
	 * Les liens qui désignent la facture ou la vente, et les moyens de paiement qui portent le client ou le groupe dans la
	 * liste, toutes structures.
	 */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($field) {
			'invoice' => [Link::model()->whereInvoice($eElement)->count()],
			'sale' => [Link::model()->whereSale($eElement)->count()],
			'limitCustomers', 'excludeCustomers', 'limitGroups', 'excludeGroups' => [Method::model()->where('JSON_CONTAINS(`'.$field.'`, \''.$eElement['id'].'\')')->count()],
		};

	}

	/** La connexion SumUp de la structure ouverte, que les liens de paiement exigent, chez le prestataire des tests. */
	protected function connectLinkPartner(): void {

		PartnerProviderFixture::link($this->eStructure);

		PartnerLib::clearCache();

	}

	/** Une vente livrée de 3 €, que rien ne règle encore. */
	private function createSaleToPay(): \selling\Sale {

		$eSale = $this->createSale($this->createCustomer());
		$this->createItem($eSale);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Une facture émise de la vente, sans son PDF (forme de `pass\PassFixtureTest::setGenerated()`). */
	private function createInvoiceToPay(): \selling\Invoice {

		$eSale = $this->createSaleToPay();

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		\selling\InvoiceLib::create($eInvoice);

		// Sans InvoiceLib::generate(), dont le rendu demande le moteur de PDF
		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::GENERATED]);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Configuration::class => ConfigurationLib::getOrCreateByStructure($this->eStructure),
			Link::class => $this->createLink(),
			Method::class => $this->createMethod(),
			Payment::class => $this->createPayment(),
			\selling\Customer::class => $this->createCustomer(),
			'customerWallet' => $this->createCustomerWallet(),
			\selling\Sale::class => $this->createSale($this->createCustomer()),
			'structureA' => $this->eStructure,
		};

	}

	private function createLink(): Link {

		// Le lien du prestataire que le banc relie, SumUp : sa suppression le retire chez lui (`PartnerLib::deactivateLink()`)
		$eLink = new Link([
			'partner' => Link::SUMUP,
			'source' => Link::SALE,
			'sale' => $this->createSale($this->createCustomer()),
			'customer' => new \selling\Customer(),
			'structure' => $this->eStructure,
			'amountIncludingVat' => 12.50,
			'paymentLinkId' => 'plink_banc'.uniqid(),
			'url' => 'https://example.org/banc',
			'validUntil' => new \DateTimeImmutable(\Clock::date())->modify('+7 days')->format('Y-m-d'),
			'status' => Link::ACTIVE,
		]);

		// Insertion directe : LinkLib::create() crée le lien chez le prestataire, ce que le banc n'a pas à faire
		Link::model()->insert($eLink);

		return $eLink;

	}

	private function createMethod(): Method {

		$eMethod = new Method([
			'structure' => $this->eStructure,
			'name' => 'Mode du banc '.uniqid(),
			'fqn' => NULL,
			'online' => FALSE,
			'status' => Method::ACTIVE,
		]);

		// Sans build() : il jugerait le nom saisi, que le banc fixe à une valeur valide
		MethodLib::create($eMethod);

		return $eMethod;

	}

	/** Un règlement payé sur une vente brouillon, posé comme `PaymentEmptyWrite` le pose. */
	private function createPayment(): Payment {

		$eSale = $this->createSale($this->createCustomer());

		// Sans build() : `prepare()` vérifierait un règlement posté, et le banc veut un règlement payé, sans saisie
		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => MethodLib::getByFqn($this->eStructure, MethodLib::CASH),
			'status' => Payment::PAID,
			'amountIncludingVat' => 6.0,
			'paidAt' => \Clock::date(),
		]));

		return PaymentTransactionLib::getAll(\selling\SaleLib::getById($eSale['id']))->first();

	}

	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du banc '.uniqid(),
			'firstName' => 'Banc',
			'lastName' => 'Attaque',
			'email' => 'banc-attaque-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il vérifierait les champs d'un formulaire client, et le banc pose directement une fiche complète
		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createCustomerWallet(): \selling\Customer {

		$eCustomer = $this->createCustomer();

		WalletLib::enable($eCustomer, 0.0);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
