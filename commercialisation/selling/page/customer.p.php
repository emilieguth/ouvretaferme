<?php
new \selling\CustomerPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validateVerified();
		$data->origin = INPUT('origin', default: fn() => NULL);

		if($data->origin === 'external') {

			$data->eStructure->validate(fn(\structure\Structure $eStructure) => \external\ExternalSetting::acceptStructure($eStructure));

			\structure\StructureLib::connectDatabase($data->eStructure);

			$data->eDocument = \external\DocumentLib::getById(INPUT('document'))->validate('canUpdate', 'acceptUpdate');

		} else {

			// Le droit se juge sur la fiche, après : seul qui peut lire la structure la migre, comme `connectByIds()`
			\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

			$data->eDocument = new \external\Document();

		}

		$eCustomer = new \selling\Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User(),
			'invoiceStreet1' => NULL,
			'invoiceCity' => NULL,
			'nGroup' => \selling\CustomerGroupLib::countByStructure($data->eStructure)
		]);

		// Le client créé depuis la recherche d'un champ est un particulier, seul client qu'une vente de caisse et un abonnement acceptent
		if($data->origin === 'field') {
			$eCustomer->merge([
				'category' => \selling\Customer::PRIVATE,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
			]);
		}

		return $eCustomer;

	})
	->create(function($data) {

		if($data->origin !== 'field') {
			$data->e['type'] = \selling\Customer::GET('type', 'type');
		}

		if($data->eDocument->notEmpty()) {
			\external\DocumentLib::fillCustomer($data->eDocument, $data->e);
		}

		if($data->e['type'] !== NULL) {
			$data->e['destination'] = \selling\Customer::INDIVIDUAL;
		}

		throw new ViewAction($data);

	})
	->create(function($data) {

		$data->e->merge([
			'invoiceCountry' => $data->eStructure['legalCountry'],
			'firstMarket' => (\selling\CustomerLib::hasMarketByStructure($data->eStructure) === FALSE),
		]);

		throw new ViewAction($data);

	}, page: 'createCollective')
	->doCreate(function($data) {

		// Le client créé revient au champ qui a ouvert le panneau, sans quitter le formulaire de ce champ
		if($data->origin === 'field') {

			$data->e = \selling\CustomerLib::getById($data->e['id']);

			throw new ViewAction($data);

		}

		$eDocument = $data->eDocument;

		if($eDocument->notEmpty()) {

			$fw = new FailWatch();

			$eDocument->build(['customer'], ['customer' => $data->e['id']], new \PropertyList('update'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new RedirectAction(\external\DocumentUi::url($eDocument).'?error='.$fw->getLast()));

			\external\DocumentLib::update($eDocument, ['customer']);

			throw new RedirectAction(\external\DocumentUi::url($eDocument));

		}

		throw new RedirectAction(match(POST('origin')) {
			'market' => \structure\StructureUi::urlSellingMarket($data->eStructure).'?success=selling\Customer::createdCollective',
			default => \selling\CustomerUi::url($data->e)
		});

	});

new \selling\CustomerPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Customer::model(), [INPUT('id')]))
	->read('/client/{id}', function($data) {
		
		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$data->cGrid = \selling\GridLib::getByCustomer($data->e);
		$data->cGridGroup = \selling\GridLib::getByGroups($data->e['groups']);

		$data->cSale = \selling\SaleLib::getSalesByCustomer($data->e);

		// Le badge d'un marché en vente mène à sa caisse (SaleUi::urlMarketPage())
		\selling\MarketLib::applyDeviceChoice($data->cSale);

		\external\DocumentLib::fillSales($data->eStructure, $data->cSale);

		// Une vente d'abonnement nomme son offre et la vente de souscription qui la règle (`SaleUi::getDeliverySource()`)
		\pass\PassLib::fillBySales($data->cSale);

		// La souscription d'un abonnement réglé par la cagnotte nomme ce moyen avant le premier débit
		\selling\SaleLib::fillPaymentMethodAwaited($data->cSale);

		// La colonne Règlement dit l'état sous lequel la recherche retient la vente (`PaymentTransactionUi::getPaymentBoxShown()`)
		\selling\SaleLib::fillPaymentStatusShown($data->cSale);

		$data->cPurchase = \selling\SaleLib::getPurchasesByCustomer($data->e);

		$data->cInvoice = \selling\InvoiceLib::getByCustomer($data->e);
		\selling\InvoiceLib::fillPaymentStatusShown($data->cInvoice);

		\payment\TerminalLib::applyToElements(new Collection()->mergeCollection($data->cSale)->mergeCollection($data->cInvoice));

		if($data->e['mergedTo']->notEmpty()) {
			$data->e['mergedTo'] = \selling\CustomerLib::getById($data->e['mergedTo']);
		}

		$data->e['invite'] = \selling\CustomerInviteLib::getByCustomer($data->e);
		$data->e['passWalletHeld'] = \pass\PassLib::isWalletHeldByCustomer($data->e);
		$data->e['contact'] = \mail\ContactLib::getByCustomer($data->e, autoCreate: TRUE);

		$data->cEmail = \mail\EmailLib::getByCustomer($data->e);

		$data->cSaleTurnover = \selling\AnalyzeLib::getCustomerTurnover($data->e);

		$data->cPaymentMethod = \payment\MethodLib::getForBatch($data->eStructure);

		$data->walletPage = GET('walletPage', 'int');
		$data->cWallet = \payment\WalletLib::getByCustomer($data->e, $data->walletPage);

		// Le numéro de la fiche prend la teinte de sa catégorie aux conditions de la liste (`CustomerUi::getList()`)
		$data->severalCategories = \selling\CustomerLib::hasSeveralCategories(\selling\CustomerLib::getCountsByCategory($data->eStructure));

		throw new ViewAction($data);

	})
	->read('analyze', function($data) {

		$data->e['structure']->validate('canAnalyzeCommercialisation');

		$data->year = GET('year', 'int');

		$data->cSaleTurnover = \selling\AnalyzeLib::getCustomerTurnover($data->e, $data->year);

		$data->cItemProduct = \selling\AnalyzeLib::getCustomerProducts($data->e, $data->year);
		$data->cItemMonth = \selling\AnalyzeLib::getCustomerMonths($data->e, $data->year);
		$data->cItemMonthBefore = \selling\AnalyzeLib::getCustomerMonths($data->e, $data->year - 1);
		$data->cItemWeek = \selling\AnalyzeLib::getCustomerWeeks($data->e, $data->year);
		$data->cItemWeekBefore = \selling\AnalyzeLib::getCustomerWeeks($data->e, $data->year - 1);

		throw new ViewAction($data);

	})
	->update(function($data) {

		$data->e['nGroup'] = \selling\CustomerGroupLib::countByStructure($data->e['structure']);
		$data->e['cPaymentMethod'] = \payment\MethodLib::getByStructure($data->e['structure'], FALSE);

		\selling\CustomerLib::fillSelfConsumption($data->e);

		// L'adresse de l'annuaire se propose à un client qui n'en a pas, sur une structure qui facture électroniquement
		if(
			$data->e['electronicAddress'] === NULL and
			$data->e['siret'] !== NULL and
			$data->e['structure']->conf(\structure\Feature::class)['hasPdp']
		) {
			$data->e['electronicAddressDirectory'] = \invoicing\PlatformLib::getDefaultForSiren($data->e->siren());
		} else {
			$data->e['electronicAddressDirectory'] = NULL;
		}

		throw new ViewAction($data);

	})
	->quick(['discount'])
	->doUpdate(function($data) {
		throw new ReloadAction(highlight: ['#customer-'.$data->e['id'], '#customer-presentation']);
	})
	->read('updateForElectronicAddress', fn($data) => throw new ViewAction($data))
	// `addValidate` et non `validate` dans tout ce qui suit : `validate` REMPLACE la paire du
	// cadriciel (`framework/core/Module.php:5483`, `5587`, `5686`) au lieu de s'y ajouter, si bien
	// qu'ajouter un droit faisait perdre le contrôle d'état. Une fiche absorbée se laissait ainsi
	// réactiver par une URL tapée à la main.
	->doUpdateProperties('doUpdateForElectronicAddress', ['siret', 'invoiceCountry'], function($data) {

		if($data->e['siret'] === NULL) {
			throw new FailAction('selling\Customer::siret.check');
		}
		if($data->e['invoiceCountry']->empty()) {
			throw new FailAction('selling\Customer::invoiceCountry.check');
		}

		throw new ViewAction($data);

	} , addValidate: ['canManage'])
	->doUpdateProperties('doUpdateThirdParty', ['thirdParty'], fn($data) => throw new ReloadAction(), addValidate: ['canManage'])
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ViewAction($data), addValidate: ['canManage', 'acceptUpdateStatus'])
	// Le geste part de la fiche qui sera absorbée : c'est elle qui doit accepter de l'être, et le
	// contrôle vit ici autant que sur le menu qui ouvre l'écran.
	->read('merge', function($data) {

		$kept = GET('kept', '?int');

		$data->chosen = ($kept !== NULL);

		$data->e['passActive'] = \pass\PassLib::hasActiveByCustomer($data->e);

		$data->cCustomer = ($kept === NULL) ?
			\selling\CustomerMergeLib::getCandidates($data->e) :
			\selling\CustomerMergeLib::getFromChoice($data->e, $kept);

		throw new ViewAction($data);

	}, addValidate: ['canManage', 'acceptMerged'])
	->read('mergeCompose', function($data) {

		$data->eCustomerKept = \selling\CustomerLib::getById(GET('kept'), \selling\CustomerMergeLib::getSelection())
			->validateProperty('structure', $data->e['structure']);

		$data->differences = \selling\CustomerMergeLib::getDifferences($data->eCustomerKept, $data->e);
		$data->checked = \selling\CustomerMergeLib::getDefaultChoices($data->eCustomerKept, $data->e, $data->differences);
		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->e['structure'], NULL, onlyActive: FALSE);
		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->e['structure']);

		// La garde de `CustomerMergeLib::merge()`, qui reprend ces documents. La base de la structure est ouverte par
		// la page (`StructureLib::connectByIds()`).
		$data->e['documentsWaiting'] = \external\ExternalSetting::isEnabled($data->e['structure']) ?
			\external\DocumentLib::countWaitingByCustomer($data->e) :
			0;

		throw new ViewAction($data);

	}, addValidate: ['canManage', 'acceptMerged'])
	->write('doMerge', function($data) {

		$eCustomerKept = \selling\CustomerLib::getById(POST('kept'), \selling\CustomerMergeLib::getSelection())
			->validateProperty('structure', $data->e['structure']);

		$fw = new FailWatch();

		\selling\CustomerMergeLib::merge($eCustomerKept, $data->e, POST('merge', 'array', []));

		$fw->validate();

		// Recharger l'écran d'où l'on vient le rejouerait sur une fiche qui vient d'être absorbée, et
		// `acceptMerged` la refuse désormais. La fiche conservée est de toute façon celle qu'on veut
		// voir : elle porte l'historique réuni.
		throw new RedirectAction(\selling\CustomerUi::url($eCustomerKept).'?success=selling\\Customer::merged');

	}, addValidate: ['canManage', 'acceptMerged'])
	->write('doDissociateUser', function($data) {

		\selling\CustomerLib::dissociateUser($data->e);

		// Depuis le panneau de fusion, recharger la page le refermerait sur la ligne que le geste
		// vient de débloquer. Ailleurs, la fiche client entière change et se recharge.
		if(POST('origin') === 'merge') {
			throw new ReloadLayerAction('selling', 'Customer::userDissociated');
		}

		throw new ReloadAction('selling', 'Customer::userDissociated');

	}, addValidate: ['canManage'])
	->doDelete(function($data) {
		throw new RedirectAction(\structure\StructureUi::urlSellingCustomers($data->e['structure']).'?success=selling\\Customer::deleted');
	});

