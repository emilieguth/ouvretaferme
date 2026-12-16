<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
->get('index', function($data) {

	// Le plan d'une structure naît avec son premier exercice (AccountLib::duplicateForFinancialYear()) :
	// avant, il n'y a rien à lister ni à personnaliser.
	if($data->eStructure['cFinancialYear']->empty()) {
		throw new ViewAction($data, ':start');
	}

	$data->search = new Search([
		'classPrefix' => GET('classPrefix'),
		'description' => GET('description'),
		'vatFilter' => GET('vatFilter', 'bool', FALSE),
		'customFilter' => GET('customFilter', 'bool', FALSE),
		'ancillaryFilter' => (\account\Account::isAncillaryOpen() and GET('ancillaryFilter', 'bool', FALSE)),
	]);
	$data->cJournalCode = \journal\JournalCodeLib::deferred();
	$data->eFinancialYearSelected = \financialYear\FinancialYearLib::getById(GET('financialYear', 'int'));
	if($data->eFinancialYearSelected->empty()) {
		$data->eFinancialYearSelected = \financialYear\FinancialYearLib::getLastFinancialYear();
	}
	$data->search->set('financialYear', $data->eFinancialYearSelected);

	$data->cAccount = \account\AccountLib::getForList(search: $data->search);

	$financialYearIds = array_slice($data->eStructure['cFinancialYear']->getKeys(), 0, 2);

	$cOperation = \journal\OperationLib::countByAccounts($financialYearIds);

	foreach($data->cAccount as &$eAccount) {

		$eAccount['isUsed'] = \account\AccountLib::isUsed($eAccount['class']);

		$eAccount['operationByFinancialYear'] = [];

		foreach($financialYearIds as $financialYearId) {
			$eAccount['operationByFinancialYear'][$financialYearId] = $cOperation[$eAccount['class']][$financialYearId]['count'] ?? 0;
		}
	}

	\account\AccountLib::fillOperationClosed($data->cAccount);

	$data->cAncillaryMove = (\account\Account::isAncillaryWritable() and $data->eFinancialYearSelected->acceptAdd())
		? \account\AncillaryMoveLib::getByFinancialYear($data->eFinancialYearSelected)
		: new Collection();

	$cProductPro = \account\AccountLib::countProducts('pro');
	$cProductPrivate = \account\AccountLib::countProducts('private');

	foreach($data->cAccount as &$eAccount) {

		$eAccount['nProductPro'] = 0;
		$eAccount['nProductPrivate'] = 0;

		if($cProductPro->offsetExists($eAccount['class'])) {
			$eAccount['nProductPro'] += $cProductPro->offsetGet($eAccount['class'])['count'];
		}

		if($cProductPrivate->offsetExists($eAccount['class'])) {
			$eAccount['nProductPrivate'] += $cProductPrivate->offsetGet($eAccount['class'])['count'];
		}

	}

	// L'astuce invite à créer des comptes et à choisir leur journal, ce que le plan d'un exercice clos ne permet plus
	$data->tip = $data->eFinancialYearSelected->acceptAccountingWrite() ?
		\structure\TipLib::pickOne($data->eUserOnline, 'accounting-custom-account') :
		NULL;

	throw new ViewAction($data);

});

new Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
->post('query', function($data) {

	$query = POST('query');
	$plan = POST('plan');
	$thirdParty = POST('thirdParty', '?int');
	$register = POST('register', '?int');
	$accountsAlreadyUsed = POST('accountAlready', 'array', []);
	$date = POST('date');

	\structure\StructureLib::connectDatabase($data->eStructure);

	if(empty($date) === FALSE) {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate($date);

	} else if($data->eStructure->conf(\structure\Feature::class)['hasFinancialYears']) {

		$eFinancialYear = \financialYear\FinancialYearLib::loadFinancialYear($data->eStructure, TRUE);

	} else {

		$eFinancialYear = $data->eStructure['eFinancialYear'] ?? new \financialYear\FinancialYear();

	}

	$data->eJournalCode = \journal\JournalCodeLib::getById(POST('journalCode'));
	if($data->eJournalCode->notEmpty()) {
		$data->cAccountByJournalCode = \account\AccountLib::askByJournalCode($eFinancialYear, $data->eJournalCode);
	} else {
		$data->cAccountByJournalCode = new Collection();
	}

	$data->search = new Search([
		// On autorise une recherche strictement égale ou alors avec les préfixes
		'strictOrPrefix' => POST('strictOrPrefix', 'bool', FALSE),
		'classPrefixExclude' => POST('classPrefixExclude'),
		'classExclude' => POST('classExclude', 'array', []),
		'classPrefix' => POST('classPrefix'),
		'classPrefixes' => POST('classPrefixes', 'array'),
		'withVat' => POST('withVat', 'bool', FALSE),
		'withJournal' => POST('withJournal', 'bool', FALSE),
		'withDetail' => POST('withDetail', 'bool', FALSE),
		'associate' => POST('associate', 'bool', FALSE),
		// Un compte désactivé n'est jamais une réponse valable à un champ de saisie ; un champ de
		// recherche, lui, doit retrouver ce que la base porte déjà et le demande explicitement.
		'status' => POST('withInactive', 'bool', FALSE) ? NULL : \account\Account::ACTIVE,
	]);

	$breakdownDate = \util\DateLib::isValid(POST('breakdownDate')) ? POST('breakdownDate') : NULL;

	\account\SaleBreakdownLib::applySearch($data->search, $data->eStructure, POST('breakdown', '?string'), $breakdownDate);

	if($plan) {
		$data->search->set('plan', $plan);
	}

	if(get_exists('class')) {
		$data->search->set('class', GET('class', 'array'));
	}
	$data->search->set('visible', TRUE);
	$data->search->set('forReceiptAccounting', $eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts());
	$data->search->set('vatOnDebits', $data->search->get('forReceiptAccounting') and \structure\ConfigurationLib::getVatOnDebitsByDate($data->eStructure, empty($date) ? \Clock::date() : $date));
	$data->search->set('fromBank', POST('fromBank', 'bool', FALSE));

	if($eFinancialYear->empty()) {

		if(in_array($plan, \company\Plan::model()->getPropertyEnum('type')) === FALSE) {
			$data->search->set('plan', \company\CompanySetting::DEFAULT_PLAN);
		}

		$data->cAccount = \company\GenericAccountLib::getAll($data->search, $query);
		$natures = [];

	} else {

		$data->search->set('financialYear', $eFinancialYear);

		// Au livre des recettes, un mot trouve aussi les comptes des catégories d'achat qui le portent
		if($data->search->get('forReceiptAccounting') and $query !== (string)(int)$query) {
			$natures = \company\NatureLib::getAccountsByWord($query, $eFinancialYear['plan'], $data->eStructure['legalCategory']);
		} else {
			$natures = [];
		}

		$data->search->set('natureAccounts', array_keys($natures));

		$cAccount = \account\AccountLib::getAll($data->search, $query);
		$data->cAccount = \account\AccountLib::orderAccounts($cAccount, $thirdParty, $register, $accountsAlreadyUsed);

	}

	if($data->search->get('withVat')) {
		\account\AccountLib::applyVatRule($data->eStructure, $data->cAccount, $data->eStructure['eFinancialYear'], \Clock::date());
	}

	// Un compte que son nom trouve déjà se lit sans sa catégorie ; les autres viennent après, avec elle
	[$data->cAccount, $data->cAccountNature, $data->natures] = \account\AccountLib::extractByNature($data->cAccount, $query, $natures);

	throw new \ViewAction($data);

})
->post('queryLabel', function($data) {

	$query = POST('query');
	$eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int'));
	$accountNumber = POST('accountNumber', '?string');

	$labels = \journal\OperationLib::getLabels($query, $eThirdParty, $accountNumber);

	if($accountNumber !== NULL) {

		// Le numéro de la fiche du tiers, que getLabels() ne trouve que sur une écriture qui le porte déjà :
		// sans lui, la première écriture d'un tiers sur son propre compte ne pourrait pas se saisir
		if($eThirdParty->notEmpty()) {

			foreach(array_keys(\thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES) as $property) {

				$thirdPartyAccountLabel = $eThirdParty[$property];

				if(
					$thirdPartyAccountLabel !== NULL and
					\account\AccountLabelLib::isFromClass($thirdPartyAccountLabel, $accountNumber) and
					str_starts_with($thirdPartyAccountLabel, $query) and
					in_array($thirdPartyAccountLabel, $labels) === FALSE
				) {
					$labels[] = $thirdPartyAccountLabel;
				}

			}

		}

		if(in_array(\account\AccountLabelLib::pad($accountNumber), $labels) === FALSE) {
			$labels[] = \account\AccountLabelLib::pad($accountNumber);
		}

	}

	$data->labels = $labels;
	throw new \ViewAction($data);

});

new \account\AccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement(function($data, \account\Account $e) {

		$e['eStructure'] = $data->eStructure;
		$e['isUsed'] = \account\AccountLib::isUsed($e['class']);
		\account\AccountLib::fillOperationClosed(new \Collection([$e]));
		$data->eOld = clone $e;

		$validate = match(POST('property')) {
			'description' => 'acceptUpdateDescription',
			'journalCode' => 'acceptUpdateJournalCode',
			'vatRate' => 'acceptUpdateVatRate',
			default => throw new NotExistsAction(),
		};

		$e->validate($validate);

		$e['eOld'] = $data->eOld;
		$e['cJournalCode'] = \journal\JournalCodeLib::deferred();
	})
	->quick(['description', 'journalCode', 'vatRate'], action: function($data) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, [POST('property')]);

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_UPDATE, ['account' => $data->e, 'properties' => $properties]);
		}

		$data->property = POST('property');

		// build() ne pose que l'id du journal posté, et la cellule affiche son nom et sa couleur
		if($data->property === 'journalCode') {
			$data->e['journalCode'] = \journal\JournalCodeLib::ask($data->e['journalCode'], $data->eStructure);
		}

		throw new \ViewAction($data, ':doQuick');

	});

