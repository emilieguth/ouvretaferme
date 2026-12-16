<?php
namespace shop;

/**
 * I2 morceau 4 (chantier AMAP, arbitrage du 04/10) : sur une date d'AMAP, une formule de contrat
 * qui n'a pas d'offre sur la date n'est pas un produit supprimé. Le panneau Produits la lisait comme
 * telle (`OfferLib::aggregateBySales()` rend une offre fantôme pour tout produit vendu sans offre, et
 * `OfferUi::getOneByDate()` la barre et la dit « Supprimé »), alors que des adhérents la reçoivent par
 * leur souscription.
 *
 * Ce qui s'y prouve :
 * - la ligne de la formule porte le nom du contrat, et l'offre fantôme garde sa quantité vendue ;
 * - `\amap\ContractLib::getByShopDate()` rend le contrat sous l'id du produit qu'il sert ;
 * - témoin : la même ligne, sans contrat préparé (ce que la page prépare pour une boutique qui n'est
 *   pas celle d'une AMAP), ne nomme aucun contrat.
 *
 * La date est préparée comme `page/index.p.php` la prépare pour le producteur de la scène : boutique
 * lue par `ShopLib::getList()`, `DateLib::loadManagement()`, puis `cContract`.
 *
 * Décor : `\amap\SubscriptionFixtureTest`. Les formules de la scène n'ont pas d'offre sur la date :
 * le témoin le vérifie sur l'offre avant de lire la ligne.
 *
 * Lancement : dev/test package=shop file=DateContractProduct
 */
class DateContractProductTest extends \amap\SubscriptionFixtureTest {

	public function testAContractProductWithoutOfferIsNotDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureFirst = $this->getStructure($this->structureFirst);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		\amap\SaleLib::createByDistribution($eProducer, $eDistribution);

		$eShop = $this->read($eStructureFirst, ShopLib::getByAmap($eStructureAmap));
		$eDate = DateLib::getByIdAndShop($eDistribution['shopDate']['id'], $eShop, $eShop->getStructureBound($eStructureFirst));
		$eDate['shop'] = $eShop;

		DateLib::loadManagement($eStructureFirst, $eShop, $eDate, $eStructureFirst, \structure\Member::CUSTOMER, 0, eStructureBound: $eShop->getStructureBound($eStructureFirst));

		$cContract = \amap\ContractLib::getByShopDate($eDate);

		$this->assertTrue($cContract->offsetExists($eProduct['id']), 'le contrat n\'est pas rendu sous le produit qu\'il sert');
		$this->assertEquals($eContract['id'], $cContract->offsetExists($eProduct['id']) ? $cContract[$eProduct['id']]['id'] : NULL, 'le produit est rendu sous un autre contrat');

		$cOffer = new \Collection();

		foreach(($eDate['productsIndex'] === 'category') ? $eDate['ccOffer'] : [$eDate['cOffer']] as $cOfferIndexed) {
			foreach($cOfferIndexed as $eOffer) {
				$cOffer->append($eOffer);
			}
		}

		$eOffer = $cOffer->find(fn($eOffer) => $eOffer['product']->is($eProduct))->first();

		$this->assertFalse($eOffer->exists(), 'témoin : la formule a une offre sur la date, la ligne n\'est pas celle qu\'on corrige');
		$this->assertEquals(1.0, $eOffer['sold'], 'la quantité vendue a disparu');

		// Témoin : sans contrat préparé, la formule est la ligne barrée qu'on corrige.
		$eDate['cContract'] = new \Collection();

		$row = $this->row($eStructureFirst, $eShop, $eDate, $eProduct);

		$this->assertFalse(str_contains($row, encode($eContract['name'])), 'témoin : sans contrat, la ligne nomme un contrat');

		$eDate['cContract'] = $cContract;

		$row = $this->row($eStructureFirst, $eShop, $eDate, $eProduct);

		$this->assertTrue(str_contains($row, encode($eContract['name'])), 'la ligne ne nomme pas le contrat qui sert la formule');

		ShareLib::clearCache($eShop);

	}

	/** La boutique telle que `page/index.p.php` la prépare pour la structure qui ouvre l'écran. */
	private function read(\structure\Structure $eStructure, Shop $eShopSeed): Shop {

		$ccShop = ShopLib::getList($eStructure, withDeleted: TRUE);

		$eShop = $ccShop['selling'][$eShopSeed['id']] ?? $ccShop['admin'][$eShopSeed['id']] ?? new Shop();

		$this->assertTrue($eShop->notEmpty(), 'la boutique #'.$eShopSeed['id'].' n\'est pas dans la liste de la structure #'.$eStructure['id']);

		$eShop['cShare'] = ShareLib::getByShop($eShop);

		return $eShop;

	}

	/** La ligne du produit dans le panneau Produits, de son `<tr>` au suivant. */
	private function row(\structure\Structure $eStructure, Shop $eShop, Date $eDate, \product\Product $eProduct): string {

		$h = new \catalog\OfferUi()->getUpdateDate($eStructure, $eShop, $eDate, FALSE);

		$position = strpos($h, encode($eProduct['name']));

		$this->assertTrue($position !== FALSE, 'la formule n\'apparaît pas dans le panneau Produits');

		if($position === FALSE) {
			return '';
		}

		$start = strrpos(substr($h, 0, $position), '<tr');
		$end = strpos($h, '</tr>', $position);

		return substr($h, $start, $end - $start);

	}

}
?>
