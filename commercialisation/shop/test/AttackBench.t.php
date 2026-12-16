<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Le banc d'attaque des boutiques (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture de `shop` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2.
 *
 * Les rayons, les gammes et les participations vivent sur une boutique collective : le banc en ouvre une à F1, où F1
 * entre elle-même comme productrice, pour que tout ce qui la désigne reste à A.
 *
 * Les pages publiques d'une boutique réservée à ses clients (`limitCustomers`) ne s'ouvrent qu'à eux et à qui vend pour
 * sa structure (`Shop::canCustomerRead()`) : le banc les rejoue sur une boutique de A réservée à un client qui n'existe
 * pas, que l'administrateur de B ne doit pas lire.
 *
 * Lancement : dev/test package=shop file=AttackBench
 */
class AttackBenchTest extends \catalog\CatalogFixtureTest {

	// Le banc surcharge getInput() pour ses saisies propres et rend la main au trait pour les autres
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
	}
	use \structure\AttackBenchSecondFixture;
	use ShareFixture;

	const PAGES = ['commercialisation/shop/page'];

	const MODULES = [
		Date::class,
		Department::class,
		Point::class,
		Range::class,
		Share::class,
		Shop::class,
		\structure\Structure::class,
	];

	/** Les modules dont le banc ne fabrique pas d'élément, avec la raison. */
	const UNCOVERED = [
		\user\User::class => 'ses deux routes portent sur l\'utilisateur en ligne, déclarées dans EXCEPTIONS',
	];

	/**
	 * Les réglages d'une boutique collective, et la carte partagée, ne s'ouvrent que sur elle, l'ordre de ses producteurs
	 * quand elle en a un, et la feuille des ventes d'une date quand elle porte une vente.
	 */
	const ELEMENTS = [
		'shop/configuration:doUpdateSharedCard' => 'shopShared',
		'shop/index:unshare' => 'shopShared',
		'shop/index:doUnshare' => 'shopShared',
		'shop/index:doUpdatePositions' => 'shopJoined',
		'shop/date:downloadPdf' => 'dateSold',
	];

	const INPUTS = [
		'shop/department:doIncrementPosition' => ['increment' => 1],
		'shop/point:doCreate' => ['type' => Point::PLACE],
		'shop/range:doCreate' => ['shop' => 'shopJoined'],
		'shop/index:doUpdatePositions' => ['positions' => 'positions'],
		'shop/date:doUpdatePoint' => ['point' => Point::class, 'status' => 1],
		'shop/date:doUpdateCatalog' => ['catalog' => 'catalog', 'status' => 0],
		'shop/date:/ferme/{id}/date/{date}' => ['date' => Date::class],
		'shop/index:/ferme/{id}/boutique/{shop}' => ['shop' => Shop::class],
		'shop/index:/ferme/{id}/boutique/{shop}/qrcode' => ['shop' => Shop::class],
		'shop/index:/ferme/{id}/boutique/{shop}/qrcode/telecharger' => ['shop' => Shop::class],
		'shop/date:getCollectionCalendar' => ['periodStart' => '2027-01-04', 'periodEnd' => '2027-01-31', 'days' => [1]],
		'shop/date:getMonth' => ['month' => 'pastMonth'],
		'shop/public:/shop/public/{fqn}/{date}/panier' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/carte' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/confirmation' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/paiement' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doCreatePayment' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doSharedCardSetup' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doSharedCardCharge' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:getBasket' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doCreateSale' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doUpdatePayment' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doUpdateSale' => ['fqn' => 'reservedFqn'],
		'shop/public:/shop/public/{fqn}/{date}/:doCancelCustomer' => ['fqn' => 'reservedFqn'],
	];

	/**
	 * Les routes `->post()` rejouées : le réglage d'apparence lit la boutique dans `id`, le catalogue d'une date la date
	 * dans `date`, la recherche des boutiques d'un catalogue le catalogue dans `catalog`, et les gestes d'une date de la
	 * boutique publique réservée sa date dans l'adresse (`getAddressInputs()`), sous `canCustomerRead()` de sa boutique.
	 */
	const POSTS = [
		'shop/public:/shop/public/customize' => [Shop::class, 'id'],
		'shop/date:doUpdateCatalog' => [Date::class, 'date'],
		'shop/index:queryByCatalog' => ['catalog', 'catalog'],
		'shop/public:/shop/public/{fqn}/{date}/paiement' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doCreatePayment' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doSharedCardSetup' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doSharedCardCharge' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:getBasket' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doCreateSale' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doUpdatePayment' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doUpdateSale' => ['dateReserved', 'date'],
		'shop/public:/shop/public/{fqn}/{date}/:doCancelCustomer' => ['dateReserved', 'date'],
		'shop/date:doCreateCollection' => [Shop::class, 'shop'],
	];

	/** Avec `structure` à B, B lit ses propres points de retrait, et en crée chez lui. */
	const ATTACK_A_ONLY = [
		'shop/point:manage' => 'les points de retrait de la structure postée, que canManage borne',
		'shop/point:doCreate' => 'le point de retrait se crée dans la structure postée, que canCreate borne',
	];

	/** Les routes d'élément que le banc ne rejoue pas, avec la raison. */
	const EXCEPTIONS = [
		'shop/audit:/shop/public/audit' => 'ne désigne aucun élément : le banc de contrôle des thèmes lit les boutiques ouvertes de tout le site, que l\'équipe lit par construction et que isSuper() ferme aux autres',
		'shop/public:/shop/public/' => 'ne désigne aucun élément : la racine du domaine des boutiques renvoie à l\'accueil',
		'shop/public:/shop/public/robots.txt' => 'ne désigne aucun élément : le fichier des robots du domaine des boutiques',
		'shop/public:/shop/public/{fqn}/{date}/:doUpdatePhone' => 'l\'élément est l\'utilisateur en ligne (getElement), aucun identifiant posté ne le désigne',
		'shop/public:/shop/public/{fqn}/{date}/:doUpdateAddress' => 'l\'élément est l\'utilisateur en ligne (getElement), aucun identifiant posté ne le désigne',
	];

	const OUTSIDE = [];

	/** Les brèches ouvertes, en cliquet : chacune se corrige dans un lot à part. */
	const BREACHES = [];

	const UNJUDGED = [
		'shop/configuration:updateOutOfStock' => 'isAmap : une boutique d\'AMAP, et F1 est une ferme',
		'shop/configuration:doUpdateOutOfStock' => 'isAmap : une boutique d\'AMAP, et F1 est une ferme',
		'shop/configuration:doUpdateSharedCard' => 'acceptSharedCard : la carte partagée n\'est ouverte qu\'aux structures de ShopSetting::isSharedCardActive(), dont F1 n\'est pas',
	];

	/** La participation de F1 à la dernière boutique de `shopJoined`, dont `doUpdatePositions` poste le rang. */
	private Share $eShareJoined;

	/** L'adresse de la dernière boutique réservée fabriquée, que les pages d'une date publique lisent dans `fqn`. */
	private ?string $reservedFqn = NULL;

	/** La date d'une boutique collective de A, montée sous F1 par `createSecondInput()`, qui la lit d'abord, puis reprise sous F2, qui l'a rejointe. */
	private Date $eDateSharedSecond;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la programmation d'une boutique la lit dans `shop`, les formulaires d'une collection
	 * de dates les dates dans `ids`, les listes de la structure la structure, la boutique publique réservée et ses
	 * scripts d'intégration sa boutique dans `id`, ou sa date dans `date`.
	 */
	protected static function getGetRoutes(): array {
		return [
			'shop/date:program' => [Shop::class, 'shop'],
			'shop/date:createCollection' => [Shop::class, 'shop'],
			'shop/date:getCollectionCalendar' => [Shop::class, 'shop'],
			'shop/date:updateOrderCollection' => [Date::class, 'ids'],
			'shop/date:updateCatalogsCollection' => [Date::class, 'ids'],
			// La boutique ne se cherche que parmi celles de la structure postée : (b) poste B et la boutique de A
			'shop/date:getMonth' => ['shopPast', 'shop'],
			'shop/index:/ferme/{id}/boutiques' => ['structureA', 'id'],
			'shop/point:manage' => ['structureA', 'structure'],
			'shop/public:/shop/public/{fqn}:conditions' => ['shopReserved', 'id'],
			'shop/public:/shop/public/{fqn}:dates' => ['shopReserved', 'id'],
			'shop/public:/shop/public/{fqn}' => ['shopReserved', 'id'],
			'shop/public:/shop/public/{fqn}/{date}' => ['shopReserved', 'id'],
			'shop/public:/shop/public/{fqn}/{date}/panier' => ['dateReserved', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/carte' => ['dateReserved', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/confirmation' => ['dateReserved', 'date'],
			// Le script limité n'est servi qu'à qui lit la boutique réservée, le script complet, sans site d'intégration, qu'à
			// qui l'écrit ; refusés, ils ne rendent rien
			'shop/public:/shop/public/embed-limited.js' => ['shopReserved', 'id'],
			'shop/public:/shop/public/embed-full.js' => ['shopReserved', 'id'],
		];
	}

	/** Les gestes d'une date de la boutique publique lisent la boutique et la date dans leur adresse. */
	protected static function getAddressInputs(): array {
		return [
			'shop/public:/shop/public/{fqn}/{date}/paiement' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doCreatePayment' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doSharedCardSetup' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doSharedCardCharge' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:getBasket' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doCreateSale' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doUpdatePayment' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doUpdateSale' => ['fqn', 'date'],
			'shop/public:/shop/public/{fqn}/{date}/:doCancelCustomer' => ['fqn', 'date'],
		];
	}

	/** La boutique publique refuse le client par sa vue `:denied`, qui dit à qui elle est réservée. */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		return (
			$thrown instanceof \ViewAction and
			new \ReflectionProperty(\ViewAction::class, 'path')->getValue($thrown) === ':denied'
		);

	}

	/**
	 * Les créations d'une date sur une boutique de A, d'un rayon et d'une invitation sur une boutique collective de A,
	 * d'un point de retrait et d'un membre de boutique collective dans la structure postée.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'shop/date:doCreate' => [Shop::class, 'shop'],
			'shop/department:doCreate' => ['shopShared', 'shop'],
			'shop/shopInvite:doCreate' => ['shopShared', 'shop'],
			'shop/point:doCreate' => ['structureA', 'structure'],
			'shop/range:doCreate' => ['structureA', 'structure'],
		];
	}

	/** La feuille des ventes d'une date rend une page vide, sans demander son rendu à www.dev (`PdfLib::setBlank()`). */
	public function setUp(): void {

		parent::setUp();

		\main\PdfLib::setBlank(TRUE);

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testDate(): void {
		$this->attackModule(Date::class);
	}

	public function testDepartment(): void {
		$this->attackModule(Department::class);
	}

	public function testPoint(): void {
		$this->attackModule(Point::class);
	}

	public function testRange(): void {
		$this->attackModule(Range::class);
	}

	public function testShare(): void {
		$this->attackModule(Share::class);
	}

	public function testShop(): void {
		$this->attackModule(Shop::class);
	}

	public function testStructure(): void {
		$this->attackModule(\structure\Structure::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {
		return [
			'shop/configuration:doUpdate' => [
				// La liste se lit parmi les clients ou les groupes de la structure de la boutique
				'limitCustomers' => [self::SECOND_DISCARDED, \selling\CustomerLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'],
				'limitGroups' => [self::SECOND_DISCARDED, \selling\CustomerGroupLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'],
			],
			'shop/date:doUpdateCatalog' => [
				'catalog' => 'property structure',
				// Le catalogue de A a sa gamme dans la boutique : `validateShop()` le laisse passer, la garde du vendeur le refuse
				'catalog#collective' => ['commercialisation/shop/page/date.p.php', '$data->eDate[\'shop\']->canShareRead($data->eCatalog[\'structure\']) === FALSE', 3],
			],
			'shop/date:doUpdatePoint' => ['point' => 'property structure'],
			'shop/range:doCreate' => ['catalog' => 'Range::catalog.check'],
			// La boutique se lit sans borne, et le formulaire listerait ses livraisons à venir : le droit de créer la gamme la refuse
			// quand la structure ouverte n'y est pas productrice (`Range::canCreate()`, `Shop::canShareRead()`)
			'shop/range:create' => ['shop' => 'canCreate'],
		];
	}

	/**
	 * La gamme s'ouvre dans une boutique collective que la structure a rejointe, avec un catalogue de la structure. La date
	 * a déjà un point de la structure : sans lui, `DateLib::updatePoint()` refuserait celui de A faute de point connu.
	 */
	protected function createSecondInput(string $key, string $field): array {

		return match($key) {
			'shop/configuration:doUpdate' => $this->createShopInput($field),
			'shop/date:doUpdateCatalog' => match($field) {
				'catalog' => ['date' => $this->createDate($this->createShop('Boutique du banc '.uniqid())), 'catalog' => $this->createCatalog(), 'status' => 1],
				'catalog#collective' => ['date' => $this->getDateSharedSecond(), 'catalog' => $this->createCatalogInShop($this->eDateSharedSecond['shop']), 'status' => 1],
			},
			'shop/date:doUpdatePoint' => ['id' => $this->createDateWithPoint(), 'point' => $this->createPoint(), 'status' => 1],
			'shop/range:doCreate' => ['shop' => $this->createShare()['shop'], 'catalog' => $this->createCatalog(), 'status' => Range::MANUAL],
			'shop/range:create' => ['shop' => $this->createShareWithDate()['shop']],
		};

	}

	/** Les réglages d'une boutique neuve, postés tels qu'elle les porte, avec un client ou un groupe dans la liste éprouvée. */
	private function createShopInput(string $field): array {

		$eShop = ShopLib::getById($this->createShop('Boutique du banc '.uniqid())['id']);

		$input = ['id' => $eShop];

		foreach((ShopLib::getPropertiesUpdate())($eShop) as $property) {

			$value = $eShop[$property];

			if($value !== NULL) {
				$input[$property] = is_bool($value) ? (int)$value : $value;
			}

		}

		$input[$field] = ($field === 'limitCustomers') ? [$this->getCustomer()] : [$this->getCustomerGroup()];

		return $input;

	}

	/**
	 * Une date de la boutique collective de A : neuve sous F1, qui la tient, puis la même sous F2, qui la rejoint. La date
	 * appartient à A, B n'y vend que par la participation.
	 */
	private function getDateSharedSecond(): Date {

		if($this->eStructure['id'] === \structure\FixtureLib::F1) {
			$this->eDateSharedSecond = $this->createDate($this->createShopShared());
		} else {
			$this->joinAsProducer($this->eDateSharedSecond['shop'], $this->eStructure);
		}

		return $this->eDateSharedSecond;

	}

	/** Un catalogue neuf de la structure ouverte, qui a sa gamme dans la boutique collective (`RangeLib::hasCatalog()`). */
	private function createCatalogInShop(Shop $eShop): \catalog\Catalog {

		$eCatalog = $this->createCatalog();

		$eRange = new Range([
			'shop' => $eShop,
			'structure' => $this->eStructure,
			'catalog' => $eCatalog,
			'department' => new Department(),
			'status' => Range::MANUAL,
			'cDate' => new \Collection(),
		]);

		// Sans build() : il jugerait le catalogue et le rayon choisis, que le banc fixe à des valeurs valides
		RangeLib::create($eRange);

		return $eCatalog;

	}

	private function createDateWithPoint(): Date {

		$eDate = $this->createDate($this->createShop('Boutique du banc '.uniqid()));
		$eDate['points'] = [$this->createPoint()['id']];

		// Sans build() : c'est l'état de départ, la page éprouve l'écriture
		Date::model()->update($eDate, $eDate->extracts(['points']));

		return $eDate;

	}

	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($key) {
			'shop/configuration:doUpdate' => [Shop::model()->where('JSON_CONTAINS(`'.$field.'`, \''.$eElement['id'].'\')')->count()],
			'shop/date:doUpdateCatalog' => [Date::model()->where('JSON_CONTAINS(`catalogs`, \''.$eElement['id'].'\')')->count()],
			'shop/date:doUpdatePoint' => [Date::model()->where('JSON_CONTAINS(`points`, \''.$eElement['id'].'\')')->count()],
			'shop/range:doCreate' => [Range::model()->whereCatalog($eElement)->count()],
			// Le formulaire n'écrit rien
			'shop/range:create' => [],
		};

	}

	/**
	 * Le catalogue qu'une date propose, un catalogue neuf de A ; la boutique collective de A où F1 vend, où entre un
	 * membre ; l'ordre de ses producteurs, F1 seule ; le mois de la date livrée de `shopPast` ; l'adresse de la boutique
	 * de `dateReserved`.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'catalog') {
			return $this->createCatalog()['id'];
		}

		if($value === 'shopJoined') {
			return $this->createShare()['shop']['id'];
		}

		if($value === 'positions') {
			return json_encode([$this->eShareJoined['id']]);
		}

		if($value === 'pastMonth') {
			return new \DateTimeImmutable(\Clock::date())->modify('-40 days')->format('Y-m');
		}

		if($value === 'reservedFqn') {
			return $this->reservedFqn;
		}

		return $this->getInputOfBench($name, $value);

	}

	/**
	 * Les routes qui ouvrent la structure de l'adresse et y désignent une boutique ou une date de A, rejouées en (b) sur
	 * F2, la structure de B : la fiche et le code QR d'une boutique, la date d'une boutique, l'entrée dans une boutique
	 * collective.
	 */
	protected static function getStructureFields(): array {
		return [
			'shop/date:/ferme/{id}/date/{date}' => 'id',
			'shop/index:/ferme/{id}/boutique/{shop}' => 'id',
			'shop/index:/ferme/{id}/boutique/{shop}/qrcode' => 'id',
			'shop/index:/ferme/{id}/boutique/{shop}/qrcode/telecharger' => 'id',
			'shop/range:doCreate' => 'structure',
		];
	}

	/**
	 * La boutique de A se cherche parmi celles que la structure de l'adresse tient ou partage, et la date de A se juge sur
	 * le partage de sa boutique avec elle : les refus ne nomment pas l'élément, et se reconnaissent à leur ligne dans la
	 * page.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return match($key) {
			'shop/index:/ferme/{id}/boutique/{shop}' => (
				$thrown instanceof \NotExistsAction and
				$this->isThrownAt($thrown, 'commercialisation/shop/page/index.p.php', '$data->eShop = $data->ccShop[\'selling\'][$eShop[\'id\']]')
			),
			'shop/index:/ferme/{id}/boutique/{shop}/qrcode',
			'shop/index:/ferme/{id}/boutique/{shop}/qrcode/telecharger' => (
				$thrown instanceof \NotExistsAction and
				$this->isThrownAt($thrown, 'commercialisation/shop/page/index.p.php', 'return $ccShop[\'selling\'][$shopId]')
			),
			'shop/date:/ferme/{id}/date/{date}' => (
				$thrown instanceof \NotAllowedAction and
				$this->isThrownAt($thrown, 'commercialisation/shop/page/date.p.php', '->validateShare($data->e);')
			),
			default => FALSE,
		};

	}

	/**
	 * `Range::canCreate()` refuse à F2 la boutique collective de A sans la nommer, et l'admet dans une autre boutique de A
	 * qu'elle a rejointe. Le catalogue n'est pas posté ici : celui de A dans une boutique rejointe est un second élément
	 * (`getSecondElements()`).
	 */
	protected function getAimedOwnInput(string $key): array {

		if($key !== 'shop/range:doCreate') {
			return [];
		}

		$eShop = $this->createShopShared();
		$this->joinAsProducer($eShop, \structure\StructureLib::getById(\structure\FixtureLib::F2));

		return ['shop' => $eShop['id']];

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Shop::class => $this->createShop('Boutique du banc '.uniqid()),
			'shopShared' => $this->createShopShared(),
			'shopJoined' => $this->createShopJoined(),
			Date::class => $this->createDate($this->createShop('Boutique du banc '.uniqid())),
			'dateSold' => $this->createDateSold(),
			Department::class => $this->createDepartment(),
			Point::class => $this->createPoint(),
			Range::class => $this->createRange(),
			Share::class => $this->createShare(),
			\structure\Structure::class, 'structureA' => $this->eStructure,
			'catalog' => $this->createCatalog(),
			'shopPast' => $this->createShopPast(),
			'shopReserved' => $this->createShopReserved(),
			'dateReserved' => $this->createDate($this->createShopReserved()),
		};

	}

	/** Une boutique de A dont une date a été livrée il y a quarante jours, pour que son mois existe (`DateLib::getPastMonthsByShop()`). */
	private function createShopPast(): Shop {

		$eShop = $this->createShop('Boutique passée du banc '.uniqid());

		$eDate = $this->createDate($eShop);

		Date::model()->update($eDate, [
			'orderStartAt' => new \DateTimeImmutable(\Clock::datetime())->modify('-45 days')->format('Y-m-d H:i:s'),
			'orderEndAt' => new \DateTimeImmutable(\Clock::datetime())->modify('-42 days')->format('Y-m-d H:i:s'),
			'deliveryDate' => new \DateTimeImmutable(\Clock::date())->modify('-40 days')->format('Y-m-d'),
		]);

		return $eShop;

	}

	/** Une boutique de A réservée à un client qui n'existe pas : seuls ceux qui vendent pour A la lisent (`Shop::canCustomerRead()`). */
	private function createShopReserved(): Shop {

		$eShop = $this->createShop('Boutique réservée du banc '.uniqid(), ['limitCustomers' => [PHP_INT_MAX]]);

		$this->reservedFqn = $eShop['fqn'];

		return $eShop;

	}

	private function createShopShared(): Shop {
		return $this->createShop('Boutique collective du banc '.uniqid(), ['shared' => TRUE, 'hasPoint' => FALSE]);
	}

	private function createShopJoined(): Shop {

		$this->eShareJoined = $this->createShare();

		return ShopLib::getById($this->eShareJoined['shop']['id']);

	}

	/** Une date dont une vente est confirmée, que la feuille des ventes imprime (`SaleLib::getForLabelsByDate()`). */
	private function createDateSold(): Date {

		$eShop = $this->createShop('Boutique du banc '.uniqid());
		$eDate = $this->createDate($eShop);

		$this->createItem($this->createSale(properties: [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate'],
		]), $this->getProduct());

		return $eDate;

	}

	/** Une boutique collective rejointe, qui a une livraison à venir : ce que le formulaire d'une gamme lirait de A. */
	private function createShareWithDate(): Share {

		$eShare = $this->createShare();
		$this->createDate($eShare['shop']);

		return $eShare;

	}

	private function createDate(Shop $eShop): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => new \DateTimeImmutable(\Clock::datetime())->modify('-1 day')->format('Y-m-d H:i:s'),
			'orderEndAt' => new \DateTimeImmutable(\Clock::datetime())->modify('+2 days')->format('Y-m-d H:i:s'),
			'deliveryDate' => new \DateTimeImmutable(\Clock::date())->modify('+3 days')->format('Y-m-d'),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog',
		]);

		// Sans build() : il jugerait les dates de commande et de livraison saisies, que le banc fixe à des valeurs valides
		DateLib::create($eDate);

		return $eDate;

	}

	private function createDepartment(): Department {

		$eDepartment = new Department([
			'shop' => $this->createShopShared(),
			'name' => 'Rayon du banc',
			'icon' => NULL,
			'catalogs' => [],
		]);

		// Sans build() : il jugerait le nom et l'icône saisis, que le banc fixe à des valeurs valides
		DepartmentLib::create($eDepartment);

		return $eDepartment;

	}

	private function createPoint(): Point {

		$ePoint = new Point([
			'structure' => $this->eStructure,
			'name' => 'Point du banc '.uniqid(),
			'type' => Point::PLACE,
			'status' => Point::ACTIVE,
		]);

		// Sans build() : il jugerait le nom et le type saisis, que le banc fixe à des valeurs valides
		PointLib::create($ePoint);

		return $ePoint;

	}

	private function createRange(): Range {

		$eShop = $this->createShopShared();
		$this->joinAsProducer($eShop, $this->eStructure);

		$eRange = new Range([
			'shop' => $eShop,
			'structure' => $this->eStructure,
			'catalog' => $this->createCatalog(),
			'department' => new Department(),
			'status' => Range::MANUAL,
			'cDate' => new \Collection(),
		]);

		// Sans build() : il jugerait le catalogue et le rayon choisis, que le banc fixe à des valeurs valides
		RangeLib::create($eRange);

		return $eRange;

	}

	private function createShare(): Share {

		$eShop = $this->createShopShared();
		$this->joinAsProducer($eShop, $this->eStructure);

		return Share::model()
			->select(Share::getSelection())
			->whereShop($eShop)
			->whereStructure($this->eStructure)
			->get();

	}

	private function createCatalog(): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue du banc '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

}
?>
