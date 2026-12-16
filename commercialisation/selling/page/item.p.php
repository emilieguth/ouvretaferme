<?php
new Page(function($data) {

		\structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('sale')]);

		$data->eSale = \selling\SaleLib::getById(INPUT('sale'))->validate('acceptCreateItems', 'canWrite');

	})
	->get('select', function($data) {

		throw new ViewAction($data);

	})
	->get('create', function($data) {

		$data->eProduct = \product\ProductLib::getById(GET('product'));

		if($data->eProduct->notEmpty()) {

			if(\selling\ItemLib::isCompatible($data->eSale, $data->eProduct) === FALSE) {
				throw new NotExpectedAction('Sale not compatible with Product');
			}

		}

		if($data->eProduct->notEmpty() and $data->eSale['customer']->notEmpty()) {
			$eGrid = \selling\GridLib::calculateByCustomer($data->eSale['customer'], $data->eProduct);
		} else {
			$eGrid = new \selling\Grid();
		}

		$data->eItem = \selling\ItemLib::getNew($data->eSale, $data->eProduct, $eGrid);

		$data->eItem['cUnit'] = $data->eProduct->empty() ?
			\product\UnitLib::getByStructure($data->eSale['structure']) :
			new Collection();

		if($data->eProduct->empty()) {

			$data->eItem['nature'] = \selling\Item::GET('nature', 'nature', \selling\Item::GOOD);

			switch($data->eItem['nature']) {

				case \selling\Item::SERVICE :
					$data->eItem['vatRate'] = \product\ProductSetting::getStandardVatRate($data->eSale['structure']);
					break;

				case \selling\Item::GOOD :
					$eStructure = \structure\StructureLib::getById($data->eSale['structure']);
					$data->eItem['organic'] = $eStructure['organic'];
					$data->eItem['qualities'] = $eStructure['qualities'];
					break;

			}

		}
		throw new ViewAction($data);

	})
	->get('createCollection', function($data) {

		$data->eSale['cCategory'] = \product\CategoryLib::getByStructure($data->eSale['structure'], index: 'id');
		$data->eSale['cProduct'] = \selling\SaleLib::getForSale($data->eSale, excludeComposition: $data->eSale->isComposition());
		$data->eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($data->eSale['structure'], $data->eSale['type']);

		\selling\ItemLib::generateItemsByCustomer($data->eSale['cProduct'], $data->eSale['customer'], $data->eSale);

		\selling\ItemLib::fillSold($data->eSale);

		if($data->eSale->isComposition()) {
			$data->eSale['compositionReturns'] = \selling\CompositionLib::getReturns($data->eSale);
		}

		throw new ViewAction($data);

	})
	->post('doCreateCollection', function($data) {

		$fw = new FailWatch();

		$data->cItem = \selling\ItemLib::buildFromInput($data->eSale, $_POST, TRUE);

		$fw->validate(onKo: fn() => $fw->has('Item::createEmpty') ? NULL : \selling\Item::fail('createCollectionError'));

		\selling\ItemLib::createCollection($data->eSale, $data->cItem);

		throw new ReloadAction('selling', 'Item::created');

	});

new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	->write('doUpdateMerchant', function($data) {

		// Les articles d'une vente de caisse s'écrivent sous le verrou de la vente, par /selling/market:doUpdateSale :
		// cette action écrit sans lui
		if($data->e->isMarketSale()) {
			throw new NotExpectedAction('Market sale');
		}

		$fw = new FailWatch();

		$cItemSale = \selling\ItemLib::checkNewItems($data->e, $_POST)->validate('assertWrite');

		$fw->validate();

		\selling\ItemLib::updateSaleCollection($data->e, $cItemSale);

		throw new ReloadLayerAction();


	}, validate: ['canWrite']);


