<?php
$getShopQrCode = function($data): \shop\Shop {

	\structure\StructureLib::connectDatabase($data->e);

	$ccShop = \shop\ShopLib::getList($data->e, withDeleted: TRUE);
	$shopId = GET('shop', 'int');

	return $ccShop['selling'][$shopId] ?? $ccShop['admin'][$shopId] ?? throw new NotExistsAction();

};

new \structure\StructurePage()
	->read('/ferme/{id}/boutique/{shop}', function($data) {

		// Après le droit : une boutique se lit sous la structure qui la regarde, celle qui la tient ou y participe
		\structure\StructureLib::connectDatabase($data->e);

		// Liste des boutiques
		$data->ccShop = \shop\ShopLib::getList($data->e, withDeleted: TRUE);

		$eShop = GET('shop', 'shop\Shop');
		$data->eShop = $data->ccShop['selling'][$eShop['id']] ?? $data->ccShop['admin'][$eShop['id']] ?? throw new NotExistsAction();

		// Une AMAP règle sa boutique par ses distributions, sous son propre gabarit : cet écran est celui d'une ferme
		// (`StructureTemplate::build()` la refuse). L'adresse reste servie pour les liens déjà envoyés, comme ceux des
		// e-mails de fin des commandes, et conduit l'AMAP à ses distributions.
		if($data->e->isAmap()) {
			throw new RedirectAction(\structure\StructureUi::urlAmapDistributions($data->e));
		}

		// Les clients et groupes autorisés sont ceux de la structure qui porte la boutique : un partenaire n'en lit que le nombre (décidé le 2026-11-20).
		if($data->eShop['structure']->is($data->e)) {
			$data->eShop['cGroupLimit'] = \selling\CustomerGroupLib::getByIds($data->eShop['limitGroups'], sort: ['name' => SORT_ASC]);
			$data->eShop['cCustomerLimit'] = \selling\CustomerLib::getByIds($data->eShop['limitCustomers'], sort: ['lastName' => SORT_ASC, 'firstName' => SORT_ASC]);
		} else {
			$data->eShop['cGroupLimit'] = new \Collection();
			$data->eShop['cCustomerLimit'] = new \Collection();
		}

		if($data->eShop['shared']) {

			$data->eShop['cShare'] = \shop\ShareLib::getByShop($data->eShop);
			$data->eShop['ccRange'] = \shop\RangeLib::getByShop($data->eShop);

			foreach($data->eShop['cShare'] as $eShare) {
				$cRange = $data->eShop['ccRange'][$eShare['structure']['id']] ?? new \Collection();
				$eShare['products'] = $cRange->sum(fn(\shop\Range $eRange) => $eRange['catalog']['offers']);
			}

			$data->eShop['inviteFull'] = \shop\ShareLib::isFull($data->eShop);
			$data->eShop['guests'] = $data->eShop['cShare']->find(fn(\shop\Share $eShare) => $eShare['structure']->is($data->eShop['structure']) === FALSE)->count();

			$data->eShop['cDepartment'] = \shop\DepartmentLib::getByShop($data->eShop);
			$data->eShop['cInvite'] = \shop\ShopInviteLib::getProducersByShop($data->eShop);

		}

		$data->eShop['ccPoint'] = \shop\PointLib::getByStructure($data->eShop['structure']);
		$data->eShop['amapShop'] = $data->eShop->acceptAmapShop();
		$data->eShop['cardPartner'] = \payment\ConfigurationLib::getCardPartner($data->eShop['structure']);

		$data->eStructure = $data->e;

		$eStructureBound = $data->eShop->getStructureBound($data->e);

		[$cDate, $cDatePast] = \shop\DateLib::getRecentByShop($data->eShop, 3, $eStructureBound);

		$data->eShop['cDateUpcoming'] = $cDate;
		$data->eShop['announces'] = \shop\OpenLib::getAnnounces($data->eShop, $cDate);
		$data->eShop['cDateDelivery'] = $cDate->find(fn(\shop\Date $eDate) => ($eDate['deliveryDate'] !== NULL and $eDate['status'] === \shop\Date::ACTIVE));
		$data->eShop['cDatePast'] = $cDatePast;
		$data->eShop['cDateLast'] = \shop\DateLib::calculateLast($data->eShop, 3);
		$data->eShop['eDatePastLast'] = $data->eShop['cDatePast']->find(limit: 1, clone: FALSE, default: new \shop\Date());
		$data->eShop['months'] = \shop\DateLib::getPastMonthsByShop($data->eShop, $data->e->hasVat(), $eStructureBound);

		$data->eShop['sharedTab'] = $data->eShop['shared'] ? GET('tab', ['dates', 'members'], 'dates') : 'dates';

		$data->eShop['hasDate'] = ($cDate->notEmpty() or $data->eShop['months'] !== []);

		$data->eShop['welcome'] = (GET('welcome', 'bool') and $data->eShop['shared'] === FALSE and $data->eShop->assertWrite()) ? \shop\ShopLib::getWelcome($data->eShop) : NULL;
		$data->eShop['eDateWelcome'] = ($data->eShop['welcome'] === \shop\Shop::WELCOME_PRODUCTS) ? \shop\DateLib::getForWelcome($data->eShop) : new \shop\Date();

		// La carte « Personnalisez l'apparence » (\main\CustomizeLib::getCard()), pour qui règle la boutique. Une boutique collective ne dit pas la fin d'une offre : celle de la porteuse ne la ferme pas quand une participante l'ouvre.
		if($data->eShop->assertWrite()) {

			$data->eShop['hasDesignOffer'] = \shop\ShopLib::holdsFeatureOffer($data->eShop, \structure\Structure::FEATURE_DESIGN);
			$data->eShop['card'] = \main\CustomizeLib::getCard(
				$data->eShop['createdAt'],
				$data->eShop->isShared() ? [] : \structure\StructureLib::getFeatureEnd($data->eShop['structure'], \structure\Structure::FEATURE_DESIGN),
				\shop\ShopPublicLib::isCustomized($data->eShop)
			);

		} else {
			$data->eShop['card'] = NULL;
		}

		$data->eShop['isContinuousOnly'] = (
			$data->eShop['months'] === [] and
			$cDate->find(fn(\shop\Date $eDate) => $eDate['deliveryDate'] !== NULL, limit: 1)->empty() and
			$cDate->find(fn(\shop\Date $eDate) => $eDate['deliveryDate'] === NULL, limit: 1)->notEmpty()
		);

		$data->eShop['datesSelectable'] = (
			$data->eShop['sharedTab'] === 'dates' and
			$data->eShop['cDateDelivery']->notEmpty() and
			$data->eShop->assertWrite()
		);

		$data->eShop['datesSelect'] = ($data->eShop['datesSelectable'] and GET('select', 'bool'));

		// find() clone par défaut : ces sous-ensembles gardent les instances de cDateUpcoming, pour que ce qui s'y pose ensuite (hasSales, gestion de la dépliée) atteigne ce que l'écran rend
		$data->eShop['eDatePresent'] = \shop\DateLib::calculatePresent($data->eShop);

		$data->eShop['cDateContinuous'] = $cDate->find(fn(\shop\Date $eDate) => $eDate['deliveryDate'] === NULL, clone: FALSE);
		$data->eShop['cDateNext'] = $cDate->find(fn(\shop\Date $eDate) => (
			$eDate['deliveryDate'] !== NULL and
			$eDate->is($data->eShop['eDatePresent']) === FALSE
		), clone: FALSE);

		$dateRequested = GET('date', 'int');

		if($cDate->offsetExists($dateRequested)) {
			$data->eShop['eDateRequested'] = $cDate[$dateRequested];
		} else if($dateRequested > 0) {
			$data->eShop['eDateRequested'] = \shop\DateLib::getByIdAndShop($dateRequested, $data->eShop, $eStructureBound);
		} else {
			$data->eShop['eDateRequested'] = new \shop\Date();
		}

		if($data->eShop['datesSelect']) {

			$data->eShop['eDateUnfolded'] = new \shop\Date();
			$data->eShop['monthsOpen'] = [];
			$data->eShop['ccDatePast'] = new \Collection();
			$data->eDateFolded = new \shop\Date();

			foreach($cDate as $eDate) {
				$eDate['shop'] = $data->eShop;
			}

			\shop\DateLib::applyHasSales($cDate);

		} else {

			$data->eShop['eDateUnfolded'] = ($data->eShop['sharedTab'] === 'dates' and GET('date') !== '0') ?
				\shop\DateLib::calculateUnfolded($data->eShop, $data->eShop['eDateRequested']) :
				new \shop\Date();

			$monthsOpen = [];

			if(array_key_exists(substr(\Clock::date(), 0, 7), $data->eShop['months'])) {
				$monthsOpen[] = substr(\Clock::date(), 0, 7);
			}

			$monthRequested = GET('month', fn($value) => \Filter::check('month', $value));

			if(
				$monthRequested !== NULL and
				array_key_exists($monthRequested, $data->eShop['months'])
			) {
				$monthsOpen[] = $monthRequested;
			}

			if($data->eShop['eDateUnfolded']->notEmpty() and $data->eShop['eDateUnfolded']->isPast()) {
				$monthsOpen[] = substr($data->eShop['eDateUnfolded']['deliveryDate'], 0, 7);
			}

			$data->eShop['monthsOpen'] = array_values(array_unique($monthsOpen));
			$data->eShop['ccDatePast'] = \shop\DateLib::getPastByMonths($data->eShop, $data->eShop['monthsOpen'], $eStructureBound);

			$dateFolded = GET('folded', 'int');

			if($cDate->offsetExists($dateFolded)) {
				$data->eDateFolded = $cDate[$dateFolded];
			} else if($dateFolded > 0) {
				$data->eDateFolded = \shop\DateLib::getByIdAndShop($dateFolded, $data->eShop, $eStructureBound);
			} else {
				$data->eDateFolded = new \shop\Date();
			}

		}

		// Sur une boutique d'AMAP, chaque contrat en commande par date ferme à son délai : les dates
		// annoncent la plus tardive des fermetures des contrats que la structure qui regarde voit
		// (`shop\Date::getOrderEndShown()`).
		if($data->eShop['structure']->isAmap()) {

			$cDateShown = new \Collection(array_values($cDate->getArrayCopy()));

			foreach([$data->eShop['eDateRequested'], $data->eShop['eDateUnfolded'], $data->eDateFolded] as $eDate) {
				if($eDate->notEmpty()) {
					$cDateShown[] = $eDate;
				}
			}

			foreach($data->eShop['ccDatePast'] as $cDatePast) {
				foreach($cDatePast as $eDate) {
					$cDateShown[] = $eDate;
				}
			}

			\amap\ContractLib::fillOrdersDeadlineByShopDates($cDateShown, $data->e);

		}

		if($data->eShop['eDateUnfolded']->notEmpty()) {

			$eDateUnfolded = $data->eShop['eDateUnfolded'];
			$eDateUnfolded['shop'] = $data->eShop;

			$sort = \shop\DateLib::setSort($data->e, GET('sort'));
			$eStructureSelected = \shop\DateLib::calculateStructureSelected($data->eShop, $data->e, get_exists('structure'), GET('structure', 'int'));

			if($eDateUnfolded['deliveryDate'] === NULL) {

				\shop\DateLib::applySalesFigures($eDateUnfolded, $eStructureSelected, [\shop\Date::SALES_ALL, \shop\Date::SALES_WEEK, \shop\Date::SALES_TO_DELIVER]);

				$sales = GET('sales', [\shop\Date::SALES_ALL, \shop\Date::SALES_WEEK, \shop\Date::SALES_TO_DELIVER], ($eDateUnfolded['salesToDeliver']['countValid'] > 0) ? \shop\Date::SALES_TO_DELIVER : \shop\Date::SALES_ALL);

			} else {
				$sales = NULL;
			}

			\shop\DateLib::loadManagement($data->e, $data->eShop, $eDateUnfolded, $eStructureSelected, $sort, GET('page', 'int'), $sales, $eStructureBound);

			// La vue lit par `conf()` les réglages des ventes d'une autre structure : ceux des producteurs pour la structure qui
			// tient la boutique, seule à en choisir un, et ceux de la structure qui tient la boutique pour un producteur
			if($data->eShop->canSelectStructure($data->e)) {
				\selling\ConfigurationLib::memorizeByStructures($data->eShop['cShare']->getColumnCollection('structure'));
			} else if($data->eShop['structure']->is($data->e) === FALSE) {
				\selling\ConfigurationLib::memorizeByStructures(new \Collection([$data->eShop['structure']['id'] => $data->eShop['structure']]));
			}

			$eDateUnfolded['cContract'] = $data->eShop['structure']->isAmap() ?
				\amap\ContractLib::getByShopDate($eDateUnfolded) :
				new \Collection();

			$data->eShop['cPaymentMethod'] = \payment\MethodLib::getForBatch($data->e);

		}

		if($data->eShop['eDateUnfolded']->notEmpty()) {
			$data->eShop['eDateUnfolded']['panels'] = $data->eShop['eDateUnfolded']->getPanels($data->eShop['shared']);
			$data->eShop['eDateUnfolded']['panel'] = $data->eShop['eDateUnfolded']->getPanel($data->eShop['eDateUnfolded']['panels'], GET('panel', '?string'));
			$data->eShop['eDateUnfolded']['nPoint'] = \shop\DateLib::countPoints($data->eShop['eDateUnfolded'], $data->eShop['ccPoint']);

			if(in_array(\shop\Date::PANEL_SUMMARY, $data->eShop['eDateUnfolded']['panels'], TRUE)) {
				\shop\DateLib::applySummary($data->eShop['eDateUnfolded'], $data->e, $data->e->hasVat(), $eStructureBound);
			}
		}

		if(
			get_exists('folded') and
			$data->eShop['datesSelect'] === FALSE and
			Route::getRequestedWith() !== 'http'
		) {
			throw new ViewAction($data, ':unfold');
		}

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	->read('/ferme/{id}/boutique/{shop}/qrcode', function($data) use($getShopQrCode) {

		$data->eShop = $getShopQrCode($data);

		throw new ViewAction($data);

	}, validate: ['canSelling'])
	->read('/ferme/{id}/boutique/{shop}/qrcode/telecharger', function($data) use($getShopQrCode) {

		$eShop = $getShopQrCode($data);

		$url = \shop\ShopUi::url($eShop);
		$format = GET('format', ['png', 'svg'], 'png');

		match($format) {
			'png' => throw new DataAction(\util\QrCodeLib::getPng($url), 'image/png', 'qrcode-'.$eShop['fqn'].'.png'),
			'svg' => throw new DataAction(\util\QrCodeLib::getSvg($url), 'image/svg+xml', 'qrcode-'.$eShop['fqn'].'.svg')
		};

	}, validate: ['canSelling']);

new shop\ShopPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validateVerified();

		// Le droit se juge sur l'élément rendu, après : seul qui lit la structure en déclenche la migration
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		return \shop\ShopLib::getForStart($data->eStructure);

	})
	->create(function($data) {

		$data->hasShop = $data->eStructure->conf(\structure\Feature::class)['hasShops'];

		throw new ViewAction($data);

	})
	->create(function($data) {

		$fw = new FailWatch();

		$data->e->build(\shop\ShopLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		$t = new AjaxTemplate();
		$t->js()->eval('ShopStart.advance()');

		throw new JsonAction($t->pushInstructions()->getOutput());

	}, method: 'post', page: 'doStartName')
	->create(function($data) {

		$fw = new FailWatch();

		$data->eInvite = \structure\InviteLib::getByKey(POST('key'));

		\structure\InviteLib::validateJoin($data->eInvite, 'key');

		$fw->validate();

		if($data->eInvite->acceptExpired() === FALSE) {
			\structure\Invite::fail('invalidKey', wrapper: 'key');
		} else if($data->eInvite['type'] !== \structure\Invite::PRODUCER) {
			\shop\Shop::fail('join.type', wrapper: 'key');
		} else {

			\structure\InviteLib::prepareShare($data->eInvite);

			if($data->eInvite['cStructureJoinable']->offsetExists($data->eStructure['id']) === FALSE) {
				\shop\Shop::fail('join.joinable', wrapper: 'key');
			}

		}

		$fw->validate();

		throw new ViewAction($data);

	}, method: 'post', page: 'doStartJoin')
	->create(function($data) {

		$fw = new FailWatch();

		$eDate = $data->e['eDate'];

		$data->e->build(['hasPoint'], $_POST, new \PropertyList('create'));

		if($data->e['hasPoint']) {
			\shop\ShopLib::prepareStartDatePoints($eDate, POST('points', 'array'), POST('pointCreate', 'array'), POST('point', 'array'));
		}

		$fw->validate();

		$t = new AjaxTemplate();
		$t->js()->eval('ShopStart.advance()');

		throw new JsonAction($t->pushInstructions()->getOutput());

	}, method: 'post', page: 'doStartPoint')
	// La boutique, ses modes de livraison et sa première date se valident ensemble avant qu'aucun ne
	// s'écrive : un refus revient dans son étape sans rien laisser derrière lui. Les modes se créent
	// aussi quand la date est remise à plus tard.
	->create(function($data) {

		$fw = new FailWatch();

		$data->e->build([...\shop\ShopLib::getPropertiesCreate(), 'hasPoint'], $_POST, new \PropertyList('create'));

		$eDate = $data->e['eDate'];

		$cPoint = $data->e['hasPoint'] ? \shop\ShopLib::prepareStartDatePoints($eDate, POST('points', 'array'), POST('pointCreate', 'array'), POST('point', 'array')) : new \Collection();

		$fw->validate();

		if(POST('date', 'bool')) {

			$eDate['type'] = $data->e['type'];
			$eDate['continuous'] = POST('continuous', 'bool');

			$properties = \shop\DateLib::getPropertiesCreate()($eDate);

			// Les modes de la date sont déjà construits, et ceux que crée le parcours n'existent pas encore :
			// `ShopLib::start()` les lui ajoute.
			if($data->e['hasPoint']) {
				$properties = array_diff($properties, ['points']);
			}

			$eDate->build($properties, $_POST, new \PropertyList('create', origin: 'start'));

			$fw->validate();

		} else {
			$eDate = new \shop\Date();
		}

		\shop\ShopLib::start($data->e, $eDate, $cPoint);

		$fw->validate();

		$url = $data->e['shared'] ? \shop\ShopUi::producersUrl($data->eStructure, $data->e) : \shop\ShopUi::adminUrl($data->eStructure, $data->e, 'shop\\Shop::opened', welcome: TRUE);

		throw new RedirectAction($url);

	}, method: 'post', page: 'doStart');

new \shop\ShopPage(fn($data) => \structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('id')]))
	->applyElement(function($data, \shop\Shop $e) {

		// Une propriété déléguée n'arrive porteuse que de son id, et les règles de bascule d'une
		// boutique (`acceptShare()`, `acceptUnshare()`) pèsent le type de la structure.
		$e['structure'] = \structure\StructureLib::getById($e['structure']);

	})
	->read('share', function($data) {

		$data->summary = \shop\ShopLib::getShareSummary($data->e);

		throw new \ViewAction($data);

	}, validate: ['canWrite', 'acceptShare'])
	->write('doShare', function($data) {

		$fw = new FailWatch();

		if($data->e->acceptCutPayment() === FALSE) {
			\shop\Shop::fail('payment.waitingCard');
		}

		$fw->validate();

		\shop\ShopLib::share($data->e);

		$cDate = \shop\DateLib::getUpcomingActiveByShop($data->e);

		throw new RedirectAction(\shop\ShopUi::adminStructuresUrl($data->e['structure'], $data->e, $cDate->first() ?? new \shop\Date(), 'shop\Shop::shared'));

	}, validate: ['canWrite', 'acceptShare', 'acceptShareCatalog'])
	->read('unshare', function($data) {

		$data->summary = \shop\ShopLib::getUnshareSummary($data->e);

		throw new \ViewAction($data);

	}, validate: ['canWrite', 'acceptUnshare'])
	->write('doUnshare', function($data) {

		$fw = new FailWatch();

		if($data->e->acceptCutPayment() === FALSE) {
			\shop\Shop::fail('payment.waitingCard');
		}

		$fw->validate();

		\shop\ShopLib::unshare($data->e);

		throw new ReloadAction('shop', 'Shop::notShared');

	}, validate: ['canWrite', 'acceptUnshare'])
	->write('doUpdatePositions', function($data) {

		$fw = new FailWatch();

		$positions = json_decode(POST('positions'), TRUE);

		if(is_array($positions) === FALSE) {
			throw new NotExpectedAction('Positions');
		}

		// Les positions sont des lignes des producteurs : la structure qui tient la boutique n'y écrit que l'ordre
		// d'affichage, seule écriture admise chez eux avec leur sortie de la boutique (décidé le 2026-11-30)
		\shop\ShareLib::updatePositions($data->e, array_map(intval(...), $positions));

		$fw->validate();

		throw new VoidAction();

	})
	->read('website', function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManage');

		$data->eWebsite = \website\WebsiteLib::getByStructure($data->eStructure);
		$data->eDate = \shop\DateLib::getMostRelevantByShop($data->e, one: TRUE);

		throw new \ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite'])
	->update(function($data) {

		throw new ViewAction($data);

	}, page: 'updateEmbed')
	->doUpdateProperties('doUpdateEmbed', ['embedUrl', 'embedOnly'], fn() => throw new ReloadAction('shop', 'Shop::updatedEmbed'))
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		// La boutique d'une AMAP s'ouvre et se ferme pour tous ses adhérents : elle n'est celle d'aucune des personnes qui la basculent.
		if($data->e['status'] === \shop\Shop::OPEN) {
			throw new ReloadAction('shop', $data->e->isAmap() ? 'Shop::openedAmap' : 'Shop::opened');
		}

		throw new ReloadAction('shop', $data->e->isAmap() ? 'Shop::closedAmap' : 'Shop::closed');

	})
	->doUpdateProperties('doUpdatePayment', ['hasPayment'], function($data) {
		throw new ReloadAction('shop', $data->e['hasPayment'] ? 'Shop::paymentOn' : 'Shop::paymentOff');
	}, validate: ['canUpdate', 'acceptUpdate', 'isPersonal'])
	->doUpdateProperties('doUpdatePoint', ['hasPoint'], function($data) {
		throw new ReloadAction('shop', $data->e['hasPoint'] ? 'Shop::pointOn' : 'Shop::pointOff');
	}, addValidate: ['acceptNotAmap'])
	->doDelete(function($data) {
		throw new RedirectAction(\structure\StructureUi::urlSellingShop($data->e['structure']).'?success=shop\\Shop::deleted');
	});

