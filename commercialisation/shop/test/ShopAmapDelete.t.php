<?php
namespace shop;

/**
 * La boutique d'une AMAP ne se supprime pas (`Shop::acceptDelete()`) : elle porte le calendrier des distributions
 * (`amap\Distribution.shopDate`), les ventes des contrats et les producteurs qui y participent. Avant, la règle
 * retombait sur `acceptWrite()`, et tout gestionnaire de l'AMAP la supprimait par `/shop/:doDelete`, que la roue de la
 * boutique lui proposait sous l'id d'une structure productrice qu'il gère aussi : les producteurs en sortaient, les
 * dates ouvertes étaient fermées, et `ShopLib::getByAmap()` ne rendait plus rien.
 *
 * Ce qui se prouve :
 * 1. la route refuse la suppression au bureau de l'AMAP, par `acceptDelete`, et la boutique reste avec ses producteurs ;
 * 2. `doUpdateStatus` refuse `deleted`, valeur qu'aucun écran ne poste, et le bureau ferme puis rouvre toujours la
 *    boutique de l'AMAP (témoin) ; `/shop/configuration:doUpdate` lui est refusé (`acceptNotAmap`) ;
 * 3. la roue, qui lit `assertDelete()` sur la boutique telle que `ShopLib::getList()` la charge, ne l'offre plus, ni
 *    sous l'id de l'AMAP ni sous celui d'une structure productrice qui y participe ;
 * 4. témoin : la boutique d'une structure productrice se supprime toujours par la même route, et une boutique déjà
 *    supprimée ne se supprime pas une seconde fois ;
 * 5. témoin : la fin de l'AMAP, qui passe par `ShopLib::deleteByStructure()` (`amap\CloseLib`), efface toujours sa
 *    boutique ;
 * 6. la fermeture et la réouverture de la boutique de l'AMAP ont leur propre message, sans « votre ».
 *
 * Décor : `\amap\DistributionFixtureTest`. Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=ShopAmapDelete
 */
class ShopAmapDeleteTest extends \amap\DistributionFixtureTest {

