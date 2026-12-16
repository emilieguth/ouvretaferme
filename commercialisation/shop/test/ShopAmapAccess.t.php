<?php
namespace shop;

/**
 * La boutique d'une AMAP est celle de ses adhérents (`Shop::acceptAmapCustomer()`) : une fiche active de l'AMAP,
 * que seul son bureau pose. Avant, elle se lisait sans compte, et tout compte y commandait : la commande lui créait
 * une fiche active chez l'AMAP, qui le comptait dès lors parmi ses adhérents.
 *
 * Ce qui se prouve, chaque route jouée par le routeur :
 * - le visiteur, le compte sans fiche, la fiche fusionnée, l'adhérent sorti et le producteur d'une structure qui ne
 *   participe pas à la boutique ne la lisent pas : `:denied` sur la boutique et sur la date, `NotAllowedAction` sur
 *   `:conditions` et `:dates`, un script vide pour `embed-limited.js` ;
 * - l'adhérent sorti ne commande plus, ni `:doCreateSale` ni `:doUpdateSale` ;
 * - le bureau et le producteur qui participe la lisent, et n'y commandent pas : ni fiche ni vente écrite ;
 * - l'écran de la boutique, vu de la ferme qui participe, sait que l'AMAP l'a éteinte, et la dit fermée à ses clients ;
 * - l'adhérent actif la lit et y commande ;
 * - une boutique dont la structure n'a pas son type fait lever les deux gardes, au lieu de les ouvrir ;
 * - une boutique de producteur sans liste reste ouverte au visiteur ;
 * - les deux chemins hors de la boutique : la carte de l'espace client ne mène plus un ancien acheteur sorti à la
 *   boutique, et l'e-mail d'ouverture des ventes ne part qu'aux adhérents actifs.
 *
 * Décor : `\amap\SubscriptionFixtureTest`. Chaque profil est joué par le compte fictif `userEmployee`, dont la
 * méthode pose la fiche ou l'adhésion qu'il lui faut dans sa transaction, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=ShopAmapAccess
 */
