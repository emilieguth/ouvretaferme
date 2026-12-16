<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/journal/trames', function($data) {

		$data->accountNumber = GET('account', '?string');
		$data->accounts = \journal\PatternLib::getAccountNumbers();

		$data->cPattern = \journal\PatternLib::getAll(new Search(['accountNumber' => $data->accountNumber]));

		// Le filtre par compte ne s'applique qu'à une bibliothèque qui a des trames : vide, elle porte le geste de création
		$data->isPatternEmpty = ($data->cPattern->empty() and $data->accountNumber === NULL);

		throw new ViewAction($data);

	});

new \journal\PatternPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->applyElement(function($data, \journal\Pattern $e) {

		$data->eOld = clone $e;

	})
	// Les gestes des trames sont journalisés ici plutôt que dans PatternLib : la création y est aussi
	// appelée trame par trame par le jeu livré à l'ouverture d'un exercice, et la suppression par une
	// migration, qui n'ont ni l'une ni l'autre de geste à raconter.
	->quick(['name'], action: function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, [POST('property')]);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_UPDATE, ['pattern' => $data->e, 'properties' => $properties]);
		}

		throw new ReloadLayerAction();

	})
	->create(function($data) {

		$data->e['cPatternThirdParty'] = new Collection();

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_CREATE, ['pattern' => $data->e, 'fromOperations' => FALSE]);

		throw new RedirectAction(\journal\PatternUi::getUrl($data->e));

	})
	->create(function($data) {

		$eOperation = \journal\OperationLib::getById(GET('operation', 'int'));

		if($eOperation->empty()) {
			throw new NotExistsAction();
		}

		$data->eOperation = $eOperation;
		$data->origin = GET('origin');

		$data->e = \journal\PatternDraftLib::getDraft(\journal\OperationLib::getByHash($eOperation['hash']), $data->refusal);

		$data->cPatternLine = \journal\PatternLib::attachAccounts($data->e['cPatternLine']);
		$data->hasVat = \journal\PatternLib::hasVat();

		throw new ViewAction($data);

	}, page: 'createFromOperations')
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_CREATE, ['pattern' => $data->e, 'fromOperations' => TRUE]);

		$eOperation = \journal\OperationLib::getById(POST('operation', 'int'));

		// La trame est déjà créée quand cette action s'exécute (ModulePage::doCreate) : sans écriture
		// où revenir, on la montre là où elle vit plutôt que de la laisser derrière une erreur.
		if($eOperation->empty()) {
			throw new RedirectAction(\structure\StructureUi::urlJournal($data->eStructure).'/trames?success=journal\\Pattern::createdFromOperations');
		}

		$url = \journal\PatternUi::getOriginUrl($data->eStructure, $eOperation, POST('origin'));

		throw new RedirectAction($url.(str_contains($url, '?') ? '&' : '?').'success=journal\\Pattern::createdFromOperations');

	},
		propertiesCreate: \journal\PatternLib::getPropertiesCreate('fromOperations'),
		page: 'doCreateFromOperations'
	)
	->update(function($data) {

		$data->cPatternLine = \journal\PatternLib::attachAccounts($data->e['cPatternLine']);
		$data->hasVat = \journal\PatternLib::hasVat();

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		// linesList et thirdPartiesList ne sont pas des colonnes de la trame : elles portent les
		// tables filles, que PatternLib::update() écarte lui aussi avant d'écrire l'élément.
		$properties = \securing\LogLib::getChangedProperties(
			$data->eOld,
			$data->e,
			array_diff(\journal\PatternLib::getPropertiesUpdate(), ['linesList', 'thirdPartiesList'])
		);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_UPDATE, ['pattern' => $data->e, 'properties' => $properties]);

		throw new RedirectAction(\structure\StructureUi::urlJournal($data->eStructure).'/trames?success=journal\\Pattern::updated');

	})
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_STATUS, $data->e);

		throw new ReloadAction();

	})
	->post('addLine', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->index = POST('index', 'int');

		$data->ePatternLine = new \journal\PatternLine();
		// Une ligne neuve n'a pas encore de compte : ses champs de TVA s'ouvrent, et le client les
		// referme au premier compte choisi s'il est exonéré.
		$data->ePatternLine['accountAcceptsVat'] = TRUE;
		$data->ePatternLine['accountAcceptsVatStd'] = TRUE;
		$data->hasVat = \journal\PatternLib::hasVat();

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_DELETE, $data->e);

		throw new ReloadAction('journal', 'Pattern::deleted');

	})
;

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	->post('query', function($data) {

		$ePatternApplied = \journal\PatternLib::getById(POST('patternApplied', '?int'));

		$data->search = new Search([
			'name' => $ePatternApplied->notEmpty() ? NULL : POST('query'),
			'thirdParty' => \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int')),
			'patternApplied' => $ePatternApplied,
			'financialYear' => $data->eStructure['eFinancialYear'],
		]);

		$cPattern = \journal\PatternLib::getAll(search: $data->search, onlyActive: TRUE);

		$data->cPattern = $cPattern;

		\journal\PatternLib::attachOverflow($data->cPattern, POST('amount', '?float'));
		$data->patternsLeft = 0;

		$data->patternsTotal = $cPattern->empty() ? \journal\PatternLib::countTotal() : NULL;
		$data->patternsActive = $cPattern->empty() ? \journal\PatternLib::countActive() : NULL;

		// Les opérations similaires ne se proposent que sur la liste entière : une recherche tapée vise une trame
		$eCashflow = \bank\CashflowLib::getById(POST('cashflow', '?int'));

		$search = $data->search->get('name');

		$data->cCashflowSimilar = ($eCashflow->notEmpty() and ($search === NULL or $search === ''))
			? \bank\CashflowLib::getSimilar($eCashflow, $data->eStructure['eFinancialYear'])
			: new Collection();

		foreach($data->cCashflowSimilar as $eCashflowSimilar) {
			\journal\PatternLib::attachAccounts($eCashflowSimilar['ePattern']['cPatternLine']);
		}

		throw new ViewAction($data);

	})
;
