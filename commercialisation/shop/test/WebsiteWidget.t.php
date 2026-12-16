<?php
namespace shop;

/**
 * Les codes de boutique d'une page de site (`@shop=12`, `@fullShop=12`) se lisent en une requête pour toute la
 * page : une page se rend à chaque visite anonyme, et son auteur y écrit autant de codes qu'il veut.
 *
 * Lancement : dev/test package=shop file=WebsiteWidget
 */
class WebsiteWidgetTest extends ShopPageFixtureTest {

	private function webpage(string $content): \website\Webpage {

		// fill() ne lit que le contenu et l'id de la page : une page en mémoire suffit, sans rien écrire hors de la transaction
		return new \website\Webpage(['id' => 1, 'content' => $content]);

	}

	public function testShopsReadOnceForThePage(): void {

		$eWebsite = new \website\Website(['structure' => $this->eStructure]);

		$eShopFirst = $this->createShop();
		$eShopSecond = $this->createShop();
		$eShopThird = $this->createShop();

		$eWebpageOne = $this->webpage('<p>@shop='.$eShopFirst['id'].' @fullShop='.$eShopFirst['id'].'</p>');
		$queriesOne = $this->countQueries(fn() => \website\WidgetLib::fill($eWebsite, $eWebpageOne));

		$eWebpageMany = $this->webpage('<p>@shop='.$eShopFirst['id'].' @shop='.$eShopSecond['id'].' @fullShop='.$eShopThird['id'].' @shop=0'.$eShopSecond['id'].' @shop='.($eShopThird['id'] + 1000000).' @shop</p>');
		$queriesMany = $this->countQueries(fn() => \website\WidgetLib::fill($eWebsite, $eWebpageMany));

		$this->assertEquals($queriesOne, $queriesMany, 'six codes de boutique coûtent les lectures d\'un seul par forme d\'intégration');

		$widgets = $eWebpageMany['widgets'];

		$this->assertEquals(6, count($widgets), 'chaque code écrit a son widget');
		$this->assertTrue(($widgets['@shop='.$eShopFirst['id']])() !== '', 'une boutique de la structure se rend');
		$this->assertTrue(($widgets['@fullshop='.$eShopThird['id']])() !== '', 'sous les deux formes d\'intégration');
		$this->assertTrue(($widgets['@shop=0'.$eShopSecond['id']])() !== '', 'un zéro devant l\'identifiant désigne la même boutique');
		$this->assertEquals('', ($widgets['@shop='.($eShopThird['id'] + 1000000)])(), 'une boutique qui n\'existe pas ne rend rien');
		$this->assertEquals('', ($widgets['@shop'])(), 'un code sans boutique ne rend rien');

		$queriesObserverOne = $this->countQueries(fn() => WebsiteObserverLib::getWidgets($eWebsite)['shop'](['a' => $eShopFirst['id']]));
		$queriesObserverMany = $this->countQueries(fn() => WebsiteObserverLib::getWidgets($eWebsite)['shop'](['a' => $eShopFirst['id'], 'b' => $eShopSecond['id'], 'c' => $eShopThird['id']]));

		$this->assertEquals($queriesObserverOne, $queriesObserverMany, 'trois boutiques se lisent comme une seule');

	}

	public function testShopOfOtherStructure(): void {

		$eShopPrivate = $this->createShop();
		$eShopShared = $this->createShop(TRUE);

		// Seul l'id de la structure compte au contrôle d'accès, une autre structure n'a pas à exister
		$eWebsiteOther = new \website\Website(['structure' => new \structure\Structure(['id' => $this->eStructure['id'] + 1000000])]);

		$widgets = WebsiteObserverLib::getWidgets($eWebsiteOther)['shop'](['private' => $eShopPrivate['id'], 'shared' => $eShopShared['id']]);

		$this->assertEquals('', ($widgets['private'])(), 'la boutique d\'une autre structure ne se pose pas sur un site');
		$this->assertTrue(($widgets['shared'])() !== '', 'sauf quand elle est partagée');

	}

}
?>
