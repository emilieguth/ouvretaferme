<?php
new \structure\StructurePage()
	->read('/ferme/{id}/date/{date}', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$eDate = \shop\DateLib::getById(GET('date'))->validate();
		\shop\ShopLib::getById($eDate['shop'])->validateShare($data->e);

		throw new RedirectAction(\shop\ShopUi::adminDateUrl($data->e, $eDate));

	});

new \shop\DatePage()
	->getCreateElement(function($data) {

		\structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('shop')]);

		$data->eShop = \shop\ShopLib::getById(INPUT('shop'))->validate('canWrite', 'acceptWrite');
		$data->eStructure = \structure\StructureLib::getById($data->eShop['structure'])->validate('canSelling');

		return new \shop\Date([
			'structure' => $data->eStructure,
			'shop' => $data->eShop,
			'type' => $data->eShop['type'],
			'continuous' => INPUT('continuous', 'bool'),
		]);

	})
	->create(function($data) {

		$data->cProduct = \product\ProductLib::getForType($data->e['structure'], $data->e['type']);

		// Si c'est une copie : récupérer également la liste des produits de la date en question
		$data->eDateBase = \shop\DateLib::getById(GET('date'));


		if($data->eDateBase->notEmpty()) {

			$data->eDateBase
				->validateProperty('shop', $data->eShop)
				->validate('acceptCopy');

			$data->eDateBase['shop'] = $data->eShop;
			$data->eDateBase['cOffer'] = \catalog\OfferLib::getForCopy($data->eShop, $data->eDateBase);

			$data->e['catalogs'] = $data->eDateBase['catalogs'];

			$data->e->merge($data->eDateBase->getCopyDates());

		}


		$data->e['cCatalog'] = \catalog\CatalogLib::getForShop($data->eShop, $data->e['type'], defaultCatalogs: $data->e['catalogs']);
		$data->e['cCategory'] = \product\CategoryLib::getByStructure($data->e['structure'], index: 'id');
		$data->e['ccPoint'] = \shop\PointLib::getByStructure($data->e['structure']);

		throw new \ViewAction($data);

	})
	->doCreate(fn($data) => throw new RedirectAction(\shop\ShopUi::adminDateUrl($data->e['structure'], $data->e).'&success=shop\\'.(POST('copied', 'bool') ? 'Date::copied' : 'Date::created')))
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ReloadAction())
	->write('doUpdatePoint', function($data) {

		$data->ePoint = \shop\PointLib::getById(POST('point'))
			->validate('isActive')
			->validateProperty('structure', $data->e['structure']);

		$ccPoint = \shop\PointLib::getByStructure($data->e['structure']);

		$fw = new FailWatch();

		\shop\DateLib::updatePoint($data->e, $data->ePoint, POST('status', 'bool'), $ccPoint);

		$fw->validate();

		$data->e['nPoint'] = \shop\DateLib::countPoints($data->e, $ccPoint);

		throw new ViewAction($data);

	})
	->read('downloadPdf', function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));
		$data->e['shop'] = \shop\ShopLib::getById($data->e['shop']);

		$data->e->canDownload($data->eStructure) ?: throw new NotAllowedAction();

		$data->cSale = \selling\SaleLib::getForLabelsByDate($data->eStructure, $data->e);

		if($data->cSale->empty()) {
			throw new NotExpectedAction('No sale');
		}

		$filename = 'ventes-'.$data->e['id'].'.pdf';

		$url = '/shop/date:getSales?id='.$data->e['id'];
		if($data->eStructure->notEmpty()) {
			$url .= '&structure='.$data->eStructure['id'];
		}
		$url .= '&template='.urlencode(GET('template'));

		$content = \selling\PdfLib::build($url, $filename);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['acceptDownload'])
		->read('downloadCsv', function($data) {

		$eStructure = \structure\StructureLib::getById(INPUT('structure'));
		$data->e['shop'] = \shop\ShopLib::getById($data->e['shop']);

		$data->e->canDownload($eStructure) ?: throw new NotAllowedAction();
		$data->e->canDownloadCsv($eStructure) ?: throw new NotAllowedAction();

		$cSale = \selling\SaleLib::getForLabelsByDate($eStructure, $data->e, selectItems: TRUE, selectPoint: TRUE);

		$hasStructure = $data->e['shop']->isShared();
		$hasVat = $hasStructure ? TRUE : $data->e['structure']->hasVat();

		$export = \selling\CsvLib::getExportItemsBySales($cSale, $hasVat, $hasStructure);
		array_unshift($export, new \selling\CsvUi()->getExportItemsBySalesHeader($hasVat, $hasStructure));

		throw new CsvAction($export, 'ventes.csv');

	}, validate: ['acceptDownload'])
	->doDelete(fn($data) => throw new RedirectAction(\shop\ShopUi::adminUrl($data->e['structure'], $data->e['shop'], 'shop\\Date::deleted')));