$applyUpdate = function($data, \account\Account $e): void {
	$e['cJournalCode'] = \journal\JournalCodeLib::deferred();
	$e['eStructure'] = $data->eStructure;
	$e['isUsed'] = \account\AccountLib::isUsed($e['class']);
	\account\AccountLib::fillOperationClosed(new \Collection([$e]));
	if($e->acceptUpdateSharedIncomeCategory()) {
		$e['sharedCategories'] = \account\AccountLib::getAncillaryCategories($e['financialYear'], $e['sharedIncomeCategory']);
	}
};

new \account\AccountPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');
})
	->applyElement($applyUpdate)
	->create(function($data) {

		$data->e['breakdownFinancialYears'] = \account\SaleBreakdownLib::getRequiredFinancialYearIds($data->eStructure['cFinancialYear']);

		if(\account\Account::isAncillaryWritable()) {

			$data->e['class'] = GET('class', '?string');
			$data->e['financialYear'] = \financialYear\FinancialYearLib::getById(GET('financialYear', 'int'));
			$data->e['incomeCategory'] = NULL;

			if($data->e['class'] !== NULL and $data->e['financialYear']->notEmpty()) {

				$eAccountParent = \account\AccountLib::getLongestPrefix($data->e['class'], $data->e['financialYear']);

				if($eAccountParent->notEmpty()) {
					$data->e['incomeCategory'] = $eAccountParent['incomeCategory'];
				}

			}

			$data->e['ancillaryParents'] = \account\AccountLib::getIncomeDescriptions($data->eStructure['cFinancialYear']);

		}

		throw new ViewAction($data);

	})
	->update(function($data) {

		\account\AncillaryMoveLib::fillMovable($data->e);
		$data->e['incomeCategoryChanged'] = FALSE;

		throw new ViewAction($data);

	});

new \account\AccountPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');

})
	->getCreateElement(function($data) {

		return new \account\Account([
			'eStructure' => $data->eStructure,
		]);

	})
	->applyElement(function($data, \account\Account $e) {

		\account\AccountLib::fillOperationClosed(new \Collection([$e]));

		$data->eOld = clone $e;

	})
	// Les gestes du plan de comptes sont journalisés ici plutôt que dans AccountLib : la création y
	// est aussi appelée compte par compte par la reprise FEC, et la modification ligne par ligne par
	// l'affectation en masse ci-dessous, qui n'ont l'une comme l'autre qu'un geste à raconter.
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_CREATE, $data->e);

		if(\account\Account::isAncillaryWritable() and $data->e->isAncillary() and \account\AncillaryMoveLib::hasMovable($data->e)) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/account/ancillary:move').'&id='.$data->e['id']);
		}

		throw new ReloadAction('account', 'Account::created');
	})
	->doUpdate(function($data) use($applyUpdate) {

		$properties = \securing\LogLib::getChangedProperties($data->eOld, $data->e, \account\AccountLib::getPropertiesUpdate()($data->e));

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_UPDATE, ['account' => $data->e, 'properties' => $properties]);
		}

		// Le tiers décide de la présence de sa colonne pour tout le plan (AccountUi::list()), ce qu'une réponse sur une seule ligne ne peut pas suivre
		if(in_array('incomeCategory', $properties) and in_array('thirdParty', $properties) === FALSE and $data->e->isAncillary()) {

			// build() ne pose que l'id des propriétés déléguées, et le plan affiche le nom et la couleur du journal
			$data->e = \account\AccountLib::getById($data->e['id']);

			$applyUpdate($data, $data->e);
			\account\AncillaryMoveLib::fillMovable($data->e);

			if($data->e['movable'] !== NULL) {
				$data->e['incomeCategoryChanged'] = TRUE;
				$data->propertiesChanged = $properties;
				throw new ViewAction($data);
			}

		}

		throw new ReloadAction('account', 'Account::updated');

	})
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_STATUS, $data->e);

		throw new ReloadAction();

	}, addValidate: ['acceptUpdateStatus'])
	->doDelete(fn($data)  => throw new RedirectAction(\structure\StructureUi::urlConnected('/account/').'&success=account\\Account::deleted'))
	->doUpdateCollectionProperties('doUpdateJournalCollection', ['journalCode'], function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_JOURNAL_CODE, [
			'journalCode' => $data->c->first()['journalCode'],
			'nAccount' => $data->c->count(),
		]);

		throw new ReloadAction();

	})
;

?>
