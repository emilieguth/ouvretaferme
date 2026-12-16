<?php
namespace media;
/**
 * Manages item vignettes images
 *
 */
class ProductVignetteLib extends MediaLib {

	public function buildElement(): \product\Product {

		$eProduct = POST('id', 'product\Product');

		if($eProduct->empty()) {
			throw new \NotExistsAction('Product');
		}

		// La ligne se lit dans la structure qui la porte, ouverte avant le droit, qui se juge ensuite sur elle
		\structure\StructureLib::connectByIds(\product\Product::model(), [$eProduct['id']]);

		if(
			\product\Product::model()
				->select(\product\Product::getSelectionWithoutPlant())
				->get($eProduct) === FALSE
		) {
			throw new \NotExistsAction('Product');
		}

		// La vignette rendue après l'envoi montre l'espèce du produit, qui vit dans la base de sa structure
		\product\ProductLib::fillPlants(new \Collection([$eProduct]), \product\Product::PLANT_SELECTION);

		if(
			\user\ConnectionLib::isSuper() === FALSE and
			$eProduct->canWrite() === FALSE
		) {
			throw new \NotAllowedAction();
		}

		return $eProduct;

	}

}
?>