new \selling\ItemPage(function($data) {

		// Un article déjà supprimé ne désigne aucune structure : la page le lit alors vide, et `doDelete` recharge le panneau par son `onEmpty`
		\structure\StructureLib::connectByIdsIfAny(\selling\Item::model(), [INPUT('id')]);

	})
	->applyElement(function($data, \selling\Item $eItem) {

		// Toute action de cette page rend le champ de prix, donc lit le barème de la ligne :
		// modification, édition rapide, suppression sur un marché. Posé ici une fois, il se lit
		// sans garde dans les UI.
		$eCustomer = \selling\CustomerLib::getById($eItem['sale']['customer']);

		\selling\GridLib::applyPriceStepsByCustomer(new Collection([$eItem]), $eCustomer, $eItem['sale']['type']);

		if(
			$eItem['structure']->hasAccounting() and
			$eItem['accountNumber'] !== NULL
		) {
			// Le plan comptable ne se lit qu'une fois le droit acquis
			$eItem->validate('canRead');
			$eItem['account'] = \account\AccountLib::askByClass($eItem['accountNumber'], eStructure: $eItem['structure']);
		}

	})
	->quick(['packaging', 'number', 'unitPrice' => ['unitPriceInput', 'unitPrice', 'locked'], 'vatRate', 'price', 'additional'])
	->update(fn($data) => throw new ViewAction($data))
	->doUpdate(function($data) {
		throw new ReloadAction('selling', 'Item::updated');
	})
	->doUpdateProperties('doUpdatePrepared', ['prepared'], function($data) {

		$data->remaining = \selling\PreparationLib::getRemaining($data->e['sale']);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdatePrepared'])
	// Le contenu d'un panier personnalisé dans sa vente : `id` désigne la ligne du panier, `ingredient` un de ses produits
	->read('createIngredient', function($data) {

		$data->eProduct = \product\ProductLib::getById(GET('product'))
			->validate('notEmpty')
			->validateProperty('structure', $data->e['structure']);

		if($data->e->acceptIngredient($data->eProduct) === FALSE) {
			throw new NotExpectedAction('Product not for sale');
		}

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptCustomize'])
	->write('doCreateIngredient', function($data) {

		$eProduct = \product\ProductLib::getById(POST('product'))
			->validate('notEmpty')
			->validateProperty('structure', $data->e['structure']);

		if($data->e->acceptIngredient($eProduct) === FALSE) {
			throw new NotExpectedAction('Product not for sale');
		}

		$quantity = \selling\ItemLib::buildIngredientQuantity($data->e, $_POST);

		$fw = new FailWatch();

		\selling\ItemLib::createIngredient($data->e, $eProduct, $quantity);

		$fw->validate();

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptCustomize'])
	->read('updateIngredient', function($data) {

		$data->eItemIngredient = \selling\ItemLib::getById(GET('ingredient'))
			->validate('notEmpty')
			->validateProperty('ingredientOf', $data->e);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptCustomize'])
	->write('doUpdateIngredient', function($data) {

		$eItemIngredient = \selling\ItemLib::getById(POST('ingredient'))
			->validate('notEmpty')
			->validateProperty('ingredientOf', $data->e);

		$quantity = \selling\ItemLib::buildIngredientQuantity($data->e, $_POST);

		\selling\ItemLib::updateIngredientNumber($data->e, $eItemIngredient, $quantity);

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptCustomize'])
	->write('doDeleteIngredient', function($data) {

		$eItemIngredient = \selling\ItemLib::getById(POST('ingredient'))
			->validate('notEmpty')
			->validateProperty('ingredientOf', $data->e);

		$fw = new FailWatch();

		\selling\ItemLib::deleteIngredient($data->e, $eItemIngredient);

		$fw->validate();

		throw new ReloadLayerAction();

	}, validate: ['canUpdate', 'acceptCustomize'])
	->write('doUncustomize', function($data) {

		if($data->e['customized'] === FALSE) {
			throw new NotExpectedAction('Not customized');
		}

		\selling\ItemLib::uncustomize($data->e);

		throw new ReloadLayerAction();

	}, validate: ['canUpdate', 'acceptCustomize'])
	->doDelete(function($data) {

		if($data->e['sale']->isMarketSale() === FALSE) {

			throw new ReloadLayerAction('selling', 'Item::deleted');

		} else {

			$data->e['sale'] = \selling\SaleLib::getById($data->e['sale'], \selling\Sale::getSelection() + [
				'createdBy' => ['firstName', 'lastName', 'vignette'],
				'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
			]);

			\selling\Sale::model()
				->select(['preparationStatus', 'profile', 'structure', 'closed'])
				->get($data->e['sale']['marketParent']);

			$data->cItemMarket = \selling\ItemLib::getBySaleForMarketDisplay($data->e['sale']['marketParent']);
			$data->cItemSale = \selling\ItemLib::getBySale($data->e['sale'], index: 'product');
			\selling\SaleLib::applyRound($data->e['sale']);

			\selling\GridLib::applyMarketItemsByCustomer($data->cItemMarket, $data->e['sale']['customer'], $data->e['sale']['type']);
			\selling\GridLib::applyPriceStepsByCustomer($data->cItemSale, $data->e['sale']['customer'], $data->e['sale']['type']);

			\selling\MarketLib::load($data->e['sale']['marketParent']);

			\payment\TerminalLib::applyToSale($data->e['sale']);
			\selling\SaleLib::applyHasPaymentCollected(new Collection([$data->e['sale']['id'] => $data->e['sale']]));

			// Une vente en cours change ses règlements par ses propres gestes, et ne remplace le mode d'aucun
			\selling\MarketLib::applyReplace($data->e['sale'], FALSE);
			\selling\MarketLib::applyWallet($data->e['sale']);

			$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->e['structure'], FALSE);
			$data->eMember = $data->e['structure']->getMember();

			throw new ViewAction($data);

		}

	}, onEmpty: fn($data) => throw new ReloadLayerAction());

new \selling\ItemPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Item::model(), POST('ids', 'array')))
	->applyCollection(function($data, Collection $c) {

		$c->validateProperty('sale', $c->first()['sale']);

		// Les articles d'une vente de caisse se suppriment sous le verrou de la vente, par la roue de la caisse
		if($c->first()['sale']->isMarketSale()) {
			throw new NotExpectedAction('Market sale');
		}

	})
	->writeCollection('doDeleteCollection', function($data) {

		$eSale = $data->c->first()['sale'];
		$eSale['structure'] = $data->c->first()['structure'];

		$fw = new FailWatch();

		\selling\ItemLib::deleteCollection($eSale, $data->c, addAvailable: FALSE);

		$fw->validate();

		throw new ReloadLayerAction('selling', 'Item::deletedCollection');

	}, validate: ['canDelete', 'acceptDelete']);

new Page()
	->get('summary', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canSelling');

		\structure\StructureLib::connectDatabase($data->eStructure);

		if(get_exists('date')) {

			$type = GET('type', [\selling\Customer::PRO, \selling\Customer::PRIVATE], NULL);

			$data->date = \selling\Sale::GET('date', 'deliveredAt', fn() => throw new NotExpectedAction());
			$data->cSale = \selling\SaleLib::getByDeliveredDay($data->eStructure, $data->date, $type);

		} else if(get_exists('ids')) {

			$ids = GET('ids', 'array');

			$data->date = NULL;
			$data->cSale = \selling\SaleLib::getByIds($ids, index: 'id')
				->validate('canRead')
				->validateProperty('structure', $data->eStructure);

		} else {
			throw new NotExpectedAction('Invalid parameters');
		}

		\external\DocumentLib::fillSales($data->eStructure, $data->cSale);

		// Le badge d'un marché en vente mène à sa caisse (SaleUi::urlMarketPage())
		\selling\MarketLib::applyDeviceChoice($data->cSale);

		// Le menu d'une vente ne propose de changer ses règlements que hors de la cagnotte d'un abonnement
		\pass\PaymentLib::fillPaymentMode($data->cSale);

		// Un lien peut choisir la vue des compositions pour cette page seule (« Total à récolter », `CompositionUi::getActions()`)
		$data->display = GET('composition', [\structure\Member::COMPOSITION, \structure\Member::INGREDIENT], NULL);

		$data->ccItemProduct = \selling\ItemLib::getProductsBySales($data->eStructure, $data->cSale, $data->display);
		$data->ccItemSale = \selling\ItemLib::getBySalesForSummary($data->eStructure, $data->cSale);

		$data->cPaymentMethod = \payment\MethodLib::getForBatch($data->eStructure);

		throw new ViewAction($data);

	});

new Page()
	->get('updateAccountNumber', function($data) {

		$names = GET('ids', 'array');
		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManageAccounting');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->cItem = \selling\Item::model()
			->select(['id', 'name', 'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'), 'accountNumber', 'structure' => \structure\Structure::getSelection()])
			->join(\selling\Sale::model(), 'm1.sale = m2.id AND m2.profile IN ("'.join('", "', [\selling\Sale::SALE, \selling\Sale::MARKET]).'")')
			->whereName('IN', $names)
			->where('m1.structure = '.$data->eStructure['id'])
			// La clé de ce geste est le libellé, donc sa portée est tout article qui le porte : sans
			// cette clause il écrase le compte qu'un homonyme avait reçu un par un. Conséquence : cette
			// route ne peut plus écraser un compte, même délibérément.
			->whereAccountNumber(NULL)
			->getCollection();

		if($data->cItem->empty()) {
			throw new NotExpectedAction('Unknown items to update');
		}

		throw new \ViewAction($data);

	});

new \selling\ItemPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Item::model(), POST('ids', 'array')))
	->applyCollection(function($data, Collection $c) {

		$eStructure = $c->first()['structure']->validate('canManageAccounting', 'hasAccounting');
		$c->validateProperty('structure', $eStructure);
		$c->validate('acceptUpdateAccounting');
	})
	->doUpdateCollectionProperties('doUpdateAccountNumberCollection', ['accountNumber'], fn($data) => throw new ReloadAction('selling', 'Item::updatedSeveral'), validate: []);
?>