new Page(function($data) {

		\structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('shop')]);

		$data->eShop = \shop\ShopLib::getById(INPUT('shop'))->validate('canWrite', 'acceptWrite');
		$data->eStructure = \structure\StructureLib::getById($data->eShop['structure'])->validate('canSelling');

	})
	->get('program', function($data) {

		$data->eShop['hasContinuous'] = \shop\DateLib::getAlwaysByShop($data->eShop)->notEmpty();

		throw new ViewAction($data);

	})
	->get('createCollection', function($data) {

		$data->e = new \shop\Date([
			'structure' => $data->eStructure,
			'shop' => $data->eShop,
			'type' => $data->eShop['type'],
			'catalogs' => NULL,
			'points' => []
		]);

		$data->e['cCatalog'] = \catalog\CatalogLib::getForShop($data->eShop, $data->e['type'], defaultCatalogs: $data->e['catalogs']);
		$data->e['ccPoint'] = \shop\PointLib::getByStructure($data->eStructure);

		if($data->eShop['hasPoint']) {
			$data->points = \shop\DateLib::getPointsByShop($data->eShop, $data->e['ccPoint']);
		} else {
			$data->points = [];
		}

		$data->windows = \shop\DateLib::getWindowsByShop($data->eShop);

		$days = array_keys(array_filter($data->windows, fn(array $window) => $window['recent']));

		$data->calendar = \shop\DateLib::getCalendarByShop($data->eShop, date('Y-m-d', \Clock::shift('+1 day')), date('Y-m-d', \Clock::shift('+3 months')), \series\Repeat::W1, $days, $data->windows);

		throw new ViewAction($data);

	})
	->get('getCollectionCalendar', function($data) {

		$frequency = GET('frequency', \series\Repeat::model()->getPropertyEnum('frequency'), \series\Repeat::W1);
		$days = array_map(fn($day) => var_filter($day, 'int'), GET('days', 'array'));

		$orderEndDays = GET('orderEndDays', 'array');
		$orderEndHour = GET('orderEndHour', 'array');

		$windowsEnd = [];

		foreach($days as $day) {
			$windowsEnd[$day] = [
				'orderEndDays' => $orderEndDays[$day] ?? NULL,
				'orderEndHour' => $orderEndHour[$day] ?? NULL
			];
		}

		$data->calendar = \shop\DateLib::getCalendarByShop($data->eShop, GET('periodStart'), GET('periodEnd'), $frequency, $days, $windowsEnd, GET('datesUnchecked', 'array'));

		throw new ViewAction($data);

	})
	->post('doCreateCollection', function($data) {

		$fw = new FailWatch();

		$cDate = \shop\DateLib::prepareCollection($data->eShop, $_POST);

		$fw->validate();

		\shop\DateLib::createCollection($cDate);

		throw new ReloadAction('shop', 'Date::createdCollection');

	});

new Page(function($data) {

		\structure\StructureLib::connectByIds(\shop\Date::model(), GET('ids', 'array'));

		$data->c = \shop\DateLib::getByIds(GET('ids', 'array'));

		if($data->c->empty()) {
			throw new NotExistsAction('shop\Date');
		}

		\shop\DateLib::prepareShopCollection($data->c);

	})
	->get('updateOrderCollection', function($data) {

		$data->c->validate('canWrite', 'acceptWrite', 'acceptUpdateOrderCollection');

		$data->windows = \shop\DateLib::getWindowsByCollection($data->c);

		throw new ViewAction($data);

	})
	->get('updateCatalogsCollection', function($data) {

		$data->c->validate('canWrite', 'acceptWrite', 'acceptUpdateCatalogs');

		$eDateFirst = $data->c->first();

		$data->e = new \shop\Date([
			'structure' => $eDateFirst['structure'],
			'shop' => $eDateFirst['shop'],
			'type' => $eDateFirst['type'],
			'catalogs' => \shop\DateLib::getCatalogsByCollection($data->c),
		]);

		$data->e['cCatalog'] = \catalog\CatalogLib::getByStructure($data->e['structure'], $data->e['type']);

		throw new ViewAction($data);

	});

