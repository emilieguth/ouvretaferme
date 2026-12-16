<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		[
			'values' => $data->values,
			'eFinancialYearComparison' => $data->eFinancialYearComparison,
		] = \overview\SigLib::computeByFinancialYear($data->eFinancialYear, \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear));

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	});
?>
