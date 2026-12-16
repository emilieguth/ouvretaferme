<?php
new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('index', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));

		$data->eFinancialYearSelected = \financialYear\FinancialYearLib::getById(GET('financialYear'))->validate();

		$search = new Search(['financialYear' => $data->eFinancialYearSelected]);

		list($data->cOperation, , ) = \journal\OperationLib::getAllForJournal(page: NULL, search: $search);

		throw new ViewAction($data);

	});
?>