new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get('/ferme/{id}/boutiques', function($data) {

		$data->eStructure->validate('canWriteSelling');

		// La boutique d'une AMAP se règle par ses distributions, et cette liste est l'écran d'une ferme (`StructureTemplate::build()`
		// refuse l'AMAP). L'adresse reste servie, comme toute adresse déjà donnée, et conduit l'AMAP à ses distributions.
		if($data->eStructure->isAmap()) {
			throw new RedirectAction(\structure\StructureUi::urlAmapDistributions($data->eStructure));
		}

		// Liste des boutiques
		$data->ccShop = \shop\ShopLib::getList($data->eStructure, withDate: TRUE);

		// Une seule boutique
		if(
			$data->ccShop['admin']->empty() and
			$data->ccShop['selling']->count() === 1
		) {
			throw new RedirectAction(\shop\ShopUi::adminUrl($data->eStructure, $data->ccShop['selling']->first(), GET('success', 'string', '')));
		}

		if(
			$data->ccShop['admin']->empty() and
			$data->ccShop['selling']->empty()
		) {
			$data->eShopStart = \shop\ShopLib::getForStart($data->eStructure);
		}

		// La date de chaque boutique d'AMAP annonce la fermeture de ses contrats en commande par date
		// (`shop\Date::getOrderEndShown()`), lue en une fois pour toutes les boutiques.
		$cDateAmap = new \Collection();

		foreach([$data->ccShop['admin'], $data->ccShop['selling']] as $cShop) {
			foreach($cShop as $eShop) {
				if($eShop['structure']->isAmap() and $eShop['date']->notEmpty()) {
					$cDateAmap[$eShop['date']['id']] = $eShop['date'];
				}
			}
		}

		\amap\ContractLib::fillOrdersDeadlineByShopDates($cDateAmap, $data->eStructure);

		throw new ViewAction($data);

	});

// La recherche du champ d'autorisation et d'exclusion d'une offre. Elle part du catalogue et non de
// la structure connectée : seules les boutiques qui prennent ce catalogue peuvent montrer ce
// produit, et c'est le droit de lecture du catalogue qui garde la route.
new Page()
	->post('queryByCatalog', function($data) {

		$data->eCatalog = \catalog\CatalogLib::getById(POST('catalog'))->validate('canRead');

		$query = trim(POST('query', 'string', ''));

		$data->cShop = \shop\ShopLib::getByCatalog($data->eCatalog)
			->find(fn(\shop\Shop $eShop) => (
				$query === '' or
				mb_stripos($eShop['name'], $query) !== FALSE
			));

		throw new ViewAction($data);

	});

?>
