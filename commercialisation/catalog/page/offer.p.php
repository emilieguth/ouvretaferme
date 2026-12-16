<?php
new \catalog\OfferPage(fn($data) => \structure\StructureLib::connectByIds(\catalog\Offer::model(), [INPUT('id')]))
	->update(function($data) {

		$data->e['cCustomerLimit'] = \selling\CustomerLib::getForRestrictions($data->e['limitCustomers']);
		$data->e['cCustomerExclude'] = \selling\CustomerLib::getForRestrictions($data->e['excludeCustomers']);

		$data->e['cGroupLimit'] = \selling\CustomerGroupLib::getForRestrictions($data->e['limitGroups']);
		$data->e['cGroupExclude'] = \selling\CustomerGroupLib::getForRestrictions($data->e['excludeGroups']);

		$data->e['cShopLimit'] = \shop\ShopLib::getForRestrictions($data->e['limitShops']);
		$data->e['cShopExclude'] = \shop\ShopLib::getForRestrictions($data->e['excludeShops']);

		// Le panneau ne montre les deux listes qu'à partir de deux boutiques : sur une seule, autoriser
		// n'est pas restreindre et interdire revient à retirer le produit du catalogue.
		$data->e['nShop'] = $data->e['catalog']->empty() ? 0 : \shop\ShopLib::getByCatalog($data->e['catalog'])->count();

		$data->e['cProductVariant'] = $data->e->acceptUpdateVariants() ?
			\catalog\OfferLib::getVariantsByFamily($data->e) :
			new Collection();

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {
		throw new ReloadAction('catalog', 'Offer::updated');
	})
	->doDelete(function($data) {
		throw new ReloadAction('catalog', 'Offer::deleted');
	})
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		// L'interrupteur d'une tête bascule toute sa famille (OfferLib::update()) : la réponse ciblée
		// doit porter autant d'instructions que de lignes changées, sans quoi l'écran après réponse
		// diffère de l'écran après rechargement — le garde-fou attaché à « une action ne renvoie que
		// ce qui change ».
		$data->e['cOfferVariant'] = $data->e->isFamily() ?
			\catalog\OfferLib::getByFamily($data->e) :
			new Collection();

		throw new ViewAction($data);

	});


new \catalog\OfferPage(fn($data) => \structure\StructureLib::connectByIds(\catalog\Offer::model(), POST('ids', 'array')))
	->applyCollection(function($data, Collection $c) {
		$c->validateProperty('structure', $c->first()['structure']);
	})
	->doUpdateCollectionProperties('doUpdateStatusCollection', ['status'], fn($data) => throw new ReloadAction())
	->writeCollection('doDeleteCollection', function($data) {

		$data->c->validate('canDelete');

		\catalog\OfferLib::deleteCollection($data->c);

		throw new ReloadAction();

	});

new \catalog\OfferPage(fn($data) => \structure\StructureLib::connectByIds(\catalog\Offer::model(), [INPUT('id')]))
	->applyElement(function($data, \catalog\Offer $e) {

		if($e['priceInitial'] !== NULL) {
			$e['priceDiscount'] = $e['price'];
		}

	})
	->doUpdateProperties('doUpdatePriceSource', ['priceSource'], function($data) {

		throw new ReloadLayerAction('catalog', 'Offer::'.$data->e['priceSource'].'PriceUpdated');

	}, addValidate: ['acceptUpdatePriceSource'])
	// Le prix d'une sous-ligne rattachée appartient à sa famille : l'édition en ligne le refuse comme
	// le panneau ne l'offre pas. La quantité et le colisage restent à la ligne.
	->quick(
		['available', 'price' => ['priceInput', 'price'], 'priceDiscount' => ['priceInput', 'priceDiscount'], 'packaging'],
		validate: fn(string $property) => match($property) {
			'price', 'priceDiscount' => ['canUpdate', 'acceptUpdate', 'acceptUpdatePrice'],
			'available', 'packaging' => ['canUpdate', 'acceptUpdate']
		}
	);

new Page(function($data) {

		if(request_exists('date')) {

			$data->e = \shop\DateLib::getById(REQUEST('date'), \shop\Date::getSelection() + ['shop' => ['shared']])->validate('acceptNotShared', 'acceptAddOffer');

		} else if(request_exists('catalog')) {

			$data->e = \catalog\CatalogLib::getById(REQUEST('catalog'));

		} else {
			throw new NotExpectedAction('Invalid source');
		}

		$data->e['structure']->validate('canWriteSelling');

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($data->e['structure']));

	})
	->get('createCollection', function($data) {

		$data->e['cCategory'] = \product\CategoryLib::getByStructure($data->e['structure'], index: 'id');
		$data->e['cCatalog'] = \catalog\CatalogLib::getByStructure($data->e['structure'], $data->e['type']);

		$cProduct = \product\ProductLib::getForType($data->e['structure'], $data->e['type']);
		\catalog\OfferLib::excludeExisting($data->e, $cProduct);

		$data->e['cProduct'] = $cProduct;

		throw new \ViewAction($data);

	})
	->post('doCreateCollection', function($data) {

		$fw = new FailWatch();

		$products = POST('products', 'array', []);

		$cProduct = \product\ProductLib::getForType($data->e['structure'], $data->e['type']);
		$data->cOffer = \catalog\OfferLib::prepareCollection($data->e, $cProduct, $products, $_POST);

		$fw->validate(onKo: fn() => $fw->has('Offer::empty') ? NULL : \catalog\Offer::fail('createCollectionError'));

		\catalog\OfferLib::createCollection($data->e, $data->cOffer);

		throw new ReloadAction('catalog', 'Offers::created');

	});
?>
