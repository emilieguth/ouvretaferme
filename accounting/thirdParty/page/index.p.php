<?php
new \thirdParty\ThirdPartyPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
		\structure\StructureLib::validateAccounting($data);
	}

})
	->getCreateElement(function($data) {

		$data->origin = INPUT('origin', ['list', 'panel', 'proof'], 'list');

		// Seule la fiche du justificatif y écrit le tiers : ailleurs, il ne fait que pré-remplir la création
		if($data->origin === 'proof') {

			$data->eProof = \proof\ProofLib::getById(INPUT('proof'), \proof\Proof::getSelection())->validate('canWrite');

			\proof\ProofLib::fillLinks(new Collection([$data->eProof]));

			$data->eProof->validate(fn(\proof\Proof $eProof) => $eProof->acceptCorrectProperty('thirdParty'));

		} else if(input_exists('proof')) {
			$data->eProof = \proof\ProofLib::getById(INPUT('proof'), \proof\Proof::getSelection())->validate('canRead');
		} else {
			$data->eProof = new \proof\Proof();
		}

		return new \thirdParty\ThirdParty([
			'structure' => $data->eStructure,
			'name' => INPUT('name', '?string'),
		]);

	})
	->get('index', function($data) {

		$data->search = new Search([
			'name' => GET('name'),
		], GET('sort', 'string', 'name'));

		$data->cThirdParty = \thirdParty\ThirdPartyLib::getAll($data->search);
		$financialYearIds = $data->eStructure['cFinancialYear']->getKeys();

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			$cOperation = \journal\OperationLib::countGroupByThirdParty(array_slice($financialYearIds, 0, 2));
			$cOperationAll = \journal\OperationLib::countByThirdParty();
			$cAccountByThirdParty = \account\AccountLib::countByThirdParty();
		} else {
			$cOperation = new Collection();
			$cOperationAll = new Collection();
			$cAccountByThirdParty = new Collection();
		}

		foreach($data->cThirdParty as &$eThirdParty) {

			$eThirdParty['operations'] = [];

			foreach(array_slice($financialYearIds, 0, 2) as $financialYearId) {
				$eThirdParty['operations'][$financialYearId] = $cOperation[$eThirdParty['id']][$financialYearId]['count'] ?? 0;
			}
			$eThirdParty['operations']['all'] = $cOperationAll[$eThirdParty['id']]['count'] ?? 0;

			$eThirdParty['accounts'] = $cAccountByThirdParty[$eThirdParty['id']]['count'] ?? 0;
		}

		$data->isThirdPartyEmpty = ($data->cThirdParty->empty() and $data->search->empty());
		$data->canCreateThirdParty = new \thirdParty\ThirdParty()->canCreate();

		// Tant qu'il n'y a aucun tiers, le bouton de création est porté par l'état vide de la liste
		$data->canCreateThirdPartyInHeader = ($data->canCreateThirdParty and $data->isThirdPartyEmpty === FALSE);

		throw new ViewAction($data);

	})
	->post('omnibox', function($data) {

		$data->query = POST('query');
		$data->sort = POST('sort', 'string', 'name');
		$data->cThirdParty = ($data->query === '') ? new Collection() : \thirdParty\ThirdPartyLib::getAll(new Search(['name' => $data->query], 'name'));

		throw new ViewAction($data);

	})
	->applyElement(function($data, \thirdParty\ThirdParty $e) {

		$data->eOld = clone $e;

	})
	->create(function($data) {

		\thirdParty\ThirdPartyLib::loadAccountNumbersNext($data->e);
		\thirdParty\ThirdPartyLib::loadUsers($data->e);

		if($data->eProof->notEmpty()) {
			\proof\ProofLib::fillThirdParty($data->eProof, $data->e);
		}

		throw new ViewAction($data);

	})
	// Les gestes sur le tiers sont journalisés ici plutôt que dans ThirdPartyLib : la création y est
	// aussi appelée tiers par tiers par la reprise FEC et par la réception des factures électroniques,
	// qui n'ont chacune qu'un geste à raconter.
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_CREATE, $data->e);

		switch($data->origin) {

			case 'proof' :

				$fw = new FailWatch();

				// Le tiers posé est une correction du justificatif, enregistrée au journal des actions
				$eProofOld = clone $data->eProof;

				$properties = new \PropertyList('update');
				$data->eProof->build(['thirdParty'], ['thirdParty' => $data->e['id']], $properties);

				$fw->validate();

				\proof\ProofLib::update($data->eProof, $properties->getBuilt());
				\proof\ProofLib::propagateThirdParty($data->eProof);

				$properties = \securing\LogLib::getChangedProperties($eProofOld, $data->eProof, ['thirdParty']);

				if($properties !== []) {
					\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_CORRECT, ['proof' => $data->eProof, 'eOld' => $eProofOld, 'properties' => $properties]);
				}

				throw new ViewAction($data, ':doCreateProof');

			case 'panel' :
				throw new ViewAction($data);

			case 'list' :
				throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/').'&success=thirdParty\\ThirdParty::created');

		}

	})
	->update(function($data) {

		$data->e['structure'] = $data->eStructure;
		\thirdParty\ThirdPartyLib::loadAccountNumbersNext($data->e);
		\thirdParty\ThirdPartyLib::loadUsers($data->e);
		$data->e['naf'] = \thirdParty\ThirdPartyLib::getNaf($data->e);

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, \thirdParty\ThirdPartyLib::getPropertiesUpdate());

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_UPDATE, ['thirdParty' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction('thirdParty', 'ThirdParty::updated');

	})
	->quick(['name', 'legalName', 'type', 'lastName', 'firstNames', 'country', 'siret', 'siren', 'vatNumber', 'hasSupplierVatOnPayment', 'supplierAccountNumber', 'customerAccountNumber', 'user', 'contactName', 'contactEmail', 'contactPhone', 'legalCityCode', 'profession'], [
		'supplierAccountNumber' => fn($data) => \thirdParty\ThirdPartyLib::loadAccountNumbersNext($data->e),
		'customerAccountNumber' => fn($data) => \thirdParty\ThirdPartyLib::loadAccountNumbersNext($data->e),
		'user' => fn($data) => \thirdParty\ThirdPartyLib::loadUsers($data->e),
		'profession' => function($data) {
			$data->e['naf'] = \thirdParty\ThirdPartyLib::getNaf($data->e);
		},
	], action: function($data) {

		// Une nature qui n'est plus personne physique emporte le nom de famille et les prénoms (ThirdPartyLib::update())
		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, (POST('property') === 'type') ? ['type', 'lastName', 'firstNames'] : [POST('property')]);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_UPDATE, ['thirdParty' => $data->e, 'properties' => $properties]);
		}

		throw new \ReloadLayerAction();

	})
	// Depuis la roue d'une facture de l'onglet Factures d'achat de la TVA (`vat\DeclarationPurchaseUi::getGear()`)
	->doUpdateProperties('doUpdateSupplierVatOnPayment', ['hasSupplierVatOnPayment'], function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, ['hasSupplierVatOnPayment']);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_UPDATE, ['thirdParty' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadAction('thirdParty', 'ThirdParty::supplierVatOnPaymentMarked');

	}, addValidate: ['acceptMarkSupplierVatOnPayment'], for: 'mark')
	->doDelete(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_DELETE, $data->e);

		throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/').'&success=thirdParty\\ThirdParty::deleted');

	})
	->read('view', function($data) {

		$data->e['cCustomer'] = \thirdParty\ThirdPartyLib::getCustomersByThirdParty($data->e);

		if($data->eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			$data->e['cAccount'] = \account\AccountLib::getByThirdParty($data->e);
		} else {
			$data->e['cAccount'] = new Collection();
		}

		// Les portes de l'écran des comptes de tiers, que la fiche ne franchit pas toutes : une structure
		// à PDP y entre sans abonnement ni comptabilité (`validateAccounting()` sautée plus haut).
		if(
			$data->eStructure->usesAccounting() and
			$data->eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
		) {
			$data->thirdPartyBalanceKeys = \journal\ThirdPartyBalanceLib::getKeysByThirdParty($data->eStructure['eFinancialYear'], $data->e);
		} else {
			$data->thirdPartyBalanceKeys = [];
		}

		// La déclaration des honoraires se lit par qui observe la comptabilité, sur l'année de la dernière écriture
		if(
			$data->eStructure->usesAccounting() and
			$data->eStructure->canObserveAccounting()
		) {
			$data->feesYear = \fees\BeneficiaryLib::getLastYearByThirdParty($data->e);
		} else {
			$data->feesYear = NULL;
		}

		if(\company\CompanySetting::isInvoicingActive($data->eStructure)) {
			$data->e['cInvoicing'] = \thirdParty\ThirdPartyLib::getInvoicingByThirdParty($data->e);
		}

		throw new ViewAction($data);

	})
	->read('attachCustomer', function($data) {

		$data->e['cCustomer'] = \thirdParty\ThirdPartyLib::getCustomersByThirdParty($data->e);

		throw new ViewAction($data);

	})
	;

