<?php
namespace shop;

/**
 * Une date de boutique collective porte les offres de plusieurs producteurs : `OfferLib::getByDate()` lit
 * l'espèce de chaque produit dans la base de son producteur (`ProductLib::fillPlants()`), et rend la
 * connexion telle qu'elle l'a trouvée.
 *
 * Lancement : dev/test package=shop file=PublicPlant
 */
class PublicPlantTest extends ShopSharedFixtureTest {

	public function testSharedDateReadsEachProducerPlant(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		$eDate = $this->createDate($eShop, 3);

		$plants = [];
		$expected = [];

		foreach([$this->eStructureA, $this->eStructureB] as $eStructure) {

			$eOffer = $this->createPlantOffer($eStructure, $eDate);
			$plantId = $eOffer['product']['plant']['id'];
			$plants[$eOffer['product']['id']] = $plantId;

			// Lue ici : la base du producteur est celle qui vient d'écrire son offre
			$expected[$eOffer['product']['id']] = \plant\Plant::model()
				->select(['id', ...\product\Product::PLANT_SELECTION])
				->whereId($plantId)
				->get()
				->extracts(['id', ...\product\Product::PLANT_SELECTION]);

		}

		// L'espèce de B attachée à un produit de A : lue sous la structure de A, elle ne se trouve pas
		$eOfferCrossed = $this->createPlantOffer($this->eStructureA, $eDate, $this->eStructureB);

		$eDate = DateLib::getById($eDate['id']);
		$eDate['shop'] = ShopLib::getById($eShop['id']);
		$eDate['shop']['cShare'] = ShareLib::getByShop($eDate['shop']);

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$cOffer = \catalog\OfferLib::getByDate($eDate);

		$this->assertTrue(\structure\Structure::getConnected()->is($this->eStructure), 'la structure connectée avant la lecture l\'est encore après');

		$read = [];
		$crossed = NULL;

		foreach($cOffer as $eOffer) {

			$eProduct = $eOffer['product'];

			if(isset($plants[$eProduct['id']])) {
				$read[$eProduct['id']] = $eProduct['plant']->extracts(['id', ...\product\Product::PLANT_SELECTION]);
			} else if($eProduct->is($eOfferCrossed['product'])) {
				$crossed = $eProduct['plant']->getArrayCopy();
			}

		}

		$this->assertEquals(['id' => $eOfferCrossed['product']['plant']['id']], $crossed, 'l\'espèce d\'un producteur ne se lit pas sous la structure d\'un autre');

		ksort($read);
		ksort($expected);

		$this->assertEquals($expected, $read, 'chaque offre porte le nom, le fqn et la vignette de l\'espèce de son producteur');

	}

	/** Une offre directe d'un produit à espèce du producteur sur la date, sur le modèle de `SaleSharedCancel`. */
	private function createPlantOffer(\structure\Structure $eStructure, Date $eDate, \structure\Structure $eStructurePlant = new \structure\Structure()): \catalog\Offer {

		$eStructureOwner = $eStructurePlant->empty() ? $eStructure : $eStructurePlant;

		\structure\StructureLib::connectDatabase($eStructureOwner, migrate: FALSE);

		$ePlant = new \plant\Plant([
			'name' => 'zzTest espèce collective '.uniqid(),
			'structure' => $eStructureOwner,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans build() : le décor veut une espèce propre au producteur, que le formulaire d'espèce ne fait naître qu'à l'écran
		\plant\PlantLib::create($ePlant);

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eProduct = new \product\Product([
			'structure' => $eStructure,
			'name' => 'zzTest produit collective '.uniqid(),
			'profile' => \product\Product::PLANT,
			'plant' => $ePlant,
			'distribution' => \product\Product::PRODUCTION,
			'pro' => FALSE,
			'private' => TRUE,
			'privatePrice' => 6.0,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'vat' => \product\ProductSetting::getStartVat($eStructure),
			'discountable' => TRUE,
			'duplicateOf' => new \product\Product()
		]);

		// Sans build() : le décor fixe chaque valeur, le produit n'est pas ce que le test éprouve
		\product\ProductLib::create($eProduct);

		$eOffer = new \catalog\Offer([
			'structure' => $eStructure,
			'type' => $eDate['type'],
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => \product\ProductLib::getById($eProduct['id']),
			'packaging' => NULL,
			'price' => 6.0,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		// Sans build() : une offre de date ne se construit pas seule (`getPropertiesCreate()` la refuse hors API), et
		// `Date::productsList` refuserait une offre directe de producteur sur une date de boutique collective
		\catalog\OfferLib::create($eOffer);

		return $eOffer;

	}

}
?>
