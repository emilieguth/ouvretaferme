<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get('/ferme/{id}/catalogues', function($data) {

		$data->eStructure->validate('canSelling');

		$data->products = \catalog\OfferLib::countCatalogsByStructure($data->eStructure);
		$data->cCatalog = \catalog\CatalogLib::getByStructure($data->eStructure);
		$data->eCatalogSelected = new \catalog\Catalog();

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'selling-catalog-start');

		if(get_exists('catalog')) {

			$eCatalog = GET('catalog', 'catalog\Catalog', fn() => new \catalog\Catalog());

			if($eCatalog->notEmpty()) {
				$data->cCatalog->validateOffset($eCatalog);
				$data->eCatalogSelected = $data->cCatalog[$eCatalog['id']];
			}

			\structure\MemberLib::setViewCached('viewShopCatalogCurrent', $data->eStructure, $eCatalog);

		} else {

			$catalogViewed = \structure\MemberLib::getViewCached($data->eStructure, 'viewShopCatalogCurrent');

			if($catalogViewed !== NULL and $data->cCatalog->offsetExists($catalogViewed)) {
				$data->eCatalogSelected = $data->cCatalog[$catalogViewed];
			} else {
				$data->eCatalogSelected = $data->cCatalog->notEmpty() ?
					$data->cCatalog->first() :
					new \catalog\Catalog();
			}

		}

		if($data->eCatalogSelected->notEmpty()) {
			$data->eCatalogSelected['cOffer'] = \catalog\OfferLib::getByCatalog($data->eCatalogSelected, onlyActive: FALSE, reorderVariants: TRUE, withFamily: TRUE);
			$data->eCatalogSelected['nProductVatRateMissing'] = \catalog\OfferLib::countVatRateMissing($data->eCatalogSelected['cOffer']);
			$data->eCatalogSelected['cCategory'] = \product\CategoryLib::getByStructure($data->eStructure, index: 'id');
			$data->eCatalogSelected['cCustomer'] = \selling\CustomerLib::getRestrictedByCollection($data->eCatalogSelected['cOffer']);
			$data->eCatalogSelected['cCustomerGroup'] = \selling\CustomerGroupLib::getRestrictedByCollection($data->eCatalogSelected['cOffer']);
			$data->eCatalogSelected['cShop'] = \shop\ShopLib::getRestrictedByCollection($data->eCatalogSelected['cOffer']);
			$data->eCatalogSelected['cProductBasket'] = \selling\BasketLib::getByCatalog($data->eCatalogSelected);
		}

		if($data->cCatalog->empty()) {
			$data->hasProducts = \product\ProductLib::existsByStructure($data->eStructure);
		}

		throw new ViewAction($data);

	});
?>