	public function testTheBureauCannotDeleteTheAmapShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);
		$shares = Share::model()->whereShop($eShop)->count();

		$this->assertEquals([\NotExpectedAction::class, 'acceptDelete'], $this->executePage('shop/:doDelete', ['id' => $eShop['id']]), 'le bureau supprime la boutique de l\'AMAP');

		$this->assertTrue(ShopLib::getByAmap($eStructureAmap)->is($eShop), 'la boutique de l\'AMAP n\'est plus');
		$this->assertEquals($shares, Share::model()->whereShop($eShop)->count(), 'des producteurs sont sortis de la boutique de l\'AMAP');

	}

	/**
	 * `doUpdateStatus` construit `status`, dont l'enum porte `deleted` : posté à la main, il marquait la boutique
	 * supprimée sans `acceptDelete()` et sans le ménage de `ShopLib::delete()`. Le bureau ferme et rouvre toujours la
	 * boutique de l'AMAP par l'interrupteur de l'écran d'un producteur, mais ne règle plus le reste par l'écran de
	 * paramètres d'une ferme (`acceptNotAmap()`).
	 */
	public function testTheStatusRouteRefusesDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$this->assertEquals([\FailAction::class, 'Shop::status.check'], $this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => Shop::DELETED]), 'le bureau marque supprimée la boutique de l\'AMAP');
		$this->assertTrue(ShopLib::getByAmap($eStructureAmap)->is($eShop), 'la boutique de l\'AMAP est marquée supprimée');

		[$class] = $this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => Shop::CLOSED]);

		$this->assertEquals(\ReloadAction::class, $class, 'le bureau ne ferme plus la boutique de l\'AMAP');
		$this->assertTrue(ShopLib::getById($eShop['id'])->isClosed(), 'la boutique de l\'AMAP fermée n\'est pas fermée');

		[$class] = $this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => Shop::OPEN]);

		$this->assertEquals(\ReloadAction::class, $class, 'le bureau ne rouvre plus la boutique de l\'AMAP');
		$this->assertTrue(ShopLib::getById($eShop['id'])->isOpen(), 'la boutique de l\'AMAP rouverte n\'est pas ouverte');

		// L'interrupteur ne poste que l'état : rien d'autre ne s'écrit par cette route, même posté à la main.
		$eShopBefore = Shop::model()->select(['name', 'description'])->whereId($eShop)->get();

		[$class] = $this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => Shop::CLOSED, 'name' => 'zzTest renommée', 'description' => '<p>zzTest description</p>']);

		$eShopAfter = Shop::model()->select(['name', 'description', 'status'])->whereId($eShop)->get();

		$this->assertEquals(\ReloadAction::class, $class, 'le bureau ne ferme plus la boutique de l\'AMAP quand d\'autres propriétés sont postées');
		$this->assertEquals([$eShopBefore['name'], $eShopBefore['description'], Shop::CLOSED], [$eShopAfter['name'], $eShopAfter['description'], $eShopAfter['status']], 'l\'interrupteur écrit autre chose que l\'état de la boutique');

		$name = $eShopAfter['name'];

		$this->assertEquals([\NotExpectedAction::class, 'acceptNotAmap'], $this->executePage('shop/configuration:doUpdate', ['id' => $eShop['id'], 'name' => 'zzTest renommée']), 'le bureau règle la boutique de l\'AMAP par l\'écran de paramètres d\'une ferme');
		$this->assertEquals($name, ShopLib::getById($eShop['id'])['name'], 'l\'écran de paramètres d\'une ferme a renommé la boutique de l\'AMAP');

	}

	/**
	 * Les messages de fermeture et de réouverture de la boutique d'une AMAP ne disent pas « votre » : elle est celle de
	 * tous ses adhérents. Celle d'une structure productrice garde les siens (témoin).
	 */
	public function testTheAmapShopClosesWithItsOwnMessage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eShop = $this->shop($this->getStructure($this->amap));

		$this->assertEquals('Shop::closedAmap', $this->getReloadMessage(['id' => $eShop['id'], 'status' => Shop::CLOSED]), 'la boutique de l\'AMAP se ferme sur le message d\'une boutique à soi');
		$this->assertEquals('Shop::openedAmap', $this->getReloadMessage(['id' => $eShop['id'], 'status' => Shop::OPEN]), 'la boutique de l\'AMAP se rouvre sur le message d\'une boutique à soi');

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);

		// Sans build(), comme dans testAProducerShopIsStillDeleted() : le test pose lui-même des valeurs valides et uniques.
		$eShopProducer = new Shop([
			'name' => 'zzTest Boutique '.uniqid(),
			'fqn' => 'zztest-boutique-'.uniqid(),
			'structure' => $eStructureProducer,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		$this->inStructure($eStructureProducer, fn() => ShopLib::create($eShopProducer));

		$this->assertEquals('Shop::closed', $this->getReloadMessage(['id' => $eShopProducer['id'], 'status' => Shop::CLOSED]), 'témoin : la boutique d\'une structure productrice a perdu son message de fermeture');
		$this->assertEquals('Shop::opened', $this->getReloadMessage(['id' => $eShopProducer['id'], 'status' => Shop::OPEN]), 'témoin : la boutique d\'une structure productrice a perdu son message de réouverture');

	}

	public function testTheGearDoesNotOfferToDeleteTheAmapShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eShopListed = $this->listed($eStructureAmap, $eShop);

		if($eShopListed->empty()) {
			return;
		}

		$this->assertTrue($eShopListed->assertWrite(), 'témoin : le bureau ne règle pas la boutique de l\'AMAP');
		$this->assertFalse($eShopListed->assertDelete(), 'la roue offre de supprimer la boutique sous l\'id de l\'AMAP');

		// Sous l'id d'une structure productrice qui participe, la roue paraît à qui gère aussi l'AMAP : le compte du bureau
		// possède la structure productrice du décor, qui entre sur la boutique dans la transaction de la méthode, sous elle.
		$eStructureProducer = $this->getStructure($this->producer);
		$this->inStructure($eStructureProducer, fn() => ShareLib::create(new Share(['shop' => $eShop, 'structure' => $eStructureProducer])));

		$eShopListed = $this->listed($eStructureProducer, $eShop);

		if($eShopListed->empty()) {
			return;
		}

		$this->assertTrue($eShopListed->assertWrite(), 'témoin : la roue ne paraît pas sous l\'id de la structure productrice');
		$this->assertFalse($eShopListed->assertDelete(), 'la roue offre de supprimer la boutique de l\'AMAP sous l\'id d\'une structure productrice');

	}

	public function testAProducerShopIsStillDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);

		// Une boutique propre au producteur, écrite sans build(), qui vérifierait le format et l'unicité de fqn, type et
		// shared tels qu'un formulaire de création les poste : le test pose lui-même des valeurs valides et uniques.
		$eShopProducer = new Shop([
			'name' => 'zzTest Boutique '.uniqid(),
			'fqn' => 'zztest-boutique-'.uniqid(),
			'structure' => $eStructureProducer,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		$this->inStructure($eStructureProducer, fn() => ShopLib::create($eShopProducer));

		$eShopListed = $this->listed($eStructureProducer, $eShopProducer);

		if($eShopListed->empty()) {
			return;
		}

		$this->assertTrue($eShopListed->assertDelete(), 'la roue n\'offre plus de supprimer la boutique d\'une structure productrice');

		[$class] = $this->executePage('shop/:doDelete', ['id' => $eShopProducer['id']]);

		$this->assertEquals(\RedirectAction::class, $class, 'la boutique d\'une structure productrice ne se supprime plus');
		$this->assertTrue(ShopLib::getById($eShopProducer['id'])->empty(), 'la boutique d\'une structure productrice est restée');

		$eShopDeleted = new Shop(['status' => Shop::DELETED, 'structure' => $eStructureProducer]);

		$this->assertFalse($eShopDeleted->acceptDelete(), 'une boutique déjà supprimée se supprime encore');

	}

	public function testTheEndOfTheAmapStillRemovesItsShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$this->shop($eStructureAmap);

		ShopLib::deleteByStructure($eStructureAmap);

		$this->assertTrue(ShopLib::getByAmap($eStructureAmap)->empty(), 'la fin de l\'AMAP n\'efface plus sa boutique');

	}

	/** La clé du message de succès que rend `doUpdateStatus`, ou la classe de l'action levée à sa place. */
	private function getReloadMessage(array $input): string {

		$action = $this->executePageAction('shop/:doUpdateStatus', $input);

		if($action instanceof \ReloadAction) {
			return new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

	/**
	 * La boutique telle que l'écran de la structure la charge, et que la roue lit (`HeaderUi::getShop()`). Absente de la
	 * liste, elle rend une boutique vide et un échec qui le nomme.
	 */
	private function listed(\structure\Structure $eStructure, Shop $eShop): Shop {

		$ccShop = ShopLib::getList($eStructure);

		if($ccShop['admin']->offsetExists($eShop['id'])) {
			return $ccShop['admin'][$eShop['id']];
		}

		if($ccShop['selling']->offsetExists($eShop['id'])) {
			return $ccShop['selling'][$eShop['id']];
		}

		$this->assertFail('la boutique #'.$eShop['id'].' n\'est pas dans la liste de la structure #'.$eStructure['id']);

		return new Shop();

	}

}
?>