new \shop\DatePage(fn($data) => \structure\StructureLib::connectByIds(\shop\Date::model(), POST('ids', 'array')))
	->applyCollection(function($data, Collection $c) {
		\shop\DateLib::prepareShopCollection($c);
	})
	->writeCollection('doUpdateOrderCollection', function($data) {

		$fw = new FailWatch();

		\shop\DateLib::prepareOrderCollection($data->c, $_POST);

		$fw->validate();

		\shop\DateLib::updateOrderCollection($data->c);

		throw new ReloadAction('shop', 'Date::updatedCollection');

	}, addValidate: ['acceptUpdateOrderCollection'])
	->writeCollection('doUpdateCatalogsCollection', function($data) {

		$data->c->validate('acceptUpdateCatalogs');

		$fw = new FailWatch();

		\shop\DateLib::prepareCatalogsCollection($data->c, $_POST);

		$fw->validate();

		\shop\DateLib::updateCatalogsCollection($data->c);

		throw new ReloadAction('shop', 'Date::updatedCollection');

	})
	->writeCollection('doDeleteCollection', function($data) {

		$data->c->validate('acceptDeleteEmpty');

		\shop\DateLib::deleteCollection($data->c);

		throw new ReloadAction('shop', 'Date::deletedCollection');

	}, validate: ['canDelete', 'acceptDelete']);

new Page()
	->post('doUpdateCatalog', function($data) {

		\structure\StructureLib::connectByIds(\shop\Date::model(), [POST('date')]);

		$newStatus = POST('status', 'bool');

		$data->eDate = \shop\DateLib::getById(POST('date'), \shop\Date::getSelection() + [
			'shop' => \shop\ShopElement::getSelection()
		])->validate('acceptWrite');

		$data->eCatalog = \catalog\CatalogLib::getById(POST('catalog'));

		// On ne vérifie l'existence du catalogue qu'en cas d'ajout à la vente. Le catalogue ajouté vient
		// de la structure qui vend la date, ou, sur une boutique partagée, de la gamme qu'un participant
		// y a ouverte (RangeLib::hasCatalog()) : Shop::validateShare() ne suffit pas, sur une boutique
		// personnelle elle juge le droit sur la boutique et non la structure du catalogue.
		if($newStatus) {

			if($data->eDate['shop']->isShared()) {
				$data->eCatalog->validateShop($data->eDate['shop']);
			} else {
				$data->eCatalog->validateProperty('structure', $data->eDate['structure']);
			}

		}

		// Qui gère la structure de la date, ou sur une boutique partagée qui vend ou gère dans celle du catalogue :
		// les deux qui voient le commutateur actif (DateUi, $canUpdateRange)
		if(
			$data->eDate->canWrite() === FALSE and
			(
				$data->eCatalog->empty() or
				$data->eCatalog['structure']->canWriteSelling() === FALSE or
				$data->eDate['shop']->canShareRead($data->eCatalog['structure']) === FALSE
			)
		) {
			throw new NotAllowedAction();
		}

		$fw = new FailWatch();

		\shop\DateLib::updateCatalog($data->eDate, $data->eCatalog, $newStatus);

		$fw->validate();

		throw new ViewAction($data);

	});

