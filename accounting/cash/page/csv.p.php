<?php
new Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
})
	->get('exportCashes', function($data) {

		$eStructure = \structure\Structure::getConnected();
		$eStructure->validate('canPersonalData');

		$year = GET('year', 'int');

		$export = \cash\CsvLib::getExport($year.'-01-01', $year.'-12-31', \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($year.'-01-01')->isCashReceipts());

		throw new CsvAction($export, 'cash-'.$year.'.csv');

	});
