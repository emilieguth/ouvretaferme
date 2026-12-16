<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		// Un exercice rouvert n'a plus de dossier (R3)
		if($data->eFinancialYear->acceptManagementFile() === FALSE) {
			throw new NotExistsAction();
		}

		$data->managementFilePages = \overview\ManagementFileLib::getPages($data->eFinancialYear);
		$data->managementFile = \overview\ManagementFileLib::computePages($data->eStructure, $data->eFinancialYear, $data->managementFilePages, GET('loans', 'bool', FALSE));

		// Le dossier allégé du livre des recettes n'a pas d'annexe (R50)
		$data->hasAnnexes = ($data->eFinancialYear->isCashReceipts() === FALSE);

		if($data->hasAnnexes) {

			$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);

			[
				'balanceSheetData' => $data->balanceSheetData,
				'totals' => $data->balanceSheetTotals,
				'eFinancialYearComparison' => $data->eFinancialYearComparisonBalanceSheet,
				'model' => $data->balanceSheetModel,
				'sheet' => $data->balanceSheet,
			] = \overview\BalanceSheetModelLib::getSheet($data->eFinancialYear, $eFinancialYearPrevious, \financialYear\DocumentLib::CLOSING, FALSE);

			$data->balanceSheetGroups = \overview\BalanceSheetLib::getGroups($data->balanceSheetData);
			$data->cAccountBalanceSheet = \account\AccountLib::askByClasses(\overview\BalanceSheetLib::getAccountClasses($data->balanceSheetData));

			$data->resultData = \overview\IncomeStatementLib::getResultOperationsByFinancialYear(
				eFinancialYear: $data->eFinancialYear,
				isDetailed: FALSE,
				eFinancialYearComparison: $eFinancialYearPrevious
			);

			$data->eFinancialYearComparisonIncomeStatement = \overview\IncomeStatementLib::getComparison($data->resultData, $eFinancialYearPrevious);
			$data->cAccountIncomeStatement = \account\AccountLib::askByClasses(\overview\IncomeStatementLib::getAccountClasses($data->resultData));

			[
				'values' => $data->sigValues,
				'eFinancialYearComparison' => $data->eFinancialYearComparisonSig,
			] = \overview\SigLib::computeByFinancialYear($data->eFinancialYear, $eFinancialYearPrevious);

			$data->assetAnnexes = \overview\ManagementFileLib::getAssetAnnexes($data->eFinancialYear);

		}

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
