<?php
new \catalog\CatalogPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));

		return new \catalog\Catalog([
			'structure' => $data->eStructure,
		]);

	})
	->create(function($data) {

		$data->e['availability'] = \catalog\CatalogLib::getDefaultAvailability($data->e['structure']);

		throw new ViewAction($data);

	})
	->doCreate(fn($data) => throw new RedirectAction(\structure\StructureUi::urlSellingCatalog($data->e['structure']).'?catalog='.$data->e['id'].'&success=catalog\\Catalog::created'));

new \catalog\CatalogPage(fn($data) => \structure\StructureLib::connectByIds(\catalog\Catalog::model(), [INPUT('id')]))
	->read('show', function($data) {

		$data->e['cOffer'] = \catalog\OfferLib::getByCatalog($data->e, onlyActive: FALSE, reorderVariants: TRUE, withFamily: TRUE);
		$data->e['nProductVatRateMissing'] = \catalog\OfferLib::countVatRateMissing($data->e['cOffer']);
		$data->e['cCategory'] = \product\CategoryLib::getByStructure($data->e['structure'], index: 'id');
		$data->e['cCustomer'] = \selling\CustomerLib::getRestrictedByCollection($data->e['cOffer']);
		$data->e['cCustomerGroup'] = \selling\CustomerGroupLib::getRestrictedByCollection($data->e['cOffer']);
		$data->e['cShop'] = \shop\ShopLib::getRestrictedByCollection($data->e['cOffer']);

		throw new ViewAction($data);

	})
	->write('doSynchronizePrices', function($data) {

		\catalog\CatalogLib::synchronizePrices($data->e);

		throw new ReloadAction('catalog', 'Catalog::synchronizedPrices');

	})
	->update()
	->doUpdate(fn($data) => throw new ReloadAction('catalog', 'Catalog::updated'))
	->read('duplicate', function($data) {

		throw new ViewAction($data);

	}, addValidate: ['acceptDuplicate'])
	->write('doDuplicate', function($data) {

		$fw = new \FailWatch();

		$eCatalogNew = \catalog\CatalogLib::buildDuplicate($data->e, $_POST);

		$fw->validate();

		\catalog\CatalogLib::duplicate($eCatalogNew);

		throw new RedirectAction(\structure\StructureUi::urlSellingCatalog($eCatalogNew['structure']).'?catalog='.$eCatalogNew['id'].'&success=catalog\\Catalog::duplicated');
	}, addValidate: ['acceptDuplicate'])
	->doDelete(fn($data) => throw new RedirectAction(\structure\StructureUi::urlSellingCatalog($data->e['structure']).'?success=shop\\Catalog::deleted'));

new Page()
	->post('/api/catalog/offers', function($data) {

		$cCatalog = \catalog\CatalogLib::getByIds(POST('catalogs', 'array'))->validate('canRead');

		throw new JsonAction(
			\catalog\OfferLib::getForApi($cCatalog)
		);

	});
?>
