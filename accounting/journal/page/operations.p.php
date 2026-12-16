<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, closed: 'journal');

	$data->eStructure->validate('canAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	$data->cJournalCode = \journal\JournalCodeLib::deferred();
	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		// Au livre des recettes, les onglets sont les sections du livre, qui rangent une écriture par son compte et
		// non par son journal : aucun journal n'y a d'onglet.
		$data->cJournalCode = new Collection();
	}

})
	->get(['/@/journal/livre-journal', '/journal/livre-journal'], function($data) {

		\user\ConnectionLib::checkLogged();

		// Check if we should validate operations
		$data->lastValidation = NULL;
		if($data->eStructure['eFinancialYear']->isClosed() === FALSE) {

			$eOperationLastValidated = \journal\Operation::model()
				->select('date')
				->whereFinancialYear($data->eStructure['eFinancialYear'])
				->whereNumber('!=', NULL)
				->sort(['date' => SORT_DESC])
				->get();

			if($eOperationLastValidated->notEmpty()) {
				$data->lastValidation = $eOperationLastValidated['date'];
			}
		}

		[$data->omniboxContext, $data->omniboxFilters] = \journal\JournalUi::readOmniboxQuery($_GET);

		if($data->eStructure->canProof() === FALSE) {
			unset($data->omniboxFilters['withoutProof']);
		}

		// Les trois critères qui désignent un élément se lisent dans les filtres normalisés et non
		// dans la requête brute : `(int)` d'un tableau vaut 1 en PHP, donc `?thirdParty[]=42` filtrait
		// sur le tiers d'identifiant 1, sans que rien ne le dise ni ne permette de l'annuler.
		$data->eCashflow = \bank\CashflowLib::getById($data->omniboxFilters['cashflow'] ?? NULL);
		$data->eThirdParty = \thirdParty\ThirdPartyLib::getById($data->omniboxFilters['thirdParty'] ?? NULL);

		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE);

		$ePaymentMethod = $data->cPaymentMethod->offsetExists($data->omniboxFilters['paymentMethod'] ?? '')
			? $data->cPaymentMethod[$data->omniboxFilters['paymentMethod']]
			: new \payment\Method();

		$search = new Search(
			[
				'date' => \journal\Operation::GET('date', 'date'),
				'accountLabel' => GET('accountLabel'),
				'description' => GET('description'),
				'type' => GET('type'),
				'document' => GET('document'),
				'thirdParty' => $data->eThirdParty,
				'paymentMethod' => $ePaymentMethod,
				'cashflow' => $data->eCashflow,
				'hasDocument' => GET('hasDocument', '?int'),
				'withoutProof' => isset($data->omniboxFilters['withoutProof']),
				'needsAsset' => GET('needsAsset', '?int'),
				'vatRate' => GET('vatRate', '?bool'),
				'periodStart' => \journal\Operation::GET('periodStart', 'date'),
				'periodEnd' => \journal\Operation::GET('periodEnd', 'date'),
				'minDate' => \journal\Operation::GET('periodStart', 'date'),
				'maxDate' => \journal\Operation::GET('periodEnd', 'date'),
				'hash' => GET('hash'),
				'amount' => GET('amount'),
				'rate' => $data->omniboxFilters['rate'] ?? NULL,
				'margin' => GET('margin'),
				'financialYear' => get_exists('financialYearReset') ? GET('financialYearReset', 'financialYear\FinancialYear') : $data->eStructure['eFinancialYear'],
			],
		);

		if(
			$search->get('periodStart') === NULL and
			$search->get('periodEnd') === NULL and
			$search->get('financialYear') !== NULL and
			$search->get('financialYear')->notEmpty() and
			$search->get('financialYear')->isClosed() === FALSE and
			empty(GET('sort'))
		) {
			$search->sort('date-');
		} else {
			$search->sort(GET('sort', default: 'date'));
		}

		if(get_exists('amount')) {
			$search->set('amountMin', abs(GET('amount', 'float')) - abs(GET('margin', 'float', 1)));
			$search->set('amountMax', abs(GET('amount', 'float')) + abs(GET('margin', 'float', 1)));
		}

		$data->unbalanced = GET('unbalanced', 'bool');

		$search->set('cashflowFilter', GET('cashflowFilter', '?bool'));

		$data->search = clone $search;

		$data->eOperationRequested = new \journal\Operation();

		if(GET('operation')) {

			$data->eOperationRequested = \journal\OperationLib::getById(GET('operation'));

			if($data->eOperationRequested->notEmpty()) {
				$data->eStructure['eFinancialYear'] = $data->eOperationRequested['financialYear'];
			}

		}

		// Les journaux de vente et d'achat se visent aussi par leur code, que porte un lien écrit hors de
		// la structure (une leçon de formation) : l'id d'un journal est propre à chaque base.
		$journalCodeRequested = GET('journalCode');

		$data->bookSection = \journal\CashReceiptsBookLib::readSection($data->eStructure['eFinancialYear'], $journalCodeRequested, $data->unbalanced);

		$data->criteriaExcluded = \journal\CashReceiptsBookLib::getSearchExcluded($data->eStructure['eFinancialYear'], $journalCodeRequested, $data->unbalanced);

		// Ni jeton ni lien ne portent un critère que l'onglet n'applique pas
		foreach($data->criteriaExcluded as $criterion) {
			unset($data->omniboxFilters[$criterion]);
			$data->search->set($criterion, NULL);
		}

		if($data->bookSection !== NULL) {
			$journalCodeRequested = $data->bookSection;
			$data->eCashflow = new \bank\Cashflow();
		}

		if(in_array($journalCodeRequested, [\journal\JournalSetting::JOURNAL_CODE_SELL, \journal\JournalSetting::JOURNAL_CODE_BUY], TRUE)) {
			$cJournalCodeRequested = $data->cJournalCode->find(fn(\journal\JournalCode $eJournalCode) => $eJournalCode['code'] === $journalCodeRequested);
			$journalCodeRequested = $cJournalCodeRequested->empty() ? '' : (string)$cJournalCodeRequested->first()['id'];
		}

		if($data->eOperationRequested->notEmpty() and !GET('code')) {

			$journalCode = NULL;
			$code = NULL;

		} else {

			$journalCode = $journalCodeRequested;

			if(in_array($journalCode, $data->cJournalCode->getIds()) === FALSE and $journalCode !== '-1') {
				$journalCode = NULL;
			}

			$code = $journalCodeRequested;
			if(in_array($code, ['vat-buy', 'vat-sell', \journal\JournalSetting::JOURNAL_CODE_BANK]) === FALSE) {
				$code = NULL;
			}

		}

		$search->set('journalCode', $journalCode);
		if($journalCode === '-1') {
			$data->search->set('journalCode', $journalCode);
		}

		$data->cOperation = new Collection();
		$data->nOperationSearch = 0;
		$data->operationsVat = ['buy' => new Collection(), 'sell' => new Collection()];
		$data->page = GET('page', 'int');

		if($search->get('financialYear')->notEmpty()) {
			if($search->get('financialYear')['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING) {
				$data->nUnbalanced = \journal\OperationLib::countUnbalanced($search->get('financialYear'));
			} else {
				$data->nUnbalanced = 0;
			}
		} else {
			$data->nUnbalanced = 0;
		}
		$data->nPage = 1;
		$data->book = [];
		$data->bookSummary = [];
		$data->bookSearched = FALSE;

		// Check if Vat was once activated for this financialYear
		$hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $search->get('financialYear'));

		if($data->unbalanced === TRUE) {

			[$data->cOperation, $data->nOperationSearch] = \journal\OperationLib::getUnbalanced(search: $search);
			$data->page = 0;

		} elseif($data->bookSection !== NULL) {

			// Le livre se lit d'un seul tenant, sans pages : ses totaux portent sur toute la période. Il est
			// borné à l'exercice affiché, celui dont readSection() a lu le régime.
			$eFinancialYearBook = $data->eStructure['eFinancialYear'];

			$data->book = \journal\CashReceiptsBookLib::getBookByFinancialYear(
				$eFinancialYearBook,
				\journal\CashReceiptsBookLib::buildSearch($eFinancialYearBook, $data->omniboxFilters, GET('margin', 'float', 1)),
				withActions: TRUE
			);

			$data->bookSummary = \journal\CashReceiptsBookLib::summarizeBook($data->book, $hasVat);
			$data->bookSearched = ($data->omniboxFilters !== []);
			$data->nOperationSearch = $data->book[$data->bookSection]['total']['count'];

		} elseif($code === \journal\JournalSetting::JOURNAL_CODE_BANK) {

			[$data->cOperation, $data->nOperationSearch, $data->nPage] = \journal\OperationLib::getAllForBankJournal(search: $search, page: $data->page);

		} elseif(in_array($journalCode, $data->cJournalCode->getIds()) or $code === NULL or $journalCode === -1) {

			[$data->cOperation, $data->nOperationSearch, $data->nPage] = \journal\OperationLib::getAllForJournal(search: $search, page: $data->page);

		} elseif(mb_substr($code, 0, 3) === 'vat') {

			// Journaux de TVA
			if($hasVat) {

				$data->operationsVat = [
					'buy' => \journal\OperationLib::getAllForVatJournal('buy', $search),
					'sell' => \journal\OperationLib::getAllForVatJournal('sell', $search),
				];

			}

			// Un journal de TVA est indexé par compte puis par mois : le nombre d'écritures qu'il
			// retient est la somme de ses feuilles, et c'est celui de l'onglet affiché, pas des deux.
			foreach($data->operationsVat[mb_substr($code, 4)] as $cOperationVatByMonth) {
				foreach($cOperationVatByMonth as $cOperationVat) {
					$data->nOperationSearch += $cOperationVat->count();
				}
			}

		}

		// Au livre des recettes, la contrepartie de trésorerie des journaux d'achat et de vente ne
		// répète que le montant déjà porté par la ligne de produit ou de charge.
		$data->cOperation = \journal\OperationLib::withoutTreasuryLines($data->cOperation, $data->eStructure['eFinancialYear']);

		// Le retrait ci-dessus ne travaille que sur la page chargée, alors que le décompte affiché
		// porte sur tout l'exercice : sans ce rattrapage, la recherche de l'onglet Général annonce des
		// écritures qu'il ne montre sur aucune page. Les sections du livre ne lisent pas la trésorerie.
		// Le décompte dit enfin les écritures saisies et non les lignes : la TVA d'une recette ou d'une dépense
		// s'affiche sous elle sans compter comme une écriture de plus.
		if($data->eStructure['eFinancialYear']->isCashReceipts() and $data->bookSection === NULL) {
			$data->nOperationSearch -= \journal\OperationLib::countTreasuryLines($search) + \journal\OperationLib::countLinkedLines($search);
		}

		// Le journal affiche une case à cocher par groupe d'écritures : ses lignes doivent se suivre.
		$data->cOperation = \journal\OperationLib::groupByHash($data->cOperation);

		if($data->eStructure->canProof()) {
			\proof\OperationLib::fillOperations($data->cOperation);
		}

		$data->hasVat = $hasVat;
		$data->cAccount = \account\AccountLib::deferred($data->eStructure, $data->eStructure['eFinancialYear']);

		$data->selectedJournalCode = $journalCodeRequested;

		if(
			in_array($data->selectedJournalCode, $data->cJournalCode->getIds()) === FALSE and
			(
				$data->eStructure['eFinancialYear']->isCashReceipts() or in_array($data->selectedJournalCode, ['vat-buy', 'vat-sell', \journal\JournalSetting::JOURNAL_CODE_BANK]) === FALSE
			)
		) {
			$data->selectedJournalCode = $data->bookSection;
		}

		$vatSide = match($data->selectedJournalCode) {
			'vat-buy' => 'buy',
			'vat-sell' => 'sell',
			default => NULL,
		};

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->canCreateOperation = (
			$eFinancialYear->notEmpty() and
			GET('financialYear') !== '0' and // Tous les exercices confondus
			get_exists('cashflow') === FALSE and
			$eFinancialYear->acceptAdd() and
			new \journal\Operation()->canCreate()
		);

		// Une section du livre vide le dit dans son onglet, sous la synthèse de la période
		if($data->unbalanced or $data->bookSection !== NULL) {
			$data->isJournalEmpty = FALSE;
		} else if($vatSide !== NULL) {
			$data->isJournalEmpty = ($data->operationsVat[$vatSide]->empty() and \journal\OperationLib::isEmptySearch($data->search));
		} else {
			$data->isJournalEmpty = ($data->cOperation->empty() and \journal\OperationLib::isEmptySearch($data->search));
		}

		// La recherche fouille l'exercice de la recherche, qui suit `financialYearReset`, et non celui
		// de la vue. Une liste affichée prouve déjà qu'il porte des écritures : l'exercice n'est
		// compté que lorsque rien ne s'affiche sans aucun filtre. Tous exercices confondus, la
		// recherche fouille au-delà de l'exercice compté et reste donc toujours offerte.
		$eFinancialYearSearch = $search->get('financialYear');

		$data->isFinancialYearEmpty = (
			$data->isJournalEmpty and
			GET('financialYear') !== '0' and
			$eFinancialYearSearch->notEmpty() and
			\journal\OperationLib::countByFinancialYear($eFinancialYearSearch) === 0
		);

		// Au livre des recettes, l'onglet Général télécharge ses écritures avec leurs comptes, sur l'exercice de la vue
		// et sous les critères de l'omnibox : pas quand un lien montre un autre exercice, tous à la fois, ou une date
		$data->canDownloadGeneral = (
			$data->bookSection === NULL and
			$data->isFinancialYearEmpty === FALSE and
			GET('financialYear') !== '0' and
			get_exists('financialYearReset') === FALSE and
			get_exists('date') === FALSE and // Un filtre sans jeton, que le téléchargement ne reprend pas
			\journal\CashReceiptsBookLib::acceptGeneral($data->eStructure['eFinancialYear'], $data->unbalanced)
		);

		// L'onglet vide d'un journal porte lui-même le geste de création, que l'en-tête ne répète
		// pas. Celui d'un journal de TVA n'en a pas : ses lignes naissent des autres journaux.
		$data->canCreateOperationInHeader = (
			$data->canCreateOperation and
			($data->isJournalEmpty === FALSE or $vatSide !== NULL)
		);

		// Le geste de l'en-tête se répète sous une liste affichée, lue comme la vue la lit : un onglet
		// vide ou une recherche sans résultat n'a pas de bas de liste où le poser.
		if($data->bookSection !== NULL) {
			$isListShown = $data->book[$data->bookSection]['cOperation']->notEmpty();
		} else if($vatSide !== NULL) {
			$isListShown = $data->operationsVat[$vatSide]->notEmpty();
		} else {
			$isListShown = $data->cOperation->notEmpty();
		}

		$data->canCreateOperationAtEnd = ($data->canCreateOperationInHeader and $isListShown);

		$data->cBankAccountUnnumbered = ($data->eStructure->canManageAccounting() and \bank\BankAccountLib::acceptAccountNumber()) ?
			\bank\BankAccountLib::getWithoutAccountNumber() :
			new \Collection();

		$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

		// Ouverte depuis le rapprochement manuel d'un justificatif, la page ramène à sa fiche
		$data->eProofOrigin = \proof\CandidateLib::getProofOrigin();

		throw new ViewAction($data);
	})
	/**
	 * Ce que la recherche propose, calculé à chaque frappe. Les comptes et les tiers sont relevés
	 * sur l'exercice, et non sur le plan ni sur l'annuaire : une suggestion doit rendre quelque
	 * chose.
	 */
	->post('query', function($data) {

		\user\ConnectionLib::checkLogged();

		[$data->omniboxContext, $data->omniboxFilters] = \journal\JournalUi::readOmniboxQuery($_POST);

		// L'exercice vient de la boîte et non de la vue du membre : cette requête n'a pas de chemin
		// d'où le déduire, et la vue porte le dernier exercice ouvert, qui n'est pas forcément celui
		// de l'écran d'où l'on tape. Le multi-tenant borne la recherche à la base de la structure,
		// un exercice qui n'est pas le sien n'y est donc pas.
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$financialYear = POST('financialYear', 'int');

		$data->eFinancialYear = $cFinancialYear->offsetExists($financialYear)
			? $cFinancialYear[$financialYear]
			: $data->eStructure['eFinancialYear'];

		$data->query = POST('query', '?string') ?? '';

		$data->criteriaExcluded = \journal\CashReceiptsBookLib::getSearchExcluded(
			$data->eFinancialYear,
			$data->omniboxContext['journalCode'] ?? NULL,
			isset($data->omniboxFilters['unbalanced'])
		);

		$data->accountLabels = [];
		$data->cThirdParty = new \Collection();

		// Les comptes et les tiers ne se relèvent qu'à partir de trois caractères : ce sont deux
		// agrégations sur toute la table, et à champ vide le déroulant les tronque à huit entrées par
		// famille. Sur la plus grosse base de dev, 355 comptes voyageaient pour en montrer huit.
		if(mb_strlen(trim($data->query)) >= 3) {

			$labels = \account\AccountLib::getLabels($data->eStructure, $data->eFinancialYear);

			foreach(\journal\OperationLib::getAccountLabelsByFinancialYear($data->eFinancialYear) as $accountLabel) {
				$data->accountLabels[$accountLabel] = \account\AccountLib::findLabel($labels, $accountLabel);
			}

			$data->cThirdParty = \journal\OperationLib::getThirdPartiesByFinancialYear($data->eFinancialYear);

		}

		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE);

		$data->nUnbalanced = ($data->eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING)
			? \journal\OperationLib::countUnbalanced($data->eFinancialYear)
			: 0;

		if($data->eFinancialYear->notEmpty()) {
			$data->eFinancialYear['hasVat'] = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $data->eFinancialYear);
		}

		throw new ViewAction($data);

	})
	->get('attach', function($data) {

		// L'ouverture de la page ne pèse que la lecture, et le rapprochement est une écriture
		$data->eStructure->validate('canManageAccounting');

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'accounting-operation-attach');

		$data->cOperation = \journal\OperationLib::getOperationsForAttach(GET('ids', 'array'));

		if($data->cOperation->contains(fn(\journal\Operation $eOperation) => $eOperation->acceptCashflowLinkEdit() === FALSE)) {
			throw new NotExpectedAction('Attach is closed on an accrual financial year');
		}

		if($data->cOperation->empty()) {
			throw new NotExistsAction();
		}

		// Le groupe complet est affiché pour que son solde, qui est le montant restant à rattacher, soit lisible.
		$data->cOperationHash = \journal\OperationLib::getByHashes(array_unique($data->cOperation->getColumn('hash')));

		$data->amountLeft = \journal\OperationLib::getAmountLeftToAttach($data->cOperation);
		$data->eFinancialYear = $data->cOperation->first()['financialYear'];

		$data->query = '';
		$data->cCashflow = \bank\CashflowLib::getForAttachQuery($data->query, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	->post('queryCashflowForAttach', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$data->cOperation = \journal\OperationLib::getOperationsForAttach(POST('operations', 'array'));

		if($data->cOperation->empty()) {
			throw new NotExistsAction();
		}

		$data->amountLeft = \journal\OperationLib::getAmountLeftToAttach($data->cOperation);
		$data->eFinancialYear = $data->cOperation->first()['financialYear'];

		$data->query = POST('query');
		$data->selectedCashflowIds = array_map(intval(...), POST('cashflow', 'array', []));
		$data->cCashflow = \bank\CashflowLib::getForAttachQuery($data->query, $data->eFinancialYear, $data->selectedCashflowIds);

		throw new ViewAction($data);

	})
	->post('doAttach', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		$cCashflow = \bank\CashflowLib::getByIds(POST('cashflow', 'array', []),
			\bank\Cashflow::getSelection() +
			[
				'import' => \bank\Import::getSelection() +
					['account' => \bank\BankAccount::getSelection()]
			],
			sort: ['date' => SORT_ASC]
		);

		if($cCashflow->empty()) {
			\journal\Operation::fail('cashflowRequiredForAttach', wrapper: 'cashflow');
		}

		if(post_exists('operations') === FALSE) {
			\journal\Operation::fail('operationsRequiredForAttach');
		}

		$eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty'));

		if($eThirdParty->empty()) {
			\journal\Operation::fail('thirdPartyRequiredForAttach', wrapper: 'third-party');
		}

		// Lues une fois pour juger tout le geste ; le rattachement les relit ensuite à chaque opération bancaire
		$cOperationGroup = \journal\OperationLib::getGroupsForAttach(POST('operations', 'array'));

		if($cOperationGroup->contains(fn(\journal\Operation $eOperation) => $eOperation['financialYear']->acceptAdd() === FALSE)) {
			\bank\Cashflow::fail('operationsClosedForAttach');
		}

		\journal\OperationLib::validateAttachBankAccount($cCashflow, $cOperationGroup);
		\journal\OperationLib::validateAttach($cCashflow, $cOperationGroup);

		$fw->validate();

		\bank\CashflowLib::attachOperations($cCashflow, POST('operations', 'array'), $eThirdParty);

		throw new ReloadAction('journal', $cCashflow->count() > 1 ? 'Operation::attachedMultiple' : 'Operation::attached');

	})
;
?>
