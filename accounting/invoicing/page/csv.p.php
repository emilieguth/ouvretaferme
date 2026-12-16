<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->get('exportInvoicings', function($data) {

		$data->eStructure->validate('canPersonalData');

		$year = GET('year', 'int');

		[$export, $vatRates] = \invoicing\InvoicingLib::getExport($year);
		array_unshift($export, new \invoicing\InvoicingUi()->getExportHeader($vatRates));

		throw new CsvAction($export, 'factures-electroniques-'.$year.'.csv');

	});
?>