new \shop\DatePage(fn($data) => \structure\StructureLib::connectByIds(\shop\Date::model(), [INPUT('id')]))
	->applyElement(function($data, \shop\Date $eDate) {

		$eDate['shop'] = \shop\ShopLib::getById($eDate['shop']);

	})
	->update(function($data) {

		\shop\DateLib::applyHasDistribution(new \Collection([$data->e['id'] => $data->e]));

		$data->e['ccPoint'] = \shop\PointLib::getByStructure($data->e['structure']);
		$data->e['cCatalog'] = \catalog\CatalogLib::getByStructure($data->e['structure'], $data->e['type']);

		throw new \ViewAction($data);

	})
	->doUpdate(fn() => throw new ReloadAction('shop', 'Date::updated'))
	->update(function($data) {

		$data->e['cCatalog'] = \catalog\CatalogLib::getByStructure($data->e['structure'], $data->e['type']);

		throw new \ViewAction($data);

	}, page: 'updateCatalogs', addValidate: ['acceptUpdateCatalogs'])
	->doUpdateProperties('doUpdateCatalogs', ['catalogs'], fn() => throw new ReloadAction('shop', 'Date::updated'), addValidate: ['acceptUpdateCatalogs']);

new Page()
	->remote('getSales', 'selling', function($data) {

		// L'adresse signée ne porte aucun compte : la page ouvre la structure de la date, sans migrer
		\structure\StructureLib::connectByIds(\shop\Date::model(), [GET('id')]);

		$data->e = \shop\DateLib::getById(GET('id'))->validate();
		$data->e['shop'] = \shop\ShopLib::getById($data->e['shop']);

		if($data->e['shop']->isPersonal()) {
			$data->eStructure = $data->e['structure'];
		} else {

			$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));

			if(
				$data->eStructure->notEmpty() and
				in_array($data->eStructure['id'], \shop\ShareLib::getStructureIdsByShop($data->e['shop']), TRUE) === FALSE
			) {
				throw new NotExpectedAction('Invalid match');
			}

		}

		$data->cSale = \selling\SaleLib::getForLabelsByDate($data->eStructure, $data->e, selectItems: TRUE, selectPoint: TRUE);
		$data->cItem = \selling\ItemLib::getSummaryByDate($data->eStructure, $data->e);

		if($data->e['shop']['sharedExport'] === \shop\Shop::CUSTOMER) {
			$data->cSale = \selling\SaleLib::reorderSalesByCustomerForLabels($data->cSale);
		}

		$data->template = GET('template', ['grid', 'line'], fn() => throw new NotExpectedAction());

		\selling\ItemLib::fillSummaryDistribution($data->cSale, $data->cItem);

		$data->e['eDistribution'] = \amap\DistributionLib::getByShopDate($data->e);

		if($data->e['eDistribution']->notEmpty()) {
			$data->e['eDistribution']['amap'] = \structure\StructureLib::getById($data->e['eDistribution']['amap']);
			\amap\DistributionLib::fillPoints(new Collection([$data->e['eDistribution']]));
		}

		throw new ViewAction($data);

	});

new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canSelling');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$ccShop = \shop\ShopLib::getList($data->eStructure, withDeleted: TRUE);
		$eShop = GET('shop', 'shop\Shop');

		$data->eShop = $ccShop['selling'][$eShop['id']] ?? $ccShop['admin'][$eShop['id']] ?? throw new NotExistsAction();

	})
	->get('getMonth', function($data) {

		$data->month = GET('month', fn($value) => \Filter::check('month', $value)) ?? throw new NotExistsAction();

		$eStructureBound = $data->eShop->getStructureBound($data->eStructure);

		$data->eShop['months'] = \shop\DateLib::getPastMonthsByShop($data->eShop, $data->eStructure->hasVat(), $eStructureBound);

		if(array_key_exists($data->month, $data->eShop['months']) === FALSE) {
			throw new NotExistsAction();
		}

		// Un mois qui porte la livraison dépliée est déjà ouvert et ne se déplie donc jamais par ici
		$data->eShop['eDateUnfolded'] = new \shop\Date();
		$data->eShop['datesSelect'] = FALSE;
		$data->eShop['announces'] = [];

		$ccDate = \shop\DateLib::getPastByMonths($data->eShop, [$data->month], $eStructureBound);
		$data->cDate = $ccDate->offsetExists($data->month) ? $ccDate[$data->month] : new \Collection();

		// Comme les mois que la page de la boutique ouvre d'emblée (`shop/page/index.p.php`).
		if($data->eShop['structure']->isAmap()) {
			\amap\ContractLib::fillOrdersDeadlineByShopDates($data->cDate, $data->eStructure);
		}

		throw new ViewAction($data);

	});
