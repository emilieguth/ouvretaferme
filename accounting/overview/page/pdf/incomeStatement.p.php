<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->type = GET('type');
		if(in_array($data->type, [\financialYear\DocumentLib::INCOME_STATEMENT, \financialYear\DocumentLib::INCOME_STATEMENT_DETAILED]) === FALSE) {
			throw new VoidAction();
		}
		$data->eFinancialYear = $data->eStructure['eFinancialYear'];
		$data->eFinancialYearComparison = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);

		$data->resultData = \overview\IncomeStatementLib::getResultOperationsByFinancialYear(
			eFinancialYear: $data->eFinancialYear,
			isDetailed: $data->type === \financialYear\DocumentLib::INCOME_STATEMENT_DETAILED,
			eFinancialYearComparison: $data->eFinancialYearComparison
		);

		$data->eFinancialYearComparison = \overview\IncomeStatementLib::getComparison($data->resultData, $data->eFinancialYearComparison);
		$data->cAccount = \account\AccountLib::askByClasses(\overview\IncomeStatementLib::getAccountClasses($data->resultData));

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
