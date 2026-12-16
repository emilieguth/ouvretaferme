<?php
namespace pass;

class OfferProductLib extends OfferProductCrud {

	// Le contenu d'une offre, ses produits lus comme ceux qu'elle peut contenir (`OfferLib::getProducts()`), pour les rangs du panneau
	public static function getByOffer(Offer $eOffer): \Collection {

		$select = OfferProduct::getSelection();
		$select['product'] = \product\Product::getSelectionWithoutPlant();

		return OfferProduct::model()
			->select($select)
			->whereOffer($eOffer)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

}
?>
