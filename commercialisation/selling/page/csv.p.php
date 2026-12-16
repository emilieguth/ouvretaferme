<?php
new \structure\StructurePage()
	->read('exportInvoices', function($data) {

		$data->e->validate('canAnalyzeCommercialisation', 'canPersonalData');

		$year = GET('year', 'int');

		[$export, $vatRates] = \selling\AnalyzeLib::getExportInvoices($data->e, $year);
		array_unshift($export, new \selling\AnalyzeUi()->getExportInvoicesHeader($data->e, $vatRates));

		throw new CsvAction($export, 'factures-'.$year.'.csv');

	})
	->read('exportSales', function($data) {

		$data->e->validate('canAnalyzeCommercialisation', 'canPersonalData');

		$year = GET('year', 'int');

		$export = \selling\AnalyzeLib::getExportSales($data->e, $year);
		array_unshift($export, new \selling\AnalyzeUi()->getExportSalesHeader($data->e));

		throw new CsvAction($export, 'ventes-'.$year.'.csv');

	})
	->read('exportItems', function($data) {

		$data->e->validate('canAnalyzeCommercialisation', 'canPersonalData');

		$year = GET('year', 'int');

		$export = \selling\AnalyzeLib::getExportItems($data->e, $year);
		array_unshift($export, new \selling\AnalyzeUi()->getExportItemsHeader($data->e));

		throw new CsvAction($export, 'articles-'.$year.'.csv');

	})
	->read('exportCustomers', function($data) {

		$data->e->validate('canAnalyzeCommercialisation', 'canPersonalData');

		$export = \selling\AnalyzeLib::getExportCustomers($data->e);
		array_unshift($export, new \selling\AnalyzeUi()->getExportCustomersHeader($data->e));

		throw new CsvAction($export, 'clients.csv');

	});

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('importPrices', function($data) {

		$data->eStructure = $data->e;

		if(get_exists('reset')) {
			\selling\CsvLib::resetPrices($data->eStructure);
		}

		$data->data = \selling\CsvLib::getPrices($data->eStructure);

		throw new ViewAction($data, $data->data ? ':importPriceFile' : NULL);

	}, validate: ['canManage', 'acceptImportExport'])
	->write('doImportPrices', function($data) {

		$fw = new FailWatch();

		\selling\CsvLib::uploadPrices($data->e);

		if($fw->ok()) {
			throw new RedirectAction('/selling/csv:importPrices?id='.$data->e['id']);
		} else {
			throw new RedirectAction('/selling/csv:importPrices?id='.$data->e['id'].'&error='.$fw->getLast());
		}


	}, addValidate: ['canManage', 'acceptImportExport'])
	->write('doCreatePrices', function($data) {

		$data->data = \selling\CsvLib::getPrices($data->e);

		if(
			$data->data === NULL or
			$data->data['errorsCount'] > 0
		) {
			throw new RedirectAction('/selling/csv:importPrices?id='.$data->e['id']);
		}

		$fw = new FailWatch();

		\selling\CsvLib::importPrices($data->e, $data->data['import']);

		$fw->validate();

		throw new RedirectAction('/selling/csv:importPrices?id='.$data->e['id'].'&created');

	}, addValidate: ['canManage', 'acceptImportExport'])
	->read('importCustomers', function($data) {

		$data->eStructure = $data->e;
		$data->eStructure['hasCustomersDoc'] = ($data->eStructure->isAmap() === FALSE or \amap\AmapSetting::isEnabled(\user\ConnectionLib::getOnline()));

		if(get_exists('reset')) {
			\selling\CsvLib::resetCustomers($data->eStructure);
		}

		$data->data = \selling\CsvLib::getCustomers($data->eStructure);

		throw new DynamicAction($data, $data->data ? ':importCustomerFile' : NULL);

	}, validate: ['canManage', 'acceptImportExport', 'acceptNewCustomer'])
	->write('doImportCustomers', function($data) {

		$fw = new FailWatch();

		\selling\CsvLib::uploadCustomers($data->e, new \amap\CsvUi()->getImportCustomersAliases());

		if($fw->ok()) {
			throw new RedirectAction('/selling/csv:importCustomers?id='.$data->e['id']);
		} else {
			throw new RedirectAction('/selling/csv:importCustomers?id='.$data->e['id'].'&error='.$fw->getLast());
		}


	}, addValidate: ['canManage', 'acceptImportExport', 'acceptNewCustomer'])
	->write('doCreateCustomers', function($data) {

		$data->data = \selling\CsvLib::getCustomers($data->e);

		if(
			$data->data === NULL or
			$data->data['errorsCount'] > 0 or
			$data->data['customersCount'] === 0
		) {
			throw new RedirectAction('/selling/csv:importCustomers?id='.$data->e['id']);
		}

		$fw = new FailWatch();

		\selling\CsvLib::importCustomers($data->e, $data->data['import']);

		$fw->validate();

		throw new RedirectAction('/selling/csv:importCustomers?id='.$data->e['id'].'&created');

	}, addValidate: ['canManage', 'acceptImportExport', 'acceptNewCustomer']);
?>
