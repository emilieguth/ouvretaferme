<?php
/**
 * Le PDF des comptes de tiers (lot C de l'étude de l'engagement), rendu par Puppeteer depuis
 * `overview\PdfLib::generateDocument()` : la lecture ouverte à l'écran, son côté et ce que la recherche
 * a posé voyagent dans l'adresse. Un tiers désigné imprime son grand livre.
 */
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$data->eFinancialYearSelected = \financialYear\FinancialYearLib::getById(GET('financialYear'))->validate();

		$eFinancialYear = $data->eFinancialYearSelected;

		if($eFinancialYear->acceptThirdPartyBalance() === FALSE) {
			throw new NotExistsAction();
		}

		$data->side = GET('side', [\journal\ThirdPartyBalanceLib::CUSTOMER, \journal\ThirdPartyBalanceLib::SUPPLIER], \journal\ThirdPartyBalanceLib::CUSTOMER);
		$data->view = GET('view', [\journal\ThirdPartyBalanceLib::VIEW_BALANCE, \journal\ThirdPartyBalanceLib::VIEW_AGED, \journal\ThirdPartyBalanceLib::VIEW_BOOK], \journal\ThirdPartyBalanceLib::VIEW_BALANCE);
		$data->date = \journal\ThirdPartyBalanceLib::getSituationDate($eFinancialYear, GET('date', '?string'));
		$data->withLettered = GET('lettered', 'bool');

		$data->rowsAll = \journal\ThirdPartyBalanceLib::getByFinancialYear($eFinancialYear, $data->side, $data->date, $data->view === \journal\ThirdPartyBalanceLib::VIEW_AGED);

		$key = GET('thirdParty', '?string');

		$data->row = ($key !== NULL and array_key_exists($key, $data->rowsAll)) ? $data->rowsAll[$key] : [];
		$data->rows = [];
		$data->books = [];

		if($data->row !== []) {

			$data->view = \journal\ThirdPartyBalanceLib::VIEW_BOOK;
			$data->books = [$key => \journal\ThirdPartyBalanceLib::getOperations($eFinancialYear, $data->side, $data->row, $data->date, $data->withLettered)];

		} else if($data->view === \journal\ThirdPartyBalanceLib::VIEW_BOOK) {

			$data->books = \journal\ThirdPartyBalanceLib::getBooks($eFinancialYear, $data->side, $data->rowsAll, $data->date, $data->withLettered);

		} else {

			$withSettled = (\journal\ThirdPartyBalanceLib::acceptSettled($data->view) and GET('settled', 'bool'));

			$data->rows = \journal\ThirdPartyBalanceLib::applyFilters($data->rowsAll, $withSettled);
			$data->totals = \journal\ThirdPartyBalanceLib::getTotals($data->rows);

		}

		if($data->view === \journal\ThirdPartyBalanceLib::VIEW_BOOK) {
			$data->books = array_filter($data->books, fn(array $book) => $book['count'] > 0);
			$data->totals = \journal\ThirdPartyBalanceLib::getBooksTotals($data->side, $data->books);
		}

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYearSelected);

		throw new ViewAction($data);

	});
?>
