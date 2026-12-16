<?php
/**
 * « Nouvel abonnement », un tunnel de deux marches dans un seul formulaire : les livraisons, puis le contenu et le
 * prix. Rien ne s'écrit avant la fin, l'offre n'ayant pas de sens sans son contenu.
 */
$getOffer = function($data): \pass\Offer {

	$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canRead');

	if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	// Ouvrir la base de la structure la migre : l'offre se juge avant, sur la base commune
	$eOffer = new \pass\Offer([
		'structure' => $data->eStructure,
	])->validate('canCreate', 'acceptCreate');

	\structure\StructureLib::connectDatabase($data->eStructure);

	return $eOffer;

};

// L'offre lue en base, sa structure sous le drapeau du package : jamais rendue vide au cadriciel, qui la relirait sans
// ce drapeau ni la base de la structure.
$getOfferById = function($data): \pass\Offer {

	$eOffer = \pass\OfferLib::getById(INPUT('id', 'int'));

	if($eOffer->empty()) {
		throw new NotExistsAction('pass\Offer');
	}

	if(\pass\PassSetting::isActive($eOffer['structure']) === FALSE) {
		throw new NotExistsAction();
	}

	$data->eStructure = $eOffer['structure'];

	// Le contenu se lit dans la base de la structure, ouverte une fois l'offre lisible
	$eOffer->validate('canRead');

	\structure\StructureLib::connectDatabase($data->eStructure);

	return $eOffer;

};

// La recherche du contenu sert le tunnel et le panneau « Modifier l'abonnement », qui poste l'offre : chacun porte la
// garde de l'écriture qu'il prépare, `doCreate` ou `doUpdate`.
$getOfferContent = function($data) use($getOffer, $getOfferById): \pass\Offer {

	if(INPUT('id', '?int') !== NULL) {
		return $getOfferById($data)->validate('canUpdate', 'acceptUpdate');
	} else {
		return $getOffer($data);
	}

};

new \pass\OfferPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement($getOffer)
	->getElement($getOfferById)
	// Lu avant que le cadriciel construise la liste des propriétés du panneau, qui en dépend
	->applyElement(fn($data, \pass\Offer $e) => \pass\OfferLib::fillPasses($e))
	->create(function($data) {

		// Trop nombreux, les produits ne se listent pas : la recherche du contenu les ajoute un par un (`addProduct`)
		$data->products = \pass\OfferLib::countProducts($data->eStructure);
		$data->cProduct = ($data->products <= \pass\Offer::PRODUCTS_LISTED) ? \pass\OfferLib::getProducts($data->eStructure) : new Collection();

		// Le jour de livraison proposé est celui d'aujourd'hui.
		$data->e->merge([
			'type' => \pass\Offer::DATES,
			'deliveries' => 6,
			'frequency' => \pass\Offer::W1,
			'weekday' => (int)date('N', strtotime(\Clock::date())),
			'startsStartAt' => NULL,
			'startsEndAt' => NULL,
			'startsDelay' => NULL,
			'paymentMode' => \pass\Offer::SUBSCRIPTION,
			'shops' => [],
		]);

		$data->e['cShop'] = \pass\OfferLib::getShops($data->eStructure);

		throw new ViewAction($data);

	})
	// « Modifier l'abonnement » : le contenu coché d'abord, puis les autres produits qui peuvent y entrer
	->update(function($data) {

		$data->e['cOfferProduct'] = \pass\OfferProductLib::getByOffer($data->e);
		$data->e['cShop'] = \pass\OfferLib::getShops($data->eStructure);

		$productIds = $data->e['cOfferProduct']->getColumnCollection('product')->getIds();

		$data->products = \pass\OfferLib::countProducts($data->eStructure);
		$data->cProduct = ($data->products <= \pass\Offer::PRODUCTS_LISTED) ?
			\pass\OfferLib::getProducts($data->eStructure)->find(fn(\product\Product $e) => in_array($e['id'], $productIds, TRUE) === FALSE) :
			new Collection();

		// « Personnaliser » s'ouvre sur les dates à venir de la liste
		if($data->e->isList()) {

			$dates = $data->e['dates'];
			$start = max(\Clock::date(), $dates[0]);

			$data->period = [
				'start' => $start,
				'end' => max($start, $dates[count($dates) - 1]),
				'weekdays' => array_values(array_unique(array_map(fn(string $date) => (int)date('N', strtotime($date)), $dates))),
			];

		} else {
			$data->period = NULL;
		}

		throw new ViewAction($data);

	})
	// Le contenu se construit entre `build()` et l'écriture, comme à la création. L'existence d'un abonnement est relue
	// ici : un envoi forgé ne change pas les livraisons d'une offre souscrite.
	->post('doUpdate', function($data) use($getOfferById) {

		$fw = new \FailWatch();

		$data->e = $getOfferById($data);
		$data->e->validate('canUpdate', 'acceptUpdate');

		\pass\OfferLib::fillPasses($data->e);

		$properties = \pass\OfferLib::getPropertiesUpdate()($data->e);

		$data->e->build($properties, $_POST, new \PropertyList('update'));
		$data->e['cOfferProduct'] = \pass\OfferLib::buildProducts($data->e, POST('products', 'array', []), POST('number', 'array', []));

		$fw->validate();

		\pass\OfferLib::update($data->e, array_merge($properties, ['cOfferProduct']));

		throw new ReloadAction('pass', 'Offer::updated');

	})
	// « Archiver » au pied du panneau, « Réactiver » dans la console : l'étape `status.reactivate` juge le retour
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ReloadAction('pass', match($data->e['status']) {
		\pass\Offer::ACTIVE => 'Offer::reactivated',
		\pass\Offer::ARCHIVED => 'Offer::archived',
	}), validate: ['canUpdate'])
	// Le contenu se construit entre `build()` et l'écriture : `doCreate()` du cadriciel écrirait l'offre sans lui.
	->post('doCreate', function($data) use($getOffer) {

		$fw = new \FailWatch();

		$data->e = $getOffer($data);

		$data->e->build(\pass\OfferLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));
		$data->e['cOfferProduct'] = \pass\OfferLib::buildProducts($data->e, POST('products', 'array', []), POST('number', 'array', []));

		$fw->validate();

		\pass\OfferLib::create($data->e);

		throw new RedirectAction(\structure\StructureUi::urlSellingPasses($data->eStructure).'?success=pass\\Offer::created');

	})
	// La recherche du contenu, quand les produits sont trop nombreux pour s'y lister : seuls ceux qui peuvent entrer
	// dans un abonnement sont proposés.
	->post('queryProduct', function($data) use($getOfferContent) {

		$getOfferContent($data);

		$ids = \pass\OfferLib::getProductIds($data->eStructure);

		// Une liste vide ne bornerait plus la recherche
		$data->cProduct = ($ids === []) ?
			new Collection() :
			\product\ProductLib::getFromQuery(POST('query'), $data->eStructure, onlyIds: $ids);

		throw new ViewAction($data);

	})
	// Le rang d'un produit choisi par la recherche, rendu seul : les cases et les quantités déjà saisies n'existent que
	// dans le formulaire
	->post('addProduct', function($data) use($getOfferContent) {

		$getOfferContent($data);

		$data->eProduct = \pass\OfferLib::getProduct($data->eStructure, POST('product', 'int'));

		if($data->eProduct->empty()) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	});
?>
