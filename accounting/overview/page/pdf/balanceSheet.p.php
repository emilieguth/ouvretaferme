<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->type = GET('type');
		if(in_array($data->type, [\financialYear\DocumentLib::CLOSING_PROVISIONAL, \financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED, \financialYear\DocumentLib::CLOSING, \financialYear\DocumentLib::CLOSING_DETAILED]) === FALSE) {
			throw new VoidAction();
		}

		$eFinancialYear = $data->eStructure['eFinancialYear'];
		$isDetailed = in_array($data->type, [\financialYear\DocumentLib::OPENING_DETAILED, \financialYear\DocumentLib::CLOSING_DETAILED], TRUE);

		[
			'balanceSheetData' => $data->balanceSheetData,
			'totals' => $data->totals,
			'eFinancialYearComparison' => $eFinancialYearPrevious,
			'model' => $data->model,
			'sheet' => $data->sheet,
		] = \overview\BalanceSheetModelLib::getSheet(
			$eFinancialYear,
			\financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear),
			$data->type,
			$isDetailed
		);

		$data->balanceSheetGroups = \overview\BalanceSheetLib::getGroups($data->balanceSheetData);

		$data->cAccount = \account\AccountLib::askByClasses(\overview\BalanceSheetLib::getAccountClasses($data->balanceSheetData));

		$data->isDetailed = $isDetailed;
		$data->eFinancialYearPrevious = $eFinancialYearPrevious;

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eStructure['eFinancialYear']);

		throw new ViewAction($data);

	});
?>
