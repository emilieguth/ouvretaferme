<?php
namespace amap;

/**
 * La pastille de la boutique d'une AMAP dans les boutiques du producteur.
 *
 * Ce qui s'y prouve : la liste des boutiques que lit la page porte, pour la boutique de l'AMAP, le
 * type de sa structure, dont `ShopUi::getSharedLabel()` tire la pastille « AMAP ».
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 * Lancement : dev/test package=amap file=ShopAmapBadge
 */
class ShopAmapBadgeTest extends DistributionFixtureTest {

	public function testTheAmapShopSaysAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eShopAmap = $this->shop($this->getStructure($this->amap));

		// Construit à la main comme dans `ContractTest::link()` : l'étape `joinable` de `build()` lit
		// la liste des structures que l'écran de rattachement propose, et ce décor n'éprouve pas le
		// rattachement, seulement la boutique qu'il fait rejoindre.
		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureSecond),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

		$this->connect($this->userProducer);

		$eStructure = $this->getStructure($this->structureSecond);
		$ccShop = $this->inStructure($eStructure, fn() => \shop\ShopLib::getList($eStructure, withDate: TRUE));

		$this->assertTrue($ccShop['selling']->offsetExists($eShopAmap['id']), 'la boutique de l\'AMAP n\'est pas dans les boutiques du producteur');

		$eShop = $ccShop['selling'][$eShopAmap['id']];

		$this->assertTrue($eShop['structure']->isAmap(), 'la boutique de l\'AMAP, lue comme la page la lit, ne porte pas le type de sa structure');

	}

}
?>