new \selling\CustomerPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Customer::model(), POST('ids', 'array')))
	->applyCollection(function($data, Collection $c) {
		$c->validateProperty('structure', $c->first()['structure']);
	})
	->writeCollection('doUpdateGroupAssociateCollection', function($data) {

		$eStructure = $data->c->first()['structure'];
		$eCustomerGroup = \selling\CustomerGroupLib::getById(POST('group'))->validateProperty('structure', $eStructure);

		\selling\CustomerLib::associateGroup($data->c, $eCustomerGroup);

		throw new ReloadAction();

	})
	->writeCollection('doUpdateGroupDissociateCollection', function($data) {

		$eStructure = $data->c->first()['structure'];
		$eCustomerGroup = \selling\CustomerGroupLib::getById(POST('group'))->validateProperty('structure', $eStructure);

		\selling\CustomerLib::dissociateGroup($data->c, $eCustomerGroup);

		throw new ReloadAction();

	})
	// La paire de `doUpdateStatus` : un lot ne fait pas ce que l'interrupteur refuse à l'unité.
	->doUpdateCollectionProperties('doUpdateStatusCollection', ['status'], fn($data) => throw new ReloadAction(), addValidate: ['canManage', 'acceptUpdateStatus']);

new Page()
	->post('getGroupField', function($data) {

		if(POST('id')) {
			\structure\StructureLib::connectByIds(\selling\Customer::model(), [POST('id')]);
			$data->eCustomer = \selling\CustomerLib::getById(POST('id'))->validate('canWrite');
		} else {
			$data->eCustomer = new \selling\Customer();
		}

		$type = \selling\Customer::POST('type', 'type', fn() => throw new NotExpectedAction('Missing type'));

		if(
			$data->eCustomer->notEmpty() and
			$type !== $data->eCustomer['type']
		) {

			$data->eCustomer['groups'] = [];

		}

		$data->eCustomer['type'] = $type;


		throw new \ViewAction($data);

	})
	->post('getGroupFieldCreate', function($data) {

		// Le client en cours de création n'a encore aucun groupe, et rien de ce que le formulaire poste n'en pose un
		$data->eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById(POST('structure'))->validate('canWriteSelling'),
			'type' => \selling\Customer::POST('type', 'type', fn() => throw new NotExpectedAction('Missing type')),
			'groups' => [],
			'cGroup?' => fn() => new \Collection()
		]);

		throw new \ViewAction($data);

	})
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canWrite');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->cCustomer = \selling\CustomerLib::getFromQuery(
			POST('query'),
			$data->eStructure,
			POST('type', default: fn() => NULL),
			POST('destination', default: fn() => NULL),
			post_exists('wallet') ? POST('wallet', 'bool') : NULL,
		);

		$data->hasNew = post_exists('new');
		$data->origin = POST('origin', default: fn() => NULL);

		throw new \ViewAction($data);

	});
?>
