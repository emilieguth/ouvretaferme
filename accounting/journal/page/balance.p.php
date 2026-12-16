<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, closed: 'balance');

	$data->eStructure->validate('canAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Le livre des recettes n'a ni grand livre ni balance : sans partie double il n'y a rien à y
	// montrer. Le menu ne les propose plus, cette garde ferme l'accès direct par l'URL.
	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		throw new NotExistsAction();
	}

	$search = new Search([
		'startDate' => GET('startDate'),
		'endDate' => GET('endDate'),
		'precision' => GET('precision'),
		'summary' => GET('summary'),
		'proof' => GET('proof'),
		'accountLabel' => GET('accountLabel'),
	], GET('sort'));

	$data->hasProof = $data->eStructure->canProof();

	// Sans justificatifs, le critère ne montrerait rien : il ne se pose pas en jeton.
	if($data->hasProof === FALSE) {
		$search->set('proof', '');
	}

	$data->search = clone $search;

})
	->get('/@/journal/balance', function($data) {

		$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eStructure['eFinancialYear']);
		$hasPrevious = $data->eFinancialYearPrevious->notEmpty();

		// Comparaison des mêmes périodes entre année N et année N-1 => Vérifications et calculs
		$searchCurrent = clone $data->search;
		$searchPrevious = clone $data->search;

		if($data->search->get('startDate') !== '') {

			$startDate = $data->search->get('startDate');

			if($startDate >= $data->eStructure['eFinancialYear']['startDate'] and $startDate <= $data->eStructure['eFinancialYear']['endDate']) {

				$searchPrevious->set('startDate', date('Y-m-d', strtotime($startDate.' - 1 YEAR')));

			} else if($hasPrevious and $startDate >= $data->eFinancialYearPrevious['startDate'] and $startDate <= $data->eFinancialYearPrevious['endDate']) {

				$searchCurrent->set('startDate', date('Y-m-d', strtotime($startDate.' + 1 YEAR')));

			} else {

				$searchCurrent->set('startDate', '');
				$searchPrevious->set('startDate', '');
				$data->search->set('startDate', '');

			}
		}

		if($data->search->get('endDate') !== '') {

			$endDate = $data->search->get('endDate');

			if($endDate >= $data->eStructure['eFinancialYear']['startDate'] and $endDate <= $data->eStructure['eFinancialYear']['endDate']) {

				$searchPrevious->set('endDate', date('Y-m-d', strtotime($endDate.' - 1 YEAR')));

			} else if($hasPrevious and $endDate >= $data->eFinancialYearPrevious['startDate'] and $endDate <= $data->eFinancialYearPrevious['endDate']) {

				$searchCurrent->set('endDate', date('Y-m-d', strtotime($endDate.' + 1 YEAR')));

			} else {

				$searchCurrent->set('endDate', '');
				$searchPrevious->set('endDate', '');
				$data->search->set('endDate', '');

			}
		}

		$data->filters = \journal\TrialBalanceLib::getFilters($data->search);

		$data->trialBalanceData = \journal\TrialBalanceLib::extractByAccounts($searchCurrent, $data->eStructure['eFinancialYear']);

		// Le non justifié ne se calcule que sur demande. Le menu d'un compte garde son entrée
		// « sans justificatif », qui ne demande que de savoir si le compte est contrôlé.
		$data->showProof = ($data->hasProof and $data->search->get('proof') === '1');

		if($data->showProof) {
			$data->trialBalanceData = \journal\TrialBalanceLib::fillWithoutProof($data->trialBalanceData, $searchCurrent, $data->eStructure['eFinancialYear'], $data->eStructure->conf(\account\Configuration::class));
			$data->nonJustified = round(array_sum(array_column($data->trialBalanceData, 'nonJustified')), 2);
		} else {
			if($data->hasProof) {
				$data->trialBalanceData = \journal\TrialBalanceLib::fillControlled($data->trialBalanceData);
			}
			$data->nonJustified = 0.0;
		}

		// Le bouton PDF la transmet pour que le document sorte au même grain que l'écran.
		$data->precision = \journal\TrialBalanceLib::getPrecision($searchCurrent);

		$data->eStructure['eFinancialYear']['hasOperation'] = empty($data->trialBalanceData) === FALSE;
		$data->searches = ['current' => $searchCurrent];

		if($hasPrevious) {

			$data->trialBalancePreviousData = \journal\TrialBalanceLib::extractByAccounts($searchPrevious, $data->eFinancialYearPrevious);
			$data->searches['previous'] = $searchPrevious;

		} else {

			$data->trialBalancePreviousData = [];

		}

		if($data->precision === \journal\TrialBalanceLib::getPrecisionDetailed()) {
			$data->document = \financialYear\DocumentLib::BALANCE_DETAILED;
		} else {
			$data->document = \financialYear\DocumentLib::BALANCE;
		}
		$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($data->eStructure['eFinancialYear'], $data->document);

		$data->isBalanceEmpty = (count($data->trialBalanceData) === 0 and $data->search->empty());
		$data->isBalanceSearchEmpty = (count($data->trialBalanceData) === 0 and $data->isBalanceEmpty === FALSE);
		$data->canCreateOperation = ($data->eStructure['eFinancialYear']->acceptAdd() and new \journal\Operation()->canCreate());
		$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

		throw new ViewAction($data);

	})
	->post('query', function($data) {

		\user\ConnectionLib::checkLogged();

		// L'exercice vient de la boîte et non de la vue du membre, qui porte le dernier exercice
		// ouvert. Un exercice qui n'est pas celui de la structure n'est pas dans sa base.
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$financialYear = POST('financialYear', 'int');

		$data->eFinancialYear = $cFinancialYear->offsetExists($financialYear)
			? $cFinancialYear[$financialYear]
			: $data->eStructure['eFinancialYear'];

		$data->filters = \journal\TrialBalanceLib::getFilters(new Search([
			'startDate' => POST('startDate'),
			'endDate' => POST('endDate'),
			'precision' => POST('precision'),
			'summary' => POST('summary'),
			'proof' => $data->hasProof ? POST('proof') : '',
			'accountLabel' => POST('accountLabel'),
		]));
		$data->query = POST('query', '?string') ?? '';

		$data->accountLabels = [];

		if(mb_strlen(trim($data->query)) >= 3) {

			$labels = \account\AccountLib::getLabels($data->eStructure, $data->eFinancialYear);

			foreach(\journal\OperationLib::getAccountLabelsByFinancialYear($data->eFinancialYear) as $accountLabel) {
				$data->accountLabels[$accountLabel] = \account\AccountLib::findLabel($labels, $accountLabel);
			}

		}

		throw new ViewAction($data);

	});
