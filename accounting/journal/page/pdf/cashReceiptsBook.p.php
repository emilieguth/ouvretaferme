<?php
/**
 * Le PDF du livre des recettes, et celui des écritures de l'onglet Général (`general`), rendus par Puppeteer depuis
 * `CashReceiptsBookLib::generatePdf()`.
 *
 * node l'appelle sans la session du membre : l'exercice et les critères se lisent dans l'adresse signée, et
 * se relisent dans la base de la structure qu'elle désigne, que `StructureLib::load()` connecte avant la
 * closure. Rien ne se décide ici que l'écran ne décide pas.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$data->eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear'));

		if($data->eFinancialYear->isCashReceipts() === FALSE) {
			throw new NotExistsAction();
		}

		[, $data->filters] = \journal\JournalUi::readOmniboxQuery($_GET);

		$search = \journal\CashReceiptsBookLib::buildSearch($data->eFinancialYear, $data->filters, GET('margin', 'float', 1));

		$data->eThirdParty = $search->get('thirdParty');

		// Le PDF imprime les bornes que la recherche applique, marge comprise, et non le montant tapé
		$data->amountRange = $search->has('amountMin') ? [$search->get('amountMin'), $search->get('amountMax')] : [];
		$data->hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $data->eFinancialYear);

		$data->book = \journal\CashReceiptsBookLib::getBookByFinancialYear($data->eFinancialYear, $search);
		$data->summary = \journal\CashReceiptsBookLib::summarizeBook($data->book, $data->hasVat);

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	->remote('general', 'accounting', function($data) {

		$data->eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear'));

		[, $filters] = \journal\JournalUi::readOmniboxQuery($_GET);

		$data->filters = array_diff_key($filters, array_flip(\journal\CashReceiptsBookLib::SEARCH_ONLY));

		if(\journal\CashReceiptsBookLib::acceptGeneral($data->eFinancialYear, isset($data->filters['unbalanced'])) === FALSE) {
			throw new NotExistsAction();
		}

		$search = \journal\CashReceiptsBookLib::buildGeneralSearch($data->eFinancialYear, $data->filters, GET('margin', 'float', 1));

		$data->eThirdParty = $search->get('thirdParty');
		$data->eCashflow = $search->get('cashflow');
		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE);

		// Le PDF imprime les bornes que la recherche applique, marge comprise, et non le montant tapé
		$data->amountRange = $search->has('amountMin') ? [$search->get('amountMin'), $search->get('amountMax')] : [];

		$data->cOperation = \journal\CashReceiptsBookLib::getGeneral($data->eFinancialYear, $search);
		$data->accounts = \journal\CashReceiptsBookLib::getGeneralAccounts($data->eStructure, $data->eFinancialYear, $data->cOperation);

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
