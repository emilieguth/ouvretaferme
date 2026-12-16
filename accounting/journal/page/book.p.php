<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, closed: 'book');

	$data->eStructure->validate('canAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Le livre des recettes n'a ni grand livre ni balance : sans partie double il n'y a rien à y
	// montrer. Le menu ne les propose plus, cette garde ferme l'accès direct par l'URL.
	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		throw new NotExistsAction();
	}

})
	->get('/@/journal/grand-livre', function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->eThirdParty = \thirdParty\ThirdPartyLib::getById(GET('thirdParty'));
		$data->filters = \journal\BookLib::readFilters($eFinancialYear, GET('accountLabel', '?string'), $data->eThirdParty, GET('lettering', '?string'), GET('date', '?string'));

		$data->date = $data->filters['date'] ?? \journal\BookLib::getStopDate($eFinancialYear, NULL);

		$data->search = new Search([
			'accountLabel' => $data->filters['accountLabel'] ?? '',
			'financialYear' => $eFinancialYear,
			'thirdParty' => $data->eThirdParty,
			'lettering' => $data->filters['lettering'] ?? NULL,
			'maxDate' => $data->date,
		]);

		$data->cOperation = \journal\BookLib::getOperations($data->search);
		$data->withLettering = \journal\BookLib::hasLetter($data->cOperation);
		$data->book = \journal\OperationLib::groupForBook($data->cOperation, $data->withLettering);
		$data->book['hasBalance'] = \journal\BookLib::hasBalance($data->search);
		$data->book = \journal\BookLib::paginate($data->book, GET('page', 'int'));
		$data->book = \journal\BookLib::prepareChunks($data->book);
		$data->book['widest'] = $data->book['confined'] ? \journal\BookLib::getWidest($data->book, $data->withLettering) : [];
		$data->book['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getRemainingByAccount(\loan\LoanLib::getSignedWithAccount(), $data->date) : [];
		$data->eStructure['eFinancialYear']['hasOperation'] = $data->cOperation->notEmpty();
		$data->cAccount = \account\AccountLib::deferred($data->eStructure, $eFinancialYear);

		$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($eFinancialYear, \financialYear\DocumentLib::BOOK);

		$data->isBookEmpty = ($data->cOperation->empty() and $data->filters === []);
		$data->canCreateOperation = ($eFinancialYear->acceptAdd() and new \journal\Operation()->canCreate());

		// La question de la revue manuelle d'où l'on vient, pour y revenir : une clé hors du
		// référentiel ne mène nulle part.
		$data->question = array_key_exists(GET('question'), \financialYear\ReviewLib::QUESTIONS) ? GET('question') : NULL;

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

		$data->filters = \journal\BookLib::readFilters($data->eFinancialYear, POST('accountLabel', '?string'), \thirdParty\ThirdPartyLib::getById(POST('thirdParty')), POST('lettering', '?string'), POST('date', '?string'));
		$data->query = POST('query', '?string') ?? '';

		$data->accountLabels = [];
		$data->cThirdParty = new Collection();

		if(mb_strlen(trim($data->query)) >= 3) {

			$labels = \account\AccountLib::getLabels($data->eStructure, $data->eFinancialYear);

			foreach(\journal\OperationLib::getAccountLabelsByFinancialYear($data->eFinancialYear) as $accountLabel) {
				$data->accountLabels[$accountLabel] = \account\AccountLib::findLabel($labels, $accountLabel);
			}

			$data->cThirdParty = \journal\OperationLib::getThirdPartiesByFinancialYear($data->eFinancialYear);

		}

		$data->dates = \journal\ThirdPartyBalanceLib::getSituationChoices($data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