class ShopAmapAccessTest extends \amap\SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	public function testVisitorIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		$this->play('visitor', $scene);

		$this->assertRefused($scene, 'le visiteur');

	}

	public function testRefusedAccounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		foreach([
			'none' => 'le compte sans fiche',
			'merged' => 'la fiche fusionnée',
			'retired' => 'l\'adhérent sorti',
			'producerOther' => 'le producteur d\'une structure qui ne participe pas',
		] as $profile => $label) {

			$this->play($profile, $scene);

			$this->assertRefused($scene, $label);

		}

	}

	public function testRetiredMemberDoesNotOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		$this->play('retired', $scene);
		$this->setClock($scene['eDate']['orderStartAt']);

		$writes = $this->countWrites($scene);

		foreach([':doCreateSale', ':doUpdateSale'] as $action) {
			[$eAction] = $this->call('POST', $this->datePath($scene).'/'.$action, [], $this->basket($scene));
			$this->assertEquals(':denied', $this->getPath($eAction), 'l\'adhérent sorti passe '.$action);
		}

		$this->assertEquals($writes, $this->countWrites($scene), 'l\'adhérent sorti a écrit une fiche ou une vente');

	}

	public function testBureauAndProducerReadWithoutOrdering(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		foreach([
			'bureau' => 'le bureau',
			'producer' => 'le producteur qui participe',
		] as $profile => $label) {

			$this->play($profile, $scene);

			[$eAction] = $this->call('GET', $this->shopPath($scene));
			$this->assertEquals(':shop', $this->getPath($eAction), $label.' ne lit pas la boutique');

			[$eAction] = $this->call('GET', $this->shopPath($scene).':dates');
			$this->assertTrue($eAction instanceof \ViewAction, $label.' ne lit pas les dates');

			$this->setClock($scene['eDate']['orderStartAt']);

			[$eAction] = $this->call('GET', $this->datePath($scene));
			$this->assertEquals(':shop', $this->getPath($eAction), $label.' ne lit pas la date');
			$this->assertFalse($this->getData($eAction)->canBasket, $label.' a un panier sur la date');

			$writes = $this->countWrites($scene);

			[$eAction] = $this->call('POST', $this->datePath($scene).'/:doCreateSale', [], $this->basket($scene));

			$this->assertTrue($eAction instanceof \RedirectAction, $label.' commande : '.$this->describe($eAction));
			$this->assertEquals($writes, $this->countWrites($scene), $label.' a écrit une fiche ou une vente');

		}

	}

	public function testMemberOrders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		$this->play('member', $scene);

		[$eAction] = $this->call('GET', $this->shopPath($scene));
		$this->assertEquals(':shop', $this->getPath($eAction), 'l\'adhérent actif ne lit pas la boutique');

		[, $output] = $this->call('GET', 'shop/public/embed-limited.js', ['id' => $scene['eShop']['id']]);
		$this->assertTrue($output !== '', 'le script de la boutique est vide pour l\'adhérent actif');

		$this->setClock($scene['eDate']['orderStartAt']);

		[$eAction] = $this->call('GET', $this->datePath($scene));
		$this->assertTrue($this->getData($eAction)->canBasket, 'l\'adhérent actif n\'a pas de panier sur la date');

		$sales = \selling\Sale::model()->whereShopDate($scene['eDate'])->whereCustomer($scene['eCustomer'])->count();

		[$eAction] = $this->call('POST', $this->datePath($scene).'/:doCreateSale', [], $this->basket($scene));

		$this->assertTrue($eAction instanceof \ViewAction, 'la commande de l\'adhérent actif est refusée : '.$this->describe($eAction));
		$this->assertEquals($sales + 1, \selling\Sale::model()->whereShopDate($scene['eDate'])->whereCustomer($scene['eCustomer'])->count(), 'la commande de l\'adhérent actif n\'est pas écrite à sa fiche');

	}

	/**
	 * Sans boutique en ligne, l'adhérent actif ne lit ni ne commande, et la page refusée le sait
	 * (`amapShop`), pour dire que l'AMAP n'en propose pas plutôt que de lui demander d'adhérer.
	 */
	public function testMemberIsRefusedWithoutShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage(shop: FALSE);

		$this->play('member', $scene);

		$this->assertRefused($scene, 'l\'adhérent d\'une AMAP sans boutique en ligne');

		[$eAction] = $this->call('GET', $this->shopPath($scene));
		$this->assertFalse($this->getData($eAction)->amapShop, 'la page refusée ne sait pas que l\'AMAP n\'a pas de boutique en ligne');

		$this->setClock($scene['eDate']['orderStartAt']);

		$sales = \selling\Sale::model()->whereShopDate($scene['eDate'])->whereCustomer($scene['eCustomer'])->count();

		$this->call('POST', $this->datePath($scene).'/:doCreateSale', [], $this->basket($scene));

		$this->assertEquals($sales, \selling\Sale::model()->whereShopDate($scene['eDate'])->whereCustomer($scene['eCustomer'])->count(), 'l\'adhérent commande sur une AMAP sans boutique en ligne');

	}

	/**
	 * L'écran de la boutique, vu de la ferme qui y participe, sait que l'AMAP l'a éteinte : son état n'y est
	 * plus l'interrupteur « Ouverte » (`ShopUi::toggle()`), et le redevient quand l'AMAP la rallume. La boutique
	 * se dit alors fermée à ses clients (`Shop::isClosedToCustomers()`), que lisent la tête de l'écran et la marque de
	 * chaque livraison : aucune ne la dit plus ouverte à côté de l'interrupteur qui la dit fermée.
	 */
	public function testFarmScreenKnowsTheAmapShopIsOff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage(shop: FALSE);

		if($this->assertDecorPresent($scene['eShop']['status'] === Shop::OPEN, 'la boutique de l\'AMAP ouverte, que seule la fonctionnalité éteinte ferme') === FALSE) {
			return;
		}

		$this->play('producer', $scene);

		$path = 'ferme/'.$this->structureFirst.'/boutique/'.$scene['eShop']['id'];

		[$eAction] = $this->call('GET', $path);
		$this->assertFalse($this->getData($eAction)->eShop['amapShop'] ?? NULL, 'la ferme lit comme servie la boutique que l\'AMAP a éteinte');
		$this->assertTrue($this->getData($eAction)->eShop->isClosedToCustomers(), 'la tête et les livraisons disent ouverte la boutique que l\'AMAP a éteinte');

		$this->enableShop($scene['eStructureAmap']);
		$this->connect($this->userEmployee);

		[$eAction] = $this->call('GET', $path);
		$this->assertTrue($this->getData($eAction)->eShop['amapShop'] ?? NULL, 'la ferme lit comme éteinte la boutique que l\'AMAP a rallumée');
		$this->assertFalse($this->getData($eAction)->eShop->isClosedToCustomers(), 'la tête et les livraisons disent fermée la boutique que l\'AMAP a rallumée');

	}

	public function testStructureWithoutTypeThrows(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		$eShop = ShopLib::getById($scene['eShop']['id']);
		$eShop['structure'] = new \structure\Structure(['id' => $scene['eStructureAmap']['id']]);

		$this->assertEquals(\ElementException::class, $this->throwsClass(fn() => $eShop->canCustomerRead(new \selling\Customer())), 'canCustomerRead() ne lève pas sur une structure sans type');
		$this->assertEquals(\ElementException::class, $this->throwsClass(fn() => new \selling\Sale()->canBasket($eShop, $scene['eDate'], new \selling\Customer())), 'canBasket() ne lève pas sur une structure sans type');

	}

	public function testProducerShopStaysOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline(new \user\User());

		$eShop = new Shop([
			'structure' => $this->getStructure($this->structureFirst),
			'shared' => FALSE,
			'limitCustomers' => [],
			'limitGroups' => []
		]);

		$this->assertTrue($eShop->canCustomerRead(new \selling\Customer()), 'la boutique d\'un producteur sans liste est fermée au visiteur');

	}

	/** La carte de l'espace client : l'acheteur sorti n'est plus mené à la boutique, qu'il voyait adhérent. */
	public function testCustomerSpace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();

		// La carte ne vient qu'à une AMAP qui a un contrat de commande par date.
		$this->tune($scene['eContract'], ['profile' => \amap\Contract::ORDER_BY_DATE]);

		$this->play('member', $scene);
		$this->setClock($scene['eDate']['orderStartAt']);

		[$eAction] = $this->call('POST', $this->datePath($scene).'/:doCreateSale', [], $this->basket($scene));

		if($this->assertDecorPresent($eAction instanceof \ViewAction, 'la commande de l\'adhérent, que la carte suit') === FALSE) {
			return;
		}

		$this->assertTrue($this->hasShopCard($scene), 'témoin : la carte ne mène pas l\'adhérent actif à la boutique');

		$this->retire($scene['eCustomer']);

		$this->assertFalse($this->hasShopCard($scene), 'la carte mène l\'acheteur sorti à la boutique de l\'AMAP');

	}

	/** L'e-mail d'ouverture des ventes : les adhérents actifs, ni l'ancien adhérent livré ni la fiche fusionnée. */
	public function testOpenRecipients(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage();
		$eStructureAmap = $scene['eStructureAmap'];

		// L'ancien adhérent a commandé et été livré par la boutique : c'est ainsi que se lisent les clients d'une
		// boutique sans liste. Il sort ensuite de l'AMAP.
		$this->play('member', $scene);
		$this->setClock($scene['eDate']['orderStartAt']);

		[$eAction] = $this->call('POST', $this->datePath($scene).'/:doCreateSale', [], $this->basket($scene));

		if($this->assertDecorPresent($eAction instanceof \ViewAction, 'la commande de l\'adhérent, que la livraison suit') === FALSE) {
			return;
		}

		$this->updatePreparationStatus(\selling\Sale::model()->select('id')->whereShopDate($scene['eDate'])->whereCustomer($scene['eCustomer'])->get(), \selling\Sale::DELIVERED);
		$this->retire($scene['eCustomer']);

		$eCustomerActive = $this->customer($eStructureAmap, 'Actif', email: 'zzaccess.actif@example.org');
		$eCustomerMerged = $this->customer($eStructureAmap, 'Fusionné', email: 'zzaccess.fusionne@example.org');

		$this->merge($eCustomerMerged, $eCustomerActive);

		$eShop = ShopLib::getById($scene['eShop']['id']);
		$eShop['structure'] = $eStructureAmap;

		$emails = OpenLib::getCustomers($eShop);

		$this->assertTrue(in_array('zzaccess.actif@example.org', $emails, TRUE), 'l\'adhérent actif ne reçoit pas l\'e-mail d\'ouverture');
		$this->assertFalse(in_array('zzaccess.adherent@example.org', $emails, TRUE), 'l\'ancien adhérent livré reçoit l\'e-mail d\'ouverture');
		$this->assertFalse(in_array('zzaccess.fusionne@example.org', $emails, TRUE), 'la fiche fusionnée reçoit l\'e-mail d\'ouverture');

	}

	// ---- Décor

	/**
	 * La scène de la souscription, la boutique de l'AMAP et la première date du calendrier, sur une AMAP
	 * qui a allumé sa boutique en ligne, ou non (`$shop`).
	 */
	private function stage(bool $shop = TRUE): array {

		// Le décor écrit au nom de quelqu'un (`createdBy`) : le producteur fictif, administrateur de l'AMAP semée.
		$this->connect($this->userProducer);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($shop) {
			$this->enableShop($eStructureAmap);
		}

		$eShop = ShopLib::getById($this->shop($eStructureAmap)['id']);
		$eDate = DateLib::getById($this->nth($cDistribution, 0)['shopDate']['id']);

		return [
			'eProductBasket' => $this->offerOnDate($eDate),
			'eStructureAmap' => $eStructureAmap,
			'eContract' => $eContract,
			'eProduct' => $eProduct,
			'ePoint' => $ePoint,
			'eShop' => $eShop,
			'eDate' => $eDate,
			'eCustomer' => new \selling\Customer()
		];

	}

	/**
	 * Le compte `userEmployee` dans un profil : sa fiche chez l'AMAP, ou son adhésion à une structure. Les profils se
	 * suivent dans une même méthode : chacun retire d'abord ce que le précédent a posé.
	 */
	private function play(string $profile, array &$scene): void {

		$eUser = $this->getUser($this->userEmployee);
		$eStructureAmap = $scene['eStructureAmap'];

		$cMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereUser($eUser)
			->whereStructure('IN', [$this->amap, $this->structureFirst, $this->structureSecond])
			->getCollection();

		foreach($cMember as $eMember) {
			\structure\MemberLib::delete($eMember);
		}

		// La fiche du profil précédent reste à l'AMAP, déliée du compte.
		$eCustomerExisting = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerExisting->notEmpty()) {
			$eCustomerExisting['user'] = new \user\User();
			\selling\CustomerLib::update($eCustomerExisting, ['user']);
		}

		$scene['eCustomer'] = new \selling\Customer();

		if($profile === 'visitor') {
			\user\ConnectionLib::setOnline(new \user\User());
			$this->forgetSeed();
			return;
		}

		// Un téléphone, que :doCreateSale exige du compte. Sans build() : un numéro que le schéma accepte, posé pour
		// atteindre la commande et non pour éprouver la saisie.
		$eUser['phone'] = '0600000000';
		\user\UserLib::update($eUser, ['phone']);

		switch($profile) {

			case 'member' :
				$scene['eCustomer'] = $this->customer($eStructureAmap, 'Adhérent', $eUser, 'zzaccess.adherent@example.org');
				break;

			case 'retired' :
				$scene['eCustomer'] = $this->customer($eStructureAmap, 'Sorti', $eUser, 'zzaccess.sorti@example.org');
				$this->retire($scene['eCustomer']);
				break;

			case 'merged' :
				$scene['eCustomer'] = $this->customer($eStructureAmap, 'Fusionné', $eUser, 'zzaccess.fusionne-compte@example.org');
				$this->merge($scene['eCustomer'], $this->customer($eStructureAmap, 'Conservé'));
				break;

			case 'bureau' :
				$this->addMember($eStructureAmap, $eUser);
				break;

			case 'producer' :
				$this->addMember($this->getStructure($this->structureFirst), $eUser);
				break;

			case 'producerOther' :
				$this->addMember($this->getStructure($this->structureSecond), $eUser);
				break;

			case 'none' :
				break;

		}

		$this->connect($this->userEmployee);

	}

	private function addMember(\structure\Structure $eStructure, \user\User $eUser): void {

		// Le membre est une ligne de sa structure, qui l'écrit
		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		])));

	}

	/** Sans `amap\CustomerLib::retire()`, qui lit les souscriptions et les adhésions : seul compte ici le statut de la fiche. */
	private function retire(\selling\Customer $eCustomer): void {

		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

	}

	/**
	 * La trace de la fusion seule, sans `CustomerMergeLib::merge()` : la fiche absorbée reste active, pour que la
	 * garde soit prouvée sur `mergedTo` et non sur le statut, que `retire()` éprouve déjà.
	 */
	private function merge(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$eCustomerFrom['mergedTo'] = $eCustomerTo;
		\selling\CustomerLib::update($eCustomerFrom, ['mergedTo']);

	}

	private function hasShopCard(array $scene): bool {

		$space = \selling\CustomerLib::getSpaceByUser($this->getUser($this->userEmployee));

		return $space['cShop']->contains(fn(Shop $eShop) => $eShop->is($scene['eShop']));

	}

	/** Ce qu'un refus laisse lire : rien de la boutique, de ses dates ni de son script. */
	private function assertRefused(array $scene, string $label): void {

		[$eAction] = $this->call('GET', $this->shopPath($scene));
		$this->assertEquals(':denied', $this->getPath($eAction), $label.' lit la boutique');

		[$eAction] = $this->call('GET', $this->datePath($scene));
		$this->assertEquals(':denied', $this->getPath($eAction), $label.' lit la date');

		[$eAction] = $this->call('GET', $this->shopPath($scene).':conditions');
		$this->assertTrue($eAction instanceof \NotAllowedAction, $label.' lit les conditions');

		[$eAction] = $this->call('GET', $this->shopPath($scene).':dates');
		$this->assertTrue($eAction instanceof \NotAllowedAction, $label.' lit les dates');

		[, $output] = $this->call('GET', 'shop/public/embed-limited.js', ['id' => $scene['eShop']['id']]);
		$this->assertEquals('', $output, $label.' reçoit le script de la boutique');

	}

	private function shopPath(array $scene): string {
		return 'shop/public/'.$scene['eShop']['fqn'];
	}

	private function datePath(array $scene): string {
		return 'shop/public/'.$scene['eShop']['fqn'].'/'.$scene['eDate']['id'];
	}

	/**
	 * Un produit du producteur offert en direct sur la date, comme `BasketDueTest::ordered()` : le produit du contrat
	 * se souscrit, il ne se met pas au panier.
	 */
	private function offerOnDate(Date $eDate): \product\Product {

		$eProductCreated = $this->product(5.0);

		// Le produit et son offre sont des lignes du producteur, qui les relit et les écrit
		return $this->inStructure($eProductCreated['structure'], function() use($eProductCreated, $eDate) {

			$eProduct = \product\ProductLib::getById($eProductCreated['id']);

			// Sans build() : une offre de date ne se construit pas seule (`getPropertiesCreate()` la refuse hors API), et
			// `Date::productsList`, qui la fait naitre, refuserait une offre directe de producteur sur une date de boutique
			// collective. Le test n'éprouve pas l'offre, il lui faut une ligne que la commande relit par son id.
			\catalog\OfferLib::create(new \catalog\Offer([
				'structure' => $eProduct['structure'],
				'type' => $eDate['type'],
				'date' => $eDate,
				'catalog' => new \catalog\Catalog(),
				'product' => $eProduct,
				'packaging' => NULL,
				'price' => 5.0,
				'priceInitial' => NULL,
				'priceSteps' => []
			]));

			return $eProduct;

		});

	}

	/** Ce que poste le panier : deux pièces du produit offert sur la date, au point de retrait du collectif. */
	private function basket(array $scene): array {

		return [
			'products' => [$scene['eProductBasket']['id'] => ['number' => 2]],
			'shopPoint' => $scene['ePoint']['id']
		];

	}

	/** Les fiches du compte et les ventes de la date : ce qu'une commande refusée ne doit pas écrire. */
	private function countWrites(array $scene): array {

		return [
			\selling\Customer::model()->whereUser($this->getUser($this->userEmployee))->count(),
			\selling\Sale::model()->whereShopDate($scene['eDate'])->count()
		];

	}

	/**
	 * Une route jouée comme le routeur la joue, sur la forme de `BasketDueTest::executeRoute()`, avec ce qu'elle a écrit
	 * sur la sortie : un script se lit là, et non dans une action.
	 *
	 * @return array{0: ?\Action, 1: string}
	 */
	private function call(string $method, string $path, array $get = [], array $post = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		$data = new \stdClass();
		$data->isLogged = \user\ConnectionLib::getOnline()->notEmpty();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$eAction = NULL;

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
		} catch(\Action $action) {
			$eAction = $action;
		} finally {
			$output = ob_get_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		return [$eAction, $output];

	}

	/** L'action levée, avec l'adresse d'une redirection : c'est elle qui dit quelle porte a refusé. */
	private function describe(?\Action $eAction): string {

		if($eAction === NULL) {
			return 'aucune action';
		}

		if($eAction instanceof \RedirectAction) {
			return 'RedirectAction vers '.new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($eAction);
		}

		return get_class($eAction);

	}

	private function getPath(?\Action $eAction): ?string {

		if(($eAction instanceof \ViewAction) === FALSE) {
			return ($eAction === NULL) ? NULL : get_class($eAction);
		}

		return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($eAction);

	}

	private function getData(?\Action $eAction): \stdClass {

		if(($eAction instanceof \ViewAction) === FALSE) {
			return new \stdClass();
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($eAction);

	}

	private function throwsClass(\Closure $callback): ?string {

		try {
			$callback();
			return NULL;
		} catch(\Throwable $e) {
			return get_class($e);
		}

	}

}
?>
