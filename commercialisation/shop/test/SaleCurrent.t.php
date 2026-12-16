<?php
namespace shop;

/**
 * La commande enregistrée d'un client, telle que la page d'une livraison la lit
 * (`SaleLib::getCurrentSalesForDate()`) pour le bloc « Vous avez une commande enregistrée ».
 *
 * Sur une boutique non partagée, la commande est sa propre fille (`getCurrentSalesForDateNotShared()`) :
 * ses lignes se rassemblent depuis elle-même, et ne doivent pas s'effacer en chemin.
 *
 * Décor : la structure de `CatalogFixtureTest`, une boutique non partagée, une livraison à venir et la
 * commande du client du décor avec deux lignes. Tout est posé dans la transaction de la méthode.
 *
 * Lancement : dev/test package=shop file=SaleCurrent
 */
class SaleCurrentTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function testNotSharedOrderKeepsItsItems(): void {

		$eShop = $this->createShop('Boutique de commande '.uniqid());
		$eDate = $this->createDate($eShop);

		$eSale = $this->createSale($this->getCustomer(), [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => FALSE,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate']
		]);

		$this->createItem($eSale, $this->getProduct());
		$this->createItem($eSale, $this->getProductOther());

		$cSale = SaleLib::getCurrentSalesForDate($eShop, $eDate, $this->getUser(), $this->getCustomer(), new \Collection());

		$this->assertEquals(1, $cSale->count(), 'la commande du client est lue');
		$this->assertEquals(2, $cSale->first()['cSale']->first()['cItem']->count(), 'la commande affichée porte ses deux lignes');
		$this->assertEquals(2, $cSale->first()['cItem']->count(), 'les lignes rassemblées pour l\'annulation sont les deux de la commande');

	}

	private function createDate(Shop $eShop): Date {

		$cOffer = new \Collection();

		$cOffer[] = new \catalog\Offer([
			'catalog' => new \catalog\Catalog(),
			'product' => $this->getProduct(),
			'price' => 3.0,
			'priceInitial' => NULL
		]);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('-1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+2 day')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+3 day')),
			'points' => [],
			'catalogs' => NULL,
			'source' => 'date-direct',
			'cOffer' => $cOffer
		]);

		DateLib::create($eDate);

		return $eDate;

	}

}
?>