/**** ACTIONS SUR LES ADRESSES *****/
new \thirdParty\ThirdPartyPage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canObserveAccounting');

	if(\company\CompanySetting::isInvoicingActive(\structure\Structure::getConnected()) === FALSE) {
		throw new NotExistsAction();
	}

	if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
		\structure\StructureLib::validateAccounting($data);
	}

})
	->read('addAddress', function($data) {

		$data->e['schemes'] = \invoicing\ElectronicAddressLib::getSchemesByCountry($data->e['country']);

		throw new ViewAction($data);

	})
	->write('doCreateAddress', function($data) {

		$fw = new FailWatch();

		\thirdParty\ThirdPartyLib::addElectronicAddress($data->e, POST('electronicAddress'));

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$data->e['id'].'&success=thirdParty\\Address::added');

	}, addValidate: ['acceptAddAddress'])
	->write('doDeleteAddress', function($data) {

		$fw = new FailWatch();

		\thirdParty\ThirdPartyLib::deleteElectronicAddress($data->e, POST('address'));

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$data->e['id'].'&success=thirdParty\\Address::deleted');

	})
;

new Page(function($data) {
	\structure\StructureLib::load($data);
	$data->eStructure->validate('canObserveAccounting');
})
->post('query', function($data) {

	$data->search = new Search([
		'name' => POST('query'),
		'direction' => POST('direction'),
		'siren' => POST('siren'),
	], GET('sort', default: 'name'));

	$cThirdParty = \thirdParty\ThirdPartyLib::getAll($data->search);

	$data->origin = POST('origin', ['proof', 'panel'], 'panel');
	$data->eProof = post_exists('proof') ? \proof\ProofLib::getById(POST('proof', 'int'), ['id', 'thirdPartyName'])->validate('canRead') : new \proof\Proof();

	// Avant toute saisie, la création propose le nom lu sur le justificatif
	$data->name = (
		POST('query') === '' and
		$data->eProof->notEmpty() and
		$data->eProof['thirdPartyName'] !== NULL
	) ? $data->eProof['thirdPartyName'] : POST('query');
	$data->hasNew = \thirdParty\ThirdPartyLib::hasName($cThirdParty, $data->name) === FALSE;

	$eCashflow = post_exists('cashflowId') ? \bank\CashflowLib::getById(POST('cashflowId', 'int')) : new \bank\Cashflow();
	$ePattern = post_exists('pattern') ? \journal\PatternLib::getById(POST('pattern', 'int')) : new \journal\Pattern();

	if($eCashflow->notEmpty()) {
		$cThirdParty = \thirdParty\ThirdPartyLib::filterByCashflow($cThirdParty, $eCashflow);
	}

	if($ePattern->notEmpty()) {
		$cThirdParty = \thirdParty\ThirdPartyLib::raiseByPattern($cThirdParty, \journal\PatternLib::getThirdParties($ePattern)->getIds());
	}

	if(POST('associate', 'bool', FALSE)) {
		$cThirdParty = \thirdParty\ThirdPartyLib::raiseAssociates($cThirdParty);
	}

	$data->cThirdParty = $cThirdParty;

	throw new ViewAction($data);

})
// Les professions proposées à la saisie, celle du code NAF du tiers en tête. Pas `queryProfession` : `thirdParty.js`
// prend pour le champ du tiers tout ce qui commence par `/thirdParty/:query`.
->post('professionSuggestions', function($data) {

	$data->query = POST('query');
	$data->naf = POST('naf', '?string');

	throw new ViewAction($data);

});
?>
